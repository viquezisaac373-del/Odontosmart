<?php
session_start();
require '../../config/conexion.php';
require_once __DIR__ . '/../../config/alerts.php';
if (!isset($_SESSION['user']['id_usuario'])) {
    header('Location: ../../auth/iniciar_sesion.php');
    exit;
}
$rolFactura = $_SESSION['user']['role'] ?? '';
if (!in_array($rolFactura, ['Administrador', 'Cliente'], true)) {
    http_response_code(403);
    exit('Acceso no autorizado.');
}
function facturaEsc($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}


// Inicializar variables
$venta = null;
$productos = [];
$promociones = [];
$descuento_total = 0;

try {
    // Verificar que se recibió un id_venta por URL
    if (!isset($_GET['id_venta'])) {
        stopWithAlert('No se indicó la venta.', 'Venta no indicada', 'error');
    }

    $id_venta = (int)$_GET['id_venta'];

    // Obtener datos generales de la venta junto con los datos del cliente
    // AHORA: los datos del cliente vienen de usuarios (uc), no de clientes (c)
    $sql_venta = "
        SELECT 
            v.id_venta,
            v.fecha_venta,
            v.subtotal,
            v.impuestos,
            v.total,
            v.metodo_pago,

            CONCAT(uc.nombre, ' ', uc.apellido1, ' ', IFNULL(uc.apellido2, '')) AS cliente_nombre,
            uc.telefono   AS cliente_telefono,
            uc.email      AS cliente_correo

        FROM ventas v
        INNER JOIN clientes c ON v.id_cliente = c.id_cliente
        INNER JOIN usuarios uc ON c.id_usuario = uc.id_usuario
        WHERE v.id_venta = ? AND (v.id_usuario = ? OR ? = 1)
    ";

    $stmt = $conn->prepare($sql_venta);
    $idSesionFactura = (int)$_SESSION['user']['id_usuario'];
    $esAdminFactura = $rolFactura === 'Administrador' ? 1 : 0;
    $stmt->bind_param("iii", $id_venta, $idSesionFactura, $esAdminFactura);
    $stmt->execute();
    $venta = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Verificar si la venta existe
    if (!$venta) {
        stopWithAlert('Venta no encontrada.', 'Venta no encontrada', 'error');
    }

    // Consultar detalle de productos comprados
    $sql_detalle = "SELECT dv.id_producto, p.nombre, dv.cantidad, dv.precio_unitario, dv.total, dv.descuento
                    FROM detalle_venta dv
                    JOIN productos p ON dv.id_producto = p.id_producto
                    WHERE dv.id_venta = ?";

    $stmt2 = $conn->prepare($sql_detalle);
    $stmt2->bind_param("i", $id_venta);
    $stmt2->execute();
    $result_detalle = $stmt2->get_result();

    // Arreglo para almacenar los productos de la factura
    $productos = [];
    while ($row = $result_detalle->fetch_assoc()) {
        $productos[] = $row;
    }
    $stmt2->close();

    // Consultar promociones aplicadas a esta venta
    $sql_promociones = "SELECT vp.descuento_aplicado, p.nombre as nombre_promocion, p.tipo_descuento, p.valor_descuento
                        FROM ventas_promociones vp
                        JOIN promociones p ON vp.id_promocion = p.id_promocion
                        WHERE vp.id_venta = ?";

    $stmt3 = $conn->prepare($sql_promociones);
    $stmt3->bind_param("i", $id_venta);
    $stmt3->execute();
    $result_promociones = $stmt3->get_result();

    $promociones = [];
    $descuento_total = 0;
    while ($row = $result_promociones->fetch_assoc()) {
        $promociones[] = $row;
        $descuento_total += $row['descuento_aplicado'];
    }
    $stmt3->close();

} catch (Throwable $e) {
    // Intentar rollback
    try {
        if (isset($conn) && $conn instanceof mysqli) {
            if (isset($conn) && $conn instanceof mysqli && method_exists($conn, 'in_transaction') && $conn->in_transaction()) {
                try { $conn->rollback(); } catch (Throwable $__ignore) {}
            }
        }
    } catch (Throwable $__ignored) {}

    // Registrar en bitácora
    try {
        if (isset($conn)) { @$conn->close(); }
        include_once '../../config/conexion.php';

        $id_usuario_log = $_SESSION['user']['id_usuario'] ?? null;
        $accion = 'FACTURA_ERROR';
        $modulo = 'ventas/factura';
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
        error_log("Fallo al escribir en bitácora (factura): " . $logError->getMessage());
    }

    stopWithAlert('Ocurrió un error al cargar la factura.', 'Error', 'error');
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Factura #<?php echo $venta['id_venta']; ?></title>
    <!-- FAVICON -->
    <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">

    <style>
        body { font-family: Arial, sans-serif; margin: 40px; }
        h1 { text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #69B7BF; padding: 10px; text-align: left; }
        th { background: #152fbf; color: white; }
        tfoot td { font-weight: bold; }

        .boton-carrito {
            display: inline-block;
            background: #28a745;
            color: #fff;
            padding: 12px 28px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 16px;
            font-weight: bold;
            margin-top: 20px;
        }
    </style>
</head>
<body>

    <h1>Factura #<?php echo $venta['id_venta']; ?></h1>
    <p><strong>Fecha:</strong> <?php echo $venta['fecha_venta']; ?></p>
    <p><strong>Cliente:</strong> <?php echo facturaEsc($venta['cliente_nombre']); ?></p>
    <p><strong>Teléfono:</strong> <?php echo facturaEsc($venta['cliente_telefono']); ?> |
       <strong>Correo:</strong> <?php echo facturaEsc($venta['cliente_correo']); ?></p>
    <p><strong>Método de pago:</strong> <?php echo facturaEsc($venta['metodo_pago']); ?></p>

    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th>Cantidad</th>
                <th>Precio unitario</th>
                <th>Total</th>
            </tr>
        </thead>

        <tbody>
        <?php foreach ($productos as $p): ?>
            <tr>
                <td><?php echo facturaEsc($p['nombre']); ?></td>
                <td><?php echo $p['cantidad']; ?></td>
                <td>₡<?php echo number_format($p['precio_unitario'], 2); ?></td>
                <td>
                    ₡<?php echo number_format($p['total'], 2); ?>
                    <?php if ($p['descuento'] > 0) {
                        echo " (descuento: ₡" . number_format($p['descuento'], 2) . ")";
                    } ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>

        <tfoot>
            <?php if ($descuento_total > 0): ?>
                <tr>
                    <td colspan="3" style="text-align:right;">Subtotal antes de descuentos:</td>
                    <td>₡<?php echo number_format((float)$venta['subtotal'] + (float)$descuento_total, 2); ?></td>
                </tr>
                <tr>
                    <td colspan="3" style="text-align:right; color:#226e4d;">
                        <strong>Descuentos promocionales:</strong>
                        <?php foreach ($promociones as $promo): ?>
                            <small style="display:block;"><?php echo facturaEsc($promo['nombre_promocion']); ?></small>
                        <?php endforeach; ?>
                    </td>
                    <td style="color:#226e4d;">-₡<?php echo number_format($descuento_total, 2); ?></td>
                </tr>
                <tr>
                    <td colspan="3" style="text-align:right;">Subtotal con descuentos:</td>
                    <td>₡<?php echo number_format($venta['subtotal'], 2); ?></td>
                </tr>
            <?php else: ?>
                <tr>
                    <td colspan="3" style="text-align:right;">Subtotal:</td>
                    <td>₡<?php echo number_format($venta['subtotal'], 2); ?></td>
                </tr>
            <?php endif; ?>
            <tr>
                <td colspan="3" style="text-align:right;">Impuestos:</td>
                <td>₡<?php echo number_format($venta['impuestos'], 2); ?></td>
            </tr>
            <tr style="background:#eef4ff;">
                <td colspan="3" style="text-align:right; font-size:18px;">TOTAL A PAGAR:</td>
                <td style="font-size:18px;">₡<?php echo number_format($venta['total'], 2); ?></td>
            </tr>
        </tfoot>
    </table>

    <div style="text-align: center;">
        <?php if ($rolFactura === 'Cliente'): ?>
            <a href="mis_compras.php" class="boton-carrito">Volver a mis compras</a>
        <?php else: ?>
            <a href="carrito.php" class="boton-carrito">Volver al carrito</a>
        <?php endif; ?>
    </div>

</body>
</html>
