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

  const analysisLabelPng = (label) => {
    const dpi = 300;
    const pxPerMm = dpi / 25.4;
    const mm = (value) => value * pxPerMm;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(mm(89));
    canvas.height = Math.round(mm(36));
    const context = canvas.getContext('2d');
    if (!context) throw new Error(text.printerFailed);
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#111';
    context.textBaseline = 'alphabetic';

    const wrap = (value, maxWidth, font, maxLines = 2) => {
      context.font = font;
      const words = String(value || '').trim().split(/\s+/).filter(Boolean);
      const lines = [];
      let line = '';
      words.forEach((word) => {
        const candidate = line ? `${line} ${word}` : word;
        if (context.measureText(candidate).width <= maxWidth || !line) {
          line = candidate;
        } else {
          lines.push(line);
          line = word;
        }
      });
      if (line) lines.push(line);
      return lines.slice(0, maxLines);
    };
    const drawWrapped = (value, x, baseline, maxWidth, font, lineHeight, maxLines = 2) => {
      context.font = font;
      wrap(value, maxWidth, font, maxLines).forEach((line, index) => {
        context.fillText(line, x, baseline + index * lineHeight, maxWidth);
      });
    };

    const paddingX = mm(3);
    const paddingTop = mm(2);
    const nameX = paddingX + mm(22);
    const nameWidth = canvas.width - nameX - paddingX;
    const number = label.querySelector('.number')?.textContent || '';
    const material = label.querySelector('.material')?.textContent || '';
    context.font = `700 ${Math.round(16 * dpi / 72)}px Arial, sans-serif`;
    context.fillText(number, paddingX, paddingTop + Math.round(16 * dpi / 72), mm(20));
    drawWrapped(material, nameX, paddingTop + Math.round(9 * dpi / 72), nameWidth,
      `700 ${Math.round(9 * dpi / 72)}px Arial, sans-serif`, Math.round(9 * dpi / 72 * 1.08), 3);

    const details = Array.from(label.querySelectorAll('.detail')).map((item) => item.textContent.trim());
    const detailFontSize = Math.round(7.5 * dpi / 72);
    const detailFont = `${detailFontSize}px Arial, sans-serif`;
    const detailY = mm(20);
    const detailLineHeight = Math.round(detailFontSize * 1.15);
    const columnGap = mm(5);
    const columnWidth = (canvas.width - 2 * paddingX - columnGap) / 2;
    drawWrapped(details[0] || '', paddingX, detailY, columnWidth, detailFont, detailLineHeight);
    drawWrapped(details[1] || '', paddingX + columnWidth + columnGap, detailY, columnWidth, detailFont, detailLineHeight);
    drawWrapped(details[2] || '', paddingX, detailY + mm(5), canvas.width - 2 * paddingX, detailFont, detailLineHeight);
    return canvas.toDataURL('image/png').split(',')[1];
  };

  const printAnalysisLabel = async () => {
    const printer = assignedPrinter('analysis_label');
    if (!printer) throw new Error(text.printerNotSelected);
    const qz = await connect();
    const label = document.querySelector('[data-qz-analysis-label]');
    if (!label) throw new Error(text.printerFailed);
    const pngBase64 = analysisLabelPng(label);
    const config = qz.configs.create(printer, {
      jobName: text.printerAnalysis || 'Grompil analysis label', units: 'in',
      // The DYMO driver otherwise treats the image as portrait and scales it
      // to the label's short edge. Force the 99012 page orientation explicitly.
      orientation: 'landscape',
      size: { width: 89 / 25.4, height: 36 / 25.4 },
      // The PNG is already laid out at 300 dpi and exact label dimensions;
      // automatic fitting against the driver's rotated media can shrink it away.
      density: 300, margins: 0, scaleContent: false,
      colorType: 'grayscale', interpolation: 'nearest-neighbor',
    });
    await qz.print(config, [{ type: 'pixel', format: 'image', flavor: 'base64', data: pngBase64 }]);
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
