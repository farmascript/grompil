<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/qz_printing.php';
$user = require_login();
if (require_company_context($user) === null) {
    http_response_code(403);
    exit;
}
$certificatePath = grompil_qz_printing_settings()['certificate_path'];
if ($certificatePath === '' || !is_file($certificatePath) || !is_readable($certificatePath)) {
    http_response_code(503);
    header('Cache-Control: no-store');
    exit;
}
$certificate = file_get_contents($certificatePath);
if (!is_string($certificate) || !str_contains($certificate, 'BEGIN CERTIFICATE')) {
    http_response_code(503);
    header('Cache-Control: no-store');
    exit;
}
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, private');
echo $certificate;
