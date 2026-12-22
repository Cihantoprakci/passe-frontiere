import { Controller } from '@hotwired/stimulus';

const FOOT = 0.13; // place de la colonne dans l'image, depuis la gauche
const GRAVITY = 0.62; // en hauteurs de jet par seconde²
const SPEED = Math.sqrt(2 * GRAVITY * 0.93);
const TOP = SPEED / GRAVITY; // secondes pour arriver en haut
const DROPS = 420;

/*
 * Le jet d'eau de Genève : une image, que le vent étire doucement vers la droite,
 * et des gouttes qui montent dans la colonne puis retombent dans le voile.
 */
export default class extends Controller {
    static values = { image: String };

    async connect() {
        this.time = 0;
        this.drops = Array.from({ length: DROPS }, () => ({ age: Math.random() * 2 * TOP, fine: Math.random() }));
        this.image = new Image();
        this.image.src = this.imageValue;
        try {
            await this.image.decode();
        } catch {
            return;
        }
        if (!this.element.isConnected) {
            return;
        }

        this.resize = new ResizeObserver(() => this.fit());
        this.resize.observe(this.element);
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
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

        const { context, image, width, height } = this;
        const full = (height * image.naturalWidth) / image.naturalHeight;
        const foot = full * FOOT;
        const cut = image.naturalWidth * FOOT;
        this.time += elapsed;
        context.clearRect(0, 0, width, height);
        context.globalAlpha = 1;

        // La colonne ne bouge pas : seul ce qui est à sa droite s'étire avec le vent.
        const wind = 1.03 + 0.05 * Math.sin(this.time * 0.9) + 0.025 * Math.sin(this.time * 2.3);
        context.drawImage(image, 0, 0, cut, image.naturalHeight, 0, 0, foot, height);
        context.drawImage(image, cut, 0, image.naturalWidth - cut, image.naturalHeight, foot, 0, (full - foot) * wind, height);

        for (const drop of this.drops) {
            drop.age = (drop.age + elapsed) % (2 * TOP);
            const y = SPEED * drop.age - (GRAVITY * drop.age * drop.age) / 2;
            const falling = Math.max(0, drop.age / TOP - 1);
            const x = foot + (falling * (0.03 + 0.22 * drop.fine) + (drop.fine - 0.5) * 0.02) * height * wind;

            // En montant, les gouttes creusent la colonne ; en retombant, elles brillent dans le voile.
            context.globalCompositeOperation = falling ? 'source-atop' : 'destination-out';
            context.globalAlpha = falling ? 0.75 : 0.22 * y;
            context.fillStyle = '#ffffff';
            context.fillRect(x, height * (1 - y), 1, falling ? 1.5 : 4);
        }
        // Le cœur du jet reste net, même en petit.
        context.globalCompositeOperation = 'source-over';
        context.globalAlpha = 0.9;
        context.beginPath();
        context.moveTo(foot - 1, height);
        context.lineTo(foot, height * 0.35);
        context.lineTo(foot + 1, height);
        context.fill();
    }
}
