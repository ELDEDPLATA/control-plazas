# Sistema de Control de Plazas y Convocatorias

Sistema web para administrar las **plazas docentes y no docentes** de una institución (proyecto del Tecnológico de Chetumal, TecNM): inventario, asignación, convocatorias, tabuladores salariales y dictámenes.

**Versión actual:** 2.6 (prototipo funcional)

## Qué hace
- **Inventario de plazas** por clave, horas y código de movimiento (cuántas existen y cuántas están libres), con baja, restauración y eliminación, individual o múltiple.
- **Asignación de plazas** al personal, con tope de horas y control de fechas.
- **Convocatorias** para plazas libres: crear, enviar a autorización, autorizar, publicar y cerrar; dar de baja, restaurar o eliminar (también varias a la vez); documento imprimible y cálculo automático de plazos.
- **Tabuladores salariales** por año y zona, con historial de versiones; el sueldo de cada plaza se calcula a partir del tabulador.
- **Gestión de personal** docente y no docente, con validación de RFC y CURP.
- **Dictámenes SFP** ligados a las plazas afectadas.
- **Importación masiva** desde CSV, con plantilla de Excel con listas desplegables y vista previa.
- **Catálogos, departamentos, usuarios y roles** administrables; recuperación de contraseña por correo (opcional).

Aún no incluye pantallas para evaluaciones, postulaciones ni dictámenes de la comisión (el modelo de datos ya contempla las tablas).

## Tecnologías
PHP 8.3 · SQL Server (Express o superior) · JavaScript sin frameworks · Apache (XAMPP)

## Requisitos
1. **XAMPP** con PHP 8.3.
2. **SQL Server** con autenticación mixta y TCP/IP habilitado.
3. Extensiones de PHP activas en `php.ini`: `pdo_sqlsrv`, `sqlsrv`, `zip`, `mbstring`, `openssl`.
4. **Microsoft ODBC Driver 17 o 18 for SQL Server** (el driver de PHP debe coincidir con la versión de PHP).

## Instalación
1. Clona o descarga este repositorio y copia la carpeta `plazas-ui` dentro de `C:\xampp\htdocs\`.
2. Crea la base de datos ejecutando los scripts de la carpeta [`database`](database/LEEME.md) en el orden indicado.
3. Copia `plazas-ui/api/config.ejemplo.php` como `plazas-ui/api/config.php` y escribe tu servidor, usuario y contraseña de SQL Server.
4. (Opcional) Para recuperar contraseñas por correo, copia `config_correo.ejemplo.php` como `config_correo.php` y llénalo.
5. Inicia Apache en XAMPP y crea el primer administrador abriendo en el navegador:
   `http://localhost/plazas-ui/api/crear_admin.php?usuario=admin&nombre=Tu%20Nombre&password=UnaClaveSegura1`
   Después **borra** `crear_admin.php`.
6. Entra a `http://localhost/plazas-ui/`.

## Estructura
```
plazas-ui/        Aplicación (index.php, app.js, estilos.css)
  api/            Endpoints PHP y lógica de negocio (lib.php)
database/         Scripts SQL Server en orden de ejecución
docs/             Diagramas entidad-relación y mapa mental
```

## Seguridad
- `config.php` y `config_correo.php` contienen contraseñas y están en `.gitignore`: **no los subas**.
- Borra `api/crear_admin.php` después de crear el primer administrador.
- Es un prototipo académico: antes de usarlo con datos reales conviene una revisión de seguridad.
