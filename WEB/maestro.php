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

if (!$id_usuario || ($rol_actual !== 'asesor' && $rol_actual !== 'maestro' && $rol_actual !== 'docente')) {
    header("Location: index.html");
    exit;
}

$id_usuario = (int)$id_usuario;
$nombre_asesor = htmlspecialchars($_SESSION['nombre_completo'] ?? 'Asesor');
$mensaje_alerta = '';
$tipo_alerta = '';

// Resolver o crear el id_asesor válido en la tabla 'asesor' (si existe) para fk_hor_asesor
$id_asesor = $id_usuario;
$tiene_tabla_asesor = false;

if ($res_t = $conn->query("SHOW TABLES LIKE 'asesor'")) {
    if ($res_t->num_rows > 0) {
        $tiene_tabla_asesor = true;
    }
    $res_t->free();
}

if ($tiene_tabla_asesor) {
    $cols_as = [];
    if ($rc = $conn->query("SHOW COLUMNS FROM asesor")) {
        while ($c = $rc->fetch_assoc()) {
            $cols_as[$c['Field']] = $c;
        }
        $rc->free();
    }

    $encontrado_id = null;

    if (isset($cols_as['id_asesor'])) {
        $stmt_a = $conn->prepare("SELECT id_asesor FROM asesor WHERE id_asesor = ? LIMIT 1");
        if ($stmt_a) {
            $stmt_a->bind_param("i", $id_usuario);
            $stmt_a->execute();
            $r_a = $stmt_a->get_result()->fetch_assoc();
            $stmt_a->close();
            if ($r_a) {
                $encontrado_id = (int)$r_a['id_asesor'];
            }
        }
    }

    if ($encontrado_id === null && isset($cols_as['id_usuario'])) {
        $stmt_u = $conn->prepare("SELECT id_asesor FROM asesor WHERE id_usuario = ? LIMIT 1");
        if ($stmt_u) {
            $stmt_u->bind_param("i", $id_usuario);
            $stmt_u->execute();
            $r_u = $stmt_u->get_result()->fetch_assoc();
            $stmt_u->close();
            if ($r_u) {
                $encontrado_id = (int)$r_u['id_asesor'];
            }
        }
    }

    if ($encontrado_id === null) {
        $nom_ses = trim((string)($_SESSION['nombre_completo'] ?? 'Asesor'));
        $correo_ses = trim((string)($_SESSION['correo'] ?? $_SESSION['email'] ?? ''));

        $campos_ins = [];
        $tipos_ins = '';
        $valores_ins = [];

        if (isset($cols_as['id_asesor'])) {
            $campos_ins[] = 'id_asesor';
            $tipos_ins .= 'i';
            $valores_ins[] = $id_usuario;
        }
        if (isset($cols_as['id_usuario'])) {
            $campos_ins[] = 'id_usuario';
            $tipos_ins .= 'i';
            $valores_ins[] = $id_usuario;
        }
        if (isset($cols_as['nombre'])) {
            $campos_ins[] = 'nombre';
            $tipos_ins .= 's';
            $valores_ins[] = $nom_ses !== '' ? $nom_ses : 'Asesor';
        }
        if (isset($cols_as['correo'])) {
            $campos_ins[] = 'correo';
            $tipos_ins .= 's';
            $valores_ins[] = $correo_ses !== '' ? $correo_ses : ("asesor" . $id_usuario . "@upslp.edu.mx");
        }
        if (isset($cols_as['especialidad'])) {
            $campos_ins[] = 'especialidad';
            $tipos_ins .= 's';
            $valores_ins[] = 'General';
        }
        if (isset($cols_as['estado'])) {
            $campos_ins[] = 'estado';
            $tipos_ins .= 's';
            $valores_ins[] = 'activo';
        }

        foreach ($cols_as as $campo => $info_col) {
            if (in_array($campo, $campos_ins, true)) {
                continue;
            }
            $es_null = (strtoupper($info_col['Null'] ?? 'YES') === 'YES');
            $tiene_default = ($info_col['Default'] !== null) || (stripos($info_col['Extra'] ?? '', 'auto_increment') !== false);
            if (!$es_null && !$tiene_default) {
                $tipo_sql = strtolower($info_col['Type'] ?? '');
                $campos_ins[] = $campo;
                if (strpos($tipo_sql, 'int') !== false || strpos($tipo_sql, 'decimal') !== false || strpos($tipo_sql, 'float') !== false) {
                    $tipos_ins .= 'i';
                    $valores_ins[] = 0;
                } else {
                    $tipos_ins .= 's';
                    $valores_ins[] = '';
                }
            }
        }

        if (count($campos_ins) > 0) {
            $placeholders = implode(', ', array_fill(0, count($campos_ins), '?'));
            $sql_asesor = "INSERT INTO asesor (" . implode(', ', $campos_ins) . ") VALUES ($placeholders)";
            $stmt_ia = $conn->prepare($sql_asesor);
            if ($stmt_ia) {
                $stmt_ia->bind_param($tipos_ins, ...$valores_ins);
                if ($stmt_ia->execute()) {
                    $encontrado_id = isset($cols_as['id_asesor']) ? $id_usuario : (int)$conn->insert_id;
                }
                $stmt_ia->close();
            }
        }
    }

    if ($encontrado_id !== null) {
        $id_asesor = $encontrado_id;
    }
}

// Verificar si existe la tabla puente 'asesor_materia'
$tiene_tabla_asesor_materia = false;
if ($res_am = $conn->query("SHOW TABLES LIKE 'asesor_materia'")) {
    if ($res_am->num_rows > 0) {
        $tiene_tabla_asesor_materia = true;
    }
    $res_am->free();
}

// Detectar columnas de la tabla 'horarios'
$cols_hor = [];
if ($res_h = $conn->query("SHOW COLUMNS FROM horarios")) {
    while ($r = $res_h->fetch_assoc()) {
        $cols_hor[$r['Field']] = $r['Type'];
    }
    $res_h->free();
}

