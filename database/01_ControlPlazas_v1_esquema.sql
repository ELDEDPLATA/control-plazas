/* ============================================================================
   SISTEMA DE CONTROL DE PLAZAS Y CONVOCATORIAS - Instituto Tecnológico de Chetumal (TecNM)
   Base de datos para SQL Server - VERSIÓN 1 (sujeta a cambios)

   Contenido:
     1. Base de datos y tablas (72 tablas en 9 módulos)
     2. Llaves foráneas e índices
     3. Datos iniciales (catálogos, roles, reglas de plazos)
     4. Vistas, función, procedimientos y trigger
     5. Consultas de ejemplo (comentadas)

   Requisitos: SQL Server 2016 SP1 o superior (usa CREATE OR ALTER, JSON y THROW).
   Orden de ejecución: este script completo; después, opcionalmente,
   02_datos_tabulador_2026.sql para cargar categorías, tabulador y reglas de promoción.

   Convenciones: tablas en plural y snake_case, llaves primarias id_<entidad>,
   llaves foráneas con el mismo nombre de la llave que referencian.
   ============================================================================ */

IF DB_ID(N'ControlPlazas') IS NULL
    CREATE DATABASE ControlPlazas COLLATE Modern_Spanish_CI_AI;  -- sin distinguir mayúsculas ni acentos
GO
USE ControlPlazas;
GO

/* ---------------------------- 1. TABLAS ---------------------------- */


-- ===== 1. Seguridad y configuración =====
-- Roles del sistema
CREATE TABLE dbo.roles (
    id_rol INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(60) NOT NULL,
    descripcion NVARCHAR(200) NULL,
    activo BIT NOT NULL CONSTRAINT df_roles_activo DEFAULT (1),
    CONSTRAINT pk_roles PRIMARY KEY (id_rol),
    CONSTRAINT uq_roles_nombre UNIQUE (nombre)
);
-- Cuentas de acceso; RH valida las solicitudes de registro (pantalla de login)
CREATE TABLE dbo.usuarios (
    id_usuario INT IDENTITY(1,1) NOT NULL,
    id_persona INT NULL,
    nombre_usuario VARCHAR(50) NOT NULL,
    nombre_completo NVARCHAR(150) NOT NULL,
    correo VARCHAR(150) NOT NULL,
    contrasena_hash VARCHAR(255) NOT NULL,
    estatus_cuenta VARCHAR(10) NOT NULL CONSTRAINT df_usuarios_estatus_cuenta DEFAULT ('PENDIENTE'),
    intentos_fallidos TINYINT NOT NULL CONSTRAINT df_usuarios_intentos_fallidos DEFAULT (0),
    bloqueado_hasta DATETIME2(0) NULL,
    ultimo_acceso DATETIME2(0) NULL,
    validado_por INT NULL,
    validado_en DATETIME2(0) NULL,
    creado_en DATETIME2(0) NOT NULL CONSTRAINT df_usuarios_creado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_usuarios PRIMARY KEY (id_usuario),
    CONSTRAINT uq_usuarios_nombre_usuario UNIQUE (nombre_usuario),
    CONSTRAINT uq_usuarios_correo UNIQUE (correo),
    CONSTRAINT ck_usuarios_estatus_cuenta CHECK (estatus_cuenta IN ('PENDIENTE','ACTIVA','RECHAZADA','BLOQUEADA','INACTIVA'))
);
-- Un usuario puede tener varios roles
CREATE TABLE dbo.usuario_roles (
    id_usuario INT NOT NULL,
    id_rol INT NOT NULL,
    asignado_por INT NULL,
    asignado_en DATETIME2(0) NOT NULL CONSTRAINT df_usuario_roles_asignado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_usuario_roles PRIMARY KEY (id_usuario, id_rol)
);
-- Módulos del menú lateral
CREATE TABLE dbo.modulos (
    id_modulo INT IDENTITY(1,1) NOT NULL,
    clave VARCHAR(30) NOT NULL,
    nombre NVARCHAR(80) NOT NULL,
    orden TINYINT NOT NULL,
    CONSTRAINT pk_modulos PRIMARY KEY (id_modulo),
    CONSTRAINT uq_modulos_clave UNIQUE (clave)
);
-- Matriz de permisos rol x módulo
CREATE TABLE dbo.rol_modulo_permisos (
    id_rol INT NOT NULL,
    id_modulo INT NOT NULL,
    puede_ver BIT NOT NULL CONSTRAINT df_rol_modulo_permisos_puede_ver DEFAULT (0),
    puede_crear BIT NOT NULL CONSTRAINT df_rol_modulo_permisos_puede_crear DEFAULT (0),
    puede_editar BIT NOT NULL CONSTRAINT df_rol_modulo_permisos_puede_editar DEFAULT (0),
    puede_eliminar BIT NOT NULL CONSTRAINT df_rol_modulo_permisos_puede_eliminar DEFAULT (0),
    puede_autorizar BIT NOT NULL CONSTRAINT df_rol_modulo_permisos_puede_autorizar DEFAULT (0),
    CONSTRAINT pk_rol_modulo_permisos PRIMARY KEY (id_rol, id_modulo)
);
-- Recuperación de contraseña
CREATE TABLE dbo.tokens_recuperacion (
    id_token INT IDENTITY(1,1) NOT NULL,
    id_usuario INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expira_en DATETIME2(0) NOT NULL,
    usado_en DATETIME2(0) NULL,
    creado_en DATETIME2(0) NOT NULL CONSTRAINT df_tokens_recuperacion_creado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_tokens_recuperacion PRIMARY KEY (id_token)
);
-- Alertas (choques de horario, plazas vencidas, etc.)
CREATE TABLE dbo.notificaciones (
    id_notificacion INT IDENTITY(1,1) NOT NULL,
    id_usuario INT NOT NULL,
    tipo VARCHAR(30) NOT NULL,
    titulo NVARCHAR(120) NOT NULL,
    mensaje NVARCHAR(400) NULL,
    referencia_tabla VARCHAR(60) NULL,
    referencia_id INT NULL,
    leida BIT NOT NULL CONSTRAINT df_notificaciones_leida DEFAULT (0),
    creada_en DATETIME2(0) NOT NULL CONSTRAINT df_notificaciones_creada_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_notificaciones PRIMARY KEY (id_notificacion)
);
-- Auditoría de cambios
CREATE TABLE dbo.bitacora (
    id_bitacora BIGINT IDENTITY(1,1) NOT NULL,
    id_usuario INT NULL,
    accion VARCHAR(30) NOT NULL,
    tabla_afectada VARCHAR(60) NOT NULL,
    id_registro VARCHAR(40) NULL,
    detalle NVARCHAR(MAX) NULL,
    ip VARCHAR(45) NULL,
    fecha DATETIME2(0) NOT NULL CONSTRAINT df_bitacora_fecha DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_bitacora PRIMARY KEY (id_bitacora)
);
-- Parámetros del sistema (zona, concepto, topes, edad de jubilación)
CREATE TABLE dbo.configuracion (
    clave VARCHAR(60) NOT NULL,
    valor NVARCHAR(200) NULL,
    descripcion NVARCHAR(250) NULL,
    actualizado_en DATETIME2(0) NOT NULL CONSTRAINT df_configuracion_actualizado_en DEFAULT (SYSDATETIME()),
    actualizado_por INT NULL,
    CONSTRAINT pk_configuracion PRIMARY KEY (clave)
);
-- Calendario institucional para el cálculo de días hábiles
CREATE TABLE dbo.dias_inhabiles (
    id_dia_inhabil INT IDENTITY(1,1) NOT NULL,
    fecha DATE NOT NULL,
    descripcion NVARCHAR(120) NOT NULL,
    tipo VARCHAR(10) NOT NULL CONSTRAINT df_dias_inhabiles_tipo DEFAULT ('FESTIVO'),
    CONSTRAINT pk_dias_inhabiles PRIMARY KEY (id_dia_inhabil),
    CONSTRAINT uq_dias_inhabiles_fecha UNIQUE (fecha),
    CONSTRAINT ck_dias_inhabiles_tipo CHECK (tipo IN ('FESTIVO','RECESO','OTRO'))
);

-- ===== 2. Catálogos generales =====
-- Docente / No Docente
CREATE TABLE dbo.tipos_personal (
    id_tipo_personal INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(20) NOT NULL,
    CONSTRAINT pk_tipos_personal PRIMARY KEY (id_tipo_personal),
    CONSTRAINT uq_tipos_personal_nombre UNIQUE (nombre)
);
-- Docente, Administrativo, Servicios, Especialista
CREATE TABLE dbo.grupos_laborales (
    id_grupo_laboral INT IDENTITY(1,1) NOT NULL,
    id_tipo_personal INT NOT NULL,
    nombre NVARCHAR(40) NOT NULL,
    CONSTRAINT pk_grupos_laborales PRIMARY KEY (id_grupo_laboral),
    CONSTRAINT uq_grupos_laborales_tipo_nombre UNIQUE (id_tipo_personal, nombre)
);
-- Por horas, medio tiempo, tres cuartos, tiempo completo
CREATE TABLE dbo.tipos_jornada (
    id_tipo_jornada INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(40) NOT NULL,
    horas_referencia TINYINT NULL,
    tope_horas_adicionales TINYINT NULL,
    CONSTRAINT pk_tipos_jornada PRIMARY KEY (id_tipo_jornada),
    CONSTRAINT uq_tipos_jornada_nombre UNIQUE (nombre)
);
-- Zona II / Zona III del tabulador
CREATE TABLE dbo.zonas_economicas (
    id_zona INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(20) NOT NULL,
    CONSTRAINT pk_zonas_economicas PRIMARY KEY (id_zona),
    CONSTRAINT uq_zonas_economicas_nombre UNIQUE (nombre)
);
-- Conceptos 07, ET, 39, CA, 34, MB, 06
CREATE TABLE dbo.conceptos_salariales (
    id_concepto INT IDENTITY(1,1) NOT NULL,
    clave VARCHAR(5) NOT NULL,
    descripcion NVARCHAR(120) NULL,
    aplica_a VARCHAR(10) NOT NULL CONSTRAINT df_conceptos_salariales_aplica_a DEFAULT ('AMBOS'),
    CONSTRAINT pk_conceptos_salariales PRIMARY KEY (id_concepto),
    CONSTRAINT uq_conceptos_salariales_clave UNIQUE (clave),
    CONSTRAINT ck_conceptos_salariales_aplica_a CHECK (aplica_a IN ('DOCENTE','NO_DOCENTE','AMBOS'))
);
-- 10 Base, 95 Provisional, 20 Temporal
CREATE TABLE dbo.codigos_movimiento (
    id_codigo_movimiento INT IDENTITY(1,1) NOT NULL,
    codigo CHAR(2) NOT NULL,
    nombre NVARCHAR(30) NOT NULL,
    descripcion NVARCHAR(200) NULL,
    CONSTRAINT pk_codigos_movimiento PRIMARY KEY (id_codigo_movimiento),
    CONSTRAINT uq_codigos_movimiento_codigo UNIQUE (codigo)
);
-- Libre, Ocupada, Licencia, En revisión, En convocatoria
CREATE TABLE dbo.estados_plaza (
    id_estado_plaza INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(30) NOT NULL,
    disponible_para_asignacion BIT NOT NULL CONSTRAINT df_estados_plaza_disponible_para_asignacion DEFAULT (0),
    CONSTRAINT pk_estados_plaza PRIMARY KEY (id_estado_plaza),
    CONSTRAINT uq_estados_plaza_nombre UNIQUE (nombre)
);
-- Departamentos académicos y áreas administrativas
CREATE TABLE dbo.departamentos (
    id_departamento INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(120) NOT NULL,
    tipo VARCHAR(15) NOT NULL CONSTRAINT df_departamentos_tipo DEFAULT ('ACADEMICO'),
    activo BIT NOT NULL CONSTRAINT df_departamentos_activo DEFAULT (1),
    CONSTRAINT pk_departamentos PRIMARY KEY (id_departamento),
    CONSTRAINT uq_departamentos_nombre UNIQUE (nombre),
    CONSTRAINT ck_departamentos_tipo CHECK (tipo IN ('ACADEMICO','ADMINISTRATIVO'))
);
-- Las 6 áreas de conocimiento de la convocatoria abierta
CREATE TABLE dbo.areas_conocimiento (
    id_area_conocimiento INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(80) NOT NULL,
    CONSTRAINT pk_areas_conocimiento PRIMARY KEY (id_area_conocimiento),
    CONSTRAINT uq_areas_conocimiento_nombre UNIQUE (nombre)
);
-- Disciplinas / carreras
CREATE TABLE dbo.carreras (
    id_carrera INT IDENTITY(1,1) NOT NULL,
    id_departamento INT NOT NULL,
    id_area_conocimiento INT NOT NULL,
    nombre NVARCHAR(120) NOT NULL,
    activa BIT NOT NULL CONSTRAINT df_carreras_activa DEFAULT (1),
    CONSTRAINT pk_carreras PRIMARY KEY (id_carrera),
    CONSTRAINT uq_carreras_depto_nombre UNIQUE (id_departamento, nombre)
);
-- Materias de cada carrera
CREATE TABLE dbo.asignaturas (
    id_asignatura INT IDENTITY(1,1) NOT NULL,
    id_carrera INT NOT NULL,
    clave VARCHAR(20) NULL,
    nombre NVARCHAR(120) NOT NULL,
    horas_semana TINYINT NULL,
    activa BIT NOT NULL CONSTRAINT df_asignaturas_activa DEFAULT (1),
    CONSTRAINT pk_asignaturas PRIMARY KEY (id_asignatura)
);
-- Licenciatura, maestría, doctorado...
CREATE TABLE dbo.grados_academicos (
    id_grado_academico INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(40) NOT NULL,
    nivel TINYINT NOT NULL,
    CONSTRAINT pk_grados_academicos PRIMARY KEY (id_grado_academico),
    CONSTRAINT uq_grados_academicos_nombre UNIQUE (nombre)
);
-- Tipos de documento del expediente
CREATE TABLE dbo.tipos_documento (
    id_tipo_documento INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(80) NOT NULL,
    obligatorio BIT NOT NULL CONSTRAINT df_tipos_documento_obligatorio DEFAULT (0),
    CONSTRAINT pk_tipos_documento PRIMARY KEY (id_tipo_documento),
    CONSTRAINT uq_tipos_documento_nombre UNIQUE (nombre)
);
-- Motivos por los que se rechaza un documento
CREATE TABLE dbo.motivos_rechazo (
    id_motivo_rechazo INT IDENTITY(1,1) NOT NULL,
    descripcion NVARCHAR(200) NOT NULL,
    activo BIT NOT NULL CONSTRAINT df_motivos_rechazo_activo DEFAULT (1),
    CONSTRAINT pk_motivos_rechazo PRIMARY KEY (id_motivo_rechazo),
    CONSTRAINT uq_motivos_rechazo_descripcion UNIQUE (descripcion)
);

