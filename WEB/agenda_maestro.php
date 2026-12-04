<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'conexion.php';

if (!isset($_SESSION['id_usuario']) or $_SESSION['rol'] !== 'asesor') {
    header("Location: index.html");
    exit;
}

$id_asesor = (int)$_SESSION['id_usuario'];
$nombre_asesor = htmlspecialchars($_SESSION['nombre_completo'] ?? 'Asesor');
$mensaje_alerta = '';
$tipo_alerta = '';

// Detectar columnas y ENUM reales de la tabla citas
$cols_citas = [];
if ($res_cc = $conn->query("SHOW COLUMNS FROM citas")) {
    while ($r = $res_cc->fetch_assoc()) {
        $cols_citas[$r['Field']] = $r['Type'];
    }
    $res_cc->free();
}

$col_obs = isset($cols_citas['observaciones']) ? 'observaciones' : (isset($cols_citas['notas']) ? 'notas' : (isset($cols_citas['comentarios']) ? 'comentarios' : ''));

// Determinar valores válidos de ENUM para estado (asistió vs no asistió)
$estado_asistio_db = 'completada';
$estado_no_asistio_db = 'cancelada';
if (isset($cols_citas['estado']) and stripos($cols_citas['estado'], 'enum') !== false) {
    preg_match_all("/'([^']+)'/", $cols_citas['estado'], $matches_est);
    if (!empty($matches_est[1])) {
        $opts = $matches_est[1];
        if (in_array('completada', $opts)) $estado_asistio_db = 'completada';
        elseif (in_array('asistio', $opts)) $estado_asistio_db = 'asistio';
        elseif (in_array('finalizada', $opts)) $estado_asistio_db = 'finalizada';

        if (in_array('no_asistio', $opts)) $estado_no_asistio_db = 'no_asistio';
        elseif (in_array('inasistencia', $opts)) $estado_no_asistio_db = 'inasistencia';
        elseif (in_array('ausente', $opts)) $estado_no_asistio_db = 'ausente';
        elseif (in_array('cancelada', $opts)) $estado_no_asistio_db = 'cancelada';
    }
}

// GUARDAR PASE DE LISTA DE UNA SESIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST' and ($_POST['accion'] ?? '') === 'guardar_asistencia') {
    $estados_post = $_POST['estado_cita'] ?? [];
    $obs_post = $_POST['observaciones'] ?? [];
    $actualizados = 0;

    foreach ($estados_post as $id_cita_raw => $valor_asistencia) {
        $id_cita = (int)$id_cita_raw;
        if ($id_cita <= 0) continue;

        $nuevo_estado = '';
        if ($valor_asistencia === 'Asistio') {
            $nuevo_estado = $estado_asistio_db;
        } elseif ($valor_asistencia === 'No asistio') {
            $nuevo_estado = $estado_no_asistio_db;
        }

        $obs_texto = trim($obs_post[$id_cita_raw] ?? '');

        if ($nuevo_estado !== '') {
            if ($col_obs !== '') {
                $sql_upd = "UPDATE citas c
                            INNER JOIN horarios h ON c.id_horario = h.id_horario
                            SET c.estado = ?, c.$col_obs = ?
                            WHERE c.id_cita = ? AND h.id_asesor = ?";
                $stmt_u = $conn->prepare($sql_upd);
                $stmt_u->bind_param("ssii", $nuevo_estado, $obs_texto, $id_cita, $id_asesor);
            } else {
                $sql_upd = "UPDATE citas c
                            INNER JOIN horarios h ON c.id_horario = h.id_horario
                            SET c.estado = ?
                            WHERE c.id_cita = ? AND h.id_asesor = ?";
                $stmt_u = $conn->prepare($sql_upd);
                $stmt_u->bind_param("sii", $nuevo_estado, $id_cita, $id_asesor);
            }

            if ($stmt_u->execute()) {
                $actualizados++;
            }
            $stmt_u->close();
        }
    }

    if ($actualizados > 0) {
        $mensaje_alerta = "✓ Asistencia guardada correctamente ($actualizados registro(s) actualizado(s)).";
        $tipo_alerta = "exito";
    } else {
        $mensaje_alerta = "Selecciona 'Asistió' o 'No asistió' en al menos un alumno antes de guardar.";
        $tipo_alerta = "error";
    }
}

// Consultar horarios del asesor junto con sus citas y datos de los alumnos
$sql_agenda = "SELECT 
                h.id_horario,
                h.fecha,
                h.hora_inicio,
                h.hora_fin,
                h.modalidad,
                m.nombre AS nombre_materia,
                c.id_cita,
                c.tema,
                c.estado AS estado_cita" .
                ($col_obs !== '' ? ", c.$col_obs AS obs_cita" : ", '' AS obs_cita") . ",
                u.nombre AS alumno_nombre,
                u.apellidos AS alumno_apellidos,
                u.matricula AS alumno_matricula
               FROM horarios h
               INNER JOIN materias m ON h.id_materia = m.id_materia
               INNER JOIN citas c ON c.id_horario = h.id_horario
               INNER JOIN usuarios u ON c.id_alumno = u.id_usuario
               WHERE h.id_asesor = ? AND c.estado != 'cancelada'
               ORDER BY h.fecha ASC, h.hora_inicio ASC, c.id_cita ASC";

