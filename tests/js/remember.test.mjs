// T-334: Merken und Wiederherstellen, ohne Stimulus.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isFormBusy } from '../../assets/countdown.js';
import {
    createMemory, enterSubmitter, rememberChoice, rememberSubmit, rememberToggle, restore,
} from '../../assets/remember.js';
import { cargoForm, details, fakeStorage, marked, page } from './remember-dom.mjs';

const memoryOf = (storage, path = '/fleets') => createMemory(() => storage, path);
const RESOURCES = ['water', 'iron_ore', 'food'];

// --- AC2: Aufklapp-Bereiche ------------------------------------------------

test('a section opened by the user is open again, its untouched neighbour stays closed', () => {
    const storage = fakeStorage();
    rememberToggle(details('cargo-a', true), memoryOf(storage));

    const sections = [details('cargo-a'), details('cargo-b')];
    restore(page({ sections }), memoryOf(storage));

    assert.deepEqual(sections.map((s) => s.open), [true, false]);
});

test('a section closed again stays closed, even against an open one from the server', () => {
    const storage = fakeStorage();
    rememberToggle(details('cargo-a', true), memoryOf(storage));
    rememberToggle(details('cargo-a', false), memoryOf(storage));

    const sections = [details('cargo-a', true)];
    restore(page({ sections }), memoryOf(storage));

    assert.equal(sections[0].open, false);
});

test('without a remembered state the section stays as the server sends it', () => {
    const sections = [details('a', true), details('b', false)];
    restore(page({ sections }), memoryOf(fakeStorage()));

    assert.deepEqual(sections.map((s) => s.open), [true, false]);
});

test('each page remembers its own sections', () => {
    const storage = fakeStorage();
    rememberToggle(details('x', true), memoryOf(storage, '/'));

    const sections = [details('x')];
    restore(page({ sections }), memoryOf(storage, '/fleets'));

    assert.equal(sections[0].open, false);
});

test('toggle of other elements or of a section without id writes nothing', () => {
    const storage = fakeStorage();
    rememberToggle({ tagName: 'DIV', id: 'menu', open: true }, memoryOf(storage));
    rememberToggle(details('', true), memoryOf(storage));

    assert.equal(storage.values.size, 0);
});

// --- AC3: Ladeformular -----------------------------------------------------

test('the chosen resource is selected again, per ship, and does not count as user input', () => {
    const storage = fakeStorage();
    const before = cargoForm('ship-1', RESOURCES);
    before.resource.value = 'iron_ore';
    rememberChoice(before.resource, memoryOf(storage));

    const [first, other] = [cargoForm('ship-1', RESOURCES), cargoForm('ship-2', RESOURCES)];
    restore(page({ forms: [first, other] }), memoryOf(storage));

    assert.equal(first.resource.value, 'iron_ore');
    assert.equal(other.resource.value, 'water');
    // Sonst lädt der Countdown nie wieder neu.
    assert.equal(isFormBusy(null, [first.resource, other.resource]), false);
});

test('a change by the user after the restore still counts as input', () => {
    const storage = fakeStorage();
    memoryOf(storage).write('resource:ship-1', 'iron_ore');
    const form = cargoForm('ship-1', RESOURCES);
    restore(page({ forms: [form] }), memoryOf(storage));

    form.resource.value = 'food';

    assert.equal(isFormBusy(null, [form.resource]), true);
});

test('a resource that is no longer offered leaves the server choice and keeps the action', () => {
    const storage = fakeStorage();
    const before = cargoForm('ship-1', RESOURCES);
    before.resource.value = 'food';
    rememberSubmit(before, before.buttons[1], memoryOf(storage));

    const form = cargoForm('ship-1', ['water', 'iron_ore']);
    restore(page({ forms: [form] }), memoryOf(storage));

    assert.equal(form.resource.value, 'water');
    assert.deepEqual(form.resource.options.map((o) => o.defaultSelected), [false, false]);
    assert.equal(isFormBusy(null, [form.resource]), false);
    assert.deepEqual(marked(form), ['unload']);
});

test('submit remembers the never touched first resource', () => {
    const storage = fakeStorage();
    const before = cargoForm('ship-1', ['iron_ore', 'water']);
    rememberSubmit(before, before.buttons[0], memoryOf(storage));

    // Nach dem Laden steht eine andere Ware vorne.
    const form = cargoForm('ship-1', ['water', 'iron_ore']);
    restore(page({ forms: [form] }), memoryOf(storage));

    assert.equal(form.resource.value, 'iron_ore');
});

test('only the last used action is marked', () => {
    const storage = fakeStorage();
    const form = cargoForm('ship-1', RESOURCES);
    rememberSubmit(form, form.buttons[0], memoryOf(storage));
    restore(page({ forms: [form] }), memoryOf(storage));
    assert.deepEqual(marked(form), ['load']);

    rememberSubmit(form, form.buttons[1], memoryOf(storage));
    restore(page({ forms: [form] }), memoryOf(storage));
    assert.deepEqual(marked(form), ['unload']);
    assert.equal(form.buttons[0].attributes.size, 0);
});

test('changes of other fields and submits of other forms write nothing', () => {
    const storage = fakeStorage();
    const form = cargoForm('ship-1', RESOURCES);
    rememberChoice(form.amount, memoryOf(storage));
    rememberChoice({ name: 'resource', closest: () => null }, memoryOf(storage));
    rememberSubmit({ dataset: {} }, form.buttons[0], memoryOf(storage));

    assert.equal(storage.values.size, 0);
});

test('Enter in the amount takes the button of the last action', () => {
    const storage = fakeStorage();
    const form = cargoForm('ship-1', RESOURCES);
    assert.equal(enterSubmitter({ key: 'Enter', target: form.amount }), null);

    rememberSubmit(form, form.buttons[1], memoryOf(storage));
    restore(page({ forms: [form] }), memoryOf(storage));

    assert.equal(enterSubmitter({ key: 'Enter', target: form.amount }), form.buttons[1]);
    assert.equal(enterSubmitter({ key: 'a', target: form.amount }), null);
    assert.equal(enterSubmitter({ key: 'Enter', target: form.resource }), null);
});

// --- AC4: Speicher nicht verfügbar -----------------------------------------

const fail = () => { throw new Error('SecurityError'); };
const BROKEN = {
    'the storage getter throws': fail,
    'there is no storage': () => undefined,
    'getItem and setItem throw': () => ({ getItem: fail, setItem: fail }),
};

for (const [name, getStorage] of Object.entries(BROKEN)) {
    test(`the page works as before when ${name}`, () => {
        const memory = createMemory(getStorage, '/fleets');
        const sections = [details('a', true), details('b', false)];
        const form = cargoForm('ship-1', RESOURCES);

        restore(page({ sections, forms: [form] }), memory);
        assert.deepEqual(sections.map((s) => s.open), [true, false]);
        assert.equal(form.resource.value, 'water');
        assert.equal(isFormBusy(null, [form.resource]), false);
        assert.deepEqual(marked(form), []);

        rememberToggle(sections[0], memory);
        rememberChoice(form.resource, memory);
        rememberSubmit(form, form.buttons[0], memory);
        assert.equal(enterSubmitter({ key: 'Enter', target: form.amount }), null);
    });
}

test('a full storage that only rejects writes still restores what it has', () => {
    const storage = fakeStorage();
    memoryOf(storage).write('open:a', '1');
    const full = { getItem: storage.getItem, setItem: fail };
    const sections = [details('a')];

    restore(page({ sections }), memoryOf(full));
    rememberToggle(details('a', false), memoryOf(full));

    assert.equal(sections[0].open, true);
});
