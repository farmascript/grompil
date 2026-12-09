(() => {
    'use strict';

    const bar = document.querySelector('[data-function-bar]');
    if (!bar || document.querySelector('[data-dispense-page]')) return;

    const layers = [...bar.querySelectorAll('[data-function-layer]')];
    const buttons = [...bar.querySelectorAll('[data-function-key]')];
    const controls = bar.querySelector('[data-function-layer-controls]');
    const controlButtons = [...(controls?.querySelectorAll('[data-select-function-layer]') || [])];
    const touchMode = window.matchMedia('(hover: none) and (pointer: coarse)').matches;
    let selectedTouchLayer = 'normal';

    function updateLayer(event = {}) {
        const hasModifier = event.ctrlKey || event.shiftKey;
        const layer = event.ctrlKey && !event.shiftKey
            ? 'ctrl'
            : (event.shiftKey && !event.ctrlKey
                ? 'shift'
                : (touchMode && !hasModifier ? selectedTouchLayer : 'normal'));
        for (const element of layers) element.classList.toggle('d-none', element.dataset.functionLayer !== layer);
        for (const button of controlButtons) {
            const active = button.dataset.selectFunctionLayer === layer;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        }
    }

    function actionConfig(button) {
        try {
            const config = JSON.parse(button.dataset.actionConfig || '{}');
            return config && typeof config === 'object' ? config : {};
        } catch {
            return {};
        }
    }

    function run(action, config) {
        if (action.startsWith('open_page:')) {
            const module = action.slice('open_page:'.length);
            if (/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*\.php$/.test(module)) {
                const baseHref = document.querySelector('meta[name="grompil-bookmark-sync"]')?.dataset.baseHref || './';
                const appBaseUrl = new URL(baseHref, window.location.href);
                window.location.assign(new URL(module, appBaseUrl).href);
            }
            return;
        }
        if (action === 'open_url' || action === 'open_company_website') {
            const raw = String(config.url || '').trim();
            if (!raw || /[\u0000-\u0020\u007f\\]/.test(raw)) return;
            let url;
            try { url = new URL(raw, window.location.href); } catch { return; }
            if (!['http:', 'https:'].includes(url.protocol)) return;
            if (config.new_tab !== false) {
                const openedWindow = window.open('about:blank', '_blank');
                if (openedWindow) {
                    openedWindow.opener = null;
                    openedWindow.location.href = url.href;
                } else {
                    window.location.assign(url.href);
                }
            } else window.location.assign(url.href);
            return;
        }
        if (action === 'focus_element' || action === 'click_element') {
            const id = String(config.element_id || '');
            if (!/^[A-Za-z][A-Za-z0-9_:.-]{0,99}$/.test(id)) return;
            const element = document.getElementById(id);
            if (action === 'focus_element' && element instanceof HTMLElement && typeof element.focus === 'function') element.focus();
            if (action === 'click_element' && element instanceof HTMLElement && typeof element.click === 'function') element.click();
        }
    }

    for (const button of buttons) {
        button.addEventListener('click', () => run(button.dataset.actionKey || 'none', actionConfig(button)));
    }

    if (touchMode && controls) {
        bar.classList.add('has-touch-controls');
        controls.classList.remove('d-none');
        for (const button of controlButtons) {
            button.addEventListener('click', () => {
                const requestedLayer = button.dataset.selectFunctionLayer;
                selectedTouchLayer = requestedLayer === selectedTouchLayer && requestedLayer !== 'normal'
                    ? 'normal' : requestedLayer;
                updateLayer();
            });
        }
    }

    document.addEventListener('keydown', (event) => {
        updateLayer(event);
        const match = /^F(1[0-2]|[1-9])$/.exec(event.key);
        if (!match || event.altKey || event.metaKey || (event.ctrlKey && event.shiftKey)) return;
        const prefix = event.ctrlKey ? 'CTRL_' : (event.shiftKey ? 'SHIFT_' : '');
        const keyCode = `${prefix}F${match[1]}`;
        const button = buttons.find((item) => item.dataset.keyCode === keyCode);
        if (!button || button.dataset.actionKey === 'none') return;
        event.preventDefault();
        run(button.dataset.actionKey, actionConfig(button));
    }, true);
    document.addEventListener('keyup', updateLayer);
    window.addEventListener('blur', () => updateLayer());
})();
