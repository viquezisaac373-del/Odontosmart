<?php
// Administración de campañas de descuento. Las promociones se aplican
// automáticamente en el carrito y el pago mediante v_productos_con_promocion.
session_start();
if (!isset($_SESSION['user']['id_usuario']) ||
    ($_SESSION['user']['role'] ?? '') !== 'Administrador') {
    http_response_code(403);
    exit('Acceso exclusivo del administrador.');
}

require '../../config/conexion.php';
require_once __DIR__ . '/../../config/csrf.php';
date_default_timezone_set('America/Costa_Rica');

function escPromo($valor): string {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}
function fechaPromocion($fecha): ?string {
    if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $fecha)) {
        return null;
    }
    $normalizada = str_replace('T', ' ', $fecha) . ':00';
    $fechaObj = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $normalizada);
    return $fechaObj && $fechaObj->format('Y-m-d H:i:s') === $normalizada ? $normalizada : null;
}

$mensajeError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('La solicitud no es válida.');
    }
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'crear') {
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $descripcion = trim((string)($_POST['descripcion'] ?? ''));
            $tipo = (string)($_POST['tipo_descuento'] ?? '');
            $valorStr = str_replace(',', '.', trim((string)($_POST['valor_descuento'] ?? '')));
            $inicio = fechaPromocion($_POST['fecha_inicio'] ?? null);
            $fin = fechaPromocion($_POST['fecha_fin'] ?? null);
            $idsBrutos = $_POST['productos'] ?? [];
            $ids = is_array($idsBrutos)
                ? array_values(array_unique(array_map('intval', $idsBrutos)))
                : [];

            if ($nombre === '' || mb_strlen($nombre) > 150 ||
                mb_strlen($descripcion) > 2000 ||
                !in_array($tipo, ['porcentaje', 'monto_fijo'], true) ||
                !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $valorStr) ||
                !is_numeric($valorStr) || (float)$valorStr <= 0 ||
                ($tipo === 'porcentaje' && (float)$valorStr > 100) ||
                !$inicio || !$fin || $fin <= $inicio ||
                !$ids || count($ids) > 100 ||
                count(array_filter($ids, static fn($id) => $id > 0)) !== count($ids)) {
                throw new InvalidArgumentException(
                    'Revisá el nombre, el descuento, las fechas y los productos seleccionados.'
                );
            }

            $valor = (float)$valorStr;
            $idUsuario = (int)$_SESSION['user']['id_usuario'];
            $conn->begin_transaction();
            try {
                // Nunca permitir asociar servicios, productos inexistentes o inactivos.
                $stmtProd = $conn->prepare("
                    SELECT p.id_producto, p.precio
                    FROM productos p
                    INNER JOIN categoria_productos c ON c.id_categoria = p.id_categoria
                    WHERE p.id_producto = ? AND p.estado = 'activo'
                      AND LOWER(c.nombre) <> 'servicios'
                      AND (p.fecha_caducidad IS NULL OR p.fecha_caducidad >= CURDATE())
                    LIMIT 1
                ");
                foreach ($ids as $idProducto) {
                    $stmtProd->bind_param('i', $idProducto);
                    $stmtProd->execute();
                    $productoValidado = $stmtProd->get_result()->fetch_assoc();
                    if (!$productoValidado) {
                        throw new InvalidArgumentException(
                            'Uno de los productos seleccionados no está disponible.'
                        );
                    }
                    if ($tipo === 'monto_fijo' && $valor > (float)$productoValidado['precio']) {
                        throw new InvalidArgumentException(
                            'El descuento fijo no puede superar el precio de un producto seleccionado.'
                        );
                    }
                }
                $stmtProd->close();

                $activo = 1;
                $stmt = $conn->prepare("
                    INSERT INTO promociones
                        (nombre, descripcion, tipo_descuento, valor_descuento,
                         fecha_inicio, fecha_fin, activo, creado_por)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param(
                    'sssdssii',
                    $nombre, $descripcion, $tipo, $valor, $inicio, $fin, $activo, $idUsuario
                );
                $stmt->execute();
                $idPromocion = (int)$conn->insert_id;
                $stmt->close();

                $stmtRel = $conn->prepare("
                    INSERT INTO promocion_productos (id_promocion, id_producto)
                    VALUES (?, ?)
                ");
                foreach ($ids as $idProducto) {
                    $stmtRel->bind_param('ii', $idPromocion, $idProducto);
                    $stmtRel->execute();
                }
                $stmtRel->close();

                $conn->commit();
                $_SESSION['promocion_flash'] = 'Campaña creada correctamente. Su descuento se aplicará automáticamente durante las fechas indicadas.';
            } catch (Throwable $e) {
                $conn->rollback();
                throw $e;
            }
        } elseif ($accion === 'estado') {
            $idPromocion = filter_var(
                $_POST['id_promocion'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $nuevoEstado = $_POST['nuevo_estado'] ?? null;
            if (!$idPromocion || !in_array($nuevoEstado, ['0', '1'], true)) {
                throw new InvalidArgumentException('Campaña o estado inválido.');
            }
            $activo = (int)$nuevoEstado;
            $stmt = $conn->prepare('UPDATE promociones SET activo = ? WHERE id_promocion = ?');
            $stmt->bind_param('ii', $activo, $idPromocion);
            $stmt->execute();
            $stmt->close();
            $_SESSION['promocion_flash'] = $activo ? 'Campaña activada.' : 'Campaña desactivada.';
        } else {
            throw new InvalidArgumentException('Acción no permitida.');
        }

        // Registrar la acción sin exponer datos de formularios en bitácora.
        try {
            $idLog = (int)$_SESSION['user']['id_usuario'];
            $logAccion = $accion === 'crear' ? 'PROMOCION_CREAR' : 'PROMOCION_ESTADO';
            $logModulo = 'modulos/ventas/gestion_promociones';
            $logIp = $_SERVER['REMOTE_ADDR'] ?? '';
            $logUa = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $logDetalles = 'Campaña #' . (int)$idPromocion;
            $stmtLog = $conn->prepare('CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)');
            $stmtLog->bind_param('isssss', $idLog, $logAccion, $logModulo, $logIp, $logUa, $logDetalles);
            $stmtLog->execute();
            $stmtLog->close();
        } catch (Throwable $e) {
            error_log('Error de bitácora de promoción: ' . $e->getMessage());
        }

        header('Location: gestion_promociones.php');
        exit;
    } catch (InvalidArgumentException $e) {
        $mensajeError = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Error administrando promociones: ' . $e->getMessage());
        $mensajeError = 'No se pudo guardar la promoción. Revisá los datos e intentá nuevamente.';
    }
}

$mensajeOk = $_SESSION['promocion_flash'] ?? null;
unset($_SESSION['promocion_flash']);

$productos = [];
$promociones = [];
try {
    $productos = $conn->query("
        SELECT p.id_producto, p.nombre, p.precio, c.nombre AS categoria
        FROM productos p
        INNER JOIN categoria_productos c ON c.id_categoria = p.id_categoria
        WHERE p.estado = 'activo' AND LOWER(c.nombre) <> 'servicios'
          AND (p.fecha_caducidad IS NULL OR p.fecha_caducidad >= CURDATE())
        ORDER BY c.nombre, p.nombre
    ")->fetch_all(MYSQLI_ASSOC);
    $promociones = $conn->query("
        SELECT promo.id_promocion, promo.nombre, promo.descripcion,
               promo.tipo_descuento, promo.valor_descuento,
               promo.fecha_inicio, promo.fecha_fin, promo.activo,
               GROUP_CONCAT(DISTINCT prod.nombre ORDER BY prod.nombre SEPARATOR ', ') AS productos
        FROM promociones promo
        LEFT JOIN promocion_productos pp ON pp.id_promocion = promo.id_promocion
        LEFT JOIN productos prod ON prod.id_producto = pp.id_producto
        GROUP BY promo.id_promocion, promo.nombre, promo.descripcion,
                 promo.tipo_descuento, promo.valor_descuento,
                 promo.fecha_inicio, promo.fecha_fin, promo.activo
        ORDER BY promo.id_promocion DESC
    ")->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('Error consultando promociones: ' . $e->getMessage());
    $mensajeError = 'No fue posible consultar las campañas actuales.';
}
$ahora = date('Y-m-d H:i:s');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestión de promociones - OdontoSmart</title>
    <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">
    <link rel="stylesheet" href="../../assets/css/sidebar.css">
    <style>
        .promo-heading p {color:#6c8090;font-size:14px}
        .promo-grid {display:grid;grid-template-columns: minmax(280px,390px) minmax(0,1fr);gap:20px}
        .promo-input {display:block;width:100%;box-sizing:border-box;margin-top:6px;padding:10px;
            border:1px solid #d4e3e8;border-radius:8px;background:#fff;font:inherit}
        .promo-field {display:block;margin:0 0 14px;color:#334c59;font-weight:600;font-size:13px}
        .promo-help {font-size:12px;color:#697e8b;font-weight:400}
        .promo-products {display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;
            max-height:270px;overflow-y:auto;padding:12px;border:1px solid #d7e9ed;border-radius:8px}
        .promo-option {display:flex;align-items:flex-start;gap:8px;padding:9px;border-radius:7px;background:#f6fafb;font-size:12px}
        .promo-option input {margin-top:2px}
        .promo-option span {font-weight:600;color:#405967}
        .promo-btn {border:0;border-radius:8px;background:#298a97;color:#fff;font-weight:700;
            padding:11px 16px;cursor:pointer}
        .promo-btn:hover {background:#216e7a}
        .promo-btn-secondary {background:#b55b44}
        .promo-btn-activate {background:#43865f}
        .promo-note {border-radius:8px;padding:11px 14px;margin:14px 0}
        .promo-good {background:#e8f8f1;color:#245e44}
        .promo-bad {background:#fff1ee;color:#a23e33}
        .promo-overflow {overflow-x:auto}
        .promo-table {width:100%;min-width:680px;border-collapse:collapse}
        .promo-table th {text-align:left;background:#eaf4f5;font-size:12px;color:#375663;padding:12px}
        .promo-table td {border-bottom:1px solid #edf2f5;padding:11px;vertical-align:top;font-size:13px}
        .promo-tag {display:inline-block;border-radius:20px;padding:4px 9px;font-size:12px;font-weight:700}
        .promo-current {background:#e6f6ed;color:#236a45}
        .promo-future {background:#eff3fa;color:#42639b}
        .promo-expired {background:#fff1e6;color:#9a5834}
        .promo-disabled {background:#f0f1f3;color:#656a72}
        .promo-mini {color:#687d8a;font-size:12px;display:block;margin-top:5px}
        .promo-action form {display:inline}
        @media(max-width:1160px){.promo-grid{grid-template-columns:1fr}}
    </style>
</head>
<body>
<?php include '../../views/sidebar.php'; ?>
<main class="content">
    <header class="promo-heading">
        <h1>Gestión de promociones</h1>
        <p>Creá campañas para productos. El descuento se aplicará automáticamente en el carrito y el pago simulado si está vigente.</p>
    </header>
    <?php if ($mensajeOk): ?><div class="promo-note promo-good" role="status"><?= escPromo($mensajeOk) ?></div><?php endif; ?>
    <?php if ($mensajeError): ?><div class="promo-note promo-bad" role="alert"><?= escPromo($mensajeError) ?></div><?php endif; ?>

    <div class="promo-grid">
        <section class="seccion">
            <h2>Nueva campaña</h2>
            <form method="post" action="gestion_promociones.php">
                <input type="hidden" name="accion" value="crear">
                <input type="hidden" name="csrf_token" value="<?= escPromo(generate_csrf_token()) ?>">
                <label class="promo-field">Nombre de la campaña *
                    <input class="promo-input" name="nombre" maxlength="150" placeholder="Ej: Descuento de diciembre" required>
                </label>
                <label class="promo-field">Descripción
                    <textarea class="promo-input" name="descripcion" rows="2" maxlength="2000" placeholder="Opcional"></textarea>
                </label>
                <label class="promo-field">Tipo de descuento *
                    <select class="promo-input" name="tipo_descuento" required>
                        <option value="porcentaje">Porcentaje (%)</option>
                        <option value="monto_fijo">Monto fijo (₡)</option>
                    </select>
                </label>
                <label class="promo-field">Valor del descuento *
                    <input class="promo-input" type="number" name="valor_descuento"
                        min="0.01" step="0.01" placeholder="Ej: 10" required>
                    <span class="promo-help">En porcentaje, el máximo permitido es 100.</span>
                </label>
                <label class="promo-field">Inicio de vigencia *
                    <input class="promo-input" type="datetime-local" name="fecha_inicio" required>
                </label>
                <label class="promo-field">Fin de vigencia *
                    <input class="promo-input" type="datetime-local" name="fecha_fin" required>
                </label>
                <fieldset style="border:0;padding:0;margin:0 0 20px">
                    <legend style="font-size:13px;font-weight:700;margin-bottom:8px;color:#334c59">Productos participantes *</legend>
                    <div class="promo-products">
                        <?php foreach ($productos as $producto): ?>
                            <label class="promo-option">
                                <input type="checkbox" name="productos[]" value="<?= (int)$producto['id_producto'] ?>">
                                <span><?= escPromo($producto['nombre']) ?>
                                    <small class="promo-mini"><?= escPromo($producto['categoria']) ?> · ₡<?= number_format((float)$producto['precio'], 2) ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <button type="submit" class="promo-btn">Crear promoción</button>
            </form>
        </section>

        <section class="seccion">
            <h2>Campañas registradas</h2>
            <div class="promo-overflow">
                <table class="promo-table">
                    <thead>
                        <tr><th>Campaña</th><th>Descuento</th><th>Vigencia</th><th>Productos</th><th>Estado</th><th>Acción</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($promociones as $promo): ?>
                        <?php
                            $activo = (int)$promo['activo'] === 1;
                            $vigente = $activo && $promo['fecha_inicio'] <= $ahora && $promo['fecha_fin'] >= $ahora;
                            $futura = $activo && $promo['fecha_inicio'] > $ahora;
                            $estado = !$activo ? 'Desactivada' : ($vigente ? 'Vigente' : ($futura ? 'Programada' : 'Vencida'));
                            $clase = !$activo ? 'promo-disabled' : ($vigente ? 'promo-current' : ($futura ? 'promo-future' : 'promo-expired'));
                        ?>
                        <tr>
                            <td><strong><?= escPromo($promo['nombre']) ?></strong><small class="promo-mini">#<?= (int)$promo['id_promocion'] ?></small></td>
                            <td><?= $promo['tipo_descuento'] === 'porcentaje'
                                ? number_format((float)$promo['valor_descuento'], 2) . '%'
                                : '₡' . number_format((float)$promo['valor_descuento'], 2) ?></td>
                            <td><?= escPromo(date('d/m/Y H:i', strtotime($promo['fecha_inicio']))) ?>
                                <small class="promo-mini">hasta <?= escPromo(date('d/m/Y H:i', strtotime($promo['fecha_fin']))) ?></small></td>
                            <td><?= escPromo($promo['productos'] ?: 'Sin artículos') ?></td>
                            <td><span class="promo-tag <?= escPromo($clase) ?>"><?= escPromo($estado) ?></span></td>
                            <td class="promo-action">
                                <form method="post" action="gestion_promociones.php">
                                    <input type="hidden" name="csrf_token" value="<?= escPromo(generate_csrf_token()) ?>">
                                    <input type="hidden" name="accion" value="estado">
                                    <input type="hidden" name="id_promocion" value="<?= (int)$promo['id_promocion'] ?>">
                                    <input type="hidden" name="nuevo_estado" value="<?= $activo ? 0 : 1 ?>">
                                    <button class="promo-btn <?= $activo ? 'promo-btn-secondary' : 'promo-btn-activate' ?>" type="submit">
                                        <?= $activo ? 'Desactivar' : 'Activar' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$promociones): ?>
                        <tr><td colspan="6">Todavía no hay campañas registradas.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
</body>
</html>
