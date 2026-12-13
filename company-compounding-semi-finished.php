<?php
/**
 * Company semi-finished protocol-component entry and history screen.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 79418
sequence_number: 17.5
group: company
group_title: @workspace_label@
action: manage
title: @compounding_semi_title@
description: @compounding_semi_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_compounding.php';
