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
    let orderLines = [];
    let requestController = null;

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
            line.unit_price, line.vat_category, line.vat_rate,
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
            renderLines();
        } catch (error) {
            if (error.name === 'AbortError') return;
            if (feedback) feedback.textContent = modalElement.dataset.error || '';
        }
    });

    search?.addEventListener('input', renderLines);
    modalElement.addEventListener('shown.bs.modal', () => {
        if (!search?.disabled) search?.focus();
    });
    modalElement.addEventListener('hidden.bs.modal', () => {
        requestController?.abort();
        requestController = null;
        orderLines = [];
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
    });
})();
