<?php
// Ajustes de cantidad del carrito. No permite modificar carritos ajenos.
declare(strict_types=1);
session_start();
require __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../config/csrf.php';

if (!isset($_SESSION['user']['id_usuario']) ||
    !in_array($_SESSION['user']['role'] ?? '', ['Administrador', 'Cliente'], true)) {
    http_response_code(403);
    exit('Acceso no autorizado.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$idUsuario = (int)$_SESSION['user']['id_usuario'];
$idDetalle = filter_var($_POST['id_detalle'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$accion = $_POST['accion'] ?? '';
if (!$idDetalle || !is_string($accion) ||
    !in_array($accion, ['sumar', 'restar', 'eliminar'], true)) {
    $_SESSION['carrito_aviso'] = ['tipo' => 'error', 'mensaje' => 'La operación del carrito no es válida.'];
    header('Location: carrito.php', true, 303);
    exit;
}

$transaccionActiva = false;
try {
    $conn->begin_transaction();
    $transaccionActiva = true;

    $stmt = $conn->prepare("
        SELECT cd.id_detalle, cd.cantidad, cd.id_carrito,
               p.stock_total, p.estado, p.fecha_caducidad,
               c.nombre AS categoria
        FROM carrito_detalle cd
        INNER JOIN carrito cr ON cr.id_carrito = cd.id_carrito
        INNER JOIN productos p ON p.id_producto = cd.id_producto
        INNER JOIN categoria_productos c ON c.id_categoria = p.id_categoria
        WHERE cd.id_detalle = ? AND cr.id_usuario = ?
        FOR UPDATE
    ");
    $stmt->bind_param('ii', $idDetalle, $idUsuario);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$item) {
        throw new DomainException('El artículo no pertenece a tu carrito.');
    }

    $cantidad = (int)$item['cantidad'];
    $esServicio = mb_strtolower((string)$item['categoria'], 'UTF-8') === 'servicios';
    $maximo = $esServicio ? 99 : (int)$item['stock_total'];
    $noDisponible = $item['estado'] !== 'activo' ||
        (!$esServicio && !empty($item['fecha_caducidad']) &&
         $item['fecha_caducidad'] < date('Y-m-d'));

    if ($accion === 'eliminar') {
        $stmt = $conn->prepare('DELETE FROM carrito_detalle WHERE id_detalle = ? AND id_carrito = ?');
        $stmt->bind_param('ii', $idDetalle, $item['id_carrito']);
        $stmt->execute();
        $stmt->close();
        $aviso = 'Artículo eliminado del carrito.';
    } else {
        if ($noDisponible) {
            throw new DomainException('El artículo no está disponible. Podés eliminarlo del carrito.');
        }
        if ($accion === 'sumar') {
            if ($cantidad >= $maximo) {
                throw new DomainException('No es posible aumentar la cantidad: se alcanzó el máximo disponible.');
            }
            $nuevaCantidad = $cantidad + 1;
        } else {
            if ($cantidad <= 1) {
                throw new DomainException('La cantidad mínima es 1. Para quitarlo utilizá «Eliminar».');
            }
            $nuevaCantidad = $cantidad - 1;
        }
        $stmt = $conn->prepare('UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ? AND id_carrito = ?');
        $stmt->bind_param('iii', $nuevaCantidad, $idDetalle, $item['id_carrito']);
        $stmt->execute();
        $stmt->close();
        $aviso = 'Cantidad actualizada correctamente.';
    }
    $conn->commit();
    $transaccionActiva = false;
    $_SESSION['carrito_aviso'] = ['tipo' => 'success', 'mensaje' => $aviso];
} catch (DomainException $e) {
    if ($transaccionActiva) $conn->rollback();
    $_SESSION['carrito_aviso'] = ['tipo' => 'warning', 'mensaje' => $e->getMessage()];
} catch (Throwable $e) {
    if ($transaccionActiva) $conn->rollback();
    error_log('Fallo al modificar cantidad del carrito: ' . $e->getMessage());
    $_SESSION['carrito_aviso'] = ['tipo' => 'error', 'mensaje' => 'No se pudo modificar la cantidad. Intentá nuevamente.'];
}
header('Location: carrito.php', true, 303);
exit;
