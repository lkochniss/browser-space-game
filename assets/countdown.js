/*
 * T-326: Restzeit im Browser. Ohne Stimulus und DOM-Zugriffe, damit `node --test` sie prüfen kann.
 * Die Restsekunden liefert der Server, hier wird nur angezeigt.
 */

/** Wie `DurationLabel::fromSeconds()` in PHP, z. B. "1 h 5 min 30 s". 0 ergibt einen leeren Text. */
export function formatDuration(seconds) {
    const parts = [
        [Math.floor(seconds / 3600), 'h'],
        [Math.floor(seconds / 60) % 60, 'min'],
        [seconds % 60, 's'],
    ];

    return parts.filter(([value]) => value > 0).map(([value, unit]) => `${value} ${unit}`).join(' ');
}

/** Ganze Sekunden bis `endMs`, nie negativ. */
export function secondsLeft(endMs, nowMs) {
    return Math.max(0, Math.ceil((endMs - nowMs) / 1000));
}

const NO_INPUT = ['hidden', 'button', 'submit', 'reset', 'image'];

function isField(element) {
    return ['INPUT', 'SELECT', 'TEXTAREA'].includes(element?.tagName) && !NO_INPUT.includes(element.type);
}

function isChanged(field) {
    if (field.type === 'checkbox' || field.type === 'radio') {
        return field.checked !== field.defaultChecked;
    }
    if (field.tagName === 'SELECT') {
        const options = Array.from(field.options);
        // Ohne `selected` im HTML wählt der Browser bei Einfachauswahl den ersten Eintrag.
        const implicit = !field.multiple && !options.some((option) => option.defaultSelected);

        return options.some((option, index) => option.selected !== (implicit ? index === 0 : option.defaultSelected));
    }

    return field.value !== field.defaultValue;
}

/** Füllt der Nutzer gerade ein Formular aus: Feld im Fokus oder ein Feld geändert. */
export function isFormBusy(activeElement, fields) {
    return isField(activeElement) || Array.from(fields).some((field) => isField(field) && isChanged(field));
}

/** Gemeinsam für alle Countdowns einer Seite: laufen mehrere zugleich ab, wird nur einmal geladen. */
export function createReloader(reload) {
    let done = false;

    return () => {
        if (!done) {
            done = true;
            reload();
        }
    };
}

/**
 * Ein Countdown. Rechnet bei jedem `tick()` aus der Endzeit, ein gedrosselter Timer verfälscht nichts.
 * Liefert der Server schon 0, wird nie neu geladen, sonst entstünde eine Schleife.
 * `tick()` gibt `true` zurück, solange weitere Aufrufe nötig sind.
 */
export function createCountdown({ seconds, now, render, isBusy, reload }) {
    const end = now() + seconds * 1000;
    let finished = false;

    return {
        tick() {
            if (finished) {
                return false;
            }
            const left = secondsLeft(end, now());
            if (left > 0) {
                render(formatDuration(left));

                return true;
            }
            finished = true;
            render('fertig');
            if (seconds > 0 && !isBusy()) {
                reload();
            }

            return false;
        },
    };
}