-- ===== 3. Categorías y tabulador =====
-- Claves del tabulador (E3519, IA01001...). Docente: categoría; no docente: nivel
CREATE TABLE dbo.categorias (
    id_categoria INT IDENTITY(1,1) NOT NULL,
    clave VARCHAR(10) NOT NULL,
    descripcion NVARCHAR(150) NOT NULL,
    id_tipo_personal INT NOT NULL,
    id_tipo_jornada INT NULL,
    nivel VARCHAR(3) NULL,
    tipo_pago VARCHAR(10) NOT NULL CONSTRAINT df_categorias_tipo_pago DEFAULT ('MENSUAL'),
    activa BIT NOT NULL CONSTRAINT df_categorias_activa DEFAULT (1),
    CONSTRAINT pk_categorias PRIMARY KEY (id_categoria),
    CONSTRAINT uq_categorias_clave UNIQUE (clave),
    CONSTRAINT ck_categorias_tipo_pago CHECK (tipo_pago IN ('POR_HORA','MENSUAL'))
);
-- Requisitos reglamentarios por categoría (alternativas I y II)
CREATE TABLE dbo.requisitos_categoria (
    id_requisito INT IDENTITY(1,1) NOT NULL,
    id_categoria INT NOT NULL,
    alternativa VARCHAR(3) NOT NULL CONSTRAINT df_requisitos_categoria_alternativa DEFAULT ('I'),
    id_grado_minimo INT NULL,
    anios_titulado_min TINYINT NULL,
    anios_experiencia_min TINYINT NULL,
    articulo_reglamento VARCHAR(40) NULL,
    descripcion NVARCHAR(500) NULL,
    vigente BIT NOT NULL CONSTRAINT df_requisitos_categoria_vigente DEFAULT (1),
    CONSTRAINT pk_requisitos_categoria PRIMARY KEY (id_requisito),
    CONSTRAINT ck_requisitos_categoria_alternativa CHECK (alternativa IN ('I','II'))
);
-- Anexo 1 de la convocatoria cerrada: de qué categoría a cuál se promueve
CREATE TABLE dbo.reglas_promocion (
    id_regla_promocion INT IDENTITY(1,1) NOT NULL,
    id_categoria_origen INT NOT NULL,
    id_categoria_destino INT NOT NULL,
    CONSTRAINT pk_reglas_promocion PRIMARY KEY (id_regla_promocion),
    CONSTRAINT uq_reglas_promocion UNIQUE (id_categoria_origen, id_categoria_destino),
    CONSTRAINT ck_reglas_promocion_distintas CHECK (id_categoria_origen <> id_categoria_destino)
);
-- Anexo 2 de la convocatoria cerrada: compactación de horas
CREATE TABLE dbo.reglas_compactacion (
    id_regla_compactacion INT IDENTITY(1,1) NOT NULL,
    id_categoria_origen INT NOT NULL,
    id_categoria_destino INT NOT NULL,
    horas_asignatura_min TINYINT NULL,
    horas_asignatura_max TINYINT NULL,
    descripcion NVARCHAR(200) NULL,
    CONSTRAINT pk_reglas_compactacion PRIMARY KEY (id_regla_compactacion)
);
-- Un tabulador por año
CREATE TABLE dbo.tabulador_versiones (
    id_tabulador_version INT IDENTITY(1,1) NOT NULL,
    anio SMALLINT NOT NULL,
    nombre NVARCHAR(80) NOT NULL,
    vigente BIT NOT NULL CONSTRAINT df_tabulador_versiones_vigente DEFAULT (0),
    fecha_carga DATETIME2(0) NOT NULL CONSTRAINT df_tabulador_versiones_fecha_carga DEFAULT (SYSDATETIME()),
    cargado_por INT NULL,
    observaciones NVARCHAR(250) NULL,
    CONSTRAINT pk_tabulador_versiones PRIMARY KEY (id_tabulador_version),
    CONSTRAINT uq_tabulador_versiones_anio UNIQUE (anio)
);
-- Nivel salarial = categoría x zona x año
CREATE TABLE dbo.tabulador_niveles (
    id_tabulador_nivel INT IDENTITY(1,1) NOT NULL,
    id_tabulador_version INT NOT NULL,
    id_categoria INT NOT NULL,
    id_zona INT NOT NULL,
    estatus VARCHAR(12) NOT NULL CONSTRAINT df_tabulador_niveles_estatus DEFAULT ('VIGENTE'),
    CONSTRAINT pk_tabulador_niveles PRIMARY KEY (id_tabulador_nivel),
    CONSTRAINT uq_tabulador_niveles UNIQUE (id_tabulador_version, id_categoria, id_zona),
    CONSTRAINT ck_tabulador_niveles_estatus CHECK (estatus IN ('VIGENTE','EN_REVISION','INACTIVO'))
);
-- Importe de cada concepto salarial por nivel
CREATE TABLE dbo.tabulador_importes (
    id_tabulador_nivel INT NOT NULL,
    id_concepto INT NOT NULL,
    importe DECIMAL(12,2) NOT NULL,
    CONSTRAINT pk_tabulador_importes PRIMARY KEY (id_tabulador_nivel, id_concepto),
    CONSTRAINT ck_tabulador_importes_importe CHECK (importe >= 0)
);

-- ===== 4. Personas y personal =====
-- Datos generales (personal o aspirante externo)
CREATE TABLE dbo.personas (
    id_persona INT IDENTITY(1,1) NOT NULL,
    rfc VARCHAR(13) NULL,
    curp VARCHAR(18) NULL,
    titulo_abrev NVARCHAR(15) NULL,
    nombres NVARCHAR(80) NOT NULL,
    apellido_paterno NVARCHAR(60) NOT NULL,
    apellido_materno NVARCHAR(60) NULL,
    fecha_nacimiento DATE NULL,
    lugar_nacimiento NVARCHAR(120) NULL,
    correo VARCHAR(150) NULL,
    telefono VARCHAR(20) NULL,
    creado_en DATETIME2(0) NOT NULL CONSTRAINT df_personas_creado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_personas PRIMARY KEY (id_persona)
);
-- Relación laboral con la institución
CREATE TABLE dbo.personal (
    id_personal INT IDENTITY(1,1) NOT NULL,
    id_persona INT NOT NULL,
    id_tipo_personal INT NOT NULL,
    id_grupo_laboral INT NULL,
    id_departamento INT NULL,
    numero_expediente VARCHAR(15) NULL,
    fecha_ingreso DATE NULL,
    estatus_laboral VARCHAR(12) NOT NULL CONSTRAINT df_personal_estatus_laboral DEFAULT ('SIN_ASIGNAR'),
    activo BIT NOT NULL CONSTRAINT df_personal_activo DEFAULT (1),
    CONSTRAINT pk_personal PRIMARY KEY (id_personal),
    CONSTRAINT uq_personal_id_persona UNIQUE (id_persona),
    CONSTRAINT ck_personal_estatus_laboral CHECK (estatus_laboral IN ('ASIGNADO','EN_REVISION','SIN_ASIGNAR','LICENCIA','BAJA','JUBILADO'))
);
-- Estudios y años de titulado (para validar requisitos)
CREATE TABLE dbo.escolaridad (
    id_escolaridad INT IDENTITY(1,1) NOT NULL,
    id_persona INT NOT NULL,
    id_grado_academico INT NOT NULL,
    programa NVARCHAR(150) NOT NULL,
    institucion NVARCHAR(150) NULL,
    fecha_titulacion DATE NULL,
    cedula_profesional VARCHAR(20) NULL,
    CONSTRAINT pk_escolaridad PRIMARY KEY (id_escolaridad)
);
-- Licencias del personal (estatus Licencia de la plaza)
CREATE TABLE dbo.licencias (
    id_licencia INT IDENTITY(1,1) NOT NULL,
    id_personal INT NOT NULL,
    id_asignacion INT NULL,
    tipo NVARCHAR(60) NOT NULL,
    con_goce_sueldo BIT NOT NULL CONSTRAINT df_licencias_con_goce_sueldo DEFAULT (0),
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    observaciones NVARCHAR(250) NULL,
    CONSTRAINT pk_licencias PRIMARY KEY (id_licencia),
    CONSTRAINT ck_licencias_fechas CHECK (fecha_fin IS NULL OR fecha_fin >= fecha_inicio)
);

-- ===== 5. Plazas y asignaciones =====
-- Inventario de plazas
CREATE TABLE dbo.plazas (
    id_plaza INT IDENTITY(1,1) NOT NULL,
    clave_presupuestal VARCHAR(30) NOT NULL,
    id_categoria INT NOT NULL,
    id_grupo_laboral INT NULL,
    id_departamento INT NULL,
    id_codigo_movimiento INT NOT NULL,
    id_estado_plaza INT NOT NULL,
    horas TINYINT NOT NULL,
    observaciones NVARCHAR(250) NULL,
    activo BIT NOT NULL CONSTRAINT df_plazas_activo DEFAULT (1),
    creado_en DATETIME2(0) NOT NULL CONSTRAINT df_plazas_creado_en DEFAULT (SYSDATETIME()),
    creado_por INT NULL,
    actualizado_en DATETIME2(0) NULL,
    actualizado_por INT NULL,
    CONSTRAINT pk_plazas PRIMARY KEY (id_plaza),
    CONSTRAINT uq_plazas_clave_presupuestal UNIQUE (clave_presupuestal),
    CONSTRAINT ck_plazas_horas CHECK (horas BETWEEN 1 AND 40)
);
-- Quién ocupa cada plaza y por cuánto tiempo (titular o temporal)
CREATE TABLE dbo.asignaciones_plaza (
    id_asignacion INT IDENTITY(1,1) NOT NULL,
    id_plaza INT NOT NULL,
    id_personal INT NOT NULL,
    id_postulacion INT NULL,
    tipo_asignacion VARCHAR(10) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    estatus VARCHAR(10) NOT NULL CONSTRAINT df_asignaciones_plaza_estatus DEFAULT ('VIGENTE'),
    motivo_fin NVARCHAR(250) NULL,
    registrado_por INT NULL,
    registrado_en DATETIME2(0) NOT NULL CONSTRAINT df_asignaciones_plaza_registrado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_asignaciones_plaza PRIMARY KEY (id_asignacion),
    CONSTRAINT ck_asignaciones_plaza_tipo_asignacion CHECK (tipo_asignacion IN ('DEFINITIVA','TEMPORAL')),
    CONSTRAINT ck_asignaciones_plaza_estatus CHECK (estatus IN ('VIGENTE','FINALIZADA','CANCELADA')),
    CONSTRAINT ck_asignaciones_fechas CHECK (fecha_fin IS NULL OR fecha_fin >= fecha_inicio),
    CONSTRAINT ck_asignaciones_temporal CHECK (tipo_asignacion = 'DEFINITIVA' OR fecha_fin IS NOT NULL)
);
-- Historial de cambios de cada plaza (fecha y usuario responsable)
CREATE TABLE dbo.plazas_historial (
    id_historial BIGINT IDENTITY(1,1) NOT NULL,
    id_plaza INT NOT NULL,
    id_usuario INT NULL,
    fecha_cambio DATETIME2(0) NOT NULL CONSTRAINT df_plazas_historial_fecha_cambio DEFAULT (SYSDATETIME()),
    tipo_cambio VARCHAR(30) NOT NULL,
    datos_anteriores NVARCHAR(MAX) NULL,
    datos_nuevos NVARCHAR(MAX) NULL,
    comentario NVARCHAR(250) NULL,
    CONSTRAINT pk_plazas_historial PRIMARY KEY (id_historial),
    CONSTRAINT ck_plazas_historial_datos_anteriores CHECK (datos_anteriores IS NULL OR ISJSON(datos_anteriores) = 1),
    CONSTRAINT ck_plazas_historial_datos_nuevos CHECK (datos_nuevos IS NULL OR ISJSON(datos_nuevos) = 1)
);
-- Promociones, compactaciones y regularizaciones aplicadas
CREATE TABLE dbo.movimientos_plaza (
    id_movimiento INT IDENTITY(1,1) NOT NULL,
    id_personal INT NOT NULL,
    id_asignacion INT NULL,
    id_postulacion INT NULL,
    tipo_movimiento VARCHAR(20) NOT NULL,
    id_plaza_anterior INT NULL,
    id_plaza_nueva INT NULL,
    id_categoria_anterior INT NULL,
    id_categoria_nueva INT NULL,
    horas_anteriores TINYINT NULL,
    horas_nuevas TINYINT NULL,
    fecha_efectiva DATE NOT NULL,
    requiere_carta_disminucion BIT NOT NULL CONSTRAINT df_movimientos_plaza_requiere_carta_disminucion DEFAULT (0),
    carta_recibida BIT NOT NULL CONSTRAINT df_movimientos_plaza_carta_recibida DEFAULT (0),
    observaciones NVARCHAR(250) NULL,
    registrado_por INT NULL,
    registrado_en DATETIME2(0) NOT NULL CONSTRAINT df_movimientos_plaza_registrado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_movimientos_plaza PRIMARY KEY (id_movimiento),
    CONSTRAINT ck_movimientos_plaza_tipo_movimiento CHECK (tipo_movimiento IN ('ALTA','BAJA','PROMOCION','COMPACTACION','REGULARIZACION','CAMBIO_CATEGORIA','LICENCIA'))
);
-- Horario semanal de cada asignación (base para alertas de choque)
CREATE TABLE dbo.horarios (
    id_horario INT IDENTITY(1,1) NOT NULL,
    id_asignacion INT NOT NULL,
    dia_semana TINYINT NOT NULL,
    hora_inicio TIME(0) NOT NULL,
    hora_fin TIME(0) NOT NULL,
    id_asignatura INT NULL,
    lugar NVARCHAR(60) NULL,
    CONSTRAINT pk_horarios PRIMARY KEY (id_horario),
    CONSTRAINT ck_horarios_dia_semana CHECK (dia_semana BETWEEN 1 AND 7),
    CONSTRAINT ck_horarios_horas CHECK (hora_fin > hora_inicio)
);

-- ===== 6. Dictámenes SFP y compatibilidad =====
-- Creación de plaza, compactación, reclasificación
CREATE TABLE dbo.tipos_dictamen_sfp (
    id_tipo_dictamen_sfp INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(40) NOT NULL,
    CONSTRAINT pk_tipos_dictamen_sfp PRIMARY KEY (id_tipo_dictamen_sfp),
    CONSTRAINT uq_tipos_dictamen_sfp_nombre UNIQUE (nombre)
);
-- Aprobado, en revisión, observado
CREATE TABLE dbo.estatus_dictamen_sfp (
    id_estatus_dictamen_sfp INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(30) NOT NULL,
    CONSTRAINT pk_estatus_dictamen_sfp PRIMARY KEY (id_estatus_dictamen_sfp),
    CONSTRAINT uq_estatus_dictamen_sfp_nombre UNIQUE (nombre)
);
-- Dictámenes emitidos por la Secretaría de la Función Pública
CREATE TABLE dbo.dictamenes_sfp (
    id_dictamen_sfp INT IDENTITY(1,1) NOT NULL,
    numero_dictamen VARCHAR(30) NOT NULL,
    folio VARCHAR(20) NULL,
    fecha_emision DATE NOT NULL,
    id_tipo_dictamen_sfp INT NOT NULL,
    id_estatus_dictamen_sfp INT NOT NULL,
    observaciones NVARCHAR(500) NULL,
    archivo_ruta VARCHAR(260) NULL,
    registrado_por INT NULL,
    registrado_en DATETIME2(0) NOT NULL CONSTRAINT df_dictamenes_sfp_registrado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_dictamenes_sfp PRIMARY KEY (id_dictamen_sfp),
    CONSTRAINT uq_dictamenes_sfp_numero_dictamen UNIQUE (numero_dictamen)
);
-- Plazas afectadas por cada dictamen
CREATE TABLE dbo.dictamen_sfp_plazas (
    id_dictamen_sfp INT NOT NULL,
    id_plaza INT NOT NULL,
    CONSTRAINT pk_dictamen_sfp_plazas PRIMARY KEY (id_dictamen_sfp, id_plaza)
);
-- Formato de compatibilidad de empleos (institución 1 = la propia; institución 2 = externa)
CREATE TABLE dbo.compatibilidades_empleo (
    id_compatibilidad INT IDENTITY(1,1) NOT NULL,
    id_personal INT NOT NULL,
    id_asignacion INT NULL,
    institucion_externa NVARCHAR(150) NOT NULL,
    puesto_externo NVARCHAR(120) NOT NULL,
    codigo_presupuestal_externo VARCHAR(40) NULL,
    unidad_adscripcion_externa NVARCHAR(150) NULL,
    fecha_alta_externa DATE NULL,
    tipo_nombramiento_externo NVARCHAR(40) NULL,
    remuneracion_externa DECIMAL(12,2) NULL,
    partida_clave_externa VARCHAR(40) NULL,
    ubicacion_horario_externo NVARCHAR(250) NULL,
    tiempo_traslado_min SMALLINT NULL,
    estatus VARCHAR(14) NOT NULL CONSTRAINT df_compatibilidades_empleo_estatus DEFAULT ('EN_REVISION'),
    numero_oficio VARCHAR(30) NULL,
    fecha_resolucion DATE NULL,
    id_analista INT NULL,
    fecha_analisis DATE NULL,
    observaciones NVARCHAR(500) NULL,
    registrado_por INT NULL,
    registrado_en DATETIME2(0) NOT NULL CONSTRAINT df_compatibilidades_empleo_registrado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_compatibilidades_empleo PRIMARY KEY (id_compatibilidad),
    CONSTRAINT ck_compatibilidades_empleo_estatus CHECK (estatus IN ('EN_REVISION','AUTORIZADA','NO_AUTORIZADA'))
);
-- Preguntas de la lista checable
CREATE TABLE dbo.compatibilidad_items (
    id_item INT IDENTITY(1,1) NOT NULL,
    codigo VARCHAR(10) NOT NULL,
    seccion NVARCHAR(60) NOT NULL,
    texto NVARCHAR(300) NOT NULL,
    orden TINYINT NOT NULL,
    CONSTRAINT pk_compatibilidad_items PRIMARY KEY (id_item),
    CONSTRAINT uq_compatibilidad_items_codigo UNIQUE (codigo)
);
-- Respuestas SI/NO por institución
CREATE TABLE dbo.compatibilidad_respuestas (
    id_compatibilidad INT NOT NULL,
    id_item INT NOT NULL,
    institucion TINYINT NOT NULL,
    respuesta BIT NOT NULL,
    CONSTRAINT pk_compatibilidad_respuestas PRIMARY KEY (id_compatibilidad, id_item, institucion),
    CONSTRAINT ck_compatibilidad_respuestas_institucion CHECK (institucion IN (1,2))
);

