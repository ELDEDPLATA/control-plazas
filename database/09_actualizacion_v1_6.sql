/* v1.6: catálogo de títulos, sexo de la persona (para validar la CURP) y eliminación segura de usuarios.
   Ejecutar sobre ControlPlazas (después del 08). */
USE ControlPlazas;
GO
-- ---- Catálogo de títulos académicos (el título se elige, no se escribe) ----
IF OBJECT_ID('dbo.titulos_academicos') IS NULL
BEGIN
    CREATE TABLE dbo.titulos_academicos (
        id_titulo   INT IDENTITY(1,1) NOT NULL,
        abreviatura NVARCHAR(15)  NOT NULL,
        nombre      NVARCHAR(60)  NOT NULL,
        CONSTRAINT pk_titulos_academicos PRIMARY KEY (id_titulo),
        CONSTRAINT uq_titulos_academicos_abreviatura UNIQUE (abreviatura)
    );
    INSERT INTO dbo.titulos_academicos (abreviatura, nombre) VALUES
     (N'Arq.', N'Arquitecto(a)'), (N'Biol.', N'Biólogo(a)'), (N'C.P.', N'Contador(a) Público(a)'),
     (N'Dr.', N'Doctor'), (N'Dra.', N'Doctora'), (N'Ing.', N'Ingeniero(a)'), (N'Lic.', N'Licenciado(a)'),
     (N'M.A.', N'Maestro(a) en Administración'), (N'M.C.', N'Maestro(a) en Ciencias'),
     (N'M.C.E.', N'Maestro(a) en Ciencias de la Educación'), (N'M.I.', N'Maestro(a) en Ingeniería'),
     (N'M.T.I.', N'Maestro(a) en Tecnologías de la Información'), (N'M.V.Z.', N'Médico Veterinario Zootecnista'),
     (N'Mtra.', N'Maestra'), (N'Mtro.', N'Maestro'), (N'Prof.', N'Profesor(a)'),
     (N'Psic.', N'Psicólogo(a)'), (N'Q.F.B.', N'Químico Farmacobiólogo'), (N'Téc.', N'Técnico(a)');
END
GO
-- ---- Sexo de la persona: H (hombre), M (mujer) o X (no binario); se usa para validar la CURP ----
IF COL_LENGTH('dbo.personas', 'sexo') IS NULL
    ALTER TABLE dbo.personas ADD sexo CHAR(1) NULL CONSTRAINT ck_personas_sexo CHECK (sexo IN ('H', 'M', 'X'));
GO
-- ---- Eliminar un usuario: conserva el nombre en la bitácora y limpia sus referencias opcionales ----
CREATE OR ALTER PROCEDURE dbo.sp_eliminar_usuario @id_usuario INT
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;
    DECLARE @sql NVARCHAR(MAX) = N'';
    -- Pone en NULL cada referencia opcional a este usuario (creado_por, registrado_por, validado_por...)
    SELECT @sql += N'UPDATE ' + QUOTENAME(OBJECT_SCHEMA_NAME(fk.parent_object_id)) + N'.' + QUOTENAME(OBJECT_NAME(fk.parent_object_id))
                 + N' SET ' + QUOTENAME(c.name) + N' = NULL WHERE ' + QUOTENAME(c.name) + N' = @id;'
    FROM sys.foreign_keys fk
    JOIN sys.foreign_key_columns fkc ON fkc.constraint_object_id = fk.object_id
    JOIN sys.columns c ON c.object_id = fkc.parent_object_id AND c.column_id = fkc.parent_column_id
    WHERE fk.referenced_object_id = OBJECT_ID('dbo.usuarios') AND c.is_nullable = 1 AND fk.delete_referential_action = 0
      AND fk.parent_object_id <> OBJECT_ID('dbo.bitacora');

    BEGIN TRANSACTION;
    -- La bitácora conserva quién era el usuario aunque ya no exista
    UPDATE dbo.bitacora SET detalle = CONCAT(COALESCE(detalle, N''), N' [usuario eliminado: ', (SELECT nombre_usuario FROM dbo.usuarios WHERE id_usuario = @id_usuario), N']'),
           id_usuario = NULL WHERE id_usuario = @id_usuario;
    EXEC sp_executesql @sql, N'@id INT', @id = @id_usuario;
    DELETE FROM dbo.usuarios WHERE id_usuario = @id_usuario;   -- roles, avisos y tokens se borran en cascada
    COMMIT TRANSACTION;
END;
GO
SELECT (SELECT COUNT(*) FROM dbo.titulos_academicos) AS titulos_cargados;   -- debe dar 19
GO
