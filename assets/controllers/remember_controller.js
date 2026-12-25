import { Controller } from '@hotwired/stimulus';
import { createMemory, enterSubmitter, rememberChoice, rememberSubmit, rememberToggle, restore } from '../remember.js';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    connect() {
        const memory = createMemory(() => window.sessionStorage, window.location.pathname);
        this.listeners = {
            // `toggle` steigt nicht auf, darum hören alle in der Capture-Phase.
            toggle: (event) => rememberToggle(event.target, memory),
            change: (event) => rememberChoice(event.target, memory),
            submit: (event) => rememberSubmit(event.target, event.submitter, memory),
            keydown: (event) => {
                const button = enterSubmitter(event);
                if (button) {
                    event.preventDefault();
                    event.target.form.requestSubmit(button);
                }
            },
        };
        Object.entries(this.listeners).forEach(([name, listener]) => this.element.addEventListener(name, listener, true));
        restore(this.element, memory);
    }

    disconnect() {
        Object.entries(this.listeners).forEach(([name, listener]) => this.element.removeEventListener(name, listener, true));
    }
}
