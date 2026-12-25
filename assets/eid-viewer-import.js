(() => {
    'use strict';

    const root = document.querySelector('[data-eid-viewer-import]');
    if (!root || !window.GrompilEidViewerData) return;

    const modal = root.closest('#patientModal');
    const trigger = root.querySelector('[data-eid-import-trigger]');
    const fileInput = root.querySelector('[data-eid-import-file]');
    const status = root.querySelector('[data-eid-import-status]');
    const field = (selector) => modal?.querySelector(selector);
    const translations = {
        loaded: root.dataset.loaded || '',
        invalid: root.dataset.invalid || '',
        error: root.dataset.error || '',
        lookupError: root.dataset.lookupError || '',
        overwrite: root.dataset.overwrite || '',
        existing: root.dataset.existing || '',
        identical: root.dataset.identical || '',
        invalidNumber: root.dataset.invalidNumber || '',
        help: root.dataset.help || '',
    };

    const setField = (element, value, notify = true) => {
        if (!element) return;
        element.value = String(value ?? '');
        if (!notify) return;
        element.dispatchEvent(new Event('input', { bubbles: true }));
        element.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const clearField = (selector) => {
        const element = field(selector);
        if (!element) return;
        element.value = '';
    };

    async function lookupExistingPatient(number, data) {
        const form = root.closest('form');
        const page = document.querySelector('[data-dispense-page]');
        const endpoint = page?.dataset.patientEndpoint || form?.action || 'dispense.php';
        const csrfToken = form?.querySelector('input[name="csrf_token"]')?.value || '';
        const body = new URLSearchParams({
            patient_identifier_lookup_api: '1',
            national_register_number: number,
            csrf_token: csrfToken,
            first_names: data.firstNames,
            last_name: data.lastName,
            date_of_birth: data.dateOfBirth,
            street: data.street,
            house_number: data.houseNumber,
            box_number: data.boxNumber,
            postal_code: data.postalCode,
            city: data.city,
        });
        let response;
        try {
            response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                body,
            });
        } catch {
            throw new Error('lookup_network_error');
        }
        if (response.status === 422) throw new Error('invalid_identifier');
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error(`lookup_http_${response.status}`);
        }
        if (!response.ok) throw new Error(result.error || `lookup_http_${response.status}`);
        return result;
    }

    trigger?.addEventListener('click', () => fileInput?.click());
    fileInput?.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        if (!file) return;
        setField(field('[data-eid-import-applied]'), '0', false);
        setField(field('[data-eid-valid-until]'), '', false);
        const inputs = [
            field('#patient-first-name'), field('#patient-last-name'),
            field('#patient-national-register-number'), field('#patient-dob'),
            field('[data-address-role="street"]'), field('[data-address-role="house"]'),
            field('[data-address-role="box"]'), field('[data-address-role="postal"]'),
            field('[data-address-role="city"]'),
        ].filter(Boolean);
        if (inputs.some((input) => input.value.trim() !== '')
            && !window.confirm(translations.overwrite)) {
            fileInput.value = '';
            return;
        }
        try {
            if (file.size > 5 * 1024 * 1024) throw new Error('file_too_large');
            const data = window.GrompilEidViewerData.parse(await file.text());
            if (data.nationalNumber) {
                const match = await lookupExistingPatient(data.nationalNumber, data);
                if (match.found) {
                    if (!window.confirm(match.identical ? translations.identical : translations.existing)) {
                        fileInput.value = '';
                        return;
                    }
                    setField(field('input[name="action"]'), 'update_patient');
                    setField(field('input[name="customer_code"]'), match.customer_code);
                    setField(field('input[name="close_after_save"]'), '1');
                    setField(field('input[name="location_id"]'), match.location_id || '');
                    setField(field('input[name="date_of_death"]'), match.date_of_death || '');
                    setField(field('[name="address_type_key"]'), match.address_type_key || 'residential');
                    setField(field('input[name="address_label"]'), match.address_label || '');
                    setField(field('input[name="address_sort_order"]'), match.address_sort_order || '');
                    const primary = field('input[name="location_is_primary"]');
                    if (primary) primary.checked = Boolean(match.location_is_primary);
                }
            }
            setField(field('#patient-first-name'), data.firstNames);
            setField(field('#patient-last-name'), data.lastName);
            setField(field('#patient-national-register-number'), data.nationalNumber);
            setField(field('#patient-dob'), data.dateOfBirth);
            setField(field('[data-eid-import-applied]'), '1');
            setField(field('[data-eid-valid-until]'), data.eidValidUntil);
            setField(field('[data-address-role="street"]'), data.street, false);
            setField(field('[data-address-role="house"]'), data.houseNumber, false);
            setField(field('[data-address-role="box"]'), data.boxNumber, false);
            setField(field('[data-address-role="postal"]'), data.postalCode, false);
            setField(field('[data-address-role="city"]'), data.city, false);
            clearField('[data-address-reference-id]');
            clearField('[data-address-street-id]');
            clearField('[data-address-coordinate="lambert72_x"]');
            clearField('[data-address-coordinate="lambert72_y"]');
            clearField('[data-address-coordinate="wgs84_latitude"]');
            clearField('[data-address-coordinate="wgs84_longitude"]');
            const manualAddress = field('[data-address-manual-confirm]');
            if (manualAddress) manualAddress.checked = false;
            status.textContent = translations.loaded;
            status.classList.remove('text-danger');
        } catch (error) {
            if (error?.message === 'invalid_identifier') status.textContent = translations.invalidNumber;
            else if (error?.message?.startsWith('identifier_') || error?.message?.startsWith('lookup_')) {
                status.textContent = `${translations.lookupError} (${error.message})`;
            }
            else if (['invalid_xml', 'invalid_eid_export', 'missing_identity'].includes(error?.message)) {
                status.textContent = translations.invalid;
            } else status.textContent = translations.error;
            status.classList.add('text-danger');
        } finally {
            fileInput.value = '';
        }
    });

    modal?.addEventListener('hidden.bs.modal', () => {
        root.closest('form')?.reset();
        setField(field('[data-eid-import-applied]'), '0', false);
        setField(field('[data-eid-valid-until]'), '', false);
        status.textContent = translations.help;
        status.classList.remove('text-danger');
    });
})();
