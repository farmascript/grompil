<?php
/**
 *
 * @date_cre: Sun 2026-11-29 19:55:03
 * @date_mut: Sun 2026-11-29 20:21:49
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Company administration page for diagnosing and clearing stale prescription correction locks.
 *
 */
declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

/*
@NAV
id: 58734
sequence_number: 22
public_visibility: false
group: company
group_title: @workspace_label@
action: manage
title: @dispensing_locks_title@
description: @dispensing_locks_intro@
@ENDNAV
*/

require GROMPIL_ROOT . '/src/pharmacy/dispensing_locks.php';