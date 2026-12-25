// T-334: Gestelltes DOM für die Tests von remember.js und seinem Controller. Kein Test.

/** Wie `sessionStorage`: Werte sind Texte, unbekannte Schlüssel ergeben `null`. */
export function fakeStorage() {
    const values = new Map();

    return {
        values,
        getItem: (key) => (values.has(key) ? values.get(key) : null),
        setItem: (key, value) => values.set(key, String(value)),
    };
}

export const details = (id, open = false) => ({ tagName: 'DETAILS', id, open });

/** Einfachauswahl wie im Browser: ohne `selected` im HTML ist der erste Eintrag gewählt. */
function select(values) {
    const options = values.map((value, index) => ({ value, selected: index === 0, defaultSelected: false }));

    return {
        tagName: 'SELECT',
        type: 'select-one',
        name: 'resource',
        multiple: false,
        options,
        get value() {
            return options.find((option) => option.selected)?.value ?? '';
        },
        set value(value) {
            options.forEach((option) => { option.selected = option.value === value; });
        },
    };
}

function button(value) {
    const attributes = new Map();

    return {
        name: 'action',
        value,
        attributes,
        setAttribute: (name, content) => attributes.set(name, content),
        removeAttribute: (name) => attributes.delete(name),
        hasAttribute: (name) => attributes.has(name),
    };
}

/** Ein Ladeformular wie in `fleet/_planet.html.twig`. */
export function cargoForm(shipId, resources) {
    const form = {
        dataset: { cargoForm: shipId },
        resource: select(resources),
        buttons: [button('load'), button('unload')],
        requested: [],
        requestSubmit: (submitter) => form.requested.push(submitter),
        querySelector: (selector) => (selector === 'select[name="resource"]' ? form.resource : null),
        querySelectorAll: (selector) => (selector === 'button[name="action"]' ? form.buttons : []),
    };
    const field = (element) => Object.assign(element, { form, closest: () => form });
    field(form.resource);
    form.amount = field({ tagName: 'INPUT', type: 'number', name: 'amount', value: '', defaultValue: '' });

    return form;
}

export function page({ sections = [], forms = [] } = {}) {
    return {
        querySelectorAll: (selector) => {
            if (selector === 'details[id]') return sections.filter((section) => section.id);
            if (selector === 'form[data-cargo-form]') return forms;

            return [];
        },
    };
}

export const marked = (form) => form.buttons.filter((b) => b.attributes.has('data-last-action')).map((b) => b.value);
