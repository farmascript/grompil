<?php
/**
 * @date_cre: Fri 2026-11-20 12:50:11
 * @date_mut: Wed 2026-12-02
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages dispensing receipt.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:dispensing_receipt
 */
declare(strict_types=1);

require_once __DIR__ . '/price_format.php';

/**
 * Creates a small, dependency-free PDF from the fixed dispensing receipt layout.
 *
 * @param array $receipt The receipt.
 * @param string $language Language code.
 *
 * @return string The resulting text.
 */
function grompil_dispensing_receipt_pdf(array $receipt, string $language): string
{
    $layoutPath = GROMPIL_ROOT . '/tmpl/receipts/dispensing/default.json';
    $layout = is_file($layoutPath) ? json_decode((string) file_get_contents($layoutPath), true) : null;
    if (!is_array($layout)) {
        throw new RuntimeException('Dispensing receipt layout is unavailable.');
    }
    $pageWidth = (float) ($layout['page_width'] ?? 595);
    $pageHeight = (float) ($layout['page_height'] ?? 842);
    $margin = (float) ($layout['margin'] ?? 42);
    $lineHeight = (float) ($layout['line_height'] ?? 15);
    $maxChars = (int) ($layout['wrap_characters'] ?? 82);
    $descriptionWrapCharacters = max(20, (int) ($layout['item_description_wrap_characters'] ?? 40));
    $text = [
        'receipt' => fn_tForLanguage('dispensing_receipt_pdf_title', $language),
        'prescription_number' => fn_tForLanguage('dispensing_receipt_prescription_number', $language),
        'subtotal' => fn_tForLanguage('dispensing_receipt_group_subtotal', $language),
        'pp' => fn_tForLanguage('dispensing_receipt_pp', $language),
        'rg' => fn_tForLanguage('dispensing_receipt_rg', $language),
        'amount_due' => fn_tForLanguage('dispensing_receipt_amount_due', $language),
        'vat' => fn_tForLanguage('dispensing_receipt_vat_number', $language),
        'apb' => fn_tForLanguage('dispensing_receipt_apb_number', $language),
        'email' => fn_tForLanguage('dispensing_receipt_email', $language),
    ];
    $items = [];
    $add = static function (string $value, int $size = 10, bool $bold = false) use (&$items, $maxChars): void {
        $value = trim($value);
        if ($value === '') return;
        $parts = preg_split('/\R/u', $value) ?: [$value];
        foreach ($parts as $part) {
            if (mb_strlen($part, 'UTF-8') <= $maxChars) {
                $items[] = [$part, $size, $bold];
                continue;
            }
            $words = preg_split('/\s+/u', $part) ?: [$part];
            $line = '';
            foreach ($words as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && mb_strlen($candidate, 'UTF-8') > $maxChars) {
                    $items[] = [$line, $size, $bold];
                    $line = $word;
                } else $line = $candidate;
            }
            if ($line !== '') $items[] = [$line, $size, $bold];
        }
    };
    $wrapDescription = static function (string $value) use ($descriptionWrapCharacters): array {
        $words = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            while (mb_strlen($word, 'UTF-8') > $descriptionWrapCharacters) {
                $part = mb_substr($word, 0, $descriptionWrapCharacters, 'UTF-8');
                $word = mb_substr($word, $descriptionWrapCharacters, null, 'UTF-8');
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = $part;
            }
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && mb_strlen($candidate, 'UTF-8') > $descriptionWrapCharacters) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') $lines[] = $line;
        return $lines === [] ? [''] : $lines;
    };
    $add((string) ($receipt['company_name'] ?? ''), (int) ($layout['company_font_size'] ?? 17), true);
    foreach (['legal_name', 'address'] as $field) $add((string) ($receipt[$field] ?? ''), 9);
    if (($receipt['vat_number'] ?? '') !== '') $add($text['vat'] . ': ' . $receipt['vat_number'], 9);
    $contactLines = [];
    if (($receipt['email'] ?? '') !== '') $contactLines[] = $text['email'] . ': ' . $receipt['email'];
    if (($receipt['apb_number'] ?? '') !== '') $contactLines[] = $text['apb'] . ': ' . $receipt['apb_number'];
    if ($contactLines !== []) $add(implode(' · ', $contactLines), 9);
    $receiptDate = (string) ($receipt['date'] ?? '');
    $userCode = trim((string) ($receipt['user_code'] ?? ''));
    if ($receiptDate !== '' && $userCode !== '') {
        $items[] = [
            'segments' => [
                ['text' => $receiptDate, 'size' => 10],
                ['text' => ' · ' . $userCode, 'size' => 7],
            ],
            'size' => 10,
        ];
    } else {
        $add($receiptDate, 10);
    }
    $items[] = ['', 7, false];
    $add($text['receipt'], 13, true);
    if (($receipt['prescription_number'] ?? null) !== null) {
        $add($text['prescription_number'] . ': #' . (string) $receipt['prescription_number'], 10, true);
    }
    $items[] = ['', 7, false];
    foreach (($receipt['groups'] ?? []) as $group) {
        $groupName = ($group['type'] ?? '') === 'anonymous' ? 'NN' : (string) ($group['name'] ?? '');
        $add($groupName, 11, true);
        $prescriptionGroups = $group['prescriptions'] ?? [[
            'session_number' => 1,
            'prescription_number' => $receipt['prescription_number'] ?? null,
            'lines' => $group['lines'] ?? [],
        ]];
        foreach ($prescriptionGroups as $prescriptionGroup) {
            $prescriptionNumber = $prescriptionGroup['prescription_number'] ?? null;
            if ($prescriptionNumber !== null) {
                $add('#' . (string) $prescriptionNumber, 9, true);
            }
            $items[] = [
                'segments' => [
                    ['text' => 'ST', 'x' => $margin],
                    ['text' => 'CNK', 'x' => $margin + 12],
                    ['text' => '#', 'align' => 'right', 'right' => $margin + 70],
                    ['text' => $text['pp'], 'align' => 'right', 'right' => $margin + 121],
                    ['text' => $text['rg'], 'align' => 'right', 'right' => $margin + 165],
                    ['text' => $text['amount_due'], 'align' => 'right', 'right' => $margin + 210],
                ],
                'size' => 6.5,
            ];
            foreach (($prescriptionGroup['lines'] ?? []) as $line) {
            $quantity = (int) ($line['quantity'] ?? 0);
            $productName = strtoupper($language) === 'FR'
                ? ((string) ($line['name_fr'] ?? '') ?: (string) ($line['name_nl'] ?? ''))
                : ((string) ($line['name_nl'] ?? '') ?: (string) ($line['name_fr'] ?? ''));
            $package = strtoupper($language) === 'FR'
                ? ((string) ($line['package_fr'] ?? '') ?: (string) ($line['package_nl'] ?? ''))
                : ((string) ($line['package_nl'] ?? '') ?: (string) ($line['package_fr'] ?? ''));
            $productName = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $productName) ?? $productName);
            $package = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $package) ?? $package);
            $productDescription = trim($productName . ' ' . $package);
            $publicPriceValue = trim((string) ($line['public_price'] ?? ''));
            $publicPrice = grompil_format_price($publicPriceValue);
            $quote = is_array($line['tariff_quote'] ?? null) ? $line['tariff_quote'] : [];
            $quoteCalculated = ($quote['status'] ?? '') === 'calculated'
                && is_numeric($quote['amount_cents'] ?? null)
                && is_numeric($quote['amount_due_cents'] ?? null)
                && $quantity > 0;
            $rg = $quoteCalculated ? grompil_format_price((int) $quote['amount_cents'] / 100) : '—';
            $lineDue = $quoteCalculated
                ? grompil_format_price((int) $quote['amount_due_cents'] * $quantity / 100)
                : '—';
            $descriptionLines = $wrapDescription($productDescription);
            foreach ($descriptionLines as $descriptionIndex => $descriptionLine) {
                $segments = [];
                if ($descriptionIndex === 0) {
                    $segments = [
                        ['text' => (string) ($line['statusShortCode'] ?? ''), 'x' => $margin],
                        ['text' => (string) ($line['cnk'] ?? ''), 'x' => $margin + 12],
                        ['text' => (string) $quantity, 'align' => 'right', 'right' => $margin + 70],
                        ['text' => $publicPrice, 'align' => 'right', 'right' => $margin + 121],
                        ['text' => $rg, 'align' => 'right', 'right' => $margin + 165],
                        ['text' => $lineDue, 'align' => 'right', 'right' => $margin + 210],
                    ];
                }
                $segments[] = ['text' => $descriptionLine, 'bold' => true, 'x' => $margin + 220];
                $items[] = ['segments' => $segments, 'size' => 8];
            }
            }
        }
        $groupCount = array_sum(array_map(static fn(array $line): int => (int) ($line['quantity'] ?? 0), $group['lines'] ?? []));
        $groupPublicTotalCents = 0;
        $groupContributionTotalCents = 0;
        $groupDueTotalCents = 0;
        $groupPublicTotalKnown = true;
        $groupTariffTotalsKnown = true;
        foreach (($group['lines'] ?? []) as $line) {
            $price = trim((string) ($line['public_price'] ?? ''));
            $quantity = (int) ($line['quantity'] ?? 0);
            if ($price === '' || !is_numeric($price) || $quantity < 1) {
                $groupPublicTotalKnown = false;
            } else {
                $groupPublicTotalCents += (int) round((float) $price * 100) * $quantity;
            }
            $quote = is_array($line['tariff_quote'] ?? null) ? $line['tariff_quote'] : [];
            if (($quote['status'] ?? '') !== 'calculated'
                || !is_numeric($quote['amount_cents'] ?? null)
                || !is_numeric($quote['amount_due_cents'] ?? null)
                || $quantity < 1) {
                $groupTariffTotalsKnown = false;
                continue;
            }
            $groupContributionTotalCents += (int) $quote['amount_cents'] * $quantity;
            $groupDueTotalCents += (int) $quote['amount_due_cents'] * $quantity;
        }
        $groupPublicTotal = $groupPublicTotalKnown ? grompil_format_price($groupPublicTotalCents / 100) : '—';
        $groupContributionTotal = $groupTariffTotalsKnown
            ? grompil_format_price($groupContributionTotalCents / 100) : '—';
        $groupDueTotal = $groupTariffTotalsKnown ? grompil_format_price($groupDueTotalCents / 100) : '—';
        $items[] = [
            'segments' => [
                ['text' => str_replace('{count}', (string) $groupCount, $text['subtotal']), 'bold' => true, 'x' => $margin],
                ['text' => $text['pp'] . ' ' . $groupPublicTotal, 'bold' => true, 'align' => 'right', 'right' => $margin + 121],
                ['text' => $text['rg'] . ' ' . $groupContributionTotal, 'bold' => true, 'align' => 'right', 'right' => $margin + 210],
            ],
            'size' => 9,
        ];
        $items[] = [
            'segments' => [
                ['text' => $text['amount_due'] . ': ' . $groupDueTotal, 'bold' => true,
                    'align' => 'right', 'right' => $margin + 210],
            ],
            'size' => 9,
        ];
        $items[] = ['', 5, false];
    }
    $items[] = ['----------------------------------------------------------------', 9, false];
    $items[] = ['', 12, false];
    $add((string) ($receipt['thank_you'] ?? ''), 10, false);

    $pages = [];
    $pageCommands = [];
    $y = $pageHeight - $margin;
    foreach ($items as $item) {
        if (isset($item['segments'])) {
            $segments = $item['segments'];
            $lineText = implode('', array_map(static fn(array $segment): string => (string) $segment['text'], $segments));
            $lineLength = max(1, mb_strlen($lineText, 'UTF-8'));
            $size = min((float) $item['size'], max(5.5, (($pageWidth - (2 * $margin)) / ($lineLength * 0.52))));
            $segmentSizes = array_map(static fn(array $segment): float => (float) ($segment['size'] ?? $size), $segments);
            $maxSegmentSize = max($segmentSizes ?: [$size]);
            if ($y < $margin) {
                $pages[] = implode("\n", $pageCommands);
                $pageCommands = [];
                $y = $pageHeight - $margin;
            }
            $x = $margin;
            foreach ($segments as $segment) {
                if (isset($segment['x'])) $x = (float) $segment['x'];
                $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', (string) $segment['text']);
                if ($encoded === false) $encoded = preg_replace('/[^\x20-\x7E]/', '?', (string) $segment['text']) ?? '';
                $encoded = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $encoded);
                $font = !empty($segment['bold']) ? 'F2' : 'F1';
                $segmentSize = min((float) ($segment['size'] ?? $size), $size);
                if (($segment['align'] ?? '') === 'right' && isset($segment['right'])) {
                    $x = (float) $segment['right'] - strlen($encoded) * $segmentSize * 0.52;
                }
                $pageCommands[] = sprintf('BT /%s %.2f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET', $font, $segmentSize, $x, $y, $encoded);
                $x += strlen($encoded) * $segmentSize * 0.52;
            }
            $y -= max($lineHeight, $maxSegmentSize + 4);
            continue;
        }
        [$value, $size, $bold] = $item;
        if ($y < $margin) {
            $pages[] = implode("\n", $pageCommands);
            $pageCommands = [];
            $y = $pageHeight - $margin;
        }
        if ($value === '') { $y -= $lineHeight; continue; }
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', (string) $value);
        if ($encoded === false) $encoded = preg_replace('/[^\x20-\x7E]/', '?', (string) $value) ?? '';
        $encoded = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $encoded);
        $font = $bold ? 'F2' : 'F1';
        $pageCommands[] = sprintf('BT /%s %d Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET', $font, $size, $margin, $y, $encoded);
        $y -= max($lineHeight, $size + 4);
    }
    $pages[] = implode("\n", $pageCommands);

    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => ''];
    $pageObjectIds = [];
    $nextId = 3;
    $fontRegularId = 3 + (2 * count($pages));
    $fontBoldId = $fontRegularId + 1;
    foreach ($pages as $commands) {
        $contentId = $nextId++;
        $pageId = $nextId++;
        $objects[$contentId] = '<< /Length ' . strlen($commands) . " >>\nstream\n" . $commands . "\nendstream";
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $pageWidth . ' ' . $pageHeight
            . '] /Resources << /Font << /F1 ' . $fontRegularId . ' 0 R /F2 ' . $fontBoldId . ' 0 R >> >> /Contents '
            . $contentId . ' 0 R >>';
        $pageObjectIds[] = $pageId;
    }
    $nextId++;
    $nextId++;
    $objects[$fontRegularId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[$fontBoldId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageObjectIds))
        . '] /Count ' . count($pageObjectIds) . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= count($objects); $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
    $pdf .= 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}
