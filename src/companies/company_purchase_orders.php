<?php
/**
 * @date_cre: Fri 2026-12-04 11:00:33
 * @date_mut: Fri 2026-12-04 11:00:33
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Reads company purchase order headers and their line snapshots.
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
$user = require_login();
$company = require_company_context($user);
if (!grompil_can_access_module('company-purchase-orders.php', $user, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
$companyId = (int) $company['id'];
$result = db_query_params(
    'company_purchase_orders.list',
    'SELECT orders.id, orders.order_number, orders.supplier_reference, orders.order_status,
            orders.order_method, orders.currency_code, orders.created_at, orders.sent_at,
            orders.completed_at, wholesaler.name AS wholesaler_name, wholesaler.slug AS wholesaler_code,
            lines.id AS line_id, lines.product_cnk, lines.product_description,
            lines.package_display, lines.quantity_ordered, lines.unit_purchase_price,
            lines.vat_category, lines.vat_rate
     FROM ct_purchase_orders orders
     JOIN bt_companies wholesaler ON wholesaler.id = orders.wholesaler_company_id
     LEFT JOIN dt_purchase_order_lines lines
       ON lines.company_id = orders.company_id AND lines.purchase_order_id = orders.id
     WHERE orders.company_id = $1
     ORDER BY orders.sent_at DESC NULLS LAST,
              COALESCE(orders.ordered_at, orders.created_at) DESC, orders.id DESC, lines.id',
    [$companyId]
);
$orders = [];
while ($result && $row = pg_fetch_assoc($result)) {
    $id = (int) $row['id'];
    if (!isset($orders[$id])) {
        $orders[$id] = [
            'order_number' => (string) $row['order_number'],
            'supplier_reference' => (string) $row['supplier_reference'],
            'status' => (string) $row['order_status'],
            'method' => (string) $row['order_method'],
            'currency' => (string) $row['currency_code'],
            'created_at' => (string) $row['created_at'],
            'sent_at' => (string) ($row['sent_at'] ?? ''),
            'completed_at' => (string) ($row['completed_at'] ?? ''),
            'wholesaler' => (string) $row['wholesaler_name'],
            'wholesaler_code' => (string) $row['wholesaler_code'],
            'lines' => [],
        ];
    }
    if ($row['line_id'] !== null) {
        $orders[$id]['lines'][] = [
            'cnk' => (string) $row['product_cnk'],
            'description' => (string) $row['product_description'],
            'package' => (string) $row['package_display'],
            'quantity' => (string) $row['quantity_ordered'],
            'price' => $row['unit_purchase_price'] === null ? '' : (string) $row['unit_purchase_price'],
            'vat_category' => (string) $row['vat_category'],
            'vat_rate' => $row['vat_rate'] === null ? '' : (string) $row['vat_rate'],
        ];
    }
}

$cards = '';
$formatBrusselsDateTime = static function (string $value): string {
    if (trim($value) === '') {
        return '';
    }
    try {
        return (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone('Europe/Brussels'))
            ->format('d/m/Y H:i');
    } catch (Throwable) {
        return '';
    }
};
foreach ($orders as $order) {
    $lineRows = '';
    foreach ($order['lines'] as $line) {
        $lineRows .= '<tr><td><code>' . e($line['cnk']) . '</code></td><td>'
            . e($line['description']) . ($line['package'] !== '' ? ' · ' . e($line['package']) : '')
            . '</td><td class="text-end">' . e($line['quantity']) . '</td><td class="text-end">'
            . e($line['price'] !== '' ? $line['price'] . ' ' . $order['currency'] : '—') . '</td><td>'
            . e(trim($line['vat_category'] . ($line['vat_rate'] !== '' ? ' ' . $line['vat_rate'] . '%' : '')) ?: '—')
            . '</td></tr>';
    }
    if ($lineRows === '') {
        $lineRows = '<tr><td colspan="5" class="text-secondary">' . e(fn_t('company_purchase_orders_no_lines')) . '</td></tr>';
    }
    $detailsId = 'purchase-order-details-' . (int) $id;
    $orderedAtDisplay = $formatBrusselsDateTime($order['created_at']);
    $sentAtDisplay = $formatBrusselsDateTime($order['sent_at']);
    $sentAtLabel = $sentAtDisplay !== ''
        ? e(fn_t('company_purchase_orders_sent_at')) . ': ' . e($sentAtDisplay)
        : e(fn_t('company_purchase_orders_not_sent'));
    $cards .= '<section class="card shadow-sm mb-2"><div class="card-header d-flex flex-wrap gap-2 align-items-center">'
        . '<span class="text-secondary small">' . e($orderedAtDisplay) . '</span>'
        . '<span class="fw-semibold">' . e($order['wholesaler']) . '</span>'
        . '<span class="text-secondary small">' . $sentAtLabel . '</span>'
        . '<div class="ms-auto d-flex flex-wrap gap-2 align-items-center"><strong>'
        . e(fn_t('company_purchase_orders_number')) . ' ' . e($order['order_number']) . '</strong>'
        . '<span class="badge text-bg-light">' . e(fn_t('company_purchase_order_status_' . $order['status'])) . '</span>'
        . '<button class="btn btn-sm btn-outline-primary p-1 d-inline-flex align-items-center" type="button" data-bs-toggle="collapse" data-bs-target="#' . e($detailsId) . '" aria-expanded="false" aria-controls="' . e($detailsId) . '" title="' . e(fn_t('company_purchase_orders_details')) . '" aria-label="' . e(fn_t('company_purchase_orders_details')) . '"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.5 8s2.35-4 6.5-4 6.5 4 6.5 4-2.35 4-6.5 4-6.5-4-6.5-4Z" stroke="currentColor" stroke-width="1.3"/><circle cx="8" cy="8" r="1.8" stroke="currentColor" stroke-width="1.3"/></svg></button></div></div>'
        . '<div class="collapse" id="' . e($detailsId) . '"><div class="card-body p-0"><div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr>'
        . '<th>CNK</th><th>' . e(fn_t('company_products_description')) . '</th><th class="text-end">' . e(fn_t('company_products_quantity')) . '</th>'
            . '<th class="text-end">' . e(fn_t('company_purchase_orders_unit_price')) . '</th><th>' . e(fn_t('company_purchase_orders_vat')) . '</th>'
            . '</tr></thead><tbody>' . $lineRows . '</tbody></table></div></div></div></section>';
}
if ($cards === '') {
    $cards = '<section class="card shadow-sm"><div class="card-body text-center text-secondary py-5">'
        . e(fn_t('company_purchase_orders_empty')) . '</div></section>';
}
$createdId = filter_var($_GET['created'] ?? 0, FILTER_VALIDATE_INT);
$createdAlert = is_int($createdId) && $createdId > 0
    ? '<div class="alert alert-success" role="status">' . e(fn_t('company_purchase_orders_draft_saved')) . '</div>'
    : '';

page_start(fn_t('company_purchase_orders_title'), $user);
echo '<main class="container-fluid py-4"><div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4">'
    . '<div><h1 class="h2">' . e(fn_t('company_purchase_orders_title')) . '</h1><p class="text-secondary mb-0">'
    . e(fn_t('company_purchase_orders_intro')) . '</p></div><a class="btn btn-outline-secondary" href="dispense.php">'
    . e(fn_t('dispensing_history_back_to_dispensing')) . '</a></div>' . $createdAlert . $cards . '</main>';
page_end();
