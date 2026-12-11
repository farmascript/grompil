<?php
/**
 * @date_cre: Fri 2026-12-11
 * @date_mut: Fri 2026-12-11
 * @description: Company administrator settings hub.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 98202
sequence_number: 17.4
group: company
group_title: @workspace_label@
action: manage
title: @company_general_settings@
description: @company_general_settings_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_compounding.php';
