-- XAMPP-Lite
-- version 8.4.6
-- https://xampplite.sf.net/
--
-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 06-12-2026 a las 18:19:03
-- Versión del servidor: 11.4.5-MariaDB-log
-- Versión de PHP: 8.4.6

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `asesoriabot`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `asesor_materia`
--

CREATE TABLE `asesor_materia` (
  `id_asesor` int(10) UNSIGNED NOT NULL,
  `id_materia` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `asesor_materia`
--

INSERT INTO `asesor_materia` (`id_asesor`, `id_materia`) VALUES
(2, 1),
(3, 2),
(10, 2),
(2, 3),
(3, 4),
(7, 6),
(12, 7),
(7, 8),
(12, 9),
(16, 9);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `citas`
--

CREATE TABLE `citas` (
  `id_cita` int(10) UNSIGNED NOT NULL,
  `id_horario` int(10) UNSIGNED NOT NULL,
  `id_alumno` int(10) UNSIGNED NOT NULL,
  `tema` varchar(255) NOT NULL,
  `estado` enum('pendiente','cancelada','atendida','no_asistio') NOT NULL DEFAULT 'pendiente',
  `observaciones` text DEFAULT NULL,
  `fecha_reserva` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_cancelacion` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `citas`
--

INSERT INTO `citas` (`id_cita`, `id_horario`, `id_alumno`, `tema`, `estado`, `observaciones`, `fecha_reserva`, `fecha_cancelacion`) VALUES
(5, 12, 14, 'Passé compossé', 'cancelada', NULL, '2026-12-04 08:56:50', NULL),
(6, 15, 14, 'como preparar un pastel', 'cancelada', NULL, '2026-12-04 09:08:08', NULL),
(7, 12, 14, 'Passé compossé', 'cancelada', NULL, '2026-12-04 09:49:45', NULL),
(8, 13, 14, 'toniques', 'cancelada', NULL, '2026-12-04 09:49:59', NULL),
(9, 14, 14, 'si', 'cancelada', NULL, '2026-12-04 09:52:07', NULL),
(10, 16, 15, 'quiero ser cantante de reaggueton', 'cancelada', NULL, '2026-12-04 10:00:14', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `codigos_vinculacion`
--

CREATE TABLE `codigos_vinculacion` (
  `id_codigo` int(10) UNSIGNED NOT NULL,
  `id_usuario` int(10) UNSIGNED NOT NULL,
  `codigo` char(8) NOT NULL,
  `usado` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_expira` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `horarios`
--

CREATE TABLE `horarios` (
  `id_horario` int(10) UNSIGNED NOT NULL,
  `id_asesor` int(10) UNSIGNED NOT NULL,
  `id_materia` int(10) UNSIGNED NOT NULL,
  `fecha` date NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `modalidad` enum('presencial','en_linea') NOT NULL,
  `lugar_enlace` varchar(255) NOT NULL,
  `cupo` tinyint(3) UNSIGNED NOT NULL,
  `estado` enum('activo','cancelado') NOT NULL DEFAULT 'activo'
) ;

--
-- Volcado de datos para la tabla `horarios`
--

INSERT INTO `horarios` (`id_horario`, `id_asesor`, `id_materia`, `fecha`, `hora_inicio`, `hora_fin`, `modalidad`, `lugar_enlace`, `cupo`, `estado`) VALUES
(1, 2, 3, '2026-12-01', '10:00:00', '11:00:00', 'presencial', 'Cubículo 4, Edificio B', 1, 'activo'),
(2, 2, 1, '2026-12-01', '12:00:00', '13:00:00', 'en_linea', 'https://meet.example.com/abc', 3, 'activo'),
(3, 3, 2, '2026-12-02', '09:00:00', '10:00:00', 'presencial', 'Cubículo 2, Edificio A', 2, 'activo'),
(4, 3, 4, '2026-12-03', '11:00:00', '12:00:00', 'presencial', 'Cubículo 2, Edificio A', 2, 'activo'),
(12, 7, 6, '2026-12-05', '10:00:00', '11:00:00', 'presencial', 'UAEM 3 - A65', 5, 'activo'),
(13, 7, 6, '2026-12-05', '14:12:00', '15:33:00', 'presencial', 'UAEM 3 - A66', 2, 'activo'),
(14, 7, 6, '2027-01-05', '10:00:00', '11:00:00', 'presencial', 'UAEM 3 - A69', 29, 'activo'),
(15, 7, 8, '2026-12-05', '10:00:00', '11:00:00', 'presencial', 'UAEM 3 - A65', 5, 'activo'),
(16, 16, 9, '2026-12-05', '10:00:00', '11:00:00', 'presencial', 'UAEM 3 - A69', 1, 'activo');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `materias`
--

CREATE TABLE `materias` (
  `id_materia` int(10) UNSIGNED NOT NULL,
  `clave` varchar(15) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `activa` tinyint(1) NOT NULL DEFAULT 1,
  `asesores_asignados` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `materias`
--

INSERT INTO `materias` (`id_materia`, `clave`, `nombre`, `activa`, `asesores_asignados`) VALUES
(1, 'CAL-101', 'Cálculo Diferencial', 1, NULL),
(2, 'PRO-102', 'Programación Orientada a Objetos', 1, NULL),
(3, 'BD-201', 'Bases de Datos', 1, NULL),
(4, 'ADS-301', 'Análisis y Diseño de Software', 1, NULL),
(6, 'F2AS34', 'Francés 2', 1, 'Miriam Rodriguez'),
(7, 'ALG-018', 'Algebra lineal 3', 1, NULL),
(8, 'COC-029', 'Cocina 2', 1, NULL),
(9, 'MUS-09', 'Musica', 1, NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notificaciones`
--

CREATE TABLE `notificaciones` (
  `id_notificacion` int(10) UNSIGNED NOT NULL,
  `id_usuario` int(10) UNSIGNED NOT NULL,
  `id_cita` int(10) UNSIGNED DEFAULT NULL,
  `tipo` enum('reserva','confirmacion','cancelacion','recordatorio') NOT NULL,
  `mensaje` varchar(500) NOT NULL,
  `enviada` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_envio` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `notificaciones`
--

INSERT INTO `notificaciones` (`id_notificacion`, `id_usuario`, `id_cita`, `tipo`, `mensaje`, `enviada`, `fecha_envio`) VALUES
(1, 2, NULL, 'reserva', 'Ana Gómez reservó Cálculo Diferencial el 01/12/2026 a las 12:00.', 0, NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id_usuario` int(10) UNSIGNED NOT NULL,
  `nombre` varchar(60) NOT NULL,
  `apellidos` varchar(80) NOT NULL,
  `correo` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `rol` enum('administrador','asesor','alumno') NOT NULL,
  `matricula` varchar(20) DEFAULT NULL,
  `telegram_chat_id` bigint(20) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id_usuario`, `nombre`, `apellidos`, `correo`, `password_hash`, `rol`, `matricula`, `telegram_chat_id`, `activo`, `fecha_registro`) VALUES
(1, 'Laura', 'Mendoza Ríos', 'admin@upslp.edu.mx', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'administrador', NULL, NULL, 1, '2026-12-03 12:31:46'),
(2, 'Carlos', 'Hernández Ruiz', 'carlos.h@upslp.edu.mx', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'asesor', NULL, NULL, 1, '2026-12-03 12:31:46'),
(3, 'Marta', 'Silva Torres', 'marta.s@upslp.edu.mx', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'asesor', NULL, NULL, 1, '2026-12-03 12:31:46'),
(7, 'Miriam', 'Rodriguez', 'miri23@upslp.edu.mx', '$2y$12$1zG00zGZPMfyct3uxLEMwel25Wb9a2sYs98HPYU76sKfDJI0ckYoO', 'asesor', 'EMP-0001', NULL, 1, '2026-12-03 20:32:35'),
(10, 'Alicia', 'Fernandez', 'licha12@upslp.edu.mx', '$2y$12$vT1gJlozLnEsFuIA/4oBI.k1K/qvZ0yw88nusOL6H8WFuxjxdNsF2', 'asesor', NULL, NULL, 1, '2026-12-03 23:54:00'),
(12, 'Mauricio', 'Herrera', 'Mau123@uplsp.edu.mx', '$2y$12$9f3rBW7vJzrx7IPmO.ccleoyL91zVB7FeRFNtCv9eTI8thfXUJZmS', 'asesor', NULL, NULL, 1, '2026-12-04 00:30:20'),
(14, 'Alexander', 'Hernández Méndez', '188561@upslp.edu.mx', '$2y$12$Cg9B9rNKfdARJK9FRiN.H.MZdoLSqOm./YQha1ATqqiOckW2DP3C2', 'alumno', '188561', NULL, 1, '2026-12-04 08:55:49'),
(15, 'Alejandro', 'Medina', '188149@upslp.edu.mx', '$2y$12$wTTFzW7I1eVNlHggjqno.OshmiSSmqqe.gr9FVkOb4Admgw0tkI06', 'alumno', '188149', NULL, 1, '2026-12-04 09:55:01'),
(16, 'Gerardo', 'Ortiz', 'Ger23@upslp.edu.mx', '$2y$12$H.cXR2Eidyynzm1VZ009S.LOLgkMWfn47acV1OUxYKQtBQmuwwpr2', 'asesor', NULL, NULL, 1, '2026-12-04 09:56:49');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `asesor_materia`
--
ALTER TABLE `asesor_materia`
  ADD PRIMARY KEY (`id_asesor`,`id_materia`),
  ADD KEY `fk_am_materia` (`id_materia`);

--
-- Indices de la tabla `citas`
--
ALTER TABLE `citas`
  ADD PRIMARY KEY (`id_cita`),
  ADD KEY `idx_cita_alumno_estado` (`id_alumno`,`estado`),
  ADD KEY `idx_cita_horario` (`id_horario`,`estado`);

--
-- Indices de la tabla `codigos_vinculacion`
--
ALTER TABLE `codigos_vinculacion`
  ADD PRIMARY KEY (`id_codigo`),
  ADD UNIQUE KEY `codigo` (`codigo`),
  ADD KEY `fk_cod_usuario` (`id_usuario`);

--
-- Indices de la tabla `horarios`
--
ALTER TABLE `horarios`
  ADD PRIMARY KEY (`id_horario`),
  ADD KEY `fk_hor_asesor_materia` (`id_asesor`,`id_materia`),
  ADD KEY `idx_hor_fecha` (`fecha`,`estado`),
  ADD KEY `idx_hor_asesor_fecha` (`id_asesor`,`fecha`);

--
-- Indices de la tabla `materias`
--
ALTER TABLE `materias`
  ADD PRIMARY KEY (`id_materia`),
  ADD UNIQUE KEY `clave` (`clave`);

--
-- Indices de la tabla `notificaciones`
--
ALTER TABLE `notificaciones`
  ADD PRIMARY KEY (`id_notificacion`),
  ADD KEY `fk_not_usuario` (`id_usuario`),
  ADD KEY `fk_not_cita` (`id_cita`),
  ADD KEY `idx_not_pendientes` (`enviada`,`id_usuario`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id_usuario`),
  ADD UNIQUE KEY `correo` (`correo`),
  ADD UNIQUE KEY `matricula` (`matricula`),
  ADD UNIQUE KEY `telegram_chat_id` (`telegram_chat_id`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `citas`
--
ALTER TABLE `citas`
  MODIFY `id_cita` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT de la tabla `codigos_vinculacion`
--
ALTER TABLE `codigos_vinculacion`
  MODIFY `id_codigo` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `horarios`
--
ALTER TABLE `horarios`
  MODIFY `id_horario` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `materias`
--
ALTER TABLE `materias`
  MODIFY `id_materia` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT de la tabla `notificaciones`
--
ALTER TABLE `notificaciones`
  MODIFY `id_notificacion` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id_usuario` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `asesor_materia`
--
ALTER TABLE `asesor_materia`
  ADD CONSTRAINT `fk_am_asesor` FOREIGN KEY (`id_asesor`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_am_materia` FOREIGN KEY (`id_materia`) REFERENCES `materias` (`id_materia`) ON DELETE CASCADE;

--
-- Filtros para la tabla `citas`
--
ALTER TABLE `citas`
  ADD CONSTRAINT `fk_cita_alumno` FOREIGN KEY (`id_alumno`) REFERENCES `usuarios` (`id_usuario`),
  ADD CONSTRAINT `fk_cita_horario` FOREIGN KEY (`id_horario`) REFERENCES `horarios` (`id_horario`);

--
-- Filtros para la tabla `codigos_vinculacion`
--
ALTER TABLE `codigos_vinculacion`
  ADD CONSTRAINT `fk_cod_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE;

--
-- Filtros para la tabla `horarios`
--
ALTER TABLE `horarios`
  ADD CONSTRAINT `fk_hor_asesor_materia` FOREIGN KEY (`id_asesor`,`id_materia`) REFERENCES `asesor_materia` (`id_asesor`, `id_materia`);

--
-- Filtros para la tabla `notificaciones`
--
ALTER TABLE `notificaciones`
  ADD CONSTRAINT `fk_not_cita` FOREIGN KEY (`id_cita`) REFERENCES `citas` (`id_cita`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_not_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
