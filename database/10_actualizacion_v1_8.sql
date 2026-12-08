/* v1.8: plazos provisionales del personal NO docente para poder crear y publicar sus convocatorias.
   Copia los plazos del personal docente hasta recibir el Manual de Personal No Docente (queda indicado en "fundamento").
   Ejecutar sobre ControlPlazas (después del 09). */
USE ControlPlazas;
GO
INSERT INTO dbo.reglas_plazo (id_tipo_periodo, id_modalidad, id_tipo_personal, dias_min, dias_max, tipo_dia, modificable, vigente, fundamento)
SELECT r.id_tipo_periodo, r.id_modalidad, tn.id_tipo_personal, r.dias_min, r.dias_max, r.tipo_dia, r.modificable, 1,
       N'PROVISIONAL: igual al personal docente hasta recibir el Manual de Personal No Docente'
FROM dbo.reglas_plazo r
JOIN dbo.tipos_personal td ON td.id_tipo_personal = r.id_tipo_personal AND td.nombre = N'Docente'
CROSS JOIN dbo.tipos_personal tn
WHERE tn.nombre = N'No Docente'
  AND NOT EXISTS (SELECT 1 FROM dbo.reglas_plazo x WHERE x.id_tipo_periodo = r.id_tipo_periodo AND x.id_tipo_personal = tn.id_tipo_personal);
GO
SELECT tp.nombre AS tipo, COUNT(*) AS reglas FROM dbo.reglas_plazo r JOIN dbo.tipos_personal tp ON tp.id_tipo_personal = r.id_tipo_personal GROUP BY tp.nombre;   -- Docente y No Docente: 5 y 5
GO
