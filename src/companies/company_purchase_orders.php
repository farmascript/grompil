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
$formatOrderTotal = static function (array $order): string {
    $totalAvailable = strtolower(trim((string) ($order['total_available'] ?? '')));
    $isComplete = in_array($totalAvailable, ['t', 'true', '1'], true);
    if (!is_numeric($order['total_price'] ?? null)) return $isComplete ? '—' : '* —';
    $currency = trim((string) ($order['currency'] ?? 'EUR'));
    $total = grompil_format_price($order['total_price'], $currency);
    return $isComplete ? $total : '* ' . $total;
};

if ((string) ($_GET['order_details'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $orderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
    if (!is_int($orderId) || $orderId < 1) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid_order']);
        exit;
    }
    $orderResult = db_query_params(
        'company_purchase_orders.details_header',
        'SELECT orders.id, orders.order_number, orders.created_at, orders.sent_at,
                orders.currency_code, wholesaler.name AS wholesaler_name
         FROM ct_purchase_orders orders
         JOIN bt_companies wholesaler ON wholesaler.id=orders.wholesaler_company_id
         WHERE orders.company_id=$1 AND orders.id=$2',
        [$companyId, $orderId]
    );
    $order = pg_fetch_assoc($orderResult);
    if (!$order) {
        http_response_code(404);
        echo json_encode(['error' => 'order_not_found']);
        exit;
    }
    $lineResult = db_query_params(
        'company_purchase_orders.details_lines',
        'SELECT product_cnk, product_description, package_display, quantity_ordered,
                unit_purchase_price, vat_category, vat_rate
         FROM dt_purchase_order_lines
         WHERE company_id=$1 AND purchase_order_id=$2
         ORDER BY id',
        [$companyId, $orderId]
    );
    $lines = [];
    $vatTotals = [];
    $totalPrice = 0.0;
    $totalAvailable = true;
    $pricedLineCount = 0;
    $hasLines = false;
    while ($lineResult && $line = pg_fetch_assoc($lineResult)) {
        $lineData = [
            'cnk' => (string) $line['product_cnk'],
            'description' => (string) $line['product_description'],
            'package' => (string) $line['package_display'],
            'quantity' => (string) $line['quantity_ordered'],
            'unit_price' => $line['unit_purchase_price'] === null ? '' : (string) $line['unit_purchase_price'],
            'vat_category' => (string) $line['vat_category'],
            'vat_rate' => $line['vat_rate'] === null ? '' : (string) $line['vat_rate'],
        ];
        $lines[] = $lineData;
        $hasLines = true;
        $vatCode = trim($lineData['vat_category']) !== '' ? trim($lineData['vat_category']) : '—';
        if (!isset($vatTotals[$vatCode])) {
            $vatTotals[$vatCode] = ['amount' => 0.0, 'available' => true];
        }
        if ($lineData['unit_price'] === '' || !is_numeric($lineData['unit_price'])) {
            $vatTotals[$vatCode]['available'] = false;
            $totalAvailable = false;
            continue;
        }
        $lineTotal = (float) $lineData['unit_price'] * (int) $lineData['quantity'];
        $vatTotals[$vatCode]['amount'] += $lineTotal;
        $totalPrice += $lineTotal;
        $pricedLineCount++;
    }
    uksort($vatTotals, static function (string|int $left, string|int $right): int {
        $left = (string) $left;
        $right = (string) $right;
        if (is_numeric($left) && is_numeric($right)) {
            return (float) $left <=> (float) $right;
        }
        return strnatcasecmp($left, $right);
    });
    $vatSummary = [];
    foreach ($vatTotals as $vatCode => $vatTotal) {
        $vatSummary[] = [
            'code' => (string) $vatCode,
            'amount' => $vatTotal['available'] ? number_format((float) $vatTotal['amount'], 4, '.', '') : null,
        ];
    }
    echo json_encode([
        'order_number' => (string) $order['order_number'],
        'wholesaler' => (string) $order['wholesaler_name'],
        'ordered_at' => $formatBrusselsDateTime((string) $order['created_at']),
        'sent_at' => $formatBrusselsDateTime((string) ($order['sent_at'] ?? '')),
        'ordered_label' => fn_t('company_purchase_orders_ordered_label'),
        'sent_label' => fn_t('company_purchase_orders_sent_label'),
        'wholesaler_label' => fn_t('company_products_order_wholesaler_label'),
        'total_label' => fn_t('company_purchase_orders_total'),
        'partial_total_help' => fn_t('company_purchase_orders_partial_total_help'),
        'vat_totals' => $vatSummary,
        'total_price' => $hasLines && $pricedLineCount > 0 ? number_format($totalPrice, 4, '.', '') : null,
        'total_incomplete' => !$totalAvailable,
        'currency' => (string) $order['currency_code'],
        'lines' => $lines,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$result = db_query_params(
    'company_purchase_orders.list',
    'SELECT orders.id, orders.order_number, orders.supplier_reference, orders.order_status,
            orders.order_method, orders.currency_code, orders.created_at, orders.sent_at,
            orders.completed_at, wholesaler.name AS wholesaler_name, wholesaler.slug AS wholesaler_code,
            totals.total_price::TEXT AS total_price, totals.total_available::TEXT AS total_available
     FROM ct_purchase_orders orders
     JOIN bt_companies wholesaler ON wholesaler.id = orders.wholesaler_company_id
     LEFT JOIN LATERAL (
         SELECT SUM(quantity_ordered * unit_purchase_price) AS total_price,
                (COUNT(*) > 0 AND COUNT(*) FILTER (WHERE unit_purchase_price IS NULL) = 0) AS total_available
         FROM dt_purchase_order_lines
         WHERE company_id=orders.company_id AND purchase_order_id=orders.id
     ) totals ON TRUE
     WHERE orders.company_id = $1
     ORDER BY orders.sent_at DESC NULLS LAST,
              COALESCE(orders.ordered_at, orders.created_at) DESC, orders.id DESC',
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
            'total_price' => (string) ($row['total_price'] ?? ''),
            'total_available' => (string) ($row['total_available'] ?? 'f'),
            'created_at' => (string) $row['created_at'],
            'sent_at' => (string) ($row['sent_at'] ?? ''),
            'completed_at' => (string) ($row['completed_at'] ?? ''),
            'wholesaler' => (string) $row['wholesaler_name'],
            'wholesaler_code' => (string) $row['wholesaler_code'],
        ];
    }
}

$cards = '';
foreach ($orders as $id => $order) {
    $orderedAtDisplay = $formatBrusselsDateTime($order['created_at']);
    $sentAtDisplay = $formatBrusselsDateTime($order['sent_at']);
    $totalAvailable = in_array(strtolower(trim($order['total_available'])), ['t', 'true', '1'], true);
    $totalHelp = $totalAvailable ? '' : ' title="' . e(fn_t('company_purchase_orders_partial_total_help')) . '"';
    $cards .= '<section class="card shadow-sm mb-2"><div class="card-header"><div class="row g-2 align-items-center">'
        . '<div class="col-lg-4 d-flex flex-wrap align-items-center gap-2"><span class="text-secondary small">' . e($orderedAtDisplay) . '</span>'
        . '<strong class="small text-nowrap"' . $totalHelp . '>' . e(fn_t('company_purchase_orders_total')) . ': ' . e($formatOrderTotal($order)) . '</strong></div>'
        . '<div class="col-lg-2 fw-semibold">' . e($order['wholesaler']) . '</div>'
        . '<div class="col-lg-2 text-secondary small">' . e($sentAtDisplay !== '' ? $sentAtDisplay : fn_t('company_purchase_orders_not_sent')) . '</div>'
        . '<div class="col-lg-2 text-lg-end">' . e($order['order_number']) . '</div>'
        . '<div class="col-lg-1 text-lg-center"><span class="badge text-bg-light">' . e(fn_t('company_purchase_order_status_' . $order['status'])) . '</span></div>'
        . '<div class="col-lg-1 text-lg-end"><button class="btn btn-sm btn-outline-primary p-1 d-inline-flex align-items-center" type="button" data-purchase-order-details data-order-id="' . (int) $id . '" title="' . e(fn_t('company_purchase_orders_details')) . '" aria-label="' . e(fn_t('company_purchase_orders_details')) . '"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.5 8s2.35-4 6.5-4 6.5 4 6.5 4-2.35 4-6.5 4-6.5-4-6.5-4Z" stroke="currentColor" stroke-width="1.3"/><circle cx="8" cy="8" r="1.8" stroke="currentColor" stroke-width="1.3"/></svg></button></div>'
        . '</div></div></section>';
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
    . e(fn_t('dispensing_history_back_to_dispensing')) . '</a></div>' . $createdAlert . $cards . '</main>'
    . '<div class="modal fade" id="purchaseOrderDetailsModal" tabindex="-1" aria-labelledby="purchaseOrderDetailsTitle" aria-hidden="true" data-purchase-order-modal data-endpoint="' . e(fn_appBaseHref() . 'company-purchase-orders.php') . '" data-loading="' . e(fn_t('company_purchase_orders_loading')) . '" data-error="' . e(fn_t('company_purchase_orders_load_error')) . '" data-empty="' . e(fn_t('company_purchase_orders_no_lines')) . '" data-no-match="' . e(fn_t('company_purchase_orders_no_match')) . '">'
    . '<div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">'
    . '<div class="modal-header align-items-start"><div class="flex-grow-1 pe-3"><h2 class="modal-title fs-5" id="purchaseOrderDetailsTitle" data-purchase-order-title>' . e(fn_t('company_purchase_orders_details')) . '</h2><div class="d-flex justify-content-between align-items-start flex-wrap gap-3"><div class="small text-secondary" data-purchase-order-meta></div><div class="small text-end ms-auto d-flex flex-wrap justify-content-end gap-3"><span data-purchase-order-vat-totals></span><strong data-purchase-order-total></strong></div></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div>'
    . '<div class="modal-body"><label class="form-label" for="purchase-order-line-search">' . e(fn_t('company_purchase_orders_search')) . '</label><input class="form-control mb-3" id="purchase-order-line-search" type="search" autocomplete="off" data-purchase-order-search placeholder="' . e(fn_t('company_purchase_orders_search_placeholder')) . '"><div class="small text-secondary mb-2" role="status" aria-live="polite" data-purchase-order-feedback></div><div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>CNK</th><th>' . e(fn_t('company_products_description')) . '</th><th class="text-end">' . e(fn_t('company_products_quantity')) . '</th><th class="text-end">' . e(fn_t('company_purchase_orders_unit_price')) . '</th><th>' . e(fn_t('company_purchase_orders_vat')) . '</th></tr></thead><tbody data-purchase-order-lines></tbody></table></div></div>'
    . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . e(fn_t('close')) . '</button></div></div></div></div>'
    . '<script src="' . e(fn_appBaseHref() . 'assets/company-purchase-orders.js?v=' . rawurlencode(fn_appVersion())) . '" defer></script>';
page_end();
