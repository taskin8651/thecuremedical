(() => {
    const summary = document.querySelector('[data-cart-total]');
    const badges = document.querySelectorAll('.cart-nav-count, .cart-bottom-count');
    const cartLink = document.querySelector('.cart-nav-link');
    let pending = Promise.resolve();

    for (const form of document.querySelectorAll('[data-cart-stepper]')) {
        const current = form.querySelector('[data-cart-quantity]');
        const buttons = form.querySelectorAll('[data-cart-step]');
        const error = form.parentElement.querySelector('[data-cart-quantity-error]');

        form.addEventListener('submit', event => {
            const step = Number(event.submitter?.dataset.cartStep);
            if (step !== 1 && step !== -1) return;
            event.preventDefault();

            // Use the last saved quantity when the request starts, including for rapid taps.
            pending = pending.then(async () => {
                const quantity = Number(current.textContent) + step;
                if (quantity < 1 || quantity > 1000) return;

                const body = new FormData(form);
                body.set('quantity', String(quantity));
                error.hidden = true;
                form.setAttribute('aria-busy', 'true');

                try {
                    const response = await fetch(form.action, {
                        method: 'POST', body, headers: { Accept: 'application/json' },
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        const message = data.errors?.quantity?.[0] || data.errors?.product?.[0];
                        throw new Error(message || (response.status === 419
                            ? 'Your session expired. Reload the cart to continue.'
                            : 'Could not save the quantity. Please try again.'));
                    }

                    current.textContent = data.quantity;
                    summary.textContent = data.count;
                    for (const badge of badges) badge.textContent = data.count;
                    cartLink?.setAttribute('aria-label', `Cart, ${data.count} items`);
                    for (const button of buttons) {
                        const next = data.quantity + Number(button.dataset.cartStep);
                        button.value = next;
                        button.disabled = next < 1 || next > 1000;
                    }
                } catch (failure) {
                    error.textContent = failure instanceof SyntaxError || failure instanceof TypeError
                        ? 'Could not save the quantity. Please try again.' : failure.message;
                    error.hidden = false;
                } finally {
                    form.removeAttribute('aria-busy');
                }
            });
        });
    }
})();
