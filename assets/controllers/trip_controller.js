import { Controller } from '@hotwired/stimulus';

// Le formulaire de trajet : inverser les deux lieux, et dire que le calcul est en cours.
export default class extends Controller {
    static targets = ['name', 'ref', 'swap', 'submit'];

    connect() {
        this.swapTarget.hidden = false;
        this.label = this.submitTarget.textContent;
        // Retour en arrière : le navigateur peut ressortir la page avec le bouton bloqué.
        this.reset = () => this.setBusy(false);
        window.addEventListener('pageshow', this.reset);
    }

    disconnect() {
        window.removeEventListener('pageshow', this.reset);
    }

    swap() {
        for (const [from, to] of [this.nameTargets, this.refTargets]) {
            [from.value, to.value] = [to.value, from.value];
        }
    }

    send() {
        this.setBusy(true);
    }

    setBusy(busy) {
        this.submitTarget.setAttribute('aria-disabled', busy);
        this.submitTarget.textContent = busy ? 'Calcul en cours…' : this.label;
    }
}
