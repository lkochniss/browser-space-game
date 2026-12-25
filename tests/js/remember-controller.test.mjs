// T-334: Der Stimulus-Controller mit gestelltem DOM. Stimulus selbst ist durch eine leere Klasse ersetzt.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { register } from 'node:module';
import { cargoForm, details, fakeStorage, marked, page } from './remember-dom.mjs';

const hooks = `export async function resolve(specifier, context, next) {
    return specifier === '@hotwired/stimulus'
        ? { url: 'data:text/javascript,export class Controller {}', shortCircuit: true }
        : next(specifier, context);
}`;
register(`data:text/javascript,${encodeURIComponent(hooks)}`);
const { default: Remember } = await import('../../assets/controllers/remember_controller.js');

/** Ein Seitenaufruf: neues DOM und neuer Controller, derselbe Speicher des Tabs. */
function load(storage, { pathname = '/fleets' } = {}) {
    const section = details('cargo-a');
    const form = cargoForm('ship-1', ['water', 'iron_ore']);
    globalThis.window = { location: { pathname }, sessionStorage: storage };
    const listeners = [];
    const element = Object.assign(page({ sections: [section], forms: [form] }), {
        addEventListener: (name, callback, capture) => listeners.push({ name, callback, capture }),
        removeEventListener: (name, callback, capture) => {
            const index = listeners.findIndex((l) => l.name === name && l.callback === callback && l.capture === capture);
            if (index >= 0) listeners.splice(index, 1);
        },
    });
    const controller = Object.assign(new Remember(), { element });
    controller.connect();
    // `toggle` steigt nicht auf: am Elternelement kommt es nur in der Capture-Phase an.
    const fire = (name, event) => listeners
        .filter((l) => l.name === name && (name !== 'toggle' || l.capture === true))
        .forEach((l) => l.callback(event));

    return { section, form, controller, listeners, fire };
}

test('the open section and the cargo choice survive the next page load', () => {
    const storage = fakeStorage();
    const first = load(storage);
    first.section.open = true;
    first.fire('toggle', { target: first.section });
    first.form.resource.value = 'iron_ore';
    first.fire('change', { target: first.form.resource });
    first.fire('submit', { target: first.form, submitter: first.form.buttons[1] });

    // Nach Aktion, Ablehnung oder Neuladen kommt jeweils eine neue Seite vom Server.
    for (let i = 0; i < 2; i++) {
        const next = load(storage);
        assert.equal(next.section.open, true);
        assert.equal(next.form.resource.value, 'iron_ore');
        assert.deepEqual(marked(next.form), ['unload']);
    }
});

test('a section the user closed stays closed on the next page load', () => {
    const storage = fakeStorage();
    const first = load(storage);
    for (const open of [true, false]) {
        first.section.open = open;
        first.fire('toggle', { target: first.section });
    }

    assert.equal(load(storage).section.open, false);
});

test('Enter in the amount submits with the last action instead of the first button', () => {
    const storage = fakeStorage();
    const first = load(storage);
    first.fire('submit', { target: first.form, submitter: first.form.buttons[1] });
    const next = load(storage);
    let prevented = 0;

    next.fire('keydown', { key: 'Enter', target: next.form.amount, preventDefault: () => { prevented += 1; } });

    assert.equal(prevented, 1);
    assert.deepEqual(next.form.requested, [next.form.buttons[1]]);
});

test('a throwing sessionStorage getter leaves the page usable', () => {
    globalThis.window = { location: { pathname: '/fleets' } };
    const section = details('cargo-a', true);
    const listeners = [];
    const element = Object.assign(page({ sections: [section] }), {
        addEventListener: (name, callback) => listeners.push(callback),
        removeEventListener: () => {},
    });
    Object.defineProperty(globalThis.window, 'sessionStorage', { get: () => { throw new Error('SecurityError'); } });

    Object.assign(new Remember(), { element }).connect();

    assert.equal(section.open, true);
    assert.equal(listeners.length, 4);
});

test('disconnect removes all listeners', () => {
    const { controller, listeners } = load(fakeStorage());
    controller.disconnect();

    assert.equal(listeners.length, 0);
});
