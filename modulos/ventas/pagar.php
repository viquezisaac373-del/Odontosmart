<?php
// pagar.php - Página para que el usuario ingrese datos de tarjeta
session_start();

/* Validar rol permitido */
$rol = $_SESSION['user']['role'] ?? null;
$rolesPermitidos = ['Administrador','Cliente']; // ej.

if (!in_array($rol, $rolesPermitidos)) {
    // Aquí decides a dónde mandarlo: login, home o protegido.
    // Si quieres mandarlo al login:
    header('Location: ../../auth/iniciar_sesion.php?error=' . urlencode('Debes iniciar sesión o registrarte.'));
    exit;
}

$id_usuario = $_SESSION['user']['id_usuario']; // ID del usuario autenticado
$vistaModalPago = ($_GET['embed'] ?? '') === '1';
if ($vistaModalPago) {
    header('X-Frame-Options: SAMEORIGIN');
    header('Cache-Control: private, no-store, max-age=0');
}
require_once __DIR__ . '/../../config/csrf.php';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <meta charset="UTF-8">
    <title>Pago con tarjeta</title>

        <!-- FAVICON -->
    <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">

    <!-- ESTILOS CSS -->
    <link rel="stylesheet" href="../../assets/css/sidebar.css">
    <link rel="stylesheet" href="../../assets/css/pagar.css">
    <?php if ($vistaModalPago): ?>
    <style>
      body{background:#fff!important;margin:0!important}
      .content{margin:0!important;padding:0!important;max-width:none!important}
      .seccion{border:0!important;box-shadow:none!important;border-radius:0!important;
               padding:16px 20px 22px!important;max-width:none!important;width:100%!important}
      .seccion h1{font-size:23px!important;margin-top:0!important}
      .seccion input{max-width:100%;width:100%;box-sizing:border-box}
      .seccion button[type=submit]{width:100%;border-radius:9px}
    </style>
    <?php endif; ?>

</head>

<body>
    <?php if (!$vistaModalPago): ?>
        <?php include('../../views/sidebar.php'); ?>
    <?php endif; ?>

    <div class="content">

        <div class="seccion">
            <h1 style="color: #69B7BF;">Pago con tarjeta</h1>
            <p><strong>Pago simulado para demostración.</strong> No ingresés datos de una tarjeta bancaria real.</p>

            <form action="procesar_pago.php" method="POST" <?= $vistaModalPago ? 'target="_top"' : '' ?>>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <!-- Nombre del titular -->
                <div class="form-group">
                    <label class="required">Nombre en la tarjeta:</label>
                    <input
                        type="text"
                        name="nombre"
                        required
                        maxlength="50"
                        pattern="[A-Za-zÁÉÍÓÚáéíóúÑñ ]+"
                        title="Solo letras y espacios"
                    >
                </div>

                <!-- Número de tarjeta -->
                <div class="form-group">
                    <label class="required">Número de tarjeta:</label>
                    <input
                        type="text"
                        name="tarjeta"
                        required
                        inputmode="numeric"
                        pattern="[0-9]{16}"
                        maxlength="16"
                        minlength="16"
                        placeholder="16 dígitos"
                        title="Debe contener exactamente 16 números"
                    >
    
                </div>

                <!-- Fecha igual a inventario: YYYY-MM-DD -->
              <div class="form-group">
    <label class="required">Fecha de vencimiento:</label>
    <input type="month" name="vencimiento" required>
</div>

                <!-- CVV -->
                <div class="form-group">
                    <label class="required">CVV:</label>
                   <input
                        type="password"
                        name="cvv"
                        required
                        inputmode="numeric"
                        pattern="[0-9]{3}"
                        maxlength="3"
                        minlength="3"
                        placeholder="3 dígitos"
                        title="Debe contener 3 números"
                    >
                </div>

                <button type="submit">Procesar pago</button>
            </form>

            <?php if (!$vistaModalPago): ?>
                <a href="carrito.php">Volver al carrito</a>
            <?php endif; ?>
        </div>

    </div>

</body>
</html>
