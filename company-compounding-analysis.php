<?php
/**
 * @date_cre: Fri 2026-12-11
 * @date_mut: Fri 2026-12-11
 * @description: Standalone company analysis-register screen for raw materials.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 98201
sequence_number: 17.3
group: company
group_title: @workspace_label@
action: manage
title: @compounding_analysis_register@
description: @compounding_register_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_compounding.php';
