/**
 * Messages modal logic (inbox, outbox, read, delete).
 * The server renders the panel with Twig (MessageController, templates/v2/game/world/messages/), loaded by panel.js.
 */

/**
 * Unread message badges on the profile icon and the Messages link
 */
const MessageBadge = {
    set: function (count) {
        const dot = document.querySelector('[data-message-badge-dot]');
        const counter = document.querySelector('[data-message-badge-count]');
        if (dot) {
            dot.hidden = count === 0;
        }
        if (counter) {
            counter.textContent = count;
            counter.hidden = count === 0;
        }
    }
};

(function () {
    const messagesModal = document.getElementById('messagesModal');
    const messagesModalTitle = document.getElementById('messagesModalLabel');

    document.getElementById('messagesBtn').addEventListener('click', function (e) {
        e.preventDefault();
        // Close the profile dropdown
        const dropdown = document.getElementById('profileDropdown');
        if (dropdown) dropdown.classList.remove('show');
        show();
    });

    function show() {
        panel.show('/game/api/message/inbox');
    }

    function loadList(tab, page) {
        panel.load('/game/api/message/' + tab + '?page=' + (page || 1));
    }

    const actions = {
        'tab': function (target) {
            loadList(target.dataset.tab, 1);
        },
        'page': function (target) {
            loadList(panel.data.tab, parseInt(target.dataset.page, 10));
        },
        'read': function (target) {
            panel.load('/game/api/message/' + panel.data.tab + '/' + parseInt(target.dataset.id, 10));
        },
        'delete': function (target) {
            const tab = panel.data.tab;
            // From a message go back to the first page; from a list stay on the page (the server steps back when it emptied)
            const page = target.dataset.back ? 1 : parseInt(panel.data.page || '1', 10);
            panel.post(target, '/game/api/message/' + tab + '/' + parseInt(target.dataset.id, 10), {}, function (result) {
                if (result.unreadMessages !== undefined) {
                    MessageBadge.set(result.unreadMessages);
                }
                loadList(tab, page);
            }, 'DELETE');
        },
        'reply': function (target) {
            const playerName = target.dataset.player;
            const subject = target.dataset.subject;
            bootstrap.Modal.getInstance(messagesModal).hide();
            messagesModal.addEventListener('hidden.bs.modal', function handler() {
                messagesModal.removeEventListener('hidden.bs.modal', handler);
                // Set by modals.js, which owns the send message modal
                if (window.WorldMessages.onReply) {
                    window.WorldMessages.onReply(playerName, subject);
                }
            });
        }
    };

    const panel = createPanel({
        modal: messagesModal,
        slots: {
            tabs: document.getElementById('messagesTabs'),
            content: document.getElementById('messagesContainer'),
            footer: document.getElementById('messagesFooter')
        },
        loadingText: 'Loading messages...',
        errorText: 'Failed to load messages',
        actions: actions,
        onRender: function () {
            messagesModalTitle.textContent = panel.data.title || 'Messages';
            if (panel.data.unreadMessages !== undefined) {
                MessageBadge.set(parseInt(panel.data.unreadMessages, 10));
            }
            messagesModal.querySelector('.modal-body').scrollTop = 0;
        }
    });

    window.WorldMessages = {
        onReply: null,
        show: show
    };
})();
