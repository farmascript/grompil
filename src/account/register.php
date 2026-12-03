<?php
/**
 * @date_cre: Wed 2026-10-14 21:15:50
 * @date_mut: Thu 2026-12-03
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Processes public customer registrations and staff requests.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:account:register
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');
$registerQuery = static function (string $operation, string $sql, array $params = []): PgSql\Result|false {
    try {
        return db_query_params($operation, $sql, $params);
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
};

$signedInUser = current_user();
if ($signedInUser !== null) {
    redirect_after_login($signedInUser);
}

$registrationCompany = resolve_company_slug(trim((string) ($_GET['c'] ?? '')));
if ($registrationCompany === null) {
    grompil_show_error(404, 12545, 'Open eerst de publieke website van een bedrijf om te registreren.', 'Registratie vereist een bedrijfswebsite');
}
set_database_tenant_context((int) $registrationCompany['id'], '', false);

$messageKey = '';
$messageType = 'danger';
$firstName = trim((string) ($_POST['name_first'] ?? ''));
$lastName = trim((string) ($_POST['name_last'] ?? ''));
$name = trim($firstName . ' ' . $lastName);
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$acronym = trim((string) ($_POST['acronym'] ?? ''));
$address = [
    'street' => trim((string) ($_POST['street'] ?? '')),
    'house_number' => trim((string) ($_POST['house_number'] ?? '')),
    'box_number' => trim((string) ($_POST['box_number'] ?? '')),
    'postal_code' => trim((string) ($_POST['postal_code'] ?? '')),
    'city' => trim((string) ($_POST['city'] ?? '')),
    'country_code' => strtoupper(trim((string) ($_POST['country_code'] ?? 'BE'))),
    'address_reference_id' => trim((string) ($_POST['address_reference_id'] ?? '')),
    'lambert72_x' => grompil_address_coordinate($_POST['lambert72_x'] ?? '', -1000000, 1000000, 3) ?? '',
    'lambert72_y' => grompil_address_coordinate($_POST['lambert72_y'] ?? '', -1000000, 1000000, 3) ?? '',
    'wgs84_latitude' => grompil_address_coordinate($_POST['wgs84_latitude'] ?? '', -90, 90, 7) ?? '',
    'wgs84_longitude' => grompil_address_coordinate($_POST['wgs84_longitude'] ?? '', -180, 180, 7) ?? '',
];
$accountType = (string) ($_POST['account_type'] ?? 'customer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('register.php');
    $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rateResult = $registerQuery(
        'register.check_rate_limit',
        "SELECT count(*) AS total FROM st_registration_attempts
         WHERE ip_address = $1 AND attempted_at > now() - interval '1 hour'",
        [$ipAddress]
    );
    $rate = $rateResult ? pg_fetch_assoc($rateResult) : false;
    $registerQuery('register.record_attempt', 'INSERT INTO st_registration_attempts (ip_address) VALUES ($1)', [$ipAddress]);
    $valid = in_array($accountType, ['customer', 'staff'], true)
        && $firstName !== '' && $lastName !== ''
        && (function_exists('mb_strlen') ? mb_strlen($firstName) : strlen($firstName)) <= 120
        && (function_exists('mb_strlen') ? mb_strlen($lastName) : strlen($lastName)) <= 120
        && (function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) <= 255
        && filter_var($email, FILTER_VALIDATE_EMAIL)
        && strlen($email) <= 254
        && (function_exists('mb_strlen') ? mb_strlen($acronym) : strlen($acronym)) <= 80
        && (function_exists('mb_strlen') ? mb_strlen($address['street']) : strlen($address['street'])) <= 160
        && strlen($address['house_number']) <= 32 && strlen($address['box_number']) <= 32
        && strlen($address['postal_code']) <= 20
        && (function_exists('mb_strlen') ? mb_strlen($address['city']) : strlen($address['city'])) <= 100
        && preg_match('/^[A-Z]{2}$/', $address['country_code']) === 1
        && grompil_address_selection_allowed($address, isset($_POST['manual_address_without_coordinates']))
        && !preg_match('/[\x00-\x1F\x7F]/', $acronym)
        && grompil_password_is_sane((string) ($_POST['password'] ?? ''))
        && hash_equals((string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''));

    if (!$rate || (int) $rate['total'] >= 5) {
        $messageKey = 'register_rate_limited';
    } elseif (!$valid) {
        $messageKey = 'register_invalid';
    } else {
        $conflictResult = $registerQuery(
            'register.check_conflict',
            'SELECT u.id FROM bt_users AS u
             LEFT JOIN dt_user_contacts AS contact
               ON contact.user_code = u.user_code AND contact.is_login_email AND contact.is_active
             WHERE u.company_id = $1
               AND (($2 <> \'\' AND (lower(u.acronym) = lower($2) OR lower(contact.contact_value) = lower($2)))
                    OR lower(u.acronym) = lower($3)
                    OR lower(contact.contact_value) = lower($3))
             LIMIT 1',
            [(int) $registrationCompany['id'], $acronym, $email]
        );
        $acronymConflict = $conflictResult && pg_num_rows($conflictResult) > 0;
        $globalRoleResult = $registerQuery('register.find_global_role', "SELECT id FROM ft_roles WHERE lower(name) = 'publiek' ORDER BY id LIMIT 1");
        $globalRole = $globalRoleResult ? pg_fetch_assoc($globalRoleResult) : false;
        $companyRoleName = $accountType === 'customer' ? 'Publiek' : 'Medewerker';
        $companyRoleResult = $registerQuery(
            'register.find_company_role',
            'SELECT id FROM ct_company_roles WHERE company_id = $1 AND lower(name) = lower($2) ORDER BY id LIMIT 1',
            [(int) $registrationCompany['id'], $companyRoleName]
        );
        $companyRole = $companyRoleResult ? pg_fetch_assoc($companyRoleResult) : false;
        if ($acronymConflict) {
            $messageKey = 'register_exists';
        } elseif ($globalRole && $companyRole && $registerQuery('register.begin', 'BEGIN')) {
            $insertUserParams = [
                $name,
                $firstName,
                $lastName,
                $acronym,
                password_hash((string) $_POST['password'], PASSWORD_DEFAULT),
                (int) $globalRole['id'],
                $accountType === 'customer' ? 'approved' : 'pending',
                (int) $registrationCompany['id'],
            ];
            $insertResult = grompil_insert_user_with_unique_code(
                static fn (string $userCode): PgSql\Result|false => $registerQuery(
                    'register.insert_user',
                    "INSERT INTO bt_users (display_name, name_first, name_last, acronym, password_hash, role_id, is_active, approval_status, company_id, user_code)
                     VALUES ($1, $2, $3, NULLIF($4, ''), $5, $6, TRUE, $7, $8, $9)
                     ON CONFLICT DO NOTHING RETURNING user_code",
                    [...$insertUserParams, $userCode]
                )
            );
            $createdUser = $insertResult ? pg_fetch_assoc($insertResult) : false;
            if ($createdUser) {
                $customer = $accountType === 'customer';
                try {
                    $contactSaved = grompil_save_user_login_email(
                        (string) $createdUser['user_code'],
                        (int) $registrationCompany['id'],
                        $email
                    ) && grompil_save_user_primary_address(
                        (string) $createdUser['user_code'],
                        (int) $registrationCompany['id'],
                        $address
                    );
                } catch (GrompilDatabaseQueryException) {
                    $registerQuery('register.rollback_contact_failure', 'ROLLBACK');
                    grompil_show_error(500, 50631, 'Registratie is tijdelijk niet beschikbaar. Controleer of dit e-mailadres al voor dit bedrijf wordt gebruikt en probeer het opnieuw.', 'Registratie niet beschikbaar');
                }
                $membershipResult = $contactSaved ? $registerQuery(
                    'register.insert_membership',
                    "INSERT INTO ct_company_users (
                        company_id, user_code, company_role_id, is_active,
                        approval_status, approved_at
                     ) VALUES ($1, $2, $3, $4, $5, CASE WHEN $4 THEN now() ELSE NULL END)",
                    [
                        (int) $registrationCompany['id'],
                        (string) $createdUser['user_code'],
                        (int) $companyRole['id'],
                        $customer ? 'true' : 'false',
                        $customer ? 'approved' : 'pending',
                    ]
                ) : false;
                if ($membershipResult && $registerQuery('register.commit', 'COMMIT')) {
                    $messageKey = $customer ? 'register_success_customer' : 'register_success_staff';
                    $messageType = 'success';
                    if ($customer) {
                        try {
                            require_once GROMPIL_ROOT . '/includes/mailer.php';
                            require_once GROMPIL_ROOT . '/includes/password_reset.php';
                            $mailLanguage = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
                            if (!in_array($mailLanguage, ['NL', 'FR', 'EN', 'DE'], true)) {
                                $mailLanguage = 'NL';
                            }
                            $companyName = (string) $registrationCompany['name'];
                            $loginUrl = password_reset_base_url() . 'login.php?' . http_build_query([
                                'c' => (string) $registrationCompany['slug'],
                                'lang' => $mailLanguage,
                            ], '', '&', PHP_QUERY_RFC3986);
                            $welcomeHtml = fn_templateRender('welcome_customer_email.html', [
                                'html_language' => strtolower($mailLanguage),
                                'company_name' => $companyName,
                                'customer_name' => $name,
                                'login_url' => $loginUrl,
                            ]);
                            $welcomeText = fn_t('welcome_customer_greeting') . ' ' . $name . ",\n\n"
                                . fn_t('welcome_customer_intro') . "\n\n"
                                . fn_t('welcome_customer_login_help') . ' ' . $companyName . ".\n"
                                . $loginUrl . "\n\n"
                                . fn_t('welcome_customer_footer');
                            grompil_send_mail(
                                $email,
                                fn_t('welcome_customer_subject') . ' · ' . $companyName,
                                $welcomeHtml,
                                $welcomeText
                            );
                        } catch (Throwable $exception) {
                            error_log('Customer welcome email could not be sent.');
                        }
                    }
                } else {
                    $registerQuery('register.rollback_membership_failure', 'ROLLBACK');
                    grompil_show_error(500, 50631, 'Registratie is tijdelijk niet beschikbaar. Probeer het later opnieuw.', 'Registratie niet beschikbaar');
                }
            } else {
                $registerQuery('register.rollback_user_failure', 'ROLLBACK');
                $messageKey = 'register_exists';
            }
        } else {
            grompil_show_error(500, 50631, 'Registratie is tijdelijk niet beschikbaar. Probeer het later opnieuw.', 'Registratie niet beschikbaar');
        }
    }
}

$message = $messageKey === '' ? ''
    : '<div class="alert alert-' . e($messageType) . '" role="status">' . e(fn_t($messageKey)) . '</div>';
echo fn_templateRender('registration.html', [
    '_registration_content_hidden' => $messageType === 'success' ? 'hidden' : '',
    '_customer_checked' => $accountType === 'customer' ? 'checked' : '',
    '_staff_checked' => $accountType === 'staff' ? 'checked' : '',
    '_customer_login_cta_html' => $messageType === 'success' && $accountType === 'customer'
        ? '<a class="btn btn-grompil btn-lg w-100 mt-3" href="' . e('login.php?c=' . rawurlencode((string) $registrationCompany['slug'])) . '">' . e(fn_t('login_title')) . '</a>'
        : '',
    'display_name_value' => $name,
    'name_first_value' => $firstName,
    'name_last_value' => $lastName,
    'email_value' => $email,
    'password_quality_help' => fn_t('password_quality_help'),
    'acronym_value' => $acronym,
    '_message_html' => $message,
    '_csrf_field_html' => csrf_field(),
    '_cookie_footer_html' => fn_templateRender('cookie_footer.html'),
    '_address_fields_html' => fn_templateRender('address_fields.html', [
        'address_prefix' => 'register-address',
        'address_autosave' => '0',
        'address_lookup_flow_help' => fn_t('address_lookup_flow_help'),
        'address_lookup_no_results' => fn_t('address_lookup_no_results'),
        'address_postal_reminder' => fn_t('address_postal_reminder'),
        'address_select_required' => fn_t('address_select_required'),
        'address_manual_prompt' => fn_t('address_manual_prompt'),
        'address_manual_required' => fn_t('address_manual_required'),
        'address_manual_confirm' => fn_t('address_manual_confirm'),
        'address_country_code_value' => $address['country_code'],
        'address_reference_id_value' => $address['address_reference_id'],
        'lambert72_x_value' => $address['lambert72_x'], 'lambert72_y_value' => $address['lambert72_y'],
        'wgs84_latitude_value' => $address['wgs84_latitude'], 'wgs84_longitude_value' => $address['wgs84_longitude'],
        'street_reference_id_value' => '',
        'street_value' => $address['street'],
        'house_number_value' => $address['house_number'],
        'box_number_value' => $address['box_number'],
        'postal_code_value' => $address['postal_code'],
        'city_value' => $address['city'],
    ]),
    'company_slug' => (string) $registrationCompany['slug'],
    'login_link' => 'login.php?c=' . rawurlencode((string) $registrationCompany['slug']),
    '_language_selector_html' => fn_languageSelector(),
]);

