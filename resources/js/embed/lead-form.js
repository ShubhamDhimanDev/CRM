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
        const node = element('form', { className: 'crm-form' }, [
            ...form.fields.map(addField),
            addTrap(),
            captcha,
            problem,
            button,
        ]);

        node.addEventListener('submit', (event) => {
            event.preventDefault();

            if (button.disabled) {
                return;
            }

            const data = new URLSearchParams(new FormData(node));
            data.append('landing_page', window.location.href);
            data.append('referrer', document.referrer);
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
                        thanks.focus();

                        return;
                    }

                    problem.textContent = answer.message || form.texts.error;
                    button.disabled = false;
                    button.textContent = form.texts.submit;
                    resetCaptcha();
                });
        });

        place.append(node);
        const resetCaptcha = addCaptcha(captcha);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', draw);
    } else {
        draw();
    }
}
