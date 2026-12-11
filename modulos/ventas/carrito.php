<?php
// carrito.php
// Muestra los productos del carrito del usuario autenticado.
// Maneja validaciones de stock, promociones y totales.

session_start();
require '../../config/conexion.php';
require_once __DIR__ . '/../../config/csrf.php';

/* Validación de rol */
$rol = $_SESSION['user']['role'] ?? null;
$rolesPermitidos = ['Administrador', 'Cliente'];

if (!in_array($rol, $rolesPermitidos)) {
    header(
        'Location: ../../auth/iniciar_sesion.php?error=' .
        urlencode('Debes iniciar sesión o registrarte.')
    );
    exit;
}

$id_usuario = $_SESSION['user']['id_usuario'];

// Mostrar los productos del carrito
function mostrarCarrito($conn, $id_usuario) {
    try {

    echo "<div class='categoria-titulo'> Productos en el carrito</div>";

    // buscar el carrito del usuario
    $sql_carrito = "SELECT id_carrito FROM carrito WHERE id_usuario = ? LIMIT 1";
    $stmt = $conn->prepare($sql_carrito);
    $stmt->bind_param("i", $id_usuario);
    $stmt->execute();
    $result_carrito = $stmt->get_result();

    if ($result_carrito->num_rows === 0) {
        echo "<p class='sin-productos'>No hay productos en el carrito.</p>";
        return;
    }

    $carrito = $result_carrito->fetch_assoc();
    $id_carrito = $carrito['id_carrito'];
    $stmt->close();

    // buscar productos en el carrito con información de promociones
    $sql_detalle = "SELECT 
                    cd.id_detalle,
                        cd.cantidad,
                        p.id_producto,
                        p.nombre,
                        p.descripcion,
                        p.stock_total,
                        p.estado,
                        p.fecha_caducidad,
                        p.precio,
                        p.unidad,
                        c.nombre AS categoria,
                        vp.id_promocion,
                        vp.nombre_promocion,
                        vp.precio_con_descuento,
                        vp.monto_descuento,
                        vp.tipo_descuento,
                        vp.valor_descuento
                    FROM carrito_detalle cd
                    JOIN productos p ON cd.id_producto = p.id_producto
                    JOIN categoria_productos c ON c.id_categoria = p.id_categoria
                    LEFT JOIN v_productos_con_promocion vp
                        ON p.id_producto = vp.id_producto
                        AND vp.id_promocion = (
                            SELECT MAX(vp2.id_promocion)
                            FROM v_productos_con_promocion vp2
                            WHERE vp2.id_producto = p.id_producto
                        )
                    WHERE cd.id_carrito = ?";

    $stmt2 = $conn->prepare($sql_detalle);
    $stmt2->bind_param("i", $id_carrito);
    $stmt2->execute();
    $result_detalle = $stmt2->get_result();

    // Recolectar filas para validar stock y poder re-renderizar tras ajustes si es necesario
    $detalles = [];
    while ($r = $result_detalle->fetch_assoc()) {
        $detalles[] = $r;
    }

    // Si no hay filas, regresar
    if (count($detalles) === 0) {
        echo "<p class='sin-productos'>No hay productos en el carrito.</p>";
        return;
    }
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
            $accion = 'CART_DISPLAY_ERROR';
            $modulo = 'modulos/ventas/carrito';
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
            error_log("Fallo al escribir en bitácora (carrito.php): " . $logError->getMessage());
        }
        echo "<p class='sin-productos'>Error al cargar el carrito. Por favor, intente más tarde.</p>";
        return;
    }

    // Validar stock real y ajustar cantidades o eliminar items si es necesario
    $stockIssues = [];
    $stmt_update = $conn->prepare("UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ?");
    $stmt_delete = $conn->prepare("DELETE FROM carrito_detalle WHERE id_detalle = ?");
    foreach ($detalles as $index => $row) {
        $id_detalle = $row['id_detalle'];
        $cantidad = (int)$row['cantidad'];
        $esServicio = mb_strtolower((string)$row['categoria'], 'UTF-8') === 'servicios';
        $stock_total = $esServicio ? 99 : (int)$row['stock_total'];
        $productoVencido = !$esServicio && !empty($row['fecha_caducidad']) &&
            $row['fecha_caducidad'] < date('Y-m-d');
        $noVendible = ($row['estado'] ?? '') !== 'activo' || $productoVencido;
        $nombreSeguro = htmlspecialchars((string)$row['nombre'], ENT_QUOTES, 'UTF-8');

        if ($stock_total <= 0 || $noVendible) {
            // Eliminar el producto del carrito
            $stmt_delete->bind_param("i", $id_detalle);
            $stmt_delete->execute();
            $stockIssues[] = "El producto <strong>{$nombreSeguro}</strong> fue eliminado porque no hay stock disponible.";
            // quitar del array para no procesarlo luego
            unset($detalles[$index]);
            continue;
        }
        if ($stock_total < $cantidad) {
            // Ajustar cantidad al stock disponible
            $stmt_update->bind_param("ii", $stock_total, $id_detalle);
            $stmt_update->execute();
            $stockIssues[] = "La cantidad de <strong>{$nombreSeguro}</strong> se ajustó a {$stock_total} porque no hay suficiente stock.";
            // actualizar en array
            $detalles[$index]['cantidad'] = $stock_total;
        }
    }

    // Si hubo cambios, se recomienda reconsultar los detalles para reflejar los ajustes con datos frescos
    if (!empty($stockIssues)) {
        // Re-fetch detalles actualizados
        $stmt2->execute();
        $result_detalle = $stmt2->get_result();
        $detalles = [];
        while ($r = $result_detalle->fetch_assoc()) {
            $detalles[] = $r;
        }
    }

    // Si después de los ajustes ya no hay productos
    if (empty($detalles)) {
        echo "<p class='sin-productos'>No hay productos en el carrito.</p>";
        // cerrar statements y retornar
        if (isset($stmt_update) && $stmt_update) $stmt_update->close();
        if (isset($stmt_delete) && $stmt_delete) $stmt_delete->close();
        return;
    }

    // Cerrar statements usados para ajustes
    if (isset($stmt_update) && $stmt_update) $stmt_update->close();
    if (isset($stmt_delete) && $stmt_delete) $stmt_delete->close();

    if ($result_detalle->num_rows === 0) {
        echo "<p class='sin-productos'>No hay productos en el carrito.</p>";
        return;
    }

    // Mostrar alertas de stock si hubo ajustes
    if (!empty($stockIssues)) {
        echo "<div style='background:#fff3cd;color:#856404;padding:12px;border-radius:6px;margin-bottom:15px;font-weight:600;'>";
        foreach ($stockIssues as $si) {
            echo "<div style='margin-bottom:6px;'>" . $si . "</div>";
        }
        echo "</div>";
    }

    echo "<table>
            <thead>
                <tr>
                    <th>ID Producto</th>
                    <th>Nombre</th>
                    <th>Descripción</th>
                    <th>Unidad</th>
                    <th>Precio</th>
                    <th>Subtotal</th>
                    <th>Cantidad</th>
                    <th>Eliminar</th>
                </tr>
            </thead>
            <tbody>";

    $totalGeneral = 0;
    $descuentoTotal = 0;

    foreach ($detalles as $row) {
    $nombreSeguro = htmlspecialchars((string)$row['nombre'], ENT_QUOTES, 'UTF-8');
    $descripcionSeguro = htmlspecialchars((string)$row['descripcion'], ENT_QUOTES, 'UTF-8');
    $unidadSegura = htmlspecialchars((string)$row['unidad'], ENT_QUOTES, 'UTF-8');

    // Detectar si tiene promoción
    $tiene_promocion = !empty($row['id_promocion']);
    $precio_unitario = $tiene_promocion ? $row['precio_con_descuento'] : $row['precio'];

    // Calcular subtotal
    $subtotal = $precio_unitario * $row['cantidad'];
    $totalGeneral += $subtotal;

    // Acumular descuento total aplicado
    if ($tiene_promocion) {
        $descuentoTotal += ($row['monto_descuento'] * $row['cantidad']);
    }

    echo "<tr>
            <td>{$row['id_producto']}</td>
            <td><strong>{$nombreSeguro}</strong>";

    // Badge de promoción
    if ($tiene_promocion) {
        echo " <span style='background:linear-gradient(135deg,#ff6b6b,#ee5a6f);color:white;padding:2px 6px;border-radius:8px;font-size:10px;font-weight:bold;margin-left:5px;'>¡OFERTA!</span>";
    }

    echo "</td>
            <td>{$descripcionSeguro}</td>
            <td>{$unidadSegura}</td>
            <td>";

    // Mostrar precio
    if ($tiene_promocion) {
        // Precio original tachado
        echo "<span style='text-decoration:line-through;color:#999;font-size:12px;'>₡" . number_format($row['precio'], 2) . "</span><br>";

        // Precio con descuento
        echo "<span style='color:#28a745;font-weight:bold;'>₡" . number_format($precio_unitario, 2) . "</span>";

        // Mostrar tipo de descuento
        if ($row['tipo_descuento'] === 'porcentaje') {
            echo " <span style='background:#ffe08a;color:#b88600;padding:2px 4px;border-radius:5px;font-size:10px;'>-{$row['valor_descuento']}%</span>";
        } else {
            echo " <span style='background:#ffe08a;color:#b88600;padding:2px 4px;border-radius:5px;font-size:10px;'>-₡" . number_format($row['valor_descuento'], 0) . "</span>";
        }

    } else {
        // Sin promoción
        echo "₡" . number_format($row['precio'], 2);
    }

    $tokenSeguro = htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8');
    $idDetalle = (int)$row['id_detalle'];
    $cantidadFila = (int)$row['cantidad'];
    $esServicioFila = mb_strtolower((string)$row['categoria'], 'UTF-8') === 'servicios';
    $maxCantidad = $esServicioFila ? 99 : (int)$row['stock_total'];
    $deshabilitarRestar = $cantidadFila <= 1 ? ' disabled aria-disabled="true"' : '';
    $deshabilitarSumar = $cantidadFila >= $maxCantidad ? ' disabled aria-disabled="true"' : '';

    echo "</td>
            <td>₡" . number_format($subtotal, 2) . "</td>
            <td>
              <div class='cart-quantity' aria-label='Cantidad del artículo {$nombreSeguro}'>
                <form action='actualizar_carrito.php' method='post'>
                  <input type='hidden' name='id_detalle' value='{$idDetalle}'>
                  <input type='hidden' name='accion' value='restar'>
                  <input type='hidden' name='csrf_token' value='{$tokenSeguro}'>
                  <button type='submit' aria-label='Disminuir cantidad de {$nombreSeguro}' title='Restar una unidad'{$deshabilitarRestar}>−</button>
                </form>
                <span class='cart-quantity-number' aria-live='polite'>{$cantidadFila}</span>
                <form action='actualizar_carrito.php' method='post'>
                  <input type='hidden' name='id_detalle' value='{$idDetalle}'>
                  <input type='hidden' name='accion' value='sumar'>
                  <input type='hidden' name='csrf_token' value='{$tokenSeguro}'>
                  <button type='submit' aria-label='Aumentar cantidad de {$nombreSeguro}' title='Agregar una unidad'{$deshabilitarSumar}>+</button>
                </form>
              </div>
            </td>
            <td>
                <form action='actualizar_carrito.php' method='post'
                      data-odonto-confirm='¿Eliminar este artículo del carrito?'>
                    <input type='hidden' name='id_detalle' value='{$idDetalle}'>
                    <input type='hidden' name='accion' value='eliminar'>
                    <input type='hidden' name='csrf_token' value='{$tokenSeguro}'>
                    <button class='cart-remove' type='submit' aria-label='Eliminar {$nombreSeguro} del carrito' title='Eliminar artículo'>
                        Eliminar
                    </button>
                </form>
            </td>
          </tr>";
}

