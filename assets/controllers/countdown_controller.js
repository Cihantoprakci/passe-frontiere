import { Controller } from '@hotwired/stimulus';

// « Dans 7 min » : le temps qui reste avant le départ, tenu à jour.
export default class extends Controller {
    static values = { at: Number };

    connect() {
        this.show();
        this.timer = setInterval(() => this.show(), 10000);
    }

    disconnect() {
        clearInterval(this.timer);
    }

    show() {
        const minutes = Math.floor((this.atValue * 1000 - Date.now()) / 60000);
        if (minutes >= 60) {
            return;
        }

        this.element.textContent = minutes > 0 ? `Dans ${minutes} min` : minutes >= -1 ? 'Départ imminent' : 'Parti';
    }
}
