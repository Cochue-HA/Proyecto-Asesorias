<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'conexion.php';

$id_usuario = $_SESSION['id_usuario'] ?? null;
$rol_actual = strtolower(trim($_SESSION['rol'] ?? ''));

if (!$id_usuario || ($rol_actual !== 'administrador' && $rol_actual !== 'admin')) {
    header("Location: index.html");
    exit;
}

$nombre_admin = htmlspecialchars($_SESSION['nombre_completo'] ?? 'Administrador');
$seccion_activa = $_GET['tab'] ?? 'reportes';
if (!in_array($seccion_activa, ['reportes', 'materias', 'asesores', 'alumnos'], true)) {
    $seccion_activa = 'reportes';
}

$mensaje_alerta = '';
$tipo_alerta = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Registrar nuevo alumno en `usuarios`
    if ($accion === 'registrar_alumno') {
        $seccion_activa = 'alumnos';
        $matricula = trim((string)($_POST['matricula'] ?? ''));
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $apellidos = trim((string)($_POST['apellidos'] ?? ''));
        $correo = trim((string)($_POST['correo'] ?? ''));
        $password_plano = (string)($_POST['password'] ?? '');

        if ($matricula === '' || $nombre === '' || $apellidos === '' || $correo === '' || $password_plano === '') {
            $mensaje_alerta = "Completa matrícula, nombre, apellidos, correo y contraseña.";
            $tipo_alerta = "error";
        } else {
            $st_dup = $conn->prepare("SELECT 1 FROM usuarios WHERE matricula = ? OR correo = ? LIMIT 1");
            $duplicado = false;
            if ($st_dup) {
                $st_dup->bind_param("ss", $matricula, $correo);
                $st_dup->execute();
                $duplicado = (bool)$st_dup->get_result()->fetch_row();
                $st_dup->close();
            }

            if ($duplicado) {
                $mensaje_alerta = "Ya existe un usuario con esa matrícula o correo.";
                $tipo_alerta = "error";
            } else {
                $hash = password_hash($password_plano, PASSWORD_DEFAULT);
                $st_ins = $conn->prepare(
                    "INSERT INTO usuarios (nombre, apellidos, correo, password_hash, rol, matricula, activo)
                     VALUES (?, ?, ?, ?, 'alumno', ?, 1)"
                );
                if ($st_ins) {
                    $st_ins->bind_param("sssss", $nombre, $apellidos, $correo, $hash, $matricula);
                    if ($st_ins->execute()) {
                        $mensaje_alerta = "Alumno registrado correctamente: {$nombre} {$apellidos} ({$matricula}).";
                        $tipo_alerta = "exito";
                    } else {
                        $mensaje_alerta = "Error al registrar alumno: " . $st_ins->error;
                        $tipo_alerta = "error";
                    }
                    $st_ins->close();
                }
            }
        }
    }

    // 2. Eliminar alumno desde `usuarios`
    if ($accion === 'eliminar_alumno') {
        $seccion_activa = 'alumnos';
        $id_alumno_del = (int)($_POST['id_usuario'] ?? 0);

        if ($id_alumno_del <= 0) {
            $mensaje_alerta = "Alumno no válido para eliminar.";
            $tipo_alerta = "error";
        } else {
            $conn->begin_transaction();
            try {
                $st_citas = $conn->prepare("DELETE FROM citas WHERE id_alumno = ?");
                if ($st_citas) {
                    $st_citas->bind_param("i", $id_alumno_del);
                    $st_citas->execute();
                    $st_citas->close();
                }

                $st_notif = $conn->prepare("DELETE FROM notificaciones WHERE id_usuario = ?");
                if ($st_notif) {
                    $st_notif->bind_param("i", $id_alumno_del);
                    $st_notif->execute();
                    $st_notif->close();
                }

                $st_del = $conn->prepare("DELETE FROM usuarios WHERE id_usuario = ? AND rol = 'alumno'");
                if ($st_del) {
                    $st_del->bind_param("i", $id_alumno_del);
                    $st_del->execute();

                    if ($st_del->affected_rows > 0) {
                        $conn->commit();
                        $mensaje_alerta = "Alumno eliminado correctamente.";
                        $tipo_alerta = "exito";
                    } else {
                        $conn->rollback();
                        $mensaje_alerta = "No se encontró el alumno o ya fue eliminado.";
                        $tipo_alerta = "error";
                    }
                    $st_del->close();
                } else {
                    $conn->rollback();
                    $mensaje_alerta = "No se pudo preparar la eliminación del alumno.";
                    $tipo_alerta = "error";
                }
            } catch (Throwable $e) {
                $conn->rollback();
                $mensaje_alerta = "Error al eliminar alumno: " . $e->getMessage();
                $tipo_alerta = "error";
            }
        }
    }

    // 3. Registrar nuevo asesor / maestro en `usuarios`
    if ($accion === 'registrar_asesor') {
        $seccion_activa = 'asesores';
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $apellidos = trim((string)($_POST['apellidos'] ?? ''));
        $correo = trim((string)($_POST['correo'] ?? ''));
        $password_plano = (string)($_POST['password'] ?? '');

        if ($nombre === '' || $apellidos === '' || $correo === '' || $password_plano === '') {
            $mensaje_alerta = "Completa nombre, apellidos, correo y contraseña del asesor.";
            $tipo_alerta = "error";
        } else {
            $st_dup = $conn->prepare("SELECT 1 FROM usuarios WHERE correo = ? LIMIT 1");
            $duplicado = false;
            if ($st_dup) {
                $st_dup->bind_param("s", $correo);
                $st_dup->execute();
                $duplicado = (bool)$st_dup->get_result()->fetch_row();
                $st_dup->close();
            }

            if ($duplicado) {
                $mensaje_alerta = "Ya existe un usuario registrado con ese correo.";
                $tipo_alerta = "error";
            } else {
                $hash = password_hash($password_plano, PASSWORD_DEFAULT);
                $st_ins = $conn->prepare(
                    "INSERT INTO usuarios (nombre, apellidos, correo, password_hash, rol, matricula, activo)
                     VALUES (?, ?, ?, ?, 'asesor', NULL, 1)"
                );
                if ($st_ins) {
                    $st_ins->bind_param("ssss", $nombre, $apellidos, $correo, $hash);
                    if ($st_ins->execute()) {
                        $mensaje_alerta = "Asesor registrado correctamente: {$nombre} {$apellidos} ({$correo}).";
                        $tipo_alerta = "exito";
                    } else {
                        $mensaje_alerta = "Error al registrar asesor: " . $st_ins->error;
                        $tipo_alerta = "error";
                    }
                    $st_ins->close();
                }
            }
        }
    }

    // 4. Asignar asesor a materia en `asesor_materia`
    if ($accion === 'asignar_asesor_materia') {
        $seccion_activa = 'asesores';
        $id_asesor_sel = (int)($_POST['id_asesor'] ?? 0);
        $id_materia_sel = (int)($_POST['id_materia'] ?? 0);

        if ($id_asesor_sel <= 0 || $id_materia_sel <= 0) {
            $mensaje_alerta = "Selecciona un asesor y una materia.";
            $tipo_alerta = "error";
        } else {
            $st_as = $conn->prepare("INSERT IGNORE INTO asesor_materia (id_asesor, id_materia) VALUES (?, ?)");
            if ($st_as) {
                $st_as->bind_param("ii", $id_asesor_sel, $id_materia_sel);
                if ($st_as->execute()) {
                    $mensaje_alerta = "Materia asignada al asesor correctamente.";
                    $tipo_alerta = "exito";
                } else {
                    $mensaje_alerta = "Error al asignar materia: " . $st_as->error;
                    $tipo_alerta = "error";
                }
                $st_as->close();
            }
        }
    }

    // 5. Crear nueva materia en `materias`
    if ($accion === 'crear_materia') {
        $seccion_activa = 'materias';
        $clave = strtoupper(trim((string)($_POST['clave'] ?? '')));
        $nombre_materia = trim((string)($_POST['nombre_materia'] ?? ''));

        if ($clave === '' || $nombre_materia === '') {
            $mensaje_alerta = "Completa la clave y el nombre de la materia.";
            $tipo_alerta = "error";
        } else {
            $st_m = $conn->prepare("INSERT INTO materias (clave, nombre, activa) VALUES (?, ?, 1)");
            if ($st_m) {
                $st_m->bind_param("ss", $clave, $nombre_materia);
                if ($st_m->execute()) {
                    $mensaje_alerta = "Materia '{$nombre_materia}' ({$clave}) registrada correctamente.";
                    $tipo_alerta = "exito";
                } else {
                    $mensaje_alerta = "Error al registrar materia: " . $st_m->error;
                    $tipo_alerta = "error";
                }
                $st_m->close();
            }
        }
    }
}

