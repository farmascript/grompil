<?php
/** Read-only search helpers for the imported APB TAR catalogue. */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * Search APB products by exact CNK, exact GTIN, or Dutch/French name prefix.
 * The price row is the latest row effective on the current date.
 *
 * @return list<array<string, string|null>>
 */
function grompil_apb_product_search(string $query, int $limit = 50): array
{
    $query = trim($query);
    if ($query === '' || strlen($query) > 200) {
        return [];
    }
    $limit = max(1, min($limit, 100));

    if (preg_match('/^[0-9 .-]+$/', $query) === 1) {
        $digits = preg_replace('/[ .-]/', '', $query) ?? '';
        if (strlen($digits) <= 7) {
            if ($digits === '') return [];
            $sql = "SELECT p.cnk, n.name_nl, n.name_fr, pr.price_effective_date,
                           pr.public_price, pr.reimbursement_basis, pr.pharmacy_price,
                           g.gtin
                    FROM public.xt_apb_tar_product p
                    LEFT JOIN public.xt_apb_tar_name n ON n.cnk = p.cnk
                    LEFT JOIN LATERAL (
                        SELECT price_effective_date, public_price, reimbursement_basis, pharmacy_price
                        FROM public.xt_apb_tar_price
                        WHERE cnk = p.cnk AND price_effective_date <= CURRENT_DATE
                        ORDER BY price_effective_date DESC LIMIT 1
                    ) pr ON TRUE
                    LEFT JOIN public.xt_apb_tar_gtin g ON g.cnk = p.cnk
                    WHERE p.cnk = $1
                    ORDER BY n.synonym_no NULLS FIRST, g.gtin
                    LIMIT $2";
        } else {
            if (strlen($digits) < 8 || strlen($digits) > 14) return [];
            // APB stores GTINs as GTIN-14; scanners may return a 13-digit
            // EAN, which is the same code without its leading zero.
            $digits = str_pad($digits, 14, '0', STR_PAD_LEFT);
            $sql = "SELECT p.cnk, n.name_nl, n.name_fr, pr.price_effective_date,
                           pr.public_price, pr.reimbursement_basis, pr.pharmacy_price,
                           g.gtin
                    FROM public.xt_apb_tar_gtin g
                    JOIN public.xt_apb_tar_product p ON p.cnk = g.cnk
                    LEFT JOIN public.xt_apb_tar_name n ON n.cnk = p.cnk
                    LEFT JOIN LATERAL (
                        SELECT price_effective_date, public_price, reimbursement_basis, pharmacy_price
                        FROM public.xt_apb_tar_price
                        WHERE cnk = p.cnk AND price_effective_date <= CURRENT_DATE
                        ORDER BY price_effective_date DESC LIMIT 1
                    ) pr ON TRUE
                    WHERE g.gtin = $1
                    ORDER BY n.synonym_no NULLS FIRST
                    LIMIT $2";
        }
        $result = db_query_params('apb_products.test_exact', $sql, [$digits, $limit]);
    } else {
        $length = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
        if ($length < 3) return [];
        $prefix = function_exists('mb_strtolower') ? mb_strtolower($query, 'UTF-8') : strtolower($query);
        $prefix = strtr($prefix, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        $sql = "SELECT p.cnk, n.name_nl, n.name_fr, pr.price_effective_date,
                       pr.public_price, pr.reimbursement_basis, pr.pharmacy_price,
                       g.gtin
                FROM public.xt_apb_tar_name n
                JOIN public.xt_apb_tar_product p ON p.cnk = n.cnk
                LEFT JOIN LATERAL (
                    SELECT price_effective_date, public_price, reimbursement_basis, pharmacy_price
                    FROM public.xt_apb_tar_price
                    WHERE cnk = p.cnk AND price_effective_date <= CURRENT_DATE
                    ORDER BY price_effective_date DESC LIMIT 1
                ) pr ON TRUE
                LEFT JOIN public.xt_apb_tar_gtin g ON g.cnk = p.cnk
                WHERE lower(n.name_nl) LIKE $1 ESCAPE E'\\\\'
                   OR lower(n.name_fr) LIKE $1 ESCAPE E'\\\\'
                ORDER BY lower(n.name_nl), p.cnk
                LIMIT $2";
        $result = db_query_params('apb_products.test_prefix', $sql, [$prefix, $limit]);
    }

    if ($result === false) {
        throw new RuntimeException('Unable to search the APB product catalogue.');
    }
    $rows = [];
    while ($row = pg_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

/**
 * Return the imported, structured APB data for one CNK.
 *
 * @return ?array{product: array<string, mixed>, names: list<array<string, mixed>>, prices: list<array<string, mixed>>, gtins: list<string>, tariffs: array{tar23: list<array<string, mixed>>, tar30: list<array<string, mixed>>, tar31: list<array<string, mixed>>, attestations: list<array<string, mixed>>}}
 */
function grompil_apb_product_info_by_cnk(string $cnk): ?array
{
    $cnk = trim($cnk);
    if (preg_match('/^[0-9]{7}$/D', $cnk) !== 1) {
        return null;
    }

    $productResult = db_query_params(
        'apb_products.info_product',
        "SELECT cnk, source_supplement_date, change_type,
                substring(source_record FROM 46 FOR 1) AS apb_status,
                imported_at
         FROM public.xt_apb_tar_product WHERE cnk=$1",
        [$cnk]
    );
    $product = $productResult ? pg_fetch_assoc($productResult) : false;
    if (!$product) {
        return null;
    }

    $fetchRows = static function (string $queryName, string $sql) use ($cnk): array {
        $result = db_query_params($queryName, $sql, [$cnk]);
        $rows = [];
        while ($result && $row = pg_fetch_assoc($result)) {
            $rows[] = $row;
        }
        return $rows;
    };

    $names = $fetchRows(
        'apb_products.info_names',
        'SELECT synonym_no, name_nl, name_fr FROM public.xt_apb_tar_name WHERE cnk=$1 ORDER BY synonym_no'
    );
    $prices = $fetchRows(
        'apb_products.info_prices',
        'SELECT price_effective_date, vat_percent, public_price, reimbursement_basis, ex_factory_price,
                risk_reimbursement_basis, pharmacy_price
         FROM public.xt_apb_tar_price WHERE cnk=$1 ORDER BY price_effective_date DESC'
    );
    $gtinRows = $fetchRows(
        'apb_products.info_gtins',
        'SELECT gtin FROM public.xt_apb_tar_gtin WHERE cnk=$1 ORDER BY gtin'
    );
    $tariffs = [
        'tar23' => $fetchRows(
            'apb_products.info_tar23',
            'SELECT source_supplement_date, valid_from, valid_until FROM public.xt_apb_tar23_rule WHERE cnk=$1 ORDER BY valid_from DESC NULLS LAST, source_supplement_date DESC'
        ),
        'tar30' => $fetchRows(
            'apb_products.info_tar30',
            'SELECT source_supplement_date, change_type, effective_date FROM public.xt_apb_tar30_rule WHERE cnk=$1 ORDER BY effective_date DESC NULLS LAST, source_supplement_date DESC'
        ),
        'tar31' => $fetchRows(
            'apb_products.info_tar31',
            'SELECT source_supplement_date, effective_date FROM public.xt_apb_tar31_rule WHERE cnk=$1 ORDER BY effective_date DESC NULLS LAST, source_supplement_date DESC'
        ),
        'attestations' => $fetchRows(
            'apb_products.info_attestations',
            'SELECT source_supplement_date, attestation_class_code FROM public.xt_apb_tar_attestation_class WHERE cnk=$1 ORDER BY source_supplement_date DESC, attestation_class_code'
        ),
    ];

    return [
        'product' => $product,
        'names' => $names,
        'prices' => $prices,
        'gtins' => array_values(array_map(static fn (array $row): string => (string) $row['gtin'], $gtinRows)),
        'tariffs' => $tariffs,
    ];
}