-- ===== 7. Convocatorias y plazos =====
-- Abierta / Cerrada
CREATE TABLE dbo.modalidades_convocatoria (
    id_modalidad INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(20) NOT NULL,
    CONSTRAINT pk_modalidades_convocatoria PRIMARY KEY (id_modalidad),
    CONSTRAINT uq_modalidades_convocatoria_nombre UNIQUE (nombre)
);
-- Ingreso, promoción, compactación, regularización
CREATE TABLE dbo.tipos_proceso (
    id_tipo_proceso INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(30) NOT NULL,
    orden_prelacion TINYINT NULL,
    CONSTRAINT pk_tipos_proceso PRIMARY KEY (id_tipo_proceso),
    CONSTRAINT uq_tipos_proceso_nombre UNIQUE (nombre)
);
-- Borrador, autorizada, publicada...
CREATE TABLE dbo.estados_convocatoria (
    id_estado_convocatoria INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(30) NOT NULL,
    CONSTRAINT pk_estados_convocatoria PRIMARY KEY (id_estado_convocatoria),
    CONSTRAINT uq_estados_convocatoria_nombre UNIQUE (nombre)
);
-- Etapas del cronograma de una convocatoria
CREATE TABLE dbo.tipos_periodo (
    id_tipo_periodo INT IDENTITY(1,1) NOT NULL,
    clave VARCHAR(30) NOT NULL,
    nombre NVARCHAR(120) NOT NULL,
    orden TINYINT NOT NULL,
    CONSTRAINT pk_tipos_periodo PRIMARY KEY (id_tipo_periodo),
    CONSTRAINT uq_tipos_periodo_clave UNIQUE (clave)
);
-- Reglamento de plazos como datos configurables
CREATE TABLE dbo.reglas_plazo (
    id_regla_plazo INT IDENTITY(1,1) NOT NULL,
    id_tipo_periodo INT NOT NULL,
    id_modalidad INT NULL,
    id_tipo_personal INT NULL,
    dias_min SMALLINT NOT NULL,
    dias_max SMALLINT NOT NULL,
    tipo_dia VARCHAR(7) NOT NULL,
    modificable BIT NOT NULL CONSTRAINT df_reglas_plazo_modificable DEFAULT (0),
    vigente BIT NOT NULL CONSTRAINT df_reglas_plazo_vigente DEFAULT (1),
    fundamento NVARCHAR(200) NULL,
    CONSTRAINT pk_reglas_plazo PRIMARY KEY (id_regla_plazo),
    CONSTRAINT ck_reglas_plazo_tipo_dia CHECK (tipo_dia IN ('HABIL','NATURAL')),
    CONSTRAINT ck_reglas_plazo_rango CHECK (dias_max >= dias_min)
);
-- Convocatorias abiertas y cerradas (docentes y no docentes)
CREATE TABLE dbo.convocatorias (
    id_convocatoria INT IDENTITY(1,1) NOT NULL,
    folio VARCHAR(20) NOT NULL,
    anio SMALLINT NOT NULL,
    id_modalidad INT NOT NULL,
    id_tipo_personal INT NOT NULL,
    id_estado_convocatoria INT NOT NULL,
    id_comision INT NULL,
    id_plantilla INT NULL,
    lugar NVARCHAR(100) NULL,
    fecha_emision DATE NULL,
    fecha_publicacion DATE NULL,
    texto_adicional NVARCHAR(MAX) NULL,
    creada_por INT NULL,
    creada_en DATETIME2(0) NOT NULL CONSTRAINT df_convocatorias_creada_en DEFAULT (SYSDATETIME()),
    autorizada_por INT NULL,
    autorizada_en DATETIME2(0) NULL,
    CONSTRAINT pk_convocatorias PRIMARY KEY (id_convocatoria),
    CONSTRAINT uq_convocatorias_folio UNIQUE (folio)
);
-- Fechas calculadas de cada etapa
CREATE TABLE dbo.convocatoria_periodos (
    id_convocatoria INT NOT NULL,
    id_tipo_periodo INT NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    calculado BIT NOT NULL CONSTRAINT df_convocatoria_periodos_calculado DEFAULT (1),
    CONSTRAINT pk_convocatoria_periodos PRIMARY KEY (id_convocatoria, id_tipo_periodo),
    CONSTRAINT ck_convocatoria_periodos_fechas CHECK (fecha_fin >= fecha_inicio)
);
-- Plazas que se convocan (la tabla de claves, salario, categoría y horas)
CREATE TABLE dbo.convocatoria_plazas (
    id_convocatoria_plaza INT IDENTITY(1,1) NOT NULL,
    id_convocatoria INT NOT NULL,
    id_plaza INT NOT NULL,
    id_area_conocimiento INT NULL,
    id_carrera INT NULL,
    jornada_dias NVARCHAR(80) NULL,
    horario_labores NVARCHAR(120) NULL,
    periodo_contratacion_meses TINYINT NULL CONSTRAINT df_convocatoria_plazas_periodo_contratacion_meses DEFAULT (6),
    perfil_profesional NVARCHAR(1000) NULL,
    salario_mensual_publicado DECIMAL(12,2) NULL,
    estatus VARCHAR(10) NOT NULL CONSTRAINT df_convocatoria_plazas_estatus DEFAULT ('PUBLICADA'),
    CONSTRAINT pk_convocatoria_plazas PRIMARY KEY (id_convocatoria_plaza),
    CONSTRAINT uq_convocatoria_plazas UNIQUE (id_convocatoria, id_plaza),
    CONSTRAINT ck_convocatoria_plazas_estatus CHECK (estatus IN ('PUBLICADA','ASIGNADA','DESIERTA'))
);
-- Máximo 3 asignaturas por plaza (trigger)
CREATE TABLE dbo.convocatoria_plaza_asignaturas (
    id_convocatoria_plaza INT NOT NULL,
    id_asignatura INT NOT NULL,
    CONSTRAINT pk_convocatoria_plaza_asignaturas PRIMARY KEY (id_convocatoria_plaza, id_asignatura)
);
-- Requisitos reglamentarios aplicados a cada plaza convocada
CREATE TABLE dbo.convocatoria_requisitos (
    id_convocatoria_plaza INT NOT NULL,
    id_requisito INT NOT NULL,
    CONSTRAINT pk_convocatoria_requisitos PRIMARY KEY (id_convocatoria_plaza, id_requisito)
);

-- ===== 8. Comisión dictaminadora y documentos =====
-- Representante TecNM (1), de la Dirección (2), docentes elegidos (2)
CREATE TABLE dbo.cargos_comision (
    id_cargo_comision INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(60) NOT NULL,
    cantidad_requerida TINYINT NOT NULL,
    CONSTRAINT pk_cargos_comision PRIMARY KEY (id_cargo_comision),
    CONSTRAINT uq_cargos_comision_nombre UNIQUE (nombre)
);
-- Comisión de cada centro de trabajo
CREATE TABLE dbo.comisiones_dictaminadoras (
    id_comision INT IDENTITY(1,1) NOT NULL,
    id_departamento INT NULL,
    nombre NVARCHAR(120) NOT NULL,
    anio SMALLINT NOT NULL,
    vigente BIT NOT NULL CONSTRAINT df_comisiones_dictaminadoras_vigente DEFAULT (1),
    CONSTRAINT pk_comisiones_dictaminadoras PRIMARY KEY (id_comision)
);
-- Integrantes de cada comisión
CREATE TABLE dbo.comision_integrantes (
    id_integrante INT IDENTITY(1,1) NOT NULL,
    id_comision INT NOT NULL,
    id_persona INT NOT NULL,
    id_usuario INT NULL,
    id_cargo_comision INT NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    activo BIT NOT NULL CONSTRAINT df_comision_integrantes_activo DEFAULT (1),
    CONSTRAINT pk_comision_integrantes PRIMARY KEY (id_integrante)
);
-- Machotes versionados (el formato de solicitud cambia cada año)
CREATE TABLE dbo.plantillas_documento (
    id_plantilla INT IDENTITY(1,1) NOT NULL,
    tipo VARCHAR(25) NOT NULL,
    nombre NVARCHAR(120) NOT NULL,
    id_tipo_personal INT NULL,
    version VARCHAR(20) NOT NULL,
    anio SMALLINT NULL,
    vigente BIT NOT NULL CONSTRAINT df_plantillas_documento_vigente DEFAULT (1),
    ruta_archivo VARCHAR(260) NULL,
    campos_json NVARCHAR(MAX) NULL,
    creada_en DATETIME2(0) NOT NULL CONSTRAINT df_plantillas_documento_creada_en DEFAULT (SYSDATETIME()),
    creada_por INT NULL,
    CONSTRAINT pk_plantillas_documento PRIMARY KEY (id_plantilla),
    CONSTRAINT ck_plantillas_documento_tipo CHECK (tipo IN ('OFICIO','CONVOCATORIA_ABIERTA','CONVOCATORIA_CERRADA','HORARIO','COMPATIBILIDAD','SOLICITUD_PROMOCION')),
    CONSTRAINT ck_plantillas_documento_campos_json CHECK (campos_json IS NULL OR ISJSON(campos_json) = 1)
);
-- Oficios, convocatorias y horarios emitidos
CREATE TABLE dbo.documentos_generados (
    id_documento INT IDENTITY(1,1) NOT NULL,
    id_plantilla INT NOT NULL,
    folio VARCHAR(30) NULL,
    id_convocatoria INT NULL,
    id_plaza INT NULL,
    id_personal INT NULL,
    id_asignacion INT NULL,
    fecha_documento DATE NOT NULL,
    datos_json NVARCHAR(MAX) NULL,
    ruta_archivo VARCHAR(260) NULL,
    generado_por INT NULL,
    generado_en DATETIME2(0) NOT NULL CONSTRAINT df_documentos_generados_generado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_documentos_generados PRIMARY KEY (id_documento),
    CONSTRAINT ck_documentos_generados_datos_json CHECK (datos_json IS NULL OR ISJSON(datos_json) = 1)
);

-- ===== 9. Postulación, evaluación y dictamen =====
-- Recibida, admitida, ganadora...
CREATE TABLE dbo.estatus_postulacion (
    id_estatus_postulacion INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(30) NOT NULL,
    CONSTRAINT pk_estatus_postulacion PRIMARY KEY (id_estatus_postulacion),
    CONSTRAINT uq_estatus_postulacion_nombre UNIQUE (nombre)
);
-- Expediente de un aspirante a una plaza convocada (la postulación es física; RH la registra)
CREATE TABLE dbo.postulaciones (
    id_postulacion INT IDENTITY(1,1) NOT NULL,
    id_convocatoria_plaza INT NOT NULL,
    id_persona INT NOT NULL,
    id_personal INT NULL,
    fecha_recepcion DATETIME2(0) NOT NULL CONSTRAINT df_postulaciones_fecha_recepcion DEFAULT (SYSDATETIME()),
    folio_expediente VARCHAR(20) NULL,
    id_estatus_postulacion INT NOT NULL,
    registrada_por INT NULL,
    observaciones NVARCHAR(500) NULL,
    CONSTRAINT pk_postulaciones PRIMARY KEY (id_postulacion),
    CONSTRAINT uq_postulaciones UNIQUE (id_convocatoria_plaza, id_persona)
);
-- Procesos a los que opta (hasta 2 de 3; solo se ejerce uno)
CREATE TABLE dbo.postulacion_procesos (
    id_postulacion INT NOT NULL,
    id_tipo_proceso INT NOT NULL,
    id_categoria_solicitada INT NULL,
    es_proceso_ejercido BIT NOT NULL CONSTRAINT df_postulacion_procesos_es_proceso_ejercido DEFAULT (0),
    CONSTRAINT pk_postulacion_procesos PRIMARY KEY (id_postulacion, id_tipo_proceso)
);
-- Expediente digitalizado y su revisión
CREATE TABLE dbo.postulacion_documentos (
    id_postulacion_documento INT IDENTITY(1,1) NOT NULL,
    id_postulacion INT NOT NULL,
    id_tipo_documento INT NOT NULL,
    nombre_archivo NVARCHAR(200) NOT NULL,
    ruta_archivo VARCHAR(260) NOT NULL,
    tamano_bytes BIGINT NULL,
    estatus_revision VARCHAR(10) NOT NULL CONSTRAINT df_postulacion_documentos_estatus_revision DEFAULT ('PENDIENTE'),
    id_motivo_rechazo INT NULL,
    observaciones NVARCHAR(300) NULL,
    revisado_por INT NULL,
    revisado_en DATETIME2(0) NULL,
    cargado_por INT NULL,
    cargado_en DATETIME2(0) NOT NULL CONSTRAINT df_postulacion_documentos_cargado_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_postulacion_documentos PRIMARY KEY (id_postulacion_documento),
    CONSTRAINT ck_postulacion_documentos_estatus_revision CHECK (estatus_revision IN ('PENDIENTE','CORRECTO','RECHAZADO')),
    CONSTRAINT ck_postulacion_documentos_rechazo CHECK (estatus_revision <> 'RECHAZADO' OR id_motivo_rechazo IS NOT NULL)
);
-- Criterios y ponderaciones de la calculadora de promoción
CREATE TABLE dbo.criterios_evaluacion (
    id_criterio INT IDENTITY(1,1) NOT NULL,
    id_tipo_proceso INT NULL,
    nombre NVARCHAR(60) NOT NULL,
    ponderacion DECIMAL(5,2) NOT NULL,
    orden TINYINT NOT NULL,
    vigente BIT NOT NULL CONSTRAINT df_criterios_evaluacion_vigente DEFAULT (1),
    CONSTRAINT pk_criterios_evaluacion PRIMARY KEY (id_criterio),
    CONSTRAINT ck_criterios_evaluacion_ponderacion CHECK (ponderacion BETWEEN 0 AND 100)
);
-- Ej. PD-2026-02: promoción docente con su periodo de evaluación
CREATE TABLE dbo.procesos_evaluacion (
    id_proceso_evaluacion INT IDENTITY(1,1) NOT NULL,
    id_convocatoria INT NOT NULL,
    id_tipo_proceso INT NOT NULL,
    folio VARCHAR(20) NOT NULL,
    periodo_inicio DATE NOT NULL,
    periodo_fin DATE NOT NULL,
    id_comision INT NOT NULL,
    estatus VARCHAR(10) NOT NULL CONSTRAINT df_procesos_evaluacion_estatus DEFAULT ('ABIERTO'),
    CONSTRAINT pk_procesos_evaluacion PRIMARY KEY (id_proceso_evaluacion),
    CONSTRAINT uq_procesos_evaluacion_folio UNIQUE (folio),
    CONSTRAINT ck_procesos_evaluacion_estatus CHECK (estatus IN ('ABIERTO','CERRADO')),
    CONSTRAINT ck_procesos_evaluacion_fechas CHECK (periodo_fin >= periodo_inicio)
);
-- Evaluación de un candidato dentro de un proceso
CREATE TABLE dbo.evaluaciones (
    id_evaluacion INT IDENTITY(1,1) NOT NULL,
    id_proceso_evaluacion INT NOT NULL,
    id_postulacion INT NOT NULL,
    id_evaluador INT NOT NULL,
    calificacion_final DECIMAL(5,2) NULL,
    fecha_evaluacion DATETIME2(0) NOT NULL CONSTRAINT df_evaluaciones_fecha_evaluacion DEFAULT (SYSDATETIME()),
    observaciones NVARCHAR(300) NULL,
    CONSTRAINT pk_evaluaciones PRIMARY KEY (id_evaluacion),
    CONSTRAINT uq_evaluaciones UNIQUE (id_proceso_evaluacion, id_postulacion)
);
-- Calificación 0-100 por criterio
CREATE TABLE dbo.evaluacion_calificaciones (
    id_evaluacion INT NOT NULL,
    id_criterio INT NOT NULL,
    calificacion DECIMAL(5,2) NOT NULL,
    CONSTRAINT pk_evaluacion_calificaciones PRIMARY KEY (id_evaluacion, id_criterio),
    CONSTRAINT ck_evaluacion_calificaciones_calificacion CHECK (calificacion BETWEEN 0 AND 100)
);
-- Dictamen preliminar y definitivo de la Comisión Dictaminadora
CREATE TABLE dbo.dictamenes_comision (
    id_dictamen INT IDENTITY(1,1) NOT NULL,
    id_postulacion INT NOT NULL,
    id_proceso_evaluacion INT NULL,
    tipo VARCHAR(10) NOT NULL,
    resultado VARCHAR(12) NOT NULL,
    fecha_emision DATE NOT NULL,
    id_dictamen_origen INT NULL,
    motivo NVARCHAR(500) NULL,
    emitido_por INT NOT NULL,
    emitido_en DATETIME2(0) NOT NULL CONSTRAINT df_dictamenes_comision_emitido_en DEFAULT (SYSDATETIME()),
    CONSTRAINT pk_dictamenes_comision PRIMARY KEY (id_dictamen),
    CONSTRAINT ck_dictamenes_comision_tipo CHECK (tipo IN ('PRELIMINAR','DEFINITIVO')),
    CONSTRAINT ck_dictamenes_comision_resultado CHECK (resultado IN ('FAVORABLE','NO_FAVORABLE'))
);
-- Solicitudes de revisión tras el dictamen preliminar
CREATE TABLE dbo.inconformidades (
    id_inconformidad INT IDENTITY(1,1) NOT NULL,
    id_dictamen_preliminar INT NOT NULL,
    fecha_solicitud DATE NOT NULL,
    motivo NVARCHAR(1000) NOT NULL,
    resolucion VARCHAR(10) NOT NULL CONSTRAINT df_inconformidades_resolucion DEFAULT ('PENDIENTE'),
    fecha_resolucion DATE NULL,
    CONSTRAINT pk_inconformidades PRIMARY KEY (id_inconformidad),
    CONSTRAINT ck_inconformidades_resolucion CHECK (resolucion IN ('PENDIENTE','RATIFICADO','RECTIFICADO'))
);
GO

