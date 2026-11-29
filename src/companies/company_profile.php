<?php
/**
 * @date_cre: Sun 2026-11-29
 * @date_mut: Sun 2026-11-29 21:47:00
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Lets a company administrator manage the active company's administrative data.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:company_profile
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/contact_locations.php';
require_once GROMPIL_ROOT . '/includes/company_admin.php';
require_once GROMPIL_ROOT . '/includes/kbo.php';

$user = require_login();
$company = require_company_context($user);
if (!grompil_can_access_module('company-profile.php', $user, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
}
$companyId = (int) $company['id'];
$messageKey = '';
$fields = [
    'name' => (string) ($company['name'] ?? ''),
    'enterprise_number' => '',
    'vat_number' => '',
    'apb_number' => '',
    'bank_account_number' => '',
    'billing_email' => '',
    'phone' => '',
    ...grompil_empty_address(),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'kbo_lookup') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['message' => fn_t('access_denied')]);
        exit;
    }
    $digits = preg_replace('/\D+/', '', (string) ($_POST['number'] ?? '')) ?? '';
    try {
        echo json_encode(['kbo' => grompil_kbo_lookup($digits)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        $message = $error->getMessage();
        $errorKey = match (true) {
            $message === 'kbo_not_configured' => 'company_kbo_not_configured',
            $message === 'kbo_weekly_limit_reached' => 'company_kbo_weekly_limit',
            $message === 'kbo_service_quota_exceeded' => 'company_kbo_service_quota_exceeded',
            $message === 'kbo_terms_not_accepted' => 'company_kbo_terms_not_accepted',
            $message === 'kbo_authentication_failed' => 'company_kbo_authentication_failed',
            str_starts_with($message, 'kbo_transport_error:') || str_starts_with($message, 'kbo_http_error:') => 'company_kbo_service_unavailable',
            default => 'company_kbo_failed',
        };
        http_response_code(503);
        echo json_encode(['message' => fn_t($errorKey)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($fields) as $field) {
        $fields[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $fields['billing_email'] = strtolower($fields['billing_email']);
    $normalizedVatNumber = grompil_normalize_be_vat_number($fields['vat_number']);
    $vatNumberValid = $normalizedVatNumber !== null;
    if ($vatNumberValid) {
        $fields['vat_number'] = $normalizedVatNumber;
    }
    $fields['country_code'] = strtoupper($fields['country_code'] ?: 'BE');
    $fields['lambert72_x'] = grompil_address_coordinate($fields['lambert72_x'], -1000000, 1000000, 3) ?? '';
    $fields['lambert72_y'] = grompil_address_coordinate($fields['lambert72_y'], -1000000, 1000000, 3) ?? '';
    $fields['wgs84_latitude'] = grompil_address_coordinate($fields['wgs84_latitude'], -90, 90, 7) ?? '';
    $fields['wgs84_longitude'] = grompil_address_coordinate($fields['wgs84_longitude'], -180, 180, 7) ?? '';
    $iban = grompil_normalize_valid_iban($fields['bank_account_number']);
    $valid = $fields['name'] !== ''
        && (function_exists('mb_strlen') ? mb_strlen($fields['name']) <= 160 : strlen($fields['name']) <= 640)
        && ($fields['billing_email'] === '' || filter_var($fields['billing_email'], FILTER_VALIDATE_EMAIL))
        && $vatNumberValid
        && preg_match('/^[A-Z]{2}$/D', $fields['country_code']) === 1
        && $iban !== null
        && grompil_address_selection_allowed($fields, isset($_POST['manual_address_without_coordinates']));
    if (!$valid) {
        $messageKey = !$vatNumberValid ? 'company_vat_number_invalid'
            : ($iban === null ? 'company_bank_account_invalid' : 'company_profile_invalid');
    } else {
        $transaction = (bool) db_query_params('company_profile.save.begin', 'BEGIN');
        $saved = $transaction && (bool) db_query_params(
            'company_profile.save.company',
            'UPDATE bt_companies SET name=$1, enterprise_number=$2, vat_number=$3, apb_number=$4,
                bank_account_number=$5, updated_at=now() WHERE id=$6',
            [$fields['name'], $fields['enterprise_number'], $fields['vat_number'], $fields['apb_number'], $iban, $companyId]
        );
        if ($saved) {
            $saved = grompil_save_company_contact($companyId, 'email', 'billing', $fields['billing_email'])
                && grompil_save_company_contact($companyId, 'phone', 'main', $fields['phone'])
                && grompil_save_company_head_office($companyId, $fields);
        }
        $committed = $saved && (bool) db_query_params('company_profile.save.commit', 'COMMIT');
        if (!$committed && $transaction) {
            db_query_params('company_profile.save.rollback', 'ROLLBACK');
        }
        $messageKey = $committed ? 'company_profile_saved' : 'company_profile_save_failed';
        if ($committed) {
            $company['name'] = $fields['name'];
        }
    }
}

$companyResult = db_query_params(
    'company_profile.load',
    'SELECT name, enterprise_number, vat_number, apb_number, bank_account_number FROM bt_companies WHERE id=$1',
    [$companyId]
);
$storedCompany = $companyResult ? pg_fetch_assoc($companyResult) : false;
if ($storedCompany) {
    foreach (['name', 'enterprise_number', 'vat_number', 'apb_number', 'bank_account_number'] as $field) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $messageKey === 'company_profile_saved') {
            $fields[$field] = (string) $storedCompany[$field];
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $messageKey === 'company_profile_saved') {
    $fields = array_replace($fields, grompil_company_head_office($companyId));
    $contactResult = db_query_params(
        'company_profile.load_contacts',
        "SELECT contact_type_key, purpose_key, contact_value FROM dt_company_contacts
         WHERE company_id=$1 AND is_active AND ((contact_type_key='email' AND purpose_key='billing') OR (contact_type_key='phone' AND purpose_key='main'))",
        [$companyId]
    );
    while ($contactResult && $contact = pg_fetch_assoc($contactResult)) {
        $fields[$contact['contact_type_key'] === 'email' ? 'billing_email' : 'phone'] = (string) $contact['contact_value'];
    }
}

page_start(fn_t('company_profile_title'), $user);
echo fn_templateRender('company_profile.html', [
    '_message_html' => $messageKey === '' ? '' : '<div class="alert ' . ($messageKey === 'company_profile_saved' ? 'alert-success' : 'alert-danger') . '" role="status">' . e(fn_t($messageKey)) . '</div>',
    'company_name' => e((string) $company['name']),
    'name_value' => e($fields['name']),
    'enterprise_number_value' => e($fields['enterprise_number']),
    'vat_number_value' => e($fields['vat_number'] === '' ? 'BE'
        : (str_starts_with(strtoupper($fields['vat_number']), 'BE') ? strtoupper($fields['vat_number']) : 'BE' . $fields['vat_number'])),
    'apb_number_value' => e($fields['apb_number']),
    'bank_account_number_value' => e($fields['bank_account_number']),
    'billing_email_value' => e($fields['billing_email']),
    'phone_value' => e($fields['phone']),
    'country_code_value' => e($fields['country_code']),
    '_address_fields_html' => fn_templateRender('address_fields.html', [
        'address_prefix' => 'company-profile-address',
        'address_autosave' => '0',

        'address_title' => fn_t('address_title'), 'address_lookup_flow_help' => fn_t('address_lookup_flow_help'),
        'address_lookup_no_results' => fn_t('address_lookup_no_results'), 'address_postal_reminder' => fn_t('address_postal_reminder'),
        'address_select_required' => fn_t('address_select_required'), 'address_manual_prompt' => fn_t('address_manual_prompt'),
        'address_manual_required' => fn_t('address_manual_required'), 'address_manual_confirm' => fn_t('address_manual_confirm'),
        'address_country_code_value' => e($fields['country_code']), 'address_reference_id_value' => e($fields['address_reference_id']),
        'lambert72_x_value' => e($fields['lambert72_x']), 'lambert72_y_value' => e($fields['lambert72_y']),
        'wgs84_latitude_value' => e($fields['wgs84_latitude']), 'wgs84_longitude_value' => e($fields['wgs84_longitude']),
        'street_reference_id_value' => '', 'street_value' => e($fields['street']), 'house_number_value' => e($fields['house_number']),
        'box_number_value' => e($fields['box_number']), 'postal_code_value' => e($fields['postal_code']), 'city_value' => e($fields['city']),
    ]),
    '_csrf_field_html' => csrf_field(),
    'kbo_lookup_label' => fn_t('company_kbo_lookup'),
    'company_bank_account_valid' => fn_t('company_bank_account_valid'),
]);
page_end();
