<?php
/**
 * @date_cre: Wed 2026-12-02
 * @date_mut: Wed 2026-12-02
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages company-specific Shift function-key overrides.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:company_function_keys
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/dispensing_shortcuts.php';

$user = require_login();
$company = require_company_context($user);
if (!grompil_can_access_module('company-function-keys.php', $user, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
}

$language = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
if (!in_array($language, ['NL', 'FR', 'EN', 'DE'], true)) {
    $language = 'NL';
}
$moduleTargets = fn_dispensingShortcutModuleTargets();
$modulePath = is_scalar($_GET['module'] ?? $_POST['module_path'] ?? null)
    ? trim((string) ($_GET['module'] ?? $_POST['module_path'] ?? 'dispense.php'))
    : 'dispense.php';
if (!in_array($modulePath, $moduleTargets, true)) {
    $modulePath = in_array('dispense.php', $moduleTargets, true) ? 'dispense.php' : (string) ($moduleTargets[0] ?? '');
}
$allActions = fn_dispensingShortcutActions();
$actions = $modulePath === 'dispense.php'
    ? $allActions
    : array_intersect_key($allActions, array_flip(['none', 'open_module', 'open_url', 'focus_element', 'click_element']));
$slots = array_values(array_filter(fn_dispensingShortcutSlots(), static fn(array $slot): bool => $slot['layer'] === 'shift'));
$companyId = (int) $company['id'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postedShortcuts = $_POST['shortcuts'] ?? null;
    $validated = [];
    $valid = is_array($postedShortcuts);
    foreach ($slots as $slot) {
        $keyCode = $slot['key_code'];
        $posted = is_array($postedShortcuts) && isset($postedShortcuts[$keyCode]) && is_array($postedShortcuts[$keyCode])
            ? $postedShortcuts[$keyCode]
            : [];
        $actionKey = is_scalar($posted['action_key'] ?? null) ? (string) $posted['action_key'] : '';
        $forcePropagate = isset($posted['force_propagate']) && (string) $posted['force_propagate'] === '1';
        $propagate = $forcePropagate || (isset($posted['propagate']) && (string) $posted['propagate'] === '1');
        if ($actionKey === 'inherit') {
            $validated[$keyCode] = ['action_key' => 'inherit', 'action_config' => [], 'title' => '', 'tooltip' => '', 'propagate' => $propagate, 'force_propagate' => $forcePropagate];
            continue;
        }
        $moduleTarget = is_scalar($posted['module_target'] ?? null) ? trim((string) $posted['module_target']) : '';
        $urlTarget = is_scalar($posted['url_target'] ?? null) ? trim((string) $posted['url_target']) : '';
        $elementId = is_scalar($posted['element_id'] ?? null) ? trim((string) $posted['element_id']) : '';
        $newTab = isset($posted['new_tab']) && is_scalar($posted['new_tab'])
            && in_array((string) $posted['new_tab'], ['1', 'true', 'on'], true);
        $moduleTargetValid = $actionKey !== 'open_module' || in_array($moduleTarget, $moduleTargets, true);
        if ($actionKey === 'open_module' && $moduleTargetValid) {
            $actionKey = 'open_page:' . $moduleTarget;
        }
        $urlTargetValid = $actionKey !== 'open_url' || fn_isSafeDispensingShortcutUrl($urlTarget);
        $elementTargetValid = !in_array($actionKey, ['focus_element', 'click_element'], true)
            || preg_match('/^[A-Za-z][A-Za-z0-9_:.-]{0,99}$/D', $elementId) === 1;
        $title = is_scalar($posted['title'] ?? null) ? trim((string) $posted['title']) : '';
        $tooltip = is_scalar($posted['tooltip'] ?? null) ? trim((string) $posted['tooltip']) : '';
        $titleLength = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        $tooltipLength = function_exists('mb_strlen') ? mb_strlen($tooltip) : strlen($tooltip);
        $isModuleAction = fn_dispensingShortcutModulePath($actionKey) !== null;
        if (!$moduleTargetValid || !$urlTargetValid || !$elementTargetValid
            || (!array_key_exists($actionKey, $actions) && !$isModuleAction)
            || strlen($actionKey) > 80 || $titleLength > 80 || $tooltipLength > 250) {
            $valid = false;
        }
        $validated[$keyCode] = [
            'action_key' => $actionKey,
            'action_config' => $actionKey === 'open_url'
                ? ['url' => $urlTarget, 'new_tab' => $newTab]
                : (in_array($actionKey, ['focus_element', 'click_element'], true) ? ['element_id' => $elementId] : []),
            'title' => $title,
            'tooltip' => $tooltip,
            'propagate' => $propagate,
            'force_propagate' => $forcePropagate,
        ];
    }

    $hasForcedPropagation = false;
    foreach ($validated as $item) {
        $hasForcedPropagation = $hasForcedPropagation || $item['force_propagate'];
    }
    if ($hasForcedPropagation && (string) ($_POST['force_confirmation'] ?? '') !== '1') {
        $valid = false;
    }

    if (!$valid) {
        $message = '<div class="alert alert-danger" role="alert">' . e(fn_t('platform_dispensing_shortcuts_invalid')) . '</div>';
    } else {
        $existing = fn_loadCompanyFunctionKeyOverrides($companyId, $modulePath);
        $saved = $existing !== false;
        $propagationCompanyConfigurations = [];
        $propagationPlatformConfigurations = [];
        foreach ($slots as $slot) {
            if (!$validated[$slot['key_code']]['propagate']) {
                continue;
            }
            foreach ($moduleTargets as $targetModulePath) {
                if ($targetModulePath === $modulePath || array_key_exists($targetModulePath, $propagationCompanyConfigurations)) {
                    continue;
                }
                $targetCompanyConfiguration = fn_loadCompanyFunctionKeyOverrides($companyId, $targetModulePath);
                $targetPlatformConfiguration = fn_loadDispensingShortcutConfiguration($targetModulePath);
                if ($targetCompanyConfiguration === false || $targetPlatformConfiguration === false) {
                    $saved = false;
                    break 2;
                }
                $propagationCompanyConfigurations[$targetModulePath] = $targetCompanyConfiguration;
                $propagationPlatformConfigurations[$targetModulePath] = $targetPlatformConfiguration;
            }
        }
        $transactionStarted = false;
        if ($saved) {
            try {
                $transactionStarted = (bool) db_query_params('company_function_keys.begin', 'BEGIN');
                $saved = $transactionStarted;
            } catch (GrompilDatabaseQueryException) {
                $saved = false;
            }
        }
        foreach ($slots as $slot) {
            if (!$saved) {
                break;
            }
            $keyCode = $slot['key_code'];
            $item = $validated[$keyCode];
            $targetModulePaths = $item['propagate'] ? $moduleTargets : [$modulePath];
            if ($item['action_key'] === 'inherit') {
                foreach ($targetModulePaths as $targetModulePath) {
                    if ($targetModulePath !== $modulePath) {
                        $platformAction = (string) ($propagationPlatformConfigurations[$targetModulePath][$keyCode]['action_key'] ?? 'none');
                        $platformActionAvailable = fn_dispensingShortcutActionAvailableOnPage($platformAction, $targetModulePath);
                        $companyOverride = $propagationCompanyConfigurations[$targetModulePath][$keyCode] ?? null;
                        $currentCompanyRawAction = $companyOverride === null ? $platformAction : (string) ($companyOverride['action_key'] ?? 'none');
                        $currentCompanyAction = fn_dispensingShortcutActionAvailableOnPage($currentCompanyRawAction, $targetModulePath)
                            ? $currentCompanyRawAction
                            : 'none';
                        if (!$item['force_propagate'] && ($currentCompanyAction !== 'none' || ($platformActionAvailable && $platformAction !== 'none'))) {
                            continue;
                        }
                        $replaceableAction = $companyOverride === null ? 'none' : $currentCompanyRawAction;
                    } else {
                        $replaceableAction = 'none';
                    }
                    try {
                        $result = db_query_params(
                            'company_function_keys.inherit',
                            'DELETE FROM ct_company_dispensing_function_keys WHERE company_id = $1 AND module_path = $2 AND key_code = $3 AND (NOT $4::boolean OR action_key = $5)',
                            [$companyId, $targetModulePath, $keyCode, $targetModulePath !== $modulePath && !$item['force_propagate'] ? 'true' : 'false', $replaceableAction]
                        );
                    } catch (GrompilDatabaseQueryException) {
                        $result = false;
                    }
                    if (!$result) {
                        $saved = false;
                        break;
                    }
                }
                continue;
            }

            $currentLabels = $existing[$keyCode]['labels'] ?? [];
            $currentLabels = is_array($currentLabels) ? $currentLabels : [];
            $currentLabels[$language] = ['title' => $item['title'], 'tooltip' => $item['tooltip']];
            $labelsJson = json_encode($currentLabels, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $actionConfigJson = json_encode((object) $item['action_config'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_string($labelsJson) || !is_string($actionConfigJson)) {
                $saved = false;
                break;
            }
            foreach ($targetModulePaths as $targetModulePath) {
                if ($targetModulePath !== $modulePath) {
                    $platformAction = (string) ($propagationPlatformConfigurations[$targetModulePath][$keyCode]['action_key'] ?? 'none');
                    $companyOverride = $propagationCompanyConfigurations[$targetModulePath][$keyCode] ?? null;
                    $currentCompanyRawAction = $companyOverride === null ? $platformAction : (string) ($companyOverride['action_key'] ?? 'none');
                    $currentCompanyAction = fn_dispensingShortcutActionAvailableOnPage($currentCompanyRawAction, $targetModulePath)
                        ? $currentCompanyRawAction
                        : 'none';
                    $sourceBefore = $existing[$keyCode] ?? null;
                    $isPreviousPropagation = $companyOverride !== null
                        && $sourceBefore !== null
                        && (string) ($companyOverride['action_key'] ?? '') === (string) ($sourceBefore['action_key'] ?? '')
                        && ($companyOverride['action_config'] ?? []) == ($sourceBefore['action_config'] ?? [])
                        && ($companyOverride['labels'] ?? []) == ($sourceBefore['labels'] ?? []);
                    if (!$item['force_propagate'] && $currentCompanyAction !== 'none' && !$isPreviousPropagation) {
                        continue;
                    }
                    $replaceableAction = $companyOverride === null ? 'none' : $currentCompanyRawAction;
                } else {
                    $replaceableAction = 'none';
                }
                try {
                    $result = db_query_params(
                        'company_function_keys.save',
                        'INSERT INTO ct_company_dispensing_function_keys
                            (company_id, module_path, key_code, action_key, action_config, labels, updated_by_user_code, updated_at)
                         VALUES ($1, $2, $3, $4, $5::jsonb, $6::jsonb, $7, now())
                         ON CONFLICT (company_id, module_path, key_code) DO UPDATE
                         SET action_key = EXCLUDED.action_key,
                             action_config = EXCLUDED.action_config,
                             labels = EXCLUDED.labels,
                             updated_by_user_code = EXCLUDED.updated_by_user_code,
                             updated_at = now()
                         WHERE NOT $8::boolean OR ct_company_dispensing_function_keys.action_key = $9',
                        [$companyId, $targetModulePath, $keyCode, $item['action_key'], $actionConfigJson, $labelsJson, (string) $user['user_code'], $targetModulePath !== $modulePath && !$item['force_propagate'] ? 'true' : 'false', $replaceableAction]
                    );
                } catch (GrompilDatabaseQueryException) {
                    $result = false;
                }
                if (!$result) {
                    $saved = false;
                    break;
                }
            }
        }
        if ($transactionStarted) {
            try {
                db_query_params($saved ? 'company_function_keys.commit' : 'company_function_keys.rollback', $saved ? 'COMMIT' : 'ROLLBACK');
            } catch (GrompilDatabaseQueryException) {
                $saved = false;
            }
        }
        $message = $saved
            ? '<div class="alert alert-success" role="status">' . e(fn_t('company_function_keys_saved')) . '</div>'
            : '<div class="alert alert-danger" role="alert">' . e(fn_t('platform_settings_unavailable')) . '</div>';
    }
}

$configuration = fn_loadCompanyFunctionKeyOverrides($companyId, $modulePath);
if ($configuration === false) {
    $configuration = [];
    $message = '<div class="alert alert-danger" role="alert">' . e(fn_t('platform_settings_unavailable')) . '</div>';
}
$platformConfiguration = fn_loadDispensingShortcutConfiguration($modulePath);
$pageOptions = '';
foreach ($moduleTargets as $target) {
    $pageOptions .= '<option value="' . e($target) . '"' . ($target === $modulePath ? ' selected' : '')
        . '>' . e($target) . '</option>';
}
$moduleTargetOptions = '';
foreach ($moduleTargets as $target) {
    $moduleTargetOptions .= '<option value="' . e($target) . '"></option>';
}
$rows = '';
foreach ($slots as $slot) {
    $keyCode = $slot['key_code'];
    $override = $configuration[$keyCode] ?? null;
    $config = $override ?? ['action_key' => 'inherit', 'action_config' => [], 'labels' => []];
    $storedActionKey = (string) ($config['action_key'] ?? 'inherit');
    $storedActionConfig = is_array($config['action_config'] ?? null) ? $config['action_config'] : [];
    $storedModuleTarget = fn_dispensingShortcutModulePath($storedActionKey);
    $actionKey = $storedActionKey === 'inherit'
        ? 'inherit'
        : ($storedModuleTarget !== null ? 'open_module' : (array_key_exists($storedActionKey, $actions) ? $storedActionKey : 'none'));
    $labels = is_array($config['labels'][$language] ?? null) ? $config['labels'][$language] : [];
    $platformShortcut = $platformConfiguration[$keyCode] ?? ['action_key' => 'none', 'labels' => []];
    $platformStoredAction = (string) ($platformShortcut['action_key'] ?? 'none');
    $platformActionModule = fn_dispensingShortcutModulePath($platformStoredAction);
    $platformActionKey = $platformActionModule !== null
        ? 'open_module'
        : (array_key_exists($platformStoredAction, $actions) ? $platformStoredAction : 'none');
    $platformLabels = is_array($platformShortcut['labels'][$language] ?? null)
        ? $platformShortcut['labels'][$language]
        : [];
    $platformTitle = trim((string) ($platformLabels['title'] ?? ''));
    if ($platformTitle === '') {
        $platformTitle = fn_t($actions[$platformActionKey]['title']);
    }
    $selectedOptions = '<option value="inherit"' . ($actionKey === 'inherit' ? ' selected' : '') . ' data-default-title="' . e(fn_t('dispensing_shortcut_unassigned')) . '" data-default-tooltip="' . e(fn_t('function_key_company_inherit_help')) . '">' . e(fn_t('function_key_company_inherit')) . '</option>';
    foreach ($actions as $optionKey => $action) {
        $selected = $optionKey === $actionKey ? ' selected' : '';
        $selectedOptions .= '<option value="' . e($optionKey) . '" data-default-title="' . e(fn_t($action['title']))
            . '" data-default-tooltip="' . e(fn_t($action['tooltip']))
            . '"' . $selected . '>' . e(fn_t($action['title'])) . '</option>';
    }
    $rows .= fn_templateRender('platform_dispensing_shortcut_row.html', [
        'shortcut_key_label' => e($slot['key_label']),
        'shortcut_key_code' => e($keyCode),
        '_shortcut_action_options_html' => $selectedOptions,
        'shortcut_module_target_value' => e((string) ($storedModuleTarget ?? '')),
        'shortcut_module_target_list' => 'company-function-key-module-targets',
        'shortcut_module_target_aria_label' => e(fn_t('platform_dispensing_shortcuts_module_target')),
        'shortcut_module_target_visibility' => $actionKey === 'open_module' ? '' : 'd-none',
        'shortcut_url_target_visibility' => $actionKey === 'open_url' ? '' : 'd-none',
        'shortcut_url_target_value' => e((string) ($storedActionConfig['url'] ?? '')),
        'shortcut_url_target_aria_label' => e(fn_t('platform_dispensing_shortcuts_url_target')),
        'shortcut_url_target_placeholder' => e(fn_t('platform_dispensing_shortcuts_url_placeholder')),
        'shortcut_new_tab_checked' => ($storedActionConfig['new_tab'] ?? true) === true ? ' checked' : '',
        'shortcut_element_target_visibility' => in_array($actionKey, ['focus_element', 'click_element'], true) ? '' : 'd-none',
        'shortcut_element_id_value' => e((string) ($storedActionConfig['element_id'] ?? '')),
        'platform_dispensing_shortcuts_module_target' => fn_t('platform_dispensing_shortcuts_module_target'),
        'platform_dispensing_shortcuts_module_targets_help' => fn_t('platform_dispensing_shortcuts_module_targets_help'),
        'platform_dispensing_shortcuts_new_tab' => fn_t('platform_dispensing_shortcuts_new_tab'),
        'platform_dispensing_shortcuts_url_help' => fn_t('platform_dispensing_shortcuts_url_help'),
        'function_key_element_id_placeholder' => fn_t('function_key_element_id_placeholder'),
        'function_key_element_id_help' => fn_t('function_key_element_id_help'),
        'shortcut_title_value' => e((string) ($labels['title'] ?? '')),
        'shortcut_title_placeholder' => e((string) ($labels['title'] ?? $platformTitle)),
        'shortcut_tooltip_value' => e((string) ($labels['tooltip'] ?? '')),
        'shortcut_tooltip_placeholder' => e((string) ($labels['tooltip'] ?? fn_t('function_key_company_inherit_help'))),
        'platform_dispensing_shortcuts_propagate' => fn_t('platform_dispensing_shortcuts_propagate'),
        'platform_dispensing_shortcuts_propagate_help' => fn_t('platform_dispensing_shortcuts_propagate_help'),
        'platform_dispensing_shortcuts_force' => fn_t('platform_dispensing_shortcuts_force'),
        'platform_dispensing_shortcuts_force_help' => fn_t('platform_dispensing_shortcuts_force_help'),
    ]);
}

page_start(fn_t('company_function_keys_title'), $user);
echo fn_templateRender('company_function_keys.html', [
    'company_function_keys_title' => fn_t('company_function_keys_title'),
    'company_function_keys_intro' => fn_t('company_function_keys_intro'),
    'company_function_keys_page' => fn_t('platform_dispensing_shortcuts_page'),
    'company_function_keys_shift' => fn_t('platform_dispensing_shortcuts_shift'),
    'company_function_keys_inherit_help' => fn_t('function_key_company_inherit_help'),
    'platform_dispensing_shortcuts_key' => fn_t('platform_dispensing_shortcuts_key'),
    'platform_dispensing_shortcuts_action' => fn_t('platform_dispensing_shortcuts_action'),
    'platform_dispensing_shortcuts_title_label' => fn_t('platform_dispensing_shortcuts_title_label'),
    'platform_dispensing_shortcuts_tooltip' => fn_t('platform_dispensing_shortcuts_tooltip'),
    'platform_dispensing_shortcuts_propagate' => fn_t('platform_dispensing_shortcuts_propagate'),
    'platform_dispensing_shortcuts_propagate_help' => fn_t('platform_dispensing_shortcuts_propagate_help'),
    'platform_dispensing_shortcuts_force' => fn_t('platform_dispensing_shortcuts_force'),
    'platform_dispensing_shortcuts_force_help' => fn_t('platform_dispensing_shortcuts_force_help'),
    'platform_dispensing_shortcuts_force_confirm_title' => fn_t('platform_dispensing_shortcuts_force_confirm_title'),
    'platform_dispensing_shortcuts_force_confirm_intro' => fn_t('platform_dispensing_shortcuts_force_confirm_intro'),
    'platform_dispensing_shortcuts_force_confirm_pages' => fn_t('platform_dispensing_shortcuts_force_confirm_pages'),
    'platform_dispensing_shortcuts_force_execute' => fn_t('platform_dispensing_shortcuts_force_execute'),
    'platform_dispensing_shortcuts_force_cancel' => fn_t('platform_dispensing_shortcuts_force_cancel'),
    'force_propagation_pages' => e(json_encode($moduleTargets, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]'),
    'platform_dispensing_shortcuts_module_target' => fn_t('platform_dispensing_shortcuts_module_target'),
    'platform_dispensing_shortcuts_module_targets_help' => fn_t('platform_dispensing_shortcuts_module_targets_help'),
    'platform_dispensing_shortcuts_url_target' => fn_t('platform_dispensing_shortcuts_url_target'),
    'platform_dispensing_shortcuts_url_placeholder' => fn_t('platform_dispensing_shortcuts_url_placeholder'),
    'platform_dispensing_shortcuts_new_tab' => fn_t('platform_dispensing_shortcuts_new_tab'),
    'platform_dispensing_shortcuts_url_help' => fn_t('platform_dispensing_shortcuts_url_help'),
    'function_key_element_id_placeholder' => fn_t('function_key_element_id_placeholder'),
    'function_key_element_id_help' => fn_t('function_key_element_id_help'),
    'platform_settings_save' => fn_t('save'),
    'module_path_value' => e($modulePath),
    'company_name' => e((string) $company['name']),
    '_csrf_field_html' => csrf_field(),
    '_message_html' => $message,
    '_module_page_options_html' => $pageOptions,
    '_module_target_options_html' => $moduleTargetOptions,
    '_shift_rows_html' => $rows,
]);
page_end();
