<?php
/**
 * @date_cre: Fri 2026-12-11
 * @date_mut: Fri 2026-12-11
 * @description: Company-scoped magistral preparation workbench entry point.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 79416
sequence_number: 17.2
group: company
group_title: @workspace_label@
action: manage
title: @compounding_title@
description: @compounding_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_compounding.php';
