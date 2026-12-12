<?php
/**
 * Local QZ Tray printing bridge and workstation printer selection.
 */
declare(strict_types=1);

/**
 * Render the workstation-local QZ Tray configuration dialog.
 * Printer names are intentionally kept in this browser's local storage: local
 * printers and their Windows driver settings belong to a workstation.
 */
function grompil_qz_printing_widget(): string
{
    $base = fn_appBaseHref();
    $version = rawurlencode(fn_appVersion());
    $certificatePath = trim((string) getenv('GROMPIL_QZ_CERT_PATH'));
    $privateKeyPath = trim((string) getenv('GROMPIL_QZ_PRIVATE_KEY_PATH'));
    $signed = $certificatePath !== '' && $privateKeyPath !== '';

    return '<div class="qz-printing" data-qz-printing'
        . ' data-certificate-url="' . e($base . 'qz_certificate.php') . '"'
        . ' data-signature-url="' . e($base . 'qz_signature.php') . '"'
        . ' data-csrf-token="' . e(csrf_token()) . '"'
        . ' data-signed="' . ($signed ? 'true' : 'false') . '"'
        . ' data-printer-title="' . e(fn_t('qz_printer_settings')) . '"'
        . ' data-printer-receipt="' . e(fn_t('qz_printer_receipt')) . '"'
        . ' data-printer-analysis="' . e(fn_t('qz_printer_analysis_label')) . '"'
        . ' data-printer-choice="' . e(fn_t('qz_printer_choose')) . '"'
        . ' data-printer-refresh="' . e(fn_t('qz_printer_refresh')) . '"'
        . ' data-printer-save="' . e(fn_t('qz_printer_save')) . '"'
        . ' data-printer-cancel="' . e(fn_t('cancel')) . '"'
        . ' data-printer-connect="' . e(fn_t('qz_printer_connect')) . '"'
        . ' data-printer-unavailable="' . e(fn_t('qz_printer_unavailable')) . '"'
        . ' data-printer-not-selected="' . e(fn_t('qz_printer_not_selected')) . '"'
        . ' data-printer-saved="' . e(fn_t('qz_printer_saved')) . '"'
        . ' data-printer-sent="' . e(fn_t('qz_printer_sent')) . '"'
        . ' data-printer-found="' . e(fn_t('qz_printer_found')) . '"'
        . ' data-printer-failed="' . e(fn_t('qz_printer_failed')) . '">'
        . '<button type="button" class="btn btn-sm btn-outline-secondary" data-qz-open-settings>'
        . e(fn_t('qz_printer_settings')) . '</button>'
        . '<span class="small text-secondary ms-2" role="status" data-qz-status></span>'
        . '<dialog class="qz-print-dialog" data-qz-dialog aria-labelledby="qz-print-dialog-title">'
        . '<form method="dialog" class="qz-print-dialog__form">'
        . '<div class="qz-print-dialog__header"><h2 id="qz-print-dialog-title" data-qz-title>' . e(fn_t('qz_printer_settings')) . '</h2>'
        . '<button type="submit" class="btn-close" aria-label="' . e(fn_t('close')) . '"></button></div>'
        . '<p class="small text-secondary" data-qz-connect-status>' . e(fn_t('qz_printer_connect')) . '</p>'
        . '<label class="form-label" for="qz-printer-receipt">' . e(fn_t('qz_printer_receipt')) . '</label>'
        . '<select class="form-select mb-3" id="qz-printer-receipt" data-qz-select="dispensing_receipt"><option value="">' . e(fn_t('qz_printer_choose')) . '</option></select>'
        . '<label class="form-label" for="qz-printer-analysis">' . e(fn_t('qz_printer_analysis_label')) . '</label>'
        . '<select class="form-select" id="qz-printer-analysis" data-qz-select="analysis_label"><option value="">' . e(fn_t('qz_printer_choose')) . '</option></select>'
        . '<div class="d-flex justify-content-between gap-2 mt-4"><button type="button" class="btn btn-outline-secondary" data-qz-refresh>' . e(fn_t('qz_printer_refresh')) . '</button>'
        . '<div class="d-flex gap-2"><button type="button" class="btn btn-outline-secondary" data-qz-cancel>' . e(fn_t('cancel')) . '</button><button type="button" class="btn btn-primary" data-qz-save>' . e(fn_t('qz_printer_save')) . '</button></div></div>'
        . '<p class="small mt-3 mb-0" role="status" data-qz-dialog-status></p>'
        . '</form></dialog></div>'
        . '<link rel="stylesheet" href="' . e($base . 'assets/qz-printing.css?v=' . $version) . '">'
        . '<script src="' . e($base . 'assets/qz-tray.js?v=2.3.0') . '"></script>'
        . '<script src="' . e($base . 'assets/qz-printing.js?v=' . $version) . '" defer></script>';
}
