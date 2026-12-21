/**
 * Rankings modal logic.
 * The server renders and sorts the rankings with Twig (RankingController::rankingApi()), loaded by panel.js.
 */
(function () {
    const rankingsModal = document.getElementById('rankingsModal');

    const panel = createPanel({
        modal: rankingsModal,
        slots: {
            content: document.getElementById('rankingsContainer')
        },
        loadingText: 'Loading rankings...',
        errorText: 'Failed to load rankings',
        actions: {
            'sort': function (target) {
                panel.load('/game/api/rankings?sort=' + encodeURIComponent(target.dataset.sort) + '&order=' + encodeURIComponent(target.dataset.order));
            },
            'player': function (target) {
                const playerName = target.dataset.player;
                rankingsModal.addEventListener('hidden.bs.modal', function handler() {
                    rankingsModal.removeEventListener('hidden.bs.modal', handler);
                    WorldPlayerProfile.show(playerName);
                });
                bootstrap.Modal.getInstance(rankingsModal).hide();
            }
        }
    });

    function show() {
        panel.show('/game/api/rankings');
    }

    window.WorldRankings = {
        show: show
    };
})();
