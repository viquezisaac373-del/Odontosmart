<?php
// Bitácora de auditoría: consulta paginada y filtrada exclusiva para el administrador.
session_start();
if (!isset($_SESSION['user']['id_usuario']) ||
    ($_SESSION['user']['role'] ?? '') !== 'Administrador') {
    http_response_code(403);
    exit('Acceso exclusivo del administrador.');
}
require __DIR__ . '/../../config/conexion.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function auditEsc($valor): string {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$busqueda = isset($_GET['q']) && is_string($_GET['q'])
    ? mb_substr(trim($_GET['q']), 0, 100) : '';
$grupo = isset($_GET['grupo']) && is_string($_GET['grupo'])
    ? trim($_GET['grupo']) : '';
$grupos = [
    '' => 'Todos los eventos',
    'accesos' => 'Accesos y sesiones',
    'ventas' => 'Ventas y pagos',
    'citas' => 'Citas y atención',
    'inventario' => 'Inventario',
    'usuarios' => 'Usuarios',
    'promociones' => 'Promociones',
];
if (!array_key_exists($grupo, $grupos)) $grupo = '';
$pagina = isset($_GET['pagina']) && is_scalar($_GET['pagina'])
    ? (filter_var($_GET['pagina'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1)
    : 1;
$porPagina = 25;

$bitacoras = [];
$totalRegistros = 0;
$totalPaginas = 1;
$errorCarga = false;

try {
    // Opciones de filtro fijas: nunca se inserta SQL proveniente de GET.
    $filtros = [
        '' => '1=1',
        'accesos' => "(b.modulo = 'login' OR b.accion REGEXP 'LOGIN|LOGOUT|PASSWORD|RECOVERY')",
        'ventas' => "(b.modulo LIKE '%ventas%' OR b.accion REGEXP 'VENTA|SALES|CART|SERVICE_ERROR')",
        'citas' => "(b.modulo LIKE '%citas%' OR b.accion REGEXP 'cita|CITA|ATENCION|LLEGADA')",
        'inventario' => "(b.modulo LIKE '%inventario%' OR b.accion REGEXP 'Producto creado|PRODUCTO')",
        'usuarios' => "(b.modulo LIKE '%usuarios%' OR b.accion REGEXP 'USUARIO|Usuario|usuario')",
        'promociones' => "(b.modulo LIKE '%promociones%' OR b.accion LIKE 'PROMOCION%')",
    ];
    $where = "
        WHERE {$filtros[$grupo]}
          AND (? = '' OR (
               b.accion LIKE ? OR b.modulo LIKE ? OR b.detalles LIKE ?
               OR CONCAT_WS(' ',u.nombre,u.apellido1,u.apellido2) LIKE ?
          ))
    ";
    $como = '%' . $busqueda . '%';
    $count = $conn->prepare("
        SELECT COUNT(*) AS n
        FROM bitacoras b
        LEFT JOIN usuarios u ON u.id_usuario = b.id_usuario
        $where
    ");
    $count->bind_param('sssss', $busqueda, $como, $como, $como, $como);
    $count->execute();
    $totalRegistros = (int)$count->get_result()->fetch_assoc()['n'];
    $count->close();
    $totalPaginas = max(1, (int)ceil($totalRegistros / $porPagina));
    $pagina = min($pagina, $totalPaginas);
    $offset = ($pagina - 1) * $porPagina;

    $sql = "
        SELECT b.id_bitacora, b.fecha, b.accion, b.modulo,
               b.ip, b.detalles,
               COALESCE(NULLIF(TRIM(CONCAT_WS(' ',u.nombre,u.apellido1,u.apellido2)),''),'Sistema') AS usuario
        FROM bitacoras b
        LEFT JOIN usuarios u ON u.id_usuario = b.id_usuario
        $where
        ORDER BY b.fecha DESC, b.id_bitacora DESC
        LIMIT ? OFFSET ?
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        'sssssii',
        $busqueda, $como, $como, $como, $como, $porPagina, $offset
    );
    $stmt->execute();
    $bitacoras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Throwable $e) {
    $errorCarga = true;
    error_log('Error consultando bitácora: ' . $e->getMessage());
}
function auditPageLink(int $pagina, string $busqueda, string $grupo): string {
    return 'bitacora_sistema.php?' . http_build_query([
        'q' => $busqueda, 'grupo' => $grupo, 'pagina' => $pagina,
    ], '', '&', PHP_QUERY_RFC3986);
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bitácora del Sistema - OdontoSmart</title>
    <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">
    <link rel="stylesheet" href="../../assets/css/sidebar.css">
    <link rel="stylesheet" href="../../assets/css/bitacora_sistema.css">
</head>
<body>
<?php include '../../views/sidebar.php'; ?>
<main class="content">
    <header class="audit-header">
        <div>
            <h1>Bitácora del sistema</h1>
            <p>Consulta de eventos de acceso, ventas, citas, inventario y promociones.</p>
        </div>
        <span class="audit-count"><?= number_format($totalRegistros) ?> eventos encontrados</span>
    </header>
    <section class="seccion audit-section">
        <nav class="audit-tabs" aria-label="Filtrar bitácora por categoría">
            <?php foreach ($grupos as $claveGrupo => $nombreGrupo): ?>
                <a href="<?= auditEsc(auditPageLink(1, $busqueda, $claveGrupo)) ?>"
                   class="audit-tab <?= $grupo === $claveGrupo ? 'audit-tab-active' : '' ?>"
                   <?= $grupo === $claveGrupo ? 'aria-current="page"' : '' ?>>
                    <?= auditEsc($nombreGrupo) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <form action="bitacora_sistema.php" method="get" class="audit-filters">
            <input type="hidden" name="grupo" value="<?= auditEsc($grupo) ?>">
            <label>
                Buscar
                <input name="q" type="search" maxlength="100" value="<?= auditEsc($busqueda) ?>"
                       placeholder="Usuario, acción, módulo o detalle">
            </label>
            <div class="audit-filter-actions">
                <button type="submit" class="audit-btn">Filtrar</button>
                <a href="bitacora_sistema.php" class="audit-btn audit-clear">Limpiar</a>
            </div>
        </form>
        <?php if ($errorCarga): ?>
            <p class="audit-state" role="alert">No se pudo consultar la bitácora. Verificá la conexión y actualizá.</p>
        <?php elseif (!$bitacoras): ?>
            <p class="audit-state">No se encontraron eventos con los filtros seleccionados.</p>
        <?php else: ?>
            <div class="audit-table-scroll">
                <table class="audit-table">
                    <thead><tr>
                        <th>ID</th><th>Fecha y hora</th><th>Usuario</th><th>Acción</th>
                        <th>Módulo</th><th>IP</th><th>Detalles</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($bitacoras as $evento): ?>
                        <tr>
                            <td class="audit-numeric">#<?= (int)$evento['id_bitacora'] ?></td>
                            <td class="audit-date"><?= auditEsc($evento['fecha']) ?></td>
                            <td><?= auditEsc($evento['usuario']) ?></td>
                            <td><span class="audit-action"><?= auditEsc($evento['accion']) ?></span></td>
                            <td class="audit-module"><?= auditEsc($evento['modulo'] ?: '-') ?></td>
                            <td class="audit-ip"><?= auditEsc($evento['ip'] ?: '-') ?></td>
                            <td class="audit-details"><?= auditEsc($evento['detalles'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <nav class="audit-pagination" aria-label="Páginas de la bitácora">
                <span>Página <?= (int)$pagina ?> de <?= (int)$totalPaginas ?> · <?= (int)$porPagina ?> por página</span>
                <div>
                    <?php if ($pagina > 1): ?>
                        <a href="<?= auditEsc(auditPageLink($pagina - 1, $busqueda, $grupo)) ?>">Anterior</a>
                    <?php endif; ?>
                    <?php if ($pagina < $totalPaginas): ?>
                        <a href="<?= auditEsc(auditPageLink($pagina + 1, $busqueda, $grupo)) ?>">Siguiente</a>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
