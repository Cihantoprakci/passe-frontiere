import { Controller } from '@hotwired/stimulus';

const GRAVITY = 0.62; // en hauteurs de jet par seconde²
const DROPS = 1700;

/*
 * Le jet d'eau de Genève : une colonne très fine, et le voile d'eau que le vent emporte.
 * Chaque goutte monte, ralentit, puis retombe en dérivant.
 */
export default class extends Controller {
    connect() {
        this.speed = Math.sqrt(2 * GRAVITY * 0.93);
        this.life = (2 * this.speed) / GRAVITY;
        this.drops = Array.from({ length: DROPS }, () => this.drop(Math.random() * this.life));
        this.still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        this.resize = new ResizeObserver(() => this.fit());
        this.resize.observe(this.element);
        if (!this.still) {
            // Rien ne tourne quand le décor n'est plus à l'écran.
            this.seen = new IntersectionObserver(([entry]) => (entry.isIntersecting ? this.start() : this.stop()));
            this.seen.observe(this.element);
        }
    }

    disconnect() {
        this.stop();
        this.resize?.disconnect();
        this.seen?.disconnect();
    }

    drop(age = 0) {
        // Les gouttes les plus fines montent un peu moins haut et partent plus loin.
        const fine = Math.random();
        return { age, fine, up: this.speed * (1 - 0.16 * fine * Math.random()), side: (Math.random() - 0.5) * 0.009 };
    }

    fit() {
        const ratio = Math.min(2, window.devicePixelRatio);
        this.width = this.element.clientWidth;
        this.height = this.element.clientHeight;
        this.element.width = this.width * ratio;
        this.element.height = this.height * ratio;
        this.context = this.element.getContext('2d');
        this.context.scale(ratio, ratio);
        this.draw(0);
    }

    start() {
        this.stop();
        this.last = performance.now();
        const step = (now) => {
            this.draw(Math.min(50, now - this.last) / 1000);
            this.last = now;
            this.frame = requestAnimationFrame(step);
        };
        this.frame = requestAnimationFrame(step);
    }

    stop() {
        cancelAnimationFrame(this.frame);
    }

    draw(elapsed) {
        if (!this.context) {
            return;
        }

        const { context, width, height } = this;
        const foot = width * 0.2;
        context.clearRect(0, 0, width, height);
        this.wind = (this.wind ?? 0) + elapsed;
        this.veil(foot);
        context.fillStyle = '#ffffff';

        for (let i = 0; i < this.drops.length; i++) {
            let drop = this.drops[i];
            drop.age += elapsed;
            let y = drop.up * drop.age - (GRAVITY * drop.age * drop.age) / 2;
            if (y < 0) {
                drop = this.drops[i] = this.drop();
                y = 0;
            }

            const top = drop.up / GRAVITY;
            const falling = Math.max(0, drop.age - top) / top;
            const rising = Math.min(1, drop.age / top);
            const wind = 0.025 * rising ** 4 * drop.fine + falling * (0.02 + 0.3 * drop.fine);
            const x = foot + (drop.side * (0.4 + rising * 2) + wind) * height;
            context.globalAlpha = falling ? 0.4 * (1 - falling) ** 0.7 : 0.5;
            context.beginPath();
            context.arc(x, height * (1 - y), falling ? 0.5 + falling * 0.5 : 0.6, 0, 7);
            context.fill();
        }

        // Le cœur du jet, qui s'affine en montant.
        context.globalAlpha = 1;
        context.beginPath();
        context.moveTo(foot - height * 0.012, height);
        context.quadraticCurveTo(foot - height * 0.004, height * 0.5, foot + height * 0.002, height * 0.075);
        context.lineTo(foot + height * 0.01, height * 0.085);
        context.quadraticCurveTo(foot + height * 0.008, height * 0.5, foot + height * 0.012, height);
        context.fill();
    }

    // Le voile : une grande plume d'eau, dense en haut, qui se perd avant de toucher le lac.
    veil(foot) {
        const { context, height } = this;
        for (const [reach, alpha, phase] of [[0.36, 0.26, 0], [0.25, 0.32, 1.7], [0.14, 0.4, 3.1]]) {
            const far = foot + height * (reach + 0.018 * Math.sin(this.wind * 1.1 + phase));
            const fade = context.createLinearGradient(foot, height * 0.05, foot + height * reach * 0.8, height * 0.97);
            fade.addColorStop(0, `rgb(255 255 255 / ${alpha * 2})`);
            fade.addColorStop(0.45, `rgb(255 255 255 / ${alpha})`);
            fade.addColorStop(1, 'rgb(255 255 255 / 0)');
            context.fillStyle = fade;
            context.beginPath();
            context.moveTo(foot, height * 0.13);
            context.bezierCurveTo(foot + height * 0.01, height * 0.03, foot + height * reach * 0.45, height * 0.05, foot + height * reach * 0.7, height * 0.38);
            context.quadraticCurveTo(far, height * 0.68, far + height * 0.02, height);
            context.lineTo(foot + height * reach * 0.35, height);
            context.quadraticCurveTo(foot + height * reach * 0.2, height * 0.5, foot, height * 0.13);
            context.fill();
        }
    }
}
