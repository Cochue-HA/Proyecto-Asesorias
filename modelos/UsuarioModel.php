<?php

declare(strict_types=1);

final class UsuarioModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function obtenerPorChatId(int $chatId): ?array
    {
        $sql = 'SELECT id_usuario, nombre, apellidos, correo, rol, matricula, telegram_chat_id, activo
                FROM usuarios
                WHERE telegram_chat_id = :chat_id
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['chat_id' => $chatId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function vincularPorCodigo(int $chatId, string $codigo): array
    {
        $codigoNormalizado = strtoupper(trim($codigo));

        if ($codigoNormalizado === '') {
            return ['ok' => false, 'mensaje' => 'Debes indicar un código. Ejemplo: /vincular ABCD1234'];
        }

        $usuarioActualChat = $this->obtenerPorChatId($chatId);
        if ($usuarioActualChat !== null) {
            return [
                'ok' => false,
                'mensaje' => 'Este chat ya está vinculado a la cuenta de ' . $usuarioActualChat['nombre'] . ' ' . $usuarioActualChat['apellidos'] . '.',
            ];
        }

        $sqlCodigo = 'SELECT cv.id_codigo, cv.id_usuario, cv.usado, cv.fecha_expira,
                             u.nombre, u.apellidos, u.rol, u.matricula, u.telegram_chat_id, u.activo
                      FROM codigos_vinculacion cv
                      INNER JOIN usuarios u ON u.id_usuario = cv.id_usuario
                      WHERE cv.codigo = :codigo
                      LIMIT 1';

        $stmtCodigo = $this->pdo->prepare($sqlCodigo);
        $stmtCodigo->execute(['codigo' => $codigoNormalizado]);
        $registro = $stmtCodigo->fetch();

        if ($registro === false) {
            return ['ok' => false, 'mensaje' => 'El código ingresado no existe. Verifica que esté bien escrito.'];
        }

        if ((int) $registro['usado'] === 1) {
            return ['ok' => false, 'mensaje' => 'Ese código ya fue utilizado anteriormente.'];
        }

        if (strtotime((string) $registro['fecha_expira']) <= time()) {
            return ['ok' => false, 'mensaje' => 'Ese código ya expiró. Solicita uno nuevo.'];
        }

        if ((int) $registro['activo'] !== 1) {
            return ['ok' => false, 'mensaje' => 'La cuenta asociada a este código está inactiva.'];
        }

        if ($registro['telegram_chat_id'] !== null && (int) $registro['telegram_chat_id'] !== $chatId) {
            return ['ok' => false, 'mensaje' => 'Esa cuenta ya se encuentra vinculada a otro chat de Telegram.'];
        }

        try {
            $this->pdo->beginTransaction();

            $sqlUsuario = 'UPDATE usuarios
                           SET telegram_chat_id = :chat_id
                           WHERE id_usuario = :id_usuario AND telegram_chat_id IS NULL';
            $stmtUsuario = $this->pdo->prepare($sqlUsuario);
            $stmtUsuario->execute([
                'chat_id' => $chatId,
                'id_usuario' => (int) $registro['id_usuario'],
            ]);

            if ($stmtUsuario->rowCount() !== 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'No se pudo completar la vinculación. Intenta de nuevo.'];
            }

            $sqlMarcar = 'UPDATE codigos_vinculacion
                          SET usado = 1
                          WHERE id_codigo = :id_codigo AND usado = 0';
            $stmtMarcar = $this->pdo->prepare($sqlMarcar);
            $stmtMarcar->execute(['id_codigo' => (int) $registro['id_codigo']]);

            if ($stmtMarcar->rowCount() !== 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'mensaje' => 'El código ya no está disponible.'];
            }

            $this->pdo->commit();

            $nombreCompleto = $registro['nombre'] . ' ' . $registro['apellidos'];
            $extra = $registro['matricula'] !== null ? " (Matrícula: {$registro['matricula']})" : '';

            return [
                'ok' => true,
                'mensaje' => "Cuenta vinculada correctamente a {$nombreCompleto}{$extra}.",
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            return ['ok' => false, 'mensaje' => 'Ocurrió un error al guardar la vinculación en la base de datos.'];
        }
    }
}