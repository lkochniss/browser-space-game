import { Controller } from '@hotwired/stimulus';
import { preview } from '../salvage.js';

// T-405: Zeigt die Höchstbelegung der gewählten Bergung und schlägt die Menge vor, die ins Lager passt.
export default class extends Controller {
    static targets = ['target', 'preview', 'type', 'limit'];

    connect() {
        this.update();
    }

    choose() {
        const suggestion = this.current()?.dataset.suggestion ?? '';
        this.typeTarget.value = suggestion === '' ? '' : 'amount';
        this.limitTarget.value = suggestion;
        this.update();
    }

    update() {
        const current = this.current();
        for (const box of this.previewTargets) {
            box.hidden = box !== current;
        }
        if (!current) {
            return;
        }
        const { units, perUnit, aboard, room, rate } = current.dataset;
        const result = preview(
            { units: Number(units), perUnit: Number(perUnit), aboard: Number(aboard), room: Number(room), rate: Number(rate) },
            this.typeTarget.value,
            this.limitTarget.value,
        );
        current.querySelector('[data-volume]').textContent = result.volume;
        current.querySelector('[data-missing]').textContent = result.missing;
        current.querySelector('[data-salvage-warning]').hidden = result.missing === 0;
    }

    current() {
        return this.previewTargets.find((box) => box.dataset.salvagePreview === this.targetTarget.value);
    }
}
