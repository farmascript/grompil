<?php
/**
 * @date_cre: Wed 2026-12-02 18:32:15
 * @date_mut: Wed 2026-12-02 20:36:00
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages company-specific product associations, locations, stock and price rules.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:company_products
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/company_products.php';

$actor = require_login();
$company = require_company_context($actor);
$isHouseSpecialtiesPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'company-products.php')) === 'company-house-specialties.php';
$orderRoll = is_scalar($_GET['order_roll'] ?? null) && (string) $_GET['order_roll'] === '1';
$locationApiRequested = is_scalar($_GET['location_api'] ?? null) && (string) $_GET['location_api'] === '1';
$locationOverviewRequested = is_scalar($_GET['location_overview'] ?? null) && (string) $_GET['location_overview'] === '1';
$stockApiRequested = is_scalar($_GET['stock_api'] ?? null) && (string) $_GET['stock_api'] === '1';
$canManageProducts = $company !== null && (
    has_company_permission('company.settings.manage', $company, $actor)
    || has_company_permission('company.products.manage', $company, $actor)
    || has_permission('company.products.manage', $actor)
);
if (!grompil_can_access_module($isHouseSpecialtiesPage ? 'company-house-specialties.php' : 'company-products.php', $actor, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
if (!$canManageProducts
    && !(($orderRoll && $_SERVER['REQUEST_METHOD'] === 'GET')
        || ($locationApiRequested && $_SERVER['REQUEST_METHOD'] === 'POST'))) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
$companyId = (int) $company['id'];
$userCode = (string) $actor['user_code'];
$productPageUrl = $isHouseSpecialtiesPage ? 'company-house-specialties.php' : 'company-products.php';
if ($isHouseSpecialtiesPage) {
    $orderRoll = false;
}
if ($stockApiRequested) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $respond = static function (int $status, array $payload): never {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        $respond(405, ['error' => 'method_not_allowed']);
    }
    $body = $method === 'POST' ? json_decode((string) file_get_contents('php://input'), true) : null;
    $body = is_array($body) ? $body : [];
    $cnkSource = $method === 'POST' ? ($body['cnk'] ?? '') : ($_GET['cnk'] ?? '');
    $cnk = is_scalar($cnkSource) ? preg_replace('/[ .-]/', '', trim((string) $cnkSource)) : '';
    if (!is_string($cnk) || preg_match('/^[0-9]{7}$/D', $cnk) !== 1) {
        $respond(400, ['error' => 'invalid']);
    }

    try {
        $product = grompil_company_product_find($companyId, $cnk);
        if ($product === null) {
            $respond(404, ['error' => 'not_found']);
        }
        if ($isHouseSpecialtiesPage && !str_starts_with((string) $product['cnk'], '09')) {
            $respond(404, ['error' => 'not_found']);
        }
        $productId = (int) $product['id'];
        if ($method === 'POST') {
            $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            if ($token === '' || !hash_equals(csrf_token(), $token)) {
                $respond(403, ['error' => 'csrf']);
            }
            $action = (string) ($body['action'] ?? '');
            if ($action === 'save_vvd') {
                $vvdRaw = is_scalar($body['vvd'] ?? null) ? trim((string) $body['vvd']) : '';
                $vvd = $vvdRaw === '' ? null : $vvdRaw;
                if ($vvd !== null && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $vvd) !== 1) {
                    $respond(422, ['error' => 'invalid']);
                }
                if (!grompil_company_product_save_catalog_vvd($companyId, $cnk, $vvd)) {
                    $respond(500, ['error' => 'failed']);
                }
            } elseif ($action === 'save_settings') {
                $minimum = is_scalar($body['minimum_stock'] ?? null) ? trim((string) $body['minimum_stock']) : '';
                $reorder = is_scalar($body['reorder_threshold'] ?? null) ? trim((string) $body['reorder_threshold']) : '';
                $orderQuantity = is_scalar($body['order_quantity'] ?? null) ? trim((string) $body['order_quantity']) : '';
                $supplier = $isHouseSpecialtiesPage ? (string) ($company['name'] ?? '')
                    : (is_scalar($body['preferred_supplier'] ?? null) ? trim((string) $body['preferred_supplier']) : '');
                $wholesalerIdRaw = filter_var($body['preferred_wholesaler_company_id'] ?? 0, FILTER_VALIDATE_INT);
                $validNumbers = static fn (string $value): bool => preg_match('/^\\d{1,9}$/D', $value) === 1;
                if (!$validNumbers($minimum) || !$validNumbers($reorder) || !$validNumbers($orderQuantity)
                    || strlen($supplier) > 160 || $wholesalerIdRaw === false || $wholesalerIdRaw < 0) {
                    $respond(422, ['error' => 'invalid']);
                }
                $preferredWholesalerId = $wholesalerIdRaw > 0 ? $wholesalerIdRaw : null;
                if ($preferredWholesalerId !== null) {
                    $wholesalerResult = db_query_params(
                        'company_products.dispensing_stock_sheet_preferred_wholesaler_validate',
                        'SELECT 1 FROM ct_company_wholesalers relation
                         JOIN bt_companies wholesaler ON wholesaler.id=relation.wholesaler_company_id
                         JOIN ft_dd_varia classification ON classification.id=wholesaler.company_classification_id
                         WHERE relation.company_id=$1 AND relation.wholesaler_company_id=$2 AND relation.is_active
                           AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'',
                        [$companyId, $preferredWholesalerId]
                    );
                    if (!$wholesalerResult || pg_num_rows($wholesalerResult) === 0) {
                        $respond(422, ['error' => 'invalid']);
                    }
                }
                $saved = db_query_params(
                    'company_products.dispensing_stock_sheet_save_settings',
                    'INSERT INTO dt_company_product_stock_settings
                        (company_id, company_product_id, minimum_stock, reorder_threshold, order_quantity,
                         preferred_supplier, preferred_wholesaler_company_id, updated_by_user_code, updated_at)
                     VALUES ($1, $2, $3::BIGINT, $4::BIGINT, $5::BIGINT, $6, $7::BIGINT, $8, now())
                     ON CONFLICT (company_id, company_product_id) DO UPDATE SET
                        minimum_stock=EXCLUDED.minimum_stock,
                        reorder_threshold=EXCLUDED.reorder_threshold,
                        order_quantity=EXCLUDED.order_quantity,
                        preferred_supplier=EXCLUDED.preferred_supplier,
                        preferred_wholesaler_company_id=EXCLUDED.preferred_wholesaler_company_id,
                        updated_by_user_code=EXCLUDED.updated_by_user_code,
                        updated_at=now()',
                    [$companyId, $productId, $minimum, $reorder, $orderQuantity, $supplier, $preferredWholesalerId, $userCode]
                );
                if (!$saved) {
                    $respond(500, ['error' => 'failed']);
                }
            } else {
                $stockTargetRaw = is_scalar($body['stock_target'] ?? null)
                    ? trim((string) $body['stock_target']) : '';
                $locationIdRaw = filter_var($body['location_id'] ?? 0, FILTER_VALIDATE_INT);
                $note = is_scalar($body['note'] ?? null) ? trim((string) $body['note']) : '';
                if ($action !== 'correct' || preg_match('/^-?\\d{1,9}$/D', $stockTargetRaw) !== 1
                    || $locationIdRaw === false || $locationIdRaw < 0
                    || strlen($note) > 500) {
                    $respond(422, ['error' => 'invalid']);
                }
                $currentForTarget = (int) grompil_company_product_stock_balance($companyId, $productId);
                if ($locationIdRaw > 0) {
                    $locationBalanceResult = db_query_params(
                        'company_products.dispensing_stock_sheet_target_location_balance',
                        'SELECT COALESCE(SUM(movement.quantity_delta), 0)::TEXT AS current_stock
                         FROM dt_company_product_locations location
                         LEFT JOIN st_company_product_stock_movements movement
                           ON movement.company_id=location.company_id
                          AND movement.company_product_id=location.company_product_id
                          AND movement.location_id=location.id
                         WHERE location.company_id=$1 AND location.company_product_id=$2
                           AND location.id=$3 AND location.is_active
                         GROUP BY location.id',
                        [$companyId, $productId, $locationIdRaw]
                    );
                    if (!$locationBalanceResult || pg_num_rows($locationBalanceResult) === 0) {
                        $respond(422, ['error' => 'invalid']);
                    }
                    $currentForTarget = (int) pg_fetch_result($locationBalanceResult, 0, 'current_stock');
                }
                $delta = (int) $stockTargetRaw - $currentForTarget;
                if (abs($delta) > 999999999) {
                    $respond(422, ['error' => 'invalid']);
                }
                if ($delta !== 0) {
                    $saved = grompil_company_product_record_stock_movement(
                        $companyId,
                        $productId,
                        'correction',
                        (string) $delta,
                        $note,
                        $userCode,
                        $locationIdRaw > 0 ? $locationIdRaw : null
                    );
                    if (!$saved) {
                        $respond(422, ['error' => 'invalid']);
                    }
                }
            }
        }

        $balance = grompil_company_product_stock_balance($companyId, $productId);
        $catalogInfo = grompil_company_product_catalog_info($companyId, $cnk);
        $settingsResult = db_query_params(
            'company_products.dispensing_stock_sheet_settings',
            'SELECT settings.minimum_stock::TEXT, settings.reorder_threshold::TEXT, settings.order_quantity::TEXT,
                    settings.preferred_supplier, settings.preferred_wholesaler_company_id::TEXT
             FROM ct_company_products cp
             LEFT JOIN dt_company_product_stock_settings settings
               ON settings.company_id=cp.company_id AND settings.company_product_id=cp.id
             WHERE cp.company_id=$1 AND cp.id=$2',
            [$companyId, $productId]
        );
        $settingsRow = $settingsResult ? pg_fetch_assoc($settingsResult) : false;
        $settings = [
            'minimum_stock' => (string) ($settingsRow['minimum_stock'] ?? '0'),
            'reorder_threshold' => (string) ($settingsRow['reorder_threshold'] ?? '0'),
            'order_quantity' => (string) ($settingsRow['order_quantity'] ?? '0'),
            'preferred_supplier' => (string) ($settingsRow['preferred_supplier'] ?? ''),
            'preferred_wholesaler_company_id' => (string) ($settingsRow['preferred_wholesaler_company_id'] ?? ''),
        ];
        $wholesalerResult = db_query_params(
            'company_products.dispensing_stock_sheet_wholesalers',
            'SELECT relation.wholesaler_company_id, wholesaler.name, wholesaler.slug
             FROM ct_company_wholesalers relation
             JOIN bt_companies wholesaler ON wholesaler.id=relation.wholesaler_company_id
             JOIN ft_dd_varia classification ON classification.id=wholesaler.company_classification_id
             WHERE relation.company_id=$1 AND relation.is_active
               AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'
             ORDER BY lower(wholesaler.name), wholesaler.slug',
            [$companyId]
        );
        $wholesalers = [];
        while ($wholesalerResult && $row = pg_fetch_assoc($wholesalerResult)) {
            $wholesalers[] = [
                'id' => (string) $row['wholesaler_company_id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
            ];
        }
        $locationResult = db_query_params(
            'company_products.dispensing_stock_sheet_locations',
            'SELECT location.id, location.location_code, location.description,
                    COALESCE(SUM(movement.quantity_delta), 0)::TEXT AS current_stock
             FROM dt_company_product_locations location
             LEFT JOIN st_company_product_stock_movements movement
               ON movement.company_id=location.company_id
              AND movement.company_product_id=location.company_product_id
              AND movement.location_id=location.id
             WHERE location.company_id=$1 AND location.company_product_id=$2 AND location.is_active
             GROUP BY location.id
             ORDER BY location.sort_order, lower(location.location_code), location.id',
            [$companyId, $productId]
        );
        $locations = [];
        while ($locationResult && $row = pg_fetch_assoc($locationResult)) {
            $locations[] = [
                'id' => (int) $row['id'],
                'location_code' => (string) $row['location_code'],
                'description' => (string) $row['description'],
                'current_stock' => (string) $row['current_stock'],
            ];
        }
        $movementResult = db_query_params(
            'company_products.dispensing_stock_sheet_movements',
            'SELECT movement.movement_type, movement.quantity_delta::TEXT AS quantity_delta,
                    movement.note, movement.created_at, location.location_code
             FROM st_company_product_stock_movements movement
             LEFT JOIN dt_company_product_locations location
               ON location.company_id=movement.company_id
              AND location.company_product_id=movement.company_product_id
              AND location.id=movement.location_id
             WHERE movement.company_id=$1 AND movement.company_product_id=$2
             ORDER BY movement.created_at DESC, movement.id DESC
             LIMIT 15',
            [$companyId, $productId]
        );
        $movements = [];
        while ($movementResult && $row = pg_fetch_assoc($movementResult)) {
            $movementType = (string) $row['movement_type'];
            $createdAt = (new DateTimeImmutable((string) $row['created_at']))
                ->setTimezone(new DateTimeZone('Europe/Brussels'))
                ->format('d-m-Y H:i');
            $movements[] = [
                'created_at' => $createdAt,
                'type' => fn_t('company_products_movement_' . $movementType),
                'location' => (string) ($row['location_code'] ?: '—'),
                'quantity_delta' => (string) $row['quantity_delta'],
                'note' => (string) $row['note'],
            ];
        }
        $respond(200, [
            'cnk' => $cnk,
            'description' => (string) ($product['description'] ?? ''),
            'stock' => $balance,
            'vvd' => (string) ($catalogInfo['code_vvd'] ?? ''),
            'settings' => $settings,
            'wholesalers' => $wholesalers,
            'locations' => $locations,
            'movements' => $movements,
        ]);
    } catch (Throwable $error) {
        error_log('Company product stock sheet API failed: ' . $error->getMessage());
        $respond(500, ['error' => 'failed']);
    }
}
if ($locationOverviewRequested && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $locationCode = is_scalar($_GET['location_code'] ?? null) ? trim((string) $_GET['location_code']) : '';
    if ($locationCode === '' || strlen($locationCode) > 80) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid']);
        exit;
    }
    try {
        $catalogSql = grompil_company_product_catalog_union_sql(true);
        $overviewResult = db_query_params(
            'company_products.location_overview',
            "SELECT cp.cnk,
                    COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), '') AS description,
                    location.location_code, COALESCE(location.description, '') AS location_description,
                    COALESCE(SUM(movement.quantity_delta), 0)::TEXT AS current_stock
             FROM dt_company_product_locations location
             JOIN ct_company_products cp ON cp.company_id=location.company_id
               AND cp.id=location.company_product_id AND cp.is_active
             LEFT JOIN ({$catalogSql}) catalog ON catalog.cnk=cp.cnk
             LEFT JOIN st_company_product_stock_movements movement
               ON movement.company_id=location.company_id
              AND movement.company_product_id=location.company_product_id
              AND movement.location_id=location.id
             WHERE location.company_id=$1 AND location.is_active
               AND lower(location.location_code)=lower($2)
               AND (NOT $3::BOOLEAN OR cp.cnk LIKE '09%')
             GROUP BY cp.id, cp.cnk, catalog.description, location.id
             ORDER BY lower(COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), cp.cnk)), cp.cnk",
            [$companyId, $locationCode, $isHouseSpecialtiesPage ? 'true' : 'false']
        );
        $rows = [];
        while ($overviewResult && $row = pg_fetch_assoc($overviewResult)) {
            $rows[] = [
                'cnk' => (string) $row['cnk'],
                'description' => (string) $row['description'],
                'location_code' => (string) $row['location_code'],
                'location_description' => (string) $row['location_description'],
                'stock' => (string) $row['current_stock'],
            ];
        }
        echo json_encode(['results' => $rows], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        error_log('Company location overview failed: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'failed']);
    }
    exit;
}
if ($orderRoll && (string) ($_GET['order_details'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $wholesalerToken = is_scalar($_GET['wholesaler_id'] ?? null) ? (string) $_GET['wholesaler_id'] : '';
    $unassignedWholesaler = $wholesalerToken === 'null';
    $wholesalerId = $unassignedWholesaler ? null : filter_var($wholesalerToken, FILTER_VALIDATE_INT);
    if (!$unassignedWholesaler && (!is_int($wholesalerId) || $wholesalerId < 1)) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid_wholesaler']);
        exit;
    }
    try {
        if (!$unassignedWholesaler) {
            $validWholesaler = db_query_params(
                'company_products.order_roll_details_wholesaler',
                'SELECT 1 FROM bt_companies wholesaler
                 JOIN ft_dd_varia classification ON classification.id=wholesaler.company_classification_id
                 WHERE wholesaler.id=$1 AND wholesaler.is_active
                   AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'',
                [$wholesalerId]
            );
            if (!$validWholesaler || pg_num_rows($validWholesaler) === 0) {
                http_response_code(404);
                echo json_encode(['error' => 'wholesaler_not_found']);
                exit;
            }
        }
        $catalogSql = grompil_company_product_catalog_union_sql(true);
        $result = db_query_params(
            'company_products.order_roll_details',
            "SELECT cp.id, cp.cnk,
                    COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), '') AS description,
                    COALESCE(catalog.package_display, '') AS package_display,
                    COALESCE(stock.current_stock, 0)::TEXT AS current_stock,
                    GREATEST(COALESCE(NULLIF(settings.order_quantity, 0),
                        GREATEST(COALESCE(settings.reorder_threshold, 0) - COALESCE(stock.current_stock, 0), 1)), 1)::BIGINT AS order_quantity,
                    COALESCE(company_ap.amount, catalog_price.ap)::TEXT AS purchase_ap,
                    COALESCE(NULLIF(company_ap.vat_category, ''), catalog_price.btw_code, '') AS btw_code
             FROM ct_company_products cp
             LEFT JOIN ({$catalogSql}) catalog ON catalog.cnk=cp.cnk
             LEFT JOIN LATERAL (
                 SELECT SUM(quantity_delta) AS current_stock
                 FROM st_company_product_stock_movements movement
                 WHERE movement.company_id=cp.company_id AND movement.company_product_id=cp.id
             ) stock ON TRUE
             LEFT JOIN dt_company_product_stock_settings settings
               ON settings.company_id=cp.company_id AND settings.company_product_id=cp.id
             LEFT JOIN LATERAL (
                 SELECT amount, vat_category FROM dt_company_product_prices
                 WHERE company_id=cp.company_id AND company_product_id=cp.id
                   AND price_type='base_purchase' AND is_active AND valid_from <= CURRENT_DATE
                   AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
                 ORDER BY valid_from DESC, id DESC LIMIT 1
             ) company_ap ON TRUE
             LEFT JOIN LATERAL (
                 SELECT ap, btw_code FROM dt_company_product_prices
                 WHERE cnk=cp.cnk AND price_type='catalog_info' AND is_active
                   AND (company_id=cp.company_id OR company_id IS NULL)
                   AND valid_from <= CURRENT_DATE
                   AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
                 ORDER BY CASE WHEN company_id=cp.company_id THEN 0 ELSE 1 END,
                          valid_from DESC, id DESC LIMIT 1
             ) catalog_price ON TRUE
             WHERE cp.company_id=$1 AND cp.is_active
               AND COALESCE(stock.current_stock, 0) <= COALESCE(settings.reorder_threshold, 0)
               AND (($2::BOOLEAN AND settings.preferred_wholesaler_company_id IS NULL)
                    OR (NOT $2::BOOLEAN AND settings.preferred_wholesaler_company_id=$3::BIGINT))
               AND NOT EXISTS (
                   SELECT 1 FROM dt_purchase_order_lines ordered_line
                   JOIN ct_purchase_orders open_order
                     ON open_order.company_id=ordered_line.company_id AND open_order.id=ordered_line.purchase_order_id
                   WHERE ordered_line.company_id=cp.company_id AND ordered_line.company_product_id=cp.id
                     AND open_order.order_status IN ('sent', 'partially_received')
               )
             ORDER BY lower(COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), cp.cnk)), cp.cnk",
            [$companyId, $unassignedWholesaler ? 'true' : 'false', $wholesalerId]
        );
        $lines = [];
        $vatTotals = [];
        $totalPrice = 0.0;
        $totalAvailable = true;
        $productCount = 0;
        $pricedLineCount = 0;
        while ($result && $row = pg_fetch_assoc($result)) {
            $quantity = (int) $row['order_quantity'];
            $vatCode = trim((string) $row['btw_code']);
            $vatCode = $vatCode !== '' ? $vatCode : '—';
            $price = trim((string) ($row['purchase_ap'] ?? ''));
            $lines[] = [
                'cnk' => (string) $row['cnk'],
                'description' => (string) $row['description'],
                'package' => (string) $row['package_display'],
                'stock' => (string) $row['current_stock'],
                'quantity' => (string) $row['order_quantity'],
                'unit_price' => $price,
                'vat_category' => $vatCode,
            ];
            $productCount += $quantity;
            if (!isset($vatTotals[$vatCode])) $vatTotals[$vatCode] = ['amount' => 0.0, 'available' => true];
            if ($price === '' || !is_numeric($price)) {
                $vatTotals[$vatCode]['available'] = false;
                $totalAvailable = false;
                continue;
            }
            $lineTotal = (float) $price * $quantity;
            $vatTotals[$vatCode]['amount'] += $lineTotal;
            $totalPrice += $lineTotal;
            $pricedLineCount++;
        }
        uksort($vatTotals, static fn (string|int $left, string|int $right): int => strnatcasecmp((string) $left, (string) $right));
        $vatSummary = [];
        foreach ($vatTotals as $code => $vatTotal) {
            $vatSummary[] = ['code' => (string) $code, 'amount' => $vatTotal['available'] ? number_format($vatTotal['amount'], 4, '.', '') : null];
        }
        echo json_encode([
            'lines' => $lines,
            'line_count' => count($lines),
            'product_count' => $productCount,
            'vat_totals' => $vatSummary,
            'total_price' => $pricedLineCount > 0 ? number_format($totalPrice, 4, '.', '') : null,
            'total_incomplete' => !$totalAvailable,
            'currency' => 'EUR',
            'total_label' => fn_t('company_purchase_orders_total'),
            'partial_total_help' => fn_t('company_purchase_orders_partial_total_help'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        error_log('Company order roll details failed: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'failed']);
    }
    exit;
}
if ($locationApiRequested) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $respond = static function (int $status, array $payload): never {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    $apiBody = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? json_decode((string) file_get_contents('php://input'), true)
        : null;
    $apiBody = is_array($apiBody) ? $apiBody : [];
    $cnkSource = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($apiBody['cnk'] ?? '') : ($_GET['cnk'] ?? '');
    $cnk = is_scalar($cnkSource) ? preg_replace('/[ .-]/', '', trim((string) $cnkSource)) : '';
    if (!is_string($cnk) || preg_match('/^[0-9]{7}$/D', $cnk) !== 1) {
        $respond(400, ['error' => 'invalid']);
    }
    try {
        $requestedAction = (string) ($apiBody['action'] ?? '');
        $product = grompil_company_product_find($companyId, $cnk);
        if ($product === null && $_SERVER['REQUEST_METHOD'] === 'POST' && $requestedAction === 'add') {
            $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            if ($token === '' || !hash_equals(csrf_token(), $token)) {
                $respond(403, ['error' => 'csrf']);
            }
            $locationCode = trim(is_scalar($apiBody['location_code'] ?? null) ? (string) $apiBody['location_code'] : '');
            $locationDescription = trim(is_scalar($apiBody['description'] ?? null) ? (string) $apiBody['description'] : '');
            if ($locationCode === '' || strlen($locationCode) > 80 || strlen($locationDescription) > 160) {
                $respond(422, ['error' => 'invalid']);
            }
            $catalogProduct = null;
            foreach (grompil_company_product_catalog_search($cnk, 1) as $catalogRow) {
                if ((string) ($catalogRow['cnk'] ?? '') === $cnk) {
                    $catalogProduct = $catalogRow;
                    break;
                }
            }
            if ($catalogProduct === null) {
                $respond(404, ['error' => 'not_found']);
            }
            db_query_params(
                'company_products.dispensing_location_register_product',
                'INSERT INTO ct_company_products (company_id, cnk, description, created_by_user_code, updated_by_user_code)
                 VALUES ($1, $2, $3, $4, $4) ON CONFLICT (company_id, cnk) DO NOTHING',
                [$companyId, $cnk, (string) ($catalogProduct['description'] ?? ''), $userCode]
            );
            $product = grompil_company_product_find($companyId, $cnk);
        }
        if ($product === null) {
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $respond(200, ['locations' => [], 'stock' => '0', 'location_summary' => '']);
            }
            $respond(404, ['error' => 'not_found']);
        }
        $productId = (int) $product['id'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $apiBody;
            $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            if ($token === '' || !hash_equals(csrf_token(), $token)) {
                $respond(403, ['error' => 'csrf']);
            }
            $action = (string) ($body['action'] ?? '');
            if ($action === 'add' || $action === 'update') {
                $locationCode = trim(is_scalar($body['location_code'] ?? null) ? (string) $body['location_code'] : '');
                $description = trim(is_scalar($body['description'] ?? null) ? (string) $body['description'] : '');
                if ($locationCode === '' || strlen($locationCode) > 80 || strlen($description) > 160) {
                    $respond(422, ['error' => 'invalid']);
                }
                if ($action === 'add') {
                    $saved = db_query_params(
                        'company_products.dispensing_location_add',
                        'INSERT INTO dt_company_product_locations (company_id, company_product_id, location_code, description)
                         VALUES ($1, $2, $3, $4)',
                        [$companyId, $productId, $locationCode, $description]
                    );
                } else {
                    $locationId = filter_var($body['location_id'] ?? 0, FILTER_VALIDATE_INT);
                    if (!is_int($locationId) || $locationId <= 0) {
                        $respond(422, ['error' => 'invalid']);
                    }
                    $saved = db_query_params(
                        'company_products.dispensing_location_update',
                        'UPDATE dt_company_product_locations SET location_code=$4, description=$5, updated_at=now()
                         WHERE company_id=$1 AND company_product_id=$2 AND id=$3 AND is_active',
                        [$companyId, $productId, $locationId, $locationCode, $description]
                    );
                    if (!$saved || pg_affected_rows($saved) === 0) {
                        $respond(404, ['error' => 'not_found']);
                    }
                }
                if (!$saved) {
                    $respond(500, ['error' => 'failed']);
                }
            } elseif ($action === 'remove') {
                $locationId = filter_var($body['location_id'] ?? 0, FILTER_VALIDATE_INT);
                if (!is_int($locationId) || $locationId <= 0) {
                    $respond(422, ['error' => 'invalid']);
                }
                $saved = db_query_params(
                    'company_products.dispensing_location_remove',
                    'UPDATE dt_company_product_locations SET is_active=FALSE, updated_at=now()
                     WHERE company_id=$1 AND company_product_id=$2 AND id=$3 AND is_active
                       AND COALESCE((SELECT SUM(quantity_delta) FROM st_company_product_stock_movements
                                     WHERE company_id=$1 AND company_product_id=$2 AND location_id=$3), 0) = 0',
                    [$companyId, $productId, $locationId]
                );
                if (!$saved || pg_affected_rows($saved) === 0) {
                    $respond(409, ['error' => 'location_in_use']);
                }
            } else {
                $respond(422, ['error' => 'invalid']);
            }
        } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            header('Allow: GET, POST');
            $respond(405, ['error' => 'method_not_allowed']);
        }

        $locationResult = db_query_params(
            'company_products.dispensing_locations',
            'SELECT location.id, location.location_code, location.description,
                    COALESCE(SUM(movement.quantity_delta), 0)::TEXT AS current_stock
             FROM dt_company_product_locations location
             LEFT JOIN st_company_product_stock_movements movement
               ON movement.company_id=location.company_id AND movement.company_product_id=location.company_product_id
              AND movement.location_id=location.id
             WHERE location.company_id=$1 AND location.company_product_id=$2 AND location.is_active
             GROUP BY location.id ORDER BY location.sort_order, lower(location.location_code), location.id',
            [$companyId, $productId]
        );
        $locations = [];
        while ($locationResult && $row = pg_fetch_assoc($locationResult)) {
            $locations[] = [
                'id' => (int) $row['id'],
                'location_code' => (string) $row['location_code'],
                'description' => (string) $row['description'],
                'current_stock' => (string) $row['current_stock'],
            ];
        }
        $info = grompil_company_product_dispensing_info($companyId, [$cnk])[$cnk] ?? ['stock' => '0', 'locations' => ''];
        $respond(200, ['locations' => $locations, 'stock' => $info['stock'], 'location_summary' => $info['locations']]);
    } catch (Throwable $error) {
        error_log('Company product location API failed: ' . $error->getMessage());
        $respond(500, ['error' => 'failed']);
    }
}
$rawSuggest = $_GET['catalog_suggest'] ?? '';
if (is_scalar($rawSuggest) && (string) $rawSuggest === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $suggestQuery = is_scalar($_GET['q'] ?? null) ? trim((string) $_GET['q']) : '';
    $suggestLength = function_exists('mb_strlen') ? mb_strlen($suggestQuery, 'UTF-8') : strlen($suggestQuery);
    try {
        $suggestions = $suggestLength >= 3
            ? grompil_company_product_catalog_search($suggestQuery, 20)
            : [];
        echo json_encode(['results' => $suggestions], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        error_log('Company product catalog suggestions failed: ' . $error->getMessage());
        http_response_code(503);
        echo json_encode(['error' => 'search_unavailable']);
    }
    exit;
}
$selectedId = filter_var($_GET['product_id'] ?? 0, FILTER_VALIDATE_INT);
$selectedId = is_int($selectedId) && $selectedId > 0 ? $selectedId : 0;
$querySource = $_GET['q'] ?? $_POST['q'] ?? '';
$query = trim(is_scalar($querySource) ? (string) $querySource : '');
$perPageOptions = [10, 25, 50, 100];
$perPageRaw = filter_var($_GET['per_page'] ?? 25, FILTER_VALIDATE_INT);
$perPage = is_int($perPageRaw) && in_array($perPageRaw, $perPageOptions, true) ? $perPageRaw : 25;
$pageRaw = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$currentPage = is_int($pageRaw) && $pageRaw > 0 ? $pageRaw : 1;
$feedbackKey = match ((string) ($_GET['result'] ?? '')) {
    'saved' => 'company_products_saved',
    'invalid' => 'company_products_invalid',
    'failed' => 'company_products_failed',
    'location_in_use' => 'company_products_location_in_use',
    'order_sent' => 'company_products_order_sent',
    'order_failed' => 'company_wholesalers_order_failed',
    default => '',
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $postedProductId = filter_var($_POST['product_id'] ?? 0, FILTER_VALIDATE_INT);
    $postedProductId = is_int($postedProductId) && $postedProductId > 0 ? $postedProductId : 0;
    if ($isHouseSpecialtiesPage && $postedProductId > 0) {
        $allowedHouseProduct = db_query_params('company_products.house_product_validate',
            "SELECT 1 FROM ct_company_products WHERE company_id=$1 AND id=$2 AND cnk LIKE '09%' AND is_active",
            [$companyId, $postedProductId]);
        if (!$allowedHouseProduct || pg_num_rows($allowedHouseProduct) === 0) $postedProductId = 0;
    }
    $postResult = 'invalid';
    $transactionOpen = false;
    try {
        if ($action === 'add_product') {
            $cnk = preg_replace('/[ .-]/', '', trim((string) ($_POST['cnk'] ?? ''))) ?? '';
            $description = trim((string) ($_POST['description'] ?? ''));
            if (preg_match('/^[0-9]{7}$/D', $cnk) === 1
                && (!$isHouseSpecialtiesPage || str_starts_with($cnk, '09'))) {
                if ($description === '') {
                    foreach (grompil_company_product_catalog_search($cnk, 1) as $catalogRow) {
                        if ($catalogRow['cnk'] === $cnk) {
                            $description = $catalogRow['description'];
                            break;
                        }
                    }
                }
                if ($description !== '') {
                    $inserted = db_query_params(
                        'company_products.add',
                        'INSERT INTO ct_company_products (company_id, cnk, description, created_by_user_code, updated_by_user_code)
                         VALUES ($1, $2, $3, $4, $4)
                         ON CONFLICT (company_id, cnk) DO NOTHING',
                        [$companyId, $cnk, $description, $userCode]
                    );
                    if ($inserted) {
                        $lookup = db_query_params('company_products.find_added', 'SELECT id FROM ct_company_products WHERE company_id=$1 AND cnk=$2', [$companyId, $cnk]);
                        $selectedId = (int) (pg_fetch_result($lookup, 0, 'id') ?: 0);
                        if ($isHouseSpecialtiesPage && $selectedId > 0) {
                            db_query_params('company_products.house_supplier_default',
                                'INSERT INTO dt_company_product_stock_settings
                                    (company_id, company_product_id, preferred_supplier, updated_by_user_code, updated_at)
                                 VALUES ($1,$2,$3,$4,now())
                                 ON CONFLICT (company_id, company_product_id) DO UPDATE
                                 SET preferred_supplier=EXCLUDED.preferred_supplier,
                                     updated_by_user_code=EXCLUDED.updated_by_user_code, updated_at=now()',
                                [$companyId, $selectedId, (string) ($company['name'] ?? ''), $userCode]);
                        }
                        $postResult = 'saved';
                    }
                }
            }
        } elseif ($postedProductId > 0 && $action === 'save_stock_settings') {
            $minimum = trim((string) ($_POST['minimum_stock'] ?? '0'));
            $reorder = trim((string) ($_POST['reorder_threshold'] ?? '0'));
            $orderQuantity = trim((string) ($_POST['order_quantity'] ?? '0'));
            $supplier = $isHouseSpecialtiesPage ? (string) ($company['name'] ?? '') : '';
            $wholesalerNameInput = trim((string) ($_POST['preferred_wholesaler_name'] ?? ''));
            $wholesalerIdRaw = filter_var($_POST['preferred_wholesaler_company_id'] ?? 0, FILTER_VALIDATE_INT);
            $vvdRaw = trim((string) ($_POST['vvd'] ?? ''));
            $vvd = $vvdRaw === '' ? null : $vvdRaw;
            $validNumbers = static fn (string $value): bool => preg_match('/^\d{1,9}$/D', $value) === 1;
            $validVvd = $vvd === null || (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $vvd) === 1
                && ($parsedVvd = DateTimeImmutable::createFromFormat('!Y-m-d', $vvd)) !== false
                && $parsedVvd->format('Y-m-d') === $vvd);
            $preferredWholesalerId = is_int($wholesalerIdRaw) && $wholesalerIdRaw > 0 ? $wholesalerIdRaw : null;
            $validWholesaler = $isHouseSpecialtiesPage || $preferredWholesalerId === null;
            if (!$validWholesaler) {
                $wholesalerCheck = db_query_params(
                    'company_products.save_stock_settings_wholesaler_validate',
                    'SELECT wholesaler.name FROM ct_company_wholesalers relation
                     JOIN bt_companies wholesaler ON wholesaler.id=relation.wholesaler_company_id
                     JOIN ft_dd_varia classification ON classification.id=wholesaler.company_classification_id
                     WHERE relation.company_id=$1 AND relation.wholesaler_company_id=$2 AND relation.is_active AND wholesaler.is_active
                       AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'',
                    [$companyId, $preferredWholesalerId]
                );
                $validWholesaler = $wholesalerCheck !== false && pg_num_rows($wholesalerCheck) > 0;
                if ($validWholesaler) {
                    $supplier = (string) pg_fetch_result($wholesalerCheck, 0, 'name');
                }
            }
            if ($validNumbers($minimum) && $validNumbers($reorder) && $validNumbers($orderQuantity)
                && strlen($supplier) <= 160 && $validVvd && $validWholesaler
                && ($isHouseSpecialtiesPage || $wholesalerNameInput === '' || $preferredWholesalerId !== null)
                && ($wholesalerIdRaw !== false) && (int) $wholesalerIdRaw >= 0) {
                $saved = db_query_params(
                    'company_products.save_stock_settings',
                    'INSERT INTO dt_company_product_stock_settings (company_id, company_product_id, minimum_stock, reorder_threshold, order_quantity, preferred_supplier, preferred_wholesaler_company_id, updated_by_user_code, updated_at)
                     SELECT $1, cp.id, $3::NUMERIC, $4::NUMERIC, $5::NUMERIC, $6, $7::BIGINT, $8, now()
                     FROM ct_company_products cp WHERE cp.company_id=$1 AND cp.id=$2
                     ON CONFLICT (company_id, company_product_id) DO UPDATE SET
                        minimum_stock=EXCLUDED.minimum_stock,
                        reorder_threshold=EXCLUDED.reorder_threshold,
                        order_quantity=EXCLUDED.order_quantity,
                        preferred_supplier=EXCLUDED.preferred_supplier,
                        preferred_wholesaler_company_id=EXCLUDED.preferred_wholesaler_company_id,
                        updated_by_user_code=EXCLUDED.updated_by_user_code,
                        updated_at=now()',
                    [$companyId, $postedProductId, str_replace(',', '.', $minimum), str_replace(',', '.', $reorder), str_replace(',', '.', $orderQuantity), $supplier, $isHouseSpecialtiesPage ? null : $preferredWholesalerId, $userCode]
                );
                $cnkResult = db_query_params('company_products.save_stock_settings_cnk',
                    'SELECT cnk FROM ct_company_products WHERE company_id=$1 AND id=$2 AND is_active',
                    [$companyId, $postedProductId]);
                $productCnk = $cnkResult ? pg_fetch_result($cnkResult, 0, 'cnk') : false;
                $vvdSaved = $saved && $productCnk !== false
                    && grompil_company_product_save_catalog_vvd($companyId, (string) $productCnk, $vvd);
                $postResult = $vvdSaved ? 'saved' : 'failed';
            }
        } elseif ($postedProductId > 0 && $action === 'add_location') {
            $locationCode = trim((string) ($_POST['location_code'] ?? ''));
            $locationDescription = trim((string) ($_POST['location_description'] ?? ''));
            if ($locationCode !== '' && strlen($locationCode) <= 80 && strlen($locationDescription) <= 160) {
                $saved = db_query_params(
                    'company_products.add_location',
                    'INSERT INTO dt_company_product_locations (company_id, company_product_id, location_code, description)
                     SELECT $1, cp.id, $3, $4 FROM ct_company_products cp WHERE cp.company_id=$1 AND cp.id=$2
                     ON CONFLICT (company_id, company_product_id, (lower(location_code))) WHERE is_active
                     DO UPDATE SET description=EXCLUDED.description, updated_at=now()',
                    [$companyId, $postedProductId, $locationCode, $locationDescription]
                );
                $postResult = $saved ? 'saved' : 'failed';
            }
        } elseif ($postedProductId > 0 && $action === 'remove_location') {
            $locationId = (int) ($_POST['location_id'] ?? 0);
            $saved = db_query_params(
                'company_products.remove_location',
                'UPDATE dt_company_product_locations SET is_active=FALSE, updated_at=now()
                 WHERE company_id=$1 AND company_product_id=$2 AND id=$3 AND is_active
                   AND COALESCE((SELECT SUM(quantity_delta) FROM st_company_product_stock_movements
                                 WHERE company_id=$1 AND company_product_id=$2 AND location_id=$3), 0) = 0',
                [$companyId, $postedProductId, $locationId]
            );
            $postResult = $saved && pg_affected_rows($saved) > 0 ? 'saved' : 'location_in_use';
        } elseif ($postedProductId > 0 && $action === 'add_stock_movement') {
            $movementType = (string) ($_POST['movement_type'] ?? '');
            $quantityRaw = str_replace(',', '.', trim((string) ($_POST['quantity'] ?? '')));
            $locationId = (int) ($_POST['location_id'] ?? 0);
            $note = trim((string) ($_POST['movement_note'] ?? ''));
            $allowedMovementTypes = ['opening', 'receipt', 'dispense', 'return', 'correction'];
            $isCorrection = $movementType === 'correction';
            $quantityValid = preg_match($isCorrection ? '/^-?\d{1,9}$/D' : '/^\d{1,9}$/D', $quantityRaw) === 1
                && (float) $quantityRaw !== 0.0;
            if (in_array($movementType, $allowedMovementTypes, true) && $quantityValid && strlen($note) <= 500) {
                $quantity = (int) $quantityRaw;
                if ($movementType === 'dispense') {
                    $quantity = -abs($quantity);
                } elseif (!$isCorrection) {
                    $quantity = abs($quantity);
                }
                $quantityDelta = (string) $quantity;
                $saved = grompil_company_product_record_stock_movement(
                    $companyId,
                    $postedProductId,
                    $movementType,
                    $quantityDelta,
                    $note,
                    $userCode,
                    $locationId > 0 ? $locationId : null
                );
                $postResult = $saved ? 'saved' : 'invalid';
            }
        } elseif ($postedProductId > 0 && $action === 'add_price') {
            $priceType = (string) ($_POST['price_type'] ?? '');
            $amount = str_replace(',', '.', trim((string) ($_POST['amount'] ?? '')));
            $vatCategory = trim((string) ($_POST['vat_category'] ?? ''));
            $priceOrigin = (string) ($_POST['price_origin'] ?? 'company');
            $supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
            $restrictions = trim((string) ($_POST['legal_restrictions'] ?? ''));
            $validFrom = trim((string) ($_POST['valid_from'] ?? date('Y-m-d')));
            $priceTypes = ['base_purchase', 'public', 'public_maximum', 'other'];
            $priceOrigins = ['legal', 'catalogue', 'supplier', 'company', 'other'];
            $amountValid = preg_match('/^\d{1,9}(?:\.\d{1,4})?$/D', $amount) === 1;
            $dateValid = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $validFrom) === 1;
            if ($dateValid) {
                $validFromDate = DateTimeImmutable::createFromFormat('!Y-m-d', $validFrom);
                $dateErrors = DateTimeImmutable::getLastErrors();
                $dateValid = $validFromDate !== false && $validFromDate->format('Y-m-d') === $validFrom
                    && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));
            }
            if (in_array($priceType, $priceTypes, true) && in_array($priceOrigin, $priceOrigins, true)
                && $amountValid && $dateValid && strlen($vatCategory) <= 40 && strlen($supplierName) <= 160
                && strlen($restrictions) <= 4000 && ($priceType === 'base_purchase' || $supplierName === '')) {
                $begun = (bool) db_query_params('company_products.add_price.begin', 'BEGIN');
                $transactionOpen = $begun;
                $closed = $begun && (bool) db_query_params(
                    'company_products.close_previous_price',
                    'UPDATE dt_company_product_prices SET is_active=FALSE,
                        valid_until=GREATEST(valid_from, $4::DATE - 1)
                     WHERE company_id=$1 AND company_product_id=$2 AND price_type=$3
                       AND lower(supplier_name)=lower($5) AND is_active',
                    [$companyId, $postedProductId, $priceType, $validFrom, $supplierName]
                );
                $inserted = $closed && (bool) db_query_params(
                    'company_products.add_price',
                    'INSERT INTO dt_company_product_prices (
                        company_id, company_product_id, cnk, price_type, amount, vat_category, price_origin,
                        supplier_name, legal_restrictions, valid_from, created_by_user_code
                     ) SELECT $1, cp.id, cp.cnk, $3, $4::NUMERIC, $5, $6, $7, $8, $9::DATE, $10
                       FROM ct_company_products cp WHERE cp.company_id=$1 AND cp.id=$2',
                    [$companyId, $postedProductId, $priceType, $amount, $vatCategory, $priceOrigin, $supplierName, $restrictions, $validFrom, $userCode]
                );
                $committed = $inserted && (bool) db_query_params('company_products.add_price.commit', 'COMMIT');
                $transactionOpen = false;
                if (!$committed && $begun) {
                    db_query_params('company_products.add_price.rollback', 'ROLLBACK');
                }
                $postResult = $committed ? 'saved' : 'failed';
            }
        } elseif ($postedProductId > 0 && $action === 'end_price') {
            $priceId = (int) ($_POST['price_id'] ?? 0);
            $saved = db_query_params(
                'company_products.end_price',
                'UPDATE dt_company_product_prices SET is_active=FALSE,
                    valid_until=GREATEST(valid_from, CURRENT_DATE)
                 WHERE company_id=$1 AND company_product_id=$2 AND id=$3 AND is_active',
                [$companyId, $postedProductId, $priceId]
            );
            $postResult = $saved ? 'saved' : 'failed';
        }
    } catch (GrompilDatabaseQueryException $error) {
        if ($transactionOpen) {
            db_query_params('company_products.operation.rollback', 'ROLLBACK');
        }
        error_log('Company product operation failed: ' . $error->getMessage());
        $postResult = 'failed';
    }
    $redirectQuery = ['result' => $postResult];
    $redirectProductId = $postedProductId > 0 ? $postedProductId : $selectedId;
    if ($selectedId > 0 && $redirectProductId === 0) {
        $redirectProductId = $selectedId;
    }
    if ($redirectProductId > 0) {
        $redirectQuery['product_id'] = $redirectProductId;
        $redirectQuery['page'] = $currentPage;
        $redirectQuery['per_page'] = $perPage;
    }
    if ($query !== '') {
        $redirectQuery['q'] = $query;
    }
    redirect($productPageUrl . '?' . http_build_query($redirectQuery));
}

$catalogSql = grompil_company_product_catalog_union_sql(true);
$orderRollSuppliers = [];
if ($orderRoll) {
    $supplierResult = db_query_params(
        'company_products.order_roll_wholesalers',
        'SELECT company.id AS wholesaler_company_id, company.name, company.slug
         FROM bt_companies company
         JOIN ft_dd_varia classification ON classification.id=company.company_classification_id
         WHERE company.is_active AND company.id<>$1
           AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'
         ORDER BY lower(company.name), company.slug',
        [$companyId]
    );
    while ($supplierResult && $supplier = pg_fetch_assoc($supplierResult)) {
        $orderRollSuppliers[] = $supplier;
    }
}
$productCount = 0;
if (!$orderRoll) {
    $countResult = db_query_params(
        'company_products.count',
        'SELECT COUNT(*) AS product_count FROM ct_company_products WHERE company_id=$1 AND is_active'
            . ($isHouseSpecialtiesPage ? " AND cnk LIKE '09%'" : ''),
        [$companyId]
    );
    $productCount = (int) (($countResult ? pg_fetch_result($countResult, 0, 'product_count') : null) ?: 0);
    $totalPages = max(1, (int) ceil($productCount / $perPage));
    $currentPage = min($currentPage, $totalPages);
}
$startIndex = ($currentPage - 1) * $perPage;
$productResult = db_query_params(
    'company_products.list',
    "SELECT cp.id, cp.cnk,
            COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), '') AS description,
            COALESCE(catalog.package_display, '') AS package_display,
            COALESCE(stock.current_stock, 0) AS current_stock
            " . ($orderRoll ? '' : ", pending_order.order_number, pending_order.quantity_ordered,
                    pending_order.wholesaler_name, pending_order.placed_at") . "
            " . ($orderRoll ? ", GREATEST(COALESCE(NULLIF(settings.order_quantity, 0),
                    GREATEST(COALESCE(settings.reorder_threshold, 0) - COALESCE(stock.current_stock, 0), 1)), 1)::BIGINT AS order_quantity,
                    COALESCE(company_ap.amount, catalog_price.ap)::TEXT AS purchase_ap,
                    COALESCE(NULLIF(company_ap.vat_category, ''), catalog_price.btw_code, '') AS btw_code,
                    settings.preferred_wholesaler_company_id::TEXT AS preferred_wholesaler_company_id" : '') . "
     FROM ct_company_products cp
     LEFT JOIN ({$catalogSql}) catalog ON catalog.cnk=cp.cnk
     LEFT JOIN LATERAL (
         SELECT SUM(quantity_delta) AS current_stock
         FROM st_company_product_stock_movements movement
         WHERE movement.company_id=cp.company_id AND movement.company_product_id=cp.id
     ) stock ON TRUE
     LEFT JOIN dt_company_product_stock_settings settings
       ON settings.company_id=cp.company_id AND settings.company_product_id=cp.id
     " . ($orderRoll ? '' : "LEFT JOIN LATERAL (
         SELECT ordered_line.quantity_ordered::TEXT AS quantity_ordered,
                open_order.order_number,
                wholesaler.name AS wholesaler_name,
                COALESCE(open_order.sent_at, open_order.ordered_at, open_order.created_at)::TEXT AS placed_at
         FROM dt_purchase_order_lines ordered_line
         JOIN ct_purchase_orders open_order
           ON open_order.company_id=ordered_line.company_id
          AND open_order.id=ordered_line.purchase_order_id
         JOIN bt_companies wholesaler ON wholesaler.id=open_order.wholesaler_company_id
         WHERE ordered_line.company_id=cp.company_id
           AND ordered_line.company_product_id=cp.id
           AND open_order.order_status IN ('sent', 'partially_received')
         ORDER BY COALESCE(open_order.sent_at, open_order.ordered_at, open_order.created_at) DESC,
                  open_order.id DESC, ordered_line.id DESC
         LIMIT 1
     ) pending_order ON TRUE") . "
     " . ($orderRoll ? "LEFT JOIN LATERAL (
         SELECT amount, vat_category
         FROM dt_company_product_prices
         WHERE company_id=cp.company_id AND company_product_id=cp.id
           AND price_type='base_purchase' AND is_active AND valid_from <= CURRENT_DATE
           AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
         ORDER BY valid_from DESC, id DESC LIMIT 1
     ) company_ap ON TRUE
     LEFT JOIN LATERAL (
         SELECT ap, btw_code
         FROM dt_company_product_prices
         WHERE cnk=cp.cnk AND price_type='catalog_info' AND is_active
           AND (company_id=cp.company_id OR company_id IS NULL)
           AND valid_from <= CURRENT_DATE
           AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)
         ORDER BY CASE WHEN company_id=cp.company_id THEN 0 ELSE 1 END,
                  valid_from DESC, id DESC
         LIMIT 1
     ) catalog_price ON TRUE" : '') . "
     WHERE cp.company_id=$1 AND cp.is_active
       " . ($isHouseSpecialtiesPage ? "AND cp.cnk LIKE '09%'" : '') . "
       AND (NOT $2::BOOLEAN OR (
            COALESCE(stock.current_stock, 0) <= COALESCE(settings.reorder_threshold, 0)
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
       ))
     ORDER BY lower(COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), cp.cnk)), cp.cnk"
        . ($orderRoll ? '' : ' LIMIT $3 OFFSET $4'),
    $orderRoll ? [$companyId, 'true'] : [$companyId, 'false', $perPage, $startIndex]
);
$companyProducts = [];
while ($productResult && $row = pg_fetch_assoc($productResult)) {
    $companyProducts[] = $row;
}
$orderTotalsByVat = [];
$orderTotal = 0.0;
$orderTotalAvailable = true;
if ($orderRoll) {
    foreach ($companyProducts as $product) {
        $vatCode = trim((string) ($product['btw_code'] ?? ''));
        $vatCode = $vatCode !== '' ? $vatCode : '—';
        $price = trim((string) ($product['purchase_ap'] ?? ''));
        if (!isset($orderTotalsByVat[$vatCode])) {
            $orderTotalsByVat[$vatCode] = ['amount' => 0.0, 'available' => true];
        }
        if ($price === '' || !is_numeric($price)) {
            $orderTotalsByVat[$vatCode]['available'] = false;
            $orderTotalAvailable = false;
            continue;
        }
        $lineTotal = (float) $price * (int) ($product['order_quantity'] ?? 0);
        $orderTotalsByVat[$vatCode]['amount'] += $lineTotal;
        $orderTotal += $lineTotal;
    }
    uksort($orderTotalsByVat, static function (string|int $left, string|int $right): int {
        $left = (string) $left;
        $right = (string) $right;
        if (is_numeric($left) && is_numeric($right)) {
            return (float) $left <=> (float) $right;
        }
        return strnatcasecmp($left, $right);
    });
}
$formatOrderAmount = static fn(float $amount): string => grompil_format_price($amount);
$orderTotalsSummaryHtml = '';
if ($orderRoll) {
    $vatTotals = [];
    foreach ($orderTotalsByVat as $vatCode => $vatTotal) {
        $vatAmount = $vatTotal['available'] ? $formatOrderAmount((float) $vatTotal['amount']) : '—';
        $vatTotals[] = e((string) $vatCode) . ': ' . e($vatAmount);
    }
    $orderTotalsSummaryHtml = '<div class="small d-flex align-items-center gap-3 flex-wrap justify-content-end" data-order-totals>'
        . ($vatTotals !== [] ? '<span>' . implode(' - ', $vatTotals) . '</span>' : '')
        . '<strong>' . e(fn_t('company_products_order_total_label')) . ': '
        . e($orderTotalAvailable ? $formatOrderAmount($orderTotal) : '—') . '</strong></div>';
}
$orderRollCardsHtml = '';
if ($orderRoll) {
    $orderRollCardSuppliers = array_merge(
        [['wholesaler_company_id' => 'null', 'name' => fn_t('company_products_order_wholesaler_null'), 'slug' => '']],
        $orderRollSuppliers
    );
    foreach ($orderRollCardSuppliers as $supplier) {
        $supplierId = (string) $supplier['wholesaler_company_id'];
        $matchedProducts = [];
        $supplierTotal = 0.0;
        $supplierTotalAvailable = true;
        $supplierPricedLineCount = 0;
        $supplierProductCount = 0;
        foreach ($companyProducts as $product) {
            $preferredId = trim((string) ($product['preferred_wholesaler_company_id'] ?? ''));
            if (($supplierId === 'null' && $preferredId !== '')
                || ($supplierId !== 'null' && $preferredId !== $supplierId)) {
                continue;
            }
            $matchedProducts[] = $product;
            $supplierProductCount += (int) ($product['order_quantity'] ?? 0);
            $price = trim((string) ($product['purchase_ap'] ?? ''));
            if ($price === '' || !is_numeric($price)) {
                $supplierTotalAvailable = false;
                continue;
            }
            $supplierTotal += (float) $price * (int) ($product['order_quantity'] ?? 0);
            $supplierPricedLineCount++;
        }
        if ($matchedProducts === []) {
            continue;
        }
        $displayTotal = $supplierTotalAvailable ? $formatOrderAmount($supplierTotal)
            : '* ' . ($supplierPricedLineCount > 0 ? $formatOrderAmount($supplierTotal) : '—');
        $totalHelp = $supplierTotalAvailable ? '' : ' title="' . e(fn_t('company_purchase_orders_partial_total_help')) . '"';
        $orderRollCardsHtml .= '<section class="card shadow-sm mb-2"><div class="card-body"><div class="row g-2 align-items-center">'
            . '<div class="col-md-4"><h2 class="h5 mb-0">' . e((string) $supplier['name']) . '</h2>' . ((string) $supplier['slug'] !== '' ? '<span class="text-secondary small">' . e((string) $supplier['slug']) . '</span>' : '') . '</div>'
            . '<div class="col-md-2"><span class="text-secondary">' . e(fn_t('company_products_order_lines')) . ':</span> <strong>' . count($matchedProducts) . '</strong></div>'
            . '<div class="col-md-2"><span class="text-secondary">' . e(fn_t('company_products_order_products')) . ':</span> <strong>' . $supplierProductCount . '</strong></div>'
            . '<div class="col-md-3 text-md-end"><strong' . $totalHelp . '>' . e(fn_t('company_products_order_total_label')) . ': ' . e($displayTotal) . '</strong></div>'
            . '<div class="col-md-1 text-md-end"><button class="btn btn-sm btn-outline-primary p-1 d-inline-flex align-items-center" type="button" data-order-roll-details data-wholesaler-id="' . e($supplierId) . '" data-wholesaler-name="' . e((string) $supplier['name']) . '" title="' . e(fn_t('company_purchase_orders_details')) . '" aria-label="' . e(fn_t('company_purchase_orders_details') . ' · ' . $supplier['name']) . '"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.5 8s2.35-4 6.5-4 6.5 4 6.5 4-2.35 4-6.5 4-6.5-4-6.5-4Z" stroke="currentColor" stroke-width="1.3"/><circle cx="8" cy="8" r="1.8" stroke="currentColor" stroke-width="1.3"/></svg></button></div>'
            . '</div></div></section>';
    }
    if ($orderRollCardsHtml === '') {
        $orderRollCardsHtml = '<div class="text-center text-secondary py-4">' . e(fn_t('company_products_order_roll_empty')) . '</div>';
    }
}
$selectedProduct = null;
if ($selectedId > 0) {
    $selectedResult = db_query_params(
        'company_products.selected',
        "SELECT cp.id, cp.cnk,
                COALESCE(NULLIF(catalog.description, ''), NULLIF(cp.description, ''), '') AS description,
                COALESCE(catalog.package_display, '') AS package_display,
                COALESCE(stock.current_stock, 0) AS current_stock,
                ROUND(COALESCE(settings.minimum_stock, 0)) AS minimum_stock,
                ROUND(COALESCE(settings.reorder_threshold, 0)) AS reorder_threshold,
                ROUND(COALESCE(settings.order_quantity, 0)) AS order_quantity,
                COALESCE(settings.preferred_supplier, '') AS preferred_supplier,
                COALESCE(settings.preferred_wholesaler_company_id, 0)::TEXT AS preferred_wholesaler_company_id
         FROM ct_company_products cp
         LEFT JOIN ({$catalogSql}) catalog ON catalog.cnk=cp.cnk
         LEFT JOIN dt_company_product_stock_settings settings
           ON settings.company_id=cp.company_id AND settings.company_product_id=cp.id
         LEFT JOIN LATERAL (
             SELECT SUM(quantity_delta) AS current_stock
             FROM st_company_product_stock_movements movement
             WHERE movement.company_id=cp.company_id AND movement.company_product_id=cp.id
         ) stock ON TRUE
         WHERE cp.company_id=$1 AND cp.id=$2 AND cp.is_active
           " . ($isHouseSpecialtiesPage ? "AND cp.cnk LIKE '09%'" : '') . "",
        [$companyId, $selectedId]
    );
    $selectedProduct = $selectedResult ? pg_fetch_assoc($selectedResult) : false;
    if ($selectedProduct) {
        $catalogInfo = grompil_company_product_catalog_info($companyId, (string) $selectedProduct['cnk']);
        $selectedProduct['code_vvd'] = (string) ($catalogInfo['code_vvd'] ?? '');
    }
    if (!$selectedProduct) {
        $selectedId = 0;
    }
}

$catalogMatches = [];
$catalogError = false;
if ($query !== '') {
    try {
        $catalogMatches = grompil_company_product_catalog_search($query);
        if ($isHouseSpecialtiesPage) {
            $catalogMatches = array_values(array_filter($catalogMatches, static fn(array $match): bool => str_starts_with((string) $match['cnk'], '09')));
        }
    } catch (GrompilDatabaseQueryException $error) {
        error_log('Company product catalog search failed: ' . $error->getMessage());
        $catalogError = true;
    }
}

$feedbackHtml = $feedbackKey === '' ? '' : '<div class="alert ' . (in_array($feedbackKey, ['company_products_saved', 'company_products_order_sent'], true) ? 'alert-success' : 'alert-danger') . '" role="status">' . e(fn_t($feedbackKey)) . '</div>';
if ($catalogError) {
    $feedbackHtml .= '<div class="alert alert-warning" role="status">' . e(fn_t('company_products_catalog_unavailable')) . '</div>';
}
$csrf = csrf_field();
$totalPages = max(1, (int) ceil($productCount / $perPage));
$currentPage = min($currentPage, $totalPages);
$startIndex = ($currentPage - 1) * $perPage;
$productPaginationHtml = '';
$productPaginationBottomHtml = '';
if (!$orderRoll) {
    $startProduct = $productCount === 0 ? 0 : $startIndex + 1;
    $endProduct = min($productCount, $startIndex + $perPage);
    $countLabel = str_replace(
        ['{start}', '{end}', '{total}'],
        [(string) $startProduct, (string) $endProduct, (string) $productCount],
        fn_t('dispensing_history_count')
    );
    $pageLink = static function (int $page) use ($query, $perPage, $productPageUrl): string {
        return $productPageUrl . '?' . http_build_query(['q' => $query, 'page' => $page, 'per_page' => $perPage]);
    };
    $paginationLinks = '';
    foreach ([
        [1, fn_t('dispensing_history_first'), $currentPage === 1],
        [max(1, $currentPage - 1), fn_t('dispensing_history_previous'), $currentPage === 1],
        [min($totalPages, $currentPage + 1), fn_t('dispensing_history_next'), $currentPage >= $totalPages],
        [$totalPages, fn_t('dispensing_history_last'), $currentPage >= $totalPages],
    ] as [$targetPage, $label, $disabled]) {
        $paginationLinks .= '<li class="page-item' . ($disabled ? ' disabled' : '') . '"><a class="page-link" href="' . e($pageLink($targetPage)) . '"' . ($disabled ? ' aria-disabled="true" tabindex="-1"' : '') . '>' . e($label) . '</a></li>';
    }
    $paginationNav = '<nav aria-label="' . e(fn_t('dispensing_history_pagination')) . '"><ul class="pagination pagination-sm mb-0">' . $paginationLinks . '</ul></nav>';
    $perPageForm = '<form method="get" action="' . e($productPageUrl) . '" class="d-flex align-items-center gap-2" data-company-products-per-page-form><input id=field-215994 type="hidden" name="q" value="' . e($query) . '"><input id=field-244199 type="hidden" name="page" value="1"><label class="small text-secondary text-nowrap" for="company-products-per-page-top">' . e(fn_t('dispensing_history_per_page')) . '</label><select class="form-select form-select-sm" id="company-products-per-page-top" name="per_page" data-company-products-per-page>';
    foreach ($perPageOptions as $option) {
        $perPageForm .= '<option value="' . $option . '"' . ($option === $perPage ? ' selected' : '') . '>' . $option . '</option>';
    }
    $perPageForm .= '</select></form>';
    $productPaginationHtml = '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-2"><span class="small text-secondary">' . e($countLabel) . '</span><div class="d-flex align-items-center flex-wrap gap-3">' . $perPageForm . $paginationNav . '</div></div>';
    $productPaginationBottomHtml = str_replace('company-products-per-page-top', 'company-products-per-page-bottom', $productPaginationHtml);
}
$productRowsHtml = '';
foreach ($companyProducts as $product) {
    $active = (int) $product['id'] === $selectedId;
    $pendingOrderTooltip = '';
    if (trim((string) ($product['order_number'] ?? '')) !== ''
        && trim((string) ($product['wholesaler_name'] ?? '')) !== '') {
        $placedAt = strtotime((string) ($product['placed_at'] ?? ''));
        $pendingOrderTooltip = strtr(fn_t('dispense_pending_order_tooltip'), [
            '{quantity}' => (string) ($product['quantity_ordered'] ?? ''),
            '{order_number}' => (string) $product['order_number'],
            '{wholesaler}' => (string) $product['wholesaler_name'],
            '{date}' => $placedAt !== false ? date('d-m-Y', $placedAt) : '',
            '{time}' => $placedAt !== false ? date('H:i', $placedAt) : '',
        ]);
    }
    $pendingOrderIndicator = $pendingOrderTooltip === '' ? ''
        : '<span class="company-product-order-indicator" role="img" title="' . e($pendingOrderTooltip) . '" aria-label="' . e($pendingOrderTooltip) . '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 16 16" aria-hidden="true"><path d="m8 1.5 6 3.1v6.8l-6 3.1-6-3.1V4.6L8 1.5Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/><path d="M2.2 4.7 8 7.8l5.8-3.1M8 7.8v6.3M5.2 3l5.9 3.1" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
    $manageUrl = $productPageUrl . '?' . http_build_query([
        'product_id' => (int) $product['id'], 'q' => $query, 'page' => $currentPage, 'per_page' => $perPage,
    ]);
    $productRowsHtml .= '<tr' . ($active ? ' class="table-primary"' : '') . '><td><code>' . e((string) $product['cnk']) . '</code></td>'
        . '<td>' . e((string) ($product['description'] ?: '—')) . '</td><td>' . e((string) ($product['package_display'] ?: '—')) . '</td><td class="text-end"><span class="d-inline-flex align-items-center justify-content-end">' . e((string) $product['current_stock']) . $pendingOrderIndicator . '</span></td>'
        . ($orderRoll ? '<td class="text-end text-nowrap"><span class="price-amount">' . e(is_numeric($product['purchase_ap'] ?? null) ? $formatOrderAmount((float) $product['purchase_ap']) : '—') . '</span></td><td>' . e((string) (($product['btw_code'] ?? '') !== '' ? $product['btw_code'] : '—')) . '</td>' : '')
        . ($orderRoll ? '' : '<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="' . e($manageUrl) . '">' . e(fn_t('company_products_manage')) . '</a></td>') . '</tr>';
}
if ($productRowsHtml === '') {
    $emptyKey = $orderRoll ? 'company_products_order_roll_empty' : 'company_products_empty';
    $productRowsHtml = '<tr><td colspan="' . ($orderRoll ? '6' : '5') . '" class="text-center text-secondary py-3">' . e(fn_t($emptyKey)) . '</td></tr>';
}

$catalogRowsHtml = '';
$listedCnks = [];
if ($catalogMatches !== []) {
    $listedCnkResult = db_query_params(
        'company_products.listed_cnks',
        'SELECT cnk FROM ct_company_products WHERE company_id=$1 AND is_active',
        [$companyId]
    );
    while ($listedCnkResult && $listedCnk = pg_fetch_assoc($listedCnkResult)) {
        $listedCnks[] = (string) $listedCnk['cnk'];
    }
}
foreach ($catalogMatches as $match) {
    $alreadyAdded = in_array($match['cnk'], $listedCnks, true);
    $catalogRowsHtml .= '<tr><td><code>' . e($match['cnk']) . '</code></td><td>' . e($match['description'] ?: '—') . '</td><td>' . e($match['package_display'] ?: '—') . '</td><td class="text-end">';
    if ($alreadyAdded) {
        $catalogRowsHtml .= '<span class="badge text-bg-secondary">' . e(fn_t('company_products_already_managed')) . '</span>';
    } else {
        $catalogRowsHtml .= '<form method="post" action="' . e($productPageUrl) . '?q=' . rawurlencode($query) . '">' . $csrf
            . '<input id=field-558704 type="hidden" name="action" value="add_product"><input id=field-935775 type="hidden" name="cnk" value="' . e($match['cnk']) . '">'
            . '<input id=field-155940 type="hidden" name="description" value="' . e($match['description']) . '">'
            . '<button class="btn btn-sm btn-outline-primary" type="submit">' . e(fn_t('company_products_add')) . '</button></form>';
    }
    $catalogRowsHtml .= '</td></tr>';
}
$catalogSearchHtml = '<section class="card shadow-sm mb-4"><div class="card-body"><h2 class="h5">' . e(fn_t('company_products_catalog_search')) . '</h2>'
    . '<form method="get" action="' . e($productPageUrl) . '" class="row g-2 align-items-end" data-company-product-search-form data-search-url="' . e($productPageUrl) . '" data-no-results="' . e(fn_t('company_products_no_catalog_results')) . '" data-search-unavailable="' . e(fn_t('company_products_catalog_unavailable')) . '" data-add-label="' . e(fn_t('company_products_add')) . '"><div class="col-md-9 position-relative"><label class="form-label" for="company-product-query">'
    . e(fn_t('company_products_search_label')) . '</label><input class="form-control" id="company-product-query" name="q" value="' . e($query) . '" maxlength="160" placeholder="'
    . e(fn_t('company_products_search_placeholder')) . '" autocomplete="off" aria-autocomplete="list" aria-haspopup="listbox" aria-controls="company-product-suggestions" aria-expanded="false" data-company-product-search-input><div id="company-product-suggestions" class="address-suggestions company-product-suggestions list-group d-none" role="listbox" aria-label="' . e(fn_t('company_products_search_label')) . '" data-company-product-suggestions></div></div><div class="col-md-3"><button class="btn btn-outline-primary w-100" type="submit">' . e(fn_t('company_products_search')) . '</button></div></form>'
    . '<form method="post" action="' . e($productPageUrl) . '" class="d-none" data-company-product-add-form>' . $csrf . '<input id=field-134259 type="hidden" name="action" value="add_product"><input id=field-617917 type="hidden" name="cnk"><input id=field-585374 type="hidden" name="description"><input id=field-698480 type="hidden" name="q" value="' . e($query) . '"></form>';
if ($catalogMatches !== []) {
    $catalogSearchHtml .= '<div class="table-responsive mt-3"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>CNK</th><th>'
        . e(fn_t('company_products_description')) . '</th><th>' . e(fn_t('company_products_packaging')) . '</th><th></th></tr></thead><tbody>' . $catalogRowsHtml . '</tbody></table></div>';
} elseif ($query !== '' && !$catalogError) {
    $catalogSearchHtml .= '<p class="text-secondary mt-3 mb-0">' . e(fn_t('company_products_no_catalog_results')) . '</p>';
}
$catalogSearchHtml .= '<details class="mt-3"><summary>' . e(fn_t('company_products_manual_add')) . '</summary><form method="post" action="' . e($productPageUrl) . '" class="row g-2 mt-1">'
    . $csrf . '<input id=field-619530 type="hidden" name="action" value="add_product"><div class="col-md-3"><label class="form-label" for="manual-product-cnk">CNK</label>'
    . '<input class="form-control" id="manual-product-cnk" name="cnk" inputmode="numeric" pattern="' . ($isHouseSpecialtiesPage ? '09[0-9]{5}' : '[0-9]{7}') . '" maxlength="7" required></div><div class="col-md-7"><label class="form-label" for="manual-product-description">'
    . e(fn_t('company_products_description')) . '</label><input class="form-control" id="manual-product-description" name="description" maxlength="500" required></div><div class="col-md-2 d-flex align-items-end">'
    . '<button class="btn btn-primary w-100" type="submit">' . e(fn_t('company_products_add')) . '</button></div></form></details></div></section>';
if ($orderRoll) {
    $catalogSearchHtml = '';
}
$orderRollActionHtml = '';
if ($orderRoll) {
    $orderRollActionHtml = '<div class="d-flex align-items-center gap-2 flex-wrap">';
    if ($canManageProducts) {
        $orderRollActionHtml .= ' <a class="btn btn-sm btn-outline-secondary" href="' . e(fn_appBaseHref() . 'company-wholesalers.php') . '">'
            . e(fn_t('company_wholesalers_manage')) . '</a>';
    }
    $orderRollActionHtml .= '</div>';
}
$orderRollLinkHtml = $canManageProducts
    ? '<a class="btn btn-sm btn-outline-primary" href="' . e($productPageUrl) . ($orderRoll ? '' : '?order_roll=1') . '">'
        . e(fn_t($orderRoll ? 'company_products_all_stock' : 'company_products_order_roll')) . '</a>'
    : '';

$detailsHtml = '';
if ($orderRoll) {
    $orderRollWholesalerOptions = '<option value="">' . e(fn_t('company_wholesalers_select')) . '</option>';
    foreach ($orderRollSuppliers as $supplier) {
        $orderRollWholesalerOptions .= '<option value="' . (int) $supplier['wholesaler_company_id'] . '">' . e((string) $supplier['name'] . ' · ' . (string) $supplier['slug']) . '</option>';
    }
    $detailsHtml = '<div class="modal fade" id="orderRollDetailsModal" tabindex="-1" aria-labelledby="orderRollDetailsTitle" aria-hidden="true" data-order-roll-modal data-endpoint="' . e(fn_appBaseHref() . 'company-products.php') . '" data-loading="' . e(fn_t('company_purchase_orders_loading')) . '" data-error="' . e(fn_t('company_purchase_orders_load_error')) . '" data-empty="' . e(fn_t('company_purchase_orders_no_lines')) . '" data-no-match="' . e(fn_t('company_purchase_orders_no_match')) . '" data-total-label="' . e(fn_t('company_purchase_orders_total')) . '" data-partial-total-help="' . e(fn_t('company_purchase_orders_partial_total_help')) . '" data-lines-label="' . e(fn_t('company_products_order_lines')) . '" data-products-label="' . e(fn_t('company_products_order_products')) . '" data-wholesaler-label="' . e(fn_t('company_products_order_wholesaler_label')) . '">'
        . '<div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">'
        . '<div class="modal-header align-items-start"><div class="flex-grow-1 pe-3"><h2 class="modal-title fs-5" id="orderRollDetailsTitle" data-order-roll-title>' . e(fn_t('company_purchase_orders_details')) . '</h2><div class="small text-secondary" data-order-roll-meta></div><div class="d-flex justify-content-end align-items-center flex-wrap gap-3 mt-2"><span class="small" data-order-roll-counts></span><span class="small" data-order-roll-vat-totals></span><strong class="small" data-order-roll-total></strong></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div>'
        . '<div class="modal-body"><div class="mb-3 d-none" data-order-roll-target-wholesaler-wrap><label class="form-label" for="order-roll-target-wholesaler">' . e(fn_t('company_products_order_wholesaler_label')) . '</label><select class="form-select" id="order-roll-target-wholesaler" data-order-roll-target-wholesaler>' . $orderRollWholesalerOptions . '</select></div><label class="form-label" for="order-roll-line-search">' . e(fn_t('company_purchase_orders_search')) . '</label><input class="form-control mb-3" id="order-roll-line-search" type="search" autocomplete="off" data-order-roll-search placeholder="' . e(fn_t('company_purchase_orders_search_placeholder')) . '"><div class="small text-secondary mb-2" role="status" aria-live="polite" data-order-roll-feedback></div><div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>CNK</th><th>' . e(fn_t('company_products_description')) . '</th><th class="text-end">' . e(fn_t('company_products_current_stock')) . '</th><th class="text-end">' . e(fn_t('company_products_order_products')) . '</th><th class="text-end">' . e(fn_t('company_purchase_orders_unit_price')) . '</th><th>' . e(fn_t('company_purchase_orders_vat')) . '</th></tr></thead><tbody data-order-roll-lines></tbody></table></div></div>'
        . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . e(fn_t('close')) . '</button><button type="button" class="btn btn-primary" data-order-roll-forward>' . e(fn_t('company_products_order_forward')) . '</button></div></div></div></div>';
    $detailsHtml .= '<div class="modal fade" id="orderForwardModal" tabindex="-1" aria-labelledby="orderForwardTitle" aria-hidden="true" data-order-forward-modal><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="orderForwardTitle">' . e(fn_t('company_products_order_forward')) . '</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div>'
        . '<div data-order-step="method"><div class="modal-body bg-body-tertiary"><p>' . e(fn_t('company_products_order_method_prompt')) . '</p><div class="d-grid gap-2"><button class="btn btn-outline-primary" type="button" data-order-method-choice="manual">' . e(fn_t('company_products_order_method_manual')) . '</button><button class="btn btn-outline-secondary" type="button" disabled aria-disabled="true">' . e(fn_t('company_products_order_method_internet')) . '</button></div></div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">' . e(fn_t('cancel')) . '</button></div></div>'
        . '<div data-order-step="confirm" hidden><form method="post" action="' . e(fn_appBaseHref() . 'company-purchase-order-create.php') . '" data-order-forward-form><div class="modal-body bg-body-tertiary">' . csrf_field() . '<input id=field-214108 type="hidden" name="wholesaler_company_id" value=""><input id=field-248451 type="hidden" name="order_roll_scope" value="preferred"><input id=field-990129 type="hidden" name="order_method" value="manual"><p>' . e(fn_t('company_products_order_confirm_prompt')) . '</p><strong data-order-confirm-wholesaler></strong></div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">' . e(fn_t('cancel')) . '</button><button class="btn btn-primary" type="submit">' . e(fn_t('company_products_order_confirm')) . '</button></div></form></div></div></div></div>'
        . '<script src="' . e(fn_appBaseHref() . 'assets/company-order-roll.js?v=' . rawurlencode(fn_appVersion())) . '" defer></script>'
        . '<script src="' . e(fn_appBaseHref() . 'assets/company-order-forward.js?v=' . rawurlencode(fn_appVersion())) . '" defer></script>';
}
if ($selectedProduct && !$orderRoll) {
    $productId = (int) $selectedProduct['id'];
    $productActionUrl = $productPageUrl . '?' . http_build_query([
        'product_id' => $productId, 'q' => $query, 'page' => $currentPage, 'per_page' => $perPage,
    ]);
    $settingsForm = '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold">' . e(fn_t('company_products_stock_settings')) . '</div><div class="card-body bg-body-tertiary">'
        . '<p class="text-secondary">' . e(fn_t('company_products_stock_settings_help')) . '</p><form method="post" action="' . e($productActionUrl) . '">' . $csrf
        . '<input id=field-691998 type="hidden" name="action" value="save_stock_settings"><input id=field-689922 type="hidden" name="product_id" value="' . $productId . '"><div class="row g-3 align-items-end">';
    foreach ([
        'minimum_stock' => 'company_products_minimum_stock',
        'reorder_threshold' => 'company_products_reorder_threshold',
        'order_quantity' => 'company_products_order_quantity',
    ] as $field => $labelKey) {
        $settingsForm .= '<div class="col-6 col-sm-2"><label class="form-label" for="product-' . $field . '">' . e(fn_t($labelKey)) . '</label><input class="form-control" style="max-width:6.5rem" id="product-' . $field . '" name="' . $field . '" type="number" min="0" step="1" value="' . e((string) $selectedProduct[$field]) . '"></div>';
    }
    $settingsForm .= '<div class="col-6 col-sm-3"><label class="form-label" for="product-vvd">' . e(fn_t('company_products_expiry_date')) . '</label><input class="form-control" id="product-vvd" name="vvd" type="date" value="' . e((string) $selectedProduct['code_vvd']) . '"></div>';
    if ($isHouseSpecialtiesPage) {
        $settingsForm .= '<div class="col-md-5"><label class="form-label" for="product-supplier">' . e(fn_t('company_products_preferred_supplier')) . '</label><input class="form-control" id="product-supplier" value="' . e((string) ($company['name'] ?? '')) . '" readonly></div>';
    } else {
        $wholesalerResult = db_query_params(
            'company_products.selected_wholesaler_options',
            'SELECT relation.wholesaler_company_id, wholesaler.name, wholesaler.slug
             FROM ct_company_wholesalers relation
             JOIN bt_companies wholesaler ON wholesaler.id=relation.wholesaler_company_id
             JOIN ft_dd_varia classification ON classification.id=wholesaler.company_classification_id
             WHERE relation.company_id=$1 AND relation.is_active AND wholesaler.is_active
               AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'
             ORDER BY lower(wholesaler.name), wholesaler.slug',
            [$companyId]
        );
        $wholesalerOptions = '';
        $wholesalerSearchValue = '';
        while ($wholesalerResult && $wholesaler = pg_fetch_assoc($wholesalerResult)) {
            $wholesalerId = (string) $wholesaler['wholesaler_company_id'];
            $wholesalerLabel = (string) $wholesaler['name'] . ' · ' . (string) $wholesaler['slug'];
            $wholesalerOptions .= '<option value="' . e($wholesalerLabel) . '" data-company-id="' . (int) $wholesalerId . '"></option>';
            if ($wholesalerId === (string) $selectedProduct['preferred_wholesaler_company_id']) {
                $wholesalerSearchValue = $wholesalerLabel;
            }
        }
        $settingsForm .= '<div class="col-md-4"><label class="form-label" for="product-wholesaler">' . e(fn_t('company_products_preferred_supplier')) . '</label><input class="form-control" id="product-wholesaler" type="search" list="product-wholesaler-options" autocomplete="off" value="' . e($wholesalerSearchValue) . '" data-company-wholesaler-search><datalist id="product-wholesaler-options">' . $wholesalerOptions . '</datalist><input type="hidden" name="preferred_wholesaler_company_id" value="' . e((string) $selectedProduct['preferred_wholesaler_company_id']) . '" data-company-wholesaler-id></div>'
            . '<div class="col-auto"><button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#productWholesalerManagerModal" aria-label="' . e(fn_t('company_wholesalers_add')) . '" title="' . e(fn_t('company_wholesalers_add')) . '">+</button></div>';
    }
    $settingsForm .= '<div class="col-auto"><button class="btn btn-primary" type="submit">' . e(fn_t('save')) . '</button></div></div></form></div></section>';
    if (!$isHouseSpecialtiesPage) {
        $detailsHtml .= '<div class="modal fade" id="productWholesalerManagerModal" tabindex="-1" aria-labelledby="productWholesalerManagerTitle" aria-hidden="true" data-company-wholesaler-manager-modal><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="productWholesalerManagerTitle">' . e(fn_t('company_wholesalers_title')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div><div class="modal-body p-0"><iframe title="' . e(fn_t('company_wholesalers_title')) . '" src="' . e(fn_appBaseHref() . 'company-wholesalers.php') . '" style="width:100%;height:70vh;border:0"></iframe></div></div></div></div>';
    }

    $locationResult = db_query_params('company_products.locations', 'SELECT location.id, location.location_code, location.description, COALESCE(SUM(movement.quantity_delta), 0) AS current_stock FROM dt_company_product_locations location LEFT JOIN st_company_product_stock_movements movement ON movement.company_id=location.company_id AND movement.company_product_id=location.company_product_id AND movement.location_id=location.id WHERE location.company_id=$1 AND location.company_product_id=$2 AND location.is_active GROUP BY location.id ORDER BY location.sort_order, lower(location.location_code), location.id', [$companyId, $productId]);
    $locationRows = '';
    while ($locationResult && $location = pg_fetch_assoc($locationResult)) {
        $locationRows .= '<tr><td><code>' . e((string) $location['location_code']) . '</code> <button class="btn btn-sm btn-outline-secondary p-1" type="button" data-location-overview="' . e((string) $location['location_code']) . '" title="' . e(fn_t('company_products_location_overview')) . '" aria-label="' . e(fn_t('company_products_location_overview')) . '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M1.5 8s2.35-4 6.5-4 6.5 4 6.5 4-2.35 4-6.5 4-6.5-4-6.5-4Z" stroke="currentColor" stroke-width="1.3"/><circle cx="8" cy="8" r="1.8" stroke="currentColor" stroke-width="1.3"/></svg></button></td><td>' . e((string) $location['description']) . '</td><td class="text-end">' . e((string) $location['current_stock']) . '</td><td class="text-end"><form method="post" action="' . e($productActionUrl) . '">' . $csrf
            . '<input id=field-381509 type="hidden" name="action" value="remove_location"><input id=field-776408 type="hidden" name="product_id" value="' . $productId . '"><input id=field-463307 type="hidden" name="location_id" value="' . (int) $location['id'] . '"><button class="btn btn-sm btn-outline-danger" type="submit">' . e(fn_t('company_products_remove')) . '</button></form></td></tr>';
    }
    if ($locationRows === '') {
        $locationRows = '<tr><td colspan="4" class="text-secondary">' . e(fn_t('company_products_no_locations')) . '</td></tr>';
    }
    $companyLocationResult = db_query_params(
        'company_products.company_location_code_options',
        'SELECT DISTINCT ON (lower(location_code)) location_code, description
         FROM dt_company_product_locations
         WHERE company_id=$1
         ORDER BY lower(location_code), description, location_code',
        [$companyId]
    );
    $locationCodeOptions = '';
    while ($companyLocationResult && $companyLocation = pg_fetch_assoc($companyLocationResult)) {
        $locationCodeOptions .= '<option value="' . e((string) $companyLocation['location_code']) . '" data-description="' . e((string) $companyLocation['description']) . '" label="' . e((string) $companyLocation['location_code'] . ($companyLocation['description'] !== '' ? ' · ' . $companyLocation['description'] : '')) . '"></option>';
    }
    $locationsHtml = '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold">' . e(fn_t('company_products_locations')) . '</div><div class="card-body bg-body-tertiary"><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>' . e(fn_t('company_products_location_code')) . '</th><th>' . e(fn_t('company_products_location_description')) . '</th><th class="text-end">' . e(fn_t('company_products_location_stock')) . '</th><th></th></tr></thead><tbody>' . $locationRows . '</tbody></table></div>'
        . '<form method="post" action="' . e($productActionUrl) . '" class="row g-2 align-items-end">' . $csrf . '<input id=field-428274 type="hidden" name="action" value="add_location"><input id=field-348442 type="hidden" name="product_id" value="' . $productId . '">'
        . '<div class="col-md-3"><label class="form-label" for="product-location-code">' . e(fn_t('company_products_location_code')) . '</label><input class="form-control" id="product-location-code" name="location_code" list="company-location-code-options" maxlength="80" required><datalist id="company-location-code-options">' . $locationCodeOptions . '</datalist></div>'
        . '<div class="col-md-5"><label class="form-label" for="product-location-description">' . e(fn_t('company_products_location_description')) . '</label><input class="form-control" id="product-location-description" name="location_description" maxlength="160"></div><div class="col-auto"><button class="btn btn-outline-primary" type="submit">' . e(fn_t('company_products_location_add')) . '</button></div>'
        . '<div class="col-auto"><button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#productLocationAddModal" title="' . e(fn_t('company_products_location_add')) . '" aria-label="' . e(fn_t('company_products_location_add')) . '">+</button></div></form></div></section>';
    $detailsHtml .= '<div class="modal fade" id="productLocationAddModal" tabindex="-1" aria-labelledby="productLocationAddTitle" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form method="post" action="' . e($productActionUrl) . '">' . $csrf . '<input id=field-723104 type="hidden" name="action" value="add_location"><input id=field-723105 type="hidden" name="product_id" value="' . $productId . '"><div class="modal-header"><h2 class="modal-title fs-5" id="productLocationAddTitle">' . e(fn_t('company_products_location_add')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div><div class="modal-body"><label class="form-label" for="new-location-code">' . e(fn_t('company_products_location_code')) . '</label><input class="form-control mb-3" id="new-location-code" name="location_code" maxlength="80" required><label class="form-label" for="new-location-description">' . e(fn_t('company_products_location_description')) . '</label><input class="form-control" id="new-location-description" name="location_description" maxlength="160"></div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">' . e(fn_t('cancel')) . '</button><button class="btn btn-primary" type="submit">' . e(fn_t('company_products_location_add')) . '</button></div></form></div></div></div>'
        . '<div class="modal fade" id="companyLocationOverviewModal" tabindex="-1" aria-labelledby="companyLocationOverviewTitle" aria-hidden="true" data-company-location-overview data-endpoint="' . e(fn_appBaseHref() . $productPageUrl) . '" data-loading="' . e(fn_t('company_purchase_orders_loading')) . '" data-empty="' . e(fn_t('company_products_location_overview_empty')) . '" data-error="' . e(fn_t('company_products_location_overview_error')) . '"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="companyLocationOverviewTitle" data-location-overview-title data-label="' . e(fn_t('company_products_location_overview')) . '">' . e(fn_t('company_products_location_overview')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div><div class="modal-body"><div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>CNK</th><th>' . e(fn_t('company_products_description')) . '</th><th class="text-end">' . e(fn_t('company_products_current_stock')) . '</th></tr></thead><tbody data-location-overview-rows></tbody></table></div><div class="small text-secondary mt-2" data-location-overview-feedback></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . e(fn_t('close')) . '</button></div></div></div></div>';

    $locationOptions = '<option value="0">' . e(fn_t('company_products_no_location')) . '</option>';
    $movementLocationResult = db_query_params('company_products.movement_location_options', 'SELECT id, location_code, description FROM dt_company_product_locations WHERE company_id=$1 AND company_product_id=$2 AND is_active ORDER BY sort_order, lower(location_code), id', [$companyId, $productId]);
    while ($movementLocationResult && $movementLocation = pg_fetch_assoc($movementLocationResult)) {
        $locationLabel = (string) $movementLocation['location_code'];
        if ($movementLocation['description'] !== '') {
            $locationLabel .= ' · ' . $movementLocation['description'];
        }
        $locationOptions .= '<option value="' . (int) $movementLocation['id'] . '">' . e($locationLabel) . '</option>';
    }
    $movementResult = db_query_params('company_products.movements', 'SELECT movement.movement_type, movement.quantity_delta, movement.note, movement.created_at, location.location_code FROM st_company_product_stock_movements movement LEFT JOIN dt_company_product_locations location ON location.company_id=movement.company_id AND location.company_product_id=movement.company_product_id AND location.id=movement.location_id WHERE movement.company_id=$1 AND movement.company_product_id=$2 ORDER BY movement.created_at DESC, movement.id DESC LIMIT 10', [$companyId, $productId]);
    $movementRows = '';
    while ($movementResult && $movement = pg_fetch_assoc($movementResult)) {
        $movementRows .= '<tr><td>' . e(date('Y-m-d H:i:s', strtotime((string) $movement['created_at']))) . '</td><td>' . e(fn_t('company_products_movement_' . $movement['movement_type'])) . '</td><td>' . e((string) ($movement['location_code'] ?: '—')) . '</td><td class="text-end">' . e((string) $movement['quantity_delta']) . '</td><td>' . e((string) $movement['note']) . '</td></tr>';
    }
    if ($movementRows === '') {
        $movementRows = '<tr><td colspan="5" class="text-secondary">' . e(fn_t('company_products_no_movements')) . '</td></tr>';
    }
    $movementHtml = '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold d-flex justify-content-between"><span>' . e(fn_t('company_products_stock_movements')) . '</span><span>' . e(fn_t('company_products_current_stock')) . ': <strong>' . e((string) $selectedProduct['current_stock']) . '</strong></span></div><div class="card-body bg-body-tertiary">'
        . '<form method="post" action="' . e($productActionUrl) . '" class="row g-2 align-items-end">' . $csrf . '<input id=field-141006 type="hidden" name="action" value="add_stock_movement"><input id=field-924551 type="hidden" name="product_id" value="' . $productId . '">'
        . '<div class="col-md-3"><label class="form-label" for="movement-type">' . e(fn_t('company_products_movement_type')) . '</label><select class="form-select" id="movement-type" name="movement_type">';
    foreach (['opening', 'receipt', 'dispense', 'return', 'correction'] as $movementType) {
        $movementHtml .= '<option value="' . $movementType . '">' . e(fn_t('company_products_movement_' . $movementType)) . '</option>';
    }
    $movementHtml .= '</select></div><div class="col-md-2"><label class="form-label" for="movement-location">' . e(fn_t('company_products_location_code')) . '</label><select class="form-select" id="movement-location" name="location_id">' . $locationOptions . '</select></div>'
        . '<div class="col-md-2"><label class="form-label" for="movement-quantity">' . e(fn_t('company_products_quantity')) . '</label><input class="form-control" id="movement-quantity" name="quantity" type="number" step="1" required></div>'
        . '<div class="col-md-3"><label class="form-label" for="movement-note">' . e(fn_t('company_products_note')) . '</label><input class="form-control" id="movement-note" name="movement_note" maxlength="500"></div><div class="col-md-2"><button class="btn btn-outline-primary w-100" type="submit">' . e(fn_t('company_products_movement_add')) . '</button></div></form>'
        . '<div class="table-responsive mt-3"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(fn_t('company_products_date')) . '</th><th>' . e(fn_t('company_products_movement_type')) . '</th><th>' . e(fn_t('company_products_location_code')) . '</th><th class="text-end">' . e(fn_t('company_products_quantity')) . '</th><th>' . e(fn_t('company_products_note')) . '</th></tr></thead><tbody>' . $movementRows . '</tbody></table></div></div></section>';

    $priceResult = db_query_params('company_products.prices', 'SELECT id, price_type, amount, currency_code, vat_category, price_origin, supplier_name, legal_restrictions, valid_from, valid_until, is_active FROM dt_company_product_prices WHERE company_id=$1 AND company_product_id=$2 ORDER BY is_active DESC, valid_from DESC, id DESC', [$companyId, $productId]);
    $priceRows = '';
    while ($price = $priceResult ? pg_fetch_assoc($priceResult) : false) {
        $priceRows .= '<tr><td>' . e(fn_t('company_products_price_' . $price['price_type'])) . '</td><td class="text-end"><span class="price-amount">' . e(grompil_format_price($price['amount'], (string) $price['currency_code'])) . '</span></td><td>' . e((string) $price['vat_category']) . '</td><td>' . e(fn_t('company_products_origin_' . $price['price_origin'])) . '</td><td>' . e((string) $price['supplier_name']) . '</td><td>' . e((string) $price['valid_from']) . ($price['valid_until'] ? ' – ' . e((string) $price['valid_until']) : '') . '</td><td>' . e($price['legal_restrictions']) . '</td><td>';
        if ($price['is_active'] === 't') {
            $priceRows .= '<form method="post" action="' . e($productActionUrl) . '">' . $csrf . '<input id=field-953088 type="hidden" name="action" value="end_price"><input id=field-608373 type="hidden" name="product_id" value="' . $productId . '"><input id=field-635016 type="hidden" name="price_id" value="' . (int) $price['id'] . '"><button class="btn btn-sm btn-outline-secondary" type="submit">' . e(fn_t('company_products_price_end')) . '</button></form>';
        } else {
            $priceRows .= e(fn_t('inactive'));
        }
        $priceRows .= '</td></tr>';
    }
    if ($priceRows === '') {
        $priceRows = '<tr><td colspan="8" class="text-secondary">' . e(fn_t('company_products_no_prices')) . '</td></tr>';
    }
    $pricesHtml = '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold">' . e(fn_t('company_products_prices')) . '</div><div class="card-body bg-body-tertiary"><p class="text-secondary">' . e(fn_t('company_products_prices_help')) . '</p>'
        . '<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>' . e(fn_t('company_products_price_type')) . '</th><th class="text-end">' . e(fn_t('company_products_amount')) . '</th><th>' . e(fn_t('company_products_vat_category')) . '</th><th>' . e(fn_t('company_products_price_origin')) . '</th><th>' . e(fn_t('company_products_supplier')) . '</th><th>' . e(fn_t('company_products_validity')) . '</th><th>' . e(fn_t('company_products_legal_restrictions')) . '</th><th></th></tr></thead><tbody>' . $priceRows . '</tbody></table></div>'
        . '<details class="mt-3"><summary>' . e(fn_t('company_products_price_add')) . '</summary><form method="post" action="' . e($productActionUrl) . '" class="row g-3 mt-1">' . $csrf . '<input id=field-716446 type="hidden" name="action" value="add_price"><input id=field-204404 type="hidden" name="product_id" value="' . $productId . '">'
        . '<div class="col-md-3"><label class="form-label" for="price-type">' . e(fn_t('company_products_price_type')) . '</label><select class="form-select" id="price-type" name="price_type">';
    foreach (['base_purchase', 'public', 'public_maximum', 'other'] as $priceType) {
        $pricesHtml .= '<option value="' . $priceType . '">' . e(fn_t('company_products_price_' . $priceType)) . '</option>';
    }
    $pricesHtml .= '</select></div><div class="col-md-2"><label class="form-label" for="price-amount">' . e(fn_t('company_products_amount')) . '</label><input class="form-control" id="price-amount" name="amount" type="number" min="0" step="0.0001" required></div>'
        . '<div class="col-md-2"><label class="form-label" for="price-vat">' . e(fn_t('company_products_vat_category')) . '</label><input class="form-control" id="price-vat" name="vat_category" maxlength="40"></div><div class="col-md-2"><label class="form-label" for="price-origin">' . e(fn_t('company_products_price_origin')) . '</label><select class="form-select" id="price-origin" name="price_origin">';
    foreach (['legal', 'catalogue', 'supplier', 'company', 'other'] as $priceOrigin) {
        $pricesHtml .= '<option value="' . $priceOrigin . '">' . e(fn_t('company_products_origin_' . $priceOrigin)) . '</option>';
    }
    $pricesHtml .= '</select></div><div class="col-md-3"><label class="form-label" for="price-supplier">' . e(fn_t('company_products_supplier')) . '</label><input class="form-control" id="price-supplier" name="supplier_name" maxlength="160"></div>'
        . '<div class="col-md-3"><label class="form-label" for="price-valid-from">' . e(fn_t('company_products_valid_from')) . '</label><input class="form-control" id="price-valid-from" name="valid_from" type="date" value="' . e(date('Y-m-d')) . '" required></div>'
        . '<div class="col-md-9"><label class="form-label" for="price-restrictions">' . e(fn_t('company_products_legal_restrictions')) . '</label><input class="form-control" id="price-restrictions" name="legal_restrictions" maxlength="4000"></div>'
        . '<div class="col-12"><button class="btn btn-outline-primary" type="submit">' . e(fn_t('company_products_price_add')) . '</button></div></form></details></div></section>';

    $detailsContentHtml = '<section class="mb-4"><h2 class="h4">' . e((string) $selectedProduct['description']) . ' <code class="fs-6">' . e((string) $selectedProduct['cnk']) . '</code></h2>'
        . ($selectedProduct['package_display'] !== '' ? '<p class="text-secondary mb-0">' . e(fn_t('company_products_packaging')) . ': ' . e((string) $selectedProduct['package_display']) . '</p>' : '') . '</section>'
        . $settingsForm . $locationsHtml . $movementHtml . $pricesHtml;
    $detailsHtml = '<div class="modal fade" id="companyProductManageModal" tabindex="-1" aria-labelledby="companyProductManageTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">'
        . '<div class="modal-header"><h2 class="modal-title fs-5" id="companyProductManageTitle">' . e(fn_t('company_products_manage')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(fn_t('close')) . '"></button></div>'
        . '<div class="modal-body">' . $detailsContentHtml . '</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . e(fn_t('close')) . '</button></div>'
        . '</div></div></div>';
}
$listingHtml = '<section class="card shadow-sm mb-4"><div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap"><div class="fw-semibold">' . e(fn_t($orderRoll ? 'company_products_order_roll' : 'company_products_list_title')) . '</div><div class="d-flex align-items-center flex-wrap gap-2">' . $orderRollActionHtml . $orderRollLinkHtml . '</div></div>';
if ($orderRoll) {
    $listingHtml .= '<div class="card-body bg-body-tertiary">' . $orderRollCardsHtml . '</div>';
} else {
    $listingHtml .= $productPaginationHtml . '<div class="table-responsive"><table class="table table-striped align-middle mb-0"><thead><tr>'
        . '<th scope="col">CNK</th><th scope="col">' . e(fn_t('company_products_description')) . '</th><th scope="col">' . e(fn_t('company_products_packaging')) . '</th>'
        . '<th scope="col" class="text-end">' . e(fn_t('company_products_current_stock')) . '</th><th scope="col" class="text-end">' . e(fn_t('company_products_manage')) . '</th>'
        . '</tr></thead><tbody>' . $productRowsHtml . '</tbody></table></div>';
    $listingHtml .= $productPaginationBottomHtml;
}
$listingHtml .= '</section>';

page_start(fn_t($orderRoll ? 'company_products_order_roll' : ($isHouseSpecialtiesPage ? 'company_house_specialties_title' : 'company_products_title')), $actor);
echo fn_templateRender('company_products.html', [
    'company_products_title' => fn_t($orderRoll ? 'company_products_order_roll' : ($isHouseSpecialtiesPage ? 'company_house_specialties_title' : 'company_products_title')),
    'company_products_intro' => $orderRoll ? '' : fn_t($isHouseSpecialtiesPage ? 'company_house_specialties_intro' : 'company_products_intro'),
    '_company_products_feedback_html' => $feedbackHtml,
    '_company_products_catalog_search_html' => $catalogSearchHtml,
    '_company_products_listing_html' => $listingHtml,
    '_company_products_product_rows_html' => $productRowsHtml,
    '_company_products_details_html' => $detailsHtml,
    'company_products_list_title' => fn_t($orderRoll ? 'company_products_order_roll' : ($isHouseSpecialtiesPage ? 'company_house_specialties_title' : 'company_products_list_title')),
    '_company_products_order_roll_help_html' => '',
    '_company_products_heading_help_html' => $orderRoll ? fn_dokuwikiIcon('users', '146456') : '',
    '_company_products_order_roll_link_html' => $orderRollLinkHtml,
    '_company_products_order_roll_action_html' => $orderRollActionHtml,
    '_company_products_price_headers_html' => $orderRoll ? '<th scope="col" class="text-end">AP</th><th scope="col">BTW</th>' : '',
    '_company_products_manage_header_html' => $orderRoll ? '' : '<th scope="col" class="text-end">' . e(fn_t('company_products_manage')) . '</th>',
    '_company_products_return_html' => $orderRoll
        ? '<div class="d-flex align-items-center gap-3 flex-wrap justify-content-end"><a class="btn btn-outline-secondary" href="' . e(fn_appBaseHref() . 'dispense.php') . '">' . e(fn_t('dispensing_history_back_to_dispensing')) . '</a></div>'
        : ($isHouseSpecialtiesPage ? '<div class="d-flex align-items-center gap-3 flex-wrap justify-content-end"><a class="btn btn-outline-secondary" href="' . e(fn_appBaseHref() . 'company-compounding.php') . '">' . e(fn_t('compounding_title')) . '</a><a class="btn btn-outline-secondary" href="' . e(fn_appBaseHref() . 'dispense.php') . '">' . e(fn_t('dispensing_history_back_to_dispensing')) . '</a></div>' : ''),
    'company_products_current_stock' => fn_t('company_products_current_stock'),
    'company_products_description' => fn_t('company_products_description'),
    'company_products_packaging' => fn_t('company_products_packaging'),
]);
echo '<script src="' . e(fn_appBaseHref() . 'assets/company-products.js?v=' . rawurlencode(fn_appVersion())) . '" defer></script>';
page_end();
