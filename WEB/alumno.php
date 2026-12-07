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

// Detectar columnas reales de horarios
$cols_horarios = [];
if ($res_ch = $conn->query("SHOW COLUMNS FROM horarios")) {
    while ($r = $res_ch->fetch_assoc()) {
        $cols_horarios[$r['Field']] = $r['Type'];
    }
    $res_ch->free();
}
$col_cupo = isset($cols_horarios['cupo']) ? 'cupo' : (isset($cols_horarios['cupo_maximo']) ? 'cupo_maximo' : 'cupo');
$tiene_estado_h = isset($cols_horarios['estado']);

// PROCESAR RESERVA DE CITA (RN-01, RN-03 y RN-04 en servidor)
if ($_SERVER['REQUEST_METHOD'] === 'POST' and ($_POST['accion'] ?? '') === 'reservar') {
    $id_horario = (int)($_POST['id_horario'] ?? 0);
    $tema = trim($_POST['tema'] ?? '');

    if ($id_horario <= 0 or $tema === '') {
        $mensaje_alerta = "Por favor escribe el tema o duda que necesitas revisar en la asesoría.";
        $tipo_alerta = "error";
    } else {
        // RN-04: Máximo 3 citas activas por alumno
        $stmt_max = $conn->prepare("SELECT COUNT(*) AS activas FROM citas WHERE id_alumno = ? AND estado = 'pendiente'");
        $stmt_max->bind_param("i", $id_alumno);
        $stmt_max->execute();
        $citas_activas_chk = (int)$stmt_max->get_result()->fetch_assoc()['activas'];
        $stmt_max->close();

        if ($citas_activas_chk >= 3) {
            $mensaje_alerta = "Has alcanzado el límite máximo de 3 citas activas (RN-04). Cancela o concluye una antes de agendar otra.";
            $tipo_alerta = "error";
        } else {
            $sql_h = "SELECT h.id_horario, h.fecha, h.hora_inicio, h.$col_cupo AS cupo_total,
                      (SELECT COUNT(*) FROM citas c WHERE c.id_horario = h.id_horario AND c.estado != 'cancelada') AS inscritos,
                      (SELECT COUNT(*) FROM citas c2 WHERE c2.id_horario = h.id_horario AND c2.id_alumno = ? AND c2.estado != 'cancelada') AS ya_inscrito
                      FROM horarios h WHERE h.id_horario = ?";
            if ($tiene_estado_h) {
                $sql_h .= " AND (h.estado IS NULL OR h.estado != 'cancelado')";
            }

            $stmt_h = $conn->prepare($sql_h);
            $stmt_h->bind_param("ii", $id_alumno, $id_horario);
            $stmt_h->execute();
            $datos_h = $stmt_h->get_result()->fetch_assoc();
            $stmt_h->close();

            if (!$datos_h) {
                $mensaje_alerta = "El horario seleccionado ya no está disponible.";
                $tipo_alerta = "error";
            } elseif ((int)$datos_h['ya_inscrito'] > 0) {
                $mensaje_alerta = "Ya tienes una cita reservada en este mismo horario.";
                $tipo_alerta = "error";
            } elseif ((int)$datos_h['inscritos'] >= (int)$datos_h['cupo_total']) {
                $mensaje_alerta = "Lo sentimos, el cupo de este horario ya se llenó (RN-01).";
                $tipo_alerta = "error";
            } else {
                // RN-03: Reservar con 2 horas de anticipación mínima
                $ts_sesion = strtotime($datos_h['fecha'] . ' ' . $datos_h['hora_inicio']);
                $diferencia_seg = $ts_sesion - time();

                if ($diferencia_seg < 7200) {
                    $mensaje_alerta = "Debes reservar con al menos 2 horas de anticipación antes del inicio de la sesión (RN-03).";
                    $tipo_alerta = "error";
                } else {
                    $stmt_ins = $conn->prepare("INSERT INTO citas (id_horario, id_alumno, tema, estado) VALUES (?, ?, ?, 'pendiente')");
                    $stmt_ins->bind_param("iis", $id_horario, $id_alumno, $tema);

                    if ($stmt_ins->execute()) {
                        $mensaje_alerta = "¡Asesoría agendada con éxito! Puedes consultarla en 'Mis Citas'.";
                        $tipo_alerta = "exito";
                    } else {
                        $mensaje_alerta = "Error al agendar la cita: " . $stmt_ins->error;
                        $tipo_alerta = "error";
                    }
                    $stmt_ins->close();
                }
            }
        }
    }
}

