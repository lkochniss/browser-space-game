// T-326: Der Stimulus-Controller mit gestelltem DOM. Stimulus selbst ist durch eine leere Klasse ersetzt.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { register } from 'node:module';

const hooks = `export async function resolve(specifier, context, next) {
    return specifier === '@hotwired/stimulus'
        ? { url: 'data:text/javascript,export class Controller {}', shortCircuit: true }
        : next(specifier, context);
}`;
register(`data:text/javascript,${encodeURIComponent(hooks)}`);

let pages = 0;

/** Eine neu geladene Seite: eigene Modul-Instanz, gestellte Uhr, Timer und DOM. */
async function loadPage({ fields = [] } = {}) {
    const page = { ms: 0, reloads: 0, timers: new Map(), listeners: new Set() };
    let nextTimer = 1;
    Date.now = () => page.ms;
    globalThis.setInterval = (callback, delay) => {
        page.timers.set(nextTimer, { callback, delay });

        return nextTimer++;
    };
    globalThis.clearInterval = (id) => page.timers.delete(id);
    globalThis.window = { location: { reload: () => { page.reloads += 1; } } };
    globalThis.document = {
        activeElement: null,
        querySelectorAll: () => fields,
        addEventListener: (name, callback) => { if (name === 'visibilitychange') page.listeners.add(callback); },
        removeEventListener: (name, callback) => { if (name === 'visibilitychange') page.listeners.delete(callback); },
    };
    const { default: Countdown } = await import(`../../assets/controllers/countdown_controller.js?page=${pages++}`);

    page.connect = (seconds) => {
        const controller = Object.assign(new Countdown(), { element: { textContent: 'server' }, secondsValue: seconds });
        controller.connect();

        return controller;
    };
    page.advance = (ms) => {
        page.ms += ms;
        [...page.timers.values()].forEach(({ callback }) => callback());
    };

    return page;
}

test('writes the value on connect and then once a second', async () => {
    const page = await loadPage();
    const controller = page.connect(90);
    assert.equal(controller.element.textContent, '1 min 30 s');
    assert.deepEqual([...page.timers.values()].map((timer) => timer.delay), [1000]);

    page.advance(1000);
    assert.equal(controller.element.textContent, '1 min 29 s');
});

test('catches up at once when the tab becomes visible again', async () => {
    const page = await loadPage();
    const controller = page.connect(90);
    page.ms += 60_000;
    page.listeners.forEach((callback) => callback());
    assert.equal(controller.element.textContent, '30 s');
});

test('countdowns ending together reload the page once and stop their timers', async () => {
    const page = await loadPage();
    page.connect(2);
    page.connect(2);
    page.advance(2000);
    assert.equal(page.reloads, 1);
    assert.equal(page.timers.size, 0);
    assert.equal(page.listeners.size, 0);
});

test('a changed field on the page prevents the reload', async () => {
    const page = await loadPage({ fields: [{ tagName: 'INPUT', type: 'text', value: 'x', defaultValue: '' }] });
    const controller = page.connect(2);
    page.advance(2000);
    assert.equal(controller.element.textContent, 'fertig');
    assert.equal(page.reloads, 0);
});

test('a focused field prevents the reload', async () => {
    const page = await loadPage();
    page.connect(2);
    globalThis.document.activeElement = { tagName: 'SELECT', type: 'select-one' };
    page.advance(2000);
    assert.equal(page.reloads, 0);
});

test('a zero from the server leaves no timer and never reloads', async () => {
    const page = await loadPage();
    page.connect(0);
    page.advance(5000);
    assert.equal(page.reloads, 0);
    assert.equal(page.timers.size, 0);
});

test('disconnect removes timer and listener', async () => {
    const page = await loadPage();
    page.connect(90).disconnect();
    assert.equal(page.timers.size, 0);
    assert.equal(page.listeners.size, 0);
});
