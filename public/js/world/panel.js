/**
 * Panels of the world map whose HTML the server renders with Twig (templates/v2/game/world/<panel>/).
 * A panel fragment holds one element per slot: <div data-slot="tabs">, <div data-slot="content">, ...; their
 * children replace the children of the slot elements given to createPanel(), and a slot the fragment leaves out is
 * emptied. Buttons work through their data-action attribute, handled by the panel's actions.
 * The content slot's data attributes are available as panel.data after every load.
 */
function createPanel(options) {
    const modal = options.modal;
    const slots = options.slots;
    const actions = options.actions || {};

    const panel = {
        url: null,
        data: {},

        show: function (url) {
            bootstrap.Modal.getOrCreateInstance(modal).show();
            return panel.load(url);
        },

        load: async function (url) {
            panel.url = url;
            showMessage(options.loadingText || 'Loading...', '');

            try {
                const response = await fetch(url);
                // An error or an expired session gets JSON (the fetch() wrapper also redirects to the login page)
                if ((response.headers.get('Content-Type') || '').includes('application/json')) {
                    const result = await response.json();
                    showMessage(result.message || options.errorText || 'Failed to load data', 'text-negative');
                    return;
                }

                render(await response.text());
            } catch (error) {
                console.error('Error loading panel ' + url + ':', error);
                showMessage(options.errorText || 'Failed to load data', 'text-negative');
            }
        },

        reload: function () {
            return panel.load(panel.url);
        },

        /**
         * Sends a JSON action; the button is disabled while it runs
         */
        post: async function (button, url, data, onSuccess, method) {
            if (button) button.disabled = true;
            try {
                const response = await fetch(url, {
                    method: method || 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(data || {})
                });
                const result = await response.json();

                if (result.success) {
                    if (result.message) showNotification(result.message, 'success');
                    ResourceTicker.refresh();
                    if (onSuccess) onSuccess(result);
                } else {
                    showNotification(result.message || 'Action failed', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('An error occurred', 'error');
            } finally {
                if (button) button.disabled = false;
            }
        }
    };

    /**
     * The HTML comes from Twig, which escapes every value; a template element keeps scripts inert
     */
    function render(fragmentHtml) {
        const template = document.createElement('template');
        template.innerHTML = fragmentHtml;

        for (const name in slots) {
            const source = template.content.querySelector('[data-slot="' + name + '"]');
            slots[name].replaceChildren(...(source ? source.childNodes : []));
            if (name === 'content') {
                panel.data = source ? Object.assign({}, source.dataset) : {};
            }
        }

        showLocalTimes(modal);
        if (options.onRender) options.onRender(panel);
    }

    function showMessage(text, className) {
        for (const name in slots) {
            if (name !== 'content' && name !== 'tabs') slots[name].replaceChildren();
        }
        const message = document.createElement('div');
        message.className = ('build-loading ' + className).trim();
        message.textContent = text;
        slots.content.replaceChildren(message);
    }

    modal.addEventListener('click', function (event) {
        const target = event.target.closest('[data-action]');
        if (!target || !modal.contains(target) || !actions[target.dataset.action]) return;

        event.preventDefault();
        actions[target.dataset.action](target, panel);
    });

    return panel;
}

/**
 * Shows <time data-timestamp="..."> elements in the player's local time
 */
function showLocalTimes(element) {
    element.querySelectorAll('time[data-timestamp]').forEach(function (time) {
        time.textContent = new Date(parseInt(time.dataset.timestamp, 10) * 1000).toLocaleString();
    });
}

/**
 * The value of a required input, or null after showing the browser's message when it's invalid
 */
function getValidValue(input) {
    input.value = input.value.trim();
    if (!input.checkValidity()) {
        input.reportValidity();
        return null;
    }
    return input.value;
}