$col_cupo = isset($cols_hor['cupo_maximo']) ? 'cupo_maximo' : (isset($cols_hor['cupo']) ? 'cupo' : 'capacidad');
$col_lugar = isset($cols_hor['lugar_enlace']) ? 'lugar_enlace' : (isset($cols_hor['lugar']) ? 'lugar' : 'ubicacion');
$tiene_estado = isset($cols_hor['estado']);

// Detectar o preparar columnas de asistencia y observación en 'citas' (RF-12)
$cols_citas = [];
if ($res_cit = $conn->query("SHOW COLUMNS FROM citas")) {
    while ($rcit = $res_cit->fetch_assoc()) {
        $cols_citas[$rcit['Field']] = $rcit['Type'];
    }
    $res_cit->free();
}

$col_asistencia = null;
foreach (['asistencia', 'asistio', 'estado_asistencia'] as $cand_a) {
    if (isset($cols_citas[$cand_a])) {
        $col_asistencia = $cand_a;
        break;
    }
}
if ($col_asistencia === null) {
    try {
        if ($conn->query("ALTER TABLE citas ADD COLUMN asistencia VARCHAR(20) NULL DEFAULT NULL")) {
            $col_asistencia = 'asistencia';
        }
    } catch (mysqli_sql_exception $e) {
        $col_asistencia = null;
    }
}

$col_observacion = null;
foreach (['observacion', 'observaciones', 'notas', 'comentario'] as $cand_o) {
    if (isset($cols_citas[$cand_o])) {
        $col_observacion = $cand_o;
        break;
    }
}
if ($col_observacion === null) {
    try {
        if ($conn->query("ALTER TABLE citas ADD COLUMN observacion TEXT NULL DEFAULT NULL")) {
            $col_observacion = 'observacion';
        }
    } catch (mysqli_sql_exception $e) {
        $col_observacion = null;
    }
}

