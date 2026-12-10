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
 * @description: Manages company-specific links and ordering settings for wholesalers.
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
$user = require_login();
$company = require_company_context($user);
if (!grompil_can_access_module('company-wholesalers.php', $user, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}
$companyId = (int) $company['id'];
$userCode = (string) $user['user_code'];
$resultKey = match ((string) ($_GET['result'] ?? '')) {
    'saved' => 'company_wholesalers_saved',
    'invalid' => 'company_wholesalers_invalid',
    'failed' => 'company_wholesalers_failed',
    'inactive' => 'company_wholesalers_inactive',
    default => '',
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $relationId = filter_var($_POST['relation_id'] ?? 0, FILTER_VALIDATE_INT);
    $relationId = is_int($relationId) && $relationId > 0 ? $relationId : 0;
    $wholesalerId = filter_var($_POST['wholesaler_company_id'] ?? 0, FILTER_VALIDATE_INT);
    $wholesalerId = is_int($wholesalerId) && $wholesalerId > 0 ? $wholesalerId : 0;
    $result = 'invalid';

    if ($action === 'save' && $wholesalerId > 0) {
        $reference = trim(is_scalar($_POST['supplier_account_reference'] ?? null) ? (string) $_POST['supplier_account_reference'] : '');
        $method = (string) ($_POST['order_method'] ?? 'manual');
        $validWholesaler = db_query_params(
            'company_wholesalers.validate_company',
            'SELECT company.id FROM bt_companies company
             JOIN ft_dd_varia classification ON classification.id=company.company_classification_id
             WHERE company.id=$1 AND company.is_active AND company.id<>$2
               AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'',
            [$wholesalerId, $companyId]
        );
        if (pg_num_rows($validWholesaler) === 1 && strlen($reference) <= 120
            && in_array($method, ['manual', 'electronic', 'other'], true)) {
            if ($relationId > 0) {
                $saved = db_query_params(
                    'company_wholesalers.update',
                    'UPDATE ct_company_wholesalers
                     SET supplier_account_reference=$3, order_method=$4,
                         is_active=TRUE, updated_by_user_code=$5, updated_at=now()
                     WHERE company_id=$1 AND id=$2 AND wholesaler_company_id=$6',
                    [$companyId, $relationId, $reference, $method, $userCode, $wholesalerId]
                );
            } else {
                $saved = db_query_params(
                    'company_wholesalers.insert',
                    'INSERT INTO ct_company_wholesalers
                        (company_id, wholesaler_company_id, supplier_account_reference, order_method,
                         created_by_user_code, updated_by_user_code)
                     VALUES ($1, $2, $3, $4, $5, $5)
                     ON CONFLICT (company_id, wholesaler_company_id) DO UPDATE
                     SET supplier_account_reference=EXCLUDED.supplier_account_reference,
                         order_method=EXCLUDED.order_method, is_active=TRUE,
                         updated_by_user_code=EXCLUDED.updated_by_user_code, updated_at=now()',
                    [$companyId, $wholesalerId, $reference, $method, $userCode]
                );
            }
            $result = $saved && pg_affected_rows($saved) > 0 ? 'saved' : 'failed';
        }
    } elseif ($action === 'deactivate' && $relationId > 0) {
        $deactivated = db_query_params(
            'company_wholesalers.deactivate',
            'UPDATE ct_company_wholesalers SET is_active=FALSE, updated_by_user_code=$3, updated_at=now()
             WHERE company_id=$1 AND id=$2 AND is_active',
            [$companyId, $relationId, $userCode]
        );
        $result = $deactivated && pg_affected_rows($deactivated) === 1 ? 'inactive' : 'failed';
    }
    redirect('company-wholesalers.php?result=' . rawurlencode($result));
}

$availableResult = db_query_params(
    'company_wholesalers.available_companies',
    'SELECT company.id, company.name, company.slug
     FROM bt_companies company
     JOIN ft_dd_varia classification ON classification.id=company.company_classification_id
     WHERE company.is_active AND company.id<>$1
       AND classification.list_key=\'company_classification\' AND classification."key"=\'wholesaler\'
     ORDER BY lower(company.name), company.slug',
    [$companyId]
);
$available = [];
while ($availableResult && $row = pg_fetch_assoc($availableResult)) {
    $available[] = $row;
}
$relationsResult = db_query_params(
    'company_wholesalers.list',
    'SELECT relation.id, relation.wholesaler_company_id, relation.supplier_account_reference,
            relation.order_method, relation.is_active, company.name, company.slug
     FROM ct_company_wholesalers relation
     JOIN bt_companies company ON company.id=relation.wholesaler_company_id
     JOIN ft_dd_varia classification ON classification.id=company.company_classification_id
     WHERE relation.company_id=$1 AND classification.list_key=\'company_classification\'
       AND classification."key"=\'wholesaler\'
     ORDER BY relation.is_active DESC, lower(company.name), company.slug',
    [$companyId]
);
$relations = [];
while ($relationsResult && $row = pg_fetch_assoc($relationsResult)) {
    $relations[] = $row;
}

$alert = $resultKey !== ''
    ? '<div class="alert ' . ($resultKey === 'company_wholesalers_saved' ? 'alert-success' : 'alert-danger') . '" role="status">' . e(fn_t($resultKey)) . '</div>'
    : '';
$options = '<option value="">' . e(fn_t('company_wholesalers_select')) . '</option>';
foreach ($available as $wholesaler) {
    $options .= '<option value="' . (int) $wholesaler['id'] . '">' . e($wholesaler['name'] . ' · ' . $wholesaler['slug']) . '</option>';
}
$csrf = csrf_field();
$rows = '';
foreach ($relations as $relation) {
    $active = $relation['is_active'] === 't';
    $rows .= '<div class="card mb-3"><div class="card-body bg-body-tertiary"><form method="post" class="row g-3 align-items-end">'
        . $csrf . '<input id=field-139299 type="hidden" name="relation_id" value="' . (int) $relation['id'] . '">'
        . '<input id=field-220157 type="hidden" name="wholesaler_company_id" value="' . (int) $relation['wholesaler_company_id'] . '">'
        . '<div class="col-lg-4"><label class="form-label">' . e(fn_t('company_wholesalers_company')) . '</label><input id=field-675197 class="form-control" value="' . e($relation['name'] . ' · ' . $relation['slug']) . '" readonly></div>'
        . '<div class="col-lg-3"><label class="form-label">' . e(fn_t('company_wholesalers_account_reference')) . '</label><input id=field-332418 class="form-control" name="supplier_account_reference" maxlength="120" value="' . e($relation['supplier_account_reference']) . '"></div>'
        . '<div class="col-lg-3"><label class="form-label">' . e(fn_t('company_wholesalers_order_method')) . '</label><select id=field-918280 class="form-select" name="order_method">';
    foreach (['manual', 'electronic', 'other'] as $method) {
        $rows .= '<option value="' . $method . '"' . ($relation['order_method'] === $method ? ' selected' : '') . '>'
            . e(fn_t('company_wholesalers_method_' . $method)) . '</option>';
    }
    $rows .= '</select></div><div class="col-lg-2 d-flex gap-2">'
        . '<button class="btn btn-primary" type="submit" name="action" value="save">' . e(fn_t('save')) . '</button>'
        . ($active ? '<button class="btn btn-outline-danger" type="submit" name="action" value="deactivate" formnovalidate>' . e(fn_t('company_wholesalers_deactivate')) . '</button>'
            : '<span class="badge text-bg-secondary align-self-center">' . e(fn_t('inactive')) . '</span>')
        . '</div></form><p class="small text-secondary mb-0 mt-2"><code>' . e($relation['slug']) . '</code> · ' . e($relation['name']) . '</p></div></div>';
}
if ($rows === '') {
    $rows = '<p class="text-secondary">' . e(fn_t('company_wholesalers_empty')) . '</p>';
}
$addForm = '';
if ($available !== []) {
    $methodOptions = '';
    foreach (['manual', 'electronic', 'other'] as $method) {
        $methodOptions .= '<option value="' . $method . '">' . e(fn_t('company_wholesalers_method_' . $method)) . '</option>';
    }
    $addForm = '<section class="card shadow-sm"><div class="card-header fw-semibold">' . e(fn_t('company_wholesalers_add')) . '</div><div class="card-body bg-body-tertiary">'
        . '<form method="post" class="row g-3 align-items-end">' . $csrf
        . '<div class="col-lg-4"><label class="form-label" for="wholesaler-company">' . e(fn_t('company_wholesalers_company')) . '</label><select class="form-select" id="wholesaler-company" name="wholesaler_company_id" required>' . $options . '</select></div>'
        . '<div class="col-lg-3"><label class="form-label" for="wholesaler-account">' . e(fn_t('company_wholesalers_account_reference')) . '</label><input class="form-control" id="wholesaler-account" name="supplier_account_reference" maxlength="120"></div>'
        . '<div class="col-lg-3"><label class="form-label" for="wholesaler-method">' . e(fn_t('company_wholesalers_order_method')) . '</label><select class="form-select" id="wholesaler-method" name="order_method">' . $methodOptions . '</select></div>'
        . '<div class="col-lg-2"><button class="btn btn-primary w-100" type="submit" name="action" value="save">' . e(fn_t('company_wholesalers_add')) . '</button></div></form><p class="small text-secondary mt-3 mb-0">' . e(fn_t('company_wholesalers_help')) . '</p></div></section>';
} else {
    $addForm = '<div class="alert alert-info">' . e(fn_t('company_wholesalers_no_registered_companies')) . '</div>';
}

page_start(fn_t('company_wholesalers_title'), $user);
echo '<main class="container py-4">' . $alert
    . '<div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4"><div><h1 class="h2">' . e(fn_t('company_wholesalers_title')) . '</h1><p class="text-secondary mb-0">' . e(fn_t('company_wholesalers_intro')) . '</p></div>'
    . '<a class="btn btn-outline-secondary" href="company-products.php?order_roll=1">' . e(fn_t('company_wholesalers_back_to_order_roll')) . '</a></div>'
    . '<section class="mb-4"><h2 class="h5">' . e(fn_t('company_wholesalers_linked')) . '</h2>' . $rows . '</section>' . $addForm . '</main>';
page_end();
