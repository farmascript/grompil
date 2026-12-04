const companyClassification = document.querySelector('#company-classification');
const companyAdminField = document.querySelector('[data-company-admin-field]');
const companyAdminEmail = companyAdminField?.querySelector('[name="initial_admin_email"]');
const resetNewCompanyForm = () => {
    const form = document.querySelector('[data-company-kbo-form][data-company-new-form="1"]');
    if (!form) return;
    form.reset();
    updateCompanyAdminField();
};
window.addEventListener('pageshow', resetNewCompanyForm);
const updateCompanyAdminField = () => {
    if (!companyClassification || !companyAdminField || !companyAdminEmail) return;
    const needsCompanyAdmin = !['wholesaler', 'unassigned'].includes(companyClassification.value);
    companyAdminField.hidden = !needsCompanyAdmin;
    companyAdminEmail.required = needsCompanyAdmin;
    if (!needsCompanyAdmin) companyAdminEmail.value = '';
};
companyClassification?.addEventListener('change', updateCompanyAdminField);
updateCompanyAdminField();

const companyEditorModal = document.querySelector('#companyEditorModal');
if (companyEditorModal) {
    companyEditorModal.addEventListener('shown.bs.modal', () => {
        companyEditorModal.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
    });
    companyEditorModal.addEventListener('hidden.bs.modal', () => {
        const url = new URL(window.location.href);
        if (url.searchParams.has('edit') || url.searchParams.has('new')) {
            url.searchParams.delete('edit');
            url.searchParams.delete('new');
            window.history.replaceState({}, '', url);
        }
    });
    const showCompanyEditorModal = () => {
        if (companyEditorModal.dataset.companyEditorOpen === '1' && window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(companyEditorModal).show();
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', showCompanyEditorModal, { once: true });
    } else {
        showCompanyEditorModal();
    }
}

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
        number: input.value.trim().toUpperCase().replace(/[.\s]+/g, '').replace(/^BE/, ''),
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

const ibanLengths = {
    AD: 24, AE: 23, AL: 28, AT: 20, AZ: 28, BA: 20, BE: 16, BG: 22, BH: 22, BR: 29,
    BY: 28, CH: 21, CR: 22, CY: 28, CZ: 24, DE: 22, DK: 18, DO: 28, EE: 20, EG: 29,
    ES: 24, FI: 18, FO: 18, FR: 27, GB: 22, GE: 22, GI: 23, GL: 18, GR: 27, GT: 28,
    HR: 21, HU: 28, IE: 22, IL: 23, IQ: 23, IS: 26, IT: 27, JO: 30, KW: 30, KZ: 20,
    LB: 28, LC: 32, LI: 21, LT: 20, LU: 20, LV: 21, LY: 25, MC: 27, MD: 24, ME: 22,
    MK: 19, MN: 20, MR: 27, MT: 31, MU: 30, NL: 18, NO: 15, OM: 23, PK: 24, PL: 28,
    PS: 29, PT: 25, QA: 29, RO: 24, RS: 22, RU: 33, SA: 24, SC: 31, SE: 24, SI: 19,
    SK: 24, SM: 27, ST: 25, SV: 28, TL: 23, TN: 24, TR: 26, UA: 29, VA: 22, VG: 24, XK: 20,
};

function isValidIban(value) {
    const iban = value.replace(/\s+/g, '').toUpperCase();
    if (!/^[A-Z]{2}\d{2}[A-Z0-9]+$/.test(iban) || iban.length !== ibanLengths[iban.slice(0, 2)]) return false;
    const rearranged = iban.slice(4) + iban.slice(0, 4);
    let remainder = 0;
    for (const character of rearranged) {
        const digitValue = character >= '0' && character <= '9'
            ? character
            : String(character.charCodeAt(0) - 55);
        for (const digit of digitValue) remainder = ((remainder * 10) + Number(digit)) % 97;
    }
    return remainder === 1;
}

function refreshIbanFeedback(input) {
    const feedback = input.form?.querySelector(`[data-iban-feedback="${CSS.escape(input.id)}"]`);
    if (!feedback) return;
    const value = input.value.trim();
    input.classList.remove('is-valid', 'is-invalid');
    feedback.classList.remove('text-success', 'text-danger');
    if (value === '') {
        feedback.textContent = '';
        return;
    }
    const valid = isValidIban(value);
    input.classList.add(valid ? 'is-valid' : 'is-invalid');
    feedback.classList.add(valid ? 'text-success' : 'text-danger');
    feedback.textContent = valid ? feedback.dataset.validMessage : feedback.dataset.invalidMessage;
}

document.addEventListener('blur', (event) => {
    if (event.target.matches('[name="bank_account_number"]')) {
        event.target.dataset.ibanChecked = '1';
        refreshIbanFeedback(event.target);
    }
}, true);

document.addEventListener('input', (event) => {
    if (event.target.matches('[name="bank_account_number"]') && event.target.dataset.ibanChecked === '1') {
        refreshIbanFeedback(event.target);
    }
});