// Procesar acciones POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear_horario') {
        $id_materia = (int)($_POST['id_materia'] ?? 0);
        $fecha = trim($_POST['fecha'] ?? '');
        $hora_inicio = trim($_POST['hora_inicio'] ?? '');
        $hora_fin = trim($_POST['hora_fin'] ?? '');
        $modalidad_raw = strtolower(trim($_POST['modalidad'] ?? 'presencial'));
        $lugar = trim($_POST['lugar_enlace'] ?? '');
        $cupo = (int)($_POST['cupo_maximo'] ?? 5);

        if (strlen($hora_inicio) === 5) {
            $hora_inicio .= ':00';
        }
        if (strlen($hora_fin) === 5) {
            $hora_fin .= ':00';
        }

        $modalidad = (strpos($modalidad_raw, 'linea') !== false || strpos($modalidad_raw, 'línea') !== false || $modalidad_raw === 'virtual' || $modalidad_raw === 'en_linea')
            ? 'en_linea'
            : 'presencial';

        $ts_inicio = strtotime($fecha . ' ' . $hora_inicio);
        $ts_fin = strtotime($fecha . ' ' . $hora_fin);

        if ($id_materia <= 0 || $fecha === '' || !$ts_inicio || !$ts_fin) {
            $mensaje_alerta = "Completa la materia, fecha y horario de inicio y fin.";
            $tipo_alerta = "error";
        } elseif ($ts_fin <= $ts_inicio) {
            $mensaje_alerta = "La hora de fin debe ser posterior a la hora de inicio.";
            $tipo_alerta = "error";
        } elseif (($ts_inicio - time()) < 7200) {
            $mensaje_alerta = "RN-03: Debes publicar o agendar sesiones con al menos 2 horas de anticipación.";
            $tipo_alerta = "error";
        } elseif ($cupo < 1) {
            $mensaje_alerta = "El cupo máximo debe ser de al menos 1 alumno.";
            $tipo_alerta = "error";
        } else {
            try {
                // Verificar que la materia esté asignada al asesor en 'asesor_materia'
                $materia_asignada = !$tiene_tabla_asesor_materia;
                if ($tiene_tabla_asesor_materia) {
                    $stmt_chk_am = $conn->prepare(
                        "SELECT 1 FROM asesor_materia WHERE id_materia = ? AND id_asesor IN (?, ?) LIMIT 1"
                    );
                    if ($stmt_chk_am) {
                        $stmt_chk_am->bind_param("iii", $id_materia, $id_usuario, $id_asesor);
                        $stmt_chk_am->execute();
                        $materia_asignada = (bool)$stmt_chk_am->get_result()->fetch_row();
                        $stmt_chk_am->close();
                    }
                }

                if (!$materia_asignada) {
                    $mensaje_alerta = "Solo puedes publicar horarios de las materias que tienes asignadas.";
                    $tipo_alerta = "error";
                } else {
                    if ($tiene_estado) {
                        $estado_activo = 'activo';
                        $sql_ins = "INSERT INTO horarios (id_asesor, id_materia, fecha, hora_inicio, hora_fin, modalidad, $col_lugar, $col_cupo, estado)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                        $stmt = $conn->prepare($sql_ins);
                        $stmt->bind_param("iisssssis", $id_asesor, $id_materia, $fecha, $hora_inicio, $hora_fin, $modalidad, $lugar, $cupo, $estado_activo);
                    } else {
                        $sql_ins = "INSERT INTO horarios (id_asesor, id_materia, fecha, hora_inicio, hora_fin, modalidad, $col_lugar, $col_cupo)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                        $stmt = $conn->prepare($sql_ins);
                        $stmt->bind_param("iisssssi", $id_asesor, $id_materia, $fecha, $hora_inicio, $hora_fin, $modalidad, $lugar, $cupo);
                    }

                    if ($stmt && $stmt->execute()) {
                        $mensaje_alerta = "Horario publicado correctamente.";
                        $tipo_alerta = "exito";
                    } else {
                        $mensaje_alerta = "Error al publicar horario: " . ($stmt ? $stmt->error : $conn->error);
                        $tipo_alerta = "error";
                    }
                    if ($stmt) $stmt->close();
                }
            } catch (mysqli_sql_exception $e) {
                $mensaje_alerta = "Error al publicar horario (id_asesor={$id_asesor}, id_materia={$id_materia}): " . $e->getMessage();
                $tipo_alerta = "error";
            }
        }
    } elseif ($accion === 'editar_horario') {
        $id_horario_ed = (int)($_POST['id_horario'] ?? 0);
        $id_materia_ed = (int)($_POST['id_materia'] ?? 0);
        $fecha_ed = trim($_POST['fecha'] ?? '');
        $hora_inicio_ed = trim($_POST['hora_inicio'] ?? '');
        $hora_fin_ed = trim($_POST['hora_fin'] ?? '');
        $modalidad_raw_ed = strtolower(trim($_POST['modalidad'] ?? 'presencial'));
        $lugar_ed = trim($_POST['lugar_enlace'] ?? '');
        $cupo_ed = (int)($_POST['cupo_maximo'] ?? 5);

        if (strlen($hora_inicio_ed) === 5) {
            $hora_inicio_ed .= ':00';
        }
        if (strlen($hora_fin_ed) === 5) {
            $hora_fin_ed .= ':00';
        }

        $modalidad_ed = (strpos($modalidad_raw_ed, 'linea') !== false || strpos($modalidad_raw_ed, 'línea') !== false || $modalidad_raw_ed === 'virtual' || $modalidad_raw_ed === 'en_linea')
            ? 'en_linea'
            : 'presencial';

        $ts_inicio_ed = strtotime($fecha_ed . ' ' . $hora_inicio_ed);
        $ts_fin_ed = strtotime($fecha_ed . ' ' . $hora_fin_ed);

        if ($id_horario_ed <= 0 || $id_materia_ed <= 0 || $fecha_ed === '' || !$ts_inicio_ed || !$ts_fin_ed) {
            $mensaje_alerta = "Completa todos los campos requeridos para modificar el horario.";
            $tipo_alerta = "error";
        } elseif ($ts_fin_ed <= $ts_inicio_ed) {
            $mensaje_alerta = "La hora de fin debe ser posterior a la hora de inicio.";
            $tipo_alerta = "error";
        } elseif (($ts_inicio_ed - time()) < 7200) {
            $mensaje_alerta = "RN-03: Debes programar o modificar sesiones con al menos 2 horas de anticipación.";
            $tipo_alerta = "error";
        } elseif ($cupo_ed < 1) {
            $mensaje_alerta = "El cupo máximo debe ser de al menos 1 alumno.";
            $tipo_alerta = "error";
        } else {
            try {
                // Verificar que el horario pertenezca al asesor en sesión
                $stmt_own = $conn->prepare("SELECT 1 FROM horarios WHERE id_horario = ? AND id_asesor = ? LIMIT 1");
                $es_dueno = false;
                if ($stmt_own) {
                    $stmt_own->bind_param("ii", $id_horario_ed, $id_asesor);
                    $stmt_own->execute();
                    $es_dueno = (bool)$stmt_own->get_result()->fetch_row();
                    $stmt_own->close();
                }

                if (!$es_dueno) {
                    $mensaje_alerta = "No tienes permiso para modificar este horario.";
                    $tipo_alerta = "error";
                } else {
                    // Verificar que la materia esté asignada al asesor
                    $materia_asignada_ed = !$tiene_tabla_asesor_materia;
                    if ($tiene_tabla_asesor_materia) {
                        $stmt_chk_ame = $conn->prepare(
                            "SELECT 1 FROM asesor_materia WHERE id_materia = ? AND id_asesor IN (?, ?) LIMIT 1"
                        );
                        if ($stmt_chk_ame) {
                            $stmt_chk_ame->bind_param("iii", $id_materia_ed, $id_usuario, $id_asesor);
                            $stmt_chk_ame->execute();
                            $materia_asignada_ed = (bool)$stmt_chk_ame->get_result()->fetch_row();
                            $stmt_chk_ame->close();
                        }
                    }

                    // Verificar lugares ya ocupados por citas pendientes
                    $ocupados_actuales = 0;
                    $stmt_oc = $conn->prepare("SELECT COUNT(*) AS total FROM citas WHERE id_horario = ? AND estado = 'pendiente'");
                    if ($stmt_oc) {
                        $stmt_oc->bind_param("i", $id_horario_ed);
                        $stmt_oc->execute();
                        $ocupados_actuales = (int)($stmt_oc->get_result()->fetch_assoc()['total'] ?? 0);
                        $stmt_oc->close();
                    }

                    if (!$materia_asignada_ed) {
                        $mensaje_alerta = "Solo puedes asignar materias que tengas autorizadas.";
                        $tipo_alerta = "error";
                    } elseif ($cupo_ed < $ocupados_actuales) {
                        $mensaje_alerta = "El cupo máximo ({$cupo_ed}) no puede ser menor que los lugares ya reservados ({$ocupados_actuales}).";
                        $tipo_alerta = "error";
                    } else {
                        $sql_upd = "UPDATE horarios
                                    SET id_materia = ?, fecha = ?, hora_inicio = ?, hora_fin = ?, modalidad = ?, $col_lugar = ?, $col_cupo = ?
                                    WHERE id_horario = ? AND id_asesor = ?";
                        $stmt_upd = $conn->prepare($sql_upd);
                        if ($stmt_upd) {
                            $stmt_upd->bind_param(
                                "isssssiii",
                                $id_materia_ed,
                                $fecha_ed,
                                $hora_inicio_ed,
                                $hora_fin_ed,
                                $modalidad_ed,
                                $lugar_ed,
                                $cupo_ed,
                                $id_horario_ed,
                                $id_asesor
                            );
                            if ($stmt_upd->execute()) {
                                $mensaje_alerta = "Horario modificado correctamente.";
                                $tipo_alerta = "exito";
                            } else {
                                $mensaje_alerta = "Error al modificar horario: " . $stmt_upd->error;
                                $tipo_alerta = "error";
                            }
                            $stmt_upd->close();
                        }
                    }
                }
            } catch (mysqli_sql_exception $e) {
                $mensaje_alerta = "Error al modificar horario: " . $e->getMessage();
                $tipo_alerta = "error";
            }
        }
    } elseif ($accion === 'guardar_asistencia') {
        $id_cita_as = (int)($_POST['id_cita'] ?? 0);
        $asistencia_val = trim($_POST['asistencia'] ?? '');
        $observacion_val = trim($_POST['observacion'] ?? '');

        if ($id_cita_as <= 0 || !in_array($asistencia_val, ['asistio', 'no_asistio'], true)) {
            $mensaje_alerta = "Selecciona si el alumno asistió o no asistió.";
            $tipo_alerta = "error";
        } else {
            // Verificar que la cita pertenezca a un horario del asesor en sesión
            $stmt_vc = $conn->prepare("
                SELECT c.id_cita
                FROM citas c
                INNER JOIN horarios h ON c.id_horario = h.id_horario
                WHERE c.id_cita = ? AND h.id_asesor = ?
                LIMIT 1
            ");
            $cita_valida = false;
            if ($stmt_vc) {
                $stmt_vc->bind_param("ii", $id_cita_as, $id_asesor);
                $stmt_vc->execute();
                $cita_valida = (bool)$stmt_vc->get_result()->fetch_row();
                $stmt_vc->close();
            }

            if (!$cita_valida) {
                $mensaje_alerta = "No tienes permiso para registrar asistencia en esta cita.";
                $tipo_alerta = "error";
            } else {
                $sets = [];
                $params = [];
                $types = '';

                if ($col_asistencia !== null) {
                    $sets[] = "$col_asistencia = ?";
                    $params[] = $asistencia_val;
                    $types .= 's';
                }
                if ($col_observacion !== null) {
                    $sets[] = "$col_observacion = ?";
                    $params[] = $observacion_val;
                    $types .= 's';
                }

                if (count($sets) === 0) {
                    $mensaje_alerta = "No fue posible guardar asistencia ni observación en la tabla citas.";
                    $tipo_alerta = "error";
                } else {
                    $sql_as = "UPDATE citas SET " . implode(', ', $sets) . " WHERE id_cita = ?";
                    $params[] = $id_cita_as;
                    $types .= 'i';

                    $stmt_as = $conn->prepare($sql_as);
                    if ($stmt_as) {
                        $stmt_as->bind_param($types, ...$params);
                        if ($stmt_as->execute()) {
                            $mensaje_alerta = "Asistencia y observación guardadas correctamente.";
                            $tipo_alerta = "exito";
                        } else {
                            $mensaje_alerta = "Error al guardar asistencia: " . $stmt_as->error;
                            $tipo_alerta = "error";
                        }
                        $stmt_as->close();
                    }
                }
            }
        }
    } elseif ($accion === 'cancelar_horario') {
        $id_horario = (int)($_POST['id_horario'] ?? 0);
        if ($id_horario > 0 && $tiene_estado) {
            $stmt_up = $conn->prepare("UPDATE horarios SET estado = 'cancelado' WHERE id_horario = ? AND id_asesor = ?");
            $stmt_up->bind_param("ii", $id_horario, $id_asesor);
            if ($stmt_up && $stmt_up->execute()) {
                $mensaje_alerta = "Horario cancelado correctamente.";
                $tipo_alerta = "exito";
            } else {
                $mensaje_alerta = "No se pudo cancelar el horario.";
                $tipo_alerta = "error";
            }
            if ($stmt_up) $stmt_up->close();
        }
    }
}

