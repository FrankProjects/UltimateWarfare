/**
 * Statistics modal logic (overview, income, army, infrastructure).
 * The server renders the panel with Twig (StatisticsController::statisticsApi()), loaded by panel.js.
 */
(function () {
    const PANEL_URL = '/game/api/statistics?tab=';

    const panel = createPanel({
        modal: document.getElementById('statisticsModal'),
        slots: {
            tabs: document.getElementById('statisticsTabs'),
            content: document.getElementById('statisticsContainer')
        },
        loadingText: 'Loading statistics...',
        errorText: 'Failed to load statistics',
        actions: {
            'tab': function (target) {
                panel.load(PANEL_URL + encodeURIComponent(target.dataset.tab));
            }
        }
    });

    function show() {
        panel.show(PANEL_URL + 'overview');
    }

    window.WorldStatistics = {
        show: show
    };
})();
