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
$mensaje_alerta = '';
$tipo_alerta = '';

// Detectar columnas reales de la tabla usuarios
$cols_usuarios = [];
$res_cu = $conn->query("SHOW COLUMNS FROM usuarios");
if ($res_cu) {
    while ($r = $res_cu->fetch_assoc()) {
        $cols_usuarios[$r['Field']] = $r['Type'];
    }
    $res_cu->free();
}

$col_correo = isset($cols_usuarios['correo']) ? 'correo' : (isset($cols_usuarios['email']) ? 'email' : 'correo');
$col_pass = isset($cols_usuarios['contrasena']) ? 'contrasena' : (isset($cols_usuarios['password']) ? 'password' : (isset($cols_usuarios['password_hash']) ? 'password_hash' : 'contrasena'));
$tiene_apellidos = isset($cols_usuarios['apellidos']);
$col_emp = isset($cols_usuarios['id_empleado']) ? 'id_empleado' : (isset($cols_usuarios['matricula']) ? 'matricula' : '');
$col_materias_u = isset($cols_usuarios['especialidad']) ? 'especialidad' : (isset($cols_usuarios['materias_asignadas']) ? 'materias_asignadas' : '');

// 1. CREAR O EDITAR ASESOR
if ($_SERVER['REQUEST_METHOD'] === 'POST' and ($_POST['accion'] ?? '') === 'guardar_asesor') {
    $id_usuario = (int)($_POST['id_usuario'] ?? 0);
    $id_empleado = trim($_POST['id_empleado'] ?? '');
    $nombre_completo = trim($_POST['nombre'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $materias_txt = trim($_POST['materias'] ?? '');
    $nueva_pass = trim($_POST['nueva_contrasena'] ?? '');

    if ($nombre_completo === '' or $correo === '') {
        $mensaje_alerta = "El nombre completo y el correo institucional son obligatorios.";
        $tipo_alerta = "error";
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje_alerta = "Ingresa un correo institucional válido.";
        $tipo_alerta = "error";
    } else {
        // Separar nombre y apellidos si la tabla tiene columna apellidos
        $nombre_db = $nombre_completo;
        $apellidos_db = '';
        if ($tiene_apellidos) {
            $partes = preg_split('/\s+/', $nombre_completo, 2);
            $nombre_db = $partes[0];
            $apellidos_db = $partes[1] ?? '';
        }

        // Verificar si el correo ya pertenece a otro usuario
        $stmt_dup = $conn->prepare("SELECT id_usuario FROM usuarios WHERE LOWER($col_correo) = LOWER(?) AND id_usuario != ? LIMIT 1");
        $stmt_dup->bind_param("si", $correo, $id_usuario);
        $stmt_dup->execute();
        $correo_ocupado = ($stmt_dup->get_result()->num_rows > 0);
        $stmt_dup->close();

        if ($correo_ocupado) {
            $mensaje_alerta = "Ya existe otro usuario registrado con el correo $correo.";
            $tipo_alerta = "error";
        } elseif ($id_usuario > 0) {
            // EDITAR ASESOR EXISTENTE
            $campos = ["nombre = ?", "$col_correo = ?"];
            $tipos = "ss";
            $valores = [$nombre_db, $correo];

            if ($tiene_apellidos) {
                $campos[] = "apellidos = ?";
                $tipos .= "s";
                $valores[] = $apellidos_db;
            }
            if ($col_emp !== '') {
                $campos[] = "$col_emp = ?";
                $tipos .= "s";
                $valores[] = $id_empleado;
            }
            if ($col_materias_u !== '') {
                $campos[] = "$col_materias_u = ?";
                $tipos .= "s";
                $valores[] = $materias_txt;
            }
            if ($nueva_pass !== '') {
                $campos[] = "$col_pass = ?";
                $tipos .= "s";
                $valores[] = password_hash($nueva_pass, PASSWORD_DEFAULT);
            }

            $tipos .= "i";
            $valores[] = $id_usuario;

            $sql_upd = "UPDATE usuarios SET " . implode(', ', $campos) . " WHERE id_usuario = ? AND rol = 'asesor'";
            $stmt_u = $conn->prepare($sql_upd);
            $stmt_u->bind_param($tipos, ...$valores);

            if ($stmt_u->execute()) {
                $mensaje_alerta = "Datos del asesor actualizados correctamente.";
                $tipo_alerta = "exito";
            } else {
                $mensaje_alerta = "Error al actualizar asesor: " . $stmt_u->error;
                $tipo_alerta = "error";
            }
            $stmt_u->close();
        } else {
            // CREAR NUEVO ASESOR
            $pass_usar = ($nueva_pass !== '') ? $nueva_pass : 'password';
            $hash_pass = password_hash($pass_usar, PASSWORD_DEFAULT);

            $cols_ins = ["nombre", $col_correo, $col_pass, "rol"];
            $placeholders = ["?", "?", "?", "'asesor'"];
            $tipos = "sss";
            $valores = [$nombre_db, $correo, $hash_pass];

            if ($tiene_apellidos) {
                $cols_ins[] = "apellidos";
                $placeholders[] = "?";
                $tipos .= "s";
                $valores[] = $apellidos_db;
            }
            if ($col_emp !== '') {
                $cols_ins[] = $col_emp;
                $placeholders[] = "?";
                $tipos .= "s";
                $valores[] = $id_empleado;
            }
            if ($col_materias_u !== '') {
                $cols_ins[] = $col_materias_u;
                $placeholders[] = "?";
                $tipos .= "s";
                $valores[] = $materias_txt;
            }

            $sql_ins = "INSERT INTO usuarios (" . implode(', ', $cols_ins) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmt_i = $conn->prepare($sql_ins);
            $stmt_i->bind_param($tipos, ...$valores);

            if ($stmt_i->execute()) {
                $mensaje_alerta = "¡Asesor registrado correctamente! Contraseña inicial: $pass_usar";
                $tipo_alerta = "exito";
            } else {
                $mensaje_alerta = "Error al registrar asesor: " . $stmt_i->error;
                $tipo_alerta = "error";
            }
            $stmt_i->close();
        }
    }
}

// 2. ELIMINAR ASESOR
if ($_SERVER['REQUEST_METHOD'] === 'POST' and ($_POST['accion'] ?? '') === 'eliminar_asesor') {
    $id_usuario = (int)($_POST['id_usuario'] ?? 0);

    if ($id_usuario > 0) {
        $stmt_chk = $conn->prepare("SELECT COUNT(*) AS total FROM horarios WHERE id_asesor = ?");
        $stmt_chk->bind_param("i", $id_usuario);
        $stmt_chk->execute();
        $en_uso = (int)$stmt_chk->get_result()->fetch_assoc()['total'];
        $stmt_chk->close();

        if ($en_uso > 0) {
            $mensaje_alerta = "No se puede eliminar este asesor porque tiene $en_uso horario(s) publicados en el historial.";
            $tipo_alerta = "error";
        } else {
            $stmt_d = $conn->prepare("DELETE FROM usuarios WHERE id_usuario = ? AND rol = 'asesor'");
            $stmt_d->bind_param("i", $id_usuario);
            if ($stmt_d->execute() and $stmt_d->affected_rows > 0) {
                $mensaje_alerta = "Asesor eliminado del sistema.";
                $tipo_alerta = "exito";
            } else {
                $mensaje_alerta = "No se pudo eliminar el asesor.";
                $tipo_alerta = "error";
            }
            $stmt_d->close();
        }
    }
}

// Cargar asesores + materias donde imparten horarios
$asesores = [];
$sql_list = "SELECT u.*,
             GROUP_CONCAT(DISTINCT m.nombre ORDER BY m.nombre SEPARATOR ', ') AS materias_horarios
             FROM usuarios u
             LEFT JOIN horarios h ON h.id_asesor = u.id_usuario
             LEFT JOIN materias m ON h.id_materia = m.id_materia
             WHERE u.rol = 'asesor'
             GROUP BY u.id_usuario
             ORDER BY u.id_usuario ASC";

if ($res_list = $conn->query($sql_list)) {
    while ($fila = $res_list->fetch_assoc()) {
        $id_emp_mostrar = ($col_emp !== '' and !empty($fila[$col_emp]))
            ? $fila[$col_emp]
            : ('EMP-' . str_pad((string)$fila['id_usuario'], 4, '0', STR_PAD_LEFT));

        $nombre_mostrar = trim($fila['nombre'] . ' ' . ($fila['apellidos'] ?? ''));
        $correo_mostrar = $fila[$col_correo] ?? '';

        $mat_guardadas = ($col_materias_u !== '' and !empty($fila[$col_materias_u])) ? trim($fila[$col_materias_u]) : '';
        $mat_reales = trim($fila['materias_horarios'] ?? '');

        if ($mat_guardadas !== '' and $mat_reales !== '') {
            $materias_mostrar = $mat_guardadas . ' (' . $mat_reales . ')';
        } elseif ($mat_reales !== '') {
            $materias_mostrar = $mat_reales;
        } elseif ($mat_guardadas !== '') {
            $materias_mostrar = $mat_guardadas;
        } else {
            $materias_mostrar = 'Sin horarios publicados aún';
        }

        $fila['id_emp_mostrar'] = $id_emp_mostrar;
        $fila['nombre_mostrar'] = $nombre_mostrar;
        $fila['correo_mostrar'] = $correo_mostrar;
        $fila['materias_mostrar'] = $materias_mostrar;
        $fila['materias_raw'] = $mat_guardadas !== '' ? $mat_guardadas : $mat_reales;
        $asesores[] = $fila;
    }
    $res_list->free();
}

session_write_close();
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asesores - Asesoría Bot UP</title>
    <link rel="stylesheet" href="admin_asesores.css">
    <style>
        .alerta-banner { padding: 12px 16px; border-radius: 10px; margin-bottom: 20px; font-size: 0.92rem; font-weight: 500; }
        .alerta-exito { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alerta-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
        .modal-fondo { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
        .modal-caja { background: #fff; border-radius: 14px; max-width: 420px; width: 100%; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15); }
        .modal-caja h2 { margin-top: 0; color: #003366; font-size: 1.2rem; }
        .modal-detalle { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 12px; margin: 14px 0; font-size: 0.9rem; line-height: 1.5; color: #334155; }
        .modal-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .btn-secundario-modal { background: #E2E8F0; color: #334155; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; }
        .btn-peligro-modal { background: #DC2626; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; }
    </style>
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
                    <a href="admin.php" class="menu-item">Reportes y Métricas</a>
                    <a href="admin_materias.php" class="menu-item">Materias</a>
                    <a href="admin_asesores.php" class="menu-item activo">Asesores</a>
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
                <h1>Asesores</h1>
                <p>Gestiona el equipo que acompaña a tu comunidad.</p>
            </header>

            <?php if ($mensaje_alerta !== ''): ?>
                <div class="alerta-banner <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                    <?php echo htmlspecialchars($mensaje_alerta); ?>
                </div>
            <?php endif; ?>

            <button type="button" class="btn-nuevo-asesor" id="btn-nuevo-asesor">+ Nuevo Asesor</button>

            <!-- PANEL DESPLEGABLE PARA CREAR / EDITAR ASESOR -->
            <section class="panel-formulario oculto" id="panel-formulario">
                <h3 id="titulo-form">Nuevo Asesor</h3>
                <form method="POST" action="admin_asesores.php" id="form-asesor" class="grid-form">
                    <input type="hidden" name="accion" value="guardar_asesor">
                    <input type="hidden" name="id_usuario" id="id-usuario-asesor" value="0">

                    <div class="grupo-campo">
                        <label for="id-asesor">ID Empleado</label>
                        <input type="text" id="id-asesor" name="id_empleado" placeholder="Ej. EMP-1104" required>
                    </div>
                    <div class="grupo-campo">
                        <label for="nombre-asesor">Nombre completo</label>
                        <input type="text" id="nombre-asesor" name="nombre" placeholder="Ej. Dr. Roberto Salas" required>
                    </div>
                    <div class="grupo-campo">
                        <label for="correo-asesor">Correo institucional</label>
                        <input type="email" id="correo-asesor" name="correo" placeholder="roberto.salas@upslp.edu.mx" required>
                    </div>
                    <div class="grupo-campo">
                        <label for="materias-asesor">Materias asignadas</label>
                        <input type="text" id="materias-asesor" name="materias" placeholder="Ej. Física I">
                    </div>
                    <div class="grupo-campo">
                        <label for="pass-asesor">Contraseña <span id="nota-pass" style="font-weight:400; color:#64748B;">(por defecto: password)</span></label>
                        <input type="password" id="pass-asesor" name="nueva_contrasena" placeholder="Dejar vacío para usar 'password'">
                    </div>
                    <div class="acciones-form">
                        <button type="submit" class="btn-guardar-asesor">Guardar</button>
                        <button type="button" class="btn-cancelar-form" id="btn-cancelar-form">Cancelar</button>
                    </div>
                </form>
            </section>

            <!-- TABLA DE ASESORES REGISTRADOS -->
            <section class="tarjeta-blanca">
                <h2>Asesores registrados (<?php echo count($asesores); ?>)</h2>

                <div class="tabla-responsive">
                    <table class="tabla-asesores">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nombre</th>
                                <th>Correo institucional</th>
                                <th>Materias asignadas</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpo-asesores">
                            <?php if (count($asesores) === 0): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: #64748B; padding: 24px;">No hay asesores registrados todavía.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($asesores as $a): ?>
                                <tr>
                                    <td class="col-id"><?php echo htmlspecialchars($a['id_emp_mostrar']); ?></td>
                                    <td class="col-nombre"><?php echo htmlspecialchars($a['nombre_mostrar']); ?></td>
                                    <td><?php echo htmlspecialchars($a['correo_mostrar']); ?></td>
                                    <td><?php echo htmlspecialchars($a['materias_mostrar']); ?></td>
                                    <td>
                                        <div class="grupo-acciones">
                                            <button type="button" class="btn-accion btn-editar"
                                                    onclick="editarAsesor(<?php echo (int)$a['id_usuario']; ?>, '<?php echo htmlspecialchars(addslashes($a['id_emp_mostrar'])); ?>', '<?php echo htmlspecialchars(addslashes($a['nombre_mostrar'])); ?>', '<?php echo htmlspecialchars(addslashes($a['correo_mostrar'])); ?>', '<?php echo htmlspecialchars(addslashes($a['materias_raw'])); ?>')">
                                                Editar
                                            </button>
                                            <button type="button" class="btn-accion btn-eliminar"
                                                    onclick="abrirModalEliminar(<?php echo (int)$a['id_usuario']; ?>, '<?php echo htmlspecialchars(addslashes($a['nombre_mostrar'])); ?>', '<?php echo htmlspecialchars(addslashes($a['correo_mostrar'])); ?>')">
                                                Eliminar
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer class="footer-admin" style="margin-top: 24px; color: #64748B; font-size: 0.85rem;">
                Asesoría Bot UP &middot; Coordinación Académica UPSLP
            </footer>
        </main>
    </div>

    <div class="modal-fondo" id="modal-eliminar-asesor">
        <div class="modal-caja">
            <h2>¿Eliminar este asesor?</h2>
            <div class="modal-detalle" id="detalle-eliminar-asesor"></div>
            <form method="POST" action="admin_asesores.php">
                <input type="hidden" name="accion" value="eliminar_asesor">
                <input type="hidden" name="id_usuario" id="modal-id-asesor-eliminar">
                <div class="modal-acciones">
                    <button type="button" class="btn-secundario-modal" onclick="cerrarModalEliminar()">Cancelar</button>
                    <button type="submit" class="btn-peligro-modal">Sí, eliminar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const btnNuevo = document.getElementById('btn-nuevo-asesor');
        const panelForm = document.getElementById('panel-formulario');
        const btnCancelar = document.getElementById('btn-cancelar-form');
        const formAsesor = document.getElementById('form-asesor');
        const tituloForm = document.getElementById('titulo-form');
        const notaPass = document.getElementById('nota-pass');

        const inputIdUsuario = document.getElementById('id-usuario-asesor');
        const inputIdEmp = document.getElementById('id-asesor');
        const inputNombre = document.getElementById('nombre-asesor');
        const inputCorreo = document.getElementById('correo-asesor');
        const inputMaterias = document.getElementById('materias-asesor');
        const inputPass = document.getElementById('pass-asesor');

        btnNuevo.addEventListener('click', () => {
            tituloForm.textContent = 'Nuevo Asesor';
            formAsesor.reset();
            inputIdUsuario.value = '0';
            notaPass.textContent = "(por defecto: password)";
            inputPass.placeholder = "Dejar vacío para usar 'password'";
            panelForm.classList.remove('oculto');
            inputIdEmp.focus();
        });

        btnCancelar.addEventListener('click', () => {
            panelForm.classList.add('oculto');
            formAsesor.reset();
            inputIdUsuario.value = '0';
        });

        function editarAsesor(idUsuario, idEmp, nombre, correo, materias) {
            tituloForm.textContent = 'Editar Asesor';
            inputIdUsuario.value = idUsuario;
            inputIdEmp.value = idEmp;
            inputNombre.value = nombre;
            inputCorreo.value = correo;
            inputMaterias.value = materias;
            inputPass.value = '';
            notaPass.textContent = "(opcional: solo si deseas cambiarla)";
            inputPass.placeholder = "Dejar vacío para mantener la actual";
            panelForm.classList.remove('oculto');
            panelForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        function abrirModalEliminar(idUsuario, nombre, correo) {
            document.getElementById('modal-id-asesor-eliminar').value = idUsuario;
            document.getElementById('detalle-eliminar-asesor').innerHTML =
                `<strong>Asesor:</strong> ${nombre}<br>` +
                `<strong>Correo:</strong> ${correo}<br>` +
                `<span style="color:#64748B;">Solo se eliminará si no tiene horarios publicados en el historial.</span>`;
            document.getElementById('modal-eliminar-asesor').style.display = 'flex';
        }

        function cerrarModalEliminar() {
            document.getElementById('modal-eliminar-asesor').style.display = 'none';
        }
    </script>
</body>
</html>