/* ------------------- 2. LLAVES FORÁNEAS E ÍNDICES ------------------- */

ALTER TABLE dbo.usuarios ADD CONSTRAINT fk_usuarios_id_persona FOREIGN KEY (id_persona) REFERENCES dbo.personas (id_persona);
ALTER TABLE dbo.usuarios ADD CONSTRAINT fk_usuarios_validado_por FOREIGN KEY (validado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.usuario_roles ADD CONSTRAINT fk_usuario_roles_id_usuario FOREIGN KEY (id_usuario) REFERENCES dbo.usuarios (id_usuario) ON DELETE CASCADE;
ALTER TABLE dbo.usuario_roles ADD CONSTRAINT fk_usuario_roles_id_rol FOREIGN KEY (id_rol) REFERENCES dbo.roles (id_rol);
ALTER TABLE dbo.usuario_roles ADD CONSTRAINT fk_usuario_roles_asignado_por FOREIGN KEY (asignado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.rol_modulo_permisos ADD CONSTRAINT fk_rol_modulo_permisos_id_rol FOREIGN KEY (id_rol) REFERENCES dbo.roles (id_rol) ON DELETE CASCADE;
ALTER TABLE dbo.rol_modulo_permisos ADD CONSTRAINT fk_rol_modulo_permisos_id_modulo FOREIGN KEY (id_modulo) REFERENCES dbo.modulos (id_modulo);
ALTER TABLE dbo.tokens_recuperacion ADD CONSTRAINT fk_tokens_recuperacion_id_usuario FOREIGN KEY (id_usuario) REFERENCES dbo.usuarios (id_usuario) ON DELETE CASCADE;
ALTER TABLE dbo.notificaciones ADD CONSTRAINT fk_notificaciones_id_usuario FOREIGN KEY (id_usuario) REFERENCES dbo.usuarios (id_usuario) ON DELETE CASCADE;
ALTER TABLE dbo.bitacora ADD CONSTRAINT fk_bitacora_id_usuario FOREIGN KEY (id_usuario) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.configuracion ADD CONSTRAINT fk_configuracion_actualizado_por FOREIGN KEY (actualizado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.grupos_laborales ADD CONSTRAINT fk_grupos_laborales_id_tipo_personal FOREIGN KEY (id_tipo_personal) REFERENCES dbo.tipos_personal (id_tipo_personal);
ALTER TABLE dbo.carreras ADD CONSTRAINT fk_carreras_id_departamento FOREIGN KEY (id_departamento) REFERENCES dbo.departamentos (id_departamento);
ALTER TABLE dbo.carreras ADD CONSTRAINT fk_carreras_id_area_conocimiento FOREIGN KEY (id_area_conocimiento) REFERENCES dbo.areas_conocimiento (id_area_conocimiento);
ALTER TABLE dbo.asignaturas ADD CONSTRAINT fk_asignaturas_id_carrera FOREIGN KEY (id_carrera) REFERENCES dbo.carreras (id_carrera);
ALTER TABLE dbo.categorias ADD CONSTRAINT fk_categorias_id_tipo_personal FOREIGN KEY (id_tipo_personal) REFERENCES dbo.tipos_personal (id_tipo_personal);
ALTER TABLE dbo.categorias ADD CONSTRAINT fk_categorias_id_tipo_jornada FOREIGN KEY (id_tipo_jornada) REFERENCES dbo.tipos_jornada (id_tipo_jornada);
ALTER TABLE dbo.requisitos_categoria ADD CONSTRAINT fk_requisitos_categoria_id_categoria FOREIGN KEY (id_categoria) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.requisitos_categoria ADD CONSTRAINT fk_requisitos_categoria_id_grado_minimo FOREIGN KEY (id_grado_minimo) REFERENCES dbo.grados_academicos (id_grado_academico);
ALTER TABLE dbo.reglas_promocion ADD CONSTRAINT fk_reglas_promocion_id_categoria_origen FOREIGN KEY (id_categoria_origen) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.reglas_promocion ADD CONSTRAINT fk_reglas_promocion_id_categoria_destino FOREIGN KEY (id_categoria_destino) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.reglas_compactacion ADD CONSTRAINT fk_reglas_compactacion_id_categoria_origen FOREIGN KEY (id_categoria_origen) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.reglas_compactacion ADD CONSTRAINT fk_reglas_compactacion_id_categoria_destino FOREIGN KEY (id_categoria_destino) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.tabulador_versiones ADD CONSTRAINT fk_tabulador_versiones_cargado_por FOREIGN KEY (cargado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.tabulador_niveles ADD CONSTRAINT fk_tabulador_niveles_id_tabulador_version FOREIGN KEY (id_tabulador_version) REFERENCES dbo.tabulador_versiones (id_tabulador_version);
ALTER TABLE dbo.tabulador_niveles ADD CONSTRAINT fk_tabulador_niveles_id_categoria FOREIGN KEY (id_categoria) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.tabulador_niveles ADD CONSTRAINT fk_tabulador_niveles_id_zona FOREIGN KEY (id_zona) REFERENCES dbo.zonas_economicas (id_zona);
ALTER TABLE dbo.tabulador_importes ADD CONSTRAINT fk_tabulador_importes_id_tabulador_nivel FOREIGN KEY (id_tabulador_nivel) REFERENCES dbo.tabulador_niveles (id_tabulador_nivel) ON DELETE CASCADE;
ALTER TABLE dbo.tabulador_importes ADD CONSTRAINT fk_tabulador_importes_id_concepto FOREIGN KEY (id_concepto) REFERENCES dbo.conceptos_salariales (id_concepto);
ALTER TABLE dbo.personal ADD CONSTRAINT fk_personal_id_persona FOREIGN KEY (id_persona) REFERENCES dbo.personas (id_persona);
ALTER TABLE dbo.personal ADD CONSTRAINT fk_personal_id_tipo_personal FOREIGN KEY (id_tipo_personal) REFERENCES dbo.tipos_personal (id_tipo_personal);
ALTER TABLE dbo.personal ADD CONSTRAINT fk_personal_id_grupo_laboral FOREIGN KEY (id_grupo_laboral) REFERENCES dbo.grupos_laborales (id_grupo_laboral);
ALTER TABLE dbo.personal ADD CONSTRAINT fk_personal_id_departamento FOREIGN KEY (id_departamento) REFERENCES dbo.departamentos (id_departamento);
ALTER TABLE dbo.escolaridad ADD CONSTRAINT fk_escolaridad_id_persona FOREIGN KEY (id_persona) REFERENCES dbo.personas (id_persona);
ALTER TABLE dbo.escolaridad ADD CONSTRAINT fk_escolaridad_id_grado_academico FOREIGN KEY (id_grado_academico) REFERENCES dbo.grados_academicos (id_grado_academico);
ALTER TABLE dbo.licencias ADD CONSTRAINT fk_licencias_id_personal FOREIGN KEY (id_personal) REFERENCES dbo.personal (id_personal);
ALTER TABLE dbo.licencias ADD CONSTRAINT fk_licencias_id_asignacion FOREIGN KEY (id_asignacion) REFERENCES dbo.asignaciones_plaza (id_asignacion);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_id_categoria FOREIGN KEY (id_categoria) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_id_grupo_laboral FOREIGN KEY (id_grupo_laboral) REFERENCES dbo.grupos_laborales (id_grupo_laboral);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_id_departamento FOREIGN KEY (id_departamento) REFERENCES dbo.departamentos (id_departamento);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_id_codigo_movimiento FOREIGN KEY (id_codigo_movimiento) REFERENCES dbo.codigos_movimiento (id_codigo_movimiento);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_id_estado_plaza FOREIGN KEY (id_estado_plaza) REFERENCES dbo.estados_plaza (id_estado_plaza);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_creado_por FOREIGN KEY (creado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.plazas ADD CONSTRAINT fk_plazas_actualizado_por FOREIGN KEY (actualizado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.asignaciones_plaza ADD CONSTRAINT fk_asignaciones_plaza_id_plaza FOREIGN KEY (id_plaza) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.asignaciones_plaza ADD CONSTRAINT fk_asignaciones_plaza_id_personal FOREIGN KEY (id_personal) REFERENCES dbo.personal (id_personal);
ALTER TABLE dbo.asignaciones_plaza ADD CONSTRAINT fk_asignaciones_plaza_id_postulacion FOREIGN KEY (id_postulacion) REFERENCES dbo.postulaciones (id_postulacion);
ALTER TABLE dbo.asignaciones_plaza ADD CONSTRAINT fk_asignaciones_plaza_registrado_por FOREIGN KEY (registrado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.plazas_historial ADD CONSTRAINT fk_plazas_historial_id_plaza FOREIGN KEY (id_plaza) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.plazas_historial ADD CONSTRAINT fk_plazas_historial_id_usuario FOREIGN KEY (id_usuario) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_personal FOREIGN KEY (id_personal) REFERENCES dbo.personal (id_personal);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_asignacion FOREIGN KEY (id_asignacion) REFERENCES dbo.asignaciones_plaza (id_asignacion);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_postulacion FOREIGN KEY (id_postulacion) REFERENCES dbo.postulaciones (id_postulacion);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_plaza_anterior FOREIGN KEY (id_plaza_anterior) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_plaza_nueva FOREIGN KEY (id_plaza_nueva) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_categoria_anterior FOREIGN KEY (id_categoria_anterior) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_id_categoria_nueva FOREIGN KEY (id_categoria_nueva) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.movimientos_plaza ADD CONSTRAINT fk_movimientos_plaza_registrado_por FOREIGN KEY (registrado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.horarios ADD CONSTRAINT fk_horarios_id_asignacion FOREIGN KEY (id_asignacion) REFERENCES dbo.asignaciones_plaza (id_asignacion);
ALTER TABLE dbo.horarios ADD CONSTRAINT fk_horarios_id_asignatura FOREIGN KEY (id_asignatura) REFERENCES dbo.asignaturas (id_asignatura);
ALTER TABLE dbo.dictamenes_sfp ADD CONSTRAINT fk_dictamenes_sfp_id_tipo_dictamen_sfp FOREIGN KEY (id_tipo_dictamen_sfp) REFERENCES dbo.tipos_dictamen_sfp (id_tipo_dictamen_sfp);
ALTER TABLE dbo.dictamenes_sfp ADD CONSTRAINT fk_dictamenes_sfp_id_estatus_dictamen_sfp FOREIGN KEY (id_estatus_dictamen_sfp) REFERENCES dbo.estatus_dictamen_sfp (id_estatus_dictamen_sfp);
ALTER TABLE dbo.dictamenes_sfp ADD CONSTRAINT fk_dictamenes_sfp_registrado_por FOREIGN KEY (registrado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.dictamen_sfp_plazas ADD CONSTRAINT fk_dictamen_sfp_plazas_id_dictamen_sfp FOREIGN KEY (id_dictamen_sfp) REFERENCES dbo.dictamenes_sfp (id_dictamen_sfp) ON DELETE CASCADE;
ALTER TABLE dbo.dictamen_sfp_plazas ADD CONSTRAINT fk_dictamen_sfp_plazas_id_plaza FOREIGN KEY (id_plaza) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.compatibilidades_empleo ADD CONSTRAINT fk_compatibilidades_empleo_id_personal FOREIGN KEY (id_personal) REFERENCES dbo.personal (id_personal);
ALTER TABLE dbo.compatibilidades_empleo ADD CONSTRAINT fk_compatibilidades_empleo_id_asignacion FOREIGN KEY (id_asignacion) REFERENCES dbo.asignaciones_plaza (id_asignacion);
ALTER TABLE dbo.compatibilidades_empleo ADD CONSTRAINT fk_compatibilidades_empleo_id_analista FOREIGN KEY (id_analista) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.compatibilidades_empleo ADD CONSTRAINT fk_compatibilidades_empleo_registrado_por FOREIGN KEY (registrado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.compatibilidad_respuestas ADD CONSTRAINT fk_compatibilidad_respuestas_id_compatibilidad FOREIGN KEY (id_compatibilidad) REFERENCES dbo.compatibilidades_empleo (id_compatibilidad) ON DELETE CASCADE;
ALTER TABLE dbo.compatibilidad_respuestas ADD CONSTRAINT fk_compatibilidad_respuestas_id_item FOREIGN KEY (id_item) REFERENCES dbo.compatibilidad_items (id_item);
ALTER TABLE dbo.reglas_plazo ADD CONSTRAINT fk_reglas_plazo_id_tipo_periodo FOREIGN KEY (id_tipo_periodo) REFERENCES dbo.tipos_periodo (id_tipo_periodo);
ALTER TABLE dbo.reglas_plazo ADD CONSTRAINT fk_reglas_plazo_id_modalidad FOREIGN KEY (id_modalidad) REFERENCES dbo.modalidades_convocatoria (id_modalidad);
ALTER TABLE dbo.reglas_plazo ADD CONSTRAINT fk_reglas_plazo_id_tipo_personal FOREIGN KEY (id_tipo_personal) REFERENCES dbo.tipos_personal (id_tipo_personal);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_id_modalidad FOREIGN KEY (id_modalidad) REFERENCES dbo.modalidades_convocatoria (id_modalidad);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_id_tipo_personal FOREIGN KEY (id_tipo_personal) REFERENCES dbo.tipos_personal (id_tipo_personal);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_id_estado_convocatoria FOREIGN KEY (id_estado_convocatoria) REFERENCES dbo.estados_convocatoria (id_estado_convocatoria);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_id_comision FOREIGN KEY (id_comision) REFERENCES dbo.comisiones_dictaminadoras (id_comision);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_id_plantilla FOREIGN KEY (id_plantilla) REFERENCES dbo.plantillas_documento (id_plantilla);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_creada_por FOREIGN KEY (creada_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_autorizada_por FOREIGN KEY (autorizada_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.convocatoria_periodos ADD CONSTRAINT fk_convocatoria_periodos_id_convocatoria FOREIGN KEY (id_convocatoria) REFERENCES dbo.convocatorias (id_convocatoria) ON DELETE CASCADE;
ALTER TABLE dbo.convocatoria_periodos ADD CONSTRAINT fk_convocatoria_periodos_id_tipo_periodo FOREIGN KEY (id_tipo_periodo) REFERENCES dbo.tipos_periodo (id_tipo_periodo);
ALTER TABLE dbo.convocatoria_plazas ADD CONSTRAINT fk_convocatoria_plazas_id_convocatoria FOREIGN KEY (id_convocatoria) REFERENCES dbo.convocatorias (id_convocatoria) ON DELETE CASCADE;
ALTER TABLE dbo.convocatoria_plazas ADD CONSTRAINT fk_convocatoria_plazas_id_plaza FOREIGN KEY (id_plaza) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.convocatoria_plazas ADD CONSTRAINT fk_convocatoria_plazas_id_area_conocimiento FOREIGN KEY (id_area_conocimiento) REFERENCES dbo.areas_conocimiento (id_area_conocimiento);
ALTER TABLE dbo.convocatoria_plazas ADD CONSTRAINT fk_convocatoria_plazas_id_carrera FOREIGN KEY (id_carrera) REFERENCES dbo.carreras (id_carrera);
ALTER TABLE dbo.convocatoria_plaza_asignaturas ADD CONSTRAINT fk_convocatoria_plaza_asignaturas_id_convocatoria_plaza FOREIGN KEY (id_convocatoria_plaza) REFERENCES dbo.convocatoria_plazas (id_convocatoria_plaza) ON DELETE CASCADE;
ALTER TABLE dbo.convocatoria_plaza_asignaturas ADD CONSTRAINT fk_convocatoria_plaza_asignaturas_id_asignatura FOREIGN KEY (id_asignatura) REFERENCES dbo.asignaturas (id_asignatura);
ALTER TABLE dbo.convocatoria_requisitos ADD CONSTRAINT fk_convocatoria_requisitos_id_convocatoria_plaza FOREIGN KEY (id_convocatoria_plaza) REFERENCES dbo.convocatoria_plazas (id_convocatoria_plaza) ON DELETE CASCADE;
ALTER TABLE dbo.convocatoria_requisitos ADD CONSTRAINT fk_convocatoria_requisitos_id_requisito FOREIGN KEY (id_requisito) REFERENCES dbo.requisitos_categoria (id_requisito);
ALTER TABLE dbo.comisiones_dictaminadoras ADD CONSTRAINT fk_comisiones_dictaminadoras_id_departamento FOREIGN KEY (id_departamento) REFERENCES dbo.departamentos (id_departamento);
ALTER TABLE dbo.comision_integrantes ADD CONSTRAINT fk_comision_integrantes_id_comision FOREIGN KEY (id_comision) REFERENCES dbo.comisiones_dictaminadoras (id_comision);
ALTER TABLE dbo.comision_integrantes ADD CONSTRAINT fk_comision_integrantes_id_persona FOREIGN KEY (id_persona) REFERENCES dbo.personas (id_persona);
ALTER TABLE dbo.comision_integrantes ADD CONSTRAINT fk_comision_integrantes_id_usuario FOREIGN KEY (id_usuario) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.comision_integrantes ADD CONSTRAINT fk_comision_integrantes_id_cargo_comision FOREIGN KEY (id_cargo_comision) REFERENCES dbo.cargos_comision (id_cargo_comision);
ALTER TABLE dbo.plantillas_documento ADD CONSTRAINT fk_plantillas_documento_id_tipo_personal FOREIGN KEY (id_tipo_personal) REFERENCES dbo.tipos_personal (id_tipo_personal);
ALTER TABLE dbo.plantillas_documento ADD CONSTRAINT fk_plantillas_documento_creada_por FOREIGN KEY (creada_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.documentos_generados ADD CONSTRAINT fk_documentos_generados_id_plantilla FOREIGN KEY (id_plantilla) REFERENCES dbo.plantillas_documento (id_plantilla);
ALTER TABLE dbo.documentos_generados ADD CONSTRAINT fk_documentos_generados_id_convocatoria FOREIGN KEY (id_convocatoria) REFERENCES dbo.convocatorias (id_convocatoria);
ALTER TABLE dbo.documentos_generados ADD CONSTRAINT fk_documentos_generados_id_plaza FOREIGN KEY (id_plaza) REFERENCES dbo.plazas (id_plaza);
ALTER TABLE dbo.documentos_generados ADD CONSTRAINT fk_documentos_generados_id_personal FOREIGN KEY (id_personal) REFERENCES dbo.personal (id_personal);
ALTER TABLE dbo.documentos_generados ADD CONSTRAINT fk_documentos_generados_id_asignacion FOREIGN KEY (id_asignacion) REFERENCES dbo.asignaciones_plaza (id_asignacion);
ALTER TABLE dbo.documentos_generados ADD CONSTRAINT fk_documentos_generados_generado_por FOREIGN KEY (generado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.postulaciones ADD CONSTRAINT fk_postulaciones_id_convocatoria_plaza FOREIGN KEY (id_convocatoria_plaza) REFERENCES dbo.convocatoria_plazas (id_convocatoria_plaza);
ALTER TABLE dbo.postulaciones ADD CONSTRAINT fk_postulaciones_id_persona FOREIGN KEY (id_persona) REFERENCES dbo.personas (id_persona);
ALTER TABLE dbo.postulaciones ADD CONSTRAINT fk_postulaciones_id_personal FOREIGN KEY (id_personal) REFERENCES dbo.personal (id_personal);
ALTER TABLE dbo.postulaciones ADD CONSTRAINT fk_postulaciones_id_estatus_postulacion FOREIGN KEY (id_estatus_postulacion) REFERENCES dbo.estatus_postulacion (id_estatus_postulacion);
ALTER TABLE dbo.postulaciones ADD CONSTRAINT fk_postulaciones_registrada_por FOREIGN KEY (registrada_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.postulacion_procesos ADD CONSTRAINT fk_postulacion_procesos_id_postulacion FOREIGN KEY (id_postulacion) REFERENCES dbo.postulaciones (id_postulacion) ON DELETE CASCADE;
ALTER TABLE dbo.postulacion_procesos ADD CONSTRAINT fk_postulacion_procesos_id_tipo_proceso FOREIGN KEY (id_tipo_proceso) REFERENCES dbo.tipos_proceso (id_tipo_proceso);
ALTER TABLE dbo.postulacion_procesos ADD CONSTRAINT fk_postulacion_procesos_id_categoria_solicitada FOREIGN KEY (id_categoria_solicitada) REFERENCES dbo.categorias (id_categoria);
ALTER TABLE dbo.postulacion_documentos ADD CONSTRAINT fk_postulacion_documentos_id_postulacion FOREIGN KEY (id_postulacion) REFERENCES dbo.postulaciones (id_postulacion);
ALTER TABLE dbo.postulacion_documentos ADD CONSTRAINT fk_postulacion_documentos_id_tipo_documento FOREIGN KEY (id_tipo_documento) REFERENCES dbo.tipos_documento (id_tipo_documento);
ALTER TABLE dbo.postulacion_documentos ADD CONSTRAINT fk_postulacion_documentos_id_motivo_rechazo FOREIGN KEY (id_motivo_rechazo) REFERENCES dbo.motivos_rechazo (id_motivo_rechazo);
ALTER TABLE dbo.postulacion_documentos ADD CONSTRAINT fk_postulacion_documentos_revisado_por FOREIGN KEY (revisado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.postulacion_documentos ADD CONSTRAINT fk_postulacion_documentos_cargado_por FOREIGN KEY (cargado_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.criterios_evaluacion ADD CONSTRAINT fk_criterios_evaluacion_id_tipo_proceso FOREIGN KEY (id_tipo_proceso) REFERENCES dbo.tipos_proceso (id_tipo_proceso);
ALTER TABLE dbo.procesos_evaluacion ADD CONSTRAINT fk_procesos_evaluacion_id_convocatoria FOREIGN KEY (id_convocatoria) REFERENCES dbo.convocatorias (id_convocatoria);
ALTER TABLE dbo.procesos_evaluacion ADD CONSTRAINT fk_procesos_evaluacion_id_tipo_proceso FOREIGN KEY (id_tipo_proceso) REFERENCES dbo.tipos_proceso (id_tipo_proceso);
ALTER TABLE dbo.procesos_evaluacion ADD CONSTRAINT fk_procesos_evaluacion_id_comision FOREIGN KEY (id_comision) REFERENCES dbo.comisiones_dictaminadoras (id_comision);
ALTER TABLE dbo.evaluaciones ADD CONSTRAINT fk_evaluaciones_id_proceso_evaluacion FOREIGN KEY (id_proceso_evaluacion) REFERENCES dbo.procesos_evaluacion (id_proceso_evaluacion);
ALTER TABLE dbo.evaluaciones ADD CONSTRAINT fk_evaluaciones_id_postulacion FOREIGN KEY (id_postulacion) REFERENCES dbo.postulaciones (id_postulacion);
ALTER TABLE dbo.evaluaciones ADD CONSTRAINT fk_evaluaciones_id_evaluador FOREIGN KEY (id_evaluador) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.evaluacion_calificaciones ADD CONSTRAINT fk_evaluacion_calificaciones_id_evaluacion FOREIGN KEY (id_evaluacion) REFERENCES dbo.evaluaciones (id_evaluacion) ON DELETE CASCADE;
ALTER TABLE dbo.evaluacion_calificaciones ADD CONSTRAINT fk_evaluacion_calificaciones_id_criterio FOREIGN KEY (id_criterio) REFERENCES dbo.criterios_evaluacion (id_criterio);
ALTER TABLE dbo.dictamenes_comision ADD CONSTRAINT fk_dictamenes_comision_id_postulacion FOREIGN KEY (id_postulacion) REFERENCES dbo.postulaciones (id_postulacion);
ALTER TABLE dbo.dictamenes_comision ADD CONSTRAINT fk_dictamenes_comision_id_proceso_evaluacion FOREIGN KEY (id_proceso_evaluacion) REFERENCES dbo.procesos_evaluacion (id_proceso_evaluacion);
ALTER TABLE dbo.dictamenes_comision ADD CONSTRAINT fk_dictamenes_comision_id_dictamen_origen FOREIGN KEY (id_dictamen_origen) REFERENCES dbo.dictamenes_comision (id_dictamen);
ALTER TABLE dbo.dictamenes_comision ADD CONSTRAINT fk_dictamenes_comision_emitido_por FOREIGN KEY (emitido_por) REFERENCES dbo.usuarios (id_usuario);
ALTER TABLE dbo.inconformidades ADD CONSTRAINT fk_inconformidades_id_dictamen_preliminar FOREIGN KEY (id_dictamen_preliminar) REFERENCES dbo.dictamenes_comision (id_dictamen);
GO

-- Índices únicos filtrados (permiten NULL repetidos)
CREATE UNIQUE NONCLUSTERED INDEX uq_personas_rfc ON dbo.personas (rfc) WHERE rfc IS NOT NULL;
CREATE UNIQUE NONCLUSTERED INDEX uq_personas_curp ON dbo.personas (curp) WHERE curp IS NOT NULL;
CREATE UNIQUE NONCLUSTERED INDEX uq_personal_expediente ON dbo.personal (numero_expediente) WHERE numero_expediente IS NOT NULL;
CREATE UNIQUE NONCLUSTERED INDEX uq_asignaciones_una_vigente_por_plaza ON dbo.asignaciones_plaza (id_plaza) WHERE estatus = 'VIGENTE';

-- Índices de apoyo en llaves foráneas
CREATE NONCLUSTERED INDEX ix_usuarios_id_persona ON dbo.usuarios (id_persona);
CREATE NONCLUSTERED INDEX ix_usuarios_validado_por ON dbo.usuarios (validado_por);
CREATE NONCLUSTERED INDEX ix_usuario_roles_id_rol ON dbo.usuario_roles (id_rol);
CREATE NONCLUSTERED INDEX ix_usuario_roles_asignado_por ON dbo.usuario_roles (asignado_por);
CREATE NONCLUSTERED INDEX ix_rol_modulo_permisos_id_modulo ON dbo.rol_modulo_permisos (id_modulo);
CREATE NONCLUSTERED INDEX ix_tokens_recuperacion_id_usuario ON dbo.tokens_recuperacion (id_usuario);
CREATE NONCLUSTERED INDEX ix_notificaciones_id_usuario ON dbo.notificaciones (id_usuario);
CREATE NONCLUSTERED INDEX ix_bitacora_id_usuario ON dbo.bitacora (id_usuario);
CREATE NONCLUSTERED INDEX ix_configuracion_actualizado_por ON dbo.configuracion (actualizado_por);
CREATE NONCLUSTERED INDEX ix_carreras_id_area_conocimiento ON dbo.carreras (id_area_conocimiento);
CREATE NONCLUSTERED INDEX ix_asignaturas_id_carrera ON dbo.asignaturas (id_carrera);
CREATE NONCLUSTERED INDEX ix_categorias_id_tipo_personal ON dbo.categorias (id_tipo_personal);
CREATE NONCLUSTERED INDEX ix_categorias_id_tipo_jornada ON dbo.categorias (id_tipo_jornada);
CREATE NONCLUSTERED INDEX ix_requisitos_categoria_id_categoria ON dbo.requisitos_categoria (id_categoria);
CREATE NONCLUSTERED INDEX ix_requisitos_categoria_id_grado_minimo ON dbo.requisitos_categoria (id_grado_minimo);
CREATE NONCLUSTERED INDEX ix_reglas_promocion_id_categoria_destino ON dbo.reglas_promocion (id_categoria_destino);
CREATE NONCLUSTERED INDEX ix_reglas_compactacion_id_categoria_origen ON dbo.reglas_compactacion (id_categoria_origen);
CREATE NONCLUSTERED INDEX ix_reglas_compactacion_id_categoria_destino ON dbo.reglas_compactacion (id_categoria_destino);
CREATE NONCLUSTERED INDEX ix_tabulador_versiones_cargado_por ON dbo.tabulador_versiones (cargado_por);
CREATE NONCLUSTERED INDEX ix_tabulador_niveles_id_categoria ON dbo.tabulador_niveles (id_categoria);
CREATE NONCLUSTERED INDEX ix_tabulador_niveles_id_zona ON dbo.tabulador_niveles (id_zona);
CREATE NONCLUSTERED INDEX ix_tabulador_importes_id_concepto ON dbo.tabulador_importes (id_concepto);
CREATE NONCLUSTERED INDEX ix_personal_id_tipo_personal ON dbo.personal (id_tipo_personal);
CREATE NONCLUSTERED INDEX ix_personal_id_grupo_laboral ON dbo.personal (id_grupo_laboral);
CREATE NONCLUSTERED INDEX ix_personal_id_departamento ON dbo.personal (id_departamento);
CREATE NONCLUSTERED INDEX ix_escolaridad_id_persona ON dbo.escolaridad (id_persona);
CREATE NONCLUSTERED INDEX ix_escolaridad_id_grado_academico ON dbo.escolaridad (id_grado_academico);
CREATE NONCLUSTERED INDEX ix_licencias_id_personal ON dbo.licencias (id_personal);
CREATE NONCLUSTERED INDEX ix_licencias_id_asignacion ON dbo.licencias (id_asignacion);
CREATE NONCLUSTERED INDEX ix_plazas_id_categoria ON dbo.plazas (id_categoria);
CREATE NONCLUSTERED INDEX ix_plazas_id_grupo_laboral ON dbo.plazas (id_grupo_laboral);
CREATE NONCLUSTERED INDEX ix_plazas_id_departamento ON dbo.plazas (id_departamento);
CREATE NONCLUSTERED INDEX ix_plazas_id_codigo_movimiento ON dbo.plazas (id_codigo_movimiento);
CREATE NONCLUSTERED INDEX ix_plazas_id_estado_plaza ON dbo.plazas (id_estado_plaza);
CREATE NONCLUSTERED INDEX ix_plazas_creado_por ON dbo.plazas (creado_por);
CREATE NONCLUSTERED INDEX ix_plazas_actualizado_por ON dbo.plazas (actualizado_por);
CREATE NONCLUSTERED INDEX ix_asignaciones_plaza_id_plaza ON dbo.asignaciones_plaza (id_plaza);
CREATE NONCLUSTERED INDEX ix_asignaciones_plaza_id_personal ON dbo.asignaciones_plaza (id_personal);
CREATE NONCLUSTERED INDEX ix_asignaciones_plaza_id_postulacion ON dbo.asignaciones_plaza (id_postulacion);
CREATE NONCLUSTERED INDEX ix_asignaciones_plaza_registrado_por ON dbo.asignaciones_plaza (registrado_por);
CREATE NONCLUSTERED INDEX ix_plazas_historial_id_plaza ON dbo.plazas_historial (id_plaza);
CREATE NONCLUSTERED INDEX ix_plazas_historial_id_usuario ON dbo.plazas_historial (id_usuario);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_personal ON dbo.movimientos_plaza (id_personal);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_asignacion ON dbo.movimientos_plaza (id_asignacion);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_postulacion ON dbo.movimientos_plaza (id_postulacion);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_plaza_anterior ON dbo.movimientos_plaza (id_plaza_anterior);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_plaza_nueva ON dbo.movimientos_plaza (id_plaza_nueva);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_categoria_anterior ON dbo.movimientos_plaza (id_categoria_anterior);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_id_categoria_nueva ON dbo.movimientos_plaza (id_categoria_nueva);
CREATE NONCLUSTERED INDEX ix_movimientos_plaza_registrado_por ON dbo.movimientos_plaza (registrado_por);
CREATE NONCLUSTERED INDEX ix_horarios_id_asignacion ON dbo.horarios (id_asignacion);
CREATE NONCLUSTERED INDEX ix_horarios_id_asignatura ON dbo.horarios (id_asignatura);
CREATE NONCLUSTERED INDEX ix_dictamenes_sfp_id_tipo_dictamen_sfp ON dbo.dictamenes_sfp (id_tipo_dictamen_sfp);
CREATE NONCLUSTERED INDEX ix_dictamenes_sfp_id_estatus_dictamen_sfp ON dbo.dictamenes_sfp (id_estatus_dictamen_sfp);
CREATE NONCLUSTERED INDEX ix_dictamenes_sfp_registrado_por ON dbo.dictamenes_sfp (registrado_por);
CREATE NONCLUSTERED INDEX ix_dictamen_sfp_plazas_id_plaza ON dbo.dictamen_sfp_plazas (id_plaza);
CREATE NONCLUSTERED INDEX ix_compatibilidades_empleo_id_personal ON dbo.compatibilidades_empleo (id_personal);
CREATE NONCLUSTERED INDEX ix_compatibilidades_empleo_id_asignacion ON dbo.compatibilidades_empleo (id_asignacion);
CREATE NONCLUSTERED INDEX ix_compatibilidades_empleo_id_analista ON dbo.compatibilidades_empleo (id_analista);
CREATE NONCLUSTERED INDEX ix_compatibilidades_empleo_registrado_por ON dbo.compatibilidades_empleo (registrado_por);
CREATE NONCLUSTERED INDEX ix_compatibilidad_respuestas_id_item ON dbo.compatibilidad_respuestas (id_item);
CREATE NONCLUSTERED INDEX ix_reglas_plazo_id_tipo_periodo ON dbo.reglas_plazo (id_tipo_periodo);
CREATE NONCLUSTERED INDEX ix_reglas_plazo_id_modalidad ON dbo.reglas_plazo (id_modalidad);
CREATE NONCLUSTERED INDEX ix_reglas_plazo_id_tipo_personal ON dbo.reglas_plazo (id_tipo_personal);
CREATE NONCLUSTERED INDEX ix_convocatorias_id_modalidad ON dbo.convocatorias (id_modalidad);
CREATE NONCLUSTERED INDEX ix_convocatorias_id_tipo_personal ON dbo.convocatorias (id_tipo_personal);
CREATE NONCLUSTERED INDEX ix_convocatorias_id_estado_convocatoria ON dbo.convocatorias (id_estado_convocatoria);
CREATE NONCLUSTERED INDEX ix_convocatorias_id_comision ON dbo.convocatorias (id_comision);
CREATE NONCLUSTERED INDEX ix_convocatorias_id_plantilla ON dbo.convocatorias (id_plantilla);
CREATE NONCLUSTERED INDEX ix_convocatorias_creada_por ON dbo.convocatorias (creada_por);
CREATE NONCLUSTERED INDEX ix_convocatorias_autorizada_por ON dbo.convocatorias (autorizada_por);
CREATE NONCLUSTERED INDEX ix_convocatoria_periodos_id_tipo_periodo ON dbo.convocatoria_periodos (id_tipo_periodo);
CREATE NONCLUSTERED INDEX ix_convocatoria_plazas_id_plaza ON dbo.convocatoria_plazas (id_plaza);
CREATE NONCLUSTERED INDEX ix_convocatoria_plazas_id_area_conocimiento ON dbo.convocatoria_plazas (id_area_conocimiento);
CREATE NONCLUSTERED INDEX ix_convocatoria_plazas_id_carrera ON dbo.convocatoria_plazas (id_carrera);
CREATE NONCLUSTERED INDEX ix_convocatoria_plaza_asignaturas_id_asignatura ON dbo.convocatoria_plaza_asignaturas (id_asignatura);
CREATE NONCLUSTERED INDEX ix_convocatoria_requisitos_id_requisito ON dbo.convocatoria_requisitos (id_requisito);
CREATE NONCLUSTERED INDEX ix_comisiones_dictaminadoras_id_departamento ON dbo.comisiones_dictaminadoras (id_departamento);
CREATE NONCLUSTERED INDEX ix_comision_integrantes_id_comision ON dbo.comision_integrantes (id_comision);
CREATE NONCLUSTERED INDEX ix_comision_integrantes_id_persona ON dbo.comision_integrantes (id_persona);
CREATE NONCLUSTERED INDEX ix_comision_integrantes_id_usuario ON dbo.comision_integrantes (id_usuario);
CREATE NONCLUSTERED INDEX ix_comision_integrantes_id_cargo_comision ON dbo.comision_integrantes (id_cargo_comision);
CREATE NONCLUSTERED INDEX ix_plantillas_documento_id_tipo_personal ON dbo.plantillas_documento (id_tipo_personal);
CREATE NONCLUSTERED INDEX ix_plantillas_documento_creada_por ON dbo.plantillas_documento (creada_por);
CREATE NONCLUSTERED INDEX ix_documentos_generados_id_plantilla ON dbo.documentos_generados (id_plantilla);
CREATE NONCLUSTERED INDEX ix_documentos_generados_id_convocatoria ON dbo.documentos_generados (id_convocatoria);
CREATE NONCLUSTERED INDEX ix_documentos_generados_id_plaza ON dbo.documentos_generados (id_plaza);
CREATE NONCLUSTERED INDEX ix_documentos_generados_id_personal ON dbo.documentos_generados (id_personal);
CREATE NONCLUSTERED INDEX ix_documentos_generados_id_asignacion ON dbo.documentos_generados (id_asignacion);
CREATE NONCLUSTERED INDEX ix_documentos_generados_generado_por ON dbo.documentos_generados (generado_por);
CREATE NONCLUSTERED INDEX ix_postulaciones_id_persona ON dbo.postulaciones (id_persona);
CREATE NONCLUSTERED INDEX ix_postulaciones_id_personal ON dbo.postulaciones (id_personal);
CREATE NONCLUSTERED INDEX ix_postulaciones_id_estatus_postulacion ON dbo.postulaciones (id_estatus_postulacion);
CREATE NONCLUSTERED INDEX ix_postulaciones_registrada_por ON dbo.postulaciones (registrada_por);
CREATE NONCLUSTERED INDEX ix_postulacion_procesos_id_tipo_proceso ON dbo.postulacion_procesos (id_tipo_proceso);
CREATE NONCLUSTERED INDEX ix_postulacion_procesos_id_categoria_solicitada ON dbo.postulacion_procesos (id_categoria_solicitada);
CREATE NONCLUSTERED INDEX ix_postulacion_documentos_id_postulacion ON dbo.postulacion_documentos (id_postulacion);
CREATE NONCLUSTERED INDEX ix_postulacion_documentos_id_tipo_documento ON dbo.postulacion_documentos (id_tipo_documento);
CREATE NONCLUSTERED INDEX ix_postulacion_documentos_id_motivo_rechazo ON dbo.postulacion_documentos (id_motivo_rechazo);
CREATE NONCLUSTERED INDEX ix_postulacion_documentos_revisado_por ON dbo.postulacion_documentos (revisado_por);
CREATE NONCLUSTERED INDEX ix_postulacion_documentos_cargado_por ON dbo.postulacion_documentos (cargado_por);
CREATE NONCLUSTERED INDEX ix_criterios_evaluacion_id_tipo_proceso ON dbo.criterios_evaluacion (id_tipo_proceso);
CREATE NONCLUSTERED INDEX ix_procesos_evaluacion_id_convocatoria ON dbo.procesos_evaluacion (id_convocatoria);
CREATE NONCLUSTERED INDEX ix_procesos_evaluacion_id_tipo_proceso ON dbo.procesos_evaluacion (id_tipo_proceso);
CREATE NONCLUSTERED INDEX ix_procesos_evaluacion_id_comision ON dbo.procesos_evaluacion (id_comision);
CREATE NONCLUSTERED INDEX ix_evaluaciones_id_postulacion ON dbo.evaluaciones (id_postulacion);
CREATE NONCLUSTERED INDEX ix_evaluaciones_id_evaluador ON dbo.evaluaciones (id_evaluador);
CREATE NONCLUSTERED INDEX ix_evaluacion_calificaciones_id_criterio ON dbo.evaluacion_calificaciones (id_criterio);
CREATE NONCLUSTERED INDEX ix_dictamenes_comision_id_postulacion ON dbo.dictamenes_comision (id_postulacion);
CREATE NONCLUSTERED INDEX ix_dictamenes_comision_id_proceso_evaluacion ON dbo.dictamenes_comision (id_proceso_evaluacion);
CREATE NONCLUSTERED INDEX ix_dictamenes_comision_id_dictamen_origen ON dbo.dictamenes_comision (id_dictamen_origen);
CREATE NONCLUSTERED INDEX ix_dictamenes_comision_emitido_por ON dbo.dictamenes_comision (emitido_por);
CREATE NONCLUSTERED INDEX ix_inconformidades_id_dictamen_preliminar ON dbo.inconformidades (id_dictamen_preliminar);
GO

/* ============================================================================
   DATOS INICIALES (catálogos y reglas)
   Los valores marcados "por confirmar" salen de contradicciones o dudas
   abiertas en la entrevista con el cliente; ajústalos cuando se aclaren.
   ============================================================================ */

-- Roles (actores del diagrama de casos de uso)
INSERT INTO dbo.roles (nombre, descripcion) VALUES
 (N'Administrador del sistema', N'Gestiona usuarios, roles, configuración, catálogos y tabulador'),
 (N'Recursos Humanos',          N'Opera inventario de plazas, personal, convocatorias, compatibilidades y documentos'),
 (N'Director',                  N'Consulta información de plazas, gestiona promoción y autoriza convocatorias'),
 (N'Comisión Dictaminadora',    N'Evalúa aspirantes y emite dictámenes'),
 (N'Docente',                   N'Consulta convocatorias y resultados; participa en procesos de selección'),
 (N'No Docente',                N'Consulta convocatorias y resultados; participa en procesos de selección');

-- Módulos del menú lateral
INSERT INTO dbo.modulos (clave, nombre, orden) VALUES
 ('INICIO',          N'Inicio',                    1),
 ('INVENTARIO',      N'Inventario de plazas',      2),
 ('CATALOGO',        N'Catálogo general',          3),
 ('PERSONAL',        N'Gestión de personal',       4),
 ('CONVOCATORIAS',   N'Convocatorias',             5),
 ('EVALUACIONES',    N'Evaluaciones (Comisión)',   6),
 ('DICTAMENES_SFP',  N'Dictámenes SFP',            7),
 ('COMPATIBILIDADES',N'Compatibilidades',          8),
 ('TABULADORES',     N'Tabuladores salariales',    9),
 ('USUARIOS',        N'Usuarios y roles',         10),
 ('CONFIGURACION',   N'Configuración',            11);

-- Matriz inicial de permisos (ver, crear, editar, eliminar, autorizar). Es una propuesta.
INSERT INTO dbo.rol_modulo_permisos (id_rol, id_modulo, puede_ver, puede_crear, puede_editar, puede_eliminar, puede_autorizar)
SELECT r.id_rol, m.id_modulo, v.ver, v.crear, v.editar, v.eliminar, v.autorizar
FROM (VALUES
 (N'Recursos Humanos','INICIO',1,0,0,0,0),
 (N'Recursos Humanos','INVENTARIO',1,1,1,1,0),
 (N'Recursos Humanos','CATALOGO',1,1,1,1,0),
 (N'Recursos Humanos','PERSONAL',1,1,1,1,0),
 (N'Recursos Humanos','CONVOCATORIAS',1,1,1,1,0),
 (N'Recursos Humanos','EVALUACIONES',1,0,0,0,0),
 (N'Recursos Humanos','DICTAMENES_SFP',1,1,1,1,0),
 (N'Recursos Humanos','COMPATIBILIDADES',1,1,1,1,0),
 (N'Recursos Humanos','TABULADORES',1,1,1,1,0),
 (N'Recursos Humanos','CONFIGURACION',1,1,1,0,0),
 (N'Administrador del sistema','INICIO',1,0,0,0,0),
 (N'Administrador del sistema','INVENTARIO',1,0,0,0,0),
 (N'Administrador del sistema','CATALOGO',1,1,1,1,0),
 (N'Administrador del sistema','PERSONAL',1,0,0,0,0),
 (N'Administrador del sistema','CONVOCATORIAS',1,0,0,0,0),
 (N'Administrador del sistema','EVALUACIONES',1,0,0,0,0),
 (N'Administrador del sistema','DICTAMENES_SFP',1,0,0,0,0),
 (N'Administrador del sistema','COMPATIBILIDADES',1,0,0,0,0),
 (N'Administrador del sistema','TABULADORES',1,1,1,1,0),
 (N'Administrador del sistema','USUARIOS',1,1,1,1,0),
 (N'Administrador del sistema','CONFIGURACION',1,1,1,1,0),
 (N'Director','INICIO',1,0,0,0,0),
 (N'Director','INVENTARIO',1,0,0,0,0),
 (N'Director','PERSONAL',1,0,0,0,0),
 (N'Director','CONVOCATORIAS',1,0,0,0,1),
 (N'Director','EVALUACIONES',1,0,0,0,0),
 (N'Director','TABULADORES',1,0,0,0,0),
 (N'Comisión Dictaminadora','INICIO',1,0,0,0,0),
 (N'Comisión Dictaminadora','CONVOCATORIAS',1,0,0,0,0),
 (N'Comisión Dictaminadora','EVALUACIONES',1,1,1,0,0),
 (N'Docente','INICIO',1,0,0,0,0),
 (N'Docente','CONVOCATORIAS',1,0,0,0,0),
 (N'No Docente','INICIO',1,0,0,0,0),
 (N'No Docente','CONVOCATORIAS',1,0,0,0,0)
) AS v(rol, modulo, ver, crear, editar, eliminar, autorizar)
JOIN dbo.roles   r ON r.nombre = v.rol
JOIN dbo.modulos m ON m.clave  = v.modulo;

-- Catálogos generales
INSERT INTO dbo.tipos_personal (nombre) VALUES ('Docente'), ('No Docente');

INSERT INTO dbo.grupos_laborales (id_tipo_personal, nombre)
SELECT t.id_tipo_personal, v.nombre
FROM (VALUES ('Docente','Docente'), ('No Docente','Administrativo'),
             ('No Docente','Servicios'), ('No Docente','Especialista')) AS v(tipo, nombre)
JOIN dbo.tipos_personal t ON t.nombre = v.tipo;

-- horas_referencia por confirmar (tiempo completo = 40 según la entrevista; 20 y 30 vienen de las pantallas)
-- tope_horas_adicionales por confirmar (la entrevista menciona 9 y 19 horas)
INSERT INTO dbo.tipos_jornada (nombre, horas_referencia, tope_horas_adicionales) VALUES
 ('Por horas', NULL, NULL),
 ('Medio tiempo', 20, NULL),
 ('Tres cuartos de tiempo', 30, NULL),
 ('Tiempo completo', 40, NULL);

INSERT INTO dbo.zonas_economicas (nombre) VALUES ('Zona II'), ('Zona III');

INSERT INTO dbo.conceptos_salariales (clave, descripcion, aplica_a) VALUES
 ('07', N'Sueldo base (concepto usado en convocatorias y oficios)', 'AMBOS'),
 ('ET', NULL, 'AMBOS'),
 ('39', NULL, 'DOCENTE'),
 ('CA', NULL, 'DOCENTE'),
 ('34', NULL, 'DOCENTE'),
 ('MB', NULL, 'NO_DOCENTE'),
 ('06', NULL, 'NO_DOCENTE');
-- La entrevista mencionó un concepto "LMB" que no aparece en el tabulador 2026: por confirmar.

INSERT INTO dbo.codigos_movimiento (codigo, nombre, descripcion) VALUES
 ('10', 'Base',        N'Nombramiento definitivo'),
 ('95', 'Provisional', N'Por confirmar: la convocatoria cerrada habla de "95 ilimitado"'),
 ('20', 'Temporal',    N'Plaza o nombramiento por tiempo determinado');

INSERT INTO dbo.estados_plaza (nombre, disponible_para_asignacion) VALUES
 ('Libre', 1), ('Ocupada', 0), (N'Licencia', 0), (N'En revisión', 0), (N'En convocatoria', 0);

-- Departamentos tomados de las pantallas; ajusta a los reales del Instituto
INSERT INTO dbo.departamentos (nombre, tipo) VALUES
 (N'Ciencias Básicas', 'ACADEMICO'),
 (N'Ciencias Económicas', 'ACADEMICO'),
 (N'Ingeniería', 'ACADEMICO'),
 (N'Sistemas y Computación', 'ACADEMICO'),
 (N'Servicios Administrativos', 'ADMINISTRATIVO'),
 (N'Servicios Escolares', 'ADMINISTRATIVO'),
 (N'Recursos Financieros', 'ADMINISTRATIVO'),
 (N'Recursos Humanos', 'ADMINISTRATIVO');

INSERT INTO dbo.areas_conocimiento (nombre) VALUES
 (N'Arte, Arquitectura y Diseño'),
 (N'Ciencias Biológicas y Agropecuarias'),
 (N'Ciencias de la Salud'),
 (N'Ciencias Económico-Administrativas'),
 (N'Ciencias Exactas e Ingenierías'),
 (N'Ciencias Sociales y Humanidades');

INSERT INTO dbo.grados_academicos (nombre, nivel) VALUES
 (N'Bachillerato / técnico', 1), (N'Licenciatura', 2), (N'Especialidad', 3),
 (N'Maestría', 4), (N'Doctorado', 5);

INSERT INTO dbo.tipos_documento (nombre, obligatorio) VALUES
 (N'Solicitud debidamente requisitada', 1),
 (N'Currículum Vitae', 1),
 (N'Título profesional', 0),
 (N'Cédula profesional', 0),
 (N'Comprobantes de experiencia profesional', 0),
 (N'Nombramiento / constancia de servicios', 0);

-- Ejemplos; el cliente mencionó un catálogo oficial de motivos (por confirmar)
INSERT INTO dbo.motivos_rechazo (descripcion) VALUES
 (N'Documento ilegible'), (N'Documento incompleto'), (N'Documento no vigente');

-- Dictámenes SFP
INSERT INTO dbo.tipos_dictamen_sfp (nombre) VALUES
 (N'Creación de plaza'), (N'Compactación'), (N'Reclasificación');
INSERT INTO dbo.estatus_dictamen_sfp (nombre) VALUES
 (N'Aprobado'), (N'En revisión'), (N'Observado');

-- Convocatorias
INSERT INTO dbo.modalidades_convocatoria (nombre) VALUES ('Abierta'), ('Cerrada');

INSERT INTO dbo.tipos_proceso (nombre, orden_prelacion) VALUES
 (N'Ingreso', NULL), (N'Promoción', 1), (N'Compactación', 2), (N'Regularización', 3);

INSERT INTO dbo.estados_convocatoria (nombre) VALUES
 ('Borrador'), (N'En autorización'), ('Autorizada'), ('Publicada'),
 (N'En dictaminación'), ('Cerrada'), ('Desierta'), ('Cancelada');

INSERT INTO dbo.tipos_periodo (clave, nombre, orden) VALUES
 ('VIGENCIA',               N'Periodo de vigencia de la convocatoria', 0),
 ('RECEPCION',              N'Publicación y recepción de la documentación', 1),
 ('PRUEBAS',                N'Presentación de las pruebas', 2),
 ('DICTAMINACION',          N'Proceso de dictaminación y entrega de dictámenes preliminares', 3),
 ('INCONFORMIDAD',          N'Periodo de inconformidad', 4),
 ('REVISION_INCONFORMIDAD', N'Revisión de inconformidades', 5),
 ('DICTAMEN_DEFINITIVO',    N'Fecha límite de entrega del dictamen definitivo', 6);

-- Reglas de plazos del personal docente (formatos de convocatoria 2026).
-- Las del personal no docente quedan pendientes hasta recibir el reglamento.
INSERT INTO dbo.reglas_plazo (id_tipo_periodo, id_modalidad, id_tipo_personal, dias_min, dias_max, tipo_dia, modificable, fundamento)
SELECT tp.id_tipo_periodo, NULL, t.id_tipo_personal, v.dmin, v.dmax, v.tipo_dia, 0, v.fundamento
FROM (VALUES
 ('VIGENCIA',               60, 60, 'NATURAL', N'60 días naturales a partir de la publicación'),
 ('RECEPCION',              10, 10, 'HABIL',   N'Publicación y recepción de documentación: 10 días hábiles'),
 ('DICTAMINACION',          15, 30, 'NATURAL', N'Mínimo 15 y máximo 30 días naturales al concluir la entrega de documentos'),
 ('INCONFORMIDAD',          10, 10, 'NATURAL', N'10 días naturales posteriores a la entrega de dictámenes preliminares'),
 ('REVISION_INCONFORMIDAD', 10, 10, 'NATURAL', N'10 días naturales para ratificar o rectificar y emitir el dictamen definitivo')
) AS v(clave, dmin, dmax, tipo_dia, fundamento)
JOIN dbo.tipos_periodo   tp ON tp.clave  = v.clave
JOIN dbo.tipos_personal  t  ON t.nombre  = 'Docente';

INSERT INTO dbo.cargos_comision (nombre, cantidad_requerida) VALUES
 (N'Representante del TecNM', 1),
 (N'Representante de la Dirección', 2),
 (N'Docente elegido por el personal', 2);

INSERT INTO dbo.estatus_postulacion (nombre) VALUES
 ('Recibida'), (N'En revisión'), ('Admitida'), ('No admitida'),
 ('Ganadora'), (N'No promovida'), (N'Desistió');

-- Calculadora de promoción (pantalla de Evaluaciones)
INSERT INTO dbo.criterios_evaluacion (id_tipo_proceso, nombre, ponderacion, orden)
SELECT tp.id_tipo_proceso, v.nombre, v.pond, v.orden
FROM (VALUES (N'Conocimientos', 30.00, 1), (N'Aptitud', 50.00, 2),
             (N'Disciplina', 10.00, 3), (N'Puntualidad', 10.00, 4)) AS v(nombre, pond, orden)
JOIN dbo.tipos_proceso tp ON tp.nombre = N'Promoción';

-- Lista checable del formato de compatibilidad de empleos
INSERT INTO dbo.compatibilidad_items (codigo, seccion, texto, orden) VALUES
 ('I.1',   N'I. Se hace constar que', N'Se cuenta con la descripción y perfil del puesto que el solicitante ocupa actualmente.', 1),
 ('I.2',   N'I. Se hace constar que', N'Se cuenta con la descripción y perfil del puesto que se pretende ocupar.', 2),
 ('II.a',  N'II. Funciones a desarrollar', N'¿Son excluyentes entre sí?', 3),
 ('II.b',  N'II. Funciones a desarrollar', N'¿Implican o pudieran originar conflicto de intereses?', 4),
 ('III.a', N'III. Posibilidad de desempeñar los puestos', N'El horario y jornada de trabajo que a cada puesto corresponde.', 5),
 ('III.b', N'III. Posibilidad de desempeñar los puestos', N'Las particularidades, características, exigencias y condiciones de los puestos de que se trate.', 6),
 ('III.c', N'III. Posibilidad de desempeñar los puestos', N'La ubicación de los centros de trabajo y del domicilio del servidor público.', 7),
 ('III.d', N'III. Posibilidad de desempeñar los puestos', N'¿El servidor público manifestó expresamente no contar con licencia (con o sin goce de sueldo)?', 8),
 ('III.e', N'III. Posibilidad de desempeñar los puestos', N'¿Existe prohibición legal o contractual para emitir la compatibilidad?', 9),
 ('III.f1',N'III. Posibilidad de desempeñar los puestos', N'¿La remuneración es mayor a la establecida para el Presidente de la República en el presupuesto correspondiente?', 10),
 ('III.f2',N'III. Posibilidad de desempeñar los puestos', N'¿La remuneración es igual o mayor que su superior jerárquico?', 11),
 ('III.g', N'III. Posibilidad de desempeñar los puestos', N'¿Se trata de un trabajo técnico calificado o de alta especialización?', 12),
 ('III.h', N'III. Posibilidad de desempeñar los puestos', N'Número de horas en actividades docentes (frente a grupo o directivas/supervisión), horarios asignados y lugares.', 13);

-- Parámetros del sistema
INSERT INTO dbo.configuracion (clave, valor, descripcion) VALUES
 ('institucion',                 N'Instituto Tecnológico de Chetumal', N'Nombre de la institución'),
 ('zona_convocatorias',          N'Zona III', N'Zona económica usada en convocatorias y oficios (entrevista)'),
 ('concepto_convocatorias',      N'07',       N'Concepto salarial usado en convocatorias y oficios (entrevista)'),
 ('tope_horas_por_plaza',        N'40',       N'Horas máximas por plaza (pantalla de registro de plaza)'),
 ('tope_horas_por_persona',      NULL,        N'POR CONFIRMAR: tope estricto de horas acumuladas por persona'),
 ('edad_candidato_jubilacion',   N'60',       N'Edad desde la cual se lista como candidato a jubilación'),
 ('doc_tamano_max_mb',           NULL,        N'POR CONFIRMAR: tamaño máximo de los documentos digitalizados'),
 ('dominio_correo_institucional',NULL,        N'POR CONFIRMAR: dominio permitido en el registro de usuarios');

-- Calendario institucional 2026 (días festivos oficiales); agrega recesos propios del Instituto
INSERT INTO dbo.dias_inhabiles (fecha, descripcion, tipo) VALUES
 ('2026-01-01', N'Año Nuevo', 'FESTIVO'),
 ('2026-02-02', N'Día de la Constitución', 'FESTIVO'),
 ('2026-03-16', N'Natalicio de Benito Juárez', 'FESTIVO'),
 ('2026-05-01', N'Día del Trabajo', 'FESTIVO'),
 ('2026-09-16', N'Día de la Independencia', 'FESTIVO'),
 ('2026-11-16', N'Día de la Revolución', 'FESTIVO'),
 ('2026-12-25', N'Navidad', 'FESTIVO');

GO

/* ============================================================================
   VISTAS, FUNCIÓN, PROCEDIMIENTOS Y TRIGGER
   (CREATE OR ALTER requiere SQL Server 2016 SP1 o superior)
   ============================================================================ */

-- Inventario de plazas con titular actual (pantallas "Panel de Plazas" e "Inventario General")
CREATE OR ALTER VIEW dbo.vw_inventario_plazas AS
SELECT
    p.id_plaza,
    p.clave_presupuestal,
    c.clave               AS clave_categoria,
    c.descripcion         AS categoria,
    tp.nombre             AS grupo,
    gl.nombre             AS grupo_laboral,
    p.horas,
    cm.codigo             AS codigo_movimiento,
    cm.nombre             AS condicion_movimiento,
    ep.nombre             AS estatus,
    d.nombre              AS departamento,
    ap.id_asignacion,
    ap.id_personal,
    NULLIF(LTRIM(RTRIM(CONCAT(per.titulo_abrev, N' ', per.nombres, N' ',
           per.apellido_paterno, N' ', per.apellido_materno))), N'') AS titular_actual,
    ap.tipo_asignacion,
    ap.fecha_inicio,
    ap.fecha_fin,
    p.actualizado_en
FROM dbo.plazas p
JOIN dbo.categorias         c   ON c.id_categoria         = p.id_categoria
JOIN dbo.tipos_personal     tp  ON tp.id_tipo_personal    = c.id_tipo_personal
JOIN dbo.codigos_movimiento cm  ON cm.id_codigo_movimiento = p.id_codigo_movimiento
JOIN dbo.estados_plaza      ep  ON ep.id_estado_plaza     = p.id_estado_plaza
LEFT JOIN dbo.grupos_laborales gl ON gl.id_grupo_laboral  = p.id_grupo_laboral
LEFT JOIN dbo.departamentos d   ON d.id_departamento      = p.id_departamento
LEFT JOIN dbo.asignaciones_plaza ap ON ap.id_plaza = p.id_plaza AND ap.estatus = 'VIGENTE'
LEFT JOIN dbo.personal      pe  ON pe.id_personal         = ap.id_personal
LEFT JOIN dbo.personas      per ON per.id_persona         = pe.id_persona
WHERE p.activo = 1;
GO

-- Plazas libres ("dame las plazas que no tienen dueño")
CREATE OR ALTER VIEW dbo.vw_plazas_libres AS
SELECT * FROM dbo.vw_inventario_plazas WHERE estatus = N'Libre';
GO

-- Plazas ocupadas por tiempo determinado, con inicio y fin
CREATE OR ALTER VIEW dbo.vw_plazas_temporales_vigentes AS
SELECT * FROM dbo.vw_inventario_plazas
WHERE tipo_asignacion = 'TEMPORAL';
GO

-- Candidatos a jubilación (edad >= parámetro "edad_candidato_jubilacion"); filtra por horas en la consulta
CREATE OR ALTER VIEW dbo.vw_candidatos_jubilacion AS
SELECT
    ap.id_asignacion, pl.id_plaza, pl.clave_presupuestal, pl.horas,
    pe.id_personal, per.rfc, per.curp,
    LTRIM(RTRIM(CONCAT(per.nombres, N' ', per.apellido_paterno, N' ', per.apellido_materno))) AS nombre,
    per.fecha_nacimiento, x.edad
FROM dbo.asignaciones_plaza ap
JOIN dbo.plazas   pl  ON pl.id_plaza    = ap.id_plaza
JOIN dbo.personal pe  ON pe.id_personal = ap.id_personal
JOIN dbo.personas per ON per.id_persona = pe.id_persona
CROSS APPLY (
    SELECT DATEDIFF(YEAR, per.fecha_nacimiento, CAST(SYSDATETIME() AS DATE))
         - CASE WHEN DATEADD(YEAR, DATEDIFF(YEAR, per.fecha_nacimiento, CAST(SYSDATETIME() AS DATE)), per.fecha_nacimiento)
                     > CAST(SYSDATETIME() AS DATE) THEN 1 ELSE 0 END AS edad
) x
WHERE ap.estatus = 'VIGENTE'
  AND per.fecha_nacimiento IS NOT NULL
  AND x.edad >= COALESCE((SELECT TRY_CAST(valor AS INT) FROM dbo.configuracion
                          WHERE clave = 'edad_candidato_jubilacion'), 60);
GO

-- Tabulador por zona: sueldo base (07), compensación (demás conceptos) y percepción total
CREATE OR ALTER VIEW dbo.vw_tabulador_zona AS
SELECT
    v.anio, z.nombre AS zona, c.clave, c.descripcion AS categoria, c.nivel, n.estatus,
    SUM(CASE WHEN co.clave = '07' THEN i.importe ELSE 0 END) AS sueldo_base,
    SUM(CASE WHEN co.clave <> '07' THEN i.importe ELSE 0 END) AS compensacion,
    SUM(i.importe) AS percepcion_total
FROM dbo.tabulador_niveles n
JOIN dbo.tabulador_versiones v ON v.id_tabulador_version = n.id_tabulador_version
JOIN dbo.zonas_economicas    z ON z.id_zona              = n.id_zona
JOIN dbo.categorias          c ON c.id_categoria         = n.id_categoria
JOIN dbo.tabulador_importes  i ON i.id_tabulador_nivel   = n.id_tabulador_nivel
JOIN dbo.conceptos_salariales co ON co.id_concepto       = i.id_concepto
GROUP BY v.anio, z.nombre, c.clave, c.descripcion, c.nivel, n.estatus;
GO

-- Sueldo mensual de cada plaza con la zona configurada (convocatorias: concepto 07;
-- compatibilidad: suma de todos los conceptos). Las categorías por hora se multiplican por las horas.
CREATE OR ALTER VIEW dbo.vw_sueldo_plaza AS
SELECT
    pl.id_plaza, pl.clave_presupuestal, c.clave AS clave_categoria, pl.horas, t.zona, t.anio,
    CASE WHEN c.tipo_pago = 'POR_HORA' THEN t.sueldo_base      * pl.horas ELSE t.sueldo_base      END AS sueldo_mensual_concepto_07,
    CASE WHEN c.tipo_pago = 'POR_HORA' THEN t.percepcion_total * pl.horas ELSE t.percepcion_total END AS percepcion_total_mensual
FROM dbo.plazas pl
JOIN dbo.categorias c ON c.id_categoria = pl.id_categoria
JOIN dbo.vw_tabulador_zona t ON t.clave = c.clave AND t.estatus = 'VIGENTE'
JOIN dbo.tabulador_versiones v ON v.anio = t.anio AND v.vigente = 1
WHERE t.zona = (SELECT valor FROM dbo.configuracion WHERE clave = 'zona_convocatorias');
GO

-- Horas acumuladas por persona y alerta de tope (parámetro "tope_horas_por_persona")
CREATE OR ALTER VIEW dbo.vw_horas_por_personal AS
SELECT
    pe.id_personal,
    LTRIM(RTRIM(CONCAT(per.nombres, N' ', per.apellido_paterno, N' ', per.apellido_materno))) AS nombre,
    COUNT(*)       AS plazas_vigentes,
    SUM(pl.horas)  AS horas_totales,
    t.tope         AS tope_horas,
    CASE WHEN t.tope IS NOT NULL AND SUM(pl.horas) > t.tope THEN 1 ELSE 0 END AS excede_tope
FROM dbo.asignaciones_plaza ap
JOIN dbo.plazas   pl  ON pl.id_plaza    = ap.id_plaza
JOIN dbo.personal pe  ON pe.id_personal = ap.id_personal
JOIN dbo.personas per ON per.id_persona = pe.id_persona
CROSS APPLY (SELECT TRY_CAST(valor AS INT) AS tope FROM dbo.configuracion
             WHERE clave = 'tope_horas_por_persona') t
WHERE ap.estatus = 'VIGENTE'
GROUP BY pe.id_personal, per.nombres, per.apellido_paterno, per.apellido_materno, t.tope;
GO

-- Choques de horario entre las plazas vigentes de una misma persona
CREATE OR ALTER VIEW dbo.vw_choques_horario AS
SELECT
    a1.id_personal, h1.dia_semana,
    h1.id_horario AS id_horario_1, a1.id_plaza AS id_plaza_1, h1.hora_inicio AS inicio_1, h1.hora_fin AS fin_1,
    h2.id_horario AS id_horario_2, a2.id_plaza AS id_plaza_2, h2.hora_inicio AS inicio_2, h2.hora_fin AS fin_2
FROM dbo.horarios h1
JOIN dbo.asignaciones_plaza a1 ON a1.id_asignacion = h1.id_asignacion AND a1.estatus = 'VIGENTE'
JOIN dbo.horarios h2           ON h2.id_horario > h1.id_horario AND h2.dia_semana = h1.dia_semana
JOIN dbo.asignaciones_plaza a2 ON a2.id_asignacion = h2.id_asignacion AND a2.estatus = 'VIGENTE'
                               AND a2.id_personal = a1.id_personal
WHERE h1.hora_inicio < h2.hora_fin AND h2.hora_inicio < h1.hora_fin;
GO

-- Resultados de convocatoria (para docentes, no docentes y Dirección)
CREATE OR ALTER VIEW dbo.vw_resultados_convocatoria AS
SELECT
    c.id_convocatoria, c.folio, cp.id_convocatoria_plaza, pl.clave_presupuestal,
    po.id_postulacion,
    LTRIM(RTRIM(CONCAT(per.nombres, N' ', per.apellido_paterno, N' ', per.apellido_materno))) AS aspirante,
    ep.nombre AS estatus_postulacion,
    ev.calificacion_final,
    dc.resultado AS dictamen_definitivo,
    dc.fecha_emision AS fecha_dictamen
FROM dbo.convocatorias c
JOIN dbo.convocatoria_plazas cp ON cp.id_convocatoria = c.id_convocatoria
JOIN dbo.plazas              pl ON pl.id_plaza = cp.id_plaza
JOIN dbo.postulaciones       po ON po.id_convocatoria_plaza = cp.id_convocatoria_plaza
JOIN dbo.personas           per ON per.id_persona = po.id_persona
JOIN dbo.estatus_postulacion ep ON ep.id_estatus_postulacion = po.id_estatus_postulacion
LEFT JOIN dbo.evaluaciones   ev ON ev.id_postulacion = po.id_postulacion
LEFT JOIN dbo.dictamenes_comision dc ON dc.id_postulacion = po.id_postulacion AND dc.tipo = 'DEFINITIVO';
GO

-- Tarjetas del tablero principal
CREATE OR ALTER VIEW dbo.vw_resumen_tablero AS
SELECT
    (SELECT COUNT(*) FROM dbo.plazas WHERE activo = 1) AS total_plazas,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'Ocupada')  AS plazas_ocupadas,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'Libre')    AS plazas_libres,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'Licencia') AS plazas_en_licencia,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'En revisión') AS plazas_en_revision,
    (SELECT COUNT(*) FROM dbo.convocatorias c JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria
      WHERE e.nombre IN (N'Publicada', N'En dictaminación')) AS convocatorias_activas,
    (SELECT COUNT(*) FROM dbo.compatibilidades_empleo WHERE estatus = 'EN_REVISION') AS compatibilidades_en_revision;
GO

/* ----------------------------------------------------------------------------
   Suma n días hábiles (lunes a viernes, sin días de dbo.dias_inhabiles)
   ---------------------------------------------------------------------------- */
CREATE OR ALTER FUNCTION dbo.fn_sumar_dias_habiles (@fecha DATE, @dias INT)
RETURNS DATE
AS
BEGIN
    DECLARE @f DATE = @fecha;
    DECLARE @n INT = 0;
    WHILE @n < @dias
    BEGIN
        SET @f = DATEADD(DAY, 1, @f);
        -- 1900-01-01 fue lunes: residuo 0 a 4 = lunes a viernes (no depende de DATEFIRST)
        IF (DATEDIFF(DAY, '19000101', @f) % 7) < 5
           AND NOT EXISTS (SELECT 1 FROM dbo.dias_inhabiles WHERE fecha = @f)
            SET @n += 1;
    END;
    RETURN @f;
END;
GO

/* ----------------------------------------------------------------------------
   Calcula los periodos de una convocatoria a partir de la fecha de publicación.
   - Usa dbo.reglas_plazo (reglamento como datos).
   - Supuesto: el día de publicación cuenta como día 1 (por confirmar con el cliente).
   - La dictaminación usa el mínimo de la regla (15) salvo que se indique @dias_dictaminacion.
   - Falla si el dictamen definitivo rebasa la vigencia (60 días naturales).
   Uso: EXEC dbo.sp_calcular_periodos_convocatoria @id_convocatoria = 1, @fecha_publicacion = '2026-11-02';
   ---------------------------------------------------------------------------- */
CREATE OR ALTER PROCEDURE dbo.sp_calcular_periodos_convocatoria
    @id_convocatoria    INT,
    @fecha_publicacion  DATE,
    @dias_dictaminacion INT = NULL
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @id_modalidad INT, @id_tipo_personal INT;
    SELECT @id_modalidad = id_modalidad, @id_tipo_personal = id_tipo_personal
    FROM dbo.convocatorias WHERE id_convocatoria = @id_convocatoria;

    IF @id_modalidad IS NULL
        THROW 50001, N'La convocatoria no existe.', 1;

    DECLARE @reglas TABLE (
        clave VARCHAR(30), id_tipo_periodo INT, dias INT,
        dias_min INT, dias_max INT, tipo_dia VARCHAR(7), orden TINYINT);

    -- Regla más específica primero (modalidad y tipo de personal propios antes que las generales)
    INSERT INTO @reglas (clave, id_tipo_periodo, dias, dias_min, dias_max, tipo_dia, orden)
    SELECT tp.clave, tp.id_tipo_periodo, r.dias_min, r.dias_min, r.dias_max, r.tipo_dia, tp.orden
    FROM dbo.tipos_periodo tp
    CROSS APPLY (
        SELECT TOP (1) rp.dias_min, rp.dias_max, rp.tipo_dia
        FROM dbo.reglas_plazo rp
        WHERE rp.id_tipo_periodo = tp.id_tipo_periodo
          AND rp.vigente = 1
          AND (rp.id_modalidad    IS NULL OR rp.id_modalidad    = @id_modalidad)
          AND (rp.id_tipo_personal IS NULL OR rp.id_tipo_personal = @id_tipo_personal)
        ORDER BY (CASE WHEN rp.id_modalidad IS NULL THEN 1 ELSE 0 END)
               + (CASE WHEN rp.id_tipo_personal IS NULL THEN 1 ELSE 0 END)
    ) r;

    IF NOT EXISTS (SELECT 1 FROM @reglas WHERE clave = 'RECEPCION')
        THROW 50002, N'No hay reglas de plazo vigentes para este tipo de convocatoria.', 1;

    IF @dias_dictaminacion IS NOT NULL
    BEGIN
        IF EXISTS (SELECT 1 FROM @reglas
                   WHERE clave = 'DICTAMINACION'
                     AND @dias_dictaminacion NOT BETWEEN dias_min AND dias_max)
            THROW 50003, N'Los días de dictaminación están fuera del rango permitido.', 1;
        UPDATE @reglas SET dias = @dias_dictaminacion WHERE clave = 'DICTAMINACION';
    END;

    DECLARE @inicio DATE, @fin DATE, @prev_fin DATE = NULL, @vig_fin DATE = NULL;
    DECLARE @clave VARCHAR(30), @id_tp INT, @dias INT, @tipo_dia VARCHAR(7);

    BEGIN TRANSACTION;

    DELETE FROM dbo.convocatoria_periodos
    WHERE id_convocatoria = @id_convocatoria AND calculado = 1;

    -- Vigencia: corre en paralelo desde la publicación
    SELECT @id_tp = id_tipo_periodo, @dias = dias FROM @reglas WHERE clave = 'VIGENCIA';
    IF @id_tp IS NOT NULL
    BEGIN
        SET @vig_fin = DATEADD(DAY, @dias - 1, @fecha_publicacion);
        INSERT INTO dbo.convocatoria_periodos (id_convocatoria, id_tipo_periodo, fecha_inicio, fecha_fin, calculado)
        VALUES (@id_convocatoria, @id_tp, @fecha_publicacion, @vig_fin, 1);
    END;

    -- Etapas consecutivas (recepción, dictaminación, inconformidad, revisión)
    DECLARE cur CURSOR LOCAL FAST_FORWARD FOR
        SELECT clave, id_tipo_periodo, dias, tipo_dia
        FROM @reglas WHERE clave <> 'VIGENCIA' ORDER BY orden;
    OPEN cur;
    FETCH NEXT FROM cur INTO @clave, @id_tp, @dias, @tipo_dia;
    WHILE @@FETCH_STATUS = 0
    BEGIN
        SET @inicio = CASE WHEN @prev_fin IS NULL THEN @fecha_publicacion ELSE DATEADD(DAY, 1, @prev_fin) END;
        IF @tipo_dia = 'HABIL'
        BEGIN
            SET @inicio = dbo.fn_sumar_dias_habiles(DATEADD(DAY, -1, @inicio), 1);  -- primer día hábil desde @inicio
            SET @fin    = dbo.fn_sumar_dias_habiles(@inicio, @dias - 1);
        END
        ELSE
            SET @fin = DATEADD(DAY, @dias - 1, @inicio);

        INSERT INTO dbo.convocatoria_periodos (id_convocatoria, id_tipo_periodo, fecha_inicio, fecha_fin, calculado)
        VALUES (@id_convocatoria, @id_tp, @inicio, @fin, 1);

        SET @prev_fin = @fin;
        FETCH NEXT FROM cur INTO @clave, @id_tp, @dias, @tipo_dia;
    END;
    CLOSE cur;
    DEALLOCATE cur;

    -- Fecha límite del dictamen definitivo = fin de la última etapa
    SELECT @id_tp = id_tipo_periodo FROM dbo.tipos_periodo WHERE clave = 'DICTAMEN_DEFINITIVO';
    IF @id_tp IS NOT NULL AND @prev_fin IS NOT NULL
        INSERT INTO dbo.convocatoria_periodos (id_convocatoria, id_tipo_periodo, fecha_inicio, fecha_fin, calculado)
        VALUES (@id_convocatoria, @id_tp, @prev_fin, @prev_fin, 1);

    IF @vig_fin IS NOT NULL AND @prev_fin > @vig_fin
    BEGIN
        ROLLBACK TRANSACTION;
        THROW 50004, N'Los plazos calculados rebasan la vigencia de 60 días naturales; reduce los días de dictaminación.', 1;
    END;

    UPDATE dbo.convocatorias SET fecha_publicacion = @fecha_publicacion
    WHERE id_convocatoria = @id_convocatoria;

    COMMIT TRANSACTION;

    SELECT tp.clave, tp.nombre, cp.fecha_inicio, cp.fecha_fin
    FROM dbo.convocatoria_periodos cp
    JOIN dbo.tipos_periodo tp ON tp.id_tipo_periodo = cp.id_tipo_periodo
    WHERE cp.id_convocatoria = @id_convocatoria
    ORDER BY tp.orden;
END;
GO

/* ----------------------------------------------------------------------------
   Libera automáticamente las plazas temporales vencidas (programar con SQL Server Agent, una vez al día)
   ---------------------------------------------------------------------------- */
CREATE OR ALTER PROCEDURE dbo.sp_liberar_plazas_vencidas
    @fecha DATE = NULL
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @fecha IS NULL SET @fecha = CAST(SYSDATETIME() AS DATE);

    DECLARE @id_libre INT = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Libre');
    DECLARE @vencidas TABLE (id_asignacion INT, id_plaza INT, id_personal INT);

    BEGIN TRANSACTION;

    UPDATE dbo.asignaciones_plaza
       SET estatus = 'FINALIZADA',
           motivo_fin = N'Vencimiento automático de la asignación temporal'
    OUTPUT inserted.id_asignacion, inserted.id_plaza, inserted.id_personal INTO @vencidas
     WHERE tipo_asignacion = 'TEMPORAL' AND estatus = 'VIGENTE' AND fecha_fin < @fecha;

    UPDATE p
       SET id_estado_plaza = @id_libre, actualizado_en = SYSDATETIME()
      FROM dbo.plazas p
      JOIN @vencidas v ON v.id_plaza = p.id_plaza;

    UPDATE pe
       SET estatus_laboral = 'SIN_ASIGNAR'
      FROM dbo.personal pe
      JOIN @vencidas v ON v.id_personal = pe.id_personal
     WHERE NOT EXISTS (SELECT 1 FROM dbo.asignaciones_plaza a
                       WHERE a.id_personal = pe.id_personal AND a.estatus = 'VIGENTE');

    INSERT INTO dbo.plazas_historial (id_plaza, tipo_cambio, comentario)
    SELECT id_plaza, 'LIBERACION_AUTOMATICA', N'Plaza liberada al vencer la asignación temporal'
    FROM @vencidas;

    COMMIT TRANSACTION;

    SELECT COUNT(*) AS plazas_liberadas FROM @vencidas;
END;
GO

/* ----------------------------------------------------------------------------
   Calificación final = suma de (calificación x ponderación / 100) de cada criterio
   ---------------------------------------------------------------------------- */
CREATE OR ALTER PROCEDURE dbo.sp_calcular_calificacion_evaluacion
    @id_evaluacion INT
AS
BEGIN
    SET NOCOUNT ON;

    UPDATE e
       SET calificacion_final = x.total
      FROM dbo.evaluaciones e
     CROSS APPLY (
        SELECT ROUND(SUM(ec.calificacion * c.ponderacion / 100.0), 2) AS total
        FROM dbo.evaluacion_calificaciones ec
        JOIN dbo.criterios_evaluacion c ON c.id_criterio = ec.id_criterio
        WHERE ec.id_evaluacion = e.id_evaluacion
     ) x
     WHERE e.id_evaluacion = @id_evaluacion;

    SELECT id_evaluacion, calificacion_final FROM dbo.evaluaciones WHERE id_evaluacion = @id_evaluacion;
END;
GO

/* ----------------------------------------------------------------------------
   Máximo 3 asignaturas por plaza convocada
   ---------------------------------------------------------------------------- */
CREATE OR ALTER TRIGGER dbo.trg_max_3_asignaturas
ON dbo.convocatoria_plaza_asignaturas
AFTER INSERT
AS
BEGIN
    SET NOCOUNT ON;
    IF EXISTS (
        SELECT 1
        FROM dbo.convocatoria_plaza_asignaturas a
        JOIN inserted i ON i.id_convocatoria_plaza = a.id_convocatoria_plaza
        GROUP BY a.id_convocatoria_plaza
        HAVING COUNT(*) > 3
    )
    BEGIN
        ROLLBACK TRANSACTION;
        THROW 50010, N'Una plaza de convocatoria admite máximo 3 asignaturas.', 1;
    END;
END;
GO

/* ============================================================================
   5. CONSULTAS DE EJEMPLO (los reportes que pidió el cliente)
   ============================================================================ */
/*
-- Plazas libres (sin titular)
SELECT * FROM dbo.vw_plazas_libres;

-- Plazas ocupadas por tiempo determinado, con inicio y fin
SELECT clave_presupuestal, titular_actual, fecha_inicio, fecha_fin FROM dbo.vw_plazas_temporales_vigentes;

-- Reporte de plazas de 40 horas con personal de 60 años o más (candidatos a jubilación)
SELECT * FROM dbo.vw_candidatos_jubilacion WHERE horas = 40;

-- Tarjetas del tablero principal
SELECT * FROM dbo.vw_resumen_tablero;

-- Sueldo mensual (concepto 07) y percepción total de cada plaza, zona configurada
SELECT * FROM dbo.vw_sueldo_plaza;

-- Alertas: choques de horario y exceso de horas
SELECT * FROM dbo.vw_choques_horario;
SELECT * FROM dbo.vw_horas_por_personal WHERE excede_tope = 1;

-- Calcular las fechas de una convocatoria publicada mañana
EXEC dbo.sp_calcular_periodos_convocatoria @id_convocatoria = 1, @fecha_publicacion = '2026-11-02';

-- Liberar plazas temporales vencidas (programar diario con SQL Server Agent)
EXEC dbo.sp_liberar_plazas_vencidas;
*/
