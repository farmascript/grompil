<?php
/**
 * @date_cre: Wed 2026-12-02 18:32:15
 * @date_mut: Thu 2026-12-24 17:02:40
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Provides reusable tenant-scoped company product and catalog helpers.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:company_products
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/gs1.php';

/**
 * Return the installed shared catalog sources used to describe CNK records.
 *
 * @return list<string>
 */
function grompil_company_product_catalog_sources(): array
{
    static $sources = null;
    if ($sources !== null) {
        return $sources;
    }
    $sources = [];
    $result = db_query_params(
        'company_products.catalog_sources',
        "SELECT
            to_regclass('public.xt_prod') IS NOT NULL AS xt_prod,
            to_regclass('public.xt_sam_public_products') IS NOT NULL AS sam_products,
            to_regclass('public.xt_chem') IS NOT NULL AS xt_chem,
            to_regclass('public.xt_apb_tar_product') IS NOT NULL AS apb_tar_products"
    );
    $row = pg_fetch_assoc($result);
    if (!$row) {
        return $sources;
    }
    foreach (['xt_prod', 'sam_products', 'xt_chem', 'apb_tar_products'] as $source) {
        if (($row[$source] ?? 'f') === 't') {
            $sources[] = $source;
        }
    }
    return $sources;
}

/**
 * Build a fixed-source catalog union for CNKs and their best available label.
 *
 * @param bool $companyScoped Limit source rows to active company CNKs using SQL parameter $1.
 * @return string
 */
function grompil_company_product_catalog_union_sql(bool $companyScoped = false): string
{
    $parts = [];
    $companyCnkFilter = $companyScoped
        ? 'cnk IN (SELECT cnk FROM public.ct_company_products WHERE company_id = $1 AND is_active)'
        : '';
    $xtProdWhere = $companyScoped ? ' WHERE ' . $companyCnkFilter : '';
    $catalogAnd = $companyScoped ? ' AND ' . $companyCnkFilter : '';
    $preferredPackageColumn = strtoupper((string) ($_SESSION['language'] ?? 'NL')) === 'FR'
        ? "COALESCE(NULLIF(pack_display_fr, ''), NULLIF(ampp_data_json -> 'PackDisplayValue' ->> 'Fr', ''), NULLIF(pack_display_nl, ''), NULLIF(ampp_data_json -> 'PackDisplayValue' ->> 'Nl', ''), '')"
        : "COALESCE(NULLIF(pack_display_nl, ''), NULLIF(ampp_data_json -> 'PackDisplayValue' ->> 'Nl', ''), NULLIF(pack_display_fr, ''), NULLIF(ampp_data_json -> 'PackDisplayValue' ->> 'Fr', ''), '')";
    $preferredProductDescription = strtoupper((string) ($_SESSION['language'] ?? 'NL')) === 'FR'
        ? "COALESCE(NULLIF(description_fr, ''), NULLIF(description_nl, ''), '')"
        : "COALESCE(NULLIF(description_nl, ''), NULLIF(description_fr, ''), '')";
    foreach (grompil_company_product_catalog_sources() as $source) {
        if ($source === 'apb_tar_products') {
            continue;
        }
        $parts[] = match ($source) {
            'xt_prod' => "SELECT cnk,
                COALESCE(
                    NULLIF(MAX({$preferredProductDescription}) FILTER (WHERE volgcode = 0), ''),
                    MIN(NULLIF({$preferredProductDescription}, '')),
                    ''
                ) AS description,
                ''::TEXT AS package_display,
                string_agg(DISTINCT concat_ws(' ', description_nl, description_fr), ' ') AS search_text
                FROM public.xt_prod{$xtProdWhere} GROUP BY cnk",
            'sam_products' => "SELECT cnk, COALESCE(NULLIF(prescription_name_nl, ''), NULLIF(name_nl, ''), NULLIF(official_name, ''), NULLIF(pack_display_nl, ''), NULLIF(prescription_name_fr, ''), NULLIF(name_fr, ''), '') AS description, {$preferredPackageColumn} AS package_display, concat_ws(' ', prescription_name_nl, name_nl, official_name, prescription_name_fr, name_fr, pack_display_nl, pack_display_fr, ampp_data_json -> 'PackDisplayValue' ->> 'Nl', ampp_data_json -> 'PackDisplayValue' ->> 'Fr') AS search_text FROM public.xt_sam_public_products WHERE ((amp_status = 'AUTHORIZED' AND ampp_status = 'AUTHORIZED') OR amp_status IS NULL OR ampp_status IS NULL){$catalogAnd}",
            'xt_chem' => "SELECT cnk, COALESCE(NULLIF(omschr, ''), '') AS description, ''::TEXT AS package_display, COALESCE(omschr, '') AS search_text FROM public.xt_chem WHERE standaard = 'Y' AND taalcode IN ('N', 'F'){$catalogAnd}",
        };
    }
    return $parts === []
        ? "SELECT NULL::VARCHAR(7) AS cnk, NULL::TEXT AS description, NULL::TEXT AS package_display, NULL::TEXT AS search_text WHERE FALSE"
        : "SELECT cnk, MAX(description) AS description, MAX(package_display) AS package_display, string_agg(DISTINCT search_text, ' ') AS search_text FROM (" . implode(' UNION ALL ', $parts) . ') catalog_rows GROUP BY cnk';
}

