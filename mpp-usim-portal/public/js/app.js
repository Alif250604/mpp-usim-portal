// Shared interaction for every portal page (UI and responsiveness pass, 24 Nov 2026).
// No inline scripts (the CSP allows only this site's files). Works without it too: forms still submit.
(function () {
    'use strict';

    var announcer = document.getElementById('mpp-announcer');
    function announce(text) {
        if (!announcer) { return; }
        announcer.textContent = '';
        window.setTimeout(function () { announcer.textContent = text; }, 50);
    }

    /* ---------- Branded confirmation dialog (replaces window.confirm) ----------
       On the button or form: data-confirm="Question?" and optionally data-confirm-title, data-confirm-ok
       (e.g. "Cancel email"), data-confirm-cancel (e.g. "Keep scheduled") and data-confirm-danger. */
    var dialogEl = null, dialog = null, pending = null;

    function buildDialog() {
        dialogEl = document.createElement('div');
        dialogEl.className = 'modal fade mpp-dialog';
        dialogEl.tabIndex = -1;
        dialogEl.setAttribute('aria-hidden', 'true');
        dialogEl.setAttribute('aria-labelledby', 'mpp-dialog-title');
        dialogEl.setAttribute('aria-describedby', 'mpp-dialog-body');
        dialogEl.innerHTML =
            '<div class="modal-dialog modal-dialog-centered"><div class="modal-content">' +
            '<div class="modal-header"><h2 class="modal-title h5" id="mpp-dialog-title"></h2></div>' +
            '<div class="modal-body" id="mpp-dialog-body"></div>' +
            '<div class="modal-footer">' +
            '<button type="button" class="btn btn-outline-secondary" data-dialog-cancel></button>' +
            '<button type="button" class="btn" data-dialog-ok></button>' +
            '</div></div></div>';
        document.body.appendChild(dialogEl);
        dialog = window.bootstrap ? new window.bootstrap.Modal(dialogEl, { backdrop: true, keyboard: true }) : null;

        dialogEl.querySelector('[data-dialog-ok]').addEventListener('click', function () {
            var p = pending;
            pending = null;
            if (p) { p.confirmed = true; }
            dialog.hide();
            if (p) {
                p.form.dataset.confirmed = '1';
                if (p.form.requestSubmit) { p.form.requestSubmit(p.submitter || undefined); } else { p.form.submit(); }
            }
        });
        dialogEl.querySelector('[data-dialog-cancel]').addEventListener('click', function () { dialog.hide(); });
        // Focus goes back to the control that opened the dialog.
        dialogEl.addEventListener('hidden.bs.modal', function () {
            var back = dialogEl._returnFocus;
            dialogEl._returnFocus = null;
            if (back && document.contains(back) && !(back.form && back.form.dataset.submitting === '1')) { back.focus(); }
        });
        dialogEl.addEventListener('shown.bs.modal', function () { dialogEl.querySelector('[data-dialog-cancel]').focus(); });
    }

    function askConfirmation(form, submitter, source) {
        if (!dialogEl) { buildDialog(); }
        if (!dialog) { return window.confirm(source.dataset.confirm); } // Bootstrap missing: plain fallback
        var danger = source.dataset.confirmDanger !== undefined;
        dialogEl.querySelector('#mpp-dialog-title').textContent = source.dataset.confirmTitle || 'Please confirm';
        dialogEl.querySelector('#mpp-dialog-body').textContent = source.dataset.confirm;
        var ok = dialogEl.querySelector('[data-dialog-ok]');
        ok.textContent = source.dataset.confirmOk || (submitter && submitter.textContent.trim()) || 'Continue';
        ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
        dialogEl.querySelector('[data-dialog-cancel]').textContent = source.dataset.confirmCancel || 'Go back';
        dialogEl._returnFocus = submitter || document.activeElement;
        pending = { form: form, submitter: submitter };
        dialog.show();
        return false;
    }

    /* ---------- Submissions: confirmation, busy state, no duplicates ---------- */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) { return; }
        if (form.dataset.submitting === '1') { event.preventDefault(); return; }

        var submitter = event.submitter || null;
        var source = (submitter && submitter.dataset.confirm) ? submitter : (form.dataset.confirm ? form : null);
        if (source && form.dataset.confirmed !== '1') {
            event.preventDefault();
            if (askConfirmation(form, submitter, source) === true) {
                form.dataset.confirmed = '1';
                form.requestSubmit ? form.requestSubmit(submitter || undefined) : form.submit();
            }
            return;
        }
        delete form.dataset.confirmed;

        form.dataset.submitting = '1';
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
            btn.disabled = true;
            if (btn === submitter && btn.dataset.loadingText) {
                if (!btn.dataset.originalLabel) { btn.dataset.originalLabel = btn.innerHTML; }
                // data-loading-later: the busy text when the form's "when" choice is "later" (e-mail form).
                var later = btn.dataset.loadingLater && form.querySelector('input[name="when"][value="later"]:checked');
                btn.textContent = later ? btn.dataset.loadingLater : btn.dataset.loadingText;
                btn.setAttribute('aria-busy', 'true');
            }
        });

        // Keep the clicked button's name/value (disabled buttons are not submitted).
        if (submitter && submitter.name) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = submitter.name;
            hidden.value = submitter.value;
            hidden.dataset.submitterCopy = '1';
            form.appendChild(hidden);
        }
    });

    // Back on a page from the browser cache (or after a failed attempt): give every action back.
    function restoreForms() {
        document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
            form.dataset.submitting = '';
            form.removeAttribute('aria-busy');
            form.querySelectorAll('input[data-submitter-copy]').forEach(function (i) { i.remove(); });
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
                btn.disabled = false;
                btn.removeAttribute('aria-busy');
                if (btn.dataset.originalLabel) { btn.innerHTML = btn.dataset.originalLabel; delete btn.dataset.originalLabel; }
            });
        });
    }
    window.addEventListener('pageshow', restoreForms);

    /* ---------- Toasts ---------- */
    function hideToast(toast) {
        if (!toast || toast.classList.contains('is-hiding')) { return; }
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        toast.classList.add('is-hiding');
        window.setTimeout(function () { toast.remove(); }, reduce ? 0 : 180);
    }
    document.querySelectorAll('[data-toast]').forEach(function (toast) {
        var timer = null;
        function start() { timer = window.setTimeout(function () { hideToast(toast); }, 6000); }
        function stop() { window.clearTimeout(timer); }
        toast.addEventListener('mouseenter', stop);
        toast.addEventListener('mouseleave', start);
        toast.addEventListener('focusin', stop);
        toast.addEventListener('focusout', start);
        start();
    });
    document.addEventListener('click', function (event) {
        var close = event.target.closest('[data-toast-close]');
        if (close) { hideToast(close.closest('[data-toast]')); }
    });

    /* ---------- Sun/moon theme toggle ---------- */
    var root = document.documentElement;
    function setTheme(theme) {
        root.setAttribute('data-mpp-theme', theme);
        root.setAttribute('data-bs-theme', theme);
        document.querySelectorAll('[data-theme-toggle]').forEach(function (b) { b.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false'); });
        // Keep Settings > Appearance in step when it is on the page.
        document.querySelectorAll('input[name="theme"]').forEach(function (r) { r.checked = (r.value === theme); });
    }
    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-theme-toggle]');
        if (!toggle) { return; }
        var previous = root.getAttribute('data-mpp-theme') === 'dark' ? 'dark' : 'light';
        var next = previous === 'dark' ? 'light' : 'dark';
        setTheme(next); // instant: no reload, scroll position and unfinished forms stay as they are
        announce(next === 'dark' ? 'Dark mode on' : 'Dark mode off');

        var token = document.querySelector('meta[name="csrf-token"]');
        var body = new URLSearchParams({ _method: 'PUT', theme: next });
        fetch(toggle.dataset.url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '', 'X-Requested-With': 'XMLHttpRequest' },
            body: body,
            credentials: 'same-origin'
        }).then(function (r) { if (!r.ok) { throw new Error(String(r.status)); } })
          .catch(function () {
              setTheme(previous);
              announce('Dark mode could not be saved. Check your connection and try again.');
          });
    });

    /* ---------- Show the date field only when "Schedule" is chosen (e-mail form) ---------- */
    document.querySelectorAll('[data-reveal-when]').forEach(function (target) {
        var name = target.dataset.revealWhen, value = target.dataset.revealValue;
        var radios = document.querySelectorAll('input[type="radio"][name="' + name + '"]');
        function sync() {
            var chosen = document.querySelector('input[type="radio"][name="' + name + '"]:checked');
            var show = chosen && chosen.value === value;
            target.hidden = !show;
            target.querySelectorAll('input, select, textarea').forEach(function (f) { f.disabled = !show; });
        }
        radios.forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    });

    // Print buttons on reports (data-print), 20 Nov 2026.
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-print]')) { window.print(); }
    });
})();
