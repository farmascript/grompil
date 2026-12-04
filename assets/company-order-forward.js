document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-order-wholesaler-select]');
    if (select) select.form?.requestSubmit();
});

document.querySelectorAll('[data-order-forward-modal]').forEach((modal) => {
    const methodStep = modal.querySelector('[data-order-step="method"]');
    const confirmStep = modal.querySelector('[data-order-step="confirm"]');
    modal.addEventListener('click', (event) => {
        const choice = event.target.closest('[data-order-method-choice="manual"]');
        if (!choice) return;
        methodStep.hidden = true;
        confirmStep.hidden = false;
        confirmStep.querySelector('button[type="submit"]')?.focus();
    });
    modal.addEventListener('hidden.bs.modal', () => {
        methodStep.hidden = false;
        confirmStep.hidden = true;
    });
});
