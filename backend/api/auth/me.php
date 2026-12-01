<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require __DIR__ . '/../../lib/serializers.php';
allow(['GET']);

// Called on every page load: tells the browser who is logged in and gives it the CSRF token.
$u = current_user();
json_out(['ok' => true, 'user' => $u ? public_user($u) : null, 'csrf' => csrf_token()]);
