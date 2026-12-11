<?php
/*
  autenticar.php
 
  Script de autenticación de usuarios para el sistema OdontoSmart.
 
  Responsabilidades:
   - Validar que la solicitud provenga de un formulario (método POST).
   - Verificar el token CSRF para evitar ataques de falsificación de petición.
   - Consultar la tabla `usuarios` y obtener datos del usuario + rol.
   - Validar la contraseña usando password_verify().
   - Cargar los permisos asociados al rol desde `permisos` y `rol_permisos`.
   - Iniciar sesión y almacenar los datos relevantes en $_SESSION['user'].
   - Registrar en la tabla `bitacoras` los intentos de login.
   - Redirigir al panel principal (../public/home.php) tras login exitoso.
 */

session_start(); // Inicia la sesión para manejar variables de usuario

// Importa la conexión a la base de datos y funciones de protección CSRF
include('../config/conexion.php');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); 

require '../config/csrf.php';

// Datos comunes para la bitácora (los vamos a usar varias veces)
$ip         = $_SERVER['REMOTE_ADDR']     ?? null;
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

try {
/*
  1) Verifica que la solicitud sea POST y que el token CSRF sea válido.
     Si no lo es, registramos el intento y devolvemos error.
*/
if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !validate_csrf_token($_POST['csrf_token'] ?? '')
) {
    // Bitácora: intento inválido (método o CSRF)
    $id_usuario = null;
    $accion     = 'LOGIN_INVALID';
    $modulo     = 'login';
    $detalles   = 'Intento de acceso no permitido o token CSRF inválido.';

    $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
    $stmtLog->bind_param(
        "isssss",
        $id_usuario,
        $accion,
        $modulo,
        $ip,
        $user_agent,
        $detalles
    );
    $stmtLog->execute();
    $stmtLog->close();

    // Redirige de vuelta al login con mensaje de error
    header('Location: iniciar_sesion.php?error=' . urlencode('Acceso no permitido.'));
    exit;
}

