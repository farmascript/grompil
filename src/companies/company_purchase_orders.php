<?php
/**
 * @date_cre: Fri 2026-12-04 11:00:33
 * @date_mut: Sun 2026-12-06 15:10:00
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Reads open orders and provides filtered receipt and payable history.
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
$user = require_login();
$company = require_company_context($user);
if (!grompil_can_access_module(
    defined('GROMPIL_PURCHASE_ORDER_HISTORY') && GROMPIL_PURCHASE_ORDER_HISTORY
        ? 'company-purchase-order-history.php'
        : 'company-purchase-orders.php',
    $user,
    $company
)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
$companyId = (int) $company['id'];
$canAccessCompounding = grompil_can_access_module('company-compounding.php', $user, $company);
$historyMode = defined('GROMPIL_PURCHASE_ORDER_HISTORY') && GROMPIL_PURCHASE_ORDER_HISTORY;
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'receive_order') {
    verify_csrf();
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $postedQuantities = $_POST['received_quantities'] ?? null;
    if (!is_int($orderId) || $orderId < 1 || !is_array($postedQuantities)) {
        redirect('company-purchase-orders.php?receive=failed');
    }
    $transactionStarted = false;
    try {
        if (!db_query_params('company_purchase_orders.receive_begin', 'BEGIN')) {
            throw new RuntimeException('Could not start receipt transaction.');
        }
        $transactionStarted = true;
        $orderResult = db_query_params(
            'company_purchase_orders.receive_lock_order',
            'SELECT id, order_number, order_status FROM ct_purchase_orders
             WHERE company_id=$1 AND id=$2 FOR UPDATE',
            [$companyId, $orderId]
        );
        $order = $orderResult ? pg_fetch_assoc($orderResult) : false;
        if (!$order || !in_array((string) $order['order_status'], ['sent', 'partially_received'], true)) {
            throw new InvalidArgumentException('Order is not open for receiving.');
        }
        $lineResult = db_query_params(
            'company_purchase_orders.receive_lock_lines',
            'SELECT id, company_product_id, quantity_ordered, quantity_received
             FROM dt_purchase_order_lines
             WHERE company_id=$1 AND purchase_order_id=$2
             ORDER BY id FOR UPDATE',
            [$companyId, $orderId]
        );
        $hasLines = false;
        $allReceived = true;
        $receivedAny = false;
        while ($lineResult && $line = pg_fetch_assoc($lineResult)) {
            $hasLines = true;
            $lineId = (int) $line['id'];
            $ordered = (int) $line['quantity_ordered'];
            $previousReceived = (int) $line['quantity_received'];
            $rawReceived = $postedQuantities[(string) $lineId] ?? (string) $previousReceived;
            $rawReceived = is_scalar($rawReceived) ? (string) $rawReceived : '';
            $normalizedReceived = preg_match('/^\d+$/D', $rawReceived) === 1
                ? (ltrim($rawReceived, '0') ?: '0')
                : '';
            $received = $normalizedReceived !== '' ? filter_var($normalizedReceived, FILTER_VALIDATE_INT) : false;
            if (!is_int($received) || $received < $previousReceived) {
                throw new InvalidArgumentException('Received quantity is invalid or lower than a previously recorded receipt.');
            }
            $delta = $received - $previousReceived;
            if ($delta > 0) {
                $movement = db_query_params(
                    'company_purchase_orders.receive_stock_movement',
                    'INSERT INTO st_company_product_stock_movements
                        (company_id, company_product_id, purchase_order_line_id, movement_type,
                         quantity_delta, note, created_by_user_code)
                     VALUES ($1, $2, $3, \'receipt\', $4, $5, $6)',
                    [$companyId, (int) $line['company_product_id'], $lineId, $delta,
                        'Ontvangst ' . (string) $order['order_number'], (string) $user['user_code']]
                );
                if (!$movement) {
                    throw new RuntimeException('Could not record receipt stock movement.');
                }
                $receivedAny = true;
                $lineUpdate = db_query_params(
                    'company_purchase_orders.receive_line',
                    'UPDATE dt_purchase_order_lines
                     SET quantity_received=$3, updated_at=now()
                     WHERE company_id=$1 AND id=$2',
                    [$companyId, $lineId, $received]
                );
                if (!$lineUpdate || pg_affected_rows($lineUpdate) !== 1) {
                    throw new RuntimeException('Could not update received order quantity.');
                }
            }
            $receivedAny = $receivedAny || $previousReceived > 0;
            if ($received < $ordered) {
                $allReceived = false;
            }
        }
        if (!$hasLines) {
            throw new InvalidArgumentException('Order has no lines.');
        }
        $newStatus = $allReceived ? 'completed' : ($receivedAny ? 'partially_received' : 'sent');
        $statusUpdate = db_query_params(
            'company_purchase_orders.receive_update_order',
            'UPDATE ct_purchase_orders
             SET order_status=$3::VARCHAR,
                 completed_at=CASE WHEN $3::VARCHAR=\'completed\' THEN COALESCE(completed_at, now()) ELSE NULL END,
                 updated_by_user_code=$4, updated_at=now()
             WHERE company_id=$1 AND id=$2',
            [$companyId, $orderId, $newStatus, (string) $user['user_code']]
        );
        if (!$statusUpdate || pg_affected_rows($statusUpdate) !== 1
            || !db_query_params('company_purchase_orders.receive_commit', 'COMMIT')) {
            throw new RuntimeException('Could not finalize received order.');
        }
        $transactionStarted = false;
        redirect('company-purchase-orders.php?receive=saved');
    } catch (Throwable $error) {
        if ($transactionStarted) {
            db_query_params('company_purchase_orders.receive_rollback', 'ROLLBACK');
        }
        error_log('Company purchase order receipt failed: ' . $error->getMessage());
        redirect('company-purchase-orders.php?receive=failed');
    }
}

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
                orders.order_status,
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
        'SELECT id, product_cnk, product_description, package_display, quantity_ordered,
                quantity_received,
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
            'id' => (string) $line['id'],
            'cnk' => (string) $line['product_cnk'],
            'description' => (string) $line['product_description'],
            'package' => (string) $line['package_display'],
            'quantity' => (string) $line['quantity_ordered'],
            'quantity_received' => (string) $line['quantity_received'],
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
        'status' => (string) $order['order_status'],
        'can_receive' => in_array((string) $order['order_status'], ['sent', 'partially_received'], true),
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

$result = false;
$payables = [];
$payableRows = '';
$payablesHtml = '';
$historyFiltersHtml = '';
$historyLink = '<a class="btn btn-outline-primary" href="company-purchase-order-history.php">' . e(fn_t('company_purchase_orders_history')) . '</a>';
$backToOrdersLink = '<a class="btn btn-outline-secondary" href="company-purchase-orders.php">' . e(fn_t('company_purchase_orders_open_orders')) . '</a>';
if ($historyMode) {
    $brusselsToday = new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels'));
    if ((int) $brusselsToday->format('j') <= 15) {
        $defaultDateFrom = $brusselsToday->modify('first day of this month')->format('Y-m-d');
        $defaultDateTo = $brusselsToday->setDate(
            (int) $brusselsToday->format('Y'),
            (int) $brusselsToday->format('n'),
            15
        )->format('Y-m-d');
    } else {
        $defaultDateFrom = $brusselsToday->setDate(
            (int) $brusselsToday->format('Y'),
            (int) $brusselsToday->format('n'),
            16
        )->format('Y-m-d');
        $defaultDateTo = $brusselsToday->modify('last day of this month')->format('Y-m-d');
    }
    $rawDateFrom = array_key_exists('date_from', $_GET) ? $_GET['date_from'] : $defaultDateFrom;
    $rawDateTo = array_key_exists('date_to', $_GET) ? $_GET['date_to'] : $defaultDateTo;
    $normalizeDate = static function (mixed $value): string {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) return '';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/Brussels'));
        return $date && $date->format('Y-m-d') === $value ? $value : '';
    };
    $dateFrom = $normalizeDate($rawDateFrom);
    $dateTo = $normalizeDate($rawDateTo);
    $filterWholesaler = filter_var($_GET['wholesaler_id'] ?? '', FILTER_VALIDATE_INT);
    $filterWholesaler = is_int($filterWholesaler) && $filterWholesaler > 0 ? $filterWholesaler : null;

    $wholesalerResult = db_query_params(
        'company_purchase_orders.history_wholesalers',
        'SELECT DISTINCT wholesaler.id, wholesaler.name
         FROM ct_purchase_orders orders
         JOIN bt_companies wholesaler ON wholesaler.id=orders.wholesaler_company_id
         WHERE orders.company_id=$1 AND orders.order_status=\'completed\'
         ORDER BY wholesaler.name, wholesaler.id',
        [$companyId]
    );
    $wholesalerOptions = '<option value="">' . e(fn_t('company_purchase_orders_all_wholesalers')) . '</option>';
    while ($wholesalerResult && $wholesaler = pg_fetch_assoc($wholesalerResult)) {
        $selected = $filterWholesaler === (int) $wholesaler['id'] ? ' selected' : '';
        $wholesalerOptions .= '<option value="' . (int) $wholesaler['id'] . '"' . $selected . '>' . e((string) $wholesaler['name']) . '</option>';
    }
    $historyFiltersHtml = '<form method="get" class="card card-body shadow-sm mb-3"><div class="row g-2 align-items-end">'
        . '<div class="col-12 col-md-3"><label class="form-label" for="purchase-order-history-wholesaler">' . e(fn_t('company_purchase_orders_wholesaler_filter')) . '</label><select class="form-select" id="purchase-order-history-wholesaler" name="wholesaler_id">' . $wholesalerOptions . '</select></div>'
        . '<div class="col-6 col-md-2"><label class="form-label" for="purchase-order-history-from">' . e(fn_t('company_purchase_orders_filter_from')) . '</label><input class="form-control" id="purchase-order-history-from" name="date_from" type="date" value="' . e($dateFrom) . '"></div>'
        . '<div class="col-6 col-md-2"><label class="form-label" for="purchase-order-history-to">' . e(fn_t('company_purchase_orders_filter_to')) . '</label><input class="form-control" id="purchase-order-history-to" name="date_to" type="date" value="' . e($dateTo) . '"></div>'
        . '<div class="col-auto"><button type="submit" class="btn btn-primary">' . e(fn_t('company_purchase_orders_filter_apply')) . '</button></div></div></form>';

    $result = db_query_params(
        'company_purchase_orders.completed_history_list',
        'SELECT orders.id, orders.order_number, orders.supplier_reference, orders.order_status,
                orders.order_method, orders.currency_code, orders.created_at, orders.sent_at,
                orders.completed_at, wholesaler.name AS wholesaler_name, wholesaler.slug AS wholesaler_code,
                totals.total_price::TEXT AS total_price, totals.total_available::TEXT AS total_available
         FROM ct_purchase_orders orders
         JOIN bt_companies wholesaler ON wholesaler.id=orders.wholesaler_company_id
         LEFT JOIN LATERAL (
             SELECT SUM(quantity_ordered * unit_purchase_price) AS total_price,
                    (COUNT(*) > 0 AND COUNT(*) FILTER (WHERE unit_purchase_price IS NULL) = 0) AS total_available
             FROM dt_purchase_order_lines
             WHERE company_id=orders.company_id AND purchase_order_id=orders.id
         ) totals ON TRUE
         WHERE orders.company_id=$1 AND orders.order_status=\'completed\'
           AND ($2::BIGINT IS NULL OR orders.wholesaler_company_id=$2)
           AND ($3::DATE IS NULL OR orders.completed_at >= ($3::DATE::TIMESTAMP AT TIME ZONE \'Europe/Brussels\'))
           AND ($4::DATE IS NULL OR orders.completed_at < (($4::DATE + 1)::TIMESTAMP AT TIME ZONE \'Europe/Brussels\'))
         ORDER BY orders.completed_at DESC NULLS LAST, orders.id DESC',
        [$companyId, $filterWholesaler, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null]
    );

    $payableResult = db_query_params(
        'company_purchase_orders.payables_history_by_wholesaler',
        'SELECT wholesaler.id AS wholesaler_id, wholesaler.name AS wholesaler_name,
                COALESCE(NULLIF(btrim(lines.vat_category), \'\'), \'—\') AS vat_group,
                COALESCE(SUM(movement.quantity_delta * lines.unit_purchase_price)
                    FILTER (WHERE lines.unit_purchase_price IS NOT NULL), 0)::TEXT AS payable_total,
                COUNT(DISTINCT lines.id) FILTER (WHERE lines.unit_purchase_price IS NOT NULL) AS priced_line_count,
                BOOL_OR(lines.unit_purchase_price IS NULL) AS has_missing_price
         FROM st_company_product_stock_movements movement
         JOIN dt_purchase_order_lines lines
           ON lines.company_id=movement.company_id AND lines.id=movement.purchase_order_line_id
         JOIN ct_purchase_orders orders
           ON orders.company_id=lines.company_id AND orders.id=lines.purchase_order_id
         JOIN bt_companies wholesaler ON wholesaler.id=orders.wholesaler_company_id
         WHERE movement.company_id=$1 AND movement.movement_type=\'receipt\'
           AND ($2::BIGINT IS NULL OR wholesaler.id=$2)
           AND ($3::DATE IS NULL OR movement.created_at >= ($3::DATE::TIMESTAMP AT TIME ZONE \'Europe/Brussels\'))
           AND ($4::DATE IS NULL OR movement.created_at < (($4::DATE + 1)::TIMESTAMP AT TIME ZONE \'Europe/Brussels\'))
         GROUP BY wholesaler.id, wholesaler.name, COALESCE(NULLIF(btrim(lines.vat_category), \'\'), \'—\')
         ORDER BY lower(wholesaler.name), vat_group',
        [$companyId, $filterWholesaler, $dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null]
    );
} else {
    $dateFrom = $dateTo = '';
    $filterWholesaler = null;
    $wholesalerOptions = '';
    $payableResult = false;
    $result = db_query_params(
        'company_purchase_orders.list',
        'SELECT orders.id, orders.order_number, orders.supplier_reference, orders.order_status,
                orders.order_method, orders.currency_code, orders.created_at, orders.sent_at,
                orders.completed_at, wholesaler.name AS wholesaler_name, wholesaler.slug AS wholesaler_code
         FROM ct_purchase_orders orders
         JOIN bt_companies wholesaler ON wholesaler.id = orders.wholesaler_company_id
         WHERE orders.company_id = $1
           AND orders.order_status IN (\'sent\', \'partially_received\')
         ORDER BY orders.sent_at DESC NULLS LAST,
                  COALESCE(orders.ordered_at, orders.created_at) DESC, orders.id DESC',
        [$companyId]
    );
}
$payables = [];
while ($payableResult && $payable = pg_fetch_assoc($payableResult)) {
    $supplierId = (string) $payable['wholesaler_id'];
    if (!isset($payables[$supplierId])) {
        $payables[$supplierId] = [
            'name' => (string) $payable['wholesaler_name'],
            'vat_groups' => [],
            'total' => 0.0,
            'priced_line_count' => 0,
            'total_incomplete' => false,
        ];
    }
    $vatGroup = (string) $payable['vat_group'];
    $amount = (float) $payable['payable_total'];
    $incomplete = in_array(strtolower((string) $payable['has_missing_price']), ['t', 'true', '1'], true);
    $payables[$supplierId]['vat_groups'][] = [
        'code' => $vatGroup,
        'amount' => $amount,
        'priced_line_count' => (int) $payable['priced_line_count'],
        'incomplete' => $incomplete,
    ];
    $payables[$supplierId]['total'] += $amount;
    $payables[$supplierId]['priced_line_count'] += (int) $payable['priced_line_count'];
    $payables[$supplierId]['total_incomplete'] = $payables[$supplierId]['total_incomplete'] || $incomplete;
}
$payableRows = '';
foreach ($payables as $payable) {
    $vatGroupParts = [];
    foreach ($payable['vat_groups'] as $vatGroup) {
        $vatAmount = $vatGroup['incomplete'] && $vatGroup['priced_line_count'] === 0
            ? '—'
            : grompil_format_price($vatGroup['amount']);
        $vatGroupParts[] = e(fn_t('company_purchase_orders_vat')) . ' ' . e($vatGroup['code']) . ': '
            . ($vatGroup['incomplete'] ? '* ' : '')
            . e($vatAmount);
    }
    $payableTotal = $payable['total_incomplete'] && $payable['priced_line_count'] === 0
        ? '—'
        : grompil_format_price($payable['total']);
    $payableRows .= '<div class="border-bottom py-2"><div class="d-flex justify-content-between gap-3"><strong>' . e($payable['name'])
        . '</strong><strong>' . e(fn_t('company_purchase_orders_total')) . ': ' . ($payable['total_incomplete'] ? '* ' : '') . e($payableTotal) . '</strong></div>'
        . '<div class="small text-secondary">' . implode(' · ', $vatGroupParts) . '</div></div>';
}
$payablesHtml = $payableRows !== ''
    ? '<section class="card shadow-sm mb-3"><div class="card-header fw-semibold">' . e(fn_t('company_purchase_orders_payables_title')) . '</div><div class="card-body py-1">'
        . $payableRows . '</div></section>'
    : '';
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
    $displayDate = $historyMode ? $formatBrusselsDateTime($order['completed_at']) : $orderedAtDisplay;
    $cards .= '<section class="card shadow-sm mb-2"><div class="card-header"><div class="row g-2 align-items-center">'
        . '<div class="col-lg-4 d-flex flex-wrap align-items-center gap-2"><span class="text-secondary small">' . e($displayDate) . '</span>'
        . ($historyMode ? '<strong class="small text-nowrap"' . $totalHelp . '>' . e(fn_t('company_purchase_orders_total')) . ': ' . e($formatOrderTotal($order)) . '</strong>' : '') . '</div>'
        . '<div class="col-lg-2 fw-semibold">' . e($order['wholesaler']) . '</div>'
        . '<div class="col-lg-2 text-secondary small">' . e($sentAtDisplay !== '' ? $sentAtDisplay : fn_t('company_purchase_orders_not_sent')) . '</div>'
        . '<div class="col-lg-2 text-lg-end">' . e($order['order_number']) . '</div>'
        . '<div class="col-lg-1 text-lg-center"><span class="badge text-bg-light">' . e(fn_t('company_purchase_order_status_' . $order['status'])) . '</span></div>'
        . '<div class="col-lg-1 text-lg-end"><button class="btn btn-sm btn-outline-primary p-1 d-inline-flex align-items-center" type="button" data-purchase-order-details data-order-id="' . (int) $id . '" title="' . e(fn_t('company_purchase_orders_details')) . '" aria-label="' . e(fn_t('company_purchase_orders_details')) . '"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.5 8s2.35-4 6.5-4 6.5 4 6.5 4-2.35 4-6.5 4-6.5-4-6.5-4Z" stroke="currentColor" stroke-width="1.3"/><circle cx="8" cy="8" r="1.8" stroke="currentColor" stroke-width="1.3"/></svg></button></div>'
        . '</div></div></section>';
}
if ($cards === '') {
    $cards = '<section class="card shadow-sm"><div class="card-body text-center text-secondary py-5">'
        . e(fn_t($historyMode ? 'company_purchase_orders_history_empty' : 'company_purchase_orders_empty')) . '</div></section>';
}
$createdId = filter_var($_GET['created'] ?? 0, FILTER_VALIDATE_INT);
$createdAlert = is_int($createdId) && $createdId > 0
    ? '<div class="alert alert-success" role="status">' . e(fn_t('company_purchase_orders_draft_saved')) . '</div>'
    : '';
$receiveResult = (string) ($_GET['receive'] ?? '');
$receiveAlert = in_array($receiveResult, ['saved', 'failed'], true)
    ? '<div class="alert ' . ($receiveResult === 'saved' ? 'alert-success' : 'alert-danger') . '" role="status">'
        . e(fn_t($receiveResult === 'saved' ? 'company_purchase_orders_receive_saved' : 'company_purchase_orders_receive_failed')) . '</div>'
    : '';

page_start(fn_t($historyMode ? 'company_purchase_orders_history_title' : 'company_purchase_orders_title'), $user);
echo '<main class="container-fluid py-4"><div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4">'
    . '<div><h1 class="h2">' . e(fn_t($historyMode ? 'company_purchase_orders_history_title' : 'company_purchase_orders_title')) . '</h1><p class="text-secondary mb-0">'
    . e(fn_t($historyMode ? 'company_purchase_orders_history_intro' : 'company_purchase_orders_intro')) . '</p></div><div class="d-flex gap-2 flex-wrap">'
    . ($historyMode ? $backToOrdersLink : $historyLink) . '<a class="btn btn-outline-secondary" href="dispense.php">'
    . e(fn_t('dispensing_history_back_to_dispensing')) . '</a></div></div>' . (!$historyMode ? $createdAlert . $receiveAlert : '')
    . $historyFiltersHtml . $payablesHtml . $cards . '</main>'
    . '<div class="modal fade" id="purchaseOrderDetailsModal" tabindex="-1" aria-labelledby="purchaseOrderDetailsTitle" aria-hidden="true" data-purchase-order-modal data-endpoint="' . e(fn_appBaseHref() . 'company-purchase-orders.php') . '" data-loading="' . e(fn_t('company_purchase_orders_loading')) . '" data-error="' . e(fn_t('company_purchase_orders_load_error')) . '" data-empty="' . e(fn_t('company_purchase_orders_no_lines')) . '" data-no-match="' . e(fn_t('company_purchase_orders_no_match')) . '" data-receive-mode="' . e(fn_t('company_purchase_orders_receive_mode')) . '" data-received-label="' . e(fn_t('company_purchase_orders_received_quantity')) . '" data-invalid-quantity="' . e(fn_t('company_purchase_orders_receive_invalid_quantity')) . '">'
    . '<div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">'
    . '<div class="modal-header align-items-start"><div class="flex-grow-1 pe-3"><h2 class="modal-title fs-5" id="purchaseOrderDetailsTitle" data-purchase-order-title>' . e(fn_t('company_purchase_orders_details')) . '</h2><div class="d-flex justify-content-between align-items-start flex-wrap gap-3"><div class="small text-secondary" data-purchase-order-meta></div><div class="small text-end ms-auto d-flex flex-wrap justify-content-end gap-3"><span data-purchase-order-vat-totals></span><strong data-purchase-order-total></strong></div></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div>'
    . '<div class="modal-body"><div class="row g-2 align-items-end mb-3"><div class="col-12 col-md-6"><label class="form-label" for="purchase-order-line-search">' . e(fn_t('company_purchase_orders_search')) . '</label><input class="form-control" id="purchase-order-line-search" type="search" autocomplete="off" data-purchase-order-search placeholder="' . e(fn_t('company_purchase_orders_search_placeholder')) . '"></div>'
    . ($canAccessCompounding ? '<div class="col-auto"><a class="btn btn-outline-secondary" href="company-compounding-analysis.php">' . e(fn_t('compounding_analysis_register')) . '</a></div>' : '')
    . '<div class="col-auto"><button type="button" class="btn btn-outline-primary" data-purchase-order-receive hidden>' . e(fn_t('company_purchase_orders_receive_button')) . '</button></div><div class="col-auto"><button type="button" class="btn btn-primary" data-purchase-order-finalize hidden>' . e(fn_t('company_purchase_orders_receive_finalize')) . '</button></div></div><div class="small text-secondary mb-2" role="status" aria-live="polite" data-purchase-order-feedback></div><div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>CNK</th><th>' . e(fn_t('company_products_description')) . '</th><th class="text-end">' . e(fn_t('company_products_quantity')) . '</th><th class="text-end">' . e(fn_t('company_purchase_orders_received_quantity')) . '</th><th class="text-end">' . e(fn_t('company_purchase_orders_unit_price')) . '</th><th>' . e(fn_t('company_purchase_orders_vat')) . '</th></tr></thead><tbody data-purchase-order-lines></tbody></table></div></div>'
    . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . e(fn_t('close')) . '</button></div></div></div></div>'
    . '<div class="modal fade" tabindex="-1" aria-labelledby="purchaseOrderReceiveConfirmTitle" aria-hidden="true" data-purchase-order-confirm-modal><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="purchaseOrderReceiveConfirmTitle">' . e(fn_t('company_purchase_orders_receive_confirm_title')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div><form method="post" action="' . e(fn_appBaseHref() . 'company-purchase-orders.php') . '" data-purchase-order-receive-form><div class="modal-body">' . csrf_field() . '<input id=field-582535 type="hidden" name="action" value="receive_order"><input id=field-296779 type="hidden" name="order_id" value=""><div data-purchase-order-receive-quantities></div><p class="mb-0">' . e(fn_t('company_purchase_orders_receive_confirm_prompt')) . '</p></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . e(fn_t('cancel')) . '</button><button type="submit" class="btn btn-primary">' . e(fn_t('company_purchase_orders_receive_confirm_ok')) . '</button></div></form></div></div></div>'
    . '<script src="' . e(fn_appBaseHref() . 'assets/company-purchase-orders.js?v=' . rawurlencode(fn_appVersion())) . '" defer></script>';
page_end();
