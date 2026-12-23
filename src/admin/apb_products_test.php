<?php
/** Platform-only read-only test screen for APB TAR product, price and GTIN data. */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
$currentUser = grompil_require_module_access('apb-products-test.php');
if (($currentUser['company_id'] ?? null) !== null || !is_platform_operator($currentUser)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
}
require_once GROMPIL_ROOT . '/includes/apb_products.php';

$rawQuery = $_GET['q'] ?? '';
$query = is_scalar($rawQuery) ? trim((string) $rawQuery) : '';
$rows = [];
$error = false;
if ($query !== '') {
    try {
        $rows = grompil_apb_product_search($query);
    } catch (Throwable $exception) {
        error_log('APB product test lookup failed: ' . $exception->getMessage());
        $error = true;
    }
}

$rowsHtml = '';
foreach ($rows as $row) {
    $rowsHtml .= '<tr><td><code>' . e((string) $row['cnk']) . '</code></td>'
        . '<td>' . e((string) ($row['name_nl'] ?? '')) . '</td>'
        . '<td>' . e((string) ($row['name_fr'] ?? '')) . '</td>'
        . '<td>' . e((string) ($row['price_effective_date'] ?? '—')) . '</td>'
        . '<td class="text-end">' . e((string) ($row['public_price'] ?? '—')) . '</td>'
        . '<td class="text-end">' . e((string) ($row['reimbursement_basis'] ?? '—')) . '</td>'
        . '<td class="text-end">' . e((string) ($row['pharmacy_price'] ?? '—')) . '</td>'
        . '<td><code>' . e((string) ($row['gtin'] ?? '—')) . '</code></td></tr>';
}

page_start(fn_t('apb_products_test_title'), $currentUser);
echo fn_templateRender('apb_products_test.html', [
    'apb_products_test_title' => fn_t('apb_products_test_title'),
    'apb_products_test_intro' => fn_t('apb_products_test_intro'),
    'apb_products_test_query_label' => fn_t('apb_products_test_query_label'),
    'apb_products_test_help' => fn_t('apb_products_test_help'),
    'apb_products_test_search' => fn_t('apb_products_test_search'),
    'apb_products_test_query' => $query,
    'apb_products_test_no_results' => fn_t('apb_products_test_no_results'),
    'apb_products_test_unavailable' => fn_t('apb_products_test_unavailable'),
    '_apb_products_test_results' => $error
        ? '<div class="alert alert-danger">' . e(fn_t('apb_products_test_unavailable')) . '</div>'
        : ($query !== '' && $rows === [] ? '<div class="alert alert-info">' . e(fn_t('apb_products_test_no_results')) . '</div>'
            : ($rows === [] ? '' : '<div class="table-responsive"><table class="table table-striped align-middle"><thead><tr>'
                . '<th>CNK</th><th>NL</th><th>FR</th><th>' . e(fn_t('apb_products_test_price_date')) . '</th>'
                . '<th class="text-end">' . e(fn_t('apb_products_test_public_price')) . '</th>'
                . '<th class="text-end">' . e(fn_t('apb_products_test_reimbursement')) . '</th>'
                . '<th class="text-end">' . e(fn_t('apb_products_test_pharmacy_price')) . '</th><th>GTIN</th>'
                . '</tr></thead><tbody>' . $rowsHtml . '</tbody></table></div>')),
]);
page_end();
