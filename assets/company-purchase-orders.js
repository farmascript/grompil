(() => {
    const modalElement = document.querySelector('[data-purchase-order-modal]');
    if (!modalElement || !window.bootstrap) return;

    const endpoint = modalElement.dataset.endpoint || 'company-purchase-orders.php';
    const title = modalElement.querySelector('[data-purchase-order-title]');
    const meta = modalElement.querySelector('[data-purchase-order-meta]');
    const vatTotals = modalElement.querySelector('[data-purchase-order-vat-totals]');
    const total = modalElement.querySelector('[data-purchase-order-total]');
    const search = modalElement.querySelector('[data-purchase-order-search]');
    const feedback = modalElement.querySelector('[data-purchase-order-feedback]');
    const tableBody = modalElement.querySelector('[data-purchase-order-lines]');
    const receiveButton = modalElement.querySelector('[data-purchase-order-receive]');
    const finalizeButton = modalElement.querySelector('[data-purchase-order-finalize]');
    const confirmModal = document.querySelector('[data-purchase-order-confirm-modal]');
    const receiveForm = confirmModal?.querySelector('[data-purchase-order-receive-form]');
    const receiveQuantities = confirmModal?.querySelector('[data-purchase-order-receive-quantities]');
    let orderLines = [];
    let requestController = null;
    let activeOrderId = '';
    let canReceive = false;
    let reviewMode = false;
    let pendingConfirmation = false;
    let preserveOrderOnHide = false;
    let receiptSubmitting = false;

    function formatAmount(value, currency = '') {
        if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) return '—';
        const formatted = Number(value).toFixed(2);
        const currencyLabel = currency === 'EUR' ? '€' : currency;
        return currencyLabel === '€' ? `${formatted}€` : `${formatted}${currencyLabel ? ` ${currencyLabel}` : ''}`;
    }

    function renderLines() {
        if (!tableBody || !feedback) return;
        tableBody.replaceChildren();
        const query = String(search?.value || '').trim().toLocaleLowerCase();
        const matchingLines = orderLines.filter((line) => [
            line.cnk, line.description, line.package, line.quantity,
            line.quantity_received, line.unit_price, line.vat_category, line.vat_rate,
        ].join(' ').toLocaleLowerCase().includes(query));

        if (orderLines.length === 0) {
            feedback.textContent = modalElement.dataset.empty || '';
            return;
        }
        if (matchingLines.length === 0) {
            feedback.textContent = modalElement.dataset.noMatch || '';
            return;
        }
        feedback.textContent = '';
        matchingLines.forEach((line) => {
            const row = tableBody.insertRow();
            const cnkCell = row.insertCell();
            const code = document.createElement('code');
            code.textContent = String(line.cnk || '');
            cnkCell.append(code);

            const descriptionCell = row.insertCell();
            descriptionCell.textContent = [line.description, line.package].filter(Boolean).join(' · ');

            const quantityCell = row.insertCell();
            quantityCell.className = 'text-end';
            quantityCell.textContent = String(line.quantity || '');

            const receivedCell = row.insertCell();
            receivedCell.className = 'text-end';
            if (canReceive && reviewMode) {
                const input = document.createElement('input');
                input.id = `field-482731-${line.id}`;
                input.className = 'form-control form-control-sm text-end ms-auto';
                input.style.maxWidth = '7rem';
                input.type = 'number';
                input.min = String(line.quantity_received || 0);
                input.step = '1';
                input.value = String(line.received_input ?? line.quantity);
                input.setAttribute('aria-label', `${modalElement.dataset.receivedLabel || 'Received'} ${line.cnk || ''}`);
                input.addEventListener('input', () => {
                    line.received_input = input.value;
                });
                receivedCell.append(input);
            } else {
                const received = Number(line.quantity_received || 0);
                receivedCell.textContent = received > 0 ? String(received) : '—';
            }

            const priceCell = row.insertCell();
            priceCell.className = 'text-end';
            if (line.unit_price) {
                const price = document.createElement('span');
                price.className = 'price-amount';
                price.textContent = formatAmount(line.unit_price, modalElement.dataset.currency || '');
                priceCell.append(price);
            } else {
                priceCell.textContent = '—';
            }

            const vatCell = row.insertCell();
            vatCell.textContent = [line.vat_category, line.vat_rate ? `${line.vat_rate}%` : ''].filter(Boolean).join(' ') || '—';
        });
    }

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-purchase-order-details]');
        if (!button) return;

        requestController?.abort();
        requestController = new AbortController();
        orderLines = [];
        activeOrderId = button.dataset.orderId || '';
        canReceive = false;
        reviewMode = false;
        if (receiveButton) receiveButton.hidden = true;
        if (finalizeButton) finalizeButton.hidden = true;
        if (title) title.textContent = button.closest('.card')?.querySelector('strong')?.textContent || 'Details';
        if (meta) meta.textContent = '';
        if (vatTotals) vatTotals.textContent = '';
        if (total) {
            total.textContent = '';
            total.title = '';
        }
        if (search) {
            search.value = '';
            search.disabled = true;
        }
        if (tableBody) tableBody.replaceChildren();
        if (feedback) feedback.textContent = modalElement.dataset.loading || '';
        bootstrap.Modal.getOrCreateInstance(modalElement).show();

        const url = new URL(endpoint, window.location.href);
        url.searchParams.set('order_details', '1');
        url.searchParams.set('order_id', button.dataset.orderId || '');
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
            canReceive = data.can_receive === true;
            orderLines.forEach((line) => {
                line.received_input = Number(line.quantity_received || 0) > 0
                    ? String(line.quantity_received)
                    : String(line.quantity || '0');
            });
            if (title) title.textContent = `${data.order_number || ''}`;
            if (meta) {
                const ordered = data.ordered_at ? `${data.ordered_label || ''}: ${data.ordered_at}` : '';
                const wholesaler = data.wholesaler ? `${data.wholesaler_label || ''}: ${data.wholesaler}` : '';
                const sent = data.sent_at ? `${data.sent_label || ''}: ${data.sent_at}` : '';
                meta.textContent = [ordered, wholesaler, sent].filter(Boolean).join(' · ');
            }
            if (vatTotals) {
                const groups = Array.isArray(data.vat_totals) ? data.vat_totals : [];
                vatTotals.textContent = groups.map((group) => `${group.code}: ${formatAmount(group.amount, data.currency || '')}`).join(' - ');
            }
            if (total) {
                total.textContent = `${data.total_label || 'Total'}${data.total_incomplete ? '*' : ''}: ${formatAmount(data.total_price, data.currency || '')}`;
                total.title = data.total_incomplete ? (data.partial_total_help || '') : '';
            }
            if (search) search.disabled = false;
            if (tableBody) modalElement.dataset.currency = data.currency || '';
            if (receiveButton) receiveButton.hidden = !canReceive;
            renderLines();
        } catch (error) {
            if (error.name === 'AbortError') return;
            if (feedback) feedback.textContent = modalElement.dataset.error || '';
        }
    });

    search?.addEventListener('input', renderLines);
    receiveButton?.addEventListener('click', () => {
        if (!canReceive) return;
        reviewMode = true;
        receiveButton.hidden = true;
        if (finalizeButton) finalizeButton.hidden = false;
        renderLines();
        if (feedback) feedback.textContent = modalElement.dataset.receiveMode || '';
    });
    finalizeButton?.addEventListener('click', () => {
        if (!receiveModalAvailable() || orderLines.length === 0) return;
        const invalidQuantity = orderLines.some((line) => {
            const value = String(line.received_input ?? '');
            const numeric = Number(value);
            return !/^\d+$/.test(value) || !Number.isSafeInteger(numeric)
                || numeric < Number(line.quantity_received || 0);
        });
        if (invalidQuantity) {
            if (feedback) feedback.textContent = modalElement.dataset.invalidQuantity || '';
            return;
        }
        const orderIdInput = receiveForm.querySelector('[name="order_id"]');
        if (orderIdInput) orderIdInput.value = activeOrderId;
        receiveQuantities.replaceChildren();
        orderLines.forEach((line) => {
            const input = document.createElement('input');
            input.id = `field-731604-${line.id}`;
            input.type = 'hidden';
            input.name = `received_quantities[${line.id}]`;
            input.value = String(line.received_input ?? line.quantity_received ?? line.quantity ?? '0');
            receiveQuantities.append(input);
        });
        pendingConfirmation = true;
        preserveOrderOnHide = true;
        bootstrap.Modal.getOrCreateInstance(modalElement).hide();
    });

    function receiveModalAvailable() {
        return Boolean(confirmModal && receiveForm && receiveQuantities);
    }

    modalElement.addEventListener('hidden.bs.modal', () => {
        if (pendingConfirmation) {
            pendingConfirmation = false;
            bootstrap.Modal.getOrCreateInstance(confirmModal).show();
            return;
        }
        if (preserveOrderOnHide) return;
        requestController?.abort();
        requestController = null;
        orderLines = [];
        canReceive = false;
        reviewMode = false;
        activeOrderId = '';
        if (search) {
            search.value = '';
            search.disabled = false;
        }
        if (tableBody) tableBody.replaceChildren();
        if (feedback) feedback.textContent = '';
        if (meta) meta.textContent = '';
        if (vatTotals) vatTotals.textContent = '';
        if (total) {
            total.textContent = '';
            total.title = '';
        }
        if (receiveButton) receiveButton.hidden = true;
        if (finalizeButton) finalizeButton.hidden = true;
    });
    modalElement.addEventListener('shown.bs.modal', () => {
        preserveOrderOnHide = false;
        if (!search?.disabled) search?.focus();
    });
    confirmModal?.addEventListener('hidden.bs.modal', () => {
        if (!receiptSubmitting) bootstrap.Modal.getOrCreateInstance(modalElement).show();
    });
    receiveForm?.addEventListener('submit', () => {
        receiptSubmitting = true;
    });
})();
