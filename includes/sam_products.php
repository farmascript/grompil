<?php
/**
 * @date_cre: Fri 2026-10-30 20:36:47
 * @date_mut: Thu 2026-12-24 17:02:40
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Read-only lookup helpers for the imported public SAM product catalog.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:sam_products
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/gs1.php';

/**
 * Find SAM catalog rows by exact CNK or Dutch/French name prefix.
 * Numeric input is treated as an exact CNK lookup. Other input is matched
 * against the displayed prescription name and package display. PostgreSQL
 * Name-prefix lookup is supported by ordinary B-tree indexes.
 * A CNK can belong to multiple AMP/AMPP registrations, so CNK lookups may
 * return multiple rows.
 * Callers must enforce the appropriate authentication and company context.
 *
 * @param string $query Search query.
 * @param int $limit Maximum number of records to return.
 * @param ?array $statuses The statuses.
 * @param ?int $totalCount The total count.
 *
 * @return array The resulting data.
 */
function grompil_sam_product_search(
    string $query,
    int $limit = 20,
    ?array $statuses = null,
    ?int &$totalCount = null,
    ?int $companyId = null,
    bool $nonZeroStockOnly = false,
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
    $totalCount = 0;
    if ($query === '' || strlen($query) > 200) {
        return [];
    }

    $limit = max(1, min($limit, grompil_sam_product_search_limit()));
    $allowedStatuses = ['AUTHORIZED', 'REVOKED', 'SUSPENDED'];
    $requestedStatuses = $statuses === null
        ? $allowedStatuses
        : array_map('strtoupper', array_filter($statuses, 'is_string'));
    $statuses = $statuses === null
        ? $requestedStatuses
        : array_values(array_unique(array_intersect($allowedStatuses, $requestedStatuses)));
    if ($statuses === []) {
        return [];
    }

    $makeStatusFilter = static function (array &$params) use ($statuses): string {
        $placeholders = [];
        foreach ($statuses as $status) {
            $placeholder = '$' . (count($params) + 1);
            $params[] = $status;
            $placeholders[] = $placeholder;
        }
        $selected = implode(', ', $placeholders);
        return "(amp_status IN ({$selected}) AND ampp_status IN ({$selected}))";
    };
    $makeStockFilter = static function (array &$params) use ($companyId, $nonZeroStockOnly): string {
        if (!$nonZeroStockOnly || $companyId === null || $companyId < 1) {
            return '';
        }
        $placeholder = '$' . (count($params) + 1);
        $params[] = $companyId;
        return "AND cnk IN (
            SELECT company_product.cnk
            FROM public.ct_company_products company_product
            LEFT JOIN public.st_company_product_stock_movements movement
              ON movement.company_id = company_product.company_id
             AND movement.company_product_id = company_product.id
            WHERE company_product.company_id = {$placeholder}
              AND company_product.is_active
            GROUP BY company_product.id, company_product.cnk
            HAVING COALESCE(SUM(movement.quantity_delta), 0) <> 0
        )";
    };

    // CNKs may be visually grouped with spaces, dots, or hyphens. Preserve
    // leading zeroes and query only the exact normalized code.
    if (preg_match('/^[0-9 .-]+$/', $query) === 1) {
        $cnk = preg_replace('/[ .-]/', '', $query) ?? '';
        if ($cnk === '' || strlen($cnk) > 7) {
            return [];
        }

        $params = [$cnk, $limit];
        $statusFilter = $makeStatusFilter($params);
        $stockFilter = $makeStockFilter($params);
        $result = db_query_params(
            'sam_products.search_cnk',
            "SELECT
                sam_export_version, sam_id, validity_date,
                count(*) OVER() AS total_count,
                amp_code, ampp_code, cnk,
                amp_status, ampp_status,
                official_name, name_nl, name_fr,
                prescription_name_nl, prescription_name_fr,
                pack_display_nl, pack_display_fr,
                medicine_type,
                COALESCE(ampp_data_json -> 'Atc' ->> '@code', amp_data_json -> 'Atc' ->> '@code') AS atc_code,
                " . samAtcClassPathSql() . " AS atc_class_path,
                delivery_modus_codes_json,
                delivery_modus_specification_codes_json,
                amp_data_json, ampp_data_json, dmpp_data_json,
                1.0::real AS match_score,
                'cnk'::text AS match_type
             FROM public.xt_sam_public_products
             WHERE cnk = $1
               AND {$statusFilter}
               {$stockFilter}
             ORDER BY
                CASE WHEN ampp_status = 'AUTHORIZED' THEN 0 ELSE 1 END,
                amp_code, ampp_code
             LIMIT $2",
            $params
        );
    } else {
        $queryLength = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
        if ($queryLength < 3) {
            return [];
        }

        $nameFields = [
            'prescription_name_nl',
            'prescription_name_fr',
            'pack_display_nl',
            'pack_display_fr',
        ];
        $searchText = function_exists('mb_strtolower')
            ? mb_strtolower($query, 'UTF-8')
            : strtolower($query);
        $tokens = preg_split('/\s+/u', $searchText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $params = [];
        if ($containsTerms) {
            $tokenConditions = [];
            foreach ($tokens as $token) {
                $params[] = $token;
                $tokenConditions[] = '$' . count($params);
            }
            $fieldConditions = [];
            foreach ($nameFields as $field) {
                $conditions = array_map(
                    static fn(string $placeholder): string => 'strpos(lower(' . $field . '), ' . $placeholder . ') > 0',
                    $tokenConditions
                );
                $fieldConditions[] = '(' . implode(' AND ', $conditions) . ')';
            }
        } else {
            $prefix = strtr($tokens[0] ?? $searchText, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $params[] = $prefix;
            $fieldConditions = [];
            foreach ($nameFields as $field) {
                $conditions = ["lower({$field}) LIKE $1 ESCAPE E'\\\\'"];
                foreach (array_slice($tokens, 1) as $token) {
                    $params[] = $token;
                    $conditions[] = 'strpos(lower(' . $field . '), $' . count($params) . ') > 0';
                }
                $fieldConditions[] = '(' . implode(' AND ', $conditions) . ')';
            }
        }
        $prefixConditions = implode(' OR ', $fieldConditions);
        $params[] = $limit;
        $limitPlaceholder = '$' . count($params);
        $statusFilter = $makeStatusFilter($params);
        $stockFilter = $makeStockFilter($params);

        $result = db_query_params(
            'sam_products.search_name',
            "SELECT
                sam_export_version, sam_id, validity_date,
                count(*) OVER() AS total_count,
                amp_code, ampp_code, cnk,
                amp_status, ampp_status,
                official_name, name_nl, name_fr,
                prescription_name_nl, prescription_name_fr,
                pack_display_nl, pack_display_fr,
                medicine_type,
                COALESCE(ampp_data_json -> 'Atc' ->> '@code', amp_data_json -> 'Atc' ->> '@code') AS atc_code,
                " . samAtcClassPathSql() . " AS atc_class_path,
                delivery_modus_codes_json,
                delivery_modus_specification_codes_json,
                amp_data_json, ampp_data_json, dmpp_data_json,
                1.0::real AS match_score,
                'terms'::text AS match_type
             FROM public.xt_sam_public_products
             WHERE ({$prefixConditions})
               AND {$statusFilter}
               {$stockFilter}
             ORDER BY
                CASE WHEN ampp_status = 'AUTHORIZED' THEN 0 ELSE 1 END,
                amp_code, ampp_code
             LIMIT {$limitPlaceholder}",
            $params
        );
    }

    if ($result === false) {
        throw new RuntimeException('Unable to search the SAM product catalog.');
    }

    $matches = [];
    while ($row = pg_fetch_assoc($result)) {
        $totalCount = (int) $row['total_count'];
        unset($row['total_count']);
        $row['match_score'] = (float) $row['match_score'];
        $matches[] = $row;
    }

    return $matches;
}

/**
 * Fetch one current SAM registration for each CNK, for supplemental dispensing data.
 * The xt_prod catalog remains the source of the displayed product names.
 *
 * @param list<string> $cnks CNKs to enrich.
 * @param bool $includeRevoked Whether revoked SAM entries may be used.
 * @return array<string, array<string, string|null>> Rows keyed by CNK.
 */
function grompil_sam_product_details_by_cnks(array $cnks, bool $includeRevoked = false): array
{
    $cnks = array_values(array_unique(array_filter(
        $cnks,
        static fn ($cnk): bool => is_string($cnk) && preg_match('/^[0-9]{1,7}$/D', $cnk) === 1
    )));
    if ($cnks === []) {
        return [];
    }
    $tableResult = db_query_params(
        'sam_products.dispensing_table_available',
        "SELECT to_regclass('public.xt_sam_public_products') IS NOT NULL"
    );
    if (pg_fetch_result($tableResult, 0, 0) !== 't') {
        return [];
    }

    $statuses = $includeRevoked ? ['AUTHORIZED', 'SUSPENDED', 'REVOKED'] : ['AUTHORIZED', 'SUSPENDED'];
    $params = [implode(',', $cnks)];
    $statusPlaceholders = [];
    foreach ($statuses as $status) {
        $params[] = $status;
        $statusPlaceholders[] = '$' . count($params);
    }
    $statusSql = implode(', ', $statusPlaceholders);
    $result = db_query_params(
        'sam_products.dispensing_details_by_cnks',
        "SELECT DISTINCT ON (cnk)
            cnk, amp_code, ampp_code, amp_status, ampp_status,
            official_name, name_nl, name_fr, prescription_name_nl, prescription_name_fr,
            pack_display_nl, pack_display_fr,
            COALESCE(ampp_data_json -> 'Atc' ->> '@code', amp_data_json -> 'Atc' ->> '@code') AS atc_code,
            " . samAtcClassPathSql() . " AS atc_class_path
         FROM public.xt_sam_public_products
         WHERE cnk = ANY(string_to_array($1, ','))
           AND amp_status IN ({$statusSql}) AND ampp_status IN ({$statusSql})
         ORDER BY cnk,
            CASE WHEN amp_status = 'AUTHORIZED' AND ampp_status = 'AUTHORIZED' THEN 0 ELSE 1 END,
            amp_code, ampp_code",
        $params
    );
    $rows = [];
    while ($result && $row = pg_fetch_assoc($result)) {
        $rows[(string) $row['cnk']] = $row;
    }
    return $rows;
}

/**
 * Maximum rows per SAM product search, configurable per installation.
 *
 * @return int The resulting identifier.
 */
function grompil_sam_product_search_limit(): int
{
    try {
        $settings = grompil_deployment_settings(GROMPIL_ROOT);
        $configured = $settings['sam_product_search_limit'] ?? 20;
        if (is_string($configured) && ctype_digit($configured)) {
            $configured = (int) $configured;
        }
        if (!is_int($configured) || $configured < 1) {
            return 20;
        }
        return min($configured, 100);
    } catch (Throwable) {
        return 20;
    }
}

/**
 * Return the readable ATC hierarchy through the pharmacological subgroup.
 *
 * @return string The resulting text.
 */
function samAtcClassPathSql(): string
{
    $atcCode = "COALESCE(ampp_data_json -> 'Atc' ->> '@code', amp_data_json -> 'Atc' ->> '@code')";
    return "COALESCE((
        SELECT string_agg(classification.description, ' · ' ORDER BY atc_level.level_no)
        FROM (VALUES
            (1, left({$atcCode}, 1)),
            (2, left({$atcCode}, 3)),
            (3, left({$atcCode}, 4)),
            (4, left({$atcCode}, 5))
        ) AS atc_level(level_no, code)
        JOIN public.xt_sam_atc_classifications AS classification
          ON classification.atc_code = atc_level.code
    ), '')";
}
