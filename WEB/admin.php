<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'conexion.php';

if (!isset($_SESSION['id_usuario']) or $_SESSION['rol'] !== 'administrador') {
    header("Location: index.html");
    exit;
}

$nombre_admin = htmlspecialchars($_SESSION['nombre_completo'] ?? 'Administrador');

// Detectar si horarios tiene columna estado
$tiene_estado_h = false;
if ($res_ch = $conn->query("SHOW COLUMNS FROM horarios LIKE 'estado'")) {
    $tiene_estado_h = ($res_ch->num_rows > 0);
    $res_ch->free();
}

// 1. KPI: Total de asesorías (citas registradas)
$total_citas = 0;
$citas_asistidas = 0;
$citas_canceladas = 0;
$citas_evaluadas = 0;

if ($res_kpi = $conn->query("SELECT estado, COUNT(*) AS total FROM citas GROUP BY estado")) {
    while ($row = $res_kpi->fetch_assoc()) {
        $est = strtolower($row['estado']);
        $cant = (int)$row['total'];
        $total_citas += $cant;

        if (in_array($est, ['completada', 'asistio', 'finalizada'])) {
            $citas_asistidas += $cant;
            $citas_evaluadas += $cant;
        } elseif (in_array($est, ['no_asistio', 'inasistencia', 'ausente'])) {
            $citas_evaluadas += $cant;
        } elseif ($est === 'cancelada') {
            $citas_canceladas += $cant;
        }
    }
    $res_kpi->free();
}

$porcentaje_asistencia = ($citas_evaluadas > 0)
    ? round(($citas_asistidas / $citas_evaluadas) * 100)
    : ($total_citas > 0 ? 100 : 0);

$tasa_cancelacion = ($total_citas > 0)
    ? round(($citas_canceladas / $total_citas) * 100)
    : 0;

// 2. Demanda por materia (basado en citas y horarios)
$demanda_materias = [];
$sql_dem = "SELECT m.nombre AS materia,
                   COUNT(c.id_cita) AS total_citas,
                   COUNT(DISTINCT h.id_horario) AS total_horarios
            FROM materias m
            LEFT JOIN horarios h ON h.id_materia = m.id_materia
            LEFT JOIN citas c ON c.id_horario = h.id_horario AND c.estado != 'cancelada'
            GROUP BY m.id_materia, m.nombre
            ORDER BY total_citas DESC, total_horarios DESC, m.nombre ASC";

if ($res_dem = $conn->query($sql_dem)) {
    while ($row = $res_dem->fetch_assoc()) {
        $demanda_materias[] = [
            'materia' => $row['materia'],
            'total_citas' => (int)$row['total_citas'],
            'total_horarios' => (int)$row['total_horarios']
        ];
    }
    $res_dem->free();
}

$materia_top = 'Sin registros';
$materia_top_cant = 0;
if (count($demanda_materias) > 0) {
    $materia_top = $demanda_materias[0]['materia'];
    $materia_top_cant = $demanda_materias[0]['total_citas'];
}
$max_barra = max(1, $materia_top_cant);

// 3. Últimas sesiones (horarios con su asesor, materia, estado y % asistencia)
$ultimas_sesiones = [];
$lista_materias_filtro = [];

$sql_ses = "SELECT h.id_horario, h.fecha, h.hora_inicio, h.hora_fin" .
           ($tiene_estado_h ? ", h.estado AS estado_h" : ", 'disponible' AS estado_h") . ",
            m.nombre AS materia,
            CONCAT(u.nombre, ' ', COALESCE(u.apellidos, '')) AS asesor,
            COUNT(c.id_cita) AS total_inscritos,
            SUM(CASE WHEN c.estado IN ('completada', 'asistio', 'finalizada') THEN 1 ELSE 0 END) AS asistieron,
            SUM(CASE WHEN c.estado IN ('completada', 'asistio', 'finalizada', 'no_asistio', 'inasistencia', 'ausente') THEN 1 ELSE 0 END) AS evaluados,
            SUM(CASE WHEN c.estado = 'cancelada' THEN 1 ELSE 0 END) AS canceladas
            FROM horarios h
            INNER JOIN materias m ON h.id_materia = m.id_materia
            INNER JOIN usuarios u ON h.id_asesor = u.id_usuario
            LEFT JOIN citas c ON c.id_horario = h.id_horario
            GROUP BY h.id_horario
            ORDER BY h.fecha DESC, h.hora_inicio DESC
            LIMIT 25";

