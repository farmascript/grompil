<?php
/**
 *
 * @date_cre: Sun 2026-11-29 19:55:03
 * @date_mut: Sun 2026-11-29 21:09:25
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Diagnoses open prescription correction locks and lets company administrators release stale sessions.
 *
 */
declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';

$actor = require_login();
$company = require_company_context($actor);
if (!grompil_can_access_module('dispensing-locks.php', $actor, $company)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
}

$companyId = (int) $company['id'];
$actorCode = (string) $actor['user_code'];
$staleAfterMinutes = 15;
$statusMessage = '';
$statusClass = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $sessionId = strtolower(trim((string) ($_POST['session_id'] ?? '')));

    if ($action === 'clear'
        && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $sessionId) === 1) {
        try {
            $cleared = db_query_params(
                'dispensing_locks.clear_stale_session',
                'UPDATE dt_dispensing_sessions
                 SET state = \'cancelled\',
                     lock_cleared_at = now(),
                     lock_cleared_by_user_code = $3,
                     updated_at = now()
                 WHERE company_id = $1
                   AND id = $2::UUID
                   AND state = \'open\'
                   AND source_history_id IS NOT NULL
                   AND updated_at <= now() - ($4::INTEGER * interval \'1 minute\')',
                [$companyId, $sessionId, $actorCode, $staleAfterMinutes]
            );
            if (pg_affected_rows($cleared) === 1) {
                $statusMessage = fn_t('dispensing_locks_cleared');
                $statusClass = 'success';
            } else {
                $statusMessage = fn_t('dispensing_locks_not_stale');
                $statusClass = 'warning';
            }
        } catch (GrompilDatabaseQueryException $error) {
            error_log('Dispensing lock clearance failed [' . get_class($error) . ']');
            $statusMessage = fn_t('dispensing_locks_failed');
            $statusClass = 'danger';
        }
    } else {
        $statusMessage = fn_t('dispensing_locks_failed');
        $statusClass = 'danger';
    }
}

$locks = [];
try {
    $result = db_query_params(
        'dispensing_locks.list_open_corrections',
        'SELECT session.id, session.created_by_user_code, session.created_at, session.updated_at,
                opened_by.display_name AS opened_by_name,
                history.prescription_number,
                GREATEST(0, floor(EXTRACT(EPOCH FROM (now() - session.updated_at))))::BIGINT AS inactive_seconds
         FROM dt_dispensing_sessions AS session
         JOIN st_dispensing_history AS history
           ON history.company_id = session.company_id
          AND history.id = session.source_history_id
         LEFT JOIN bt_users AS opened_by
           ON opened_by.company_id = session.company_id
          AND opened_by.user_code = session.created_by_user_code
         WHERE session.company_id = $1
           AND session.state = \'open\'
           AND session.source_history_id IS NOT NULL
         ORDER BY session.updated_at ASC',
        [$companyId]
    );
    while ($row = pg_fetch_assoc($result)) {
        $locks[] = $row;
    }
} catch (GrompilDatabaseQueryException $error) {
    error_log('Dispensing lock listing failed [' . get_class($error) . ']');
    grompil_show_error(503, 72805, fn_t('dispensing_locks_failed'), 'Prescription locks are unavailable');
}

$rowsHtml = '';
foreach ($locks as $lock) {
    $inactiveSeconds = (int) $lock['inactive_seconds'];
    $isStale = $inactiveSeconds >= ($staleAfterMinutes * 60);
    $inactiveMinutes = (int) floor($inactiveSeconds / 60);
    $lastActivity = (new DateTimeImmutable((string) $lock['updated_at']))
        ->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->format('d-m-Y H:i:s');
    $statusKey = $isStale ? 'dispensing_locks_stale' : 'dispensing_locks_active';
    $inactiveLabel = strtr(fn_t('dispensing_locks_inactive_minutes'), [
        '{minutes}' => (string) $inactiveMinutes,
    ]);
    $clearButton = '';
    if ($isStale) {
        $clearButton = '<form method="post" action="dispensing-locks.php" class="d-inline" data-lock-clear-form'
            . ' data-confirm-message="' . e(fn_t('dispensing_locks_confirm')) . '">'
            . '<input id=field-956826 type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
            . '<input id=field-291711 type="hidden" name="action" value="clear">'
            . '<input id=field-518785 type="hidden" name="session_id" value="' . e((string) $lock['id']) . '">'
            . '<button class="btn btn-sm btn-outline-danger" type="submit">'
            . e(fn_t('dispensing_locks_clear')) . '</button></form>';
    }

    $rowsHtml .= fn_templateRender('dispensing_lock_row.html', [
        'prescription_number' => (string) $lock['prescription_number'],
        'session_id' => (string) $lock['id'],
        'opened_by' => (string) $lock['created_by_user_code'],
        'opened_by_name' => (string) ($lock['opened_by_name'] ?? ''),
        'last_activity' => $lastActivity,
        'inactive_duration' => $inactiveLabel,
        'status_class' => $isStale ? 'text-bg-warning' : 'text-bg-success',
        'status_label' => fn_t($statusKey),
        '_clear_button_html' => $clearButton,
    ]);
}

$emptyHtml = $locks === []
    ? '<div class="alert alert-success mb-0" role="status">' . e(fn_t('dispensing_locks_empty')) . '</div>'
    : '';
page_start(fn_t('dispensing_locks_title'), $actor);
echo fn_templateRender('dispensing_locks.html', [
    'dispensing_locks_title' => fn_t('dispensing_locks_title'),
    'dispensing_locks_intro' => fn_t('dispensing_locks_intro'),
    'dispensing_locks_last_activity' => fn_t('dispensing_locks_last_activity'),
    'dispensing_locks_inactive_duration' => fn_t('dispensing_locks_inactive_duration'),
    'dispensing_locks_inactive_duration_unit' => fn_t('dispensing_locks_inactive_duration_unit'),
    'dispensing_locks_prescription' => fn_t('dispensing_locks_prescription'),
    'dispensing_locks_session' => fn_t('dispensing_locks_session'),
    'dispensing_locks_opened_by' => fn_t('dispensing_locks_opened_by'),
    'dispensing_locks_status' => fn_t('dispensing_locks_status'),
    'dispensing_locks_actions' => fn_t('dispensing_locks_actions'),
    'stale_after_minutes' => (string) $staleAfterMinutes,
    'status_class' => $statusClass,
    'status_message' => $statusMessage,
    '_status_alert_html' => $statusMessage === ''
        ? ''
        : '<div class="alert alert-' . e($statusClass) . '" role="status">' . e($statusMessage) . '</div>',
    '_empty_html' => $emptyHtml,
    '_lock_rows_html' => $rowsHtml,
    'lock_table_class' => $locks === [] ? 'd-none' : '',
    'lock_script_url' => e(fn_appBaseHref() . 'assets/dispensing-locks.js?v='
        . (string) @filemtime(GROMPIL_ROOT . '/assets/dispensing-locks.js')),
]);
page_end();