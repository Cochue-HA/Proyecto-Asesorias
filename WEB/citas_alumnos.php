<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'conexion.php';

if (!isset($_SESSION['id_usuario']) or $_SESSION['rol'] !== 'alumno') {
    header("Location: index.html");
    exit;
}

$id_alumno = (int)$_SESSION['id_usuario'];
$mensaje_alerta = '';
$tipo_alerta = '';

// PROCESAR CANCELACIÓN DE CITA (RN-05: El alumno cancela hasta 1 hora antes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' and ($_POST['accion'] ?? '') === 'cancelar') {
    $id_cita = (int)($_POST['id_cita'] ?? 0);

    if ($id_cita > 0) {
        $stmt_ver = $conn->prepare("
            SELECT c.id_cita, c.estado, h.fecha, h.hora_inicio
            FROM citas c
            INNER JOIN horarios h ON c.id_horario = h.id_horario
            WHERE c.id_cita = ? AND c.id_alumno = ?
        ");
        $stmt_ver->bind_param("ii", $id_cita, $id_alumno);
        $stmt_ver->execute();
        $cita_info = $stmt_ver->get_result()->fetch_assoc();
        $stmt_ver->close();

        if (!$cita_info or $cita_info['estado'] !== 'pendiente') {
            $mensaje_alerta = "La cita no existe o ya no se encuentra activa.";
            $tipo_alerta = "error";
        } else {
            // RN-05: Validar mínimo 1 hora (3600 segundos) antes del inicio de la sesión
            $ts_sesion = strtotime($cita_info['fecha'] . ' ' . $cita_info['hora_inicio']);
            $segundos_restantes = $ts_sesion - time();

            if ($segundos_restantes < 3600) {
                $mensaje_alerta = "No puedes cancelar esta cita: solo se permite cancelar hasta 1 hora antes de la sesión (RN-05).";
                $tipo_alerta = "error";
            } else {
                $stmt_up = $conn->prepare("UPDATE citas SET estado = 'cancelada' WHERE id_cita = ? AND id_alumno = ?");
                $stmt_up->bind_param("ii", $id_cita, $id_alumno);

                if ($stmt_up->execute()) {
                    $mensaje_alerta = "Cita cancelada correctamente. Tu cupo ha sido liberado.";
                    $tipo_alerta = "exito";
                } else {
                    $mensaje_alerta = "Error al cancelar la cita: " . $stmt_up->error;
                    $tipo_alerta = "error";
                }
                $stmt_up->close();
            }
        }
    }
}

// CONSULTAR TODAS LAS CITAS DEL ALUMNO (Próximas e Historial)
$proximas_citas = [];
$historial_citas = [];

$sql_citas = "SELECT c.id_cita, c.tema, c.estado,
              h.fecha, h.hora_inicio, h.hora_fin, h.modalidad,
              COALESCE(h.lugar_enlace, '') AS lugar_enlace,
              m.nombre AS nombre_materia,
              CONCAT(u.nombre, ' ', COALESCE(u.apellidos, '')) AS nombre_asesor
              FROM citas c
              INNER JOIN horarios h ON c.id_horario = h.id_horario
              INNER JOIN materias m ON h.id_materia = m.id_materia
              INNER JOIN usuarios u ON h.id_asesor = u.id_usuario
              WHERE c.id_alumno = ?
              ORDER BY h.fecha DESC, h.hora_inicio DESC";

$stmt_c = $conn->prepare($sql_citas);
$stmt_c->bind_param("i", $id_alumno);
$stmt_c->execute();
$res_c = $stmt_c->get_result();

while ($row = $res_c->fetch_assoc()) {
    if ($row['estado'] === 'pendiente') {
        $proximas_citas[] = $row;
    } else {
        $historial_citas[] = $row;
    }
}
$stmt_c->close();

// Ordenar próximas citas de la más cercana a la más lejana
usort($proximas_citas, function($a, $b) {
    return strcmp($a['fecha'] . ' ' . $a['hora_inicio'], $b['fecha'] . ' ' . $b['hora_inicio']);
});

$total_activas = count($proximas_citas);
session_write_close();

