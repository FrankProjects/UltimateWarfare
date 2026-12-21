/**
 * Federation modal logic.
 * The server renders the panel with Twig (FederationController::panelApi(), templates/v2/game/world/federation/),
 * so this file builds no HTML from data: it loads the panel and handles the buttons by their data-action attribute.
 */
(function () {
    const PANEL_URL = '/game/api/federation/panel/';

    let bankMode = 'deposit';

    function show() {
        bankMode = 'deposit';
        panel.show(PANEL_URL);
    }

    function reloadTab() {
        panel.load(PANEL_URL + (panel.data.tab || ''));
    }

    function applyBankMode() {
        const container = document.getElementById('federationContainer');
        const submit = container.querySelector('[data-action="bank-submit"]');
        if (!submit) return;

        // A player who can't withdraw has no Withdraw button
        if (!container.querySelector('[data-action="bank-mode"][data-mode="' + bankMode + '"]')) {
            bankMode = 'deposit';
        }
        submit.textContent = bankMode === 'deposit' ? 'Deposit' : 'Withdraw';
    }

    function getResourceAmounts() {
        const amounts = {};
        document.getElementById('federationContainer').querySelectorAll('input[data-resource]').forEach(function (input) {
            if (input.value && parseInt(input.value, 10) > 0) {
                amounts[input.dataset.resource] = input.value;
            }
        });
        return amounts;
    }

    function doPost(button, url, data, onSuccess) {
        return panel.post(button, url, data, onSuccess);
    }

    function loadPanel(url) {
        return panel.load(url);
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
            const name = getValidValue(document.getElementById('fedCreateName'));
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
            const name = getValidValue(document.getElementById('fedNewName'));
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

    const panel = createPanel({
        modal: document.getElementById('federationModal'),
        slots: {
            tabs: document.getElementById('federationTabs'),
            content: document.getElementById('federationContainer')
        },
        loadingText: 'Loading federation data...',
        errorText: 'Failed to load federation data',
        actions: actions,
        onRender: applyBankMode
    });

    window.WorldFederation = {
        show: show
    };
})();
