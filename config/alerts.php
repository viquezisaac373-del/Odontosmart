<?php
/**
 * Mensajes de operación: al volver al formulario original, la alerta se muestra
 * en el modal de la aplicación y NO en una página PHP vacía.
 * El destino se limita a rutas internas de OdontoSmart para impedir open redirects.
 */
function stopWithAlert($msg, $title = 'Aviso', $icon = 'error', $redirect = null): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $mensaje = trim((string)$msg);
    $titulo = trim((string)$title);
    $tipo = in_array($icon, ['error', 'success', 'warning', 'info'], true) ? $icon : 'info';

    $_SESSION['odonto_flash'] = [
        'titulo' => mb_substr($titulo, 0, 90),
        'mensaje' => mb_substr($mensaje, 0, 450),
        'tipo' => $tipo,
    ];

    $hostActual = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
    $enlaces = [];
    if (is_string($redirect) && $redirect !== '') $enlaces[] = $redirect;
    if (isset($_SERVER['HTTP_REFERER'])) $enlaces[] = $_SERVER['HTTP_REFERER'];

    foreach ($enlaces as $enlace) {
        $url = parse_url($enlace);
        if ($url === false) continue;
        $host = strtolower((string)($url['host'] ?? $hostActual));
        $ruta = (string)($url['path'] ?? '');
        if ($host !== $hostActual || !str_starts_with($ruta, '/odontosmart/') ||
            isset($url['user']) || isset($url['pass'])) {
            continue;
        }
        // Evitar volver al mismo endpoint que procesa formularios.
        $actual = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        if ($ruta === $actual) continue;
        $destino = $ruta . (!empty($url['query']) ? '?' . $url['query'] : '');
        if (!headers_sent()) {
            header('Location: ' . $destino, true, 303);
            exit;
        }
    }

    // En ausencia de un referente seguro, mostrar una página de respaldo
    // consistente con los modales; al cerrar se vuelve al sistema.
    $destinoFallback = !empty($_SESSION['user']['id_usuario'])
        ? '/odontosmart/public/home.php'
        : '/odontosmart/auth/iniciar_sesion.php';
    $tituloSeguro = htmlspecialchars($titulo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mensajeSeguro = htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $destinoSeguro = htmlspecialchars($destinoFallback, ENT_QUOTES, 'UTF-8');

    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . $tituloSeguro . ' — OdontoSmart</title>';
    echo '<link rel="stylesheet" href="/odontosmart/assets/css/dialogos.css">';
    echo '<style>body{margin:0;min-height:100vh;background:linear-gradient(135deg,#e6f4f5,#f9fbfc);';
    echo 'display:grid;place-items:center;font-family:system-ui,sans-serif}';
    echo '.alert-fallback{width:min(90vw,440px);padding:28px;background:#fff;border-radius:16px;';
    echo 'box-shadow:0 18px 60px #13394922;color:#274653;position:relative}';
    echo '.alert-fallback a{position:absolute;right:18px;top:12px;font-size:28px;';
    echo 'color:#67818a;text-decoration:none}.alert-fallback p{line-height:1.6;color:#59707d}</style>';
    echo '</head><body><section class="alert-fallback" role="alertdialog" aria-modal="true">';
    echo '<a href="' . $destinoSeguro . '" aria-label="Cerrar aviso">×</a>';
    echo '<h1>' . $tituloSeguro . '</h1><p>' . $mensajeSeguro . '</p>';
    echo '</section></body></html>';
    exit;
}
