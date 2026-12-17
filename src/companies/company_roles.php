<?php
/**
 * @date_cre: Sun 2026-10-18 20:35:49
 * @date_mut: Sun 2026-12-06
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages roles and permissions within a company.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:company_roles
 */

declare(strict_types=1);



require GROMPIL_ROOT . '/includes/bootstrap.php';
$user = require_login();
$company = require_company_context($user);
if (!grompil_can_access_module('company_roles.php', $user, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Geen toegang');
}

$messageKey = '';
$permissionCatalog = [
    'company.users.manage' => 'company_permission_users',
    'company.roles.manage' => 'company_permission_roles',
    'company.settings.manage' => 'company_permission_settings',
    'company.products.manage' => 'company_permission_products',
    'company.translations.manage' => 'company_permission_translations',
    'pharmacy.dispense' => 'company_permission_dispense',
    'pharmacy.compounding' => 'company_permission_compounding',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete') {
        try {
            $deleted = db_query_params(
                'company_roles.delete',
                'DELETE FROM ct_company_roles AS cr
                 WHERE cr.id=$1 AND cr.company_id=$2 AND cr.is_system=FALSE
                   AND NOT EXISTS (
                       SELECT 1 FROM ct_company_users AS cu
                       WHERE cu.company_id=cr.company_id
                         AND cu.company_role_id=cr.id
                   )',
                [$id, $company['id']]
            );
        } catch (GrompilDatabaseQueryException) {
            $deleted = false;
        }
        $messageKey = $deleted && pg_affected_rows($deleted) > 0
            ? 'company_role_deleted'
            : 'company_role_delete_blocked';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $level = filter_var($_POST['level'] ?? null, FILTER_VALIDATE_INT);
        $permissions = array_values(array_intersect(
            array_keys($permissionCatalog),
            (array) ($_POST['permissions'] ?? [])
        ));

        if ($name === '' || $level === false || $level === null || $level < 1 || $level >= 200) {
            $messageKey = $name === '' ? 'role_name_required' : 'company_role_level_invalid';
        } else {
            $permissionsJson = json_encode($permissions, JSON_THROW_ON_ERROR);
            try {
                if ($id > 0) {
                    $result = db_query_params(
                        'company_roles.update',
                        'UPDATE ct_company_roles SET name=$1, description=$2, level=$3,
                            permissions=$4::jsonb, updated_at=now()
                         WHERE id=$5 AND company_id=$6 AND is_system=FALSE',
                        [$name, $description, $level, $permissionsJson, $id, $company['id']]
                    );
                } else {
                    $result = db_query_params(
                        'company_roles.create',
                        'INSERT INTO ct_company_roles (company_id, name, description, level, permissions)
                         VALUES ($1, $2, $3, $4, $5::jsonb)',
                        [$company['id'], $name, $description, $level, $permissionsJson]
                    );
                }
            } catch (GrompilDatabaseQueryException) {
                $result = false;
            }
            $messageKey = $result ? 'company_role_saved' : 'company_role_save_failed';
        }
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    try {
        $result = db_query_params(
            'company_roles.load_for_edit',
            'SELECT cr.*,
                    (SELECT count(*) FROM ct_company_users member
                     WHERE member.company_id=cr.company_id AND member.company_role_id=cr.id) AS users_count
             FROM ct_company_roles cr
             WHERE cr.id=$1 AND cr.company_id=$2 AND cr.is_system=FALSE',
            [(int) $_GET['edit'], $company['id']]
        );
    } catch (GrompilDatabaseQueryException) {
        $result = false;
    }
    $editing = $result ? pg_fetch_assoc($result) : null;
}

$selectedPermissions = $editing ? (json_decode($editing['permissions'], true) ?: []) : [];
$deleteRoleHtml = '';
if ($editing && (int) $editing['users_count'] === 0) {
    $deleteRoleHtml = '<form method="post" action="company_roles.php" class="mt-3" onsubmit="return confirm(this.dataset.confirm)" data-confirm="'
        . e(fn_t('company_role_delete_confirm')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int) $editing['id'] . '">'
        . '<button class="btn btn-outline-danger" type="submit">' . e(fn_t('company_role_delete')) . '</button></form>';
}
$permissionChecks = '';
foreach ($permissionCatalog as $permission => $label) {
    $permissionChecks .= fn_templateRender('roles_permission.html', [
        'permission_key' => $permission,
        'permission_label' => fn_t($label),
        '_checked' => in_array($permission, $selectedPermissions, true) ? 'checked' : '',
    ]);
}

$rows = '';
try {
    $result = db_query_params(
        'company_roles.list',
        'SELECT cr.*, count(cu.user_code) AS users_count
         FROM ct_company_roles AS cr
         LEFT JOIN ct_company_users AS cu ON cu.company_id=cr.company_id AND cu.company_role_id=cr.id
         WHERE cr.company_id=$1 AND cr.level > 0 AND cr.level < 200
         GROUP BY cr.id ORDER BY cr.is_system DESC, cr.level, cr.name',
        [$company['id']]
    );
} catch (GrompilDatabaseQueryException) {
    $result = false;
}
while ($result && $role = pg_fetch_assoc($result)) {
    $permissionKeys = json_decode($role['permissions'], true) ?: [];
    $labels = array_map(
        static fn (string $permission): string => fn_t($permissionCatalog[$permission] ?? $permission),
        $permissionKeys
    );
    $edit = $role['is_system'] === 't'
        ? e(fn_t('system_role'))
        : '<a href="company_roles.php?edit=' . (int) $role['id'] . '">' . e(fn_t('edit')) . '</a>';
    $rows .= fn_templateRender('company_role_row.html', [
        'role_name_value' => (string) $role['name'],
        'role_description_value' => (string) $role['description'],
        'users_count' => (string) $role['users_count'],
        'permission_list' => $labels ? implode(', ', $labels) : fn_t('base'),
        'role_level' => (string) $role['level'],
        '_role_edit_html' => $edit,
    ]);
}

page_start(fn_t('company_roles_heading'), $user);
echo fn_templateRender('company_roles.html', [
    '_message_html' => $messageKey === '' ? '' : '<div class="alert alert-info" role="status">' . e(fn_t($messageKey)) . '</div>',
    'form_title' => fn_t($editing ? 'company_roles_edit' : 'company_roles_new'),
    'company_name' => (string) $company['name'],
    'role_id' => (string) ($editing['id'] ?? ''),
    'role_value' => (string) ($editing['name'] ?? ''),
    'description_value' => (string) ($editing['description'] ?? ''),
    'level_value' => (string) ($editing['level'] ?? '120'),
    '_delete_role_html' => $deleteRoleHtml,
    '_permission_checks_html' => $permissionChecks,
    '_cancel_link_html' => $editing ? '<a class="ms-2" href="company_roles.php">' . e(fn_t('cancel')) . '</a>' : '',
    '_csrf_field_html' => csrf_field(),
    '_role_rows_html' => $rows,
]);
page_end();

