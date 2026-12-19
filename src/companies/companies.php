<?php
/**
 * @date_cre: Wed 2026-10-14 22:45:51
 * @date_mut: Sun 2026-11-29 21:40:05
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages SaaS companies and their settings.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:companies
 */

declare(strict_types=1);



require GROMPIL_ROOT . '/includes/bootstrap.php';
$companiesQuery = static function (string $operation, string $sql, array $params = []): PgSql\Result|false {
    try {
        return db_query_params($operation, $sql, $params);
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
};
require_once GROMPIL_ROOT . '/includes/company_admin.php';
require_once GROMPIL_ROOT . '/includes/kbo.php';
$currentUser = grompil_require_module_access('companies.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'kbo_lookup') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['message' => fn_t('access_denied')]);
        exit;
    }
    $lookupNumber = strtoupper(trim((string) ($_POST['number'] ?? '')));
    $lookupNumber = preg_replace('/[.\s]+/u', '', $lookupNumber) ?? '';
    $digits = str_starts_with($lookupNumber, 'BE') ? substr($lookupNumber, 2) : $lookupNumber;
    if (preg_match('/^\d{9,10}$/D', $digits) !== 1) {
        http_response_code(422);
        echo json_encode(['message' => fn_t('company_enterprise_number_invalid')], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    try {
        $details = grompil_kbo_lookup($digits);
        echo json_encode(['kbo' => $details], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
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
$messageKey = '';
$languages = ['NL', 'FR', 'EN', 'DE'];
$publicEnabled = false;
$companyId = (int) ($_GET['edit'] ?? $_POST['id'] ?? 0);
$numberStatusOptions = dd_varia_get_options('company_number_status', '_root');
$allNumberStatusOptions = dd_varia_get_options('company_number_status', '_root', true);
$companyClassOptions = dd_varia_get_options('company_classification', '_root');
$companyClassIds = array_column($companyClassOptions, 'id', 'key');
$companyClassKeys = array_keys($companyClassIds);
$activeNumberStatusKeys = array_column($numberStatusOptions, 'key');
$existingNumberStatuses = [];
if ($companyId > 0) {
    $statusResult = $companiesQuery(
        'companies.load_number_status',
        'SELECT enterprise_number_status, vat_number_status FROM bt_companies WHERE id = $1',
        [$companyId]
    );
    $statusRow = $statusResult ? pg_fetch_assoc($statusResult) : false;
    if (is_array($statusRow)) {
        $existingNumberStatuses = $statusRow;
    }
}
$initialAdminEmail = strtolower(trim((string) ($_POST['initial_admin_email'] ?? '')));
$fields = [
    'slug' => trim((string) ($_POST['slug'] ?? '')),
    'name' => trim((string) ($_POST['name'] ?? '')),
    'company_classification_key' => trim((string) ($_POST['company_classification_key'] ?? 'unassigned')),
    'enterprise_number' => trim((string) ($_POST['company_enterprise_number'] ?? $_POST['enterprise_number'] ?? '')),
    'enterprise_number_status' => trim((string) ($_POST['enterprise_number_status'] ?? 'unknown')),
    'vat_number' => trim((string) ($_POST['vat_number'] ?? '')),
    'apb_number' => trim((string) ($_POST['apb_number'] ?? '')),
    'bank_account_number' => trim((string) ($_POST['bank_account_number'] ?? '')),
    'vat_number_status' => trim((string) ($_POST['vat_number_status'] ?? 'unknown')),
    'billing_email' => strtolower(trim((string) ($_POST['billing_email'] ?? ''))),
    'phone' => trim((string) ($_POST['phone'] ?? '')),
    'street' => trim((string) ($_POST['street'] ?? '')),
    'house_number' => trim((string) ($_POST['house_number'] ?? '')),
    'box_number' => trim((string) ($_POST['box_number'] ?? '')),
    'postal_code' => trim((string) ($_POST['postal_code'] ?? '')),
    'city' => trim((string) ($_POST['city'] ?? '')),
    'address_reference_id' => trim((string) ($_POST['address_reference_id'] ?? '')),
    'lambert72_x' => grompil_address_coordinate($_POST['lambert72_x'] ?? '', -1000000, 1000000, 3) ?? '',
    'lambert72_y' => grompil_address_coordinate($_POST['lambert72_y'] ?? '', -1000000, 1000000, 3) ?? '',
    'wgs84_latitude' => grompil_address_coordinate($_POST['wgs84_latitude'] ?? '', -90, 90, 7) ?? '',
    'wgs84_longitude' => grompil_address_coordinate($_POST['wgs84_longitude'] ?? '', -180, 180, 7) ?? '',
    'country_code' => strtoupper(trim((string) ($_POST['country_code'] ?? 'BE'))),
    'default_language' => strtoupper(trim((string) ($_POST['default_language'] ?? 'NL'))),
    'store_theme' => trim((string) ($_POST['store_theme'] ?? 'default')),
    'store_logo_file' => trim((string) ($_POST['store_logo_file'] ?? '')),
    'store_hero_image_file' => trim((string) ($_POST['store_hero_image_file'] ?? '')),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'toggle_public') {
        $companyId = (int) ($_POST['id'] ?? 0);
        $isPublic = ($_POST['is_public'] ?? '') === '1';
        $result = $companiesQuery(
            'companies.toggle_public',
            'UPDATE bt_companies SET is_public=$1, updated_at=now() WHERE id=$2',
            [$isPublic ? 'true' : 'false', $companyId]
        );
        $messageKey = $result && pg_affected_rows($result) === 1
            ? ($isPublic ? 'company_public_enabled' : 'company_public_disabled')
            : 'company_public_update_failed';
    } else {
        $companyId = (int) ($_POST['id'] ?? 0);
        $normalizedVatNumber = grompil_normalize_be_vat_number($fields['vat_number']);
        $vatNumberValid = $normalizedVatNumber !== null;
        $normalizedEnterpriseNumber = grompil_normalize_be_enterprise_number($fields['enterprise_number']);
        $enterpriseNumberValid = $normalizedEnterpriseNumber !== null;
        if ($enterpriseNumberValid) {
            $fields['enterprise_number'] = $normalizedEnterpriseNumber;
        }
        if ($vatNumberValid) {
            $fields['vat_number'] = $normalizedVatNumber;
        }
        if ($fields['enterprise_number'] === '' && $fields['enterprise_number_status'] === 'known'
            && in_array('unknown', $activeNumberStatusKeys, true)) {
            $fields['enterprise_number_status'] = 'unknown';
        }
        if ($fields['vat_number'] === '' && $fields['vat_number_status'] === 'known'
            && in_array('unknown', $activeNumberStatusKeys, true)) {
            $fields['vat_number_status'] = 'unknown';
        }
        $isActive = isset($_POST['is_active']) ? 'true' : 'false';
        $isPublic = isset($_POST['is_public']) ? 'true' : 'false';
        $publicEnabled = isset($_POST['is_public']);
        $enterpriseStatusValid = in_array($fields['enterprise_number_status'], $activeNumberStatusKeys, true)
            || ($companyId > 0 && $fields['enterprise_number_status'] === ($existingNumberStatuses['enterprise_number_status'] ?? null));
        $vatStatusValid = in_array($fields['vat_number_status'], $activeNumberStatusKeys, true)
            || ($companyId > 0 && $fields['vat_number_status'] === ($existingNumberStatuses['vat_number_status'] ?? null));
        $numberStatusesValid = $enterpriseStatusValid && $vatStatusValid
            && ($fields['enterprise_number_status'] !== 'known' || $fields['enterprise_number'] !== '')
            && ($fields['vat_number_status'] !== 'known' || $fields['vat_number'] !== '');
        $normalizedIban = grompil_normalize_valid_iban($fields['bank_account_number']);
        $requiresInitialAdmin = !in_array($fields['company_classification_key'], ['wholesaler', 'unassigned'], true);
        $slugValid = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $fields['slug']) === 1
            && strlen($fields['slug']) <= 80;
        $slugAvailable = true;
        if ($slugValid) {
            $slugCheck = $companiesQuery(
                'companies.slug_available',
                'SELECT 1 FROM bt_companies WHERE slug=$1 AND id<>$2 LIMIT 1',
                [$fields['slug'], $companyId]
            );
            $slugAvailable = $slugCheck === false || pg_num_rows($slugCheck) === 0;
        }
        $valid = $slugValid
            && $slugAvailable
            && $fields['name'] !== ''
            && in_array($fields['company_classification_key'], $companyClassKeys, true)
            && (function_exists('mb_strlen') ? mb_strlen($fields['name']) <= 160 : strlen($fields['name']) <= 640)
            && in_array($fields['default_language'], $languages, true)
            && preg_match('/^[A-Z]{2}$/', $fields['country_code']) === 1
            && ($fields['billing_email'] === '' || filter_var($fields['billing_email'], FILTER_VALIDATE_EMAIL))
            && $vatNumberValid
            && $enterpriseNumberValid
            && $normalizedIban !== null
            && ($companyId > 0 || !$requiresInitialAdmin || filter_var($initialAdminEmail, FILTER_VALIDATE_EMAIL))
            && array_key_exists($fields['store_theme'], ['default' => true] + array_fill_keys(array_map(
                static fn (string $path): string => basename(dirname($path)),
                glob(GROMPIL_ROOT . '/tmpl/themes/*/store.html') ?: []
            ), true))
            && preg_match('/^(?:|[A-Za-z0-9][A-Za-z0-9._-]{0,126}\\.(?:jpe?g|png|webp|gif))$/i', $fields['store_logo_file']) === 1
            && preg_match('/^(?:|[A-Za-z0-9][A-Za-z0-9._-]{0,126}\\.(?:jpe?g|png|webp|gif))$/i', $fields['store_hero_image_file']) === 1;
        $valid = $valid && grompil_address_selection_allowed(
            $fields,
            isset($_POST['manual_address_without_coordinates'])
        );

        if (!$valid || !$numberStatusesValid) {
            if (!$slugValid) {
                $messageKey = 'company_slug_invalid';
            } elseif (!$slugAvailable) {
                $messageKey = 'company_slug_taken';
            } elseif (!$enterpriseNumberValid) {
                $messageKey = 'company_enterprise_number_invalid';
            } elseif (!$vatNumberValid) {
                $messageKey = 'company_vat_number_invalid';
            } elseif ($normalizedIban === null) {
                $messageKey = 'company_bank_account_invalid';
            } elseif ($companyId === 0 && $requiresInitialAdmin && !filter_var($initialAdminEmail, FILTER_VALIDATE_EMAIL)) {
                $messageKey = 'company_admin_email_invalid';
            } elseif (!$numberStatusesValid) {
                $messageKey = 'company_number_status_invalid';
            } else {
                $messageKey = 'company_invalid';
            }
        } else {
            $values = array_values($fields);
            if ($companyId > 0) {
                $transaction = (bool) $companiesQuery('companies.update.begin', 'BEGIN');
                $result = $transaction ? $companiesQuery(
                    'companies.update',
                    'UPDATE bt_companies SET slug=$1, name=$2, company_classification_id=$3, enterprise_number=$4, enterprise_number_status=$5,
                        vat_number=$6, vat_number_status=$7, apb_number=$8, bank_account_number=$9,
                        default_language=$10, store_theme=$11, store_logo_file=$12, store_hero_image_file=$13,
                        is_active=$14, is_public=$15, updated_at=now() WHERE id=$16',
                    [
                        $fields['slug'], $fields['name'], $companyClassIds[$fields['company_classification_key']], $fields['enterprise_number'], $fields['enterprise_number_status'],
                        $fields['vat_number'], $fields['vat_number_status'], $fields['apb_number'], $normalizedIban, $fields['default_language'],
                        $fields['store_theme'], $fields['store_logo_file'], $fields['store_hero_image_file'],
                        $isActive, $isPublic, $companyId,
                    ]
                ) : false;
                if ($result) {
                    set_database_tenant_context($companyId, (string) $currentUser['user_code'], true);
                    $result = grompil_save_company_contact($companyId, 'email', 'billing', $fields['billing_email'])
                        && grompil_save_company_contact($companyId, 'phone', 'main', $fields['phone'])
                        && grompil_save_company_head_office($companyId, $fields);
                }
                $result = $result && (bool) $companiesQuery('companies.update.commit', 'COMMIT');
                if (!$result && $transaction) {
                    $companiesQuery('companies.update.rollback', 'ROLLBACK');
                }
            } else {
                $transaction = (bool) $companiesQuery('companies.create.begin', 'BEGIN');
                $insert = $transaction ? $companiesQuery(
                    'companies.create.insert',
                    'INSERT INTO bt_companies (
                        slug, name, company_classification_id, enterprise_number, enterprise_number_status, vat_number, vat_number_status,
                        default_language, store_theme, store_logo_file, store_hero_image_file,
                        apb_number, bank_account_number, is_active, is_public
                    ) VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13,$14,$15) RETURNING id',
                    [
                        $fields['slug'], $fields['name'], $companyClassIds[$fields['company_classification_key']], $fields['enterprise_number'], $fields['enterprise_number_status'],
                        $fields['vat_number'], $fields['vat_number_status'], $fields['default_language'],
                        $fields['store_theme'], $fields['store_logo_file'], $fields['store_hero_image_file'],
                        $fields['apb_number'], $normalizedIban,
                        $isActive, $isPublic,
                    ]
                ) : false;
                $createdCompany = $insert ? pg_fetch_assoc($insert) : false;
                $result = $createdCompany !== false;
                if ($result) {
                    set_database_tenant_context((int) $createdCompany['id'], (string) $currentUser['user_code'], true);
                    $result = grompil_save_company_contact((int) $createdCompany['id'], 'email', 'billing', $fields['billing_email'])
                        && grompil_save_company_contact((int) $createdCompany['id'], 'phone', 'main', $fields['phone'])
                        && grompil_save_company_head_office((int) $createdCompany['id'], $fields)
                        && seed_company_roles((int) $createdCompany['id'])
                        && (!$requiresInitialAdmin || create_initial_company_administrator(
                            (int) $createdCompany['id'],
                            $fields['name'],
                            $fields['slug'],
                            $initialAdminEmail,
                            $fields['default_language']
                        ));
                }
                $result = $result && (bool) $companiesQuery('companies.create.commit', 'COMMIT');
                if (!$result && $transaction) {
                    $companiesQuery('companies.create.rollback', 'ROLLBACK');
                }
            }
            $messageKey = $result ? 'company_saved' : 'company_save_failed';
            if ($result) {
                $fields = array_fill_keys(array_keys($fields), '');
                $fields['country_code'] = 'BE';
                $fields['company_classification_key'] = 'unassigned';
                $fields['default_language'] = 'NL';
                $fields['enterprise_number_status'] = 'unknown';
                $fields['vat_number_status'] = 'unknown';
                $fields['store_theme'] = 'default';
                $fields['enterprise_number'] = '';
                $fields['vat_number'] = '';
                $publicEnabled = false;
                $initialAdminEmail = '';
            }
        }
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $editResult = $companiesQuery(
        'companies.load_edit',
        'SELECT c.*, classification."key" AS company_classification_key
         FROM bt_companies c
         JOIN ft_dd_varia classification ON classification.id = c.company_classification_id
         WHERE c.id = $1 AND classification.list_key = $2',
        [(int) $_GET['edit'], 'company_classification']
    );
    $editing = $editResult ? pg_fetch_assoc($editResult) : null;
    if ($editing) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $publicEnabled = $editing['is_public'] === 't';
        }
        foreach ($fields as $key => $_value) {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                if (array_key_exists($key, $editing)) {
                    $fields[$key] = (string) $editing[$key];
                }
            }
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_database_tenant_context((int) $editing['id'], (string) $currentUser['user_code'], true);
            $contactResult = $companiesQuery(
                'companies.load_contacts',
                "SELECT contact_type_key, purpose_key, contact_value FROM dt_company_contacts
                 WHERE company_id = $1 AND is_active",
                [(int) $editing['id']]
            );
            while ($contactResult && $contact = pg_fetch_assoc($contactResult)) {
                if ($contact['contact_type_key'] === 'email' && $contact['purpose_key'] === 'billing') {
                    $fields['billing_email'] = (string) $contact['contact_value'];
                } elseif ($contact['contact_type_key'] === 'phone' && $contact['purpose_key'] === 'main') {
                    $fields['phone'] = (string) $contact['contact_value'];
                }
            }
            $fields = array_replace($fields, grompil_company_head_office((int) $editing['id']));
        }
    }
}

