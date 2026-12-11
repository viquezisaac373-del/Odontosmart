<?php
// sidebar.php
// Menú lateral del sistema.
// Muestra opciones según el rol y permisos del usuario autenticado.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verificar que exista sesión de usuario
if (!isset($_SESSION['user'])) {
    header('Location: ../auth/iniciar_sesion.php?error=' . urlencode('Debes iniciar sesión.'));
    exit;
}

// Rol del usuario
$rol = $_SESSION['user']['role'] ?? null;

// Roles válidos del sistema
$rolesPermitidos = ['Administrador', 'Médico', 'Cliente', 'Recepcionista'];

if (!in_array($rol, $rolesPermitidos, true)) {
    header('Location: ../auth/iniciar_sesion.php?error=' . urlencode('Acceso no autorizado.'));
    exit;
}

// Permisos asignados al usuario
$permisos = $_SESSION['user']['permisos'] ?? [];

// Permisos definidos por rol
$permisosPorRol = [
    'Cliente' => [
        'ver_info_clinica',
        'ver_servicios',
        'agendar_cita',
        'ir_a_pagar',
    ],
    'Administrador' => [
        'ver_info_clinica',
        'ver_servicios',
        'ir_a_pagar',
        'ver_inventario',
        'control_inventario',
        'gestion_usuarios',
        'ver_historial_ventas',
        'gestion_citas',
        'bitacora_sistema',
    ],
    'Médico' => [
        'ver_info_clinica',
        'ver_inventario',
        'control_inventario',
        'gestion_citas',
    ],
    'Recepcionista' => [
        'ver_info_clinica',
        'ver_inventario',
        'control_inventario',
        'ver_historial_ventas',
        'gestion_citas',
    ],
];

// Si el rol tiene permisos definidos, se usan estos
if (isset($permisosPorRol[$rol])) {
    $permisos = $permisosPorRol[$rol];
}

// Verifica si el usuario tiene un permiso específico
function tienePermiso(string $permiso, array $permisos): bool {
    return in_array($permiso, $permisos, true);
}
// Iconos SVG locales (sin emojis ni bibliotecas externas).
function iconoMenu(string $clave): string {
    $iconos = [
        'inicio' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-9h.01"/>',
        'productos' => '<path d="m12 2 9 5-9 5-9-5zM3 7v10l9 5 9-5V7M12 12v10"/>',
        'servicios' => '<path d="M8 3v4a4 4 0 0 0 8 0V3M6 3h4m4 0h4M12 11v3a5 5 0 0 0 10 0v-1"/><circle cx="22" cy="11" r="2"/>',
        'citas' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 5 2 2 4-4"/>',
        'carrito' => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M2 3h2l3 14h13l2-10H5"/>',
        'inventario' => '<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M3 11h18M8 3h8l2 4"/>',
        'control' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3.5h6M9 10h6m-6 4h6m-6 4h3"/>',
        'usuarios' => '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M17 5a3 3 0 0 1 0 6m4 9v-2a6 6 0 0 0-4-5.6"/>',
        'ventas' => '<path d="M4 20V4M4 20h17M8 16l4-5 3 2 5-7"/>',
        'compras' => '<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M8 9h8m-8 4h8m-8 4h5"/>',
        'promos' => '<path d="M3 11V4a1 1 0 0 1 1-1h7l10 10-8 8L3 11z"/><circle cx="8" cy="8" r="1.5"/>',
        'compras' => '<path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM9 8h6m-6 4h6"/>',
        'promociones' => '<path d="M20 12l-8 8-9-9V4h7z"/><circle cx="7.5" cy="8" r="1"/>',
        'gestion' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m6 5h4m-4 3h7"/>',
        'bitacora' => '<path d="M6 3h12a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm2 5h8m-8 4h8m-8 4h5"/>',
        'salir' => '<path d="M10 17l5-5-5-5m5 5H3m8-9h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-8"/>',
    ];
    return '<svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ($iconos[$clave] ?? $iconos['info']) . '</svg>';
}
function enlaceMenu(string $ruta, string $etiqueta, string $icono): void {
    $actual = parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) === $ruta;
    echo '<a class="nav-item' . ($actual ? ' active' : '') . '" href="' .
        htmlspecialchars($ruta, ENT_QUOTES, 'UTF-8') . '"' .
        ($actual ? ' aria-current="page"' : '') . '>' .
        iconoMenu($icono) . '<span class="nav-label">' .
        htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') . '</span></a>';
}
?>

<link rel="stylesheet" href="/odontosmart/assets/css/modern.css">
<link rel="stylesheet" href="/odontosmart/assets/css/dialogos.css">
<div class="sidebar" aria-label="Navegación principal">
    <div class="sidebar-brand">
        <img src="/odontosmart/assets/img/odonto1.png" class="logo-sidebar" alt="Logo OdontoSmart">
        <div class="brand-words"><strong>OdontoSmart</strong><small>Clínica Dental</small></div>
    </div>
    <nav aria-label="Menú principal">
        <?php enlaceMenu('/odontosmart/public/home.php', 'Inicio', 'inicio'); ?>
        <?php if (tienePermiso('ver_info_clinica', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/public/info_clinica.php', 'Sobre nosotros', 'info'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('ver_servicios', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/ventas/productos.php', 'Productos', 'productos'); ?>
            <?php enlaceMenu('/odontosmart/modulos/ventas/servicios.php', 'Servicios', 'servicios'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('agendar_cita', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/citas/agendar_cita.php', 'Agendar cita', 'citas'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('ir_a_pagar', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/ventas/carrito.php', 'Ver carrito', 'carrito'); ?>
        <?php endif; ?>
        <?php if ($rol === 'Cliente'): ?>
            <?php enlaceMenu('/odontosmart/modulos/ventas/mis_compras.php', 'Mis compras', 'compras'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('ver_inventario', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/inventario/total_inventario.php', 'Inventario', 'inventario'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('control_inventario', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/inventario/inventario.php', 'Control de inventario', 'control'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('gestion_usuarios', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/usuarios/gestion_usuarios.php', 'Gestión de usuarios', 'usuarios'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('ver_historial_ventas', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/ventas/historial_ventas.php', 'Historial de ventas', 'ventas'); ?>
        <?php endif; ?>
        <?php if ($rol === 'Administrador'): ?>
            <?php enlaceMenu('/odontosmart/modulos/ventas/gestion_promociones.php', 'Promociones', 'promociones'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('gestion_citas', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/citas/gestion_citas.php', 'Gestión de citas', 'gestion'); ?>
        <?php endif; ?>
        <?php if (tienePermiso('bitacora_sistema', $permisos)): ?>
            <?php enlaceMenu('/odontosmart/modulos/bitacora/bitacora_sistema.php', 'Bitácora del sistema', 'bitacora'); ?>
        <?php endif; ?>
    </nav>
    <a href="/odontosmart/auth/cerrar_sesion.php" class="btn-logout">
        <?php echo iconoMenu('salir'); ?><span class="nav-label">Cerrar sesión</span>
    </a>
</div>
<?php
// Mostrar en la vista de origen los mensajes de operaciones POST (sin páginas intermedias).
if (!empty($_SESSION['odonto_flash']) && is_array($_SESSION['odonto_flash'])):
    $odontoFlash = $_SESSION['odonto_flash'];
    unset($_SESSION['odonto_flash']);
?>
<script id="odonto-flash" type="application/json"><?=
    json_encode($odontoFlash, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS |
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
?></script>
<?php endif; ?>
<script src="/odontosmart/assets/js/dialogos.js" defer></script>