// Cargar únicamente las materias asignadas al asesor en 'asesor_materia'
$materias = [];
if ($tiene_tabla_asesor_materia) {
    $sql_mat = "SELECT DISTINCT m.id_materia, m.nombre
                FROM materias m
                INNER JOIN asesor_materia am ON m.id_materia = am.id_materia
                WHERE am.id_asesor IN (?, ?) AND (m.activa = 1 OR m.activa IS NULL)
                ORDER BY m.nombre ASC";
    if ($stmt_m = $conn->prepare($sql_mat)) {
        $stmt_m->bind_param("ii", $id_usuario, $id_asesor);
        $stmt_m->execute();
        $res_m = $stmt_m->get_result();
        while ($m = $res_m->fetch_assoc()) {
            $materias[] = $m;
        }
        $stmt_m->close();
    }
} elseif ($res_m = $conn->query("SELECT id_materia, nombre FROM materias ORDER BY nombre ASC")) {
    while ($m = $res_m->fetch_assoc()) {
        $materias[] = $m;
    }
    $res_m->free();
}

// Cargar horarios publicados por el asesor con conteo de citas activas
$horarios = [];
$sql_h = "SELECT h.id_horario, h.id_materia, h.fecha, h.hora_inicio, h.hora_fin, h.modalidad,
          COALESCE(h.$col_lugar, '') AS lugar_txt,
          COALESCE(h.$col_cupo, 5) AS cupo_txt,
          " . ($tiene_estado ? "h.estado" : "'activo'") . " AS estado_txt,
          m.nombre AS nombre_materia,
          COUNT(c.id_cita) AS ocupados
          FROM horarios h
          INNER JOIN materias m ON h.id_materia = m.id_materia
          LEFT JOIN citas c ON c.id_horario = h.id_horario AND c.estado = 'pendiente'
          WHERE h.id_asesor = ?
          GROUP BY h.id_horario
          ORDER BY h.fecha DESC, h.hora_inicio DESC";