function formatearFechaCitas($fecha) {
    $meses = ['01'=>'ene','02'=>'feb','03'=>'mar','04'=>'abr','05'=>'may','06'=>'jun','07'=>'jul','08'=>'ago','09'=>'sep','10'=>'oct','11'=>'nov','12'=>'dic'];
    $dias = ['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'];
    $ts = strtotime($fecha);
    return $dias[(int)date('w', $ts)] . ', ' . date('j', $ts) . ' ' . ($meses[date('m', $ts)] ?? date('m', $ts)) . ' ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Citas - Asesoría Bot UP</title>
    <link rel="stylesheet" href="citas_alumnos.css">
    <style>
        .alerta-banner { padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 0.92rem; font-weight: 500; }
        .alerta-exito { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alerta-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
        .tag-cancelada { background-color: #fee2e2; color: #b91c1c; }
        .tema-cita { font-size: 12px; color: #475569; margin-bottom: 14px; font-style: italic; }
        .modal-fondo { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
        .modal-caja { background: #fff; border-radius: 14px; max-width: 420px; width: 100%; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15); }
        .modal-caja h2 { margin-top: 0; color: #04254e; font-size: 1.15rem; margin-bottom: 8px; }
        .modal-caja p { font-size: 0.9rem; color: #475569; line-height: 1.5; margin-bottom: 18px; }
        .modal-acciones { display: flex; justify-content: flex-end; gap: 10px; }
        .btn-secundario-modal { background: #E2E8F0; color: #334155; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; }
        .btn-peligro-modal { background: #DC2626; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; }
    </style>
</head>
<body>

    <!-- BARRA DE NAVEGACIÓN SUPERIOR -->
    <nav class="navbar">
        <div class="nav-izquierda">
            <span class="logo-up notranslate" translate="no">UP</span>
            <span class="titulo-app">Asesoría Bot UP</span>
        </div>

        <div class="nav-centro">
            <a href="alumno.php" class="nav-link">Buscar Asesorías</a>
            <a href="citas_alumnos.php" class="nav-link activo">
                Mis Citas <span class="badge-citas" id="badge-citas"><?php echo $total_activas; ?>/3 activas</span>
            </a>
            <a href="vincular_telegram.php" class="nav-link">Vincular Telegram</a>
        </div>

        <div class="nav-derecha">
            <a href="logout.php" class="btn-salir">Cerrar Sesión <span>&rarr;</span></a>
        </div>
    </nav>

    <!-- CONTENIDO PRINCIPAL -->
    <main class="contenedor-alumno">
        <header class="encabezado-seccion">
            <span class="etiqueta-espacio">ESPACIO ALUMNO</span>
            <h1>Mis Citas</h1>
            <p>Organiza tus sesiones y sigue avanzando.</p>
        </header>

        <?php if ($mensaje_alerta !== ''): ?>
            <div class="alerta-banner <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                <?php echo htmlspecialchars($mensaje_alerta); ?>
            </div>
        <?php endif; ?>

        <!-- TARJETA DE LÍMITE DE CITAS (RN-04) -->
        <section class="banner-limite">
            <p class="limite-titulo"><strong id="numero-activas"><?php echo $total_activas; ?></strong> de 3 citas activas permitidas</p>
            <p class="limite-subtitulo">Puedes reservar hasta 3 asesorías a la vez.</p>
        </section>

        <!-- SECCIÓN: PRÓXIMAS CITAS -->
        <h2 class="titulo-bloque">Próximas Citas</h2>
        <section class="grid-citas" id="lista-proximas">
            <?php if (count($proximas_citas) === 0): ?>
                <div style="grid-column: 1 / -1; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 26px; text-align: center; color: #64748b; font-size: 13.5px;">
                    Aún no tienes citas próximas agendadas. Ve a <strong>Buscar Asesorías</strong> para reservar una sesión.
                </div>
            <?php else: ?>
                <?php foreach ($proximas_citas as $c):
                    $es_linea = ($c['modalidad'] === 'en_linea' or stripos($c['modalidad'], 'linea') !== false or stripos($c['modalidad'], 'línea') !== false or stripos($c['modalidad'], 'virtual') !== false);
                    $mod_txt = $es_linea ? 'En línea' : 'Presencial';
                    $fecha_txt = formatearFechaCitas($c['fecha']);
                    $hora_txt = substr($c['hora_inicio'], 0, 5) . ' – ' . substr($c['hora_fin'], 0, 5);
                    $lugar_txt = trim($c['lugar_enlace']) !== '' ? $c['lugar_enlace'] : 'Por definir';
                ?>
                <article class="card-cita">
                    <span class="tag <?php echo $es_linea ? 'tag-linea' : 'tag-presencial'; ?>"><?php echo $mod_txt; ?></span>
                    <h3><?php echo htmlspecialchars($c['nombre_materia']); ?></h3>
                    <p class="docente"><?php echo htmlspecialchars(trim($c['nombre_asesor'])); ?></p>
                    <p class="horario"><?php echo $fecha_txt; ?> &nbsp;&middot;&nbsp; <?php echo $hora_txt; ?></p>
                    <p class="lugar"><?php echo htmlspecialchars($lugar_txt); ?></p>
                    <?php if (trim($c['tema']) !== ''): ?>
                        <p class="tema-cita">Tema: <?php echo htmlspecialchars($c['tema']); ?></p>
                    <?php endif; ?>
                    <button type="button" class="btn-cancelar"
                            onclick="abrirModalCancelar(<?php echo (int)$c['id_cita']; ?>, '<?php echo htmlspecialchars(addslashes($c['nombre_materia'])); ?>', '<?php echo $fecha_txt . ' · ' . $hora_txt; ?>')">
                        Cancelar cita
                    </button>
                </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <!-- SECCIÓN: HISTORIAL -->
        <h2 class="titulo-bloque">Historial</h2>
        <section class="grid-citas">
            <?php if (count($historial_citas) === 0): ?>
                <div style="grid-column: 1 / -1; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 24px; text-align: center; color: #64748b; font-size: 13.5px;">
                    No tienes sesiones previas en tu historial.
                </div>
            <?php else: ?>
                <?php foreach ($historial_citas as $h):
                    $es_cancelada = ($h['estado'] === 'cancelada');
                    $etiqueta_estado = $es_cancelada ? 'Cancelada' : 'Completada';
                    $fecha_txt = formatearFechaCitas($h['fecha']);
                    $hora_txt = substr($h['hora_inicio'], 0, 5) . ' – ' . substr($h['hora_fin'], 0, 5);
                ?>
                <article class="card-cita">
                    <span class="tag <?php echo $es_cancelada ? 'tag-cancelada' : 'tag-completada'; ?>"><?php echo $etiqueta_estado; ?></span>
                    <h3><?php echo htmlspecialchars($h['nombre_materia']); ?></h3>
                    <p class="docente"><?php echo htmlspecialchars(trim($h['nombre_asesor'])); ?></p>
                    <p class="horario sin-lugar"><?php echo $fecha_txt; ?> &nbsp;&middot;&nbsp; <?php echo $hora_txt; ?></p>
                </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <!-- AVISO INFERIOR -->
        <div class="aviso-cancelacion">
            Solo puedes cancelar hasta 1 hora antes de la sesión
        </div>

        <footer class="footer-alumno">
            Asesoría Bot UP &middot; UPSLP &middot; Horarios de San Luis Potosí
        </footer>
    </main>

    <!-- MODAL DE CONFIRMACIÓN DE CANCELACIÓN -->
    <div class="modal-fondo" id="modal-cancelar">
        <div class="modal-caja">
            <h2>Cancelar asesoría</h2>
            <p id="texto-confirmar-cancelar">¿Estás seguro de que deseas cancelar esta cita?</p>
            <form method="POST" action="citas_alumnos.php">
                <input type="hidden" name="accion" value="cancelar">
                <input type="hidden" name="id_cita" id="modal-id-cita">
                <div class="modal-acciones">
                    <button type="button" class="btn-secundario-modal" onclick="cerrarModalCancelar()">Volver</button>
                    <button type="submit" class="btn-peligro-modal">Sí, cancelar cita</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function abrirModalCancelar(idCita, materia, horario) {
            document.getElementById('modal-id-cita').value = idCita;
            document.getElementById('texto-confirmar-cancelar').innerHTML =
                `¿Seguro que deseas cancelar tu asesoría de <strong>${materia}</strong> (${horario})? Esta acción liberará tu lugar.`;
            document.getElementById('modal-cancelar').style.display = 'flex';
        }

        function cerrarModalCancelar() {
            document.getElementById('modal-cancelar').style.display = 'none';
        }
    </script>
</body>
</html>