/**
 * Search the installed shared catalog by CNK or description, preserving CNK zeroes.
 *
 * @param string $query Search term.
 * @param int $limit Maximum rows.
 * @return list<array<string, string|null>>
 */
function grompil_company_product_catalog_search(string $query, int $limit = 25): array
{
    $input = grompil_product_search_input($query);
    if ($input['type'] === 'cnk') {
        $query = $input['value'];
    } elseif (in_array($input['type'], ['gtin', 'gs1'], true)) {
        if ($input['cnk'] === null) {
            return [];
        }
        $query = $input['cnk'];
    } elseif ($input['type'] === 'invalid_identifier') {
        return [];
    } else {
        $query = $input['value'];
    }
    if ($query === '' || strlen($query) > 160) {
        return [];
    }
    $cnkQuery = preg_match('/^[0-9 .-]+$/', $query) === 1
        ? (preg_replace('/[ .-]/', '', $query) ?? '')
        : '';
    $sql = grompil_company_product_catalog_union_sql();
    $tokens = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $conditions = [];
    $params = [$cnkQuery, $query];
    foreach ($tokens as $token) {
        $params[] = $token;
        $placeholder = '$' . count($params);
        $conditions[] = "(strpos(lower(COALESCE(search_text, '')), lower({$placeholder})) > 0 OR strpos(lower(COALESCE(package_display, '')), lower({$placeholder})) > 0)";
    }
    $textMatch = $conditions === [] ? 'FALSE' : '(' . implode(' AND ', $conditions) . ')';
    $params[] = max(1, min($limit, 100));
    $limitPlaceholder = '$' . count($params);
    $result = db_query_params(
        'company_products.catalog_search',
        "SELECT cnk, description, package_display FROM ({$sql}) catalog
         WHERE ($1 <> '' AND cnk = $1)
            OR (length($2) >= 3 AND {$textMatch})
         ORDER BY CASE WHEN cnk = $1 AND $1 <> '' THEN 0 ELSE 1 END, lower(description), cnk
         LIMIT {$limitPlaceholder}",
        $params
    );
    $rows = [];
    while ($result && $row = pg_fetch_assoc($result)) {
        $rows[] = [
            'cnk' => (string) $row['cnk'],
            'description' => (string) $row['description'],
            'package_display' => (string) ($row['package_display'] ?? ''),
        ];
    }
    return $rows;
}

/**
 * Search the shared xt_prod catalog by exact CNK or name prefix, with the optional CNK 05 filter.
 * One result is returned per CNK; volgcode 0 supplies the displayed names while
 * all sequence names remain searchable.
 *
 * @param string $query Search term or CNK.
 * @param int $limit Maximum rows.
 * @param bool $chemOnly Whether only CNKs beginning with 05 should be returned.
 * @param ?int $companyId Company to use for the stock filter.
 * @param bool $nonZeroStockOnly Whether only CNKs with a non-zero company stock should be returned.
 * @param bool $includeApbWithdrawn Whether APB statuses S, I and O are included alongside M and U.
 * @return list<array{cnk:string,description_nl:string,description_fr:string,apb_status:?string,total_count:int}>
 */
