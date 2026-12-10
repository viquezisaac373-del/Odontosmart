<?php
session_start();

$rol = $_SESSION['user']['role'] ?? null;
$rolesPermitidos = ['Cliente','Administrador']; // ej.
 
if (!in_array($rol, $rolesPermitidos)) {
    // Aquí decides a dónde mandarlo: login, home o protegido.
    // Si quieres mandarlo al login:
    header('Location: ../../auth/iniciar_sesion.php?error=' . urlencode('Debes iniciar sesión o registrarte.'));
    exit;
}

// Funciona para asegurar que solo usuarios logueados puedan acceder a esta página.
if (!isset($_SESSION['user'])) {
    header('Location: /odontosmart/auth/iniciar_sesion.php?error=Acceso no autorizado');
    exit;
}

//Se incluye la conexion con la base de datos. 
require_once '../../config/conexion.php';
require_once __DIR__ . '/../../config/alerts.php';
require_once __DIR__ . '/../../config/csrf.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    !validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Solicitud inválida. Actualice la página.');
}


$mensaje_error = '';
$mensaje_ok    = '';

$idUsuarioSesion = intval($_SESSION['user']['id_usuario'] ?? 0);

if ($idUsuarioSesion <= 0) {
    stopWithAlert('No se pudo obtener el ID del usuario desde la sesión.', 'Usuario no identificado', 'error');
}

// Buscar el usuario asociado a ese usuario
$sqlCli = "SELECT id_usuario FROM usuarios WHERE id_usuario = ?";
$stmtCli = $conn->prepare($sqlCli);

if (!$stmtCli) {
    stopWithAlert('Error al preparar la consulta de usuario.', 'Error en consulta', 'error');
}

//Asigna los paramentros que son los datos que se van a buscar en la base de datos.
$stmtCli->bind_param("i", $idUsuarioSesion);
$stmtCli->execute();
$resCli = $stmtCli->get_result()->fetch_assoc();
$stmtCli->close();

//Verifica que el usuario tenga un usuario asociado.
if (!$resCli) {
    stopWithAlert('Este usuario no está registrado como usuario. Por favor complete su registro como usuario.', 'Usuario no registrado', 'warning');
}

//Obtiene el id del usuario.
$id_usuario = intval($resCli['id_usuario']);

if ($id_usuario <= 0) {
    stopWithAlert('ID de usuario inválido.', 'ID inválido', 'error');
}

//Obtener el id_cliente para el usuario logueado
$sqlCli2 = "SELECT id_cliente 
            FROM clientes 
            WHERE id_usuario = ?";

$stmtCli2 = $conn->prepare($sqlCli2);

if (!$stmtCli2) {
    stopWithAlert('Error al preparar la consulta de cliente.', 'Error en consulta', 'error');
}

$stmtCli2->bind_param("i", $id_usuario);
$stmtCli2->execute();
$resCli2 = $stmtCli2->get_result()->fetch_assoc();
$stmtCli2->close();

if (!$resCli2) {
    stopWithAlert('Este usuario no está registrado como cliente. Por favor complete su registro como cliente.', 'Cliente no registrado', 'warning');
}

$id_cliente = intval($resCli2['id_cliente']);

if ($id_cliente <= 0) {
    stopWithAlert('ID de cliente inválido.', 'ID inválido', 'error');
}


//Cancelar la cita: por medio de un get permite que el usuario pueda cancelar una cita agendada.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cancelar') {
    $id_cita_cancelar = intval($_POST['id_cita'] ?? 0);

    if ($id_cita_cancelar > 0) {
        $sqlCancel = "UPDATE citas 
                      SET estado = 'cancelada'
                      WHERE id_cita = ?
                        AND id_cliente = ?
                        AND estado IN ('pendiente', 'confirmada')";

        $stmtCancel = $conn->prepare($sqlCancel);

        if ($stmtCancel) {
            $stmtCancel->bind_param("ii", $id_cita_cancelar, $id_cliente);
            $stmtCancel->execute();

            if ($stmtCancel->affected_rows > 0) {
                $mensaje_ok = 'La cita se canceló correctamente. 
                Puede agendar otra cita volviendo a la opción "Agendar cita".';
                

             // Redirigir para limpiar la URL y evitar que siga con ?accion=cancelar
             header('Location: agendar_cita.php?info=' . urlencode($mensaje_ok));
              exit;
            } else {
                $mensaje_error = 'No se pudo cancelar la cita. 
                Verifique que la cita exista y pertenezca a su usuario.';
            }

            $stmtCancel->close();
        } else {
            $mensaje_error = 'Error al preparar la cancelación de la cita.';
        }
    } else {
        $mensaje_error = 'Cita inválida para cancelar.';
    }
}

