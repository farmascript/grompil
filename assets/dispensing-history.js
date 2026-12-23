(() => {
    const form = document.querySelector('[data-dispensing-history-form]');
    const input = document.querySelector('[data-dispensing-history-search]');
    const dateFrom = document.querySelector('[data-history-date-from]');
    const dateTo = document.querySelector('[data-history-date-to]');
    const pageSize = document.querySelector('#history-per-page');
    const prescriptionOnly = document.querySelector('[data-history-prescription-only]');
    const withoutPrescriptionOnly = document.querySelector('[data-history-without-prescription-only]');
    const groupsContainer = document.querySelector('[data-history-groups]');
    const count = document.querySelector('[data-history-count]');
    const pagination = document.querySelector('[data-history-pagination]');
    const reprintModalElement = document.querySelector('[data-history-reprint-modal]');
    const reprintFrame = reprintModalElement?.querySelector('[data-history-reprint-frame]');
    const reprintButton = reprintModalElement?.querySelector('[data-history-reprint-confirm]');
    if (!form || !input || !groupsContainer || !count || !pagination) return;

    let timer = 0;
    let requestId = 0;
    const minimumMessage = input.dataset.minimumMessage || '';
    const emptyMessage = groupsContainer.dataset.emptyMessage || '';
    const errorMessage = groupsContainer.dataset.errorMessage || '';
    const language = (form.dataset.language || 'nl').toLowerCase();
    let reprintObjectUrl = '';

    groupsContainer.addEventListener('click', async (event) => {
        const trigger = event.target.closest('[data-history-reprint]');
        if (!trigger || !reprintFrame || !reprintButton) return;
        trigger.disabled = true;
        try {
            const response = await fetch(trigger.dataset.pdfEndpoint || '', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) throw new Error(errorMessage);
            const payload = await response.json();
            const pdfBase64 = String(payload.pdf_base64 || '');
            if (!pdfBase64) throw new Error(errorMessage);
            const binary = atob(pdfBase64);
            const bytes = new Uint8Array(binary.length);
            for (let index = 0; index < binary.length; index += 1) bytes[index] = binary.charCodeAt(index);
            const pdf = new Blob([bytes], { type: 'application/pdf' });
            if (reprintObjectUrl) URL.revokeObjectURL(reprintObjectUrl);
            reprintObjectUrl = URL.createObjectURL(pdf);
            reprintFrame.src = reprintObjectUrl;
            reprintButton.dataset.pdfBase64 = pdfBase64;
            if (window.bootstrap?.Modal) window.bootstrap.Modal.getOrCreateInstance(reprintModalElement).show();
            else window.open(reprintObjectUrl, '_blank', 'noopener');
        } catch {
            window.alert(errorMessage);
        } finally {
            trigger.disabled = false;
        }
    });

    function setCount(start, end, total) {
        count.textContent = (count.dataset.countTemplate || '')
            .replace('{start}', String(start))
            .replace('{end}', String(end))
            .replace('{total}', String(total));
    }

    function showTableMessage(message) {
        groupsContainer.replaceChildren();
        const messageElement = document.createElement('div');
        messageElement.className = 'text-center text-secondary py-4';
        messageElement.textContent = message;
        groupsContainer.append(messageElement);
    }

    function appendHighlightedText(target, value, query = input.value.trim()) {
        const text = String(value ?? '');
        target.replaceChildren();
        if (query.length < 3) {
            target.textContent = text;
            return;
        }
        const escapedQuery = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const matcher = new RegExp(escapedQuery, 'gi');
        let cursor = 0;
        let match;
        while ((match = matcher.exec(text)) !== null) {
            if (match.index > cursor) target.append(document.createTextNode(text.slice(cursor, match.index)));
            const highlighted = document.createElement('span');
            highlighted.className = 'text-danger fw-semibold';
            highlighted.textContent = match[0];
            target.append(highlighted);
            cursor = matcher.lastIndex;
        }
        if (cursor === 0) target.textContent = text;
        else if (cursor < text.length) target.append(document.createTextNode(text.slice(cursor)));
    }

    function renderRows(rows) {
        groupsContainer.replaceChildren();
        if (!rows.length) {
            showTableMessage(emptyMessage);
            return;
        }
        const sessions = new Map();
        for (const item of rows) {
            const key = String(item.history_id || item.session_id || '');
            if (!sessions.has(key)) sessions.set(key, []);
            sessions.get(key).push(item);
        }
        const label = (name) => groupsContainer.dataset[`${name}Label`] || '';
        const addHeaderItem = (header, name, value, title = '') => {
            const item = document.createElement('span');
            const prefix = document.createElement('span');
            prefix.className = 'text-secondary';
            prefix.textContent = `${label(name)}: `;
            if (title) prefix.title = title;
            const content = document.createElement('span');
            appendHighlightedText(content, String(value ?? '—'));
            item.append(prefix, content);
            header.append(item);
        };
        for (const sessionRows of sessions.values()) {
            const first = sessionRows[0];
            const card = document.createElement('section');
            card.className = 'card mb-3';
            const header = document.createElement('div');
            header.className = 'card-header d-flex align-items-center gap-3 flex-wrap';
            const date = document.createElement('strong');
            date.className = 'text-nowrap';
            appendHighlightedText(date, String(first.completed_at_display || ''));
            header.append(date);
            addHeaderItem(header, 'prescription', first.prescription_number == null ? '—' : `#${first.prescription_number}`, String(first.session_id || ''));
            if (first.dispenser_acronym) addHeaderItem(header, 'dispenser', first.dispenser_acronym);
            const prescriberName = sessionRows.find((item) => String(item.caregiver_name || '').trim() !== '')?.caregiver_name || '';
            if (prescriberName) addHeaderItem(header, 'prescriber', prescriberName);
            const recipientNames = [...new Set(sessionRows.map((item) => String(item.party_name || '').trim()).filter(Boolean))];
            const showRecipientColumn = recipientNames.length !== 1;
            if (!showRecipientColumn) {
                const recipientLabel = document.createElement('span');
                recipientLabel.textContent = 'patient: ';
                header.append(recipientLabel);
                const recipient = document.createElement('strong');
                appendHighlightedText(recipient, recipientNames[0]);
                header.append(recipient);
            }
            const correct = document.createElement('a');
            correct.className = 'btn btn-outline-secondary btn-sm history-correct-trigger';
            correct.href = `dispense.php?history_id=${encodeURIComponent(String(first.history_id || ''))}`;
            correct.title = label('correct');
            correct.setAttribute('aria-label', correct.title);
            correct.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M12.854.146a.5.5 0 0 0-.707 0L10.5 1.793 14.207 5.5l1.647-1.646a.5.5 0 0 0 0-.708zM9.793 2.5 1 11.293V15h3.707L13.5 6.207z"/></svg>';
            const reprint = document.createElement('button');
            reprint.className = 'btn btn-outline-secondary btn-sm';
            reprint.type = 'button';
            reprint.dataset.historyReprint = '';
            reprint.dataset.pdfEndpoint = `dispensing-history.php?receipt_pdf=${encodeURIComponent(String(first.history_id || ''))}`;
            reprint.title = groupsContainer.dataset.reprintLabel || '';
            reprint.setAttribute('aria-label', reprint.title);
            reprint.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 7V2h12v5h1a1 1 0 0 1 1 1v5h-3v2H3v-2H0V8a1 1 0 0 1 1-1zm1-4v4h10V3zm8 10v-3H5v3zM2 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2"/></svg>';
            header.append(reprint, correct);
            card.append(header);

            const responsive = document.createElement('div');
            responsive.className = 'table-responsive';
            const table = document.createElement('table');
            table.className = 'table table-sm table-striped table-hover align-middle mb-0 dispensing-history-lines';
            if (!showRecipientColumn) table.classList.add('dispensing-history-lines--single-recipient');
            const columnGroup = document.createElement('colgroup');
            for (let index = 0; index < (showRecipientColumn ? 4 : 3); index += 1) {
                columnGroup.append(document.createElement('col'));
            }
            table.append(columnGroup);
            const thead = table.createTHead();
            thead.className = 'visually-hidden';
            const headerRow = thead.insertRow();
            (showRecipientColumn ? ['recipient', 'status', 'product', 'quantity'] : ['status', 'product', 'quantity']).forEach((name) => {
                const cell = document.createElement('th');
                cell.textContent = label(name);
                if (name === 'quantity') cell.className = 'text-end';
                headerRow.append(cell);
            });
            const tbody = table.createTBody();
            for (const item of sessionRows) {
                const row = tbody.insertRow();
                if (showRecipientColumn) {
                    const partyName = document.createElement('span');
                    appendHighlightedText(partyName, String(item.party_name || ''));
                    if (item.customer_code) partyName.title = String(item.customer_code);
                    row.insertCell().append(partyName);
                }
                const status = document.createElement('span');
                status.className = 'badge text-bg-light';
                appendHighlightedText(status, String(item.status_code || ''));
                row.insertCell().append(status);
                const product = row.insertCell();
                const name = document.createElement('strong');
                appendHighlightedText(name, String((language === 'fr' ? item.product_name_fr : item.product_name_nl)
                    || item.product_name_nl || item.product_name_fr || ''));
                if (item.cnk_matches_query) name.classList.add('text-danger');
                if (item.cnk) name.title = String(item.cnk);
                product.append(name);
                const packageText = String((language === 'fr' ? item.package_display_fr : item.package_display_nl)
                    || item.package_display_nl || item.package_display_fr || '');
                if (packageText) {
                    const pack = document.createElement('span');
                    pack.className = 'ms-2 fw-bold';
                    if (item.cnk_matches_query) pack.classList.add('text-danger');
                    appendHighlightedText(pack, packageText);
                    product.append(pack);
                }
                const quantity = row.insertCell();
                quantity.className = 'text-end';
                quantity.textContent = String(item.quantity ?? '');
            }
            responsive.append(table);
            card.append(responsive);
            groupsContainer.append(card);
        }
    }

    function renderPagination(data) {
        pagination.replaceChildren();
        const list = document.createElement('ul');
        list.className = 'pagination pagination-sm mb-0';
        const actions = [
            [1, pagination.dataset.first, data.page === 1],
            [Math.max(1, data.page - 1), pagination.dataset.previous, data.page === 1],
            [Math.min(data.pages, data.page + 1), pagination.dataset.next, data.page >= data.pages],
            [data.pages, pagination.dataset.last, data.page >= data.pages],
        ];
        actions.forEach(([target, label, disabled]) => {
            const item = document.createElement('li');
            item.className = `page-item${disabled ? ' disabled' : ''}`;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'page-link';
            button.textContent = String(label || '');
            button.disabled = Boolean(disabled);
            button.addEventListener('click', () => { void search(Number(target)); });
            item.append(button);
            list.append(item);
        });
        pagination.append(list);
    }

    async function search(page = 1) {
        const query = input.value.trim();
        if (query.length > 0 && query.length < 3) {
            requestId += 1;
            showTableMessage(minimumMessage);
            setCount(0, 0, 0);
            pagination.replaceChildren();
            return;
        }
        if (dateFrom?.value && dateTo?.value && dateFrom.value > dateTo.value) {
            requestId += 1;
            showTableMessage(count.dataset.dateRangeError || '');
            setCount(0, 0, 0);
            pagination.replaceChildren();
            dateTo.focus();
            return;
        }
        const currentRequest = ++requestId;
        showTableMessage('…');
        const params = new URLSearchParams({
            history_api: '1', scope: 'all', q: query,
            page: String(page), per_page: String(pageSize?.value || 25),
        });
        if (dateFrom?.value) params.set('date_from', dateFrom.value);
        if (dateTo?.value) params.set('date_to', dateTo.value);
        if (prescriptionOnly?.checked) params.set('prescription_only', '1');
        if (withoutPrescriptionOnly?.checked) params.set('without_prescription_only', '1');
        try {
            const response = await fetch(`${form.action}?${params}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error(errorMessage);
            const data = await response.json();
            if (currentRequest !== requestId) return;
            renderRows(data.rows || []);
            setCount(data.total ? ((data.page - 1) * data.per_page) + 1 : 0, Math.min(data.page * data.per_page, data.total), data.total || 0);
            renderPagination(data);
            const url = new URL(form.action, window.location.href);
            if (query) url.searchParams.set('q', query);
            else url.searchParams.delete('q');
            url.searchParams.set('per_page', String(data.per_page || 25));
            url.searchParams.set('page', String(data.page || 1));
            if (dateFrom?.value) url.searchParams.set('date_from', dateFrom.value);
            else url.searchParams.delete('date_from');
            if (dateTo?.value) url.searchParams.set('date_to', dateTo.value);
            else url.searchParams.delete('date_to');
            if (prescriptionOnly?.checked) url.searchParams.set('prescription_only', '1');
            else url.searchParams.delete('prescription_only');
            if (withoutPrescriptionOnly?.checked) url.searchParams.set('without_prescription_only', '1');
            else url.searchParams.delete('without_prescription_only');
            window.history.replaceState(null, '', url);
        } catch {
            if (currentRequest === requestId) {
                showTableMessage(errorMessage);
                setCount(0, 0, 0);
                pagination.replaceChildren();
            }
        }
    }

    input.addEventListener('input', () => {
        window.clearTimeout(timer);
        const query = input.value.trim();
        if (query.length > 0 && query.length < 3) {
            search(1);
            return;
        }
        timer = window.setTimeout(() => { void search(1); }, 250);
    });
    dateFrom?.addEventListener('change', () => { void search(1); });
    dateTo?.addEventListener('change', () => { void search(1); });
    prescriptionOnly?.addEventListener('change', () => { void search(1); });
    withoutPrescriptionOnly?.addEventListener('change', () => { void search(1); });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(timer);
        void search(1);
    });
    pageSize?.addEventListener('change', () => { void search(1); });
    const initialQuery = input.value.trim();
    if (initialQuery.length >= 3) {
        const initialPage = Number(new URLSearchParams(window.location.search).get('page') || 1);
        void search(Number.isInteger(initialPage) && initialPage > 0 ? initialPage : 1);
    }
})();
