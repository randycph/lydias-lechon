(function () {
    const config = document.getElementById('audit-report-actions');
    const token = document.querySelector('meta[name="csrf-token"]');

    if (!config || !token) {
        return;
    }

    const actions = ['copy', 'csv', 'excel', 'pdf', 'print'];

    document.addEventListener('click', function (event) {
        const button = event.target.closest('.dt-button');
        if (!button) {
            return;
        }

        const action = actions.find(function (candidate) {
            return button.classList.contains('buttons-' + candidate);
        });

        if (!action) {
            return;
        }

        button.setAttribute('data-audit-ignore', '');

        const body = new URLSearchParams({
            action: action,
            report: config.dataset.report,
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
            // Report interactions remain usable if the audit request cannot be delivered.
        });
    }, true);
})();
