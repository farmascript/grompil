<?php
/**
 * @date_cre: Thu 2026-11-05
 * @date_mut: Fri 2026-12-18
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Starts the shared PHP session and enforces its configured inactivity timeout.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:session
 */

declare(strict_types=1);

require_once __DIR__ . '/credentials_config.php';

/**
 * Return the configured inactivity limit, defaulting safely to 30 minutes.
 *
 * @return int The resulting identifier.
 */
function grompil_session_idle_timeout_seconds(): int
{
    static $seconds = null;
    if ($seconds !== null) {
        return $seconds;
    }

    $settings = grompil_deployment_settings(defined('GROMPIL_ROOT') ? GROMPIL_ROOT : dirname(__DIR__));
    $minutes = filter_var($settings['session_idle_timeout_minutes'] ?? 30, FILTER_VALIDATE_INT);
    if ($minutes === false || $minutes < 1 || $minutes > 43200) {
        error_log('Invalid session_idle_timeout_minutes in settings_local.php; using 30 minutes.');
        $minutes = 30;
    }

    $seconds = $minutes * 60;
    return $seconds;
}

/**
 * Start the session with persistent-cookie settings and expire idle logins.
 *
 * @return void No value is returned.
 */
function grompil_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $cookieLifetime = 60 * 60 * 24 * 30;
    $storageLifetime = max($cookieLifetime, grompil_session_idle_timeout_seconds());

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string) $storageLifetime);
    session_name('grompil_session');
    session_set_cookie_params([
        'lifetime' => $cookieLifetime,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    grompil_enforce_session_idle_timeout();
}

/**
 * Return the last company as a login-page hint, never as authentication context.
 *
 * @return int The company ID, or zero when no hint is available.
 */
function grompil_login_company_hint(): int
{
    $companyId = filter_var(
        $_SESSION['active_company_id'] ?? $_SESSION['login_company_id'] ?? $_COOKIE['grompil_login_company'] ?? null,
        FILTER_VALIDATE_INT
    );
    return $companyId !== false && $companyId > 0 ? $companyId : 0;
}

/**
 * Remember or clear the company used only to choose the next login page.
 *
 * @param ?int $companyId The company ID, or null to clear the hint.
 * @return void
 */
function grompil_remember_login_company(?int $companyId): void
{
    $companyId = max(0, $companyId ?? 0);
    if ($companyId > 0) {
        $_SESSION['login_company_id'] = $companyId;
    } else {
        unset($_SESSION['login_company_id']);
    }
    $value = $companyId > 0 ? (string) $companyId : '';
    if (($_COOKIE['grompil_login_company'] ?? '') === $value) return;
    if (!headers_sent()) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie('grompil_login_company', $value, [
            'expires' => time() + ($companyId > 0 ? 60 * 60 * 24 * 30 : -3600),
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    if ($value === '') {
        unset($_COOKIE['grompil_login_company']);
    } else {
        $_COOKIE['grompil_login_company'] = $value;
    }
}

/**
 * Expire an authenticated session, preserving language and the login-company hint.
 *
 * @return void No value is returned.
 */
function grompil_enforce_session_idle_timeout(): void
{
    if (!isset($_SESSION['user_code'])) {
        return;
    }

    $now = time();
    $rememberedSession = array_key_exists('remember_me_expires_at', $_SESSION);
    $rememberExpiresAt = filter_var($_SESSION['remember_me_expires_at'] ?? null, FILTER_VALIDATE_INT);
    if ($rememberedSession && $rememberExpiresAt !== false) {
        if ($rememberExpiresAt > $now) {
            $_SESSION['last_activity_at'] = $now;
            return;
        }
    }
    $lastActivity = filter_var($_SESSION['last_activity_at'] ?? null, FILTER_VALIDATE_INT);
    if ($lastActivity === false || $lastActivity < 1 || $lastActivity > $now) {
        $lastActivity = $now;
    }

    if (($rememberedSession && ($rememberExpiresAt === false || $rememberExpiresAt <= $now))
        || (!$rememberedSession && $now - $lastActivity >= grompil_session_idle_timeout_seconds())) {
        $language = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
        if (!in_array($language, ['NL', 'FR', 'EN', 'DE'], true)) {
            $language = 'NL';
        }
        $languagePreferenceSet = !empty($_SESSION['language_preference_set']);
        $loginCompanyId = grompil_login_company_hint();
        $_SESSION = [
            'language' => $language,
            'language_preference_set' => $languagePreferenceSet,
            'session_expired' => true,
        ];
        if ($loginCompanyId > 0) $_SESSION['login_company_id'] = $loginCompanyId;
        session_regenerate_id(true);
        return;
    }

    $_SESSION['last_activity_at'] = $now;
}
