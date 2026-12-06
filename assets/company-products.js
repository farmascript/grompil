(() => {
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