// Consultar materias
$materias = [];
if ($res_m = $conn->query("SELECT id_materia, clave, nombre, activa FROM materias ORDER BY nombre ASC")) {
    while ($row = $res_m->fetch_assoc()) $materias[] = $row;
    $res_m->free();
}

// Consultar asesores desde `usuarios`
$asesores = [];
if ($res_a = $conn->query("SELECT id_usuario, nombre, apellidos, correo, activo FROM usuarios WHERE rol = 'asesor' ORDER BY nombre ASC, apellidos ASC")) {
    while ($row = $res_a->fetch_assoc()) $asesores[] = $row;
    $res_a->free();
}

// Consultar alumnos desde `usuarios`
$alumnos = [];
if ($res_al = $conn->query("SELECT id_usuario, matricula, nombre, apellidos, correo, activo FROM usuarios WHERE rol = 'alumno' ORDER BY matricula ASC, nombre ASC")) {
    while ($row = $res_al->fetch_assoc()) $alumnos[] = $row;
    $res_al->free();
}

// Métricas generales desde la BD
$total_horarios = 0;
if ($rh = $conn->query("SELECT COUNT(*) AS total FROM horarios WHERE estado = 'activo'")) {
    $total_horarios = (int)($rh->fetch_assoc()['total'] ?? 0);
    $rh->free();
}

