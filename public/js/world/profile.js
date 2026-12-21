/**
 * Profile modal logic (account info, password change, personal data, surrender).
 * The server renders the panel with Twig (UserController::profileApi(), templates/v2/game/world/profile/), loaded
 * by panel.js; changing the password and surrendering are JSON POSTs.
 */
(function () {
    const PANEL_URL = '/game/api/profile?tab=';

    document.getElementById('profileBtn').addEventListener('click', function (e) {
        e.preventDefault();
        const dropdown = document.getElementById('profileDropdown');
        if (dropdown) dropdown.classList.remove('show');
        panel.show(PANEL_URL + 'info');
    });

    function showMessage(element, text, success) {
        element.replaceChildren();
        const span = document.createElement('span');
        span.className = success ? 'text-positive' : 'text-negative';
        span.textContent = text;
        element.appendChild(span);
    }

    async function postJson(url, data) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        return response.json();
    }

    async function changePassword(button) {
        const fields = ['profileOldPassword', 'profileNewPassword', 'profileNewPasswordRepeat'].map(function (id) {
            return document.getElementById(id);
        });
        const messageDiv = document.getElementById('profilePasswordMessage');

        if (fields.some(function (field) { return field.value === ''; })) {
            showMessage(messageDiv, 'All fields are required.', false);
            return;
        }
        if (fields[1].value !== fields[2].value) {
            showMessage(messageDiv, 'New passwords do not match.', false);
            return;
        }

        button.disabled = true;
        try {
            const result = await postJson('/game/api/profile/change-password', {
                oldPassword: fields[0].value,
                newPassword: fields[1].value,
                newPasswordRepeat: fields[2].value
            });

            if (result.success) {
                showNotification(result.message, 'success');
                fields.forEach(function (field) { field.value = ''; });
            }
            showMessage(messageDiv, result.message, result.success);
        } catch (error) {
            showMessage(messageDiv, 'An error occurred.', false);
        } finally {
            button.disabled = false;
        }
    }

    function surrender(button) {
        const password = document.getElementById('surrenderPassword').value;
        const messageDiv = document.getElementById('surrenderMessage');

        if (!password) {
            showMessage(messageDiv, 'Password is required.', false);
            return;
        }

        showConfirm('Are you sure you want to surrender? Your empire will be permanently deleted. This cannot be undone!', async function () {
            button.disabled = true;
            try {
                const result = await postJson('/game/api/profile/surrender', { password: password });

                if (result.success) {
                    showNotification(result.message, 'success');
                    window.location.href = result.redirect;
                    return;
                }
                showMessage(messageDiv, result.message, false);
            } catch (error) {
                showMessage(messageDiv, 'An error occurred.', false);
            }
            button.disabled = false;
        }, { title: 'Surrender', confirmText: 'Surrender' });
    }

    const panel = createPanel({
        modal: document.getElementById('profileModal'),
        slots: {
            tabs: document.getElementById('profileTabs'),
            content: document.getElementById('profileContainer'),
            footer: document.getElementById('profileFooter')
        },
        loadingText: 'Loading profile...',
        errorText: 'Failed to load profile',
        actions: {
            'tab': function (target) {
                panel.load(PANEL_URL + encodeURIComponent(target.dataset.tab));
            },
            'change-password': changePassword,
            'surrender': surrender
        }
    });
})();
