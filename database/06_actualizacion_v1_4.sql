/* v1.4: el total de plazas del tablero ya no cuenta las plazas dadas de baja. Ejecutar sobre ControlPlazas. */
USE ControlPlazas;
GO
CREATE OR ALTER VIEW dbo.vw_resumen_tablero AS
SELECT
    -- Total y desglose: solo plazas activas y que no estén dadas de baja
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre <> N'Cancelada')                                    AS total_plazas,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'Ocupada')                                       AS plazas_ocupadas,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'Libre')                                         AS plazas_libres,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'Licencia')                                      AS plazas_en_licencia,
    (SELECT COUNT(*) FROM dbo.plazas p JOIN dbo.estados_plaza e ON e.id_estado_plaza = p.id_estado_plaza
      WHERE p.activo = 1 AND e.nombre = N'En revisión')                                   AS plazas_en_revision,
    (SELECT COUNT(*) FROM dbo.convocatorias c JOIN dbo.estados_convocatoria e ON e.id_estado_convocatoria = c.id_estado_convocatoria
      WHERE e.nombre IN (N'Publicada', N'En dictaminación'))                              AS convocatorias_activas,
    (SELECT COUNT(*) FROM dbo.compatibilidades_empleo WHERE estatus = 'EN_REVISION')      AS compatibilidades_en_revision;
GO
