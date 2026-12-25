/*
 * T-334: Aufklapp-Bereiche und Ladeformular merken. Ohne Stimulus, damit `node --test` es prüfen kann.
 * Gemerkt wird je Seite im `sessionStorage`. Ohne Speicher bleibt die Seite, wie der Server sie liefert.
 */

/**
 * Speicher einer Seite. `getStorage` statt des Speichers selbst: schon der Zugriff auf
 * `window.sessionStorage` kann werfen.
 */
export function createMemory(getStorage, page) {
    const key = (name) => `bsg:${page}:${name}`;

    return {
        read(name) {
            try {
                return getStorage().getItem(key(name));
            } catch {
                return null;
            }
        },
        write(name, value) {
            try {
                getStorage().setItem(key(name), value);
            } catch {
                // Gesperrt oder voll: dann wird eben nichts gemerkt.
            }
        },
    };
}

const detailsName = (details) => `open:${details.id}`;
const resourceName = (form) => `resource:${form.dataset.cargoForm}`;
const actionName = (form) => `action:${form.dataset.cargoForm}`;
const resourceField = (form) => form.querySelector('select[name="resource"]');
const actionButtons = (form) => Array.from(form.querySelectorAll('button[name="action"]'));

/**
 * Setzt auch `defaultSelected`: die wiederhergestellte Ware ist keine Eingabe des Nutzers,
 * sonst hielte `isFormBusy()` das Neuladen durch den Countdown dauerhaft an.
 */
function restoreChoice(select, value) {
    const options = Array.from(select.options);
    if (!options.some((option) => option.value === value)) {
        return;
    }
    options.forEach((option) => {
        option.defaultSelected = option.value === value;
    });
    select.value = value;
}

function markAction(form, value) {
    actionButtons(form).forEach((button) => {
        if (button.value === value) {
            button.setAttribute('data-last-action', '');
            button.setAttribute('aria-description', 'Zuletzt benutzt');
        } else {
            button.removeAttribute('data-last-action');
            button.removeAttribute('aria-description');
        }
    });
}

export function restore(root, memory) {
    root.querySelectorAll('details[id]').forEach((details) => {
        const state = memory.read(detailsName(details));
        if (state !== null) {
            details.open = state === '1';
        }
    });
    root.querySelectorAll('form[data-cargo-form]').forEach((form) => {
        const select = resourceField(form);
        const resource = memory.read(resourceName(form));
        if (select && resource !== null) {
            restoreChoice(select, resource);
        }
        markAction(form, memory.read(actionName(form)));
    });
}

/** `toggle` eines Aufklapp-Bereichs. */
export function rememberToggle(element, memory) {
    if (element.tagName === 'DETAILS' && element.id) {
        memory.write(detailsName(element), element.open ? '1' : '0');
    }
}

/** `change` im Ladeformular. */
export function rememberChoice(field, memory) {
    const form = field.closest('form[data-cargo-form]');
    if (form && field.name === 'resource') {
        memory.write(resourceName(form), field.value);
    }
}

/** `submit` des Ladeformulars: merkt auch die nie angefasste erste Ware und die Aktion. */
export function rememberSubmit(form, submitter, memory) {
    if (!form.dataset.cargoForm) {
        return;
    }
    const select = resourceField(form);
    if (select) {
        memory.write(resourceName(form), select.value);
    }
    if (submitter?.name === 'action') {
        memory.write(actionName(form), submitter.value);
    }
}

/** Enter in der Menge nähme sonst immer den ersten Knopf. Liefert den Knopf der letzten Aktion oder `null`. */
export function enterSubmitter(event) {
    if (event.key !== 'Enter' || event.target.name !== 'amount') {
        return null;
    }
    const form = event.target.closest('form[data-cargo-form]');

    return (form && actionButtons(form).find((button) => button.hasAttribute('data-last-action'))) || null;
}
