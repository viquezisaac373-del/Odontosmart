<?php
// Configuración local compatible con Laragon y variables de entorno en despliegue.
$host = getenv('ODONTOSMART_DB_HOST') ?: 'localhost';
$user = getenv('ODONTOSMART_DB_USER') ?: 'root';
$passwordEnv = getenv('ODONTOSMART_DB_PASSWORD');
$password = $passwordEnv === false ? '' : $passwordEnv;
$dbname = getenv('ODONTOSMART_DB_NAME') ?: 'odontosmart_db';

try {
    $conn = new mysqli($host, $user, $password, $dbname);
    $conn->set_charset('utf8mb4');
} catch (Throwable $e) {
    error_log('OdontoSmart: error de conexión MySQL: ' . $e->getMessage());
    http_response_code(503);
    exit('No se pudo conectar con la base de datos. Verifique la configuración.');
}
