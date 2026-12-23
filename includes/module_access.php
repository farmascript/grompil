<?php
/**
 * @date_cre: Sat 2026-10-24
 * @date_mut: Thu 2026-12-17
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Shares module access rules between page guards and the URL manager.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:module_access
 */

declare(strict_types=1);

/**
 *  Unknown modules stay hidden until their entry requirements have been registered.
 *
 * @return array
 */
function grompil_module_access_rules(): array
{
    return [
        'index.php' => ['public' => true],
        'account.php' => [],
        'dashboard.php' => ['company_permission' => 'company.settings.manage'],
        'select-company.php' => [],
        'companies.php' => ['permission' => 'companies.manage', 'level_range' => [1, 100]],
        'platform-settings.php' => ['permission' => 'companies.manage', 'level_range' => [1, 100]],
        'platform-dispensing-keys.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'platform-security.php' => ['permission' => 'companies.manage', 'level_range' => [1, 100], 'platform_operator_only' => true],
        'dd-varia.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'compounding-galenic-forms.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'sam-products-test.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'apb-products-test.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'compound-products-test.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'compound-products.php' => [
            'permission' => 'companies.manage',
            'level_range' => [1, 100],
            'platform_operator_only' => true,
        ],
        'users.php' => ['permission' => 'users.manage', 'level_range' => [1, 100]],
        'roles.php' => ['permission' => 'roles.manage', 'level_range' => [1, 100]],
        'translations.php' => ['permission' => 'translations.manage', 'level_range' => [1, 100]],
        'navigation_keywords.php' => ['permission' => 'companies.manage', 'level_range' => [1, 100]],
        'scripts/check_templates.php' => ['permission' => 'companies.manage', 'level_range' => [1, 100]],
        'company_members.php' => ['company_permission' => 'company.users.manage', 'platform_without_company' => true],
        'customers.php' => ['company_permission' => 'company.users.manage'],
        'customers-list.php' => ['company_permission' => 'company.users.manage'],
        'company-products.php' => [
            'company_permission' => 'company.settings.manage',
            'company_permission_alternatives' => ['pharmacy.dispense', 'company.products.manage'],
            'platform_permission_alternatives' => ['company.products.manage'],
        ],
        'company-house-specialties.php' => [
            'company_permission' => 'company.settings.manage',
            'company_permission_alternatives' => ['pharmacy.dispense', 'company.products.manage'],
            'platform_permission_alternatives' => ['company.products.manage'],
        ],
        'company-purchase-orders.php' => ['company_permission' => 'company.settings.manage', 'company_permission_alternatives' => ['pharmacy.dispense']],
        'company-purchase-order-history.php' => ['company_permission' => 'company.settings.manage', 'company_permission_alternatives' => ['pharmacy.dispense']],
        'company-wholesalers.php' => ['company_permission' => 'company.settings.manage'],
        'company-purchase-order-create.php' => ['company_permission' => 'company.settings.manage', 'company_permission_alternatives' => ['pharmacy.dispense']],
        'login-history.php' => ['company_permission' => 'company.users.manage', 'platform_without_company' => true],
        'mb_caregivers.php' => ['company_permission' => 'company.users.manage', 'platform_without_company' => true],
        'sam-products.php' => [],
        'dispense.php' => ['company_permission' => 'pharmacy.dispense'],
        'company-compounding.php' => ['company_permission' => 'pharmacy.compounding'],
        'company-compounding-stock.php' => ['company_permission' => 'pharmacy.compounding'],
        'company-compounding-semi-finished.php' => ['company_permission' => 'pharmacy.compounding'],
        'company-compounding-analysis.php' => ['company_permission' => 'pharmacy.compounding'],
        'company-settings.php' => ['company_admin_only' => true],
        'dispensing-history.php' => ['company_permission' => 'pharmacy.dispense'],
        'dispensing-locks.php' => ['company_permission' => 'company.settings.manage'],
        'release-notes.php' => [],
        'company_roles.php' => ['company_permission' => 'company.roles.manage'],
        'company_translations.php' => ['company_permission' => 'company.translations.manage'],
        'company_security.php' => ['company_permission' => 'company.settings.manage'],
        'company-profile.php' => ['company_permission' => 'company.settings.manage'],
        'company-function-keys.php' => ['company_permission' => 'company.settings.manage'],
    ];
}

