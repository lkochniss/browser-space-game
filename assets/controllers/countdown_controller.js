import { Controller } from '@hotwired/stimulus';
import { createCountdown, createReloader, isFormBusy } from '../countdown.js';

const reloadOnce = createReloader(() => window.location.reload());

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static values = { seconds: Number };

    connect() {
        const countdown = createCountdown({
            seconds: this.secondsValue,
            now: () => Date.now(),
            render: (text) => { this.element.textContent = text; },
            isBusy: () => isFormBusy(document.activeElement, document.querySelectorAll('input, select, textarea')),
            reload: reloadOnce,
        });
        this.update = () => {
            if (!countdown.tick()) {
                this.stop();
            }
        };
        this.timer = setInterval(this.update, 1000);
        // Im Hintergrund drosselt der Browser Timer, beim Zurückkehren sofort nachziehen.
        document.addEventListener('visibilitychange', this.update);
        this.update();
    }

    disconnect() {
        this.stop();
    }

    stop() {
        clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.update);
    }
}
