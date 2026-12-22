import { Controller } from '@hotwired/stimulus';

// Le choix suffit : le bouton ne sert que sans JavaScript.
export default class extends Controller {
    static targets = ['button'];

    connect() {
        this.buttonTarget.hidden = true;
    }

    send() {
        this.element.requestSubmit();
    }
}
