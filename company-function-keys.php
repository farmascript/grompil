<?php
/**
 * @date_cre: Wed 2026-12-02
 * @date_mut: Wed 2026-12-02
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Manages company-specific Shift function-key overrides.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:company-function-keys
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 98042
sequence_number: 36
public_visibility: false
group: company
group_title: @workspace_label@
action: manage
title: @company_function_keys_title@
description: @company_function_keys_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_function_keys.php';
