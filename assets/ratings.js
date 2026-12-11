(function () {
    'use strict';

    function message(container, text) {
        var node = container.querySelector('.mrt-rating__message');
        if (node) {
            node.textContent = text;
        }
    }

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('.mrt-rating__form');
        if (!form) {
            return;
        }
        if (!window.fetch || !window.FormData) {
            return;
        }

        event.preventDefault();
        var container = form.closest('.mrt-rating');
        var buttons = form.querySelectorAll('button');
        if (!container || form.dataset.mrtBusy === '1') {
            return;
        }
        form.dataset.mrtBusy = '1';
        buttons.forEach(function (button) { button.disabled = true; });

        var data = new FormData(form);
        data.set('mrt_ajax', '1');

        fetch(window.location.href, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (response) {
                return response.json().catch(function () {
                    throw new Error('invalid');
                });
            })
            .then(function (json) {
                if (json && json.ok && json.html) {
                    container.outerHTML = json.html;
                    return;
                }
                message(container, (json && json.message) || 'The vote could not be saved.');
                form.dataset.mrtBusy = '0';
                buttons.forEach(function (button) { button.disabled = false; });
            })
            .catch(function () {
                message(container, 'The vote could not be saved.');
                form.dataset.mrtBusy = '0';
                buttons.forEach(function (button) { button.disabled = false; });
            });
    });
})();
