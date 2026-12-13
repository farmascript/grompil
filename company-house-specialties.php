<?php
/**
 * Company house-specialty product and stock management screen.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 71427
sequence_number: 16.1
group: company
group_title: @workspace_label@
action: manage
title: @company_house_specialties_title@
description: @company_house_specialties_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_products.php';
