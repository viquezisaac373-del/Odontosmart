<?php
session_start();
require_once __DIR__ . '/../config/csrf.php';
$avisoRecuperacion = $_SESSION['odonto_flash'] ?? null;
unset($_SESSION['odonto_flash']);
// Pantalla para que el usuario inicie el proceso de recuperación de contraseña
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recuperar contraseña</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="../assets/img/odonto1.png">

    <!-- Fuente Poppins -->
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins&display=swap"
        rel="stylesheet"
    >

    <!-- Bootstrap -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Estilos propios de esta página -->
    <link rel="stylesheet" href="../assets/css/olvidar_contrasena.css">
    <link rel="stylesheet" href="../assets/css/dialogos.css">
    <script src="../assets/js/dialogos.js" defer></script>
</head>

<body>

    <!-- Tarjeta con el formulario de recuperación -->
    <div class="card shadow">
        <h3 class="text-center mb-4 fw-bold">
            Recuperar contraseña
        </h3>

        <!-- Formulario -->
        <form method="POST" action="enviar_contrasena.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

            <div class="mb-3">
                <label for="email" class="form-label">
                    Correo electrónico
                </label>
                <input
                    type="email"
                    name="email"
                    id="email"
                    class="form-control"
                    required
                >
            </div>

            <button type="submit" class="btn btn-custom w-100">
                Enviar enlace de recuperación
            </button>

            <!-- Volver a inicio de sesión -->
            <a href="iniciar_sesion.php" class="btn btn-secondary w-100 mt-3">
                Volver
            </a>
        </form>
    </div>

<?php if (!empty($avisoRecuperacion) && is_array($avisoRecuperacion)): ?>
<script id="odonto-flash" type="application/json"><?=
    json_encode($avisoRecuperacion, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT |
        JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
?></script>
<?php endif; ?>
</body>
</html>