$stmt_h = $conn->prepare($sql_h);
$stmt_h->bind_param("i", $id_asesor);
$stmt_h->execute();
$res_h_list = $stmt_h->get_result();
while ($row = $res_h_list->fetch_assoc()) {
    $horarios[] = $row;
}
$stmt_h->close();

// Cargar citas del asesor para registro de asistencia y observaciones (RF-12)
$citas_asesor = [];
$sel_asist = $col_asistencia !== null ? "COALESCE(c.$col_asistencia, '') AS asistencia_txt" : "'' AS asistencia_txt";
$sel_obs = $col_observacion !== null ? "COALESCE(c.$col_observacion, '') AS observacion_txt" : "'' AS observacion_txt";

$sql_ca = "SELECT c.id_cita, c.tema, c.estado AS estado_cita,
           $sel_asist, $sel_obs,
           h.fecha, h.hora_inicio, h.hora_fin,
           m.nombre AS nombre_materia,
           CONCAT(u.nombre, ' ', COALESCE(u.apellidos, '')) AS nombre_alumno
           FROM citas c
           INNER JOIN horarios h ON c.id_horario = h.id_horario
           INNER JOIN materias m ON h.id_materia = m.id_materia
           INNER JOIN usuarios u ON c.id_alumno = u.id_usuario
           WHERE h.id_asesor = ? AND c.estado <> 'cancelada'
           ORDER BY h.fecha DESC, h.hora_inicio DESC";

$stmt_ca = $conn->prepare($sql_ca);
if ($stmt_ca) {
    $stmt_ca->bind_param("i", $id_asesor);
    $stmt_ca->execute();
    $res_ca = $stmt_ca->get_result();
    while ($ca_row = $res_ca->fetch_assoc()) {
        $citas_asesor[] = $ca_row;
    }
    $stmt_ca->close();
}

// Configuración de Agenda (RF-11: Vista por Día o Semana)
$vista_agenda = ($_GET['vista_agenda'] ?? 'semana') === 'dia' ? 'dia' : 'semana';
$fecha_ref_raw = trim($_GET['fecha_agenda'] ?? '');
$ts_ref = ($fecha_ref_raw !== '' && strtotime($fecha_ref_raw)) ? strtotime($fecha_ref_raw) : strtotime(date('Y-m-d'));
$fecha_agenda = date('Y-m-d', $ts_ref);

if ($vista_agenda === 'dia') {
    $agenda_inicio = $fecha_agenda;
    $agenda_fin = $fecha_agenda;
} else {
    $dia_semana_num = (int)date('N', $ts_ref); // 1 = Lunes, 7 = Domingo
    $ts_lunes = strtotime('-' . ($dia_semana_num - 1) . ' days', $ts_ref);
    $ts_domingo = strtotime('+6 days', $ts_lunes);
    $agenda_inicio = date('Y-m-d', $ts_lunes);
    $agenda_fin = date('Y-m-d', $ts_domingo);
}

$sesiones_agenda = [];
$sql_ag = "SELECT h.id_horario, h.fecha, h.hora_inicio, h.hora_fin, h.modalidad,
           COALESCE(h.$col_lugar, '') AS lugar_txt,
           COALESCE(h.$col_cupo, 5) AS cupo_txt,
           " . ($tiene_estado ? "h.estado" : "'activo'") . " AS estado_txt,
           m.nombre AS nombre_materia,
           COUNT(c.id_cita) AS inscritos,
           GROUP_CONCAT(CONCAT(u.nombre, ' ', COALESCE(u.apellidos, '')) SEPARATOR ', ') AS alumnos_nombres
           FROM horarios h
           INNER JOIN materias m ON h.id_materia = m.id_materia
           LEFT JOIN citas c ON c.id_horario = h.id_horario AND c.estado = 'pendiente'
           LEFT JOIN usuarios u ON c.id_alumno = u.id_usuario
           WHERE h.id_asesor = ?
             AND h.fecha BETWEEN ? AND ?
             " . ($tiene_estado ? "AND h.estado = 'activo'" : "") . "
           GROUP BY h.id_horario
           ORDER BY h.fecha ASC, h.hora_inicio ASC";

$stmt_ag = $conn->prepare($sql_ag);
if ($stmt_ag) {
    $stmt_ag->bind_param("iss", $id_asesor, $agenda_inicio, $agenda_fin);
    $stmt_ag->execute();
    $res_ag = $stmt_ag->get_result();
    while ($ag_row = $res_ag->fetch_assoc()) {
        $sesiones_agenda[] = $ag_row;
    }
    $stmt_ag->close();
}

// Detectar horario en edición si se envió ?editar_horario=ID
$horario_editar = null;
if (isset($_GET['editar_horario'])) {
    $id_ed_h = (int)$_GET['editar_horario'];
    foreach ($horarios as $h_item) {
        if ((int)$h_item['id_horario'] === $id_ed_h && $h_item['estado_txt'] === 'activo') {
            $horario_editar = $h_item;
            break;
        }
    }
}

session_write_close();
$fecha_sugerida = date('Y-m-d', strtotime('+1 day'));

