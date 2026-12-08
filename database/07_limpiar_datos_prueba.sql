/* =====================================================================
   LIMPIEZA TOTAL DE DATOS DE PRUEBA  (v1.4)
   BORRA: plazas, asignaciones, personal y personas, dictámenes SFP, avisos,
          y su historial. Reinicia los consecutivos para empezar desde 1.
   NO BORRA: catálogos, tabulador 2026, reglas, usuarios ni roles.
   ⚠ Es irreversible. Ejecútalo solo cuando quieras dejar el sistema vacío
     para cargar información real.
   ===================================================================== */
USE ControlPlazas;
GO
BEGIN TRANSACTION;

-- Primero lo que depende de plazas / personal (el orden evita errores de llaves foráneas)
DELETE FROM dbo.horarios;
DELETE FROM dbo.licencias;
DELETE FROM dbo.movimientos_plaza;
DELETE FROM dbo.compatibilidad_respuestas;
DELETE FROM dbo.compatibilidades_empleo;
DELETE FROM dbo.documentos_generados;
DELETE FROM dbo.dictamen_sfp_plazas;
DELETE FROM dbo.dictamenes_sfp;
DELETE FROM dbo.asignaciones_plaza;
DELETE FROM dbo.plazas_historial;
DELETE FROM dbo.notificaciones;
DELETE FROM dbo.plazas;

-- Personas y personal (los usuarios del sistema se conservan; se desligan de la persona)
UPDATE dbo.usuarios SET id_persona = NULL WHERE id_persona IS NOT NULL;
DELETE FROM dbo.comision_integrantes;
DELETE FROM dbo.escolaridad;
DELETE FROM dbo.personal;
DELETE FROM dbo.personas;

-- Bitácora: se borran solo los movimientos de los datos eliminados (los accesos se conservan)
DELETE FROM dbo.bitacora WHERE tabla_afectada IN ('plazas', 'personas', 'dictamenes_sfp', 'plazas_importadas')
   OR accion LIKE 'IMPORTAR%';
COMMIT TRANSACTION;
GO

-- Reinicia los consecutivos (id) para que lo real empiece desde 1
DBCC CHECKIDENT ('dbo.plazas', RESEED, 0);
DBCC CHECKIDENT ('dbo.asignaciones_plaza', RESEED, 0);
DBCC CHECKIDENT ('dbo.plazas_historial', RESEED, 0);
DBCC CHECKIDENT ('dbo.personas', RESEED, 0);
DBCC CHECKIDENT ('dbo.personal', RESEED, 0);
DBCC CHECKIDENT ('dbo.dictamenes_sfp', RESEED, 0);
DBCC CHECKIDENT ('dbo.notificaciones', RESEED, 0);
GO
SELECT (SELECT COUNT(*) FROM dbo.plazas) AS plazas, (SELECT COUNT(*) FROM dbo.personal) AS personal,
       (SELECT COUNT(*) FROM dbo.dictamenes_sfp) AS dictamenes, (SELECT COUNT(*) FROM dbo.usuarios) AS usuarios_conservados;
GO
