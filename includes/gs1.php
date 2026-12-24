<?php
/** Shared GS1 Data Matrix parsing and APB GTIN lookup helpers. */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/** Extract the fixed-length GTIN from a GS1 Data Matrix payload. */
function grompil_gs1_data_matrix_gtin(string $value): ?string
{
    $value = trim($value);
    $value = preg_replace('/[\r\n]+/', '', $value) ?? '';
    $value = preg_replace('/^\]d2/i', '', $value) ?? '';
    if (preg_match('/^\(01\)([0-9]{14})/', $value, $match) === 1
        || preg_match('/^01([0-9]{14})/', $value, $match) === 1) {
        return $match[1];
    }
    return null;
}

/** Resolve a GTIN-8/12/13/14 to its APB CNK, preserving leading zeroes. */
function grompil_gtin_to_cnk(string $value): ?string
{
    $digits = preg_replace('/[ .-]/', '', trim($value)) ?? '';
    if (preg_match('/^[0-9]{8,14}$/D', $digits) !== 1) {
        return null;
    }
    static $tableAvailable = null;
    if ($tableAvailable === null) {
        $availability = db_query_params(
            'gs1.apb_gtin_table_available',
            "SELECT to_regclass('public.xt_apb_tar_gtin') IS NOT NULL AS available"
        );
        $tableAvailable = $availability && pg_fetch_result($availability, 0, 'available') === 't';
    }
    if (!$tableAvailable) {
        return null;
    }
    $result = db_query_params(
        'gs1.apb_gtin_to_cnk',
        'SELECT cnk FROM public.xt_apb_tar_gtin WHERE gtin = $1 ORDER BY cnk LIMIT 1',
        [str_pad($digits, 14, '0', STR_PAD_LEFT)]
    );
    $cnk = $result ? pg_fetch_result($result, 0, 'cnk') : false;
    return $cnk === false || $cnk === null ? null : (string) $cnk;
}

/**
 * Classify and normalize a product-search input shared by product lookup screens.
 * Text remains unchanged for each catalogue's own name-search strategy.
 *
 * @return array{type:string,original:string,value:string,gtin:?string,cnk:?string}
 */
function grompil_product_search_input(string $query): array
{
    $original = trim($query);
    $dataMatrixGtin = grompil_gs1_data_matrix_gtin($original);
    if ($dataMatrixGtin !== null) {
        return [
            'type' => 'gs1',
            'original' => $original,
            'value' => $dataMatrixGtin,
            'gtin' => $dataMatrixGtin,
            'cnk' => grompil_gtin_to_cnk($dataMatrixGtin),
        ];
    }

    if (preg_match('/^[0-9 .-]+$/D', $original) === 1) {
        $digits = preg_replace('/[ .-]/', '', $original) ?? '';
        if (strlen($digits) <= 7) {
            return ['type' => 'cnk', 'original' => $original, 'value' => $digits, 'gtin' => null, 'cnk' => $digits];
        }
        if (strlen($digits) >= 8 && strlen($digits) <= 14) {
            $gtin = str_pad($digits, 14, '0', STR_PAD_LEFT);
            return [
                'type' => 'gtin',
                'original' => $original,
                'value' => $digits,
                'gtin' => $gtin,
                'cnk' => grompil_gtin_to_cnk($gtin),
            ];
        }
        return ['type' => 'invalid_identifier', 'original' => $original, 'value' => $digits, 'gtin' => null, 'cnk' => null];
    }

    return ['type' => 'text', 'original' => $original, 'value' => $original, 'gtin' => null, 'cnk' => null];
}

/** Resolve typed CNK, EAN, or GS1 input to a CNK when possible. */
function grompil_product_search_cnk(string $query): ?string
{
    $input = grompil_product_search_input($query);
    return $input['cnk'] !== null && $input['cnk'] !== '' ? $input['cnk'] : null;
}
