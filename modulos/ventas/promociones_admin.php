<?php
// Administración de promociones. Requiere sesión y rol administrador.
session_start();
if (empty($_SESSION['user']['id_usuario']) ||
    ($_SESSION['user']['role'] ?? '') !== 'Administrador') {
    http_response_code(403);
    exit('Acceso no autorizado.');
}
require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../config/csrf.php';
date_default_timezone_set('America/Costa_Rica');

function hPromo($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function fechaPromo($input): ?string {
    if (!is_string($input)) return null;
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input);
    return $fecha && $fecha->format('Y-m-d\TH:i') === $input
        ? $fecha->format('Y-m-d H:i:s') : null;
}

$mensaje = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Solicitud no autorizada.');
    }
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'crear') {
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $descripcion = trim((string)($_POST['descripcion'] ?? ''));
            $tipo = (string)($_POST['tipo_descuento'] ?? '');
            $valor = filter_var($_POST['valor_descuento'] ?? null, FILTER_VALIDATE_FLOAT);
            $inicio = fechaPromo($_POST['fecha_inicio'] ?? null);
            $fin = fechaPromo($_POST['fecha_fin'] ?? null);
            $seleccion = $_POST['productos'] ?? [];
            if (!is_array($seleccion)) throw new RuntimeException('Seleccione productos válidos.');
            $ids = [];
            foreach ($seleccion as $id) {
                $entero = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$entero) throw new RuntimeException('La selección contiene un producto inválido.');
                $ids[$entero] = $entero;
            }
            $ids = array_values($ids);
            if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 150 ||
                mb_strlen($descripcion) > 2000 ||
                !in_array($tipo, ['porcentaje', 'monto_fijo'], true) ||
                $valor === false || $valor <= 0 ||
                ($tipo === 'porcentaje' && $valor > 100) ||
                !$inicio || !$fin || $inicio >= $fin || !$ids) {
                throw new RuntimeException('Completá correctamente el nombre, descuento, período y productos.');
            }
            $conn->begin_transaction();
            // Comprobar uno por uno que los productos existen y no son servicios.
            $consultaProducto = $conn->prepare("
                SELECT p.precio
                FROM productos p JOIN categoria_productos c ON p.id_categoria = c.id_categoria
                WHERE p.id_producto = ? AND p.estado = 'activo'
                  AND LOWER(c.nombre) <> 'servicios'
                  AND (p.fecha_caducidad IS NULL OR p.fecha_caducidad >= CURDATE())
                LIMIT 1
            ");
            foreach ($ids as $id) {
                $consultaProducto->bind_param('i', $id);
                $consultaProducto->execute();
                $producto = $consultaProducto->get_result()->fetch_assoc();
                if (!$producto) throw new RuntimeException('Uno de los productos no está disponible para promoción.');
                if ($tipo === 'monto_fijo' && $valor > (float)$producto['precio']) {
                    throw new RuntimeException('El descuento fijo no puede exceder el precio de los productos seleccionados.');
                }
            }
            $consultaProducto->close();
            $activo = isset($_POST['activo']) ? 1 : 0;
            $usuario = (int)$_SESSION['user']['id_usuario'];
            $insertar = $conn->prepare("
                INSERT INTO promociones
                  (nombre, descripcion, tipo_descuento, valor_descuento,
                   fecha_inicio, fecha_fin, activo, creado_por)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insertar->bind_param('sssdssii', $nombre, $descripcion, $tipo,
                $valor, $inicio, $fin, $activo, $usuario);
            $insertar->execute();
            $idPromocion = (int)$conn->insert_id;
            $insertar->close();
            $asignar = $conn->prepare("
                INSERT INTO promocion_productos (id_promocion, id_producto)
                VALUES (?, ?)
            ");
            foreach ($ids as $id) {
                $asignar->bind_param('ii', $idPromocion, $id);
                $asignar->execute();
            }
            $asignar->close();
            $conn->commit();
            $mensaje = 'Campaña promocional creada. Los descuentos se aplican automáticamente mientras esté vigente y habilitada.';
        } elseif ($accion === 'cambiar_estado') {
            $id = filter_var($_POST['id_promocion'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]);
            if (!$id) throw new RuntimeException('La promoción seleccionada no es válida.');
            $stmt = $conn->prepare('UPDATE promociones SET activo = 1 - activo WHERE id_promocion = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $cambio = $stmt->affected_rows;
            $stmt->close();
            if ($cambio !== 1) throw new RuntimeException('Promoción no encontrada.');
            $mensaje = 'Estado de la promoción actualizado.';
        } else {
            throw new RuntimeException('Acción no reconocida.');
        }
    } catch (Throwable $e) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
        error_log('Administración de promociones: ' . $e->getMessage());
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar la promoción.';
    }
}

