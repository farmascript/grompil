<?php
/**
 * @description: Platform-only read-only test page for APB product lookups.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 74271
sequence_number: 18.2
public_visibility: false
group: platform
group_title: @nav_admin@
action: manage
title: @apb_products_test_title@
description: @apb_products_test_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/admin/apb_products_test.php';
