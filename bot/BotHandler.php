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
    private string $stateFile;

    public function __construct(
        TelegramClient $telegram,
        ?UsuarioModel $usuarioModel = null,
        ?CitaModel $citaModel = null
    ) {
        $this->telegram = $telegram;
        $this->usuarioModel = $usuarioModel;
        $this->citaModel = $citaModel;
        $this->stateFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'asesoriabot_sessions.json';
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
            $this->limpiarEstado($chatId);
            $this->sendStart($chatId, $firstName);
            return;
        }

        if ($text === '/ayuda' || str_starts_with($text, '/ayuda ')) {
            $this->limpiarEstado($chatId);
            $this->sendHelp($chatId);
            return;
        }

        if ($text === '/cancelar_flujo') {
            $this->limpiarEstado($chatId);
            $this->enviar($chatId, 'Flujo cancelado. Escribe /ayuda para ver los comandos disponibles.');
            return;
        }

        if ($text === '/vincular' || str_starts_with($text, '/vincular ')) {
            $this->limpiarEstado($chatId);
            $parts = preg_split('/\s+/', $text, 2);
            $codigo = $parts[1] ?? '';
            $this->handleVincular($chatId, $codigo);
            return;
        }

        if ($text === '/materias' || str_starts_with($text, '/materias ')) {
            $this->limpiarEstado($chatId);
            $this->handleMaterias($chatId);
            return;
        }

        if ($text === '/horarios' || str_starts_with($text, '/horarios ')) {
            $this->limpiarEstado($chatId);
            $parts = preg_split('/\s+/', $text, 2);
            $filtro = $parts[1] ?? null;
            $this->handleHorarios($chatId, $filtro);
            return;
        }

        if ($text === '/reservar' || str_starts_with($text, '/reservar ')) {
            $parts = preg_split('/\s+/', $text, 3);
            $idHorarioDirecto = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : 0;
            $temaDirecto = $parts[2] ?? '';

            if ($idHorarioDirecto > 0 && trim($temaDirecto) !== '') {
                $this->limpiarEstado($chatId);
                $this->handleReservarDirecto($chatId, $idHorarioDirecto, $temaDirecto);
            } else {
                $this->iniciarFlujoReservar($chatId);
            }
            return;
        }

        if ($text === '/miscitas' || str_starts_with($text, '/miscitas ')) {
            $this->limpiarEstado($chatId);
            $this->handleMisCitas($chatId);
            return;
        }

        if ($text === '/cancelar' || str_starts_with($text, '/cancelar ')) {
            $this->limpiarEstado($chatId);
            $parts = preg_split('/\s+/', $text, 2);
            $idCita = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : 0;
            $this->solicitarConfirmacionCancelar($chatId, $idCita);
            return;
        }

        // Si el usuario está en medio de un flujo guiado (por ejemplo, escribiendo el tema)
        if ($this->manejarEntradaConversacional($chatId, $text)) {
            return;
        }

        $this->enviar(
            $chatId,
            "No reconocí ese comando. Escribe /ayuda para ver las opciones disponibles."
        );
    }

    private function handleCallbackQuery(array $callbackQuery): void
    {
        $chatId = (int) ($callbackQuery['message']['chat']['id'] ?? 0);
        $data = (string) ($callbackQuery['data'] ?? '');

        if ($chatId === 0 || $data === '') {
            return;
        }

        if ($data === 'cmd_ayuda') {
            $this->sendHelp($chatId);
            return;
        }

        if ($data === 'flujo_cancelar') {
            $this->limpiarEstado($chatId);
            $this->enviar($chatId, 'Operación cancelada.');
            return;
        }

        // B3: Ver horarios de una materia desde teclado inline
        if (str_starts_with($data, 'hor_mat:')) {
            $clave = substr($data, strlen('hor_mat:'));
            $this->handleHorarios($chatId, $clave);
            return;
        }

        // B4: Paso 1 -> Seleccionar materia en /reservar
        if (str_starts_with($data, 'res_mat:')) {
            $idMateria = (int) substr($data, strlen('res_mat:'));
            $this->seleccionarMateriaReserva($chatId, $idMateria);
            return;
        }

        // B4: Paso 2 -> Seleccionar horario en /reservar
        if (str_starts_with($data, 'res_hor:')) {
            $idHorario = (int) substr($data, strlen('res_hor:'));
            $this->seleccionarHorarioReserva($chatId, $idHorario);
            return;
        }

        // B4: Paso 4 -> Confirmar o cancelar reserva
        if ($data === 'res_conf_si') {
            $this->confirmarReservaGuiada($chatId);
            return;
        }

        if ($data === 'res_conf_no') {
            $this->limpiarEstado($chatId);
            $this->enviar($chatId, 'Reserva cancelada. Puedes iniciar de nuevo con /reservar.');
            return;
        }

        // B5: Confirmar o abortar cancelación de cita
        if (str_starts_with($data, 'can_ask:')) {
            $idCita = (int) substr($data, strlen('can_ask:'));
            $this->solicitarConfirmacionCancelar($chatId, $idCita);
            return;
        }

        if (str_starts_with($data, 'can_si:')) {
            $idCita = (int) substr($data, strlen('can_si:'));
            $this->ejecutarCancelacionConfirmada($chatId, $idCita);
            return;
        }

        if (str_starts_with($data, 'can_no:')) {
            $idCita = (int) substr($data, strlen('can_no:'));
            $this->enviar($chatId, "Se mantuvo la cita #{$idCita} sin cambios.");
        }
    }

    private function enviar(int $chatId, string $mensaje, ?array $replyMarkup = null): void
    {
        if ($replyMarkup !== null) {
            $this->telegram->sendMessage($chatId, $mensaje, $replyMarkup);
            return;
        }

        $this->telegram->sendMessage($chatId, $mensaje);
    }

    // B1: /start y /ayuda
    private function sendStart(int $chatId, string $firstName): void
    {
        $mensaje = "Hola, {$firstName}. Bienvenido a Asesoría Bot UP.\n\n"
            . "Usa /vincular CODIGO para enlazar tu cuenta o /ayuda para ver los comandos.";

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => 'Ver ayuda', 'callback_data' => 'cmd_ayuda'],
                    ['text' => 'Ver materias', 'callback_data' => 'hor_mat:'],
                ],
            ],
        ];

        $this->enviar($chatId, $mensaje, $keyboard);
    }

    private function sendHelp(int $chatId): void
    {
        $mensaje = "Comandos disponibles:\n"
            . "/start - Mensaje de bienvenida\n"
            . "/ayuda - Ver esta lista de comandos\n"
            . "/vincular CODIGO - Vincular tu cuenta de Telegram\n"
            . "/materias - Ver materias disponibles con botones\n"
            . "/horarios [CLAVE] - Ver horarios disponibles\n"
            . "/reservar - Flujo guiado para reservar una cita\n"
            . "/miscitas - Consultar tus citas\n"
            . "/cancelar ID - Cancelar una cita (pide confirmación)";

        $this->enviar($chatId, $mensaje);
    }

    // B2: /vincular
    private function handleVincular(int $chatId, string $codigo): void
    {
        if ($this->usuarioModel === null) {
            $this->enviar($chatId, 'La conexión con la base de datos no está disponible.');
            return;
        }

        $resultado = $this->usuarioModel->vincularPorCodigo($chatId, $codigo);
        $this->enviar($chatId, $resultado['mensaje']);
    }

    private function obtenerUsuarioVinculado(int $chatId): ?array
    {
        if ($this->usuarioModel === null) {
            $this->enviar($chatId, 'La conexión con la base de datos no está disponible.');
            return null;
        }

        $usuario = $this->usuarioModel->obtenerPorChatId($chatId);
        if ($usuario === null) {
            $this->enviar(
                $chatId,
                'Tu cuenta aún no está vinculada. Usa /vincular CODIGO primero.'
            );
            return null;
        }

        if ((int) $usuario['activo'] !== 1) {
            $this->enviar($chatId, 'Tu cuenta se encuentra inactiva.');
            return null;
        }

        return $usuario;
    }

    // B3: /materias con teclado inline
    private function handleMaterias(int $chatId): void
    {
        if ($this->obtenerUsuarioVinculado($chatId) === null) {
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $materias = $this->citaModel->listarMateriasActivas();
        if ($materias === []) {
            $this->enviar($chatId, 'No hay materias activas registradas en este momento.');
            return;
        }

        $lineas = ["Materias disponibles para asesoría (toca una para ver sus horarios):\n"];
        $filasBotones = [];

        foreach ($materias as $materia) {
            $clave = (string) $materia['clave'];
            $nombre = (string) $materia['nombre'];
            $lineas[] = "• {$clave} - {$nombre}";
            $filasBotones[] = [
                [
                    'text' => "{$clave} - {$nombre}",
                    'callback_data' => "hor_mat:{$clave}",
                ],
            ];
        }

        $filasBotones[] = [
            ['text' => 'Ver todos los horarios', 'callback_data' => 'hor_mat:'],
        ];

        $this->enviar($chatId, implode("\n", $lineas), ['inline_keyboard' => $filasBotones]);
    }

    // B3: /horarios con teclado inline
    private function handleHorarios(int $chatId, ?string $filtroMateria): void
    {
        if ($this->obtenerUsuarioVinculado($chatId) === null) {
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $horarios = $this->citaModel->listarHorariosDisponibles($filtroMateria);
        if ($horarios === []) {
            $msg = $filtroMateria !== null && trim($filtroMateria) !== ''
                ? "No hay horarios con cupo disponible para el filtro indicado."
                : "No hay horarios con cupo disponible por el momento.";
            $this->enviar($chatId, $msg);
            return;
        }

        $lineas = ["Horarios disponibles:\n"];
        $filasBotones = [];

        foreach ($horarios as $h) {
            $idHorario = (int) $h['id_horario'];
            $horaInicio = substr((string) $h['hora_inicio'], 0, 5);
            $horaFin = substr((string) $h['hora_fin'], 0, 5);
            $modalidad = $h['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial';

            $lineas[] = "ID #{$idHorario} | {$h['clave']} - {$h['materia']}";
            $lineas[] = "Fecha: {$h['fecha']} ({$horaInicio} - {$horaFin})";
            $lineas[] = "Asesor: {$h['asesor']} | {$modalidad}";
            $lineas[] = "Lugar/Enlace: {$h['lugar_enlace']}";
            $lineas[] = "Cupo disponible: {$h['disponibles']} de {$h['cupo']}\n";

            $filasBotones[] = [
                [
                    'text' => "Reservar #{$idHorario} ({$h['clave']} {$horaInicio})",
                    'callback_data' => "res_hor:{$idHorario}",
                ],
            ];
        }

        $this->enviar($chatId, implode("\n", $lineas), ['inline_keyboard' => $filasBotones]);
    }

    // B4: Flujo guiado /reservar (materia -> horario -> tema -> confirmación)
    private function iniciarFlujoReservar(int $chatId): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->enviar($chatId, 'Solo las cuentas con rol de alumno pueden reservar asesorías.');
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $materias = $this->citaModel->listarMateriasActivas();
        if ($materias === []) {
            $this->enviar($chatId, 'No hay materias activas disponibles para reservar.');
            return;
        }

        $this->guardarEstado($chatId, [
            'paso' => 'elegir_materia',
            'id_alumno' => (int) $usuario['id_usuario'],
        ]);

        $filas = [];
        foreach ($materias as $m) {
            $filas[] = [
                [
                    'text' => "{$m['clave']} - {$m['nombre']}",
                    'callback_data' => 'res_mat:' . (int) $m['id_materia'],
                ],
            ];
        }
        $filas[] = [['text' => 'Cancelar flujo', 'callback_data' => 'flujo_cancelar']];

        $this->enviar(
            $chatId,
            "Paso 1 de 4: Selecciona la materia para tu asesoría:",
            ['inline_keyboard' => $filas]
        );
    }

    private function seleccionarMateriaReserva(int $chatId, int $idMateria): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null || $usuario['rol'] !== 'alumno' || $this->citaModel === null) {
            return;
        }

        $horarios = $this->citaModel->listarHorariosDisponibles((string) $idMateria);
        if ($horarios === []) {
            $this->enviar($chatId, 'No hay horarios disponibles para esa materia en este momento. Elige otra con /reservar.');
            return;
        }

        $estado = $this->obtenerEstado($chatId) ?? [];
        $estado['paso'] = 'elegir_horario';
        $estado['id_alumno'] = (int) $usuario['id_usuario'];
        $estado['id_materia'] = $idMateria;
        $this->guardarEstado($chatId, $estado);

        $filas = [];
        foreach ($horarios as $h) {
            $idH = (int) $h['id_horario'];
            $ini = substr((string) $h['hora_inicio'], 0, 5);
            $fin = substr((string) $h['hora_fin'], 0, 5);
            $filas[] = [
                [
                    'text' => "#{$idH} | {$h['fecha']} {$ini}-{$fin} ({$h['asesor']})",
                    'callback_data' => "res_hor:{$idH}",
                ],
            ];
        }
        $filas[] = [['text' => 'Cancelar flujo', 'callback_data' => 'flujo_cancelar']];

        $this->enviar(
            $chatId,
            "Paso 2 de 4: Elige el horario disponible:",
            ['inline_keyboard' => $filas]
        );
    }

    private function seleccionarHorarioReserva(int $chatId, int $idHorario): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->enviar($chatId, 'Solo las cuentas con rol de alumno pueden reservar asesorías.');
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $horarios = $this->citaModel->listarHorariosDisponibles();
        $horarioElegido = null;
        foreach ($horarios as $h) {
            if ((int) $h['id_horario'] === $idHorario) {
                $horarioElegido = $h;
                break;
            }
        }

        if ($horarioElegido === null) {
            $this->enviar($chatId, 'Ese horario ya no está disponible. Usa /reservar para elegir otro.');
            return;
        }

        $this->guardarEstado($chatId, [
            'paso' => 'esperando_tema',
            'id_alumno' => (int) $usuario['id_usuario'],
            'horario' => $horarioElegido,
        ]);

        $ini = substr((string) $horarioElegido['hora_inicio'], 0, 5);
        $fin = substr((string) $horarioElegido['hora_fin'], 0, 5);

        $this->enviar(
            $chatId,
            "Paso 3 de 4: Escribe en un mensaje el tema o duda para tu asesoría en {$horarioElegido['clave']} ({$horarioElegido['fecha']} {$ini}-{$fin}).\n\nEscribe /cancelar_flujo para abortar."
        );
    }

    private function manejarEntradaConversacional(int $chatId, string $text): bool
    {
        $estado = $this->obtenerEstado($chatId);
        if ($estado === null || ($estado['paso'] ?? '') !== 'esperando_tema') {
            return false;
        }

        $tema = trim($text);
        if ($tema === '') {
            $this->enviar($chatId, 'Por favor escribe un tema válido para la asesoría.');
            return true;
        }

        $horario = $estado['horario'] ?? null;
        if (!is_array($horario)) {
            $this->limpiarEstado($chatId);
            return false;
        }

        $estado['paso'] = 'confirmar_reserva';
        $estado['tema'] = $tema;
        $this->guardarEstado($chatId, $estado);

        $ini = substr((string) $horario['hora_inicio'], 0, 5);
        $fin = substr((string) $horario['hora_fin'], 0, 5);
        $modalidad = $horario['modalidad'] === 'en_linea' ? 'En línea' : 'Presencial';

        $resumen = "Paso 4 de 4: Confirma los datos de tu reserva:\n\n"
            . "• Materia: {$horario['clave']} - {$horario['materia']}\n"
            . "• Fecha: {$horario['fecha']} ({$ini} - {$fin})\n"
            . "• Asesor: {$horario['asesor']} | {$modalidad}\n"
            . "• Lugar/Enlace: {$horario['lugar_enlace']}\n"
            . "• Tema: {$tema}";

        $teclado = [
            'inline_keyboard' => [
                [
                    ['text' => 'Confirmar reserva', 'callback_data' => 'res_conf_si'],
                    ['text' => 'Cancelar', 'callback_data' => 'res_conf_no'],
                ],
            ],
        ];

        $this->enviar($chatId, $resumen, $teclado);

        return true;
    }

    private function confirmarReservaGuiada(int $chatId): void
    {
        $estado = $this->obtenerEstado($chatId);
        $this->limpiarEstado($chatId);

        if ($this->citaModel === null || $estado === null || ($estado['paso'] ?? '') !== 'confirmar_reserva') {
            $this->enviar($chatId, 'La sesión de reserva expiró. Inicia de nuevo con /reservar.');
            return;
        }

        $idAlumno = (int) ($estado['id_alumno'] ?? 0);
        $idHorario = (int) ($estado['horario']['id_horario'] ?? 0);
        $tema = (string) ($estado['tema'] ?? '');

        $resultado = $this->citaModel->reservarCita($idAlumno, $idHorario, $tema);
        $this->enviar($chatId, $resultado['mensaje']);
    }

    private function handleReservarDirecto(int $chatId, int $idHorario, string $tema): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->enviar($chatId, 'Solo las cuentas con rol de alumno pueden reservar asesorías.');
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $resultado = $this->citaModel->reservarCita((int) $usuario['id_usuario'], $idHorario, $tema);
        $this->enviar($chatId, $resultado['mensaje']);
    }

    // B5: /miscitas y /cancelar con confirmación
    private function handleMisCitas(int $chatId): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $citas = $this->citaModel->listarCitasPorAlumno((int) $usuario['id_usuario']);
        if ($citas === []) {
            $this->enviar($chatId, 'No tienes citas registradas todavía.');
            return;
        }

        $lineas = ["Tus citas:\n"];
        $filasBotones = [];

        foreach ($citas as $cita) {
            $idCita = (int) $cita['id_cita'];
            $horaInicio = substr((string) $cita['hora_inicio'], 0, 5);
            $horaFin = substr((string) $cita['hora_fin'], 0, 5);
            $lineas[] = "Cita #{$idCita} | Estado: {$cita['estado']}";
            $lineas[] = "Materia: {$cita['clave']} - {$cita['materia']}";
            $lineas[] = "Fecha: {$cita['fecha']} ({$horaInicio} - {$horaFin})";
            $lineas[] = "Asesor: {$cita['asesor']}";
            $lineas[] = "Tema: {$cita['tema']}\n";

            if ($cita['estado'] === 'pendiente') {
                $filasBotones[] = [
                    [
                        'text' => "Cancelar cita #{$idCita}",
                        'callback_data' => "can_ask:{$idCita}",
                    ],
                ];
            }
        }

        $this->enviar(
            $chatId,
            implode("\n", $lineas),
            $filasBotones !== [] ? ['inline_keyboard' => $filasBotones] : null
        );
    }

    private function solicitarConfirmacionCancelar(int $chatId, int $idCita): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->enviar($chatId, 'Solo las cuentas con rol de alumno pueden cancelar citas.');
            return;
        }

        if ($idCita <= 0) {
            $this->enviar($chatId, 'Indica un ID de cita válido. Ejemplo: /cancelar 3 o usa /miscitas.');
            return;
        }

        $teclado = [
            'inline_keyboard' => [
                [
                    ['text' => "Sí, cancelar #{$idCita}", 'callback_data' => "can_si:{$idCita}"],
                    ['text' => 'No, mantener', 'callback_data' => "can_no:{$idCita}"],
                ],
            ],
        ];

        $this->enviar(
            $chatId,
            "¿Estás seguro de que deseas cancelar la cita #{$idCita}?",
            $teclado
        );
    }

    private function ejecutarCancelacionConfirmada(int $chatId, int $idCita): void
    {
        $usuario = $this->obtenerUsuarioVinculado($chatId);
        if ($usuario === null) {
            return;
        }

        if ($usuario['rol'] !== 'alumno') {
            $this->enviar($chatId, 'Solo las cuentas con rol de alumno pueden cancelar citas.');
            return;
        }

        if ($this->citaModel === null) {
            $this->enviar($chatId, 'El módulo de asesorías no está disponible.');
            return;
        }

        $resultado = $this->citaModel->cancelarCita((int) $usuario['id_usuario'], $idCita);
        $this->enviar($chatId, $resultado['mensaje']);
    }

    // Persistencia ligera de estado por chat_id
    private function cargarEstados(): array
    {
        if (!file_exists($this->stateFile)) {
            return [];
        }

        $raw = file_get_contents($this->stateFile);
        if ($raw === false || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function guardarEstados(array $estados): void
    {
        file_put_contents($this->stateFile, json_encode($estados, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function obtenerEstado(int $chatId): ?array
    {
        $estados = $this->cargarEstados();

        return isset($estados[(string) $chatId]) && is_array($estados[(string) $chatId])
            ? $estados[(string) $chatId]
            : null;
    }

    private function guardarEstado(int $chatId, array $estado): void
    {
        $estados = $this->cargarEstados();
        $estados[(string) $chatId] = $estado;
        $this->guardarEstados($estados);
    }

    private function limpiarEstado(int $chatId): void
    {
        $estados = $this->cargarEstados();
        unset($estados[(string) $chatId]);
        $this->guardarEstados($estados);
    }
}