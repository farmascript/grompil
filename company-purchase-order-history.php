<?php
/**
 * @date_cre: Sun 2026-12-06
 * @date_mut: Sun 2026-12-06
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Lists fully received company orders and receipt financial history.
 */

declare(strict_types=1);

if (!defined('GROMPIL_ROOT')) {
    define('GROMPIL_ROOT', __DIR__);
}
define('GROMPIL_PURCHASE_ORDER_HISTORY', true);

require GROMPIL_ROOT . '/src/companies/company_purchase_orders.php';
