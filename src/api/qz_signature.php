<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/qz_printing.php';
$user = require_login();
if (require_company_context($user) === null) {
    http_response_code(403);
    exit;
}
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, private');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
verify_csrf('qz_signature');
$request = (string) ($_POST['request'] ?? '');
if ($request === '' || strlen($request) > 500000) {
    http_response_code(400);
    exit;
}
$requestData = json_decode($request, true);
if (!is_array($requestData) || !in_array($requestData['call'] ?? '', ['qz.print', 'qz.printers.find'], true)) {
    http_response_code(400);
    exit;
}
$qzSettings = grompil_qz_printing_settings();
$privateKeyPath = $qzSettings['private_key_path'];
if ($privateKeyPath === '' || !is_file($privateKeyPath) || !is_readable($privateKeyPath)) {
    http_response_code(503);
    exit;
}
$privateKeyContents = file_get_contents($privateKeyPath);
$privateKeyPassphrase = $qzSettings['private_key_passphrase'];
$privateKey = is_string($privateKeyContents) ? openssl_pkey_get_private($privateKeyContents, $privateKeyPassphrase) : false;
if ($privateKey === false) {
    http_response_code(503);
    exit;
}
$signature = '';
if (!openssl_sign($request, $signature, $privateKey, OPENSSL_ALGO_SHA512)) {
    http_response_code(503);
    exit;
}
echo base64_encode($signature);
