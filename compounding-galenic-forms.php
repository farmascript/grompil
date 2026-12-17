<?php
/**
 * @date_cre: Wed 2026-12-17
 * @date_mut: Wed 2026-12-17
 * @description: Manages shared galenic-form selection settings.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 28615
sequence_number: 15.2
public_visibility: false
group: platform
group_title: @nav_admin@
action: manage
title: @compounding_galenic_forms_admin_title@
description: @compounding_galenic_forms_admin_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/admin/compounding_galenic_forms.php';
