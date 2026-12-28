import { Controller } from '@hotwired/stimulus';

/* T-357: Summe der Anteile beim Tippen. Ohne JavaScript prüft allein die Spielaktion. */
export default class extends Controller {
    static targets = ['percent', 'sum'];

    connect() {
        this.update();
    }

    update() {
        const sum = this.percentTargets.reduce((total, input) => total + (Number.parseInt(input.value, 10) || 0), 0);
        this.sumTarget.textContent = String(sum);
        this.percentTargets[0].setCustomValidity(sum === 100 ? '' : `Die Anteile ergeben zusammen ${sum} %, es müssen genau 100 % sein.`);
    }
}
