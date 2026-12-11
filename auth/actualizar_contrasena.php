<?php
// Actualización segura de contraseña mediante token de recuperación de un solo uso.
declare(strict_types=1);
session_start();
require __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/alerts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !validate_csrf_token($_POST['csrf_token'] ?? '') ||
    !isset($_POST['token'], $_POST['new_password']) ||
    !is_string($_POST['token']) || !is_string($_POST['new_password'])) {
    http_response_code(403);
    stopWithAlert('La solicitud de recuperación no es válida.', 'Recuperación', 'error');
}
$token = $_POST['token'];
$password = $_POST['new_password'];
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    stopWithAlert('El enlace de recuperación es inválido.', 'Recuperación', 'error');
}
if (!preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&#._\-])[A-Za-z\d@$!%*?&#._\-]{8,}$/', $password)) {
    stopWithAlert('La nueva contraseña debe tener ocho caracteres, una mayúscula, un número y un carácter especial.',
        'Contraseña inválida', 'warning');
}

$transaccion = false;
try {
    // El token se bloquea hasta actualizar y eliminar; impide su uso simultáneo.
    $conn->begin_transaction();
    $transaccion = true;
    $stmt = $conn->prepare("
        SELECT rc.id_usuario
        FROM restablecer_contrasenas rc
        INNER JOIN usuarios u ON u.id_usuario = rc.id_usuario
        WHERE rc.token = ? AND rc.expira > NOW()
        LIMIT 1 FOR UPDATE
    ");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) {
        throw new DomainException('El enlace de recuperación venció o ya fue utilizado.');
    }

    $idUsuario = (int)$fila['id_usuario'];
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('UPDATE usuarios SET password = ? WHERE id_usuario = ?');
    $stmt->bind_param('si', $hash, $idUsuario);
    $stmt->execute();
    $stmt->close();

    // Eliminar todos los tokens pendientes de esa cuenta.
    $stmt = $conn->prepare('DELETE FROM restablecer_contrasenas WHERE id_usuario = ?');
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    $transaccion = false;

    // La bitácora no puede revertir ni aparentar un fallo tras el commit.
    try {
        $accion = 'PASSWORD_RESET';
        $modulo = 'login';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $detalles = 'Contraseña restablecida mediante token de un solo uso.';
        $stmtLog = $conn->prepare('CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)');
        $stmtLog->bind_param('isssss', $idUsuario, $accion, $modulo, $ip, $ua, $detalles);
        $stmtLog->execute();
        $stmtLog->close();
    } catch (Throwable $e) {
        error_log('Error al auditar recuperación: ' . $e->getMessage());
    }
    // La contraseña cambió; cerrar la sesión actual para exigir autenticación
    // con la clave nueva y evitar reutilizar un token de sesión anterior.
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: iniciar_sesion.php?reset=1', true, 303);
    exit;
} catch (DomainException $e) {
    if ($transaccion) $conn->rollback();
    stopWithAlert($e->getMessage(), 'Recuperación', 'warning');
} catch (Throwable $e) {
    if ($transaccion) $conn->rollback();
    error_log('Fallo al restablecer contraseña: ' . $e->getMessage());
    stopWithAlert('No se pudo actualizar la contraseña. Intentá nuevamente.', 'Recuperación', 'error');
}
