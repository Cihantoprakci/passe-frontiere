import { Controller } from '@hotwired/stimulus';

const MIN_LENGTH = 3;
const WAIT = 250;
const KINDS = { tram: 'Tram', train: 'Gare', bus: 'Bus', address: 'Adresse', place: 'Lieu' };

// Un champ de lieu : propose des arrêts et des adresses pendant la frappe.
export default class extends Controller {
    static targets = ['input', 'ref', 'list', 'status', 'locate'];
    static values = { url: String };

    connect() {
        this.places = [];
        this.active = -1;

        if (this.hasLocateTarget && 'geolocation' in navigator && window.isSecureContext) {
            this.locateTarget.hidden = false;
        }
    }

    disconnect() {
        clearTimeout(this.timer);
        this.request?.abort();
    }

    select() {
        this.inputTarget.select();
    }

    search() {
        // Le texte a changé : l'ancien choix n'est plus le bon.
        this.refTarget.value = '';
        clearTimeout(this.timer);
        this.request?.abort();

        const text = this.inputTarget.value.trim();
        if (text.length < MIN_LENGTH) {
            this.close();
            return;
        }

        this.timer = setTimeout(() => this.load(text), WAIT);
    }

    async load(text) {
        this.request = new AbortController();
        const { signal } = this.request;

        try {
            const response = await fetch(this.urlValue, { method: 'POST', body: new URLSearchParams({ texte: text }), signal });
            this.show(response.ok ? await response.json() : []);
        } catch {
            // Requête annulée par une nouvelle frappe, ou réseau coupé : le serveur cherchera à l'envoi.
            if (!signal.aborted) {
                this.close();
            }
        }
    }

    show(places) {
        this.places = places;
        this.active = -1;
        this.listTarget.replaceChildren(...places.map((place, index) => this.createOption(place, index)));
        this.listTarget.hidden = places.length === 0;
        this.inputTarget.setAttribute('aria-expanded', places.length > 0);
        this.inputTarget.removeAttribute('aria-activedescendant');
        this.statusTarget.textContent = places.length ? `${places.length} propositions` : 'Aucun lieu trouvé';
    }

    createOption(place, index) {
        const option = document.createElement('li');
        option.id = `${this.listTarget.id}-${index}`;
        option.className = 'place__option';
        option.setAttribute('role', 'option');

        const name = document.createElement('span');
        name.textContent = place.name;
        const kind = document.createElement('span');
        kind.className = 'place__kind';
        kind.textContent = KINDS[place.kind] ?? 'Arrêt';
        option.append(name, kind);

        // Avant la perte du focus, sinon la liste se ferme avant le choix.
        option.addEventListener('pointerdown', (event) => event.preventDefault());
        option.addEventListener('click', () => this.choose(place));

        return option;
    }

    choose(place) {
        this.inputTarget.value = place.name;
        this.refTarget.value = place.ref;
        this.close();
        this.dispatch('chosen');
    }

    move(event) {
        if (this.listTarget.hidden) {
            return;
        }

        if (event.key === 'Escape') {
            this.close();
        } else if (event.key === 'Enter' && this.active >= 0) {
            event.preventDefault();
            this.choose(this.places[this.active]);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            this.active = (this.active + step + this.places.length) % this.places.length;
            [...this.listTarget.children].forEach((option, index) => option.setAttribute('aria-selected', index === this.active));
            const option = this.listTarget.children[this.active];
            option.scrollIntoView({ block: 'nearest' });
            this.inputTarget.setAttribute('aria-activedescendant', option.id);
        }
    }

    leave(event) {
        if (!this.element.contains(event.relatedTarget)) {
            this.close();
        }
    }

    close() {
        this.listTarget.hidden = true;
        this.active = -1;
        this.inputTarget.setAttribute('aria-expanded', false);
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    locate() {
        this.locateTarget.disabled = true;
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                this.locateTarget.disabled = false;
                // L'heure dans le nom : la recherche est gardée, et demain cette position ne sera plus la bonne.
                const time = new Date().toLocaleTimeString('fr-FR', { hour: 'numeric', minute: '2-digit' });
                this.choose({ name: `Ma position à ${time}`, ref: `${coords.latitude.toFixed(6)},${coords.longitude.toFixed(6)}` });
            },
            () => {
                this.locateTarget.disabled = false;
                this.inputTarget.placeholder = 'Position refusée : tapez une adresse';
                this.inputTarget.focus();
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
        );
    }
}
