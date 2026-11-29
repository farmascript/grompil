document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-kbo-check]');
    if (!button) return;

    const form = button.closest('[data-company-kbo-form]');
    const input = form?.querySelector(`#${CSS.escape(button.dataset.kboCheck || '')}`);
    const result = form?.querySelector(`[data-kbo-result="${CSS.escape(button.dataset.kboCheck || '')}"]`);
    if (!form || !input || !result) return;

    const data = new URLSearchParams({
        action: 'kbo_lookup',
        csrf_token: form.querySelector('[name="csrf_token"]')?.value || '',
        number: input.value,
    });
    button.disabled = true;
    result.textContent = button.dataset.loading || '…';
    try {
        const response = await fetch(form.dataset.kboEndpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' },
            body: data.toString(),
            credentials: 'same-origin',
        });
        const payload = await response.json();
        if (!response.ok || !payload.kbo) {
            result.textContent = payload.message || button.dataset.error || '';
            result.classList.add('text-danger');
            result.classList.remove('text-success');
            return;
        }
        const kbo = payload.kbo;
        result.textContent = [kbo.name, kbo.status].filter(Boolean).join(' · ') || (button.dataset.success || '');
        result.classList.add('text-success');
        result.classList.remove('text-danger');
    } catch {
        result.textContent = button.dataset.error || '';
        result.classList.add('text-danger');
        result.classList.remove('text-success');
    } finally {
        button.disabled = false;
    }
});
