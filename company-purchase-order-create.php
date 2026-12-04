<?php
/**
 * @date_cre: Fri 2026-12-04 11:15:12
 * @date_mut: Fri 2026-12-04 11:15:12
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Creates a company purchase order from the current reorder list.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}

require GROMPIL_ROOT . '/src/companies/company_purchase_order_create.php';
