<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$raw = file_get_contents('php://input');
$update = json_decode((string)$raw, true);
if (is_array($update)) {
    \App\Router::handle($update);
}

http_response_code(200);
echo 'OK';
