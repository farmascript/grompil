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
        overwrite: root.dataset.overwrite || '',
    };

    const setField = (element, value) => {
        if (!element || !value) return;
        element.value = value;
        element.dispatchEvent(new Event('input', { bubbles: true }));
        element.dispatchEvent(new Event('change', { bubbles: true }));
    };

    trigger?.addEventListener('click', () => fileInput?.click());
    fileInput?.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        if (!file) return;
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
            setField(field('#patient-first-name'), data.firstNames);
            setField(field('#patient-last-name'), data.lastName);
            setField(field('#patient-national-register-number'), data.nationalNumber);
            setField(field('#patient-dob'), data.dateOfBirth);
            setField(field('[data-address-role="street"]'), data.street);
            setField(field('[data-address-role="house"]'), data.houseNumber);
            setField(field('[data-address-role="box"]'), data.boxNumber);
            setField(field('[data-address-role="postal"]'), data.postalCode);
            setField(field('[data-address-role="city"]'), data.city);
            status.textContent = translations.loaded;
            status.classList.remove('text-danger');
        } catch (error) {
            status.textContent = error?.message === 'invalid_eid_export' || error?.message === 'missing_identity'
                ? translations.invalid : translations.error;
            status.classList.add('text-danger');
        } finally {
            fileInput.value = '';
        }
    });
})();