$companyResult = $companiesQuery(
    'companies.list',
    "SELECT c.*, classification.\"key\" AS company_classification_key,
            location.postal_code, location.city, location.wgs84_latitude, location.wgs84_longitude,
            count(cu.user_code) AS users_count
     FROM bt_companies AS c
     JOIN ft_dd_varia AS classification ON classification.id = c.company_classification_id
     LEFT JOIN LATERAL (
        SELECT postal_code, city, wgs84_latitude, wgs84_longitude FROM dt_company_locations
        WHERE company_id = c.id AND address_type_key = 'headquarters' AND is_active
        LIMIT 1
     ) AS location ON TRUE
     LEFT JOIN ct_company_users AS cu ON cu.company_id = c.id
     GROUP BY c.id, classification.\"key\", location.postal_code, location.city, location.wgs84_latitude, location.wgs84_longitude
     ORDER BY c.name"
);
$rows = '';
while ($companyResult && $company = pg_fetch_assoc($companyResult)) {
    $isPublic = $company['is_public'] === 't';
    $publicForm = '<form method="post" action="companies.php" class="d-inline">' . csrf_field()
        . '<input id=field-496989 type="hidden" name="action" value="toggle_public"><input id=field-556600 type="hidden" name="id" value="'
        . (int) $company['id'] . '"><input id=field-727012 type="hidden" name="is_public" value="' . ($isPublic ? '0' : '1') . '">'
        . '<button class="btn btn-sm ' . ($isPublic ? 'btn-outline-secondary' : 'btn-outline-success')
        . '" type="submit">' . e(fn_t($isPublic ? 'company_public_hide' : 'company_public_show')) . '</button></form>';
    $rows .= fn_templateRender('companies_row.html', [
        'company_name' => (string) $company['name'],
        'company_classification' => fn_t('company_classification_' . (string) $company['company_classification_key']),
        'company_classification_key' => (string) $company['company_classification_key'],
        'company_search' => implode(' ', array_filter([
            (string) $company['name'],
            (string) $company['slug'],
            (string) $company['enterprise_number'],
            (string) $company['vat_number'],
            (string) $company['postal_code'],
            (string) $company['city'],
        ], static fn (string $value): bool => $value !== '')),
        'company_slug' => (string) $company['slug'],
        '_company_location_html' => e(trim((string) $company['postal_code'] . ' ' . (string) $company['city']))
            . grompil_google_maps_link($company['wgs84_latitude'], $company['wgs84_longitude']),
        'company_language' => (string) $company['default_language'],
        'company_users_count' => (string) $company['users_count'],
        'company_status' => fn_t($company['is_active'] === 't' ? 'active' : 'inactive'),
        'company_public_status' => fn_t($isPublic ? 'company_public_status_on' : 'company_public_status_off'),
        'company_id' => (string) $company['id'],
        'edit' => fn_t('edit'),
        'company_members_link' => fn_t('company_members_link'),
        '_company_public_form_html' => $publicForm,
    ]);
}

