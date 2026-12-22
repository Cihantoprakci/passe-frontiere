import { Controller } from '@hotwired/stimulus';

// Durée de la course à l'écran, jusqu'à l'arrivée du premier.
const LENGTH = 2800;

/*
 * La course de l'accueil, avec les vrais temps : le train attend son départ en gare,
 * la voiture attend à la douane. Tout s'arrête quand le premier arrive : l'écart est visible.
 */
export default class extends Controller {
    static targets = ['train', 'car', 'wait'];
    static values = { train: Number, ride: Number, car: Number, delay: Number };

    connect() {
        this.play();
    }

    play() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !this.element.animate) {
            return;
        }

        const finish = this.trainValue ? Math.min(this.trainValue, this.carValue) : this.carValue;
        if (this.trainValue) {
            this.run(this.trainTarget, finish, [[0, 0], [this.trainValue - this.rideValue, 0], [this.trainValue, 1]]);
        }

        const drive = this.carValue - this.delayValue;
        const gate = drive / 2;
        this.run(this.carTarget, finish, [[0, 0], [gate, 0.5], [gate + this.delayValue, 0.5], [this.carValue, 1]]);

        if (this.hasWaitTarget) {
            const at = Math.min(0.9, gate / finish);
            this.waitTarget.animate([{ opacity: 0, transform: 'translate(-50%, 8px) scale(.7)' }, { opacity: 1, transform: 'translate(-50%, 0) scale(1)' }], { duration: 320, delay: at * LENGTH, easing: 'cubic-bezier(.16, 1, .3, 1)', fill: 'backwards' });
        }
    }

    // Chaque étape : [minute, position]. On coupe à la minute d'arrivée du premier.
    run(element, finish, steps) {
        const frames = [];
        for (let i = 0; i < steps.length; i++) {
            const [minute, place] = steps[i];
            if (minute <= finish) {
                frames.push({ '--p': place, offset: minute / finish });
                continue;
            }

            const [before, from] = steps[i - 1];
            frames.push({ '--p': from + (place - from) * (finish - before) / (minute - before), offset: 1 });
            break;
        }

        element.classList.add('is-running');
        const animation = element.animate(frames, { duration: LENGTH, easing: 'cubic-bezier(.35, 0, .4, 1)' });
        animation.finished.then(() => element.classList.remove('is-running')).catch(() => {});
    }
}
