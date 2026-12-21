(function () {
    const originalFetch = window.fetch;
    let sessionExpiredHandled = false;

    /**
     * Requests to our own site carry X-Requested-With, which the server requires on state-changing
     * /game/api requests (SecuritySubscriber): other sites can't send it, so it blocks cross-site request forgery
     */
    function withRequestedWithHeader(url, options) {
        const target = new URL(url instanceof Request ? url.url : String(url), window.location.href);
        if (target.origin !== window.location.origin) {
            return options;
        }

        const init = Object.assign({}, options);
        const headers = new Headers(init.headers || (url instanceof Request ? url.headers : undefined));
        headers.set('X-Requested-With', 'XMLHttpRequest');
        init.headers = headers;
        return init;
    }

    window.fetch = function (url, options) {
        return originalFetch.call(this, url, withRequestedWithHeader(url, options)).then(function (response) {
            if (response.status === 401 && !sessionExpiredHandled) {
                sessionExpiredHandled = true;
                showNotification('Your session has expired. Redirecting to login...', 'error');
                setTimeout(function () {
                    window.location.href = '/login';
                }, 2000);
            }

            if (response.status === 401) {
                return new Response(
                    JSON.stringify({ success: false, message: 'Session expired' }),
                    { status: 401, headers: { 'Content-Type': 'application/json' } }
                );
            }

            return response;
        });
    };
})();
