/* v2.5: catálogo de sexo editable por el administrador (Ajustes > Catálogos > Sexo).
   Ejecutar sobre ControlPlazas (después del 11). */
USE ControlPlazas;
GO
IF OBJECT_ID('dbo.sexos') IS NULL
    CREATE TABLE dbo.sexos (
        id_sexo    INT IDENTITY(1,1) NOT NULL,
        nombre     NVARCHAR(40) NOT NULL,
        clave_curp CHAR(1) NULL,            -- letra que usa la CURP (H, M o X); vacía = no se compara con la CURP
        activo     BIT NOT NULL CONSTRAINT df_sexos_activo DEFAULT (1),
        CONSTRAINT pk_sexos PRIMARY KEY (id_sexo),
        CONSTRAINT uq_sexos_nombre UNIQUE (nombre),
        CONSTRAINT ck_sexos_clave_curp CHECK (clave_curp IS NULL OR clave_curp IN ('H', 'M', 'X'))
    );
GO
INSERT INTO dbo.sexos (nombre, clave_curp)
SELECT v.n, v.c FROM (VALUES (N'Hombre', 'H'), (N'Mujer', 'M'), (N'No binario', 'X'), (N'Prefiero no especificar', NULL)) v(n, c)
WHERE NOT EXISTS (SELECT 1 FROM dbo.sexos s WHERE s.nombre = v.n);
GO
IF COL_LENGTH('dbo.personas', 'id_sexo') IS NULL ALTER TABLE dbo.personas ADD id_sexo INT NULL;
GO
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'fk_personas_sexo')
    ALTER TABLE dbo.personas ADD CONSTRAINT fk_personas_sexo FOREIGN KEY (id_sexo) REFERENCES dbo.sexos (id_sexo);
GO
-- Las personas ya registradas conservan su sexo
UPDATE p SET id_sexo = s.id_sexo FROM dbo.personas p JOIN dbo.sexos s ON s.clave_curp = p.sexo WHERE p.id_sexo IS NULL AND p.sexo IS NOT NULL;
GO
SELECT nombre, clave_curp FROM dbo.sexos ORDER BY id_sexo;   -- 4 opciones
GO
