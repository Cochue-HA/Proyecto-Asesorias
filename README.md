
# Asesoría Bot UP

Plataforma web (PHP 8 + MySQL) y bot de Telegram para la gestión de asesorías académicas (UPSLP).

## Estructura del proyecto
- `/config`: Configuración de base de datos y token del bot.
- `/modelos`, `/vistas`, `/controladores`: Plataforma web en PHP.
- `/bot`: Scripts en PHP para la API de Telegram (long polling).
- `/sql`: Script de creación de base de datos y datos de prueba.
- `/docs`: Entregables documentales del proyecto.

## Instalación y configuración local
1. Clonar este repositorio en el servidor local (XAMPP/Laragon).
2. Importar el script `/sql/schema.sql` en MySQL/MariaDB.
3. Copiar `config/config.example.php` a `config/config.php` y colocar las credenciales locales de MySQL y el token generado con `@BotFather`.
4. Para encender el bot en consola:
   ```bash
   php bot/poll.php
=======

## Parte web


## Estructura del proyecto

- index.html: Acceso institucional con selección de rol (*Alumno, **Maestro / Asesor* y *Administrador*) y validación de formulario.
- login.php: Autenticación por correo o matrícula y verificación de contraseña con password_verify(), redirigiendo según el rol (alumno, asesor, administrador).
- admin_materias.php: Panel administrativo para consulta de métricas, alta de alumnos y asesores, asignación de materias en asesor_materia y registro de materias.
- maestro.php: Módulo del asesor para consultar únicamente las materias asignadas y publicar o cancelar horarios respetando la regla de anticipación mínima de 2 horas.
- logout.php: Cierre de sesión seguro.
- Base de datos (asesoriabot): Tablas usuarios, codigos_vinculacion, materias, asesor_materia, horarios, citas y notificaciones.

## Configuración rápida en entorno local

1. Importar o ejecutar el script SQL de la base de datos asesoriabot en MySQL / MariaDB.
2. Verificar los parámetros de conexión en conexion.php.
3. Colocar los archivos del proyecto dentro de la carpeta del servidor local (por ejemplo, en htdocs/AsesoriaBot o equivalente) y abrir index.html desde el navegador.
4. Para pruebas iniciales, los usuarios de ejemplo configurados en la base de datos utilizan la contraseña password.

## Notas de desarrollo y apoyo de herramientas

El desarrollo, diseño de interfaz y estructuración de la base de datos se trabajaron en equipo conforme a los requerimientos de la materia. Se contó con apoyo puntual de inteligencia artificial para revisar detalles de sintaxis, ajustar consultas y pulir algunos fragmentos de código y documentación.