<?php
// Procesamiento de pago SIMULADO. Nunca conectar este endpoint directamente con tarjetas reales.
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require '../../config/conexion.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/alerts.php';

if (!isset($_SESSION['user']['id_usuario']) ||
    !in_array($_SESSION['user']['role'] ?? '', ['Administrador', 'Cliente'], true)) {
    header('Location: ../../auth/iniciar_sesion.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$id_usuario = (int)$_SESSION['user']['id_usuario'];
$nombre = trim((string)($_POST['nombre'] ?? ''));
$numero = trim((string)($_POST['tarjeta'] ?? ''));
$cvv = trim((string)($_POST['cvv'] ?? ''));
$vencimiento = trim((string)($_POST['vencimiento'] ?? ''));

// Validar ANTES de abrir la transacción y sin guardar números de tarjeta ni CVV.
if (!preg_match('/^[\p{L} ]{2,50}$/u', $nombre) ||
    !preg_match('/^[0-9]{16}$/', $numero) ||
    !preg_match('/^[0-9]{3}$/', $cvv) ||
    !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', $vencimiento)) {
    $_SESSION['odonto_flash'] = [
        'titulo' => 'Datos de pago inválidos',
        'mensaje' => 'Revisá el nombre, número, vencimiento y CVV de la tarjeta ficticia.',
        'tipo' => 'warning',
    ];
    header('Location: carrito.php', true, 303);
    exit;
}

$fechaVencimiento = DateTimeImmutable::createFromFormat('!Y-m-d', $vencimiento . '-01');
if (!$fechaVencimiento || $fechaVencimiento->modify('last day of this month') < new DateTimeImmutable('today')) {
    $_SESSION['odonto_flash'] = [
        'titulo' => 'Vencimiento inválido',
        'mensaje' => 'La fecha de la tarjeta ficticia debe estar vigente.',
        'tipo' => 'warning',
    ];
    header('Location: carrito.php', true, 303);
    exit;
}
$ultimosCuatro = substr($numero, -4);
unset($numero, $cvv);

try {
    $conn->begin_transaction();

    // Resolver cliente; en esta versión académica un administrador puede comprar como cliente.
    $stmt = $conn->prepare('SELECT id_cliente FROM clientes WHERE id_usuario = ? LIMIT 1');
    $stmt->bind_param('i', $id_usuario);
    $stmt->execute();
    $cliente = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$cliente) {
        $stmt = $conn->prepare('INSERT IGNORE INTO clientes (id_usuario, fecha_registro) VALUES (?, NOW())');
        $stmt->bind_param('i', $id_usuario);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('SELECT id_cliente FROM clientes WHERE id_usuario = ? LIMIT 1');
        $stmt->bind_param('i', $id_usuario);
        $stmt->execute();
        $cliente = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$cliente) {
        throw new RuntimeException('No fue posible asociar el cliente a la venta.');
    }
    $id_cliente = (int)$cliente['id_cliente'];

    $stmt = $conn->prepare('SELECT id_carrito FROM carrito WHERE id_usuario = ? LIMIT 1 FOR UPDATE');
    $stmt->bind_param('i', $id_usuario);
    $stmt->execute();
    $carrito = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$carrito) {
        throw new RuntimeException('No existe un carrito pendiente.');
    }
    $id_carrito = (int)$carrito['id_carrito'];

    // Bloquear productos y detalles en orden estable para prevenir ventas concurrentes sin stock.
    $stmt = $conn->prepare("
        SELECT cd.id_producto, cd.cantidad, p.precio, p.stock_total,
               p.estado, p.fecha_caducidad, c.nombre AS categoria
        FROM carrito_detalle cd
        INNER JOIN productos p ON p.id_producto = cd.id_producto
        INNER JOIN categoria_productos c ON c.id_categoria = p.id_categoria
        WHERE cd.id_carrito = ?
        ORDER BY cd.id_producto
        FOR UPDATE
    ");
    $stmt->bind_param('i', $id_carrito);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$items) {
        throw new RuntimeException('El carrito está vacío.');
    }

    $productosVenta = [];
    $promociones = [];
    $subtotal = 0.0;
    $hoy = date('Y-m-d');

    foreach ($items as $item) {
        $idProducto = (int)$item['id_producto'];
        $cantidad = (int)$item['cantidad'];
        $esServicio = mb_strtolower((string)$item['categoria'], 'UTF-8') === 'servicios';
        if ($cantidad <= 0 || $item['estado'] !== 'activo' ||
            (!$esServicio && (int)$item['stock_total'] < $cantidad) ||
            (!$esServicio && !empty($item['fecha_caducidad']) && $item['fecha_caducidad'] < $hoy)) {
            throw new RuntimeException('Hay un artículo no disponible, vencido o sin existencias suficientes.');
        }

        // La política actual elige UNA promoción activa por producto: la de mayor ID.
        $stmtPromo = $conn->prepare('
            SELECT id_promocion, precio_con_descuento, monto_descuento
            FROM v_productos_con_promocion
            WHERE id_producto = ?
            ORDER BY id_promocion DESC LIMIT 1
        ');
        $stmtPromo->bind_param('i', $idProducto);
        $stmtPromo->execute();
        $promo = $stmtPromo->get_result()->fetch_assoc();
        $stmtPromo->close();

        $precioBase = round((float)$item['precio'], 2);
        $precioUnitario = $promo ? round((float)$promo['precio_con_descuento'], 2) : $precioBase;
        $descuentoUnitario = $promo ? max(0.0, round($precioBase - $precioUnitario, 2)) : 0.0;
        $subtotal += $precioUnitario * $cantidad;

        if ($promo && $descuentoUnitario > 0) {
            $idPromocion = (int)$promo['id_promocion'];
            $promociones[$idPromocion] = ($promociones[$idPromocion] ?? 0) + $descuentoUnitario * $cantidad;
        }

        // Lotes de artículos físicos: FEFO (primero vence, primero sale).
        $partes = [];
        if (!$esServicio) {
            $stmtLotes = $conn->prepare('
                SELECT id_lote, cantidad, fecha_caducidad
                FROM lote_producto
                WHERE id_producto = ?
                ORDER BY fecha_caducidad ASC, id_lote ASC
                FOR UPDATE
            ');
            $stmtLotes->bind_param('i', $idProducto);
            $stmtLotes->execute();
            $lotes = $stmtLotes->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtLotes->close();

            if ($lotes) {
                $restante = $cantidad;
                foreach ($lotes as $lote) {
                    if ($lote['fecha_caducidad'] < $hoy || (int)$lote['cantidad'] <= 0) {
                        continue;
                    }
                    $usar = min($restante, (int)$lote['cantidad']);
                    if ($usar > 0) {
                        $partes[] = ['id_lote' => (int)$lote['id_lote'], 'cantidad' => $usar];
                        $restante -= $usar;
                    }
                    if ($restante === 0) {
                        break;
                    }
                }
                if ($restante > 0) {
                    throw new RuntimeException('No hay suficientes unidades en lotes vigentes.');
                }
            }
        }
        // Productos heredados sin lotes se descuentan únicamente del stock general.
        if (!$partes) {
            $partes[] = ['id_lote' => null, 'cantidad' => $cantidad];
        }

        $productosVenta[] = [
            'id_producto' => $idProducto, 'cantidad' => $cantidad,
            'precio' => $precioUnitario, 'descuento_unitario' => $descuentoUnitario,
            'es_servicio' => $esServicio, 'partes' => $partes
        ];
    }

    $subtotal = round($subtotal, 2);
    // IVA académico uniforme actual; revisar configuración fiscal antes de uso comercial real.
    $impuestos = round($subtotal * 0.13, 2);
    $total = round($subtotal + $impuestos, 2);

    // Rechazar un precio distinto del que el comprador vio en el formulario,
    // por cambios de stock, carrito o promociones antes de enviar el pago.
    $cotizacionAceptada = $_SESSION['checkout_quote'] ?? null;
    if (!is_array($cotizacionAceptada) ||
        (int)($cotizacionAceptada['id_usuario'] ?? 0) !== $id_usuario ||
        (int)($cotizacionAceptada['id_carrito'] ?? 0) !== $id_carrito ||
        (int)($cotizacionAceptada['created'] ?? 0) < time() - 900 ||
        abs((float)($cotizacionAceptada['total'] ?? -1) - $total) > 0.005) {
        throw new DomainException(
            'El precio o el carrito cambió desde que abriste el pago. Revisá el total antes de confirmar.'
        );
    }

    $metodoPago = 'Tarjeta (simulada)';
    $estado = 1;
    $stmt = $conn->prepare('
        INSERT INTO ventas (id_usuario, id_cliente, fecha_venta, subtotal, impuestos, total, metodo_pago, estado)
        VALUES (?, ?, NOW(), ?, ?, ?, ?, ?)
    ');
    $stmt->bind_param('iidddsi', $id_usuario, $id_cliente, $subtotal, $impuestos, $total, $metodoPago, $estado);
    $stmt->execute();
    $idVenta = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("
        INSERT INTO pagos (id_venta, monto, fecha_pago, metodo, digitos_tarjeta, vencimiento)
        VALUES (?, ?, NOW(), 'Tarjeta (simulada)', ?, ?)
    ");
    $stmt->bind_param('idss', $idVenta, $total, $ultimosCuatro, $vencimiento);
    $stmt->execute();
    $stmt->close();

    $stmtDetalle = $conn->prepare('
        INSERT INTO detalle_venta
            (id_venta, id_producto, id_lote, cantidad, precio_unitario, total, descuento)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $stmtStock = $conn->prepare('
        UPDATE productos SET stock_total = stock_total - ?
        WHERE id_producto = ? AND stock_total >= ?
    ');
    $stmtLote = $conn->prepare('
        UPDATE lote_producto SET cantidad = cantidad - ?
        WHERE id_lote = ? AND cantidad >= ?
    ');

    foreach ($productosVenta as $item) {
        $idProducto = $item['id_producto'];
        $cantidad = $item['cantidad'];
        if (!$item['es_servicio']) {
            // Actualización condicional atómica, evita stock negativo.
            $stmtStock->bind_param('iii', $cantidad, $idProducto, $cantidad);
            $stmtStock->execute();
            if ($stmtStock->affected_rows !== 1) {
                throw new RuntimeException('Las existencias cambiaron durante la compra.');
            }
        }

        foreach ($item['partes'] as $parte) {
            $idLote = $parte['id_lote'];
            $cantidadParte = $parte['cantidad'];
            $importe = round($item['precio'] * $cantidadParte, 2);
            $descuentoParte = round($item['descuento_unitario'] * $cantidadParte, 2);
            if ($idLote !== null) {
                $stmtLote->bind_param('iii', $cantidadParte, $idLote, $cantidadParte);
                $stmtLote->execute();
                if ($stmtLote->affected_rows !== 1) {
                    throw new RuntimeException('Las existencias del lote cambiaron durante la compra.');
                }
            }
            $stmtDetalle->bind_param(
                'iiiiddd',
                $idVenta, $idProducto, $idLote, $cantidadParte,
                $item['precio'], $importe, $descuentoParte
            );
            $stmtDetalle->execute();
        }
    }
    $stmtDetalle->close();
    $stmtStock->close();
    $stmtLote->close();

    if ($promociones) {
        $stmtPromoVenta = $conn->prepare('
            INSERT INTO ventas_promociones (id_venta, id_promocion, descuento_aplicado)
            VALUES (?, ?, ?)
        ');
        foreach ($promociones as $idPromocion => $descuento) {
            $stmtPromoVenta->bind_param('iid', $idVenta, $idPromocion, $descuento);
            $stmtPromoVenta->execute();
        }
        $stmtPromoVenta->close();
    }

    $stmt = $conn->prepare('DELETE FROM carrito_detalle WHERE id_carrito = ?');
    $stmt->bind_param('i', $id_carrito);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM carrito WHERE id_carrito = ? AND id_usuario = ?');
    $stmt->bind_param('ii', $id_carrito, $id_usuario);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    unset($_SESSION['checkout_quote']);

    // La bitácora es posterior al commit y nunca debe anular la venta confirmada.
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';
        $accion = 'VENTA_SIMULADA';
        $modulo = 'modulos/ventas/procesar_pago';
        $detalles = 'Venta de demostración ID: ' . $idVenta . ', total: ' . $total;
        $stmtLog = $conn->prepare('CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)');
        $stmtLog->bind_param('isssss', $id_usuario, $accion, $modulo, $ip, $ua, $detalles);
        $stmtLog->execute();
        $stmtLog->close();
    } catch (Throwable $logError) {
        error_log('No se pudo registrar la bitácora: ' . $logError->getMessage());
    }

    // El comprobante se abre en un modal sobre el historial correspondiente.
    // No volver a enviar el formulario al actualizar la página (Post/Redirect/Get).
    $destino = ($_SESSION['user']['role'] ?? '') === 'Administrador'
        ? 'historial_ventas.php'
        : 'mis_compras.php';
    header('Location: ' . $destino . '?factura=' . $idVenta, true, 303);
    exit;

} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log('Fallo de pago simulado: ' . $e->getMessage());
    unset($_SESSION['checkout_quote']);
    $_SESSION['odonto_flash'] = [
        'titulo' => 'Pago no procesado',
        'mensaje' => $e instanceof DomainException
            ? $e->getMessage()
            : 'No se completó la operación. Revisá productos, disponibilidad e importes antes de volver a intentar.',
        'tipo' => 'warning',
    ];
    header('Location: carrito.php', true, 303);
    exit;
}