function grompil_xt_prod_dispensing_search(
    string $query,
    int $limit = 20,
    bool $chemOnly = false,
    ?int $companyId = null,
    bool $nonZeroStockOnly = false,
    bool $includeApbWithdrawn = false,
    bool $containsTerms = false
): array
{
    $input = grompil_product_search_input($query);
    if ($input['type'] === 'cnk') {
        $query = $input['value'];
    } elseif (in_array($input['type'], ['gtin', 'gs1'], true)) {
        if ($input['cnk'] === null) {
            return [];
        }
        $query = $input['cnk'];
    } elseif ($input['type'] === 'invalid_identifier') {
        return [];
    } else {
        $query = $input['value'];
    }
    if ($query === '' || strlen($query) > 200 || !in_array('xt_prod', grompil_company_product_catalog_sources(), true)) {
        return [];
    }
    $queryLength = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
    if ($queryLength < 3) {
        return [];
    }

    $cnkQuery = preg_match('/^[0-9 .-]+$/', $query) === 1
        ? (preg_replace('/[ .-]/', '', $query) ?? '')
        : '';
    $searchText = function_exists('mb_strtolower')
        ? mb_strtolower($query, 'UTF-8')
        : strtolower($query);
    $tokens = preg_split('/\s+/u', $searchText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $params = $cnkQuery !== '' ? [$cnkQuery] : [];
    if ($cnkQuery !== '') {
        $catalogPredicate = 'product.cnk = $1';
    } elseif ($containsTerms) {
        $tokenConditions = [];
        foreach ($tokens as $token) {
            $params[] = $token;
            $tokenConditions[] = '$' . count($params);
        }
        $nameConditions = [];
        foreach (['description_nl', 'description_fr'] as $field) {
            $conditions = array_map(
                static fn(string $placeholder): string => 'strpos(lower(product.' . $field . '), ' . $placeholder . ') > 0',
                $tokenConditions
            );
            $nameConditions[] = '(' . implode(' AND ', $conditions) . ')';
        }
        $catalogPredicate = '(' . implode(' OR ', $nameConditions) . ')';
    } else {
        $prefix = strtr($tokens[0] ?? $searchText, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        $params[0] = $prefix;
        $nameConditions = [];
        foreach (['description_nl', 'description_fr'] as $field) {
            $conditions = ["lower(product.{$field}) LIKE $1 ESCAPE E'\\\\'"];
            foreach (array_slice($tokens, 1) as $token) {
                $params[] = $token;
                $conditions[] = 'strpos(lower(product.' . $field . '), $' . count($params) . ') > 0';
            }
            $nameConditions[] = '(' . implode(' AND ', $conditions) . ')';
        }
        $catalogPredicate = '(' . implode(' OR ', $nameConditions) . ')';
    }
    $stockCteSql = '';
    $stockJoinSql = '';
    if ($nonZeroStockOnly && $companyId !== null && $companyId > 0) {
        $params[] = $companyId;
        $companyPlaceholder = '$' . count($params);
        $stockCteSql = "nonzero_stock_cnks AS (
            SELECT company_product.cnk
            FROM public.ct_company_products company_product
            LEFT JOIN public.st_company_product_stock_movements movement
              ON movement.company_id = company_product.company_id
             AND movement.company_product_id = company_product.id
            WHERE company_product.company_id = {$companyPlaceholder}
              AND company_product.is_active
            GROUP BY company_product.id, company_product.cnk
            HAVING COALESCE(SUM(movement.quantity_delta), 0) <> 0
        ), ";
        $stockJoinSql = 'JOIN nonzero_stock_cnks stock_filter ON stock_filter.cnk = product.cnk';
    }
    $params[] = max(1, min($limit, 100));
    $limitPlaceholder = '$' . count($params);
    $cnkFilter = $chemOnly ? "product.cnk LIKE '05%'" : "product.cnk NOT LIKE '05%'";
    $hasApbCatalog = in_array('apb_tar_products', grompil_company_product_catalog_sources(), true);
    $apbJoinSql = $hasApbCatalog
        ? 'LEFT JOIN public.xt_apb_tar_product apb_product ON apb_product.cnk = matched.cnk'
        : '';
    $apbStatusSelectSql = $hasApbCatalog
        ? "substring(apb_product.source_record FROM 46 FOR 1) AS apb_status"
        : 'NULL::TEXT AS apb_status';
    $apbStatusFilterSql = '';
    if ($hasApbCatalog) {
        $allowedApbStatuses = $includeApbWithdrawn ? "'M', 'U', 'S', 'I', 'O'" : "'M', 'U'";
        $apbStatusFilterSql = "WHERE apb_product.cnk IS NULL
             OR substring(apb_product.source_record FROM 46 FOR 1) IN ({$allowedApbStatuses})";
    }

    $result = db_query_params(
        'dispensing.xt_prod_search',
        "WITH {$stockCteSql}matched_cnks AS MATERIALIZED (
            SELECT DISTINCT product.cnk
            FROM public.xt_prod product
            {$stockJoinSql}
            WHERE {$cnkFilter}
              AND {$catalogPredicate}
         ), products AS (
            SELECT matched.cnk, details.description_nl, details.description_fr,
                   {$apbStatusSelectSql}
            FROM matched_cnks matched
            {$apbJoinSql}
            CROSS JOIN LATERAL (
                SELECT
                    COALESCE(MAX(NULLIF(product.description_nl, '')) FILTER (WHERE product.volgcode = 0), MIN(NULLIF(product.description_nl, '')), '') AS description_nl,
                    COALESCE(MAX(NULLIF(product.description_fr, '')) FILTER (WHERE product.volgcode = 0), MIN(NULLIF(product.description_fr, '')), '') AS description_fr
                FROM public.xt_prod product
                WHERE product.cnk = matched.cnk
            ) details
            {$apbStatusFilterSql}
         )
         SELECT cnk, description_nl, description_fr, apb_status, count(*) OVER() AS total_count
         FROM products
         ORDER BY lower(COALESCE(NULLIF(description_nl, ''), description_fr, '')), cnk
         LIMIT {$limitPlaceholder}",
        $params
    );

    $rows = [];
    while ($result && $row = pg_fetch_assoc($result)) {
        $rows[] = [
            'cnk' => (string) $row['cnk'],
            'description_nl' => (string) $row['description_nl'],
            'description_fr' => (string) $row['description_fr'],
            'apb_status' => isset($row['apb_status']) ? (string) $row['apb_status'] : null,
            'total_count' => (int) $row['total_count'],
        ];
    }
    return $rows;
}