$productos = [];
$promociones = [];
try {
    $productos = $conn->query("
        SELECT p.id_producto, p.nombre, p.precio
        FROM productos p JOIN categoria_productos c ON p.id_categoria = c.id_categoria
        WHERE p.estado = 'activo' AND LOWER(c.nombre) <> 'servicios'
          AND (p.fecha_caducidad IS NULL OR p.fecha_caducidad >= CURDATE())
        ORDER BY p.nombre
    ")->fetch_all(MYSQLI_ASSOC);
    $promociones = $conn->query("
        SELECT pr.id_promocion, pr.nombre, pr.tipo_descuento, pr.valor_descuento,
               pr.fecha_inicio, pr.fecha_fin, pr.activo,
               COUNT(pp.id_producto) AS total_productos
        FROM promociones pr
        LEFT JOIN promocion_productos pp ON pp.id_promocion = pr.id_promocion
        GROUP BY pr.id_promocion, pr.nombre, pr.tipo_descuento, pr.valor_descuento,
                 pr.fecha_inicio, pr.fecha_fin, pr.activo
        ORDER BY pr.id_promocion DESC
    ")->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('Listado promociones: ' . $e->getMessage());
    $error = 'No se pudo cargar el listado de promociones.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Promociones - OdontoSmart</title>
  <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">
  <link rel="stylesheet" href="../../assets/css/sidebar.css">
  <style>
    .promo-grid {display:grid;grid-template-columns:minmax(320px,1fr) minmax(380px,1.3fr);gap:20px}
    .promo-form label {font-weight:600;font-size:13px;display:block;margin-bottom:5px}
    .promo-form input,.promo-form select,.promo-form textarea{width:100%;box-sizing:border-box;padding:10px;margin-bottom:13px;border:1px solid #cedfe5;border-radius:8px;background:#fff}
    .promo-form textarea{min-height:65px}
    .promo-form .checkbox-inline{display:flex;gap:9px;align-items:center;margin-bottom:15px}
    .promo-form .checkbox-inline input{width:auto;margin:0}
    .promo-products {max-height:230px;overflow:auto;border:1px solid #dce8ec;border-radius:9px;padding:12px;margin-bottom:14px}
    .promo-products label{display:flex;align-items:center;gap:9px;padding:7px;font-weight:400;cursor:pointer}
    .promo-products input{width:auto;margin:0}
    .promo-button{background:#267e8b;color:white;border:0;border-radius:7px;padding:10px 16px;cursor:pointer;font-weight:650}
    .promo-note{color:#607585;font-size:13px;line-height:1.5}
    .promo-message{padding:12px 14px;border-radius:8px;margin:14px 0;background:#e0f4e8;color:#1c6a41}
    .promo-error{background:#fff0f0;color:#9f3434}
    .promo-table-wrap{overflow-x:auto}
    .promo-table{width:100%;border-collapse:collapse;min-width:620px}
    .promo-table th,.promo-table td{text-align:left;padding:11px;border-bottom:1px solid #e5ebee;font-size:13px}
    .promo-table th{background:#eaf4f5;color:#31515b}
    .promo-pill{display:inline-block;border-radius:16px;padding:4px 9px;background:#edf1f3;color:#576e78}
    .promo-pill.live{background:#d8f2e3;color:#206d47}
    @media(max-width:1160px){.promo-grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
<?php include __DIR__ . '/../../views/sidebar.php'; ?>
<main class="content">
  <h1>Gestión de promociones</h1>
  <p class="promo-note">Creá campañas con descuentos por porcentaje o monto fijo. Solo el administrador puede modificarlas; el carrito aplica automáticamente las campañas vigentes.</p>
  <?php if ($mensaje): ?><p class="promo-message" role="status"><?= hPromo($mensaje) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="promo-message promo-error" role="alert"><?= hPromo($error) ?></p><?php endif; ?>
  <div class="promo-grid">
    <section class="seccion">
      <h2>Crear promoción</h2>
      <form method="post" class="promo-form">
        <input type="hidden" name="csrf_token" value="<?= hPromo(generate_csrf_token()) ?>">
        <input type="hidden" name="accion" value="crear">
        <label for="nombre">Nombre de la campaña *</label>
        <input id="nombre" type="text" maxlength="150" name="nombre" required placeholder="Ej.: Semana de la Salud">
        <label for="descripcion">Descripción</label>
        <textarea id="descripcion" maxlength="2000" name="descripcion" placeholder="Opcional"></textarea>
        <label for="tipo">Tipo de descuento *</label>
        <select id="tipo" name="tipo_descuento" required>
          <option value="porcentaje">Porcentaje (%)</option>
          <option value="monto_fijo">Monto fijo (₡ por unidad)</option>
        </select>
        <label for="valor">Valor del descuento *</label>
        <input id="valor" type="number" name="valor_descuento" min="0.01" step="0.01" required placeholder="10">
        <label for="inicio">Inicio de vigencia *</label>
        <input id="inicio" type="datetime-local" name="fecha_inicio" value="<?= hPromo(date('Y-m-d\TH:i',strtotime('-1 hour'))) ?>" required>
        <label for="fin">Fin de vigencia *</label>
        <input id="fin" type="datetime-local" name="fecha_fin" value="<?= hPromo(date('Y-m-d\TH:i',strtotime('+7 days'))) ?>" required>
        <label>Productos incluidos *</label>
        <div class="promo-products">
          <?php foreach ($productos as $p): ?>
          <label><input type="checkbox" name="productos[]" value="<?= (int)$p['id_producto'] ?>">
            <span><?= hPromo($p['nombre']) ?> — ₡<?= number_format((float)$p['precio'],2) ?></span>
          </label>
          <?php endforeach; ?>
          <?php if (!$productos): ?><p class="promo-note">No hay productos elegibles en el catálogo.</p><?php endif; ?>
        </div>
        <label class="checkbox-inline"><input type="checkbox" name="activo" checked> Habilitar campaña al guardarla</label>
        <button class="promo-button" type="submit">Crear promoción</button>
      </form>
    </section>
    <section class="seccion">
      <h2>Campañas registradas</h2>
      <div class="promo-table-wrap">
        <table class="promo-table">
          <thead><tr><th>Campaña</th><th>Descuento</th><th>Vigencia</th><th>Productos</th><th>Estado</th><th>Acción</th></tr></thead>
          <tbody>
          <?php foreach ($promociones as $promo): ?>
            <?php
              $habilitada = (int)$promo['activo'] === 1;
              $vigente = $habilitada && strtotime($promo['fecha_inicio']) <= time()
                && strtotime($promo['fecha_fin']) >= time();
            ?>
            <tr>
              <td><?= hPromo($promo['nombre']) ?> <small>#<?= (int)$promo['id_promocion'] ?></small></td>
              <td><?= number_format((float)$promo['valor_descuento'],2) ?><?= $promo['tipo_descuento']==='porcentaje' ? '%' : ' ₡' ?></td>
              <td><?= hPromo(date('d/m/Y H:i', strtotime($promo['fecha_inicio']))) ?>
                a <?= hPromo(date('d/m/Y H:i', strtotime($promo['fecha_fin']))) ?></td>
              <td><?= (int)$promo['total_productos'] ?></td>
              <td><span class="promo-pill <?= $vigente ? 'live' : '' ?>"><?= $vigente ? 'Vigente' : ($habilitada ? 'Fuera de vigencia' : 'Deshabilitada') ?></span></td>
              <td>
                <form method="post">
                  <input type="hidden" name="csrf_token" value="<?= hPromo(generate_csrf_token()) ?>">
                  <input type="hidden" name="accion" value="cambiar_estado">
                  <input type="hidden" name="id_promocion" value="<?= (int)$promo['id_promocion'] ?>">
                  <button class="promo-button" type="submit"><?= $habilitada ? 'Desactivar' : 'Habilitar' ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$promociones): ?><tr><td colspan="6">Aún no hay campañas registradas.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <p class="promo-note">Una campaña habilitada solo aplica durante su período de vigencia. Si hay varias promociones activas para un producto, el sistema prioriza la de mayor ID.</p>
    </section>
  </div>
</main>
</body>
</html>