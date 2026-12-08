(function () {
    var script = document.currentScript;
    var endpoint = script && script.dataset.url;
    var page = script && script.dataset.page;
    var csrf = document.querySelector('meta[name="csrf-token"]');

    if (!endpoint || !page || !csrf) {
        return;
    }

    function controlLabel(element) {
        var explicitLabel = element.getAttribute('data-audit-label');
        var label = explicitLabel || element.getAttribute('aria-label') || element.getAttribute('title');

        if (!label && element.tagName === 'INPUT') {
            label = element.getAttribute('name') || element.getAttribute('type') || 'input';
        }

        if (!label) {
            label = element.textContent || '';
        }

        label = label.replace(/\s+/g, ' ').trim();

        return label.slice(0, 120) || element.tagName.toLowerCase();
    }

    function send(action, label) {
        var body = new URLSearchParams({
            action: action,
            page: page,
            label: label,
        });

        fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-CSRF-TOKEN': csrf.content,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body.toString(),
        }).catch(function () {});
    }

    document.addEventListener('click', function (event) {
        var element = event.target.closest('a, button, input[type="button"], input[type="submit"]');

        if (!element || element.closest('[data-audit-ignore]')) {
            return;
        }

        send('click', controlLabel(element));
    }, true);

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (form.closest('[data-audit-ignore]')) {
            return;
        }

        var label = form.getAttribute('data-audit-label') || form.getAttribute('name') || 'form';
        send('submit', label.replace(/\s+/g, ' ').trim().slice(0, 120));
    }, true);
})();
