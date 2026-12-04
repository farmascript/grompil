<?php
/**
 * @date_cre: Fri 2026-12-04 11:00:33
 * @date_mut: Fri 2026-12-04 11:00:33
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Lists company purchase orders and their saved line snapshots.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

require GROMPIL_ROOT . '/src/companies/company_purchase_orders.php';
