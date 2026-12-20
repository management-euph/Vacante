// NETOPIA Payments — the add-on settings' payment link fields.
//
// Works with design/backend/templates/addons/netopia_payments/hooks/addons/
// addon_settings.post.tpl. CS-Cart renders each add-on setting with the id
// addon_option_netopia_payments_<setting>_<object id>; this finds them by
// that pattern and:
//   - puts the status checklist in place of the "Order statuses that trigger
//     the payment link" text input, which stays in the form (hidden) and is
//     what is saved: the ticked codes, comma-separated, as before ("F,D");
//   - greys out that field and "Email the customer a retry link" while
//     "Send a payment link automatically" is No;
//   - says in one sentence what will happen.
// If the text input is not found, it changes nothing: the input works as it
// always did.
(function () {
    var PREFIX = 'addon_option_netopia_payments_';

    function all(root, sel) {
        return Array.prototype.slice.call(root.querySelectorAll(sel));
    }

    // The setting's element: its id is PREFIX + name + '_' + digits.
    function field(root, name) {
        var re = new RegExp('^' + PREFIX + name + '_\\d+$');
        var found = all(root, '[id^="' + PREFIX + name + '_"]').filter(function (el) {
            return re.test(el.id);
        });
        return found.length ? found[0] : null;
    }

    function group(el) {
        return el ? el.closest('.control-group') : null;
    }

    // "Yes" for a Yes/No select ("Y"), and for a checkbox, should the
    // setting ever be one.
    function isOn(el) {
        if (!el) {
            return true;
        }
        if (el.type === 'checkbox') {
            return el.checked;
        }
        return String(el.value) === 'Y';
    }

    // Status codes in a saved value ("F,D", " f , d "), in order, each once.
    function parse(value) {
        var codes = [];
        String(value || '').split(',').forEach(function (part) {
            var code = part.trim().toUpperCase();
            if (/^[A-Z]$/.test(code) && codes.indexOf(code) === -1) {
                codes.push(code);
            }
        });
        return codes;
    }

    // "Failed", "Failed or Declined", "Failed, Declined or Open".
    function joinNames(names, or) {
        if (names.length <= 1) {
            return names.join('');
        }
        return names.slice(0, -1).join(', ') + ' ' + or + ' ' + names[names.length - 1];
    }

    function setup(src) {
        var form = src.ownerDocument.getElementById('update_addon_netopia_payments_form') || src.ownerDocument;
        var input = field(form, 'auto_payment_link_statuses');
        if (!input) {
            return;
        }
        src.setAttribute('data-np-ready', '1');

        var auto = field(form, 'auto_payment_link');
        var email = field(form, 'auto_send_retry_email');
        var list = src.querySelector('[data-np-pls-list]');
        var summaryGroup = src.querySelector('[data-np-pls-summary-group]');
        var summary = src.querySelector('[data-np-pls-summary]');
        var summaryText = src.querySelector('[data-np-pls-summary-text]');
        var emailNote = src.querySelector('[data-np-pls-email-note]');
        var boxes = all(list, '[data-np-pls-code]');
        var shown = boxes.map(function (box) {
            return box.value;
        });
        var locked = parse(src.getAttribute('data-locked'));

        // The checklist takes the text input's place; the input stays in
        // the form, hidden, and is what Save sends.
        input.parentNode.insertBefore(list, input);
        input.hidden = true;
        input.setAttribute('aria-hidden', 'true');
        input.tabIndex = -1;

        // Its label names the group now; the "comma-separated codes" hint
        // is for the text input only.
        var statusesGroup = group(input);
        var label = statusesGroup ? statusesGroup.querySelector('label.control-label') : null;
        if (label) {
            label.removeAttribute('for');
            label.id = label.id || input.id + '_label';
            list.setAttribute('aria-labelledby', label.id);
            all(label, '.description').forEach(function (hint) {
                hint.hidden = true;
            });
        }

        var emailGroup = group(email);
        if (emailNote && email) {
            (email.closest('.controls') || email.parentNode).appendChild(emailNote);
        }
        var last = emailGroup || statusesGroup;
        if (last && last.parentNode) {
            // In a control-group of its own, so it lines up with the fields.
            last.parentNode.insertBefore(summaryGroup, last.nextSibling);
        }

        var saved = parse(input.value);
        boxes.forEach(function (box) {
            box.checked = saved.indexOf(box.value) !== -1;
        });

        function write() {
            var ticked = boxes.filter(function (box) {
                return box.checked;
            }).map(function (box) {
                return box.value;
            });
            // Codes the list does not show (a status hidden from it) stay as
            // they were; paid ones go, as they never send a link.
            var kept = parse(input.value).filter(function (code) {
                return shown.indexOf(code) === -1 && locked.indexOf(code) === -1;
            });
            input.value = ticked.concat(kept).join(',');
        }

        function update() {
            var off = !isOn(auto);
            [statusesGroup, emailGroup].forEach(function (g) {
                if (!g) {
                    return;
                }
                g.classList.toggle('netopia-pls-off', off);
                // Greyed out and out of reach, but still sent on Save.
                g.inert = off;
                if (off) {
                    g.setAttribute('aria-disabled', 'true');
                } else {
                    g.removeAttribute('aria-disabled');
                }
            });

            var names = boxes.filter(function (box) {
                box.closest('label').classList.toggle('is-checked', box.checked);
                return box.checked;
            }).map(function (box) {
                return box.getAttribute('data-np-pls-name') || box.value;
            });

            var text;
            var warn = false;
            if (off) {
                text = src.getAttribute('data-txt-off');
            } else if (names.length === 0) {
                text = src.getAttribute('data-txt-none');
                warn = true;
            } else {
                text = src.getAttribute(isOn(email) ? 'data-txt-email' : 'data-txt-no-email')
                    .replace('[statuses]', joinNames(names, src.getAttribute('data-txt-or') || 'or'));
            }
            summaryText.textContent = text || '';
            summary.classList.toggle('is-warning', warn);
        }

        list.addEventListener('change', function (e) {
            if (e.target && e.target.hasAttribute('data-np-pls-code')) {
                write();
                update();
            }
        });
        [auto, email].forEach(function (el) {
            if (el) {
                el.addEventListener('change', update);
            }
        });
        update();
    }

    function init(scope) {
        var root = scope && scope.querySelectorAll ? scope : document;
        var src = root.querySelector('#netopia_pls') || document.getElementById('netopia_pls');
        if (src && src.getAttribute('data-np-ready') !== '1') {
            setup(src);
        }
    }

    window.NetopiaPaymentLinkSettings = { init: init, parse: parse, joinNames: joinNames };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            init(document);
        });
    } else {
        init(document);
    }
    var jq = window.jQuery;
    if (jq && typeof jq.ceEvent === 'function') {
        jq.ceEvent('on', 'ce.commoninit', function (context) {
            init(context && context[0] ? context[0] : document);
        });
    }
})();
