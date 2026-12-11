(function () {
    'use strict';

    function initReviewForm() {
        const form = document.getElementById(
            'bb-customer-review-form'
        );

        const button = document.getElementById(
            'bb-review-submit-button'
        );

        const feedback = document.getElementById(
            'bb-review-feedback'
        );

        if (!form || !button || !feedback) {
            return;
        }

        const products = Array.from(
            form.querySelectorAll('[data-review-product]')
        );

        const serviceComment = form.querySelector(
            '[name="service[comment]"]'
        );

        const originalButtonText = button.textContent.trim();

        let submitting = false;
        let submitted = false;
        let uncertain = false;

        function showFeedback(message, type) {
            feedback.textContent = message;
            feedback.dataset.state = type;
            feedback.hidden = false;
        }

        function clearFeedback() {
            feedback.textContent = '';
            feedback.hidden = true;
            delete feedback.dataset.state;
        }

        function validateFeedback() {
            let hasFeedback = false;
            let missingRating = false;

            products.forEach(function (product) {
                const selectedRatings = product.querySelectorAll(
                    'input[type="radio"]:checked'
                );

                const comment = product.querySelector('textarea');

                const hasComment = Boolean(
                    comment && comment.value.trim()
                );

                const hasProductFeedback =
                    selectedRatings.length > 0 || hasComment;

                const requiredGroups = Array.from(
                    product.querySelectorAll(
                        '[data-review-required="1"]'
                    )
                );

                if (!hasProductFeedback) {
                    return;
                }

                hasFeedback = true;

                const hasRequiredRatings =
                    requiredGroups.length > 0 &&
                    requiredGroups.every(function (group) {
                        return Boolean(
                            group.querySelector(
                                'input[type="radio"]:checked'
                            )
                        );
                    });

                if (!hasRequiredRatings) {
                    missingRating = true;
                }
            });

            if (
                serviceComment &&
                !serviceComment.disabled &&
                serviceComment.value.trim()
            ) {
                hasFeedback = true;
            }

            return {
                valid: hasFeedback && !missingRating,
                hasFeedback: hasFeedback,
                missingRating: missingRating
            };
        }

        function updateButton() {
            if (submitting || submitted || uncertain) {
                button.disabled = true;
                return;
            }

            const validation = validateFeedback();

            button.disabled = !validation.valid;

            if (validation.missingRating) {
                showFeedback(
                    'Please select an overall rating for each ' +
                    'product you choose to review.',
                    'warning'
                );
            } else {
                clearFeedback();
            }
        }

        function lockForm() {
            form.querySelectorAll(
                'input, textarea, select, button'
            ).forEach(function (field) {
                field.disabled = true;
            });
        }

        function addContinueButton(label) {
            const continueButton =
                document.createElement('button');

            continueButton.type = 'button';
            continueButton.className =
                'bb-review-submit-button';

            continueButton.textContent = label;

            continueButton.addEventListener(
                'click',
                function () {
                    window.location.reload();
                }
            );

            button.insertAdjacentElement(
                'afterend',
                continueButton
            );
        }

        form.addEventListener('input', updateButton);
        form.addEventListener('change', updateButton);

        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            if (submitting || submitted || uncertain) {
                return;
            }

            const validation = validateFeedback();

            if (!validation.valid) {
                updateButton();
                return;
            }

            const endpoint = new URL(
                form.action,
                window.location.href
            );

            if (endpoint.origin !== window.location.origin) {
                showFeedback(
                    'The review submission address is invalid.',
                    'error'
                );
                return;
            }

            const payload = new URLSearchParams(
                new FormData(form)
            );

            submitting = true;
            button.disabled = true;
            button.textContent = 'Submitting your review...';

            form.setAttribute('aria-busy', 'true');

            showFeedback(
                'Please wait while we submit your feedback.',
                'loading'
            );

            const editableFields = Array.from(
                form.querySelectorAll(
                    'input:not(:disabled), textarea:not(:disabled)'
                )
            );

            editableFields.forEach(function (field) {
                field.disabled = true;
            });

            try {
                const response = await fetch(endpoint.href, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    redirect: 'error',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: payload
                });

                const result = await response.json();

                if (
                    response.ok &&
                    result.success === true &&
                    typeof result.completed === 'boolean'
                ) {
                    submitted = true;

                    lockForm();

                    button.hidden = true;

                    if (result.completed) {
                        showFeedback(
                            'Thank you for sharing your feedback! ' +
                            'Your product reviews will be published ' +
                            'once approved.',
                            'success'
                        );
                    } else {
                        showFeedback(
                            'Thank you! Your feedback has been saved. ' +
                            'You can continue reviewing your ' +
                            'remaining products.',
                            'success'
                        );

                        addContinueButton('Continue reviewing');
                    }

                    feedback.focus();

                    // Redirect only after a confirmed successful submission.
                    if (
                        result.completed === true &&
                        result.confirmation_available === true &&
                        typeof result.confirmation_url === 'string' &&
                        result.confirmation_url.trim() !== ''
                    ) {
                        try {
                            const confirmationUrl = new URL(
                                result.confirmation_url,
                                window.location.origin
                            );

                            if (
                                confirmationUrl.origin === window.location.origin &&
                                confirmationUrl.protocol === 'https:' &&
                                confirmationUrl.username === '' &&
                                confirmationUrl.password === '' &&
                                confirmationUrl.search === '' &&
                                confirmationUrl.hash === '' &&
                                /\/customerreviews\/review\/success\/?$/.test(
                                    confirmationUrl.pathname
                                )
                            ) {
                                window.location.replace(
                                    confirmationUrl.href
                                );
                            }
                        } catch (redirectError) {
                            // Feedback is already saved.
                            // Keep the existing success message visible.
                        }
                    }

                    return;
                }

                if (
                    [400, 403, 422].includes(response.status) &&
                    result.success === false
                ) {
                    if (response.status === 403) {
                        uncertain = true;
                        lockForm();
                        button.hidden = true;

                        showFeedback(
                            'Your review session is no longer valid. ' +
                            'Please reopen your original invitation link.',
                            'error'
                        );
                    } else {
                        showFeedback(
                            'Your feedback could not be submitted. ' +
                            'Please check your review and try again.',
                            'error'
                        );
                    }

                    feedback.focus();
                    return;
                }

                throw new Error('Unexpected submission response');

            } catch (error) {
                uncertain = true;

                lockForm();

                button.hidden = true;

                showFeedback(
                    'We could not confirm whether your feedback ' +
                    'was saved. Please refresh the review page ' +
                    'before trying again.',
                    'error'
                );

                addContinueButton('Refresh review page');

                feedback.focus();

            } finally {
                submitting = false;

                form.removeAttribute('aria-busy');

                if (!submitted && !uncertain) {
                    editableFields.forEach(function (field) {
                        field.disabled = false;
                    });

                    button.textContent = originalButtonText;
                    button.disabled = !validateFeedback().valid;
                }
            }
        });

        updateButton();
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initReviewForm,
            { once: true }
        );
    } else {
        initReviewForm();
    }
})();
