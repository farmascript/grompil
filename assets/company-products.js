(() => {
    document.querySelectorAll('[data-company-wholesaler-search]').forEach((input) => {
        const options = document.querySelectorAll('#product-wholesaler-options option');
        const idInput = document.querySelector('[data-company-wholesaler-id]');
        const updateId = () => {
            const selectedOption = [...options].find((option) => option.value === input.value.trim());
            if (idInput) idInput.value = selectedOption?.dataset.companyId || '0';
        };
        input.addEventListener('input', updateId);
        input.addEventListener('change', updateId);
    });

    const locationCodeInput = document.querySelector('#product-location-code');
    const locationDescriptionInput = document.querySelector('#product-location-description');
    locationCodeInput?.addEventListener('input', () => {
        const option = [...document.querySelectorAll('#company-location-code-options option')]
            .find((item) => item.value.toLocaleLowerCase() === locationCodeInput.value.trim().toLocaleLowerCase());
        if (option && locationDescriptionInput) locationDescriptionInput.value = option.dataset.description || '';
    });

    const wholesalerManagerModal = document.querySelector('[data-company-wholesaler-manager-modal]');
    if (wholesalerManagerModal) {
        wholesalerManagerModal.addEventListener('hidden.bs.modal', () => window.location.reload());
    }

    const locationOverviewModal = document.querySelector('[data-company-location-overview]');
    if (locationOverviewModal && window.bootstrap) {
        const locationModal = window.bootstrap.Modal.getOrCreateInstance(locationOverviewModal);
        const title = locationOverviewModal.querySelector('[data-location-overview-title]');
        const rows = locationOverviewModal.querySelector('[data-location-overview-rows]');
        const feedback = locationOverviewModal.querySelector('[data-location-overview-feedback]');
        document.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-location-overview]');
            if (!button) return;
            const code = String(button.dataset.locationOverview || '');
            title.textContent = `${title.dataset.label || title.textContent} · ${code}`;
            rows.replaceChildren();
            feedback.textContent = locationOverviewModal.dataset.loading || '';
            locationModal.show();
            const url = new URL(locationOverviewModal.dataset.endpoint || window.location.href, window.location.href);
            url.searchParams.set('location_overview', '1');
            url.searchParams.set('location_code', code);
            try {
                const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('location_overview_failed');
                const data = await response.json();
                const items = data.results || [];
                feedback.textContent = items.length ? '' : (locationOverviewModal.dataset.empty || '');
                items.forEach((item) => {
                    const row = rows.insertRow();
                    const cnkCell = row.insertCell();
                    cnkCell.textContent = item.cnk || '';
                    const descriptionCell = row.insertCell();
                    descriptionCell.textContent = item.description || '';
                    const stockCell = row.insertCell();
                    stockCell.className = 'text-end';
                    stockCell.textContent = String(item.stock ?? '0');
                });
            } catch (error) {
                feedback.textContent = locationOverviewModal.dataset.error || '';
            }
        });
    }

    const locationAddModal = document.querySelector('#productLocationAddModal');
    const productManageModal = document.querySelector('#companyProductManageModal');
    if (locationAddModal && window.bootstrap) {
        const locationAdd = window.bootstrap.Modal.getOrCreateInstance(locationAddModal);
        const productManage = productManageModal
            ? window.bootstrap.Modal.getOrCreateInstance(productManageModal)
            : null;
        let reopenProductManage = false;

        document.addEventListener('click', (event) => {
            if (!event.target.closest('[data-company-location-add-open]')) return;
            if (!productManageModal?.classList.contains('show')) {
                locationAdd.show();
                return;
            }

            reopenProductManage = true;
            productManageModal.addEventListener('hidden.bs.modal', () => locationAdd.show(), { once: true });
            productManage.hide();
        });

        locationAddModal.addEventListener('hidden.bs.modal', () => {
            if (!reopenProductManage || !productManage) return;
            reopenProductManage = false;
            productManage.show();
        });
    }

    const manageModal = document.querySelector('#companyProductManageModal');
    if (manageModal && window.bootstrap) {
        const modal = window.bootstrap.Modal.getOrCreateInstance(manageModal);
        modal.show();
        manageModal.addEventListener('hidden.bs.modal', () => {
            const url = new URL(window.location.href);
            url.searchParams.delete('product_id');
            window.history.replaceState({}, '', url);
        });
    }

    document.querySelectorAll('[data-company-products-per-page]').forEach((perPageSelect) => {
        perPageSelect.addEventListener('change', () => perPageSelect.form?.requestSubmit());
    });

    const form = document.querySelector('[data-company-product-search-form]');
    const input = document.querySelector('[data-company-product-search-input]');
    const list = document.querySelector('[data-company-product-suggestions]');
    const addForm = document.querySelector('[data-company-product-add-form]');
    if (!form || !input || !list || !addForm) return;

    let timer = null;
    let request = null;
    let activeIndex = -1;

    const positionList = () => {
        if (list.classList.contains('d-none')) return;
        const bounds = input.getBoundingClientRect();
        list.style.left = `${Math.max(8, bounds.left)}px`;
        list.style.top = `${bounds.bottom + 4}px`;
        list.style.width = `${Math.min(bounds.width, window.innerWidth - 16)}px`;
    };

    const close = () => {
        list.replaceChildren();
        list.classList.add('d-none');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        activeIndex = -1;
    };

    const buttons = () => [...list.querySelectorAll('button[role="option"]')];

    const setActive = (index) => {
        const options = buttons();
        if (!options.length) return;
        activeIndex = (index + options.length) % options.length;
        options.forEach((option, optionIndex) => {
            const active = optionIndex === activeIndex;
            option.classList.toggle('active', active);
            option.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        input.setAttribute('aria-activedescendant', options[activeIndex].id);
        options[activeIndex].scrollIntoView({ block: 'nearest' });
    };

    const selectProduct = (product) => {
        addForm.elements.cnk.value = product.cnk || '';
        addForm.elements.description.value = product.description || '';
        addForm.elements.q.value = input.value.trim();
        addForm.requestSubmit();
    };

    const render = (results) => {
        list.replaceChildren();
        activeIndex = -1;
        for (const [index, product] of results.entries()) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'list-group-item list-group-item-action';
            button.id = `company-product-option-${index}`;
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', 'false');
            button.tabIndex = -1;

            const title = document.createElement('strong');
            title.className = 'd-block';
            title.textContent = `${product.cnk || ''} — ${product.description || ''}`;
            button.append(title);
            if (product.package_display) {
                const packageLine = document.createElement('small');
                packageLine.className = 'd-block text-secondary';
                packageLine.textContent = product.package_display;
                button.append(packageLine);
            }
            const action = document.createElement('span');
            action.className = 'btn btn-sm btn-outline-primary mt-2';
            action.textContent = form.dataset.addLabel || '';
            button.append(action);
            button.addEventListener('mousedown', (event) => {
                if (event.button === 0) event.preventDefault();
            });
            button.addEventListener('click', () => selectProduct(product));
            list.append(button);
        }
        if (!results.length) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item text-secondary small';
            empty.textContent = form.dataset.noResults || '';
            list.append(empty);
        }
        list.classList.remove('d-none');
        input.setAttribute('aria-expanded', 'true');
        positionList();
    };

    input.addEventListener('input', () => {
        window.clearTimeout(timer);
        if (request) request.abort();
        const query = input.value.trim();
        close();
        if (query.length < 3) return;

        timer = window.setTimeout(async () => {
            request = new AbortController();
            try {
                const url = new URL(form.dataset.searchUrl, window.location.href);
                url.searchParams.set('catalog_suggest', '1');
                url.searchParams.set('q', query);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: request.signal,
                });
                if (!response.ok) throw new Error('search_unavailable');
                const data = await response.json();
                if (input.value.trim() !== query) return;
                render(data.results || []);
            } catch (error) {
                if (error.name === 'AbortError') return;
                list.replaceChildren();
                const message = document.createElement('div');
                message.className = 'list-group-item text-danger small';
                message.textContent = form.dataset.searchUnavailable || '';
                list.append(message);
                list.classList.remove('d-none');
                input.setAttribute('aria-expanded', 'true');
                positionList();
            }
        }, 200);
    });

    input.addEventListener('keydown', (event) => {
        const options = buttons();
        if (event.key === 'Escape' && !list.classList.contains('d-none')) {
            event.preventDefault();
            close();
        } else if (options.length && event.key === 'ArrowDown') {
            event.preventDefault();
            setActive(activeIndex + 1);
        } else if (options.length && event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(activeIndex < 0 ? options.length - 1 : activeIndex - 1);
        } else if (options.length && event.key === 'Enter') {
            event.preventDefault();
            options[activeIndex < 0 ? 0 : activeIndex].click();
        }
    });

    input.addEventListener('blur', () => window.setTimeout(() => {
        if (!list.contains(document.activeElement)) close();
    }, 100));
    window.addEventListener('resize', positionList);
    window.addEventListener('scroll', positionList, true);
})();
