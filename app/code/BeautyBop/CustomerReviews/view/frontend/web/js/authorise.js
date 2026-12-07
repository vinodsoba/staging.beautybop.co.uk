(function () {
    'use strict';

    const form = document.getElementById('review-authorisation');
    const tokenInput = document.getElementById('review-token');
    const status = document.getElementById('review-status');
    const card = document.getElementById('review-card');
    const heading = document.getElementById('review-heading');

    if (!form || !tokenInput || !status || !card || !heading) {
        return;
    }

    function showError(message) {
        card.classList.remove('is-loading');
        card.classList.add('is-error');

        heading.textContent = 'Unable to open your invitation';
        status.textContent = message;
    }

    const token = window.location.hash.substring(1);

    try {
        window.history.replaceState(
            null,
            '',
            window.location.pathname
        );
    } catch (error) {
        showError(
            'Unable to securely open your review invitation.'
        );
        return;
    }

    if (!/^[a-f0-9]{64}$/.test(token)) {
        showError(
            'Your review invitation is invalid or has expired. ' +
            'Please check the original link in your email.'
        );
        return;
    }

    card.classList.remove('is-error');
    card.classList.add('is-loading');

    heading.textContent = 'Verifying your invitation';

    status.textContent =
        'Please wait while we securely open your review page.';

    tokenInput.value = token;

    form.submit();
})();