// Obtener la lista de odontólogos disponibles: Se utiliza para obtener la lista de los odontolodos que estan registrados en la base de datos.
$odontologos = [];

//Se realiza la consulta para obtener solo los odontólogos ACTIVOS.
$sqlOd = "SELECT o.id_odontologo, CONCAT(u.nombre, ' ', COALESCE(u.apellido1, ''), ' ', COALESCE(u.apellido2, '')) AS nombre_completo
          FROM odontologos o
          INNER JOIN usuarios u ON o.id_usuario = u.id_usuario
          WHERE o.estado = 'ACTIVO'";


//Se ejecuta la consulta para obtener los odontologos.
if ($resOd = $conn->query($sqlOd)) {
    while ($row = $resOd->fetch_assoc()) {
        $odontologos[] = $row;
    }
    $resOd->free();
}

//Formulario para procesar la cita: Procesa el formulario cuando se envia una solicitud de agendar cita por el metodo POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['accion'])) {
    try { 
        $fecha         = trim($_POST['fecha_cita'] ?? '');
        $hora          = trim($_POST['hora_cita'] ?? '');
        $motivo        = trim($_POST['motivo'] ?? '');
        $id_odontologo = intval($_POST['id_odontologo'] ?? 0);

        //Funcion para que el usuario solo agende citas en los dias habilitados de lunes a sabado.  
        if ($fecha === '' || $hora === '') {
            $mensaje_error = 'Seleccione una fecha y una hora.';
        } elseif ($id_odontologo <= 0) {
            $mensaje_error = 'Seleccione a uno de nuestros odontólogos disponibles para su cita.';
        } else {
            // Validación de la hora que selecciona el usuario. 
            $partesHora = explode(':', $hora);
            $h = isset($partesHora[0]) ? intval($partesHora[0]) : -1;
            $m = isset($partesHora[1]) ? intval($partesHora[1]) : -1;

            // Solo permite al usuario elegir citas en el tiempo definido con intervalos de 30 minutos.
            if ($h < 8 || $h > 16 || !in_array($m, [0, 30], true) || ($h == 16 && $m != 0)) {
                $mensaje_error = 'La hora seleccionada no es válida. Nuestro horario de atencion es de 8:00 a.m. a 4:00 p.m..';
            } else {
                // Combina la fecha y hora
                $fecha_cita = $fecha . ' ' . $hora . ':00';

                //No permite que el usuario agende citas en fechas pasadas.
                if (strtotime($fecha_cita) <= time()) {
                    $mensaje_error = 'Su cita no puede ser agendada en una fecha pasada, por favor seleccione otra fecha.';
                } else {
                    //Los domingos no se permiten agendar citas.
                    $diaSemana = date('w', strtotime($fecha)); // 0 = domingo, 1 = lunes...

                    if ($diaSemana == 0) {
                        $mensaje_error = 'Las citas solo se pueden agendar de lunes a sábado. Por favor seleccione otra fecha.';
                    }
                }
            }
        }

        //Control de errores, si no hay errores entonces se procede a guardar la cita en la base de datos.
        if ($mensaje_error === '') {

            //Verifica que no exista otra cita agendada en esa misma fecha y hora.
            $sqlCheck = "SELECT COUNT(*) AS total
                         FROM citas
                         WHERE fecha_cita = ?
                           AND id_odontologo = ?
                           AND estado <> 'cancelada'";

            //Prepara y ejecuta la consulta para verificar la disponibilidad de la cita. 
            $stmt = $conn->prepare($sqlCheck);
            if ($stmt) {
                $stmt->bind_param("si", $fecha_cita, $id_odontologo);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($res['total'] > 0) {
                    $mensaje_error = 'La fecha y hora seleccionadas ya están ocupadas. Por favor, elija otro horario.';
                } else {

                    // Llamar SP que inserta la cita y registra en bitácora
                    $stmt2 = $conn->prepare("CALL sp_citas_crear(?,?,?,?,?,?,?,?, @resultado)");

                    if ($stmt2) {
                        $ip_usuario  = $_SERVER['REMOTE_ADDR']      ?? 'DESCONOCIDA';
                        $modulo      = 'agendar_cita';
                        $user_agent  = $_SERVER['HTTP_USER_AGENT'] ?? '';

                        // iississs = int, int, string, string, int, string, string, string
                        $stmt2->bind_param(
                            "iississs",
                            $id_cliente,        // i
                            $id_odontologo,     // i
                            $fecha_cita,        // s
                            $motivo,            // s
                            $idUsuarioSesion,   // i
                            $ip_usuario,        // s
                            $modulo,            // s
                            $user_agent         // s
                        );

                        if ($stmt2->execute()) {
                            $stmt2->close();
                            $conn->next_result();

                            $res = $conn->query("SELECT @resultado AS res");
                            $row = $res->fetch_assoc();
                            $resultado_sp = $row['res'] ?? null;

                            if ($resultado_sp === 'OK') {
                                $mensaje_ok = "Su cita se agendó correctamente.";
                            } else {
                                // SP retornó ERROR (ya logueado por SP)
                                $mensaje_error = "Lo sentimos, su cita no se pudo agendar. Intente nuevamente.";
                            }
                        } else {
                            throw new Exception("Error al ejecutar SP: " . $stmt2->error);
                        }
                    } else {
                         throw new Exception("Error al preparar SP: " . $conn->error);
                    }
                }
            } else {
                throw new Exception("Error en la verificación de disponibilidad: " . $conn->error);
            }
        }
    } catch (Throwable $e) {
        $mensaje_error = "Error inesperado: " . $e->getMessage();
        
        // Intentar rollback si hay transacción activa
        try {
            if (isset($conn) && $conn instanceof mysqli) {
                if (isset($conn) && $conn instanceof mysqli && method_exists($conn, 'in_transaction') && $conn->in_transaction()) {
                    try { $conn->rollback(); } catch (Throwable $__ignore) {}
                }
            }
        } catch (Throwable $__ignored) {}

        // --- LOGGING FALLBACK (Fresh Connection) ---
        try {
            if (isset($conn)) { @$conn->close(); }
            include_once '../../config/conexion.php';

            $id_usuario_log = $_SESSION['user']['id_usuario'] ?? null;
            $accion         = "CITA_FALLIDA_EXCEPTION";
            $modulo         = "citas/agendar_cita";
            $ip             = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
            $user_agent     = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';
            $detalles       = "Exception: " . $e->getMessage();

            $stmtLog = $conn->prepare("CALL SP_USUARIO_BITACORA(?, ?, ?, ?, ?, ?)");
            if ($stmtLog) {
                $stmtLog->bind_param("isssss", $id_usuario_log, $accion, $modulo, $ip, $user_agent, $detalles);
                $stmtLog->execute();
                $stmtLog->close();
            }
            if (isset($conn)) { @$conn->close(); }
        } catch (Throwable $t) { error_log("Fallo al escribir en bitácora (agendar): " . $t->getMessage()); }
    }
}

