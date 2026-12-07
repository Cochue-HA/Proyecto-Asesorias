<?php

declare(strict_types=1);

final class CitaModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function listarMateriasActivas(): array
    {
        $sql = 'SELECT id_materia, clave, nombre
                FROM materias
                WHERE activa = 1
                ORDER BY clave ASC, nombre ASC';

        $stmt = $this->pdo->query($sql);

        return $stmt->fetchAll();
    }

    public function listarHorariosDisponibles(?string $filtroMateria = null): array
    {
        $sql = 'SELECT h.id_horario,
                       h.fecha,
                       h.hora_inicio,
                       h.hora_fin,
                       h.modalidad,
                       h.lugar_enlace,
                       h.cupo,
                       m.id_materia,
                       m.clave,
                       m.nombre AS materia,
                       CONCAT(u.nombre, \' \', u.apellidos) AS asesor,
                       COUNT(c.id_cita) AS ocupados,
                       (h.cupo - COUNT(c.id_cita)) AS disponibles
                FROM horarios h
                INNER JOIN materias m ON m.id_materia = h.id_materia
                INNER JOIN usuarios u ON u.id_usuario = h.id_asesor
                LEFT JOIN citas c
                       ON c.id_horario = h.id_horario
                      AND c.estado = \'pendiente\'
                WHERE h.estado = \'activo\'
                  AND m.activa = 1';

        $params = [];

        if ($filtroMateria !== null && trim($filtroMateria) !== '') {
            $filtro = trim($filtroMateria);
            if (ctype_digit($filtro)) {
                $sql .= ' AND m.id_materia = :id_materia';
                $params['id_materia'] = (int) $filtro;
            } else {
                $sql .= ' AND UPPER(m.clave) = :clave';
                $params['clave'] = strtoupper($filtro);
            }
        }

        $sql .= ' GROUP BY h.id_horario,
                          h.fecha,
                          h.hora_inicio,
                          h.hora_fin,
                          h.modalidad,
                          h.lugar_enlace,
                          h.cupo,
                          m.id_materia,
                          m.clave,
                          m.nombre,
                          u.nombre,
                          u.apellidos
                  HAVING disponibles > 0
                  ORDER BY h.fecha ASC, h.hora_inicio ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function listarCitasPorAlumno(int $idAlumno): array
    {
        $sql = 'SELECT c.id_cita,
                       c.tema,
                       c.estado,
                       c.fecha_reserva,
                       h.id_horario,
                       h.fecha,
                       h.hora_inicio,
                       h.hora_fin,
                       h.modalidad,
                       h.lugar_enlace,
                       m.clave,
                       m.nombre AS materia,
                       CONCAT(u.nombre, \' \', u.apellidos) AS asesor
                FROM citas c
                INNER JOIN horarios h ON h.id_horario = c.id_horario
                INNER JOIN materias m ON m.id_materia = h.id_materia
                INNER JOIN usuarios u ON u.id_usuario = h.id_asesor
                WHERE c.id_alumno = :id_alumno
                ORDER BY h.fecha DESC, h.hora_inicio DESC, c.id_cita DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id_alumno' => $idAlumno]);

        return $stmt->fetchAll();
    }

    public function obtenerCitaPorId(int $idCita): ?array
    {
        $sql = 'SELECT c.id_cita,
                       c.id_horario,
                       c.id_alumno,
                       c.tema,
                       c.estado,
                       h.id_asesor,
                       h.fecha,
                       h.hora_inicio,
                       h.hora_fin,
                       h.modalidad,
                       h.lugar_enlace,
                       m.clave,
                       m.nombre AS materia,
                       CONCAT(ua.nombre, \' \', ua.apellidos) AS asesor
                FROM citas c
                INNER JOIN horarios h ON h.id_horario = c.id_horario
                INNER JOIN materias m ON m.id_materia = h.id_materia
                INNER JOIN usuarios ua ON ua.id_usuario = h.id_asesor
                WHERE c.id_cita = :id_cita
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id_cita' => $idCita]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    private function combinarFechaHora(string $fecha, string $hora): ?DateTimeImmutable
    {
        $horaNormalizada = strlen($hora) === 5 ? $hora . ':00' : $hora;
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $fecha . ' ' . $horaNormalizada);

        return $dt !== false ? $dt : null;
    }

    public function reservarCita(int $idAlumno, int $idHorario, string $tema): array
    {
        $temaLimpio = trim($tema);
        if ($idHorario <= 0) {
            return ['ok' => false, 'mensaje' => 'Indica un ID de horario válido. Ejemplo: /reservar 1 Repaso de consultas'];
        }
        if ($temaLimpio === '') {
            return ['ok' => false, 'mensaje' => 'Indica el tema de la asesoría. Ejemplo: /reservar 1 Repaso de consultas'];
        }
        if (mb_strlen($temaLimpio) > 255) {
            $temaLimpio = mb_substr($temaLimpio, 0, 255);
        }

        try {
            $this->pdo->beginTransaction();

            $sqlHorario = 'SELECT h.id_horario,
                                  h.id_asesor,
                                  h.fecha,
                                  h.hora_inicio,
                                  h.hora_fin,
                                  h.modalidad,
                                  h.lugar_enlace,
                                  h.cupo,
                                  h.estado,
                                  m.clave,
                                  m.nombre AS materia,
                                  CONCAT(ua.nombre, \' \', ua.apellidos) AS asesor
                           FROM horarios h
                           INNER JOIN materias m ON m.id_materia = h.id_materia
                           INNER JOIN usuarios ua ON ua.id_usuario = h.id_asesor
                           WHERE h.id_horario = :id_horario
                           FOR UPDATE';
            $stmtHorario = $this->pdo->prepare($sqlHorario);
            $stmtHorario->execute(['id_horario' => $idHorario]);
            $horario = $stmtHorario->fetch();

            if ($horario === false || $horario['estado'] !== 'activo') {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Ese horario no existe o no está activo.'];
            }

            // RN-03: Mínimo 2 horas de anticipación respecto al inicio del horario
            $inicioCita = $this->combinarFechaHora((string) $horario['fecha'], (string) $horario['hora_inicio']);
            if ($inicioCita !== null) {
                $ahora = new DateTimeImmutable('now');
                $limiteReserva = $ahora->add(new DateInterval('PT2H'));
                if ($inicioCita < $limiteReserva) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'mensaje' => 'La cita debe reservarse con al menos 2 horas de anticipación.'];
                }
            }

            // RN-01: No rebasar cupo del horario
            $sqlCupo = 'SELECT COUNT(*) AS total
                        FROM citas
                        WHERE id_horario = :id_horario
                          AND estado = \'pendiente\'';
            $stmtCupo = $this->pdo->prepare($sqlCupo);
            $stmtCupo->execute(['id_horario' => $idHorario]);
            $ocupados = (int) $stmtCupo->fetch()['total'];

            if ($ocupados >= (int) $horario['cupo']) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Ya no hay cupo disponible en ese horario.'];
            }

            // RN-04: Máximo 3 citas activas (pendientes) por alumno
            $sqlMaxCitas = 'SELECT COUNT(*) AS total
                            FROM citas
                            WHERE id_alumno = :id_alumno
                              AND estado = \'pendiente\'';
            $stmtMaxCitas = $this->pdo->prepare($sqlMaxCitas);
            $stmtMaxCitas->execute(['id_alumno' => $idAlumno]);
            $activasAlumno = (int) $stmtMaxCitas->fetch()['total'];

            if ($activasAlumno >= 3) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Ya alcanzaste el límite máximo de 3 citas pendientes activas.'];
            }

            $sqlDuplicada = 'SELECT COUNT(*) AS total
                             FROM citas
                             WHERE id_horario = :id_horario
                               AND id_alumno = :id_alumno
                               AND estado = \'pendiente\'';
            $stmtDuplicada = $this->pdo->prepare($sqlDuplicada);
            $stmtDuplicada->execute([
                'id_horario' => $idHorario,
                'id_alumno' => $idAlumno,
            ]);
            if ((int) $stmtDuplicada->fetch()['total'] > 0) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Ya tienes una cita pendiente en este mismo horario.'];
            }

            $sqlTraslape = 'SELECT COUNT(*) AS total
                            FROM citas c
                            INNER JOIN horarios h ON h.id_horario = c.id_horario
                            WHERE c.id_alumno = :id_alumno
                              AND c.estado = \'pendiente\'
                              AND h.fecha = :fecha
                              AND h.hora_inicio < :hora_fin
                              AND h.hora_fin > :hora_inicio';
            $stmtTraslape = $this->pdo->prepare($sqlTraslape);
            $stmtTraslape->execute([
                'id_alumno' => $idAlumno,
                'fecha' => $horario['fecha'],
                'hora_inicio' => $horario['hora_inicio'],
                'hora_fin' => $horario['hora_fin'],
            ]);
            if ((int) $stmtTraslape->fetch()['total'] > 0) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Ya tienes otra asesoría pendiente que se empalma en ese horario.'];
            }

            $sqlInsert = 'INSERT INTO citas (id_horario, id_alumno, tema, estado)
                          VALUES (:id_horario, :id_alumno, :tema, \'pendiente\')';
            $stmtInsert = $this->pdo->prepare($sqlInsert);
            $stmtInsert->execute([
                'id_horario' => $idHorario,
                'id_alumno' => $idAlumno,
                'tema' => $temaLimpio,
            ]);

            $idCita = (int) $this->pdo->lastInsertId();

            $sqlAlumno = 'SELECT nombre, apellidos FROM usuarios WHERE id_usuario = :id_alumno LIMIT 1';
            $stmtAlumno = $this->pdo->prepare($sqlAlumno);
            $stmtAlumno->execute(['id_alumno' => $idAlumno]);
            $alumno = $stmtAlumno->fetch();
            $nombreAlumno = $alumno !== false ? ($alumno['nombre'] . ' ' . $alumno['apellidos']) : 'Un alumno';

            $horaInicio = substr((string) $horario['hora_inicio'], 0, 5);
            $mensajeNotif = mb_substr(
                "{$nombreAlumno} reservó {$horario['clave']} ({$horario['materia']}) el {$horario['fecha']} a las {$horaInicio}.",
                0,
                500
            );

            $sqlNotif = 'INSERT INTO notificaciones (id_usuario, id_cita, tipo, mensaje, enviada)
                         VALUES (:id_usuario, :id_cita, \'reserva\', :mensaje, 0)';
            $stmtNotif = $this->pdo->prepare($sqlNotif);
            $stmtNotif->execute([
                'id_usuario' => (int) $horario['id_asesor'],
                'id_cita' => $idCita,
                'mensaje' => $mensajeNotif,
            ]);

            $this->pdo->commit();

            $horaFin = substr((string) $horario['hora_fin'], 0, 5);
            $modalidad = $horario['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial';

            return [
                'ok' => true,
                'id_cita' => $idCita,
                'mensaje' => "Cita reservada (#{$idCita}):\n"
                    . "Materia: {$horario['clave']} - {$horario['materia']}\n"
                    . "Fecha: {$horario['fecha']} ({$horaInicio} - {$horaFin})\n"
                    . "Asesor: {$horario['asesor']} | {$modalidad}\n"
                    . "Lugar/Enlace: {$horario['lugar_enlace']}\n"
                    . "Tema: {$temaLimpio}",
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            return ['ok' => false, 'mensaje' => 'No se pudo registrar la cita por un error en la base de datos.'];
        }
    }

    public function cancelarCita(int $idAlumno, int $idCita): array
    {
        if ($idCita <= 0) {
            return ['ok' => false, 'mensaje' => 'Indica un ID de cita válido. Ejemplo: /cancelar 3'];
        }

        try {
            $this->pdo->beginTransaction();

            $sqlCita = 'SELECT c.id_cita,
                               c.id_horario,
                               c.id_alumno,
                               c.estado,
                               h.id_asesor,
                               h.fecha,
                               h.hora_inicio,
                               m.clave,
                               m.nombre AS materia
                        FROM citas c
                        INNER JOIN horarios h ON h.id_horario = c.id_horario
                        INNER JOIN materias m ON m.id_materia = h.id_materia
                        WHERE c.id_cita = :id_cita
                        FOR UPDATE';
            $stmtCita = $this->pdo->prepare($sqlCita);
            $stmtCita->execute(['id_cita' => $idCita]);
            $cita = $stmtCita->fetch();

            if ($cita === false) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => "No se encontró la cita #{$idCita}."];
            }

            if ((int) $cita['id_alumno'] !== $idAlumno) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => "La cita #{$idCita} no pertenece a tu cuenta."];
            }

            if ($cita['estado'] !== 'pendiente') {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => "La cita #{$idCita} no se puede cancelar porque está en estado '{$cita['estado']}'."];
            }

            // RN-05: Solo hasta 1 hora antes del inicio
            $inicioCita = $this->combinarFechaHora((string) $cita['fecha'], (string) $cita['hora_inicio']);
            if ($inicioCita !== null) {
                $ahora = new DateTimeImmutable('now');
                $limiteCancelacion = $inicioCita->sub(new DateInterval('PT1H'));
                if ($ahora > $limiteCancelacion) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'mensaje' => 'Solo puedes cancelar una cita hasta 1 hora antes de su inicio.'];
                }
            }

            $sqlUpdate = 'UPDATE citas
                          SET estado = \'cancelada\',
                              fecha_cancelacion = NOW()
                          WHERE id_cita = :id_cita
                            AND estado = \'pendiente\'';
            $stmtUpdate = $this->pdo->prepare($sqlUpdate);
            $stmtUpdate->execute(['id_cita' => $idCita]);

            if ($stmtUpdate->rowCount() !== 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => "No se pudo cancelar la cita #{$idCita}."];
            }

            $sqlAlumno = 'SELECT nombre, apellidos FROM usuarios WHERE id_usuario = :id_alumno LIMIT 1';
            $stmtAlumno = $this->pdo->prepare($sqlAlumno);
            $stmtAlumno->execute(['id_alumno' => $idAlumno]);
            $alumno = $stmtAlumno->fetch();
            $nombreAlumno = $alumno !== false ? ($alumno['nombre'] . ' ' . $alumno['apellidos']) : 'Un alumno';

            $horaInicio = substr((string) $cita['hora_inicio'], 0, 5);
            $mensajeNotif = mb_substr(
                "{$nombreAlumno} canceló la cita #{$idCita} de {$cita['clave']} ({$cita['materia']}) del {$cita['fecha']} a las {$horaInicio}.",
                0,
                500
            );

            $sqlNotif = 'INSERT INTO notificaciones (id_usuario, id_cita, tipo, mensaje, enviada)
                         VALUES (:id_usuario, :id_cita, \'cancelacion\', :mensaje, 0)';
            $stmtNotif = $this->pdo->prepare($sqlNotif);
            $stmtNotif->execute([
                'id_usuario' => (int) $cita['id_asesor'],
                'id_cita' => $idCita,
                'mensaje' => $mensajeNotif,
            ]);

            $this->pdo->commit();

            return [
                'ok' => true,
                'mensaje' => "Cita #{$idCita} ({$cita['clave']} - {$cita['materia']}) cancelada correctamente.",
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            return ['ok' => false, 'mensaje' => 'Ocurrió un error al cancelar la cita en la base de datos.'];
        }
    }

    /**
     * B6: Notifica al alumno cuando el asesor cancela o confirma una cita.
     */
    public function notificarAlumnoCambioCita(int $idCita, string $tipoEvento, ?string $motivo = null): bool
    {
        $sql = 'SELECT c.id_cita,
                       c.id_alumno,
                       h.fecha,
                       h.hora_inicio,
                       m.clave,
                       m.nombre AS materia
                FROM citas c
                INNER JOIN horarios h ON h.id_horario = c.id_horario
                INNER JOIN materias m ON m.id_materia = h.id_materia
                WHERE c.id_cita = :id_cita
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id_cita' => $idCita]);
        $cita = $stmt->fetch();

        if ($cita === false) {
            return false;
        }

        $horaInicio = substr((string) $cita['hora_inicio'], 0, 5);
        $extraMotivo = ($motivo !== null && trim($motivo) !== '') ? ' Motivo: ' . trim($motivo) : '';

        if ($tipoEvento === 'confirmada') {
            $tipoDb = 'confirmacion';
            $texto = "Tu cita #{$idCita} de {$cita['clave']} ({$cita['materia']}) para el {$cita['fecha']} a las {$horaInicio} fue confirmada.";
        } else {
            $tipoDb = 'cancelacion';
            $texto = "Tu cita #{$idCita} de {$cita['clave']} ({$cita['materia']}) del {$cita['fecha']} a las {$horaInicio} fue cancelada por el asesor.{$extraMotivo}";
        }

        $sqlNotif = 'INSERT INTO notificaciones (id_usuario, id_cita, tipo, mensaje, enviada)
                     VALUES (:id_usuario, :id_cita, :tipo, :mensaje, 0)';
        $stmtNotif = $this->pdo->prepare($sqlNotif);
        $stmtNotif->execute([
            'id_usuario' => (int) $cita['id_alumno'],
            'id_cita' => $idCita,
            'tipo' => $tipoDb,
            'mensaje' => mb_substr($texto, 0, 500),
        ]);

        return true;
    }

    /**
     * RN-06: Si el asesor cancela un horario con citas, todas se cancelan y los alumnos se notifican por Telegram.
     */
    public function cancelarHorarioConCitas(int $idHorario, ?int $idAsesor = null): array
    {
        if ($idHorario <= 0) {
            return ['ok' => false, 'mensaje' => 'ID de horario inválido.', 'canceladas' => 0];
        }

        try {
            $this->pdo->beginTransaction();

            $sqlHorario = 'SELECT h.id_horario,
                                  h.id_asesor,
                                  h.fecha,
                                  h.hora_inicio,
                                  h.estado,
                                  m.clave,
                                  m.nombre AS materia
                           FROM horarios h
                           INNER JOIN materias m ON m.id_materia = h.id_materia
                           WHERE h.id_horario = :id_horario
                           FOR UPDATE';
            $stmtHorario = $this->pdo->prepare($sqlHorario);
            $stmtHorario->execute(['id_horario' => $idHorario]);
            $horario = $stmtHorario->fetch();

            if ($horario === false) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => "No se encontró el horario #{$idHorario}.", 'canceladas' => 0];
            }

            if ($idAsesor !== null && (int) $horario['id_asesor'] !== $idAsesor) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'Ese horario no pertenece a tu cuenta de asesor.', 'canceladas' => 0];
            }

            $sqlUpdHorario = 'UPDATE horarios
                              SET estado = \'cancelado\'
                              WHERE id_horario = :id_horario';
            $stmtUpdHorario = $this->pdo->prepare($sqlUpdHorario);
            $stmtUpdHorario->execute(['id_horario' => $idHorario]);

            $sqlCitas = 'SELECT id_cita, id_alumno
                         FROM citas
                         WHERE id_horario = :id_horario
                           AND estado = \'pendiente\'
                         FOR UPDATE';
            $stmtCitas = $this->pdo->prepare($sqlCitas);
            $stmtCitas->execute(['id_horario' => $idHorario]);
            $citasAfectadas = $stmtCitas->fetchAll();

            $sqlUpdCitas = 'UPDATE citas
                            SET estado = \'cancelada\',
                                fecha_cancelacion = NOW()
                            WHERE id_horario = :id_horario
                              AND estado = \'pendiente\'';
            $stmtUpdCitas = $this->pdo->prepare($sqlUpdCitas);
            $stmtUpdCitas->execute(['id_horario' => $idHorario]);
            $totalCanceladas = $stmtUpdCitas->rowCount();

            $horaInicio = substr((string) $horario['hora_inicio'], 0, 5);
            $sqlNotif = 'INSERT INTO notificaciones (id_usuario, id_cita, tipo, mensaje, enviada)
                         VALUES (:id_usuario, :id_cita, \'cancelacion\', :mensaje, 0)';
            $stmtNotif = $this->pdo->prepare($sqlNotif);

            foreach ($citasAfectadas as $cita) {
                $idCitaAf = (int) $cita['id_cita'];
                $msg = "Tu cita #{$idCitaAf} de {$horario['clave']} ({$horario['materia']}) el {$horario['fecha']} a las {$horaInicio} fue cancelada porque el asesor canceló el horario.";
                $stmtNotif->execute([
                    'id_usuario' => (int) $cita['id_alumno'],
                    'id_cita' => $idCitaAf,
                    'mensaje' => mb_substr($msg, 0, 500),
                ]);
            }

            $this->pdo->commit();

            return [
                'ok' => true,
                'canceladas' => $totalCanceladas,
                'mensaje' => "Horario #{$idHorario} cancelado. Citas canceladas y notificadas: {$totalCanceladas}.",
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            return ['ok' => false, 'mensaje' => 'Error al cancelar el horario y sus citas.', 'canceladas' => 0];
        }
    }

    public function obtenerNotificacionesPendientes(int $limite = 20): array
    {
        $limiteSeguro = max(1, min(100, $limite));

        $sql = 'SELECT n.id_notificacion,
                       n.id_usuario,
                       n.id_cita,
                       n.tipo,
                       n.mensaje,
                       u.telegram_chat_id
                FROM notificaciones n
                INNER JOIN usuarios u ON u.id_usuario = n.id_usuario
                WHERE n.enviada = 0
                  AND u.activo = 1
                  AND u.telegram_chat_id IS NOT NULL
                ORDER BY n.id_notificacion ASC
                LIMIT ' . $limiteSeguro;

        $stmt = $this->pdo->query($sql);

        return $stmt->fetchAll();
    }

    public function marcarNotificacionEnviada(int $idNotificacion): void
    {
        $sql = 'UPDATE notificaciones
                SET enviada = 1,
                    fecha_envio = NOW()
                WHERE id_notificacion = :id_notificacion';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id_notificacion' => $idNotificacion]);
    }
}