<?php
/**
 * @date_cre: Sun 2026-11-29
 * @date_mut: Sun 2026-11-29
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Loads the active company's administrative profile editor.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:company-profile
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 93812
sequence_number: 12
group: company
group_title: @workspace_label@
action: manage
title: @company_profile_title@
description: @company_profile_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/companies/company_profile.php';
