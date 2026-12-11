<?php
/**
 * @date_cre: Thu 2026-11-19 10:52:55
 * @date_mut: Wed 2026-12-09
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Shared, allow-listed dispensing function-key actions and configuration.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:dispensing_shortcuts
 */

declare(strict_types=1);

/**
 * Load the configured dispensing shortcut slots.
 *
 * @return array The resulting data.
 */
function fn_dispensingShortcutSlots(): array
{
    $slots = [];
    foreach (['', 'CTRL_', 'SHIFT_'] as $modifier) {
        for ($number = 1; $number <= 12; $number++) {
            $keyCode = $modifier . 'F' . $number;
            $slots[] = [
                'key_code' => $keyCode,
                'key_label' => ($modifier === 'CTRL_' ? 'Ctrl+' : ($modifier === 'SHIFT_' ? 'Shift+' : '')) . 'F' . $number,
                'layer' => $modifier === 'CTRL_' ? 'ctrl' : ($modifier === 'SHIFT_' ? 'shift' : 'normal'),
                'number' => $number,
            ];
        }
    }
    return $slots;
}

/**
 * Load the available dispensing shortcut actions.
 *
 * @return array The resulting data.
 */
function fn_dispensingShortcutActions(): array
{
    return [
        'none' => ['title' => 'dispensing_shortcut_unassigned', 'tooltip' => 'dispensing_shortcut_unassigned_help'],
        'focus_customer_search' => ['title' => 'dispensing_shortcut_customer_search', 'tooltip' => 'dispensing_shortcut_customer_search_help'],
        'focus_product_search' => ['title' => 'dispensing_shortcut_product_search', 'tooltip' => 'dispensing_shortcut_product_search_help'],
        'open_customer_modal' => ['title' => 'dispensing_shortcut_add_customer', 'tooltip' => 'dispensing_shortcut_add_customer_help'],
        'toggle_customer_regex' => ['title' => 'dispensing_shortcut_toggle_regex', 'tooltip' => 'dispensing_shortcut_toggle_regex_help'],
        'clear_product_search' => ['title' => 'dispensing_shortcut_clear_product_search', 'tooltip' => 'dispensing_shortcut_clear_product_search_help'],
        'set_status_free_sale' => ['title' => 'dispensing_shortcut_status_free_sale', 'tooltip' => 'dispensing_shortcut_status_free_sale_help'],
        'set_status_prescription' => ['title' => 'dispensing_shortcut_status_prescription', 'tooltip' => 'dispensing_shortcut_status_prescription_help'],
        'close_dispensing' => ['title' => 'dispensing_shortcut_close_dispensing', 'tooltip' => 'dispensing_shortcut_close_dispensing_help'],
        'discard_dispensing' => ['title' => 'dispensing_shortcut_discard_dispensing', 'tooltip' => 'dispensing_shortcut_discard_dispensing_help'],
        'open_patient_history' => ['title' => 'dispensing_shortcut_patient_history', 'tooltip' => 'dispensing_shortcut_patient_history_help'],
        'start_compounding' => ['title' => 'dispensing_shortcut_start_compounding', 'tooltip' => 'dispensing_shortcut_start_compounding_help'],
        'open_module' => ['title' => 'dispensing_shortcut_open_module', 'tooltip' => 'dispensing_shortcut_open_module_help'],
        'open_url' => ['title' => 'dispensing_shortcut_open_url', 'tooltip' => 'dispensing_shortcut_open_url_help'],
        'open_company_website' => ['title' => 'dispensing_shortcut_company_website', 'tooltip' => 'dispensing_shortcut_company_website_help'],
        'focus_element' => ['title' => 'function_key_action_focus_element', 'tooltip' => 'function_key_action_focus_element_help'],
        'click_element' => ['title' => 'function_key_action_click_element', 'tooltip' => 'function_key_action_click_element_help'],
    ];
}

/**
 * Determine whether safe dispensing shortcut url.
 *
 * @param string $url The url.
 *
 * @return bool Whether the operation succeeded.
 */
