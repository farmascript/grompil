(() => {
  'use strict';

  const widgets = Array.from(document.querySelectorAll('[data-qz-printing]'));
  if (!widgets.length) return;
  const widget = widgets[0];
  const text = widget.dataset;
  const storageKey = `grompil.qz-printers.v1:${window.location.origin}`;
  const analysisProfileSelect = document.querySelector('[data-analysis-label-profile]');
  if (analysisProfileSelect) {
    const profileStorageKey = `grompil.analysis-label-profile.v1:${window.location.origin}`;
    const selectedProfile = analysisProfileSelect.dataset.selectedProfile || '';
    const url = new URL(window.location.href);
    const requestedProfile = url.searchParams.get('profile') || '';
    const savedProfile = localStorage.getItem(profileStorageKey) || '';
    const profileExists = (value) => Array.from(analysisProfileSelect.options).some((option) => option.value === value);
    if (!requestedProfile && profileExists(savedProfile) && savedProfile !== selectedProfile) {
      url.searchParams.set('profile', savedProfile);
      window.location.replace(url.toString());
      return;
    }
    if (requestedProfile === selectedProfile && selectedProfile) localStorage.setItem(profileStorageKey, selectedProfile);
    analysisProfileSelect.addEventListener('change', () => {
      if (!analysisProfileSelect.value) return;
      localStorage.setItem(profileStorageKey, analysisProfileSelect.value);
      url.searchParams.set('profile', analysisProfileSelect.value);
      window.location.assign(url.toString());
    });
  }
  const categories = ['dispensing_receipt', 'analysis_label'];
  let connectionPromise = null;

  const readAssignments = () => {
    try {
      const saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
      return saved && typeof saved === 'object' ? saved : {};
    } catch {
      return {};
    }
  };
  const writeAssignments = (assignments) => localStorage.setItem(storageKey, JSON.stringify(assignments));
  const setStatus = (message, isError = false, target = widget.querySelector('[data-qz-status]')) => {
    if (!target) return;
    target.textContent = message;
    target.classList.toggle('text-danger', isError);
    target.classList.toggle('text-success', !isError && Boolean(message));
  };
  const qzApi = () => window.qz && window.qz.websocket ? window.qz : null;

  const installSigning = (qz) => {
    if (qz.__grompilSigningInstalled) return;
    if (text.signed === 'true') {
      qz.security.setSignatureAlgorithm('SHA512');
      qz.security.setCertificatePromise((resolve, reject) => {
        fetch(text.certificateUrl, { credentials: 'same-origin', cache: 'no-store' })
          .then((response) => response.ok ? response.text() : Promise.reject(new Error(text.printerFailed)))
          .then(resolve, reject);
      });
      qz.security.setSignaturePromise((toSign) => (resolve, reject) => {
        const body = new URLSearchParams({ request: toSign, csrf_token: text.csrfToken });
        fetch(text.signatureUrl, {
          method: 'POST', credentials: 'same-origin', cache: 'no-store',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body,
        }).then(async (response) => {
          if (!response.ok) throw new Error((await response.text()) || `${text.printerFailed} (HTTP ${response.status})`);
          return response.text();
        }).then(resolve).catch((error) => {
          setStatus(error instanceof Error ? error.message : text.printerFailed, true);
          reject(error);
        });
      });
    }
    qz.__grompilSigningInstalled = true;
  };

  const connect = async () => {
    const qz = qzApi();
    if (!qz) throw new Error(text.printerUnavailable);
    installSigning(qz);
    if (qz.websocket.isActive()) return qz;
    if (!connectionPromise) {
      connectionPromise = qz.websocket.connect().then(() => qz).finally(() => { connectionPromise = null; });
    }
    return connectionPromise;
  };

  const fillPrinterChoices = async () => {
    const status = widget.querySelector('[data-qz-connect-status]');
    status.textContent = text.printerConnect;
    try {
      const qz = await connect();
      const printers = await qz.printers.find();
      const saved = readAssignments();
      widget.querySelectorAll('[data-qz-select]').forEach((select) => {
        const current = saved[select.dataset.qzSelect] || '';
        select.replaceChildren(new Option(text.printerChoice, ''));
        printers.forEach((name) => select.add(new Option(name, name)));
        if (current && !printers.includes(current)) select.add(new Option(`${current} (${text.printerUnavailable})`, current));
        select.value = current;
      });
      status.textContent = printers.length ? `${printers.length} ${text.printerFound}`.trim() : text.printerUnavailable;
      if (!printers.length) setStatus(text.printerUnavailable, true, status);
    } catch (error) {
      setStatus(error instanceof Error ? error.message : text.printerUnavailable, true, status);
    }
  };

  widget.querySelector('[data-qz-open-settings]')?.addEventListener('click', async () => {
    const dialog = widget.querySelector('[data-qz-dialog]');
    if (!dialog.open) dialog.showModal();
    await fillPrinterChoices();
  });
  widget.querySelector('[data-qz-refresh]')?.addEventListener('click', () => { void fillPrinterChoices(); });
  widget.querySelectorAll('[data-qz-cancel]').forEach((button) => {
    button.addEventListener('click', () => widget.querySelector('[data-qz-dialog]')?.close());
  });
  widget.querySelector('[data-qz-save]')?.addEventListener('click', () => {
    const assignments = {};
    widget.querySelectorAll('[data-qz-select]').forEach((select) => { assignments[select.dataset.qzSelect] = select.value; });
    writeAssignments(assignments);
    setStatus(text.printerSaved);
    setStatus(text.printerSaved, false, widget.querySelector('[data-qz-dialog-status]'));
    widget.querySelector('[data-qz-dialog]')?.close();
  });

  const assignedPrinter = (type) => readAssignments()[type] || '';
  const printPdf = async (type, base64, jobName, printOptions = {}) => {
    const printer = assignedPrinter(type);
    if (!printer) throw new Error(text.printerNotSelected);
    const qz = await connect();
    const config = qz.configs.create(printer, { jobName, ...printOptions });
    await qz.print(config, [{ type: 'pixel', format: 'pdf', flavor: 'base64', data: base64 }]);
  };

  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-qz-print]');
    if (!button) return;
      button.disabled = true;
      try {
        const type = button.dataset.qzPrint;
        let pdfBase64 = button.dataset.pdfBase64 || '';
        if (button.dataset.pdfEndpoint) {
          const response = await fetch(button.dataset.pdfEndpoint, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
          });
          if (!response.ok) throw new Error(text.printerFailed);
          const payload = await response.json();
          pdfBase64 = String(payload.pdf_base64 || '');
          if (!pdfBase64) throw new Error(text.printerFailed);
        }
        if (type === 'analysis_label') {
          const width = Number(button.dataset.qzPageWidthMm);
          const height = Number(button.dataset.qzPageHeightMm);
          const printOptions = Number.isFinite(width) && width > 0 && Number.isFinite(height) && height > 0 ? {
            size: button.dataset.qzInheritPdfSize === 'true'
              ? 'inherit'
              : { width, height, units: button.dataset.qzUnits || 'mm', custom: button.dataset.qzSizeCustom === 'true' },
            ...(button.dataset.qzOrientation ? { orientation: button.dataset.qzOrientation } : {}),
            margins: Number(button.dataset.qzMarginsMm || 0),
            scaleContent: button.dataset.qzScaleContent === 'true',
          } : {};
          await printPdf(type, pdfBase64, text.printerAnalysis || 'Grompil analysis label', printOptions);
        }
        else if (type === 'dispensing_receipt') await printPdf(type, pdfBase64, text.printerReceipt || 'Grompil dispensing receipt');
        else throw new Error(text.printerFailed);
        setStatus(text.printerSent);
      } catch (error) {
        setStatus(error instanceof Error ? error.message : text.printerFailed, true);
        if (error?.message === text.printerNotSelected) {
          const dialog = widget.querySelector('[data-qz-dialog]');
          if (dialog && !dialog.open) dialog.showModal();
          void fillPrinterChoices();
        } else if (button.dataset.qzPrint === 'analysis_label') {
          window.print();
        }
      } finally {
        button.disabled = false;
      }
  });
})();