function nombreDiaEs($fecha) {
    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    return $dias[(int)date('w', strtotime($fecha))];
}
?>
<!DOCTYPE html>
<html lang="es" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Espacio Asesor - Asesoría Bot UP</title>
    <link rel="stylesheet" href="maestro.css">
    <style>
        .alerta-banner { padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 0.92rem; font-weight: 500; }
        .alerta-exito { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alerta-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
        .tarjeta-form-asesor { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 22px 24px; margin-bottom: 24px; }
        .tarjeta-editar-asesor { background: #f8fbff; border: 1px solid #93c5fd; border-radius: 14px; padding: 22px 24px; margin-bottom: 24px; }
        .tarjeta-form-asesor h2, .tarjeta-editar-asesor h2 { font-size: 17px; color: #04254e; margin: 0 0 16px 0; }
        .grid-horario { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
        .campo-h label { display: block; font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 6px; }
        .campo-h input, .campo-h select { width: 100%; box-sizing: border-box; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; color: #0f172a; background: #fff; }
        .btn-publicar-h { margin-top: 16px; background: #ea8900; color: #04254e; border: none; border-radius: 8px; padding: 10px 22px; font-weight: 700; font-size: 13px; cursor: pointer; }
        .btn-publicar-h:hover { background: #d67d00; }
        .btn-cancelar-ed { display: inline-block; margin-top: 16px; margin-left: 10px; background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 18px; font-weight: 600; font-size: 13px; text-decoration: none; }
        .btn-cancelar-ed:hover { background: #e2e8f0; }
        .tabla-horarios-asesor { width: 100%; border-collapse: collapse; background: #fff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; }
        .tabla-horarios-asesor th, .tabla-horarios-asesor td { padding: 12px 14px; text-align: left; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
        .tabla-horarios-asesor th { background: #f8fafc; color: #64748b; font-size: 12px; }
        .btn-editar-h { display: inline-block; background: #fff; border: 1px solid #93c5fd; color: #04254e; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none; margin-right: 6px; }
        .btn-editar-h:hover { background: #eff6ff; border-color: #2563eb; }
        .btn-cancelar-h { background: #fff; border: 1px solid #cbd5e1; color: #b91c1c; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .barra-agenda { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
        .tabs-agenda { display: inline-flex; background: #f1f5f9; border-radius: 8px; padding: 4px; gap: 4px; }
        .tab-agenda-btn { padding: 7px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 600; text-decoration: none; color: #475569; }
        .tab-agenda-btn.activo { background: #04254e; color: #fff; }
        .filtro-fecha-agenda { display: flex; align-items: center; gap: 8px; }
        .filtro-fecha-agenda input[type="date"] { padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 12.5px; color: #0f172a; }
        .btn-ver-agenda { background: #04254e; color: #fff; border: none; border-radius: 8px; padding: 8px 14px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
        .rango-agenda-badge { font-size: 12.5px; color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; padding: 6px 12px; border-radius: 8px; margin-bottom: 14px; display: inline-block; }
        .grid-agenda-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 14px; }
        .card-agenda-item { border: 1px solid #e2e8f0; border-left: 4px solid #ea8900; border-radius: 10px; padding: 14px 16px; background: #fff; }
        .card-agenda-dia { font-size: 11.5px; font-weight: 700; color: #ea8900; text-transform: uppercase; margin-bottom: 4px; }
        .card-agenda-mat { font-size: 14.5px; font-weight: 700; color: #04254e; margin-bottom: 6px; }
        .card-agenda-det { font-size: 12.5px; color: #475569; margin: 3px 0; }
        .form-asistencia-inline { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .form-asistencia-inline select, .form-asistencia-inline input[type="text"] { padding: 6px 9px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; color: #0f172a; }
        .btn-guardar-as { background: #04254e; color: #fff; border: none; border-radius: 6px; padding: 6px 12px; font-size: 12px; font-weight: 600; cursor: pointer; }
        @media (max-width: 800px) { .grid-horario { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="nav-izquierda">
            <span class="logo-up notranslate" translate="no">UP</span>
            <span class="titulo-app">Asesoría Bot UP</span>
        </div>
        <div class="nav-centro">
            <a href="maestro.php" class="nav-link activo">Mis Horarios</a>
            <a href="vincular_telegram.php" class="nav-link">Vincular Telegram</a>
        </div>
        <div class="nav-derecha">
            <span style="font-size:12.5px; color:#cbd5e1; margin-right:14px;"><?php echo $nombre_asesor; ?></span>
            <a href="logout.php" class="btn-salir">Cerrar Sesión &rarr;</a>
        </div>
    </nav>

    <main class="contenedor-alumno" style="max-width:1140px; margin:0 auto; padding:30px 24px;">
        <header class="encabezado-seccion" style="margin-bottom:20px;">
            <span class="etiqueta-espacio">ESPACIO ASESOR</span>
            <h1>Publicar y Gestionar Horarios</h1>
            <p>Crea sesiones disponibles para los alumnos de la UPSLP (mínimo 2 horas de anticipación).</p>
        </header>

        <?php if ($mensaje_alerta !== ''): ?>
            <div class="alerta-banner <?php echo $tipo_alerta === 'exito' ? 'alerta-exito' : 'alerta-error'; ?>">
                <?php echo htmlspecialchars($mensaje_alerta); ?>
            </div>
        <?php endif; ?>

        <?php if ($horario_editar !== null): ?>
            <section class="tarjeta-editar-asesor">
                <h2>Modificar Horario #<?php echo (int)$horario_editar['id_horario']; ?></h2>
                <form method="POST" action="maestro.php">
                    <input type="hidden" name="accion" value="editar_horario">
                    <input type="hidden" name="id_horario" value="<?php echo (int)$horario_editar['id_horario']; ?>">
                    <div class="grid-horario">
                        <div class="campo-h">
                            <label for="id_materia_ed">Materia</label>
                            <select name="id_materia" id="id_materia_ed" required>
                                <option value="">Selecciona una materia asignada</option>
                                <?php foreach ($materias as $m): ?>
                                    <option value="<?php echo (int)$m['id_materia']; ?>" <?php echo (int)$m['id_materia'] === (int)$horario_editar['id_materia'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($m['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo-h">
                            <label for="fecha_ed">Fecha</label>
                            <input type="date" name="fecha" id="fecha_ed" value="<?php echo htmlspecialchars($horario_editar['fecha']); ?>" required>
                        </div>
                        <div class="campo-h">
                            <label for="modalidad_ed">Modalidad</label>
                            <select name="modalidad" id="modalidad_ed">
                                <option value="presencial" <?php echo $horario_editar['modalidad'] !== 'en_linea' ? 'selected' : ''; ?>>Presencial</option>
                                <option value="en_linea" <?php echo $horario_editar['modalidad'] === 'en_linea' ? 'selected' : ''; ?>>En línea</option>
                            </select>
                        </div>
                        <div class="campo-h">
                            <label for="hora_inicio_ed">Hora inicio</label>
                            <input type="time" name="hora_inicio" id="hora_inicio_ed" value="<?php echo htmlspecialchars(substr($horario_editar['hora_inicio'], 0, 5)); ?>" required>
                        </div>
                        <div class="campo-h">
                            <label for="hora_fin_ed">Hora fin</label>
                            <input type="time" name="hora_fin" id="hora_fin_ed" value="<?php echo htmlspecialchars(substr($horario_editar['hora_fin'], 0, 5)); ?>" required>
                        </div>
                        <div class="campo-h">
                            <label for="cupo_maximo_ed">Cupo máximo</label>
                            <input type="number" name="cupo_maximo" id="cupo_maximo_ed" min="1" max="50" value="<?php echo (int)$horario_editar['cupo_txt']; ?>" required>
                        </div>
                        <div class="campo-h" style="grid-column: 1 / -1;">
                            <label for="lugar_enlace_ed">Lugar / Enlace (Edificio, Aula o Microsoft Teams)</label>
                            <input type="text" name="lugar_enlace" id="lugar_enlace_ed" value="<?php echo htmlspecialchars($horario_editar['lugar_txt']); ?>" placeholder="Ej. Edificio A · Aula 203 o enlace de Teams">
                        </div>
                    </div>
                    <button type="submit" class="btn-publicar-h">Guardar Cambios</button>
                    <a href="maestro.php" class="btn-cancelar-ed">Cancelar Edición</a>
                </form>
            </section>
        <?php endif; ?>

        <section class="tarjeta-form-asesor">
            <h2>+ Nuevo Horario de Asesoría</h2>
            <form method="POST" action="maestro.php">
                <input type="hidden" name="accion" value="crear_horario">
                <div class="grid-horario">
                    <div class="campo-h">
                        <label for="id_materia">Materia</label>
                        <select name="id_materia" id="id_materia" required>
                            <option value="">
                                <?php echo count($materias) > 0 ? 'Selecciona una materia asignada' : 'Sin materias asignadas'; ?>
                            </option>
                            <?php foreach ($materias as $m): ?>
                                <option value="<?php echo (int)$m['id_materia']; ?>"><?php echo htmlspecialchars($m['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo-h">
                        <label for="fecha">Fecha</label>
                        <input type="date" name="fecha" id="fecha" value="<?php echo $fecha_sugerida; ?>" required>
                    </div>
                    <div class="campo-h">
                        <label for="modalidad">Modalidad</label>
                        <select name="modalidad" id="modalidad">
                            <option value="presencial">Presencial</option>
                            <option value="en_linea">En línea</option>
                        </select>
                    </div>
                    <div class="campo-h">
                        <label for="hora_inicio">Hora inicio</label>
                        <input type="time" name="hora_inicio" id="hora_inicio" value="10:00" required>
                    </div>
                    <div class="campo-h">
                        <label for="hora_fin">Hora fin</label>
                        <input type="time" name="hora_fin" id="hora_fin" value="11:00" required>
                    </div>
                    <div class="campo-h">
                        <label for="cupo_maximo">Cupo máximo</label>
                        <input type="number" name="cupo_maximo" id="cupo_maximo" min="1" max="50" value="5" required>
                    </div>
                    <div class="campo-h" style="grid-column: 1 / -1;">
                        <label for="lugar_enlace">Lugar / Enlace (Edificio, Aula o Microsoft Teams)</label>
                        <input type="text" name="lugar_enlace" id="lugar_enlace" placeholder="Ej. Edificio A · Aula 203 o enlace de Teams">
                    </div>
                </div>
                <button type="submit" class="btn-publicar-h">Publicar Horario</button>
            </form>
        </section>

        <!-- AGENDA DEL ASESOR (RF-11: DÍA Y SEMANA) -->
        <section class="tarjeta-form-asesor" id="agenda-asesor">
            <div class="barra-agenda">
                <h2 style="margin:0;">Mi Agenda (<?php echo $vista_agenda === 'dia' ? 'Vista por Día' : 'Vista por Semana'; ?>)</h2>
                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
                    <div class="tabs-agenda">
                        <a href="maestro.php?vista_agenda=dia&fecha_agenda=<?php echo urlencode($fecha_agenda); ?>#agenda-asesor"
                           class="tab-agenda-btn <?php echo $vista_agenda === 'dia' ? 'activo' : ''; ?>">Día</a>
                        <a href="maestro.php?vista_agenda=semana&fecha_agenda=<?php echo urlencode($fecha_agenda); ?>#agenda-asesor"
                           class="tab-agenda-btn <?php echo $vista_agenda === 'semana' ? 'activo' : ''; ?>">Semana</a>
                    </div>
                    <form method="GET" action="maestro.php#agenda-asesor" class="filtro-fecha-agenda">
                        <input type="hidden" name="vista_agenda" value="<?php echo htmlspecialchars($vista_agenda); ?>">
                        <input type="date" name="fecha_agenda" value="<?php echo htmlspecialchars($fecha_agenda); ?>">
                        <button type="submit" class="btn-ver-agenda">Ver</button>
                    </form>
                </div>
            </div>

            <div class="rango-agenda-badge">
                <?php if ($vista_agenda === 'dia'): ?>
                    Mostrando sesiones del día: <strong><?php echo nombreDiaEs($agenda_inicio) . ' ' . $agenda_inicio; ?></strong>
                <?php else: ?>
                    Mostrando semana del <strong><?php echo $agenda_inicio; ?></strong> al <strong><?php echo $agenda_fin; ?></strong>
                <?php endif; ?>
            </div>

            <?php if (count($sesiones_agenda) === 0): ?>
                <p style="color:#64748b; font-size:13px; margin:6px 0 0 0;">No tienes sesiones activas programadas en este <?php echo $vista_agenda === 'dia' ? 'día' : 'rango semanal'; ?>.</p>
            <?php else: ?>
                <div class="grid-agenda-cards">
                    <?php foreach ($sesiones_agenda as $sa): ?>
                        <div class="card-agenda-item">
                            <div class="card-agenda-dia"><?php echo nombreDiaEs($sa['fecha']) . ' · ' . htmlspecialchars($sa['fecha']); ?></div>
                            <div class="card-agenda-mat"><?php echo htmlspecialchars($sa['nombre_materia']); ?></div>
                            <div class="card-agenda-det"><strong>Horario:</strong> <?php echo htmlspecialchars(substr($sa['hora_inicio'], 0, 5) . ' - ' . substr($sa['hora_fin'], 0, 5)); ?></div>
                            <div class="card-agenda-det"><strong>Modalidad:</strong> <?php echo $sa['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial'; ?> (<?php echo htmlspecialchars($sa['lugar_txt'] !== '' ? $sa['lugar_txt'] : 'Por definir'); ?>)</div>
                            <div class="card-agenda-det"><strong>Inscritos:</strong> <?php echo (int)$sa['inscritos'] . ' / ' . (int)$sa['cupo_txt']; ?></div>
                            <?php if (!empty($sa['alumnos_nombres'])): ?>
                                <div class="card-agenda-det"><strong>Alumnos:</strong> <?php echo htmlspecialchars($sa['alumnos_nombres']); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- ASISTENCIA Y OBSERVACIONES (RF-12) -->
        <section class="tarjeta-form-asesor" id="asistencia-asesor">
            <h2>Asistencia y Observaciones</h2>
            <table class="tabla-horarios-asesor">
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>Materia</th>
                        <th>Fecha y Hora</th>
                        <th>Registro de Asistencia y Observación</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($citas_asesor) === 0): ?>
                        <tr><td colspan="4" style="text-align:center; color:#64748b; padding:18px;">Aún no hay citas de alumnos registradas en tus horarios.</td></tr>
                    <?php else: ?>
                        <?php foreach ($citas_asesor as $ca): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars(trim($ca['nombre_alumno'])); ?></strong></td>
                                <td><?php echo htmlspecialchars($ca['nombre_materia']); ?></td>
                                <td><?php echo htmlspecialchars($ca['fecha'] . ' · ' . substr($ca['hora_inicio'], 0, 5) . ' - ' . substr($ca['hora_fin'], 0, 5)); ?></td>
                                <td>
                                    <form method="POST" action="maestro.php#asistencia-asesor" class="form-asistencia-inline">
                                        <input type="hidden" name="accion" value="guardar_asistencia">
                                        <input type="hidden" name="id_cita" value="<?php echo (int)$ca['id_cita']; ?>">
                                        <select name="asistencia" required>
                                            <option value="">Selecciona asistencia...</option>
                                            <option value="asistio" <?php echo $ca['asistencia_txt'] === 'asistio' ? 'selected' : ''; ?>>Asistió</option>
                                            <option value="no_asistio" <?php echo $ca['asistencia_txt'] === 'no_asistio' ? 'selected' : ''; ?>>No asistió</option>
                                        </select>
                                        <input type="text" name="observacion" value="<?php echo htmlspecialchars($ca['observacion_txt']); ?>" placeholder="Observación de la sesión...">
                                        <button type="submit" class="btn-guardar-as">Guardar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <h2 style="font-size:17px; color:#04254e; margin-bottom:12px;">Horarios Publicados (<?php echo count($horarios); ?>)</h2>
        <table class="tabla-horarios-asesor">
            <thead>
                <tr>
                    <th>Materia</th>
                    <th>Fecha</th>
                    <th>Horario</th>
                    <th>Modalidad</th>
                    <th>Lugar / Enlace</th>
                    <th>Cupo</th>
                    <th>Estado</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($horarios) === 0): ?>
                    <tr><td colspan="8" style="text-align:center; color:#64748b; padding:22px;">Aún no has publicado horarios.</td></tr>
                <?php else: ?>
                    <?php foreach ($horarios as $h): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($h['nombre_materia']); ?></strong></td>
                            <td><?php echo htmlspecialchars($h['fecha']); ?></td>
                            <td><?php echo htmlspecialchars(substr($h['hora_inicio'], 0, 5) . ' - ' . substr($h['hora_fin'], 0, 5)); ?></td>
                            <td><?php echo $h['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial'; ?></td>
                            <td><?php echo htmlspecialchars($h['lugar_txt'] !== '' ? $h['lugar_txt'] : 'Por definir'); ?></td>
                            <td><?php echo (int)$h['ocupados'] . ' / ' . (int)$h['cupo_txt']; ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($h['estado_txt'])); ?></td>
                            <td>
                                <?php if ($h['estado_txt'] === 'activo' && $tiene_estado): ?>
                                    <a href="maestro.php?editar_horario=<?php echo (int)$h['id_horario']; ?>" class="btn-editar-h">Editar</a>
                                    <form method="POST" action="maestro.php" style="display:inline;">
                                        <input type="hidden" name="accion" value="cancelar_horario">
                                        <input type="hidden" name="id_horario" value="<?php echo (int)$h['id_horario']; ?>">
                                        <button type="submit" class="btn-cancelar-h">Cancelar</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:#94a3b8;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </main>
</body>
</html>