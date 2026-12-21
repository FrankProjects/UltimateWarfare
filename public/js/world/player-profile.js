/**
 * Player profile modal logic.
 * The server renders the profile with Twig (ProfileController::playerProfileApi()), loaded by panel.js.
 */
(function () {
    const panel = createPanel({
        modal: document.getElementById('playerProfileModal'),
        slots: {
            content: document.getElementById('playerProfileContainer')
        },
        loadingText: 'Loading profile...',
        errorText: 'Failed to load profile'
    });

    function show(playerName) {
        panel.show('/game/api/player/profile/' + encodeURIComponent(playerName));
    }

    window.WorldPlayerProfile = {
        show: show
    };
})();
