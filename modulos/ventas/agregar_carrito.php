<?php
// Agregar artículos al carrito con bloqueo por usuario y validación de stock.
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
$idProducto = filter_var($_POST['id_producto'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$cantidad = filter_var($_POST['cantidad'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 99],
]);
$origen = ($_POST['origen'] ?? '') === 'servicios' ? 'servicios.php' : 'productos.php';
$transaccion = false;
try {
    if (!$idProducto || !$cantidad) {
        throw new DomainException('Elegí un artículo y una cantidad válida (de 1 a 99).');
    }
    $conn->begin_transaction();
    $transaccion = true;

    // Bloquea la creación de carritos duplicados del mismo usuario
    // aunque se envíen dos solicitudes desde sesiones diferentes.
    $userLock = $conn->prepare('SELECT id_usuario FROM usuarios WHERE id_usuario = ? FOR UPDATE');
    $userLock->bind_param('i', $idUsuario);
    $userLock->execute();
    $usuario = $userLock->get_result()->fetch_assoc();
    $userLock->close();
    if (!$usuario) throw new DomainException('La sesión ya no corresponde a un usuario válido.');

    $stmt = $conn->prepare("
        SELECT p.id_producto, p.stock_total, p.estado, p.fecha_caducidad,
               c.nombre AS categoria
        FROM productos p
        INNER JOIN categoria_productos c ON c.id_categoria = p.id_categoria
        WHERE p.id_producto = ?
        LIMIT 1 FOR UPDATE
    ");
    $stmt->bind_param('i', $idProducto);
    $stmt->execute();
    $producto = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$producto || $producto['estado'] !== 'activo') {
        throw new DomainException('Ese artículo no se encuentra disponible.');
    }

    $esServicio = mb_strtolower((string)$producto['categoria'], 'UTF-8') === 'servicios';
    if (!$esServicio && !empty($producto['fecha_caducidad']) &&
        $producto['fecha_caducidad'] < date('Y-m-d')) {
        throw new DomainException('El producto está vencido y no puede comprarse.');
    }
    $maximo = $esServicio ? 99 : (int)$producto['stock_total'];
    if ($maximo < $cantidad) {
        throw new DomainException('La cantidad solicitada supera el stock disponible.');
    }

    $stmt = $conn->prepare('SELECT id_carrito FROM carrito WHERE id_usuario = ? ORDER BY id_carrito LIMIT 1 FOR UPDATE');
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $carrito = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($carrito) {
        $idCarrito = (int)$carrito['id_carrito'];
    } else {
        $stmt = $conn->prepare('INSERT INTO carrito (id_usuario, fecha_creacion) VALUES (?, NOW())');
        $stmt->bind_param('i', $idUsuario);
        $stmt->execute();
        $idCarrito = (int)$conn->insert_id;
        $stmt->close();
    }

    $stmt = $conn->prepare("
        SELECT id_detalle, cantidad FROM carrito_detalle
        WHERE id_carrito = ? AND id_producto = ? FOR UPDATE
    ");
    $stmt->bind_param('ii', $idCarrito, $idProducto);
    $stmt->execute();
    $linea = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $nuevaCantidad = (int)$cantidad + ($linea ? (int)$linea['cantidad'] : 0);
    if ($nuevaCantidad > $maximo) {
        throw new DomainException('La cantidad acumulada supera el máximo disponible.');
    }
    if ($linea) {
        $stmt = $conn->prepare('UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ? AND id_carrito = ?');
        $stmt->bind_param('iii', $nuevaCantidad, $linea['id_detalle'], $idCarrito);
    } else {
        $stmt = $conn->prepare('INSERT INTO carrito_detalle (id_carrito, id_producto, cantidad) VALUES (?, ?, ?)');
        $stmt->bind_param('iii', $idCarrito, $idProducto, $nuevaCantidad);
    }
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    $transaccion = false;
    $_SESSION['odonto_flash'] = [
        'titulo' => 'Artículo agregado',
        'mensaje' => 'El artículo ya está en tu carrito. Podés aumentar, reducir o eliminar su cantidad desde «Ver carrito».',
        'tipo' => 'success',
    ];
} catch (DomainException $e) {
    if ($transaccion) $conn->rollback();
    $_SESSION['odonto_flash'] = ['titulo' => 'No se pudo agregar', 'mensaje' => $e->getMessage(), 'tipo' => 'warning'];
} catch (Throwable $e) {
    if ($transaccion) $conn->rollback();
    error_log('Error en agregar_carrito: ' . $e->getMessage());
    $_SESSION['odonto_flash'] = ['titulo' => 'Carrito', 'mensaje' => 'No se pudo agregar el artículo. Intentá nuevamente.', 'tipo' => 'error'];
}
header('Location: ' . $origen, true, 303);
exit;
