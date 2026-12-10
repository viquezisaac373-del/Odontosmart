<?php 
session_start();



/*Validar rol permitido */
$rol = $_SESSION['user']['role'] ?? null;
$rolesPermitidos = ['Administrador','Cliente']; // ej.

if (!in_array($rol, $rolesPermitidos)) {
    // Aquí decides a dónde mandarlo: login, home o protegido.
    // Si quieres mandarlo al login:
    header('Location: ../../auth/iniciar_sesion.php?error=' . urlencode('Debes iniciar sesión o registrarte.'));
    exit;
}

include('../../config/conexion.php');
require_once __DIR__ . '/../../config/alerts.php';
require_once __DIR__ . '/../../config/csrf.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Solicitud inválida.');
}

try {
    // obtener id_usuario
    $id_usuario = $_SESSION['user']['id_usuario'];

// obtener id_producto desde POST
$id_producto = $_POST['id_producto'] ?? null;

$id_producto = filter_var($id_producto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$cantidad_agregada = filter_var($_POST['cantidad'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id_producto || !$cantidad_agregada) {
    stopWithAlert('Producto o cantidad inválidos.', 'Carrito', 'error');
}

// Los productos caducados, inactivos o sin existencias no pueden comprarse.
$stmtStock = $conn->prepare("
    SELECT id_producto, stock_total, estado, fecha_caducidad
    FROM productos WHERE id_producto = ? LIMIT 1
");
$stmtStock->bind_param("i", $id_producto);
$stmtStock->execute();
$productoStock = $stmtStock->get_result()->fetch_assoc();
$stmtStock->close();
if (!$productoStock || $productoStock['estado'] !== 'activo' ||
    (int)$productoStock['stock_total'] < $cantidad_agregada ||
    (!empty($productoStock['fecha_caducidad']) &&
     $productoStock['fecha_caducidad'] < date('Y-m-d'))) {
    stopWithAlert('Producto no disponible o cantidad superior a las existencias.', 'Carrito', 'error');
}

// verificar si el usuario ya tiene un carrito
$sql_carrito = "SELECT id_carrito FROM carrito WHERE id_usuario = ? LIMIT 1";
$stmt = $conn->prepare($sql_carrito);
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $id_carrito = $result->fetch_assoc()['id_carrito'];
} else {
    // crear carrito
    $fecha_creacion = date("Y-m-d H:i:s");
    $sql_insert_carrito = "INSERT INTO carrito (id_usuario, fecha_creacion) VALUES (?, ?)";
    $stmt = $conn->prepare($sql_insert_carrito);
    $stmt->bind_param("is", $id_usuario, $fecha_creacion);
    $stmt->execute();
    $id_carrito = $conn->insert_id;
}

// verificar si el producto ya está en el carrito
$sql_check_detalle = "SELECT id_detalle, cantidad FROM carrito_detalle WHERE id_carrito = ? AND id_producto = ?";
$stmt = $conn->prepare($sql_check_detalle);
$stmt->bind_param("ii", $id_carrito, $id_producto);
$stmt->execute();
$result_detalle = $stmt->get_result();



// Cantidad enviada desde el input
// La cantidad ya fue validada contra las existencias antes de crear el carrito.

if ($result_detalle->num_rows > 0) {
    // Si ya existe, sumar la cantidad agregada
    $row_detalle = $result_detalle->fetch_assoc();
    $cantidad_nueva = (int)$row_detalle['cantidad'] + $cantidad_agregada;
    if ($cantidad_nueva > (int)$productoStock['stock_total']) {
        stopWithAlert('La cantidad total supera el stock disponible.', 'Carrito', 'error');
    }

    $sql_update = "UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ?";
    $stmt = $conn->prepare($sql_update);
    $stmt->bind_param("ii", $cantidad_nueva, $row_detalle['id_detalle']);
    $stmt->execute();
} else {
    // Si no existe, insertar el producto con la cantidad enviada
    $sql_insert = "INSERT INTO carrito_detalle (id_carrito, id_producto, cantidad) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($sql_insert);
    $stmt->bind_param("iii", $id_carrito, $id_producto, $cantidad_agregada);
    $stmt->execute();
}

    $origen = ($_POST['origen'] ?? '') === 'servicios' ? 'servicios' : 'productos';
    header("Location: {$origen}.php?agregado=1");
    exit;
} catch (Throwable $e) {
    try {
        if (isset($conn) && $conn instanceof mysqli) {
            if (isset($conn) && $conn instanceof mysqli && method_exists($conn, 'in_transaction') && $conn->in_transaction()) {
                try { $conn->rollback(); } catch (Throwable $__ignore) {}
            }
        }
    } catch (Throwable $__ignored) {}

    try {
        if (isset($conn)) { @$conn->close(); }
        include_once ('../../config/conexion.php');

        $id_usuario_log = $_SESSION['user']['id_usuario'] ?? null;
        $accion = 'CART_ADD_ERROR';
        $modulo = 'modulos/ventas/agregar_carrito';
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';
        $detalles = 'Error técnico: ' . $e->getMessage();

        $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
        if ($stmtLog) {
            $stmtLog->bind_param("isssss", $id_usuario_log, $accion, $modulo, $ip, $user_agent, $detalles);
            $stmtLog->execute();
            $stmtLog->close();
        }
        if (isset($conn)) { @$conn->close(); }
    } catch (Throwable $logError) {
        error_log("Fallo al escribir en bitácora (agregar_carrito.php): " . $logError->getMessage());
    }

    stopWithAlert('Error al agregar producto al carrito.', 'Error', 'error');
}
