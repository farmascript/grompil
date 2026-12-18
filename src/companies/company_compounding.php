<?php
/**
 * @date_cre: Fri 2026-12-11
 * @date_mut: Fri 2026-12-18
 * @description: First test-phase workflow for company magistral preparations.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:company_compounding
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/compounding_products.php';
require_once GROMPIL_ROOT . '/includes/qz_printing.php';

$user = require_login();
$company = require_company_context($user);
$scriptName = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'company-compounding.php'));
$isSettingsPage = $scriptName === 'company-settings.php';
$isAnalysisPage = $scriptName === 'company-compounding-analysis.php';
$dedicatedPreparationType = match ($scriptName) {
    'company-compounding-stock.php' => 'stock',
    'company-compounding-semi-finished.php' => 'semi_finished',
    default => null,
};
$isDedicatedPreparationPage = $dedicatedPreparationType !== null;
$isCompanyAdmin = grompil_is_company_administrator($user, $company);
$moduleForAccess = $isSettingsPage ? 'company-settings.php'
    : ($isAnalysisPage ? 'company-compounding-analysis.php'
        : ($isDedicatedPreparationPage ? $scriptName : 'company-compounding.php'));
if ($company === null || !grompil_can_access_module($moduleForAccess, $user, $company)
    || (!$isSettingsPage && !grompil_can_access_module('company-compounding.php', $user, $company))) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
$companyId = (int) $company['id'];
$actorCode = (string) $user['user_code'];
$baseUrl = $scriptName;
if (!$isSettingsPage && !$isAnalysisPage) {
    $legacyTab = (string) ($_GET['tab'] ?? '');
    if ($legacyTab === 'analysis') redirect('company-compounding-analysis.php');
    if ($legacyTab === 'settings') redirect('company-settings.php');
}

$tx = static function (string $command): void {
    db_query_raw('company_compounding.transaction', $command);
};
$nextCounter = static function (string $key, bool $startsAtZero = false) use ($companyId, $actorCode): int {
    $initial = $startsAtZero ? 0 : 1;
    $result = db_query_params(
        'company_compounding.counter_next',
        'INSERT INTO ct_company_compounding_counters (company_id, counter_key, last_value, updated_by_user_code, updated_at)
         VALUES ($1, $2, $3, $4, now())
         ON CONFLICT (company_id, counter_key) DO UPDATE
         SET last_value = ct_company_compounding_counters.last_value + 1,
             updated_by_user_code = EXCLUDED.updated_by_user_code, updated_at = now()
         RETURNING last_value',
        [$companyId, $key, $initial, $actorCode]
    );
    return (int) pg_fetch_result($result, 0, 0);
};
$generateBody = static function (): string {
    $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $body = '';
    for ($i = 0; $i < 4; $i++) {
        $body .= $characters[random_int(0, strlen($characters) - 1)];
    }
    return $body;
};
$formatCode = static fn(string $prefix, string $body): string => $prefix . '-' . substr($body, 0, 2) . '-' . substr($body, 2, 2);
$getGalenicFormLabel = static function (array $form, string $language): string {
    $columns = ['NL' => 'description_nl', 'FR' => 'description_fr', 'EN' => 'description_en', 'DE' => 'description_de'];
    $language = strtoupper($language);
    foreach (array_unique([$language, 'NL', 'FR', 'EN', 'DE']) as $candidate) {
        $column = $columns[$candidate] ?? '';
        if ($column === '') continue;
        $label = trim((string) ($form[$column] ?? ''));
        if ($label !== '') return $label;
    }
    return '';
};
$typeCode = static fn(string $type): string => ['stock' => 'V', 'house_specialty' => 'H', 'semi_finished' => 'F'][$type] ?? 'M';
$cleanDecimal = static function (mixed $value, int $scale = 6): string|false|null {
    if (!is_scalar($value)) return null;
    $value = trim(str_replace(',', '.', (string) $value));
    if ($value === '') return null;
    if (!preg_match('/^\d{1,10}(?:\.\d{1,' . $scale . '})?$/D', $value)) return false;
    return $value;
};
$conversionUnitGroups = [];
$conversionUnitLabels = [];
$activityUnitOptions = [];
$saltConversionUnitOptions = [];
$densityUnitOptions = [];
foreach (dd_varia_get_options('compounding_conversion_units', '_root') as $unitGroup) {
    $groupKey = (string) ($unitGroup['key'] ?? '');
    if ($groupKey === '') continue;
    $groupOptions = dd_varia_get_options('compounding_conversion_units', $groupKey);
    if ($groupOptions === []) continue;
    $conversionUnitGroups[] = ['label' => (string) $unitGroup['label'], 'options' => $groupOptions];
    foreach ($groupOptions as $unitOption) {
        $unitKey = (string) ($unitOption['key'] ?? '');
        if ($unitKey === '') continue;
        $conversionUnitLabels[$unitKey] = (string) $unitOption['label'];
        if ($groupKey === 'density') {
            $densityUnitOptions[$unitKey] = (string) $unitOption['label'];
        }
        if (in_array($groupKey, ['biological_activity', 'mass_mass', 'liquid_concentration'], true)) {
            $activityUnitOptions[$unitKey] = (string) $unitOption['label'];
        }
        if ($unitKey === 'conversion_factor') {
            $saltConversionUnitOptions[$unitKey] = (string) $unitOption['label'];
        }
    }
}
$renderConversionUnitOptions = static function (array $allowedOptions) use ($conversionUnitGroups): string {
    $html = '<option value="">—</option>';
    foreach ($conversionUnitGroups as $group) {
        $options = array_filter($group['options'], static fn(array $option): bool => array_key_exists((string) ($option['key'] ?? ''), $allowedOptions));
        if ($options === []) continue;
        $html .= '<optgroup label="' . e($group['label']) . '">';
        foreach ($options as $option) {
            $html .= '<option value="' . e((string) $option['key']) . '">' . e((string) $option['label']) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
};
$conversionUnitLabel = static fn(mixed $value): string => $conversionUnitLabels[(string) $value] ?? (string) $value;
$tooltipLabel = static function (string $label, string $tooltip): string {
    return '<span tabindex="0" title="' . e($tooltip)
        . '" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="' . e($tooltip) . '" data-compounding-tooltip>' . e($label) . '</span>';
};
$formatQuantity = static function (mixed $value): string {
    if (!is_numeric($value)) return '';
    return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
};
$pdfEscape = static function (string $value): string {
    $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $value);
    if ($encoded === false) $encoded = preg_replace('/[^\x20-\x7E]/', '?', $value) ?? '';
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $encoded);
};
$makePdf = static function (array $lines) use ($pdfEscape): string {
    $pageWidth = 595.0;
    $pageHeight = 842.0;
    $margin = 42.0;
    $y = $pageHeight - $margin;
    $pages = [];
    $commands = [];
    foreach ($lines as $item) {
        $text = trim((string) ($item['text'] ?? ''));
        if ($text === '') {
            $y -= 9;
            continue;
        }
        $max = 92;
        foreach (explode("\n", wordwrap($text, $max, "\n", true)) as $part) {
            if ($y < $margin) {
                $pages[] = implode("\n", $commands);
                $commands = [];
                $y = $pageHeight - $margin;
            }
            $font = !empty($item['bold']) ? 'F2' : 'F1';
            $size = (int) ($item['size'] ?? 10);
            $commands[] = sprintf('BT /%s %d Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET', $font, $size, $margin, $y, $pdfEscape($part));
            $y -= max(14, $size + 4);
        }
    }
    if ($commands !== [] || $pages === []) $pages[] = implode("\n", $commands);
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => ''];
    $pageIds = [];
    $nextId = 3;
    $regularFont = 3 + count($pages) * 2;
    $boldFont = $regularFont + 1;
    foreach ($pages as $pageCommands) {
        $contentId = $nextId++;
        $pageId = $nextId++;
        $objects[$contentId] = '<< /Length ' . strlen($pageCommands) . ">>\nstream\n" . $pageCommands . "\nendstream";
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $pageWidth . ' ' . $pageHeight
            . '] /Resources << /Font << /F1 ' . $regularFont . ' 0 R /F2 ' . $boldFont . ' 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
        $pageIds[] = $pageId;
    }
    $objects[$regularFont] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[$boldFont] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageIds)) . '] /Count ' . count($pageIds) . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= count($objects); $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
    return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
};
$code128Runs = static function (string $value): array {
    static $patterns = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212',
        '112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131',
        '311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321',
        '112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121',
        '313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114',
        '122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212',
        '124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113',
        '114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112',
    ];
    if ($value === '' || preg_match('/^[0-9]+$/D', $value) !== 1) return [];
    $digits = str_split($value);
    if (count($digits) >= 2 && count($digits) % 2 === 0) {
        $codes = [105]; // Code Set C stores two decimal digits in each symbol.
        for ($index = 0; $index < count($digits); $index += 2) $codes[] = ((int) $digits[$index] * 10) + (int) $digits[$index + 1];
    } elseif (count($digits) >= 3) {
        $codes = [104, ord($digits[0]) - 32, 99]; // Keep one leading digit in B, then compact the remaining pairs in C.
        for ($index = 1; $index < count($digits); $index += 2) $codes[] = ((int) $digits[$index] * 10) + (int) $digits[$index + 1];
    } else {
        $codes = [104]; // A one-digit serial uses Code Set B.
        foreach ($digits as $character) $codes[] = ord($character) - 32;
    }
    $checksum = $codes[0];
    foreach (array_slice($codes, 1) as $index => $code) $checksum += ($index + 1) * $code;
    $codes[] = $checksum % 103;
    $codes[] = 106;
    $runs = [];
    $isBar = true;
    foreach ($codes as $code) {
        foreach (str_split($patterns[$code]) as $width) {
            $runs[] = ['bar' => $isBar, 'width' => (int) $width];
            $isBar = !$isBar;
        }
    }
    return $runs;
};
$analysisLabelProfileRoot = dirname(__DIR__, 2) . '/tmpl/labels/analysis/';
$analysisLabelDefaultPath = $analysisLabelProfileRoot . 'default.json';
$analysisLabelDefault = is_file($analysisLabelDefaultPath) && is_readable($analysisLabelDefaultPath)
    ? json_decode((string) file_get_contents($analysisLabelDefaultPath), true)
    : null;
$analysisLabelDefaultProfile = is_array($analysisLabelDefault) ? (string) ($analysisLabelDefault['profile'] ?? '') : '';
$analysisLabelProfiles = [];
foreach (glob($analysisLabelProfileRoot . '*.json') ?: [] as $profilePath) {
    $profileSlug = basename($profilePath, '.json');
    if ($profileSlug === 'default' || preg_match('/^[a-z0-9_-]+$/D', $profileSlug) !== 1 || !is_readable($profilePath)) continue;
    $profileData = json_decode((string) file_get_contents($profilePath), true);
    if (is_array($profileData) && isset($profileData['width_mm'], $profileData['height_mm'])) {
        $analysisLabelProfiles[$profileSlug] = $profileData;
    }
}
$requestedAnalysisLabelProfile = (string) ($_GET['profile'] ?? '');
$analysisLabelProfile = isset($analysisLabelProfiles[$requestedAnalysisLabelProfile])
    ? $requestedAnalysisLabelProfile
    : $analysisLabelDefaultProfile;
$analysisLabelProfilePath = preg_match('/^[a-z0-9_-]+$/D', $analysisLabelProfile) === 1
    ? $analysisLabelProfileRoot . $analysisLabelProfile . '.json'
    : '';
$analysisLabelLayout = $analysisLabelProfilePath !== '' && is_file($analysisLabelProfilePath) && is_readable($analysisLabelProfilePath)
    ? json_decode((string) file_get_contents($analysisLabelProfilePath), true)
    : null;
if (!is_array($analysisLabelLayout)) {
    // Keep label printing and the analysis register available during a partial
    // deployment; the JSON profile remains the editable source of the layout.
    $analysisLabelLayout = [
        'width_mm' => 89, 'height_mm' => 36, 'print_width_mm' => 88.5, 'print_height_mm' => 35.5,
        'content_shift_up_mm' => 3,
        'safe_padding_mm' => ['top' => 1.5, 'right' => 2, 'bottom' => 1, 'left' => 10],
        'header' => [
            'number_column_mm' => 12, 'gap_mm' => 1, 'min_height_mm' => 7, 'number_font_pt' => 14,
            'number_x_mm' => 10, 'number_baseline_from_top_mm' => 7.4, 'description_x_mm' => 23.5,
            'description_font_pt' => 11, 'description_baseline_from_top_mm' => 7.7, 'html_top_shift_mm' => 3.2,
            'description_line_height' => 1.05, 'description_max_height_mm' => 8,
        ],
        'label_gap_mm' => 0.7,
        'details' => [
            'x_mm' => 10, 'font_pt' => 10.5, 'gap_mm' => 0.6, 'line_height' => 1.05,
            'baselines_from_top_mm' => [10.1, 14, 17.9, 21.8], 'synonyms_font_pt' => 9.5,
            'synonyms_baseline_from_top_mm' => 31.7, 'synonyms_max_height_mm' => 5, 'body_min_height_mm' => 19,
        ],
        'barcode' => [
            'x_mm' => 61, 'top_mm' => 10, 'max_width_mm' => 25, 'module_mm' => 0.36,
            'height_mm' => 10, 'html_column_mm' => 30, 'html_shift_right_mm' => 1.5,
        ],
    ];
}
$labelMmToPt = static fn(float $value): float => $value * 72 / 25.4;
$makeAnalysisBarcodeSvg = static function (string $value) use ($code128Runs, $analysisLabelLayout): string {
    $runs = $code128Runs($value);
    if ($runs === []) return '';
    $quiet = 10;
    $moduleCount = array_sum(array_column($runs, 'width')) + $quiet;
    $x = 5;
    $bars = '';
    foreach ($runs as $run) {
        if ($run['bar']) $bars .= '<rect x="' . $x . '" y="0" width="' . $run['width'] . '" height="24"/>';
        $x += $run['width'];
    }
    $moduleMm = (float) ($analysisLabelLayout['barcode']['module_mm'] ?? 0.36);
    $maxWidthMm = (float) ($analysisLabelLayout['barcode']['max_width_mm'] ?? 27);
    $scale = min($moduleMm, $maxWidthMm / $moduleCount);
    $heightMm = (float) ($analysisLabelLayout['barcode']['height_mm'] ?? 10);
    return '<svg class="analysis-barcode" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $moduleCount . ' 24" width="' . number_format($moduleCount * $scale, 2, '.', '') . 'mm" height="' . number_format($heightMm, 2, '.', '') . 'mm" role="img" aria-label="Barcode analysenummer ' . (int) $value . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/>' . $bars . '</svg>';
};
$formatLabelQuantity = static function (mixed $value): string {
    if (!is_numeric($value)) return '';
    return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
};
$analysisLabelHeightMm = static function (array $label) use ($analysisLabelLayout, $formatLabelQuantity): float {
    $fixedHeight = (float) ($analysisLabelLayout['height_mm'] ?? 36);
    if (($analysisLabelLayout['length_mode'] ?? '') !== 'content') return $fixedHeight;

    $details = $analysisLabelLayout['details'] ?? [];
    $barcode = $analysisLabelLayout['barcode'] ?? [];
    $fontPtToMm = static fn(float $pt): float => $pt * 25.4 / 72;
    $baselines = $details['baselines_from_top_mm'] ?? [10.1, 14, 17.9, 21.8];
    $detailFontMm = $fontPtToMm((float) ($details['font_pt'] ?? 10.5));
    $contentBottoms = [
        (float) ($barcode['top_mm'] ?? 10) + (float) ($barcode['height_mm'] ?? 10),
        (float) ($baselines[0] ?? 10.1) + $detailFontMm,
        (float) ($baselines[1] ?? 14) + $detailFontMm,
        (float) ($baselines[2] ?? 17.9) + $detailFontMm,
    ];
    if ($formatLabelQuantity($label['activity_value'] ?? null) !== '') {
        $contentBottoms[] = (float) ($baselines[3] ?? 21.8) + $detailFontMm;
    }
    if (trim((string) ($label['synonyms'] ?? '')) !== '') {
        $contentBottoms[] = (float) ($details['synonyms_baseline_from_top_mm'] ?? 31.7)
            + $fontPtToMm((float) ($details['synonyms_font_pt'] ?? 9.5));
    }
    $bottomPadding = (float) ($analysisLabelLayout['safe_padding_mm']['bottom'] ?? 2);
    return round(max((float) ($analysisLabelLayout['minimum_length_mm'] ?? 36), max($contentBottoms) + $bottomPadding), 2);
};
$makeAnalysisLabelPdf = static function (array $label) use ($pdfEscape, $code128Runs, $formatLabelQuantity, $analysisLabelLayout, $analysisLabelHeightMm, $labelMmToPt): string {
    $pageWidth = $labelMmToPt((float) ($analysisLabelLayout['width_mm'] ?? 89));
    $pageHeight = $labelMmToPt($analysisLabelHeightMm($label));
    $commands = [];
    $write = static function (string $value, float $x, float $y, float $size, bool $bold = false, ?float $maxWidth = null) use (&$commands, $pdfEscape): void {
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $value);
        $estimatedWidth = $encoded === false ? strlen($value) * $size * 0.52 : strlen($encoded) * $size * 0.52;
        $horizontalScale = $maxWidth !== null && $estimatedWidth > $maxWidth
            ? max(65, ($maxWidth / $estimatedWidth) * 100)
            : 100;
        $commands[] = sprintf('BT /%s %.2F Tf %.2F Tz 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold ? 'F2' : 'F1', $size, $horizontalScale, $x, $y, $pdfEscape($value));
    };
    $wrapLabelText = static function (string $value, float $size, float $maxWidth): array {
        $words = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) return [''];
        $maxCharacters = max(1, (int) floor($maxWidth / max(1, $size * 0.52)));
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $encodedWord = iconv('UTF-8', 'Windows-1252//TRANSLIT', $word);
            $wordLength = strlen($encodedWord === false ? $word : $encodedWord);
            if ($wordLength > $maxCharacters) {
                if ($line !== '') { $lines[] = $line; $line = ''; }
                $parts = str_split($encodedWord === false ? $word : $encodedWord, $maxCharacters);
                if (count($parts) > 1) array_push($lines, ...array_slice($parts, 0, -1));
                $line = (string) end($parts);
                continue;
            }
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            $encodedCandidate = iconv('UTF-8', 'Windows-1252//TRANSLIT', $candidate);
            $candidateLength = strlen($encodedCandidate === false ? $candidate : $encodedCandidate);
            if ($line !== '' && $candidateLength > $maxCharacters) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') $lines[] = $line;
        return $lines ?: [''];
    };
    $number = '#' . (int) ($label['serial_number'] ?? 0);
    $material = trim((string) ($label['preferred_name_nl'] ?? ''));
    $header = $analysisLabelLayout['header'] ?? [];
    $details = $analysisLabelLayout['details'] ?? [];
    $barcode = $analysisLabelLayout['barcode'] ?? [];
    $topBaseline = static fn(float $topMm): float => $pageHeight - $labelMmToPt($topMm);
    $write($number, $labelMmToPt((float) ($header['number_x_mm'] ?? 5.5)), $topBaseline((float) ($header['number_baseline_from_top_mm'] ?? 4.2)), (float) ($header['number_font_pt'] ?? 14), true);
    $descriptionX = $labelMmToPt((float) ($header['description_x_mm'] ?? 19));
    $descriptionSize = (float) ($header['description_font_pt'] ?? 11);
    $descriptionMaxWidth = $pageWidth - $descriptionX - $labelMmToPt((float) (($analysisLabelLayout['safe_padding_mm']['right'] ?? 2) + 1));
    $descriptionLines = $wrapLabelText($material, $descriptionSize, $descriptionMaxWidth);
    $descriptionLineStepMm = $descriptionSize * 25.4 / 72 * (float) ($header['description_line_height'] ?? 1.05);
    foreach ($descriptionLines as $lineIndex => $descriptionLine) {
        $write($descriptionLine, $descriptionX, $topBaseline((float) ($header['description_baseline_from_top_mm'] ?? 4.5) + ($lineIndex * $descriptionLineStepMm)), $descriptionSize, true);
    }
    $barcodeRuns = $code128Runs((string) (int) ($label['serial_number'] ?? 0));
    $barcodeQuietModules = 10;
    $barcodeModule = $labelMmToPt((float) ($barcode['module_mm'] ?? 0.36));
    $barcodeModule = min($barcodeModule, $labelMmToPt((float) ($barcode['max_width_mm'] ?? 27)) / max(1, array_sum(array_column($barcodeRuns, 'width')) + $barcodeQuietModules));
    $barcodeX = $labelMmToPt((float) ($barcode['x_mm'] ?? 56)) + (5 * $barcodeModule);
    $barcodeHeight = $labelMmToPt((float) ($barcode['height_mm'] ?? 10));
    $barcodeY = $pageHeight - $labelMmToPt((float) ($barcode['top_mm'] ?? 10)) - $barcodeHeight;
    $barcodeCursor = $barcodeX;
    foreach ($barcodeRuns as $run) {
        if ($run['bar']) $commands[] = sprintf('%.2F %.2F %.2F %.2F re f', $barcodeCursor, $barcodeY, $run['width'] * $barcodeModule, $barcodeHeight);
        $barcodeCursor += $run['width'] * $barcodeModule;
    }
    $lot = trim((string) ($label['supplier_lot_number'] ?? ''));
    $expiry = trim((string) ($label['expires_on'] ?? ''));
    $location = trim((string) ($label['location_code'] ?? '')) ?: '—';
    $synonyms = trim((string) ($label['synonyms'] ?? ''));
    $activity = $formatLabelQuantity($label['activity_value'] ?? null);
    $activityText = $activity !== '' ? $activity . ' ' . trim((string) ($label['activity_unit'] ?? '')) : '';
    $detailX = $labelMmToPt((float) ($details['x_mm'] ?? 5.5));
    $detailBaselines = $details['baselines_from_top_mm'] ?? [10.1, 14, 17.9, 21.8];
    $detailSize = (float) ($details['font_pt'] ?? 10.5);
    $write(fn_t('compounding_label_lot_short') . ': ' . ($lot !== '' ? $lot : '—'), $detailX, $topBaseline((float) ($detailBaselines[0] ?? 10.1)), $detailSize);
    $write(fn_t('compounding_label_expiry_short') . ': ' . ($expiry !== '' ? $expiry : '—'), $detailX, $topBaseline((float) ($detailBaselines[1] ?? 14)), $detailSize);
    $write(fn_t('compounding_label_location_short') . ': ' . $location, $detailX, $topBaseline((float) ($detailBaselines[2] ?? 17.9)), $detailSize);
    if ($activityText !== '') $write(fn_t('compounding_label_activity_short') . ': ' . $activityText, $detailX, $topBaseline((float) ($detailBaselines[3] ?? 21.8)), $detailSize);
    if ($synonyms !== '') {
        $write(fn_t('compounding_label_synonyms_short') . ': ' . $synonyms, $detailX, $topBaseline((float) ($details['synonyms_baseline_from_top_mm'] ?? 31.7)), (float) ($details['synonyms_font_pt'] ?? 9.5), false, $pageWidth - $detailX - $labelMmToPt((float) (($analysisLabelLayout['safe_padding_mm']['right'] ?? 2) + 1)));
    }
    $shiftUpPt = $labelMmToPt((float) ($analysisLabelLayout['content_shift_up_mm'] ?? 0));
    $content = "q\n1 0 0 1 0 " . sprintf('%.2F', $shiftUpPt) . " cm\n" . implode("\n", $commands) . "\nQ";
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . sprintf('%.2F %.2F', $pageWidth, $pageHeight)
            . '] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        6 => '<< /Length ' . strlen($content) . ">>\nstream\n" . $content . "\nendstream",
    ];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= count($objects); $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
    return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
};
$flashKey = (string) ($_GET['result'] ?? '');
$flashMap = [
    'created' => ['success', 'compounding_created'],
    'deleted' => ['success', 'compounding_deleted'],
    'saved' => ['success', 'compounding_saved'],
    'formula_reopened' => ['warning', 'compounding_formula_reopened'],
    'excipient_deleted' => ['success', 'compounding_excipient_deleted'],
    'synonym_saved' => ['success', 'compounding_synonym_saved'],
    'synonym_deleted' => ['success', 'compounding_synonym_deleted'],
    'synonym_exists' => ['warning', 'compounding_synonym_exists'],
    'pot_saved' => ['success', 'compounding_pot_saved'],
    'pot_inactive' => ['success', 'compounding_pot_inactive'],
    'pot_reactivated' => ['success', 'compounding_pot_reactivated'],
    'pot_updated' => ['success', 'compounding_pot_updated'],
    'settings_saved' => ['success', 'compounding_settings_saved'],
    'packaging_saved' => ['success', 'compounding_packaging_saved'],
    'validated' => ['success', 'compounding_validated'],
    'invalid' => ['danger', 'compounding_invalid'],
    'out_of_tolerance' => ['danger', 'compounding_out_of_tolerance'],
    'missing_pot' => ['danger', 'compounding_missing_pot'],
    'pot_empty' => ['danger', 'compounding_pot_empty'],
    'wrong_pot' => ['danger', 'compounding_wrong_pot'],
    'storage_error' => ['danger', 'compounding_storage_error'],
    'error' => ['danger', 'compounding_save_failed'],
];

if (isset($_GET['api']) && (string) $_GET['api'] === 'materials') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    try {
        $rawTerm = is_scalar($_GET['q'] ?? null) ? (string) $_GET['q'] : '';
        $anywhereSearch = preg_match('/^\s/u', $rawTerm) === 1;
        $term = trim($rawTerm);
        $searchWords = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $likePattern = $anywhereSearch
            ? '%' . implode('%', $searchWords) . '%'
            : implode('%', $searchWords) . '%';
        $compactCode = preg_replace('/[ .-]/', '', $term) ?? '';
        $isCnk = preg_match('/^05[0-9]{5}$/D', $compactCode) === 1;
        $termLength = function_exists('mb_strlen') ? mb_strlen($term, 'UTF-8') : strlen($term);
        if (!$isCnk && ($termLength < 3 || preg_match('/^[0-9 .-]+$/D', $term) === 1)) {
            echo '[]';
            exit;
        }
        $pageSizeResult = db_query_params(
            'company_compounding.chemical_search_page_size',
            'SELECT COALESCE((SELECT chemical_results_per_page FROM ct_company_compounding_settings WHERE company_id=$1),20) AS page_size',
            [$companyId]
        );
        $pageSize = min(100, max(5, (int) pg_fetch_result($pageSizeResult, 0, 'page_size')));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $pageNumber = is_int($requestedPage) && $requestedPage > 0 ? min($requestedPage, 1000000) : 1;
        $pageOffset = ($pageNumber - 1) * $pageSize;
        $locationOnly = is_scalar($_GET['location_only'] ?? null) && (string) $_GET['location_only'] === '1';
        $chemicals = db_query_params(
            'company_compounding.chemical_search',
            'WITH chemical_names AS (
                SELECT chemical.cnk,
                       COALESCE(
                           NULLIF(MAX(chemical.omschr) FILTER (WHERE chemical.standaard = \'Y\' AND chemical.taalcode = \'N\'), \'\'),
                           NULLIF(MAX(chemical.omschr) FILTER (WHERE chemical.standaard = \'Y\' AND chemical.taalcode = \'F\'), \'\'),
                           MAX(chemical.omschr)
                       ) AS name
                FROM public.xt_chem chemical
                WHERE chemical.taalcode IN (\'N\', \'F\')
                  AND (($1 <> \'\' AND chemical.cnk = $1)
                    OR ($1 = \'\' AND (
                        lower(chemical.omschr) LIKE lower($2)
                        OR EXISTS (
                            SELECT 1 FROM ct_company_compounding_raw_material_synonyms company_alias
                            WHERE company_alias.company_id=$5 AND lower(company_alias.synonym) LIKE lower($2)
                              AND (
                                  EXISTS (SELECT 1 FROM public.xt_compounding_raw_material_sources source
                                          WHERE source.raw_material_id=company_alias.raw_material_id AND source.external_id=chemical.cnk)
                                  OR EXISTS (SELECT 1 FROM public.xt_compounding_reimbursement_codes reimbursement
                                             WHERE reimbursement.raw_material_id=company_alias.raw_material_id AND reimbursement.reimbursement_code=chemical.cnk)
                              )
                        )
                    )))
                GROUP BY chemical.cnk
            ),
            mapped AS (
                SELECT chemical_names.cnk, chemical_names.name, linked.raw_material_id
                FROM chemical_names
                LEFT JOIN LATERAL (
                    SELECT source.raw_material_id
                    FROM (
                        SELECT reimbursement.raw_material_id, 1 AS priority, reimbursement.valid_from AS effective_date
                        FROM public.xt_compounding_reimbursement_codes reimbursement
                        WHERE reimbursement.reimbursement_code = chemical_names.cnk
                        UNION ALL
                        SELECT catalog_source.raw_material_id, 2 AS priority, catalog_source.valid_from AS effective_date
                        FROM public.xt_compounding_raw_material_sources catalog_source
                        WHERE catalog_source.external_id = chemical_names.cnk
                    ) source
                    ORDER BY source.priority, source.effective_date DESC NULLS LAST
                    LIMIT 1
                ) linked ON TRUE
            ),
            filtered AS (
                SELECT mapped.*, count(*) OVER () AS total_count
                FROM mapped
                WHERE NOT $6::BOOLEAN OR EXISTS (
                    SELECT 1
                    FROM dt_company_compounding_analysis_register pot
                    WHERE pot.company_id = $5
                      AND pot.raw_material_id = mapped.raw_material_id
                      AND btrim(pot.location_code) <> \'\'
                )
            ),
            matches AS (
                SELECT filtered.*
                FROM filtered
                ORDER BY CASE WHEN filtered.cnk = $1 AND $1 <> \'\' THEN 0 ELSE 1 END,
                         lower(filtered.name), filtered.cnk
                LIMIT $3 OFFSET $4
            )
            SELECT matches.cnk, matches.name, matches.total_count, matches.raw_material_id,
                   locations.location_code
            FROM matches
            LEFT JOIN LATERAL (
                SELECT string_agg(DISTINCT btrim(pot.location_code), \', \' ORDER BY btrim(pot.location_code)) AS location_code
                FROM dt_company_compounding_analysis_register pot
                WHERE pot.company_id = $5
                  AND pot.raw_material_id = matches.raw_material_id
                  AND btrim(pot.location_code) <> \'\'
            ) locations ON TRUE
            ORDER BY CASE WHEN matches.cnk = $1 AND $1 <> \'\' THEN 0 ELSE 1 END,
                     lower(matches.name), matches.cnk',
            [$isCnk ? $compactCode : '', $isCnk ? '' : $likePattern, $pageSize, $pageOffset, $companyId, $locationOnly ? 'true' : 'false']
        );
        $items = [];
        while ($row = pg_fetch_assoc($chemicals)) {
            $items[] = ['id' => $row['raw_material_id'] !== null ? (int) $row['raw_material_id'] : null,
                'total_count' => (int) $row['total_count'],
                'cnk' => (string) $row['cnk'], 'location_code' => (string) ($row['location_code'] ?? ''),
                'name' => (string) $row['name']];
        }
        echo json_encode($items, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable) {
        http_response_code(503);
        echo '[]';
    }
    exit;
}

if (isset($_GET['api']) && (string) $_GET['api'] === 'analysis-pot') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $lineId = filter_var($_GET['line_id'] ?? null, FILTER_VALIDATE_INT);
    $serial = filter_var($_GET['serial'] ?? null, FILTER_VALIDATE_INT);
    if (!$lineId || $lineId < 1 || !$serial || $serial < 1) {
        echo json_encode(['found' => false]);
        exit;
    }
    try {
        $potCheck = db_query_params(
            'company_compounding.analysis_pot_check',
            'SELECT line.raw_material_id AS expected_material_id, pot.raw_material_id AS scanned_material_id
             FROM dt_company_compounding_preparation_lines line
             JOIN dt_company_compounding_analysis_register pot
               ON pot.company_id=line.company_id AND pot.serial_number=$4
             WHERE line.company_id=$1 AND line.preparation_id=$2 AND line.id=$3',
            [$companyId, (int) ($_GET['preparation_id'] ?? 0), $lineId, $serial]
        );
        $match = pg_fetch_assoc($potCheck) ?: null;
        echo json_encode([
            'found' => $match !== null,
            'matches' => $match !== null && ($match['expected_material_id'] === null
                || (int) $match['expected_material_id'] === (int) $match['scanned_material_id']),
        ]);
    } catch (Throwable) {
        http_response_code(503);
        echo json_encode(['found' => false]);
    }
    exit;
}

if (isset($_GET['api']) && in_array((string) $_GET['api'], ['patients', 'caregivers'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $term = is_scalar($_GET['q'] ?? null) ? trim((string) $_GET['q']) : '';
    $matches = [];
    $length = function_exists('mb_strlen') ? mb_strlen($term, 'UTF-8') : strlen($term);
    if ($length >= 3 && $length <= 100) {
        try {
            if ((string) $_GET['api'] === 'patients') {
                $terms = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [$term];
                $params = [$companyId];
                $predicates = [];
                if (preg_match('/^[A-Z0-9]{6}$/iD', $term) === 1) {
                    $params[] = strtoupper($term);
                    $predicates[] = 'customer_code=$' . count($params);
                }
                if (count($terms) === 1) {
                    $params[] = $terms[0] . '%';
                    $p = '$' . count($params);
                    $predicates[] = 'lower(name_first) LIKE lower(' . $p . ')';
                    $predicates[] = 'lower(name_last) LIKE lower(' . $p . ')';
                } else {
                    for ($split = 1; $split < count($terms); $split++) {
                        $left = implode(' ', array_slice($terms, 0, $split)) . '%';
                        $right = implode(' ', array_slice($terms, $split)) . '%';
                        $params[] = $left;
                        $leftParam = '$' . count($params);
                        $params[] = $right;
                        $rightParam = '$' . count($params);
                        $predicates[] = '(lower(name_last) LIKE lower(' . $leftParam . ') AND lower(name_first) LIKE lower(' . $rightParam . '))';
                        $predicates[] = '(lower(name_first) LIKE lower(' . $leftParam . ') AND lower(name_last) LIKE lower(' . $rightParam . '))';
                    }
                }
                $query = db_query_params('company_compounding.patient_search',
                    'SELECT customer_code, name_first, name_last FROM bt_customers
                     WHERE company_id=$1 AND is_active AND (' . implode(' OR ', $predicates) . ')
                     ORDER BY lower(name_last),lower(name_first),customer_code LIMIT 12', $params);
                while ($row = pg_fetch_assoc($query)) {
                    $matches[] = ['code' => (string) $row['customer_code'], 'name' => trim((string) $row['name_first'] . ' ' . (string) $row['name_last'])];
                }
            } else {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtolower($term));
                $pattern = '%' . $escaped . '%';
                $query = db_query_params('company_compounding.caregiver_search',
                    "SELECT caregiver_code, name_first, name_last, title FROM bt_caregivers
                     WHERE (owner_company_id IS NULL OR owner_company_id=$1) AND is_active
                       AND (lower(name_first) LIKE $2 OR lower(name_last) LIKE $2
                            OR lower(name_first || ' ' || name_last) LIKE $2
                            OR lower(name_last || ' ' || name_first) LIKE $2)
                     ORDER BY lower(name_last),lower(name_first),caregiver_code LIMIT 12", [$companyId, $pattern]);
                while ($row = pg_fetch_assoc($query)) {
                    $matches[] = ['code' => (string) $row['caregiver_code'], 'name' => trim((string) $row['name_first'] . ' ' . (string) $row['name_last']), 'title' => (string) ($row['title'] ?? '')];
                }
            }
            echo json_encode($matches, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable) {
            http_response_code(503);
            echo '[]';
        }
    } else {
        echo '[]';
    }
    exit;
}

if (isset($_GET['pdf_revision'])) {
    $pdfRevisionId = filter_var($_GET['pdf_revision'], FILTER_VALIDATE_INT);
    try {
        $revisionResult = db_query_params('company_compounding.pdf_revision_load',
            'SELECT preparation.id, event.event_data->>\'previous_pdf_path\' AS pdf_path,
                    event.event_data->>\'previous_p_code\' AS p_code
             FROM dt_company_compounding_events event
             JOIN dt_company_compounding_preparations preparation
               ON preparation.company_id=event.company_id AND preparation.id=event.preparation_id
             WHERE event.company_id=$1 AND event.id=$2 AND event.event_key=\'formula_reopened\'',
            [$companyId, $pdfRevisionId ?: 0]);
        $revisionPdf = pg_fetch_assoc($revisionResult) ?: null;
        $pdfPath = trim((string) ($revisionPdf['pdf_path'] ?? ''));
        $privateRoot = trim((string) getenv('GROMPIL_PRIVATE_STORAGE_DIR'));
        if ($privateRoot === '') $privateRoot = dirname(GROMPIL_ROOT) . DIRECTORY_SEPARATOR . 'grompil_private';
        $expectedDirectory = realpath(rtrim($privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'compounding' . DIRECTORY_SEPARATOR . $companyId);
        $realPdfPath = $pdfPath !== '' ? realpath($pdfPath) : false;
        if ($revisionPdf === null || $expectedDirectory === false || $realPdfPath === false
            || !str_starts_with($realPdfPath, $expectedDirectory . DIRECTORY_SEPARATOR)
            || !is_file($realPdfPath) || !is_readable($realPdfPath)) {
            grompil_show_error(404, 22826, fn_t('compounding_pdf_unavailable'), 'Historische protocol-PDF niet beschikbaar');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Z0-9._-]/i', '_', (string) $revisionPdf['p_code']) . '-historisch.pdf"');
        header('Content-Length: ' . (string) filesize($realPdfPath));
        header('Cache-Control: private, no-store');
        readfile($realPdfPath);
    } catch (GrompilDatabaseQueryException) {
        grompil_show_error(503, 72011, fn_t('compounding_unavailable'), 'Magistrale module niet beschikbaar');
    }
    exit;
}
if (isset($_GET['pdf'])) {
    $pdfId = filter_var($_GET['pdf'], FILTER_VALIDATE_INT);
    try {
        $pdfResult = db_query_params(
            'company_compounding.pdf_load',
            'SELECT id, m_code, p_code, protocol_pdf_path FROM dt_company_compounding_preparations
             WHERE company_id=$1 AND id=$2 AND status=\'validated\' AND protocol_pdf_path <> \'\'',
            [$companyId, $pdfId ?: 0]
        );
        $pdfRow = pg_fetch_assoc($pdfResult) ?: null;
        $pdfPath = trim((string) ($pdfRow['protocol_pdf_path'] ?? ''));
        if ($pdfRow === null || !is_file($pdfPath) || !is_readable($pdfPath)) {
            grompil_show_error(404, 22826, fn_t('compounding_pdf_unavailable'), 'Protocol niet beschikbaar');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Z0-9._-]/i', '_', (string) $pdfRow['p_code']) . '.pdf"');
        header('Content-Length: ' . (string) filesize($pdfPath));
        header('Cache-Control: private, no-store');
        readfile($pdfPath);
    } catch (GrompilDatabaseQueryException) {
        grompil_show_error(503, 72011, fn_t('compounding_unavailable'), 'Magistrale module niet beschikbaar');
    }
    exit;
}
if (isset($_GET['label'])) {
    $serial = filter_var($_GET['label'], FILTER_VALIDATE_INT);
    try {
        $labelResult = db_query_params('company_compounding.analysis_label_load',
            'SELECT pot.serial_number, pot.supplier_lot_number, pot.expires_on, pot.location_code,
                    pot.pot_strength::TEXT AS activity_value, pot.pot_strength_unit AS activity_unit,
                    material.preferred_name_nl,
                    COALESCE((
                        SELECT string_agg(synonym.synonym, \', \' ORDER BY lower(synonym.synonym), synonym.id)
                        FROM ct_company_compounding_raw_material_synonyms synonym
                        WHERE synonym.company_id=pot.company_id AND synonym.raw_material_id=pot.raw_material_id
                    ), \'\') AS synonyms
             FROM dt_company_compounding_analysis_register pot
             JOIN xt_compounding_raw_materials material ON material.id=pot.raw_material_id
             WHERE pot.company_id=$1 AND pot.serial_number=$2', [$companyId, $serial ?: 0]);
        $label = pg_fetch_assoc($labelResult) ?: null;
        if ($label === null) grompil_show_error(404, 22826, fn_t('compounding_pdf_unavailable'), 'Etiket niet beschikbaar');
        $labelPadding = $analysisLabelLayout['safe_padding_mm'] ?? [];
        $labelWidthMm = (float) ($analysisLabelLayout['width_mm'] ?? 89);
        $labelHeightMm = $analysisLabelHeightMm($label);
        $labelNumberColumnMm = (float) ($analysisLabelLayout['header']['number_column_mm'] ?? 12);
        $labelNumberFontPt = (float) ($analysisLabelLayout['header']['number_font_pt'] ?? 14);
        $labelDescriptionFontPt = (float) ($analysisLabelLayout['header']['description_font_pt'] ?? 11);
        $labelBarcodeMaxWidthMm = (float) ($analysisLabelLayout['barcode']['max_width_mm'] ?? 25);
        $labelBarcodeHeightMm = (float) ($analysisLabelLayout['barcode']['height_mm'] ?? 10);
        $labelBarcodeColumnMm = (float) ($analysisLabelLayout['barcode']['html_column_mm'] ?? 30);
        $labelBarcodeHtmlShiftMm = (float) ($analysisLabelLayout['barcode']['html_shift_right_mm'] ?? 1.5);
        $labelPrintWidthMm = (float) ($analysisLabelLayout['print_width_mm'] ?? ($labelWidthMm - 0.5));
        $labelPrintHeightMm = (float) ($analysisLabelLayout['print_height_mm'] ?? ($labelHeightMm - 0.5));
        $labelHeader = $analysisLabelLayout['header'] ?? [];
        $labelDetails = $analysisLabelLayout['details'] ?? [];
        $labelHeaderTopShiftMm = (float) ($labelHeader['html_top_shift_mm'] ?? 3.2);
        $labelContentShiftUpMm = (float) ($analysisLabelLayout['content_shift_up_mm'] ?? 0);
        $labelQzPrint = is_array($analysisLabelLayout['qz_print'] ?? null) ? $analysisLabelLayout['qz_print'] : [];
        $labelQzPrintAttributes = '';
        if ($labelQzPrint !== []) {
            $labelQzPrintAttributes = ' data-qz-page-width-mm="' . number_format($labelWidthMm, 2, '.', '') . '"'
                . ' data-qz-page-height-mm="' . number_format($labelHeightMm, 2, '.', '') . '"'
                . ' data-qz-units="' . e((string) ($labelQzPrint['units'] ?? 'mm')) . '"'
                . ' data-qz-orientation="' . e((string) ($labelQzPrint['orientation'] ?? '')) . '"'
                . ' data-qz-margins-mm="' . number_format((float) ($labelQzPrint['margins_mm'] ?? 0), 2, '.', '') . '"'
                . ' data-qz-scale-content="' . (!empty($labelQzPrint['scale_content']) ? 'true' : 'false') . '"'
                . ' data-qz-inherit-pdf-size="' . (!empty($labelQzPrint['inherit_pdf_size']) ? 'true' : 'false') . '"'
                . ' data-qz-size-custom="' . (!empty($labelQzPrint['custom_size']) ? 'true' : 'false') . '"';
        }
        $profileOptions = '';
        foreach ($analysisLabelProfiles as $profileSlug => $profileData) {
            $profileTitle = trim((string) ($profileData['printer'] ?? $profileSlug)) . ' — ' . trim((string) ($profileData['media'] ?? ''));
            $profileOptions .= '<option value="' . e($profileSlug) . '"' . ($profileSlug === $analysisLabelProfile ? ' selected' : '') . '>' . e($profileTitle) . '</option>';
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="' . e(strtolower((string) ($_SESSION['language'] ?? 'NL'))) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e(fn_t('compounding_pot_id')) . ' #' . (int) $label['serial_number'] . '</title>'
            . '<style>
                @page{size:' . number_format($labelWidthMm, 2, '.', '') . 'mm ' . number_format($labelHeightMm, 2, '.', '') . 'mm;margin:0}
                *{box-sizing:border-box}
                body{font:14px Arial,sans-serif;color:#111;margin:1.5rem;background:#f3f4f6}
                .print-help{margin:0 0 .75rem;color:#374151;font-size:14px}
                .label-profile-selector{display:flex;align-items:center;gap:.5rem;margin:0 0 .75rem;color:#374151;font-size:14px}
                .label-profile-selector select{min-height:2rem;padding:.2rem .4rem;border:1px solid #9ca3af;border-radius:.25rem;background:#fff;font:inherit}
                .label{width:' . number_format($labelWidthMm, 2, '.', '') . 'mm;height:' . number_format($labelHeightMm, 2, '.', '') . 'mm;padding:' . number_format((float) ($labelPadding['top'] ?? 1.5), 2, '.', '') . 'mm ' . number_format((float) ($labelPadding['right'] ?? 2), 2, '.', '') . 'mm ' . number_format((float) ($labelPadding['bottom'] ?? 1), 2, '.', '') . 'mm ' . number_format((float) ($labelPadding['left'] ?? 10), 2, '.', '') . 'mm;background:#fff;border:1px solid #aaa;display:flex;flex-direction:column;gap:' . number_format((float) ($analysisLabelLayout['label_gap_mm'] ?? 0.7), 2, '.', '') . 'mm;overflow:hidden}
                .label-head{display:grid;grid-template-columns:' . number_format($labelNumberColumnMm, 2, '.', '') . 'mm minmax(0,1fr);gap:' . number_format((float) ($labelHeader['gap_mm'] ?? 1), 2, '.', '') . 'mm;align-items:start;min-height:' . number_format((float) ($labelHeader['min_height_mm'] ?? 7), 2, '.', '') . 'mm;position:relative;top:' . number_format($labelHeaderTopShiftMm, 2, '.', '') . 'mm}
                .label>*{transform:translateY(-' . number_format($labelContentShiftUpMm, 2, '.', '') . 'mm)}
                .number{font-size:' . number_format($labelNumberFontPt, 2, '.', '') . 'pt;line-height:1;font-weight:700;white-space:nowrap}
                .material{font-size:' . number_format($labelDescriptionFontPt, 2, '.', '') . 'pt;line-height:' . number_format((float) ($labelHeader['description_line_height'] ?? 1.05), 2, '.', '') . ';font-weight:700;overflow-wrap:anywhere;max-height:' . number_format((float) ($labelHeader['description_max_height_mm'] ?? 8), 2, '.', '') . 'mm;overflow:hidden}
                .label-body{display:grid;grid-template-columns:minmax(0,1fr) ' . number_format($labelBarcodeColumnMm, 2, '.', '') . 'mm;gap:' . number_format((float) ($labelHeader['gap_mm'] ?? 1), 2, '.', '') . 'mm;align-items:center;min-height:' . number_format((float) ($labelDetails['body_min_height_mm'] ?? 19), 2, '.', '') . 'mm}
                .details{display:flex;flex-direction:column;gap:' . number_format((float) ($labelDetails['gap_mm'] ?? 0.6), 2, '.', '') . 'mm;font-size:' . number_format((float) ($labelDetails['font_pt'] ?? 10.5), 2, '.', '') . 'pt;line-height:' . number_format((float) ($labelDetails['line_height'] ?? 1.05), 2, '.', '') . ';min-width:0}
                .detail{min-width:0;overflow-wrap:anywhere}
                .detail-synonyms{max-height:' . number_format((float) ($labelDetails['synonyms_max_height_mm'] ?? 5), 2, '.', '') . 'mm;overflow:hidden}
                .analysis-barcode{display:block;width:auto;max-width:' . number_format($labelBarcodeMaxWidthMm, 2, '.', '') . 'mm;height:' . number_format($labelBarcodeHeightMm, 2, '.', '') . 'mm;background:#fff;justify-self:end;transform:translateX(' . number_format($labelBarcodeHtmlShiftMm, 2, '.', '') . 'mm)}
                .detail strong{font-weight:700}
                @media print{
                    html,body{width:' . number_format($labelWidthMm, 2, '.', '') . 'mm;height:' . number_format($labelHeightMm, 2, '.', '') . 'mm;min-height:0;max-height:' . number_format($labelHeightMm, 2, '.', '') . 'mm;margin:0;padding:0;overflow:hidden!important;background:#fff}
                    .print-help,.label-profile-selector,.print-button,.qz-printing{display:none!important}
                    .label{position:absolute;inset:0 auto auto 0;width:' . number_format($labelPrintWidthMm, 2, '.', '') . 'mm;height:' . number_format($labelPrintHeightMm, 2, '.', '') . 'mm;margin:0;border:0;padding:' . number_format((float) ($labelPadding['top'] ?? 1.5), 2, '.', '') . 'mm ' . number_format((float) ($labelPadding['right'] ?? 2), 2, '.', '') . 'mm ' . number_format((float) ($labelPadding['bottom'] ?? 1), 2, '.', '') . 'mm ' . number_format((float) ($labelPadding['left'] ?? 10), 2, '.', '') . 'mm;break-inside:avoid;page-break-inside:avoid}
                }
            </style></head><body>'
            . '<p class="print-help">' . e(fn_t('compounding_label_print_setup')) . '</p>'
            . '<div class="label-profile-selector"><label for="analysis-label-profile">' . e(fn_t('compounding_label_profile')) . '</label><select id="analysis-label-profile" data-analysis-label-profile data-selected-profile="' . e($analysisLabelProfile) . '">' . $profileOptions . '</select><span>' . e(fn_t('compounding_label_profile_help')) . '</span></div>'
            . '<main class="label" data-qz-analysis-label><header class="label-head"><div class="number">#' . (int) $label['serial_number'] . '</div><div class="material">' . e((string) $label['preferred_name_nl']) . '</div></header>'
            . '<div class="label-body"><div class="details"><div class="detail"><strong>' . e(fn_t('compounding_label_lot_short')) . ':</strong> ' . e((string) $label['supplier_lot_number']) . '</div>'
            . '<div class="detail"><strong>' . e(fn_t('compounding_label_expiry_short')) . ':</strong> ' . e((string) ($label['expires_on'] ?? '—')) . '</div>'
            . '<div class="detail"><strong>' . e(fn_t('compounding_label_location_short')) . ':</strong> ' . e((string) ($label['location_code'] ?: '—')) . '</div>'
            . ($formatLabelQuantity($label['activity_value'] ?? null) !== '' ? '<div class="detail"><strong>' . e(fn_t('compounding_label_activity_short')) . ':</strong> ' . e($formatLabelQuantity($label['activity_value'])) . ' ' . e(trim((string) ($label['activity_unit'] ?? ''))) . '</div>' : '')
            . '</div>' . $makeAnalysisBarcodeSvg((string) (int) $label['serial_number']) . '</div>'
            . (trim((string) ($label['synonyms'] ?? '')) !== '' ? '<div class="detail detail-synonyms"><strong>' . e(fn_t('compounding_label_synonyms_short')) . ':</strong> ' . e((string) $label['synonyms']) . '</div>' : '')
            . '</main>'
            . '<button class="print-button" type="button" data-qz-print="analysis_label" data-pdf-base64="' . e(base64_encode($makeAnalysisLabelPdf($label))) . '"' . $labelQzPrintAttributes . '>' . e(fn_t('qz_print_label_direct')) . '</button>'
            . '<button class="print-button" type="button" onclick="window.print()">' . e(fn_t('compounding_print_label')) . '</button>'
            . grompil_qz_printing_widget(true) . '</body></html>';
    } catch (GrompilDatabaseQueryException) {
        grompil_show_error(503, 72011, fn_t('compounding_unavailable'), 'Magistrale module niet beschikbaar');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('company_compounding');
    $action = (string) ($_POST['action'] ?? '');
    if (in_array($action, ['save_settings', 'save_packaging', 'deactivate_packaging', 'save_synonym', 'delete_synonym', 'delete_preparation'], true) && !$isCompanyAdmin) {
        grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
    }
    try {
        if ($action === 'delete_preparation') {
            $deleteId = filter_var($_POST['preparation_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$deleteId || $deleteId < 1) redirect($baseUrl . '?result=invalid');
            $tx('BEGIN');
            try {
                $fileResult = db_query_params('company_compounding.delete_preparation_pdf_lookup',
                    'SELECT protocol_pdf_path FROM dt_company_compounding_preparations WHERE company_id=$1 AND id=$2',
                    [$companyId, $deleteId]);
                $fileRow = pg_fetch_assoc($fileResult) ?: null;
                if ($fileRow === null) throw new DomainException('not_found');
                db_query_params('company_compounding.delete_preparation_weighings',
                    'DELETE FROM dt_company_compounding_weighings WHERE company_id=$1 AND preparation_id=$2', [$companyId, $deleteId]);
                db_query_params('company_compounding.delete_preparation_events',
                    'DELETE FROM dt_company_compounding_events WHERE company_id=$1 AND preparation_id=$2', [$companyId, $deleteId]);
                db_query_params('company_compounding.delete_preparation_lines',
                    'DELETE FROM dt_company_compounding_preparation_lines WHERE company_id=$1 AND preparation_id=$2', [$companyId, $deleteId]);
                db_query_params('company_compounding.delete_preparation',
                    'DELETE FROM dt_company_compounding_preparations WHERE company_id=$1 AND id=$2', [$companyId, $deleteId]);
                $tx('COMMIT');
            } catch (Throwable $error) {
                try { $tx('ROLLBACK'); } catch (Throwable) {}
                throw $error;
            }
            $privateRoot = trim((string) getenv('GROMPIL_PRIVATE_STORAGE_DIR'));
            if ($privateRoot === '') $privateRoot = dirname(GROMPIL_ROOT) . DIRECTORY_SEPARATOR . 'grompil_private';
            $expectedDirectory = realpath(rtrim($privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'compounding' . DIRECTORY_SEPARATOR . $companyId);
            $storedPdfPath = trim((string) ($fileRow['protocol_pdf_path'] ?? ''));
            $storedPdfRealPath = $storedPdfPath !== '' ? realpath($storedPdfPath) : false;
            if ($expectedDirectory !== false && $storedPdfRealPath !== false
                && str_starts_with($storedPdfRealPath, $expectedDirectory . DIRECTORY_SEPARATOR) && is_file($storedPdfRealPath)) {
                @unlink($storedPdfRealPath);
            }
            redirect($baseUrl . '?result=deleted');
        }
        if ($action === 'delete_excipient') {
            $deletePreparationId = filter_var($_POST['preparation_id'] ?? null, FILTER_VALIDATE_INT);
            $deleteLineId = filter_var($_POST['delete_line_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$deletePreparationId || $deletePreparationId < 1 || !$deleteLineId || $deleteLineId < 1) {
                redirect($baseUrl . '?result=invalid');
            }
            $tx('BEGIN');
            try {
                $editableResult = db_query_params('company_compounding.excipient_delete_validate',
                    'SELECT status FROM dt_company_compounding_preparations WHERE company_id=$1 AND id=$2',
                    [$companyId, $deletePreparationId]);
                $editable = pg_fetch_assoc($editableResult) ?: null;
                if ($editable === null || in_array($editable['status'], ['validated', 'cancelled'], true)) {
                    throw new DomainException('not_editable');
                }
                $lineResult = db_query_params('company_compounding.excipient_delete_line_validate',
                    'SELECT ingredient_text FROM dt_company_compounding_preparation_lines
                     WHERE company_id=$1 AND preparation_id=$2 AND id=$3 AND line_type=\'excipient\'',
                    [$companyId, $deletePreparationId, $deleteLineId]);
                $line = pg_fetch_assoc($lineResult) ?: null;
                if ($line === null) throw new DomainException('not_excipient');
                db_query_params('company_compounding.excipient_delete_weighings',
                    'DELETE FROM dt_company_compounding_weighings WHERE company_id=$1 AND preparation_id=$2 AND preparation_line_id=$3',
                    [$companyId, $deletePreparationId, $deleteLineId]);
                db_query_params('company_compounding.excipient_delete_line',
                    'DELETE FROM dt_company_compounding_preparation_lines
                     WHERE company_id=$1 AND preparation_id=$2 AND id=$3 AND line_type=\'excipient\'',
                    [$companyId, $deletePreparationId, $deleteLineId]);
                db_query_params('company_compounding.excipient_delete_event',
                    'INSERT INTO dt_company_compounding_events (company_id, preparation_id, event_key, event_data, actor_user_code)
                     VALUES ($1,$2,\'excipient_deleted\',$3::JSONB,$4)',
                    [$companyId, $deletePreparationId, json_encode(['line_id' => $deleteLineId, 'ingredient' => (string) $line['ingredient_text']], JSON_THROW_ON_ERROR), $actorCode]);
                $tx('COMMIT');
            } catch (Throwable $error) {
                try { $tx('ROLLBACK'); } catch (Throwable) {}
                if ($error instanceof DomainException) redirect($baseUrl . '?protocol=' . $deletePreparationId . '&result=invalid');
                throw $error;
            }
            redirect($baseUrl . '?protocol=' . $deletePreparationId . '&result=excipient_deleted');
        }
        if ($action === 'create') {
            $type = $dedicatedPreparationType ?? (string) ($_POST['preparation_type'] ?? 'individual');
            if (!in_array($type, ['individual', 'stock', 'house_specialty', 'semi_finished'], true)) $type = 'individual';
            $sourceType = $isDedicatedPreparationPage ? 'internal' : (string) ($_POST['source_type'] ?? 'paper');
            if (!in_array($sourceType, ['paper', 'bep', 'internal'], true)) $sourceType = 'paper';
            $patientName = $isDedicatedPreparationPage ? '' : trim((string) ($_POST['patient_name'] ?? ''));
            $customerCode = strtoupper(trim((string) ($_POST['customer_code'] ?? '')));
            $prescriber = $isDedicatedPreparationPage ? '' : trim((string) ($_POST['prescriber_name'] ?? ''));
            $prescriptionNumber = $isDedicatedPreparationPage ? '' : trim((string) ($_POST['prescription_number'] ?? ''));
            $sourceReference = trim((string) ($_POST['source_reference'] ?? ''));
            $posology = trim((string) ($_POST['posology_text'] ?? ''));
            $savePosologyTemplate = isset($_POST['save_posology_template']) && $posology !== '';
            $galenicFormCode = trim((string) ($_POST['galenic_form_code'] ?? ''));
            $galenicQuantity = $cleanDecimal($_POST['galenic_quantity'] ?? '', 6);
            $galenicUnit = is_scalar($_POST['galenic_unit'] ?? null) ? trim((string) $_POST['galenic_unit']) : '';
            $packagingSelection = is_scalar($_POST['packaging_id'] ?? null) ? trim((string) $_POST['packaging_id']) : '';
            $variaPrice = null;
            if ($type === 'individual' && $packagingSelection === 'varia') {
                $variaPrice = $cleanDecimal($_POST['varia_price'] ?? '', 2);
                if ($variaPrice === false || $variaPrice === null || (float) $variaPrice < 0) {
                    redirect($baseUrl . '?result=invalid#new-preparation');
                }
            }
            $allowedGalenicUnits = array_values(array_map(static fn(array $row): string => (string) $row['label'], dd_varia_get_options('compounding_units', '_root')));
            if (preg_match('/^(?:[0-9]{2}|L[0-9]{2})$/D', $galenicFormCode) !== 1 || $galenicQuantity === false
                || $galenicQuantity === null || (float) $galenicQuantity <= 0 || !in_array($galenicUnit, $allowedGalenicUnits, true)) {
                redirect($baseUrl . '?result=invalid#new-preparation');
            }
            $galenicForm = '';
            $galenicFormResult = db_query_params('company_compounding.galenic_form_validate',
                'SELECT description_nl, description_fr, description_en, description_de FROM public.xt_compounding_galenic_forms
                 WHERE form_code=$1 AND is_active AND show_in_galenic_forms', [$galenicFormCode]);
            $galenicFormRow = pg_fetch_assoc($galenicFormResult) ?: null;
            if ($galenicFormRow === null) redirect($baseUrl . '?result=invalid#new-preparation');
            $formLanguage = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
            $galenicFormLabel = $getGalenicFormLabel($galenicFormRow, $formLanguage);
            $galenicForm = $galenicFormLabel;
            $copyLines = [];
            $rawNames = is_array($_POST['ingredient_text'] ?? null) ? $_POST['ingredient_text'] : [];
            $rawIds = is_array($_POST['raw_material_id'] ?? null) ? $_POST['raw_material_id'] : [];
            $rawQuantities = is_array($_POST['prescribed_quantity'] ?? null) ? $_POST['prescribed_quantity'] : [];
            $rawUnits = is_array($_POST['prescribed_unit'] ?? null) ? $_POST['prescribed_unit'] : [];
            $rawInstructions = is_array($_POST['instruction_key'] ?? null) ? $_POST['instruction_key'] : [];
            $lines = [];
            foreach ($rawNames as $index => $rawName) {
                $name = is_scalar($rawName) ? trim((string) $rawName) : '';
                if ($name === '') continue;
                $quantity = $cleanDecimal($rawQuantities[$index] ?? '', 6);
                if ($quantity === false) throw new InvalidArgumentException('quantity');
                $unit = is_scalar($rawUnits[$index] ?? null) ? trim((string) $rawUnits[$index]) : '';
                $materialId = filter_var($rawIds[$index] ?? null, FILTER_VALIDATE_INT);
                $materialId = $materialId && $materialId > 0 ? $materialId : null;
                $instruction = is_scalar($rawInstructions[$index] ?? null) ? (string) $rawInstructions[$index] : '';
                if (!in_array($instruction, ['', 'ad', 'ana', 'ana_ad'], true)) $instruction = '';
                $line = ['name' => $name, 'quantity' => $quantity, 'unit' => $unit, 'material_id' => $materialId, 'instruction' => $instruction];
                $lines[] = $line;
                $copyQuantity = $quantity !== null && str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
                $copyLines[] = trim($name
                    . ($instruction !== '' ? ' ' . strtoupper(str_replace('_', ' ', $instruction)) : '')
                    . ($copyQuantity !== null ? ' ' . $copyQuantity : '') . ($unit !== '' ? ' ' . $unit : ''));
            }
            if ($lines === [] || count($lines) > 40 || strlen($patientName) > 260 || strlen($prescriber) > 260) {
                redirect($baseUrl . '?result=invalid#new-preparation');
            }
            $copy = $type === 'semi_finished' ? '' : implode('; ', $copyLines);
            if ($copy !== '') $copy .= '.';
            $tx('BEGIN');
            try {
                $preparationId = 0;
                $createdCode = '';
                for ($attempt = 0; $attempt < 20; $attempt++) {
                    if ($type === 'individual') {
                        $body = $generateBody();
                        $insert = db_query_params(
                            'company_compounding.create_preparation',
                            'INSERT INTO dt_company_compounding_preparations
                                (company_id, preparation_type, status, code_body, source_type, source_reference,
                                 customer_code, patient_name_snapshot, prescriber_name_snapshot, prescription_number,
                                prescribed_copy, posology_text, galenic_form, galenic_form_code, galenic_quantity, galenic_unit, preparation_notes, created_by_user_code, updated_at)
                             VALUES ($1,$2,\'draft\',$3,$4,$5,NULLIF($6,\'\'),$7,$8,$9,$10,$11,$12,$13,$14::NUMERIC,$15,$16,$17,now())
                             ON CONFLICT (company_id, m_code) DO NOTHING RETURNING id, m_code',
                            [$companyId, $type, $body, $sourceType, $sourceReference, $customerCode, $patientName, $prescriber,
                                $prescriptionNumber, $copy, $posology, $galenicForm, $galenicFormCode !== '' ? $galenicFormCode : null,
                                $galenicQuantity, $galenicUnit, trim((string) ($_POST['preparation_notes'] ?? '')), $actorCode]
                        );
                        $created = pg_fetch_assoc($insert);
                        if ($created) {
                            $preparationId = (int) $created['id'];
                            $createdCode = (string) $created['m_code'];
                            break;
                        }
                    } else {
                        $counterKey = 'preparation_' . $type;
                        $serial = $nextCounter($counterKey, true);
                        $insert = db_query_params(
                            'company_compounding.create_preparation_serial',
                            'INSERT INTO dt_company_compounding_preparations
                                (company_id, preparation_type, status, serial_number, source_type, source_reference,
                                 customer_code, patient_name_snapshot, prescriber_name_snapshot, prescription_number,
                                prescribed_copy, posology_text, galenic_form, galenic_form_code, galenic_quantity, galenic_unit, preparation_notes, created_by_user_code, updated_at)
                             VALUES ($1,$2,\'draft\',$3,$4,$5,NULLIF($6,\'\'),$7,$8,$9,$10,$11,$12,$13,$14::NUMERIC,$15,$16,$17,now())
                             RETURNING id, serial_number',
                            [$companyId, $type, $serial, $sourceType, $sourceReference, $customerCode, $patientName, $prescriber,
                                $prescriptionNumber, $copy, $posology, $galenicForm, $galenicFormCode !== '' ? $galenicFormCode : null,
                                $galenicQuantity, $galenicUnit, trim((string) ($_POST['preparation_notes'] ?? '')), $actorCode]
                        );
                        $created = pg_fetch_assoc($insert);
                        $preparationId = (int) ($created['id'] ?? 0);
                        $createdCode = $typeCode($type) . (string) ($created['serial_number'] ?? $serial);
                        break;
                    }
                }
                if ($preparationId < 1) throw new RuntimeException('code_collision');
                foreach ($lines as $index => $line) {
                    $isPrescribedLine = $type !== 'semi_finished';
                    db_query_params(
                        'company_compounding.create_line',
                        'INSERT INTO dt_company_compounding_preparation_lines
                            (company_id, preparation_id, source_line_order, protocol_sort_order, line_type, is_prescribed,
                             raw_material_id, ingredient_text, instruction_key, prescribed_quantity, prescribed_unit,
                             protocol_quantity, protocol_unit, created_at, updated_at)
                         VALUES ($1,$2,$3,$3,\'ingredient\',$4::BOOLEAN,$5,$6,$7,$8::NUMERIC,$9,$8::NUMERIC,$9,now(),now())',
                        [$companyId, $preparationId, $index + 1, $isPrescribedLine ? 'true' : 'false', $line['material_id'], $line['name'], $line['instruction'], $line['quantity'], $line['unit']]
                    );
                }
                if ($savePosologyTemplate) {
                    $posologyLanguage = strtoupper(trim((string) ($_SESSION['language'] ?? 'NL')));
                    if (!in_array($posologyLanguage, ['NL', 'FR', 'EN', 'DE'], true)) $posologyLanguage = 'NL';
                    db_query_params(
                        'company_compounding.posology_template_save',
                        'INSERT INTO dt_posology_templates (
                            company_id, context_key, language_code, posology_text, created_by_user_code
                         ) VALUES ($1, \'compounding\', $2, $3, $4)
                         ON CONFLICT (company_id, context_key, language_code, posology_text) WHERE cnk IS NULL
                         DO UPDATE SET is_active = TRUE',
                        [$companyId, $posologyLanguage, $posology, $actorCode]
                    );
                }
                if ($type === 'individual' && $packagingSelection === 'varia') {
                    db_query_params('company_compounding.create_varia_packaging_snapshot',
                        'UPDATE dt_company_compounding_preparations
                         SET packaging_id=NULL, packaging_description_snapshot=$3,
                             packaging_price_snapshot=$4::NUMERIC, updated_at=now()
                         WHERE company_id=$1 AND id=$2',
                        [$companyId, $preparationId, fn_t('compounding_packaging_varia'), $variaPrice]);
                } else {
                    $packagingId = filter_var($packagingSelection, FILTER_VALIDATE_INT);
                }
                if ($type === 'individual' && $packagingSelection !== 'varia' && $packagingId && $packagingId > 0) {
                    db_query_params('company_compounding.create_packaging_snapshot',
                        'UPDATE dt_company_compounding_preparations preparation
                         SET packaging_id=packaging.id, packaging_description_snapshot=packaging.description,
                             packaging_price_snapshot=packaging.charge_price, updated_at=now()
                         FROM ct_company_compounding_packaging packaging
                         WHERE preparation.company_id=$1 AND preparation.id=$2 AND packaging.company_id=$1
                           AND packaging.id=$3 AND packaging.is_active',
                        [$companyId, $preparationId, $packagingId]);
                }
                db_query_params(
                    'company_compounding.create_event',
                    'INSERT INTO dt_company_compounding_events (company_id, preparation_id, event_key, event_data, actor_user_code)
                     VALUES ($1,$2,\'created\',$3::JSONB,$4)',
                    [$companyId, $preparationId, json_encode(['code' => $createdCode, 'source_type' => $sourceType], JSON_THROW_ON_ERROR), $actorCode]
                );
                $tx('COMMIT');
            } catch (Throwable $error) {
                try { $tx('ROLLBACK'); } catch (Throwable) {}
                throw $error;
            }
            redirect($baseUrl . '?protocol=' . $preparationId . '&result=created');
        }

        if ($action === 'save_settings') {
            $tolerance = $cleanDecimal($_POST['tolerance_percent'] ?? '', 2);
            $chemicalResultsPerPage = filter_var($_POST['chemical_results_per_page'] ?? null, FILTER_VALIDATE_INT);
            if ($tolerance === false || $tolerance === null || (float) $tolerance > 10 || $chemicalResultsPerPage === false || $chemicalResultsPerPage < 5 || $chemicalResultsPerPage > 100) redirect($baseUrl . '?tab=settings&result=invalid');
            db_query_params(
                'company_compounding.settings_save',
                'INSERT INTO ct_company_compounding_settings (company_id, tolerance_percent, chemical_results_per_page, updated_by_user_code, updated_at)
                 VALUES ($1,$2::NUMERIC,$3::INTEGER,$4,now()) ON CONFLICT (company_id) DO UPDATE
                 SET tolerance_percent=EXCLUDED.tolerance_percent, chemical_results_per_page=EXCLUDED.chemical_results_per_page, updated_by_user_code=EXCLUDED.updated_by_user_code, updated_at=now()',
                [$companyId, $tolerance, $chemicalResultsPerPage, $actorCode]
            );
            redirect($baseUrl . '?tab=settings&result=settings_saved');
        }

        if ($action === 'save_synonym') {
            $rawMaterialId = filter_var($_POST['raw_material_id'] ?? null, FILTER_VALIDATE_INT);
            $synonym = trim((string) ($_POST['synonym'] ?? ''));
            if (!$rawMaterialId || $rawMaterialId < 1 || $synonym === '' || mb_strlen($synonym, 'UTF-8') > 120) {
                redirect($baseUrl . '?tab=settings&result=invalid');
            }
            $catalogMaterial = db_query_params('company_compounding.synonym_material_validate',
                'SELECT 1 FROM public.xt_compounding_raw_materials WHERE id=$1 AND is_active', [$rawMaterialId]);
            if (pg_num_rows($catalogMaterial) === 0) redirect($baseUrl . '?tab=settings&result=invalid');
            $insertedSynonym = db_query_params('company_compounding.synonym_insert',
                'INSERT INTO ct_company_compounding_raw_material_synonyms
                    (company_id, raw_material_id, synonym, created_by_user_code, updated_by_user_code)
                 VALUES ($1,$2,$3,$4,$4)
                 ON CONFLICT DO NOTHING
                 RETURNING id', [$companyId, $rawMaterialId, $synonym, $actorCode]);
            redirect($baseUrl . '?tab=settings&result=' . (pg_num_rows($insertedSynonym) > 0 ? 'synonym_saved' : 'synonym_exists'));
        }

        if ($action === 'delete_synonym') {
            $synonymId = filter_var($_POST['synonym_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$synonymId || $synonymId < 1) redirect($baseUrl . '?tab=settings&result=invalid');
            db_query_params('company_compounding.synonym_delete',
                'DELETE FROM ct_company_compounding_raw_material_synonyms WHERE company_id=$1 AND id=$2',
                [$companyId, $synonymId]);
            redirect($baseUrl . '?tab=settings&result=synonym_deleted');
        }

        if ($action === 'save_packaging') {
            $description = trim((string) ($_POST['description'] ?? ''));
            $price = $cleanDecimal($_POST['charge_price'] ?? '', 2);
            $id = filter_var($_POST['packaging_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            if ($description === '' || strlen($description) > 160 || $price === false || $price === null) redirect($baseUrl . '?tab=settings&result=invalid');
            if ($id > 0) {
                db_query_params('company_compounding.packaging_update',
                    'UPDATE ct_company_compounding_packaging SET description=$1, charge_price=$2::NUMERIC, updated_by_user_code=$3, updated_at=now()
                     WHERE company_id=$4 AND id=$5', [$description, $price, $actorCode, $companyId, $id]);
            } else {
                db_query_params('company_compounding.packaging_insert',
                    'INSERT INTO ct_company_compounding_packaging (company_id, description, charge_price, updated_by_user_code)
                     VALUES ($1,$2,$3::NUMERIC,$4) ON CONFLICT (company_id, description) DO UPDATE
                     SET charge_price=EXCLUDED.charge_price, is_active=TRUE, updated_by_user_code=EXCLUDED.updated_by_user_code, updated_at=now()',
                    [$companyId, $description, $price, $actorCode]);
            }
            redirect($baseUrl . '?tab=settings&result=packaging_saved');
        }

        if ($action === 'deactivate_packaging') {
            $id = filter_var($_POST['packaging_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) redirect($baseUrl . '?tab=settings&result=invalid');
            db_query_params('company_compounding.packaging_deactivate',
                'UPDATE ct_company_compounding_packaging SET is_active=FALSE, updated_by_user_code=$1, updated_at=now() WHERE company_id=$2 AND id=$3',
                [$actorCode, $companyId, $id]);
            redirect($baseUrl . '?tab=settings&result=packaging_saved');
        }

        if ($action === 'mark_pot_empty') {
            $serial = filter_var($_POST['serial_number'] ?? null, FILTER_VALIDATE_INT);
            if (!$serial || $serial < 1) redirect($baseUrl . '?tab=analysis&result=invalid');
            $emptied = db_query_params('company_compounding.analysis_mark_empty',
                'UPDATE dt_company_compounding_analysis_register SET is_empty=TRUE, emptied_by_user_code=$1, emptied_at=now()
                 WHERE company_id=$2 AND serial_number=$3 RETURNING serial_number', [$actorCode, $companyId, $serial]);
            if (pg_num_rows($emptied) === 0) redirect($baseUrl . '?tab=analysis&result=invalid');
            redirect($baseUrl . '?tab=analysis&result=pot_inactive&pot_serial=' . $serial);
        }

        if ($action === 'reactivate_pot') {
            $serial = filter_var($_POST['serial_number'] ?? null, FILTER_VALIDATE_INT);
            if (!$serial || $serial < 1) redirect($baseUrl . '?tab=analysis&result=invalid');
            $reactivated = db_query_params('company_compounding.analysis_reactivate',
                'UPDATE dt_company_compounding_analysis_register
                 SET is_empty=FALSE, emptied_by_user_code=NULL, emptied_at=NULL
                 WHERE company_id=$1 AND serial_number=$2 AND is_empty
                 RETURNING serial_number', [$companyId, $serial]);
            if (pg_num_rows($reactivated) === 0) redirect($baseUrl . '?tab=analysis&result=invalid');
            $returnQuery = ['tab' => 'analysis', 'result' => 'pot_reactivated', 'pot_serial' => $serial];
            foreach (['analysis_search', 'raw_material_id', 'material_name', 'return_protocol_id', 'return_line_id'] as $key) {
                if (isset($_GET[$key]) && is_scalar($_GET[$key])) $returnQuery[$key] = (string) $_GET[$key];
            }
            redirect($baseUrl . '?' . http_build_query($returnQuery));
        }

        if (in_array($action, ['add_pot', 'update_pot'], true)) {
            $isPotEdit = $action === 'update_pot';
            $serial = $isPotEdit ? (filter_var($_POST['serial_number'] ?? null, FILTER_VALIDATE_INT) ?: 0) : 0;
            if ($isPotEdit && $serial < 1) redirect($baseUrl . '?tab=analysis&result=invalid');
            $rawMaterialId = filter_var($_POST['raw_material_id'] ?? null, FILTER_VALIDATE_INT);
            $returnProtocolId = $isPotEdit ? 0 : (filter_var($_POST['return_protocol_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
            $returnLineId = $isPotEdit ? 0 : (filter_var($_POST['return_line_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
            $purchaseLineId = filter_var($_POST['purchase_order_line_id'] ?? null, FILTER_VALIDATE_INT);
            $purchaseLineId = $purchaseLineId && $purchaseLineId > 0 ? $purchaseLineId : null;
            $supplier = trim((string) ($_POST['supplier_name'] ?? ''));
            $lot = trim((string) ($_POST['supplier_lot_number'] ?? ''));
            $expires = trim((string) ($_POST['expires_on'] ?? ''));
            $strength = $cleanDecimal($_POST['pot_strength'] ?? '', 6);
            $conversionValue = $cleanDecimal($_POST['pot_conversion_value'] ?? '', 8);
            $density = $cleanDecimal($_POST['density'] ?? '', 8);
            $price = $cleanDecimal($_POST['purchase_price'] ?? '', 4);
            $location = trim((string) ($_POST['location_code'] ?? ''));
            $strengthUnit = is_scalar($_POST['pot_strength_unit'] ?? null) ? trim((string) $_POST['pot_strength_unit']) : '';
            $conversionUnit = is_scalar($_POST['pot_conversion_unit'] ?? null) ? trim((string) $_POST['pot_conversion_unit']) : '';
            $densityUnit = is_scalar($_POST['density_unit'] ?? null) ? trim((string) $_POST['density_unit']) : '';
            if (!$rawMaterialId || $rawMaterialId < 1 || strlen($supplier) > 200 || strlen($lot) > 120 || strlen($location) > 80
                || $strength === false || $conversionValue === false || $density === false || $price === false
                || ($strengthUnit !== '' && !array_key_exists($strengthUnit, $activityUnitOptions))
                || ($conversionUnit !== '' && !array_key_exists($conversionUnit, $saltConversionUnitOptions))
                || ($densityUnit !== '' && !array_key_exists($densityUnit, $densityUnitOptions))
                || ($expires !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $expires))) {
                redirect($baseUrl . '?tab=analysis&result=invalid');
            }
            if ($returnProtocolId > 0 || $returnLineId > 0) {
                if ($returnProtocolId < 1 || $returnLineId < 1) redirect($baseUrl . '?tab=analysis&result=invalid');
                $returnLine = db_query_params('company_compounding.analysis_return_line_validate',
                    'SELECT line.raw_material_id
                     FROM dt_company_compounding_preparation_lines line
                     JOIN dt_company_compounding_preparations preparation
                       ON preparation.company_id=line.company_id AND preparation.id=line.preparation_id
                     WHERE line.company_id=$1 AND line.preparation_id=$2 AND line.id=$3
                       AND preparation.status NOT IN (\'validated\',\'cancelled\')',
                    [$companyId, $returnProtocolId, $returnLineId]);
                $returnLineRow = pg_fetch_assoc($returnLine) ?: null;
                if ($returnLineRow === null || ($returnLineRow['raw_material_id'] !== null
                    && (int) $returnLineRow['raw_material_id'] !== (int) $rawMaterialId)) {
                    redirect($baseUrl . '?tab=analysis&result=invalid');
                }
            }
            if ($purchaseLineId !== null) {
                $purchaseLine = db_query_params('company_compounding.analysis_order_line_validate',
                    'SELECT 1 FROM dt_purchase_order_lines WHERE company_id=$1 AND id=$2 AND quantity_received > 0',
                    [$companyId, $purchaseLineId]);
                if (pg_num_rows($purchaseLine) === 0) redirect($baseUrl . '?tab=analysis&result=invalid');
            }
            if ($isPotEdit) {
                $updated = db_query_params('company_compounding.analysis_register_update',
                    'UPDATE dt_company_compounding_analysis_register
                     SET raw_material_id=$1, supplier_name_snapshot=$2, supplier_lot_number=$3, purchase_order_line_id=$4,
                         expires_on=NULLIF($5,\'\')::DATE, pot_strength=$6::NUMERIC, pot_strength_unit=$7,
                         pot_conversion_value=$8::NUMERIC, pot_conversion_unit=$9, density=$10::NUMERIC,
                         density_unit=$11, location_code=$12, purchase_price=$13::NUMERIC
                     WHERE company_id=$14 AND serial_number=$15 AND NOT is_empty
                     RETURNING serial_number',
                    [$rawMaterialId, $supplier, $lot, $purchaseLineId, $expires, $strength, $strengthUnit,
                        $conversionValue, $conversionUnit, $density, $densityUnit, $location, $price, $companyId, $serial]);
                if (pg_num_rows($updated) === 0) redirect($baseUrl . '?tab=analysis&result=invalid');
                $returnQuery = ['tab' => 'analysis', 'result' => 'pot_updated', 'pot_serial' => $serial];
                foreach (['analysis_search', 'raw_material_id', 'material_name', 'return_protocol_id', 'return_line_id'] as $key) {
                    if (isset($_GET[$key]) && is_scalar($_GET[$key])) $returnQuery[$key] = (string) $_GET[$key];
                }
                redirect($baseUrl . '?' . http_build_query($returnQuery));
            }
            $serial = $nextCounter('analysis_pot');
            db_query_params(
                'company_compounding.analysis_register_insert',
                'INSERT INTO dt_company_compounding_analysis_register
                    (company_id, serial_number, raw_material_id, supplier_name_snapshot, supplier_lot_number, purchase_order_line_id,
                     expires_on, pot_strength, pot_strength_unit, pot_conversion_value, pot_conversion_unit, density, density_unit, location_code,
                     purchase_price, created_by_user_code)
                 VALUES ($1,$2,$3,$4,$5,$6,NULLIF($7,\'\')::DATE,$8::NUMERIC,$9,$10::NUMERIC,$11,$12::NUMERIC,$13,$14,$15::NUMERIC,$16)',
                [$companyId, $serial, $rawMaterialId, $supplier, $lot, $purchaseLineId, $expires, $strength, $strengthUnit,
                    $conversionValue, $conversionUnit, $density, $densityUnit, $location, $price, $actorCode]
            );
            if ($returnProtocolId > 0 && $returnLineId > 0) {
                db_query_params('company_compounding.analysis_return_line_link_material',
                    'UPDATE dt_company_compounding_preparation_lines
                     SET raw_material_id=$1
                     WHERE company_id=$2 AND preparation_id=$3 AND id=$4 AND raw_material_id IS NULL',
                    [$rawMaterialId, $companyId, $returnProtocolId, $returnLineId]);
                redirect('company-compounding.php?protocol=' . $returnProtocolId . '&result=pot_saved&pot_serial=' . $serial . '&pot_line_id=' . $returnLineId . '&pot_confirmation=1');
            }
            redirect($baseUrl . '?tab=analysis&result=pot_saved&pot_serial=' . $serial);
        }

        $preparationId = filter_var($_POST['preparation_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$preparationId || $preparationId < 1) redirect($baseUrl . '?result=invalid');
        if (in_array($action, ['save_protocol', 'finalize', 'save_formula_changes'], true)) {
            $statusResult = db_query_params('company_compounding.preparation_editable',
                'SELECT preparation.id, preparation.status, preparation.preparation_type, preparation.code_body,
                        preparation.m_code, preparation.patient_name_snapshot, preparation.prescriber_name_snapshot,
                        preparation.prescribed_copy, preparation.posology_text, preparation.galenic_form,
                        preparation.galenic_quantity, preparation.galenic_unit,
                        preparation.p_code, preparation.protocol_pdf_path, preparation.protocol_pdf_created_at,
                        preparation.executed_by_user_code, preparation.checked_by_user_code,
                        preparation.validated_by_user_code, preparation.validated_at, preparation.source_reference,
                        preparation.packaging_description_snapshot, preparation.packaging_price_snapshot,
                        preparation.created_by_user_code, preparation.protocol_by_user_code,
                        preparation.executed_by_user_code, preparation.validated_by_user_code,
                        COALESCE(NULLIF(creator.display_name,\'\'), NULLIF(creator.acronym,\'\'), creator.user_code, \'—\') AS created_by_name,
                        COALESCE(NULLIF(protocol_author.display_name,\'\'), NULLIF(protocol_author.acronym,\'\'), protocol_author.user_code, \'—\') AS protocol_by_name,
                        COALESCE(NULLIF(executor.display_name,\'\'), NULLIF(executor.acronym,\'\'), executor.user_code, \'—\') AS executed_by_name,
                        COALESCE(NULLIF(validator.display_name,\'\'), NULLIF(validator.acronym,\'\'), validator.user_code, \'—\') AS validated_by_name
                 FROM dt_company_compounding_preparations preparation
                 LEFT JOIN bt_users creator ON creator.user_code=preparation.created_by_user_code
                 LEFT JOIN bt_users protocol_author ON protocol_author.user_code=preparation.protocol_by_user_code
                 LEFT JOIN bt_users executor ON executor.user_code=preparation.executed_by_user_code
                 LEFT JOIN bt_users validator ON validator.user_code=preparation.validated_by_user_code
                 WHERE preparation.company_id=$1 AND preparation.id=$2', [$companyId, $preparationId]);
            $preparation = pg_fetch_assoc($statusResult) ?: null;
            $isFormulaRevision = $action === 'save_formula_changes'
                && (string) ($_POST['formula_edit_mode'] ?? '') === '1'
                && in_array((string) ($preparation['preparation_type'] ?? ''), ['stock', 'semi_finished', 'house_specialty'], true);
            if ($preparation === null || $preparation['status'] === 'cancelled'
                || ($preparation['status'] === 'validated' && !$isFormulaRevision)
                || ($isFormulaRevision && $preparation['status'] !== 'validated')) {
                redirect($baseUrl . '?result=invalid');
            }
            $postedLineIds = is_array($_POST['line_id'] ?? null) ? $_POST['line_id'] : [];
            $postedAmounts = is_array($_POST['protocol_quantity'] ?? null) ? $_POST['protocol_quantity'] : [];
            $postedUnits = is_array($_POST['protocol_unit'] ?? null) ? $_POST['protocol_unit'] : [];
            $postedOrders = is_array($_POST['protocol_sort_order'] ?? null) ? $_POST['protocol_sort_order'] : [];
            $postedNames = is_array($_POST['formula_line_name'] ?? null) ? $_POST['formula_line_name'] : [];
            $postedMaterials = is_array($_POST['formula_raw_material_id'] ?? null) ? $_POST['formula_raw_material_id'] : [];
            $canEditFormula = in_array($preparation['preparation_type'], ['stock', 'semi_finished', 'house_specialty'], true);
            $formulaChanges = [];
            $tx('BEGIN');
            try {
                if ($isFormulaRevision) {
                    $oldLinesResult = db_query_params('company_compounding.formula_revision_lines',
                        'SELECT id, line_type, is_prescribed, raw_material_id, ingredient_text,
                                prescribed_quantity::TEXT, prescribed_unit, protocol_quantity::TEXT, protocol_unit
                         FROM dt_company_compounding_preparation_lines
                         WHERE company_id=$1 AND preparation_id=$2 ORDER BY protocol_sort_order,id',
                        [$companyId, $preparationId]);
                    $oldLines = [];
                    while ($oldLinesResult && $oldLine = pg_fetch_assoc($oldLinesResult)) $oldLines[] = $oldLine;
                    $oldWeightsResult = db_query_params('company_compounding.formula_revision_weighings',
                        'SELECT weight.preparation_line_id, weight.analysis_register_id, weight.actual_quantity::TEXT,
                                weight.actual_unit, weight.conversion_snapshot, weight.weighed_by_user_code,
                                weight.weighed_at, pot.serial_number AS pot_serial
                         FROM dt_company_compounding_weighings weight
                         JOIN dt_company_compounding_analysis_register pot
                           ON pot.company_id=weight.company_id AND pot.id=weight.analysis_register_id
                         WHERE weight.company_id=$1 AND weight.preparation_id=$2 AND weight.is_current ORDER BY weight.id',
                        [$companyId, $preparationId]);
                    $oldWeights = [];
                    while ($oldWeightsResult && $oldWeight = pg_fetch_assoc($oldWeightsResult)) $oldWeights[] = $oldWeight;
                    db_query_params('company_compounding.formula_revision_event',
                        'INSERT INTO dt_company_compounding_events (company_id, preparation_id, event_key, event_data, actor_user_code)
                         VALUES ($1,$2,\'formula_reopened\',$3::JSONB,$4)',
                        [$companyId, $preparationId, json_encode([
                            'previous_p_code' => (string) $preparation['p_code'],
                            'previous_pdf_path' => (string) $preparation['protocol_pdf_path'],
                            'previous_pdf_created_at' => (string) $preparation['protocol_pdf_created_at'],
                            'previous_status' => (string) $preparation['status'],
                            'source_reference' => (string) $preparation['source_reference'],
                            'lines' => $oldLines,
                            'weighings' => $oldWeights,
                        ], JSON_THROW_ON_ERROR), $actorCode]);
                    db_query_params('company_compounding.formula_revision_deactivate_weighings',
                        'UPDATE dt_company_compounding_weighings SET is_current=FALSE
                         WHERE company_id=$1 AND preparation_id=$2 AND is_current',
                        [$companyId, $preparationId]);
                    db_query_params('company_compounding.formula_revision_reset',
                        'UPDATE dt_company_compounding_preparations
                         SET status=\'draft\', p_code=NULL, protocol_pdf_path=\'\', protocol_pdf_created_at=NULL,
                             executed_by_user_code=NULL, checked_by_user_code=NULL, validated_by_user_code=NULL,
                             validated_at=NULL, updated_at=now()
                         WHERE company_id=$1 AND id=$2', [$companyId, $preparationId]);
                }
                foreach ($postedLineIds as $index => $rawLineId) {
                    $lineId = filter_var($rawLineId, FILTER_VALIDATE_INT);
                    if (!$lineId || $lineId < 1) continue;
                    $quantity = $cleanDecimal($postedAmounts[$index] ?? '', 6);
                    if ($quantity === false) throw new DomainException('invalid_quantity');
                    $unit = is_scalar($postedUnits[$index] ?? null) ? trim((string) $postedUnits[$index]) : '';
                    $sort = filter_var($postedOrders[$index] ?? ($index + 1), FILTER_VALIDATE_INT) ?: ($index + 1);
                    db_query_params('company_compounding.protocol_line_update',
                        'UPDATE dt_company_compounding_preparation_lines
                         SET protocol_quantity=$1::NUMERIC, protocol_unit=$2, protocol_sort_order=$3, updated_at=now()
                         WHERE company_id=$4 AND preparation_id=$5 AND id=$6',
                        [$quantity, $unit, $sort, $companyId, $preparationId, $lineId]);
                    if ($canEditFormula && array_key_exists($index, $postedNames)) {
                        $formulaName = trim(is_scalar($postedNames[$index]) ? (string) $postedNames[$index] : '');
                        $formulaMaterialId = filter_var($postedMaterials[$index] ?? null, FILTER_VALIDATE_INT);
                        $formulaMaterialId = is_int($formulaMaterialId) && $formulaMaterialId > 0 ? $formulaMaterialId : null;
                        if ($formulaMaterialId !== null) {
                            $formulaMaterialResult = db_query_params('company_compounding.formula_material_validate',
                                'SELECT preferred_name_nl FROM public.xt_compounding_raw_materials WHERE id=$1 AND is_active',
                                [$formulaMaterialId]);
                            $formulaMaterial = pg_fetch_assoc($formulaMaterialResult) ?: null;
                            if ($formulaMaterial === null) throw new DomainException('material');
                            $formulaName = trim((string) $formulaMaterial['preferred_name_nl']);
                        }
                        if ($formulaName === '' || mb_strlen($formulaName, 'UTF-8') > 500) throw new DomainException('material');
                        db_query_params('company_compounding.formula_line_update',
                            'UPDATE dt_company_compounding_preparation_lines
                             SET ingredient_text=$1, raw_material_id=$2,
                                 prescribed_quantity=$3::NUMERIC, prescribed_unit=$4, updated_at=now()
                             WHERE company_id=$5 AND preparation_id=$6 AND id=$7 AND line_type<>\'instruction\'',
                            [$formulaName, $formulaMaterialId, $quantity, $unit, $companyId, $preparationId, $lineId]);
                        $formulaChanges[] = ['line_id' => $lineId, 'name' => $formulaName, 'quantity' => $quantity, 'unit' => $unit];
                    }
                }
                $newLineName = trim((string) ($_POST['new_line_name'] ?? ''));
                if ($newLineName !== '') {
                    $quantity = $cleanDecimal($_POST['new_line_quantity'] ?? '', 6);
                    if ($quantity === false) throw new DomainException('invalid_quantity');
                    $newMaterialId = filter_var($_POST['new_line_raw_material_id'] ?? null, FILTER_VALIDATE_INT);
                    $newMaterialId = $newMaterialId && $newMaterialId > 0 ? $newMaterialId : null;
                    if ($newMaterialId === null) throw new DomainException('material');
                    $materialResult = db_query_params('company_compounding.excipient_material_validate',
                        'SELECT preferred_name_nl FROM public.xt_compounding_raw_materials WHERE id=$1',
                        [$newMaterialId]);
                    $material = pg_fetch_assoc($materialResult) ?: null;
                    if ($material === null || trim((string) $material['preferred_name_nl']) === '') throw new DomainException('material');
                    $newLineName = trim((string) $material['preferred_name_nl']);
                    $lastOrderResult = db_query_params('company_compounding.protocol_excipient_last_order',
                        'SELECT COALESCE(MAX(protocol_sort_order),0)+1 FROM dt_company_compounding_preparation_lines WHERE company_id=$1 AND preparation_id=$2 AND line_type=\'excipient\'',
                        [$companyId, $preparationId]);
                    $excipientOrder = (int) pg_fetch_result($lastOrderResult, 0, 0);
                    $isFormulaLine = $preparation['preparation_type'] !== 'semi_finished';
                    db_query_params('company_compounding.protocol_line_add',
                        'INSERT INTO dt_company_compounding_preparation_lines
                            (company_id, preparation_id, source_line_order, protocol_sort_order, line_type,
                             is_prescribed, raw_material_id, ingredient_text, prescribed_quantity, prescribed_unit,
                             protocol_quantity, protocol_unit)
                         VALUES ($1,$2,0,$3,\'excipient\',$4::BOOLEAN,$5,$6,$7::NUMERIC,$8,$7::NUMERIC,$8)',
                        [$companyId, $preparationId, $excipientOrder, $isFormulaLine ? 'true' : 'false', $newMaterialId,
                            $newLineName, $quantity, trim((string) ($_POST['new_line_unit'] ?? ''))]);
                    $formulaChanges[] = ['added' => $newLineName, 'quantity' => $quantity, 'unit' => trim((string) ($_POST['new_line_unit'] ?? ''))];
                }
                foreach ((array) ($_POST['weighings'] ?? []) as $lineIdKey => $records) {
                    $lineId = filter_var($lineIdKey, FILTER_VALIDATE_INT);
                    if (!$lineId || !is_array($records)) continue;
                    foreach ($records as $record) {
                        if (!is_array($record)) continue;
                        $amount = $cleanDecimal($record['amount'] ?? '', 6);
                        $potSerial = filter_var($record['pot'] ?? null, FILTER_VALIDATE_INT);
                        if ($amount === null) continue;
                        if ($amount === false) throw new DomainException('invalid_weight');
                        if (!$potSerial || $potSerial < 1) throw new DomainException('missing_pot');
                        $potResult = db_query_params('company_compounding.analysis_register_find',
                            'SELECT id, raw_material_id, is_empty, pot_strength::TEXT, pot_strength_unit,
                                    pot_conversion_value::TEXT, pot_conversion_unit, density::TEXT, density_unit
                             FROM dt_company_compounding_analysis_register WHERE company_id=$1 AND serial_number=$2',
                            [$companyId, $potSerial]);
                        $pot = pg_fetch_assoc($potResult) ?: null;
                        $lineResult = db_query_params('company_compounding.weighing_line_validate',
                            'SELECT id, raw_material_id, protocol_unit FROM dt_company_compounding_preparation_lines
                             WHERE company_id=$1 AND preparation_id=$2 AND id=$3 AND line_type <> \'instruction\'',
                            [$companyId, $preparationId, $lineId]);
                        $line = pg_fetch_assoc($lineResult) ?: null;
                        if ($pot !== null && $pot['is_empty'] === 't') throw new DomainException('pot_empty');
                        if ($pot === null || $line === null) {
                            throw new DomainException('pot');
                        }
                        if ($line['raw_material_id'] !== null && (int) $line['raw_material_id'] !== (int) $pot['raw_material_id']) {
                            throw new DomainException('wrong_pot');
                        }
                        $unit = trim((string) ($record['unit'] ?? $line['protocol_unit'] ?? ''));
                        db_query_params('company_compounding.weighing_insert',
                            'INSERT INTO dt_company_compounding_weighings
                                (company_id, preparation_id, preparation_line_id, analysis_register_id,
                                 actual_quantity, actual_unit, conversion_snapshot, weighed_by_user_code)
                             VALUES ($1,$2,$3,$4,$5::NUMERIC,$6,$7::JSONB,$8)
                             ON CONFLICT (company_id, preparation_line_id, analysis_register_id) WHERE is_current DO UPDATE
                             SET actual_quantity=EXCLUDED.actual_quantity, actual_unit=EXCLUDED.actual_unit,
                                 conversion_snapshot=EXCLUDED.conversion_snapshot,
                                 weighed_by_user_code=EXCLUDED.weighed_by_user_code, weighed_at=now()',
                            [$companyId, $preparationId, $lineId, $pot['id'], $amount, $unit,
                                json_encode(['pot_strength' => $pot['pot_strength'], 'pot_strength_unit' => $pot['pot_strength_unit'],
                                    'conversion_value' => $pot['pot_conversion_value'], 'conversion_unit' => $pot['pot_conversion_unit'],
                                    'density' => $pot['density'], 'density_unit' => $pot['density_unit']], JSON_THROW_ON_ERROR), $actorCode]);
                    }
                }
                if ($isFormulaRevision) {
                    db_query_params('company_compounding.protocol_save_revision',
                        'UPDATE dt_company_compounding_preparations
                         SET updated_at=now(), protocol_by_user_code=COALESCE(protocol_by_user_code,$1)
                         WHERE company_id=$2 AND id=$3', [$actorCode, $companyId, $preparationId]);
                } else {
                    db_query_params('company_compounding.protocol_save',
                    'UPDATE dt_company_compounding_preparations SET status=CASE
                            WHEN EXISTS (SELECT 1 FROM dt_company_compounding_weighings weight
                                         WHERE weight.company_id=$2 AND weight.preparation_id=$3 AND weight.is_current) THEN \'in_progress\'
                            WHEN status=\'draft\' THEN \'protocol\' ELSE status END,
                        protocol_by_user_code=COALESCE(protocol_by_user_code,$1), updated_at=now()
                     WHERE company_id=$2 AND id=$3', [$actorCode, $companyId, $preparationId]);
                }
                if ($canEditFormula && $formulaChanges !== []) {
                    $copyResult = db_query_params('company_compounding.formula_copy_refresh',
                        'SELECT ingredient_text, instruction_key, prescribed_quantity::TEXT AS quantity, prescribed_unit
                         FROM dt_company_compounding_preparation_lines
                         WHERE company_id=$1 AND preparation_id=$2 AND is_prescribed AND line_type<>\'instruction\'
                         ORDER BY source_line_order,protocol_sort_order,id', [$companyId, $preparationId]);
                    $copyParts = [];
                    while ($copyResult && $copyLine = pg_fetch_assoc($copyResult)) {
                        $copyQuantity = $copyLine['quantity'] !== null && str_contains((string) $copyLine['quantity'], '.')
                            ? rtrim(rtrim((string) $copyLine['quantity'], '0'), '.') : (string) ($copyLine['quantity'] ?? '');
                        $copyParts[] = trim((string) $copyLine['ingredient_text']
                            . ($copyLine['instruction_key'] !== '' ? ' ' . strtoupper(str_replace('_', ' ', (string) $copyLine['instruction_key'])) : '')
                            . ($copyQuantity !== '' ? ' ' . $copyQuantity : '')
                            . ($copyLine['prescribed_unit'] !== '' ? ' ' . (string) $copyLine['prescribed_unit'] : ''));
                    }
                    $formulaCopy = $copyParts === [] ? '' : implode('; ', $copyParts) . '.';
                    db_query_params('company_compounding.formula_copy_update',
                        'UPDATE dt_company_compounding_preparations SET prescribed_copy=$1, updated_at=now()
                         WHERE company_id=$2 AND id=$3', [$formulaCopy, $companyId, $preparationId]);
                    db_query_params('company_compounding.formula_updated_event',
                        'INSERT INTO dt_company_compounding_events (company_id, preparation_id, event_key, event_data, actor_user_code)
                         VALUES ($1,$2,\'formula_updated\',$3::JSONB,$4)',
                        [$companyId, $preparationId, json_encode(['changes' => $formulaChanges], JSON_THROW_ON_ERROR), $actorCode]);
                }
                db_query_params('company_compounding.protocol_event',
                    'INSERT INTO dt_company_compounding_events (company_id, preparation_id, event_key, actor_user_code)
                     VALUES ($1,$2,\'protocol_saved\',$3)', [$companyId, $preparationId, $actorCode]);
                $tx('COMMIT');
            } catch (Throwable $error) {
                try { $tx('ROLLBACK'); } catch (Throwable) {}
                if ($error instanceof DomainException) {
                    $errorResult = match ($error->getMessage()) {
                        'pot_empty' => 'pot_empty',
                        'wrong_pot' => 'wrong_pot',
                        'material' => 'invalid',
                        'invalid_quantity', 'invalid_weight' => 'invalid',
                        default => 'missing_pot',
                    };
                    redirect($baseUrl . '?protocol=' . $preparationId . '&result=' . $errorResult);
                }
                throw $error;
            }
            if ($action === 'save_protocol') redirect($baseUrl . '?protocol=' . $preparationId . '&result=saved');
            if ($isFormulaRevision) redirect($baseUrl . '?protocol=' . $preparationId . '&result=formula_reopened');

            $toleranceResult = db_query_params('company_compounding.tolerance_load',
                'SELECT COALESCE((SELECT tolerance_percent FROM ct_company_compounding_settings WHERE company_id=$1),10)::TEXT', [$companyId]);
            $tolerance = (float) pg_fetch_result($toleranceResult, 0, 0);
            $validationResult = db_query_params('company_compounding.validate_weights',
                'SELECT line.id, line.ingredient_text, line.protocol_quantity::TEXT AS planned,
                        line.protocol_unit, COALESCE(SUM(weight.actual_quantity),0)::TEXT AS actual,
                        bool_and(weight.actual_unit = line.protocol_unit OR line.protocol_unit = \'\' OR weight.actual_unit = \'\') AS unit_ok
                 FROM dt_company_compounding_preparation_lines line
                 LEFT JOIN dt_company_compounding_weighings weight
                   ON weight.company_id=line.company_id AND weight.preparation_id=line.preparation_id AND weight.preparation_line_id=line.id AND weight.is_current
                 WHERE line.company_id=$1 AND line.preparation_id=$2 AND line.line_type <> \'instruction\'
                 GROUP BY line.id ORDER BY line.protocol_sort_order, line.id', [$companyId, $preparationId]);
            $validWeights = true;
            $validatedLineCount = 0;
            while ($weight = pg_fetch_assoc($validationResult)) {
                $validatedLineCount++;
                $planned = is_numeric($weight['planned']) ? (float) $weight['planned'] : 0.0;
                $actual = (float) $weight['actual'];
                $unitOk = in_array(strtolower((string) $weight['unit_ok']), ['t','true','1'], true);
                if ($planned <= 0 || $actual <= 0 || !$unitOk || abs($actual - $planned) / $planned * 100 > $tolerance) $validWeights = false;
            }
            if (!$validWeights || $validatedLineCount === 0) redirect($baseUrl . '?protocol=' . $preparationId . '&result=out_of_tolerance');
            $codeBody = trim((string) $preparation['code_body']);
            if ($codeBody !== '') {
                $pCode = $formatCode('P', $codeBody);
            } else {
                $typePrefix = $typeCode((string) $preparation['preparation_type']);
                $pCode = 'P-' . $typePrefix . '-' . (string) $preparation['serial_number'];
            }
            $protocolLinesResult = db_query_params('company_compounding.pdf_lines',
                'SELECT line.id, line.ingredient_text, line.protocol_quantity::TEXT AS planned, line.protocol_unit,
                        weight.actual_quantity::TEXT AS actual_quantity, weight.actual_unit, pot.serial_number,
                        weight.weighed_by_user_code,
                        COALESCE(NULLIF(weigher.display_name,\'\'), NULLIF(weigher.acronym,\'\'), weigher.user_code, \'—\') AS weighed_by_name
                 FROM dt_company_compounding_preparation_lines line
                 LEFT JOIN dt_company_compounding_weighings weight ON weight.company_id=line.company_id AND weight.preparation_line_id=line.id AND weight.is_current
                 LEFT JOIN dt_company_compounding_analysis_register pot ON pot.company_id=weight.company_id AND pot.id=weight.analysis_register_id
                 LEFT JOIN bt_users weigher ON weigher.user_code=weight.weighed_by_user_code
                 WHERE line.company_id=$1 AND line.preparation_id=$2
                 ORDER BY line.protocol_sort_order,line.id,weight.id', [$companyId,$preparationId]);
            $pdfProtocolLines = [];
            $pdfExecutorNames = [];
            while ($line = pg_fetch_assoc($protocolLinesResult)) {
                $lineId = (int) $line['id'];
                if (!isset($pdfProtocolLines[$lineId])) {
                    $pdfProtocolLines[$lineId] = [
                        'ingredient' => (string) $line['ingredient_text'],
                        'planned' => (string) ($line['planned'] ?? ''),
                        'unit' => (string) $line['protocol_unit'],
                        'actuals' => [],
                    ];
                }
                if ($line['actual_quantity'] !== null) {
                    $pdfProtocolLines[$lineId]['actuals'][] = [
                        'quantity' => (float) $line['actual_quantity'],
                        'display' => $formatQuantity($line['actual_quantity']) . ' ' . (string) $line['actual_unit']
                            . ' · pot #' . (string) $line['serial_number'],
                    ];
                    if ((string) $line['weighed_by_user_code'] !== '') {
                        $pdfExecutorNames[(string) $line['weighed_by_user_code']] = (string) $line['weighed_by_name'];
                    }
                }
            }
            $actorNameResult = db_query_params('company_compounding.pdf_finalizer_name',
                'SELECT COALESCE(NULLIF(display_name,\'\'), NULLIF(acronym,\'\'), user_code) FROM bt_users WHERE user_code=$1',
                [$actorCode]);
            $actorDisplayName = trim((string) (pg_fetch_result($actorNameResult, 0, 0) ?: $actorCode));
            $protocolAuthorName = trim((string) $preparation['protocol_by_name']);
            if ($protocolAuthorName === '' || $protocolAuthorName === '—') $protocolAuthorName = $actorDisplayName;
            $validatorName = trim((string) $preparation['validated_by_name']);
            if ($validatorName === '' || $validatorName === '—') $validatorName = $actorDisplayName;
            $executorNames = array_values(array_unique(array_filter($pdfExecutorNames, static fn(string $name): bool => $name !== '' && $name !== '—')));
            if ($executorNames === []) {
                $storedExecutorName = trim((string) $preparation['executed_by_name']);
                $executorNames[] = $storedExecutorName !== '' && $storedExecutorName !== '—' ? $storedExecutorName : $actorDisplayName;
            }
            $pdfLines = [
                ['text' => (string) $company['name'], 'size' => 17, 'bold' => true],
                ['text' => 'Protocol magistrale · ' . $pCode, 'size' => 14, 'bold' => true],
                ['text' => 'Historiekcode: ' . ((string) ($preparation['m_code'] ?: ($typeCode((string) $preparation['preparation_type']) . $preparation['serial_number']))), 'size' => 10],
                ['text' => 'Patiënt: ' . (string) $preparation['patient_name_snapshot'], 'size' => 10],
                ['text' => 'Voorschrijver: ' . (string) $preparation['prescriber_name_snapshot'], 'size' => 10],
                ['text' => 'Galenische vorm: ' . (string) $preparation['galenic_form']
                    . ($preparation['galenic_quantity'] !== null && $preparation['galenic_unit'] !== ''
                        ? ' · ' . $formatQuantity($preparation['galenic_quantity']) . ' ' . (string) $preparation['galenic_unit'] : ''), 'size' => 10],
                ['text' => 'Ingevoerd door: ' . (string) $preparation['created_by_name'], 'size' => 10],
                ['text' => 'Protocol opgesteld door: ' . $protocolAuthorName, 'size' => 10],
                ['text' => 'Uitgevoerd door: ' . implode(', ', $executorNames), 'size' => 10],
                ['text' => 'Gevalideerd door: ' . $validatorName, 'size' => 10],
                ['text' => 'Leeggoed: ' . (string) $preparation['packaging_description_snapshot']
                    . ($preparation['packaging_price_snapshot'] !== null ? ' · € ' . (string) $preparation['packaging_price_snapshot'] : ''), 'size' => 10],
                ['text' => ''],
                ['text' => 'Voorgeschreven kopij', 'size' => 12, 'bold' => true],
            ];
            foreach (explode("\n", (string) $preparation['prescribed_copy']) as $copyLine) $pdfLines[] = ['text' => $copyLine];
            $pdfLines[] = ['text' => ''];
            $pdfLines[] = ['text' => 'Protocol en werkelijk gewogen hoeveelheden', 'size' => 12, 'bold' => true];
            foreach ($pdfProtocolLines as $pdfProtocolLine) {
                $pdfLines[] = ['text' => $pdfProtocolLine['ingredient'] . ' · gepland '
                    . ($formatQuantity($pdfProtocolLine['planned']) ?: '—') . ' ' . $pdfProtocolLine['unit'], 'bold' => true];
                $actualDisplay = $pdfProtocolLine['actuals'] !== []
                    ? implode('; ', array_column($pdfProtocolLine['actuals'], 'display')) : '—';
                $plannedQuantity = is_numeric($pdfProtocolLine['planned']) ? (float) $pdfProtocolLine['planned'] : 0.0;
                $actualQuantity = array_sum(array_column($pdfProtocolLine['actuals'], 'quantity'));
                $deviation = $plannedQuantity > 0 ? (($actualQuantity - $plannedQuantity) / $plannedQuantity) * 100 : null;
                $deviationText = $deviation === null ? '—' : (($deviation >= 0 ? '+' : '') . number_format($deviation, 2, '.', '') . '%');
                $pdfLines[] = ['text' => 'Werkelijk: ' . $actualDisplay . ' · afwijking: ' . $deviationText];
            }
            $pdfLines[] = ['text' => 'Posologie: ' . (string) $preparation['posology_text']];
            $privateRoot = trim((string) getenv('GROMPIL_PRIVATE_STORAGE_DIR'));
            if ($privateRoot === '') $privateRoot = dirname(GROMPIL_ROOT) . DIRECTORY_SEPARATOR . 'grompil_private';
            $directory = rtrim($privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'compounding' . DIRECTORY_SEPARATOR . $companyId;
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) redirect($baseUrl . '?protocol=' . $preparationId . '&result=storage_error');
            $pdfFileStem = preg_replace('/[^A-Z0-9_-]/i', '_', $pCode);
            $pdfPath = $directory . DIRECTORY_SEPARATOR . $pdfFileStem . '.pdf';
            if (is_file($pdfPath)) {
                $revisionNumber = 2;
                do {
                    $pdfPath = $directory . DIRECTORY_SEPARATOR . $pdfFileStem . '-R' . $revisionNumber . '.pdf';
                    $revisionNumber++;
                } while (is_file($pdfPath));
            }
            $pdfBytes = $makePdf($pdfLines);
            if (@file_put_contents($pdfPath, $pdfBytes, LOCK_EX) === false) redirect($baseUrl . '?protocol=' . $preparationId . '&result=storage_error');
            try {
                $tx('BEGIN');
                db_query_params('company_compounding.finalize',
                    'UPDATE dt_company_compounding_preparations
                     SET status=\'validated\', p_code=$1, protocol_pdf_path=$2, protocol_pdf_created_at=now(),
                         executed_by_user_code=COALESCE(executed_by_user_code,
                             (SELECT weight.weighed_by_user_code FROM dt_company_compounding_weighings weight
                              WHERE weight.company_id=$4 AND weight.preparation_id=$5 AND weight.is_current
                              ORDER BY weight.weighed_at,weight.id LIMIT 1),$3),
                         checked_by_user_code=COALESCE(checked_by_user_code,$3),
                         validated_by_user_code=$3, validated_at=now(), updated_at=now()
                     WHERE company_id=$4 AND id=$5 AND status <> \'cancelled\'',
                    [$pCode, $pdfPath, $actorCode, $companyId, $preparationId]);
                db_query_params('company_compounding.finalize_event',
                    'INSERT INTO dt_company_compounding_events (company_id, preparation_id, event_key, event_data, actor_user_code)
                     VALUES ($1,$2,\'validated\',$3::JSONB,$4)',
                    [$companyId, $preparationId, json_encode(['p_code' => $pCode, 'tolerance_percent' => $tolerance], JSON_THROW_ON_ERROR), $actorCode]);
                db_query_params('company_compounding.finalize_clear_superseded_weighings',
                    'DELETE FROM dt_company_compounding_weighings
                     WHERE company_id=$1 AND preparation_id=$2 AND NOT is_current',
                    [$companyId, $preparationId]);
                $tx('COMMIT');
            } catch (Throwable $error) {
                try { $tx('ROLLBACK'); } catch (Throwable) {}
                @unlink($pdfPath);
                throw $error;
            }
            redirect($baseUrl . '?protocol=' . $preparationId . '&result=validated');
        }
        redirect($baseUrl . '?result=invalid');
    } catch (Throwable $error) {
        error_log('Company compounding request failed [' . get_class($error) . ']');
        redirect($baseUrl . '?result=error');
    }
}

$tab = $isSettingsPage ? 'settings' : ($isAnalysisPage ? 'analysis' : 'preparations');
$startModal = !$isSettingsPage && !$isAnalysisPage && (string) ($_GET['start'] ?? '') === '1';
$returnStatus = strtolower(trim((string) ($_GET['return_status'] ?? 'v')));
if (preg_match('/^[a-z][a-z0-9_-]{0,79}$/D', $returnStatus) !== 1) $returnStatus = 'v';
$returnPatient = strtoupper(trim((string) ($_GET['return_patient'] ?? '')));
if (preg_match('/^[A-Z0-9]{6}$/D', $returnPatient) !== 1) $returnPatient = '';
$dispenseReturnUrl = fn_appBaseHref() . 'dispense.php'
    . ($returnPatient !== '' ? '?patient=' . rawurlencode($returnPatient) . '&' : '?')
    . 'dispense_status=' . rawurlencode($returnStatus);
$prefillCustomerCode = preg_match('/^[A-Z0-9]{6}$/D', strtoupper(trim((string) ($_GET['customer_code'] ?? '')))) === 1
    ? strtoupper(trim((string) $_GET['customer_code'])) : '';
$prefillPatientName = is_scalar($_GET['patient_name'] ?? null) ? trim((string) $_GET['patient_name']) : '';
$prefillPrescriberName = is_scalar($_GET['prescriber_name'] ?? null) ? trim((string) $_GET['prescriber_name']) : '';
$prefillPrescriberCode = is_scalar($_GET['prescriber_code'] ?? null) ? strtoupper(trim((string) $_GET['prescriber_code'])) : '';
if ($startModal && $prefillCustomerCode !== '') {
    $patientResult = db_query_params('company_compounding.prefill_patient',
        'SELECT name_first, name_last FROM bt_customers
         WHERE company_id=$1 AND customer_code=$2 AND is_active',
        [$companyId, $prefillCustomerCode]);
    $patientRow = pg_fetch_assoc($patientResult) ?: null;
    if ($patientRow !== null) {
        $prefillPatientName = trim((string) $patientRow['name_first'] . ' ' . mb_strtoupper(trim((string) $patientRow['name_last']), 'UTF-8'));
    } else {
        $prefillCustomerCode = '';
    }
}
if ($startModal && preg_match('/^[A-Z0-9]{6}$/D', $prefillPrescriberCode) === 1) {
    $prescriberResult = db_query_params('company_compounding.prefill_prescriber',
        'SELECT name_first, name_last FROM bt_caregivers
         WHERE caregiver_code=$1 AND is_active AND (owner_company_id IS NULL OR owner_company_id=$2)',
        [$prefillPrescriberCode, $companyId]);
    $prescriberRow = pg_fetch_assoc($prescriberResult) ?: null;
    if ($prescriberRow !== null) {
        $prefillPrescriberName = trim((string) $prescriberRow['name_first'] . ' ' . mb_strtoupper(trim((string) $prescriberRow['name_last']), 'UTF-8'));
    } else {
        $prefillPrescriberCode = '';
    }
}
$requestedProtocolId = filter_var($_GET['protocol'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$requestedViewId = filter_var($_GET['view'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$analysisMaterialId = filter_var($_GET['raw_material_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$analysisMaterialName = is_scalar($_GET['material_name'] ?? null) ? trim((string) $_GET['material_name']) : '';
$analysisSearch = is_scalar($_GET['analysis_search'] ?? null) ? trim((string) $_GET['analysis_search']) : '';
$analysisSearchPattern = '%' . $analysisSearch . '%';
$analysisReturnProtocolId = filter_var($_GET['return_protocol_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$analysisReturnLineId = filter_var($_GET['return_line_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$analysisReturnIsValid = false;
$currentPreparation = null;
$preparationLines = [];
$weighingsByLine = [];
$unitValues = [];
$flashPot = null;
try {
    $flashPotSerial = filter_var($_GET['pot_serial'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if ($flashPotSerial > 0 && in_array($flashKey, ['pot_saved', 'pot_inactive', 'pot_reactivated', 'pot_updated'], true)) {
        $flashPotResult = db_query_params('company_compounding.analysis_flash_pot',
            'SELECT pot.serial_number, material.preferred_name_nl
             FROM dt_company_compounding_analysis_register pot
             JOIN xt_compounding_raw_materials material ON material.id=pot.raw_material_id
             WHERE pot.company_id=$1 AND pot.serial_number=$2', [$companyId, $flashPotSerial]);
        $flashPot = pg_fetch_assoc($flashPotResult) ?: null;
    }
    if ($requestedProtocolId > 0 || $requestedViewId > 0) {
        $targetId = $requestedProtocolId ?: $requestedViewId;
        $prepResult = db_query_params('company_compounding.preparation_load',
            'SELECT * FROM dt_company_compounding_preparations WHERE company_id=$1 AND id=$2', [$companyId,$targetId]);
        $currentPreparation = pg_fetch_assoc($prepResult) ?: null;
        if ($currentPreparation !== null) {
            $lineResult = db_query_params('company_compounding.preparation_lines_load',
                'SELECT line.*, material.preferred_name_nl AS catalog_name,
                        COALESCE(weighing.actual_quantity,\'0\') AS actual_quantity,
                        COALESCE(weighing.actual_unit, line.protocol_unit) AS actual_unit,
                        COALESCE(weighing.units_match,FALSE) AS units_match,
                        COALESCE(weighing.pot_serial,\'\') AS pot_serial
                 FROM dt_company_compounding_preparation_lines line
                 LEFT JOIN xt_compounding_raw_materials material ON material.id=line.raw_material_id
                 LEFT JOIN LATERAL (
                    SELECT SUM(w.actual_quantity)::TEXT AS actual_quantity,MAX(w.actual_unit) AS actual_unit,
                           bool_and(w.actual_unit = line.protocol_unit OR line.protocol_unit = \'\' OR w.actual_unit = \'\') AS units_match,
                           string_agg(pot.serial_number::TEXT,\', \' ORDER BY w.id) AS pot_serial
                    FROM dt_company_compounding_weighings w
                    JOIN dt_company_compounding_analysis_register pot ON pot.company_id=w.company_id AND pot.id=w.analysis_register_id
                 WHERE w.company_id=line.company_id AND w.preparation_id=line.preparation_id AND w.preparation_line_id=line.id AND w.is_current
                 ) weighing ON TRUE
                 WHERE line.company_id=$1 AND line.preparation_id=$2
                 ORDER BY CASE WHEN line.line_type=\'excipient\' THEN 1 ELSE 0 END,line.protocol_sort_order,line.id', [$companyId,$targetId]);
            while ($line = pg_fetch_assoc($lineResult)) $preparationLines[] = $line;
        }
    }
    if ($isAnalysisPage && $analysisReturnProtocolId > 0 && $analysisReturnLineId > 0) {
        $returnLine = db_query_params('company_compounding.analysis_return_line_load',
            'SELECT line.raw_material_id, line.ingredient_text
             FROM dt_company_compounding_preparation_lines line
             JOIN dt_company_compounding_preparations preparation
               ON preparation.company_id=line.company_id AND preparation.id=line.preparation_id
             WHERE line.company_id=$1 AND line.preparation_id=$2 AND line.id=$3
               AND preparation.status NOT IN (\'validated\',\'cancelled\')',
            [$companyId, $analysisReturnProtocolId, $analysisReturnLineId]);
        $returnLineRow = pg_fetch_assoc($returnLine) ?: null;
        if ($returnLineRow !== null && ($analysisMaterialId < 1 || $returnLineRow['raw_material_id'] === null
            || (int) $returnLineRow['raw_material_id'] === $analysisMaterialId)) {
            $analysisReturnIsValid = true;
            if ($returnLineRow['raw_material_id'] !== null) $analysisMaterialId = (int) $returnLineRow['raw_material_id'];
            if ($analysisMaterialName === '') $analysisMaterialName = trim((string) $returnLineRow['ingredient_text']);
        } else {
            $analysisReturnProtocolId = 0;
            $analysisReturnLineId = 0;
            $analysisMaterialId = 0;
            $analysisMaterialName = '';
        }
    }
    $listResult = db_query_params('company_compounding.preparations_list',
        'SELECT preparation.*,
                to_char(preparation.created_at AT TIME ZONE \'Europe/Brussels\', \'DD-MM-YYYY HH24:MI\') AS created_local,
                COALESCE(NULLIF(creator.acronym, \'\'), creator.user_code) AS creator_acronym,
                (SELECT count(*) FROM dt_company_compounding_preparation_lines line
          WHERE line.company_id=preparation.company_id AND line.preparation_id=preparation.id) AS line_count
         FROM dt_company_compounding_preparations preparation
         LEFT JOIN bt_users creator ON creator.user_code=preparation.created_by_user_code
         WHERE preparation.company_id=$1
           AND ($2::VARCHAR IS NULL OR preparation.preparation_type=$2)
         ORDER BY preparation.created_at DESC,preparation.id DESC LIMIT 100', [$companyId, $dedicatedPreparationType]);
    $preparations = [];
    while ($row = pg_fetch_assoc($listResult)) $preparations[] = $row;
    $analysisResult = $analysisMaterialId > 0
        ? db_query_params('company_compounding.analysis_list_material',
            'SELECT pot.*, material.preferred_name_nl FROM dt_company_compounding_analysis_register pot
             JOIN xt_compounding_raw_materials material ON material.id=pot.raw_material_id
             WHERE pot.company_id=$1 AND pot.raw_material_id=$2 AND material.preferred_name_nl ILIKE $3
             ORDER BY pot.serial_number DESC', [$companyId, $analysisMaterialId, $analysisSearchPattern])
        : db_query_params('company_compounding.analysis_list',
            'SELECT pot.*, material.preferred_name_nl FROM dt_company_compounding_analysis_register pot
             JOIN xt_compounding_raw_materials material ON material.id=pot.raw_material_id
             WHERE pot.company_id=$1 AND material.preferred_name_nl ILIKE $2
             ORDER BY pot.serial_number DESC LIMIT 100', [$companyId, $analysisSearchPattern]);
    $analysisPots = [];
    while ($row = pg_fetch_assoc($analysisResult)) $analysisPots[] = $row;
    $purchaseLinesResult = db_query_params('company_compounding.received_order_lines',
        'SELECT line.id, order_header.order_number, supplier.name AS supplier_name,
                line.product_description, line.quantity_received
         FROM dt_purchase_order_lines line
         JOIN ct_purchase_orders order_header ON order_header.company_id=line.company_id AND order_header.id=line.purchase_order_id
         JOIN bt_companies supplier ON supplier.id=order_header.wholesaler_company_id
         WHERE line.company_id=$1 AND line.quantity_received > 0
         ORDER BY order_header.completed_at DESC NULLS LAST, order_header.created_at DESC, line.id DESC LIMIT 100', [$companyId]);
    $purchaseOrderLines = [];
    while ($row = pg_fetch_assoc($purchaseLinesResult)) $purchaseOrderLines[] = $row;
    $settingsResult = db_query_params('company_compounding.settings_load',
        'SELECT COALESCE((SELECT tolerance_percent::TEXT FROM ct_company_compounding_settings WHERE company_id=$1),\'10.00\') AS tolerance,
                COALESCE((SELECT chemical_results_per_page FROM ct_company_compounding_settings WHERE company_id=$1),20) AS chemical_results_per_page', [$companyId]);
    $toleranceValue = (string) pg_fetch_result($settingsResult, 0, 'tolerance');
    $chemicalResultsPerPage = min(100, max(5, (int) pg_fetch_result($settingsResult, 0, 'chemical_results_per_page')));
    $formLanguage = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
    $galenicFormsResult = db_query_params('company_compounding.galenic_forms_list',
        'SELECT form_code, description_nl, description_fr, description_en, description_de, source_key FROM public.xt_compounding_galenic_forms
         WHERE is_active AND show_in_galenic_forms
         ORDER BY sort_order COLLATE "C", form_code COLLATE "C"');
    $galenicForms = [];
    while ($row = pg_fetch_assoc($galenicFormsResult)) $galenicForms[] = $row;
    $posologyResult = db_query_params('company_compounding.posology_options',
        'SELECT posology_text FROM dt_posology_templates
         WHERE company_id=$1 AND context_key=\'compounding\' AND cnk IS NULL AND is_active
         ORDER BY lower(posology_text) LIMIT 100', [$companyId]);
    $posologyOptions = [];
    while ($row = pg_fetch_assoc($posologyResult)) $posologyOptions[] = (string) $row['posology_text'];
    $unitRows = dd_varia_get_options('compounding_units', '_root');
    $unitValues = array_values(array_map(static fn(array $row): string => (string) $row['label'], $unitRows));
    $packagingResult = db_query_params('company_compounding.packaging_list',
        'SELECT id,description,charge_price::TEXT,is_active FROM ct_company_compounding_packaging WHERE company_id=$1 ORDER BY is_active DESC,sort_order,lower(description),id', [$companyId]);
    $packagingRows = [];
    while ($row = pg_fetch_assoc($packagingResult)) $packagingRows[] = $row;
    $synonymsResult = db_query_params('company_compounding.synonyms_list',
        'SELECT synonym.id, synonym.synonym, material.preferred_name_nl
         FROM ct_company_compounding_raw_material_synonyms synonym
         JOIN public.xt_compounding_raw_materials material ON material.id=synonym.raw_material_id
         WHERE synonym.company_id=$1
         ORDER BY lower(material.preferred_name_nl), lower(synonym.synonym), synonym.id', [$companyId]);
    $companySynonyms = [];
    while ($row = pg_fetch_assoc($synonymsResult)) $companySynonyms[] = $row;
} catch (GrompilDatabaseQueryException) {
    grompil_show_error(503, 72011, fn_t('compounding_unavailable'), 'Magistrale module niet beschikbaar');
}

$formulaRevisionPdfs = [];
if ($requestedProtocolId > 0 && $currentPreparation !== null
    && in_array((string) $currentPreparation['preparation_type'], ['stock', 'semi_finished', 'house_specialty'], true)) {
    $revisionPdfResult = db_query_params('company_compounding.formula_revision_pdf_list',
        'SELECT id, event_data->>\'previous_p_code\' AS previous_p_code,
                to_char(created_at AT TIME ZONE \'Europe/Brussels\', \'DD-MM-YYYY HH24:MI\') AS created_local
         FROM dt_company_compounding_events
         WHERE company_id=$1 AND preparation_id=$2 AND event_key=\'formula_reopened\'
           AND COALESCE(event_data->>\'previous_pdf_path\',\'\') <> \'\'
         ORDER BY id DESC', [$companyId, $requestedProtocolId]);
    while ($revisionPdfResult && $revisionPdf = pg_fetch_assoc($revisionPdfResult)) $formulaRevisionPdfs[] = $revisionPdf;
}

$alert = '';
if (isset($flashMap[$flashKey])) {
    $flashText = fn_t($flashMap[$flashKey][1]);
    if ($flashPot !== null) {
        $flashText = strtr(fn_t($flashMap[$flashKey][1] . '_identified'), [
            '{pot}' => '#' . (int) $flashPot['serial_number'] . ' ' . (string) $flashPot['preferred_name_nl'],
        ]);
    }
    $alert = '<div class="alert alert-' . e($flashMap[$flashKey][0]) . '" role="status">' . e($flashText) . '</div>';
}
$tabs = '';

$materialsWidget = static function (string $idPrefix, string $name, string $hiddenName = 'raw_material_id[]', ?string $textFieldName = null, bool $showLocationFilter = false, string $initialText = '', int $initialId = 0): string {
    return '<div class="position-relative" data-material-picker><div class="d-flex justify-content-between align-items-center gap-2"><label class="form-label mb-1" for="' . e($idPrefix) . '">' . e($name) . '</label>'
        . ($showLocationFilter ? '<div class="form-check form-check-inline mb-1"><input class="form-check-input" id="material-location-filter" type="checkbox" data-material-location-filter><label class="form-check-label" for="material-location-filter">' . e(fn_t('compounding_location_code_filter')) . '</label></div>' : '')
        . '</div>'
        . '<input class="form-control" id="' . e($idPrefix) . '" type="search" autocomplete="off" data-material-search'
        . ($textFieldName !== null ? ' name="' . e($textFieldName) . '" maxlength="500"' : '')
        . ' value="' . e($initialText) . '" placeholder="' . e(fn_t('compounding_material_search')) . '">'
        . '<input id="' . e($idPrefix . '-id') . '" type="hidden" name="' . e($hiddenName) . '" value="' . ($initialId > 0 ? $initialId : '') . '" data-material-id>'
        . '<div class="list-group position-absolute top-100 start-0 end-0 shadow d-none" data-material-results style="z-index:5;max-height:min(60vh,24rem);overflow-y:auto"></div></div>';
};
$unitSelect = static function (string $id, string $name, string $selected = '', bool $required = false) use ($unitValues): string {
    $html = '<select class="form-select compounding-unit-select" id="' . e($id) . '" name="' . e($name) . '" aria-label="' . e(fn_t('compounding_unit')) . '"' . ($required ? ' required' : '') . '><option value="">—</option>';
    foreach ($unitValues as $unit) {
        $unitKeyAttribute = $unit === fn_t('compounding_unit_pieces') ? ' data-unit-key="compounding_unit_pieces"' : '';
        $html .= '<option value="' . e($unit) . '"' . $unitKeyAttribute . ($selected === $unit ? ' selected' : '') . '>' . e($unit) . '</option>';
    }
    return $html . '</select>';
};

$pageTitle = $isSettingsPage ? fn_t('company_general_settings') : ($isAnalysisPage ? fn_t('compounding_analysis_register') : match ($dedicatedPreparationType) {
    'stock' => fn_t('compounding_stock_title'),
    'semi_finished' => fn_t('compounding_semi_title'),
    default => fn_t('compounding_title'),
});
$pageIntro = $isSettingsPage ? fn_t('company_general_settings_intro') : ($isAnalysisPage ? fn_t('compounding_register_intro') : match ($dedicatedPreparationType) {
    'stock' => fn_t('compounding_stock_intro'),
    'semi_finished' => fn_t('compounding_semi_intro'),
    default => fn_t('compounding_intro'),
});
$preparationManagementLinks = '<nav class="d-flex gap-2 flex-wrap mb-3" aria-label="' . e(fn_t('compounding_preparations')) . '">';
foreach ([
    ['company-compounding-stock.php', 'compounding_stock_title'],
    ['company-compounding-semi-finished.php', 'compounding_semi_title'],
    ['company-house-specialties.php', 'company_house_specialties_title'],
] as [$route, $labelKey]) {
    if (grompil_can_access_module($route, $user, $company)) {
        $preparationManagementLinks .= '<a class="btn btn-sm ' . ($scriptName === $route ? 'btn-primary' : 'btn-outline-primary') . '" href="' . e($route) . '">' . e(fn_t($labelKey)) . '</a>';
    }
}
$preparationManagementLinks .= '</nav>';
$content = '<main class="container py-4"><div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-3"><div><p class="eyebrow mb-1">'
    . e(fn_t('workspace_label')) . '</p><h1 class="h2 mb-1">' . e($pageTitle) . '</h1><p class="text-secondary mb-0">' . e($pageIntro) . '</p></div>'
    . '<div class="d-flex gap-2 flex-wrap">'
    . ($isSettingsPage || $isAnalysisPage || $isDedicatedPreparationPage ? '<a class="btn btn-outline-secondary" href="company-compounding.php">' . e(fn_t('compounding_title')) . '</a>' : '<a class="btn btn-outline-primary" href="company-compounding-analysis.php">' . e(fn_t('compounding_analysis_register')) . '</a>')
    . ($isCompanyAdmin && !$isSettingsPage ? '<a class="btn btn-outline-primary" href="company-settings.php">' . e(fn_t('company_general_settings')) . '</a>' : '')
    . '<a class="btn btn-outline-secondary" href="dispense.php">' . e(fn_t('dispensing_history_back_to_dispensing')) . '</a></div></div>'
    . ((!$isSettingsPage && !$isAnalysisPage) ? $preparationManagementLinks : '') . $alert . $tabs;

if ($isSettingsPage) {
    $settingsTabs = [
        'company-profile.php' => 'company_profile_title',
        'company_security.php' => 'company_permission_settings',
        'company-function-keys.php' => 'company_function_keys_title',
    ];
    $content .= '<ul class="nav nav-tabs mb-4" role="tablist"><li class="nav-item" role="presentation"><a class="nav-link active" href="company-settings.php" role="tab" aria-selected="true">'
        . e(fn_t('compounding_title')) . '</a></li>';
    foreach ($settingsTabs as $settingsRoute => $labelKey) {
        if (grompil_can_access_module($settingsRoute, $user, $company)) {
            $content .= '<li class="nav-item" role="presentation"><a class="nav-link" href="' . e($settingsRoute) . '" role="tab">' . e(fn_t($labelKey)) . '</a></li>';
        }
    }
    $content .= '</ul>';
}

if ($tab === 'preparations') {
    $galenicFormSelect = '<select class="form-select" id="galenic-form" name="galenic_form_code" required><option value="">' . e(fn_t('compounding_form_choose')) . '</option>';
    foreach ($galenicForms as $form) {
        $formLabel = $getGalenicFormLabel($form, $formLanguage);
        $formCodePrefix = strtoupper((string) ($form['source_key'] ?? 'RIZIV')) === 'RIZIV'
            ? (string) $form['form_code'] . ' · ' : '';
        $galenicFormSelect .= '<option value="' . e((string) $form['form_code']) . '">' . e($formCodePrefix . $formLabel) . '</option>';
    }
    $galenicFormSelect .= '</select>';
    $posologySelect = '<select class="form-select mb-2" id="posology-template"><option value="">' . e(fn_t('compounding_posology_choose')) . '</option>';
    foreach ($posologyOptions as $option) $posologySelect .= '<option value="' . e($option) . '">' . e($option) . '</option>';
    $posologySelect .= '</select>';
    $packagingSelect = '<select class="form-select" id="preparation-packaging" name="packaging_id"><option value="">' . e(fn_t('compounding_no_packaging')) . '</option>';
    foreach ($packagingRows as $item) {
        if ($item['is_active'] !== 't') continue;
        $packagingSelect .= '<option value="' . (int) $item['id'] . '">' . e((string) $item['description'] . ' · ' . $item['charge_price'] . ' €') . '</option>';
    }
    $packagingSelect .= '<option value="varia">' . e(fn_t('compounding_packaging_varia')) . '</option>';
    $packagingSelect .= '</select>';
    $variaPriceInput = '<div id="preparation-varia-price-wrap" class="mt-2" hidden><label class="form-label" for="preparation-varia-price">' . e(fn_t('compounding_packaging_varia_price')) . '</label><div class="input-group"><input id="preparation-varia-price" class="form-control" name="varia_price" inputmode="decimal"><span class="input-group-text">€</span></div><div class="form-text">' . e(fn_t('compounding_packaging_varia_help')) . '</div></div>';
    $content .= '<div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0">' . e(fn_t('compounding_recent')) . '</h2>' . ($requestedProtocolId === 0 ? '<a class="btn btn-primary" href="#new-preparation">' . e(fn_t('compounding_new')) . '</a>' : '') . '</div>';
    if ($preparations === []) {
        $content .= '<div class="alert alert-light border">' . e(fn_t('compounding_no_preparations')) . '</div>';
    } else {
        $content .= '<div class="table-responsive card"><table class="table table-striped align-middle mb-0"><thead><tr><th>' . e(fn_t('compounding_code')) . '</th><th>' . e(fn_t('compounding_date')) . '</th><th>' . e(fn_t('compounding_created_by')) . '</th><th>' . e(fn_t($isDedicatedPreparationPage ? 'compounding_slug_name' : 'compounding_patient')) . '</th><th>' . e(fn_t('compounding_form')) . '</th><th>' . e(fn_t('compounding_status')) . '</th><th>' . e(fn_t('compounding_lines')) . '</th><th></th></tr></thead><tbody>';
        foreach ($preparations as $row) {
            $code = (string) ($row['m_code'] ?: ($typeCode((string) $row['preparation_type']) . $row['serial_number']));
            $content .= '<tr><td><a class="fw-semibold" href="' . e($baseUrl . '?view=' . (int) $row['id']) . '#magistral-modal">' . e($code) . '</a>'
                . ($row['status'] === 'validated' && !empty($row['p_code'])
                    ? '<a class="btn btn-sm btn-outline-secondary p-1 ms-1 align-middle" href="' . e($baseUrl . '?pdf=' . (int) $row['id']) . '" target="_blank" rel="noopener" title="' . e(fn_t('compounding_pdf_open') . ' · ' . (string) $row['p_code']) . '" aria-label="' . e(fn_t('compounding_pdf_open') . ' · ' . (string) $row['p_code']) . '"><svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 1.5h6l4 4v9H3zM9 1.5v4h4M5 8h6M5 10h6M5 12h4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"/></svg></a>' : '') . '</td>'
                . '<td>' . e((string) $row['created_local']) . '</td><td>' . e((string) ($row['creator_acronym'] ?: $row['created_by_user_code'])) . '</td>'
                . '<td>' . e((string) ($isDedicatedPreparationPage ? ($row['source_reference'] ?: '—') : ($row['patient_name_snapshot'] ?: '—'))) . '</td><td>' . e((string) ($row['galenic_form'] ?: '—') . ($row['galenic_quantity'] !== null && $row['galenic_unit'] !== '' ? ' · ' . $formatQuantity($row['galenic_quantity']) . ' ' . (string) $row['galenic_unit'] : '')) . '</td><td>' . e(fn_t('compounding_status_' . $row['status'])) . '</td><td>' . (int) $row['line_count'] . '</td><td class="text-end text-nowrap">'
                . (in_array($row['status'], ['validated','cancelled'], true) ? '' : '<a class="btn btn-sm btn-outline-primary" href="' . e($baseUrl . '?protocol=' . (int) $row['id']) . '">' . e(fn_t('compounding_open_protocol')) . '</a>')
                . ($isCompanyAdmin ? '<form method="post" class="d-inline" onsubmit="return confirm(this.dataset.confirm)" data-confirm="' . e(fn_t('compounding_delete_confirm')) . '">' . csrf_field() . '<input type="hidden" name="action" value="delete_preparation"><input type="hidden" name="preparation_id" value="' . (int) $row['id'] . '"><button class="btn btn-sm btn-outline-danger ms-1" type="submit" aria-label="' . e(fn_t('compounding_delete')) . '" title="' . e(fn_t('compounding_delete')) . '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 4h11M6 4V2.5h4V4m2.5 0-.6 9.2a1 1 0 0 1-1 .8H5.1a1 1 0 0 1-1-.8L3.5 4m2.8 2.2v5.4m3.4-5.4v5.4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.3"/></svg></button></form>' : '') . '</td></tr>';
        }
        $content .= '</tbody></table></div>';
    }
    if ($requestedProtocolId === 0) {
    $content .= ($startModal ? '<div class="modal fade show" tabindex="-1" role="dialog" aria-modal="true" style="display:block;background:rgba(0,0,0,.58)"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content" style="background:#eef1f3"><div class="modal-header"><h2 class="modal-title h5">' . e(fn_t('compounding_new')) . '</h2><a class="btn-close" href="' . e($dispenseReturnUrl) . '" aria-label="' . e(fn_t('close')) . '"></a></div><div class="modal-body" style="background:#eef1f3">' : '')
        . '<section class="card mt-4" id="new-preparation"' . ($startModal ? ' style="background:#e5e9ec;border-color:#c8d0d6"' : '') . '>'
        . ($startModal ? '' : '<div class="card-header fw-semibold">' . e(fn_t('compounding_new')) . '</div>')
        . '<div class="card-body"' . ($startModal ? ' style="background:#e5e9ec"' : '') . '><form method="post" class="row g-3">' . csrf_field() . '<input id="compounding-action" type="hidden" name="action" value="create">'
        . ($startModal
            ? '<div class="col-12"><p class="mb-0"><span>' . e(fn_t('compounding_patient')) . ':</span> <span data-prefill-patient>' . e($prefillPatientName ?: '—') . '</span>, <span>' . e(fn_t('compounding_doctor_label')) . ':</span> <span data-prefill-prescriber>' . e($prefillPrescriberName ?: '—') . '</span></p><input id="patient-name" type="hidden" name="patient_name" value="' . e($prefillPatientName) . '"><input id="customer-code" type="hidden" name="customer_code" value="' . e($prefillCustomerCode) . '"><input id="prescriber-name" type="hidden" name="prescriber_name" value="' . e($prefillPrescriberName) . '" data-prescriber-code="' . e($prefillPrescriberCode) . '"><input id="preparation-type" type="hidden" name="preparation_type" value="individual"><input type="hidden" name="source_type" value="paper"><input type="hidden" name="source_reference" value=""><input type="hidden" name="prescription_number" value=""></div>'
            : ($isDedicatedPreparationPage
                ? '<input id="preparation-type" type="hidden" name="preparation_type" value="' . e((string) $dedicatedPreparationType) . '"><input type="hidden" name="source_type" value="internal"><div class="col-12 col-md-6"><label class="form-label" for="source-reference">' . e(fn_t('compounding_slug_name')) . '</label><input id="source-reference" class="form-control" name="source_reference" maxlength="120" required></div>'
                : ''))
        . ($startModal || $isDedicatedPreparationPage
            ? ''
            : '<div class="col-12 col-md-4"><label class="form-label" for="preparation-type">' . e(fn_t('compounding_type')) . '</label><select class="form-select" id="preparation-type" name="preparation_type">'
                . '<option value="individual">' . e(fn_t('compounding_type_individual')) . '</option><option value="stock">' . e(fn_t('compounding_type_stock')) . '</option><option value="house_specialty">' . e(fn_t('compounding_type_house')) . '</option><option value="semi_finished">' . e(fn_t('compounding_type_semi')) . '</option></select></div>'
                . '<div class="col-12 col-md-4"><label class="form-label" for="source-type">' . e(fn_t('compounding_source')) . '</label><select class="form-select" id="source-type" name="source_type"><option value="paper">' . e(fn_t('compounding_source_paper')) . '</option><option value="bep">' . e(fn_t('compounding_source_bep')) . '</option><option value="internal">' . e(fn_t('compounding_source_internal')) . '</option></select></div>'
                . '<div class="col-12 col-md-4"><label class="form-label" for="source-reference">' . e(fn_t('compounding_source_reference')) . '</label><input id="source-reference" class="form-control" name="source_reference" maxlength="120"></div>')
        . ($startModal || $isDedicatedPreparationPage
            ? ''
            : '<div class="col-12 col-md-6"><label class="form-label" for="patient-name">' . e(fn_t('compounding_patient')) . '</label><div class="position-relative" data-compounding-entity-picker="patients"><input id="patient-name" class="form-control" name="patient_name" maxlength="260" value="' . e($prefillPatientName) . '" autocomplete="off" data-compounding-entity-search="patients"><div class="list-group position-absolute top-100 start-0 end-0 shadow d-none" data-compounding-entity-results style="z-index:6"></div></div></div>'
            . '<div class="col-12 col-md-3"><label class="form-label" for="customer-code">' . e(fn_t('compounding_patient_code')) . '</label><input id="customer-code" class="form-control" name="customer_code" maxlength="6" value="' . e($prefillCustomerCode) . '"></div>')
        . ($startModal || $isDedicatedPreparationPage ? '' : '<div class="col-12 col-md-3"><label class="form-label" for="prescription-number">' . e(fn_t('compounding_prescription_number')) . '</label><input id="prescription-number" class="form-control" name="prescription_number" maxlength="80"></div>')
        . ($startModal || $isDedicatedPreparationPage
            ? ''
            : '<div class="col-12 col-md-6"><label class="form-label" for="prescriber-name">' . e(fn_t('compounding_prescriber')) . '</label><div class="position-relative" data-compounding-entity-picker="caregivers"><input id="prescriber-name" class="form-control" name="prescriber_name" maxlength="260" value="' . e($prefillPrescriberName) . '" autocomplete="off" data-compounding-entity-search="caregivers" data-prescriber-code="' . e($prefillPrescriberCode) . '"><div class="list-group position-absolute top-100 start-0 end-0 shadow d-none" data-compounding-entity-results style="z-index:6"></div></div></div>')
        . '<div class="col-12"><section class="card" data-ingredient-card><div class="card-header fw-semibold">' . e(fn_t('compounding_ingredients')) . '</div><div class="card-body py-2"><div class="vstack gap-0" data-ingredient-lines>';
    $content .= '<div class="row g-2 align-items-center py-2 border-bottom" data-ingredient-row><div class="col-12 col-lg-7">'
        . $materialsWidget('material-search-1', fn_t('compounding_ingredient'), 'raw_material_id[]', 'ingredient_text[]', true)
        . '</div><div class="col-6 col-lg-1"><label class="form-label" for="ingredient-instruction-1">AAA</label><select class="form-select" id="ingredient-instruction-1" name="instruction_key[]"><option value="">—</option><option value="ad">ad</option><option value="ana">ana</option><option value="ana_ad">ana ad</option></select></div>'
        . '<div class="col-6 col-lg-2"><label class="form-label" for="ingredient-quantity-1">' . e(fn_t('compounding_quantity')) . '</label><input class="form-control" id="ingredient-quantity-1" name="prescribed_quantity[]" inputmode="decimal"></div>'
        . '<div class="col-6 col-lg-2"><label class="form-label" for="ingredient-unit-1">' . e(fn_t('compounding_unit')) . '</label>' . $unitSelect('ingredient-unit-1', 'prescribed_unit[]') . '</div></div>';
    $content .= '</div></div></section></div>'
        . '<div class="col-12 col-md-3"><label class="form-label" for="galenic-form">' . e(fn_t('compounding_form')) . '</label>' . $galenicFormSelect . '</div><div class="col-6 col-md-2"><label class="form-label" for="galenic-quantity">' . e(fn_t('compounding_quantity')) . '</label><input id="galenic-quantity" class="form-control" name="galenic_quantity" inputmode="decimal" required></div><div class="col-6 col-md-2"><label class="form-label" for="galenic-unit">' . e(fn_t('compounding_unit')) . '</label>' . $unitSelect('galenic-unit', 'galenic_unit', '', true) . '</div>'
        . '<div class="col-12 col-md-3" data-individual-only><label class="form-label" for="preparation-packaging">' . e(fn_t('compounding_packaging')) . '</label>' . $packagingSelect . $variaPriceInput . '</div>'
        . '<div class="col-12"><label class="form-label" for="posology-template">' . e(fn_t('compounding_posology')) . '</label>' . $posologySelect . '<input id="posology" class="form-control" name="posology_text" maxlength="1000"><div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="save-posology-template" name="save_posology_template" value="1"><label class="form-check-label" for="save-posology-template">' . e(fn_t('compounding_posology_save_favorite')) . '</label></div></div>'
        . '<div class="col-12"><label class="form-label" for="preparation-notes">' . e(fn_t('compounding_notes')) . '</label><textarea class="form-control" id="preparation-notes" name="preparation_notes" rows="2"></textarea></div><div class="col-12"><button class="btn btn-primary" type="submit">' . e(fn_t('compounding_save_start')) . '</button></div></form></div></section>'
        . ($startModal ? '</div></div></div></div>' : '');
    }
}

if ($tab === 'analysis') {
    $purchaseLineOptions = '<option value="">' . e(fn_t('compounding_order_line_none')) . '</option>';
    foreach ($purchaseOrderLines as $purchaseLine) {
        $purchaseLineOptions .= '<option value="' . (int) $purchaseLine['id'] . '">' . e((string) $purchaseLine['order_number'] . ' · ' . $purchaseLine['supplier_name'] . ' · ' . $purchaseLine['product_description'] . ' · ontvangen: ' . $formatQuantity($purchaseLine['quantity_received'])) . '</option>';
    }
    $analysisReturnLink = $analysisReturnIsValid
        ? '<div class="alert alert-light border d-flex align-items-center justify-content-between gap-2 flex-wrap"><span>' . e(fn_t('compounding_protocol_title')) . ' · ' . e($analysisMaterialName) . '</span><a class="btn btn-sm btn-outline-secondary" href="company-compounding.php?protocol=' . $analysisReturnProtocolId . '">' . e(fn_t('compounding_back_to_protocol')) . '</a></div>'
        : '';
    $returnFields = $analysisReturnIsValid
        ? '<input id="analysis-return-protocol" type="hidden" name="return_protocol_id" value="' . $analysisReturnProtocolId . '"><input id="analysis-return-line" type="hidden" name="return_line_id" value="' . $analysisReturnLineId . '">'
        : '';
    $content .= $analysisReturnLink
        . '<div class="mb-3"><button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#analysis-add-pot-modal">' . e(fn_t('compounding_register_add')) . '</button></div>'
        . '<div class="modal fade" id="analysis-add-pot-modal" data-edit-title="' . e(fn_t('compounding_pot_edit')) . '" data-edit-ok="' . e(fn_t('compounding_pot_edit_ok')) . '" data-order-line-label="' . e(fn_t('compounding_order_line_selected')) . '" tabindex="-1" aria-labelledby="analysis-add-pot-title" aria-hidden="true"' . ($analysisReturnIsValid && !isset($_GET['analysis_search']) ? ' data-analysis-auto-open' : '') . '><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="analysis-add-pot-title">' . e(fn_t('compounding_register_add')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div><div class="modal-body"><p class="small text-secondary" data-analysis-registration-intro>' . e(fn_t('compounding_register_intro')) . '</p><form method="post" class="row g-3">' . csrf_field() . '<input id="analysis-action" type="hidden" name="action" value="add_pot"><input id="analysis-edit-serial" type="hidden" name="serial_number" value="">' . $returnFields . '<div class="col-12 col-md-5">' . $materialsWidget('analysis-material-search', fn_t('compounding_material'), 'raw_material_id', null, false, $analysisMaterialName, $analysisMaterialId) . '</div>'
        . '<div class="col-12 col-md-3"><label class="form-label" for="analysis-order-line">' . e(fn_t('compounding_purchase_order_line')) . '</label><select id="analysis-order-line" class="form-select" name="purchase_order_line_id">' . $purchaseLineOptions . '</select></div><div class="col-12 col-md-3"><label class="form-label" for="analysis-supplier">' . e(fn_t('compounding_supplier')) . '</label><input id="analysis-supplier" class="form-control" name="supplier_name"></div><div class="col-12 col-md-2"><label class="form-label" for="analysis-lot">' . e(fn_t('compounding_lot')) . '</label><input id="analysis-lot" class="form-control" name="supplier_lot_number"></div><div class="col-12 col-md-2"><label class="form-label" for="analysis-expiry">' . e(fn_t('compounding_expiry')) . '</label><input id="analysis-expiry" type="date" class="form-control" name="expires_on"></div>'
        . '<div class="col-6 col-md-2"><label class="form-label" for="analysis-strength">' . $tooltipLabel(fn_t('compounding_activity_conversion'), fn_t('compounding_activity_conversion_help')) . '</label><input id="analysis-strength" class="form-control" name="pot_strength" inputmode="decimal"></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-strength-unit">' . e(fn_t('compounding_unit')) . '</label><select id="analysis-strength-unit" class="form-select" name="pot_strength_unit">' . $renderConversionUnitOptions($activityUnitOptions) . '</select></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-conversion">' . $tooltipLabel(fn_t('compounding_salt_conversion'), fn_t('compounding_salt_conversion_help')) . '</label><input id="analysis-conversion" class="form-control" name="pot_conversion_value" inputmode="decimal"></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-conversion-unit">' . e(fn_t('compounding_unit')) . '</label><select id="analysis-conversion-unit" class="form-select" name="pot_conversion_unit">' . $renderConversionUnitOptions($saltConversionUnitOptions) . '</select></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-density">' . e(fn_t('compounding_density')) . '</label><input id="analysis-density" class="form-control" name="density" inputmode="decimal"></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-density-unit">' . e(fn_t('compounding_unit')) . '</label><select id="analysis-density-unit" class="form-select" name="density_unit">' . $renderConversionUnitOptions($densityUnitOptions) . '</select></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-location">' . e(fn_t('compounding_location')) . '</label><input id="analysis-location" class="form-control" name="location_code"></div><div class="col-6 col-md-2"><label class="form-label" for="analysis-price">' . e(fn_t('compounding_purchase_price')) . '</label><input id="analysis-price" class="form-control" name="purchase_price" inputmode="decimal"></div><div class="col-12"><button id="analysis-pot-submit" class="btn btn-primary" type="submit">' . e(fn_t('compounding_register_save')) . '</button><button class="btn btn-outline-secondary ms-2" type="button" data-bs-dismiss="modal">' . e(fn_t('cancel')) . '</button></div></form></div></div></div></div>';
    $searchContextFields = $analysisReturnIsValid
        ? '<input type="hidden" name="return_protocol_id" value="' . $analysisReturnProtocolId . '"><input type="hidden" name="return_line_id" value="' . $analysisReturnLineId . '">'
        : '';
    if ($analysisMaterialId > 0) {
        $searchContextFields .= '<input type="hidden" name="raw_material_id" value="' . $analysisMaterialId . '"><input type="hidden" name="material_name" value="' . e($analysisMaterialName) . '">';
    }
    $content .= '<div class="card"><div class="card-header d-flex align-items-center gap-3 flex-wrap"><span class="fw-semibold">' . e(fn_t('compounding_register_title')) . '</span>'
        . '<form method="get" action="' . e($baseUrl) . '" class="d-flex align-items-center gap-2" role="search">' . $searchContextFields
        . '<label class="visually-hidden" for="analysis-register-search">' . e(fn_t('compounding_register_search')) . '</label><input id="analysis-register-search" class="form-control form-control-sm" type="search" name="analysis_search" value="' . e($analysisSearch) . '" placeholder="' . e(fn_t('compounding_register_search')) . '">'
        . '<button class="btn btn-sm btn-outline-primary" type="submit">' . e(fn_t('compounding_register_search_button')) . '</button></form></div><div class="table-responsive"><table class="table table-striped align-middle mb-0"><thead><tr><th>' . e(fn_t('compounding_register_id')) . '</th><th>' . e(fn_t('compounding_material')) . '</th><th>' . e(fn_t('compounding_lot')) . '</th><th>' . e(fn_t('compounding_expiry')) . '</th><th>' . e(fn_t('compounding_location')) . '</th><th>' . $tooltipLabel(fn_t('compounding_activity_conversion'), fn_t('compounding_activity_conversion_help')) . '</th><th>' . $tooltipLabel(fn_t('compounding_salt_conversion'), fn_t('compounding_salt_conversion_help')) . '</th><th></th></tr></thead><tbody>';
    if ($analysisPots === [] && ($analysisMaterialId > 0 || $analysisSearch !== '')) {
        $content .= '<tr><td colspan="8" class="text-secondary">' . e(fn_t($analysisSearch !== '' ? 'compounding_register_no_results' : 'compounding_register_empty_for_material')) . '</td></tr>';
    }
    foreach ($analysisPots as $pot) {
        $potStrength = is_numeric($pot['pot_strength'] ?? null) ? number_format((float) $pot['pot_strength'], 3, '.', '') : '';
        $potConversion = $formatQuantity($pot['pot_conversion_value'] ?? null);
        $potDensity = $formatQuantity($pot['density'] ?? null);
        $editFields = [
            'raw_material_id' => $pot['raw_material_id'],
            'purchase_order_line_id' => $pot['purchase_order_line_id'],
            'supplier_name' => $pot['supplier_name_snapshot'],
        ];
        foreach (['supplier_lot_number', 'expires_on', 'pot_strength', 'pot_strength_unit', 'pot_conversion_value',
            'pot_conversion_unit', 'density', 'density_unit', 'location_code', 'purchase_price'] as $field) {
            $editFields[$field] = $pot[$field];
        }
        $editPotData = json_encode(['serial_number' => (int) $pot['serial_number'],
            'material_name' => (string) $pot['preferred_name_nl'], 'display_strength' => $potStrength, 'fields' => $editFields],
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $content .= '<tr><td>#' . (int) $pot['serial_number'] . '</td><td>' . e((string) $pot['preferred_name_nl']) . '</td><td>' . e((string) $pot['supplier_lot_number']) . '</td><td>' . e((string) ($pot['expires_on'] ?? '—')) . '</td><td>' . e((string) ($pot['location_code'] ?: '—')) . '</td><td>' . e(trim(($potStrength !== '' ? $potStrength : '—') . ' ' . $conversionUnitLabel($pot['pot_strength_unit']))) . '</td><td>' . e(trim(($potConversion !== '' ? $potConversion : '—') . ' ' . $conversionUnitLabel($pot['pot_conversion_unit']) . ($potDensity !== '' ? ' · ' . $potDensity . ' ' . $conversionUnitLabel($pot['density_unit']) : ''))) . '</td><td class="text-end">'
            . ($pot['is_empty'] === 't' ? '<form method="post" class="d-inline">' . csrf_field() . '<input type="hidden" name="action" value="reactivate_pot"><input type="hidden" name="serial_number" value="' . (int) $pot['serial_number'] . '"><button class="btn btn-link p-0 text-body text-decoration-none" type="submit" title="' . e(fn_t('compounding_reactivate_pot')) . '" aria-label="' . e(fn_t('compounding_reactivate_pot')) . '">' . e(fn_t('compounding_inactive')) . '</button></form>' : '<div class="d-inline-flex align-items-center gap-1 flex-nowrap">'
                . '<button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#analysis-add-pot-modal" data-analysis-edit="' . e((string) $editPotData) . '" title="' . e(fn_t('compounding_pot_edit')) . '" aria-label="' . e(fn_t('compounding_pot_edit')) . '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="m10.5 2.5 3 3M2.5 13.5l3.5-.8L14 4.7a1 1 0 0 0 0-1.4l-1.3-1.3a1 1 0 0 0-1.4 0l-8 8-.8 3.5Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"/></svg></button>'
                . '<a class="btn btn-sm btn-outline-secondary text-nowrap" href="' . e($baseUrl . '?label=' . (int) $pot['serial_number']) . '" target="_blank" rel="noopener">' . e(fn_t('compounding_label_button')) . '</a>'
                . '<form method="post" class="d-inline">' . csrf_field() . '<input id="empty-pot-action-' . (int) $pot['serial_number'] . '" type="hidden" name="action" value="mark_pot_empty"><input id="empty-pot-serial-' . (int) $pot['serial_number'] . '" type="hidden" name="serial_number" value="' . (int) $pot['serial_number'] . '"><button class="btn btn-sm btn-outline-warning text-nowrap" type="submit">' . e(fn_t('compounding_mark_empty')) . '</button></form></div>') . '</td></tr>';
    }
    $content .= '</tbody></table></div></div>';
}

if ($tab === 'settings') {
    $content .= '<div class="card mb-4"><div class="card-header fw-semibold">' . e(fn_t('compounding_settings')) . '</div><div class="card-body"><form method="post" class="row g-3 align-items-end">' . csrf_field() . '<input id="settings-action" type="hidden" name="action" value="save_settings"><div class="col-auto"><label class="form-label" for="compounding-tolerance">' . e(fn_t('compounding_tolerance')) . '</label><div class="input-group"><input id="compounding-tolerance" class="form-control" name="tolerance_percent" inputmode="decimal" value="' . e($toleranceValue) . '" required><span class="input-group-text">%</span></div></div><div class="col-auto"><label class="form-label" for="chemical-results-per-page">' . e(fn_t('compounding_chemical_results_per_page')) . '</label><input id="chemical-results-per-page" class="form-control" type="number" name="chemical_results_per_page" min="5" max="100" step="1" value="' . $chemicalResultsPerPage . '" required></div><div class="col-auto"><button class="btn btn-primary" type="submit">' . e(fn_t('save')) . '</button></div></form></div></div>';
    if ($isCompanyAdmin) {
    $content .= '<div class="card mb-4"><div class="card-header fw-semibold">' . e(fn_t('compounding_synonyms_title')) . '</div><div class="card-body"><p class="small text-secondary">' . e(fn_t('compounding_synonyms_intro')) . '</p><form method="post" class="row g-3 align-items-end">' . csrf_field() . '<input id="synonym-action" type="hidden" name="action" value="save_synonym"><div class="col-md-6">' . $materialsWidget('synonym-material-search', fn_t('compounding_material'), 'raw_material_id') . '</div><div class="col-md-4"><label class="form-label" for="material-synonym">' . e(fn_t('compounding_synonym')) . '</label><input id="material-synonym" class="form-control" name="synonym" maxlength="120" required></div><div class="col-md-2"><button class="btn btn-primary" type="submit">' . e(fn_t('compounding_synonym_add')) . '</button></div></form>';
    if ($companySynonyms !== []) {
        $content .= '<div class="table-responsive mt-3"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>' . e(fn_t('compounding_material')) . '</th><th>' . e(fn_t('compounding_synonym')) . '</th><th></th></tr></thead><tbody>';
        foreach ($companySynonyms as $synonymRow) {
            $synonymId = (int) $synonymRow['id'];
            $content .= '<tr><td>' . e((string) $synonymRow['preferred_name_nl']) . '</td><td>' . e((string) $synonymRow['synonym']) . '</td><td class="text-end"><form method="post" class="d-inline">' . csrf_field() . '<input id="delete-synonym-action-' . $synonymId . '" type="hidden" name="action" value="delete_synonym"><input id="delete-synonym-id-' . $synonymId . '" type="hidden" name="synonym_id" value="' . $synonymId . '"><button class="btn btn-sm btn-outline-danger" type="submit">' . e(fn_t('delete')) . '</button></form></td></tr>';
        }
        $content .= '</tbody></table></div>';
    }
    $content .= '</div></div>';
    }
    $content .= '<div class="card"><div class="card-header fw-semibold">' . e(fn_t('compounding_packaging')) . '</div><div class="card-body"><form method="post" class="row g-3 align-items-end">' . csrf_field() . '<input id="packaging-action" type="hidden" name="action" value="save_packaging"><div class="col-md-7"><label class="form-label" for="packaging-description">' . e(fn_t('compounding_packaging_description')) . '</label><input id="packaging-description" class="form-control" name="description" maxlength="160" required></div><div class="col-md-3"><label class="form-label" for="packaging-price">' . e(fn_t('compounding_charge_price')) . '</label><input id="packaging-price" class="form-control" name="charge_price" inputmode="decimal" required></div><div class="col-md-2"><button class="btn btn-primary" type="submit">' . e(fn_t('compounding_packaging_add')) . '</button></div></form><hr><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(fn_t('compounding_packaging_description')) . '</th><th>' . e(fn_t('compounding_charge_price')) . '</th><th></th></tr></thead><tbody>';
    foreach ($packagingRows as $item) {
        $packagingId = (int) $item['id'];
        $content .= '<tr><td colspan="3"><div class="d-flex flex-wrap gap-2 align-items-center"><form method="post" class="d-flex flex-wrap gap-2 align-items-center flex-grow-1">' . csrf_field()
            . '<input id="packaging-save-action-' . $packagingId . '" type="hidden" name="action" value="save_packaging"><input id="packaging-edit-id-' . $packagingId . '" type="hidden" name="packaging_id" value="' . $packagingId . '">'
            . '<input id="packaging-edit-description-' . $packagingId . '" class="form-control form-control-sm" name="description" value="' . e((string) $item['description']) . '" maxlength="160" aria-label="' . e(fn_t('compounding_packaging_description')) . '" required>'
            . '<div class="input-group input-group-sm" style="max-width:12rem"><input id="packaging-edit-price-' . $packagingId . '" class="form-control" name="charge_price" value="' . e((string) $item['charge_price']) . '" inputmode="decimal" aria-label="' . e(fn_t('compounding_charge_price')) . '" required><span class="input-group-text">€</span></div>'
            . '<button class="btn btn-sm btn-outline-primary" type="submit">' . e(fn_t('save')) . '</button></form>'
            . ($item['is_active'] === 't' ? '<form method="post" class="m-0">' . csrf_field() . '<input id="deactivate-packaging-action-' . $packagingId . '" type="hidden" name="action" value="deactivate_packaging"><input id="deactivate-packaging-id-' . $packagingId . '" type="hidden" name="packaging_id" value="' . $packagingId . '"><button class="btn btn-sm btn-outline-danger" type="submit">' . e(fn_t('compounding_packaging_deactivate')) . '</button></form>' : '<span class="small text-secondary">' . e(fn_t('compounding_inactive')) . '</span>') . '</div></td></tr>';
    }
    $content .= '</tbody></table></div></div></div>';
}

$formatQuantity = static function (mixed $value): string {
    if (!is_numeric($value)) return '';
    return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
};
$prescribedCopyDisplay = (string) ($currentPreparation['prescribed_copy'] ?? '');
if ($currentPreparation !== null && $preparationLines !== []) {
    $prescribedLines = array_values(array_filter($preparationLines, static function (array $line): bool {
        return in_array(strtolower((string) ($line['is_prescribed'] ?? '')), ['t', 'true', '1'], true)
            && (string) ($line['line_type'] ?? '') !== 'instruction';
    }));
    usort($prescribedLines, static fn(array $left, array $right): int => (int) $left['source_line_order'] <=> (int) $right['source_line_order']);
    $copyParts = [];
    foreach ($prescribedLines as $line) {
        $name = trim((string) ($line['ingredient_text'] ?? ''));
        if ($name === '') continue;
        $aaa = strtoupper(str_replace('_', ' ', trim((string) ($line['instruction_key'] ?? ''))));
        $quantity = $formatQuantity($line['prescribed_quantity'] ?? null);
        $unit = trim((string) ($line['prescribed_unit'] ?? ''));
        $copyParts[] = trim($name . ($aaa !== '' ? ' ' . $aaa : '') . ($quantity !== '' ? ' ' . $quantity : '') . ($unit !== '' ? ' ' . $unit : ''));
    }
    if ($copyParts !== []) $prescribedCopyDisplay = implode('; ', $copyParts) . '.';
}

if ($requestedProtocolId > 0 && $currentPreparation !== null) {
    $isFinal = $currentPreparation['status'] === 'validated';
    $isFormulaRecord = in_array((string) $currentPreparation['preparation_type'], ['stock', 'semi_finished', 'house_specialty'], true);
    $isFormulaEditMode = $isFinal && $isFormulaRecord
        && (string) ($_GET['edit_formula'] ?? '') === '1';
    $currentCode = (string) ($currentPreparation['m_code'] ?: ($typeCode((string) $currentPreparation['preparation_type']) . $currentPreparation['serial_number']));
    $content .= '<div class="card mt-4" id="protocol"><div class="card-header d-flex justify-content-between gap-2 flex-wrap"><strong>' . e(fn_t('compounding_protocol_title')) . ' · ' . e($currentCode) . '</strong>'
        . ($isFinal ? '<a class="btn btn-sm btn-outline-secondary p-1" href="' . e($baseUrl . '?pdf=' . $requestedProtocolId) . '" target="_blank" rel="noopener" title="' . e(fn_t('compounding_pdf_open') . ' · ' . (string) $currentPreparation['p_code']) . '" aria-label="' . e(fn_t('compounding_pdf_open') . ' · ' . (string) $currentPreparation['p_code']) . '"><svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 1.5h6l4 4v9H3zM9 1.5v4h4M5 8h6M5 10h6M5 12h4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"/></svg></a>' : '') . '</div><div class="card-body">'
        . '<div class="row g-3 mb-3"><div class="col-md-4"><strong>' . e(fn_t('compounding_patient')) . ':</strong> ' . e((string) ($currentPreparation['patient_name_snapshot'] ?: '—')) . '</div><div class="col-md-4"><strong>' . e(fn_t('compounding_prescriber')) . ':</strong> ' . e((string) ($currentPreparation['prescriber_name_snapshot'] ?: '—')) . '</div><div class="col-md-4"><strong>' . e(fn_t('compounding_form')) . ':</strong> ' . e((string) ($currentPreparation['galenic_form'] ?: '—') . ($currentPreparation['galenic_quantity'] !== null && $currentPreparation['galenic_unit'] !== '' ? ' · ' . $formatQuantity($currentPreparation['galenic_quantity']) . ' ' . (string) $currentPreparation['galenic_unit'] : '')) . '</div></div>'
        . '<div class="alert alert-light border"><strong>' . e(fn_t('compounding_prescribed_copy')) . '</strong><pre class="mb-0 mt-2 text-wrap">' . e($prescribedCopyDisplay) . '</pre></div>';
    if ($isFormulaRecord && $formulaRevisionPdfs !== []) {
        $content .= '<div class="small mb-3"><strong>' . e(fn_t('compounding_formula_pdf_history')) . '</strong><ul class="mb-0 mt-1">';
        foreach ($formulaRevisionPdfs as $revisionPdf) {
            $content .= '<li><a href="' . e($baseUrl . '?pdf_revision=' . (int) $revisionPdf['id']) . '" target="_blank" rel="noopener">'
                . e((string) $revisionPdf['previous_p_code'] . ' · ' . (string) $revisionPdf['created_local']) . '</a></li>';
        }
        $content .= '</ul></div>';
    }
    if (!$isFinal || $isFormulaEditMode) {
        $content .= '<form method="post" class="table-responsive"><input id="protocol-id" type="hidden" name="preparation_id" value="' . $requestedProtocolId . '">' . csrf_field()
            . ($isFormulaEditMode ? '<input type="hidden" name="formula_edit_mode" value="1"><div class="alert alert-warning mx-2 mt-2">' . e(fn_t('compounding_formula_edit_help')) . '</div>' : '')
            . '<table class="table table-bordered align-middle"><thead><tr><th>' . e(fn_t('compounding_ingredient')) . '</th><th>AAA</th><th>' . e(fn_t('compounding_planned')) . '</th><th>' . e(fn_t('compounding_protocol_quantity')) . '</th><th>' . e(fn_t('compounding_pot_id')) . '</th><th>' . e(fn_t('compounding_actual')) . '</th></tr></thead><tbody>';
        $prescribedProtocolLines = array_values(array_filter($preparationLines, static fn(array $line): bool => (string) ($line['line_type'] ?? '') !== 'excipient'));
        $excipientProtocolLines = array_values(array_filter($preparationLines, static fn(array $line): bool => (string) ($line['line_type'] ?? '') === 'excipient'));
        $protocolRows = [];
        foreach ($prescribedProtocolLines as $index => $line) {
            $line['_display_order'] = $index + 1;
            $protocolRows[] = $line;
        }
        $protocolRows[] = ['_section' => 'excipients'];
        foreach ($excipientProtocolLines as $index => $line) {
            $line['_display_order'] = $index + 1;
            $protocolRows[] = $line;
        }
        foreach ($protocolRows as $line) {
            if (($line['_section'] ?? '') === 'excipients') {
                $content .= '<tr class="table-light"><td colspan="6" class="border-top border-secondary-subtle"><strong>' . e(fn_t('compounding_excipients_header')) . '</strong></td></tr>';
                if ($excipientProtocolLines === []) {
                    $content .= '<tr><td colspan="6"><span class="compounding-order-input d-inline-block text-center me-2">0.</span>' . e(fn_t('compounding_no_excipients')) . '</td></tr>';
                }
                continue;
            }
            $planned = is_numeric($line['protocol_quantity']) ? (float) $line['protocol_quantity'] : 0.0;
            $actual = is_numeric($line['actual_quantity']) ? (float) $line['actual_quantity'] : 0.0;
            $unitsMatch = in_array(strtolower((string) $line['units_match']), ['t','true','1'], true);
            $within = $planned > 0 && $actual > 0 && $unitsMatch && abs($actual-$planned)/$planned*100 <= (float) $toleranceValue;
            $colorClass = $actual > 0 ? ($within ? 'is-within-tolerance' : 'is-outside-tolerance') : '';
            $aaa = strtoupper(str_replace('_', ' ', trim((string) ($line['instruction_key'] ?? ''))));
            $deleteExcipientButton = (string) ($line['line_type'] ?? '') === 'excipient'
                ? '<button class="btn btn-sm btn-outline-danger p-1 ms-1" type="submit" name="action" value="delete_excipient" data-delete-excipient="' . (int) $line['id'] . '" title="' . e(fn_t('compounding_delete_excipient')) . '" aria-label="' . e(fn_t('compounding_delete_excipient')) . '" data-bs-toggle="tooltip" data-bs-placement="top"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 4.5h10M6 4.5V3h4v1.5m-5.5 0 .6 9h5.8l.6-9M6.5 7v4m3-4v4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"/></svg></button>'
                : '';
            $analysisUrl = 'company-compounding-analysis.php?raw_material_id=' . (int) ($line['raw_material_id'] ?? 0)
                . '&material_name=' . rawurlencode((string) $line['ingredient_text'])
                . '&return_protocol_id=' . $requestedProtocolId . '&return_line_id=' . (int) $line['id'];
            $analysisIcon = '<a class="btn btn-sm btn-outline-secondary ms-auto p-1" href="' . e($analysisUrl) . '" title="' . e(fn_t('compounding_open_material_analysis')) . '" aria-label="' . e(fn_t('compounding_open_material_analysis')) . '" data-bs-toggle="tooltip" data-bs-placement="top"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 2.5h7l3 3v8H3zM10 2.5v3h3M5 8h6M5 10h6M5 12h4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"/></svg></a>';
            $formulaNameControl = $isFormulaRecord && (string) ($line['line_type'] ?? '') !== 'instruction'
                ? $materialsWidget('formula-material-' . (int) $line['id'], fn_t('compounding_ingredient'), 'formula_raw_material_id[]', 'formula_line_name[]', false, (string) $line['ingredient_text'], (int) ($line['raw_material_id'] ?? 0))
                : '<strong class="pt-1 flex-grow-1">' . e((string) $line['ingredient_text']) . '</strong>';
            $content .= '<tr><td><input id="line-id-' . (int) $line['id'] . '" type="hidden" name="line_id[]" value="' . (int) $line['id'] . '"><div class="d-flex align-items-start gap-2"><input id="line-order-' . (int) $line['id'] . '" type="number" class="form-control form-control-sm compounding-order-input" name="protocol_sort_order[]" value="' . (int) $line['_display_order'] . '" aria-label="' . e(fn_t('compounding_order')) . '">' . $formulaNameControl . $analysisIcon . '</div></td>'
                . '<td>' . e($aaa !== '' ? $aaa : '—') . '</td>'
                . '<td>' . e(trim(($formatQuantity($line['prescribed_quantity'] ?? null) ?: '—') . ' ' . (string) $line['prescribed_unit'])) . '</td>'
                . '<td><div class="input-group input-group-sm compounding-quantity-group"><input type="number" step="0.001" id="protocol-quantity-' . (int) $line['id'] . '" class="form-control" name="protocol_quantity[]" value="' . e($formatQuantity($line['protocol_quantity'] ?? null)) . '" inputmode="decimal" data-protocol-quantity>' . $unitSelect('protocol-unit-' . (int) $line['id'], 'protocol_unit[]', (string) $line['protocol_unit']) . '</div></td>'
                . '<td><div class="input-group input-group-sm compounding-pot-group"><span class="input-group-text">#</span><input id="weigh-pot-' . (int) $line['id'] . '" class="form-control" name="weighings[' . (int) $line['id'] . '][0][pot]" value="' . ((($flashKey === 'pot_saved') && ((int) ($_GET['pot_line_id'] ?? 0) === (int) $line['id'])) ? e((string) (filter_var($_GET['pot_serial'] ?? null, FILTER_VALIDATE_INT) ?: '')) : '') . '" inputmode="numeric" data-pot-check data-line-id="' . (int) $line['id'] . '" data-preparation-id="' . $requestedProtocolId . '" placeholder="' . e(fn_t('compounding_pot_id')) . '"><button class="btn btn-outline-secondary px-2" type="button" data-add-weighing="' . (int) $line['id'] . '" title="' . e(fn_t('compounding_add_pot_weighing')) . '" aria-label="' . e(fn_t('compounding_add_pot_weighing')) . '" data-bs-toggle="tooltip" data-bs-placement="top"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 3.5h8l-.6 10H4.6L4 3.5ZM3 3.5h10M6 3.5V2h4v1.5M6.5 5.5v5m3-5v5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"/><path d="m2 14 12-12" stroke="currentColor" stroke-linecap="round" stroke-width="1.5"/></svg></button></div><div data-extra-pot-list></div>' . ($line['pot_serial'] !== '' ? '<div class="small text-secondary mt-1">' . e(fn_t('compounding_saved_pot_ids')) . ': ' . e((string) $line['pot_serial']) . '</div>' : '') . '</td>'
                . '<td><div class="d-flex gap-2 flex-wrap ' . e($colorClass) . '" data-weighing-list data-tolerance="' . e($toleranceValue) . '"><div class="input-group input-group-sm compounding-quantity-group compounding-actual-quantity-group"><input type="number" step="0.001" id="weigh-amount-' . (int) $line['id'] . '" class="form-control" name="weighings[' . (int) $line['id'] . '][0][amount]" value="" inputmode="decimal" data-weighing-amount placeholder="' . e(fn_t('compounding_actual')) . '">' . $unitSelect('weigh-unit-' . (int) $line['id'], 'weighings[' . (int) $line['id'] . '][0][unit]', (string) $line['protocol_unit']) . $deleteExcipientButton . '</div></div><div class="small mt-1" data-weighing-status>' . ($actual > 0 ? e(fn_t($within ? 'compounding_within_tolerance' : 'compounding_outside_tolerance')) . ' · ' . e($formatQuantity($line['actual_quantity']) . ' ' . (string) $line['actual_unit']) : '') . '</div></td></tr>';
        }
        $content .= '</tbody></table><div class="row g-2 align-items-end border rounded p-3 mx-0 mb-3"><div class="col-md-6">' . $materialsWidget('new-line-name', fn_t($isFormulaRecord ? 'compounding_add_formula_ingredient' : 'compounding_add_excipient'), 'new_line_raw_material_id', 'new_line_name', true) . '</div><div class="col-md-6"><label class="form-label" for="new-line-quantity">' . e(fn_t('compounding_protocol_quantity')) . '</label><div class="input-group input-group-sm compounding-excipient-quantity-group"><input id="new-line-quantity" class="form-control compounding-quantity-input" type="number" step="0.001" name="new_line_quantity" inputmode="decimal">' . $unitSelect('new-line-unit', 'new_line_unit') . '<button class="btn btn-outline-primary" name="action" value="' . ($isFormulaEditMode ? 'save_formula_changes' : 'save_protocol') . '" type="submit" title="' . e(fn_t($isFormulaRecord ? 'compounding_add_formula_ingredient' : 'compounding_add_excipient')) . '" aria-label="' . e(fn_t($isFormulaRecord ? 'compounding_add_formula_ingredient' : 'compounding_add_excipient')) . '">+</button></div></div></div><div class="d-flex gap-2 flex-wrap">'
            . ($isFormulaEditMode
                ? '<button class="btn btn-primary" name="action" value="save_formula_changes">' . e(fn_t('compounding_formula_save_changes')) . '</button><a class="btn btn-outline-secondary" href="' . e($baseUrl . '?protocol=' . $requestedProtocolId) . '">' . e(fn_t('cancel')) . '</a>'
                : '<button class="btn btn-outline-primary" name="action" value="save_protocol">' . e(fn_t('compounding_save_protocol')) . '</button><button class="btn btn-primary" name="action" value="finalize">' . e(fn_t('compounding_validate_finalize')) . '</button>')
            . '</div></form>';
    } else {
        $content .= '<div class="alert alert-success">' . e(fn_t('compounding_finalized_notice')) . '</div>'
            . ($isFormulaRecord ? '<a class="btn btn-outline-primary" href="' . e($baseUrl . '?protocol=' . $requestedProtocolId . '&edit_formula=1#protocol') . '">' . e(fn_t('compounding_formula_edit')) . '</a>' : '');
    }
    $content .= '</div></div>';
    $confirmationSerial = filter_var($_GET['pot_serial'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $confirmationLineId = filter_var($_GET['pot_line_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $confirmationLine = null;
    if ($flashKey === 'pot_saved' && (string) ($_GET['pot_confirmation'] ?? '') === '1' && $confirmationSerial > 0 && $confirmationLineId > 0) {
        foreach ($preparationLines as $candidateLine) {
            if ((int) $candidateLine['id'] === $confirmationLineId) { $confirmationLine = $candidateLine; break; }
        }
    }
    if ($confirmationLine !== null) {
        $cleanProtocolUrl = 'company-compounding.php?protocol=' . $requestedProtocolId;
        $content .= '<div class="modal fade show" id="analysis-pot-confirmation" tabindex="-1" role="dialog" aria-modal="true" style="display:block;background:rgba(0,0,0,.45)"><div class="modal-dialog modal-sm modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h6">' . e(fn_t('compounding_pot_registered_title')) . '</h2><a class="btn-close" href="' . e($cleanProtocolUrl) . '" aria-label="' . e(fn_t('close')) . '"></a></div><div class="modal-body"><div><strong>' . e(fn_t('compounding_material')) . ':</strong> ' . e((string) $confirmationLine['ingredient_text']) . '</div><div class="mt-2"><strong>' . e(fn_t('compounding_analysis_number')) . ':</strong> #' . $confirmationSerial . '</div></div><div class="modal-footer"><a class="btn btn-primary" href="' . e($cleanProtocolUrl) . '">' . e(fn_t('close')) . '</a></div></div></div></div>';
    }
}

if ($requestedViewId > 0 && $currentPreparation !== null) {
    $detailLines = '';
    foreach ($preparationLines as $line) {
        $aaa = strtoupper(str_replace('_', ' ', trim((string) ($line['instruction_key'] ?? ''))));
        $detailLines .= '<tr><td>' . e((string) $line['ingredient_text']) . '</td><td>' . e($aaa !== '' ? $aaa : '—') . '</td><td>' . e(trim(($formatQuantity($line['prescribed_quantity'] ?? null) ?: '—') . ' ' . (string) $line['prescribed_unit'])) . '</td><td>' . e(trim(($formatQuantity($line['protocol_quantity'] ?? null) ?: '—') . ' ' . (string) $line['protocol_unit'])) . '</td></tr>';
    }
    $viewCode = (string) ($currentPreparation['m_code'] ?: ($typeCode((string) $currentPreparation['preparation_type']) . $currentPreparation['serial_number']));
    $content .= '<div class="modal fade show" id="magistral-modal" tabindex="-1" role="dialog" aria-modal="true" style="display:block;background:rgba(0,0,0,.45)"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5">' . e($viewCode) . ' · ' . e(fn_t('compounding_read_only_details')) . '</h2><a class="btn-close" href="' . e($baseUrl) . '" aria-label="' . e(fn_t('close')) . '"></a></div><div class="modal-body"><div class="row g-2 mb-3"><div class="col-md-6"><strong>' . e(fn_t('compounding_patient')) . ':</strong> ' . e((string) ($currentPreparation['patient_name_snapshot'] ?: '—')) . '</div><div class="col-md-6"><strong>' . e(fn_t('compounding_prescriber')) . ':</strong> ' . e((string) ($currentPreparation['prescriber_name_snapshot'] ?: '—')) . '</div><div class="col-md-6"><strong>' . e(fn_t('compounding_status')) . ':</strong> ' . e(fn_t('compounding_status_' . $currentPreparation['status'])) . '</div><div class="col-md-6"><strong>' . e(fn_t('compounding_form')) . ':</strong> ' . e((string) ($currentPreparation['galenic_form'] ?: '—') . ($currentPreparation['galenic_quantity'] !== null && $currentPreparation['galenic_unit'] !== '' ? ' · ' . $formatQuantity($currentPreparation['galenic_quantity']) . ' ' . (string) $currentPreparation['galenic_unit'] : '')) . '</div></div><h3 class="h6">' . e(fn_t('compounding_prescribed_copy')) . '</h3><pre class="text-wrap">' . e($prescribedCopyDisplay) . '</pre><div class="table-responsive"><table class="table table-sm"><thead><tr><th>' . e(fn_t('compounding_ingredient')) . '</th><th>AAA</th><th>' . e(fn_t('compounding_planned')) . '</th><th>' . e(fn_t('compounding_protocol_quantity')) . '</th></tr></thead><tbody>' . $detailLines . '</tbody></table></div>'
        . (!empty($currentPreparation['protocol_pdf_path']) ? '<a class="btn btn-outline-primary" href="' . e($baseUrl . '?pdf=' . $requestedViewId) . '" target="_blank" rel="noopener">' . e(fn_t('compounding_pdf_open')) . '</a>' : '') . '</div></div></div></div>';
}

$content .= '</main><style>
#protocol .compounding-quantity-group{max-width:8rem}
#protocol .compounding-quantity-group>.form-control{min-width:0}
#protocol .compounding-unit-select{flex:0 0 3.75rem;width:3.75rem;min-width:3.75rem;padding-right:1.4rem}
#protocol .compounding-actual-quantity-group{max-width:10.5rem}
#protocol .compounding-excipient-quantity-group{max-width:100%}
#protocol .compounding-pot-group{max-width:9rem}
#protocol .compounding-extra-pot{max-width:9rem}
#protocol .compounding-quantity-input{max-width:8rem}
#protocol .compounding-order-input{width:2.5rem;min-width:2.5rem;flex:0 0 2.5rem}
#protocol [data-weighing-list].is-within-tolerance .form-control,#protocol [data-weighing-list].is-within-tolerance .form-select{background-color:#fff3cd!important}
#protocol [data-weighing-list].is-outside-tolerance .form-control,#protocol [data-weighing-list].is-outside-tolerance .form-select{background-color:#f8d7da!important}
</style><script>
(() => {
  document.addEventListener("DOMContentLoaded", () => {
    const modal = document.getElementById("analysis-add-pot-modal");
    if (!modal) return;
    const form = modal.querySelector("form"), title = document.getElementById("analysis-add-pot-title");
    const submit = document.getElementById("analysis-pot-submit"), addTitle = title.textContent, addSubmit = submit.textContent;
    const strength = form.elements.namedItem("pot_strength");
    form.addEventListener("submit", () => {
      if (strength.dataset.analysisOriginalValue !== undefined && strength.value === strength.dataset.analysisDisplayValue) {
        strength.value = strength.dataset.analysisOriginalValue;
      }
    });
    modal.addEventListener("show.bs.modal", event => {
      form.querySelectorAll("[data-analysis-current-order]").forEach(option => option.remove());
      form.reset();
      delete strength.dataset.analysisOriginalValue;
      delete strength.dataset.analysisDisplayValue;
      modal.querySelectorAll("[data-material-results]").forEach(box => { box.replaceChildren(); box.classList.add("d-none"); });
      const encoded = event.relatedTarget?.dataset.analysisEdit;
      const pot = encoded ? JSON.parse(encoded) : null;
      form.elements.namedItem("action").value = pot ? "update_pot" : "add_pot";
      form.elements.namedItem("serial_number").value = pot?.serial_number || "";
      form.querySelectorAll("[name=return_protocol_id], [name=return_line_id]").forEach(input => { input.disabled = Boolean(pot); });
      title.textContent = pot ? modal.dataset.editTitle + " · #" + pot.serial_number + " " + pot.material_name : addTitle;
      submit.textContent = pot ? modal.dataset.editOk : addSubmit;
      modal.querySelector("[data-analysis-registration-intro]").hidden = Boolean(pot);
      if (!pot) return;
      document.getElementById("analysis-material-search").value = pot.material_name;
      for (const [name, value] of Object.entries(pot.fields)) {
        const input = form.elements.namedItem(name);
        if (!input) continue;
        if (name === "purchase_order_line_id" && value && !Array.from(input.options).some(option => option.value === String(value))) {
          const option = new Option(modal.dataset.orderLineLabel + " #" + value, String(value));
          option.dataset.analysisCurrentOrder = "";
          input.add(option);
        }
        input.value = value ?? "";
      }
      strength.dataset.analysisOriginalValue = pot.fields.pot_strength ?? "";
      strength.dataset.analysisDisplayValue = pot.display_strength;
      strength.value = pot.display_strength;
    });
    modal.addEventListener("shown.bs.modal", () => document.getElementById("analysis-material-search")?.focus());
    if (modal.hasAttribute("data-analysis-auto-open") && window.bootstrap?.Modal) {
      window.bootstrap.Modal.getOrCreateInstance(modal).show();
    }
  });
  const searchUrl = ' . json_encode($baseUrl . '?api=materials&q=', JSON_UNESCAPED_SLASHES) . ';
  const entitySearchUrl = ' . json_encode($baseUrl . '?api=', JSON_UNESCAPED_SLASHES) . ';
  const startModal = ' . ($startModal ? 'true' : 'false') . ';
  if(startModal){try{const saved=JSON.parse(sessionStorage.getItem("grompil-compounding-prefill-v1")||"null");sessionStorage.removeItem("grompil-compounding-prefill-v1");if(saved){const patient=document.getElementById("patient-name"),code=document.getElementById("customer-code"),prescriber=document.getElementById("prescriber-name");if(patient&&saved.patient_name)patient.value=saved.patient_name;if(code&&saved.customer_code)code.value=saved.customer_code;if(prescriber&&saved.prescriber_name){prescriber.value=saved.prescriber_name;prescriber.dataset.prescriberCode=saved.prescriber_code||"";}}}catch{}}
  if(startModal){const patient=document.getElementById("patient-name"),prescriber=document.getElementById("prescriber-name");const patientLabel=document.querySelector("[data-prefill-patient]"),prescriberLabel=document.querySelector("[data-prefill-prescriber]");if(patientLabel)patientLabel.textContent=patient?.value||"—";if(prescriberLabel)prescriberLabel.textContent=prescriber?.value||"—";}
  const labels = ' . json_encode([
      'ingredient' => fn_t('compounding_ingredient'),
      'materialSearch' => fn_t('compounding_material_search'),
      'quantity' => fn_t('compounding_quantity'),
      'unit' => fn_t('compounding_unit'),
      'instruction' => 'AAA',
      'actual' => fn_t('compounding_actual'),
      'pot' => fn_t('compounding_pot_id'),
      'wrongPot' => fn_t('compounding_wrong_pot'),
      'previous' => fn_t('compounding_previous'),
      'next' => fn_t('compounding_next'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
  const chemicalResultsPerPage = ' . $chemicalResultsPerPage . ';
  const unitOptions = ' . json_encode($unitValues, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
  const galenicFormSelect=document.getElementById("galenic-form"), galenicUnitSelect=document.getElementById("galenic-unit");
  if(galenicFormSelect&&galenicUnitSelect){const selectPiecesUnit=()=>{if(galenicFormSelect.value==="01"){const option=Array.from(galenicUnitSelect.options).find(item=>item.dataset.unitKey==="compounding_unit_pieces");if(option)galenicUnitSelect.value=option.value;}};galenicFormSelect.addEventListener("change",selectPiecesUnit);selectPiecesUnit();}
  const escapeHtml = value => String(value).replace(/[&<>"]/g, character => ({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[character])).replaceAll(String.fromCharCode(39), "&#39;");
  const unitSelectMarkup = (id, name, selected = "") => `<select id="${id}" class="form-select compounding-unit-select" name="${name}" aria-label="${escapeHtml(labels.unit)}"><option value="">—</option>${unitOptions.map(unit => `<option value="${escapeHtml(unit)}"${unit === selected ? " selected" : ""}>${escapeHtml(unit)}</option>`).join("")}</select>`;
  document.querySelectorAll("#protocol [data-weighing-list]").forEach(list => {
    const row=list.closest("tr"), plannedInput=row?.querySelector("[data-protocol-quantity]"), plannedUnit=row?.querySelector("select[name=\"protocol_unit[]\"]");
    const updateWeighingColor=()=>{
      const amounts=Array.from(list.querySelectorAll("[data-weighing-amount]"));
      const entered=amounts.filter(input=>input.value!==""&&Number.isFinite(Number(input.value)));
      const total=entered.reduce((sum,input)=>sum+Number(input.value),0), units=Array.from(list.querySelectorAll("select[name*=\"[unit]\"]")).filter(select=>select.closest(".input-group")?.querySelector("[data-weighing-amount]")?.value!=="");
      list.classList.remove("is-within-tolerance","is-outside-tolerance");
      if(total<=0||!plannedInput||Number(plannedInput.value)<=0)return;
      const match=units.every(select=>select.value.toLowerCase()===plannedUnit?.value.toLowerCase());
      const within=match&&Math.abs(total-Number(plannedInput.value))/Number(plannedInput.value)*100<=Number(list.dataset.tolerance||0);
      list.classList.add(within?"is-within-tolerance":"is-outside-tolerance");
    };
    list.addEventListener("input",event=>{if(event.target.matches("[data-weighing-amount]"))updateWeighingColor()});
    list.addEventListener("change",event=>{if(event.target.matches("[data-weighing-amount],select"))updateWeighingColor()});
    row?.querySelector("[data-protocol-quantity]")?.addEventListener("input",updateWeighingColor);
    plannedUnit?.addEventListener("change",updateWeighingColor);
  });
  document.addEventListener("keydown", event => {
    if(!["ArrowDown","ArrowUp","Enter","Escape"].includes(event.key)) return;
    const material=event.target.closest("[data-material-search]"), entity=event.target.closest("[data-compounding-entity-search]");
    const input=material||entity; if(!input) return;
    const picker=input.closest(material?"[data-material-picker]":"[data-compounding-entity-picker]"), box=picker?.querySelector(material?"[data-material-results]":"[data-compounding-entity-results]");
    if(event.key==="Enter"&&(!box||box.classList.contains("d-none"))){event.preventDefault();return;}
    if(!box||box.classList.contains("d-none")) return;
    if(event.key==="Escape"){box.classList.add("d-none");box.dataset.activeIndex="-1";return;}
    const options=Array.from(box.querySelectorAll("button.list-group-item-action")); if(!options.length) return;
    if(event.key==="Enter"){
      const active=Number(box.dataset.activeIndex||"-1"), unique=options.length===1;
      const chosen=active>=0&&options[active]?options[active]:(unique?options[0]:null);
      if(chosen){
        event.preventDefault();chosen.click();
        if(material&&unique&&input.id==="new-line-name"&&picker.querySelector("[data-material-id]")?.value){
          picker.closest("form")?.querySelector("button[name=action][value=save_protocol]")?.click();
        }
      }
      return;
    }
    event.preventDefault();
    const current=Number(box.dataset.activeIndex||"-1");
    const next=event.key==="ArrowDown"?(current+1)%options.length:(current<=0?options.length-1:current-1);
    box.dataset.activeIndex=String(next);
    options.forEach((option,index)=>option.classList.toggle("active",index===next));
    options[next].scrollIntoView({block:"nearest"});
  });
  const preparationType = document.getElementById("preparation-type");
  const updatePreparationType = () => document.querySelectorAll("[data-individual-only]").forEach(element => { element.hidden = preparationType?.value !== "individual"; });
  preparationType?.addEventListener("change", updatePreparationType); updatePreparationType();
  const packagingSelect = document.getElementById("preparation-packaging");
  const variaPriceWrap = document.getElementById("preparation-varia-price-wrap");
  const variaPriceInput = document.getElementById("preparation-varia-price");
  const updateVariaPrice = () => {
    const isVaria = packagingSelect?.value === "varia";
    if (variaPriceWrap) variaPriceWrap.hidden = !isVaria;
    if (variaPriceInput) variaPriceInput.required = isVaria;
    if (!isVaria && variaPriceInput) variaPriceInput.value = "";
  };
  packagingSelect?.addEventListener("change", updateVariaPrice); updateVariaPrice();
  document.getElementById("posology-template")?.addEventListener("change", event => { const input=document.getElementById("posology"); if(input && event.target.value) input.value=event.target.value; });
  const entitySearchTimers = new WeakMap();
  const materialSearchTimers = new WeakMap();
  const materialSearchPages = new WeakMap();
  const loadMaterialPage = (input, requestedPage = 1) => {
    const picker=input.closest("[data-material-picker]"), box=picker?.querySelector("[data-material-results]"), hidden=picker?.querySelector("[data-material-id]");
    const term=input.value.replace(/\s+$/, ""), searchText=term.trim(), compactCode=searchText.replace(/[ .-]/g, ""), isCnk=/^05[0-9]{5}$/.test(compactCode);
    const locationFilter=input.closest("[data-material-picker]")?.querySelector("[data-material-location-filter]")||document.querySelector("[data-material-location-filter]");
    const locationOnly=Boolean(locationFilter?.checked);
    const isNumeric=/^[0-9 .-]+$/.test(searchText), page=Math.max(1,requestedPage);
    if(!box||!hidden||(!isCnk&&(searchText.length<3||isNumeric))) return;
    clearTimeout(materialSearchTimers.get(input));
    materialSearchPages.set(input,page);
    materialSearchTimers.set(input,window.setTimeout(async()=>{
      try {
        const response=await fetch(searchUrl+encodeURIComponent(term)+"&page="+page+"&location_only="+(locationOnly?"1":"0"),{credentials:"same-origin",headers:{"Accept":"application/json"},cache:"no-store"});
        if(!response.ok) throw new Error("search");
        const items=await response.json();
        if(input.value.replace(/\s+$/, "")!==term||materialSearchPages.get(input)!==page) return;
        box.replaceChildren();box.dataset.activeIndex="-1";
        const total=items.length?Number(items[0].total_count):0;
        for(const item of items){
          const option=document.createElement("button");option.type="button";option.className="list-group-item list-group-item-action";
          option.textContent=(item.cnk?item.cnk+(item.location_code?" · "+item.location_code:"")+" · ":"")+item.name;option.dataset.id=item.id;
          option.addEventListener("click",()=>{input.value=item.name;hidden.value=item.id||"";box.classList.add("d-none");const quantity=input.closest("[data-ingredient-row]")?.querySelector("[name=\"prescribed_quantity[]\"]")||(input.id==="new-line-name"?document.getElementById("new-line-quantity"):null);if(quantity)quantity.focus();});box.append(option);
        }
        if(total>chemicalResultsPerPage){
          const pager=document.createElement("div");pager.className="list-group-item d-flex justify-content-between align-items-center gap-2 small bg-light";
          const range=document.createElement("span");range.textContent=((page-1)*chemicalResultsPerPage+1)+"–"+Math.min(page*chemicalResultsPerPage,total)+" / "+total;
          const controls=document.createElement("span");controls.className="d-flex gap-1";
          const previous=document.createElement("button");previous.type="button";previous.className="btn btn-sm btn-outline-secondary";previous.textContent=labels.previous;previous.disabled=page<=1;previous.addEventListener("click",()=>{input.focus();loadMaterialPage(input,page-1);});
          const next=document.createElement("button");next.type="button";next.className="btn btn-sm btn-outline-secondary";next.textContent=labels.next;next.disabled=page*chemicalResultsPerPage>=total;next.addEventListener("click",()=>{input.focus();loadMaterialPage(input,page+1);});
          controls.append(previous,next);pager.append(range,controls);box.append(pager);
        }
        box.classList.toggle("d-none",items.length===0);
      } catch { box.classList.add("d-none"); }
    },isCnk?100:250));
  };
  document.addEventListener("input", async event => {
    const entityInput = event.target.closest("[data-compounding-entity-search]");
    if (entityInput) {
      const kind=entityInput.dataset.compoundingEntitySearch, picker=entityInput.closest("[data-compounding-entity-picker]"), box=picker?.querySelector("[data-compounding-entity-results]"), term=entityInput.value.trim();
      if (kind === "patients") { const code=document.getElementById("customer-code"); if(code) code.value=""; }
      if (kind === "caregivers") entityInput.dataset.prescriberCode="";
      clearTimeout(entitySearchTimers.get(entityInput));
      if (!box || term.length < 3) { if(box){box.replaceChildren();box.classList.add("d-none");} }
      else {
        entitySearchTimers.set(entityInput, window.setTimeout(async () => {
          try {
            const response=await fetch(entitySearchUrl+encodeURIComponent(kind)+"&q="+encodeURIComponent(term),{credentials:"same-origin",headers:{"Accept":"application/json"},cache:"no-store"});
            if(!response.ok) throw new Error("search"); const items=await response.json();
            if(entityInput.value.trim()!==term)return; box.replaceChildren();box.dataset.activeIndex="-1";
            for(const item of items){const option=document.createElement("button");option.type="button";option.className="list-group-item list-group-item-action";option.textContent=item.name+(item.title?" · "+item.title:"");option.addEventListener("click",()=>{entityInput.value=item.name;entityInput.dataset.prescriberCode=kind==="caregivers"?item.code:"";if(kind==="patients"){const code=document.getElementById("customer-code");if(code)code.value=item.code;}box.classList.add("d-none");});box.append(option);}
            box.classList.toggle("d-none",items.length===0);
          } catch { box.replaceChildren();box.classList.add("d-none"); }
        },500));
      }
      return;
    }
    const input = event.target.closest("[data-material-search]"); if (!input) return;
    const picker = input.closest("[data-material-picker]"), box = picker.querySelector("[data-material-results]"), hidden = picker.querySelector("[data-material-id]");
    box.replaceChildren(); box.classList.add("d-none"); box.dataset.activeIndex="-1";
    hidden.value = "";
    const term = input.value.replace(/\s+$/, ""), searchText = term.trim(), compactCode = searchText.replace(/[ .-]/g, ""), isCnk = /^05[0-9]{5}$/.test(compactCode);
    const isNumeric = /^[0-9 .-]+$/.test(searchText);
    clearTimeout(materialSearchTimers.get(input));
    if ((!isCnk && (searchText.length < 3 || isNumeric))) { box.classList.add("d-none"); box.replaceChildren(); return; }
    loadMaterialPage(input,1);
  });
  document.addEventListener("change", event => {
    if(!event.target.matches("[data-material-location-filter]")) return;
    document.querySelectorAll("[data-ingredient-row] [data-material-search]").forEach(input=>{
      if(input.value.trim().length>=3) loadMaterialPage(input,1);
    });
  });
  document.addEventListener("click", event => { if (!event.target.closest("[data-material-picker]")) document.querySelectorAll("[data-material-results]").forEach(box=>box.classList.add("d-none")); });
  document.addEventListener("click", event => { if (!event.target.closest("[data-compounding-entity-picker]")) document.querySelectorAll("[data-compounding-entity-results]").forEach(box=>box.classList.add("d-none")); });
  document.addEventListener("click", event => {
    const deleteExcipient=event.target.closest("[data-delete-excipient]");
    if(deleteExcipient){const target=document.getElementById("protocol-delete-line-id");if(target)target.value=deleteExcipient.dataset.deleteExcipient||"";}
  });
  document.addEventListener("click", event => {
    const button=event.target.closest("[data-add-weighing]"); if(!button) return;
    const row=button.closest("tr"), fields=row?.querySelectorAll("input[inputmode=numeric]"), pot=fields?.[fields.length-1];
    if(pot){pot.dataset.potCheck="";pot.dataset.lineId=button.dataset.addWeighing;pot.dataset.preparationId=document.getElementById("protocol-id")?.value||"";pot.focus();}
    const amounts=Array.from(row?.querySelectorAll("input[name]")||[]).filter(field=>field.name.endsWith("[amount]"));
    const amount=amounts[amounts.length-1]; if(amount){amount.type="number";amount.step="0.001";}
  });
  document.addEventListener("keydown", event => {
    if(event.key==="Enter" && event.target.matches("[data-pot-check]")){event.preventDefault();event.target.blur();}
  });
  document.addEventListener("focusout", async event => {
    const pot=event.target.closest("[data-pot-check]"), serial=pot?.value.trim();
    if(!pot || !serial || !/^[0-9]+$/.test(serial)) return;
    try {
      const params=new URLSearchParams({line_id:pot.dataset.lineId,preparation_id:pot.dataset.preparationId,serial});
      const response=await fetch(entitySearchUrl+"analysis-pot&"+params.toString(),{credentials:"same-origin",headers:{"Accept":"application/json"},cache:"no-store"});
      if(!response.ok) throw new Error("pot lookup");
      const result=await response.json();
      if(pot.value.trim()!==serial) return;
      pot.classList.remove("is-valid","is-invalid");
      if(!result.found || !result.matches){pot.value="";pot.classList.add("is-invalid");window.alert(labels.wrongPot);pot.focus();}
      else pot.classList.add("is-valid");
    } catch {}
  });
  document.querySelectorAll("[data-pot-check]").forEach(pot => {
    if(pot.value.trim()) pot.dispatchEvent(new FocusEvent("focusout",{bubbles:true}));
  });
  if(document.querySelector("[aria-modal=true]")) document.getElementById("patient-name")?.focus();
  const appendIngredientRow = () => {
    const host=document.querySelector("[data-ingredient-lines]"); if(!host) return;
    const i=host.children.length+1, row=document.createElement("div"); row.className="row g-2 align-items-center py-2 border-bottom"; row.dataset.ingredientRow="";
    row.innerHTML=`<div class="col-12 col-lg-7 position-relative" data-material-picker><label class="visually-hidden" for="material-search-${i}">${labels.ingredient}</label><input class="form-control" id="material-search-${i}" type="search" name="ingredient_text[]" maxlength="500" autocomplete="off" data-material-search placeholder="${labels.materialSearch}"><input id="material-search-${i}-id" type="hidden" name="raw_material_id[]" data-material-id><div class="list-group position-absolute top-100 start-0 end-0 shadow d-none" data-material-results style="z-index:5;max-height:min(60vh,24rem);overflow-y:auto"></div></div><div class="col-6 col-lg-1"><label class="visually-hidden" for="ingredient-instruction-${i}">${labels.instruction}</label><select class="form-select" id="ingredient-instruction-${i}" name="instruction_key[]" aria-label="${labels.instruction}"><option value="">—</option><option value="ad">ad</option><option value="ana">ana</option><option value="ana_ad">ana ad</option></select></div><div class="col-6 col-lg-2"><label class="visually-hidden" for="ingredient-quantity-${i}">${labels.quantity}</label><input class="form-control" id="ingredient-quantity-${i}" name="prescribed_quantity[]" inputmode="decimal" aria-label="${labels.quantity}"></div><div class="col-6 col-lg-2"><label class="visually-hidden" for="ingredient-unit-${i}">${labels.unit}</label>${unitSelectMarkup(`ingredient-unit-${i}`, "prescribed_unit[]")}</div>`;
    host.append(row);
  };
  const addNextIngredientIfReady = event => {
    const unit=event.target.matches("select") && event.target.name === "prescribed_unit[]" ? event.target : null;
    if(unit?.value && unit.closest("[data-ingredient-row]")?.nextElementSibling === null) appendIngredientRow();
  };
  const ingredientLines=document.querySelector("[data-ingredient-lines]");
  ingredientLines?.addEventListener("change", addNextIngredientIfReady);
  ingredientLines?.addEventListener("focusout", addNextIngredientIfReady);
  document.querySelectorAll("[data-add-weighing]").forEach(button => button.addEventListener("click", () => {
    const row=button.closest("tr"), line=button.dataset.addWeighing, list=row.querySelector("[data-weighing-list]"), i=list.children.length;
    const protocolUnit=Array.from(row.querySelectorAll("select")).find(field=>field.name==="protocol_unit[]")?.value||"";
    const wrap=document.createElement("div"); wrap.className="input-group input-group-sm compounding-quantity-group compounding-actual-quantity-group"; wrap.innerHTML=`<input type="number" step="0.001" id="weigh-amount-${line}-${i}" class="form-control" name="weighings[${line}][${i}][amount]" inputmode="decimal" data-weighing-amount placeholder="${labels.actual}">${unitSelectMarkup(`weigh-unit-${line}-${i}`, `weighings[${line}][${i}][unit]`, protocolUnit)}`;
    list.append(wrap); const pot=document.createElement("input"); pot.id=`weigh-pot-${line}-${i}`;pot.className="form-control form-control-sm mt-1 compounding-extra-pot";pot.name=`weighings[${line}][${i}][pot]`;pot.inputMode="numeric";pot.placeholder=labels.pot;row.querySelector("[data-extra-pot-list]")?.append(pot);
  }));
})();
</script>';
page_start($pageTitle, $user);
echo $content;
page_end();