/**
 * Require TOTP for company roles that can administer users, roles, or settings.
 *
 * @param array $permissions Company-role permission identifiers.
 * @return bool
 */
function grompil_company_role_requires_mfa(array $permissions): bool
{
    return (bool) array_intersect(
        ['company.users.manage', 'company.roles.manage', 'company.settings.manage', 'company.products.manage', 'company.translations.manage'],
        $permissions
    );
}

/**
 * Return web entry points for the platform administrator's module inventory.
 * Root PHP files are public URL entry points; registered nested modules are
 * added as well. CLI setup and the local secrets file are intentionally omitted.
 *
 * @return list<string>
 */
function grompil_callable_module_paths(): array
{
    $root = dirname(__DIR__);
    $modules = [];
    foreach (glob($root . '/*.php') ?: [] as $path) {
        $module = basename($path);
        if (in_array($module, ['settings_local.php', 'setup-admin.php'], true)) {
            continue;
        }
        $modules[] = $module;
    }
    foreach (array_keys(grompil_module_access_rules()) as $module) {
        $path = $root . '/' . $module;
        if (is_file($path) && !in_array($module, $modules, true)) {
            $modules[] = $module;
        }
    }
    sort($modules, SORT_NATURAL | SORT_FLAG_CASE);
    return $modules;
}

/**
 *  Evaluate the same level and permission helpers used by the protected modules.
 *
 * @param string $module The module identifier.
 * @param ?array $user The authenticated user record.
 * @param ?array $company The company record.
 * @return bool
 */
function grompil_can_access_module(string $module, ?array $user, ?array $company): bool
{
    $rule = grompil_module_access_rules()[$module] ?? null;
    if ($rule === null) return false;
    if ($rule['public'] ?? false) return true;
    if ($user === null) return false;
    if (($user['must_change_password'] ?? 'f') === 't' && $module !== 'account.php') return false;
    if (isset($rule['level_range']) && !has_level($rule['level_range'][0], $rule['level_range'][1], $user)) return false;
    if (isset($rule['permission']) && !has_permission($rule['permission'], $user)) return false;
    if (($rule['company_admin_only'] ?? false) && !grompil_is_company_administrator($user, $company)) return false;
    if (($rule['platform_operator_only'] ?? false)
        && (($user['company_id'] ?? null) !== null || !is_platform_operator($user))) return false;
    if (isset($rule['company_permission'])) {
        if (($rule['platform_without_company'] ?? false) && is_platform_operator($user)) return true;
        if ($company === null) return false;
        if (has_company_permission($rule['company_permission'], $company, $user)) return true;
        foreach (($rule['company_permission_alternatives'] ?? []) as $permission) {
            if (is_string($permission) && has_company_permission($permission, $company, $user)) return true;
        }
        foreach (($rule['platform_permission_alternatives'] ?? []) as $permission) {
            if (is_string($permission) && has_permission($permission, $user)) return true;
        }
        return false;
    }
    return true;
}

/**
 * Determine whether a user has an administrator role in the active company.
 *
 * @param ?array $user The authenticated user record.
 * @param ?array $company The active company context.
 * @return bool
 */
function grompil_is_company_administrator(?array $user, ?array $company): bool
{
    if ($user === null) {
        return false;
    }
    if (is_platform_operator($user)) {
        return true;
    }
    $level = (int) ($company['company_role_level'] ?? 0);
    return $company !== null && $level > 0 && $level < 100;
}

/**
 *  Guard global management modules using the rule also exposed to navigation.
 *
 * @param string $module The module identifier.
 * @return array
 */
function grompil_require_module_access(string $module): array
{
    $user = require_login();
    if (!grompil_can_access_module($module, $user, null)) {
        grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
    }
    return $user;
}