function fn_isSafeDispensingShortcutUrl(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if ($scheme !== '') {
        return in_array($scheme, ['http', 'https'], true)
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    return !str_starts_with($url, '//')
        && trim((string) ($parts['path'] ?? '')) !== ''
        && !preg_match('~(^|/)\.\.?(/|$)~', (string) ($parts['path'] ?? ''));
}

/**
 * Registered application pages that may be assigned as function-key targets.
 * Access control remains enforced by each target page when it is opened.
 *
 * @return list<string>
 */
function fn_dispensingShortcutModuleTargets(): array
{
    if (!function_exists('grompil_module_access_rules')) {
        return [];
    }

    $root = defined('GROMPIL_ROOT') ? GROMPIL_ROOT : dirname(__DIR__);
    $excludedTargets = ['index.php', 'account.php', 'select-company.php'];
    $targets = [];
    foreach (array_keys(grompil_module_access_rules()) as $module) {
        if (!in_array($module, $excludedTargets, true)
            && preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.php$~', $module) === 1
            && strlen('open_page:' . $module) <= 80
            && is_file($root . '/' . $module)) {
            $targets[] = $module;
        }
    }

    sort($targets, SORT_NATURAL | SORT_FLAG_CASE);
    return $targets;
}

/**
 * Resolve and validate a module path for a dispensing shortcut.
 *
 * @param string $actionKey The action key.
 *
 * @return ?string The resulting text.
 */
function fn_dispensingShortcutModulePath(string $actionKey): ?string
{
    if (!str_starts_with($actionKey, 'open_page:')) {
        return null;
    }

    $module = substr($actionKey, strlen('open_page:'));
    return in_array($module, fn_dispensingShortcutModuleTargets(), true) ? $module : null;
}

/**
 * Determine whether a shortcut action is available on an application page.
 *
 * @param string $actionKey The configured action key.
 * @param string $modulePath The page where the action is assigned.
 * @return bool Whether the action can run on the page.
 */
function fn_dispensingShortcutActionAvailableOnPage(string $actionKey, string $modulePath): bool
{
    if ($modulePath === 'dispense.php' || fn_dispensingShortcutModulePath($actionKey) !== null) {
        return true;
    }

    return in_array($actionKey, ['none', 'open_url', 'open_company_website', 'focus_element', 'click_element'], true);
}

/**
 * Load dispensing shortcut configuration.
 *
 * @return array<string, array{action_key:string, action_config:array, labels:array}>|false The resulting data.
 */
function fn_loadDispensingShortcutConfiguration(string $modulePath = 'dispense.php'): array|false
{
    try {
        $result = db_query_params(
            'dispensing.shortcuts.load',
            'SELECT key_code, action_key, action_config, labels
             FROM ft_platform_dispensing_function_keys
             WHERE module_path = $1',
            [$modulePath]
        );
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
    if (!$result) {
        return false;
    }

    $configuration = [];
    while ($row = pg_fetch_assoc($result)) {
        $labels = json_decode((string) ($row['labels'] ?? '{}'), true);
        $actionConfig = json_decode((string) ($row['action_config'] ?? '{}'), true);
        $configuration[(string) $row['key_code']] = [
            'action_key' => (string) $row['action_key'],
            'action_config' => is_array($actionConfig) ? $actionConfig : [],
            'labels' => is_array($labels) ? $labels : [],
        ];
    }
    return $configuration;
}

/**
 * Load company-specific Shift function-key overrides for one page.
 *
 * @param int $companyId The active company identifier.
 * @param string $modulePath The registered application page.
 * @return array<string, array{action_key:string, action_config:array, labels:array}>|false
 */
function fn_loadCompanyFunctionKeyOverrides(int $companyId, string $modulePath): array|false
{
    try {
        $result = db_query_params(
            'company_function_keys.load',
            'SELECT key_code, action_key, action_config, labels
             FROM ct_company_dispensing_function_keys
             WHERE company_id = $1 AND module_path = $2',
            [$companyId, $modulePath]
        );
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
    if (!$result) {
        return false;
    }

    $configuration = [];
    while ($row = pg_fetch_assoc($result)) {
        $labels = json_decode((string) ($row['labels'] ?? '{}'), true);
        $actionConfig = json_decode((string) ($row['action_config'] ?? '{}'), true);
        $configuration[(string) $row['key_code']] = [
            'action_key' => (string) $row['action_key'],
            'action_config' => is_array($actionConfig) ? $actionConfig : [],
            'labels' => is_array($labels) ? $labels : [],
        ];
    }
    return $configuration;
}

/**
 * Resolve platform defaults and company overrides for the active page.
 *
 * @param string $modulePath The registered application page.
 * @param int $companyId The active company identifier, or zero in platform context.
 * @return array<string, array{action_key:string, action_config:array, labels:array}>|false
 */
function fn_loadEffectiveFunctionKeyConfiguration(string $modulePath, int $companyId = 0): array|false
{
    $configuration = fn_loadDispensingShortcutConfiguration($modulePath);
    if ($configuration === false) {
        return false;
    }
    if ($companyId < 1) {
        return $configuration;
    }
    $overrides = fn_loadCompanyFunctionKeyOverrides($companyId, $modulePath);
    if ($overrides === false) {
        return false;
    }
    foreach ($overrides as $keyCode => $override) {
        $configuration[$keyCode] = $override;
    }
    return $configuration;
}

/**
 * Resolve the registered PHP page serving the current request.
 *
 * @return ?string The registered page path, or null when the request is not a module page.
 */
function fn_currentFunctionKeyModulePath(): ?string
{
    $targets = fn_dispensingShortcutModuleTargets();
    $scriptFile = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $root = defined('GROMPIL_ROOT') ? realpath(GROMPIL_ROOT) : false;
    if (is_string($scriptFile) && is_string($root)) {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with(strtolower($scriptFile), strtolower($prefix))) {
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', substr($scriptFile, strlen($prefix)));
            if (in_array($relativePath, $targets, true)) {
                return $relativePath;
            }
        }
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $basename = basename($scriptName);
    return in_array($basename, $targets, true) ? $basename : null;
}

/**
 * Render the shared fixed function-key bar for an application page.
 *
 * @param string $modulePath The registered application page.
 * @param ?array $company The active company context.
 * @return string The rendered navigation bar.
 */
function fn_renderPageFunctionKeyBar(string $modulePath, ?array $company): string
{
    $configuration = fn_loadEffectiveFunctionKeyConfiguration($modulePath, (int) ($company['id'] ?? 0));
    if ($configuration === false) {
        $configuration = [];
    }
    $actions = fn_dispensingShortcutActions();
    $language = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
    $layers = ['normal' => '', 'ctrl' => '', 'shift' => ''];
    foreach (fn_dispensingShortcutSlots() as $slot) {
        $shortcut = $configuration[$slot['key_code']] ?? ['action_key' => 'none', 'action_config' => [], 'labels' => []];
        $storedActionKey = (string) ($shortcut['action_key'] ?? 'none');
        $moduleTarget = fn_dispensingShortcutModulePath($storedActionKey);
        $actionKey = $moduleTarget !== null
            ? $storedActionKey
            : (array_key_exists($storedActionKey, $actions) ? $storedActionKey : 'none');
        if (!fn_dispensingShortcutActionAvailableOnPage($actionKey, $modulePath)) {
            $actionKey = 'none';
        }
        $actionDefinitionKey = $moduleTarget !== null ? 'open_module' : $actionKey;
        $actionDefinition = $actions[$actionDefinitionKey] ?? $actions['none'];
        $labelsByLanguage = is_array($shortcut['labels'] ?? null) ? $shortcut['labels'] : [];
        $labels = is_array($labelsByLanguage[$language] ?? null) ? $labelsByLanguage[$language] : [];
        $title = trim((string) ($labels['title'] ?? '')) ?: fn_t($actionDefinition['title']);
        $tooltip = trim((string) ($labels['tooltip'] ?? '')) ?: fn_t($actionDefinition['tooltip']);
        $actionConfig = is_array($shortcut['action_config'] ?? null) ? $shortcut['action_config'] : [];
        if ($actionKey === 'open_company_website') {
            $actionConfig = [
                'url' => fn_appBaseHref() . 'index.php?c=' . rawurlencode((string) ($company['slug'] ?? '')),
                'new_tab' => true,
            ];
        }
        $ariaKey = $slot['layer'] === 'ctrl'
            ? 'Control+F' . $slot['number']
            : ($slot['layer'] === 'shift' ? 'Shift+F' . $slot['number'] : 'F' . $slot['number']);
        $layers[$slot['layer']] .= fn_templateRender('function_key_button.html', [
            'shortcut_key_code' => e($slot['key_code']),
            'shortcut_action_key' => e($actionKey),
            'shortcut_action_config' => (string) json_encode($actionConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'shortcut_aria_key' => e($ariaKey),
            'shortcut_accessible_label' => e($slot['key_label'] . ': ' . $title . '. ' . $tooltip),
            'shortcut_key_label' => e($slot['key_label']),
            'shortcut_title' => e($title),
            'shortcut_tooltip' => e($tooltip),
        ]);
    }

    return fn_templateRender('function_key_bar.html', [
        'dispensing_shortcuts_bar_aria' => e(fn_t('dispensing_shortcuts_bar_aria')),
        'dispensing_shortcuts_bar_help' => e(fn_t('dispensing_shortcuts_bar_help')),
        'dispensing_shortcuts_touch_layers_aria' => e(fn_t('dispensing_shortcuts_touch_layers_aria')),
        'dispensing_shortcuts_layer_normal' => e(fn_t('dispensing_shortcuts_layer_normal')),
        'dispensing_shortcuts_layer_ctrl' => e(fn_t('dispensing_shortcuts_layer_ctrl')),
        'dispensing_shortcuts_layer_shift' => e(fn_t('dispensing_shortcuts_layer_shift')),
        '_normal_function_keys_html' => $layers['normal'],
        '_ctrl_function_keys_html' => $layers['ctrl'],
        '_shift_function_keys_html' => $layers['shift'],
    ]);
}