//Tabla citas paciente: Se utiliza para mostrar las citas agendadas por el usuario.
$citas = [];

$sqlCitas = "
    SELECT 
        c.id_cita,
        c.fecha_cita,
        c.estado,
        c.motivo,
        CONCAT(uo.nombre, ' ', COALESCE(uo.apellido1, ''), ' ', COALESCE(uo.apellido2, '')) AS nombre_odontologo
    FROM citas c
    INNER JOIN odontologos o ON c.id_odontologo = o.id_odontologo
    INNER JOIN usuarios uo ON o.id_usuario = uo.id_usuario
    WHERE c.id_cliente = ?
    ORDER BY c.fecha_cita DESC
";

$stmtCitas = $conn->prepare($sqlCitas);
if ($stmtCitas) {
    $stmtCitas->bind_param("i", $id_cliente);
    $stmtCitas->execute();
    $resCitas = $stmtCitas->get_result();

    while ($row = $resCitas->fetch_assoc()) {
        $citas[] = $row;
    }

    $stmtCitas->close();
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Agendar Cita - OdontoSmart</title>
       <!-- FAVICON UNIFICADO -->
    <link rel="icon" href="/odontosmart/assets/img/odonto1.png">
    
     <!-- ESTILOS CSS -->
    <link rel="stylesheet" href="../../assets/css/sidebar.css">
    <link rel="stylesheet" href="/odontosmart/assets/css/agendar_cita.css">
</head>
<body>
    <?php include('../../views/sidebar.php'); ?>

    <div class="content">
        <h1 style="color: #69B7BF;">Agendar Cita - OdontoSmart</h1>

        <div class="seccion">
            <?php if ($mensaje_error): ?>
                <div class="mensaje-error"><?php echo htmlspecialchars($mensaje_error); ?></div>
            <?php endif; ?>

            <?php if ($mensaje_ok): ?>
                <div class="mensaje-ok"><?php echo htmlspecialchars($mensaje_ok); ?></div>
            <?php endif; ?>

            <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                <label for="fecha_cita">Fecha de la cita:</label>
                <input 
                    type="date" 
                    id="fecha_cita" 
                    name="fecha_cita" 
                    required
                >

                <label for="hora_cita">Hora de la cita:</label>
                <select id="hora_cita" name="hora_cita" required>
                    <option value="">-- Seleccione una hora --</option>
                    <?php
                        // Generar horas desde 08:00 hasta 16:00 cada 30 minutos
                        $horaInicio = new DateTime('08:00');
                        $horaFin    = new DateTime('16:00');
                        $intervalo  = new DateInterval('PT30M');

                        for ($h = clone $horaInicio; $h <= $horaFin; $h->add($intervalo)) {
                            $horaStr = $h->format('H:i'); // ejemplo: 08:00, 08:30
                            echo '<option value="' . $horaStr . '">' . $horaStr . '</option>';
                        }
                    ?>
                </select>

                <label for="id_odontologo">Odontólogo:</label>
                <select id="id_odontologo" name="id_odontologo" required>
                    <option value="">-- Seleccione un odontólogo --</option>
                    <?php foreach ($odontologos as $od): ?>
                        <option value="<?php echo $od['id_odontologo']; ?>">
                            <?php echo htmlspecialchars($od['nombre_completo']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="motivo">Motivo / Observaciones:</label>
                <textarea id="motivo" name="motivo" rows="3"></textarea>

                <button type="submit">Reservar cita</button>
            </form>
        </div>

        <!-- TABLA: MIS CITAS AGENDADAS -->
        <div class="seccion">
            <h2>Mis citas agendadas</h2>

            <?php if (empty($citas)): ?>
                <p>No tiene citas agendadas por el momento.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Fecha y hora</th>
                            <th>Odontólogo</th>
                            <th>Estado</th>
                            <th>Detalles</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($citas as $cita): ?>
                            <tr>
                                <td>
                                    <?php 
                                        $fechaHora = strtotime($cita['fecha_cita']);
                                        echo date('d/m/Y H:i', $fechaHora);
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($cita['nombre_odontologo']); ?></td>
                                <td><?php echo htmlspecialchars($cita['estado']); ?></td>
                                <td>
                                    <details>
                                        <summary>Ver detalles</summary>
                                        <p><strong>Motivo:</strong> 
                                            <?php echo nl2br(htmlspecialchars($cita['motivo'])); ?>
                                        </p>
                                        <p><strong>Odontólogo:</strong> 
                                            <?php echo htmlspecialchars($cita['nombre_odontologo']); ?>
                                        </p>
                                        <p><strong>Estado:</strong> 
                                            <?php echo htmlspecialchars($cita['estado']); ?>
                                        </p>
                                    </details>
                                </td>
                                <td>
                                    <?php if (in_array($cita['estado'], ['pendiente', 'confirmada'], true)): ?>
                                        <form method="post" action="" style="display:inline;"
                                              onsubmit="return OdontoDialog.confirmarFormulario(event, this, 'Si cancela esta cita, podrá reagendar otra desde Agendar cita. ¿Desea continuar?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="accion" value="cancelar">
                                            <input type="hidden" name="id_cita" value="<?php echo (int)$cita['id_cita']; ?>">
                                            <button type="submit" class="btn-eliminar">Eliminar cita</button>
                                        </form>
                                    <?php else: ?>
                                        <em>Cita cancelada</em>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>


</body>
</html>