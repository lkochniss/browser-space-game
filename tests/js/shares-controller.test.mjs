// T-357: Der Stimulus-Controller mit gestellten Feldern. Stimulus selbst ist durch eine leere Klasse ersetzt.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { register } from 'node:module';

const hooks = `export async function resolve(specifier, context, next) {
    return specifier === '@hotwired/stimulus'
        ? { url: 'data:text/javascript,export class Controller {}', shortCircuit: true }
        : next(specifier, context);
}`;
register(`data:text/javascript,${encodeURIComponent(hooks)}`);
const { default: Shares } = await import('../../assets/controllers/shares_controller.js');

const field = (value) => ({ value, validity: '', setCustomValidity(text) { this.validity = text; } });

test('the sum follows the fields and only 100 may be sent', () => {
    const percentTargets = [field('55'), field('45'), field('')];
    const controller = Object.assign(new Shares(), { percentTargets, sumTarget: { textContent: '' } });

    controller.connect();
    assert.equal(controller.sumTarget.textContent, '100');
    assert.equal(percentTargets[0].validity, '');

    percentTargets[2].value = '1';
    controller.update();
    assert.equal(controller.sumTarget.textContent, '101');
    assert.match(percentTargets[0].validity, /101 %/);

    percentTargets[1].value = '44';
    controller.update();
    assert.equal(percentTargets[0].validity, '');
});
