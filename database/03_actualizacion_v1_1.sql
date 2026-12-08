/* v1.1: concentrado de plazas, estado Cancelada y aviso de plazas libres. Ejecutar sobre ControlPlazas. */
USE ControlPlazas;
GO
IF NOT EXISTS (SELECT 1 FROM dbo.estados_plaza WHERE nombre = N'Cancelada')
    INSERT INTO dbo.estados_plaza (nombre, disponible_para_asignacion) VALUES (N'Cancelada', 0);
GO
-- Cuántas plazas existen y cuántas están libres, por clave, horas y código de movimiento
CREATE OR ALTER VIEW dbo.vw_concentrado_plazas AS
SELECT c.clave AS clave_categoria, c.descripcion AS categoria, tp.nombre AS grupo, p.horas,
       cm.codigo AS codigo_movimiento, cm.nombre AS condicion,
       COUNT(*) AS total,
       SUM(CASE WHEN ep.nombre = N'Ocupada'         THEN 1 ELSE 0 END) AS ocupadas,
       SUM(CASE WHEN ep.nombre = N'Libre'           THEN 1 ELSE 0 END) AS libres,
       SUM(CASE WHEN ep.nombre = N'Licencia'        THEN 1 ELSE 0 END) AS en_licencia,
       SUM(CASE WHEN ep.nombre = N'En revisión'     THEN 1 ELSE 0 END) AS en_revision,
       SUM(CASE WHEN ep.nombre = N'En convocatoria' THEN 1 ELSE 0 END) AS en_convocatoria
FROM dbo.plazas p
JOIN dbo.categorias         c  ON c.id_categoria = p.id_categoria
JOIN dbo.tipos_personal     tp ON tp.id_tipo_personal = c.id_tipo_personal
JOIN dbo.codigos_movimiento cm ON cm.id_codigo_movimiento = p.id_codigo_movimiento
JOIN dbo.estados_plaza      ep ON ep.id_estado_plaza = p.id_estado_plaza
WHERE p.activo = 1 AND ep.nombre <> N'Cancelada'
GROUP BY c.clave, c.descripcion, tp.nombre, p.horas, cm.codigo, cm.nombre;
GO
-- Avisa a RH y Dirección de cada plaza libre (una notificación sin leer por plaza y usuario)
CREATE OR ALTER PROCEDURE dbo.sp_notificar_plazas_libres AS
BEGIN
    SET NOCOUNT ON;
    INSERT INTO dbo.notificaciones (id_usuario, tipo, titulo, mensaje, referencia_tabla, referencia_id)
    SELECT DISTINCT ur.id_usuario, 'PLAZA_LIBRE', N'Plaza disponible para convocatoria',
           CONCAT(N'La plaza ', p.clave_presupuestal, N' está libre y puede enviarse a convocatoria.'), 'plazas', p.id_plaza
    FROM dbo.plazas p
    JOIN dbo.estados_plaza ep ON ep.id_estado_plaza = p.id_estado_plaza AND ep.nombre = N'Libre'
    JOIN dbo.roles r ON r.nombre IN (N'Recursos Humanos', N'Director')
    JOIN dbo.usuario_roles ur ON ur.id_rol = r.id_rol
    JOIN dbo.usuarios u ON u.id_usuario = ur.id_usuario AND u.estatus_cuenta = 'ACTIVA'
    WHERE p.activo = 1
      AND NOT EXISTS (SELECT 1 FROM dbo.notificaciones n WHERE n.id_usuario = ur.id_usuario
                      AND n.tipo = 'PLAZA_LIBRE' AND n.referencia_id = p.id_plaza AND n.leida = 0);
END;
GO
