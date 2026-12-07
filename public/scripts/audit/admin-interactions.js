(function () {
    const config = document.getElementById('audit-admin-interactions');
    const token = document.querySelector('meta[name="csrf-token"]');

    if (!config || !token || !config.dataset.page) {
        return;
    }

    function sendInteraction(action, label) {
        const body = new URLSearchParams({
            action: action,
            page: config.dataset.page,
            label: label,
            _token: token.content,
        });

        fetch(config.dataset.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
            },
            body: body,
            keepalive: true,
        }).catch(function () {
            // The admin action remains usable when the interaction cannot be recorded.
        });
    }

    function labelFor(element, fallback) {
        const text = element.getAttribute('aria-label')
            || element.getAttribute('title')
            || element.textContent
            || fallback;

        return text.replace(/\s+/g, ' ').trim().slice(0, 120) || fallback;
    }

    document.addEventListener('click', function (event) {
        const element = event.target.closest('button, a, [role="button"], input[type="submit"], input[type="button"]');
        if (!element || element.closest('[data-audit-ignore]')) {
            return;
        }

        sendInteraction('click', labelFor(element, 'control'));
    }, true);

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (form.closest('[data-audit-ignore]')) {
            return;
        }

        const label = form.getAttribute('aria-label') || form.id || 'form';
        sendInteraction('submit', label.replace(/\s+/g, ' ').trim().slice(0, 120) || 'form');
    }, true);
})();
