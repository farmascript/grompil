<?php
/**
 * @date_cre: Sun 2026-10-18 20:35:46
 * @date_mut: Sun 2026-11-29
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Provides shared authorization checks for company administration modules.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:company_admin
 */

declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

/**
 * Normalize a Belgian VAT number to BE plus ten digits.
 *
 * @param mixed $value Submitted VAT number.
 * @return ?string Canonical VAT number, empty string when blank, or null when invalid.
 */
function grompil_normalize_be_vat_number(mixed $value): ?string
{
    $vatNumber = strtoupper(trim((string) ($value ?? '')));
    $vatNumber = preg_replace('/[.\s]+/u', '', $vatNumber) ?? '';
    if ($vatNumber === '' || $vatNumber === 'BE') {
        return '';
    }
    if (str_starts_with($vatNumber, 'BE')) {
        $vatNumber = substr($vatNumber, 2);
    }
    return preg_match('/^\d{10}$/D', $vatNumber) === 1 ? 'BE' . $vatNumber : null;
}

/**
 * Normalize a Belgian enterprise number by removing display separators.
 *
 * @param mixed $value Submitted enterprise number.
 * @return ?string Clean 9- or 10-digit number, empty when blank, or null when invalid.
 */
function grompil_normalize_be_enterprise_number(mixed $value): ?string
{
    $number = preg_replace('/[.\s]+/u', '', trim((string) ($value ?? ''))) ?? '';
    if ($number === '') {
        return '';
    }
    return preg_match('/^\d{9,10}$/D', $number) === 1 ? $number : null;
}

/**
 * Format a clean Belgian enterprise or VAT number for display in an input.
 *
 * @param mixed $value Stored or submitted number.
 * @param bool $vatNumber Whether to include the BE prefix.
 * @return string Display-formatted number.
 */
function grompil_format_be_number(mixed $value, bool $vatNumber = false): string
{
    $raw = strtoupper(trim((string) ($value ?? '')));
    $clean = preg_replace('/[.\s]+/u', '', $raw) ?? '';
    if ($vatNumber && str_starts_with($clean, 'BE')) {
        $clean = substr($clean, 2);
    }
    if ($clean !== '' && preg_match('/^\d{10}$/D', $clean) === 1) {
        $clean = substr($clean, 0, 4) . '.' . substr($clean, 4, 3) . '.' . substr($clean, 7, 3);
    }
    if ($vatNumber) {
        return $clean === '' ? 'BE' : 'BE ' . $clean;
    }
    return $clean;
}

/**
 *  Creates the first company administrator and emails a temporary password.
 *
 * @param int $companyId The company database ID.
 * @param string $companyName The company name.
 * @param string $companySlug The company URL slug.
 * @param string $email The account email address.
 * @param string $language The language code.
 * @return bool
 */
