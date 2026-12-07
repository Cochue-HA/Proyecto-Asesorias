<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'conexion.php';

$id_usuario = (int)($_SESSION['id_usuario'] ?? 0);
$rol_actual = strtolower(trim($_SESSION['rol'] ?? ''));

if ($id_usuario <= 0 || !in_array($rol_actual, ['alumno', 'asesor', 'maestro', 'docente'], true)) {
    header("Location: index.html");
    exit;
}

$nombre_usuario = htmlspecialchars($_SESSION['nombre_completo'] ?? 'Usuario');
$es_alumno = ($rol_actual === 'alumno');
$url_panel = $es_alumno ? 'alumno.php' : 'maestro.php';

// Detectar columnas de usuarios para mostrar estado de Telegram si existen
$cols_usuarios = [];
if ($res_u = $conn->query("SHOW COLUMNS FROM usuarios")) {
    while ($col = $res_u->fetch_assoc()) {
        $cols_usuarios[$col['Field']] = $col;
    }
    $res_u->free();
}

$col_telegram = null;
foreach (['telegram_id', 'chat_id', 'id_telegram', 'telegram_chat_id'] as $posible_col) {
    if (isset($cols_usuarios[$posible_col])) {
        $col_telegram = $posible_col;
        break;
    }
}

$mensaje_alerta = '';
$tipo_alerta = '';

// Generar código de vinculación de 8 caracteres (vigencia de 15 minutos)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'generar_codigo') {
    try {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codigo_nuevo = '';
        for ($i = 0; $i < 8; $i++) {
            $codigo_nuevo .= $chars[random_int(0, strlen($chars) - 1)];
        }

        $fecha_expira = date('Y-m-d H:i:s', strtotime('+15 minutes'));

        // Marcar códigos previos no usados del usuario como usados para evitar confusión
        $stmt_prev = $conn->prepare("UPDATE codigos_vinculacion SET usado = 1 WHERE id_usuario = ? AND usado = 0");
        if ($stmt_prev) {
            $stmt_prev->bind_param("i", $id_usuario);
            $stmt_prev->execute();
            $stmt_prev->close();
        }

        $stmt_ins = $conn->prepare(
            "INSERT INTO codigos_vinculacion (id_usuario, codigo, usado, fecha_expira) VALUES (?, ?, 0, ?)"
        );
        if (!$stmt_ins) {
            throw new Exception("No se pudo preparar la inserción: " . $conn->error);
        }

        $stmt_ins->bind_param("iss", $id_usuario, $codigo_nuevo, $fecha_expira);
        if ($stmt_ins->execute()) {
            $mensaje_alerta = "Código generado: {$codigo_nuevo}. Envíaselo al bot de Telegram antes de que expire (15 min).";
            $tipo_alerta = "exito";
        } else {
            throw new Exception("Error al guardar código: " . $stmt_ins->error);
        }
        $stmt_ins->close();
    } catch (Throwable $e) {
        $mensaje_alerta = "Error al generar código de vinculación: " . $e->getMessage();
        $tipo_alerta = "error";
    }
}

// Consultar estado actual de Telegram si existe columna
$telegram_vinculado = false;
$valor_telegram = '';
if ($col_telegram !== null) {
    $stmt_tg = $conn->prepare("SELECT {$col_telegram} AS tg_val FROM usuarios WHERE id_usuario = ? LIMIT 1");
    if ($stmt_tg) {
        $stmt_tg->bind_param("i", $id_usuario);
        $stmt_tg->execute();
        $row_tg = $stmt_tg->get_result()->fetch_assoc();
        $stmt_tg->close();
        if ($row_tg && !empty($row_tg['tg_val'])) {
            $telegram_vinculado = true;
            $valor_telegram = (string)$row_tg['tg_val'];
        }
    }
}

// Consultar códigos recientes del usuario
$codigos_recientes = [];
$stmt_list = $conn->prepare(
    "SELECT id_codigo, codigo, usado, fecha_creacion, fecha_expira
     FROM codigos_vinculacion
     WHERE id_usuario = ?
     ORDER BY id_codigo DESC
     LIMIT 5"
);
if ($stmt_list) {
    $stmt_list->bind_param("i", $id_usuario);
    $stmt_list->execute();
    $res_list = $stmt_list->get_result();
    while ($fila = $res_list->fetch_assoc()) {
        $codigos_recientes[] = $fila;
    }
    $stmt_list->close();
}

