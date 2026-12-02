<?php
/**
 * @date_cre: Sun 2026-10-18 20:35:46
 * @date_mut: Wed 2026-12-02 20:06:15
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Loads the company selection module.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:select-company
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 34470
sequence_number: 12.1
group: company
group_title: @workspace_label@
action: manage
title: @company_select@
description: @company_select_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/account/select_company.php';

