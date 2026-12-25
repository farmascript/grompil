(() => {
    const page = document.querySelector('[data-dispense-page]');
    if (!page) return;

    const rememberMeCountdown = document.querySelector('[data-remember-me-countdown]');
    if (rememberMeCountdown) {
        const expiry = Number(rememberMeCountdown.dataset.expiresAt);
        const template = rememberMeCountdown.dataset.template || '{time}';
        const hourSuffix = rememberMeCountdown.dataset.hourSuffix || '';
        const updateRememberMeCountdown = () => {
            const remainingSeconds = Math.max(0, Math.ceil(expiry - Date.now() / 1000));
            const hours = String(Math.floor(remainingSeconds / 3600)).padStart(2, '0');
            const minutes = String(Math.floor((remainingSeconds % 3600) / 60)).padStart(2, '0');
            rememberMeCountdown.textContent = template.replace('{time}', `${hours}:${minutes}${hourSuffix}`);
        };
        updateRememberMeCountdown();
        window.setInterval(updateRememberMeCountdown, 1000);
    }

    const accountModal = document.getElementById('dispensingAccountModal');
    const accountModalFrame = accountModal?.querySelector('[data-account-modal-frame]');
    document.querySelector('[data-account-modal-trigger]')?.addEventListener('click', () => {
        if (!accountModal || !window.bootstrap?.Modal) return;
        if (accountModalFrame && !accountModalFrame.getAttribute('src')) {
            accountModalFrame.setAttribute('src', accountModalFrame.dataset.src || 'account.php');
        }
        bootstrap.Modal.getOrCreateInstance(accountModal).show();
    });

    const modal = document.getElementById('patientModal');
    const firstNameInput = modal?.querySelector('#patient-first-name');
    const titleCaseFirstName = (value) => {
        const locale = String(page.dataset.lang || 'NL').toLowerCase();
        const lower = value.toLocaleLowerCase(locale);
        if (typeof Intl.Segmenter === 'function') {
            const segmenter = new Intl.Segmenter(locale, { granularity: 'word' });
            return Array.from(segmenter.segment(lower), ({ segment, isWordLike }) => {
                if (!isWordLike) return segment;
                const characters = Array.from(segment);
                const firstLetter = characters.findIndex((character) => /\p{L}/u.test(character));
                if (firstLetter >= 0) characters[firstLetter] = characters[firstLetter].toLocaleUpperCase(locale);
                return characters.join('');
            }).join('');
        }
        return lower.replace(/(^|\s)(\p{L})/gu, (match, boundary, letter) => boundary + letter.toLocaleUpperCase(locale));
    };
    const normalizeFirstNameInput = () => {
        if (!firstNameInput) return;
        const start = firstNameInput.selectionStart;
        const normalized = titleCaseFirstName(firstNameInput.value);
        if (normalized === firstNameInput.value) return;
        const normalizedStart = start === null ? null : titleCaseFirstName(firstNameInput.value.slice(0, start)).length;
        firstNameInput.value = normalized;
        if (normalizedStart !== null) firstNameInput.setSelectionRange(normalizedStart, normalizedStart);
    };
    firstNameInput?.addEventListener('input', normalizeFirstNameInput);
    normalizeFirstNameInput();
    const nationalNumberInput = modal?.querySelector('#patient-national-register-number');
    const birthDateInput = modal?.querySelector('#patient-dob');
    const birthDateWeekday = modal?.querySelector('[data-patient-dob-weekday]');
    const weekdayCodes = {
        NL: ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'],
        FR: ['di', 'lu', 'ma', 'me', 'je', 've', 'sa'],
        EN: ['su', 'mo', 'tu', 'we', 'th', 'fr', 'sa'],
        DE: ['so', 'mo', 'di', 'mi', 'do', 'fr', 'sa'],
    };
    const updateBirthDateWeekday = () => {
        if (!birthDateInput || !birthDateWeekday) return;
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(birthDateInput.value);
        if (!match) {
            birthDateWeekday.textContent = '';
            birthDateWeekday.classList.add('d-none');
            return;
        }
        const [, year, month, day] = match;
        const date = new Date(Number(year), Number(month) - 1, Number(day));
        const language = String(page.dataset.lang || 'NL').toUpperCase();
        birthDateWeekday.textContent = (weekdayCodes[language] || weekdayCodes.NL)[date.getDay()];
        birthDateWeekday.classList.remove('d-none');
    };
    const birthDateFromNationalNumber = (value) => {
        if (!/^[0-9.\s-]+$/.test(value)) return null;
        const digits = value.replace(/[.\s-]+/g, '');
        if (!/^\d{11}$/.test(digits)) return null;

        const firstNine = digits.slice(0, 9);
        const checkDigits = Number.parseInt(digits.slice(9, 11), 10);
        const shortYear = Number.parseInt(digits.slice(0, 2), 10);
        let year;
        if (checkDigits === 97 - (Number.parseInt(firstNine, 10) % 97)) {
            year = 1900 + shortYear;
        } else if (checkDigits === 97 - (Number.parseInt(`2${firstNine}`, 10) % 97)) {
            year = 2000 + shortYear;
        } else {
            return null;
        }

        const month = Number.parseInt(digits.slice(2, 4), 10);
        const day = Number.parseInt(digits.slice(4, 6), 10);
        const date = new Date(Date.UTC(year, month - 1, day));
        if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1
            || date.getUTCDate() !== day || year > new Date().getFullYear()) return null;
        return `${year.toString().padStart(4, '0')}-${digits.slice(2, 4)}-${digits.slice(4, 6)}`;
    };
    const updateBirthDateFromNationalNumber = () => {
        if (!nationalNumberInput || !birthDateInput) return;
        const value = nationalNumberInput.value.trim();
        if (value === '') {
            nationalNumberInput.setCustomValidity('');
            birthDateInput.readOnly = false;
            updateBirthDateWeekday();
            return;
        }
        const birthDate = birthDateFromNationalNumber(value);
        nationalNumberInput.setCustomValidity(birthDate ? '' : (nationalNumberInput.dataset.invalidMessage || ''));
        if (birthDate) {
            birthDateInput.value = birthDate;
            birthDateInput.readOnly = true;
        } else {
            birthDateInput.readOnly = false;
        }
        updateBirthDateWeekday();
    };
    nationalNumberInput?.addEventListener('input', updateBirthDateFromNationalNumber);
    birthDateInput?.addEventListener('input', updateBirthDateWeekday);
    birthDateInput?.addEventListener('change', updateBirthDateWeekday);
    updateBirthDateFromNationalNumber();
    modal?.addEventListener('shown.bs.modal', () => {
        const action = modal.querySelector('.customer-edit-form input[name="action"]')?.value;
        if (action === 'create_patient') {
            modal.querySelector('#patient-last-name')?.focus();
        }
    });
    if (modal && page.dataset.modalOpen === 'true' && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
    const duplicateWarningModal = document.getElementById('patientDuplicateWarningModal');
    if (duplicateWarningModal && page.dataset.duplicateWarning === 'true' && window.bootstrap) {
        const warningInstance = bootstrap.Modal.getOrCreateInstance(duplicateWarningModal);
        duplicateWarningModal.addEventListener('hidden.bs.modal', () => {
            if (modal && page.dataset.duplicateSubmitted !== 'true') {
                bootstrap.Modal.getOrCreateInstance(modal).show();
            }
        });
        duplicateWarningModal.querySelector('[data-confirm-duplicate-patient]')?.addEventListener('click', () => {
            const confirmation = document.getElementById('confirm-duplicate-patient');
            const patientForm = modal?.querySelector('.customer-edit-form');
            if (!confirmation || !patientForm) return;
            confirmation.value = '1';
            page.dataset.duplicateSubmitted = 'true';
            patientForm.requestSubmit();
        });
        warningInstance.show();
    }

    const contactModal = document.getElementById('contact-manager-modal');
    if (contactModal && page.dataset.contactModalOpen === 'true' && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(contactModal).show();
    }
    const customerProfileModal = document.getElementById('customerProfileModal');
    let customerProfileTrigger = document.querySelector('[data-customer-profile-trigger]');
    const customerProfileForm = document.querySelector('[data-customer-profile-form]');
    const customerProfileError = document.querySelector('[data-customer-profile-error]');
    const customerProfileSave = document.querySelector('[data-customer-profile-save]');
    const profileCaregiverInput = document.querySelector('[data-profile-caregiver-search]');
    const profileCaregiverCode = document.querySelector('[data-profile-caregiver-code]');
    const profileCaregiverResults = document.querySelector('[data-profile-caregiver-results]');
    const profileCaregiverClear = document.querySelector('[data-profile-caregiver-clear]');
    const profileHomePharmacist = document.querySelector('[data-profile-home-pharmacist]');
    const profilePrintBvac = document.querySelector('[data-profile-print-bvac]');
    const profileInvoiceGroup = document.querySelector('#customer-profile-invoice-group');
    const profileVatNumber = document.querySelector('#customer-profile-vat-number');
    const profileKboCheck = document.querySelector('[data-profile-kbo-check]');
    const profileKboResult = document.querySelector('[data-profile-kbo-result]');
    const openCustomerProfileModal = () => {
        const modalElement = document.getElementById('customerProfileModal');
        const modalApi = window.bootstrap?.Modal;
        if (modalElement && modalApi) modalApi.getOrCreateInstance(modalElement).show();
    };
    const updateCustomerProfileTrigger = (hasData) => {
        customerProfileTrigger = document.querySelector('[data-customer-profile-trigger]');
        if (!customerProfileTrigger) return;
        customerProfileTrigger.dataset.hasProfile = hasData ? 'true' : 'false';
        customerProfileTrigger.classList.toggle('text-primary', hasData);
        customerProfileTrigger.classList.toggle('text-secondary', !hasData);
    };
    const applyCustomerProfile = (profile) => {
        if (!profile || !customerProfileForm) return;
        profileCaregiverInput.value = profile.fixed_caregiver_name || '';
        profileCaregiverCode.value = profile.fixed_caregiver_code || '';
        if (profile.fixed_caregiver_code) profileCaregiverInput.dataset.selectedCode = profile.fixed_caregiver_code;
        else delete profileCaregiverInput.dataset.selectedCode;
        profileHomePharmacist.checked = profile.is_home_pharmacist === true;
        profilePrintBvac.checked = profile.print_bvac === true;
        profileInvoiceGroup.value = profile.invoice_group || '';
        profileVatNumber.value = profile.vat_number || '';
        updateCustomerProfileTrigger(profile.has_data === true);
        updatePatientHomePharmacistIndicator(
            customerProfileForm.elements.customer_code.value,
            profile.is_home_pharmacist === true,
        );
        updateFixedCaregiverLink(customerProfileForm.elements.customer_code.value, profile);
    };
    attachCaregiverSearch(profileCaregiverInput, profileCaregiverResults, (caregiver) => {
        profileCaregiverCode.value = caregiver?.caregiver_code || '';
    });
    profileKboCheck?.addEventListener('click', async () => {
        if (!profileVatNumber || !profileKboResult || !customerProfileForm) return;
        profileKboResult.textContent = '';
        profileKboResult.classList.remove('text-danger', 'text-success');
        const number = profileVatNumber.value.trim();
        profileKboCheck.disabled = true;
        profileKboCheck.textContent = profileKboCheck.dataset.loadingLabel || profileKboCheck.dataset.idleLabel || '';
        try {
            const response = await fetch(page.dataset.customerProfileEndpoint, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    action: 'kbo_lookup',
                    customer_code: customerProfileForm.elements.customer_code.value,
                    vat_number: number,
                    csrf_token: customerProfileForm.elements.csrf_token.value,
                }),
            });
            const data = await response.json();
            if (!response.ok || !data.kbo) throw new Error(data.message || profileKboCheck.dataset.errorLabel || '');
            profileKboResult.textContent = [
                data.kbo.name,
                data.kbo.status ? `${data.status_label}: ${data.kbo.status}` : '',
                data.kbo.number,
            ].filter(Boolean).join(' · ');
            profileKboResult.classList.add('text-success');
        } catch (error) {
            profileKboResult.textContent = error instanceof Error && error.message
                ? error.message : (profileKboCheck.dataset.errorLabel || '');
            profileKboResult.classList.add('text-danger');
        } finally {
            profileKboCheck.disabled = false;
            profileKboCheck.textContent = profileKboCheck.dataset.idleLabel || '';
        }
    });
    profileVatNumber?.addEventListener('input', () => {
        if (!profileKboResult) return;
        profileKboResult.textContent = '';
        profileKboResult.classList.remove('text-danger', 'text-success');
    });
    customerProfileTrigger?.addEventListener('click', openCustomerProfileModal);
    const tariffCache = new Map();
    const loadCustomerTariffData = async (customerCode) => {
        const url = new URL(page.dataset.customerProfileEndpoint, window.location.href);
        url.searchParams.set('customer_code', customerCode);
        url.searchParams.set('tariff_data', '1');
        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        const result = await response.json();
        if (!response.ok || !result.tariff_data) throw new Error('tariff_data_unavailable');
        tariffCache.set(customerCode, result.tariff_data);
        return result.tariff_data;
    };
    const displayTariffDate = (value) => {
        if (!value) return '';
        const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return match ? `${match[3]}/${match[2]}/${match[1]}` : String(value);
    };
    const renderTariffDetails = (body, customerCode, records, categories = []) => {
        body.querySelector('[data-customer-tariff-editor]')?.remove();
        let listContainer = body.querySelector('[data-customer-tariff-list]');
        if (!listContainer) {
            listContainer = document.createElement('div');
            listContainer.dataset.customerTariffList = '';
            body.append(listContainer);
        }
        listContainer.classList.remove('d-none');
        listContainer.replaceChildren();
        const addField = (list, label, value) => {
            if (value === null || value === undefined || String(value) === '') return;
            const term = document.createElement('dt');
            term.className = 'col-sm-5 text-secondary fw-normal';
            term.textContent = label;
            const detail = document.createElement('dd');
            detail.className = 'col-sm-7 mb-2';
            detail.textContent = String(value);
            list.append(term, detail);
        };
        const activeRecords = records.filter((record) => record.is_active === true || record.is_active === 't');
        const inactiveRecords = records.filter((record) => record.is_active !== true && record.is_active !== 't');
        const visibleRecords = body.dataset.showOld === 'true' ? [...activeRecords, ...inactiveRecords] : activeRecords;
        if (!visibleRecords.length) {
            const empty = document.createElement('p');
            empty.className = 'text-secondary mb-2';
            empty.textContent = body.dataset.emptyLabel || '';
            listContainer.append(empty);
        }
        visibleRecords.forEach((record, index) => {
            const card = document.createElement('section');
            card.className = `customer-tariff-record${record.is_active === true || record.is_active === 't' ? '' : ' customer-tariff-record--inactive'}`;
            if (index > 0) {
                const divider = document.createElement('hr');
                divider.className = 'my-3';
                listContainer.append(divider);
            }
            const list = document.createElement('dl');
            list.className = 'row mb-2';
            if (body.dataset.customerTariffBody === 'reimbursement') {
                addField(list, body.dataset.labelCategory, record.reimbursement_category_code
                    ? `${record.reimbursement_category_code}${record.reimbursement_category_label ? ` · ${record.reimbursement_category_label}` : ''}` : '');
                addField(list, body.dataset.labelMutuality, record.mutuality_code);
                addField(list, body.dataset.labelMutualityCategory, record.mutuality_category_code);
                addField(list, body.dataset.labelCg1, record.cg1_code);
                addField(list, body.dataset.labelCg2, record.cg2_code);
            } else {
                addField(list, body.dataset.labelType, record.attestation_type_code);
                addField(list, body.dataset.labelNumber, record.attestation_number);
                if (record.is_hospitalized === 't' || record.is_hospitalized === 'f' || typeof record.is_hospitalized === 'boolean') {
                    addField(list, body.dataset.labelHospitalized,
                        record.is_hospitalized === 't' || record.is_hospitalized === true ? body.dataset.labelYes : body.dataset.labelNo);
                }
            }
            addField(list, body.dataset.labelValidFrom, displayTariffDate(record.valid_from));
            addField(list, body.dataset.labelValidUntil, displayTariffDate(record.valid_until));
            addField(list, body.dataset.labelSourceChecked, displayTariffDate(record.source_checked_at));
            card.append(list);
            const actions = document.createElement('div');
            actions.className = 'd-flex justify-content-end gap-2';
            const makeAction = (action, label) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-sm btn-outline-secondary';
                button.dataset.customerTariffAction = action;
                button.dataset.recordId = String(record.id);
                button.textContent = label;
                actions.append(button);
            };
            if (record.is_active === true || record.is_active === 't') {
                makeAction('edit', body.dataset.labelEdit);
                makeAction('deactivate', body.dataset.labelSetInactive);
            } else {
                makeAction('reactivate', body.dataset.labelReactivate);
            }
            card.append(actions);
            listContainer.append(card);
        });
        const historyButton = document.createElement('button');
        historyButton.type = 'button';
        historyButton.className = 'btn btn-link px-0 mt-2';
        historyButton.dataset.customerTariffHistoryToggle = '';
        historyButton.textContent = body.dataset.showOld === 'true'
            ? body.dataset.labelHideOld : body.dataset.labelShowOld;
        listContainer.append(historyButton);
        body._tariffCategories = categories;
        body._tariffCustomerCode = customerCode;
        body._tariffRecords = records;
        body._tariffListContainer = listContainer;
    };
    const openTariffEditor = (body, kind, record = {}) => {
        body.querySelector('[data-customer-tariff-editor]')?.remove();
        body.querySelector('[data-customer-tariff-list]')?.classList.add('d-none');
        const form = document.createElement('form');
        form.className = 'customer-tariff-editor';
        form.dataset.customerTariffEditor = '';
        const fields = kind === 'reimbursement'
            ? [
                { name: 'reimbursement_category_code', label: body.dataset.labelCategory, type: 'select', required: true },
                { name: 'mutuality_code', label: body.dataset.labelMutuality, type: 'text', max: 40 },
                { name: 'mutuality_category_code', label: body.dataset.labelMutualityCategory, type: 'text', max: 40 },
                { name: 'cg1_code', label: body.dataset.labelCg1, type: 'text', max: 40 },
                { name: 'cg2_code', label: body.dataset.labelCg2, type: 'text', max: 40 },
            ]
            : [
                { name: 'attestation_type_code', label: body.dataset.labelType, type: 'text', max: 80, required: true },
                { name: 'attestation_number', label: body.dataset.labelNumber, type: 'text', max: 120 },
                { name: 'is_hospitalized', label: body.dataset.labelHospitalized, type: 'boolean' },
            ];
        fields.push(
            { name: 'valid_from', label: body.dataset.labelValidFrom, type: 'date', required: true },
            { name: 'valid_until', label: body.dataset.labelValidUntil, type: 'date' },
            { name: 'source_checked_at', label: body.dataset.labelSourceChecked, type: 'datetime-local' },
        );
        if (record.id) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'id';
            hidden.value = String(record.id);
            form.append(hidden);
        }
        fields.forEach((field) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'mb-3';
            const label = document.createElement('label');
            label.className = 'form-label';
            label.textContent = field.label;
            const input = field.type === 'select' || field.type === 'boolean'
                ? document.createElement('select') : document.createElement('input');
            input.className = field.type === 'select' || field.type === 'boolean' ? 'form-select' : 'form-control';
            input.name = field.name;
            input.required = field.required === true;
            if (field.type === 'select') {
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = '—';
                input.append(placeholder);
                (body._tariffCategories || []).forEach((category) => {
                    const option = document.createElement('option');
                    option.value = category.code;
                    option.textContent = `${category.code} · ${category.label}`;
                    input.append(option);
                });
            } else if (field.type === 'boolean') {
                [['', '—'], ['true', body.dataset.labelYes], ['false', body.dataset.labelNo]].forEach(([value, text]) => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = text;
                    input.append(option);
                });
            } else {
                input.type = field.type;
                if (field.max) input.maxLength = field.max;
            }
            let value = record[field.name] ?? '';
            if (!record.id && field.name === 'valid_from') {
                const today = new Date();
                value = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
            }
            if (field.name === 'is_hospitalized' && value === 't') value = 'true';
            if (field.name === 'is_hospitalized' && value === 'f') value = 'false';
            if (field.type === 'datetime-local' && value) value = String(value).replace(' ', 'T').slice(0, 16);
            input.value = value;
            label.htmlFor = `customer-tariff-${field.name}`;
            input.id = `customer-tariff-${field.name}`;
            wrapper.append(label, input);
            form.append(wrapper);
        });
        const error = document.createElement('div');
        error.className = 'alert alert-danger d-none';
        error.setAttribute('role', 'alert');
        error.dataset.customerTariffFormError = '';
        form.append(error);
        const footer = document.createElement('div');
        footer.className = 'd-flex justify-content-end gap-2';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-outline-secondary';
        cancel.textContent = body.dataset.labelCancel;
        cancel.addEventListener('click', () => {
            form.remove();
            body.querySelector('[data-customer-tariff-list]')?.classList.remove('d-none');
        });
        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'btn btn-primary';
        save.textContent = body.dataset.labelSave;
        footer.append(cancel, save);
        form.append(footer);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            error.classList.add('d-none');
            save.disabled = true;
            const recordData = Object.fromEntries(new FormData(form).entries());
            try {
                const response = await fetch(page.dataset.customerProfileEndpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({
                        action: 'tariff_save', type: kind, customer_code: body._tariffCustomerCode,
                        csrf_token: page.dataset.csrfToken, record: recordData,
                    }),
                });
                const result = await response.json();
                if (!response.ok || !result.tariff_data) throw new Error(result.error || 'tariff_data_unavailable');
                tariffCache.set(body._tariffCustomerCode, result.tariff_data);
                form.remove();
                renderTariffDetails(body, body._tariffCustomerCode,
                    kind === 'reimbursement' ? result.tariff_data.reimbursement_profiles : result.tariff_data.attestations,
                    result.tariff_data.reimbursement_categories || []);
            } catch {
                error.textContent = body.dataset.errorLabel || '';
                error.classList.remove('d-none');
            } finally {
                save.disabled = false;
            }
        });
        body.append(form);
    };
    document.addEventListener('click', async (event) => {
        const trigger = event.target.closest('[data-customer-tariff-trigger]');
        if (trigger) {
            const kind = trigger.dataset.customerTariffTrigger;
            const modal = document.getElementById(kind === 'reimbursement' ? 'customerReimbursementModal' : 'customerAttestationsModal');
            const body = modal?.querySelector('[data-customer-tariff-body]');
            const customerCode = page.dataset.patientCode || '';
            if (!modal || !body || !customerCode) return;
            window.bootstrap?.Modal?.getOrCreateInstance(modal).show();
            body.querySelector('[data-customer-tariff-list]').textContent = body.dataset.loadingLabel || '';
            body.dataset.showOld = 'false';
            try {
                const data = await loadCustomerTariffData(customerCode);
                renderTariffDetails(body, customerCode,
                    kind === 'reimbursement' ? data.reimbursement_profiles : data.attestations,
                    data.reimbursement_categories || []);
            } catch {
                body.querySelector('[data-customer-tariff-list]').textContent = body.dataset.errorLabel || '';
            }
            return;
        }
        const addButton = event.target.closest('[data-customer-tariff-add]');
        if (addButton) {
            const type = addButton.dataset.customerTariffAdd;
            const modal = addButton.closest('.modal');
            const body = modal?.querySelector('[data-customer-tariff-body]');
            if (!body) return;
            try {
                const data = await loadCustomerTariffData(page.dataset.patientCode || '');
                renderTariffDetails(body, page.dataset.patientCode || '',
                    type === 'reimbursement' ? data.reimbursement_profiles : data.attestations, data.reimbursement_categories || []);
                openTariffEditor(body, type);
            } catch {
                body.querySelector('[data-customer-tariff-list]').textContent = body.dataset.errorLabel || '';
            }
            return;
        }
        const historyToggle = event.target.closest('[data-customer-tariff-history-toggle]');
        if (historyToggle) {
            const body = historyToggle.closest('[data-customer-tariff-body]');
            const data = tariffCache.get(body?._tariffCustomerCode || '');
            if (!body || !data) return;
            body.dataset.showOld = body.dataset.showOld === 'true' ? 'false' : 'true';
            const records = body.dataset.customerTariffBody === 'reimbursement' ? data.reimbursement_profiles : data.attestations;
            renderTariffDetails(body, body._tariffCustomerCode, records, data.reimbursement_categories || []);
            return;
        }
        const actionButton = event.target.closest('[data-customer-tariff-action]');
        if (!actionButton) return;
        const body = actionButton.closest('[data-customer-tariff-body]');
        const type = body?.dataset.customerTariffBody;
        const data = tariffCache.get(body?._tariffCustomerCode || '');
        if (!body || !data) return;
        const records = type === 'reimbursement' ? data.reimbursement_profiles : data.attestations;
        const record = records.find((item) => String(item.id) === actionButton.dataset.recordId);
        if (!record) return;
        if (actionButton.dataset.customerTariffAction === 'edit') {
            openTariffEditor(body, type, record);
            return;
        }
        const setActive = actionButton.dataset.customerTariffAction === 'reactivate';
        try {
            const response = await fetch(page.dataset.customerProfileEndpoint, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    action: 'tariff_set_active', type, id: Number(record.id), is_active: setActive,
                    customer_code: body._tariffCustomerCode, csrf_token: page.dataset.csrfToken,
                }),
            });
            const result = await response.json();
            if (!response.ok || !result.tariff_data) throw new Error('tariff_data_unavailable');
            tariffCache.set(body._tariffCustomerCode, result.tariff_data);
            renderTariffDetails(body, body._tariffCustomerCode,
                type === 'reimbursement' ? result.tariff_data.reimbursement_profiles : result.tariff_data.attestations,
                result.tariff_data.reimbursement_categories || []);
        } catch {
            const error = document.createElement('div');
            error.className = 'small text-danger mt-2';
            error.textContent = body.dataset.errorLabel || '';
            body.append(error);
        }
    });
    customerProfileModal?.addEventListener('shown.bs.modal', async () => {
        customerProfileError.classList.add('d-none');
        profileCaregiverInput?.focus();
        try {
            const url = new URL(page.dataset.customerProfileEndpoint, window.location.href);
            url.searchParams.set('customer_code', customerProfileForm.elements.customer_code.value);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await response.json();
            if (!response.ok || !data.profile) throw new Error('profile_unavailable');
            applyCustomerProfile(data.profile);
        } catch {
            customerProfileError.classList.remove('d-none');
        }
    });
    profileCaregiverClear?.addEventListener('click', () => {
        profileCaregiverInput.value = '';
        profileCaregiverCode.value = '';
        delete profileCaregiverInput.dataset.selectedCode;
        profileCaregiverResults.replaceChildren();
        profileCaregiverResults.classList.add('d-none');
        profileCaregiverInput.focus();
    });
    customerProfileForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        customerProfileError.classList.add('d-none');
        customerProfileSave.disabled = true;
        try {
            const url = new URL(page.dataset.customerProfileEndpoint, window.location.href);
            const response = await fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    customer_code: customerProfileForm.elements.customer_code.value,
                    csrf_token: customerProfileForm.elements.csrf_token.value,
                    fixed_caregiver_code: profileCaregiverCode.value,
                    is_home_pharmacist: profileHomePharmacist.checked,
                    print_bvac: profilePrintBvac.checked,
                    invoice_group: profileInvoiceGroup.value,
                    vat_number: profileVatNumber.value,
                }),
            });
            const data = await response.json();
            if (!response.ok || !data.profile) throw new Error(data.error || 'profile_unavailable');
            applyCustomerProfile(data.profile);
            bootstrap.Modal.getOrCreateInstance(customerProfileModal).hide();
        } catch {
            customerProfileError.classList.remove('d-none');
        } finally {
            customerProfileSave.disabled = false;
        }
    });
    const input = document.querySelector('[data-product-search]');
    const withdrawnToggle = document.querySelector('[data-include-revoked]');
    const chemOnlyToggle = document.querySelector('[data-chem-only]');
    const nonZeroStockToggle = document.querySelector('[data-nonzero-stock-only]');
    const flexibleSearchToggle = document.querySelector('[data-flexible-search]');
    const suggestions = document.querySelector('[data-product-suggestions]');
    const rows = document.querySelector('[data-basket-rows]');
    const productLocationModal = document.querySelector('[data-company-product-location-modal]');
    const productStockModal = document.querySelector('[data-company-product-stock-modal]');
    const productStockCurrent = productStockModal?.querySelector('[data-stock-sheet-current]');
    const productStockVvd = productStockModal?.querySelector('[data-stock-vvd]');
    const productStockVvdSave = productStockModal?.querySelector('[data-stock-vvd-save]');
    const productStockLocation = productStockModal?.querySelector('[data-stock-location]');
    const productStockAdjustment = productStockModal?.querySelector('[data-stock-adjustment]');
    const productStockNote = productStockModal?.querySelector('[data-stock-note]');
    const productStockForm = productStockModal?.querySelector('[data-stock-adjustment-form]');
    const productStockSettingsForm = productStockModal?.querySelector('[data-stock-settings-form]');
    const productStockSettingsSave = productStockModal?.querySelector('[data-stock-settings-save]');
    const productStockMinimum = productStockModal?.querySelector('[data-stock-minimum]');
    const productStockReorder = productStockModal?.querySelector('[data-stock-reorder]');
    const productStockOrderQuantity = productStockModal?.querySelector('[data-stock-order-quantity]');
    const productStockPreferredSupplier = productStockModal?.querySelector('[data-stock-preferred-supplier]');
    const productStockWholesaler = productStockModal?.querySelector('[data-stock-wholesaler]');
    const productStockSave = productStockModal?.querySelector('[data-stock-save]');
    const productStockMovements = productStockModal?.querySelector('[data-stock-sheet-movements]');
    const productStockError = productStockModal?.querySelector('[data-stock-sheet-error]');
    const productStockFeedback = productStockModal?.querySelector('[data-stock-sheet-feedback]');
    const apbProductInfoModal = document.querySelector('[data-apb-product-info-modal]');
    const apbProductInfoBody = apbProductInfoModal?.querySelector('[data-apb-info-body]');
    const apbProductInfoTitle = apbProductInfoModal?.querySelector('[data-apb-info-title]');
    let productStockSheetData = null;
    const productLocationRows = productLocationModal?.querySelector('[data-company-product-location-rows]');
    const productLocationAddForm = productLocationModal?.querySelector('[data-company-product-location-add-form]');
    const newLocationCode = productLocationModal?.querySelector('[data-new-location-code]');
    const newLocationDescription = productLocationModal?.querySelector('[data-new-location-description]');
    const productLocationError = productLocationModal?.querySelector('[data-location-error]');
    const productLocationFeedback = productLocationModal?.querySelector('[data-location-feedback]');
    const count = document.querySelector('[data-basket-count]');
    const currentItemsTitle = document.querySelector('[data-current-items-title]');
    const defaultCurrentItemsTitle = currentItemsTitle?.textContent || '';
    const summary = document.querySelector('[data-basket-summary]');
    const partySelector = document.querySelector('[data-dispense-parties]');
    const activePartyLabel = document.querySelector('[data-dispense-active-party]');
    const partyLinkModal = document.getElementById('dispensingPartyLinkModal');
    const partyLinkOptions = partyLinkModal?.querySelector('[data-party-link-options]');
    const partyLinkError = partyLinkModal?.querySelector('[data-party-link-error]');
    const partyLinkNewButton = partyLinkModal?.querySelector('[data-party-link-new]');
    const patientModalTransferInput = document.querySelector('#patientModal [data-transfer-party-id]');
    let partyLinkSourceId = 0;
    const publicPriceTotalTemplate = document.querySelector('[data-public-price-total-template]');
    const patientContributionTotalTemplate = document.querySelector('[data-patient-contribution-total-template]');
    const amountDueTotalTemplate = document.querySelector('[data-amount-due-total-template]');
    const tariffTotalsIncompleteTemplate = document.querySelector('[data-tariff-totals-incomplete-template]');
    const publicPriceTotalCard = document.querySelector('[data-dispense-total-card]');
    const sessionReferenceLabel = document.querySelector('[data-session-reference]');
    const copySessionButton = document.querySelector('[data-copy-session]');
    const closeDispensingButton = document.querySelector('[data-close-dispensing]');
    const receiptModalElement = document.getElementById('dispensingReceiptModal');
    const receiptFrame = document.querySelector('[data-receipt-frame]');
    const receiptError = document.querySelector('[data-receipt-error]');
    const receiptConfirmButton = document.querySelector('[data-receipt-confirm]');
    const receiptDirectPrintButton = document.querySelector('[data-receipt-direct-print]');
    const tariffDiagnosticModal = document.getElementById('dispensingTariffDiagnosticModal');
    const tariffDiagnosticBody = tariffDiagnosticModal?.querySelector('[data-tariff-diagnostic-body]');
    const discardModalElement = document.getElementById('dispensingDiscardConfirmModal');
    const discardConfirmButton = document.querySelector('[data-discard-confirm]');
    const discardError = document.querySelector('[data-discard-error]');
    const lineEditModalElement = document.getElementById('dispensingLineEditModal');
    const lineEditForm = document.querySelector('[data-line-edit-form]');
    const lineEditTitle = document.querySelector('[data-line-edit-title]');
    const lineEditParty = document.querySelector('[data-line-edit-party]');
    const lineEditStatus = document.querySelector('[data-line-edit-status]');
    const lineEditQuantity = document.querySelector('[data-line-edit-quantity]');
    const lineEditError = document.querySelector('[data-line-edit-error]');
    const lineEditSave = document.querySelector('[data-line-edit-save]');
    const posologyModalElement = document.getElementById('dispensingPosologyModal');
    const posologyTitle = document.querySelector('[data-posology-title]');
    const posologyTemplates = document.querySelector('[data-posology-templates]');
    const posologySearch = document.querySelector('[data-posology-search]');
    const posologySearchResults = document.querySelector('[data-posology-search-results]');
    const posologyLanguage = document.querySelector('[data-posology-language]');
    const posologyText = document.querySelector('[data-posology-text]');
    const posologyError = document.querySelector('[data-posology-error]');
    const posologyFeedback = document.querySelector('[data-posology-feedback]');
    const posologySave = document.querySelector('[data-posology-save]');
    const posologyCnkSave = document.querySelector('[data-posology-cnk-save]');
    const posologyFavoriteSave = document.querySelector('[data-posology-favorite-save]');
    const posologyFavoriteDelete = document.querySelector('[data-posology-favorite-delete]');
    let editingPosologyLine = null;
    let posologyCnkMapping = null;
    let posologyTextBaseline = '';
    let posologyTextChanged = false;
    let lineAlreadyHadPosology = false;
    let posologyFavoriteRows = [];
    let posologyRecentRows = [];
    const lineCaregiverWrap = document.querySelector('[data-line-caregiver-wrap]');
    const lineCaregiverInput = document.querySelector('[data-line-caregiver-search]');
    const lineCaregiverCode = document.querySelector('[data-line-caregiver-code]');
    const lineCaregiverResults = document.querySelector('[data-line-caregiver-results]');
    const missingCaregiverModal = document.getElementById('dispensingMissingCaregiverModal');
    const missingCaregiverLines = document.querySelector('[data-missing-caregiver-lines]');
    const missingCaregiverError = document.querySelector('[data-missing-caregiver-error]');
    const missingCaregiverContinue = document.querySelector('[data-missing-caregiver-continue]');
    const newPrescriptionModalElement = document.getElementById('dispensingNewPrescriptionModal');
    const newPrescriptionTitle = document.querySelector('[data-new-prescription-title]');
    const newPrescriptionKeepLabel = document.querySelector('[data-new-prescription-keep-label]');
    const newPrescriptionCaregiverInput = document.querySelector('[data-new-prescription-caregiver-search]');
    const newPrescriptionCaregiverCode = document.querySelector('[data-new-prescription-caregiver-code]');
    const newPrescriptionCaregiverResults = document.querySelector('[data-new-prescription-caregiver-results]');
    const newPrescriptionError = document.querySelector('[data-new-prescription-error]');
    const newPrescriptionSave = document.querySelector('[data-new-prescription-save]');
    const prescriptionNotFoundModalElement = document.getElementById('dispensingPrescriptionNotFoundModal');
    const prescriptionNotFoundMessage = prescriptionNotFoundModalElement?.querySelector('[data-prescription-not-found-template]');
    let pendingPrescriptionStatusKey = '';
    let caregiverModalMode = 'prescription';
    let prescriptionModalStartsGroup = false;
    let editingLine = null;
    const historyModalElement = document.getElementById('dispensingPatientHistoryModal');
    const historyBody = document.querySelector('[data-patient-history-body]');
    const historyTitle = document.querySelector('[data-patient-history-title]');
    const historySearch = document.querySelector('[data-patient-history-search]');
    const historyPageSize = document.querySelector('[data-patient-history-page-size]');
    const historyPagination = document.querySelector('[data-patient-history-pagination]');
    const historyCount = document.querySelector('[data-patient-history-count]');
    let receiptObjectUrl = '';
    let activeAtcTooltipElement = null;

    function showAtcTooltip(element) {
        if (!element?.dataset.atcTooltip || !window.bootstrap?.Tooltip) return;
        if (activeAtcTooltipElement && activeAtcTooltipElement !== element) {
            window.bootstrap.Tooltip.getInstance(activeAtcTooltipElement)?.hide();
        }
        const tooltip = window.bootstrap.Tooltip.getOrCreateInstance(element, {
            trigger: 'manual',
            container: 'body',
            placement: 'top',
            customClass: 'dispense-atc-tooltip',
            title: element.dataset.atcTooltip,
        });
        activeAtcTooltipElement = element;
        tooltip.show();
    }

    function hideAtcTooltip() {
        if (!activeAtcTooltipElement) return;
        window.bootstrap?.Tooltip?.getInstance(activeAtcTooltipElement)?.hide();
        activeAtcTooltipElement = null;
    }

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !activeAtcTooltipElement) return;
        event.preventDefault();
        event.stopPropagation();
        hideAtcTooltip();
    }, true);

    const patientInput = document.querySelector('[data-patient-search-input]');
    const patientForm = document.querySelector('[data-patient-search-form]');
    const patientSuggestions = document.querySelector('[data-patient-suggestions]');
    const patientStatus = document.querySelector('[data-patient-search-status]');
    const patientRegex = document.querySelector('[data-patient-regex]');
    const patientIncludeDeceased = document.querySelector('[data-patient-include-deceased]');
    const dispenseStatusSelect = document.querySelector('[data-dispense-status-select]');
    let lastPersistedDispenseStatus = dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale';
    const patientSearchShortcuts = [];
    function registerPatientSearchShortcut(match) {
        if (typeof match === 'function') patientSearchShortcuts.push(match);
    }
    function findDispenseStatusShortcut(value) {
        if ([...value].length !== 1) return null;
        return [...(dispenseStatusSelect?.options || [])].find((option) => {
            const code = String(option.dataset.shortCode || '').trim();
            return [...code].length === 1 && code.toLowerCase() === value.toLowerCase();
        }) || null;
    }
    function parseProductSearchQuantity(value) {
        const text = String(value || '').trim();
        const match = /^(\d+)\.\s*(.+)$/.exec(text);
        if (!match) return { query: text, quantity: 1 };
        const quantity = Number(match[1]);
        const query = match[2].trim();
        if (!Number.isInteger(quantity) || quantity < 1 || quantity > 999 || !query) {
            return { query: text, quantity: 1 };
        }
        return { query, quantity };
    }
    function findPatientSearchShortcut(value) {
        for (const match of patientSearchShortcuts) {
            const shortcut = match(value);
            if (shortcut) return shortcut;
        }
        return null;
    }
    async function restoreLastDispensedPatient() {
        try {
            await sessionReady;
            const lastPatient = await sessionRequest('last_patient');
            if (!lastPatient.customer_code) {
                setPatientStatus(page.dataset.textLastPatientEmpty || page.dataset.textPatientNoResults || '');
                return;
            }
            const data = await sessionRequest('party_add', { customer_code: lastPatient.customer_code });
            dispensingParties = data.parties || dispensingParties;
            basket.clear();
            for (const line of data.lines || []) basket.set(String(line.id), line);
            activateParty(data.active_party_id, true);
            setPatientStatus('');
            input?.focus();
        } catch {
            setPatientStatus(page.dataset.textLastPatientError || page.dataset.textPatientUnavailable || '');
        }
    }
    registerPatientSearchShortcut((value) => {
        const option = findDispenseStatusShortcut(value);
        return option ? {
            run: () => {
                dispenseStatusSelect.value = option.value;
                dispenseStatusSelect.dispatchEvent(new Event('change', { bubbles: true }));
            },
        } : null;
    });
    registerPatientSearchShortcut((value) => /^\d{11,13}$/.test(value) ? {
        runOnInput: true,
        run: () => { void handleScannedRiziv(value.slice(0, 11)); },
    } : null);
    registerPatientSearchShortcut((value) => {
        const match = /^!(\d+)$/.exec(value);
        return match ? { run: () => { void copyPrescriptionToSession(match[1]); } } : null;
    });
    registerPatientSearchShortcut((value) => value === '=' ? {
        run: () => { void restoreLastDispensedPatient(); },
    } : null);
    const patientStatusInput = document.querySelector('[data-patient-status-input]');
    const patientRequiredMessage = document.querySelector('[data-dispense-patient-required]');
    const initialPageCustomerCode = page.dataset.patientCode || '';
    let patientTimer = 0;
    let patientRequestController = null;
    let activePatientSuggestionIndex = -1;

    function patientSuggestionLinks() {
        return [...(patientSuggestions?.querySelectorAll('a.patient-suggestion') || [])];
    }

    function setActivePatientSuggestion(index) {
        const links = patientSuggestionLinks();
        if (!links.length) return;
        activePatientSuggestionIndex = Math.max(0, Math.min(index, links.length - 1));
        links.forEach((link, linkIndex) => {
            const active = linkIndex === activePatientSuggestionIndex;
            link.classList.toggle('is-keyboard-active', active);
            link.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        const activeLink = links[activePatientSuggestionIndex];
        patientInput?.setAttribute('aria-activedescendant', activeLink.id);
        activeLink.scrollIntoView({ block: 'nearest' });
    }

    function preparePatientSuggestionOptions() {
        patientSuggestionLinks().forEach((link, index) => {
            if (!link.id) link.id = `patient-option-${index}`;
            link.setAttribute('role', 'option');
            link.setAttribute('aria-selected', 'false');
            link.tabIndex = -1;
        });
    }

    function hidePatientSuggestions() {
        if (!patientSuggestions || !patientInput) return;
        patientSuggestions.classList.add('d-none');
        patientSuggestions.replaceChildren();
        activePatientSuggestionIndex = -1;
        patientInput.setAttribute('aria-expanded', 'false');
        patientInput.removeAttribute('aria-activedescendant');
    }

    function setPatientStatus(message) {
        if (patientStatus) patientStatus.textContent = message;
    }

    function showPatientSuggestions(results, allowPatientAdd = false) {
        patientSuggestions.replaceChildren();
        activePatientSuggestionIndex = -1;
        if (!results.length) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item small text-secondary';
            empty.textContent = page.dataset.textPatientNoResults || '';
            patientSuggestions.append(empty);
            if (allowPatientAdd) {
                const addItem = document.createElement('div');
                addItem.className = 'list-group-item';
                const addButton = document.createElement('button');
                addButton.className = 'btn btn-sm btn-outline-primary';
                addButton.type = 'button';
                addButton.textContent = patientInput?.dataset.patientAddLabel || '';
                addButton.setAttribute('aria-haspopup', 'dialog');
                addButton.setAttribute('data-bs-toggle', 'modal');
                addButton.setAttribute('data-bs-target', '#patientModal');
                addButton.addEventListener('click', () => {
                    if (modal && window.bootstrap?.Modal) {
                        bootstrap.Modal.getOrCreateInstance(modal).show();
                    } else if (patientInput?.dataset.patientAddUrl) {
                        window.location.assign(patientInput.dataset.patientAddUrl);
                    }
                });
                addItem.append(addButton);
                patientSuggestions.append(addItem);
            }
        } else {
            for (const [index, patient] of results.entries()) {
                const url = new URL(page.dataset.patientEndpoint, window.location.href);
                url.searchParams.set('patient', String(patient.customer_code || ''));
                url.searchParams.set('mode', 'patient');
                url.searchParams.set('dispense_status', dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale');
                if (patientIncludeDeceased?.checked) url.searchParams.set('include_deceased', '1');
                const link = document.createElement('a');
                link.className = 'list-group-item list-group-item-action patient-suggestion';
                link.id = `patient-option-${index}`;
                link.setAttribute('role', 'option');
                link.setAttribute('aria-selected', 'false');
                link.tabIndex = -1;
                link.href = url.href;
                const title = document.createElement('strong');
                title.textContent = String(patient.patient_name || '');
                const code = document.createElement('span');
                code.className = 'badge text-bg-light ms-2';
                code.textContent = String(patient.customer_code || '');
                const address = document.createElement('span');
                address.className = 'd-block small text-secondary';
                address.textContent = String(patient.patient_address || '');
                link.append(title, code, address);
                if (patient.is_deceased) {
                    link.classList.add('customer-deceased-option');
                    const deathDate = document.createElement('span');
                    deathDate.className = 'd-block small customer-deceased-date';
                    const age = Number.isInteger(patient.age_at_death) ? ` (${patient.age_at_death})` : '';
                    deathDate.textContent = [patient.deceased_label, `${patient.death_date_display || ''}${age}`]
                        .filter(Boolean).join(' · ');
                    link.append(deathDate);
                }
                patientSuggestions.append(link);
            }
        }
        preparePatientSuggestionOptions();
        patientSuggestions.classList.remove('d-none');
        patientInput.setAttribute('aria-expanded', 'true');
    }

    function schedulePatientSearch() {
        if (!patientInput || !patientSuggestions) return;
        window.clearTimeout(patientTimer);
        if (patientRequestController) patientRequestController.abort();
        const query = patientInput.value.trim();
        const minimum = Number(page.dataset.patientMinChars || 3);
        if (query.length < minimum) {
            hidePatientSuggestions();
            setPatientStatus(query.length ? (page.dataset.textPatientMinimum || '') : (page.dataset.textPatientPrompt || ''));
            return;
        }
        setPatientStatus('');
        patientTimer = window.setTimeout(async () => {
            patientRequestController = new AbortController();
            try {
                const url = new URL(page.dataset.patientEndpoint, window.location.href);
                url.searchParams.set('patient_suggest', '1');
                url.searchParams.set('q', query);
                if (patientRegex?.checked) url.searchParams.set('regex', '1');
                if (patientIncludeDeceased?.checked) url.searchParams.set('include_deceased', '1');
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: patientRequestController.signal,
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || page.dataset.textPatientUnavailable || '');
                showPatientSuggestions(data.results || [], true);
            } catch (error) {
                if (error.name === 'AbortError') return;
                showPatientSuggestions([]);
                if (patientSuggestions.firstElementChild) {
                    patientSuggestions.firstElementChild.className = 'list-group-item small text-danger';
                    patientSuggestions.firstElementChild.textContent = error.message || page.dataset.textPatientUnavailable || '';
                }
            }
        }, 220);
    }

    if (patientInput && patientForm && patientSuggestions) {
        patientInput.addEventListener('input', () => {
            if (/^!\d*$/.test(patientInput.value.trim())) {
                window.clearTimeout(patientTimer);
                if (patientRequestController) patientRequestController.abort();
                hidePatientSuggestions();
                setPatientStatus('');
                return;
            }
            const shortcut = findPatientSearchShortcut(patientInput.value.trim());
            if (!shortcut?.runOnInput) {
                schedulePatientSearch();
                return;
            }
            window.clearTimeout(patientTimer);
            if (patientRequestController) patientRequestController.abort();
            patientInput.value = '';
            hidePatientSuggestions();
            setPatientStatus('');
            shortcut.run();
        });
        patientRegex?.addEventListener('change', schedulePatientSearch);
        patientIncludeDeceased?.addEventListener('change', schedulePatientSearch);
        patientForm.addEventListener('submit', (event) => {
            if (patientInput.value.trim().length < Number(page.dataset.patientMinChars || 3)) {
                event.preventDefault();
                setPatientStatus(page.dataset.textPatientMinimum || '');
            }
        });
        patientInput.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                hidePatientSuggestions();
                return;
            }
            if (event.key === 'Enter') {
                const shortcut = findPatientSearchShortcut(patientInput.value.trim());
                if (shortcut) {
                    event.preventDefault();
                    window.clearTimeout(patientTimer);
                    if (patientRequestController) patientRequestController.abort();
                    patientInput.value = '';
                    hidePatientSuggestions();
                    setPatientStatus('');
                    shortcut.run();
                    return;
                }
            }
            if (patientSuggestions.classList.contains('d-none')) return;
            const links = patientSuggestionLinks();
            if (!links.length) return;
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActivePatientSuggestion(activePatientSuggestionIndex < 0 ? 0 : activePatientSuggestionIndex + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActivePatientSuggestion(activePatientSuggestionIndex < 0 ? links.length - 1 : activePatientSuggestionIndex - 1);
            } else if (event.key === 'Home') {
                event.preventDefault();
                setActivePatientSuggestion(0);
            } else if (event.key === 'End') {
                event.preventDefault();
                setActivePatientSuggestion(links.length - 1);
            } else if (event.key === 'Enter' && activePatientSuggestionIndex >= 0) {
                event.preventDefault();
                links[activePatientSuggestionIndex].click();
            }
        });
        document.addEventListener('click', (event) => {
            if (!patientSuggestions.contains(event.target) && event.target !== patientInput) {
                hidePatientSuggestions();
            }
        });
    }

    if (patientSuggestions) {
        preparePatientSuggestionOptions();
        patientSuggestions.addEventListener('click', async (event) => {
            const suggestion = event.target.closest('a.patient-suggestion');
            if (!suggestion) return;
            const customerCode = new URL(suggestion.href, window.location.href).searchParams.get('patient') || '';
            if (!customerCode) return;
            event.preventDefault();
            await sessionReady;
            try {
                const data = await sessionRequest('party_add', { customer_code: customerCode });
                dispensingParties = data.parties || dispensingParties;
                basket.clear();
                for (const line of data.lines || []) basket.set(String(line.id), line);
                activateParty(data.active_party_id, true);
                patientInput.value = '';
                hidePatientSuggestions();
                setPatientStatus('');
                input?.focus();
            } catch {
                showSessionError();
            }
        });
    }

    if (!input || !suggestions || !rows) return;

    const t = {
        add: page.dataset.textAdd,
        stock: page.dataset.textProductStock,
        locations: page.dataset.textProductLocations,
        noResults: page.dataset.textNoProducts,
        unavailable: page.dataset.textProductError,
        empty: page.dataset.textEmptyBasket,
        remove: page.dataset.textRemove,
        quantity: page.dataset.textQuantity,
        lineEdit: page.dataset.textLineEdit,
        lineEditSave: page.dataset.textLineEditSave,
        lineEditError: page.dataset.textLineEditError,
        editingPrescription: currentItemsTitle?.dataset.editingTemplate,
        editingDispensing: currentItemsTitle?.dataset.editingDispensingTemplate,
        posology: page.dataset.textPosology,
        posologySavedAndRecent: page.dataset.textPosologySavedAndRecent,
        posologyLanguage: page.dataset.textPosologyLanguage,
        posologyPlaceholder: page.dataset.textPosologyPlaceholder,
        posologySave: page.dataset.textPosologySave,
        posologyFavoriteSave: page.dataset.textPosologyFavoriteSave,
        posologyFavoriteDelete: page.dataset.textPosologyFavoriteDelete,
        posologyError: page.dataset.textPosologyError,
        posologyFavoriteAdded: page.dataset.textPosologyFavoriteAdded,
        posologyFavoriteRemoved: page.dataset.textPosologyFavoriteRemoved,
        posologyFavorites: posologyTemplates?.dataset.favoritesLabel,
        posologyRecent: posologyTemplates?.dataset.recentLabel,
        posologyNoMatches: posologySearchResults?.dataset.noMatches,
        caregiverSearch: page.dataset.textCaregiverSearch,
        caregiverMinimum: page.dataset.textCaregiverMinimum,
        caregiverUnavailable: page.dataset.textCaregiverUnavailable,
        caregiverMissingMessage: page.dataset.textCaregiverMissingMessage,
        caregiverContinue: page.dataset.textCaregiverContinue,
        caregiverSelected: page.dataset.textCaregiverSelected,
        caregiverAdd: page.dataset.textCaregiverAdd,
        publicPriceTotal: publicPriceTotalTemplate?.textContent || 'Tot. PP: {amount}',
        patientContributionTotal: patientContributionTotalTemplate?.textContent || 'Tot. MP: {amount}',
        amountDueTotal: amountDueTotalTemplate?.textContent || 'Te betalen: {amount}',
        tariffTotalsIncomplete: tariffTotalsIncompleteTemplate?.textContent || 'Tarificatie onvolledig voor {count} lijn(en)',
        tariffDiagnosticFormulaFull: tariffDiagnosticModal?.dataset.formulaFull || '',
        tariffDiagnosticFormulaReimbursed: tariffDiagnosticModal?.dataset.formulaReimbursed || '',
        caregiverKeepForDispensing: page.dataset.textCaregiverKeepForDispensing,
        newPrescription: page.dataset.textNewPrescription,
        prescriptionKeepCaregiver: page.dataset.textPrescriptionKeepCaregiver,
        prescriptionChooseCaregiver: page.dataset.textPrescriptionChooseCaregiver,
        prescriptionStart: page.dataset.textPrescriptionStart,
        returnToPrescription: page.dataset.textReturnToPrescription,
        productCount: page.dataset.textProductCount,
        discardConfirm: page.dataset.textDiscardConfirm,
        historyTitle: page.dataset.textHistoryTitle,
        historyAnonymousTitle: historyTitle?.dataset.anonymousTitle,
        historyPrescriptionNumber: historyTitle?.dataset.prescriptionNumberLabel,
        historyError: page.dataset.textHistoryError,
        historyEmpty: page.dataset.textHistoryEmpty,
        historyDate: page.dataset.textHistoryDate,
        historyDispenser: page.dataset.textHistoryDispenser,
        historySession: page.dataset.textHistorySession,
        historyStatus: page.dataset.textHistoryStatus,
        historyCnk: page.dataset.textHistoryCnk,
        historyProduct: page.dataset.textHistoryProduct,
        historyPackage: page.dataset.textHistoryPackage,
        historyQuantity: page.dataset.textHistoryQuantity,
        historyPrevious: page.dataset.textHistoryPrevious,
        historyNext: page.dataset.textHistoryNext,
        historyFirst: page.dataset.textHistoryFirst,
        historyLast: page.dataset.textHistoryLast,
    };
    const language = (page.dataset.lang || 'nl').toLowerCase();
    const basket = new Map();
    let dispensingSessionId = '';
    let dispensingParties = [];
    let activePartyId = 0;
    const partyStatusByGroup = new Map();
    const partyGroupStatusKey = (partyId, groupNumber) => `${Number(partyId)}:${Number(groupNumber)}`;
    const rememberPartyGroupStatus = (partyId, groupNumber, statusKey) => {
        if (Number(partyId) > 0 && Number(groupNumber) > 0 && statusKey) {
            partyStatusByGroup.set(partyGroupStatusKey(partyId, groupNumber), statusKey);
        }
    };
    const statusForParty = (party) => {
        if (!party) return 'free_sale';
        const groupNumber = Number(party.session_prescription_number || 1);
        const groupLines = [...basket.values()].filter((line) => Number(line.party_id) === Number(party.id)
            && Number(line.session_prescription_number || 1) === groupNumber);
        const lineStatus = groupLines.find((line) => line.status)?.status;
        if (lineStatus) return lineStatus;
        const rememberedStatus = partyStatusByGroup.get(partyGroupStatusKey(party.id, groupNumber));
        if (rememberedStatus) return rememberedStatus;
        if (party.type === 'anonymous') return 'free_sale';
        return party.caregiver_code || caregiverByParty.has(String(party.id)) ? 'prescription' : 'free_sale';
    };
    const updatePatientHomePharmacistIndicator = (customerCode, isHomePharmacist) => {
        const patientName = document.querySelector('[data-patient-display-name]');
        if (!patientName || patientName.dataset.customerCode !== customerCode) return;
        patientName.classList.toggle('text-primary', isHomePharmacist);
    };
    const updateFixedCaregiverLink = (customerCode, profile) => {
        const patientDetails = document.querySelector('.dispense-patientbar .dispensing-patient-metadata');
        if (!patientDetails || page.dataset.patientCode !== customerCode) return;
        patientDetails.querySelector('[data-fixed-caregiver-add]')?.remove();
        const caregiverCode = String(profile?.fixed_caregiver_code || '');
        const caregiverName = String(profile?.fixed_caregiver_name || '');
        const caregiverTitle = String(profile?.fixed_caregiver_title || '');
        if (!caregiverCode || !caregiverName) return;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link p-0 fixed-caregiver-link text-secondary';
        button.textContent = caregiverName;
        button.dataset.fixedCaregiverAdd = '';
        button.dataset.caregiverCode = caregiverCode;
        button.dataset.caregiverName = caregiverName;
        button.dataset.caregiverTitle = caregiverTitle;
        button.dataset.customerCode = customerCode;
        button.setAttribute('aria-label', `${caregiverName} · ${t.caregiverAdd || ''}`);
        const profileButton = patientDetails.querySelector('[data-customer-profile-trigger]');
        if (profileButton) profileButton.after(button);
        else patientDetails.append(button);
    };
    const refreshPatientHomePharmacistIndicator = async (party) => {
        if (party?.type !== 'customer' || !party.customer_code) return;
        try {
            const url = new URL(page.dataset.customerProfileEndpoint, window.location.href);
            url.searchParams.set('customer_code', party.customer_code);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            const data = await response.json();
            if (response.ok && data.profile && activePartyId === Number(party.id)) {
                updateCustomerProfileTrigger(data.profile.has_data === true);
                updatePatientHomePharmacistIndicator(party.customer_code, data.profile.is_home_pharmacist === true);
                updateFixedCaregiverLink(party.customer_code, data.profile);
            }
        } catch {}
    };
    const caregiverByParty = new Map();
    let pendingSessionCaregiver = null;
    let requestController = null;
    let productSearchRequestId = 0;
    let activeSuggestionIndex = -1;

    function invalidateProductSearchRequest() {
        productSearchRequestId += 1;
        requestController?.abort();
        requestController = null;
    }

    const sessionStorageKey = `grompil-dispensing-${page.dataset.sessionCompany || '0'}-${page.dataset.sessionUser || 'user'}`;
    const withdrawnFilterStorageKey = () => `${sessionStorageKey}-${dispensingSessionId}-include-revoked`;
    const prescriptionCaregiversStorageKey = () => `${sessionStorageKey}-${dispensingSessionId}-prescription-caregivers`;
    const pendingCaregiverStorageKey = () => `${sessionStorageKey}-${dispensingSessionId}-pending-caregiver`;
    const pendingLineEditStorageKey = () => `${sessionStorageKey}-${dispensingSessionId}-pending-line-edit`;

    function saveCaregiverDefaults() {
        try {
            sessionStorage.setItem(prescriptionCaregiversStorageKey(), JSON.stringify(Object.fromEntries(caregiverByParty)));
        } catch {}
    }

    function setPartyCaregiver(partyId, caregiver) {
        if (!partyId || !caregiver?.caregiver_code) return;
        caregiverByParty.set(String(partyId), {
            caregiver_code: String(caregiver.caregiver_code),
            name: String(caregiver.name || ''),
            title: String(caregiver.title || ''),
        });
        saveCaregiverDefaults();
        if (Number(partyId) === activePartyId) renderActivePartyLabel();
    }

    async function persistPartyCaregiver(partyId, caregiver) {
        if (!partyId || !caregiver?.caregiver_code) throw new Error('Caregiver unavailable');
        await sessionReady;
        const assignment = await sessionRequest('party_caregiver_set', {
            party_id: partyId,
            caregiver_code: caregiver.caregiver_code,
        });
        dispensingParties = assignment.parties || dispensingParties;
        for (const [key, line] of basket) {
            if (!line.pending) basket.delete(key);
        }
        for (const line of assignment.lines || []) basket.set(String(line.id), line);
        setPartyCaregiver(partyId, caregiver);
        if (pendingSessionCaregiver?.caregiver_code === caregiver.caregiver_code) {
            pendingSessionCaregiver = null;
            try { sessionStorage.removeItem(pendingCaregiverStorageKey()); } catch {}
        }
        renderBasket();
        renderActivePartyLabel();
        return assignment;
    }

    function caregiverForPartyGroup(partyId, groupNumber) {
        const line = [...basket.values()].find((item) => Number(item.party_id) === Number(partyId)
            && Number(item.session_prescription_number || 1) === Number(groupNumber)
            && item.caregiver_code);
        return line ? {
            caregiver_code: String(line.caregiver_code),
            name: String(line.caregiver_name || ''),
            title: String(line.caregiver_title || ''),
        } : null;
    }

    async function handleScannedRiziv(rizivNumber) {
        const canonicalRizivNumber = /^\d{11,13}$/.test(rizivNumber) ? rizivNumber.slice(0, 11) : rizivNumber;
        try {
            await sessionReady;
            const endpoint = new URL(page.dataset.caregiverEndpoint, window.location.href);
            endpoint.searchParams.set('q', canonicalRizivNumber);
            endpoint.searchParams.set('riziv', '1');
            const response = await fetch(endpoint, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'RIZIV lookup unavailable');

            const caregiver = (data.results || []).find((item) => ['physician', 'dentist'].includes(item.type_key));
            if (caregiver) {
                const activeParty = dispensingParties.find((party) => Number(party.id) === activePartyId);
                if (!activeParty) throw new Error('Active dispensing party unavailable');
                const selectedCaregiver = { caregiver_code: caregiver.caregiver_code, name: caregiver.name || '', title: caregiver.title || '' };
                await persistPartyCaregiver(activePartyId, selectedCaregiver);
                setPatientStatus([caregiver.name, caregiver.title, t.caregiverSelected].filter(Boolean).join(' · '));
                return;
            }

            const manageUrl = new URL(patientInput?.dataset.caregiverManageUrl || '', window.location.href);
            if (!patientInput?.dataset.caregiverManageUrl) throw new Error('Caregiver management unavailable');
            manageUrl.searchParams.set('return_to_dispense', '1');
            manageUrl.searchParams.set('new_for_dispense', '1');
            manageUrl.searchParams.set('return_riziv', canonicalRizivNumber);
            window.location.assign(manageUrl.href);
        } catch {
            setPatientStatus(page.dataset.textPatientUnavailable || '');
        }
    }

    let historyCustomerCode = '';
    let historyCurrentPage = 1;
    let historyRequestId = 0;
    let historySearchTimer = 0;
    async function loadPatientHistory() {
        if (!historyBody) return;
        const requestId = ++historyRequestId;
        historyBody.textContent = '…';
        const params = new URLSearchParams({
            history_api: '1', scope: historyCustomerCode ? 'customer' : 'anonymous', customer_code: historyCustomerCode,
            q: historySearch?.value || '', page: String(historyCurrentPage),
            per_page: String(historyPageSize?.value || 25),
        });
        try {
            const response = await fetch(`dispensing-history.php?${params}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('History unavailable');
            const data = await response.json();
            if (requestId !== historyRequestId) return;
            historyBody.replaceChildren();
            if (!data.rows?.length) {
                historyBody.textContent = t.historyEmpty || '';
            } else {
                const table = document.createElement('table');
                table.className = 'table table-sm table-striped align-middle';
                const headings = [t.historyDate, t.historyDispenser, t.historySession, 'R/', 'st', t.historyCnk, t.historyProduct, '#'];
                const fullHeadingLabels = [null, null, null, t.historyPrescriptionNumber, t.historyStatus, null, null, t.historyQuantity];
                const thead = table.createTHead().insertRow();
                headings.forEach((label, index) => {
                    const th = document.createElement('th');
                    th.textContent = label || '';
                    if (fullHeadingLabels[index]) th.setAttribute('aria-label', fullHeadingLabels[index]);
                    if (index === 6) th.className = 'text-end';
                    thead.append(th);
                });
                const tbody = table.createTBody();
                data.rows.forEach((row) => {
                    const tr = tbody.insertRow();
                    const product = language === 'fr' ? (row.product_name_fr || row.product_name_nl) : (row.product_name_nl || row.product_name_fr);
                    const pack = language === 'fr' ? (row.package_display_fr || row.package_display_nl) : (row.package_display_nl || row.package_display_fr);
                    [row.completed_at_display, row.dispenser_acronym, String(row.session_id).slice(0, 8) + '…', row.prescription_number === null ? '—' : `#${row.prescription_number}`, row.status_code, row.cnk].forEach((value) => {
                        const cell = tr.insertCell(); cell.textContent = String(value ?? '');
                    });
                    const productCell = tr.insertCell();
                    const productLabel = document.createElement('strong');
                    productLabel.textContent = String(product ?? '');
                    productCell.append(productLabel);
                    if (pack) {
                        const packageLabel = document.createElement('strong');
                        packageLabel.className = 'ms-2';
                        packageLabel.textContent = pack;
                        productCell.append(packageLabel);
                    }
                    const quantityCell = tr.insertCell();
                    quantityCell.className = 'text-end';
                    quantityCell.textContent = String(row.quantity ?? '');
                });
                const responsiveTable = document.createElement('div');
                responsiveTable.className = 'table-responsive';
                responsiveTable.append(table);
                historyBody.append(responsiveTable);
            }
            if (historyCount) historyCount.textContent = String(data.total || 0);
            if (historyPagination) {
                historyPagination.replaceChildren();
                const items = [[1, t.historyFirst], [Math.max(1, data.page - 1), t.historyPrevious], [Math.min(data.pages, data.page + 1), t.historyNext], [data.pages, t.historyLast]];
                items.forEach(([target, label], index) => {
                    const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary'; button.textContent = label || '';
                    button.disabled = (index < 2 && data.page === 1) || (index >= 2 && data.page >= data.pages);
                    button.addEventListener('click', () => { historyCurrentPage = Number(target); void loadPatientHistory(); });
                    historyPagination.append(button);
                });
            }
        } catch {
            if (requestId === historyRequestId) historyBody.textContent = t.historyError || '';
        }
    }

    function openPatientHistory(customerCode = page.dataset.patientCode || '', patientName = page.dataset.patientName || '') {
        historyCustomerCode = String(customerCode || '').trim().toUpperCase();
        historyCurrentPage = 1;
        if (!historyCustomerCode) {
            if (historyTitle) historyTitle.textContent = t.historyAnonymousTitle || t.historyTitle || '';
            if (historySearch) historySearch.value = '';
            if (historyCount) historyCount.textContent = '0';
            historyPagination?.replaceChildren();
        } else {
            if (historyTitle) historyTitle.textContent = `${t.historyTitle || ''} — ${patientName || historyCustomerCode}`;
            if (historySearch) historySearch.value = '';
        }
        if (historyModalElement && window.bootstrap) bootstrap.Modal.getOrCreateInstance(historyModalElement).show();
        void loadPatientHistory();
    }

    historySearch?.addEventListener('input', () => {
        window.clearTimeout(historySearchTimer);
        historySearchTimer = window.setTimeout(() => {
            const query = historySearch.value.trim();
            historyCurrentPage = 1;
            if (query.length > 0 && query.length < 3) {
                historyRequestId += 1;
                if (historyBody) historyBody.textContent = historySearch.dataset.minimumMessage || '';
                if (historyCount) historyCount.textContent = '0';
                historyPagination?.replaceChildren();
                return;
            }
            void loadPatientHistory();
        }, 250);
    });
    historyPageSize?.addEventListener('change', () => { historyCurrentPage = 1; void loadPatientHistory(); });

    function renderSessionReference() {
        if (sessionReferenceLabel) {
            sessionReferenceLabel.textContent = `${page.dataset.textSessionReference || ''} #${dispensingSessionId}`.trim();
            sessionReferenceLabel.title = dispensingSessionId;
        }
    }

    async function copySessionReference() {
        const originalLabel = copySessionButton?.getAttribute('aria-label') || '';
        const copiedLabel = copySessionButton?.dataset.copiedLabel || originalLabel;
        let copied = false;
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(dispensingSessionId);
                copied = true;
            }
        } catch {}
        if (!copied) {
            const temporary = document.createElement('textarea');
            temporary.id = 'field-190583';
            temporary.value = dispensingSessionId;
            temporary.setAttribute('readonly', '');
            temporary.style.position = 'fixed';
            temporary.style.opacity = '0';
            document.body.append(temporary);
            temporary.select();
            try { copied = document.execCommand('copy'); } catch {}
            temporary.remove();
        }
        if (copied && copySessionButton) {
            copySessionButton.setAttribute('aria-label', copiedLabel);
            copySessionButton.title = copiedLabel;
            window.setTimeout(() => {
                copySessionButton.setAttribute('aria-label', originalLabel);
                copySessionButton.title = originalLabel;
            }, 1800);
        }
    }

    copySessionButton?.addEventListener('click', () => { void copySessionReference(); });

    async function sessionRequest(action, values = {}) {
        const response = await fetch(page.dataset.sessionEndpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({
                csrf_token: page.dataset.csrfToken,
                session_id: dispensingSessionId,
                action,
                ...values,
            }),
        });
        const data = await response.json();
        if (!response.ok) {
            const error = new Error(data.error || page.dataset.textSessionError || '');
            error.data = data;
            error.status = response.status;
            throw error;
        }
        return data;
    }

    function showPrescriptionNotFound(prescriptionNumber) {
        const normalizedNumber = String(prescriptionNumber).replace(/^0+(?=\d)/, '').padStart(3, '0');
        const messageTemplate = prescriptionNotFoundMessage?.dataset.prescriptionNotFoundTemplate || '';
        if (prescriptionNotFoundMessage) {
            prescriptionNotFoundMessage.textContent = messageTemplate.replace('{number}', normalizedNumber);
        }
        if (prescriptionNotFoundModalElement && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(prescriptionNotFoundModalElement).show();
        } else {
            showSessionError();
        }
    }

    function formatPrescriptionDate(value) {
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return String(value || '');
        const localeByLanguage = { nl: 'nl-BE', fr: 'fr-BE', en: 'en-GB', de: 'de-BE' };
        const parts = new Intl.DateTimeFormat(localeByLanguage[language] || 'nl-BE', {
            timeZone: 'Europe/Brussels', weekday: 'short', day: '2-digit', month: '2-digit',
            year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
        }).formatToParts(date);
        const part = (type) => parts.find((item) => item.type === type)?.value || '';
        return `${part('weekday')} ${part('day')}-${part('month')}-${part('year')} ${part('hour')}:${part('minute')}`;
    }

    function setCorrectionTitle(prescriptionNumber, completedAt) {
        if (!currentItemsTitle) return;
        if (!completedAt) {
            currentItemsTitle.textContent = defaultCurrentItemsTitle;
            currentItemsTitle.classList.remove('text-danger');
            return;
        }
        const hasPrescriptionNumber = prescriptionNumber !== null && prescriptionNumber !== undefined;
        const template = String(hasPrescriptionNumber
            ? (t.editingPrescription || 'Bewerking van receptnummer #{number} van {date}')
            : (t.editingDispensing || 'Bewerking van aflevering van {date}'))
            .replace('{number}', hasPrescriptionNumber ? String(prescriptionNumber) : '');
        const [beforeDate, afterDate = ''] = template.split('{date}');
        const dateLabel = document.createElement('strong');
        dateLabel.textContent = formatPrescriptionDate(completedAt);
        currentItemsTitle.replaceChildren(
            document.createTextNode(beforeDate), dateLabel, document.createTextNode(afterDate),
        );
        currentItemsTitle.classList.add('text-danger');
    }

    async function copyHistoryToSession({ historyId = null, prescriptionNumber = null }) {
        try {
            await sessionReady;
            const copyByHistoryId = historyId !== null;
            const data = await sessionRequest(
                copyByHistoryId ? 'history_copy' : 'prescription_copy',
                copyByHistoryId ? { history_id: historyId } : { prescription_number: prescriptionNumber },
            );
            setCorrectionTitle(data.source_prescription_number, data.source_completed_at);
            dispensingParties = data.parties || dispensingParties;
            basket.clear();
            for (const line of data.lines || []) {
                basket.set(String(line.id), line);
                if (line.caregiver_code && !caregiverByParty.has(String(line.party_id))) {
                    setPartyCaregiver(line.party_id, {
                        caregiver_code: line.caregiver_code,
                        name: line.caregiver_name,
                        title: line.caregiver_title || '',
                    });
                }
            }
            renderPartySelector();
            if (data.active_party_id) activateParty(data.active_party_id);
            if (data.default_status_key
                && Array.from(dispenseStatusSelect?.options || []).some((option) => option.value === data.default_status_key)) {
                await persistDispenseStatus(data.default_status_key, false);
            }
            if (!input?.disabled) input?.focus();
            if (copyByHistoryId) {
                const parameters = new URLSearchParams(window.location.search);
                parameters.delete('history_id');
                const query = parameters.toString();
                window.history.replaceState(null, '', window.location.pathname + (query ? `?${query}` : '') + window.location.hash);
            }
        } catch (error) {
            if (error?.data?.error === 'prescription_not_found') {
                showPrescriptionNotFound(prescriptionNumber);
            } else if (error?.data?.error === 'session_not_empty') {
                showSessionError(page.dataset.textCorrectionSessionNotEmpty || '');
            } else if (error?.data?.error === 'prescription_already_open') {
                showSessionError(page.dataset.textPrescriptionAlreadyOpen || '');
            } else {
                showSessionError();
            }
        }
    }

    async function copyPrescriptionToSession(prescriptionNumber) {
        return copyHistoryToSession({ prescriptionNumber });
    }

    function attachCaregiverSearch(searchInput, resultsElement, onSelect) {
        if (!searchInput || !resultsElement) return;
        let timer = 0;
        let requestSequence = 0;
        let requestController = null;
        let activeIndex = -1;
        const hide = () => {
            resultsElement.replaceChildren();
            resultsElement.classList.add('d-none');
            searchInput.setAttribute('aria-expanded', 'false');
        };
        searchInput.addEventListener('input', () => {
            const query = searchInput.value.trim();
            hide();
            if (searchInput.dataset.selectedCode) {
                delete searchInput.dataset.selectedCode;
                onSelect(null);
            }
            window.clearTimeout(timer);
            requestController?.abort();
            requestController = null;
            const sequence = ++requestSequence;
            if (query.length < 3) return;
            const runSearch = async () => {
                try {
                    requestController = new AbortController();
                    const url = new URL(page.dataset.caregiverEndpoint, window.location.href);
                    const isRizivNumber = /^\d{11,13}$/.test(query);
                    url.searchParams.set('q', isRizivNumber ? query.slice(0, 11) : query);
                    if (isRizivNumber) url.searchParams.set('riziv', '1');
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: requestController.signal,
                    });
                    const data = await response.json();
                    if (sequence !== requestSequence) return;
                    const matches = (data.results || []).filter((caregiver) => ['physician', 'dentist'].includes(caregiver.type_key));
                    resultsElement.replaceChildren();
                    for (const caregiver of matches) {
                        const option = document.createElement('button');
                        option.type = 'button';
                        option.className = 'list-group-item list-group-item-action';
                        option.textContent = `${caregiver.name} · ${caregiver.caregiver_code}${caregiver.identifiers ? ` · ${caregiver.identifiers}` : ''}`;
                        option.addEventListener('click', () => {
                            searchInput.value = caregiver.name;
                            searchInput.dataset.selectedCode = caregiver.caregiver_code;
                            onSelect(caregiver);
                            hide();
                        });
                        resultsElement.append(option);
                    }
                    activeIndex = -1;
                    if (matches.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'list-group-item small text-secondary';
                        empty.textContent = t.caregiverUnavailable || '';
                        resultsElement.append(empty);
                        if (searchInput.dataset.addLabel) {
                            const hasManageAccess = Boolean(searchInput.dataset.manageUrl);
                            const addPrescriber = document.createElement(hasManageAccess ? 'a' : 'span');
                            addPrescriber.className = hasManageAccess
                                ? 'list-group-item list-group-item-action text-primary'
                                : 'list-group-item small text-secondary';
                            addPrescriber.textContent = searchInput.dataset.addLabel;
                            if (hasManageAccess) {
                                const manageUrl = new URL(searchInput.dataset.manageUrl, window.location.href);
                                manageUrl.searchParams.set('new_for_dispense', '1');
                                if (/^\d{11,13}$/.test(query)) {
                                    manageUrl.searchParams.set('return_riziv', query.slice(0, 11));
                                }
                                if (searchInput === newPrescriptionCaregiverInput) {
                                    manageUrl.searchParams.set('return_to_dispense', '1');
                                    if (pendingPrescriptionStatusKey) {
                                        manageUrl.searchParams.set('return_status', pendingPrescriptionStatusKey);
                                    }
                                } else if (searchInput === lineCaregiverInput && editingLine) {
                                    manageUrl.searchParams.set('return_to_dispense', '1');
                                    manageUrl.searchParams.set('return_line_id', String(editingLine.id));
                                    try {
                                        sessionStorage.setItem(pendingLineEditStorageKey(), JSON.stringify({
                                            party_id: lineEditParty?.value || String(editingLine.party_id),
                                            status: lineEditStatus?.value || editingLine.status,
                                            quantity: lineEditQuantity?.value || String(editingLine.quantity),
                                        }));
                                    } catch {}
                                } else if (searchInput === profileCaregiverInput) {
                                    manageUrl.searchParams.set('return_to_dispense', '1');
                                    const returnStatus = dispenseStatusSelect?.value || page.dataset.dispenseStatus || '';
                                    if (returnStatus) manageUrl.searchParams.set('return_status', returnStatus);
                                }
                                addPrescriber.href = manageUrl.href;
                            }
                            resultsElement.append(addPrescriber);
                        }
                    }
                    resultsElement.classList.remove('d-none');
                    searchInput.setAttribute('aria-expanded', 'true');
                } catch {
                    if (sequence === requestSequence) hide();
                }
            };
            timer = window.setTimeout(runSearch, 500);
        });
        searchInput.addEventListener('keydown', (event) => {
            const options = Array.from(resultsElement.querySelectorAll('button'));
            if (event.key === 'ArrowDown' && options.length) {
                event.preventDefault();
                activeIndex = Math.min(activeIndex + 1, options.length - 1);
                options.forEach((option, index) => option.classList.toggle('active', index === activeIndex));
                options[activeIndex].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'ArrowUp' && options.length) {
                event.preventDefault();
                activeIndex = Math.max(activeIndex - 1, 0);
                options.forEach((option, index) => option.classList.toggle('active', index === activeIndex));
                options[activeIndex].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter' && activeIndex >= 0 && options[activeIndex]) {
                event.preventDefault();
                options[activeIndex].click();
            }
            if (event.key === 'Escape') hide();
        });
    }

    attachCaregiverSearch(lineCaregiverInput, lineCaregiverResults, (caregiver) => {
        if (lineCaregiverCode) lineCaregiverCode.value = caregiver?.caregiver_code || '';
        if (lineCaregiverInput) {
            if (caregiver?.title) lineCaregiverInput.dataset.selectedTitle = caregiver.title;
            else delete lineCaregiverInput.dataset.selectedTitle;
        }
    });

    attachCaregiverSearch(newPrescriptionCaregiverInput, newPrescriptionCaregiverResults, (caregiver) => {
        if (newPrescriptionCaregiverCode) newPrescriptionCaregiverCode.value = caregiver?.caregiver_code || '';
        if (newPrescriptionCaregiverInput) {
            if (caregiver?.title) newPrescriptionCaregiverInput.dataset.selectedTitle = caregiver.title;
            else delete newPrescriptionCaregiverInput.dataset.selectedTitle;
        }
    });

    function openNewPrescriptionModal(forStatusChange = false, forOptionalCaregiver = false) {
        if (!newPrescriptionModalElement || !window.bootstrap) return;
        caregiverModalMode = forOptionalCaregiver ? 'optional' : 'prescription';
        prescriptionModalStartsGroup = !forStatusChange && !forOptionalCaregiver;
        if (newPrescriptionTitle) {
            newPrescriptionTitle.textContent = forStatusChange
                ? newPrescriptionTitle.dataset.promptTitle || ''
                : (forOptionalCaregiver
                    ? newPrescriptionTitle.dataset.optionalTitle || ''
                    : newPrescriptionTitle.dataset.defaultTitle || '');
        }
        if (newPrescriptionSave) {
            newPrescriptionSave.textContent = forStatusChange
                ? newPrescriptionSave.dataset.promptLabel || ''
                : (forOptionalCaregiver
                    ? newPrescriptionSave.dataset.optionalLabel || ''
                    : newPrescriptionSave.dataset.defaultLabel || '');
        }
        const currentParty = dispensingParties.find((party) => Number(party.id) === activePartyId);
        const currentCaregiver = caregiverByParty.get(String(activePartyId))
            || (currentParty?.type !== 'customer' ? pendingSessionCaregiver : null);
        if (newPrescriptionKeepLabel) {
            if (forOptionalCaregiver) {
                newPrescriptionKeepLabel.textContent = currentCaregiver?.name
                    ? (newPrescriptionKeepLabel.dataset.optionalKeep || '').replace('{name}', currentCaregiver.name)
                    : newPrescriptionKeepLabel.dataset.optionalChoose || '';
            } else {
                newPrescriptionKeepLabel.textContent = currentCaregiver?.name
                    ? (t.prescriptionKeepCaregiver || '').replace('{name}', currentCaregiver.name)
                    : (t.prescriptionChooseCaregiver || '');
            }
        }
        if (newPrescriptionCaregiverInput) {
            newPrescriptionCaregiverInput.value = '';
            delete newPrescriptionCaregiverInput.dataset.selectedCode;
            delete newPrescriptionCaregiverInput.dataset.selectedTitle;
        }
        if (newPrescriptionCaregiverCode) newPrescriptionCaregiverCode.value = '';
        newPrescriptionCaregiverResults?.replaceChildren();
        newPrescriptionCaregiverResults?.classList.add('d-none');
        if (newPrescriptionError) {
            newPrescriptionError.textContent = '';
            newPrescriptionError.classList.add('d-none');
        }
        bootstrap.Modal.getOrCreateInstance(newPrescriptionModalElement).show();
    }

    newPrescriptionModalElement?.addEventListener('shown.bs.modal', () => {
        newPrescriptionCaregiverInput?.focus();
    });

    async function persistDispenseStatus(statusKey, startNewGroup = true) {
        if (!dispenseStatusSelect) return;
        dispenseStatusSelect.value = statusKey;
        applyDispenseStatus();
        renderPartySelector();
        renderBasket();
        try {
            await sessionReady;
            const updated = await sessionRequest('status_set', {
                status_key: statusKey,
                party_id: activePartyId,
                start_new_group: startNewGroup,
            });
            dispensingParties = updated.parties || dispensingParties;
            rememberPartyGroupStatus(activePartyId, updated.session_prescription_number, statusKey);
            lastPersistedDispenseStatus = statusKey;
            renderActivePartyLabel();
        } catch {
            dispenseStatusSelect.value = lastPersistedDispenseStatus;
            applyDispenseStatus();
            renderPartySelector();
            renderBasket();
            showSessionError();
        }
    }

    newPrescriptionSave?.addEventListener('click', async () => {
        const selectedCode = newPrescriptionCaregiverCode?.value || '';
        const selectedCaregiver = selectedCode ? {
            caregiver_code: selectedCode,
            name: newPrescriptionCaregiverInput?.value || '',
            title: newPrescriptionCaregiverInput?.dataset.selectedTitle || '',
        } : null;
        const currentCaregiver = selectedCaregiver || caregiverByParty.get(String(activePartyId))
            || pendingSessionCaregiver;
        if (!currentCaregiver?.caregiver_code) {
            if (newPrescriptionError) {
                newPrescriptionError.textContent = caregiverModalMode === 'optional'
                    ? newPrescriptionKeepLabel?.dataset.optionalChoose || t.caregiverUnavailable || ''
                    : t.prescriptionChooseCaregiver || t.caregiverUnavailable || '';
                newPrescriptionError.classList.remove('d-none');
            }
            newPrescriptionCaregiverInput?.focus();
            return;
        }
        try {
            await sessionReady;
            await persistPartyCaregiver(activePartyId, currentCaregiver);
        } catch {
            showSessionError();
            return;
        }
        const pendingStatusKey = pendingPrescriptionStatusKey;
        const startNewGroup = prescriptionModalStartsGroup && caregiverModalMode === 'prescription' && !pendingStatusKey;
        prescriptionModalStartsGroup = false;
        pendingPrescriptionStatusKey = '';
        bootstrap.Modal.getOrCreateInstance(newPrescriptionModalElement).hide();
        renderActivePartyLabel();
        if (pendingStatusKey) {
            await persistDispenseStatus(pendingStatusKey);
        } else if (startNewGroup) {
            try {
                const updated = await sessionRequest('prescription_group_start', { party_id: activePartyId });
                dispensingParties = updated.parties || dispensingParties;
                rememberPartyGroupStatus(activePartyId, updated.session_prescription_number, dispenseStatusSelect?.value || 'prescription');
                renderPartySelector();
                renderBasket();
            } catch {
                showSessionError();
                return;
            }
        } else {
            input?.focus();
        }
    });

    newPrescriptionModalElement?.addEventListener('hidden.bs.modal', () => {
        caregiverModalMode = 'prescription';
        if (pendingPrescriptionStatusKey) {
            pendingPrescriptionStatusKey = '';
            if (dispenseStatusSelect) dispenseStatusSelect.value = lastPersistedDispenseStatus;
            applyDispenseStatus();
            renderPartySelector();
            renderBasket();
        }
        if (!input?.disabled) input?.focus();
    });

    function showMissingCaregiverModal(lines) {
        if (!missingCaregiverModal || !missingCaregiverLines || !window.bootstrap) return;
        missingCaregiverLines.replaceChildren();
        if (missingCaregiverError) {
            missingCaregiverError.textContent = '';
            missingCaregiverError.classList.add('d-none');
        }
        if (missingCaregiverContinue) missingCaregiverContinue.disabled = true;
        let remaining = lines.length;
        const updateContinue = () => {
            if (missingCaregiverContinue) missingCaregiverContinue.disabled = remaining !== 0;
        };
        for (const line of lines) {
            const card = document.createElement('div');
            card.className = 'border rounded p-3 mb-2';
            const description = document.createElement('div');
            description.className = 'fw-semibold mb-2';
            description.textContent = `${line.party_name} · ${line.product_name} · ${line.cnk} · ${line.quantity}`;
            const search = document.createElement('input');
            search.id = `field-843627-${line.id}`;
            search.type = 'search';
            search.className = 'form-control';
            search.placeholder = t.caregiverSearch || '';
            search.autocomplete = 'off';
            search.setAttribute('aria-label', t.caregiverSearch || '');
            const results = document.createElement('div');
            results.className = 'list-group mt-1 d-none';
            card.append(description, search, results);
            missingCaregiverLines.append(card);
            attachCaregiverSearch(search, results, async (caregiver) => {
                if (!caregiver) return;
                search.disabled = true;
                try {
                    const updated = await sessionRequest('line_update', {
                        line_id: line.id,
                        quantity: Number(line.quantity),
                        caregiver_code: caregiver.caregiver_code,
                    });
                    setPartyCaregiver(line.party_id, caregiver);
                    for (const [key, basketLine] of basket) {
                        if (!basketLine.pending) basket.delete(key);
                    }
                    for (const basketLine of updated.lines || []) basket.set(String(basketLine.id), basketLine);
                    renderBasket();
                    card.replaceChildren(description, Object.assign(document.createElement('div'), {
                        className: 'small text-success',
                        textContent: `${t.caregiverSelected || ''}: ${caregiver.name}`,
                    }));
                    remaining -= 1;
                    updateContinue();
                } catch {
                    search.disabled = false;
                    if (missingCaregiverError) {
                        missingCaregiverError.textContent = t.caregiverUnavailable || '';
                        missingCaregiverError.classList.remove('d-none');
                    }
                }
            });
        }
        bootstrap.Modal.getOrCreateInstance(missingCaregiverModal).show();
    }

    missingCaregiverContinue?.addEventListener('click', () => {
        bootstrap.Modal.getOrCreateInstance(missingCaregiverModal).hide();
        window.setTimeout(() => { void beginReceiptPreview(); }, 0);
    });

    function showSessionError(message = '') {
        const panel = document.querySelector('.current-dispense-panel');
        if (!panel) return;
        let notice = panel.querySelector('.dispense-session-notice');
        if (!notice) {
            notice = document.createElement('div');
            notice.className = 'alert alert-danger small dispense-session-notice';
            panel.prepend(notice);
        }
        notice.textContent = message || page.dataset.textSessionError || '';
    }

    function renderPartySelector() {
        if (!partySelector) return;
        partySelector.replaceChildren();
        const visibleParties = [...dispensingParties].sort((left, right) => {
            if (left.type === 'anonymous') return -1;
            if (right.type === 'anonymous') return 1;
            return 0;
        });
        for (const party of visibleParties) {
            const productCount = Array.from(basket.values()).filter(
                (product) => Number(product.party_id) === Number(party.id),
            ).length;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `btn btn-sm flex-grow-1 ${Number(party.id) === activePartyId ? 'btn-primary' : 'btn-outline-secondary'}`;
            const partyLabel = party.type === 'anonymous' ? 'NN' : party.name;
            button.textContent = productCount > 0 ? `${partyLabel} (${productCount})` : partyLabel;
            button.title = [party.customer_code, party.type === 'anonymous' ? `NN · ${party.name}` : party.name, String(productCount)].filter(Boolean).join(' · ');
            button.setAttribute('aria-label', button.title);
            button.setAttribute('aria-pressed', Number(party.id) === activePartyId ? 'true' : 'false');
            const option = document.createElement('div');
            option.className = 'd-flex align-items-center gap-1';
            button.addEventListener('click', () => activateParty(party.id, true));
            option.append(button);
            const linkButton = document.createElement('button');
            linkButton.type = 'button';
            linkButton.className = 'btn btn-sm btn-outline-secondary px-2';
            linkButton.textContent = '↔';
            linkButton.title = partyLinkModal?.dataset.linkTitle || '';
            linkButton.setAttribute('aria-label', `${partyLinkModal?.dataset.linkTitle || ''}: ${partyLabel}`);
            linkButton.addEventListener('click', () => openPartyLinkModal(party.id));
            option.append(linkButton);
            partySelector.append(option);
        }
        renderActivePartyLabel();
    }

    function openPartyLinkModal(sourcePartyId) {
        if (!partyLinkModal || !partyLinkOptions || !window.bootstrap?.Modal) return;
        partyLinkSourceId = Number(sourcePartyId);
        partyLinkOptions.replaceChildren();
        if (partyLinkError) {
            partyLinkError.textContent = '';
            partyLinkError.classList.add('d-none');
        }
        const source = dispensingParties.find((party) => Number(party.id) === partyLinkSourceId);
        const targets = dispensingParties.filter((party) => party.type === 'customer' && Number(party.id) !== partyLinkSourceId);
        const help = partyLinkModal.querySelector('[data-party-link-help]');
        if (help) {
            const productCount = Array.from(basket.values()).filter((line) => Number(line.party_id) === partyLinkSourceId).length;
            help.textContent = `${partyLinkModal.dataset.linkHelp || ''}${source ? ` ${source.type === 'anonymous' ? 'NN' : source.name} (${productCount})` : ''}`;
        }
        if (!targets.length) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item small text-secondary';
            empty.textContent = partyLinkModal.dataset.linkEmpty || '';
            partyLinkOptions.append(empty);
        }
        for (const target of targets) {
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.className = 'list-group-item list-group-item-action';
            choice.textContent = target.name || target.customer_code || '';
            choice.addEventListener('click', async () => {
                choice.disabled = true;
                try {
                    await sessionReady;
                    const data = await sessionRequest('party_lines_reassign', {
                        source_party_id: partyLinkSourceId,
                        customer_code: target.customer_code,
                    });
                    dispensingParties = data.parties || dispensingParties;
                    basket.clear();
                    for (const line of data.lines || []) basket.set(String(line.id), line);
                    if (data.active_party_id) {
                        partyLinkModal.addEventListener('hidden.bs.modal', () => activateParty(data.active_party_id, true), { once: true });
                    }
                    bootstrap.Modal.getOrCreateInstance(partyLinkModal).hide();
                } catch {
                    choice.disabled = false;
                    if (partyLinkError) {
                        partyLinkError.textContent = partyLinkModal.dataset.linkError || '';
                        partyLinkError.classList.remove('d-none');
                    }
                }
            });
            partyLinkOptions.append(choice);
        }
        bootstrap.Modal.getOrCreateInstance(partyLinkModal).show();
    }

    partyLinkNewButton?.addEventListener('click', () => {
        if (!patientModalTransferInput || !modal || !window.bootstrap?.Modal) return;
        patientModalTransferInput.value = String(partyLinkSourceId);
        partyLinkModal.addEventListener('hidden.bs.modal', () => {
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }, { once: true });
        bootstrap.Modal.getOrCreateInstance(partyLinkModal).hide();
    });

    function renderActivePartyLabel() {
        if (!activePartyLabel) return;
        activePartyLabel.className = 'dispense-active-party';
        const party = dispensingParties.find((item) => Number(item.id) === activePartyId);
        const isAnonymous = !party || party.type === 'anonymous';
        const identityGroup = document.createElement('div');
        identityGroup.className = 'dispense-active-party__identity';
        const actionsGroup = document.createElement('div');
        actionsGroup.className = 'dispense-active-party__actions';
        const statusLabel = document.createElement('span');
        statusLabel.className = 'status-pill';
        statusLabel.textContent = dispenseStatusSelect?.selectedOptions[0]?.textContent || page.dataset.dispenseStatus || '';
        const prescriptionGroupLabel = document.createElement('span');
        prescriptionGroupLabel.className = 'status-pill status-muted dispense-session-prescription-number';
        prescriptionGroupLabel.textContent = `R${Number(party?.session_prescription_number || 1)}`;
        activePartyLabel.replaceChildren();
        if (isAnonymous) {
            const anonymousName = document.createElement('span');
            anonymousName.className = 'dispense-active-party-name';
            anonymousName.textContent = 'NN';
            identityGroup.append(anonymousName);
            identityGroup.append(statusLabel, prescriptionGroupLabel);
        } else {
            const patientName = document.createElement('span');
            patientName.className = 'dispense-active-party-name';
            patientName.textContent = party.name || party.customer_code || '';
            identityGroup.append(patientName, statusLabel, prescriptionGroupLabel);
        }
        const historyButton = document.createElement('button');
        historyButton.type = 'button';
        historyButton.className = 'btn btn-sm btn-outline-secondary dispense-patient-history-trigger';
        historyButton.title = t.historyTitle || '';
        historyButton.setAttribute('aria-label', `${t.historyTitle || ''} — ${isAnonymous ? 'NN' : (party.name || party.customer_code || '')}`.trim());
        historyButton.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3a5 5 0 1 1-4.546 2.91.5.5 0 1 0-.908-.418A6 6 0 1 0 2 8H.5a.5.5 0 0 0 0 1H3a.5.5 0 0 0 .5-.5V6a.5.5 0 0 0-1 0v1.177A5 5 0 0 1 8 3"/><path d="M7.5 4.5a.5.5 0 0 1 1 0v3.25l2.1 1.26a.5.5 0 0 1-.514.858l-2.343-1.406A.5.5 0 0 1 7.5 8z"/></svg>';
        historyButton.addEventListener('click', () => openPatientHistory(
            isAnonymous ? '' : String(party.customer_code || ''),
            isAnonymous ? 'NN' : String(party.name || party.customer_code || ''),
        ));
        identityGroup.append(prescriptionGroupLabel, historyButton);
        const activeGroupNumber = Number(party?.session_prescription_number || 1);
        const activeCaregiver = caregiverForPartyGroup(activePartyId, activeGroupNumber)
            || caregiverByParty.get(String(activePartyId));
        if (activeCaregiver?.name) {
            const caregiverLabel = document.createElement('span');
            caregiverLabel.className = 'dispense-prescription-group__caregiver';
            caregiverLabel.textContent = [activeCaregiver.name, activeCaregiver.title].filter(Boolean).join(' · ');
            identityGroup.append(caregiverLabel);
        }
        const addCaregiverButton = document.createElement('button');
        addCaregiverButton.type = 'button';
        addCaregiverButton.className = 'btn btn-sm btn-outline-secondary';
        addCaregiverButton.textContent = t.caregiverAdd || '';
        addCaregiverButton.addEventListener('click', () => openNewPrescriptionModal(false, true));
        actionsGroup.append(addCaregiverButton);
        if (!isAnonymous && dispenseStatusSelect?.selectedOptions[0]?.dataset.requiresCaregiver === 'true') {
            const newPrescriptionButton = document.createElement('button');
            newPrescriptionButton.type = 'button';
            newPrescriptionButton.className = 'btn btn-sm btn-outline-primary';
            newPrescriptionButton.textContent = t.newPrescription || '';
            newPrescriptionButton.addEventListener('click', () => openNewPrescriptionModal());
            actionsGroup.append(newPrescriptionButton);
        }
        const allProducts = Array.from(basket.values());
        if (publicPriceTotalCard) publicPriceTotalCard.replaceChildren();
        if (allProducts.length > 0) {
            let publicTotalCents = 0;
            let publicTotalKnown = true;
            let contributionTotalCents = 0;
            let contributionTotalKnown = true;
            let amountDueTotalCents = 0;
            let amountDueTotalKnown = true;
            let incompleteTariffLineCount = 0;
            for (const product of allProducts) {
                const price = String(product.public_price ?? '').trim();
                const quantity = Number.parseInt(product.quantity, 10);
                const numericPrice = price === '' ? Number.NaN : Number(price);
                if (!Number.isFinite(numericPrice) || !Number.isInteger(quantity) || quantity < 1) {
                    publicTotalKnown = false;
                    amountDueTotalKnown = false;
                } else {
                    const linePublicCents = Math.round(numericPrice * 100) * quantity;
                    publicTotalCents += linePublicCents;
                    if (isAnonymous) amountDueTotalCents += linePublicCents;
                }

                if (isAnonymous) continue;
                const quote = product.tariff_quote;
                const quoteIsCalculated = quote?.status === 'calculated'
                    && quote.amount_cents !== null
                    && Number.isInteger(Number(quote.amount_cents))
                    && quote.amount_due_cents !== null
                    && Number.isInteger(Number(quote.amount_due_cents))
                    && Number.isInteger(quantity) && quantity > 0;
                if (!quoteIsCalculated) {
                    incompleteTariffLineCount += 1;
                    if (!isAnonymous) {
                        contributionTotalKnown = false;
                        amountDueTotalKnown = false;
                    }
                    continue;
                }
                const contributionTotalForLineCents = Number(quote.amount_cents) * quantity;
                amountDueTotalCents += Number(quote.amount_due_cents) * quantity;
                if (quote.source === 'apb_active_copay' || quote.source === 'apb_wigw_copay') {
                    contributionTotalCents += contributionTotalForLineCents;
                }
            }
            const makeTotalLine = (label, cents, known) => {
                const total = document.createElement('span');
                total.className = 'dispense-price-total dispense-price-total--card';
                const amount = known ? formatPublicPrice((cents / 100).toFixed(2)) : '—';
                total.textContent = String(label).replace('{amount}', amount || '—');
                return total;
            };
            publicPriceTotalCard?.append(
                makeTotalLine(t.publicPriceTotal, publicTotalCents, publicTotalKnown),
                makeTotalLine(t.patientContributionTotal, contributionTotalCents, contributionTotalKnown),
                makeTotalLine(t.amountDueTotal, amountDueTotalCents, amountDueTotalKnown),
            );
            if (incompleteTariffLineCount > 0) {
                const incompleteNote = document.createElement('span');
                incompleteNote.className = 'dispense-price-total dispense-price-total--card text-danger small';
                incompleteNote.textContent = String(t.tariffTotalsIncomplete)
                    .replace('{count}', String(incompleteTariffLineCount));
                publicPriceTotalCard?.append(incompleteNote);
            }
        }
        activePartyLabel.append(identityGroup, actionsGroup);
    }

    function activateParty(partyId, promptForPrescriber = false) {
        const party = dispensingParties.find((item) => Number(item.id) === Number(partyId));
        if (!party) return;
        invalidateProductSearchRequest();
        activePartyId = Number(party.id);
        if (party.type === 'customer' && pendingSessionCaregiver && !caregiverByParty.has(String(activePartyId))) {
            setPartyCaregiver(activePartyId, pendingSessionCaregiver);
            pendingSessionCaregiver = null;
            try { sessionStorage.removeItem(pendingCaregiverStorageKey()); } catch {}
        }
        try { sessionStorage.setItem(`${sessionStorageKey}-party`, String(activePartyId)); } catch {}
        page.dataset.patientCode = party.customer_code || '';
        page.dataset.patientName = party.name || party.customer_code || '';
        page.dataset.patientDeceased = party.is_deceased ? 'true' : 'false';
        const selectedPartyStatus = statusForParty(party);
        if (dispenseStatusSelect && Array.from(dispenseStatusSelect.options).some((option) => option.value === selectedPartyStatus)) {
            dispenseStatusSelect.value = selectedPartyStatus;
            lastPersistedDispenseStatus = selectedPartyStatus;
            page.dataset.dispenseStatus = selectedPartyStatus;
        }
        hideSuggestions();
        const currentName = document.querySelector('.dispense-selected-patient');
        const patientDetails = document.querySelector('.dispense-patientbar .dispensing-patient-metadata');
        const patientActions = document.querySelector('.dispense-patientbar .ms-auto');
        const partyMatchesPageCustomer = Boolean(party.customer_code) && party.customer_code === initialPageCustomerCode;
        if (currentName) {
            currentName.replaceChildren();
            if (party.type === 'customer') {
                const initials = `${String(party.first_name || '').slice(0, 1)}${String(party.last_name || '').slice(0, 1)}`.toUpperCase();
                const avatar = document.createElement('span');
                avatar.className = 'patient-avatar';
                avatar.textContent = initials;
                avatar.title = party.customer_code || '';
                const name = document.createElement('span');
                name.className = 'fs-5 fw-semibold';
                name.textContent = party.name || party.customer_code || '';
                name.dataset.patientDisplayName = '';
                name.dataset.customerCode = party.customer_code || '';
                currentName.append(avatar, name);
                if (party.is_deceased && party.deceased_display) {
                    const deceased = document.createElement('span');
                    deceased.className = 'text-danger small';
                    deceased.textContent = `(${party.deceased_display})`;
                    currentName.append(deceased);
                    const blocked = document.createElement('span');
                    blocked.className = 'badge text-bg-danger';
                    blocked.textContent = page.dataset.textNoDispensingPossible || '';
                    currentName.append(blocked);
                } else if (party.age_display) {
                    const age = document.createElement('span');
                    age.className = 'text-secondary small';
                    age.textContent = `(${party.age_display})`;
                    currentName.append(age);
                }
            } else {
                const avatar = document.createElement('span');
                avatar.className = 'patient-avatar';
                avatar.textContent = 'NN';
                const name = document.createElement('span');
                name.className = 'fs-5 fw-semibold';
                name.textContent = 'NN';
                currentName.append(avatar, name);
            }
        }
        if (patientDetails) {
            patientDetails.replaceChildren();
            patientDetails.classList.toggle('d-none', party.type !== 'customer');
            if (party.type === 'customer') {
                const addTariffTrigger = (kind, modalId) => {
                    const button = document.createElement('button');
                    button.className = 'btn btn-outline-secondary btn-sm customer-tariff-trigger';
                    button.type = 'button';
                    button.dataset.customerTariffTrigger = kind;
                    button.title = document.getElementById(modalId)?.querySelector('.modal-title')?.textContent.trim() || '';
                    button.setAttribute('aria-label', button.title);
                    button.innerHTML = kind === 'reimbursement'
                        ? '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1.2 14 3.5v4.1c0 3.4-2.2 5.8-6 7.2-3.8-1.4-6-3.8-6-7.2V3.5l6-2.3Zm0 1.3L3.2 4.3v3.3c0 2.6 1.6 4.5 4.8 5.8 3.2-1.3 4.8-3.2 4.8-5.8V4.3L8 2.5Zm-.7 2.2h1.4v2.6h2.1v1.3H8.7v2.2H7.3V8.6H5.2V7.3h2.1V4.7Z"/></svg>'
                        : '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 1.5A1.5 1.5 0 0 1 5.5 0h5A1.5 1.5 0 0 1 12 1.5V2h1.5A1.5 1.5 0 0 1 15 3.5v11a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 1 14.5v-11A1.5 1.5 0 0 1 2.5 2H4zM5 2h6v-.5a.5.5 0 0 0-.5-.5h-5a.5.5 0 0 0-.5.5zM2.5 3a.5.5 0 0 0-.5.5v11a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-11a.5.5 0 0 0-.5-.5H12v1H4V3z"/><path d="M4.5 6h7v1h-7zm0 2.5h7v1h-7zm0 2.5h4v1h-4z"/></svg>';
                    patientDetails.append(button);
                };
                addTariffTrigger('reimbursement', 'customerReimbursementModal');
                addTariffTrigger('attestations', 'customerAttestationsModal');
                const address = document.createElement('span');
                if (party.address) {
                    address.textContent = party.address;
                } else {
                    address.className = 'patient-no-address-label';
                    address.title = page.dataset.textPatientNoAddress || '';
                    address.setAttribute('aria-label', address.title);
                    address.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 1.2 1 7h1.7v7h4v-4h2.6v4h4V7H15L8 1.2Zm0 1.6L12 6.1v6.2h-1.2v-4H5.2v4H4V6.1l4-3.3Z"/><path d="m2.5 2.5 11 11" fill="none" stroke="#dc3545" stroke-width="1.7" stroke-linecap="round"/></svg>';
                }
                patientDetails.append(address);
                const mapUrl = party.latitude && party.longitude
                    ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${party.latitude},${party.longitude}`)}`
                    : (party.address ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(party.address)}` : '');
                if (mapUrl) {
                    const mapLink = document.createElement('a');
                    mapLink.className = 'address-map-link link-primary text-decoration-none';
                    mapLink.href = mapUrl;
                    mapLink.target = '_blank';
                    mapLink.rel = 'noopener noreferrer';
                    mapLink.title = page.dataset.textGoogleMaps || '';
                    mapLink.setAttribute('aria-label', mapLink.title);
                    mapLink.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 0a8 8 0 1 0 0 16A8 8 0 0 0 8 0Zm0 1.2a6.8 6.8 0 1 1 0 13.6A6.8 6.8 0 0 1 8 1.2Zm0 1.1a5.7 5.7 0 1 0 0 11.4A5.7 5.7 0 0 0 8 2.3Zm0 1.3a4.4 4.4 0 1 1 0 8.8 4.4 4.4 0 0 1 0-8.8Zm0 2.3a2.1 2.1 0 1 0 0 4.2 2.1 2.1 0 0 0 0-4.2Z"/></svg>';
                    patientDetails.append(mapLink);
                }
                const contactLink = document.createElement('a');
                contactLink.className = 'btn btn-outline-secondary btn-sm contact-manager-trigger';
                contactLink.href = page.dataset.patientEndpoint;
                const contactUrl = new URL(page.dataset.patientEndpoint, window.location.href);
                contactUrl.searchParams.set('patient', party.customer_code);
                contactUrl.searchParams.set('mode', 'patient');
                contactUrl.searchParams.set('dispense_status', dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale');
                contactUrl.searchParams.set('contacts', '1');
                contactUrl.hash = 'contact-manager-modal';
                contactLink.href = contactUrl.href;
                contactLink.title = page.dataset.textContactDetails || '';
                contactLink.setAttribute('aria-label', `${contactLink.title}: ${party.contact_count || 0}`);
                contactLink.textContent = String(party.contact_count || 0);
                patientDetails.append(contactLink);

                const editLink = document.createElement('a');
                editLink.className = 'btn btn-outline-secondary btn-sm patient-edit-trigger';
                const editUrl = new URL(page.dataset.patientEndpoint, window.location.href);
                editUrl.searchParams.set('patient', party.customer_code);
                editUrl.searchParams.set('dispense_status', dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale');
                editUrl.searchParams.set('edit', '1');
                editLink.href = editUrl.href;
                editLink.title = page.dataset.textPatientEdit || '';
                editLink.setAttribute('aria-label', editLink.title);
                editLink.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M12.854.146a.5.5 0 0 0-.707 0L10.5 1.793 14.207 5.5l1.647-1.646a.5.5 0 0 0 0-.708zM9.793 2.5 1 11.293V15h3.707L13.5 6.207z"/></svg>';
                patientDetails.append(editLink);

                const profileTrigger = document.createElement('button');
                profileTrigger.className = 'btn btn-outline-secondary btn-sm customer-profile-trigger text-secondary';
                profileTrigger.type = 'button';
                profileTrigger.dataset.customerProfileTrigger = '';
                profileTrigger.dataset.hasProfile = 'false';
                profileTrigger.title = customerProfileModal?.querySelector('.modal-title')?.textContent.trim() || '';
                profileTrigger.setAttribute('aria-label', profileTrigger.title);
                profileTrigger.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 1.5A1.5 1.5 0 0 1 5.5 0h5A1.5 1.5 0 0 1 12 1.5V2h1.5A1.5 1.5 0 0 1 15 3.5v11a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 1 14.5v-11A1.5 1.5 0 0 1 2.5 2H4zM5 2h6v-.5a.5.5 0 0 0-.5-.5h-5a.5.5 0 0 0-.5.5zM2.5 3a.5.5 0 0 0-.5.5v11a.5.5 0 0 0 .5.5h11a.5.5 0 0 0 .5-.5v-11a.5.5 0 0 0-.5-.5H12v1H4V3z"/><path d="M5 6.5A1.5 1.5 0 1 1 8 6.5a1.5 1.5 0 0 1-3 0M4.5 10a2 2 0 0 1 4 0v.5h-4zM10 6h2v1h-2zm0 2h2v1h-2zm0 2h2v1h-2z"/></svg>';
                profileTrigger.addEventListener('click', openCustomerProfileModal);
                patientDetails.append(profileTrigger);
                if (customerProfileForm?.elements.customer_code) {
                    customerProfileForm.elements.customer_code.value = party.customer_code || '';
                }
            }
        }
        if (patientActions) patientActions.classList.toggle('d-none', !partyMatchesPageCustomer);
        if (party.type === 'customer') void refreshPatientHomePharmacistIndicator(party);
        applyDispenseStatus();
        renderPartySelector();
        renderBasket();
        if (promptForPrescriber && party.type === 'customer'
            && dispenseStatusSelect?.selectedOptions[0]?.dataset.requiresCaregiver === 'true'
            && !caregiverByParty.has(String(activePartyId))) {
            openNewPrescriptionModal(true);
        }
    }

    async function initializeDispensingSession() {
        let previouslyActivePartyId = 0;
        let previouslyDisplayedCustomer = '';
        try {
            dispensingSessionId = sessionStorage.getItem(sessionStorageKey) || '';
            previouslyActivePartyId = Number(sessionStorage.getItem(`${sessionStorageKey}-party`) || 0);
            previouslyDisplayedCustomer = sessionStorage.getItem(`${sessionStorageKey}-page-customer`) || '';
        } catch {}
        if (!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(dispensingSessionId)) {
            dispensingSessionId = window.crypto && typeof window.crypto.randomUUID === 'function'
                ? window.crypto.randomUUID()
                : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
                    const random = Math.floor(Math.random() * 16);
                    return (character === 'x' ? random : ((random & 3) | 8)).toString(16);
                });
        }
        try {
            withdrawnToggle.checked = sessionStorage.getItem(withdrawnFilterStorageKey()) === '1';
        } catch {
            withdrawnToggle.checked = false;
        }
        renderSessionReference();
        const session = await sessionRequest('load', {
            customer_code: page.dataset.patientCode || '',
            status_key: dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale',
        });
        setCorrectionTitle(session.source_prescription_number, session.source_completed_at);
        window.setInterval(() => {
            if (dispensingSessionId !== '') {
                void sessionRequest('heartbeat').catch(() => {});
            }
        }, 60_000);
        try { sessionStorage.setItem(sessionStorageKey, dispensingSessionId); } catch {}
        try {
            const savedCaregivers = JSON.parse(sessionStorage.getItem(prescriptionCaregiversStorageKey()) || '{}');
            for (const [partyId, caregiver] of Object.entries(savedCaregivers)) {
                if (caregiver?.caregiver_code) caregiverByParty.set(String(partyId), caregiver);
            }
        } catch {}
        try {
            const savedPendingCaregiver = JSON.parse(sessionStorage.getItem(pendingCaregiverStorageKey()) || 'null');
            if (savedPendingCaregiver?.caregiver_code) pendingSessionCaregiver = savedPendingCaregiver;
        } catch {}
        dispensingParties = session.parties || [];
        for (const party of dispensingParties) {
            if (party.caregiver_code) {
                setPartyCaregiver(party.id, {
                    caregiver_code: party.caregiver_code,
                    name: party.caregiver_name || '',
                    title: party.caregiver_title || '',
                });
            }
        }
        for (const line of session.lines || []) {
            basket.set(String(line.id), line);
            rememberPartyGroupStatus(line.party_id, line.session_prescription_number, line.status);
            if (line.caregiver_code && !caregiverByParty.has(String(line.party_id))) {
                setPartyCaregiver(line.party_id, { caregiver_code: line.caregiver_code, name: line.caregiver_name, title: line.caregiver_title || '' });
            }
        }
        const transferParameters = new URLSearchParams(window.location.search);
        const transferPartyId = Number(transferParameters.get('transfer_party_id') || 0);
        if (Number.isInteger(transferPartyId) && transferPartyId > 0 && page.dataset.patientCode) {
            try {
                const reassigned = await sessionRequest('party_lines_reassign', {
                    source_party_id: transferPartyId,
                    customer_code: page.dataset.patientCode,
                });
                dispensingParties = reassigned.parties || dispensingParties;
                basket.clear();
                for (const line of reassigned.lines || []) basket.set(String(line.id), line);
                transferParameters.delete('transfer_party_id');
                const query = transferParameters.toString();
                window.history.replaceState(null, '', `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`);
            } catch {
                showSessionError(partyLinkModal?.dataset.linkError || page.dataset.textSessionError || '');
            }
        }
        if (session.status_key && Array.from(dispenseStatusSelect?.options || []).some((option) => option.value === session.status_key)) {
            dispenseStatusSelect.value = session.status_key;
            page.dataset.dispenseStatus = session.status_key;
        }
        lastPersistedDispenseStatus = dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale';
        const pageCustomer = page.dataset.patientCode || '';
        const customerChanged = pageCustomer !== previouslyDisplayedCustomer;
        const preferredParty = (customerChanged && pageCustomer
            ? dispensingParties.find((party) => party.customer_code === pageCustomer)
            : null)
            || dispensingParties.find((party) => Number(party.id) === previouslyActivePartyId)
            || dispensingParties.find((party) => pageCustomer && party.customer_code === pageCustomer)
            || dispensingParties.find((party) => party.type === 'anonymous')
            || dispensingParties[0];
        try { sessionStorage.setItem(`${sessionStorageKey}-page-customer`, pageCustomer); } catch {}
        if (preferredParty) activateParty(preferredParty.id);
        else {
            applyDispenseStatus();
            renderBasket();
        }
    }

    async function restoreAddedCaregiver() {
        const returnParameters = new URLSearchParams(window.location.search);
        const caregiverCode = (returnParameters.get('caregiver_added') || '').toUpperCase();
        if (!/^[A-Z0-9]{6}$/.test(caregiverCode)) return;
        const returnLineId = returnParameters.get('return_line_id') || '';

        try {
            await sessionReady;
            const endpoint = new URL(page.dataset.caregiverEndpoint, window.location.href);
            endpoint.searchParams.set('q', caregiverCode);
            const response = await fetch(endpoint, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) throw new Error('Caregiver lookup failed');
            const data = await response.json();
            const caregiver = (data.results || []).find((item) => item.caregiver_code === caregiverCode);
            if (!caregiver) throw new Error('Caregiver unavailable');

            if (returnLineId) {
                const product = basket.get(returnLineId);
                if (!product || !lineEditForm) throw new Error('Dispensing line unavailable');
                let editState = {};
                try { editState = JSON.parse(sessionStorage.getItem(pendingLineEditStorageKey()) || '{}'); } catch {}
                lineEditModalElement?.addEventListener('shown.bs.modal', () => lineEditForm.requestSubmit(), { once: true });
                openLineEdit(product);
                if (editState.party_id && Array.from(lineEditParty?.options || []).some((option) => option.value === String(editState.party_id))) {
                    lineEditParty.value = String(editState.party_id);
                }
                if (editState.status && Array.from(lineEditStatus?.options || []).some((option) => option.value === editState.status)) {
                    lineEditStatus.value = editState.status;
                }
                if (editState.quantity) lineEditQuantity.value = String(editState.quantity);
                lineCaregiverWrap?.classList.toggle('d-none', lineEditStatus?.selectedOptions[0]?.dataset.requiresCaregiver !== 'true');
                lineCaregiverInput.value = caregiver.name || '';
                lineCaregiverInput.dataset.selectedCode = caregiverCode;
                lineCaregiverCode.value = caregiverCode;
                returnParameters.delete('caregiver_added');
                returnParameters.delete('return_line_id');
                returnParameters.delete('return_status');
                const cleanQuery = returnParameters.toString();
                window.history.replaceState(null, '', window.location.pathname + (cleanQuery ? `?${cleanQuery}` : '') + window.location.hash);
                try { sessionStorage.removeItem(pendingLineEditStorageKey()); } catch {}
                return;
            }

            const activeParty = dispensingParties.find((party) => Number(party.id) === activePartyId);
            if (!activeParty) throw new Error('Active party unavailable');

            const selectedCaregiver = { caregiver_code: caregiverCode, name: caregiver.name || '', title: caregiver.title || '' };
            await persistPartyCaregiver(activePartyId, selectedCaregiver);
            setPatientStatus([caregiver.name, caregiver.title, t.caregiverSelected].filter(Boolean).join(' · '));

            const returnStatus = returnParameters.get('return_status') || '';
            if (returnStatus && Array.from(dispenseStatusSelect?.options || []).some((option) => option.value === returnStatus)) {
                await persistDispenseStatus(returnStatus);
            }

            returnParameters.delete('caregiver_added');
            returnParameters.delete('return_status');
            const cleanQuery = returnParameters.toString();
            window.history.replaceState(null, '', window.location.pathname + (cleanQuery ? `?${cleanQuery}` : '') + window.location.hash);
            renderActivePartyLabel();
            if (!input?.disabled) input?.focus();
        } catch {
            showSessionError();
        }
    }

    const sessionReady = initializeDispensingSession().catch((error) => {
        const reason = String(error?.data?.error || '').trim();
        const status = Number(error?.status);
        const diagnostic = reason || (Number.isInteger(status) && status > 0 ? `HTTP ${status}` : 'Network error');
        showSessionError(`${page.dataset.textSessionError || ''} (${diagnostic})`);
        if (input) input.disabled = true;
    });
    const requestedHistoryId = new URLSearchParams(window.location.search).get('history_id') || '';
    if (/^[1-9][0-9]{0,18}$/.test(requestedHistoryId)) {
        void copyHistoryToSession({ historyId: requestedHistoryId });
    }
    void restoreAddedCaregiver();

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-fixed-caregiver-add]');
        if (!button || !page.contains(button)) return;
        event.preventDefault();
        if (button.dataset.customerCode !== page.dataset.patientCode) return;
        button.disabled = true;
        try {
            await sessionReady;
            const party = dispensingParties.find((item) => Number(item.id) === activePartyId);
            if (party?.type !== 'customer' || party.customer_code !== button.dataset.customerCode) {
                throw new Error('Active dispensing party unavailable');
            }
            const caregiver = {
                caregiver_code: button.dataset.caregiverCode || '',
                name: button.dataset.caregiverName || '',
                title: button.dataset.caregiverTitle || party.caregiver_title || '',
            };
            await persistPartyCaregiver(activePartyId, caregiver);
        } catch {
            showSessionError();
        } finally {
            if (button.isConnected) button.disabled = false;
        }
    });

    function productSuggestionButtons() {
        return [...suggestions.querySelectorAll('button.product-suggestion')];
    }

    function setActiveSuggestion(index) {
        const buttons = productSuggestionButtons();
        if (!buttons.length) return;
        activeSuggestionIndex = Math.max(0, Math.min(index, buttons.length - 1));
        buttons.forEach((button, buttonIndex) => {
            const active = buttonIndex === activeSuggestionIndex;
            button.classList.toggle('is-keyboard-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        input.setAttribute('aria-activedescendant', buttons[activeSuggestionIndex].id);
        buttons[activeSuggestionIndex].scrollIntoView({ block: 'nearest' });
    }

    function hideSuggestions() {
        suggestions.classList.add('d-none');
        suggestions.replaceChildren();
        activeSuggestionIndex = -1;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function renderBasket() {
        hideAtcTooltip();
        rows.querySelectorAll('.dispense-line-cnk[data-atc-tooltip]').forEach((element) => {
            window.bootstrap?.Tooltip?.getInstance(element)?.dispose();
        });
        rows.replaceChildren();
        const allProducts = Array.from(basket.values());
        const products = allProducts.filter((product) => Number(product.party_id) === activePartyId);
        renderActivePartyLabel();
        count.textContent = String(products.length);
        summary.textContent = t.productCount.replace('{count}', String(products.length));
        if (closeDispensingButton) {
            closeDispensingButton.disabled = allProducts.length === 0 || allProducts.some((product) => product.pending);
        }
        if (!products.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 10;
            td.className = 'empty-basket';
            td.textContent = t.empty;
            tr.append(td);
            rows.append(tr);
            summary.textContent = t.empty;
            return;
        }
        const groupOrder = new Map();
        for (const product of products) {
            const number = Number(product.session_prescription_number || 1);
            if (!groupOrder.has(number)) groupOrder.set(number, groupOrder.size);
        }
        const activeParty = dispensingParties.find((party) => Number(party.id) === activePartyId);
        const activePrescriptionNumber = Number(activeParty?.session_prescription_number || 0);
        if (activePrescriptionNumber > 0 && !groupOrder.has(activePrescriptionNumber)) {
            groupOrder.set(activePrescriptionNumber, groupOrder.size);
        }
        const productsByPrescription = new Map([...groupOrder.keys()].map((number) => [number, []]));
        for (const product of products) {
            const number = Number(product.session_prescription_number || 1);
            productsByPrescription.get(number).push(product);
        }
        for (const [prescriptionNumber, prescriptionProducts] of productsByPrescription) {
            const prescriptionGroupIndex = groupOrder.get(prescriptionNumber) || 0;
            const groupRow = document.createElement('tr');
            groupRow.className = `dispense-prescription-group${prescriptionGroupIndex % 2 === 1 ? ' dispense-prescription-group--alt' : ''}`;
            const groupCell = document.createElement('th');
            groupCell.colSpan = 10;
            groupCell.scope = 'row';
            const groupContent = document.createElement('div');
            groupContent.className = 'dispense-prescription-group__content';
            const groupLabel = document.createElement('span');
            groupLabel.textContent = `R${prescriptionNumber}`;
            groupContent.append(groupLabel);
            const productWithCaregiver = prescriptionProducts.find((product) => product.caregiver_name);
            const groupCaregiver = productWithCaregiver
                ? { name: productWithCaregiver.caregiver_name, title: productWithCaregiver.caregiver_title || '' }
                : (prescriptionProducts.length > 0 && prescriptionNumber === activePrescriptionNumber
                    ? caregiverByParty.get(String(activePartyId)) : null);
            if (groupCaregiver?.name) {
                const caregiverLabel = document.createElement('span');
                caregiverLabel.className = 'dispense-prescription-group__caregiver';
                caregiverLabel.textContent = [groupCaregiver.name, groupCaregiver.title].filter(Boolean).join(' · ');
                groupContent.append(caregiverLabel);
            }
            if (prescriptionNumber !== activePrescriptionNumber && prescriptionProducts.length > 0) {
                const returnButton = document.createElement('button');
                returnButton.type = 'button';
                returnButton.className = 'btn btn-sm btn-outline-secondary ms-auto py-0 px-1';
                returnButton.title = t.returnToPrescription || '';
                returnButton.setAttribute('aria-label', `${t.returnToPrescription || ''} R${prescriptionNumber}`.trim());
                returnButton.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M6.5 2a.5.5 0 0 1 .5.5V4h3A3.5 3.5 0 0 1 10 11H7.5a.5.5 0 0 1 0-1H10a2.5 2.5 0 0 0 0-5H7v1.5a.5.5 0 0 1-.854.354l-2-2a.5.5 0 0 1 0-.708l2-2A.5.5 0 0 1 6.5 2Z"/></svg>';
                returnButton.addEventListener('click', async () => {
                    returnButton.disabled = true;
                    try {
                        await sessionReady;
                        const selected = await sessionRequest('prescription_group_select', {
                            party_id: activePartyId,
                            session_prescription_number: prescriptionNumber,
                        });
                        dispensingParties = selected.parties || dispensingParties;
                        const selectedCaregiver = caregiverForPartyGroup(activePartyId, prescriptionNumber);
                        const partyKey = String(activePartyId);
                        if (selectedCaregiver) {
                            caregiverByParty.set(partyKey, selectedCaregiver);
                            saveCaregiverDefaults();
                        } else {
                            caregiverByParty.delete(partyKey);
                            saveCaregiverDefaults();
                        }
                        const selectedStatus = statusForParty(dispensingParties.find((party) => Number(party.id) === activePartyId));
                        if (dispenseStatusSelect) dispenseStatusSelect.value = selectedStatus;
                        lastPersistedDispenseStatus = selectedStatus;
                        applyDispenseStatus();
                        renderPartySelector();
                        renderBasket();
                        input?.focus();
                    } catch {
                        showSessionError();
                    } finally {
                        if (returnButton.isConnected) returnButton.disabled = false;
                    }
                });
                groupContent.append(returnButton);
            }
            groupCell.append(groupContent);
            groupRow.append(groupCell);
            rows.append(groupRow);
            for (const product of prescriptionProducts) {
                const tr = document.createElement('tr');
                tr.className = 'dispense-product-line';
                tr.dataset.sessionPrescriptionNumber = String(product.session_prescription_number || 1);
                if (groupOrder.size > 1) {
                    tr.classList.add(prescriptionGroupIndex % 2 === 1
                        ? 'dispense-product-line--rx-alt' : 'dispense-product-line--rx-white');
                }
                const statusCell = document.createElement('td');
                const statusBadge = document.createElement('span');
                statusBadge.className = 'badge text-bg-light';
                statusBadge.textContent = product.statusShortCode;
                statusCell.append(statusBadge);

                const cnkCell = document.createElement('td');
                const cnk = document.createElement('a');
                cnk.className = 'dispense-line-cnk';
                cnk.textContent = product.cnk;
                cnk.href = 'https://www.google.com/search?' + new URLSearchParams({ q: `"cnk ${product.cnk}"` });
                cnk.target = '_blank';
                cnk.rel = 'noopener noreferrer';
                const atcCode = String(product.atc_code || '').trim();
                const atcClassPath = String(product.atc_class_path || '').trim();
                if (atcClassPath) {
                    cnk.classList.add('dispense-line-cnk--has-atc');
                    cnk.tabIndex = 0;
                    cnk.dataset.atcTooltip = [atcCode, atcClassPath].filter(Boolean).join(' · ');
                    cnk.setAttribute('aria-label', `${product.cnk} · ${cnk.dataset.atcTooltip}`);
                    cnk.addEventListener('mouseenter', () => showAtcTooltip(cnk));
                    cnk.addEventListener('focus', () => showAtcTooltip(cnk));
                }
                cnkCell.append(cnk);

                const publicPriceCell = document.createElement('td');
                publicPriceCell.className = 'dispense-line-public-price text-end';
                publicPriceCell.textContent = formatPublicPrice(product.public_price);

                const legalCodeCell = document.createElement('td');
                legalCodeCell.className = 'dispense-line-code-wett';
                legalCodeCell.textContent = product.code_wett || '';

                const totalPriceCell = document.createElement('td');
                totalPriceCell.className = 'dispense-line-total-price text-end';
                const lineQuantity = Number.parseInt(product.quantity, 10);
                const quote = product.tariff_quote;
                const rgButton = document.createElement('button');
                rgButton.type = 'button';
                rgButton.className = 'dispense-rg-trigger';
                rgButton.textContent = quote?.status === 'calculated'
                    && Number.isInteger(Number(quote.amount_cents))
                    && Number.isInteger(lineQuantity) && lineQuantity > 0
                    ? formatPublicPrice((Number(quote.amount_cents) * lineQuantity / 100).toFixed(2))
                    : '—';
                rgButton.title = tariffDiagnosticModal?.querySelector('.modal-title')?.textContent || '';
                rgButton.setAttribute('aria-label', `${rgButton.title}: ${rgButton.textContent}`);
                rgButton.addEventListener('click', () => { void openTariffDiagnostic(product); });
                totalPriceCell.append(rgButton);

                const stockCell = document.createElement('td');
                stockCell.className = 'dispense-line-stock';
                const stockText = formatCompanyStock(product);
                if (productStockModal?.dataset.manage === 'true' && stockText !== '—') {
                    const stockButton = document.createElement('button');
                    stockButton.type = 'button';
                    stockButton.className = 'dispense-stock-trigger';
                    stockButton.textContent = stockText;
                    stockButton.title = productStockModal.dataset.titleLabel || '';
                    stockButton.setAttribute('aria-label', `${stockButton.title}: ${stockText}`);
                    stockButton.addEventListener('click', () => openProductStockSheet(product));
                    stockCell.append(stockButton);
                } else {
                    stockCell.textContent = stockText;
                }
                const locationCell = document.createElement('td');
                locationCell.className = 'dispense-line-location';
                if (productLocationModal?.dataset.manage === 'true') {
                    const locationButton = document.createElement('button');
                    locationButton.type = 'button';
                    locationButton.className = 'dispense-location-trigger';
                    locationButton.textContent = product.company_locations || '—';
                    locationButton.title = productLocationModal.querySelector('#dispensingProductLocationsModalLabel')?.textContent || '';
                    locationButton.setAttribute('aria-label', `${locationButton.title}: ${product.company_locations || '—'}`);
                    locationButton.addEventListener('click', () => openProductLocations(product));
                    locationCell.append(locationButton);
                } else {
                    locationCell.textContent = product.company_locations || '—';
                }
                if (hasNonzeroCompanyStock(product)) {
                    stockCell.classList.add('is-nonzero');
                    locationCell.classList.add('is-nonzero');
                }

                const quantity = document.createElement('td');
                const quantityInput = document.createElement('input');
                quantityInput.id = `field-427316-${product.id}`;
                quantityInput.type = 'number';
                quantityInput.min = '1';
                quantityInput.max = '999';
                quantityInput.value = String(product.quantity);
                quantityInput.className = 'form-control form-control-sm basket-qty dispense-line-quantity';
                quantityInput.setAttribute('aria-label', t.quantity);
                quantityInput.disabled = Boolean(product.pending);
                quantityInput.addEventListener('change', async () => {
                    const quantityValue = Math.min(999, Math.max(1, Number.parseInt(quantityInput.value, 10) || 1));
                    try {
                        await sessionRequest('line_update', { line_id: product.id, quantity: quantityValue });
                        product.quantity = quantityValue;
                        renderBasket();
                    } catch {
                        showSessionError();
                        renderBasket();
                    }
                });
                quantity.append(quantityInput);

                const descriptionCell = document.createElement('td');
                descriptionCell.className = 'dispense-product-description';
                if (product.is_uh === true) descriptionCell.classList.add('dispense-product-description--uh');
                const name = document.createElement('span');
                name.className = 'dispense-product-description__name';
                name.textContent = (language === 'fr' ? product.name_fr : product.name_nl)
                    || product.name_nl || product.name_fr || '';
                const packageText = (language === 'fr' ? product.package_fr : product.package_nl)
                    || product.package_nl || product.package_fr || '';
                descriptionCell.append(name);
                if (packageText) {
                    const separator = document.createElement('span');
                    separator.className = 'dispense-product-description__separator';
                    separator.textContent = ' · ';
                    const packageSize = document.createElement('strong');
                    packageSize.className = 'dispense-product-description__package';
                    packageSize.textContent = packageText;
                    descriptionCell.append(separator, packageSize);
                }
                if (product.posology_text) {
                    const posologyLabel = document.createElement('div');
                    posologyLabel.className = 'small text-secondary mt-1 dispense-line-posology';
                    posologyLabel.textContent = product.posology_text;
                    descriptionCell.append(posologyLabel);
                }
                if (product.tariff_quote && typeof product.tariff_quote === 'object') {
                    const tariffLabel = document.createElement('div');
                    tariffLabel.className = 'small mt-1 dispense-line-tariff-quote';
                    if (product.tariff_quote.status === 'calculated'
                        && product.tariff_quote.amount_cents !== null
                        && Number.isInteger(Number(product.tariff_quote.amount_cents))) {
                        const lineQuantity = Math.max(1, Number.parseInt(product.quantity, 10) || 1);
                        const quotedUnitCents = product.tariff_quote.source === 'public_price'
                            ? product.tariff_quote.amount_due_cents : product.tariff_quote.amount_cents;
                        const amount = (Number(quotedUnitCents) * lineQuantity / 100).toFixed(2);
                        const tariffDetails = product.tariff_quote.details && typeof product.tariff_quote.details === 'object'
                            ? product.tariff_quote.details : {};
                        tariffLabel.textContent = String(product.tariff_quote.label || 'Indicatieve te betalen bijdrage: {amount}')
                            .replace('{effective_date}', String(tariffDetails.temporary_future_effective_date || ''))
                            .replace('{amount}', formatPublicPrice(amount));
                    } else {
                        tariffLabel.classList.add('text-secondary');
                        tariffLabel.textContent = String(product.tariff_quote.label || 'Tarificatie controleren');
                    }
                    descriptionCell.append(tariffLabel);
                }
                if (product.scan_expiry_dates || product.scan_expiry_date) {
                    const expiryDates = String(product.scan_expiry_dates || product.scan_expiry_date).split(',').map((value) => value.trim()).filter(Boolean);
                    const expiryLabel = document.createElement('span');
                    const today = new Date().toISOString().slice(0, 10);
                    const isExpired = expiryDates.some((date) => date < today);
                    expiryLabel.className = `small ms-2 dispense-line-scan-expiry${isExpired ? ' text-danger fw-semibold' : ' text-secondary'}`;
                    expiryLabel.textContent = `${apbProductInfoModal?.dataset.scanExpiryLabel || ''} ${expiryDates.join(', ')}`.trim();
                    descriptionCell.append(expiryLabel);
                }
                if (product.requires_caregiver && !product.caregiver_code && !product.pending) {
                    const addCaregiver = document.createElement('button');
                    addCaregiver.type = 'button';
                    addCaregiver.className = 'btn btn-sm btn-outline-secondary mt-1';
                    addCaregiver.textContent = t.caregiverAdd || '';
                    addCaregiver.addEventListener('click', () => openLineEdit(product));
                    descriptionCell.append(addCaregiver);
                }

                const removeCell = document.createElement('td');
                if (product.pending_order_tooltip) {
                    const orderIndicator = document.createElement('span');
                    orderIndicator.className = 'dispense-order-indicator';
                    orderIndicator.setAttribute('role', 'img');
                    orderIndicator.setAttribute('tabindex', '0');
                    orderIndicator.setAttribute('aria-label', product.pending_order_tooltip);
                    orderIndicator.title = product.pending_order_tooltip;
                    orderIndicator.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="m8 1.5 6 3.1v6.8l-6 3.1-6-3.1V4.6L8 1.5Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/><path d="M2.2 4.7 8 7.8l5.8-3.1M8 7.8v6.3M5.2 3l5.9 3.1" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                    removeCell.append(orderIndicator);
                }
                const info = document.createElement('button');
                info.type = 'button';
                info.className = 'basket-remove dispense-product-info-trigger';
                info.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1.5a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13M.5 8a7.5 7.5 0 1 1 15 0 7.5 7.5 0 0 1-15 0"/><path d="M7.25 7h1.5v4.5h-1.5zm0-2h1.5v1.5h-1.5z"/></svg>';
                info.title = apbProductInfoModal?.dataset.titleLabel || '';
                info.setAttribute('aria-label', info.title);
                info.addEventListener('click', () => openApbProductInfo(product));
                const philLink = document.createElement('a');
                philLink.className = 'basket-remove dispense-phil-link';
                const philCnk = String(product.cnk || '').replace(/\D/g, '');
                philLink.href = 'https://phil.apb.be/nl-BE/product/' + philCnk;
                philLink.target = '_blank';
                philLink.rel = 'noopener noreferrer';
                philLink.title = apbProductInfoModal?.dataset.philLabel || '';
                philLink.setAttribute('aria-label', philLink.title);
                philLink.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 32 32" aria-hidden="true"><path d="M14 2h4v12h12v4H18v12h-4V18H2v-4h12z" stroke="currentColor" stroke-width="1.25"/></svg>';
                const posology = document.createElement('button');
                posology.type = 'button';
                posology.className = `basket-remove${product.posology_text ? ' basket-remove--posology-filled' : ''}`;
                posology.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 2.75A.75.75 0 0 1 2.75 2h10.5a.75.75 0 0 1 .75.75v8.5a.75.75 0 0 1-.75.75H8.31l-3.7 2.4a.4.4 0 0 1-.61-.34V12H2.75A.75.75 0 0 1 2 11.25zM3 3v8h2v1.9L7.7 11H13V3z"/><path d="M5 5h6v1H5zm0 2h6v1H5zm0 2h4v1H5z"/></svg>';
                posology.title = t.posology || '';
                posology.setAttribute('aria-label', t.posology || '');
                posology.disabled = Boolean(product.pending);
                posology.addEventListener('click', () => openPosology(product));
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'basket-remove';
                edit.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M12.854.146a.5.5 0 0 0-.707 0L10.5 1.793 14.207 5.5l1.647-1.646a.5.5 0 0 0 0-.708zM9.793 2.5 1 11.293V15h3.707L13.5 6.207z"/></svg>';
                edit.title = t.lineEdit || '';
                edit.setAttribute('aria-label', t.lineEdit || '');
                edit.disabled = Boolean(product.pending);
                edit.addEventListener('click', () => openLineEdit(product));
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'basket-remove basket-remove--delete';
                remove.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M5.5 5.5a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0z"/><path d="M14.5 3a1 1 0 0 1-1 1H13v9.5a1.5 1.5 0 0 1-1.5 1.5h-7A1.5 1.5 0 0 1 3 13.5V4h-.5a1 1 0 1 1 0-2h3.086l.707-.707A1 1 0 0 1 7 1h2a1 1 0 0 1 .707.293L10.414 2H13.5a1 1 0 0 1 1 1M4 4v9.5a.5.5 0 0 0 .5.5h7a.5.5 0 0 0 .5-.5V4zM6.414 2l-.5.5h4.172l-.5-.5z"/></svg>';
                remove.title = t.remove;
                remove.setAttribute('aria-label', t.remove || '');
                remove.disabled = Boolean(product.pending);
                remove.addEventListener('click', async () => {
                    try {
                        await sessionRequest('line_remove', { line_id: product.id });
                        basket.delete(String(product.id));
                        renderBasket();
                    } catch {
                        showSessionError();
                    }
                });
                removeCell.append(info, philLink, posology, edit, remove);
                tr.append(statusCell, cnkCell, quantity, publicPriceCell, legalCodeCell, totalPriceCell, stockCell, locationCell, descriptionCell, removeCell);
                rows.append(tr);
            }
        }
    }

    function setLocationAlert(element, message, visible) {
        if (!element) return;
        element.textContent = message || '';
        element.classList.toggle('d-none', !visible);
    }

    function syncProductLocationInfo(product, data) {
        for (const line of basket.values()) {
            if (String(line.cnk) !== String(product.cnk)) continue;
            line.company_stock = String(data.stock ?? '0');
            line.company_locations = String(data.location_summary ?? '');
        }
        renderBasket();
    }

    function renderProductLocations(locations) {
        if (!productLocationRows || !productLocationModal) return;
        productLocationRows.replaceChildren();
        if (!locations.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 4;
            cell.className = 'text-secondary';
            cell.textContent = productLocationModal.dataset.emptyLabel || '—';
            row.append(cell);
            productLocationRows.append(row);
            return;
        }
        for (const location of locations) {
            const row = document.createElement('tr');
            const codeCell = document.createElement('td');
            const codeInput = document.createElement('input');
            codeInput.id = `field-573028-${location.id}`;
            codeInput.className = 'form-control form-control-sm';
            codeInput.maxLength = 80;
            codeInput.required = true;
            codeInput.value = String(location.location_code || '');
            codeInput.setAttribute('aria-label', productLocationModal.dataset.labelCode || '');
            codeCell.append(codeInput);

            const descriptionCell = document.createElement('td');
            const descriptionInput = document.createElement('input');
            descriptionInput.id = `field-690741-${location.id}`;
            descriptionInput.className = 'form-control form-control-sm';
            descriptionInput.maxLength = 160;
            descriptionInput.value = String(location.description || '');
            descriptionInput.setAttribute('aria-label', productLocationModal.dataset.labelDescription || '');
            descriptionCell.append(descriptionInput);

            const stockCell = document.createElement('td');
            stockCell.className = 'text-nowrap';
            stockCell.textContent = String(location.current_stock ?? '0');

            const actionCell = document.createElement('td');
            actionCell.className = 'text-end text-nowrap';
            const saveButton = document.createElement('button');
            saveButton.type = 'button';
            saveButton.className = 'btn btn-sm btn-outline-primary me-1';
            saveButton.textContent = productLocationModal.dataset.labelSave || '';
            saveButton.addEventListener('click', () => saveProductLocation({
                action: 'update', location_id: location.id, location_code: codeInput.value, description: descriptionInput.value,
            }));
            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'btn btn-sm btn-outline-danger';
            removeButton.textContent = productLocationModal.dataset.labelRemove || '';
            removeButton.disabled = Number(location.current_stock) !== 0;
            removeButton.title = removeButton.disabled ? (productLocationModal.dataset.messageInUse || '') : '';
            removeButton.addEventListener('click', () => saveProductLocation({ action: 'remove', location_id: location.id }));
            actionCell.append(saveButton, removeButton);
            row.append(codeCell, descriptionCell, stockCell, actionCell);
            productLocationRows.append(row);
        }
    }

    async function requestProductLocations(product, payload = null) {
        const endpoint = new URL(productLocationModal.dataset.endpoint, window.location.href);
        endpoint.searchParams.set('cnk', String(product.cnk || ''));
        const response = await fetch(endpoint, {
            method: payload ? 'POST' : 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: payload
                ? { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': page.dataset.csrfToken || '' }
                : { Accept: 'application/json' },
            body: payload ? JSON.stringify({ ...payload, cnk: String(product.cnk || '') }) : undefined,
        });
        const data = await response.json();
        if (!response.ok) {
            const error = new Error(data.error || 'failed');
            error.code = data.error || 'failed';
            throw error;
        }
        return data;
    }

    async function openProductLocations(product) {
        if (!productLocationModal || !window.bootstrap || productLocationModal.dataset.manage !== 'true') return;
        productLocationModal.dataset.activeCnk = String(product.cnk || '');
        productLocationModal.dataset.activeProductId = String(product.id || '');
        productLocationModal.querySelector('#dispensingProductLocationsModalLabel').textContent =
            `${productLocationModal.dataset.titleLabel || ''} · ${product.cnk}`;
        setLocationAlert(productLocationError, '', false);
        setLocationAlert(productLocationFeedback, '', false);
        productLocationRows?.replaceChildren();
        bootstrap.Modal.getOrCreateInstance(productLocationModal).show();
        try {
            const data = await requestProductLocations(product);
            renderProductLocations(data.locations || []);
            syncProductLocationInfo(product, data);
        } catch {
            setLocationAlert(productLocationError, productLocationModal.dataset.messageFailed, true);
        }
    }

    async function saveProductLocation(payload) {
        if (!productLocationModal) return;
        const product = Array.from(basket.values()).find((line) => String(line.cnk) === productLocationModal.dataset.activeCnk);
        if (!product) return;
        setLocationAlert(productLocationError, '', false);
        setLocationAlert(productLocationFeedback, '', false);
        try {
            const data = await requestProductLocations(product, payload);
            renderProductLocations(data.locations || []);
            syncProductLocationInfo(product, data);
            setLocationAlert(productLocationFeedback, productLocationModal.dataset.messageSaved, true);
            if (payload.action === 'add' && newLocationCode && newLocationDescription) {
                newLocationCode.value = '';
                newLocationDescription.value = '';
                newLocationCode.focus();
            }
        } catch (error) {
            const message = error.code === 'location_in_use'
                ? productLocationModal.dataset.messageInUse
                : productLocationModal.dataset.messageFailed;
            setLocationAlert(productLocationError, message, true);
        }
    }

    productLocationAddForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        saveProductLocation({
            action: 'add',
            location_code: newLocationCode?.value || '',
            description: newLocationDescription?.value || '',
        });
    });
    productLocationModal?.addEventListener('shown.bs.modal', () => newLocationCode?.focus());

    function renderProductStockSheet(data) {
        if (!productStockModal || !productStockCurrent || !productStockLocation || !productStockMovements) return;
        productStockSheetData = data;
        productStockCurrent.textContent = String(data.stock ?? '0');
        if (productStockVvd) productStockVvd.value = String(data.vvd ?? '').slice(0, 10);
        const settings = data.settings || {};
        if (productStockMinimum) productStockMinimum.value = String(settings.minimum_stock ?? '0');
        if (productStockReorder) productStockReorder.value = String(settings.reorder_threshold ?? '0');
        if (productStockOrderQuantity) productStockOrderQuantity.value = String(settings.order_quantity ?? '0');
        if (productStockPreferredSupplier) productStockPreferredSupplier.value = String(settings.preferred_supplier ?? '');
        if (productStockWholesaler) {
            const selectedWholesaler = String(settings.preferred_wholesaler_company_id ?? '');
            productStockWholesaler.replaceChildren();
            const noPreference = document.createElement('option');
            noPreference.value = '';
            noPreference.textContent = productStockModal.dataset.noWholesalerLabel || '—';
            productStockWholesaler.append(noPreference);
            for (const wholesaler of data.wholesalers || []) {
                const option = document.createElement('option');
                option.value = String(wholesaler.id);
                option.textContent = [wholesaler.name, wholesaler.slug].filter(Boolean).join(' · ');
                productStockWholesaler.append(option);
            }
            productStockWholesaler.value = selectedWholesaler;
        }
        productStockLocation.replaceChildren();
        const noLocation = document.createElement('option');
        noLocation.value = '0';
        noLocation.textContent = productStockModal.dataset.noLocationLabel || '—';
        productStockLocation.append(noLocation);
        for (const location of data.locations || []) {
            const option = document.createElement('option');
            option.value = String(location.id);
            option.textContent = [location.location_code, location.description].filter(Boolean).join(' · ');
            productStockLocation.append(option);
        }
        if (productStockAdjustment) productStockAdjustment.value = String(data.stock ?? '0');
        productStockMovements.replaceChildren();
        const movements = data.movements || [];
        if (movements.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'text-secondary';
            cell.textContent = productStockModal.dataset.emptyLabel || '—';
            row.append(cell);
            productStockMovements.append(row);
        } else {
            for (const movement of movements) {
                const row = document.createElement('tr');
                for (const value of [movement.created_at, movement.type, movement.location, movement.quantity_delta, movement.note]) {
                    const cell = document.createElement('td');
                    cell.textContent = String(value || '—');
                    row.append(cell);
                }
                row.children[3].classList.add('text-end', 'text-nowrap');
                row.children[0].classList.add('text-nowrap');
                productStockMovements.append(row);
            }
        }
    }

    function setProductStockMessage(element, message, visible) {
        if (!element) return;
        element.textContent = message || '';
        element.classList.toggle('d-none', !visible);
    }

    async function requestProductStockSheet(product, payload = null) {
        const endpoint = new URL(productStockModal.dataset.endpoint, window.location.href);
        endpoint.searchParams.set('cnk', String(product.cnk || ''));
        const response = await fetch(endpoint, {
            method: payload ? 'POST' : 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: payload
                ? { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': page.dataset.csrfToken || '' }
                : { Accept: 'application/json' },
            body: payload ? JSON.stringify({ ...payload, cnk: String(product.cnk || '') }) : undefined,
        });
        const data = await response.json();
        if (!response.ok) {
            const error = new Error(data.error || 'failed');
            error.code = data.error || 'failed';
            throw error;
        }
        return data;
    }

    function syncProductStockInfo(product, data) {
        for (const line of basket.values()) {
            if (String(line.cnk) !== String(product.cnk)) continue;
            line.company_stock = String(data.stock ?? '0');
            line.company_locations = (data.locations || []).map((location) => String(location.location_code || '')).filter(Boolean).join(', ');
        }
        renderBasket();
    }

    function openApbProductInfo(product) {
        if (!apbProductInfoModal || !apbProductInfoBody || !window.bootstrap) return;
        const cnk = String(product.cnk || '').trim();
        const label = apbProductInfoModal.dataset.titleLabel || '';
        apbProductInfoTitle.textContent = `${label} · ${cnk}`;
        apbProductInfoBody.replaceChildren();
        const loading = document.createElement('p');
        loading.className = 'text-secondary mb-0';
        loading.textContent = apbProductInfoModal.dataset.loadingLabel || '';
        apbProductInfoBody.append(loading);
        bootstrap.Modal.getOrCreateInstance(apbProductInfoModal).show();

        const endpoint = new URL(apbProductInfoModal.dataset.endpoint || '', window.location.href);
        endpoint.searchParams.set('cnk', cnk);
        fetch(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(async (response) => {
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || 'lookup_failed');
                return data;
            })
            .then((data) => renderApbProductInfo(data, product))
            .catch(() => {
                const error = document.createElement('div');
                error.className = 'alert alert-danger mb-0';
                error.textContent = apbProductInfoModal.dataset.errorLabel || '';
                apbProductInfoBody.replaceChildren(error);
            });
    }

    function renderApbProductInfo(data, lineProduct) {
        if (!apbProductInfoBody || !apbProductInfoModal) return;
        const labels = apbProductInfoModal.dataset;
        const product = data.product || {};
        const section = (title) => {
            const wrapper = document.createElement('section');
            wrapper.className = 'mb-4';
            const heading = document.createElement('h3');
            heading.className = 'fs-6 border-bottom pb-2';
            heading.textContent = title;
            wrapper.append(heading);
            return wrapper;
        };
        const appendFact = (parent, label, value) => {
            if (value === null || value === undefined || String(value).trim() === '') return;
            const row = document.createElement('div');
            row.className = 'd-flex flex-wrap gap-2 mb-1';
            const key = document.createElement('strong');
            key.textContent = `${label}:`;
            const text = document.createElement('span');
            text.textContent = String(value).trim();
            row.append(key, text);
            parent.append(row);
        };
        const appendTable = (parent, headers, rows) => {
            if (!rows.length) {
                const empty = document.createElement('p');
                empty.className = 'text-secondary mb-0';
                empty.textContent = '—';
                parent.append(empty);
                return;
            }
            const wrapper = document.createElement('div');
            wrapper.className = 'table-responsive';
            const table = document.createElement('table');
            table.className = 'table table-sm table-striped align-middle mb-0';
            const thead = document.createElement('thead');
            const headRow = document.createElement('tr');
            headers.forEach((header) => {
                const th = document.createElement('th');
                th.textContent = header;
                headRow.append(th);
            });
            thead.append(headRow);
            const tbody = document.createElement('tbody');
            rows.forEach((values) => {
                const row = document.createElement('tr');
                values.forEach((value) => {
                    const td = document.createElement('td');
                    td.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
                    row.append(td);
                });
                tbody.append(row);
            });
            table.append(thead, tbody);
            wrapper.append(table);
            parent.append(wrapper);
        };

        apbProductInfoBody.replaceChildren();
        const overview = section(labels.apbProductLabel || '');
        appendFact(overview, 'CNK', product.cnk);
        appendFact(overview, labels.statusLabel || '', product.apb_status);
        appendFact(overview, labels.sourceDateLabel || '', product.source_supplement_date);
        appendFact(overview, labels.currentPpLabel || 'PP', formatPublicPrice(lineProduct.public_price) || '—');
        apbProductInfoBody.append(overview);

        const namesSection = section(labels.namesLabel || '');
        appendTable(namesSection, [labels.synonymLabel || '', labels.nlLabel || '', labels.frLabel || ''], (data.names || []).map((row) => [row.synonym_no, row.name_nl, row.name_fr]));
        apbProductInfoBody.append(namesSection);

        const gtinSection = section(labels.gtinsLabel || '');
        appendFact(gtinSection, 'GTIN', (data.gtins || []).join(' · ') || '—');
        apbProductInfoBody.append(gtinSection);

        const pricesSection = section(labels.pricesLabel || '');
        appendTable(pricesSection, [labels.effectiveDateLabel, labels.publicPriceLabel, labels.reimbursementBasisLabel, labels.pharmacyPriceLabel, labels.vatLabel, labels.exFactoryPriceLabel, labels.riskBasisLabel], (data.prices || []).map((row) => [row.price_effective_date, row.public_price, row.reimbursement_basis, row.pharmacy_price, row.vat_percent, row.ex_factory_price, row.risk_reimbursement_basis]));
        apbProductInfoBody.append(pricesSection);

        const attestationRows = (data.tariffs?.attestations || []).map((row) => [row.attestation_class_code, row.source_supplement_date]);
        if (attestationRows.length) {
            const attestationSection = section(labels.attestationLabel || '');
            appendTable(attestationSection, [labels.attestationLabel || '', labels.sourceDateLabel || ''], attestationRows);
            apbProductInfoBody.append(attestationSection);
        }
    }

    async function openProductStockSheet(product) {
        if (!productStockModal || !productStockAdjustment || !productStockNote || !productStockSave
            || !window.bootstrap || productStockModal.dataset.manage !== 'true') return;
        productStockModal.dataset.activeCnk = String(product.cnk || '');
        const productName = (language === 'fr' ? product.name_fr : product.name_nl) || product.name_nl || product.name_fr || '';
        productStockModal.querySelector('#dispensingProductStockModalLabel').textContent =
            `${productStockModal.dataset.titleLabel || ''} · ${product.cnk}${productName ? ` · ${productName}` : ''}`;
        productStockAdjustment.value = '';
        productStockNote.value = '';
        if (productStockVvd) productStockVvd.value = '';
        productStockSave.disabled = false;
        setProductStockMessage(productStockError, '', false);
        setProductStockMessage(productStockFeedback, '', false);
        productStockMovements?.replaceChildren();
        bootstrap.Modal.getOrCreateInstance(productStockModal).show();
        try {
            const data = await requestProductStockSheet(product);
            renderProductStockSheet(data);
            syncProductStockInfo(product, data);
        } catch {
            setProductStockMessage(productStockError, productStockModal.dataset.failedMessage, true);
        }
    }

    async function saveProductStockCorrection(product) {
        if (!productStockModal || !productStockAdjustment || !productStockSave) return;
        const stockTarget = productStockAdjustment.value.trim();
        const targetNumber = Number(stockTarget);
        if (!/^-?\d{1,9}$/.test(stockTarget) || !Number.isInteger(targetNumber)) {
            productStockAdjustment.setCustomValidity(' ');
            productStockAdjustment.reportValidity();
            productStockAdjustment.setCustomValidity('');
            return;
        }
        setProductStockMessage(productStockError, '', false);
        setProductStockMessage(productStockFeedback, '', false);
        productStockSave.disabled = true;
        try {
            const selectedLocationId = productStockLocation?.value || '0';
            const data = await requestProductStockSheet(product, {
                action: 'correct',
                stock_target: stockTarget,
                location_id: selectedLocationId,
                note: productStockNote?.value || '',
            });
            renderProductStockSheet(data);
            if (productStockLocation) {
                productStockLocation.value = selectedLocationId;
                updateProductStockTargetForLocation();
            }
            syncProductStockInfo(product, data);
            setProductStockMessage(productStockFeedback, productStockModal.dataset.savedMessage, true);
        } catch {
            setProductStockMessage(productStockError, productStockModal.dataset.failedMessage, true);
        } finally {
            productStockSave.disabled = false;
        }
    }

    async function saveProductStockSettings(product) {
        if (!productStockSettingsSave) return;
        setProductStockMessage(productStockError, '', false);
        setProductStockMessage(productStockFeedback, '', false);
        productStockSettingsSave.disabled = true;
        try {
            const data = await requestProductStockSheet(product, {
                action: 'save_settings',
                minimum_stock: productStockMinimum?.value || '0',
                reorder_threshold: productStockReorder?.value || '0',
                order_quantity: productStockOrderQuantity?.value || '0',
                preferred_supplier: productStockPreferredSupplier?.value || '',
                preferred_wholesaler_company_id: productStockWholesaler?.value || '0',
            });
            renderProductStockSheet(data);
            syncProductStockInfo(product, data);
            setProductStockMessage(productStockFeedback, productStockModal.dataset.savedMessage, true);
        } catch {
            setProductStockMessage(productStockError, productStockModal.dataset.failedMessage, true);
        } finally {
            productStockSettingsSave.disabled = false;
        }
    }

    async function saveProductStockVvd(product) {
        if (!productStockVvdSave || !productStockVvd) return;
        setProductStockMessage(productStockError, '', false);
        setProductStockMessage(productStockFeedback, '', false);
        productStockVvdSave.disabled = true;
        try {
            const data = await requestProductStockSheet(product, {
                action: 'save_vvd',
                vvd: productStockVvd.value || '',
            });
            renderProductStockSheet(data);
            syncProductStockInfo(product, data);
            setProductStockMessage(productStockFeedback, productStockModal.dataset.savedMessage, true);
        } catch {
            setProductStockMessage(productStockError, productStockModal.dataset.failedMessage, true);
        } finally {
            productStockVvdSave.disabled = false;
        }
    }

    productStockForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        const product = Array.from(basket.values()).find((line) => String(line.cnk) === productStockModal?.dataset.activeCnk);
        if (product) void saveProductStockCorrection(product);
    });
    function updateProductStockTargetForLocation() {
        if (!productStockAdjustment || !productStockSheetData) return;
        const locationId = productStockLocation?.value || '0';
        const location = (productStockSheetData.locations || []).find((item) => String(item.id) === locationId);
        productStockAdjustment.value = String(location ? location.current_stock : (productStockSheetData.stock ?? '0'));
    }
    productStockLocation?.addEventListener('change', updateProductStockTargetForLocation);
    productStockSettingsForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        const product = Array.from(basket.values()).find((line) => String(line.cnk) === productStockModal?.dataset.activeCnk);
        if (product) void saveProductStockSettings(product);
    });
    productStockVvdSave?.addEventListener('click', () => {
        const product = Array.from(basket.values()).find((line) => String(line.cnk) === productStockModal?.dataset.activeCnk);
        if (product) void saveProductStockVvd(product);
    });
    productStockModal?.addEventListener('shown.bs.modal', () => productStockAdjustment?.focus());

    function openLineEdit(product) {
        if (!lineEditModalElement || !lineEditParty || !lineEditStatus || !lineEditQuantity || !window.bootstrap) return;
        editingLine = product;
        lineEditParty.replaceChildren();
        for (const party of dispensingParties) {
            const option = document.createElement('option');
            option.value = String(party.id);
            option.textContent = party.name;
            option.selected = Number(party.id) === Number(product.party_id);
            lineEditParty.append(option);
        }
        lineEditStatus.value = product.status;
        lineEditQuantity.value = String(product.quantity);
        if (lineCaregiverWrap && lineCaregiverInput && lineCaregiverCode) {
            lineCaregiverWrap.classList.toggle('d-none', !product.requires_caregiver);
            lineCaregiverInput.value = product.caregiver_name || '';
            lineCaregiverCode.value = product.caregiver_code || '';
            if (product.caregiver_code) lineCaregiverInput.dataset.selectedCode = product.caregiver_code;
            else delete lineCaregiverInput.dataset.selectedCode;
            if (product.caregiver_title) lineCaregiverInput.dataset.selectedTitle = product.caregiver_title;
            else delete lineCaregiverInput.dataset.selectedTitle;
            lineCaregiverResults?.replaceChildren();
            lineCaregiverResults?.classList.add('d-none');
        }
        const productName = (language === 'fr' ? product.name_fr : product.name_nl)
            || product.name_nl || product.name_fr || '';
        if (lineEditTitle) lineEditTitle.textContent = `${t.lineEdit || ''} · ${product.cnk} · ${productName}`;
        if (lineEditError) {
            lineEditError.textContent = '';
            lineEditError.classList.add('d-none');
        }
        bootstrap.Modal.getOrCreateInstance(lineEditModalElement).show();
    }

    function setPosologyError(message = '') {
        if (!posologyError) return;
        posologyError.textContent = message;
        posologyError.classList.toggle('d-none', message === '');
    }

    function renderPosologyChoices() {
        if (!posologyTemplates) return;
        const selectedValue = posologyTemplates.value;
        const searchTerm = String(posologySearch?.value || '').trim().toLocaleLowerCase();
        const matchesSearch = (text) => searchTerm === '' || String(text).toLocaleLowerCase().includes(searchTerm);
        posologyTemplates.replaceChildren();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = t.posologySavedAndRecent || '';
        posologyTemplates.append(placeholder);
        const favoriteGroup = document.createElement('optgroup');
        favoriteGroup.label = t.posologyFavorites || '';
        for (const favorite of posologyFavoriteRows) {
            if (!matchesSearch(favorite.text)) continue;
            const option = document.createElement('option');
            option.value = `favorite:${favorite.id}`;
            option.textContent = favorite.text;
            favoriteGroup.append(option);
        }
        if (posologyFavoriteRows.length) posologyTemplates.append(favoriteGroup);
        const recentGroup = document.createElement('optgroup');
        recentGroup.label = t.posologyRecent || '';
        for (const [index, recent] of posologyRecentRows.entries()) {
            if (posologyFavoriteRows.some((favorite) => favorite.text === recent)) continue;
            if (!matchesSearch(recent)) continue;
            const option = document.createElement('option');
            option.value = `recent:${index}`;
            option.textContent = recent;
            recentGroup.append(option);
        }
        if (recentGroup.childElementCount) posologyTemplates.append(recentGroup);
        if ([...posologyTemplates.options].some((option) => option.value === selectedValue)) {
            posologyTemplates.value = selectedValue;
        }
        if (posologyFavoriteDelete) {
            posologyFavoriteDelete.disabled = !posologyTemplates.value.startsWith('favorite:');
        }
        renderPosologySearchResults(searchTerm, matchesSearch);
    }

    function renderPosologySearchResults(searchTerm, matchesSearch) {
        if (!posologySearchResults) return;
        posologySearchResults.replaceChildren();
        if (searchTerm === '') {
            posologySearchResults.classList.add('d-none');
            posologySearch?.setAttribute('aria-expanded', 'false');
            return;
        }

        const matches = [];
        for (const favorite of posologyFavoriteRows) {
            if (matchesSearch(favorite.text)) matches.push({ value: `favorite:${favorite.id}`, text: favorite.text });
        }
        for (const [index, recent] of posologyRecentRows.entries()) {
            const isFavorite = posologyFavoriteRows.some((favorite) => favorite.text === recent);
            if (!isFavorite && matchesSearch(recent)) matches.push({ value: `recent:${index}`, text: recent });
        }
        if (matches.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item small text-secondary';
            empty.textContent = t.posologyNoMatches || '';
            posologySearchResults.append(empty);
            posologySearchResults.classList.remove('d-none');
            posologySearch?.setAttribute('aria-expanded', 'true');
            return;
        }

        for (const match of matches) {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'list-group-item list-group-item-action';
            option.textContent = match.text;
            option.addEventListener('click', () => {
                if (!posologyTemplates) return;
                posologyTemplates.value = match.value;
                posologyTemplates.dispatchEvent(new Event('change', { bubbles: true }));
                posologySearchResults.classList.add('d-none');
                posologySearch?.setAttribute('aria-expanded', 'false');
                posologyText?.focus();
            });
            posologySearchResults.append(option);
        }
        posologySearchResults.classList.remove('d-none');
        posologySearch?.setAttribute('aria-expanded', 'true');
    }

    function updatePosologyCnkButton() {
        if (!posologyCnkSave || !posologyText) return;
        const currentText = posologyText.value.trim();
        const mappedText = String(posologyCnkMapping?.text || '').trim();
        if (mappedText && currentText === mappedText) {
            posologyCnkSave.textContent = posologyCnkSave.dataset.linkedLabel || '';
            posologyCnkSave.disabled = true;
            return;
        }
        if (mappedText && posologyTextChanged) {
            posologyCnkSave.textContent = posologyCnkSave.dataset.updateLabel || '';
        } else {
            posologyCnkSave.textContent = posologyCnkSave.dataset.linkLabel || '';
        }
        posologyCnkSave.disabled = currentText === '';
    }

    function notePosologyTextChange() {
        if (!posologyText) return;
        posologyTextChanged = posologyText.value !== posologyTextBaseline;
        updatePosologyCnkButton();
    }

    async function loadPosologyChoices(allowCnkPrefill = false) {
        const languageCode = String(posologyLanguage?.value || page.dataset.lang || 'NL').toUpperCase();
        const options = await sessionRequest('posology_options', {
            language_code: languageCode,
            cnk: editingPosologyLine?.cnk || '',
        });
        posologyFavoriteRows = options.favorites || [];
        posologyRecentRows = options.recent || [];
        posologyCnkMapping = options.cnk_posology || null;
        if (allowCnkPrefill && !posologyTextChanged && !lineAlreadyHadPosology && posologyText) {
            posologyText.value = posologyCnkMapping?.text || '';
            posologyTextBaseline = posologyText.value;
        }
        notePosologyTextChange();
        renderPosologyChoices();
    }

    async function openPosology(product) {
        if (!posologyModalElement || !posologyText || !posologyLanguage || !window.bootstrap || product.pending) return;
        editingPosologyLine = product;
        posologyText.value = product.posology_text || '';
        lineAlreadyHadPosology = Boolean(product.posology_text);
        posologyTextBaseline = posologyText.value;
        posologyTextChanged = false;
        posologyCnkMapping = null;
        posologyLanguage.value = product.posology_language_code || String(page.dataset.lang || 'NL').toUpperCase();
        if (posologyTitle) {
            const productName = (language === 'fr' ? product.name_fr : product.name_nl)
                || product.name_nl || product.name_fr || '';
            posologyTitle.textContent = `${t.posology || ''} · ${product.cnk} · ${productName}`;
        }
        setPosologyError();
        if (posologyFeedback) posologyFeedback.textContent = '';
        if (posologyFavoriteDelete) posologyFavoriteDelete.disabled = true;
        updatePosologyCnkButton();
        bootstrap.Modal.getOrCreateInstance(posologyModalElement).show();
        try {
            await sessionReady;
            await loadPosologyChoices(true);
        } catch {
            setPosologyError(t.posologyError || '');
        }
    }

    posologyModalElement?.addEventListener('shown.bs.modal', () => posologyText?.focus());
    posologyTemplates?.addEventListener('change', () => {
        const value = posologyTemplates.value;
        if (value.startsWith('favorite:')) {
            const favorite = posologyFavoriteRows.find((row) => String(row.id) === value.slice(9));
            if (favorite && posologyText) posologyText.value = favorite.text;
        } else if (value.startsWith('recent:')) {
            const recent = posologyRecentRows[Number.parseInt(value.slice(7), 10)];
            if (recent && posologyText) posologyText.value = recent;
        }
        notePosologyTextChange();
        if (posologyFavoriteDelete) posologyFavoriteDelete.disabled = !value.startsWith('favorite:');
    });
    posologyText?.addEventListener('input', notePosologyTextChange);
    posologySearch?.addEventListener('input', renderPosologyChoices);
    posologyLanguage?.addEventListener('change', () => {
        void loadPosologyChoices(true).catch(() => setPosologyError(t.posologyError || ''));
    });
    posologyFavoriteSave?.addEventListener('click', async () => {
        const text = posologyText?.value.trim() || '';
        if (!text) {
            setPosologyError(t.posologyPlaceholder || '');
            posologyText?.focus();
            return;
        }
        posologyFavoriteSave.disabled = true;
        setPosologyError();
        try {
            const result = await sessionRequest('posology_template_save', {
                posology_text: text,
                language_code: posologyLanguage?.value || 'NL',
            });
            if (posologyFeedback) posologyFeedback.textContent = t.posologyFavoriteAdded || '';
            await loadPosologyChoices();
            if (result.favorite && posologyTemplates) {
                posologyTemplates.value = `favorite:${result.favorite.id}`;
                if (posologyFavoriteDelete) posologyFavoriteDelete.disabled = false;
            }
        } catch {
            setPosologyError(t.posologyError || '');
        } finally {
            posologyFavoriteSave.disabled = false;
        }
    });
    posologyFavoriteDelete?.addEventListener('click', async () => {
        const templateId = Number.parseInt((posologyTemplates?.value || '').slice(9), 10);
        if (!Number.isInteger(templateId) || templateId < 1) return;
        posologyFavoriteDelete.disabled = true;
        setPosologyError();
        try {
            await sessionRequest('posology_template_delete', { template_id: templateId });
            if (posologyFeedback) posologyFeedback.textContent = t.posologyFavoriteRemoved || '';
            await loadPosologyChoices();
        } catch {
            setPosologyError(t.posologyError || '');
            posologyFavoriteDelete.disabled = false;
        }
    });
    posologySave?.addEventListener('click', async () => {
        if (!editingPosologyLine) return;
        posologySave.disabled = true;
        setPosologyError();
        try {
            const result = await sessionRequest('line_posology_set', {
                line_id: editingPosologyLine.id,
                posology_text: posologyText?.value || '',
                language_code: posologyLanguage?.value || 'NL',
            });
            for (const [key, line] of basket) {
                if (!line.pending) basket.delete(key);
            }
            for (const line of result.lines || []) basket.set(String(line.id), line);
            renderBasket();
            editingPosologyLine = null;
            bootstrap.Modal.getOrCreateInstance(posologyModalElement).hide();
        } catch {
            setPosologyError(t.posologyError || '');
        } finally {
            posologySave.disabled = false;
        }
    });
    posologyCnkSave?.addEventListener('click', async () => {
        if (!editingPosologyLine || !posologyText || !posologyLanguage || !posologyCnkSave) return;
        const text = posologyText.value.trim();
        if (!text) return;
        posologyCnkSave.disabled = true;
        setPosologyError();
        try {
            const result = await sessionRequest('posology_cnk_save', {
                cnk: editingPosologyLine.cnk,
                posology_text: text,
                language_code: posologyLanguage.value || 'NL',
            });
            posologyCnkMapping = result.cnk_posology || { text, language_code: posologyLanguage.value };
            posologyTextBaseline = posologyText.value;
            posologyTextChanged = false;
            if (posologyFeedback) posologyFeedback.textContent = posologyCnkSave.dataset.linkedLabel || '';
            updatePosologyCnkButton();
        } catch {
            setPosologyError(t.posologyError || '');
            posologyCnkSave.disabled = false;
        }
    });

    lineEditStatus?.addEventListener('change', () => {
        const isPrescription = lineEditStatus.selectedOptions[0]?.dataset.requiresCaregiver === 'true';
        lineCaregiverWrap?.classList.toggle('d-none', !isPrescription);
        if (!isPrescription) {
            if (lineCaregiverInput) {
                lineCaregiverInput.value = '';
                delete lineCaregiverInput.dataset.selectedCode;
                delete lineCaregiverInput.dataset.selectedTitle;
            }
            if (lineCaregiverCode) lineCaregiverCode.value = '';
        }
    });

    lineEditForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!editingLine || !lineEditQuantity || !lineEditStatus || !lineEditParty || !lineEditSave) return;
        const quantity = Number.parseInt(lineEditQuantity.value, 10);
        if (!Number.isInteger(quantity) || quantity < 1 || quantity > 999) {
            lineEditQuantity.focus();
            return;
        }
        lineEditSave.disabled = true;
        try {
            await sessionReady;
            const result = await sessionRequest('line_update', {
                line_id: editingLine.id,
                quantity,
                status_key: lineEditStatus.value,
                party_id: Number(lineEditParty.value),
                caregiver_code: lineCaregiverCode?.value || '',
            });
            if (!result.updated) throw new Error(t.lineEditError || '');
            for (const [key, line] of basket) {
                if (!line.pending) basket.delete(key);
            }
            for (const line of result.lines || []) basket.set(String(line.id), line);
            if (lineEditStatus.selectedOptions[0]?.dataset.requiresCaregiver === 'true' && lineCaregiverCode?.value) {
                setPartyCaregiver(Number(lineEditParty.value), {
                    caregiver_code: lineCaregiverCode.value,
                    name: lineCaregiverInput?.value || '',
                    title: lineCaregiverInput?.dataset.selectedTitle || editingLine.caregiver_title || '',
                });
            }
            if (Number(lineEditParty.value) === activePartyId) {
                await persistDispenseStatus(lineEditStatus.value, false);
            } else {
                renderActivePartyLabel();
            }
            renderBasket();
            editingLine = null;
            bootstrap.Modal.getOrCreateInstance(lineEditModalElement).hide();
        } catch (error) {
            if (lineEditError) {
                lineEditError.textContent = t.lineEditError || error.message || '';
                lineEditError.classList.remove('d-none');
            }
        } finally {
            lineEditSave.disabled = false;
        }
    });

    async function addScannedProduct(product, quantity = 1, scanData = null) {
        if (scanData?.expiry_date && scanData.expiry_date < new Date().toISOString().slice(0, 10)) {
            const expiredModal = document.querySelector('[data-expired-scan-modal]');
            if (expiredModal && window.bootstrap?.Modal) {
                const message = expiredModal.querySelector('[data-expired-scan-message]');
                const name = String(product.prescription_name_nl || product.name_nl || product.official_name || product.cnk || '');
                message.textContent = (expiredModal.dataset.messageTemplate || '')
                    .replace('{product}', name).replace('{date}', scanData.expiry_date);
                const continueButton = expiredModal.querySelector('[data-expired-scan-continue]');
                const modalInstance = bootstrap.Modal.getOrCreateInstance(expiredModal);
                const proceed = await new Promise((resolve) => {
                    let settled = false;
                    const finish = (value) => {
                        if (settled) return;
                        settled = true;
                        expiredModal.removeEventListener('hidden.bs.modal', onHidden);
                        resolve(value);
                    };
                    const onHidden = () => finish(false);
                    const onContinue = () => {
                        continueButton.removeEventListener('click', onContinue);
                        modalInstance.hide();
                        finish(true);
                    };
                    continueButton.addEventListener('click', onContinue, { once: true });
                    expiredModal.addEventListener('hidden.bs.modal', onHidden, { once: true });
                    modalInstance.show();
                });
                if (!proceed) return;
            }
        }
        await addProduct(product, quantity, scanData);
    }

    async function confirmDuplicateScan(data) {
        const duplicateModal = document.querySelector('[data-duplicate-scan-modal]');
        if (!duplicateModal || !window.bootstrap?.Modal) return;
        const message = duplicateModal.querySelector('[data-duplicate-scan-message]');
        const productName = String(data.product_name || '');
        if (message) message.textContent = (duplicateModal.dataset.scanTemplate || '').replace('{product}', productName);
        const modalInstance = bootstrap.Modal.getOrCreateInstance(duplicateModal);
        modalInstance.show();
    }

    async function showPriorProductHistory(productName, rows) {
        const historyModal = document.querySelector('[data-prior-product-history-modal]');
        if (!historyModal || !window.bootstrap?.Modal || !Array.isArray(rows) || rows.length === 0) return;
        const productLabel = historyModal.querySelector('[data-prior-product-history-product]');
        const content = historyModal.querySelector('[data-prior-product-history-content]');
        if (!productLabel || !content) return;
        productLabel.textContent = productName;
        const table = document.createElement('table');
        table.className = 'table table-sm table-striped align-middle mb-0';
        const headers = [historyModal.dataset.dateLabel || '', historyModal.dataset.prescriptionLabel || '', historyModal.dataset.prescriberLabel || ''];
        const header = table.createTHead().insertRow();
        headers.forEach((label) => {
            const cell = document.createElement('th');
            cell.scope = 'col';
            cell.textContent = label;
            header.append(cell);
        });
        const body = table.createTBody();
        rows.forEach((row) => {
            const line = body.insertRow();
            const dateCell = line.insertCell();
            dateCell.textContent = String(row.completed_at_display || row.completed_at || '');
            const prescriptionCell = line.insertCell();
            prescriptionCell.textContent = row.prescription_number === null || row.prescription_number === undefined
                ? '—' : `#${row.prescription_number}`;
            const prescriberCell = line.insertCell();
            prescriberCell.textContent = String(row.prescriber_name || historyModal.dataset.noPrescriberLabel || '');
        });
        content.replaceChildren(table);
        bootstrap.Modal.getOrCreateInstance(historyModal).show();
    }

    async function addProduct(product, quantity = 1, scanData = null) {
        await sessionReady;
        if (!activePartyId) {
            showSessionError();
            return;
        }
        const lineQuantity = Math.min(999, Math.max(1, Number.parseInt(quantity, 10) || 1));
        const status = dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'prescription';
        const pendingId = `pending-${Date.now()}-${Math.random().toString(36).slice(2)}`;
        const pendingLine = {
            id: pendingId,
            party_id: activePartyId,
            status,
            requires_caregiver: dispenseStatusSelect?.selectedOptions[0]?.dataset.requiresCaregiver === 'true',
            statusShortCode: dispenseStatusSelect?.selectedOptions[0]?.dataset.shortCode || status,
            cnk: String(product.cnk || ''),
            amp_code: String(product.amp_code || ''),
            ampp_code: String(product.ampp_code || ''),
            name_nl: String(product.prescription_name_nl || product.name_nl || product.official_name || ''),
            name_fr: String(product.prescription_name_fr || product.name_fr || product.official_name || ''),
            package_nl: String(product.pack_display_nl || ''),
            package_fr: String(product.pack_display_fr || ''),
            company_stock: String(product.company_stock ?? ''),
            company_locations: String(product.company_locations ?? ''),
            public_price: String(product.public_price ?? ''),
            tariff_quote: product.tariff_quote && typeof product.tariff_quote === 'object' ? product.tariff_quote : null,
            code_wett: String(product.code_wett ?? ''),
            is_uh: product.apb_status
                ? ['S', 'I', 'O'].includes(String(product.apb_status).toUpperCase())
                : [product.amp_status, product.ampp_status]
                    .some((productStatus) => String(productStatus || '').toUpperCase() === 'REVOKED'),
            quantity: lineQuantity,
            caregiver_code: caregiverByParty.get(String(activePartyId))?.caregiver_code || '',
            caregiver_name: caregiverByParty.get(String(activePartyId))?.name || '',
            posology_text: '',
            posology_language_code: String(page.dataset.lang || 'NL').toUpperCase(),
            scan_expiry_dates: scanData?.expiry_date || '',
            pending: true,
        };
        basket.set(pendingId, pendingLine);
        renderBasket();
        input.value = '';
        input.focus();
        hideSuggestions();
        try {
            const data = await sessionRequest('line_add', {
                party_id: activePartyId,
                status_key: status,
                caregiver_code: pendingLine.caregiver_code,
                cnk: product.cnk,
                amp_code: product.amp_code,
                ampp_code: product.ampp_code,
                quantity: lineQuantity,
                gs1_scan: scanData ? {
                    gtin: scanData.gtin,
                    lot_number: scanData.lot_number,
                    expiry_date: scanData.expiry_date,
                    serial_number: scanData.serial_number,
                    raw_scan: scanData.raw_scan,
                } : null,
            });
            basket.delete(pendingId);
            const savedLineId = String(data.line.id);
            data.line.is_uh = pendingLine.is_uh;
            data.line.tariff_quote = pendingLine.tariff_quote;
            if (pendingLine.scan_expiry_dates && !data.line.scan_expiry_dates) data.line.scan_expiry_dates = pendingLine.scan_expiry_dates;
            const previousSavedLine = basket.get(savedLineId);
            if (previousSavedLine && Number(previousSavedLine.quantity) > Number(data.line.quantity)) {
                data.line.quantity = previousSavedLine.quantity;
            }
            basket.set(savedLineId, data.line);
            if (scanData && input.value.trim() === scanData.gtin) {
                input.value = '';
                hideSuggestions();
            }
            renderBasket();
            await showPriorProductHistory(
                String((language === 'fr' ? product.prescription_name_fr : product.prescription_name_nl)
                    || product.prescription_name_nl || product.prescription_name_fr || product.official_name || product.cnk || ''),
                data.prior_product_history
            );
        } catch (error) {
            basket.delete(pendingId);
            renderBasket();
            if (error?.data?.error === 'duplicate_scan') {
                await confirmDuplicateScan(error.data);
                return;
            }
            const reason = String(error?.data?.error || '').trim();
            const status = Number(error?.status);
            const diagnostic = reason || (Number.isInteger(status) && status > 0 ? `HTTP ${status}` : 'Network error');
            showSessionError(`${page.dataset.textSessionError || ''} (${diagnostic})`);
        }
    }

    function formatCompanyStock(product) {
        const value = product?.company_stock;
        if (value === '' || value === undefined || value === null) return '—';
        const number = Number(value);
        return Number.isFinite(number) ? String(number) : '—';
    }

    function formatPublicPrice(value) {
        if (value === '' || value === undefined || value === null) return '';
        const number = Number(value);
        return Number.isFinite(number) ? `${number.toFixed(2)}€` : '';
    }

    function diagnosticLabel(name) {
        return tariffDiagnosticModal?.dataset[`label${name}`] || name;
    }

    function diagnosticRow(label, value) {
        if (value === undefined || value === null || String(value).trim() === '') return null;
        const row = document.createElement('div');
        row.className = 'dispense-tariff-diagnostic-row';
        const term = document.createElement('strong');
        term.textContent = label;
        const detail = document.createElement('span');
        detail.textContent = String(value);
        row.append(term, detail);
        return row;
    }

    function renderTariffDiagnostic(product, quote) {
        if (!tariffDiagnosticBody) return;
        tariffDiagnosticBody.replaceChildren();
        const heading = document.createElement('p');
        heading.className = 'fw-semibold mb-3';
        heading.textContent = `${product.official_name || product.name_nl || product.cnk || ''} · ${product.cnk || ''}`;
        tariffDiagnosticBody.append(heading);

        if (!quote || quote.status !== 'calculated') {
            const reason = document.createElement('div');
            reason.className = 'alert alert-warning mb-0';
            reason.textContent = quote?.label || tariffDiagnosticModal?.dataset.errorLabel || '';
            tariffDiagnosticBody.append(reason);
            return;
        }

        const details = quote.details && typeof quote.details === 'object' ? quote.details : {};
        const quantity = Math.max(1, Number.parseInt(product.quantity, 10) || 1);
        const rows = [];
        if (details.insurance_code) rows.push(diagnosticRow(diagnosticLabel('PatientCategory'), details.insurance_code));
        if (Array.isArray(details.product_categories) && details.product_categories.length) {
            rows.push(diagnosticRow(diagnosticLabel('ProductCategory'), details.product_categories.join(', ')));
        }
        if (details.contribution_field) rows.push(diagnosticRow(diagnosticLabel('ApbField'), details.contribution_field));
        const rules = Array.isArray(details.rules) ? details.rules : [];
        if (rules.length) {
            const rates = rules.map((rule) => {
                const rawRate = String(rule.raw_rate || '').trim();
                const rate = /^[0-9]{5}$/.test(rawRate) ? `${(Number(rawRate) / 100).toFixed(2)}€` : rawRate;
                return [rule.product_category, rate].filter(Boolean).join(' · ');
            }).filter(Boolean);
            rows.push(diagnosticRow(diagnosticLabel('ApbRate'), rates.join(' / ')));
            const effectiveDates = [...new Set(rules.map((rule) => rule.effective_date).filter(Boolean))];
            const supplementDates = [...new Set(rules.map((rule) => rule.source_supplement_date).filter(Boolean))];
            if (effectiveDates.length) rows.push(diagnosticRow(diagnosticLabel('EffectiveDate'), effectiveDates.join(', ')));
            if (supplementDates.length) rows.push(diagnosticRow(diagnosticLabel('SupplementDate'), supplementDates.join(', ')));
        }
        rows.push(diagnosticRow(diagnosticLabel('Minimum'), details.minimum_applied
            ? (tariffDiagnosticModal.dataset.labelYes || '')
            : (tariffDiagnosticModal.dataset.labelNo || '')));
        rows.push(diagnosticRow(diagnosticLabel('PublicPrice'), formatPublicPrice((Number(details.public_price_cents ?? 0) / 100).toFixed(2))));
        if (details.reimbursement_basis_cents !== null && details.reimbursement_basis_cents !== undefined) {
            rows.push(diagnosticRow(diagnosticLabel('ReimbursementBasis'), formatPublicPrice((Number(details.reimbursement_basis_cents) / 100).toFixed(2))));
        }
        const unitRg = Number(quote.amount_cents || 0);
        const unitDue = Number(quote.amount_due_cents || 0);
        const lineRg = unitRg * quantity;
        const lineDue = unitDue * quantity;
        const publicPrice = Number(details.public_price_cents ?? 0);
        const basis = Number(details.reimbursement_basis_cents ?? 0);
        const formula = quote.source === 'public_price'
            ? t.tariffDiagnosticFormulaFull
            : t.tariffDiagnosticFormulaReimbursed;
        const calculation = formula
            .replace('{rg}', formatPublicPrice((unitRg / 100).toFixed(2)))
            .replace('{pp}', formatPublicPrice((publicPrice / 100).toFixed(2)))
            .replace('{basis}', formatPublicPrice((basis / 100).toFixed(2)))
            .replace('{unit_due}', formatPublicPrice((unitDue / 100).toFixed(2)))
            .replace('{quantity}', String(quantity))
            .replace('{line_due}', formatPublicPrice((lineDue / 100).toFixed(2)));
        rows.push(diagnosticRow(diagnosticLabel('Formula'), calculation));
        rows.push(diagnosticRow(diagnosticLabel('LineRg'), formatPublicPrice((lineRg / 100).toFixed(2))));
        rows.push(diagnosticRow(diagnosticLabel('LineDue'), formatPublicPrice((lineDue / 100).toFixed(2))));

        const list = document.createElement('div');
        list.className = 'dispense-tariff-diagnostic-list';
        rows.filter(Boolean).forEach((row) => list.append(row));
        tariffDiagnosticBody.append(list);
    }

    async function openTariffDiagnostic(product) {
        if (!tariffDiagnosticModal || !tariffDiagnosticBody || !window.bootstrap?.Modal) return;
        bootstrap.Modal.getOrCreateInstance(tariffDiagnosticModal).show();
        if (product.tariff_quote && typeof product.tariff_quote === 'object') {
            renderTariffDiagnostic(product, product.tariff_quote);
            return;
        }
        tariffDiagnosticBody.textContent = tariffDiagnosticModal.dataset.loadingLabel || '';
        try {
            const status = String(product.status_key || dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'free_sale');
            const url = new URL(page.dataset.productEndpoint, window.location.href);
            url.searchParams.set('product_suggest', '1');
            url.searchParams.set('q', String(product.cnk || ''));
            url.searchParams.set('dispense_status', status);
            if (status !== 'free_sale') {
                const patientCode = String(page.dataset.patientCode || '').trim();
                if (patientCode) url.searchParams.set('patient', patientCode);
            }
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) throw new Error('Tariff request failed');
            const data = await response.json();
            const match = (Array.isArray(data.results) ? data.results : []).find((row) => String(row.cnk) === String(product.cnk));
            if (!match) throw new Error('Product was not returned');
            product.tariff_quote = match.tariff_quote || null;
            renderTariffDiagnostic(product, product.tariff_quote);
        } catch {
            tariffDiagnosticBody.textContent = tariffDiagnosticModal.dataset.errorLabel || '';
        }
    }

    function hasNonzeroCompanyStock(product) {
        const number = Number(product?.company_stock);
        return Number.isFinite(number) && number !== 0;
    }

    function exactIdentifierProduct(data, query) {
        const results = data.results || [];
        if (results.length !== 1 || Number(data.total_count ?? results.length) !== 1) return null;

        const product = results[0];
        const matchType = String(product.match_type || '').toLowerCase();
        const identifier = matchType === 'cnk'
            ? String(product.cnk || '')
            : (matchType === 'gtin' ? String(product.gtin || '') : '');
        if (!identifier) return null;

        const normalize = (value) => String(value).replace(/[\s.-]/g, '');
        const normalizedQuery = normalize(query);
        const normalizedIdentifier = normalize(identifier);
        const validLength = matchType === 'cnk'
            ? /^[0-9]{6,7}$/.test(normalizedQuery)
            : /^[0-9]{8,14}$/.test(normalizedQuery);
        return validLength && normalizedQuery === normalizedIdentifier ? product : null;
    }

    function applyDispenseStatus() {
        if (!dispenseStatusSelect) return;
        const status = dispenseStatusSelect.value || 'prescription';
        const freeDispensing = status === 'free_sale';
        const patientDeceased = page.dataset.patientDeceased === 'true';
        invalidateProductSearchRequest();
        hideSuggestions();
        page.dataset.dispenseStatus = status;
        page.dataset.dispenseMode = freeDispensing ? 'walk_in' : 'patient';
        dispenseStatusSelect.disabled = patientDeceased;
        if (patientStatusInput) patientStatusInput.value = status;
        renderActivePartyLabel();
        if (input) input.disabled = patientDeceased || (!freeDispensing && !page.dataset.patientCode);
        if (patientRequiredMessage) patientRequiredMessage.classList.toggle('d-none', patientDeceased || freeDispensing || Boolean(page.dataset.patientCode));
    }

    dispenseStatusSelect?.addEventListener('change', (event) => {
        const requestedStatus = dispenseStatusSelect.value;
        const skipCaregiverPrompt = event.detail?.skipCaregiverPrompt === true;
        void sessionReady.then(() => {
            const requiresCaregiver = dispenseStatusSelect.selectedOptions[0]?.dataset.requiresCaregiver === 'true';
            const activeParty = dispensingParties.find((party) => Number(party.id) === activePartyId);
            const hasKnownCaregiver = activeParty?.type === 'customer'
                ? caregiverByParty.has(String(activePartyId))
                : Boolean(pendingSessionCaregiver?.caregiver_code);
            if (requiresCaregiver && !hasKnownCaregiver && !skipCaregiverPrompt) {
                pendingPrescriptionStatusKey = requestedStatus;
                dispenseStatusSelect.value = lastPersistedDispenseStatus;
                applyDispenseStatus();
                renderPartySelector();
                renderBasket();
                openNewPrescriptionModal(true);
                return;
            }
            return persistDispenseStatus(requestedStatus);
        }).catch(showSessionError);
    });
    applyDispenseStatus();

    async function beginReceiptPreview() {
        if (!closeDispensingButton || closeDispensingButton.disabled) return;
        closeDispensingButton.disabled = true;
        try {
            await sessionReady;
            const result = await sessionRequest('receipt_preview');
            if (receiptDirectPrintButton) receiptDirectPrintButton.dataset.pdfBase64 = String(result.pdf_base64 || '');
            if (receiptError) {
                receiptError.classList.add('d-none');
                receiptError.textContent = '';
            }
            const binary = atob(String(result.pdf_base64 || ''));
            const bytes = new Uint8Array(binary.length);
            for (let index = 0; index < binary.length; index += 1) bytes[index] = binary.charCodeAt(index);
            const blob = new Blob([bytes], { type: 'application/pdf' });
            if (receiptObjectUrl) URL.revokeObjectURL(receiptObjectUrl);
            receiptObjectUrl = URL.createObjectURL(blob);
            if (receiptFrame) receiptFrame.src = receiptObjectUrl;
            if (receiptConfirmButton) receiptConfirmButton.disabled = false;
            if (receiptModalElement && window.bootstrap) bootstrap.Modal.getOrCreateInstance(receiptModalElement).show();
        } catch (error) {
            if (error?.data?.error === 'missing_caregiver' && Array.isArray(error.data.lines)) {
                showMissingCaregiverModal(error.data.lines);
            } else {
                showSessionError();
            }
        } finally {
            renderBasket();
        }
    }

    async function confirmReceipt() {
        if (!receiptConfirmButton) return;
        receiptConfirmButton.disabled = true;
        try {
            await sessionRequest('complete', {
                receipt_pdf_base64: receiptDirectPrintButton?.dataset.pdfBase64 || '',
            });
            try {
                sessionStorage.removeItem(sessionStorageKey);
                sessionStorage.removeItem(`${sessionStorageKey}-party`);
                sessionStorage.removeItem(`${sessionStorageKey}-page-customer`);
                sessionStorage.removeItem(withdrawnFilterStorageKey());
                sessionStorage.removeItem(prescriptionCaregiversStorageKey());
            } catch {}
            if (receiptModalElement && window.bootstrap) bootstrap.Modal.getOrCreateInstance(receiptModalElement).hide();
            const destination = new URL(window.location.href);
            ['patient', 'q', 'regex', 'include_deceased', 'dispense_status', 'mode',
                'new_patient', 'edit', 'contacts', 'contact_status', 'saved']
                .forEach((key) => destination.searchParams.delete(key));
            destination.hash = '';
            window.location.replace(destination.href);
        } catch (error) {
            if (error?.data?.error === 'missing_caregiver' && Array.isArray(error.data.lines)) {
                if (receiptModalElement && window.bootstrap) bootstrap.Modal.getOrCreateInstance(receiptModalElement).hide();
                showMissingCaregiverModal(error.data.lines);
                receiptConfirmButton.disabled = false;
                return;
            }
            const reason = String(error?.data?.error || '').trim();
            const status = Number(error?.status);
            const diagnostic = reason || (Number.isInteger(status) && status > 0 ? `HTTP ${status}` : '');
            const message = `${page.dataset.textSessionError || ''}${diagnostic ? ` (${diagnostic})` : ''}`;
            if (receiptError) {
                receiptError.textContent = message;
                receiptError.classList.remove('d-none');
            }
            receiptConfirmButton.disabled = false;
            showSessionError(message);
        }
    }

    async function discardDispensing() {
        if (!discardConfirmButton || discardConfirmButton.disabled) return;
        discardConfirmButton.disabled = true;
        if (discardError) discardError.classList.add('d-none');
        try {
            await sessionReady;
            await sessionRequest('discard');
            try {
                sessionStorage.removeItem(sessionStorageKey);
                sessionStorage.removeItem(`${sessionStorageKey}-party`);
                sessionStorage.removeItem(`${sessionStorageKey}-page-customer`);
                sessionStorage.removeItem(withdrawnFilterStorageKey());
                sessionStorage.removeItem(prescriptionCaregiversStorageKey());
            } catch {}
            const destination = new URL(window.location.href);
            ['patient', 'q', 'regex', 'include_deceased', 'dispense_status', 'mode',
                'new_patient', 'edit', 'contacts', 'contact_status', 'saved']
                .forEach((key) => destination.searchParams.delete(key));
            destination.hash = '';
            window.location.replace(destination.href);
        } catch {
            if (discardError) {
                discardError.textContent = page.dataset.textSessionError || '';
                discardError.classList.remove('d-none');
            }
            discardConfirmButton.disabled = false;
        }
    }

    function requestDiscardDispensing() {
        if (discardModalElement && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(discardModalElement).show();
        }
    }

    discardConfirmButton?.addEventListener('click', () => { void discardDispensing(); });
    discardModalElement?.addEventListener('shown.bs.modal', () => discardConfirmButton?.focus());

    closeDispensingButton?.addEventListener('click', () => { void beginReceiptPreview(); });
    receiptConfirmButton?.addEventListener('click', () => { void confirmReceipt(); });
    receiptModalElement?.addEventListener('hidden.bs.modal', () => {
        if (receiptFrame) receiptFrame.removeAttribute('src');
        if (receiptObjectUrl) {
            URL.revokeObjectURL(receiptObjectUrl);
            receiptObjectUrl = '';
        }
    });

    function showResults(data, quantity = 1, scanData = null) {
        suggestions.replaceChildren();
        activeSuggestionIndex = -1;
        for (const [index, product] of (data.results || []).entries()) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'list-group-item list-group-item-action product-suggestion';
            button.id = `dispense-product-option-${index}`;
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', 'false');
            button.tabIndex = -1;
            const title = document.createElement('strong');
            title.className = 'product-suggestion-title';
            const productName = (language === 'fr' ? product.prescription_name_fr : product.prescription_name_nl)
                || product.prescription_name_nl || product.prescription_name_fr || product.official_name || '';
            const cnk = document.createElement('span');
            cnk.className = 'product-suggestion-cnk';
            cnk.textContent = product.cnk;
            const isWithdrawn = product.apb_status
                ? ['S', 'I', 'O'].includes(String(product.apb_status).toUpperCase())
                : [product.amp_status, product.ampp_status]
                    .some((status) => String(status || '').toUpperCase() === 'REVOKED');
            if (withdrawnToggle?.checked && isWithdrawn) title.classList.add('text-danger');
            title.append(cnk, document.createTextNode(' — '), document.createTextNode(productName));
            title.title = title.textContent;
            const price = document.createElement('span');
            price.className = 'product-suggestion-price price-amount';
            price.textContent = formatPublicPrice(product.public_price);
            const stock = document.createElement('span');
            stock.className = 'product-suggestion-stock';
            stock.textContent = `${t.stock} ${formatCompanyStock(product)}`;
            const locations = document.createElement('span');
            locations.className = 'product-suggestion-location';
            locations.textContent = `${t.locations} ${product.company_locations || '—'}`;
            if (hasNonzeroCompanyStock(product)) {
                stock.classList.add('is-nonzero');
                locations.classList.add('is-nonzero');
            }
            const add = document.createElement('span');
            add.className = 'btn btn-sm btn-outline-success product-suggestion-add';
            add.textContent = t.add;
            button.append(title, price, stock, locations, add);
            button.addEventListener('click', () => { void addScannedProduct(product, quantity, scanData); });
            suggestions.append(button);
        }
        if (!(data.results || []).length) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item text-secondary small';
            empty.textContent = t.noResults;
            suggestions.append(empty);
        }
        suggestions.classList.remove('d-none');
        input.setAttribute('aria-expanded', 'true');
    }

    function showProductSearchProgress() {
        suggestions.replaceChildren();
        const status = document.createElement('div');
        status.className = 'list-group-item d-flex align-items-center gap-2 text-secondary small';
        status.setAttribute('role', 'status');
        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm';
        spinner.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = page.dataset.textProductSearching || '';
        status.append(spinner, label);
        suggestions.append(status);
        suggestions.classList.remove('d-none');
        input.setAttribute('aria-expanded', 'true');
    }

    let gs1ScanTimer = null;
    let activeGs1Scan = null;
    let lastGs1ScanHandledAt = 0;
    let numericIdentifierTerminatedQuery = '';

    function parseGs1DataMatrix(rawValue) {
        let value = String(rawValue || '').trim().replace(/\r|\n/g, '');
        value = value.replace(/^\]d2/, '');
        if (value.startsWith('(')) {
            const fields = {};
            const matches = [...value.matchAll(/\((\d{2})\)([^()]*)/g)];
            for (const match of matches) fields[match[1]] = match[2];
            if (!/^\d{14}$/.test(fields['01'] || '')) return null;
            value = `01${fields['01']}${Object.entries(fields).filter(([ai]) => ai !== '01').map(([ai, field]) => `${ai}${field}`).join('\x1d')}`;
        }
        if (!value.startsWith('01') || value.length < 16) return null;
        const gtin = value.slice(2, 16);
        if (!/^\d{14}$/.test(gtin)) return null;
        let rest = value.slice(16);
        let lot = '';
        let expiryDate = '';
        let serial = '';
        const parseExpiryDate = (dateDigits) => {
            if (!/^\d{6}$/.test(dateDigits)) return null;
            const shortYear = Number(dateDigits.slice(0, 2));
            const year = shortYear < 50 ? 2000 + shortYear : 1900 + shortYear;
            const month = Number(dateDigits.slice(2, 4));
            let day = Number(dateDigits.slice(4, 6));
            if (month < 1 || month > 12 || day > 31) return null;
            if (day === 0) day = new Date(Date.UTC(year, month, 0)).getUTCDate();
            const date = new Date(Date.UTC(year, month - 1, day));
            if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) return null;
            return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        };
        while (rest) {
            if (rest.startsWith('\x1d')) {
                rest = rest.slice(1);
                continue;
            }
            if (rest.startsWith('10')) {
                const field = rest.slice(2);
                const separatorIndex = field.indexOf('\x1d');
                if (separatorIndex >= 0) {
                    lot = field.slice(0, separatorIndex);
                    rest = field.slice(separatorIndex + 1);
                    continue;
                }
                const expiryMatch = /17(\d{6})(?=21|$)/.exec(field);
                if (expiryMatch) {
                    lot = field.slice(0, expiryMatch.index);
                    rest = field.slice(expiryMatch.index);
                    continue;
                }
                const serialMatch = /21(?=.{1,20}$)/.exec(field);
                if (serialMatch) {
                    lot = field.slice(0, serialMatch.index);
                    rest = field.slice(serialMatch.index);
                    continue;
                }
                lot = field;
                rest = '';
                continue;
            }
            if (rest.startsWith('17') && /^17\d{6}/.test(rest)) {
                expiryDate = parseExpiryDate(rest.slice(2, 8)) || '';
                if (!expiryDate) return null;
                rest = rest.slice(8);
                continue;
            }
            if (rest.startsWith('21')) {
                const serialField = rest.slice(2);
                const separatorIndex = serialField.indexOf('\x1d');
                if (separatorIndex >= 0) {
                    serial = serialField.slice(0, separatorIndex);
                    rest = serialField.slice(separatorIndex + 1);
                    continue;
                }
                const expiryAfterSerial = /17(\d{6})(?=10|$)/.exec(serialField);
                if (expiryAfterSerial) {
                    const candidateExpiry = parseExpiryDate(expiryAfterSerial[1]);
                    const candidateSerial = serialField.slice(0, expiryAfterSerial.index);
                    if (candidateExpiry && candidateSerial !== '') {
                        serial = candidateSerial;
                        expiryDate = candidateExpiry;
                        const afterExpiry = serialField.slice(expiryAfterSerial.index + 8);
                        if (afterExpiry.startsWith('10')) lot = afterExpiry.slice(2);
                        if (lot.length > 20) return null;
                        rest = '';
                        continue;
                    }
                }
                serial = serialField;
                rest = '';
                continue;
            }
            return null;
        }
        return { gtin, lot_number: lot, expiry_date: expiryDate, serial_number: serial, raw_scan: String(rawValue || '').trim().slice(0, 250) };
    }

    input.addEventListener('input', (event) => {
        invalidateProductSearchRequest();
        const typedQuery = input.value.trim();
        const scanCandidate = typedQuery.replace(/\r|\n/g, '').replace(/^\]d2/, '');
        const numericBarcode = /^\d{6,14}$/.test(scanCandidate);
        const numericBarcodeTerminated = numericIdentifierTerminatedQuery === scanCandidate;
        const isGs1DerivedGtin = activeGs1Scan?.gtin === scanCandidate;
        if (numericBarcode && !numericBarcodeTerminated && event.inputType !== 'insertFromPaste' && !isGs1DerivedGtin) {
            hideSuggestions();
            return;
        }
        if (numericBarcodeTerminated) numericIdentifierTerminatedQuery = '';
        if ((/^01/.test(scanCandidate) && scanCandidate.length >= 16) || /^\(01\)/.test(scanCandidate)) {
            if (gs1ScanTimer) window.clearTimeout(gs1ScanTimer);
            hideSuggestions();
            const scanData = parseGs1DataMatrix(typedQuery);
            if (scanData) {
                gs1ScanTimer = window.setTimeout(() => {
                    lastGs1ScanHandledAt = Date.now();
                    activeGs1Scan = scanData;
                    input.value = scanData.gtin;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }, 180);
            }
            return;
        }
        const { query, quantity } = parseProductSearchQuantity(typedQuery);
        if (query.length < Number(page.dataset.minChars || 3)) {
            hideSuggestions();
            return;
        }
        (async () => {
            const requestId = ++productSearchRequestId;
            const requestStatus = page.dataset.dispenseStatus || 'free_sale';
            const requestMode = page.dataset.dispenseMode || 'patient';
            const requestPatientCode = page.dataset.patientCode || '';
            const requestContainsTerms = Boolean(flexibleSearchToggle?.checked);
            const scanData = activeGs1Scan && activeGs1Scan.gtin === query ? activeGs1Scan : null;
            if (scanData) activeGs1Scan = null;
            const isCurrentRequest = () => requestId === productSearchRequestId
                && input.value.trim() === typedQuery
                && page.dataset.dispenseStatus === requestStatus
                && page.dataset.dispenseMode === requestMode
                && Boolean(flexibleSearchToggle?.checked) === requestContainsTerms
                && (page.dataset.patientCode || '') === requestPatientCode;
            requestController = new AbortController();
            try {
                if (requestContainsTerms) showProductSearchProgress();
                const url = new URL(page.dataset.productEndpoint, window.location.href);
                url.searchParams.set('product_suggest', '1');
                url.searchParams.set('q', query);
                url.searchParams.set('mode', requestMode);
                url.searchParams.set('dispense_status', requestStatus);
                url.searchParams.set('include_revoked', withdrawnToggle?.checked ? '1' : '0');
                url.searchParams.set('chem_only', chemOnlyToggle?.checked ? '1' : '0');
                url.searchParams.set('nonzero_stock_only', nonZeroStockToggle?.checked ? '1' : '0');
                url.searchParams.set('contains_terms', requestContainsTerms ? '1' : '0');
                if (requestMode === 'patient' && requestPatientCode) {
                    url.searchParams.set('patient', requestPatientCode);
                }
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: requestController.signal });
                if (!response.ok) throw new Error('search_failed');
                const data = await response.json();
                if (!isCurrentRequest()) return;
                const exactProduct = exactIdentifierProduct(data, query);
                if (exactProduct) {
                    addScannedProduct(exactProduct, quantity, scanData);
                    return;
                }
                showResults(data, quantity, scanData);
            } catch (error) {
                if (error.name === 'AbortError' || !isCurrentRequest()) return;
                suggestions.replaceChildren();
                const message = document.createElement('div');
                message.className = 'list-group-item text-danger small';
                message.textContent = t.unavailable;
                suggestions.append(message);
                suggestions.classList.remove('d-none');
            }
        })();
    });
    withdrawnToggle?.addEventListener('change', () => {
        try {
            if (withdrawnToggle.checked) sessionStorage.setItem(withdrawnFilterStorageKey(), '1');
            else sessionStorage.removeItem(withdrawnFilterStorageKey());
        } catch {}
        hideSuggestions();
        if (input?.value.trim()) input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    chemOnlyToggle?.addEventListener('change', () => {
        hideSuggestions();
        if (input?.value.trim()) input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    nonZeroStockToggle?.addEventListener('change', () => {
        hideSuggestions();
        if (input?.value.trim()) input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    flexibleSearchToggle?.addEventListener('change', () => {
        hideSuggestions();
        if (input?.value.trim()) input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    input.addEventListener('keydown', (event) => {
        const buttons = productSuggestionButtons();
        const scanCandidate = input.value.trim().replace(/\r|\n/g, '').replace(/^\]d2/, '');
        if (event.key === 'Enter' && ((/^01/.test(scanCandidate) && scanCandidate.length >= 16) || /^\(01\)/.test(scanCandidate))) {
            event.preventDefault();
            if (gs1ScanTimer) window.clearTimeout(gs1ScanTimer);
            const scanData = parseGs1DataMatrix(input.value);
            if (scanData) {
                lastGs1ScanHandledAt = Date.now();
                activeGs1Scan = scanData;
                input.value = scanData.gtin;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
            return;
        }
        if (event.key === 'Enter' && Date.now() - lastGs1ScanHandledAt < 1200) {
            event.preventDefault();
            return;
        }
        if (event.key === 'Enter' && /^\d{6,14}$/.test(scanCandidate)) {
            event.preventDefault();
            numericIdentifierTerminatedQuery = scanCandidate;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        if (event.key === 'Escape') {
            if (!suggestions.classList.contains('d-none')) {
                event.preventDefault();
                hideSuggestions();
            }
            return;
        }
        if (event.key === 'Enter') {
            const statusOption = findDispenseStatusShortcut(input.value.trim());
            if (statusOption) {
                event.preventDefault();
                if (requestController) requestController.abort();
                input.value = '';
                hideSuggestions();
                if (dispenseStatusSelect.value !== statusOption.value) {
                    dispenseStatusSelect.value = statusOption.value;
                    dispenseStatusSelect.dispatchEvent(new CustomEvent('change', {
                        bubbles: true,
                        detail: { skipCaregiverPrompt: true },
                    }));
                }
                return;
            }
            const { query } = parseProductSearchQuantity(input.value);
            if (query !== input.value.trim()) {
                const firstSuggestion = productSuggestionButtons()[0];
                if (firstSuggestion && !suggestions.classList.contains('d-none')) {
                    event.preventDefault();
                    (buttons[activeSuggestionIndex] || firstSuggestion).click();
                    return;
                }
            }
        }
        if (suggestions.classList.contains('d-none') || buttons.length === 0) return;

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveSuggestion(activeSuggestionIndex < 0 ? 0 : activeSuggestionIndex + 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveSuggestion(activeSuggestionIndex < 0 ? buttons.length - 1 : activeSuggestionIndex - 1);
        } else if (event.key === 'Home') {
            event.preventDefault();
            setActiveSuggestion(0);
        } else if (event.key === 'End') {
            event.preventDefault();
            setActiveSuggestion(buttons.length - 1);
        } else if (event.key === 'Enter' && activeSuggestionIndex >= 0) {
            event.preventDefault();
            buttons[activeSuggestionIndex].click();
        }
    });
    document.addEventListener('click', (event) => {
        if (!suggestions.contains(event.target) && event.target !== input) hideSuggestions();
    });

    const functionBar = document.querySelector('[data-function-bar]');
    if (functionBar) {
        const functionLayers = [...functionBar.querySelectorAll('[data-function-layer]')];
        const functionButtons = [...functionBar.querySelectorAll('[data-function-key]')];
        const layerControls = functionBar.querySelector('[data-function-layer-controls]');
        const layerSelectButtons = [...(layerControls?.querySelectorAll('[data-select-function-layer]') || [])];
        const touchLayerSelection = window.matchMedia('(hover: none) and (pointer: coarse)').matches;
        let selectedTouchLayer = 'normal';

        function updateFunctionLayer(event = {}) {
            const hasPhysicalModifier = event.ctrlKey || event.shiftKey;
            const layer = event.ctrlKey && !event.shiftKey
                ? 'ctrl'
                : (event.shiftKey && !event.ctrlKey
                    ? 'shift'
                    : (touchLayerSelection && !hasPhysicalModifier ? selectedTouchLayer : 'normal'));
            for (const element of functionLayers) {
                element.classList.toggle('d-none', element.dataset.functionLayer !== layer);
            }
            for (const button of layerSelectButtons) {
                const isActive = button.dataset.selectFunctionLayer === layer;
                button.classList.toggle('is-active', isActive);
                button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            }
        }

        if (touchLayerSelection && layerControls) {
            functionBar.classList.add('has-touch-controls');
            layerControls.classList.remove('d-none');
            for (const button of layerSelectButtons) {
                button.addEventListener('click', () => {
                    const requestedLayer = button.dataset.selectFunctionLayer;
                    selectedTouchLayer = requestedLayer === selectedTouchLayer && requestedLayer !== 'normal'
                        ? 'normal'
                        : requestedLayer;
                    updateFunctionLayer();
                });
            }
        }

        function runFunctionAction(actionKey, actionConfig = {}) {
            // Existing company and platform overrides may still target the
            // compounding page directly. Treat those assignments as the new
            // guided start so patient and prescriber context is carried over.
            if (actionKey === 'open_page:company-compounding.php') {
                actionKey = 'start_compounding';
            }
            if (actionKey.startsWith('open_page:')) {
                const modulePath = actionKey.slice('open_page:'.length);
                if (/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*\.php$/.test(modulePath)) {
                    window.location.assign(new URL(modulePath, window.location.href).href);
                }
                return;
            }

            if (actionKey === 'open_url' || actionKey === 'open_company_website') {
                const url = String(actionConfig.url || '').trim();
                if (!url || /[\u0000-\u0020\u007f\\]/.test(url)) return;
                let destination;
                try {
                    destination = new URL(url, window.location.href);
                } catch {
                    return;
                }
                if (!['http:', 'https:'].includes(destination.protocol)) return;
                if (actionConfig.new_tab !== false) {
                    const openedWindow = window.open('about:blank', '_blank');
                    if (openedWindow) {
                        openedWindow.opener = null;
                        openedWindow.location.href = destination.href;
                    } else {
                        window.location.assign(destination.href);
                    }
                } else {
                    window.location.assign(destination.href);
                }
                return;
            }

            if (actionKey === 'focus_element' || actionKey === 'click_element') {
                const elementId = String(actionConfig.element_id || '');
                if (!/^[A-Za-z][A-Za-z0-9_:.-]{0,99}$/.test(elementId)) return;
                const element = document.getElementById(elementId);
                if (actionKey === 'focus_element' && element instanceof HTMLElement && typeof element.focus === 'function') element.focus();
                if (actionKey === 'click_element' && element instanceof HTMLElement && typeof element.click === 'function') element.click();
                return;
            }

            switch (actionKey) {
                case 'focus_customer_search':
                    patientInput?.focus();
                    break;
                case 'focus_product_search':
                    input.focus();
                    break;
                case 'open_customer_modal':
                    if (modal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modal).show();
                    break;
                case 'toggle_customer_regex':
                    if (patientRegex) {
                        patientRegex.checked = !patientRegex.checked;
                        patientRegex.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    break;
                case 'clear_product_search':
                    input.value = '';
                    hideSuggestions();
                    input.focus();
                    break;
                case 'set_status_free_sale':
                case 'set_status_prescription': {
                    const status = actionKey === 'set_status_free_sale' ? 'free_sale' : 'prescription';
                    if (!dispenseStatusSelect || dispenseStatusSelect.disabled
                        || !Array.from(dispenseStatusSelect.options).some((option) => option.value === status)) {
                        break;
                    }
                    dispenseStatusSelect.value = status;
                    dispenseStatusSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    input?.focus();
                    break;
                }
                case 'close_dispensing':
                    void beginReceiptPreview();
                    break;
                case 'discard_dispensing':
                    requestDiscardDispensing();
                    break;
                case 'open_patient_history':
                    void openPatientHistory();
                    break;
                case 'start_compounding':
                    {
                        const party = dispensingParties.find((item) => Number(item.id) === activePartyId);
                        const groupNumber = Number(party?.session_prescription_number || 1);
                        const caregiver = caregiverForPartyGroup(activePartyId, groupNumber)
                            || caregiverByParty.get(String(activePartyId));
                        const url = new URL('company-compounding.php', window.location.href);
                        url.searchParams.set('start', '1');
                        url.searchParams.set('return_status', dispenseStatusSelect?.value || page.dataset.dispenseStatus || 'v');
                        if (party?.type === 'customer' && party.customer_code) {
                            url.searchParams.set('customer_code', party.customer_code);
                            url.searchParams.set('return_patient', party.customer_code);
                        }
                        if (caregiver?.caregiver_code) {
                            url.searchParams.set('prescriber_code', caregiver.caregiver_code);
                        }
                        try {
                            sessionStorage.setItem('grompil-compounding-prefill-v1', JSON.stringify({
                                customer_code: party?.type === 'customer' ? (party.customer_code || '') : '',
                                patient_name: party?.type === 'customer' ? (party.name || party.customer_code || '') : '',
                                prescriber_name: caregiver?.name || '',
                                prescriber_code: caregiver?.caregiver_code || '',
                            }));
                        } catch {}
                        url.hash = 'new-preparation';
                        window.location.assign(url.href);
                    }
                    break;
                default:
                    break;
            }
        }

        function readFunctionActionConfig(button) {
            try {
                const config = JSON.parse(button.dataset.actionConfig || '{}');
                return config && typeof config === 'object' ? config : {};
            } catch {
                return {};
            }
        }

        for (const button of functionButtons) {
            button.addEventListener('click', () => runFunctionAction(button.dataset.actionKey, readFunctionActionConfig(button)));
        }

        document.addEventListener('keydown', (event) => {
            updateFunctionLayer(event);
            const functionKey = /^F(1[0-2]|[1-9])$/.exec(event.key);
            if (!functionKey || event.altKey || event.metaKey || (event.ctrlKey && event.shiftKey)) return;
            const prefix = event.ctrlKey ? 'CTRL_' : (event.shiftKey ? 'SHIFT_' : '');
            const keyCode = `${prefix}F${functionKey[1]}`;
            const shortcut = functionButtons.find((button) => button.dataset.keyCode === keyCode);
            if (!shortcut || shortcut.dataset.actionKey === 'none') return;
            event.preventDefault();
            runFunctionAction(shortcut.dataset.actionKey, readFunctionActionConfig(shortcut));
        }, true);

        document.addEventListener('keyup', updateFunctionLayer);
        window.addEventListener('blur', () => updateFunctionLayer());
    }
})();
