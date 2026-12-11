(function () {
    'use strict';

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form[data-mrt-confirm]');
        if (!form) {
            return;
        }
        var text = form.getAttribute('data-mrt-confirm') || 'Are you sure?';
        if (!window.confirm(text)) {
            event.preventDefault();
        }
    });
})();
