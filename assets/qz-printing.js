(() => {
  'use strict';

  const widgets = Array.from(document.querySelectorAll('[data-qz-printing]'));
  if (!widgets.length) return;
  const widget = widgets[0];
  const text = widget.dataset;
  const storageKey = `grompil.qz-printers.v1:${window.location.origin}`;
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
  const printPdf = async (type, base64, jobName) => {
    const printer = assignedPrinter(type);
    if (!printer) throw new Error(text.printerNotSelected);
    const qz = await connect();
    const config = qz.configs.create(printer, { jobName });
    await qz.print(config, [{ type: 'pixel', format: 'pdf', flavor: 'base64', data: base64 }]);
  };

  const printAnalysisLabel = async () => {
    const printer = assignedPrinter('analysis_label');
    if (!printer) throw new Error(text.printerNotSelected);
    const qz = await connect();
    const label = document.querySelector('[data-qz-analysis-label]');
    if (!label) throw new Error(text.printerFailed);
    const labelStyle = `@page{size:89mm 36mm;margin:0}*{box-sizing:border-box}html,body{width:89mm;height:36mm;margin:0;padding:0;overflow:hidden;background:#fff;font:14px Arial,sans-serif;color:#111}.label{position:relative;width:88.5mm;height:35.5mm;padding:2mm 3mm;border:0;display:flex;flex-direction:column;gap:1.5mm;overflow:hidden}.label-head{display:flex;gap:2mm;align-items:flex-start;min-height:12mm}.number{font-size:16pt;line-height:1;font-weight:700;white-space:nowrap;width:20mm;flex:none}.material{font-size:9pt;line-height:1.08;font-weight:700;overflow-wrap:anywhere;max-height:12mm;overflow:hidden}.details{display:grid;grid-template-columns:1fr 1fr;gap:1mm 3mm;font-size:7.5pt;line-height:1.1}.detail{min-width:0;overflow-wrap:anywhere}.detail strong{font-weight:700}`;
    const html = `<!doctype html><html><head><meta charset="utf-8"><style>${labelStyle}</style></head><body>${label.outerHTML}</body></html>`;
    const config = qz.configs.create(printer, {
      jobName: text.printerAnalysis || 'Grompil analysis label', units: 'in',
      size: { width: 89 / 25.4, height: 36 / 25.4 }, orientation: 'landscape', margins: 0, scaleContent: false,
    });
    await qz.print(config, [{
      type: 'pixel', format: 'html', flavor: 'plain', data: html,
      options: { pageWidth: 89 / 25.4, pageHeight: 36 / 25.4 },
    }]);
  };

  document.querySelectorAll('[data-qz-print]').forEach((button) => {
    button.addEventListener('click', async () => {
      button.disabled = true;
      try {
        const type = button.dataset.qzPrint;
        if (type === 'analysis_label') await printAnalysisLabel();
        else if (type === 'dispensing_receipt') await printPdf(type, button.dataset.pdfBase64 || '', text.printerReceipt || 'Grompil dispensing receipt');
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
  });
})();
