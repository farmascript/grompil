<?php
/**
 * @date_cre: Wed 2026-10-14 19:35:56
 * @date_mut: Wed 2026-12-09
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Ends the session and removes the sign-in cookie.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:account:logout
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    grompil_show_error(405, 21607, 'Gebruik de uitlogknop in de applicatie om af te melden.', 'Aanvraag niet toegestaan');
}

verify_csrf();

$company = current_company_context();
if ($company === null) {
    $postedCompanySlug = $_POST['c'] ?? '';
    $companySlug = is_scalar($postedCompanySlug) ? trim((string) $postedCompanySlug) : '';
    $company = $companySlug === '' ? null : resolve_company_slug($companySlug, false);
}
if (!empty($_SESSION['user_code'])) {
    $activeCompanyId = (int) ($_SESSION['active_company_id'] ?? 0);
    grompil_login_history_record(
        'logout',
        $activeCompanyId > 0 ? $activeCompanyId : null,
        (string) $_SESSION['user_code'],
        is_platform_operator()
    );
}
grompil_remember_me_revoke_current();

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => 'Lax',
        ]
    );
}

session_destroy();

redirect($company ? 'login.php?c=' . rawurlencode($company['slug']) : 'login.php');

