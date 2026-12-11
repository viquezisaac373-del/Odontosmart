<?php

// Formulario para que el usuario inicie sesión

session_start();
require '../config/csrf.php';

$csrf_token = generate_csrf_token();

// Mensajes de autenticación en el modal local; nunca ejecutar HTML recibido por GET.
$mensajeLogin = null;
if (!empty($_SESSION['odonto_flash']) && is_array($_SESSION['odonto_flash'])) {
    $mensajeLogin = $_SESSION['odonto_flash'];
    unset($_SESSION['odonto_flash']);
} elseif (isset($_GET['error']) && is_string($_GET['error'])) {
    $mensajeLogin = ['titulo' => 'Inicio de sesión', 'mensaje' => mb_substr($_GET['error'], 0, 280), 'tipo' => 'error'];
} elseif (isset($_GET['info']) && is_string($_GET['info'])) {
    $mensajeLogin = ['titulo' => 'Aviso', 'mensaje' => mb_substr($_GET['info'], 0, 280), 'tipo' => 'success'];
} elseif (($_GET['reset'] ?? '') === '1') {
    $mensajeLogin = ['titulo' => 'Contraseña actualizada', 'mensaje' => 'Ya podés iniciar sesión con tu nueva contraseña.', 'tipo' => 'success'];
}

// Si ya hay sesión activa, redirige a la vista protegida
if (!empty($_SESSION['user'])) {
    header('Location: protegido.php');
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión - OdontoSmart</title>

    <link rel="icon" type="image/png" href="../assets/img/odonto1.png">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Fuente -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Estilos de esta página -->
    <link rel="stylesheet" href="../assets/css/iniciar_sesion.css">
    <link rel="stylesheet" href="../assets/css/dialogos.css">
    <script src="../assets/js/dialogos.js" defer></script>
</head>

<body class="login-page">

    <!-- Logo decorativo -->
    <img src="../assets/img/odonto.png" class="logo-fixed" alt="OdontoSmart">

    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
        <div class="row w-100 justify-content-center">
            <div class="col-12 col-sm-10 col-md-8 col-lg-6 col-xl-4">

                <div class="card shadow p-3 p-sm-4">
                    <h2 class="text-center mb-4 fs-3"><strong>Iniciar sesión</strong></h2>

                    <noscript><p class="alert alert-warning">Activá JavaScript para visualizar los avisos del sistema.</p></noscript>

                    <!-- Formulario (igual que antes) -->
                    <form method="POST" action="autenticar.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email" class="form-control form-control-lg"
                                   required autocomplete="username">
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Contraseña</label>
                            <input type="password" id="password" name="password" class="form-control form-control-lg"
                                   required autocomplete="current-password">
                        </div>

                        <button type="submit" class="btn btn-success btn-lg w-100">
                            <strong>Iniciar sesión</strong>
                        </button>
                    </form>

                    <!-- Enlaces -->
                    <div class="text-center mt-3">
                        <a href="../modulos/usuarios/crear_usuarios.php">Crear cuenta</a><br>
                        <a href="olvidar_contrasena.php">¿Olvidaste tu contraseña?</a>
                    </div>

                    <div class="mt-3">
                        <a href="../index.php" class="btn btn-success btn-sm">Inicio</a>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <?php if ($mensajeLogin): ?>
        <script id="odonto-flash" type="application/json"><?=
            json_encode($mensajeLogin, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT |
                JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
        ?></script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
