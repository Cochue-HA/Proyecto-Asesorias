<?php
$host = "localhost";
$usuario_bd = "root";
$password_bd = "";
$nombre_bd = "asesoriabot";

$conn = new mysqli($host, $usuario_bd, $password_bd, $nombre_bd);

if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");