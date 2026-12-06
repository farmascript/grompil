<?php
/**
 * @date_cre: Fri 2026-12-04 11:15:12
 * @date_mut: Fri 2026-12-04 11:15:12
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Persists a draft order for one configured wholesaler.
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/company_products.php';
$user = require_login();
$company = require_company_context($user);
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !grompil_can_access_module('company-purchase-order-create.php', $user, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
verify_csrf();
$companyId = (int) $company['id'];
$userCode = (string) $user['user_code'];
$wholesalerId = filter_var($_POST['wholesaler_company_id'] ?? 0, FILTER_VALIDATE_INT);
$orderRollScope = is_scalar($_POST['order_roll_scope'] ?? null) ? (string) $_POST['order_roll_scope'] : '';
if (!is_int($wholesalerId) || $wholesalerId < 1
    || !in_array($orderRollScope, ['preferred', 'unassigned'], true)
    || ($_POST['order_method'] ?? '') !== 'manual') {
    redirect('company-products.php?order_roll=1&result=order_failed');
}
$transactionStarted = false;
try {
    $begin = db_query_params('company_purchase_order_create.begin', 'BEGIN');
    if (!$begin) {
        throw new RuntimeException('Could not start purchase order transaction.');
    }
    $transactionStarted = true;
    $validWholesaler = db_query_params(
        'company_purchase_order_create.wholesaler',
        'SELECT wholesaler.id
         FROM bt_companies wholesaler
         JOIN ft_dd_varia classification ON classification.id=wholesaler.company_classification_id
         WHERE wholesaler.id=$2 AND wholesaler.is_active AND wholesaler.id<>$1
           AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'',
        [$companyId, $wholesalerId]
    );
    if (!$validWholesaler || pg_num_rows($validWholesaler) !== 1) {
        throw new InvalidArgumentException('Selected company is not an active wholesaler.');
    }
    $relation = db_query_params(
        'company_purchase_order_create.ensure_wholesaler_relation',
        'INSERT INTO ct_company_wholesalers
            (company_id, wholesaler_company_id, created_by_user_code, updated_by_user_code)
         VALUES ($1, $2, $3, $3)
         ON CONFLICT (company_id, wholesaler_company_id) DO UPDATE
         SET is_active=TRUE, updated_by_user_code=EXCLUDED.updated_by_user_code, updated_at=now()
         RETURNING id',
        [$companyId, $wholesalerId, $userCode]
    );
    if (!$relation || (int) (pg_fetch_result($relation, 0, 'id') ?: 0) < 1) {
        throw new RuntimeException('Could not link selected wholesaler to this company.');
    }
    $orderNumber = 'PO-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
    $orderResult = db_query_params(
        'company_purchase_order_create.header',
        'INSERT INTO ct_purchase_orders
            (company_id, wholesaler_company_id, order_number, order_status, order_method,
             created_by_user_code, updated_by_user_code, ordered_at, sent_at)
         VALUES ($1, $2, $3, \'sent\', $4, $5, $5, now(), now())
         RETURNING id',
        [$companyId, $wholesalerId, $orderNumber, 'manual', $userCode]
    );
    $orderId = (int) (pg_fetch_result($orderResult, 0, 'id') ?: 0);
    if ($orderId < 1) {
        throw new RuntimeException('Could not create purchase order header.');
    }
    $catalogSql = grompil_company_product_catalog_union_sql(true);
    $linesResult = db_query_params(
        'company_purchase_order_create.lines',
        "INSERT INTO dt_purchase_order_lines
            (company_id, purchase_order_id, company_product_id, product_cnk, product_description,
             package_display, quantity_ordered, unit_purchase_price, vat_category)
         SELECT cp.company_id, $2, cp.id, cp.cnk,
                COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), ''),
                COALESCE(catalog.package_display, ''),
                GREATEST(COALESCE(NULLIF(settings.order_quantity, 0),
                    GREATEST(COALESCE(settings.reorder_threshold, 0) - COALESCE(stock.balance, 0), 1)), 1)::BIGINT,
                COALESCE(company_price.amount, catalog_price.ap),
                COALESCE(NULLIF(company_price.vat_category, ''), catalog_price.btw_code, '')
         FROM ct_company_products cp
         LEFT JOIN ({$catalogSql}) catalog ON catalog.cnk=cp.cnk
         LEFT JOIN dt_company_product_stock_settings settings
           ON settings.company_id=cp.company_id AND settings.company_product_id=cp.id
         LEFT JOIN LATERAL (
            SELECT SUM(movement.quantity_delta) AS balance
            FROM st_company_product_stock_movements movement
            WHERE movement.company_id=cp.company_id AND movement.company_product_id=cp.id
         ) stock ON TRUE
         LEFT JOIN LATERAL (
            SELECT amount, vat_category FROM dt_company_product_prices
            WHERE company_id=cp.company_id AND company_product_id=cp.id
              AND price_type='base_purchase' AND is_active AND valid_from <= CURRENT_DATE
              AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
            ORDER BY valid_from DESC, id DESC LIMIT 1
         ) company_price ON TRUE
         LEFT JOIN LATERAL (
            SELECT ap, btw_code FROM dt_company_product_prices
            WHERE cnk=cp.cnk AND price_type='catalog_info' AND is_active
              AND (company_id=cp.company_id OR company_id IS NULL)
              AND valid_from <= CURRENT_DATE
              AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
            ORDER BY CASE WHEN company_id=cp.company_id THEN 0 ELSE 1 END,
                     valid_from DESC, id DESC
            LIMIT 1
         ) catalog_price ON TRUE
         WHERE cp.company_id=$1 AND cp.is_active
           AND COALESCE(stock.balance, 0) <= COALESCE(settings.reorder_threshold, 0)
           AND (($4::TEXT='unassigned' AND settings.preferred_wholesaler_company_id IS NULL)
                OR ($4::TEXT='preferred' AND settings.preferred_wholesaler_company_id=$3))
           AND NOT EXISTS (
               SELECT 1
               FROM dt_purchase_order_lines ordered_line
               JOIN ct_purchase_orders open_order
                 ON open_order.company_id=ordered_line.company_id
                AND open_order.id=ordered_line.purchase_order_id
               WHERE ordered_line.company_id=cp.company_id
                 AND ordered_line.company_product_id=cp.id
                 AND open_order.order_status IN ('sent', 'partially_received')
           )
         ORDER BY lower(COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), cp.cnk)), cp.cnk",
        [$companyId, $orderId, $wholesalerId, $orderRollScope]
    );
    $lineCount = $linesResult ? pg_affected_rows($linesResult) : 0;
    if ($lineCount < 1) {
        throw new RuntimeException('The order list has no products to order.');
    }
    $commit = db_query_params('company_purchase_order_create.commit', 'COMMIT');
    if (!$commit) {
        throw new RuntimeException('Could not commit purchase order.');
    }
    $transactionStarted = false;
    redirect('company-products.php?order_roll=1&result=order_sent');
} catch (Throwable $error) {
    if ($transactionStarted) {
        db_query_params('company_purchase_order_create.rollback', 'ROLLBACK');
    }
    error_log('Company purchase order creation failed: ' . $error->getMessage());
    redirect('company-products.php?order_roll=1&result=order_failed');
}