/**
 * Find the active company association for one CNK.
 *
 * @param int $companyId Tenant identifier.
 * @param string $cnk Seven-digit CNK.
 * @return ?array<string, string>
 */
function grompil_company_product_find(int $companyId, string $cnk): ?array
{
    $result = db_query_params(
        'company_products.find',
        'SELECT id, company_id, cnk, description FROM ct_company_products
         WHERE company_id=$1 AND cnk=$2 AND is_active',
        [$companyId, $cnk]
    );
    $row = $result ? pg_fetch_assoc($result) : false;
    return $row ?: null;
}

/**
 * Return company stock and active location codes for a batch of CNKs.
 *
 * @param int $companyId Tenant identifier.
 * @param array $cnks CNKs from the catalog results.
 * @return array<string, array{stock: string, locations: string, public_price: string, reimbursement_basis: string, order_quantity: string, order_number: string, order_wholesaler: string, order_date: string, order_time: string}>
 */
function grompil_company_product_dispensing_info(int $companyId, array $cnks): array
{
    $cnks = array_values(array_unique(array_filter(
        array_map(static fn(mixed $cnk): string => is_scalar($cnk) ? trim((string) $cnk) : '', $cnks),
        static fn(string $cnk): bool => preg_match('/^[0-9]{7}$/D', $cnk) === 1
    )));
    if ($companyId <= 0 || $cnks === []) {
        return [];
    }

    $params = [$companyId];
    $requestedCnks = [];
    foreach ($cnks as $cnk) {
        $params[] = $cnk;
        $requestedCnks[] = '($' . count($params) . '::VARCHAR(7))';
    }
    $result = db_query_params(
        'company_products.dispensing_info',
        'WITH requested(cnk) AS (VALUES ' . implode(', ', $requestedCnks) . ')
         SELECT requested.cnk,
                CASE WHEN cp.id IS NULL THEN \'\' ELSE COALESCE(stock.balance, 0)::TEXT END AS stock,
                COALESCE(locations.location_codes, \'\') AS locations,
                pending_order.quantity,
                pending_order.wholesaler_name,
                pending_order.placed_at,
                COALESCE(apb_price.public_price, company_public.amount, catalog_price.pp)::TEXT AS public_price,
                apb_price.reimbursement_basis::TEXT AS reimbursement_basis,
                catalog_price.code_wett
         FROM requested
         LEFT JOIN ct_company_products cp
           ON cp.company_id=$1 AND cp.cnk=requested.cnk AND cp.is_active
         LEFT JOIN LATERAL (
            SELECT SUM(quantity_delta) AS balance
            FROM st_company_product_stock_movements
            WHERE company_id=cp.company_id AND company_product_id=cp.id
         ) stock ON cp.id IS NOT NULL
         LEFT JOIN LATERAL (
            SELECT string_agg(location_code, \', \' ORDER BY sort_order, id) AS location_codes
            FROM dt_company_product_locations
            WHERE company_id=cp.company_id AND company_product_id=cp.id AND is_active
         ) locations ON cp.id IS NOT NULL
         LEFT JOIN LATERAL (
         SELECT ordered_line.quantity_ordered::TEXT AS quantity,
                   purchase_order.order_number,
                   wholesaler.name AS wholesaler_name,
                   COALESCE(purchase_order.sent_at, purchase_order.ordered_at, purchase_order.created_at)::TEXT AS placed_at
            FROM dt_purchase_order_lines ordered_line
            JOIN ct_purchase_orders purchase_order
              ON purchase_order.company_id=ordered_line.company_id
             AND purchase_order.id=ordered_line.purchase_order_id
            JOIN bt_companies wholesaler ON wholesaler.id=purchase_order.wholesaler_company_id
            WHERE ordered_line.company_id=cp.company_id
              AND ordered_line.company_product_id=cp.id
              AND purchase_order.order_status IN (\'sent\', \'partially_received\')
            ORDER BY COALESCE(purchase_order.sent_at, purchase_order.ordered_at, purchase_order.created_at) DESC,
                     purchase_order.id DESC, ordered_line.id DESC
            LIMIT 1
         ) pending_order ON cp.id IS NOT NULL
         LEFT JOIN LATERAL (
            SELECT price.amount
            FROM dt_company_product_prices price
            WHERE cp.id IS NOT NULL AND price.company_id=$1
              AND price.company_product_id=cp.id AND price.price_type=\'public\'
              AND price.is_active AND price.valid_from <= CURRENT_DATE
              AND (price.valid_until IS NULL OR price.valid_until >= CURRENT_DATE)
            ORDER BY price.valid_from DESC, price.id DESC
            LIMIT 1
         ) company_public ON TRUE
         LEFT JOIN LATERAL (
            SELECT apb.public_price, apb.reimbursement_basis
            FROM public.xt_apb_tar_price apb
            WHERE apb.cnk=requested.cnk
              -- Keep the temporary 2027 tariff test coherent with the TAR30
              -- preview. This clause automatically expires after 2026-12-31.
              AND apb.price_effective_date <= CASE
                  WHEN CURRENT_DATE <= DATE \'2026-12-31\' THEN DATE \'2027-01-01\'
                  ELSE CURRENT_DATE
              END
            ORDER BY apb.price_effective_date DESC
            LIMIT 1
         ) apb_price ON TRUE
         LEFT JOIN LATERAL (
            SELECT catalog.pp, catalog.code_wett
            FROM dt_company_product_prices catalog
            WHERE catalog.cnk=requested.cnk AND catalog.price_type=\'catalog_info\'
              AND catalog.is_active AND (catalog.company_id=$1 OR catalog.company_id IS NULL)
              AND catalog.valid_from <= CURRENT_DATE
              AND (catalog.valid_until IS NULL OR catalog.valid_until >= CURRENT_DATE)
            ORDER BY CASE WHEN catalog.company_id=$1 THEN 0 ELSE 1 END,
                     catalog.valid_from DESC, catalog.id DESC
            LIMIT 1
         ) catalog_price ON TRUE',
        $params
    );

    $info = [];
    while ($result && $row = pg_fetch_assoc($result)) {
        $placedAt = strtotime((string) ($row['placed_at'] ?? ''));
        $info[(string) $row['cnk']] = [
            'stock' => (string) ($row['stock'] ?? '0'),
            'locations' => (string) ($row['locations'] ?? ''),
            'public_price' => $row['public_price'] === null ? '' : (string) $row['public_price'],
            'reimbursement_basis' => $row['reimbursement_basis'] === null ? '' : (string) $row['reimbursement_basis'],
            'code_wett' => (string) ($row['code_wett'] ?? ''),
            'order_quantity' => (string) ($row['quantity'] ?? ''),
            'order_number' => (string) ($row['order_number'] ?? ''),
            'order_wholesaler' => (string) ($row['wholesaler_name'] ?? ''),
            'order_date' => $placedAt !== false ? date('d-m-Y', $placedAt) : '',
            'order_time' => $placedAt !== false ? date('H:i', $placedAt) : '',
        ];
    }
    return $info;
}

/**
 * Calculate the current ledger balance for the whole CNK or one location.
 *
 * @param int $companyId Tenant identifier.
 * @param int $companyProductId Company product identifier.
 * @param ?int $locationId Optional location identifier.
 * @return string Numeric balance without display formatting.
 */
function grompil_company_product_stock_balance(int $companyId, int $companyProductId, ?int $locationId = null): string
{
    $result = db_query_params(
        'company_products.stock_balance',
        'SELECT COALESCE(SUM(quantity_delta), 0)::TEXT AS balance
         FROM st_company_product_stock_movements
         WHERE company_id=$1 AND company_product_id=$2
           AND ($3::BIGINT IS NULL OR location_id=$3)',
        [$companyId, $companyProductId, $locationId]
    );
    return (string) (pg_fetch_result($result, 0, 'balance') ?: '0');
}

/**
 * Resolve the shared or company-specific source-data row for a CNK.
 * A company row replaces the shared catalog row for all imported source fields.
 *
 * @param int $companyId Tenant identifier.
 * @param string $cnk Seven-digit CNK.
 * @param ?string $date ISO date; defaults to today.
 * @return ?array<string, string|null>
 */
function grompil_company_product_catalog_info(int $companyId, string $cnk, ?string $date = null): ?array
{
    $date ??= date('Y-m-d');
    $result = db_query_params(
        'company_products.catalog_info',
        'SELECT id::TEXT, company_id::TEXT, cnk, pp::TEXT, ap::TEXT, btw_code,
                code_vvd, code_type, code_wett, pp_type, verkoops_vorm,
                bewaarcode, recept_nodig, stup_nr, catalogue_source,
                valid_from::TEXT, valid_until::TEXT
         FROM dt_company_product_prices
         WHERE cnk=$2 AND price_type=\'catalog_info\' AND is_active
           AND (company_id=$1 OR company_id IS NULL)
           AND valid_from <= $3::DATE AND (valid_until IS NULL OR valid_until >= $3::DATE)
         ORDER BY CASE WHEN company_id=$1 THEN 0 ELSE 1 END, valid_from DESC, id DESC
         LIMIT 1',
        [$companyId, $cnk, $date]
    );
    $row = $result ? pg_fetch_assoc($result) : false;
    return is_array($row) ? $row : null;
}

/**
 * Save a scanned GS1 expiry date as the company's first known catalog VVD.
 * Existing non-empty company values are deliberately left unchanged.
 */
function grompil_company_product_set_catalog_vvd_if_blank(int $companyId, string $cnk, string $vvd): bool
{
    if ($companyId < 1 || preg_match('/^[0-9]{7}$/D', $cnk) !== 1
        || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $vvd) !== 1) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $vvd);
    if (!$date || $date->format('Y-m-d') !== $vvd) {
        return false;
    }
    $result = db_query_params(
        'company_products.catalog_vvd_scan_set_if_blank',
        'INSERT INTO dt_company_product_prices (
            company_id, cnk, price_type, pp, ap, btw_code, code_vvd, code_type, code_wett,
            pp_type, verkoops_vorm, bewaarcode, recept_nodig, stup_nr, catalogue_source,
            currency_code, vat_category, price_origin, supplier_name, legal_restrictions,
            valid_from, valid_until, is_active
         )
         SELECT $1, $2, \'catalog_info\', shared.pp, shared.ap, shared.btw_code, $3,
                shared.code_type, shared.code_wett, shared.pp_type, shared.verkoops_vorm,
                shared.bewaarcode, shared.recept_nodig, shared.stup_nr,
                COALESCE(NULLIF(shared.catalogue_source, \'\'), \'gs1_scan\'),
                COALESCE(shared.currency_code, \'EUR\'), COALESCE(shared.vat_category, \'\'), \'catalogue\', \'\', \'\',
                CURRENT_DATE, NULL, TRUE
         FROM (SELECT 1) seed
         LEFT JOIN LATERAL (
             SELECT pp, ap, btw_code, code_type, code_wett, pp_type, verkoops_vorm,
                    bewaarcode, recept_nodig, stup_nr, catalogue_source, currency_code, vat_category
             FROM dt_company_product_prices
             WHERE cnk = $2 AND price_type = \'catalog_info\' AND company_id IS NULL AND is_active
             ORDER BY valid_from DESC, id DESC LIMIT 1
         ) shared ON TRUE
         ON CONFLICT (company_id, cnk)
             WHERE price_type = \'catalog_info\' AND company_id IS NOT NULL AND is_active
         DO UPDATE SET code_vvd = EXCLUDED.code_vvd
         WHERE NULLIF(btrim(dt_company_product_prices.code_vvd), \'\') IS NULL
         RETURNING id',
        [$companyId, $cnk, $vvd]
    );
    if ($result === false) return false;
    if (pg_num_rows($result) > 0) return true;
    $existing = db_query_params(
        'company_products.catalog_vvd_scan_existing',
        'SELECT 1 FROM dt_company_product_prices
         WHERE company_id = $1 AND cnk = $2 AND price_type = \'catalog_info\' AND is_active
           AND NULLIF(btrim(code_vvd), \'\') IS NOT NULL
         LIMIT 1',
        [$companyId, $cnk]
    );
    return $existing !== false && pg_num_rows($existing) > 0;
}

/** Save or clear a company-specific catalog expiry date. */
function grompil_company_product_save_catalog_vvd(int $companyId, string $cnk, ?string $vvd): bool
{
    if ($companyId < 1 || preg_match('/^[0-9]{7}$/D', $cnk) !== 1) return false;
    if ($vvd !== null) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $vvd);
        if (!$date || $date->format('Y-m-d') !== $vvd) return false;
    }
    $result = db_query_params(
        'company_products.catalog_vvd_save',
        'INSERT INTO dt_company_product_prices (
            company_id, cnk, price_type, pp, ap, btw_code, code_vvd, code_type, code_wett,
            pp_type, verkoops_vorm, bewaarcode, recept_nodig, stup_nr, catalogue_source,
            currency_code, vat_category, price_origin, supplier_name, legal_restrictions,
            valid_from, valid_until, is_active
         )
         SELECT $1, $2, \'catalog_info\', shared.pp, shared.ap, shared.btw_code, $3,
                shared.code_type, shared.code_wett, shared.pp_type, shared.verkoops_vorm,
                shared.bewaarcode, shared.recept_nodig, shared.stup_nr,
                COALESCE(NULLIF(shared.catalogue_source, \'\'), \'company\'),
                COALESCE(shared.currency_code, \'EUR\'), COALESCE(shared.vat_category, \'\'),
                \'company\', \'\', \'\', CURRENT_DATE, NULL, TRUE
         FROM (SELECT 1) seed
         LEFT JOIN LATERAL (
             SELECT pp, ap, btw_code, code_type, code_wett, pp_type, verkoops_vorm,
                    bewaarcode, recept_nodig, stup_nr, catalogue_source, currency_code, vat_category
             FROM dt_company_product_prices
             WHERE cnk = $2 AND price_type = \'catalog_info\' AND company_id IS NULL AND is_active
             ORDER BY valid_from DESC, id DESC LIMIT 1
         ) shared ON TRUE
         ON CONFLICT (company_id, cnk)
             WHERE price_type = \'catalog_info\' AND company_id IS NOT NULL AND is_active
         DO UPDATE SET code_vvd = EXCLUDED.code_vvd
         RETURNING id',
        [$companyId, $cnk, $vvd]
    );
    return $result !== false && pg_num_rows($result) > 0;
}

/**
 * Return the price versions applicable on a given date, with company prices
 * taking precedence over the company's CNK override and shared catalog values.
 *
 * @param int $companyId Tenant identifier.
 * @param int $companyProductId Company product identifier.
 * @param ?string $date ISO date; defaults to today.
 * @return list<array<string, string|null>>
 */
function grompil_company_product_effective_prices(int $companyId, int $companyProductId, ?string $date = null): array
{
    $date ??= date('Y-m-d');
    $result = db_query_params(
        'company_products.effective_prices',
        'WITH company_prices AS (
            SELECT id, price_type, amount, currency_code, vat_category, price_origin,
                   supplier_name, legal_restrictions, valid_from, valid_until
            FROM dt_company_product_prices
            WHERE company_id=$1 AND company_product_id=$2 AND price_type <> \'catalog_info\'
              AND is_active AND valid_from <= $3::DATE
              AND (valid_until IS NULL OR valid_until >= $3::DATE)
         ), catalog_data AS (
            SELECT catalog.id, catalog.pp, catalog.ap, catalog.btw_code,
                   catalog.valid_from, catalog.valid_until
            FROM dt_company_product_prices catalog
            JOIN ct_company_products product ON product.company_id=$1
                AND product.id=$2 AND product.cnk=catalog.cnk
            WHERE catalog.price_type=\'catalog_info\' AND catalog.is_active
              AND (catalog.company_id=$1 OR catalog.company_id IS NULL)
              AND catalog.valid_from <= $3::DATE
              AND (catalog.valid_until IS NULL OR catalog.valid_until >= $3::DATE)
            ORDER BY CASE WHEN catalog.company_id=$1 THEN 0 ELSE 1 END,
                     catalog.valid_from DESC, catalog.id DESC
            LIMIT 1
         ), effective_prices AS (
            SELECT id, price_type, amount::TEXT AS amount, currency_code, vat_category, price_origin,
                   supplier_name, legal_restrictions, valid_from::TEXT AS valid_from,
                   valid_until::TEXT AS valid_until
            FROM company_prices
            UNION ALL
            SELECT catalog_data.id, \'public\', catalog_data.pp::TEXT, \'EUR\',
                   COALESCE(catalog_data.btw_code, \'\'), \'catalogue\', \'\', \'\',
                   catalog_data.valid_from::TEXT, catalog_data.valid_until::TEXT
            FROM catalog_data
            WHERE catalog_data.pp IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM company_prices WHERE price_type=\'public\')
            UNION ALL
            SELECT catalog_data.id, \'base_purchase\', catalog_data.ap::TEXT, \'EUR\',
                   COALESCE(catalog_data.btw_code, \'\'), \'catalogue\', \'\', \'\',
                   catalog_data.valid_from::TEXT, catalog_data.valid_until::TEXT
            FROM catalog_data
            WHERE catalog_data.ap IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM company_prices WHERE price_type=\'base_purchase\')
         )
         SELECT id, price_type, amount, currency_code, vat_category, price_origin,
                supplier_name, legal_restrictions, valid_from, valid_until
         FROM effective_prices
         ORDER BY price_type, lower(supplier_name), valid_from DESC, id DESC',
        [$companyId, $companyProductId, $date]
    );
    $prices = [];
    while ($result && $price = pg_fetch_assoc($result)) {
        $prices[] = $price;
    }
    return $prices;
}

/**
 * Append a company-scoped stock movement and leave all existing ledger rows intact.
 *
 * @param int $companyId Tenant identifier.
 * @param int $companyProductId Company product identifier.
 * @param string $movementType Allowed stock event type.
 * @param string $quantityDelta Signed whole-unit quantity.
 * @param string $note Optional audit note.
 * @param string $userCode Actor's user code.
 * @param ?int $locationId Optional active company location.
 * @return bool Whether a row was recorded.
 */
function grompil_company_product_record_stock_movement(
    int $companyId,
    int $companyProductId,
    string $movementType,
    string $quantityDelta,
    string $note,
    string $userCode,
    ?int $locationId = null,
    ?int $purchaseOrderLineId = null,
    ?int $dispensingHistoryId = null
): bool {
    $quantityDelta = str_replace(',', '.', trim($quantityDelta));
    $allowedTypes = ['opening', 'receipt', 'dispense', 'return', 'correction'];
    $quantityPattern = in_array($movementType, ['dispense', 'correction'], true)
        ? '/^-?\d{1,9}$/D'
        : '/^\d{1,9}$/D';
    if (!in_array($movementType, $allowedTypes, true)
        || preg_match($quantityPattern, $quantityDelta) !== 1
        || (float) $quantityDelta === 0.0
        || ($movementType === 'dispense' && (float) $quantityDelta > 0)
        || (in_array($movementType, ['opening', 'receipt', 'return'], true) && (float) $quantityDelta < 0)
        || ($purchaseOrderLineId !== null && !in_array($movementType, ['receipt', 'correction'], true))
        || ($dispensingHistoryId !== null && !in_array($movementType, ['dispense', 'correction'], true))
        || ($purchaseOrderLineId !== null && $dispensingHistoryId !== null)
        || strlen($note) > 500) {
        return false;
    }
    $result = db_query_params(
        'company_products.record_stock_movement',
        'INSERT INTO st_company_product_stock_movements
            (company_id, company_product_id, location_id, purchase_order_line_id, dispensing_history_id,
             movement_type, quantity_delta, note, created_by_user_code)
         SELECT $1, cp.id, $3, $8, $9, $4, $5::BIGINT, $6, $7
         FROM ct_company_products cp
         WHERE cp.company_id=$1 AND cp.id=$2 AND cp.is_active
           AND ($3::BIGINT IS NULL OR EXISTS (
               SELECT 1 FROM dt_company_product_locations location
               WHERE location.company_id=$1 AND location.company_product_id=$2
                 AND location.id=$3 AND location.is_active
           ))',
        [$companyId, $companyProductId, $locationId, $movementType, $quantityDelta, $note, $userCode,
            $purchaseOrderLineId, $dispensingHistoryId]
    );
    return $result && pg_affected_rows($result) > 0;
}

/**
 * Ensure a sold product is represented in the company's sparse product set.
 *
 * @param int $companyId Tenant identifier.
 * @param string $cnk Seven-digit CNK.
 * @param string $description Product description fallback.
 * @param string $userCode User recording the sale.
 * @return int|null Company product identifier.
 */
function grompil_company_product_ensure_for_sale(int $companyId, string $cnk, string $description, string $userCode): ?int
{
    if ($companyId <= 0 || preg_match('/^[0-9]{7}$/D', $cnk) !== 1 || strlen($description) > 500) {
        return null;
    }
    $result = db_query_params(
        'company_products.ensure_for_dispensing',
        'INSERT INTO ct_company_products
            (company_id, cnk, description, is_active, created_by_user_code, updated_by_user_code)
         VALUES ($1, $2, $3, TRUE, $4, $4)
         ON CONFLICT (company_id, cnk) DO UPDATE
         SET description = CASE WHEN ct_company_products.description = \'\' THEN EXCLUDED.description
                                ELSE ct_company_products.description END,
             is_active = TRUE, updated_by_user_code = EXCLUDED.updated_by_user_code, updated_at = now()
         RETURNING id',
        [$companyId, $cnk, $description, $userCode]
    );
    $row = $result ? pg_fetch_assoc($result) : false;
    return is_array($row) ? (int) $row['id'] : null;
}

