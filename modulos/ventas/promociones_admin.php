<?php
// Compatibilidad con enlaces anteriores.
// La administración de promociones está centralizada en gestion_promociones.php.
session_start();
if (!isset($_SESSION['user']['id_usuario']) ||
    ($_SESSION['user']['role'] ?? '') !== 'Administrador') {
    http_response_code(403);
    exit('Acceso exclusivo del administrador.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Esta dirección fue reemplazada. Abrí Gestión de promociones desde el menú.');
}
header('Location: gestion_promociones.php', true, 302);
exit;
