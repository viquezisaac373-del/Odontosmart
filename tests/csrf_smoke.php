<?php
// Protección: estas pruebas no deben poder ejecutarse desde Apache.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado.');
}
declare(strict_types=1);
session_start();
require __DIR__ . '/../config/csrf.php';
$token = generate_csrf_token();
$cases = [
    ['token' => $token, 'expected' => true],
    ['token' => ['array'], 'expected' => false],
    ['token' => null, 'expected' => false],
    ['token' => '', 'expected' => false],
    ['token' => str_repeat('f', 64), 'expected' => false],
];
foreach ($cases as $case) {
    $actual = validate_csrf_token($case['token']);
    if ($actual !== $case['expected']) {
        fwrite(STDERR, "FAIL: error en validación CSRF.\n");
        exit(1);
    }
}
echo "PASS: tokens CSRF válidos, inválidos y de tipo arreglo.\n";