if ($res_ses = $conn->query($sql_ses)) {
    while ($row = $res_ses->fetch_assoc()) {
        $total_ins = (int)$row['total_inscritos'];
        $asist = (int)$row['asistieron'];
        $eval = (int)$row['evaluados'];
        $canc = (int)$row['canceladas'];
        $est_h = strtolower($row['estado_h'] ?? '');

        if ($est_h === 'cancelado' or ($total_ins > 0 and $canc === $total_ins)) {
            $estado_texto = 'Cancelada';
            $asistencia_texto = '—';
        } elseif ($eval > 0) {
            $estado_texto = 'Completada';
            $asistencia_texto = round(($asist / $eval) * 100) . '%';
        } else {
            $estado_texto = ($row['fecha'] < date('Y-m-d')) ? 'Finalizada' : 'Programada';
            $asistencia_texto = ($total_ins > 0) ? 'Pendiente' : 'Sin inscritos';
        }

        $row['estado_texto'] = $estado_texto;
        $row['asistencia_texto'] = $asistencia_texto;
        $ultimas_sesiones[] = $row;
        $lista_materias_filtro[$row['materia']] = true;
    }
    $res_ses->free();
}

// Exportar CSV real si se solicita por GET (?exportar=csv)
if (isset($_GET['exportar']) and $_GET['exportar'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reporte_asesorias_upslp_' . date('Y-m-d') . '.csv"');
    $salida = fopen('php://output', 'w');
    fprintf($salida, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8 para Excel

    fputcsv($salida, ['REPORTE GENERAL - ASESORIA BOT UP (UPSLP)']);
    fputcsv($salida, ['Total Citas', 'Porcentaje Asistencia', 'Materia Mas Solicitada', 'Tasa Cancelacion']);
    fputcsv($salida, [$total_citas, $porcentaje_asistencia . '%', $materia_top, $tasa_cancelacion . '%']);
    fputcsv($salida, []);
    fputcsv($salida, ['Materia', 'Asesor', 'Fecha', 'Horario', 'Estado', 'Asistencia']);

    foreach ($ultimas_sesiones as $s) {
        fputcsv($salida, [
            $s['materia'],
            trim($s['asesor']),
            $s['fecha'],
            substr($s['hora_inicio'], 0, 5) . ' - ' . substr($s['hora_fin'], 0, 5),
            $s['estado_texto'],
            $s['asistencia_texto']
        ]);
    }
    fclose($salida);
    exit;
}

session_write_close();

function formatearFechaCorta($fecha) {
    $meses = ['01'=>'ene','02'=>'feb','03'=>'mar','04'=>'abr','05'=>'may','06'=>'jun','07'=>'jul','08'=>'ago','09'=>'sep','10'=>'oct','11'=>'nov','12'=>'dic'];
    $ts = strtotime($fecha);
    return date('j', $ts) . ' ' . ($meses[date('m', $ts)] ?? date('m', $ts)) . ' ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes y Métricas - Asesoría Bot UP</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body>

    <div class="layout-admin">
        <!-- BARRA LATERAL IZQUIERDA -->
        <aside class="sidebar">
            <div class="sidebar-top">
                <div class="sidebar-brand">
                    <span class="logo-up notranslate" translate="no">UP</span>
                    <span class="titulo-app">Asesoría Bot UP</span>
                    <span class="subtitulo-app">COORDINACIÓN ACADÉMICA</span>
                </div>

                <nav class="sidebar-menu">
                    <a href="admin.php" class="menu-item activo">Reportes y Métricas</a>
                    <a href="admin_materias.php" class="menu-item">Materias</a>
                    <a href="admin_asesores.php" class="menu-item">Asesores</a>
                </nav>
            </div>

            <div class="sidebar-bottom">
                <p style="font-size: 0.82rem; color: #CBD5E1; margin-bottom: 10px;">Sesión: <strong><?php echo $nombre_admin; ?></strong></p>
                <a href="logout.php" class="btn-cerrar-sesion">Cerrar Sesión</a>
                <p class="sidebar-footer">UPSLP &middot; Administración</p>
            </div>
        </aside>

        <!-- CONTENIDO PRINCIPAL -->
        <main class="contenido-admin">
            <header class="encabezado-admin">
                <span class="etiqueta-superior">ADMINISTRACIÓN &middot; UPSLP</span>
                <h1>Reportes y Métricas</h1>
                <p>Resumen actualizado al <?php echo formatearFechaCorta(date('Y-m-d')); ?></p>
            </header>

            <!-- 4 TARJETAS DE KPI -->
            <section class="grid-kpis">
                <article class="card-kpi">
                    <span class="kpi-label">Total Asesorías</span>
                    <p class="kpi-valor"><?php echo $total_citas; ?></p>
                    <span class="kpi-nota">Citas registradas</span>
                </article>

                <article class="card-kpi">
                    <span class="kpi-label">% Asistencia</span>
                    <p class="kpi-valor"><?php echo $porcentaje_asistencia; ?>%</p>
                    <span class="kpi-nota">Sobre sesiones evaluadas</span>
                </article>

                <article class="card-kpi">
                    <span class="kpi-label">Materia más solicitada</span>
                    <p class="kpi-valor texto-materia"><?php echo htmlspecialchars($materia_top); ?></p>
                    <span class="kpi-nota"><?php echo $materia_top_cant; ?> <?php echo $materia_top_cant === 1 ? 'asesoría' : 'asesorías'; ?></span>
                </article>

                <article class="card-kpi">
                    <span class="kpi-label">Tasa de cancelación</span>
                    <p class="kpi-valor"><?php echo $tasa_cancelacion; ?>%</p>
                    <span class="kpi-nota">Sobre citas totales</span>
                </article>
            </section>

            <!-- DEMANDA POR MATERIA -->
            <section class="tarjeta-blanca">
                <h2>Demanda por materia</h2>
                <p class="subtitulo-tarjeta"><?php echo $total_citas; ?> asesorías activas/completadas &middot; Catálogo UPSLP</p>

                <div class="lista-barras">
                    <?php if (count($demanda_materias) === 0): ?>
                        <p style="color: #64748B;">No hay materias registradas todavía.</p>
                    <?php else: ?>
                        <?php foreach ($demanda_materias as $idx => $dm):
                            $porcentaje_barra = ($dm['total_citas'] > 0) ? round(($dm['total_citas'] / $max_barra) * 100) : 4;
                            $color_barra = ($idx === 0 and $dm['total_citas'] > 0) ? 'naranja' : 'azul';
                        ?>
                        <div class="item-barra">
                            <div class="barra-info">
                                <span><?php echo htmlspecialchars($dm['materia']); ?></span>
                                <strong><?php echo $dm['total_citas']; ?></strong>
                            </div>
                            <div class="barra-fondo">
                                <div class="barra-relleno <?php echo $color_barra; ?>" style="width: <?php echo $porcentaje_barra; ?>%;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- ÚLTIMAS SESIONES -->
            <section class="tarjeta-blanca">
                <h2>Últimas sesiones</h2>
                <p class="subtitulo-tarjeta" id="texto-conteo">Mostrando <?php echo count($ultimas_sesiones); ?> sesiones &middot; Datos en tiempo real.</p>

                <div class="controles-tabla">
                    <div class="caja-select">
                        <label for="filtro-sesion-materia">Materia:</label>
                        <select id="filtro-sesion-materia">
                            <option value="Todas">Todas</option>
                            <?php foreach (array_keys($lista_materias_filtro) as $mat_f): ?>
                                <option value="<?php echo htmlspecialchars($mat_f); ?>"><?php echo htmlspecialchars($mat_f); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <a href="admin.php?exportar=csv" class="btn-exportar" id="btn-exportar" style="text-decoration: none; display: inline-block;">Exportar Reporte (CSV)</a>
                    <span class="aviso-exportar" id="aviso-exportar"></span>
                </div>

                <div class="tabla-responsive">
                    <table class="tabla-sesiones">
                        <thead>
                            <tr>
                                <th>Materia</th>
                                <th>Asesor</th>
                                <th>Fecha</th>
                                <th>Estado</th>
                                <th>Asistencia</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpo-sesiones">
                            <?php if (count($ultimas_sesiones) === 0): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: #64748B; padding: 24px;">No hay sesiones registradas aún.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ultimas_sesiones as $s): ?>
                                <tr data-materia="<?php echo htmlspecialchars($s['materia']); ?>">
                                    <td class="col-materia"><?php echo htmlspecialchars($s['materia']); ?></td>
                                    <td><?php echo htmlspecialchars(trim($s['asesor'])); ?></td>
                                    <td><?php echo formatearFechaCorta($s['fecha']); ?></td>
                                    <td><?php echo htmlspecialchars($s['estado_texto']); ?></td>
                                    <td><?php echo htmlspecialchars($s['asistencia_texto']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer class="footer-admin">
                Asesoría Bot UP &middot; Coordinación Académica UPSLP
            </footer>
        </main>
    </div>

    <script>
        const filtroMateria = document.getElementById('filtro-sesion-materia');
        const filas = document.querySelectorAll('#cuerpo-sesiones tr[data-materia]');
        const textoConteo = document.getElementById('texto-conteo');

        if (filtroMateria) {
            filtroMateria.addEventListener('change', () => {
                const seleccionada = filtroMateria.value;
                let visibles = 0;

                filas.forEach(fila => {
                    if (seleccionada === 'Todas' || fila.dataset.materia === seleccionada) {
                        fila.style.display = '';
                        visibles++;
                    } else {
                        fila.style.display = 'none';
                    }
                });

                textoConteo.textContent = `Mostrando ${visibles} sesiones · Datos en tiempo real.`;
            });
        }

        const btnExportar = document.getElementById('btn-exportar');
        const avisoExportar = document.getElementById('aviso-exportar');
        if (btnExportar && avisoExportar) {
            btnExportar.addEventListener('click', () => {
                avisoExportar.textContent = '✓ Descargando reporte CSV...';
                setTimeout(() => {
                    avisoExportar.textContent = '';
                }, 3000);
            });
        }
    </script>
</body>
</html>