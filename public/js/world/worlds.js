/**
 * Worlds modal logic (my worlds, join world).
 * The server renders the panel with Twig (WorldController::worldsApi()), loaded by panel.js.
 */
(function () {
    const PANEL_URL = '/game/api/worlds/';

    const panel = createPanel({
        modal: document.getElementById('worldsModal'),
        slots: {
            tabs: document.getElementById('worldsTabs'),
            content: document.getElementById('worldsContainer')
        },
        loadingText: 'Loading worlds...',
        errorText: 'Failed to load worlds',
        actions: {
            'tab': function (target) {
                panel.load(PANEL_URL + target.dataset.tab);
            }
        }
    });

    document.getElementById('worldsBtn').addEventListener('click', function (e) {
        e.preventDefault();
        const dropdown = document.getElementById('profileDropdown');
        if (dropdown) dropdown.classList.remove('show');
        panel.show(PANEL_URL + 'mine');
    });
})();