session_write_close();
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vincular Telegram - Asesoría Bot UP</title>
    <link rel="stylesheet" href="<?php echo $es_alumno ? 'alumno.css' : 'maestro.css'; ?>">
    <style>
        .titulo-navbar { color: #FFFFFF; font-weight: 700; font-size: 1.05rem; letter-spacing: -0.01em; }
        .contenedor-tg { max-width: 820px; margin: 32px auto; padding: 0 20px; }
        .tarjeta-tg { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 24px; margin-bottom: 20px; }
        .tarjeta-tg h1 { font-size: 1.4rem; color: #04254e; margin-bottom: 6px; }
        .tarjeta-tg p { color: #64748b; font-size: 0.92rem; margin-bottom: 16px; }
        .alerta-banner { padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 0.92rem; font-weight: 500; }
        .alerta-exito { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alerta-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .btn-generar-tg { background: #003366; color: #ffffff; border: none; border-radius: 8px; padding: 10px 18px; font-weight: 600; font-size: 0.92rem; cursor: pointer; }
        .btn-generar-tg:hover { background: #002244; }
        .estado-tg { display: inline-block; padding: 5px 12px; border-radius: 999px; font-size: 0.82rem; font-weight: 600; margin-bottom: 14px; }
        .estado-ok { background: #dcfce7; color: #166534; }
        .estado-pendiente { background: #fef3c7; color: #92400e; }
        .tabla-codigos { width: 100%; border-collapse: collapse; font-size: 0.88rem; margin-top: 10px; }
        .tabla-codigos th, .tabla-codigos td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        .tabla-codigos th { background: #f8fafc; color: #475569; }
        .codigo-mono { font-family: monospace; font-size: 1rem; font-weight: 700; color: #04254e; letter-spacing: 0.08em; }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="nav-izquierda">
            <span class="logo-up notranslate" translate="no">UP</span>
            <span class="titulo-navbar">Asesoría Bot UP</span>
        </div>

        <div class="nav-centro">
            <?php if ($es_alumno): ?>
                <a href="alumno.php" class="nav-link">Buscar Asesorías</a>
                <a href="citas_alumnos.php" class="nav-link">Mis Citas</a>
            <?php else: ?>
                <a href="maestro.php" class="nav-link">Mis Horarios</a>
            <?php endif; ?>
            <a href="vincular_telegram.php" class="nav-link activo">Vincular Telegram</a>
        </div>

        <div class="nav-derecha">
            <a href="logout.php" class="btn-salir">Cerrar Sesión &rarr;</a>
        </div>
    </nav>

    <main class="contenedor-tg">
        <div class="tarjeta-tg">
            <h1>Vincular cuenta con Telegram</h1>
            <p>Hola, <strong><?php echo $nombre_usuario; ?></strong>. Genera un código temporal de 8 caracteres para enlazar tu cuenta con el bot de Asesoría Bot UP.</p>

            <?php if ($col_telegram !== null): ?>
                <?php if ($telegram_vinculado): ?>
                    <div class="estado-tg estado-ok">Telegram vinculado (<?php echo htmlspecialchars($valor_telegram); ?>)</div>
                <?php else: ?>
                    <div class="estado-tg estado-pendiente">Telegram aún no vinculado</div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($mensaje_alerta !== ''): ?>
                <div class="alerta-banner <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                    <?php echo htmlspecialchars($mensaje_alerta); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="vincular_telegram.php">
                <input type="hidden" name="accion" value="generar_codigo">
                <button type="submit" class="btn-generar-tg">Generar código de vinculación</button>
            </form>
        </div>

        <div class="tarjeta-tg">
            <h2 style="font-size:1.1rem; color:#04254e; margin-bottom:8px;">Últimos códigos generados</h2>
            <table class="tabla-codigos">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Estado</th>
                        <th>Expira</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($codigos_recientes) === 0): ?>
                        <tr>
                            <td colspan="3" style="color:#64748b; text-align:center;">Aún no has generado códigos.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($codigos_recientes as $c):
                            $expirado = (strtotime($c['fecha_expira']) < time());
                            $estado_txt = ((int)$c['usado'] === 1) ? 'Usado' : ($expirado ? 'Expirado' : 'Activo');
                        ?>
                            <tr>
                                <td><span class="codigo-mono"><?php echo htmlspecialchars($c['codigo']); ?></span></td>
                                <td><?php echo htmlspecialchars($estado_txt); ?></td>
                                <td><?php echo htmlspecialchars($c['fecha_expira']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>