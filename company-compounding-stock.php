<?php
/**
 * Company stock-preparation entry and history screen.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 79417
sequence_number: 17.4
group: company
group_title: @workspace_label@
action: manage
title: @compounding_stock_title@
description: @compounding_stock_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_compounding.php';
