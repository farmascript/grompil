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
function grompil_qz_printing_widget(bool $analysisOnly = false): string
{
    $base = fn_appBaseHref();
    $version = rawurlencode(fn_appVersion());
    $qzSettings = grompil_qz_printing_settings();
    $signed = $qzSettings['certificate_path'] !== '' && $qzSettings['private_key_path'] !== '';
    $settingsLabel = fn_t($analysisOnly ? 'qz_printer_analysis_settings' : 'qz_printer_settings');
    $receiptField = $analysisOnly ? ''
        : '<div class="qz-print-dialog__field"><label for="qz-printer-receipt">' . e(fn_t('qz_printer_receipt')) . '</label>'
            . '<select id="qz-printer-receipt" data-qz-select="dispensing_receipt"><option value="">' . e(fn_t('qz_printer_choose')) . '</option></select></div>';
    $dialogHelp = fn_t($analysisOnly ? 'qz_printer_analysis_help' : 'qz_printer_settings_help');

    return '<div class="qz-printing" data-qz-printing'
        . ' data-certificate-url="' . e($base . 'qz_certificate.php') . '"'
        . ' data-signature-url="' . e($base . 'qz_signature.php') . '"'
        . ' data-csrf-token="' . e(csrf_token()) . '"'
        . ' data-signed="' . ($signed ? 'true' : 'false') . '"'
        . ' data-printer-title="' . e($settingsLabel) . '"'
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
        . '<button type="button" class="qz-printing__settings" data-qz-open-settings>'
        . e($settingsLabel) . '</button>'
        . '<span class="qz-printing__status" role="status" data-qz-status></span>'
        . '<dialog class="qz-print-dialog" data-qz-dialog aria-labelledby="qz-print-dialog-title">'
        . '<form method="dialog" class="qz-print-dialog__form">'
        . '<div class="qz-print-dialog__header"><h2 id="qz-print-dialog-title" data-qz-title>' . e($settingsLabel) . '</h2>'
        . '<button type="button" class="qz-print-dialog__close" data-qz-cancel aria-label="' . e(fn_t('close')) . '">×</button></div>'
        . '<p class="qz-print-dialog__help">' . e($dialogHelp) . '</p>'
        . '<p class="qz-print-dialog__connection" data-qz-connect-status>' . e(fn_t('qz_printer_connect')) . '</p>'
        . '<div class="qz-print-dialog__fields">' . $receiptField
        . '<div class="qz-print-dialog__field"><label for="qz-printer-analysis">' . e(fn_t('qz_printer_analysis_label')) . '</label>'
        . '<select id="qz-printer-analysis" data-qz-select="analysis_label"><option value="">' . e(fn_t('qz_printer_choose')) . '</option></select></div></div>'
        . '<div class="qz-print-dialog__actions"><button type="button" class="qz-print-dialog__secondary" data-qz-refresh>' . e(fn_t('qz_printer_refresh')) . '</button>'
        . '<div><button type="button" class="qz-print-dialog__secondary" data-qz-cancel>' . e(fn_t('cancel')) . '</button><button type="button" class="qz-print-dialog__primary" data-qz-save>' . e(fn_t('qz_printer_save')) . '</button></div></div>'
        . '<p class="qz-print-dialog__status" role="status" data-qz-dialog-status></p>'
        . '</form></dialog></div>'
        . '<link rel="stylesheet" href="' . e($base . 'assets/qz-printing.css?v=' . $version) . '">'
        . '<script src="' . e($base . 'assets/qz-tray.js?v=2.3.0') . '"></script>'
        . '<script src="' . e($base . 'assets/qz-printing.js?v=' . $version) . '" defer></script>';
}

/**
 * Read QZ signing paths from deployment-specific settings, with environment
 * variables retained as a fallback for hosts that manage PHP-FPM themselves.
 *
 * @return array{certificate_path:string,private_key_path:string,private_key_passphrase:string}
 */
function grompil_qz_printing_settings(): array
{
    try {
        $settings = grompil_deployment_settings(dirname(__DIR__));
    } catch (Throwable) {
        $settings = [];
    }
    $qzSettings = $settings['qz_printing'] ?? [];
    if (!is_array($qzSettings)) {
        $qzSettings = [];
    }

    $read = static function (string $settingsKey, string $environmentKey) use ($qzSettings): string {
        $value = $qzSettings[$settingsKey] ?? getenv($environmentKey);
        return is_string($value) ? trim($value) : '';
    };

    return [
        'certificate_path' => $read('certificate_path', 'GROMPIL_QZ_CERT_PATH'),
        'private_key_path' => $read('private_key_path', 'GROMPIL_QZ_PRIVATE_KEY_PATH'),
        'private_key_passphrase' => $read('private_key_passphrase', 'GROMPIL_QZ_PRIVATE_KEY_PASSPHRASE'),
    ];
}
