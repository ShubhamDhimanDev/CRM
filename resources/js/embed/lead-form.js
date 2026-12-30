/**
 * Draws a CRM form on a client's website and sends it to the CRM (DES-0007
 * "Lead capture", #2). `FormCaptureController::embed` serves this file as it
 * is, followed by a call with the form's definition, so it is not bundled:
 * plain JavaScript for the browsers of the website's visitors, no imports.
 *
 * Texts are set with `textContent` and styles through the DOM, so nothing in
 * the definition can become markup and a strict page needs no exception for
 * inline styles. The look comes from the website; the `crm-form` classes are
 * there to style.
 *
 * When the CRM keeps unfinished forms, the visitor is asked first with a box
 * that starts empty (DES-0021, #4). Nothing leaves the page before they tick
 * it; what they typed is then sent when they leave without sending the form.
 *
 * With a product finder (DES-0032, #3) visitors look for products above the
 * form. What they chose and looked for goes along with the form.
 */
// eslint-disable-next-line no-unused-vars
function crmLeadForm(form, script) {
    'use strict';

    const element = (tag, properties, children) => {
        const node = Object.assign(document.createElement(tag), properties);
        (children || []).forEach((child) => node.append(child));

        return node;
    };

    /** The place marked for the form, else right after the script. */
    const findPlace = () => {
        const marked = document.querySelector(
            '[data-crm-form="' + form.key + '"]:not([data-crm-ready])',
        );

        if (marked) {
            return marked;
        }

        if (!script || !document.body || !document.body.contains(script)) {
            return null;
        }

        const place = element('div');
        script.after(place);

        return place;
    };

    const addInput = (field, id) => {
        const shared = { id, name: field.name, required: field.required };

        if (field.input === 'textarea') {
            return element('textarea', { ...shared, rows: 5 });
        }

        if (field.input === 'select') {
            return element('select', shared, [
                element('option', {
                    value: '',
                    textContent: form.texts.choose,
                }),
                ...field.options.map((option) =>
                    element('option', {
                        value: option.value,
                        textContent: option.label,
                    }),
                ),
            ]);
        }

        const types = ['email', 'tel', 'date', 'number'];

        return element('input', {
            ...shared,
            type: types.includes(field.input) ? field.input : 'text',
            step: field.input === 'number' ? 'any' : '',
        });
    };

    const choice = (type, name, value, label, required) =>
        element('label', { className: 'crm-form-choice' }, [
            element('input', { type, name, value, required }),
            ' ' + label,
        ]);

    const addField = (field, index) => {
        const label = field.required ? field.label + ' *' : field.label;
        let row;

        if (field.input === 'checkbox') {
            row = element('div', {}, [
                choice('checkbox', field.name, '1', label, field.required),
            ]);
        } else if (field.input === 'multi-select') {
            row = element('fieldset', {}, [
                element('legend', { textContent: label }),
                ...field.options.map((option) =>
                    choice(
                        'checkbox',
                        field.name + '[]',
                        option.value,
                        option.label,
                        false,
                    ),
                ),
            ]);
        } else {
            const id = 'crm-form-' + form.key + '-' + index;
            const input = addInput(field, id);
            input.setAttribute('autocomplete', field.autocomplete);
            input.style.cssText =
                'display:block;width:100%;box-sizing:border-box';
            row = element('div', {}, [
                element('label', { htmlFor: id, textContent: label }),
                input,
            ]);
        }

        row.className = 'crm-form-field';
        row.style.marginBottom = '1em';

        return row;
    };

    /** People never see this field; bots fill it in. */
    const addTrap = () => {
        const trap = element('div', { ariaHidden: 'true' }, [
            element('input', {
                type: 'text',
                name: form.honeypot,
                tabIndex: -1,
                autocomplete: 'off',
            }),
        ]);
        trap.style.cssText =
            'position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden';

        return trap;
    };

    const captchaProviders = {
        turnstile: {
            global: 'turnstile',
            url: 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
        },
        recaptcha: {
            global: 'grecaptcha',
            url: 'https://www.google.com/recaptcha/api.js?render=explicit',
        },
    };

    /** Shows the widget and returns what resets it; its answer works once. */
    const addCaptcha = (holder) => {
        const provider =
            form.captcha && captchaProviders[form.captcha.provider];

        if (!provider) {
            return () => {};
        }

        let widget;
        const isReady = () =>
            window[provider.global] &&
            typeof window[provider.global].render === 'function';
        const show = () => {
            widget = window[provider.global].render(holder, {
                sitekey: form.captcha.siteKey,
            });
        };

        if (isReady()) {
            show();
        } else {
            document.head.append(
                element('script', { src: provider.url, async: true }),
            );
            const waiting = setInterval(() => {
                if (isReady()) {
                    clearInterval(waiting);
                    show();
                }
            }, 100);
        }

        return () => {
            if (widget !== undefined) {
                window[provider.global].reset(widget);
            }
        };
    };

    /**
     * The box that asks whether an unfinished form may be kept, and what sends
     * it. `isOpen` says whether the visitor may still send the form.
     */
    const addUnfinished = (isOpen) => {
        const box = element('input', { type: 'checkbox' });
        const row = element(
            'label',
            { className: 'crm-form-choice crm-form-consent' },
            [box, ' ' + form.unfinished.consent],
        );
        row.style.display = 'block';
        row.style.marginBottom = '1em';

        const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (n) =>
            n.toString(16).padStart(2, '0'),
        ).join('');
        let sent = '';

        const send = (data, consent) => {
            data.append(form.unfinished.draftField, id);
            data.append(form.unfinished.consentField, consent);

            void fetch(form.unfinished.url, {
                method: 'POST',
                body: data,
                credentials: 'omit',
                // The page may be gone before the answer comes.
                keepalive: true,
            }).catch(() => {});
        };

        const leave = () => {
            const node = box.form;

            if (!node || !box.checked || !isOpen()) {
                return;
            }

            const canBeReached = [
                ...node.querySelectorAll('[type="email"], [type="tel"]'),
            ].some((input) => input.value.trim() && input.checkValidity());
            const data = formData(node);
            const typed = data.toString();

            if (canBeReached && typed !== sent) {
                sent = typed;
                send(data, '1');
            }
        };

        // Phones often end a page without `pagehide`, after hiding it.
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                leave();
            }
        });
        window.addEventListener('pagehide', leave);

        box.addEventListener('change', () => {
            if (!box.checked && sent) {
                sent = '';
                send(new URLSearchParams(), '0');
            }
        });

        return {
            row,
            /** Names the draft in the form that is sent, which replaces it. */
            addTo: (data) => {
                if (sent) {
                    data.append(form.unfinished.draftField, id);
                }
            },
        };
    };

    /**
     * The product finder: `search` goes above the form, `chosen` in it. Each
     * choice narrows what the other lists offer.
     */
    const addFinder = () => {
        const { texts, names, fields } = form.finder;
        const chosen = new Map();
        const id = 'crm-finder-' + form.key;
        let request = null;
        let timer;

        const row = (label, input, inputId) => {
            input.id = inputId;
            input.style.cssText =
                'display:block;width:100%;box-sizing:border-box';
            const node = element('div', { className: 'crm-form-field' }, [
                element('label', { htmlFor: inputId, textContent: label }),
                input,
            ]);
            node.style.cssText = 'flex:1 1 12em;min-width:0';

            return node;
        };

        const offer = (select, options) => {
            const value = select.value;
            const offered = options.some((option) => option.value === value);
            const nodes = [
                element('option', { value: '', textContent: texts.any }),
                ...options.map((option) =>
                    element('option', {
                        value: option.value,
                        textContent: option.label,
                    }),
                ),
            ];

            // What the visitor chose stays, also when nothing has it any more.
            if (value && !offered) {
                nodes.push(
                    element('option', {
                        value,
                        textContent: select.selectedOptions[0].textContent,
                    }),
                );
            }

            select.replaceChildren(...nodes);
            select.value = value;
        };

        const selects = fields.map((field) => {
            const select = element('select', { autocomplete: 'off' });
            offer(select, field.options);

            return select;
        });
        const words = element('input', {
            type: 'search',
            autocomplete: 'off',
            maxLength: 100,
        });

        const status = element('p', { className: 'crm-finder-status' });
        status.setAttribute('role', 'status');
        const results = element('ul', { className: 'crm-finder-results' });
        results.style.cssText =
            'list-style:none;margin:0 0 1em;padding:0;display:grid;gap:.75em;grid-template-columns:repeat(auto-fill,minmax(min(100%,14em),1fr))';
        const list = element('ul', { className: 'crm-finder-chosen-list' });
        list.style.cssText = 'margin:.25em 0 0;padding-left:1.25em';
        const chosenNode = element(
            'div',
            { className: 'crm-finder-chosen', hidden: true },
            [element('span', { textContent: texts.chosenList }), list],
        );
        chosenNode.style.marginBottom = '1em';

        const showButton = (button, product) => {
            const isChosen = chosen.has(product.id);
            button.textContent = isChosen ? texts.chosen : texts.choose;
            button.setAttribute('aria-pressed', String(isChosen));
            button.setAttribute(
                'aria-label',
                button.textContent + ': ' + product.name,
            );
        };

        let shown = [];

        const showChosen = () => {
            shown.forEach(([button, product]) => showButton(button, product));
            chosenNode.hidden = chosen.size === 0;
            list.replaceChildren(
                ...Array.from(chosen, ([productId, name]) => {
                    const remove = element('button', {
                        type: 'button',
                        className: 'crm-finder-remove',
                        textContent: texts.remove,
                    });
                    remove.setAttribute(
                        'aria-label',
                        texts.remove + ': ' + name,
                    );
                    remove.addEventListener('click', () => {
                        chosen.delete(productId);
                        showChosen();
                    });

                    return element('li', {}, [name + ' ', remove]);
                }),
            );
        };

        const showProduct = (product) => {
            const button = element('button', {
                type: 'button',
                className: 'crm-finder-choose',
            });
            button.addEventListener('click', () => {
                if (chosen.has(product.id)) {
                    chosen.delete(product.id);
                } else if (chosen.size < form.finder.maxProducts) {
                    chosen.set(product.id, product.name);
                }

                showChosen();
            });
            shown.push([button, product]);
            showButton(button, product);

            const line = (className, text) => {
                const node = element('div', { className, textContent: text });
                node.style.marginBottom = '.25em';

                return node;
            };
            const name = line('crm-finder-name', product.name);
            name.style.fontWeight = 'bold';
            const card = element('li', { className: 'crm-finder-product' }, [
                name,
                ...(product.details
                    ? [line('crm-finder-details', product.details)]
                    : []),
                ...(product.price
                    ? [line('crm-finder-price', product.price)]
                    : []),
                button,
            ]);
            card.style.cssText =
                'border:1px solid rgba(128,128,128,.4);border-radius:.5em;padding:.75em;overflow-wrap:anywhere';

            return card;
        };

        const show = (products, text) => {
            shown = [];
            results.replaceChildren(...products.map(showProduct));
            status.textContent = text;
        };

        /** What the visitor looks for, under the names the CRM reads. */
        const addSearch = (data) => {
            fields.forEach((field, index) => {
                if (selects[index].value) {
                    data.append(
                        names.search + '[' + field.key + ']',
                        selects[index].value,
                    );
                }
            });

            if (words.value.trim().length >= form.finder.minWords) {
                data.append(names.words, words.value.trim());
            }

            return data;
        };

        const find = () => {
            clearTimeout(timer);

            if (request) {
                request.abort();
                request = null;
            }

            const query = addSearch(new URLSearchParams()).toString();

            if (!query) {
                fields.forEach((field, index) =>
                    offer(selects[index], field.options),
                );
                show([], '');

                return;
            }

            const current = new AbortController();
            request = current;

            void fetch(form.finder.url + '?' + query, {
                headers: { Accept: 'application/json' },
                credentials: 'omit',
                signal: current.signal,
            })
                .then((response) =>
                    response.ok ? response.json() : Promise.reject(response),
                )
                .then((found) => {
                    if (request !== current) {
                        return;
                    }

                    fields.forEach((field, index) =>
                        offer(selects[index], found.choices[field.key] || []),
                    );

                    const text =
                        found.total === 0
                            ? texts.none
                            : found.total === 1
                              ? texts.one
                              : found.total > found.products.length
                                ? texts.more
                                : texts.many;
                    show(
                        found.products,
                        text.replace(':count', String(found.total)),
                    );
                })
                .catch(() => {
                    if (request === current) {
                        show([], texts.error);
                    }
                });
        };

        selects.forEach((select) => select.addEventListener('change', find));
        words.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(find, 400);
        });
        words.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                find();
            }
        });

        const inputs = element('div', { className: 'crm-finder-inputs' }, [
            ...fields.map((field, index) =>
                row(field.label, selects[index], id + '-' + index),
            ),
            row(texts.words, words, id + '-words'),
        ]);
        inputs.style.cssText =
            'display:flex;flex-wrap:wrap;gap:1em;margin-bottom:1em';
        const search = element('div', { className: 'crm-finder' }, [
            inputs,
            status,
            results,
        ]);
        search.setAttribute('role', 'search');
        search.setAttribute('aria-label', texts.title);

        return {
            search,
            chosen: chosenNode,
            addTo: (data) => {
                addSearch(data);
                chosen.forEach((name, productId) =>
                    data.append(names.products + '[]', String(productId)),
                );
            },
        };
    };

    const finder = form.finder ? addFinder() : null;

    /** What the visitor filled in and how they arrived. */
    const formData = (node) => {
        const data = new URLSearchParams(new FormData(node));

        if (finder) {
            finder.addTo(data);
        }

        data.append('landing_page', window.location.href);
        data.append('referrer', document.referrer);

        return data;
    };

    const draw = () => {
        const place = findPlace();

        if (!place || form.fields.length === 0) {
            return;
        }

        place.setAttribute('data-crm-ready', '');

        const captcha = element('div', { className: 'crm-form-captcha' });
        const problem = element('p', { className: 'crm-form-error' });
        problem.setAttribute('role', 'alert');
        const button = element('button', {
            type: 'submit',
            className: 'crm-form-submit',
            textContent: form.texts.submit,
        });
        let isSent = false;
        const unfinished = form.unfinished
            ? addUnfinished(() => !isSent && !button.disabled)
            : null;
        const node = element('form', { className: 'crm-form' }, [
            ...(finder ? [finder.chosen] : []),
            ...form.fields.map(addField),
            addTrap(),
            ...(unfinished ? [unfinished.row] : []),
            captcha,
            problem,
            button,
        ]);

        node.addEventListener('submit', (event) => {
            event.preventDefault();

            if (button.disabled) {
                return;
            }

            const data = formData(node);

            if (unfinished) {
                unfinished.addTo(data);
            }

            problem.textContent = '';
            button.disabled = true;
            button.textContent = form.texts.sending;

            void fetch(form.url, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
                credentials: 'omit',
            })
                .then((response) =>
                    response
                        .json()
                        .catch(() => ({}))
                        .then((answer) => ({ ok: response.ok, answer })),
                )
                .catch(() => ({ ok: false, answer: {} }))
                .then(({ ok, answer }) => {
                    isSent = ok;

                    if (ok && form.successUrl) {
                        window.location.assign(form.successUrl);

                        return;
                    }

                    if (ok) {
                        const thanks = element('p', {
                            className: 'crm-form-success',
                            textContent: answer.message || '',
                            tabIndex: -1,
                        });
                        thanks.setAttribute('role', 'status');
                        node.replaceWith(thanks);

                        if (finder) {
                            finder.search.remove();
                        }

                        thanks.focus();

                        return;
                    }

                    problem.textContent = answer.message || form.texts.error;
                    button.disabled = false;
                    button.textContent = form.texts.submit;
                    resetCaptcha();
                });
        });

        place.append(...(finder ? [finder.search] : []), node);
        const resetCaptcha = addCaptcha(captcha);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', draw);
    } else {
        draw();
    }
}
