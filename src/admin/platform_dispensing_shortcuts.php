<?php
/**
 * @date_cre: Thu 2026-11-19 10:52:55
 * @date_mut: Wed 2026-12-02
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Platform-wide function-key assignments scoped to application pages.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:admin:platform_dispensing_shortcuts
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/dispensing_shortcuts.php';

$currentUser = grompil_require_module_access('platform-dispensing-keys.php');
if (current_company_context($currentUser) !== null || !is_platform_operator($currentUser)) {
    grompil_show_error(
        403,
        86142,
        'Deze keuze is niet mogelijk zolang je voor een bedrijf werkt. Keer terug naar platformbeheer en probeer het opnieuw.',
        'Keuze niet mogelijk'
    );
}

$language = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
if (!in_array($language, ['NL', 'FR', 'EN', 'DE'], true)) {
    $language = 'NL';
}
$actions = fn_dispensingShortcutActions();
$moduleTargets = fn_dispensingShortcutModuleTargets();
$modulePath = is_scalar($_GET['module'] ?? $_POST['module_path'] ?? null)
    ? trim((string) ($_GET['module'] ?? $_POST['module_path'] ?? 'dispense.php'))
    : 'dispense.php';
if (!in_array($modulePath, $moduleTargets, true)) {
    $modulePath = in_array('dispense.php', $moduleTargets, true) ? 'dispense.php' : (string) ($moduleTargets[0] ?? '');
}
$actionsForPage = $modulePath === 'dispense.php'
    ? $actions
    : array_intersect_key($actions, array_flip(['none', 'open_module', 'open_url', 'focus_element', 'click_element']));
$slots = fn_dispensingShortcutSlots();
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
        $moduleTarget = is_scalar($posted['module_target'] ?? null) ? trim((string) $posted['module_target']) : '';
        $urlTarget = is_scalar($posted['url_target'] ?? null) ? trim((string) $posted['url_target']) : '';
        $elementId = is_scalar($posted['element_id'] ?? null) ? trim((string) $posted['element_id']) : '';
        $newTab = isset($posted['new_tab']) && is_scalar($posted['new_tab'])
            && in_array((string) $posted['new_tab'], ['1', 'true', 'on'], true);
        $moduleTargetValid = $actionKey !== 'open_module'
            || in_array($moduleTarget, fn_dispensingShortcutModuleTargets(), true);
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
        if (!$moduleTargetValid || !$urlTargetValid || !$elementTargetValid || (!array_key_exists($actionKey, $actionsForPage) && !$isModuleAction) || strlen($actionKey) > 80 || $titleLength > 80 || $tooltipLength > 250) {
            $valid = false;
        }
        $forcePropagate = isset($posted['force_propagate']) && (string) $posted['force_propagate'] === '1';
        $validated[$keyCode] = [
            'action_key' => $actionKey,
            'action_config' => $actionKey === 'open_url'
                ? ['url' => $urlTarget, 'new_tab' => $newTab]
                : (in_array($actionKey, ['focus_element', 'click_element'], true) ? ['element_id' => $elementId] : []),
            'title' => $title,
            'tooltip' => $tooltip,
            'propagate' => $forcePropagate || (isset($posted['propagate']) && (string) $posted['propagate'] === '1'),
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
        $configuration = fn_loadDispensingShortcutConfiguration($modulePath);
        $saved = $configuration !== false;
        $propagationConfigurations = [];
        foreach ($slots as $slot) {
            if (!$validated[$slot['key_code']]['propagate']) {
                continue;
            }
            foreach ($moduleTargets as $targetModulePath) {
                if ($targetModulePath === $modulePath || array_key_exists($targetModulePath, $propagationConfigurations)) {
                    continue;
                }
                $targetConfiguration = fn_loadDispensingShortcutConfiguration($targetModulePath);
                if ($targetConfiguration === false) {
                    $saved = false;
                    break 2;
                }
                $propagationConfigurations[$targetModulePath] = $targetConfiguration;
            }
        }
        $transactionStarted = false;
        if ($saved) {
            try {
                $transactionStarted = (bool) db_query_params('platform_dispensing_shortcuts.begin', 'BEGIN');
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
            $currentLabels = $configuration[$keyCode]['labels'] ?? [];
            if (!is_array($currentLabels)) {
                $currentLabels = [];
            }
            $currentLabels[$language] = [
                'title' => $validated[$keyCode]['title'],
                'tooltip' => $validated[$keyCode]['tooltip'],
            ];
            $labelsJson = json_encode($currentLabels, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            // action_config is constrained to a JSON object; an empty PHP array encodes as [] instead of {}.
            $actionConfigJson = json_encode((object) $validated[$keyCode]['action_config'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_string($labelsJson) || !is_string($actionConfigJson)) {
                $saved = false;
                break;
            }
            $targetModulePaths = $validated[$keyCode]['propagate'] ? $moduleTargets : [$modulePath];
            foreach ($targetModulePaths as $targetModulePath) {
                if ($targetModulePath !== $modulePath) {
                    $sourceBefore = $configuration[$keyCode] ?? ['action_key' => 'none', 'action_config' => [], 'labels' => []];
                    $targetBefore = $propagationConfigurations[$targetModulePath][$keyCode] ?? ['action_key' => 'none', 'action_config' => [], 'labels' => []];
                    $targetAction = (string) ($targetBefore['action_key'] ?? 'none');
                    if (!$validated[$keyCode]['force_propagate'] && fn_dispensingShortcutActionAvailableOnPage($targetAction, $targetModulePath)) {
                        $isPreviousPropagation = $targetAction === (string) ($sourceBefore['action_key'] ?? 'none')
                            && ($targetBefore['action_config'] ?? []) == ($sourceBefore['action_config'] ?? [])
                            && ($targetBefore['labels'] ?? []) == ($sourceBefore['labels'] ?? []);
                        if ($targetAction !== 'none' && !$isPreviousPropagation) {
                            continue;
                        }
                    } else {
                        // Keep the stored unsupported action as the conflict guard value below.
                    }
                    $replaceableAction = $targetAction;
                } else {
                    $replaceableAction = 'none';
                }
                try {
                    $result = db_query_params(
                        'platform_dispensing_shortcuts.save',
                        'INSERT INTO ft_platform_dispensing_function_keys
                            (module_path, key_code, action_key, action_config, labels, updated_by_user_code, updated_at)
                         VALUES ($1, $2, $3, $4::jsonb, $5::jsonb, $6, now())
                         ON CONFLICT (module_path, key_code) DO UPDATE
                         SET action_key = EXCLUDED.action_key,
                             action_config = EXCLUDED.action_config,
                             labels = EXCLUDED.labels,
                             updated_by_user_code = EXCLUDED.updated_by_user_code,
                             updated_at = now()
                         WHERE NOT $7::boolean OR ft_platform_dispensing_function_keys.action_key = $8',
                        [$targetModulePath, $keyCode, $validated[$keyCode]['action_key'], $actionConfigJson, $labelsJson, (string) $currentUser['user_code'], $targetModulePath !== $modulePath && !$validated[$keyCode]['force_propagate'] ? 'true' : 'false', $replaceableAction]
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
                db_query_params($saved ? 'platform_dispensing_shortcuts.commit' : 'platform_dispensing_shortcuts.rollback', $saved ? 'COMMIT' : 'ROLLBACK');
            } catch (GrompilDatabaseQueryException) {
                $saved = false;
            }
        }
        $message = $saved
            ? '<div class="alert alert-success" role="status">' . e(fn_t('platform_dispensing_shortcuts_saved')) . '</div>'
            : '<div class="alert alert-danger" role="alert">' . e(fn_t('platform_settings_unavailable')) . '</div>';
    }
}

$configuration = fn_loadDispensingShortcutConfiguration($modulePath);
if ($configuration === false) {
    $configuration = [];
    $message = '<div class="alert alert-danger" role="alert">' . e(fn_t('platform_settings_unavailable')) . '</div>';
}

$moduleTargetOptions = '';
foreach ($moduleTargets as $moduleTarget) {
    $moduleTargetOptions .= '<option value="' . e($moduleTarget) . '"></option>';
}
$modulePageOptions = '';
foreach ($moduleTargets as $moduleTarget) {
    $modulePageOptions .= '<option value="' . e($moduleTarget) . '"' . ($moduleTarget === $modulePath ? ' selected' : '')
        . '>' . e($moduleTarget) . '</option>';
}
$rowsByLayer = ['normal' => '', 'ctrl' => '', 'shift' => ''];
foreach ($slots as $slot) {
    $keyCode = $slot['key_code'];
    $config = $configuration[$keyCode] ?? ['action_key' => 'none', 'action_config' => [], 'labels' => []];
    $storedActionKey = (string) ($config['action_key'] ?? 'none');
    $storedActionConfig = is_array($config['action_config'] ?? null) ? $config['action_config'] : [];
    $storedModuleTarget = fn_dispensingShortcutModulePath($storedActionKey);
    $actionKey = $storedModuleTarget !== null
        ? 'open_module'
        : (array_key_exists($storedActionKey, $actionsForPage) ? $storedActionKey : 'none');
    $actionDefaults = $actions[$actionKey] ?? $actions['none'];
    $labels = $config['labels'][$language] ?? [];
    $labels = is_array($labels) ? $labels : [];
    $selectedOptions = '';
    foreach ($actionsForPage as $optionKey => $action) {
        $selected = $optionKey === $actionKey ? ' selected' : '';
        $optionLabel = match ($optionKey) {
            'none' => fn_t($action['title']),
            'open_module' => fn_t($action['title']),
            'open_url' => fn_t($action['title']),
            'open_company_website' => 'index.php?c={company_slug}',
            'focus_element', 'click_element' => fn_t($action['title']),
            default => 'assets/dispensing.js · ' . $optionKey,
        };
        $selectedOptions .= '<option value="' . e($optionKey) . '"'
            . ' data-default-title="' . e(fn_t($action['title']))
            . '" data-default-tooltip="' . e(fn_t($action['tooltip']))
            . '"' . $selected . '>' . e($optionLabel) . '</option>';
    }
    $rowsByLayer[$slot['layer']] .= fn_templateRender('platform_dispensing_shortcut_row.html', [
        'shortcut_key_label' => e($slot['key_label']),
        'shortcut_key_code' => e($keyCode),
        '_shortcut_action_options_html' => $selectedOptions,
        'shortcut_module_target_value' => e((string) ($storedModuleTarget ?? '')),
        'shortcut_module_target_list' => 'dispensing-shortcut-module-targets',
        'shortcut_module_target_aria_label' => e(fn_t('platform_dispensing_shortcuts_module_target')),
        'shortcut_module_target_visibility' => $actionKey === 'open_module' ? '' : 'd-none',
        'shortcut_url_target_visibility' => $actionKey === 'open_url' ? '' : 'd-none',
        'shortcut_url_target_value' => e((string) ($storedActionConfig['url'] ?? '')),
        'shortcut_element_target_visibility' => in_array($actionKey, ['focus_element', 'click_element'], true) ? '' : 'd-none',
        'shortcut_element_id_value' => e((string) ($storedActionConfig['element_id'] ?? '')),
        'shortcut_url_target_aria_label' => e(fn_t('platform_dispensing_shortcuts_url_target')),
        'shortcut_url_target_placeholder' => e(fn_t('platform_dispensing_shortcuts_url_placeholder')),
        'shortcut_new_tab_checked' => ($storedActionConfig['new_tab'] ?? true) === true ? ' checked' : '',
        'platform_dispensing_shortcuts_module_target' => fn_t('platform_dispensing_shortcuts_module_target'),
        'platform_dispensing_shortcuts_module_targets_help' => fn_t('platform_dispensing_shortcuts_module_targets_help'),
        'platform_dispensing_shortcuts_new_tab' => fn_t('platform_dispensing_shortcuts_new_tab'),
        'platform_dispensing_shortcuts_url_help' => fn_t('platform_dispensing_shortcuts_url_help'),
        'shortcut_title_value' => e((string) ($labels['title'] ?? '')),
        'shortcut_title_placeholder' => e(fn_t($actionDefaults['title'])),
        'shortcut_tooltip_value' => e((string) ($labels['tooltip'] ?? '')),
        'shortcut_tooltip_placeholder' => e(fn_t($actionDefaults['tooltip'])),
        'platform_dispensing_shortcuts_propagate' => fn_t('platform_dispensing_shortcuts_propagate'),
        'platform_dispensing_shortcuts_propagate_help' => fn_t('platform_dispensing_shortcuts_propagate_help'),
        'platform_dispensing_shortcuts_force' => fn_t('platform_dispensing_shortcuts_force'),
        'platform_dispensing_shortcuts_force_help' => fn_t('platform_dispensing_shortcuts_force_help'),
    ]);
}

page_start(fn_t('platform_dispensing_shortcuts_title'), $currentUser);
echo fn_templateRender('platform_dispensing_shortcuts.html', [
    'platform_dispensing_shortcuts_title' => fn_t('platform_dispensing_shortcuts_title'),
    'platform_dispensing_shortcuts_intro' => fn_t('platform_dispensing_shortcuts_intro'),
    'platform_dispensing_shortcuts_language' => fn_t('platform_dispensing_shortcuts_language'),
    'platform_dispensing_shortcuts_normal' => fn_t('platform_dispensing_shortcuts_normal'),
    'platform_dispensing_shortcuts_ctrl' => fn_t('platform_dispensing_shortcuts_ctrl'),
    'platform_dispensing_shortcuts_shift' => fn_t('platform_dispensing_shortcuts_shift'),
    'platform_dispensing_shortcuts_key' => fn_t('platform_dispensing_shortcuts_key'),
    'platform_dispensing_shortcuts_action' => fn_t('platform_dispensing_shortcuts_action'),
    'platform_dispensing_shortcuts_module_target' => fn_t('platform_dispensing_shortcuts_module_target'),
    'platform_dispensing_shortcuts_module_targets_help' => fn_t('platform_dispensing_shortcuts_module_targets_help'),
    'platform_dispensing_shortcuts_url_target' => fn_t('platform_dispensing_shortcuts_url_target'),
    'platform_dispensing_shortcuts_url_placeholder' => fn_t('platform_dispensing_shortcuts_url_placeholder'),
    'platform_dispensing_shortcuts_new_tab' => fn_t('platform_dispensing_shortcuts_new_tab'),
    'platform_dispensing_shortcuts_url_help' => fn_t('platform_dispensing_shortcuts_url_help'),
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
    'platform_dispensing_shortcuts_page' => fn_t('platform_dispensing_shortcuts_page'),
    'platform_dispensing_shortcuts_default_none' => fn_t('platform_dispensing_shortcuts_default_none'),
    'function_key_element_id_placeholder' => fn_t('function_key_element_id_placeholder'),
    'function_key_element_id_help' => fn_t('function_key_element_id_help'),
    'platform_settings_save' => fn_t('save'),
    'shortcut_label_language' => e($language),
    'module_path_value' => e($modulePath),
    '_csrf_field_html' => csrf_field(),
    '_message_html' => $message,
    '_normal_rows_html' => $rowsByLayer['normal'],
    '_ctrl_rows_html' => $rowsByLayer['ctrl'],
    '_shift_rows_html' => $rowsByLayer['shift'],
    '_module_target_options_html' => $moduleTargetOptions,
    '_module_page_options_html' => $modulePageOptions,
]);
page_end();
