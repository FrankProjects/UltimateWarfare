/**
 * Reports modal logic.
 * The server renders the reports and the battle summaries with Twig (ReportController::reportsApi(),
 * BattleController::battleSummaryApi(), templates/v2/game/world/reports/ and battle/), loaded by panel.js.
 */
(function () {
    const reportsModal = document.getElementById('reportsModal');
    const battleSummaryModal = document.getElementById('battleSummaryModal');

    function show() {
        panel.show('/game/api/reports?type=all&page=1');
    }

    function loadReports(type, page) {
        panel.load('/game/api/reports?type=' + encodeURIComponent(type) + '&page=' + page);
    }

    const panel = createPanel({
        modal: reportsModal,
        slots: {
            tabs: document.getElementById('reportsTabs'),
            content: document.getElementById('reportsContainer'),
            pagination: document.getElementById('reportsPagination')
        },
        loadingText: 'Loading reports...',
        errorText: 'Failed to load reports',
        actions: {
            'tab': function (target) {
                loadReports(target.dataset.type, 1);
            },
            'page': function (target) {
                loadReports(panel.data.type, parseInt(target.dataset.page, 10));
            },
            'battle-summary': function (target) {
                bootstrap.Modal.getOrCreateInstance(reportsModal).hide();
                summaryPanel.show('/game/api/battle-summary/' + parseInt(target.dataset.id, 10));
            }
        },
        onRender: function () {
            reportsModal.querySelector('.modal-body').scrollTop = 0;
        }
    });

    const summaryPanel = createPanel({
        modal: battleSummaryModal,
        slots: {
            content: document.getElementById('battleSummaryContainer')
        },
        loadingText: 'Loading battle summary...',
        errorText: 'Failed to load battle summary'
    });

    document.getElementById('battleSummaryBackBtn').onclick = function () {
        bootstrap.Modal.getOrCreateInstance(battleSummaryModal).hide();
        bootstrap.Modal.getOrCreateInstance(reportsModal).show();
    };

    window.WorldReports = {
        show: show
    };
})();