// Contador en vivo de citas activas (X/3 activas)
$stmt_cnt = $conn->prepare("SELECT COUNT(*) AS activas FROM citas WHERE id_alumno = ? AND estado = 'pendiente'");
$stmt_cnt->bind_param("i", $id_alumno);
$stmt_cnt->execute();
$citas_activas_num = (int)$stmt_cnt->get_result()->fetch_assoc()['activas'];
$stmt_cnt->close();

// 1. Todas las materias de la BD (incluyendo las recién creadas por Admin)
$catalogo_materias = [];
if ($res_m = $conn->query("SELECT id_materia, nombre FROM materias ORDER BY nombre ASC")) {
    while ($m = $res_m->fetch_assoc()) {
        $catalogo_materias[] = $m['nombre'];
    }
    $res_m->free();
}

// 2. Todos los asesores de la BD (incluyendo los recién creados por Admin)
$catalogo_asesores = [];
if ($res_a = $conn->query("SELECT nombre, COALESCE(apellidos, '') AS apellidos FROM usuarios WHERE rol = 'asesor' ORDER BY nombre ASC")) {
    while ($a = $res_a->fetch_assoc()) {
        $catalogo_asesores[] = trim($a['nombre'] . ' ' . $a['apellidos']);
    }
    $res_a->free();
}

// 3. Horarios disponibles publicados por maestros (RN-01: oculta los llenos)
$horarios_disponibles = [];
$sql_disp = "SELECT h.*, m.nombre AS nombre_materia,
             CONCAT(u.nombre, ' ', COALESCE(u.apellidos, '')) AS nombre_asesor,
             (SELECT COUNT(*) FROM citas c WHERE c.id_horario = h.id_horario AND c.estado != 'cancelada') AS inscritos,
             (SELECT COUNT(*) FROM citas c2 WHERE c2.id_horario = h.id_horario AND c2.id_alumno = ? AND c2.estado != 'cancelada') AS ya_inscrito
             FROM horarios h
             INNER JOIN materias m ON h.id_materia = m.id_materia
             INNER JOIN usuarios u ON h.id_asesor = u.id_usuario
             WHERE h.fecha >= CURDATE()";
if ($tiene_estado_h) {
    $sql_disp .= " AND (h.estado IS NULL OR h.estado != 'cancelado')";
}
$sql_disp .= " HAVING inscritos < h.$col_cupo ORDER BY h.fecha ASC, h.hora_inicio ASC";

$stmt_disp = $conn->prepare($sql_disp);
$stmt_disp->bind_param("i", $id_alumno);
$stmt_disp->execute();
$res_disp = $stmt_disp->get_result();
while ($fila = $res_disp->fetch_assoc()) {
    $horarios_disponibles[] = $fila;
}
$stmt_disp->close();

session_write_close();

