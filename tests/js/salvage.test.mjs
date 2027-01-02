// T-405: Anzeige der Höchstbelegung im Web-Formular, `node --test tests/js/*.test.mjs`.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { preview } from '../../assets/salvage.js';

// 1500 Einheiten zu 2 m³, 100 schon an Bord, 250 passen ins Lager, 10 je Minute.
const choice = { units: 1500, perUnit: 2, aboard: 100, room: 250, rate: 10 };

test('ohne Grenze zählt alles samt Fracht an Bord', () => {
    assert.deepEqual(preview(choice, '', '40'), { volume: 3000, missing: 1350 });
});

test('Menge und Stunden deckeln die Höchstbelegung', () => {
    assert.deepEqual(preview(choice, 'amount', '40'), { volume: 80, missing: 0 });
    assert.deepEqual(preview(choice, 'hours', '1'), { volume: 1200, missing: 450 });
    assert.deepEqual(preview(choice, 'amount', '9000'), { volume: 3000, missing: 1350 });
});

test('eine ungültige Eingabe gilt wie keine Grenze', () => {
    for (const value of ['', '0', '-3', '1.5', 'abc']) {
        assert.deepEqual(preview(choice, 'amount', value), { volume: 3000, missing: 1350 }, value);
    }
});

test('Gleitkommarest rundet das Volumen nicht um eins auf', () => {
    // 100 * 1.1 = 110.00000000000001
    assert.equal(preview({ units: 10, perUnit: 0.3, aboard: 0, room: 0, rate: 1 }, '', '').volume, 3);
    assert.equal(preview({ units: 100, perUnit: 1.1, aboard: 0, room: 0, rate: 1 }, '', '').volume, 110);
});