$stmt_ag = $conn->prepare($sql_agenda);
$stmt_ag->bind_param("i", $id_asesor);
$stmt_ag->execute();
$res_ag = $stmt_ag->get_result();

$sesiones = [];
while ($row = $res_ag->fetch_assoc()) {
    $idh = (int)$row['id_horario'];
    if (!isset($sesiones[$idh])) {
        $sesiones[$idh] = [
            'id_horario' => $idh,
            'fecha' => $row['fecha'],
            'hora_inicio' => $row['hora_inicio'],
            'hora_fin' => $row['hora_fin'],
            'materia' => $row['nombre_materia'],
            'alumnos' => []
        ];
    }
    $sesiones[$idh]['alumnos'][] = $row;
}
$stmt_ag->close();

session_write_close();

function formatearFechaLarga($fecha) {
    $meses = ['01'=>'enero','02'=>'febrero','03'=>'marzo','04'=>'abril','05'=>'mayo','06'=>'junio','07'=>'julio','08'=>'agosto','09'=>'septiembre','10'=>'octubre','11'=>'noviembre','12'=>'diciembre'];
    $dias = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
    $ts = strtotime($fecha);
    return $dias[(int)date('w', $ts)] . ', ' . date('j', $ts) . ' de ' . ($meses[date('m', $ts)] ?? date('m', $ts)) . ' de ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda y Pase de Lista - Asesoría Bot UP</title>
    <link rel="stylesheet" href="agenda_maestro.css">
    <style>
        .alerta-banner { padding: 12px 16px; border-radius: 10px; margin-bottom: 20px; font-size: 0.92rem; font-weight: 500; }
        .alerta-exito { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alerta-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
    </style>
</head>
<body>

    <nav class="navbar">
        <div class="nav-izquierda">
            <span class="logo-up notranslate" translate="no">UP</span>
            <span class="titulo-app">Asesoría Bot UP</span>
        </div>

        <div class="nav-centro">
            <a href="maestro.php" class="nav-link">Mis Horarios</a>
            <a href="agenda_maestro.php" class="nav-link activo">Agenda y Asistencia</a>
        </div>

        <div class="nav-derecha">
            <span style="margin-right: 12px; font-size: 0.9rem; color: #475569;">Hola, <strong><?php echo $nombre_asesor; ?></strong></span>
            <a href="logout.php" class="btn-salir">Cerrar Sesión</a>
        </div>
    </nav>

    <main class="contenedor-agenda">
        <header class="encabezado-seccion">
            <span class="etiqueta-espacio">ESPACIO MAESTRO / ASESOR</span>
            <h1>Agenda y Pase de Lista</h1>
            <p>Acompaña a tus alumnos y registra su avance.</p>
        </header>

        <?php if ($mensaje_alerta !== ''): ?>
            <div class="alerta-banner <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                <?php echo htmlspecialchars($mensaje_alerta); ?>
            </div>
        <?php endif; ?>

        <?php if (count($sesiones) === 0): ?>
            <section class="bloque-fecha" style="text-align: center; padding: 36px 20px;">
                <h2 style="margin-bottom: 8px;">Sin alumnos agendados por el momento</h2>
                <p style="color: #64748B;">Cuando un alumno reserve uno de tus horarios publicados, aparecerá aquí para el pase de lista.</p>
            </section>
        <?php else: ?>
            <?php $lista_sesiones = array_values($sesiones); ?>

            <!-- SELECTOR DE SESIONES -->
            <section class="bloque-fecha">
                <h2 id="titulo-fecha-activa"><?php echo formatearFechaLarga($lista_sesiones[0]['fecha']); ?></h2>

                <div class="grid-sesiones">
                    <?php foreach ($lista_sesiones as $idx => $ses):
                        $hora_rango = substr($ses['hora_inicio'], 0, 5) . ' – ' . substr($ses['hora_fin'], 0, 5);
                        $fecha_larga = htmlspecialchars(addslashes(formatearFechaLarga($ses['fecha'])));
                    ?>
                    <button type="button"
                            class="card-sesion <?php echo $idx === 0 ? 'activa' : ''; ?>"
                            data-sesion="<?php echo $ses['id_horario']; ?>"
                            data-fecha="<?php echo $fecha_larga; ?>">
                        <strong><?php echo $hora_rango; ?></strong> &nbsp;&middot;&nbsp; <?php echo htmlspecialchars($ses['materia']); ?>
                    </button>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- PANELES DE PASE DE LISTA POR SESIÓN -->
            <?php foreach ($lista_sesiones as $idx => $ses): ?>
            <form method="POST" action="agenda_maestro.php"
                  class="panel-pase-lista <?php echo $idx !== 0 ? 'oculto' : ''; ?>"
                  id="sesion-<?php echo $ses['id_horario']; ?>">
                <input type="hidden" name="accion" value="guardar_asistencia">

                <h2 class="titulo-sesion">
                    <?php echo htmlspecialchars($ses['materia']); ?> &middot; <?php echo count($ses['alumnos']); ?> <?php echo count($ses['alumnos']) === 1 ? 'alumno' : 'alumnos'; ?>
                </h2>

                <div class="grid-alumnos">
                    <?php foreach ($ses['alumnos'] as $al):
                        $est = strtolower($al['estado_cita']);
                        $es_asistio = in_array($est, ['completada', 'asistio', 'finalizada']);
                        $es_no_asistio = in_array($est, ['no_asistio', 'inasistencia', 'ausente']);
                        $valor_inicial = $es_asistio ? 'Asistio' : ($es_no_asistio ? 'No asistio' : '');
                        $texto_estado = $es_asistio ? 'Asistió' : ($es_no_asistio ? 'No asistió' : 'Pendiente');
                        $color_estado = $es_asistio ? '#15803d' : ($es_no_asistio ? '#dc2626' : '#64748b');
                        $nombre_al = trim($al['alumno_nombre'] . ' ' . ($al['alumno_apellidos'] ?? ''));
                    ?>
                    <article class="card-alumno">
                        <h3><?php echo htmlspecialchars($nombre_al); ?></h3>
                        <p class="matricula">Matrícula &middot; <?php echo htmlspecialchars($al['alumno_matricula'] ?? 'N/A'); ?></p>
                        <p class="tema">Tema solicitado: <?php echo htmlspecialchars($al['tema'] ?? 'Asesoría general'); ?></p>

                        <input type="hidden" name="estado_cita[<?php echo (int)$al['id_cita']; ?>]" class="input-estado-cita" value="<?php echo $valor_inicial; ?>">

                        <div class="botones-asistencia">
                            <button type="button" class="btn-asistencia <?php echo $es_asistio ? 'seleccionado-si' : ''; ?>" data-estado="Asistio">Asistió</button>
                            <button type="button" class="btn-asistencia <?php echo $es_no_asistio ? 'seleccionado-no' : ''; ?>" data-estado="No asistio">No asistió</button>
                        </div>

                        <p class="estado-texto" style="color: <?php echo $color_estado; ?>;"><?php echo $texto_estado; ?></p>

                        <label class="label-obs">Observaciones</label>
                        <textarea name="observaciones[<?php echo (int)$al['id_cita']; ?>]" class="input-obs" placeholder="Agregar observaciones (opcional)"><?php echo htmlspecialchars($al['obs_cita'] ?? ''); ?></textarea>
                    </article>
                    <?php endforeach; ?>
                </div>

                <div class="acciones-guardar">
                    <button type="submit" class="btn-guardar">Guardar Asistencia</button>
                </div>
            </form>
            <?php endforeach; ?>
        <?php endif; ?>

        <footer class="footer-agenda">
            Asesoría Bot UP &middot; UPSLP &middot; Horarios de San Luis Potosí
        </footer>
    </main>

    <script>
        const botonesSesion = document.querySelectorAll('.card-sesion');
        const panelesSesion = document.querySelectorAll('.panel-pase-lista');
        const tituloFechaActiva = document.getElementById('titulo-fecha-activa');

        botonesSesion.forEach(boton => {
            boton.addEventListener('click', () => {
                botonesSesion.forEach(b => b.classList.remove('activa'));
                boton.classList.add('activa');

                if (tituloFechaActiva && boton.dataset.fecha) {
                    tituloFechaActiva.textContent = boton.dataset.fecha;
                }

                const sesionObjetivo = boton.getAttribute('data-sesion');
                panelesSesion.forEach(panel => {
                    if (panel.id === `sesion-${sesionObjetivo}`) {
                        panel.classList.remove('oculto');
                    } else {
                        panel.classList.add('oculto');
                    }
                });
            });
        });

        const botonesAsistencia = document.querySelectorAll('.btn-asistencia');
        botonesAsistencia.forEach(boton => {
            boton.addEventListener('click', () => {
                const tarjeta = boton.closest('.card-alumno');
                const grupoBotones = tarjeta.querySelectorAll('.btn-asistencia');
                const textoEstado = tarjeta.querySelector('.estado-texto');
                const inputHidden = tarjeta.querySelector('.input-estado-cita');
                const estado = boton.getAttribute('data-estado');

                grupoBotones.forEach(b => b.classList.remove('seleccionado-si', 'seleccionado-no'));
                inputHidden.value = estado;

                if (estado === 'Asistio') {
                    boton.classList.add('seleccionado-si');
                    textoEstado.textContent = 'Asistió';
                    textoEstado.style.color = '#15803d';
                } else {
                    boton.classList.add('seleccionado-no');
                    textoEstado.textContent = 'No asistió';
                    textoEstado.style.color = '#dc2626';
                }
            });
        });
    </script>
</body>
</html>