// Mostrar fila del descuento si existen promociones
if ($descuentoTotal > 0) {
    echo "<tr style='background:#fff3cd;'>
            <td colspan='5' style='text-align:right;color:#856404;font-weight:bold;'>Descuento incluido en los precios:</td>
            <td style='color:#28a745;font-weight:bold;'>-₡" . number_format($descuentoTotal, 2) . "</td>
            <td></td><td></td>
          </tr>";
}

// Mostrar desglose consistente con el pago simulado (IVA de demostración del 13 %).
$impuestoEstimado = round($totalGeneral * 0.13, 2);
$totalPagar = round($totalGeneral + $impuestoEstimado, 2);
echo "<tr><td colspan='6' style='text-align:right;'>Subtotal con descuentos:</td>
        <td>₡" . number_format($totalGeneral, 2) . "</td><td></td><td></td></tr>";
echo "<tr><td colspan='6' style='text-align:right;'>IVA estimado (13 %):</td>
        <td>₡" . number_format($impuestoEstimado, 2) . "</td><td></td><td></td></tr>";
echo "<tr style='font-weight:bold;background:#eef4ff;'>
        <td colspan='6' style='text-align:right;'>TOTAL A PAGAR (simulado):</td>
        <td>₡" . number_format($totalPagar, 2) . "</td>
        <td></td><td></td>
      </tr>";

echo "</tbody></table>";

echo "<div style='text-align:right;margin-top:20px;'>
        <form action='pagar.php' method='GET'>
            <button type='submit'
                style='background:#28a745;color:#fff;padding:12px 28px;border:none;border-radius:5px;font-size:16px;cursor:pointer;font-weight:bold;'>
                Confirmar pago
            </button>
        </form>
      </div>";

$stmt2->close();
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Carrito de compras</title>
     <!-- FAVICON -->
    <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">

    <!-- ESTILOS CSS -->
    <link rel="stylesheet" href="../../assets/css/sidebar.css">
    <link rel="stylesheet" href="../../assets/css/carrito.css">
    <link rel="stylesheet" href="../../assets/css/carrito-qty.css">
</head>

<body>
    <?php include('../../views/sidebar.php'); ?>

    <div class="content">
        <div class="seccion">
            <h1 style="color:#69B7BF;">Carrito de compras</h1>
            <p>Aquí se muestran los productos añadidos al carrito por el usuario.</p>

            <?php mostrarCarrito($conn, $id_usuario); ?>

        </div>
    </div>

</body>
</html>
