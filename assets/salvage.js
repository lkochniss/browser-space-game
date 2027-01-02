// T-405: Höchstbelegung mit gewählter Grenze, nur für die Anzeige. Die Regel steht in SalvagePreviewService.
export function preview({ units, perUnit, aboard, room, rate }, type, value) {
    let max = units;
    const limit = Number(value);
    if (Number.isInteger(limit) && limit >= 1) {
        if (type === 'amount') {
            max = Math.min(max, limit);
        } else if (type === 'hours') {
            max = Math.min(max, limit * 60 * rate);
        }
    }

    return { volume: Math.ceil(max * perUnit - 1e-6), missing: Math.max(0, aboard + max - room) };
}
