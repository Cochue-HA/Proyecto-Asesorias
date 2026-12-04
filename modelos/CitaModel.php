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