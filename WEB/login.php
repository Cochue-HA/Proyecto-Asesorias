<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.html");
    exit;
}

$identificador = trim($_POST['identificador'] ?? '');
$password = $_POST['password'] ?? '';
$rol_form = strtolower(trim($_POST['rol'] ?? ''));

$mapa_roles = [
    'alumno'        => 'alumno',
    'maestro'       => 'asesor',
    'asesor'        => 'asesor',
    'admin'         => 'administrador',
    'administrador' => 'administrador'
];
$rol_bd = $mapa_roles[$rol_form] ?? '';

if ($identificador === '' || $password === '' || $rol_bd === '') {
    header("Location: index.html?error=campos_vacios");
    exit;
}

$sql = "SELECT * FROM usuarios WHERE (correo = ? OR matricula = ?) AND rol = ? AND activo = 1 LIMIT 1";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Error en la consulta SQL: " . $conn->error);
}

$stmt->bind_param("sss", $identificador, $identificador, $rol_bd);
$stmt->execute();
$resultado = $stmt->get_result();

if ($usuario = $resultado->fetch_assoc()) {
    $hash = $usuario['password_hash'] ?? $usuario['password'] ?? $usuario['contrasena'] ?? '';

    if (password_verify($password, $hash) || hash_equals((string)$hash, $password)) {
        $_SESSION['id_usuario'] = $usuario['id_usuario'] ?? $usuario['id'];
        $_SESSION['nombre_completo'] = trim(($usuario['nombre'] ?? '') . ' ' . ($usuario['apellidos'] ?? ''));
        $_SESSION['rol'] = $usuario['rol'];
        $_SESSION['matricula'] = $usuario['matricula'] ?? '';

        if ($usuario['rol'] === 'alumno') {
            header("Location: alumno.php");
        } elseif ($usuario['rol'] === 'asesor') {
            header("Location: maestro.php");
        } elseif ($usuario['rol'] === 'administrador') {
            header("Location: admin_materias.php");
        }
        exit;
    }
}

header("Location: index.html?error=credenciales");
exit;