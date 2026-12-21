/**
 * Federation modal logic.
 * The server renders the panel with Twig (FederationController::panelApi(), templates/v2/game/world/federation/),
 * so this file builds no HTML from data: it loads the panel and handles the buttons by their data-action attribute.
 */
(function () {
    const federationModal = document.getElementById('federationModal');
    const federationTabs = document.getElementById('federationTabs');
    const federationContainer = document.getElementById('federationContainer');

    const PANEL_URL = '/game/api/federation/panel/';

    let currentTab = '';
    let bankMode = 'deposit';

    function show() {
        bootstrap.Modal.getOrCreateInstance(federationModal).show();
        currentTab = '';
        bankMode = 'deposit';
        loadPanel(PANEL_URL);
    }

    function reloadTab() {
        loadPanel(PANEL_URL + currentTab);
    }

    async function loadPanel(url) {
        federationContainer.innerHTML = '<div class="build-loading">Loading federation data...</div>';

        try {
            const response = await fetch(url);
            // An expired session gets JSON from the fetch() wrapper, which also redirects to the login page
            if ((response.headers.get('Content-Type') || '').includes('application/json')) {
                const result = await response.json();
                showPanelError(result.message || 'Failed to load federation data');
                return;
            }

            renderPanel(await response.text());
        } catch (error) {
            console.error('Error loading federation panel:', error);
            showPanelError('Failed to load federation data');
        }
    }

    /**
     * The panel HTML comes from Twig, which escapes every value; a template element keeps scripts inert
     */
    function renderPanel(html) {
        const template = document.createElement('template');
        template.innerHTML = html;

        const tabs = template.content.querySelector('[data-role="federation-tabs"]');
        const content = template.content.querySelector('[data-role="federation-content"]');

        federationTabs.replaceChildren(...(tabs ? tabs.childNodes : []));
        federationContainer.replaceChildren(...(content ? content.childNodes : []));
        currentTab = content ? content.dataset.tab : '';

        showLocalTimes();
        applyBankMode();
    }

    function showPanelError(message) {
        const error = document.createElement('div');
        error.className = 'build-loading text-negative';
        error.textContent = message;
        federationContainer.replaceChildren(error);
    }

    function showLocalTimes() {
        federationContainer.querySelectorAll('time[data-timestamp]').forEach(function (time) {
            time.textContent = new Date(parseInt(time.dataset.timestamp, 10) * 1000).toLocaleString();
        });
    }

    function applyBankMode() {
        const submit = federationContainer.querySelector('[data-action="bank-submit"]');
        if (!submit) return;

        // A player who can't withdraw has no Withdraw button
        if (!federationContainer.querySelector('[data-action="bank-mode"][data-mode="' + bankMode + '"]')) {
            bankMode = 'deposit';
        }
        submit.textContent = bankMode === 'deposit' ? 'Deposit' : 'Withdraw';
    }

    function getResourceAmounts() {
        const amounts = {};
        federationContainer.querySelectorAll('input[data-resource]').forEach(function (input) {
            if (input.value && parseInt(input.value, 10) > 0) {
                amounts[input.dataset.resource] = input.value;
            }
        });
        return amounts;
    }

    /**
     * The value of a required input, or null after showing the browser's message when it's invalid
     */
    function getValidValue(id) {
        const input = document.getElementById(id);
        input.value = input.value.trim();
        if (!input.checkValidity()) {
            input.reportValidity();
            return null;
        }
        return input.value;
    }

    const actions = {
        'tab': function (target) {
            loadPanel(PANEL_URL + target.dataset.tab);
        },
        'view-federation': function (target) {
            loadPanel(PANEL_URL + 'federation/' + parseInt(target.dataset.id, 10));
        },
        'apply': function (target) {
            const text = document.getElementById('fedApplicationText').value.trim();
            if (text === '') {
                showNotification('Please write an application message', 'error');
                return;
            }
            doPost(target, '/game/api/federation/apply/' + parseInt(target.dataset.id, 10), { application: text }, function () {
                loadPanel(PANEL_URL + 'federations');
            });
        },
        'create': function (target) {
            const name = getValidValue('fedCreateName');
            if (name === null) return;
            doPost(target, '/game/api/federation/create', { name: name }, function () {
                loadPanel(PANEL_URL);
            });
        },
        'leave': function (target) {
            showConfirm('Are you sure you want to leave the federation?', function () {
                doPost(target, '/game/api/federation/leave', {}, function () {
                    loadPanel(PANEL_URL);
                });
            }, { title: 'Leave Federation', confirmText: 'Leave' });
        },
        'kick': function (target) {
            showConfirm('Are you sure you want to kick this player?', function () {
                doPost(target, '/game/api/federation/kick/' + parseInt(target.dataset.id, 10), {}, reloadTab);
            }, { title: 'Kick Player', confirmText: 'Kick' });
        },
        'bank-mode': function (target) {
            bankMode = target.dataset.mode;
            applyBankMode();
        },
        'bank-submit': function (target) {
            const url = bankMode === 'deposit' ? '/game/api/federation/bank/deposit' : '/game/api/federation/bank/withdraw';
            doPost(target, url, { resources: getResourceAmounts() }, reloadTab);
        },
        'send-aid': function (target) {
            const playerId = parseInt(document.getElementById('fedAidPlayer').value, 10);
            doPost(target, '/game/api/federation/send-aid', { playerId: playerId, resources: getResourceAmounts() }, reloadTab);
        },
        'change-name': function (target) {
            const name = getValidValue('fedNewName');
            if (name === null) return;
            doPost(target, '/game/api/federation/change-name', { name: name }, reloadTab);
        },
        'update-message': function (target) {
            const message = document.getElementById('fedNewMessage').value;
            doPost(target, '/game/api/federation/update-message', { message: message }, reloadTab);
        },
        'change-role': function (target) {
            const playerId = parseInt(document.getElementById('fedRolePlayer').value, 10);
            const role = parseInt(document.getElementById('fedRoleRank').value, 10);
            const changeRole = function () {
                // Handing over the federation makes this player a Staff General, who has fewer tabs
                doPost(target, '/game/api/federation/change-role', { playerId: playerId, role: role }, role === 10 ? function () {
                    loadPanel(PANEL_URL);
                } : reloadTab);
            };

            if (role === 10) {
                showConfirm(target.dataset.confirmOwner, changeRole, { title: 'Change Federation Owner', confirmText: 'Accept' });
                return;
            }
            changeRole();
        },
        'remove': function (target) {
            showConfirm('Are you sure you want to DELETE this federation? This cannot be undone!', function () {
                doPost(target, '/game/api/federation/remove', {}, function () {
                    loadPanel(PANEL_URL);
                });
            }, { title: 'Delete Federation', confirmText: 'Delete' });
        },
        'accept': function (target) {
            doPost(target, '/game/api/federation/application/accept/' + parseInt(target.dataset.id, 10), {}, reloadTab);
        },
        'reject': function (target) {
            doPost(target, '/game/api/federation/application/reject/' + parseInt(target.dataset.id, 10), {}, reloadTab);
        }
    };

    federationModal.addEventListener('click', function (event) {
        const target = event.target.closest('[data-action]');
        if (!target || !federationModal.contains(target) || !actions[target.dataset.action]) return;

        event.preventDefault();
        actions[target.dataset.action](target);
    });

    // ===== Helper: POST request; the button is disabled while it runs =====
    async function doPost(button, url, data, onSuccess) {
        button.disabled = true;
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            });
            const result = await response.json();

            if (result.success) {
                showNotification(result.message, 'success');
                ResourceTicker.refresh();
                if (onSuccess) onSuccess();
            } else {
                showNotification(result.message || 'Action failed', 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            showNotification('An error occurred', 'error');
        } finally {
            button.disabled = false;
        }
    }

    window.WorldFederation = {
        show: show
    };
})();
