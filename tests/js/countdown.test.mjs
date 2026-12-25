// T-326: `node --test tests/js/*.test.mjs`, ohne Pakete.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createCountdown, createReloader, formatDuration, isFormBusy, secondsLeft } from '../../assets/countdown.js';

const cases = JSON.parse(readFileSync(new URL('./duration-cases.json', import.meta.url), 'utf8'));

/** Countdown mit gestellter Uhr. */
function setup(seconds, { busy = () => false, reload } = {}) {
    const state = { ms: 1_000_000, texts: [], reloads: 0 };
    state.countdown = createCountdown({
        seconds,
        now: () => state.ms,
        render: (text) => state.texts.push(text),
        isBusy: busy,
        reload: reload ?? (() => { state.reloads += 1; }),
    });
    state.after = (ms) => {
        state.ms += ms;

        return state.countdown.tick();
    };
    state.text = () => state.texts.at(-1);

    return state;
}

test('formats like DurationLabel', () => {
    for (const [seconds, label] of cases) {
        assert.equal(formatDuration(seconds), label, `${seconds} s`);
    }
});

test('secondsLeft rounds a started second up and is never negative', () => {
    assert.equal(secondsLeft(10_000, 0), 10);
    assert.equal(secondsLeft(10_000, 1), 10);
    assert.equal(secondsLeft(10_000, 9_999), 1);
    assert.equal(secondsLeft(10_000, 10_000), 0);
    assert.equal(secondsLeft(10_000, 25_000), 0);
});

test('shows the new value every second', () => {
    const c = setup(3930);
    for (const ms of [0, 1000, 1000, 1000]) {
        assert.equal(c.after(ms), true);
    }
    assert.deepEqual(c.texts, ['1 h 5 min 30 s', '1 h 5 min 29 s', '1 h 5 min 28 s', '1 h 5 min 27 s']);
});

test('calculates from the end time: a pause in the background is made up', () => {
    const c = setup(3930);
    c.after(0);
    c.after(330_000);
    assert.equal(c.text(), '1 h');
});

test('calculates from the end time: extra ticks do not count down', () => {
    const c = setup(60);
    for (let i = 0; i < 5; i += 1) {
        c.after(0);
    }
    assert.equal(c.text(), '1 min');
});

test('reloads exactly once at zero, not before', () => {
    const c = setup(3);
    c.after(0);
    c.after(2999);
    assert.equal(c.reloads, 0);
    assert.equal(c.text(), '1 s');

    assert.equal(c.after(1), false);
    assert.equal(c.text(), 'fertig');
    assert.equal(c.reloads, 1);

    c.after(1000);
    c.after(60_000);
    assert.equal(c.reloads, 1);
});

test('several countdowns of one page load only once', () => {
    let loads = 0;
    const reload = createReloader(() => { loads += 1; });
    const first = setup(2, { reload });
    const second = setup(5, { reload });
    first.after(2000);
    second.after(5000);
    assert.equal(loads, 1);
});

test('a server value of zero never reloads, so the next page does not loop', () => {
    const c = setup(0);
    assert.equal(c.after(0), false);
    c.after(5000);
    assert.equal(c.reloads, 0);
    assert.equal(c.text(), 'fertig');
});

test('a server that keeps showing the same small rest is not reloaded in a tight loop', () => {
    let ms = 0;
    let loads = 0;
    // Jeder Durchlauf ist eine neu geladene Seite, der Server liefert jedes Mal 1 s.
    for (let page = 0; page < 3; page += 1) {
        let reloaded = false;
        const countdown = createCountdown({
            seconds: 1,
            now: () => ms,
            render: () => {},
            isBusy: () => false,
            reload: () => { reloaded = true; },
        });
        const start = ms;
        countdown.tick();
        assert.equal(reloaded, false, 'not right on load');
        while (!reloaded) {
            ms += 100;
            countdown.tick();
        }
        loads += 1;
        assert.equal(ms - start, 1000);
    }
    assert.equal(loads, 3);
});

test('a busy form is not reloaded, only "fertig" is shown, also later', () => {
    let busy = true;
    const c = setup(2, { busy: () => busy });
    c.after(2000);
    assert.equal(c.text(), 'fertig');
    busy = false;
    c.after(1000);
    assert.equal(c.reloads, 0);
});

test('busy is asked when the time is up, not when the page loads', () => {
    let busy = false;
    const c = setup(2, { busy: () => busy });
    c.after(0);
    busy = true;
    c.after(2000);
    assert.equal(c.reloads, 0);
});

const input = (type, over = {}) => ({ tagName: 'INPUT', type, value: '', defaultValue: '', checked: false, defaultChecked: false, ...over });
const select = (options, multiple = false) => ({
    tagName: 'SELECT',
    type: multiple ? 'select-multiple' : 'select-one',
    multiple,
    options: options.map(([selected, defaultSelected]) => ({ selected, defaultSelected })),
});

test('a focused field is busy, a focused button or the body is not', () => {
    for (const element of [input('text'), input('checkbox'), select([[true, false]]), { tagName: 'TEXTAREA', type: 'textarea' }]) {
        assert.equal(isFormBusy(element, []), true, `${element.tagName} ${element.type}`);
    }
    for (const element of [null, { tagName: 'BODY' }, { tagName: 'BUTTON', type: 'submit' }, input('submit'), input('hidden')]) {
        assert.equal(isFormBusy(element, []), false, `${element?.tagName} ${element?.type}`);
    }
});

test('untouched fields are not busy', () => {
    const fields = [
        input('text', { value: 'a', defaultValue: 'a' }),
        input('checkbox', { value: 'on' }),
        input('checkbox', { checked: true, defaultChecked: true }),
        // Kein `selected` im HTML: der Browser wählt den ersten Eintrag.
        select([[true, false], [false, false]]),
        select([[false, false], [true, true]]),
        select([[false, false], [false, false]], true),
        // Versteckte Felder zählen nicht, auch wenn ein Skript sie ändert.
        input('hidden', { value: 'b' }),
    ];
    assert.equal(isFormBusy(null, fields), false);
});

test('each kind of changed field is busy', () => {
    const changed = {
        text: input('text', { value: 'x' }),
        checked: input('checkbox', { checked: true }),
        unchecked: input('radio', { defaultChecked: true }),
        implicitSelect: select([[false, false], [true, false]]),
        explicitSelect: select([[true, false], [false, true]]),
        multiSelect: select([[true, false], [false, false]], true),
        textarea: { tagName: 'TEXTAREA', type: 'textarea', value: 'x', defaultValue: '' },
    };
    for (const [name, field] of Object.entries(changed)) {
        assert.equal(isFormBusy(null, [input('text'), field]), true, name);
    }
});
