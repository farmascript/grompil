(() => {
    const modal = document.querySelector('[data-order-roll-modal]');
    if (!modal || !window.bootstrap) return;

    const endpoint = modal.dataset.endpoint || 'company-products.php';
    const title = modal.querySelector('[data-order-roll-title]');
    const meta = modal.querySelector('[data-order-roll-meta]');
    const counts = modal.querySelector('[data-order-roll-counts]');
    const vatTotals = modal.querySelector('[data-order-roll-vat-totals]');
    const total = modal.querySelector('[data-order-roll-total]');
    const search = modal.querySelector('[data-order-roll-search]');
    const feedback = modal.querySelector('[data-order-roll-feedback]');
    const tableBody = modal.querySelector('[data-order-roll-lines]');
    const forwardButton = modal.querySelector('[data-order-roll-forward]');
    const targetWholesalerWrap = modal.querySelector('[data-order-roll-target-wholesaler-wrap]');
    const targetWholesalerSelect = modal.querySelector('[data-order-roll-target-wholesaler]');
    const forwardModal = document.querySelector('[data-order-forward-modal]');
    const forwardForm = forwardModal?.querySelector('[data-order-forward-form]');
    let orderLines = [];
    let requestController = null;
    let pendingForward = false;

    function formatAmount(value, currency = 'EUR') {
        if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) return '—';
        const amount = Number(value).toFixed(2);
        return currency === 'EUR' ? `${amount}€` : `${amount}${currency ? ` ${currency}` : ''}`;
    }

    function renderLines() {
        if (!tableBody || !feedback) return;
        tableBody.replaceChildren();
        const query = String(search?.value || '').trim().toLocaleLowerCase();
        const matches = orderLines.filter((line) => [line.cnk, line.description, line.package, line.stock, line.quantity, line.unit_price, line.vat_category]
            .join(' ').toLocaleLowerCase().includes(query));
        if (orderLines.length === 0) {
            feedback.textContent = modal.dataset.empty || '';
            return;
        }
        if (matches.length === 0) {
            feedback.textContent = modal.dataset.noMatch || '';
            return;
        }
        feedback.textContent = '';
        matches.forEach((line) => {
            const row = tableBody.insertRow();
            const cnkCell = row.insertCell();
            const code = document.createElement('code');
            code.textContent = String(line.cnk || '');
            cnkCell.append(code);
            const descriptionCell = row.insertCell();
            descriptionCell.textContent = [line.description, line.package].filter(Boolean).join(' · ') || '—';
            const stockCell = row.insertCell();
            stockCell.className = 'text-end';
            stockCell.textContent = String(line.stock ?? '0');
            const quantityCell = row.insertCell();
            quantityCell.className = 'text-end';
            quantityCell.textContent = String(line.quantity || '');
            const priceCell = row.insertCell();
            priceCell.className = 'text-end text-nowrap';
            priceCell.textContent = formatAmount(line.unit_price, 'EUR');
            const vatCell = row.insertCell();
            vatCell.textContent = String(line.vat_category || '—');
        });
    }

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-order-roll-details]');
        if (!button) return;

        requestController?.abort();
        requestController = new AbortController();
        orderLines = [];
        const isUnassigned = button.dataset.wholesalerId === 'null';
        modal.dataset.activeOrderScope = isUnassigned ? 'unassigned' : 'preferred';
        modal.dataset.activeWholesalerId = isUnassigned ? '' : (button.dataset.wholesalerId || '');
        modal.dataset.activeWholesalerName = button.dataset.wholesalerName || '';
        targetWholesalerWrap?.classList.toggle('d-none', !isUnassigned);
        if (targetWholesalerSelect) {
            targetWholesalerSelect.disabled = !isUnassigned;
            targetWholesalerSelect.value = '';
        }
        if (title) title.textContent = button.dataset.wholesalerName || '';
        if (meta) meta.textContent = '';
        if (counts) counts.textContent = '';
        if (vatTotals) vatTotals.textContent = '';
        if (total) total.textContent = '';
        if (search) {
            search.value = '';
            search.disabled = true;
        }
        if (forwardButton) forwardButton.disabled = true;
        tableBody?.replaceChildren();
        if (feedback) feedback.textContent = modal.dataset.loading || '';
        bootstrap.Modal.getOrCreateInstance(modal).show();

        const url = new URL(endpoint, window.location.href);
        url.searchParams.set('order_roll', '1');
        url.searchParams.set('order_details', '1');
        url.searchParams.set('wholesaler_id', button.dataset.wholesalerId || '');
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: requestController.signal,
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'order_unavailable');
            orderLines = Array.isArray(data.lines) ? data.lines : [];
            if (meta) meta.textContent = `${modal.dataset.wholesalerLabel || ''}: ${button.dataset.wholesalerName || ''}`;
            if (counts) counts.textContent = `${modal.dataset.linesLabel || ''}: ${data.line_count || 0} · ${modal.dataset.productsLabel || ''}: ${data.product_count || 0}`;
            if (vatTotals) {
                vatTotals.textContent = (Array.isArray(data.vat_totals) ? data.vat_totals : [])
                    .map((group) => `${group.code}: ${formatAmount(group.amount, data.currency)}`).join(' · ');
            }
            if (total) {
                const totalText = data.total_price === null && data.total_incomplete ? '* —' : `${data.total_incomplete ? '* ' : ''}${formatAmount(data.total_price, data.currency)}`;
                total.textContent = `${data.total_label || modal.dataset.totalLabel || 'Totaal'}: ${totalText}`;
                total.title = data.total_incomplete ? (data.partial_total_help || modal.dataset.partialTotalHelp || '') : '';
            }
            if (search) search.disabled = false;
            if (forwardButton) {
                forwardButton.disabled = orderLines.length === 0
                    || (modal.dataset.activeOrderScope === 'unassigned' && !targetWholesalerSelect?.value);
            }
            renderLines();
        } catch (error) {
            if (error.name === 'AbortError') return;
            if (feedback) feedback.textContent = modal.dataset.error || '';
        }
    });

    search?.addEventListener('input', renderLines);
    targetWholesalerSelect?.addEventListener('change', () => {
        const selected = targetWholesalerSelect.selectedOptions[0];
        modal.dataset.activeWholesalerId = targetWholesalerSelect.value || '';
        modal.dataset.activeWholesalerName = targetWholesalerSelect.value ? (selected?.textContent || '') : '';
        if (forwardButton) forwardButton.disabled = orderLines.length === 0 || !targetWholesalerSelect.value;
    });
    forwardButton?.addEventListener('click', () => {
        if (!forwardModal || !forwardForm || !modal.dataset.activeWholesalerId) return;
        const wholesalerIdInput = forwardForm.querySelector('[name="wholesaler_company_id"]');
        const orderScopeInput = forwardForm.querySelector('[name="order_roll_scope"]');
        const wholesalerLabel = forwardModal.querySelector('[data-order-confirm-wholesaler]');
        if (wholesalerIdInput) wholesalerIdInput.value = modal.dataset.activeWholesalerId;
        if (orderScopeInput) orderScopeInput.value = modal.dataset.activeOrderScope || 'preferred';
        if (wholesalerLabel) wholesalerLabel.textContent = modal.dataset.activeWholesalerName || '';
        pendingForward = true;
        bootstrap.Modal.getOrCreateInstance(modal).hide();
    });

    modal.addEventListener('hidden.bs.modal', () => {
        requestController?.abort();
        requestController = null;
        orderLines = [];
        if (search) {
            search.value = '';
            search.disabled = false;
        }
        tableBody?.replaceChildren();
        if (feedback) feedback.textContent = '';
        if (meta) meta.textContent = '';
        if (counts) counts.textContent = '';
        if (vatTotals) vatTotals.textContent = '';
        if (total) total.textContent = '';
        if (pendingForward && forwardModal) {
            pendingForward = false;
            bootstrap.Modal.getOrCreateInstance(forwardModal).show();
        }
    });
    modal.addEventListener('shown.bs.modal', () => {
        if (!search?.disabled) search?.focus();
    });
})();
