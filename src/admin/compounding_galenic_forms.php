<?php
/**
 * @date_cre: Wed 2026-12-17
 * @date_mut: Wed 2026-12-17
 * @description: Lets platform operators manage galenic-form ordering, visibility, and validity.
 */

declare(strict_types=1);

require GROMPIL_ROOT . '/includes/bootstrap.php';
$currentUser = grompil_require_module_access('compounding-galenic-forms.php');
if (($currentUser['company_id'] ?? null) !== null || !is_platform_operator($currentUser)) {
    grompil_show_error(403, 40152, fn_t('access_denied'), 'Access denied');
}

$messageKey = '';
$messageType = 'info';
$forms = [];
$result = db_query_params(
    'compounding_galenic_forms_admin.list',
    'SELECT form_code, description_nl, description_fr, is_active,
            sort_order, show_in_galenic_forms, date_peremption
     FROM public.xt_compounding_galenic_forms
     ORDER BY sort_order COLLATE "C", form_code COLLATE "C"'
);
while ($row = pg_fetch_assoc($result)) {
    $forms[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $submittedRows = $_POST['rows'] ?? null;
    $currentCodes = array_column($forms, 'form_code');
    $isValid = is_array($submittedRows) && count($submittedRows) === count($currentCodes);
    $normalizedRows = [];
    $sortKeys = [];

    if ($isValid) {
        foreach ($forms as $form) {
            $code = (string) $form['form_code'];
            $row = $submittedRows[$code] ?? null;
            if (!is_array($row)) {
                $isValid = false;
                break;
            }
            $sortOrderInput = $row['sort_order'] ?? null;
            $showInput = $row['show_in_galenic_forms'] ?? '0';
            $monthsValue = $row['date_peremption'] ?? '';
            if (!is_scalar($sortOrderInput) || !is_scalar($showInput) || !is_scalar($monthsValue)) {
                $isValid = false;
                break;
            }
            $sortOrder = trim((string) $sortOrderInput);
            $showValue = (string) $showInput;
            $monthsInput = trim((string) $monthsValue);
            $months = null;

            if (preg_match('/^[A-Za-z0-9._-]{1,32}$/D', $sortOrder) !== 1
                || !in_array($showValue, ['0', '1'], true)
                || ($monthsInput !== '' && (preg_match('/^[0-9]{1,2}$/D', $monthsInput) !== 1
                    || (int) $monthsInput < 1 || (int) $monthsInput > 99))) {
                $isValid = false;
                break;
            }
            if (isset($sortKeys[$sortOrder])) {
                $isValid = false;
                break;
            }
            $sortKeys[$sortOrder] = true;
            if ($monthsInput !== '') {
                $months = (int) $monthsInput;
            }
            $normalizedRows[$code] = [$sortOrder, $showValue === '1', $months];
        }
    }

    if ($isValid && array_diff(array_keys($submittedRows), $currentCodes) === []) {
        db_query_raw('compounding_galenic_forms_admin.transaction', 'BEGIN');
        try {
            foreach ($normalizedRows as $code => [$sortOrder, $show, $months]) {
                db_query_params(
                    'compounding_galenic_forms_admin.update',
                    'UPDATE public.xt_compounding_galenic_forms
                     SET sort_order = $2, show_in_galenic_forms = $3::BOOLEAN,
                         date_peremption = $4::SMALLINT
                     WHERE form_code = $1',
                    [$code, $sortOrder, $show ? 'true' : 'false', $months === null ? null : (string) $months]
                );
            }
            db_query_raw('compounding_galenic_forms_admin.transaction', 'COMMIT');
            redirect('compounding-galenic-forms.php?saved=1');
        } catch (Throwable $exception) {
            try {
                db_query_raw('compounding_galenic_forms_admin.transaction', 'ROLLBACK');
            } catch (Throwable) {
            }
            error_log('Galenic-form settings save failed: ' . $exception->getMessage());
            $messageKey = 'compounding_galenic_forms_admin_save_error';
            $messageType = 'danger';
        }
    } else {
        $messageKey = 'compounding_galenic_forms_admin_invalid';
        $messageType = 'danger';
    }
}

if (isset($_GET['saved'])) {
    $messageKey = 'compounding_galenic_forms_admin_saved';
    $messageType = 'success';
}

// Re-read values after a validation error so the administrator can correct them.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $messageKey !== '') {
    $forms = [];
    $result = db_query_params(
        'compounding_galenic_forms_admin.list',
        'SELECT form_code, description_nl, description_fr, is_active,
                sort_order, show_in_galenic_forms, date_peremption
         FROM public.xt_compounding_galenic_forms
         ORDER BY sort_order COLLATE "C", form_code COLLATE "C"'
    );
    while ($row = pg_fetch_assoc($result)) {
        $forms[] = $row;
    }
    foreach ($forms as &$form) {
        $posted = $_POST['rows'][$form['form_code']] ?? null;
        if (!is_array($posted)) continue;
        $form['sort_order'] = is_scalar($posted['sort_order'] ?? null) ? (string) $posted['sort_order'] : $form['sort_order'];
        $form['show_in_galenic_forms'] = (string) ($posted['show_in_galenic_forms'] ?? '0') === '1' ? 't' : 'f';
        $form['date_peremption'] = is_scalar($posted['date_peremption'] ?? null) ? (string) $posted['date_peremption'] : '';
    }
    unset($form);
}