function create_initial_company_administrator(
    int $companyId,
    string $companyName,
    string $companySlug,
    string $email,
    string $language = 'NL'
): bool {
    $email = strtolower(trim($email));
    if ($companyId < 1 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    try {
        $roles = db_query_params(
            'company_admin.initial_roles',
            "SELECT
                (SELECT id FROM ft_roles WHERE lower(name) = 'publiek' ORDER BY id LIMIT 1) AS base_role_id,
                (SELECT id FROM ct_company_roles WHERE company_id = $1 AND lower(name) = 'beheerder' ORDER BY id LIMIT 1) AS company_role_id",
            [$companyId]
        );
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
    $role = $roles ? pg_fetch_assoc($roles) : false;
    if (!$role || empty($role['base_role_id']) || empty($role['company_role_id'])) {
        return false;
    }

    $temporaryPassword = bin2hex(random_bytes(16));
    try {
        $userResult = grompil_insert_user_with_unique_code(
            static fn (string $userCode): PgSql\Result|false => db_query_params(
                'company_admin.initial_user',
                'INSERT INTO bt_users (
                    user_code, company_id, display_name, password_hash, role_id, must_change_password
                 ) VALUES ($1, $2, $3, $4, $5, TRUE)
                 ON CONFLICT (user_code) DO NOTHING RETURNING user_code',
                [$userCode, $companyId, 'Beheerder', password_hash($temporaryPassword, PASSWORD_DEFAULT), (int) $role['base_role_id']]
            )
        );
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
    $user = $userResult ? pg_fetch_assoc($userResult) : false;
    if (!$user) {
        return false;
    }

    try {
        if (!grompil_save_user_login_email((string) $user['user_code'], $companyId, $email)) {
            return false;
        }
    } catch (GrompilDatabaseQueryException) {
        return false;
    }

    try {
        $membership = db_query_params(
            'company_admin.initial_membership',
            "INSERT INTO ct_company_users (
                company_id, user_code, company_role_id, is_active,
                approval_status, approved_at
             ) VALUES ($1, $2, $3, TRUE, 'approved', now())",
            [$companyId, (string) $user['user_code'], (int) $role['company_role_id']]
        );
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
    if (!$membership) {
        return false;
    }

    $language = strtoupper($language);
    $messages = [
        'NL' => ['Beheerdersaccount voor ', 'Je beheerdersaccount is aangemaakt.', 'Bedrijf', 'Inloggen', 'E-mailadres', 'Tijdelijk wachtwoord', 'Open Grompil en meld je aan bij dit bedrijf met het e-mailadres en tijdelijke wachtwoord. Je moet meteen een eigen wachtwoord instellen.', 'Bedrijfscode'],
        'FR' => ['Compte administrateur pour ', 'Votre compte administrateur a été créé.', 'Entreprise', 'Connexion', 'Adresse e-mail', 'Mot de passe temporaire', 'Ouvrez Grompil et connectez-vous à cette entreprise avec votre adresse e-mail et le mot de passe temporaire. Vous devrez immédiatement choisir votre propre mot de passe.', 'Code de l’entreprise'],
        'EN' => ['Administrator account for ', 'Your administrator account has been created.', 'Company', 'Sign in', 'Email address', 'Temporary password', 'Open Grompil and sign in to this company with your email address and temporary password. You must set your own password immediately.', 'Company code'],
        'DE' => ['Administratorkonto für ', 'Ihr Administratorkonto wurde erstellt.', 'Unternehmen', 'Anmelden', 'E-Mail-Adresse', 'Temporäres Passwort', 'Öffnen Sie Grompil und melden Sie sich mit Ihrer E-Mail-Adresse und dem temporären Passwort bei diesem Unternehmen an. Sie müssen sofort ein eigenes Passwort festlegen.', 'Unternehmenscode'],
    ];
    [$subjectPrefix, $intro, $companyLabel, $loginLabel, $emailLabel, $passwordLabel, $instructions, $slugLabel]
        = $messages[$language] ?? $messages['NL'];

    $safeCompany = htmlspecialchars($companyName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safePassword = htmlspecialchars($temporaryPassword, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeSlug = htmlspecialchars($companySlug, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<p>' . htmlspecialchars($intro, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
        . '<p><strong>' . htmlspecialchars($companyLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ':</strong> ' . $safeCompany . '</p>'
        . '<p><strong>' . htmlspecialchars($slugLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ':</strong> ' . $safeSlug . '</p>'
        . '<p><strong>' . htmlspecialchars($emailLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ':</strong> ' . $safeEmail . '</p>'
        . '<p><strong>' . htmlspecialchars($passwordLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ':</strong> <code>' . $safePassword . '</code></p>'
        . '<p>' . htmlspecialchars($instructions, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
    $text = $intro . "\n\n" . $companyLabel . ': ' . $companyName . "\n" . $slugLabel . ': ' . $companySlug
        . "\n" . $emailLabel . ': ' . $email . "\n" . $passwordLabel . ': ' . $temporaryPassword
        . "\n\n" . $instructions;

    try {
        grompil_send_mail($email, $subjectPrefix . $companyName, $html, $text);
        return true;
    } catch (Throwable $exception) {
        error_log('Initial company administrator email could not be sent: ' . $exception->getMessage());
        return false;
    }
}

