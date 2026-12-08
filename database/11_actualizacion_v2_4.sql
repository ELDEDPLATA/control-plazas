/* v2.4: solo 2 roles (Administrador del sistema y Recursos Humanos), catálogo de municipios (INEGI) y lugares como catálogo.
   Ejecutar sobre ControlPlazas (después del 10). */
USE ControlPlazas;
GO
-- ---- 1. Roles: se quitan Docente, No Docente, Director y Comisión Dictaminadora ----
DECLARE @quitar TABLE (id_rol INT);
INSERT INTO @quitar SELECT id_rol FROM dbo.roles WHERE nombre NOT IN (N'Administrador del sistema', N'Recursos Humanos');
-- Usuarios que se quedan sin rol (el administrador debe asignarles uno desde Usuarios para que puedan entrar)
SELECT u.nombre_usuario, r.nombre AS rol_que_se_quita
FROM dbo.usuario_roles ur JOIN dbo.usuarios u ON u.id_usuario = ur.id_usuario JOIN dbo.roles r ON r.id_rol = ur.id_rol
WHERE ur.id_rol IN (SELECT id_rol FROM @quitar);
DELETE FROM dbo.usuario_roles WHERE id_rol IN (SELECT id_rol FROM @quitar);
DELETE FROM dbo.roles WHERE id_rol IN (SELECT id_rol FROM @quitar);        -- sus permisos se borran en cascada
GO
-- ---- 2. Entidades: clave oficial del INEGI (2 dígitos) ----
IF COL_LENGTH('dbo.entidades_federativas', 'clave_inegi') IS NULL ALTER TABLE dbo.entidades_federativas ADD clave_inegi CHAR(2) NULL;
GO
UPDATE e SET clave_inegi = v.k
FROM dbo.entidades_federativas e
JOIN (VALUES ('AS','01'),('BC','02'),('BS','03'),('CC','04'),('CL','05'),('CM','06'),('CS','07'),('CH','08'),('DF','09'),('DG','10'),('GT','11'),
             ('GR','12'),('HG','13'),('JC','14'),('MC','15'),('MN','16'),('MS','17'),('NT','18'),('NL','19'),('OC','20'),('PL','21'),('QT','22'),
             ('QR','23'),('SP','24'),('SL','25'),('SR','26'),('TC','27'),('TS','28'),('TL','29'),('VZ','30'),('YN','31'),('ZS','32')) v(c, k) ON v.c = e.clave;
GO
-- ---- 3. Catálogo de municipios por entidad (el resto del país se carga desde Importar datos > Municipios INEGI) ----
IF OBJECT_ID('dbo.municipios') IS NULL
    CREATE TABLE dbo.municipios (
        id_municipio INT IDENTITY(1,1) NOT NULL,
        id_entidad   INT NOT NULL,
        clave        CHAR(3) NOT NULL,                  -- clave del municipio dentro de la entidad (INEGI)
        nombre       NVARCHAR(80) NOT NULL,
        CONSTRAINT pk_municipios PRIMARY KEY (id_municipio),
        CONSTRAINT uq_municipios_entidad_clave UNIQUE (id_entidad, clave),
        CONSTRAINT fk_municipios_entidad FOREIGN KEY (id_entidad) REFERENCES dbo.entidades_federativas (id_entidad)
    );
GO
-- Municipios de Quintana Roo (entidad 23 del INEGI)
INSERT INTO dbo.municipios (id_entidad, clave, nombre)
SELECT e.id_entidad, v.c, v.n
FROM (VALUES ('001', N'Cozumel'), ('002', N'Felipe Carrillo Puerto'), ('003', N'Isla Mujeres'), ('004', N'Othón P. Blanco'), ('005', N'Benito Juárez'),
             ('006', N'José María Morelos'), ('007', N'Lázaro Cárdenas'), ('008', N'Solidaridad'), ('009', N'Tulum'), ('010', N'Bacalar'), ('011', N'Puerto Morelos')) v(c, n)
JOIN dbo.entidades_federativas e ON e.clave = 'QR'
WHERE NOT EXISTS (SELECT 1 FROM dbo.municipios m WHERE m.id_entidad = e.id_entidad AND m.clave = v.c);
GO
-- ---- 4. La persona guarda el municipio de nacimiento y la convocatoria su lugar como catálogo ----
IF COL_LENGTH('dbo.personas', 'id_municipio_nacimiento') IS NULL ALTER TABLE dbo.personas ADD id_municipio_nacimiento INT NULL;
IF COL_LENGTH('dbo.convocatorias', 'id_entidad') IS NULL ALTER TABLE dbo.convocatorias ADD id_entidad INT NULL;
IF COL_LENGTH('dbo.convocatorias', 'id_municipio') IS NULL ALTER TABLE dbo.convocatorias ADD id_municipio INT NULL;
GO
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'fk_personas_municipio_nacimiento')
    ALTER TABLE dbo.personas ADD CONSTRAINT fk_personas_municipio_nacimiento FOREIGN KEY (id_municipio_nacimiento) REFERENCES dbo.municipios (id_municipio);
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'fk_convocatorias_entidad')
    ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_entidad FOREIGN KEY (id_entidad) REFERENCES dbo.entidades_federativas (id_entidad);
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'fk_convocatorias_municipio')
    ALTER TABLE dbo.convocatorias ADD CONSTRAINT fk_convocatorias_municipio FOREIGN KEY (id_municipio) REFERENCES dbo.municipios (id_municipio);
GO
SELECT (SELECT COUNT(*) FROM dbo.roles) AS roles_que_quedan,           -- debe dar 2
       (SELECT COUNT(*) FROM dbo.municipios) AS municipios_cargados;    -- 11 (Quintana Roo)
GO
