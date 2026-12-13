/**
 * @description: Enhances the TOTP field with six visual digit cells while
 * preserving one native input for OTP autofill, paste, and accessibility.
 */
(() => {
    const entry = document.querySelector('[data-auth-code-entry]');
    const input = entry?.querySelector('#authenticator-code');
    const toggle = document.querySelector('[data-auth-code-mode-toggle]');
    if (!entry || !(input instanceof HTMLInputElement) || !(toggle instanceof HTMLButtonElement)) return;

    const slots = Array.from(entry.querySelectorAll('.auth-code-entry__slot'));
    const totpPattern = '[0-9]{6}';
    const recoveryPattern = '[0-9A-Fa-f ]{6,16}';
    let mode = 'totp';
    let submitting = false;

    const renderSlots = () => {
        const value = input.value.slice(0, 6);
        const activeIndex = Math.min(input.selectionStart ?? value.length, 5);
        slots.forEach((slot, index) => {
            const digit = slot.querySelector('span');
            if (digit) digit.textContent = value[index] ?? '';
            slot.classList.toggle('is-filled', Boolean(value[index]));
            slot.classList.toggle('is-current', entry.classList.contains('is-focused')
                && (value.length < 6 ? index === activeIndex : index === 5));
        });
    };

    const setMode = (nextMode, clearInput = true) => {
        mode = nextMode;
        if (clearInput) input.value = '';
        const isTotp = mode === 'totp';
        entry.classList.toggle('is-totp', isTotp);
        entry.classList.toggle('is-recovery', !isTotp);
        input.inputMode = isTotp ? 'numeric' : 'text';
        input.autocapitalize = isTotp ? 'off' : 'characters';
        input.autocomplete = isTotp ? 'one-time-code' : 'off';
        input.maxLength = isTotp ? 6 : 16;
        input.pattern = isTotp ? totpPattern : recoveryPattern;
        toggle.textContent = isTotp ? toggle.dataset.recoveryLabel : toggle.dataset.totpLabel;
        toggle.setAttribute('aria-pressed', String(!isTotp));
        renderSlots();
    };

    input.addEventListener('input', () => {
        if (mode === 'totp') {
            const previousStart = input.selectionStart ?? input.value.length;
            const clean = input.value.replace(/\D/g, '').slice(0, 6);
            if (input.value !== clean) {
                input.value = clean;
                input.setSelectionRange(Math.min(previousStart, clean.length), Math.min(previousStart, clean.length));
            }
        }
        renderSlots();
        if (mode === 'totp' && !submitting && /^\d{6}$/.test(input.value)) {
            const form = input.form;
            if (form) {
                submitting = true;
                form.requestSubmit();
            }
        }
    });
    input.addEventListener('click', renderSlots);
    input.addEventListener('keyup', renderSlots);
    input.addEventListener('select', renderSlots);
    input.addEventListener('focus', () => {
        entry.classList.add('is-focused');
        renderSlots();
    });
    input.addEventListener('blur', () => {
        entry.classList.remove('is-focused');
        renderSlots();
    });

    entry.addEventListener('pointerdown', (event) => {
        if (mode !== 'totp' || !(event.target instanceof Element)) return;
        event.preventDefault();
        const bounds = entry.getBoundingClientRect();
        const index = Math.max(0, Math.min(5, Math.floor(((event.clientX - bounds.left) / bounds.width) * 6)));
        input.focus({ preventScroll: true });
        input.setSelectionRange(index, index);
        renderSlots();
    });

    toggle.addEventListener('click', () => {
        setMode(mode === 'totp' ? 'recovery' : 'totp');
        input.focus({ preventScroll: true });
    });

    setMode('totp', false);
    toggle.hidden = false;
})();