page_start(fn_t('compounding_galenic_forms_admin_title'), $currentUser);
echo '<div class="container-fluid py-3"><div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">'
    . '<div><h1 class="h3">' . e(fn_t('compounding_galenic_forms_admin_title')) . '</h1><p class="text-secondary mb-0">'
    . e(fn_t('compounding_galenic_forms_admin_intro')) . '</p></div><div class="d-flex gap-2"><button class="btn btn-primary" type="submit" form="galenic-forms-form">'
    . e(fn_t('save')) . '</button><a class="btn btn-outline-secondary" href="admin.php">'
    . e(fn_t('back')) . '</a></div></div>';
if ($messageKey !== '') {
    echo '<div class="alert alert-' . e($messageType) . '">' . e(fn_t($messageKey)) . '</div>';
}
echo '<form id="galenic-forms-form" method="post">' . csrf_field() . '<div class="table-responsive"><table class="table table-sm align-middle mb-0">'
    . '<thead><tr><th>' . e(fn_t('compounding_galenic_forms_admin_code')) . '</th><th>'
    . e(fn_t('compounding_galenic_forms_admin_form')) . '</th><th>' . e(fn_t('compounding_galenic_forms_admin_sort'))
    . '</th><th>' . e(fn_t('compounding_galenic_forms_admin_visible')) . '</th><th>'
    . e(fn_t('compounding_galenic_forms_admin_peremption')) . '</th></tr></thead><tbody>';
foreach ($forms as $form) {
    $code = (string) $form['form_code'];
    $label = trim((string) $form['description_nl']);
    $frLabel = trim((string) $form['description_fr']);
    if ($frLabel !== '') $label .= ' / ' . $frLabel;
    $active = (string) $form['is_active'] === 't';
    echo '<tr' . (!$active ? ' class="text-secondary"' : '') . '><td class="text-nowrap">' . e($code)
        . ($active ? '' : ' · ' . e(fn_t('inactive'))) . '</td><td>'
        . e($label) . '</td><td><input class="form-control form-control-sm" name="rows[' . e($code) . '][sort_order]" value="'
        . e((string) $form['sort_order']) . '" maxlength="32" pattern="[A-Za-z0-9._-]{1,32}" required></td><td>'
        . '<input type="hidden" name="rows[' . e($code) . '][show_in_galenic_forms]" value="0">'
        . '<input class="form-check-input m-0" type="checkbox" value="1" aria-label="' . e(fn_t('compounding_galenic_forms_admin_visible'))
        . '" name="rows[' . e($code) . '][show_in_galenic_forms]"' . ($active ? '' : ' disabled')
        . ((string) $form['show_in_galenic_forms'] === 't' ? ' checked' : '') . '></td><td>'
        . '<div class="d-flex align-items-center gap-1"><input class="form-control form-control-sm text-center" type="text" inputmode="numeric"'
        . ' pattern="[0-9]{1,2}" maxlength="2" size="2" style="width:3.5rem" aria-label="' . e(fn_t('compounding_galenic_forms_admin_peremption'))
        . '" name="rows[' . e($code) . '][date_peremption]" value="' . e((string) ($form['date_peremption'] ?? ''))
        . '"><span class="small text-secondary">' . e(fn_t('compounding_galenic_forms_admin_months')) . '</span></div></td></tr>';
}
echo '</tbody></table></div><div class="d-flex flex-wrap justify-content-between align-items-center gap-2">'
    . '<p class="small text-secondary mb-0">' . e(fn_t('compounding_galenic_forms_admin_sort_help')) . '</p><button class="btn btn-primary" type="submit">'
    . e(fn_t('save')) . '</button></div></form></div>';
page_end();