$renderNumberStatusOptions = static function (string $selected, ?string $existingStatus) use ($numberStatusOptions, $allNumberStatusOptions): string {
    $options = $numberStatusOptions;
    $activeOptionKeys = array_column($options, 'key');
    $isStoredStatus = $existingStatus !== null && $selected === $existingStatus;
    if ($isStoredStatus && !in_array($selected, $activeOptionKeys, true)) {
        foreach ($allNumberStatusOptions as $option) {
            if ((string) $option['key'] === $selected) {
                $options[] = $option;
                break;
            }
        }
    }

    $html = '';
    foreach ($options as $option) {
        $key = (string) $option['key'];
        $label = (string) $option['label'];
        if (!$option['is_active']) {
            $label .= ' · ' . fn_t('inactive');
        }
        $html .= '<option value="' . e($key) . '"' . ($key === $selected ? ' selected' : '')
            . '>' . e($label) . '</option>';
    }
    return $html;
};

page_start(fn_t('companies_heading'), $currentUser, true);
$formCompanyId = $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($messageKey === 'company_saved' || ($_POST['action'] ?? '') === 'toggle_public')
    ? 0
    : $companyId;
$companyClassOptionsHtml = '';
$companyClassificationFilterOptionsHtml = '';
foreach ($companyClassOptions as $classOption) {
    $classKey = (string) $classOption['key'];
    $companyClassOptionsHtml .= '<option value="' . e($classKey) . '"'
        . ($fields['company_classification_key'] === $classKey ? ' selected' : '') . '>'
        . e((string) $classOption['label']) . '</option>';
    $companyClassificationFilterOptionsHtml .= '<option value="' . e($classKey) . '">'
        . e((string) $classOption['label']) . '</option>';
}
echo fn_templateRender('companies.html', [
    '_message_html' => $messageKey === '' ? '' : '<div class="alert alert-info" role="status">' . e(fn_t($messageKey)) . '</div>',
    'form_title' => fn_t($formCompanyId > 0 ? 'company_edit' : 'company_new'),
    'company_id' => $formCompanyId > 0 ? (string) $formCompanyId : '',
    '_company_form_action' => $formCompanyId > 0 ? 'companies.php?edit=' . $formCompanyId : 'companies.php',
    '_company_editor_open' => (
        (isset($_GET['new']) && $_GET['new'] === '1')
        || ($editing !== null && $_SERVER['REQUEST_METHOD'] !== 'POST')
        || ($_SERVER['REQUEST_METHOD'] === 'POST' && $messageKey !== '' && $messageKey !== 'company_saved'
            && ($_POST['action'] ?? '') !== 'toggle_public')
    ) ? '1' : '0',
    '_company_new_form_attr' => $companyId === 0 && $_SERVER['REQUEST_METHOD'] !== 'POST' ? '1' : '0',
    'slug_value' => (string) $fields['slug'],
    'name_value' => (string) $fields['name'],
    '_company_classification_options_html' => $companyClassOptionsHtml,
    '_company_classification_filter_options_html' => $companyClassificationFilterOptionsHtml,
    'enterprise_number_value' => grompil_format_be_number($fields['enterprise_number']),
    '_enterprise_number_status_options_html' => $renderNumberStatusOptions(
        (string) $fields['enterprise_number_status'],
        isset($existingNumberStatuses['enterprise_number_status']) ? (string) $existingNumberStatuses['enterprise_number_status'] : null
    ),
    'vat_number_value' => grompil_format_be_number($fields['vat_number'], true),
    'apb_number_value' => (string) $fields['apb_number'],
    'bank_account_number_value' => (string) $fields['bank_account_number'],
    '_vat_number_status_options_html' => $renderNumberStatusOptions(
        (string) $fields['vat_number_status'],
        isset($existingNumberStatuses['vat_number_status']) ? (string) $existingNumberStatuses['vat_number_status'] : null
    ),
    'billing_email_value' => (string) $fields['billing_email'],
    'phone_value' => (string) $fields['phone'],
    'street_value' => (string) $fields['street'],
    'house_number_value' => (string) $fields['house_number'],
    'box_number_value' => (string) $fields['box_number'],
    'postal_code_value' => (string) $fields['postal_code'],
    'city_value' => (string) $fields['city'],
    'address_reference_id_value' => (string) $fields['address_reference_id'],
    'lambert72_x_value' => (string) $fields['lambert72_x'], 'lambert72_y_value' => (string) $fields['lambert72_y'],
    'wgs84_latitude_value' => (string) $fields['wgs84_latitude'], 'wgs84_longitude_value' => (string) $fields['wgs84_longitude'],
    'country_code_value' => (string) $fields['country_code'],
    '_address_fields_html' => fn_templateRender('address_fields.html', [
        'address_prefix' => 'company-address',
        'address_autosave' => '0',
        'address_lookup_flow_help' => fn_t('address_lookup_flow_help'),
        'address_lookup_no_results' => fn_t('address_lookup_no_results'),
        'address_postal_reminder' => fn_t('address_postal_reminder'),
        'address_select_required' => fn_t('address_select_required'),
        'address_manual_prompt' => fn_t('address_manual_prompt'),
        'address_manual_required' => fn_t('address_manual_required'),
        'address_manual_confirm' => fn_t('address_manual_confirm'),
        'address_country_code_value' => (string) $fields['country_code'],
        'address_reference_id_value' => (string) $fields['address_reference_id'],
        'lambert72_x_value' => (string) $fields['lambert72_x'], 'lambert72_y_value' => (string) $fields['lambert72_y'],
        'wgs84_latitude_value' => (string) $fields['wgs84_latitude'], 'wgs84_longitude_value' => (string) $fields['wgs84_longitude'],
        'street_reference_id_value' => '',
        'street_value' => (string) $fields['street'],
        'house_number_value' => (string) $fields['house_number'],
        'box_number_value' => (string) $fields['box_number'],
        'postal_code_value' => (string) $fields['postal_code'],
        'city_value' => (string) $fields['city'],
    ]),
    'default_language_value' => (string) $fields['default_language'],
    'store_theme_value' => (string) $fields['store_theme'],
    'store_logo_file_value' => (string) $fields['store_logo_file'],
    'store_hero_image_file_value' => (string) $fields['store_hero_image_file'],
    '_store_theme_options_html' => fn_companyStoreThemeOptions((string) $fields['store_theme']),
    '_initial_admin_field_html' => $companyId > 0 ? ''
        : '<div class="mb-3" data-company-admin-field'
            . (in_array($fields['company_classification_key'], ['wholesaler', 'unassigned'], true) ? ' hidden' : '')
            . '><label class="form-label" for="initial-admin-email">' . e(fn_t('company_admin_email_label')) . '</label>'
            . '<input class="form-control" id="initial-admin-email" name="initial_admin_email" type="email" maxlength="254" data-required-for-tenant value="'
            . e($initialAdminEmail) . '"><div class="form-text">' . e(fn_t('company_admin_email_help')) . '</div></div>',
    '_active_checked' => !$editing || $editing['is_active'] === 't' ? 'checked' : '',
    '_public_checked' => $publicEnabled ? 'checked' : '',
    '_language_options_html' => implode('', array_map(
        static fn (string $language): string => '<option value="' . $language . '"'
            . ($fields['default_language'] === $language ? ' selected' : '') . '>' . $language . '</option>',
        $languages
    )),
    '_company_rows_html' => $rows,
    '_csrf_field_html' => csrf_field(),
    'kbo_lookup_label' => fn_t('company_kbo_lookup'),
    'company_bank_account_valid' => fn_t('company_bank_account_valid'),
]);
page_end();

