/* v1.2: plazas disponibles para asignar y asignación de plaza a docente o administrativo. Ejecutar sobre ControlPlazas. */
USE ControlPlazas;
GO
-- Plazas libres agrupadas por clave, horas y código de movimiento (alimenta la lista desplegable)
CREATE OR ALTER VIEW dbo.vw_plazas_disponibles AS
SELECT clave_categoria, categoria, grupo, horas, codigo_movimiento, condicion, libres AS disponibles
FROM dbo.vw_concentrado_plazas WHERE libres > 0;
GO
-- Asigna UNA plaza libre (clave + horas + código) a una persona. Varias personas pueden compartir la misma clave.
CREATE OR ALTER PROCEDURE dbo.sp_asignar_plaza
    @clave_categoria VARCHAR(10), @horas TINYINT, @codigo CHAR(2), @id_personal INT,
    @tipo VARCHAR(10), @fecha_inicio DATE, @fecha_fin DATE = NULL, @id_usuario INT = NULL
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;
    IF @tipo NOT IN ('DEFINITIVA', 'TEMPORAL') THROW 50020, N'Tipo de asignación inválido.', 1;
    IF @tipo = 'TEMPORAL' AND @fecha_fin IS NULL THROW 50021, N'La asignación temporal requiere fecha de fin.', 1;
    IF @fecha_fin IS NOT NULL AND @fecha_fin < @fecha_inicio THROW 50025, N'La fecha de fin no puede ser anterior a la de inicio.', 1;
    DECLARE @id_tipo_personal INT = (SELECT id_tipo_personal FROM dbo.personal WHERE id_personal = @id_personal AND activo = 1);
    IF @id_tipo_personal IS NULL THROW 50022, N'La persona no existe o está inactiva.', 1;

    DECLARE @id_plaza INT, @clave VARCHAR(30), @tope INT, @horas_actuales INT;
    BEGIN TRANSACTION;

    SELECT TOP (1) @id_plaza = p.id_plaza, @clave = p.clave_presupuestal
    FROM dbo.plazas p WITH (UPDLOCK, ROWLOCK, READPAST)
    JOIN dbo.categorias c ON c.id_categoria = p.id_categoria
    JOIN dbo.codigos_movimiento cm ON cm.id_codigo_movimiento = p.id_codigo_movimiento
    JOIN dbo.estados_plaza ep ON ep.id_estado_plaza = p.id_estado_plaza
    WHERE c.clave = @clave_categoria AND p.horas = @horas AND cm.codigo = @codigo
      AND ep.nombre = N'Libre' AND p.activo = 1 AND c.id_tipo_personal = @id_tipo_personal
    ORDER BY p.id_plaza;

    IF @id_plaza IS NULL
    BEGIN
        ROLLBACK TRANSACTION;
        THROW 50023, N'No hay plazas libres con esa clave, horas y código para este tipo de personal.', 1;
    END;

    SET @tope = (SELECT TRY_CAST(valor AS INT) FROM dbo.configuracion WHERE clave = 'tope_horas_por_persona');
    IF @tope IS NOT NULL
    BEGIN
        SELECT @horas_actuales = COALESCE(SUM(pl.horas), 0)
        FROM dbo.asignaciones_plaza ap JOIN dbo.plazas pl ON pl.id_plaza = ap.id_plaza
        WHERE ap.id_personal = @id_personal AND ap.estatus = 'VIGENTE';
        IF @horas_actuales + @horas > @tope
        BEGIN
            ROLLBACK TRANSACTION;
            THROW 50024, N'La persona excedería el tope de horas acumuladas.', 1;
        END;
    END;

    INSERT INTO dbo.asignaciones_plaza (id_plaza, id_personal, tipo_asignacion, fecha_inicio, fecha_fin, registrado_por)
    VALUES (@id_plaza, @id_personal, @tipo, @fecha_inicio, @fecha_fin, @id_usuario);
    UPDATE dbo.plazas SET id_estado_plaza = (SELECT id_estado_plaza FROM dbo.estados_plaza WHERE nombre = N'Ocupada'),
           actualizado_en = SYSDATETIME(), actualizado_por = @id_usuario WHERE id_plaza = @id_plaza;
    UPDATE dbo.personal SET estatus_laboral = 'ASIGNADO' WHERE id_personal = @id_personal;
    INSERT INTO dbo.plazas_historial (id_plaza, id_usuario, tipo_cambio, comentario)
    VALUES (@id_plaza, @id_usuario, 'ASIGNACION', CONCAT(N'Asignada a id_personal ', @id_personal));
    INSERT INTO dbo.bitacora (id_usuario, accion, tabla_afectada, id_registro, detalle)
    VALUES (@id_usuario, 'ASIGNACION', 'plazas', CAST(@id_plaza AS VARCHAR(40)), CONCAT(@clave, N' -> ', @id_personal));
    COMMIT TRANSACTION;

    SELECT @id_plaza AS id_plaza, @clave AS clave_presupuestal;
END;
GO
