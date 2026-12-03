-- =====================================================================
-- AsesoríaBot UP · Script de creación de base de datos (E6)
-- MySQL 8 / MariaDB 10.5+  ·  Motor InnoDB · utf8mb4
-- =====================================================================
DROP DATABASE IF EXISTS asesoriabot;
CREATE DATABASE asesoriabot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asesoriabot;

-- ---------------------------------------------------------------------
-- usuarios: administrador, asesor y alumno en una sola tabla con rol
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id_usuario       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre           VARCHAR(60)  NOT NULL,
  apellidos        VARCHAR(80)  NOT NULL,
  correo           VARCHAR(120) NOT NULL UNIQUE,
  password_hash    VARCHAR(255) NOT NULL,              -- password_hash() de PHP
  rol              ENUM('administrador','asesor','alumno') NOT NULL,
  matricula        VARCHAR(20)  NULL UNIQUE,           -- solo alumnos
  telegram_chat_id BIGINT       NULL UNIQUE,           -- RN-07: un chat, una cuenta
  activo           TINYINT(1)   NOT NULL DEFAULT 1,
  fecha_registro   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- codigos_vinculacion: W8 y RN-07 (código de un solo uso)
-- ---------------------------------------------------------------------
CREATE TABLE codigos_vinculacion (
  id_codigo      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_usuario     INT UNSIGNED NOT NULL,
  codigo         CHAR(8)      NOT NULL UNIQUE,
  usado          TINYINT(1)   NOT NULL DEFAULT 0,
  fecha_creacion DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_expira   DATETIME     NOT NULL,
  CONSTRAINT fk_cod_usuario FOREIGN KEY (id_usuario)
    REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- materias (W2)
-- ---------------------------------------------------------------------
CREATE TABLE materias (
  id_materia INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clave      VARCHAR(15)  NOT NULL UNIQUE,
  nombre     VARCHAR(100) NOT NULL,
  activa     TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- asesor_materia: relación N:M entre asesores y materias (W2)
-- ---------------------------------------------------------------------
CREATE TABLE asesor_materia (
  id_asesor  INT UNSIGNED NOT NULL,
  id_materia INT UNSIGNED NOT NULL,
  PRIMARY KEY (id_asesor, id_materia),
  CONSTRAINT fk_am_asesor  FOREIGN KEY (id_asesor)  REFERENCES usuarios(id_usuario) ON DELETE CASCADE,
  CONSTRAINT fk_am_materia FOREIGN KEY (id_materia) REFERENCES materias(id_materia) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- horarios (W3). La FK compuesta garantiza que el asesor solo publique
-- horarios de materias que tiene asignadas.
-- RN-01 (cupo) y RN-02 (traslapes) se validan en PHP.
-- ---------------------------------------------------------------------
CREATE TABLE horarios (
  id_horario   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_asesor    INT UNSIGNED NOT NULL,
  id_materia   INT UNSIGNED NOT NULL,
  fecha        DATE         NOT NULL,
  hora_inicio  TIME         NOT NULL,
  hora_fin     TIME         NOT NULL,
  modalidad    ENUM('presencial','en_linea') NOT NULL,
  lugar_enlace VARCHAR(255) NOT NULL,
  cupo         TINYINT UNSIGNED NOT NULL,
  estado       ENUM('activo','cancelado') NOT NULL DEFAULT 'activo',
  CONSTRAINT chk_horas CHECK (hora_fin > hora_inicio),
  CONSTRAINT chk_cupo  CHECK (cupo >= 1),
  CONSTRAINT fk_hor_asesor_materia FOREIGN KEY (id_asesor, id_materia)
    REFERENCES asesor_materia(id_asesor, id_materia),
  INDEX idx_hor_fecha (fecha, estado),
  INDEX idx_hor_asesor_fecha (id_asesor, fecha)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- citas (W4, W5, W6). Estados: pendiente, cancelada, atendida, no_asistio
-- ---------------------------------------------------------------------
CREATE TABLE citas (
  id_cita            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_horario         INT UNSIGNED NOT NULL,
  id_alumno          INT UNSIGNED NOT NULL,
  tema               VARCHAR(255) NOT NULL,
  estado             ENUM('pendiente','cancelada','atendida','no_asistio') NOT NULL DEFAULT 'pendiente',
  observaciones      TEXT NULL,
  fecha_reserva      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_cancelacion  DATETIME NULL,
  CONSTRAINT fk_cita_horario FOREIGN KEY (id_horario) REFERENCES horarios(id_horario),
  CONSTRAINT fk_cita_alumno  FOREIGN KEY (id_alumno)  REFERENCES usuarios(id_usuario),
  INDEX idx_cita_alumno_estado (id_alumno, estado),
  INDEX idx_cita_horario (id_horario, estado)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- notificaciones: bitácora de mensajes de Telegram (B6, B7)
-- El script del bot lee las pendientes (enviada = 0) y las envía.
-- ---------------------------------------------------------------------
CREATE TABLE notificaciones (
  id_notificacion INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_usuario      INT UNSIGNED NOT NULL,
  id_cita         INT UNSIGNED NULL,
  tipo            ENUM('reserva','confirmacion','cancelacion','recordatorio') NOT NULL,
  mensaje         VARCHAR(500) NOT NULL,
  enviada         TINYINT(1) NOT NULL DEFAULT 0,
  fecha_envio     DATETIME NULL,
  CONSTRAINT fk_not_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE,
  CONSTRAINT fk_not_cita    FOREIGN KEY (id_cita)    REFERENCES citas(id_cita) ON DELETE SET NULL,
  INDEX idx_not_pendientes (enviada, id_usuario)
) ENGINE=InnoDB;

-- =====================================================================
-- DATOS DE PRUEBA  (contraseña de todos los usuarios: "password")
-- Cambien las fechas si su demo cae en otra semana.
-- =====================================================================
INSERT INTO usuarios (nombre, apellidos, correo, password_hash, rol, matricula) VALUES
('Laura',  'Mendoza Ríos',   'admin@upslp.edu.mx',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'administrador', NULL),
('Carlos', 'Hernández Ruiz', 'carlos.h@upslp.edu.mx','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'asesor',        NULL),
('Marta',  'Silva Torres',   'marta.s@upslp.edu.mx', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'asesor',        NULL),
('Ana',    'Gómez Pérez',    'ana.g@upslp.edu.mx',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'alumno',        '178001'),
('Luis',   'Ramírez Soto',   'luis.r@upslp.edu.mx',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'alumno',        '178002'),
('Sofía',  'Castillo Vega',  'sofia.c@upslp.edu.mx', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'alumno',        '178003');

INSERT INTO materias (clave, nombre) VALUES
('CAL-101', 'Cálculo Diferencial'),
('PRO-102', 'Programación Orientada a Objetos'),
('BD-201',  'Bases de Datos'),
('ADS-301', 'Análisis y Diseño de Software');

INSERT INTO asesor_materia (id_asesor, id_materia) VALUES
(2, 1), (2, 3),        -- Carlos: Cálculo y Bases de Datos
(3, 2), (3, 4);        -- Marta: POO y Análisis y Diseño

INSERT INTO horarios (id_asesor, id_materia, fecha, hora_inicio, hora_fin, modalidad, lugar_enlace, cupo) VALUES
(2, 3, '2026-12-01', '10:00', '11:00', 'presencial', 'Cubículo 4, Edificio B',        1),
(2, 1, '2026-12-01', '12:00', '13:00', 'en_linea',   'https://meet.example.com/abc',  3),
(3, 2, '2026-12-02', '09:00', '10:00', 'presencial', 'Cubículo 2, Edificio A',        2),
(3, 4, '2026-12-03', '11:00', '12:00', 'presencial', 'Cubículo 2, Edificio A',        2);

INSERT INTO citas (id_horario, id_alumno, tema, estado) VALUES
(2, 4, 'Límites y continuidad', 'pendiente'),
(3, 5, 'Herencia y polimorfismo', 'pendiente');

INSERT INTO notificaciones (id_usuario, id_cita, tipo, mensaje) VALUES
(2, 1, 'reserva', 'Ana Gómez reservó Cálculo Diferencial el 01/12/2026 a las 12:00.');
