<?php
session_start();
require '../../config/conexion.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/alerts.php';

if (!isset($_SESSION['user']['id_usuario']) ||
    !in_array($_SESSION['user']['role'] ?? '', ['Cliente', 'Administrador'], true)) {
    http_response_code(403);
    exit('Acceso no autorizado.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$idUsuario = (int) $_SESSION['user']['id_usuario'];
$idDetalle = filter_var($_POST['id_detalle'] ?? null, FILTER_VALIDATE_INT);
$idCarrito = filter_var($_POST['id_carrito'] ?? null, FILTER_VALIDATE_INT);
if (!$idDetalle || !$idCarrito || $idDetalle < 1 || $idCarrito < 1) {
    stopWithAlert('Producto inválido.', 'Carrito', 'error');
}

try {
    $conn->begin_transaction();

    // El artículo debe pertenecer al carrito del usuario autenticado.
    $consulta = $conn->prepare('
        SELECT cd.cantidad
        FROM carrito_detalle cd
        INNER JOIN carrito c ON c.id_carrito = cd.id_carrito
        WHERE cd.id_detalle = ? AND cd.id_carrito = ? AND c.id_usuario = ?
        FOR UPDATE
    ');
    $consulta->bind_param('iii', $idDetalle, $idCarrito, $idUsuario);
    $consulta->execute();
    $registro = $consulta->get_result()->fetch_assoc();
    $consulta->close();
    if (!$registro) {
        $conn->rollback();
        http_response_code(403);
        exit('No tiene autorización para modificar este carrito.');
    }

    if ((int) $registro['cantidad'] > 1) {
        $stmt = $conn->prepare('UPDATE carrito_detalle SET cantidad = cantidad - 1 WHERE id_detalle = ? AND id_carrito = ?');
    } else {
        $stmt = $conn->prepare('DELETE FROM carrito_detalle WHERE id_detalle = ? AND id_carrito = ?');
    }
    $stmt->bind_param('ii', $idDetalle, $idCarrito);
    $stmt->execute();
    $stmt->close();
    $conn->commit();

    header('Location: carrito.php');
    exit;
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log('Error al actualizar carrito: ' . $e->getMessage());
    stopWithAlert('No se pudo actualizar el carrito.', 'Error', 'error');
}
