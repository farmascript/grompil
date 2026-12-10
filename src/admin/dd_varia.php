<?php
/**
 * @date_cre: Fri 2026-10-30
 * @date_mut: Sat 2026-11-28 15:51:24
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages platform-wide hierarchical dropdown values and translations.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:admin:dd_varia
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
require_once GROMPIL_ROOT . '/includes/dd_varia.php';
$currentUser = grompil_require_module_access('dd-varia.php');
if (($currentUser['company_id'] ?? null) !== null || !is_platform_operator($currentUser)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
}

$languages = ['NL', 'FR', 'EN', 'DE'];
$messageKey = (string) ($_SESSION['dd_varia_message']['key'] ?? '');
$messageType = (string) ($_SESSION['dd_varia_message']['type'] ?? 'info');
unset($_SESSION['dd_varia_message']);
$editingId = 0;
$formValues = [
    'list_key' => strtolower(trim((string) ($_GET['list'] ?? ''))),
    'key' => '',
    'parent_id' => '',
    'info' => '',
    'sort_order' => '0',
    'is_active' => true,
    'is_mutable' => true,
    'short_codes' => array_fill_keys($languages, ''),
    'translations' => array_fill_keys($languages, ''),
];

/**
 * Keep this page's existing false-result branches while logging failures centrally.
 *
 * @param string $operation Stable database operation identifier.
 * @param string $sql Parameterized PostgreSQL statement.
 * @param array<int, mixed> $params Positional query parameters.
 * @return PgSql\Result|false
 */
