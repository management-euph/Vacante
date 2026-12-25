// Travel Core — the providers' scheduled-jobs cards (components/jobs_card.tpl,
// job_row.tpl, run_job.tpl, commands_card.tpl), shared by every dashboard.
//
//  - copy buttons: any .travel-cron-copy[data-copy] copies its REAL value;
//  - the ⋯ menu on each job: one open at a time, keyboard-operable (its
//    Run cron URL item is a plain link the browser opens), and
//    lifted onto <body> while open, beside its button, opening upward when
//    there is no room below — no table, card or scroll box around the row
//    can cut it off (the jobs card scrolls sideways, which clipped the
//    menus of its last rows);
//  - the "Cron commands" block: folded on load behind its heading, CLI / URL
//    switch, a choice of plans where the add-on offers one, masked key,
//    Copy all; any other card folds the same way (data-travel-cron-fold:
//    Novoton's "Recent sync activity");
//  - a job's Run, and the runs in its ⋯ menu, start the job in its row:
//    the row says it is running, with a clock, then shows its new state and
//    "View log" (the run's text, in a window inside the page); Check status
//    and Reset progress open their report in that window at once; a job
//    already running when the page loads keeps a clock too, and its row
//    updates itself when the job ends;
//  - the job's Run elsewhere on the page (a "Needs attention" line, a job of
//    the stopped cron's list, a tool that runs it) runs it in its row too,
//    and beside it the job's state shows while it runs and how it ended;
//  - any other job button (Check one hotel, a Run whose job has no row on
//    the page) opens the job's log in a NEW window. The ones carrying
//    data-travel-cron-confirm ask first (the question comes from the
//    template, no inline JS), and so does a ticked box that makes the run
//    write. A form's required fields are checked, and the button pressed is
//    sent along (a form can offer several jobs, as Check one hotel).
//
// The cron key is masked in the DISPLAY only. A masked command pasted into a
// crontab is a refused run at 04:30 that nobody is awake to see, so every
// copy uses the real value (the rule tools-cron.js follows too).
//
// A file rather than an inline <script>: CS-Cart's backend rewrites inline
// scripts for CSP nonces and InlineScriptRatchetTest bans new ones. Loaded
// inside the mainbox capture, so admin AJAX navigation runs it again — hence
// the per-element guards, and the state kept on window so every load shares
// one open menu and one set of document listeners.
(function () {
    var MASK = '••••••••';
    var GAP = 4;   // between the ⋯ button and its menu
    var EDGE = 8;  // the menu keeps this far from the window's edges

    var POLL = 15000; // how often a page with a job running reads it again, in ms

    var shared = window.__travelCronJobs || (window.__travelCronJobs = { open: null, runSeq: 0, docBound: false });

    // navigator.clipboard needs a secure context; plain-http admins fall back.
    function copyToClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-1000px';
            document.body.appendChild(ta);
            ta.select();
            try {
                if (document.execCommand('copy')) { resolve(); } else { reject(new Error('copy rejected')); }
            } catch (e) {
                reject(e);
            } finally {
                document.body.removeChild(ta);
            }
        });
    }

    // The words come from the card the button sits in (data-txt-*), so they
    // are the admin's language; a button in a menu lifted onto <body> asks
    // the first card on the page.
    function labels(btn) {
        var holder = (btn && btn.closest && btn.closest('[data-txt-copied]')) || document.querySelector('[data-txt-copied]');
        return {
            copied: (holder && holder.getAttribute('data-txt-copied')) || 'Copied',
            failed: (holder && holder.getAttribute('data-txt-copy-failed')) || 'Copy failed'
        };
    }

    // Says so on the button for a moment. The label is captured once per
    // button: reading it per click would capture "Copied" on a second click
    // inside the window, and the button would say Copied for ever after.
    function copyWithFeedback(btn, text) {
        if (!text) { return; }
        if (btn.__travelCronLabel === undefined) { btn.__travelCronLabel = btn.textContent; }
        var txt = labels(btn);
        // The outcome is shown on the button, never returned: nothing awaits it.
        copyToClipboard(text).then(function () {
            btn.textContent = txt.copied;
        }, function () {
            btn.textContent = txt.failed;
        }).then(function () {
            setTimeout(function () { btn.textContent = btn.__travelCronLabel; }, 1500);
        });
    }

    function each(selector, fn) {
        Array.prototype.slice.call(document.querySelectorAll(selector)).forEach(fn);
    }

    function initCopyButtons() {
        each('.travel-cron-copy', function (btn) {
            if (btn.__travelCronCopy) { return; }
            btn.__travelCronCopy = true;
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                copyWithFeedback(btn, btn.getAttribute('data-copy') || '');
            });
        });
    }

    // ── Run / Check status / Force full sync / Reset progress / attention "Run …" ──
    //
    // Every one of them is a .travel-cron-run-form (components/run_job.tpl).
    // The ones that say where their log goes (data-travel-cron-show) run in
    // the page, below; any other opens the job's log in a NEW window,
    // leaving the dashboard where it was. target="_blank" alone did not do
    // it: CS-Cart's admin scripts take over form submits on the page and the
    // job replaced the dashboard. So the submit is handled here, before
    // theirs: ask first where the form says so, open a named window inside
    // the click (so no popup blocker objects), and post into it with the
    // native submit(), which fires no submit event for anything else to
    // intercept.
    // The native submit() below checks no field and sends no button, so this
    // does both: a required field left empty stops the run, and the button
    // pressed (a form with several, as Check one hotel) rides in a hidden field.
    function carryButton(form, btn) {
        var carrier = form.querySelector('input[data-travel-cron-submitter]');
        if (btn && btn.name) {
            if (!carrier) {
                carrier = document.createElement('input');
                carrier.type = 'hidden';
                carrier.setAttribute('data-travel-cron-submitter', '');
                form.appendChild(carrier);
            }
            carrier.name = btn.name;
            carrier.value = btn.value;
        } else if (carrier) {
            carrier.parentNode.removeChild(carrier);
        }
    }

    // A ticked box that makes the run write (attach images, apply SEO) asks
    // its own question first; data-travel-cron-confirm-for names the one
    // button it is about, when the form has several.
    function confirmTicked(form, btn) {
        var boxes = Array.prototype.slice.call(form.querySelectorAll('input[type="checkbox"][data-travel-cron-confirm]'));
        for (var i = 0; i < boxes.length; i++) {
            var box = boxes[i];
            var forButton = box.getAttribute('data-travel-cron-confirm-for');
            if (!box.checked || (forButton && (!btn || btn.value !== forButton))) {
                continue;
            }
            if (!window.confirm(box.getAttribute('data-travel-cron-confirm'))) {
                return false;
            }
        }
        return true;
    }

    function launch(form, btn) {
        if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
            return;
        }
        // A run for the job's row, or a report for the log window, when
        // the page can post it itself and the job's row is on it.
        var show = form.getAttribute('data-travel-cron-show') || '';
        var row = show !== '' && canRunHere() ? rowOf(jobOf(form)) : null;
        if (row && show === 'row' && row.__travelCronRun) {
            return; // already running from this page: its row says so
        }
        var question = form.getAttribute('data-travel-cron-confirm');
        if (question && !window.confirm(question)) {
            return;
        }
        if (!confirmTicked(form, btn)) {
            return;
        }
        carryButton(form, btn);

        if (row) {
            closeMenu();
            if (show === 'log') {
                reportInLog(form, row, btn);
            } else {
                runInRow(form, row);
            }
            return;
        }

        var name = 'travel_cron_job_' + Date.now() + '_' + (++shared.runSeq);
        var win = window.open('about:blank', name);
        form.setAttribute('target', win ? name : '_blank');
        closeMenu();
        HTMLFormElement.prototype.submit.call(form);
    }

    // ── A job's run in its row ──
    //
    // Run, and the ⋯ menu's runs (Redo all, Force full sync, the add-on's
    // own), carry data-travel-cron-show="row": the form is posted from the
    // page, the row says the job is running, with a clock, and when the run
    // ends the row's last-run cell is read again from the dashboard, so it
    // reads exactly as the server prints it, with "View log" under it: the
    // run's own text, in a window inside the page. The server runs the job to
    // its end if the admin leaves (CronRunOutput::open()). A job running when
    // the page loads, whoever started it, keeps a clock, and its row is read
    // again every POLL while the page is in view, until the job ends.
    // Check status and Reset progress (data-travel-cron-show="log") run
    // nothing: their report opens at once in the log window.

    function canRunHere() {
        return typeof window.fetch === 'function' && typeof window.FormData === 'function' && typeof window.DOMParser === 'function';
    }

    function jobOf(form) {
        var input = form.querySelector('input[name="job"]');
        return input ? input.value : '';
    }

    // The job's row in $root (the page, or the dashboard read again).
    function rowOf(job, root) {
        var rows = (root || document).querySelectorAll('tr[data-travel-cron-job]');
        for (var i = 0; i < rows.length; i++) {
            if (job !== '' && rows[i].getAttribute('data-travel-cron-job') === job) {
                return rows[i];
            }
        }
        return null;
    }

    function cellOf(row) {
        return row ? row.querySelector('.travel-cron-job__state') : null;
    }

    function cardOf(row) {
        return (row && row.closest ? row.closest('.travel-cron-jobs') : null) || document.querySelector('.travel-cron-jobs');
    }

    // The card's words (data-txt-*), in the admin's language.
    function word(card, name, fallback) {
        return (card && card.getAttribute('data-txt-' + name)) || fallback;
    }

    function nameOf(row) {
        var strong = row.querySelector('td strong');
        return strong ? strong.textContent.trim() : (row.getAttribute('data-travel-cron-job') || '');
    }

    // The row's job (its mode), as its forms carry it.
    function modeOf(row) {
        return row.getAttribute('data-travel-cron-job') || '';
    }

    // ok, late, failed, running, stalled, never: the row's last-run cell.
    function stateOf(row) {
        var cell = cellOf(row);
        return cell ? (cell.getAttribute('data-travel-cron-state') || '') : '';
    }

    function isRunning(row) {
        return stateOf(row) === 'running';
    }

    // The words of the row's pill, for a screen reader: its clock left out.
    function pillText(row) {
        var pill = cellOf(row) ? cellOf(row).querySelector('.travel-cron-pill') : null;
        if (!pill) { return ''; }
        var copy = pill.cloneNode(true);
        var clockSlot = copy.querySelector('[data-travel-cron-elapsed]');
        if (clockSlot) { clockSlot.parentNode.removeChild(clockSlot); }
        return copy.textContent.replace(/\s*·\s*/g, ', ').replace(/\s+/g, ' ').trim();
    }

    // The card's status line: when a run starts and how it ended.
    function announce(row, text) {
        var card = cardOf(row);
        var live = card ? card.querySelector('[data-travel-cron-live]') : null;
        if (live && text) {
            live.textContent = nameOf(row) + ': ' + text;
        }
    }

    // 0:07, 12:34, 1:02:09
    function clock(seconds) {
        var s = Math.max(0, Math.floor(seconds));
        var h = Math.floor(s / 3600);
        var m = Math.floor((s % 3600) / 60);
        var sec = s % 60;
        return (h > 0 ? h + ':' + (m < 10 ? '0' : '') : '') + m + ':' + (sec < 10 ? '0' : '') + sec;
    }

    // Every running job's clock, in its row and beside its other Run
    // buttons, once a second while one runs.
    function tick() {
        var any = false;
        each('tr[data-travel-cron-job]', function (row) {
            if (!row.__travelCronSince || !isRunning(row)) { return; }
            any = true;
            var text = clock((Date.now() - row.__travelCronSince) / 1000);
            clocksOf(row).forEach(function (slot) {
                var timer = slot.querySelector('[role="timer"]');
                if (timer) { timer.textContent = text; }
                slot.hidden = false;
            });
        });
        if (!any && shared.ticker) {
            clearInterval(shared.ticker);
            shared.ticker = null;
        }
    }

    function startClock(row, since) {
        row.__travelCronSince = since;
        tick();
        if (!shared.ticker) {
            shared.ticker = setInterval(tick, 1000);
        }
    }

    // When a job the server says is running started, on this computer's
    // clock: the server's own clock ($now, the page's) takes the admin's
    // computer being minutes off out of it.
    function sinceOf(cell, now) {
        var started = parseInt(cell.getAttribute('data-travel-cron-started') || '0', 10);
        return started > 0 && now > 0 ? Date.now() - Math.max(0, now - started) * 1000 : 0;
    }

    function serverNow(card) {
        return parseInt((card && card.getAttribute('data-travel-cron-now')) || '0', 10);
    }

    // "View log": the text of the last run started from this page.
    function logButton(row) {
        var run = row.__travelCronLog;
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'travel-cron-log-open';
        btn.textContent = word(cardOf(row), 'view-log', 'View log');
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            openLog(row.__travelCronLog || run, btn);
        });
        return btn;
    }

    // "View log" under the row's state, while its run goes and after.
    function addLogLink(row) {
        var cell = cellOf(row);
        if (!row.__travelCronLog || !cell || cell.querySelector('.travel-cron-log-open')) { return; }
        var line = document.createElement('div');
        line.className = 'travel-cron-hint';
        line.appendChild(logButton(row));
        cell.appendChild(line);
    }

    // The row's last-run cell as the server printed it, without what the
    // page added (View log, a note): what goes back if the end of a run
    // cannot be read.
    function asPrinted(cell) {
        var copy = cell.cloneNode(true);
        Array.prototype.slice.call(copy.querySelectorAll('.travel-cron-log-open, [data-travel-cron-note]')).forEach(function (node) {
            var line = node.hasAttribute('data-travel-cron-note') ? node : node.parentNode;
            line.parentNode.removeChild(line);
        });
        return copy;
    }

    // Why the page could not follow the run, under the row's state.
    function addNote(row, text) {
        var cell = cellOf(row);
        if (!cell || !text) { return; }
        var note = document.createElement('div');
        note.className = 'travel-cron-hint travel-cron-hint--warn';
        note.setAttribute('data-travel-cron-note', '');
        note.textContent = text;
        cell.appendChild(note);
    }

    // The row's last-run cell as the server printed it ($fresh), with its
    // clock if the job still runs, and the run's "View log".
    function setCell(row, fresh, now) {
        var cell = cellOf(row);
        if (!cell || !fresh) { return; }
        // The same run as before keeps the clock it has: read again from the
        // server's clock each time, it would jump.
        var same = isRunning(row) && row.__travelCronSince > 0 && fresh.getAttribute('data-travel-cron-state') === 'running'
            && (cell.getAttribute('data-travel-cron-started') || '') === (fresh.getAttribute('data-travel-cron-started') || '');
        var kept = same ? row.__travelCronSince : 0;
        // View log stays the same button, so focus on it, or the log window
        // opened from it, keeps its place.
        var log = row.__travelCronLog ? cell.querySelector('.travel-cron-log-open') : null;
        var logLine = log ? log.parentNode : null;
        Array.prototype.slice.call(cell.childNodes).forEach(function (node) {
            if (node !== logLine) { cell.removeChild(node); }
        });
        cell.insertAdjacentHTML('afterbegin', fresh.innerHTML);
        ['data-travel-cron-state', 'data-travel-cron-started'].forEach(function (name) {
            if (fresh.hasAttribute(name)) {
                cell.setAttribute(name, fresh.getAttribute(name));
            } else {
                cell.removeAttribute(name);
            }
        });
        var since = isRunning(row) ? (kept || sinceOf(cell, now)) : 0;
        if (since > 0) {
            startClock(row, since);
        } else {
            row.__travelCronSince = 0;
            var slot = cell.querySelector('[data-travel-cron-elapsed]');
            if (slot) { slot.hidden = true; } // no clock it cannot keep
        }
        addLogLink(row);
    }

    // Read the dashboard again and put each job's last-run cell into its
    // row. Hands on the page read, or null when it could not be read: a
    // session that ended answers with the login page, which has no jobs card.
    function refresh(jobs) {
        return window.fetch(window.location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
            .then(function (res) {
                return res.ok ? res.text() : '';
            })
            .then(function (html) {
                var doc = html ? new window.DOMParser().parseFromString(html, 'text/html') : null;
                var card = doc ? doc.querySelector('.travel-cron-jobs') : null;
                if (!card) { return null; }
                jobs.forEach(function (job) {
                    var row = rowOf(job);
                    var fresh = cellOf(rowOf(job, doc));
                    if (row && fresh && !row.__travelCronRun) {
                        setCell(row, fresh, serverNow(card));
                    }
                });
                return doc;
            })
            .catch(function () {
                return null;
            });
    }

    // The jobs running that no run from this page is following.
    function watched() {
        var jobs = [];
        each('tr[data-travel-cron-job]', function (row) {
            if (!row.__travelCronRun && isRunning(row)) {
                jobs.push(modeOf(row));
            }
        });
        return jobs;
    }

    // Read the page again every POLL while a job runs and the page is in
    // view (a hidden tab waits until it is shown); a row whose job ended
    // says how. Stops when none runs, or the page cannot be read.
    function watch() {
        if (shared.watchTimer || watched().length === 0) { return; }
        shared.watchTimer = setTimeout(function () {
            shared.watchTimer = null;
            if (document.hidden) {
                shared.watchPaused = true;
                return;
            }
            var jobs = watched();
            if (jobs.length === 0) { return; }
            refresh(jobs).then(function (doc) {
                if (!doc) { return; }
                jobs.forEach(function (job) {
                    var row = rowOf(job);
                    if (!row || row.__travelCronRun) { return; }
                    mirror(row, doc);
                    if (!isRunning(row)) {
                        announce(row, pillText(row));
                    }
                });
                watch();
            });
        }, POLL);
        if (!shared.visibilityBound) {
            shared.visibilityBound = true;
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden && shared.watchPaused) {
                    shared.watchPaused = false;
                    watch();
                }
            });
        }
    }

    // A job already running when the page loads: its clock, its state beside
    // its other Run buttons, then watch it.
    function initRunning() {
        each('tr[data-travel-cron-job]', function (row) {
            if (row.__travelCronSeen) { return; }
            row.__travelCronSeen = true;
            if (!isRunning(row)) { return; }
            var since = sinceOf(cellOf(row), serverNow(cardOf(row)));
            if (since > 0) {
                startClock(row, since);
            }
            mirror(row, null);
        });
        watch();
    }

    // What post() rejects with when no run log came back.
    var NOT_STARTED = 'travel-cron: no run log';

    function didNotStart(e) {
        return !!e && e.message === NOT_STARTED;
    }

    // Post the form from the page and hand on its text as it comes. Rejects
    // with NOT_STARTED when no run log came back: CS-Cart turned the form
    // away or the session ended (a redirect, an error, or a page).
    function post(form, onText) {
        return window.fetch(form.action || window.location.href, {
            method: 'POST',
            body: new window.FormData(form),
            credentials: 'same-origin',
            redirect: 'manual'
        }).then(function (res) {
            if (!res.ok) {
                throw new Error(NOT_STARTED); // a redirect too: 'manual' makes it no answer
            }
            var plain = ((res.headers && res.headers.get('Content-Type')) || '').indexOf('text/plain') === 0;
            if (!plain || !res.body || typeof res.body.getReader !== 'function' || typeof TextDecoder !== 'function') {
                // Not marked as text when PHP printed a notice before the
                // run's header: the run's log all the same, unless it is an
                // HTML page.
                return res.text().then(function (text) {
                    if (!plain && /^\s*<(!doctype|html)/i.test(text)) {
                        throw new Error(NOT_STARTED);
                    }
                    onText(text);
                });
            }
            var reader = res.body.getReader();
            var decoder = new TextDecoder();
            function pump() {
                return reader.read().then(function (part) {
                    if (part.done) {
                        onText(decoder.decode());
                        return null;
                    }
                    onText(decoder.decode(part.value, { stream: true }));
                    return pump();
                });
            }
            return pump();
        });
    }

    // Run, in the job's row.
    function runInRow(form, row) {
        var card = cardOf(row);
        var cell = cellOf(row);
        if (!cell) { return; }
        var before = asPrinted(cell);
        var earlier = row.__travelCronLog || null;
        var run = { title: word(card, 'log-title', 'Run log: [job]').split('[job]').join(nameOf(row)), text: '', done: false, note: '' };
        row.__travelCronRun = run;
        row.__travelCronLog = run;
        setBusy(row, true);

        var tpl = card ? card.querySelector('template[data-travel-cron-running]') : null;
        cell.textContent = '';
        if (tpl && tpl.content) {
            cell.appendChild(tpl.content.cloneNode(true));
        }
        cell.setAttribute('data-travel-cron-state', 'running');
        cell.removeAttribute('data-travel-cron-started');
        startClock(row, Date.now());
        addLogLink(row);
        announce(row, pillText(row));
        mirror(row, null);

        post(form, function (text) {
            run.text += text;
            showText(run);
        }).then(function () {
            return '';
        }, function (e) {
            return didNotStart(e) ? 'not-started' : 'lost';
        }).then(function (trouble) {
            run.done = true;
            row.__travelCronRun = null;
            setBusy(row, false);
            if (trouble === 'not-started' && run.text === '') {
                row.__travelCronLog = earlier; // no log of its own: View log stays the last run's
            }
            return refresh([modeOf(row)]).then(function (doc) {
                if (!doc) {
                    setCell(row, before, 0); // the row as it was; View log keeps what the run printed
                }
                // The page lost the run while the job may still be going.
                var note = trouble === 'not-started' || (trouble === 'lost' && (!doc || isRunning(row)))
                    ? word(card, trouble, '')
                    : '';
                run.note = note;
                addNote(row, note);
                mirror(row, doc);
                showText(run);
                announce(row, (pillText(row) + (note ? '. ' + note : '')).trim());
                watch();
            });
        });
    }

    // Check status, Reset progress: the report, at once in the log window.
    function reportInLog(form, row, btn) {
        var card = cardOf(row);
        var button = btn || form.querySelector('button[type="submit"], input[type="submit"]');
        var label = button ? button.textContent.replace(/[\s…]+$/, '').trim() : '';
        var run = { title: (label ? label + ': ' : '') + nameOf(row), text: '', done: false, note: '' };
        openLog(run, row.querySelector('.travel-cron-menu-toggle') || button);
        post(form, function (text) {
            run.text += text;
            showText(run);
        }).catch(function (e) {
            run.note = word(card, didNotStart(e) ? 'not-started' : 'lost', '');
        }).then(function () {
            run.done = true;
            showText(run);
        });
    }

    // Every run button of the job (Run, the menu's runs, wherever the menu
    // is, and its Run elsewhere on the page) while it runs: still focusable,
    // said to be unavailable; launch() ignores them meanwhile.
    function setBusy(row, busy) {
        var job = modeOf(row);
        each('form[data-travel-cron-show="row"]', function (form) {
            if (jobOf(form) !== job) { return; }
            Array.prototype.slice.call(form.querySelectorAll('button[type="submit"], input[type="submit"]')).forEach(function (btn) {
                if (busy) {
                    btn.setAttribute('aria-disabled', 'true');
                    btn.classList.add('disabled');
                } else {
                    btn.removeAttribute('aria-disabled');
                    btn.classList.remove('disabled');
                }
            });
        });
    }

    // ── The job's Run elsewhere on the page ──
    //
    // A Run outside the job's row carries show="row" too: a "Needs attention"
    // line's, a job's in the stopped cron's list (each line names its job in
    // data-travel-cron-for), a tool's (Recompute calendar prices, Queue images
    // for a scope). The job runs in its row, as from its own Run, and beside
    // each the row's state shows (a slot, data-travel-cron-status): while the
    // job runs, its pill and clock, wherever it was started from. When it
    // ends, a line reads as the dashboard prints it then (read again for the
    // row), or, when the dashboard has no line for the job any more, says the
    // job's name and how it ended; a tool keeps the row's state beside it.
    // "View log" follows each. The other lines, and the count in the
    // heading, stay as they were until the page is loaded again.

    // The job's lines and its tools' forms: its Run buttons outside its row
    // and its ⋯ menu.
    function placesOf(job) {
        var places = [];
        if (job === '') { return places; }
        each('[data-travel-cron-for]', function (line) {
            if (line.getAttribute('data-travel-cron-for') === job) { places.push(line); }
        });
        each('form[data-travel-cron-show="row"]', function (form) {
            if (jobOf(form) === job && !form.closest('tr[data-travel-cron-job], .travel-cron-menu, [data-travel-cron-for]')) {
                places.push(form);
            }
        });
        return places;
    }

    function isLine(place) {
        return place.hasAttribute('data-travel-cron-for');
    }

    // The slot beside a place: a line's last part, or what follows a tool's
    // form; made when $make says so.
    function slotOf(place, job, make) {
        var line = isLine(place);
        var near = line ? place.lastElementChild : place.nextElementSibling;
        if (near && near.getAttribute('data-travel-cron-status') === job) { return near; }
        if (!make) { return null; }
        var slot = document.createElement('span');
        slot.className = 'travel-cron-run-status';
        slot.setAttribute('data-travel-cron-status', job);
        if (line) {
            place.appendChild(slot);
        } else {
            place.parentNode.insertBefore(slot, place.nextSibling);
        }
        return slot;
    }

    // The row's state in a slot: its pill (with the clock tick() keeps), the
    // note if the page lost the run, and "View log", the same button each
    // time, so focus on it, or the log window it opened, keeps its place. A
    // slot of a line the dashboard printed again (data-travel-cron-bare)
    // leaves how the job ended to the line's own words.
    function fillStatus(slot, row) {
        var cell = cellOf(row);
        var log = slot.querySelector('.travel-cron-log-open');
        Array.prototype.slice.call(slot.childNodes).forEach(function (node) {
            if (node !== log) { slot.removeChild(node); }
        });
        var pill = cell ? cell.querySelector('.travel-cron-pill') : null;
        if (pill && (isRunning(row) || !slot.hasAttribute('data-travel-cron-bare'))) {
            slot.insertBefore(pill.cloneNode(true), log);
        }
        var note = cell ? cell.querySelector('[data-travel-cron-note]') : null;
        if (note) {
            var said = document.createElement('span');
            said.className = note.className;
            said.textContent = note.textContent;
            slot.insertBefore(said, log);
        }
        if (row.__travelCronLog) {
            if (!log) { slot.appendChild(logButton(row)); }
        } else if (log) {
            slot.removeChild(log);
        }
        slot.hidden = !slot.firstChild;
    }

    // The job's line in the dashboard read again, at the same level: a job of
    // the stopped cron's list, or a line of its own.
    function lineIn(doc, job, inList) {
        var lines = doc.querySelectorAll('[data-travel-cron-for]');
        for (var i = 0; i < lines.length; i++) {
            if (lines[i].getAttribute('data-travel-cron-for') === job && lines[i].classList.contains('travel-cron-stopped__job') === inList) {
                return lines[i];
            }
        }
        return null;
    }

    // A line once its job ended: as the dashboard prints it now, its Run
    // ready again; or, when the dashboard has no line for the job any more,
    // the job's name and its row's state, without its Run if the job is fine
    // now. Focus that was on the line goes to its View log, else its Run.
    function settleLine(line, row, doc) {
        var job = modeOf(row);
        var fresh = lineIn(doc, job, line.classList.contains('travel-cron-stopped__job'));
        var focused = line.contains(document.activeElement);
        var old = slotOf(line, job, false);
        var log = old ? old.querySelector('.travel-cron-log-open') : null;
        if (old) { line.removeChild(old); }
        if (fresh) {
            line.className = fresh.className;
            line.innerHTML = fresh.innerHTML;
        } else {
            var what = line.querySelector('.travel-cron-attention__text, .travel-cron-stopped__what');
            if (what) {
                var name = document.createElement('strong');
                name.textContent = nameOf(row);
                what.textContent = '';
                what.appendChild(name);
            }
            if (stateOf(row) === 'ok') {
                Array.prototype.slice.call(line.querySelectorAll('form.travel-cron-run-form')).forEach(function (form) {
                    form.parentNode.removeChild(form);
                });
            }
        }
        var slot = slotOf(line, job, true);
        if (fresh) { slot.setAttribute('data-travel-cron-bare', ''); }
        if (log) { slot.appendChild(log); }
        fillStatus(slot, row);
        initRunForms();
        if (focused) {
            var next = slot.querySelector('.travel-cron-log-open') || line.querySelector('button[type="submit"], input[type="submit"]');
            if (next) { next.focus(); }
        }
    }

    // The job's places, once its row changed: while it runs, its state beside
    // each; once it ended and the dashboard was read again ($doc), each line
    // settles; without $doc, each says what the row says.
    function mirror(row, doc) {
        var job = modeOf(row);
        var running = isRunning(row);
        placesOf(job).forEach(function (place) {
            if (doc && !running && isLine(place)) {
                settleLine(place, row, doc);
                return;
            }
            var slot = slotOf(place, job, running);
            if (slot) { fillStatus(slot, row); }
        });
    }

    // A running job's clocks: its row's, and those beside its other Run buttons.
    function clocksOf(row) {
        var job = modeOf(row);
        var clocks = Array.prototype.slice.call(row.querySelectorAll('[data-travel-cron-elapsed]'));
        each('[data-travel-cron-status]', function (slot) {
            if (slot.getAttribute('data-travel-cron-status') !== job) { return; }
            Array.prototype.slice.call(slot.querySelectorAll('[data-travel-cron-elapsed]')).forEach(function (c) {
                clocks.push(c);
            });
        });
        return clocks;
    }

    // ── The log window ──
    //
    // One <dialog> for the page, made when first needed: the run's text as it
    // comes in, Copy log and Close. Modal where the browser has showModal()
    // (Escape and a click outside close it); focus goes back to what opened it.

    function logWindow() {
        if (shared.dialog && document.body.contains(shared.dialog)) {
            return shared.dialog;
        }
        var card = document.querySelector('.travel-cron-jobs');
        var d = document.createElement('dialog');
        d.className = 'travel-cron-log';
        d.setAttribute('aria-labelledby', 'travel-cron-log-title');
        var title = document.createElement('h3');
        title.className = 'travel-cron-log__title';
        title.id = 'travel-cron-log-title';
        var pre = document.createElement('pre');
        pre.className = 'travel-cron-log__text';
        pre.tabIndex = 0; // scrolled from the keyboard
        var foot = document.createElement('div');
        foot.className = 'travel-cron-log__foot';
        var copy = document.createElement('button');
        copy.type = 'button';
        copy.className = 'btn travel-cron-log__copy';
        copy.textContent = word(card, 'log-copy', 'Copy log');
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn btn-primary travel-cron-log__close';
        close.textContent = word(card, 'log-close', 'Close');
        foot.appendChild(copy);
        foot.appendChild(close);
        d.appendChild(title);
        d.appendChild(pre);
        d.appendChild(foot);

        copy.addEventListener('click', function (e) {
            e.preventDefault();
            if (shared.dialogRun) { copyWithFeedback(copy, shared.dialogRun.text); }
        });
        close.addEventListener('click', function (e) {
            e.preventDefault();
            closeLog();
        });
        d.addEventListener('click', function (e) {
            if (e.target === d) { closeLog(); } // the backdrop
        });
        d.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && typeof d.showModal !== 'function') {
                e.preventDefault();
                closeLog();
            }
        });
        d.addEventListener('close', closed);

        document.body.appendChild(d);
        shared.dialog = d;
        return d;
    }

    function openLog(run, opener) {
        var d = logWindow();
        shared.dialogRun = run;
        shared.dialogOpener = opener || null;
        d.querySelector('.travel-cron-log__title').textContent = run.title;
        showText(run);
        if (!d.hasAttribute('open')) {
            var modal = false;
            if (typeof d.showModal === 'function') {
                try {
                    d.showModal();
                    modal = true;
                } catch (e) {
                    modal = false;
                }
            }
            if (!modal) {
                d.classList.add('travel-cron-log--pinned');
                d.setAttribute('open', '');
            }
        }
        d.querySelector('.travel-cron-log__close').focus();
    }

    // The run's text so far; the window keeps to its end if it was there.
    function showText(run) {
        var d = shared.dialog;
        if (!d || shared.dialogRun !== run) { return; }
        var pre = d.querySelector('.travel-cron-log__text');
        var atEnd = pre.scrollTop + pre.clientHeight >= pre.scrollHeight - 4;
        var text = run.text;
        if (run.note) {
            text += (text === '' ? '' : '\n') + run.note;
        }
        pre.textContent = text !== '' ? text : word(document.querySelector('.travel-cron-jobs'), 'log-empty', 'Nothing printed yet.');
        if (atEnd) {
            pre.scrollTop = pre.scrollHeight;
        }
    }

    function closeLog() {
        var d = shared.dialog;
        if (!d) { return; }
        if (typeof d.close === 'function' && !d.classList.contains('travel-cron-log--pinned')) {
            d.close(); // fires "close": closed()
            return;
        }
        d.removeAttribute('open');
        d.classList.remove('travel-cron-log--pinned');
        closed();
    }

    function closed() {
        var back = shared.dialogOpener;
        shared.dialogRun = null;
        shared.dialogOpener = null;
        if (back && document.documentElement.contains(back) && typeof back.focus === 'function') {
            back.focus();
        }
    }

    function initRunForms() {
        each('form.travel-cron-run-form', function (form) {
            if (form.__travelCronRun) { return; }
            form.__travelCronRun = true;

            // The click on the button, in the capture phase: CS-Cart's admin
            // handlers listen further up and would otherwise take it over.
            form.addEventListener('click', function (e) {
                var btn = e.target && e.target.closest ? e.target.closest('button[type="submit"], input[type="submit"]') : null;
                if (!btn || !form.contains(btn)) { return; }
                e.preventDefault();
                e.stopImmediatePropagation();
                launch(form, btn);
            }, true);

            // Any other way the form gets submitted (Enter key, requestSubmit).
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                launch(form, e.submitter || null);
            }, true);
        });
    }

    // ── "Cron commands": CLI / URL, masked on screen, copied for real ──
    //
    // A card can also offer plans (an add-on with more than one way to
    // schedule its jobs): each plan's texts ride in data-crontab-<plan>-cli
    // and -url, the card starts on data-plan, and one plan shows at a time,
    // with its hint and its count — installing two would run every job twice.
    //
    // The card is folded on load: the commands are needed once, when the
    // cron is set up, and they made the tallest card on the page.
    //
    // ── A folded card: "Cron commands", and any with data-travel-cron-fold ──
    //
    // Its heading's button unfolds it, and the browser remembers an unfolded
    // card for next time. Opening the page at the card's #id, or following
    // a link to it ("Copy the commands again"), unfolds it without
    // remembering, and so does a page that renders it unfolded (a list the
    // admin just filtered). With storage off (a private window, a policy) it
    // simply starts as the page renders it.
    var UNFOLDED = 'travelCronCommandsOpen:';

    function remembered(id) {
        try {
            return window.localStorage.getItem(UNFOLDED + id) === '1';
        } catch (e) {
            return false;
        }
    }

    function remember(id, open) {
        try {
            if (open) {
                window.localStorage.setItem(UNFOLDED + id, '1');
            } else {
                window.localStorage.removeItem(UNFOLDED + id);
            }
        } catch (e) {
            // Storage off: the card starts folded next time, as on a first visit.
        }
    }

    // A link to a folded card unfolds it before the browser scrolls there.
    // One listener for the page: it finds the card when the link is used, so
    // a card that admin AJAX navigation brought in is found too.
    function bindFoldLinks() {
        if (shared.commandLinksBound) { return; }
        shared.commandLinksBound = true;
        document.addEventListener('click', function (e) {
            var link = e.target && e.target.closest ? e.target.closest('a[href^="#"]') : null;
            var id = link ? link.getAttribute('href').slice(1) : '';
            var card = id ? document.getElementById(id) : null;
            if (card && typeof card.__travelCronUnfold === 'function') {
                card.__travelCronUnfold();
            }
        });
    }

    // "parts": what the fold hides, one element or more.
    function foldable(root, toggle, parts) {
        // "keep" remembers it (a click on the heading); a link or the page's #id does not.
        function setOpen(open, keep) {
            parts.forEach(function (part) { part.hidden = !open; });
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (keep && root.id) {
                remember(root.id, open);
            }
        }

        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            setOpen(toggle.getAttribute('aria-expanded') !== 'true', true);
        });
        root.__travelCronUnfold = function () { setOpen(true, false); };
        setOpen(toggle.getAttribute('aria-expanded') === 'true'
            || (root.id !== '' && (remembered(root.id) || window.location.hash === '#' + root.id)), false);
        bindFoldLinks();
    }

    function initFolds() {
        each('[data-travel-cron-fold]', function (root) {
            var toggle = root.querySelector('[data-travel-cron-fold-toggle]');
            var parts = Array.prototype.slice.call(root.querySelectorAll('[data-travel-cron-fold-part]'));
            if (root.__travelCronFold || !toggle || parts.length === 0) { return; }
            root.__travelCronFold = true;
            foldable(root, toggle, parts);
        });
    }

    function initCommands() {
        each('[data-travel-cron-commands]', function (root) {
            if (root.__travelCronCommands) { return; }
            root.__travelCronCommands = true;

            var pre = root.querySelector('[data-travel-cron-text]');
            var copyBtn = root.querySelector('[data-travel-cron-copy-all]');
            var formats = Array.prototype.slice.call(root.querySelectorAll('[data-travel-cron-format]'));
            var plans = Array.prototype.slice.call(root.querySelectorAll('[data-travel-cron-plan]'));
            var hints = Array.prototype.slice.call(root.querySelectorAll('[data-travel-cron-plan-hint]'));
            var counts = Array.prototype.slice.call(root.querySelectorAll('[data-travel-cron-plan-count]'));
            var toggle = root.querySelector('[data-travel-cron-commands-toggle]');
            var body = root.querySelector('[data-travel-cron-commands-body]');
            var key = root.getAttribute('data-key') || '';
            var state = { format: 'cli', plan: root.getAttribute('data-plan') || '' };

            function attr(plan, format) {
                return 'data-crontab-' + (plan === '' ? '' : plan + '-') + format;
            }

            function text() {
                return root.getAttribute(attr(state.plan, state.format === 'url' ? 'url' : 'cli')) || '';
            }

            function render() {
                if (pre) {
                    pre.textContent = key === '' ? text() : text().split(key).join(MASK);
                }
                formats.forEach(function (b) {
                    b.setAttribute('aria-pressed', b.getAttribute('data-travel-cron-format') === state.format ? 'true' : 'false');
                });
                plans.forEach(function (b) {
                    b.setAttribute('aria-pressed', b.getAttribute('data-travel-cron-plan') === state.plan ? 'true' : 'false');
                });
                hints.forEach(function (p) {
                    p.hidden = p.getAttribute('data-travel-cron-plan-hint') !== state.plan;
                });
                counts.forEach(function (c) {
                    c.hidden = c.getAttribute('data-travel-cron-plan-count') !== state.plan;
                });
            }

            if (toggle && body) {
                foldable(root, toggle, [body]);
            }

            formats.forEach(function (b) {
                b.addEventListener('click', function (e) {
                    e.preventDefault();
                    state.format = b.getAttribute('data-travel-cron-format') === 'url' ? 'url' : 'cli';
                    render();
                });
            });

            plans.forEach(function (b) {
                b.addEventListener('click', function (e) {
                    e.preventDefault();
                    var plan = b.getAttribute('data-travel-cron-plan') || '';
                    // Only a plan the card carries: any other would show an empty block.
                    if (plan !== '' && root.hasAttribute(attr(plan, 'cli'))) {
                        state.plan = plan;
                    }
                    render();
                });
            });

            if (copyBtn) {
                copyBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    copyWithFeedback(copyBtn, text());
                });
            }

            render();
        });
    }

    // ── Row ⋯ menus ──

    // Lifted onto <body> and pinned beside its button (position: fixed), so
    // the card's sideways scroll box, which also clips downwards, cannot cut
    // it off. Right edges line up with the button's; it opens upward when it
    // does not fit below and there is more room above; it stays inside the
    // window.
    function place(toggle, menu) {
        if (menu.parentNode !== document.body) {
            menu.__travelCronHome = { parent: menu.parentNode, next: menu.nextSibling };
            document.body.appendChild(menu);
        }
        menu.classList.add('travel-cron-menu--floating');

        var r = toggle.getBoundingClientRect();
        var width = menu.offsetWidth;
        var height = menu.offsetHeight;
        var viewW = document.documentElement.clientWidth || window.innerWidth;
        var viewH = window.innerHeight || document.documentElement.clientHeight;
        var below = viewH - r.bottom - GAP - EDGE;
        var above = r.top - GAP - EDGE;
        var up = height > below && above > below;

        var top = up ? r.top - GAP - height : r.bottom + GAP;
        var left = Math.min(r.right - width, viewW - EDGE - width);
        menu.style.top = Math.round(Math.max(EDGE, top)) + 'px';
        menu.style.left = Math.round(Math.max(EDGE, left)) + 'px';
        menu.setAttribute('data-placement', up ? 'up' : 'down');
    }

    // Back where the template put it, so the row is whole again.
    function putBack(menu) {
        var home = menu.__travelCronHome;
        menu.__travelCronHome = null;
        menu.classList.remove('travel-cron-menu--floating');
        menu.style.top = '';
        menu.style.left = '';
        menu.removeAttribute('data-placement');
        if (home && home.parent) {
            home.parent.insertBefore(menu, home.next && home.next.parentNode === home.parent ? home.next : null);
        }
    }

    function closeMenu() {
        var open = shared.open;
        if (!open) { return; }
        shared.open = null;
        open.menu.hidden = true;
        open.toggle.setAttribute('aria-expanded', 'false');
        putBack(open.menu);
    }

    function menuItems(menu) {
        return Array.prototype.slice.call(menu.querySelectorAll('[role="menuitem"]'));
    }

    function openMenu(toggle, menu, focusFirst) {
        closeMenu();
        menu.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        shared.open = { toggle: toggle, menu: menu };
        place(toggle, menu);
        if (focusFirst) {
            var first = menuItems(menu)[0];
            if (first) { first.focus({ preventScroll: true }); }
        }
    }

    function initMenus() {
        // A menu left open by the page this one replaced (admin AJAX
        // navigation) would stay on <body>: put it back with its old row.
        if (shared.open && !document.documentElement.contains(shared.open.toggle)) {
            closeMenu();
        }

        each('.travel-cron-menu-wrap', function (wrap) {
            if (wrap.__travelCronMenu) { return; }
            wrap.__travelCronMenu = true;
            var toggle = wrap.querySelector('.travel-cron-menu-toggle');
            var menu = wrap.querySelector('.travel-cron-menu');
            if (!toggle || !menu) { return; }

            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (shared.open && shared.open.menu === menu) { closeMenu(); return; }
                openMenu(toggle, menu, false);
            });

            toggle.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    openMenu(toggle, menu, true);
                }
            });

            menu.addEventListener('keydown', function (e) {
                var list = menuItems(menu);
                var at = list.indexOf(document.activeElement);
                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeMenu();
                    toggle.focus(); // never strand focus inside a hidden element
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (list.length) { list[(at + 1) % list.length].focus(); }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (list.length) { list[(at - 1 + list.length) % list.length].focus(); }
                } else if (e.key === 'Tab') {
                    closeMenu();
                    toggle.focus(); // the menu sits at the end of <body>: Tab moves on from its row
                }
            });

            // A copy keeps its "Copied" visible for a moment, then the menu
            // closes. A link (Run cron URL) has opened its new window by then
            // and shows nothing here, so its menu closes at once; the browser
            // follows it, nothing here stops the click. Focus left on an item
            // goes back to ⋯, never stranded in a hidden menu.
            menu.addEventListener('click', function (e) {
                var item = e.target && e.target.closest ? e.target.closest('[role="menuitem"]') : null;
                if (item) {
                    setTimeout(function () {
                        if (shared.open && shared.open.menu === menu) {
                            var hadFocus = menu.contains(document.activeElement);
                            closeMenu();
                            if (hadFocus) { toggle.focus({ preventScroll: true }); }
                        }
                    }, item.tagName === 'A' ? 0 : 900);
                }
            });
        });

        if (!shared.docBound) {
            shared.docBound = true;
            document.addEventListener('click', function (e) {
                var open = shared.open;
                if (open && !open.menu.contains(e.target) && !open.toggle.contains(e.target)) {
                    closeMenu();
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && shared.open) {
                    var t = shared.open.toggle;
                    closeMenu();
                    t.focus();
                }
            });
            // Pinned to the window, the menu would drift off its button when
            // the page (or the card) scrolls, or the window changes size.
            window.addEventListener('scroll', function (e) {
                var open = shared.open;
                if (open && !(e.target instanceof Node && open.menu.contains(e.target))) {
                    closeMenu();
                }
            }, true);
            window.addEventListener('resize', closeMenu);
        }
    }

    function init() {
        initCopyButtons();
        initRunForms();
        initRunning();
        initCommands();
        initFolds();
        initMenus();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
