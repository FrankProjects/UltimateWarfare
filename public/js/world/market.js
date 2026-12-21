/**
 * Market modal logic.
 * The server renders the panel with Twig (MarketController::panelApi(), templates/v2/game/world/market/), loaded by
 * panel.js; buy, sell, cancel and new orders are JSON POSTs.
 */
(function () {
    const PANEL_URL = '/game/api/market/panel/';

    function show() {
        panel.show(PANEL_URL + 'buy');
    }

    const actions = {
        'tab': function (target) {
            panel.load(PANEL_URL + target.dataset.tab);
        },
        'order': function (target) {
            const url = '/game/api/market/' + target.dataset.orderAction + '/' + parseInt(target.dataset.id, 10);
            panel.post(target, url, {}, panel.reload);
        },
        'place-order': function (target) {
            const amount = getValidValue(document.getElementById('marketOrderAmount'));
            if (amount === null) return;
            const price = getValidValue(document.getElementById('marketOrderPrice'));
            if (price === null) return;

            panel.post(target, '/game/api/market/create-order', {
                type: document.getElementById('marketOrderType').value,
                resource: document.getElementById('marketOrderResource').value,
                amount: parseInt(amount, 10),
                price: parseInt(price, 10)
            }, function () {
                panel.load(PANEL_URL + 'orders');
            });
        }
    };

    const panel = createPanel({
        modal: document.getElementById('marketModal'),
        slots: {
            tabs: document.getElementById('marketTabs'),
            content: document.getElementById('marketContainer')
        },
        loadingText: 'Loading market data...',
        errorText: 'Failed to load market data',
        actions: actions
    });

    window.WorldMarket = {
        show: show
    };
})();