$total_citas = 0;
if ($rc = $conn->query("SELECT COUNT(*) AS total FROM citas")) {
    $total_citas = (int)($rc->fetch_assoc()['total'] ?? 0);
    $rc->free();
}

$citas_atendidas = 0;
if ($ra = $conn->query("SELECT COUNT(*) AS total FROM citas WHERE estado = 'atendida'")) {
    $citas_atendidas = (int)($ra->fetch_assoc()['total'] ?? 0);
    $ra->free();
}

$citas_canceladas = 0;
if ($rk = $conn->query("SELECT COUNT(*) AS total FROM citas WHERE estado = 'cancelada'")) {
    $citas_canceladas = (int)($rk->fetch_assoc()['total'] ?? 0);
    $rk->free();
}

$porc_asistencia = $total_citas > 0 ? round(($citas_atendidas / $total_citas) * 100) : 0;
$tasa_cancelacion = $total_citas > 0 ? round(($citas_canceladas / $total_citas) * 100) : 0;

session_write_close();
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administración - Asesoría Bot UP</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
        body { display: flex; min-height: 100vh; background: #f5f7fb; color: #0f172a; }

        .sidebar {
            width: 215px;
            background: #04254e;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 24px 14px;
            flex-shrink: 0;
        }
        .brand-logo { font-size: 20px; font-weight: 800; letter-spacing: 0.5px; padding: 0 10px; }
        .brand-title { font-size: 13.5px; font-weight: 700; padding: 8px 10px 2px; color: #ffffff; }
        .brand-sub { font-size: 9.5px; letter-spacing: 0.08em; text-transform: uppercase; color: #94a3b8; padding: 0 10px 24px; }

        .nav-menu { display: flex; flex-direction: column; gap: 6px; }
        .nav-item {
            display: block;
            padding: 10px 12px;
            border-radius: 7px;
            color: #cbd5e1;
            text-decoration: none;
            font-size: 12.5px;
            font-weight: 500;
        }
        .nav-item:hover { background: rgba(255,255,255,0.08); color: #ffffff; }
        .nav-item.active { background: #143663; color: #ffffff; font-weight: 600; }

        .sidebar-footer { padding: 12px 10px 0; border-top: 1px solid rgba(255,255,255,0.08); }
        .logout-link { display: block; color: #e2e8f0; text-decoration: none; font-size: 11.5px; margin-bottom: 8px; }
        .logout-link:hover { color: #ffffff; }
        .footer-meta { font-size: 9.5px; color: #64748b; }

        .main-panel { flex: 1; padding: 28px 34px; max-width: 1200px; }
        .top-kicker { font-size: 9.5px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #94a3b8; margin-bottom: 6px; }
        .page-heading { font-size: 26px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
        .page-sub { font-size: 11.5px; color: #64748b; margin-bottom: 22px; }

        .alerta { padding: 11px 15px; border-radius: 8px; font-size: 12.5px; margin-bottom: 18px; }
        .alerta-exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 18px; }
        .card-box {
            background: #ffffff;
            border: 1px solid #e6ebf2;
            border-radius: 10px;
            padding: 18px 20px;
            margin-bottom: 18px;
        }
        .kpi-box { margin-bottom: 0; padding: 16px 18px; }
        .kpi-label { font-size: 10.5px; color: #64748b; margin-bottom: 8px; }
        .kpi-value { font-size: 22px; font-weight: 700; color: #04254e; margin-bottom: 6px; }
        .kpi-note { font-size: 10px; color: #94a3b8; }

        .section-title { font-size: 14px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
        .section-sub { font-size: 10.5px; color: #94a3b8; margin-bottom: 16px; }

        .btn-naranja {
            background: #ea8900;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            padding: 8px 16px;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-naranja:hover { background: #d47b00; }

        .btn-eliminar-fila {
            background: #ffffff;
            color: #dc2626;
            border: 1px solid #fca5a5;
            border-radius: 6px;
            padding: 5px 11px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-eliminar-fila:hover {
            background: #fef2f2;
            border-color: #dc2626;
        }

        .form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; }
        .form-field label { display: block; font-size: 11.5px; font-weight: 600; color: #475569; margin-bottom: 5px; }
        .form-field input, .form-field select {
            width: 100%;
            padding: 8px 11px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 12.5px;
            color: #0f172a;
            background: #ffffff;
        }

        table.clean-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        table.clean-table th { background: #f8fafc; color: #64748b; font-weight: 600; text-align: left; padding: 9px 12px; border-bottom: 1px solid #e2e8f0; }
        table.clean-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; color: #334155; }

        @media (max-width: 900px) {
            body { flex-direction: column; }
            .sidebar { width: 100%; }
            .kpi-grid, .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div>
            <div class="brand-logo">UP</div>
            <div class="brand-title">Asesoría Bot UP</div>
            <div class="brand-sub">COORDINACIÓN ACADÉMICA</div>
            <nav class="nav-menu">
                <a href="admin_materias.php?tab=reportes" class="nav-item <?php echo $seccion_activa === 'reportes' ? 'active' : ''; ?>">Reportes y Métricas</a>
                <a href="admin_materias.php?tab=materias" class="nav-item <?php echo $seccion_activa === 'materias' ? 'active' : ''; ?>">Materias</a>
                <a href="admin_materias.php?tab=asesores" class="nav-item <?php echo $seccion_activa === 'asesores' ? 'active' : ''; ?>">Asesores</a>
                <a href="admin_materias.php?tab=alumnos" class="nav-item <?php echo $seccion_activa === 'alumnos' ? 'active' : ''; ?>">Alumnos</a>
            </nav>
        </div>
        <div class="sidebar-footer">
            <a href="logout.php" class="logout-link">Cerrar Sesión</a>
            <div class="footer-meta">UPSLP · Administración</div>
        </div>
    </aside>

    <main class="main-panel">
        <div class="top-kicker">ADMINISTRACIÓN · UPSLP</div>
        <h1 class="page-heading">
            <?php
            if ($seccion_activa === 'materias') echo 'Materias';
            elseif ($seccion_activa === 'asesores') echo 'Asesores';
            elseif ($seccion_activa === 'alumnos') echo 'Alumnos';
            else echo 'Reportes y Métricas';
            ?>
        </h1>
        <p class="page-sub">Panel de administración · <?php echo $nombre_admin; ?></p>

        <?php if ($mensaje_alerta !== ''): ?>
            <div class="alerta <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                <?php echo htmlspecialchars($mensaje_alerta); ?>
            </div>
        <?php endif; ?>

        <?php if ($seccion_activa === 'reportes'): ?>
            <div class="kpi-grid">
                <div class="card-box kpi-box">
                    <div class="kpi-label">Horarios Activos</div>
                    <div class="kpi-value"><?php echo $total_horarios; ?></div>
                    <div class="kpi-note">Sesiones disponibles</div>
                </div>
                <div class="card-box kpi-box">
                    <div class="kpi-label">% Asistencia</div>
                    <div class="kpi-value"><?php echo $porc_asistencia; ?>%</div>
                    <div class="kpi-note"><?php echo $citas_atendidas; ?> de <?php echo $total_citas; ?> citas</div>
                </div>
                <div class="card-box kpi-box">
                    <div class="kpi-label">Alumnos Activos</div>
                    <div class="kpi-value"><?php echo count($alumnos); ?></div>
                    <div class="kpi-note">Registrados en sistema</div>
                </div>
                <div class="card-box kpi-box">
                    <div class="kpi-label">Tasa de Cancelación</div>
                    <div class="kpi-value"><?php echo $tasa_cancelacion; ?>%</div>
                    <div class="kpi-note"><?php echo $citas_canceladas; ?> citas canceladas</div>
                </div>
            </div>

            <div class="card-box" style="margin-bottom:0;">
                <div class="section-title">Resumen del catálogo</div>
                <div class="section-sub"><?php echo count($materias); ?> materias activas · <?php echo count($asesores); ?> asesores registrados</div>
                <table class="clean-table">
                    <thead>
                        <tr>
                            <th>Clave</th>
                            <th>Materia</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($materias as $m): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($m['clave']); ?></td>
                                <td><strong><?php echo htmlspecialchars($m['nombre']); ?></strong></td>
                                <td><?php echo (int)$m['activa'] === 1 ? 'Activa' : 'Inactiva'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($seccion_activa === 'alumnos'): ?>
            <div class="card-box">
                <div class="section-title">Registrar Nuevo Alumno</div>
                <div class="section-sub">Captura matrícula, nombre, apellidos, correo y contraseña para habilitar su acceso.</div>
                <form method="POST" action="admin_materias.php?tab=alumnos">
                    <input type="hidden" name="accion" value="registrar_alumno">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="matricula">Matrícula</label>
                            <input type="text" name="matricula" id="matricula" placeholder="Ej. 178004" required>
                        </div>
                        <div class="form-field">
                            <label for="correo">Correo electrónico</label>
                            <input type="email" name="correo" id="correo" placeholder="alumno@upslp.edu.mx" required>
                        </div>
                        <div class="form-field">
                            <label for="nombre">Nombre(s)</label>
                            <input type="text" name="nombre" id="nombre" placeholder="Nombre" required>
                        </div>
                        <div class="form-field">
                            <label for="apellidos">Apellidos</label>
                            <input type="text" name="apellidos" id="apellidos" placeholder="Apellidos" required>
                        </div>
                        <div class="form-field">
                            <label for="password">Contraseña</label>
                            <input type="text" name="password" id="password" placeholder="Contraseña" required>
                        </div>
                    </div>
                    <div style="margin-top: 14px;">
                        <button type="submit" class="btn-naranja">Guardar Alumno</button>
                    </div>
                </form>
            </div>

            <div class="card-box" style="margin-bottom:0;">
                <div class="section-title">Alumnos Registrados (<?php echo count($alumnos); ?>)</div>
                <table class="clean-table">
                    <thead>
                        <tr>
                            <th>Matrícula</th>
                            <th>Nombre completo</th>
                            <th>Correo</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($alumnos) === 0): ?>
                            <tr><td colspan="4" style="text-align:center; color:#64748b;">No hay alumnos registrados.</td></tr>
                        <?php else: ?>
                            <?php foreach ($alumnos as $al): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($al['matricula'] ?: '—'); ?></td>
                                    <td><strong><?php echo htmlspecialchars($al['nombre'] . ' ' . $al['apellidos']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($al['correo']); ?></td>
                                    <td>
                                        <form method="POST" action="admin_materias.php?tab=alumnos" onsubmit="return confirm('¿Seguro que deseas eliminar a este alumno?');" style="display:inline;">
                                            <input type="hidden" name="accion" value="eliminar_alumno">
                                            <input type="hidden" name="id_usuario" value="<?php echo (int)$al['id_usuario']; ?>">
                                            <button type="submit" class="btn-eliminar-fila">Eliminar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($seccion_activa === 'asesores'): ?>
            <div class="card-box">
                <div class="section-title">Registrar Nuevo Asesor</div>
                <div class="section-sub">Crea una cuenta de asesor con nombre, apellidos, correo y contraseña.</div>
                <form method="POST" action="admin_materias.php?tab=asesores">
                    <input type="hidden" name="accion" value="registrar_asesor">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="nombre_as">Nombre(s)</label>
                            <input type="text" name="nombre" id="nombre_as" placeholder="Nombre" required>
                        </div>
                        <div class="form-field">
                            <label for="apellidos_as">Apellidos</label>
                            <input type="text" name="apellidos" id="apellidos_as" placeholder="Apellidos" required>
                        </div>
                        <div class="form-field">
                            <label for="correo_as">Correo electrónico</label>
                            <input type="email" name="correo" id="correo_as" placeholder="asesor@upslp.edu.mx" required>
                        </div>
                        <div class="form-field">
                            <label for="password_as">Contraseña</label>
                            <input type="text" name="password" id="password_as" placeholder="Contraseña" required>
                        </div>
                    </div>
                    <div style="margin-top: 14px;">
                        <button type="submit" class="btn-naranja">Guardar Asesor</button>
                    </div>
                </form>
            </div>

            <div class="card-box">
                <div class="section-title">Asignar Materia a Asesor</div>
                <div class="section-sub">Requisito para que el asesor pueda publicar horarios de esa materia.</div>
                <form method="POST" action="admin_materias.php?tab=asesores">
                    <input type="hidden" name="accion" value="asignar_asesor_materia">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="id_asesor">Asesor</label>
                            <select name="id_asesor" id="id_asesor" required>
                                <option value="">Selecciona un asesor</option>
                                <?php foreach ($asesores as $a): ?>
                                    <option value="<?php echo (int)$a['id_usuario']; ?>">
                                        <?php echo htmlspecialchars($a['nombre'] . ' ' . $a['apellidos']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="id_materia_asig">Materia</label>
                            <select name="id_materia" id="id_materia_asig" required>
                                <option value="">Selecciona una materia</option>
                                <?php foreach ($materias as $m): ?>
                                    <option value="<?php echo (int)$m['id_materia']; ?>">
                                        <?php echo htmlspecialchars($m['clave'] . ' - ' . $m['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div style="margin-top: 14px;">
                        <button type="submit" class="btn-naranja">Asignar Materia</button>
                    </div>
                </form>
            </div>

            <div class="card-box" style="margin-bottom:0;">
                <div class="section-title">Asesores Registrados (<?php echo count($asesores); ?>)</div>
                <table class="clean-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre completo</th>
                            <th>Correo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($asesores as $a): ?>
                            <tr>
                                <td><?php echo (int)$a['id_usuario']; ?></td>
                                <td><strong><?php echo htmlspecialchars($a['nombre'] . ' ' . $a['apellidos']); ?></strong></td>
                                <td><?php echo htmlspecialchars($a['correo']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($seccion_activa === 'materias'): ?>
            <div class="card-box">
                <div class="section-title">Nueva Materia</div>
                <form method="POST" action="admin_materias.php?tab=materias">
                    <input type="hidden" name="accion" value="crear_materia">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="clave">Clave</label>
                            <input type="text" name="clave" id="clave" placeholder="Ej. FIS-101" required>
                        </div>
                        <div class="form-field">
                            <label for="nombre_materia">Nombre de la materia</label>
                            <input type="text" name="nombre_materia" id="nombre_materia" placeholder="Nombre de la materia" required>
                        </div>
                    </div>
                    <div style="margin-top: 14px;">
                        <button type="submit" class="btn-naranja">Guardar Materia</button>
                    </div>
                </form>
            </div>

            <div class="card-box" style="margin-bottom:0;">
                <div class="section-title">Materias Registradas (<?php echo count($materias); ?>)</div>
                <table class="clean-table">
                    <thead>
                        <tr>
                            <th>Clave</th>
                            <th>Materia</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($materias as $m): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($m['clave']); ?></td>
                                <td><strong><?php echo htmlspecialchars($m['nombre']); ?></strong></td>
                                <td><?php echo (int)$m['activa'] === 1 ? 'Activa' : 'Inactiva'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>