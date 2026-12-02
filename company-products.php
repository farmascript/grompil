<?php
/**
 * @date_cre: Wed 2026-12-02 18:32:15
 * @date_mut: Wed 2026-12-02 18:32:15
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Loads the active company's product, stock, location and price management module.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:company-products
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 71426
sequence_number: 16
group: company
group_title: @workspace_label@
action: manage
title: @company_products_title@
description: @company_products_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_products.php';
