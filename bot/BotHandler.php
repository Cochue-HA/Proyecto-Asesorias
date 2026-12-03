<?php

declare(strict_types=1);

require_once __DIR__ . '/TelegramClient.php';
require_once __DIR__ . '/../modelos/UsuarioModel.php';
require_once __DIR__ . '/../modelos/CitaModel.php';

final class BotHandler
{
    private TelegramClient $telegram;
    private ?UsuarioModel $usuarioModel;
    private ?CitaModel $citaModel;

    public function __construct(
        TelegramClient $telegram,
        ?UsuarioModel $usuarioModel = null,
        ?CitaModel $citaModel = null
    ) {
        $this->telegram = $telegram;
        $this->usuarioModel = $usuarioModel;
        $this->citaModel = $citaModel;
    }

    public function handleUpdate(array $update): void
    {
        if (isset($update['callback_query'])) {
            $this->handleCallbackQuery($update['callback_query']);
            return;
        }

        if (!isset($update['message']['text'], $update['message']['chat']['id'])) {
            return;
        }

        $chatId = (int) $update['message']['chat']['id'];
        $text = trim((string) $update['message']['text']);
        $firstName = (string) ($update['message']['from']['first_name'] ?? 'compañero');

        if ($text === '/start' || str_starts_with($text, '/start ')) {
            $this->sendStart($chatId, $firstName);
            return;
        }

        if ($text === '/ayuda' || str_starts_with($text, '/ayuda ')) {
            $this->sendHelp($chatId);
            return;
        }

        if ($text === '/vincular' || str_starts_with($text, '/vincular ')) {
            $parts = preg_split('/\s+/', $text, 2);
            $codigo = $parts[1] ?? '';
            $this->handleVincular($chatId, $codigo);
            return;
        }

        if ($text === '/materias' || str_starts_with($text, '/materias ')) {
            $this->handleMaterias($chatId);
            return;
        }

        if ($text === '/horarios' || str_starts_with($text, '/horarios ')) {
            $parts = preg_split('/\s+/', $text, 2);
            $filtro = $parts[1] ?? null;
            $this->handleHorarios($chatId, $filtro);
            return;
        }

        if ($text === '/reservar' || str_starts_with($text, '/reservar ')) {
            $parts = preg_split('/\s+/', $text, 3);
            $idHorario = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : 0;
            $tema = $parts[2] ?? '';
            $this->handleReservar($chatId, $idHorario, $tema);
            return;
        }

        if ($text === '/miscitas' || str_starts_with($text, '/miscitas ')) {
            $this->handleMisCitas($chatId);
            return;
        }

        if ($text === '/cancelar' || str_starts_with($text, '/cancelar ')) {
            $parts = preg_split('/\s+/', $text, 2);
            $idCita = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : 0;
            $this->handleCancelar($chatId, $idCita);
            return;
        }

        $this->telegram->sendMessage(
            $chatId,
            "No reconocí ese comando. Escribe /ayuda para ver las opciones disponibles."
        );
    }

    private function handleCallbackQuery(array $callbackQuery): void
    {
        $chatId = (int) ($callbackQuery['message']['chat']['id'] ?? 0);
        $data = (string) ($callbackQuery['data'] ?? '');

        if ($chatId === 0) {
            return;
        }

        if ($data === 'cmd_ayuda') {
            $this->sendHelp($chatId);
        }
    }

