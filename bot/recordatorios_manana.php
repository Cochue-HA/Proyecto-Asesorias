<?php

declare(strict_types=1);

$configPath = __DIR__ . '/../config/config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, "Falta config/config.php.\n");
    exit(1);
}

$config = require $configPath;

require_once __DIR__ . '/../modelos/ConexionDB.php';
require_once __DIR__ . '/TelegramClient.php';

$enviarDirecto = in_array('--enviar-directo', $argv ?? [], true);
$fechaManana = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');

$pdo = ConexionDB::getConnection($config['db']);

// Busca citas pendientes de mañana para alumnos con Telegram vinculado
$sqlCitas = 'SELECT c.id_cita,
                    c.id_alumno,
                    c.tema,
                    h.fecha,
                    h.hora_inicio,
                    h.hora_fin,
                    h.modalidad,
                    h.lugar_enlace,
                    m.clave,
                    m.nombre AS materia,
                    CONCAT(ua.nombre, \' \', ua.apellidos) AS asesor,
                    u.telegram_chat_id
             FROM citas c
             INNER JOIN horarios h ON h.id_horario = c.id_horario
             INNER JOIN materias m ON m.id_materia = h.id_materia
             INNER JOIN usuarios ua ON ua.id_usuario = h.id_asesor
             INNER JOIN usuarios u ON u.id_usuario = c.id_alumno
             WHERE c.estado = \'pendiente\'
               AND h.fecha = :fecha_manana
               AND u.activo = 1
               AND u.telegram_chat_id IS NOT NULL';

$stmtCitas = $pdo->prepare($sqlCitas);
$stmtCitas->execute(['fecha_manana' => $fechaManana]);
$citas = $stmtCitas->fetchAll();

if ($citas === []) {
    fwrite(STDOUT, "No hay citas pendientes para mañana ({$fechaManana}).\n");
    exit(0);
}

$sqlCheckNotif = 'SELECT COUNT(*) AS total
                   FROM notificaciones
                   WHERE id_cita = :id_cita
                     AND id_usuario = :id_usuario
                     AND tipo = \'recordatorio\'';
$stmtCheck = $pdo->prepare($sqlCheckNotif);

$sqlInsertNotif = 'INSERT INTO notificaciones (id_usuario, id_cita, tipo, mensaje, enviada)
                   VALUES (:id_usuario, :id_cita, \'recordatorio\', :mensaje, 0)';
$stmtInsert = $pdo->prepare($sqlInsertNotif);

$creadas = 0;
$enviadasDirectas = 0;

$token = (string) ($config['telegram']['bot_token'] ?? $config['bot_token'] ?? '');
$telegram = ($enviarDirecto && $token !== '') ? new TelegramClient($token) : null;

foreach ($citas as $cita) {
    $idCita = (int) $cita['id_cita'];
    $idAlumno = (int) $cita['id_alumno'];
    $chatId = (int) $cita['telegram_chat_id'];

    $stmtCheck->execute([
        'id_cita' => $idCita,
        'id_usuario' => $idAlumno,
    ]);
    if ((int) $stmtCheck->fetch()['total'] > 0) {
        continue;
    }

    $horaInicio = substr((string) $cita['hora_inicio'], 0, 5);
    $horaFin = substr((string) $cita['hora_fin'], 0, 5);
    $modalidad = $cita['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial';

    $mensaje = mb_substr(
        "Recordatorio de asesoría para mañana ({$cita['fecha']}):\n"
        . "• Materia: {$cita['clave']} - {$cita['materia']}\n"
        . "• Horario: {$horaInicio} - {$horaFin} ({$modalidad})\n"
        . "• Lugar/Enlace: {$cita['lugar_enlace']}\n"
        . "• Asesor: {$cita['asesor']}\n"
        . "• Tema: {$cita['tema']}",
        0,
        500
    );

    $stmtInsert->execute([
        'id_usuario' => $idAlumno,
        'id_cita' => $idCita,
        'mensaje' => $mensaje,
    ]);
    $idNotif = (int) $pdo->lastInsertId();
    $creadas++;

    if ($telegram !== null && $chatId > 0) {
        $telegram->sendMessage($chatId, $mensaje);
        $pdo->prepare('UPDATE notificaciones SET enviada = 1, fecha_envio = NOW() WHERE id_notificacion = :id')
            ->execute(['id' => $idNotif]);
        $enviadasDirectas++;
    }
}

fwrite(
    STDOUT,
    "Fecha evaluada: {$fechaManana} | Recordatorios generados: {$creadas} | Enviados directo: {$enviadasDirectas}\n"
);