function dd_varia_admin_query(string $operation, string $sql, array $params = []): PgSql\Result|false
{
    try {
        return db_query_params($operation, $sql, $params);
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
}

/**
 * Store a translated message for the next request and redirect after a change.
 *
 * @param string $key The translation key.
 * @param string $type The Bootstrap alert type.
 * @param string $listKey The list to show after redirecting.
 * @return never
 */
function dd_varia_admin_redirect(string $key, string $type, string $listKey): never
{
    $_SESSION['dd_varia_message'] = ['key' => $key, 'type' => $type];
    redirect('dd-varia.php?list=' . rawurlencode($listKey));
}

/**
 * Build a readable, stable translation key for one list value.
 *
 * @param string $listKey The lookup-list identifier.
 * @param string $key The stable item key.
 * @return string
 */
function dd_varia_admin_translation_key(string $listKey, string $key): string
{
    $normalizedKey = $key === '_root' ? 'root' : $key;
    $translationKey = 'ddv_' . $listKey . '_' . $normalizedKey;
    if (strlen($translationKey) <= 120) {
        return $translationKey;
    }
    return 'ddv_' . substr($listKey, 0, 40) . '_' . substr($normalizedKey, 0, 40) . '_'
        . substr(md5($listKey . ':' . $normalizedKey), 0, 16);
}

/**
 * Return the translation key stored in a dd_varia content token.
 *
 * @param string $content The token stored in the content column.
 * @return string
 */
function dd_varia_admin_translation_key_from_content(string $content): string
{
    return preg_match('/^@([A-Za-z0-9_.-]{1,120})@$/', $content, $match) === 1
        ? $match[1]
        : '';
}

/**
 * Save the four platform-wide translations for one lookup row.
 *
 * @param string $translationKey The stable translation key for the row.
 * @param array $values The translation values by language code.
 * @return bool
 */
function dd_varia_admin_save_translations(string $translationKey, array $values): bool
{
    foreach (['NL', 'FR', 'EN', 'DE'] as $language) {
        $result = dd_varia_admin_query(
            'dd_varia.save_translation',
            'INSERT INTO ft_substitutions (company_id, "key", "value", code)
             VALUES (0, $1, $2, $3)
             ON CONFLICT (company_id, "key", code) DO UPDATE
             SET "value" = EXCLUDED."value", updated_at = now()',
            [$translationKey, $values[$language], $language]
        );
        if (!$result) {
            return false;
        }
    }
    return true;
}

/**
 * Publish all four general language files after lookup labels change.
 *
 * @return bool
 */
function dd_varia_admin_publish_translations(): bool
{
    $published = true;
    foreach (['NL', 'FR', 'EN', 'DE'] as $language) {
        $published = fn_exportLanguageFile($language) && $published;
    }
    return $published;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $listKey = strtolower(trim((string) ($_POST['list_key'] ?? '')));
    $selectedList = $listKey;

    if ($action === 'deactivate') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $result = $id !== false && $id !== null
            ? dd_varia_admin_query(
                'dd_varia.deactivate',
                'UPDATE ft_dd_varia AS item SET is_active = FALSE, updated_at = now()
                 WHERE item.id = $1 AND item.list_key = $2
                   AND item.is_mutable
                   AND NOT EXISTS (
                       SELECT 1 FROM ft_dd_varia AS child
                       WHERE child.parent_id = item.id AND child.is_active
                   )',
                [$id, $listKey]
            )
            : false;
        if ($result && pg_affected_rows($result) === 1) {
            dd_varia_clear_options_cache();
            dd_varia_admin_redirect('dd_varia_deactivated', 'success', $listKey);
        }
        dd_varia_admin_redirect('dd_varia_deactivate_blocked', 'danger', $listKey);
    }

    $editingId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $editingId = $editingId === false || $editingId === null ? 0 : (int) $editingId;
    $key = strtolower(trim((string) ($_POST['key'] ?? '')));
    $parentInput = trim((string) ($_POST['parent_id'] ?? ''));
    $parentId = $parentInput === '' ? null : filter_var($parentInput, FILTER_VALIDATE_INT);
    $info = trim((string) ($_POST['info'] ?? ''));
    $sortOrder = filter_var($_POST['sort_order'] ?? null, FILTER_VALIDATE_INT);
    $isActive = isset($_POST['is_active']) && (string) $_POST['is_active'] === '1';
    $isMutable = isset($_POST['is_mutable']) && (string) $_POST['is_mutable'] === '1';
    if ($listKey === 'dispensing_statuses') {
        $isMutable = false;
    }
    $shortCodeValues = [];
    foreach ($languages as $language) {
        $rawShortCode = $_POST['short_code_' . strtolower($language)] ?? null;
        $shortCodeValues[$language] = is_string($rawShortCode) ? trim($rawShortCode) : '';
    }
    $translationValues = [];
    foreach ($languages as $language) {
        $rawValue = $_POST['translation_' . strtolower($language)] ?? null;
        $translationValues[$language] = is_string($rawValue) ? trim($rawValue) : '';
    }

    $formValues = [
        'list_key' => $listKey,
        'key' => $key,
        'parent_id' => $parentInput,
        'info' => $info,
        'sort_order' => is_int($sortOrder) ? (string) $sortOrder : '',
        'is_active' => $isActive,
        'is_mutable' => $isMutable,
        'short_codes' => $shortCodeValues,
        'translations' => $translationValues,
    ];

    $valid = preg_match('/^[a-z][a-z0-9_-]{0,79}$/', $listKey) === 1
        && preg_match('/^(_root|[a-z][a-z0-9_-]{0,79})$/', $key) === 1
        && $parentId !== false
        && ($parentId === null || (is_int($parentId) && $parentId > 0))
        && is_int($sortOrder) && $sortOrder >= -100000 && $sortOrder <= 100000
        && strlen($info) <= 4000;
    foreach ($translationValues as $translationValue) {
        $valid = $valid && $translationValue !== '' && strlen($translationValue) <= 2000;
    }
    if ($listKey === 'dispensing_statuses' && $key !== '_root') {
        foreach ($shortCodeValues as $shortCode) {
            $valid = $valid && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}._-]{0,11}$/u', $shortCode) === 1;
        }
    }

    $existing = null;
    if ($valid && $editingId > 0) {
        $existingResult = dd_varia_admin_query(
            'dd_varia.load_existing',
            'SELECT id, list_key, "key", content, is_mutable FROM ft_dd_varia WHERE id = $1',
            [$editingId]
        );
        $existing = $existingResult ? pg_fetch_assoc($existingResult) : false;
        $valid = is_array($existing)
            && $listKey === (string) $existing['list_key']
            && $key === (string) $existing['key']
            && $existing['is_mutable'] === 't';
    } elseif ($editingId > 0) {
        $valid = false;
    }

    if ($valid && $editingId === 0) {
        $duplicateResult = dd_varia_admin_query(
            'dd_varia.check_duplicate',
            'SELECT 1 FROM ft_dd_varia WHERE list_key = $1 AND "key" = $2',
            [$listKey, $key]
        );
        $valid = (bool) $duplicateResult && pg_num_rows($duplicateResult) === 0;
    }

    if ($valid && $parentId !== null) {
        $parentResult = dd_varia_admin_query(
            'dd_varia.check_parent',
            'SELECT id FROM ft_dd_varia
             WHERE id = $1 AND list_key = $2 AND (is_active OR $3::BOOLEAN = false)',
            [$parentId, $listKey, $isActive ? 'true' : 'false']
        );
        $valid = (bool) $parentResult && pg_num_rows($parentResult) === 1;
    }

    if ($valid && $editingId > 0 && $parentId !== null) {
        $cycleResult = dd_varia_admin_query(
            'dd_varia.check_cycle',
            'WITH RECURSIVE descendants(id) AS (
                 SELECT id FROM ft_dd_varia WHERE id = $1
                 UNION
                 SELECT child.id FROM ft_dd_varia AS child
                 JOIN descendants AS tree ON child.parent_id = tree.id
             )
             SELECT EXISTS (SELECT 1 FROM descendants WHERE id = $2) AS creates_cycle',
            [$editingId, $parentId]
        );
        $cycle = $cycleResult ? pg_fetch_result($cycleResult, 0, 0) : 't';
        $valid = $cycle === 'f';
    }

    if ($valid && $editingId > 0 && !$isActive) {
        $activeChildResult = dd_varia_admin_query(
            'dd_varia.check_active_children',
            'SELECT EXISTS (
                SELECT 1 FROM ft_dd_varia WHERE parent_id = $1 AND is_active
             )',
            [$editingId]
        );
        $valid = $activeChildResult !== false
            && pg_fetch_result($activeChildResult, 0, 0) === 'f';
    }

    if ($valid && $listKey === 'dispensing_statuses' && $key !== '_root') {
        foreach ($shortCodeValues as $language => $shortCode) {
            $duplicateCode = dd_varia_admin_query(
                'dd_varia.check_short_code',
                'SELECT 1 FROM ft_dd_varia
                 WHERE list_key = $1 AND id <> $2
                   AND lower(btrim(short_codes ->> $3::TEXT)) = lower(btrim($4))',
                [$listKey, $editingId, $language, $shortCode]
            );
            if ($duplicateCode === false || pg_num_rows($duplicateCode) > 0) {
                $valid = false;
                break;
            }
        }
    }

    if (!$valid) {
        $messageKey = 'dd_varia_invalid';
        $messageType = 'danger';
    } else {
        $translationKey = $editingId > 0
            ? dd_varia_admin_translation_key_from_content((string) $existing['content'])
            : dd_varia_admin_translation_key($listKey, $key);
        $contentToken = '@' . $translationKey . '@';
        $started = (bool) dd_varia_admin_query('dd_varia.save.begin', 'BEGIN');
        if ($started && $editingId > 0) {
            $saved = dd_varia_admin_query(
                'dd_varia.update',
                'UPDATE ft_dd_varia
                 SET parent_id = $1::BIGINT, info = $2, sort_order = $3,
                     is_active = $4, is_mutable = $5, short_codes = $6::JSONB, updated_at = now()
                 WHERE id = $7 AND list_key = $8 AND is_mutable',
                [$parentId, $info, $sortOrder, $isActive ? 'true' : 'false', $isMutable ? 'true' : 'false',
                    json_encode($listKey === 'dispensing_statuses' ? $shortCodeValues : (object) [], JSON_UNESCAPED_UNICODE),
                    $editingId, $listKey]
            );
            $rowId = $editingId;
        } elseif ($started) {
            $saved = dd_varia_admin_query(
                'dd_varia.insert',
                'INSERT INTO ft_dd_varia (list_key, "key", content, parent_id, info, sort_order, is_active, is_mutable, short_codes)
                 VALUES ($1, $2, $3, $4::BIGINT, $5, $6, $7, $8, $9::JSONB)
                 RETURNING id',
                [$listKey, $key, $contentToken, $parentId, $info, $sortOrder, $isActive ? 'true' : 'false',
                    $isMutable ? 'true' : 'false',
                    json_encode($listKey === 'dispensing_statuses' ? $shortCodeValues : (object) [], JSON_UNESCAPED_UNICODE)]
            );
            $inserted = $saved ? pg_fetch_assoc($saved) : false;
            $rowId = is_array($inserted) ? (int) $inserted['id'] : 0;
        } else {
            $saved = false;
            $rowId = 0;
        }

        if ($saved && $rowId > 0) {
            $saved = $translationKey !== ''
                && dd_varia_admin_save_translations($translationKey, $translationValues);
        }
        if ($saved && $rowId > 0 && dd_varia_admin_query('dd_varia.save.commit', 'COMMIT')) {
            dd_varia_clear_options_cache();
            $published = dd_varia_admin_publish_translations();
            dd_varia_admin_redirect(
                $published ? 'dd_varia_saved' : 'dd_varia_publish_failed',
                $published ? 'success' : 'warning',
                $listKey
            );
        }
        dd_varia_admin_query('dd_varia.save.rollback', 'ROLLBACK');
        error_log('Platform lookup value could not be saved.');
        $messageKey = 'dd_varia_save_failed';
        $messageType = 'danger';
    }
}