function formatearFechaAlumno($fecha) {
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
    <title>Buscar Asesorías - Asesoría Bot UP</title>
    <link rel="stylesheet" href="alumno.css">
    <style>
        .titulo-navbar { color: #FFFFFF; font-weight: 700; font-size: 1.05rem; letter-spacing: -0.01em; }
        .alerta-banner { padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 0.92rem; font-weight: 500; }
        .alerta-exito { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alerta-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
        .modal-fondo { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
        .modal-caja { background: #fff; border-radius: 14px; max-width: 440px; width: 100%; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15); }
        .modal-caja h2 { margin-top: 0; color: #003366; font-size: 1.2rem; }
        .modal-detalle { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 12px; margin: 14px 0; font-size: 0.9rem; line-height: 1.5; color: #334155; }
        .modal-caja label { display: block; font-weight: 600; font-size: 0.9rem; color: #1E293B; margin-bottom: 6px; }
        .modal-caja input[type="text"] { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 0.95rem; }
        .modal-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .btn-secundario-modal { background: #E2E8F0; color: #334155; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; }
        .btn-primario-modal { background: #003366; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; }
    </style>
</head>
<body>

    <!-- BARRA DE NAVEGACIÓN SUPERIOR (IDÉNTICA A FIGMA) -->
    <nav class="navbar">
        <div class="nav-izquierda">
            <span class="logo-up notranslate" translate="no">UP</span>
            <span class="titulo-navbar">Asesoría Bot UP</span>
        </div>

        <div class="nav-centro">
            <a href="alumno.php" class="nav-link activo">Buscar Asesorías</a>
            <a href="citas_alumnos.php" class="nav-link">
                Mis Citas <span class="badge-citas" id="contador-citas"><?php echo $citas_activas_num; ?>/3 activas</span>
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
            <h1>Encuentra tu próxima asesoría</h1>
            <p>Resuelve tus dudas con el acompañamiento de tu comunidad.</p>
        </header>

        <?php if ($mensaje_alerta !== ''): ?>
            <div class="alerta-banner <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                <?php echo htmlspecialchars($mensaje_alerta); ?>
            </div>
        <?php endif; ?>

        <!-- CAJA DE FILTROS -->
        <section class="panel-filtros">
            <div class="grupo-filtro">
                <label for="filtro-materia">Materia</label>
                <select id="filtro-materia">
                    <option value="todas">Todas</option>
                    <?php foreach ($catalogo_materias as $nombre_m): ?>
                        <option value="<?php echo htmlspecialchars($nombre_m); ?>"><?php echo htmlspecialchars($nombre_m); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grupo-filtro">
                <label for="filtro-asesor">Asesor</label>
                <select id="filtro-asesor">
                    <option value="todos">Todos</option>
                    <?php foreach ($catalogo_asesores as $nombre_a): ?>
                        <option value="<?php echo htmlspecialchars($nombre_a); ?>"><?php echo htmlspecialchars($nombre_a); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grupo-filtro">
                <label for="filtro-modalidad">Modalidad</label>
                <select id="filtro-modalidad">
                    <option value="todas">Todas</option>
                    <option value="Presencial">Presencial</option>
                    <option value="En línea">En línea</option>
                </select>
            </div>
        </section>

        <!-- BARRA DE CONTEO Y LIMPIAR FILTROS -->
        <div class="barra-resultados">
            <p><strong id="total-resultados"><?php echo count($horarios_disponibles); ?></strong> asesorías disponibles</p>
            <button type="button" class="btn-limpiar" id="btn-limpiar">Limpiar filtros</button>
        </div>

        <!-- CUADRÍCULA DE TARJETAS -->
        <section class="grid-asesorias" id="grid-asesorias">
            <?php if (count($horarios_disponibles) === 0): ?>
                <div style="grid-column: 1 / -1; background: #fff; border-radius: 12px; padding: 32px; text-align: center; color: #64748B; border: 1px solid #E2E8F0;">
                    No hay horarios disponibles publicados en este momento.
                </div>
            <?php else: ?>
                <?php foreach ($horarios_disponibles as $h):
                    $cupo_total = (int)($h['cupo'] ?? $h['cupo_maximo'] ?? 1);
                    $inscritos = (int)$h['inscritos'];
                    $disponibles = max(0, $cupo_total - $inscritos);
                    $ya_ins = ((int)$h['ya_inscrito'] > 0);
                    $es_linea = ($h['modalidad'] === 'en_linea' or stripos($h['modalidad'], 'linea') !== false or stripos($h['modalidad'], 'línea') !== false or stripos($h['modalidad'], 'virtual') !== false);
                    $mod_txt = $es_linea ? 'En línea' : 'Presencial';
                    $lugar_txt = $h['lugar_enlace'] ?? $h['ubicacion'] ?? $h['lugar'] ?? 'Por definir';
                    $fecha_txt = formatearFechaAlumno($h['fecha']);
                    $hora_txt = substr($h['hora_inicio'], 0, 5) . ' – ' . substr($h['hora_fin'], 0, 5);
                    $asesor_limpio = trim($h['nombre_asesor']);
                ?>
                <article class="card-asesoria"
                         data-materia="<?php echo htmlspecialchars($h['nombre_materia']); ?>"
                         data-asesor="<?php echo htmlspecialchars($asesor_limpio); ?>"
                         data-modalidad="<?php echo $mod_txt; ?>">
                    <div class="card-top">
                        <span class="tag <?php echo $es_linea ? 'tag-linea' : 'tag-presencial'; ?>">
                            <?php echo $mod_txt; ?>
                        </span>
                        <span class="cupos"><?php echo $disponibles . ' ' . ($disponibles === 1 ? 'cupo disponible' : 'cupos disponibles'); ?></span>
                    </div>
                    <h3><?php echo htmlspecialchars($h['nombre_materia']); ?></h3>
                    <p class="docente"><?php echo htmlspecialchars($asesor_limpio); ?></p>
                    <p class="horario"><?php echo $fecha_txt; ?> &nbsp;&middot;&nbsp; <?php echo $hora_txt; ?></p>
                    <p class="lugar"><?php echo htmlspecialchars($lugar_txt); ?></p>

                    <?php if ($ya_ins): ?>
                        <button type="button" class="btn-reservar" disabled style="background:#94A3B8; cursor:not-allowed;">Ya reservada</button>
                    <?php else: ?>
                        <button type="button" class="btn-reservar"
                                onclick="abrirModalReserva(<?php echo (int)$h['id_horario']; ?>, '<?php echo htmlspecialchars(addslashes($h['nombre_materia'])); ?>', '<?php echo htmlspecialchars(addslashes($asesor_limpio)); ?>', '<?php echo $fecha_txt . ' · ' . $hora_txt; ?>')">
                            Reservar
                        </button>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <footer class="footer-alumno">
            Asesoría Bot UP &middot; UPSLP &middot; Horarios de San Luis Potosí
        </footer>
    </main>

    <!-- MODAL DE CONFIRMACIÓN DE RESERVA -->
    <div class="modal-fondo" id="modal-reserva">
        <div class="modal-caja">
            <h2>Confirmar Asesoría</h2>
            <div class="modal-detalle" id="detalle-reserva"></div>
            <form method="POST" action="alumno.php">
                <input type="hidden" name="accion" value="reservar">
                <input type="hidden" name="id_horario" id="modal-id-horario">
                <label for="input-tema">Tema o duda específica a tratar:</label>
                <input type="text" id="input-tema" name="tema" placeholder="Ej. Derivadas por regla de la cadena" required>
                <div class="modal-acciones">
                    <button type="button" class="btn-secundario-modal" onclick="cerrarModalReserva()">Cancelar</button>
                    <button type="submit" class="btn-primario-modal">Confirmar reserva</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const filtroMateria = document.getElementById('filtro-materia');
        const filtroAsesor = document.getElementById('filtro-asesor');
        const filtroModalidad = document.getElementById('filtro-modalidad');
        const btnLimpiar = document.getElementById('btn-limpiar');
        const tarjetas = document.querySelectorAll('.card-asesoria');
        const totalResultados = document.getElementById('total-resultados');

        function filtrarAsesorias() {
            const mat = filtroMateria.value;
            const ase = filtroAsesor.value;
            const mod = filtroModalidad.value;
            let visibles = 0;

            tarjetas.forEach(card => {
                const coincideMat = (mat === 'todas' || card.dataset.materia === mat);
                const coincideAse = (ase === 'todos' || card.dataset.asesor === ase);
                const coincideMod = (mod === 'todas' || card.dataset.modalidad === mod);

                if (coincideMat && coincideAse && coincideMod) {
                    card.style.display = 'flex';
                    visibles++;
                } else {
                    card.style.display = 'none';
                }
            });

            totalResultados.textContent = visibles;
        }

        filtroMateria.addEventListener('change', filtrarAsesorias);
        filtroAsesor.addEventListener('change', filtrarAsesorias);
        filtroModalidad.addEventListener('change', filtrarAsesorias);

        btnLimpiar.addEventListener('click', () => {
            filtroMateria.value = 'todas';
            filtroAsesor.value = 'todos';
            filtroModalidad.value = 'todas';
            filtrarAsesorias();
        });

        function abrirModalReserva(idHorario, materia, asesor, horario) {
            document.getElementById('modal-id-horario').value = idHorario;
            document.getElementById('detalle-reserva').innerHTML =
                `<strong>Materia:</strong> ${materia}<br>` +
                `<strong>Asesor:</strong> ${asesor}<br>` +
                `<strong>Fecha y hora:</strong> ${horario}`;
            document.getElementById('input-tema').value = '';
            document.getElementById('modal-reserva').style.display = 'flex';
            document.getElementById('input-tema').focus();
        }

        function cerrarModalReserva() {
            document.getElementById('modal-reserva').style.display = 'none';
        }
    </script>
</body>
</html>