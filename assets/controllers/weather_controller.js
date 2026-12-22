import { Controller } from '@hotwired/stimulus';

// La vraie météo tombe dans le décor : pluie ou neige.
export default class extends Controller {
    static values = { kind: String };

    connect() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        this.resize = new ResizeObserver(() => this.fit());
        this.resize.observe(this.element);
        // Rien ne tourne quand le décor n'est plus à l'écran.
        this.seen = new IntersectionObserver(([entry]) => (entry.isIntersecting ? this.start() : this.stop()));
        this.seen.observe(this.element);
    }

    disconnect() {
        this.stop();
        this.resize?.disconnect();
        this.seen?.disconnect();
    }

    fit() {
        const ratio = Math.min(2, window.devicePixelRatio);
        const { clientWidth: width, clientHeight: height } = this.element;
        this.element.width = width * ratio;
        this.element.height = height * ratio;
        this.context = this.element.getContext('2d');
        this.context.scale(ratio, ratio);
        this.width = width;
        this.height = height;
        const count = Math.round(width * height / (this.kindValue === 'neige' ? 5200 : 4200));
        this.drops = Array.from({ length: Math.min(count, 260) }, () => ({ x: Math.random() * width, y: Math.random() * height, depth: 0.4 + Math.random() * 0.6 }));
    }

    start() {
        this.stop();
        this.last = performance.now();
        const step = (now) => {
            this.draw(Math.min(50, now - this.last) / 1000, now / 1000);
            this.last = now;
            this.frame = requestAnimationFrame(step);
        };
        this.frame = requestAnimationFrame(step);
    }

    stop() {
        cancelAnimationFrame(this.frame);
    }

    draw(elapsed, time) {
        if (!this.context) {
            return;
        }

        const snow = this.kindValue === 'neige';
        this.context.clearRect(0, 0, this.width, this.height);
        this.context.fillStyle = this.context.strokeStyle = '#ffffff';
        for (const drop of this.drops) {
            drop.y += elapsed * drop.depth * (snow ? 60 : 620);
            drop.x += elapsed * (snow ? Math.sin(time + drop.depth * 20) * 14 : -90 * drop.depth);
            if (drop.y > this.height) {
                drop.y = -10;
                drop.x = Math.random() * this.width * 1.1;
            }

            this.context.globalAlpha = drop.depth * (snow ? 0.9 : 0.45);
            this.context.beginPath();
            if (snow) {
                this.context.arc(drop.x, drop.y, drop.depth * 2.4, 0, 7);
                this.context.fill();
            } else {
                this.context.lineWidth = drop.depth * 1.4;
                this.context.moveTo(drop.x, drop.y);
                this.context.lineTo(drop.x - 2.5 * drop.depth, drop.y + 16 * drop.depth);
                this.context.stroke();
            }
        }
    }
}