$selectedList = strtolower(trim((string) ($formValues['list_key'] ?: ($_GET['list'] ?? ''))));
$listResult = dd_varia_admin_query(
    'dd_varia.list_keys',
    'SELECT DISTINCT list_key FROM ft_dd_varia ORDER BY list_key'
);
$listKeys = [];
while ($listResult && $listRow = pg_fetch_assoc($listResult)) {
    $listKeys[] = (string) $listRow['list_key'];
}
if ($selectedList === '' && $listKeys !== []) {
    $selectedList = $listKeys[0];
    $formValues['list_key'] = $selectedList;
}

$rowsById = [];
$childrenByParent = [];
if ($selectedList !== '' && preg_match('/^[a-z][a-z0-9_-]{0,79}$/', $selectedList)) {
    $listResult = dd_varia_admin_query(
        'dd_varia.list_rows',
        'SELECT id, list_key, "key", content, parent_id, info, sort_order, is_active, is_mutable, short_codes, updated_at
         FROM ft_dd_varia WHERE list_key = $1 ORDER BY sort_order, "key", id',
        [$selectedList]
    );
    while ($listResult && $row = pg_fetch_assoc($listResult)) {
        $row['id'] = (int) $row['id'];
        $row['parent_id'] = $row['parent_id'] === null ? null : (int) $row['parent_id'];
        $rowsById[$row['id']] = $row;
        $parentIndex = $row['parent_id'] === null ? 'root' : (string) $row['parent_id'];
        $childrenByParent[$parentIndex][] = $row['id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $editingId === 0 && $formValues['parent_id'] === '') {
    foreach ($rowsById as $row) {
        if ((string) $row['key'] === '_root' && $row['parent_id'] === null && $row['is_active'] === 't') {
            $formValues['parent_id'] = (string) $row['id'];
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
    if ($editId !== false && $editId !== null && (int) $editId > 0) {
        $editResult = dd_varia_admin_query(
            'dd_varia.load_for_edit',
            'SELECT * FROM ft_dd_varia WHERE id = $1',
            [(int) $editId]
        );
        $editRow = $editResult ? pg_fetch_assoc($editResult) : false;
        if ($editRow && (string) $editRow['list_key'] === $selectedList) {
            if ($editRow['is_mutable'] === 't') {
                $editingId = (int) $editRow['id'];
                $formValues['list_key'] = (string) $editRow['list_key'];
                $formValues['key'] = (string) $editRow['key'];
                $formValues['parent_id'] = $editRow['parent_id'] === null ? '' : (string) $editRow['parent_id'];
                $formValues['info'] = dd_varia_parse_info((string) $editRow['info'])['text'];
                $formValues['sort_order'] = (string) $editRow['sort_order'];
                $formValues['is_active'] = $editRow['is_active'] === 't';
                $formValues['is_mutable'] = true;
                $shortCodes = json_decode((string) ($editRow['short_codes'] ?? '{}'), true);
                if (is_array($shortCodes)) {
                    foreach ($languages as $language) {
                        $formValues['short_codes'][$language] = (string) ($shortCodes[$language] ?? '');
                    }
                }
                $translationKey = dd_varia_admin_translation_key_from_content((string) $editRow['content']);
                $translationResult = dd_varia_admin_query(
                    'dd_varia.load_translations',
                    'SELECT code, "value" FROM ft_substitutions
                     WHERE company_id = 0 AND "key" = $1 AND code IN (\'NL\', \'FR\', \'EN\', \'DE\')',
                    [$translationKey]
                );
                while ($translationResult && $translation = pg_fetch_assoc($translationResult)) {
                    $formValues['translations'][$translation['code']] = (string) $translation['value'];
                }
            } else {
                $messageKey = 'dd_varia_immutable';
                $messageType = 'info';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $editingId > 0) {
    $formValues['key'] = strtolower(trim((string) ($_POST['key'] ?? '')));
}

$listOptionsHtml = '<option value="">' . e(fn_t('dd_varia_list_choose')) . '</option>';
foreach ($listKeys as $listKeyOption) {
    $selected = $selectedList === $listKeyOption ? ' selected' : '';
    $listOptionsHtml .= '<option value="' . e($listKeyOption) . '"' . $selected . '>'
        . e($listKeyOption) . '</option>';
}

$parentOptionsHtml = '<option value="">' . e(fn_t('dd_varia_parent_none')) . '</option>';
$descendantIds = [];
if ($editingId > 0) {
    $collectDescendants = static function (int $parentId) use (&$collectDescendants, &$descendantIds, $childrenByParent): void {
        foreach ($childrenByParent[(string) $parentId] ?? [] as $childId) {
            $descendantIds[$childId] = true;
            $collectDescendants($childId);
        }
    };
    $collectDescendants($editingId);
}
$addParentOptions = static function (?int $parentId, int $depth) use (&$addParentOptions, &$parentOptionsHtml, $childrenByParent, $rowsById, $descendantIds, $editingId, $formValues, $selectedList): void {
    foreach ($childrenByParent[$parentId === null ? 'root' : (string) $parentId] ?? [] as $rowId) {
        if ($rowId === $editingId || isset($descendantIds[$rowId])) {
            continue;
        }
        $row = $rowsById[$rowId];
        if ($row['is_active'] !== 't' && (string) $formValues['parent_id'] !== (string) $rowId) {
            continue;
        }
        $selected = (string) $formValues['parent_id'] === (string) $rowId ? ' selected' : '';
        $prefix = str_repeat('— ', min($depth, 12));
        $parentLabel = (string) $row['key'] === '_root' ? $selectedList : (string) $row['key'];
        $parentOptionsHtml .= '<option value="' . $rowId . '"' . $selected . '>'
            . e($prefix . $parentLabel) . '</option>';
        $addParentOptions($rowId, $depth + 1);
    }
};
$addParentOptions(null, 0);

$renderRows = static function (?int $parentId, int $depth) use (&$renderRows, $childrenByParent, $rowsById, $selectedList): string {
    $html = '';
    foreach ($childrenByParent[$parentId === null ? 'root' : (string) $parentId] ?? [] as $rowId) {
        $row = $rowsById[$rowId];
        $deleteForm = $row['is_mutable'] === 't' ? '<form method="post" action="dd-varia.php?list=' . rawurlencode((string) $row['list_key'])
            . '" class="d-inline">' . csrf_field()
            . '<input id=field-732235 type="hidden" name="action" value="deactivate">'
            . '<input id=field-419239 type="hidden" name="id" value="' . $rowId . '">'
            . '<input id=field-548993 type="hidden" name="list_key" value="' . e((string) $row['list_key']) . '">'
            . '<button class="btn btn-link btn-sm text-danger p-0" type="submit">' . e(fn_t('dd_varia_remove')) . '</button>'
            . '</form>' : '';
        $shortCodes = json_decode((string) ($row['short_codes'] ?? '{}'), true);
        $shortCodeParts = [];
        if (is_array($shortCodes)) {
            foreach (['NL', 'FR', 'EN', 'DE'] as $language) {
                if (isset($shortCodes[$language]) && is_string($shortCodes[$language]) && $shortCodes[$language] !== '') {
                    $shortCodeParts[] = $language . ': ' . $shortCodes[$language];
                }
            }
        }
        $parentKey = $row['parent_id'] === null ? null : (string) $rowsById[$row['parent_id']]['key'];
        $parentLabel = $parentKey === null ? '—' : ($parentKey === '_root' ? $selectedList : $parentKey);
        $html .= fn_templateRender('dd_varia_row.html', [
            'dd_varia_key' => (string) $row['key'],
            'dd_varia_parent' => $parentLabel,
            'dd_varia_label' => fn_t(substr((string) $row['content'], 1, -1)),
            'dd_varia_info' => e(dd_varia_parse_info((string) $row['info'])['text']),
            'dd_varia_order' => (string) $row['sort_order'],
            'dd_varia_status' => $row['is_active'] === 't' ? fn_t('active') : fn_t('inactive'),
            'dd_varia_mutability' => $row['is_mutable'] === 't' ? fn_t('dd_varia_mutable') : fn_t('dd_varia_immutable_label'),
            'dd_varia_short_codes' => e(implode(' · ', $shortCodeParts)),
            'dd_varia_indent' => str_repeat('— ', min($depth, 12)),
            '_dd_varia_edit_href' => 'dd-varia.php?list=' . rawurlencode((string) $row['list_key']) . '&edit=' . $rowId,
            '_dd_varia_edit_link_html' => $row['is_mutable'] === 't'
                ? '<a class="btn btn-link btn-sm p-0" href="dd-varia.php?list=' . rawurlencode((string) $row['list_key']) . '&edit=' . $rowId . '">' . e(fn_t('edit')) . '</a>'
                : '<span class="badge text-bg-light">' . e(fn_t('dd_varia_immutable_label')) . '</span>',
            '_dd_varia_remove_form_html' => $row['is_active'] === 't' ? $deleteForm : '',
        ]);
        $html .= $renderRows($rowId, $depth + 1);
    }
    return $html;
};
$rowsHtml = $renderRows(null, 0);
if ($rowsHtml === '') {
    $rowsHtml = '<tr><td colspan="9" class="text-secondary">' . e(fn_t('dd_varia_no_rows')) . '</td></tr>';
}

$editingLabel = $editingId > 0 ? fn_t('dd_varia_edit_heading') : fn_t('dd_varia_add_heading');
$formListKey = $formValues['list_key'];
$formKey = $formValues['key'];
if ($editingId === 0 && $formKey === '' && $rowsById === []) {
    $formKey = '_root';
}
if ($editingId === 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $formValues['is_mutable'] = $selectedList !== 'dispensing_statuses';
}
$message = $messageKey === '' ? '' : '<div class="alert alert-' . e($messageType)
    . '" role="status">' . e(fn_t($messageKey)) . '</div>';
$shortCodeFieldsHtml = '';
if ($selectedList === 'dispensing_statuses' && $formKey !== '_root') {
    foreach ($languages as $language) {
        $shortCodeFieldsHtml .= '<div class="col-md-3"><label class="form-label" for="dd-varia-short-code-'
            . strtolower($language) . '">' . e(fn_t('dd_varia_short_code_label')) . ' · ' . e(fn_t('dd_varia_language_' . strtolower($language)))
            . '</label><input class="form-control" id="dd-varia-short-code-' . strtolower($language)
            . '" name="short_code_' . strtolower($language) . '" maxlength="12" required value="'
            . e((string) ($formValues['short_codes'][$language] ?? '')) . '"></div>';
    }
}
$mutabilityControlHtml = $selectedList === 'dispensing_statuses'
    ? '<div class="alert alert-info py-2 mb-2">' . e(fn_t('dd_varia_immutable_after_create')) . '</div>'
    : '<div class="form-check mb-2"><input id=field-170878 type="hidden" name="is_mutable" value="0">'
        . '<input class="form-check-input" id="dd-varia-mutable" name="is_mutable" type="checkbox" value="1"'
        . ($formValues['is_mutable'] ? ' checked' : '') . '><label class="form-check-label" for="dd-varia-mutable">'
        . e(fn_t('dd_varia_mutable')) . '</label><div class="form-text">' . e(fn_t('dd_varia_mutability_help')) . '</div></div>';

page_start(fn_t('dd_varia_title'), $currentUser);
echo fn_templateRender('dd_varia.html', [
    'dd_varia_title' => fn_t('dd_varia_title'),
    'dd_varia_intro' => fn_t('dd_varia_intro'),
    'dd_varia_list_label' => fn_t('dd_varia_list_label'),
    'dd_varia_list_choose' => fn_t('dd_varia_list_choose'),
    'dd_varia_add_heading' => $editingLabel,
    'dd_varia_key_label' => fn_t('dd_varia_key_label'),
    'dd_varia_parent_label' => fn_t('dd_varia_parent_label'),
    'dd_varia_parent_none' => fn_t('dd_varia_parent_none'),
    'dd_varia_info_label' => fn_t('dd_varia_info_label'),
    'dd_varia_order_label' => fn_t('dd_varia_order_label'),
    'dd_varia_active_label' => fn_t('dd_varia_active_label'),
    'dd_varia_translation_help' => fn_t('dd_varia_translation_help'),
    'dd_varia_short_code_label' => fn_t('dd_varia_short_code_label'),
    'dd_varia_translation_label' => fn_t('dd_varia_translation_label'),
    'dd_varia_save' => fn_t('save'),
    'dd_varia_cancel' => fn_t('cancel'),
    'dd_varia_table_key' => fn_t('dd_varia_key_label'),
    'dd_varia_table_parent' => fn_t('dd_varia_parent_label'),
    'dd_varia_table_label' => fn_t('dd_varia_translation_label'),
    'dd_varia_table_short_codes' => fn_t('dd_varia_short_code_label'),
    'dd_varia_table_info' => fn_t('dd_varia_info_label'),
    'dd_varia_table_order' => fn_t('dd_varia_order_label'),
    'dd_varia_table_status' => fn_t('dd_varia_table_status'),
    'dd_varia_table_mutability' => fn_t('dd_varia_mutability_label'),
    'dd_varia_table_actions' => fn_t('dd_varia_table_actions'),
    'dd_varia_remove' => fn_t('dd_varia_remove'),
    'dd_varia_no_rows' => fn_t('dd_varia_no_rows'),
    'dd_varia_key_value' => $formKey,
    'dd_varia_mutability_label' => fn_t('dd_varia_mutability_label'),
    'dd_varia_list_value' => $formListKey,
    'dd_varia_info_value' => $formValues['info'],
    'dd_varia_sort_value' => $formValues['sort_order'],
    '_dd_varia_is_active_checked' => $formValues['is_active'] ? 'checked' : '',
    '_dd_varia_short_code_fields_html' => $shortCodeFieldsHtml,
    '_dd_varia_mutability_control_html' => $mutabilityControlHtml,
    '_dd_varia_edit_id_html' => $editingId > 0 ? '<input id=field-272036 type="hidden" name="id" value="' . $editingId . '">' : '',
    '_dd_varia_key_readonly' => $editingId > 0 ? 'readonly' : '',
    '_dd_varia_list_readonly' => $editingId > 0 ? 'readonly' : '',
    '_dd_varia_parent_options_html' => $parentOptionsHtml,
    '_dd_varia_list_options_html' => $listOptionsHtml,
    '_dd_varia_rows_html' => $rowsHtml,
    '_dd_varia_message_html' => $message,
    '_dd_varia_csrf_field_html' => csrf_field(),
    '_dd_varia_action' => $editingId > 0 ? 'update' : 'add',
    '_dd_varia_cancel_html' => $editingId > 0
        ? '<a class="btn btn-outline-secondary" href="dd-varia.php?list=' . rawurlencode($selectedList) . '">'
            . e(fn_t('cancel')) . '</a>'
        : '',
    'dd_varia_translation_nl' => fn_t('dd_varia_language_nl'),
    'dd_varia_translation_fr' => fn_t('dd_varia_language_fr'),
    'dd_varia_translation_en' => fn_t('dd_varia_language_en'),
    'dd_varia_translation_de' => fn_t('dd_varia_language_de'),
    'dd_varia_translation_nl_value' => $formValues['translations']['NL'],
    'dd_varia_translation_fr_value' => $formValues['translations']['FR'],
    'dd_varia_translation_en_value' => $formValues['translations']['EN'],
    'dd_varia_translation_de_value' => $formValues['translations']['DE'],
    'dd_varia_short_code_nl_value' => $formValues['short_codes']['NL'],
    'dd_varia_short_code_fr_value' => $formValues['short_codes']['FR'],
    'dd_varia_short_code_en_value' => $formValues['short_codes']['EN'],
    'dd_varia_short_code_de_value' => $formValues['short_codes']['DE'],
    '_dd_varia_list_choose_selected' => $selectedList === '' ? 'selected' : '',
]);
page_end();
