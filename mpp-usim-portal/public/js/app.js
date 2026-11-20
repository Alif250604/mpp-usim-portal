// Prevent accidental duplicate submissions and show a loading state (shared rule 8).
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.submitting === '1') {
        if (form.dataset && form.dataset.submitting === '1') { event.preventDefault(); }
        return;
    }

    // Optional confirmation, e.g. for account decisions.
    var submitter = event.submitter;
    var confirmText = (submitter && submitter.dataset.confirm) || form.dataset.confirm;
    if (confirmText && !window.confirm(confirmText)) {
        event.preventDefault();
        return;
    }

    form.dataset.submitting = '1';
    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
        btn.disabled = true;
        if (btn === submitter && btn.dataset.loadingText) {
            btn.textContent = btn.dataset.loadingText;
        }
    });

    // Keep the clicked button's name/value (disabled buttons are not submitted).
    if (submitter && submitter.name) {
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = submitter.name;
        hidden.value = submitter.value;
        form.appendChild(hidden);
    }
});

// Re-enable forms if the user navigates back to a cached page.
window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
        form.dataset.submitting = '';
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) { btn.disabled = false; });
    });
});

// Print buttons on reports (data-print), 20 Nov 2026.
document.addEventListener('click', function (event) {
    if (event.target.closest('[data-print]')) { window.print(); }
});
