const tabSessionMeta = document.querySelector('meta[name="tab-session-id"]');
const tabId = tabSessionMeta?.content;

if (tabId) {
    if (!/^[a-f0-9]{32}$/.test(tabId)) {
        throw new Error('Server mengembalikan identitas sesi tab yang tidak valid.');
    }

    function generateTabId() {
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);

        return [...bytes]
            .map((byte) => byte.toString(16).padStart(2, '0'))
            .join('');
    }

    function relocateDuplicateTab() {
        const url = new URL(window.location.href);
        url.searchParams.set('tab_id', generateTabId());
        window.location.replace(url.href);
    }

    function detectDuplicateTab() {
        if (!('BroadcastChannel' in window)) {
            return;
        }

        const channel = new BroadcastChannel(`tab-session-${tabId}`);
        let hasRelocated = false;

        channel.addEventListener('message', (event) => {
            if (event.data?.type === 'probe') {
                channel.postMessage({ type: 'present' });
                return;
            }

            if (event.data?.type === 'present' && !hasRelocated) {
                hasRelocated = true;
                channel.close();
                relocateDuplicateTab();
            }
        });

        channel.postMessage({ type: 'probe' });
    }

    function withTabContext(value) {
        const url = new URL(value, window.location.href);

        if (url.origin === window.location.origin) {
            url.searchParams.set('tab_id', tabId);
        }

        return url;
    }

    window.tabSessionUrl = (value) => withTabContext(value).href;

    const currentUrl = withTabContext(window.location.href);
    if (currentUrl.href !== window.location.href) {
        window.history.replaceState(window.history.state, '', currentUrl.href);
    }

    detectDuplicateTab();

    const originalFetch = window.fetch.bind(window);
    window.fetch = (input, init) => {
        const inputUrl = input instanceof Request ? input.url : input;
        const url = withTabContext(inputUrl);

        if (url.origin !== window.location.origin) {
            return originalFetch(input, init);
        }

        const request = input instanceof Request
            ? new Request(url.href, input)
            : url.href;

        return originalFetch(request, init);
    };

    for (const method of ['pushState', 'replaceState']) {
        const originalMethod = window.history[method].bind(window.history);
        window.history[method] = (state, title, url) => originalMethod(
            state,
            title,
            url == null ? url : withTabContext(url).href,
        );
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const action = withTabContext(form.action);
        if (action.origin !== window.location.origin) {
            return;
        }

        if (form.method.toLowerCase() === 'get') {
            action.searchParams.delete('tab_id');
        }

        form.action = action.href;
        let contextInput = form.querySelector('input[name="tab_id"][data-tab-session]');

        if (!contextInput) {
            contextInput = document.createElement('input');
            contextInput.type = 'hidden';
            contextInput.name = 'tab_id';
            contextInput.dataset.tabSession = '';
            form.append(contextInput);
        }

        contextInput.value = tabId;
    }, true);

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const link = target?.closest('a[href]');

        if (!(link instanceof HTMLAnchorElement)) {
            return;
        }

        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) {
            return;
        }

        const opensNewTab = event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || (link.target !== '' && link.target.toLowerCase() !== '_self');

        if (opensNewTab) {
            url.searchParams.delete('tab_id');
            link.href = url.href;
            return;
        }

        const originalHref = link.href;
        url.searchParams.set('tab_id', tabId);
        link.href = url.href;
        window.setTimeout(() => {
            link.href = originalHref;
        }, 0);
    }, true);
}