    private function sendStart(int $chatId, string $firstName): void
    {
        $mensaje = "Hola, {$firstName}. Bienvenido a Asesoría Bot UP.\n\n"
            . "Usa /vincular CODIGO para enlazar tu cuenta o /ayuda para ver los comandos.";

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => 'Ver ayuda', 'callback_data' => 'cmd_ayuda'],
                ],
            ],
        ];

        $this->telegram->sendMessage($chatId, $mensaje, $keyboard);
    }

    private function sendHelp(int $chatId): void
    {
        $mensaje = "Comandos disponibles:\n"
            . "/start - Mensaje de bienvenida\n"
            . "/ayuda - Ver esta lista de comandos\n"
            . "/vincular CODIGO - Vincular tu cuenta de Telegram\n"
            . "/materias - Ver materias disponibles\n"
            . "/horarios [CLAVE] - Ver horarios disponibles\n"
            . "/reservar ID TEMA - Reservar una asesoría\n"
            . "/miscitas - Consultar tus citas\n"
            . "/cancelar ID - Cancelar una cita pendiente";

        $this->telegram->sendMessage($chatId, $mensaje);
    }

    private function handleVincular(int $chatId, string $codigo): void
    {
        if ($this->usuarioModel === null) {
            $this->telegram->sendMessage($chatId, 'La conexión con la base de datos no está disponible.');
            return;
        }

        $resultado = $this->usuarioModel->vincularPorCodigo($chatId, $codigo);
        $this->telegram->sendMessage($chatId, $resultado['mensaje']);
    }

    private function obtenerUsuarioVinculado(int $chatId): ?array
    {
        if ($this->usuarioModel === null) {
            $this->telegram->sendMessage($chatId, 'La conexión con la base de datos no está disponible.');
            return null;
        }

        $usuario = $this->usuarioModel->obtenerPorChatId($chatId);
        if ($usuario === null) {
            $this->telegram->sendMessage(
                $chatId,
                'Tu cuenta aún no está vinculada. Usa /vincular CODIGO primero.'
            );
            return null;
        }

        if ((int) $usuario['activo'] !== 1) {
            $this->telegram->sendMessage($chatId, 'Tu cuenta se encuentra inactiva.');
            return null;
        }

        return $usuario;
    }

    private function handleMaterias(int $chatId): void
    {
        if ($this->obtenerUsuarioVinculado($chatId) === null) {
            return;
        }

        if ($this->citaModel === null) {
            $this->telegram->sendMessage($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $materias = $this->citaModel->listarMateriasActivas();
        if ($materias === []) {
            $this->telegram->sendMessage($chatId, 'No hay materias activas registradas en este momento.');
            return;
        }

        $lineas = ["Materias disponibles para asesoría:\n"];
        foreach ($materias as $materia) {
            $lineas[] = "• {$materia['clave']} - {$materia['nombre']}";
        }
        $lineas[] = "\nUsa /horarios CLAVE para ver los horarios de una materia.";

        $this->telegram->sendMessage($chatId, implode("\n", $lineas));
    }

    private function handleHorarios(int $chatId, ?string $filtroMateria): void
    {
        if ($this->obtenerUsuarioVinculado($chatId) === null) {
            return;
        }

        if ($this->citaModel === null) {
            $this->telegram->sendMessage($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $horarios = $this->citaModel->listarHorariosDisponibles($filtroMateria);
        if ($horarios === []) {
            $msg = $filtroMateria !== null && trim($filtroMateria) !== ''
                ? "No hay horarios con cupo disponible para el filtro indicado."
                : "No hay horarios con cupo disponible por el momento.";
            $this->telegram->sendMessage($chatId, $msg);
            return;
        }

        $lineas = ["Horarios disponibles:\n"];
        foreach ($horarios as $h) {
            $horaInicio = substr((string) $h['hora_inicio'], 0, 5);
            $horaFin = substr((string) $h['hora_fin'], 0, 5);
            $modalidad = $h['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial';

            $lineas[] = "ID #{$h['id_horario']} | {$h['clave']} - {$h['materia']}";
            $lineas[] = "Fecha: {$h['fecha']} ({$horaInicio} - {$horaFin})";
            $lineas[] = "Asesor: {$h['asesor']} | {$modalidad}";
            $lineas[] = "Lugar/Enlace: {$h['lugar_enlace']}";
            $lineas[] = "Cupo disponible: {$h['disponibles']} de {$h['cupo']}\n";
        }

        $this->telegram->sendMessage($chatId, implode("\n", $lineas));
    }

    private function handleReservar(int $chatId, int $idHorario, string $tema): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->telegram->sendMessage($chatId, 'Solo las cuentas con rol de alumno pueden reservar asesorías.');
            return;
        }

        if ($this->citaModel === null) {
            $this->telegram->sendMessage($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $resultado = $this->citaModel->reservarCita((int) $usuario['id_usuario'], $idHorario, $tema);
        $this->telegram->sendMessage($chatId, $resultado['mensaje']);
    }

    private function handleMisCitas(int $chatId): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($this->citaModel === null) {
            $this->telegram->sendMessage($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $citas = $this->citaModel->listarCitasPorAlumno((int) $usuario['id_usuario']);
        if ($citas === []) {
            $this->telegram->sendMessage($chatId, 'No tienes citas registradas todavía.');
            return;
        }

        $lineas = ["Tus citas:\n"];
        foreach ($citas as $cita) {
            $horaInicio = substr((string) $cita['hora_inicio'], 0, 5);
            $horaFin = substr((string) $cita['hora_fin'], 0, 5);
            $lineas[] = "Cita #{$cita['id_cita']} | Estado: {$cita['estado']}";
            $lineas[] = "Materia: {$cita['clave']} - {$cita['materia']}";
            $lineas[] = "Fecha: {$cita['fecha']} ({$horaInicio} - {$horaFin})";
            $lineas[] = "Asesor: {$cita['asesor']}";
            $lineas[] = "Tema: {$cita['tema']}\n";
        }

        $this->telegram->sendMessage($chatId, implode("\n", $lineas));
    }

    private function handleCancelar(int $chatId, int $idCita): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->telegram->sendMessage($chatId, 'Solo las cuentas con rol de alumno pueden cancelar citas.');
            return;
        }

        if ($this->citaModel === null) {
            $this->telegram->sendMessage($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $resultado = $this->citaModel->cancelarCita((int) $usuario['id_usuario'], $idCita);
        $this->telegram->sendMessage($chatId, $resultado['mensaje']);
    }
}