// Novoton — the activity card's "Delete logs…" (components/activity.tpl).
//
// Opens its dialog and, for the choice made (rows older than 7, 14 or 30
// days, or all of them; the failed runs kept or not), says how many rows go,
// on the line and on the button. Nothing is counted or worded here: the
// server worked out every choice with the delete's own rule
// (Services\SyncLogClearView) into data-choices, plurals included. Picking an
// age picks "older than". The delete is the form's own POST, which CS-Cart
// checks with the security_hash; with nothing to delete the button is off.
//
// A file rather than an inline <script>: CS-Cart's backend rewrites inline
// scripts for CSP nonces and InlineScriptRatchetTest bans new ones. Loaded
// inside the page's capture, so admin AJAX navigation runs it again; the
// guard keeps one set of listeners per dialog.
(function () {
    // The words for the choice the form shows, or null for one the page does not carry.
    function chosen(form, choices) {
        var scope = form.querySelector('input[name="scope"]:checked');
        var days = form.querySelector('select[name="days"]');
        var keep = form.querySelector('input[name="keep_failed"]');
        var key = scope && scope.value === 'all' ? 'all' : 'older_' + (days ? days.value : '');
        var row = Object.prototype.hasOwnProperty.call(choices, key) ? choices[key] : null;
        if (!row) { return null; }
        return keep && keep.checked ? row.keep_failed : row.with_failed;
    }

    function init() {
        Array.prototype.slice.call(document.querySelectorAll('dialog[data-novoton-logs-clear]')).forEach(function (dialog) {
            if (dialog.__novotonLogsClear) { return; }
            dialog.__novotonLogsClear = true;

            var choices;
            try {
                choices = JSON.parse(dialog.getAttribute('data-choices') || '{}') || {};
            } catch (e) {
                choices = {};
            }
            var form = dialog.querySelector('form');
            var line = dialog.querySelector('[data-novoton-logs-clear-line]');
            var submit = dialog.querySelector('[data-novoton-logs-clear-submit]');
            var cancel = dialog.querySelector('[data-novoton-logs-clear-cancel]');
            var opener = document.querySelector('[data-novoton-logs-clear-open][aria-controls="' + dialog.id + '"]');
            if (!form || !line || !submit) { return; }

            function render() {
                var words = chosen(form, choices);
                if (!words) { return; }
                line.textContent = words.line;
                submit.textContent = words.button;
                submit.disabled = !(words.n > 0);
            }

            function open() {
                form.reset(); // every time on the dialog's own defaults
                render();
                if (typeof dialog.showModal === 'function') {
                    dialog.showModal();
                } else {
                    dialog.setAttribute('open', '');
                }
            }

            function close() {
                if (typeof dialog.close === 'function') {
                    dialog.close();
                } else {
                    dialog.removeAttribute('open');
                }
            }

            form.addEventListener('change', function (e) {
                if (e.target && e.target.name === 'days') {
                    var older = form.querySelector('input[name="scope"][value="older"]');
                    if (older) { older.checked = true; }
                }
                render();
            });

            // Nothing to delete: nothing to send (the button is off, Enter is not).
            form.addEventListener('submit', function (e) {
                var words = chosen(form, choices);
                if (words && !(words.n > 0)) { e.preventDefault(); }
            });

            if (opener) {
                opener.addEventListener('click', function (e) {
                    e.preventDefault();
                    open();
                });
            }
            if (cancel) {
                cancel.addEventListener('click', function (e) {
                    e.preventDefault();
                    close();
                });
            }
            // A click on the dimmed page around it lands on the dialog itself
            // (its padding is the form's): that closes it, as Cancel and Esc do.
            dialog.addEventListener('click', function (e) {
                if (e.target === dialog) { close(); }
            });
            dialog.addEventListener('close', function () {
                if (opener) { opener.focus(); }
            });

            render();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