// Limitar intentos fallidos desde la misma IP (defensa básica para esta app).
// En despliegue público también debe existir limitación en Apache/WAF.
$stmtRate = $conn->prepare("
    SELECT COUNT(*) AS intentos
    FROM bitacoras
    WHERE ip = ?
      AND accion IN ('LOGIN_FAIL', 'LOGIN_INVALID')
      AND fecha >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
");
$stmtRate->bind_param('s', $ip);
$stmtRate->execute();
$rate = $stmtRate->get_result()->fetch_assoc();
$stmtRate->close();
if ((int)($rate['intentos'] ?? 0) >= 15) {
    header('Location: iniciar_sesion.php?error=' . urlencode('Demasiados intentos. Inténtelo nuevamente más tarde.'));
    exit;
}

// Obtiene y limpia los datos del formulario
$email    = trim($_POST['email']    ?? '');
$password =       $_POST['password'] ?? '';

// Verifica que ambos campos estén completados
if ($email === '' || $password === '') {

    // Bitácora: campos vacíos
    $id_usuario = null;
    $accion     = 'LOGIN_FAIL';
    $modulo     = 'login';
    $detalles   = 'Intento de inicio de sesión con campos incompletos.';

    $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
    $stmtLog->bind_param(
        "isssss",
        $id_usuario,
        $accion,
        $modulo,
        $ip,
        $user_agent,
        $detalles
    );
    $stmtLog->execute();
    $stmtLog->close();

    // Si faltan datos, redirige al formulario de inicio de sesión con mensaje
    header('Location: iniciar_sesion.php?error=' . urlencode('Correo y contraseña son obligatorios.'));
    exit;
}

/*
  Consulta de la tabla usuarios para obtener:
   - id_usuario
    - nombre
    - apellido1
    - apellido2
   - email
   - password (hash)
   - id_rol
   - nombre del rol (alias: rol)
 
  Se hace JOIN con la tabla roles para obtener el nombre del rol.
*/
$sql = "SELECT u.id_usuario, u.nombre, u.apellido1, u.apellido2, u.email, u.password, u.id_rol, r.nombre AS rol
        FROM usuarios u
        JOIN roles r ON u.id_rol = r.id_rol
        WHERE u.email = ?";

// Prepara y ejecuta la consulta
$stmt = $conn->prepare($sql);        // Crea la consulta preparada a partir de la sentencia SQL
$stmt->bind_param("s", $email);      // Asocia el valor de $email al parámetro de la consulta
$stmt->execute();                    // Ejecuta la consulta preparada
$result = $stmt->get_result();       // Obtiene el resultado en un objeto mysqli_result

// Si no se encuentra el usuario, redirige con error genérico
if ($result->num_rows === 0) {

    // Bitácora: usuario no existe
    $id_usuario = null;
    $accion     = 'LOGIN_FAIL';
    $modulo     = 'login';
    $detalles   = 'Intento de inicio de sesión con correo no registrado: ' . $email;

    $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
    $stmtLog->bind_param(
        "isssss",
        $id_usuario,
        $accion,
        $modulo,
        $ip,
        $user_agent,
        $detalles
    );
    $stmtLog->execute();
    $stmtLog->close();

    header('Location: iniciar_sesion.php?error=' . urlencode('Correo o contraseña incorrectos.'));
    exit;
}

// Obtiene los datos del usuario como un array asociativo
$user = $result->fetch_assoc(); // Claves = nombres de columnas (id_usuario, nombre_completo, etc.)
$stmt->close();

// Verifica que la contraseña ingresada coincida con el hash almacenado en BD
if (!password_verify($password, $user['password'])) {

    // Bitácora: contraseña incorrecta
    $id_usuario = $user['id_usuario']; // aquí sí sabemos quién es el usuario
    $accion     = 'LOGIN_FAIL';
    $modulo     = 'login';
    $detalles   = 'Intento de inicio de sesión con contraseña incorrecta.';

    $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
    $stmtLog->bind_param(
        "isssss",
        $id_usuario,
        $accion,
        $modulo,
        $ip,
        $user_agent,
        $detalles
    );
    $stmtLog->execute();
    $stmtLog->close();

    header('Location: iniciar_sesion.php?error=' . urlencode('Usuario o contraseña incorrectos.'));
    exit;
}

/*
  Carga de permisos según rol
  
  Se consultan las tablas:
   - permisos (p)
   - rol_permisos (rp)
  para obtener la lista de nombres de permisos asociados al rol del usuario.
 */
$permisos = [];
    
$stmtPerm = $conn->prepare("
    SELECT p.nombre
    FROM permisos p
    INNER JOIN rol_permisos rp ON p.id_permiso = rp.id_permiso
    WHERE rp.id_rol = ?
");
$stmtPerm->bind_param("i", $user['id_rol']);
$stmtPerm->execute();
$resPerm = $stmtPerm->get_result();

while ($row = $resPerm->fetch_assoc()) {
    $permisos[] = $row['nombre']; // Se almacena el nombre del permiso en el arreglo
}

$stmtPerm->close();

/*
  Regeneración del ID de sesión
  
  Por seguridad, se genera un nuevo ID de sesión después de un login exitoso
  para evitar ataques de fijación de sesión.
 */
session_regenerate_id(true); // true = borra la sesión anterior en el servidor

/*
  Guardar datos del usuario en la sesión
 */
// Construye nombre completo a partir de los campos separados (compatibilidad con el resto del código)
$nombre_completo = trim(($user['nombre'] ?? '') . ' ' . ($user['apellido1'] ?? '') . ' ' . ($user['apellido2'] ?? ''));

$_SESSION['user'] = [
    'id_usuario'      => $user['id_usuario'],
    'nombre_completo' => $nombre_completo,
    'nombre'          => $user['nombre'] ?? '',
    'apellido1'       => $user['apellido1'] ?? '',
    'apellido2'       => $user['apellido2'] ?? '',
    'email'           => $user['email'],
    'role'            => $user['rol'],      // Cliente, Administrador, Médico, Recepcionista
    'id_rol'          => $user['id_rol'],
    'permisos'        => $permisos 
];

/*
  Bitácora: LOGIN exitoso
*/
$id_usuario = $user['id_usuario'];
$accion     = 'LOGIN';
$modulo     = 'login';
$detalles   = 'Inicio de sesión correcto.';

$stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
$stmtLog->bind_param(
    "isssss",
    $id_usuario,
    $accion,
    $modulo,
    $ip,
    $user_agent,
    $detalles
);
$stmtLog->execute();
$stmtLog->close();

// Cierra la conexión a la base de datos antes de redirigir
$conn->close();

// Redirige al home principal tras inicio de sesión exitoso
header('Location: ../public/home.php');
exit;
} catch (Throwable $e) {
    // Intentar rollback si hay transacción activa
    try {
        if (isset($conn) && $conn instanceof mysqli && method_exists($conn, 'in_transaction') && $conn->in_transaction()) {
            try { $conn->rollback(); } catch (Throwable $__ignore) {}
        }
    } catch (Throwable $__ignored) {}

    // Preparar datos de bitácora
    $id_usuario_log = null;
    $accion = 'LOGIN_ERROR';
    $modulo = 'login';
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';
    $detalles = 'Error de autenticación: ' . $e->getMessage();

    // Registrar en bitácora usando conexión limpia, protegida en su propio try
    try {
        if (isset($conn)) { @$conn->close(); }
        include_once __DIR__ . '/../config/conexion.php';

        $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
        if ($stmtLog) {
            $stmtLog->bind_param("isssss", $id_usuario_log, $accion, $modulo, $ip, $user_agent, $detalles);
            $stmtLog->execute();
            $stmtLog->close();
        }
        if (isset($conn)) { @$conn->close(); }
    } catch (Throwable $logError) {
        error_log("Fallo al escribir en bitácora (login): " . $logError->getMessage());
    }

    header('Location: iniciar_sesion.php?error=' . urlencode('Ocurrió un error inesperado. Intente de nuevo.'));
    exit;
}