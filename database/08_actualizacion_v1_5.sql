/* v1.5: catálogo nacional de entidades federativas (lugar de nacimiento). Ejecutar sobre ControlPlazas. */
USE ControlPlazas;
GO
IF OBJECT_ID('dbo.entidades_federativas') IS NULL
BEGIN
    -- Claves oficiales de la CURP (RENAPO) y nombres de las entidades; NE = nacido en el extranjero
    CREATE TABLE dbo.entidades_federativas (
        id_entidad INT IDENTITY(1,1) NOT NULL,
        clave      CHAR(2)       NOT NULL,
        nombre     NVARCHAR(45)  NOT NULL,
        CONSTRAINT pk_entidades_federativas PRIMARY KEY (id_entidad),
        CONSTRAINT uq_entidades_federativas_clave  UNIQUE (clave),
        CONSTRAINT uq_entidades_federativas_nombre UNIQUE (nombre)
    );
    INSERT INTO dbo.entidades_federativas (clave, nombre) VALUES
     ('AS', N'Aguascalientes'), ('BC', N'Baja California'), ('BS', N'Baja California Sur'), ('CC', N'Campeche'),
     ('CS', N'Chiapas'), ('CH', N'Chihuahua'), ('DF', N'Ciudad de México'), ('CL', N'Coahuila de Zaragoza'),
     ('CM', N'Colima'), ('DG', N'Durango'), ('GT', N'Guanajuato'), ('GR', N'Guerrero'), ('HG', N'Hidalgo'),
     ('JC', N'Jalisco'), ('MC', N'México'), ('MN', N'Michoacán de Ocampo'), ('MS', N'Morelos'), ('NT', N'Nayarit'),
     ('NL', N'Nuevo León'), ('OC', N'Oaxaca'), ('PL', N'Puebla'), ('QT', N'Querétaro'), ('QR', N'Quintana Roo'),
     ('SP', N'San Luis Potosí'), ('SL', N'Sinaloa'), ('SR', N'Sonora'), ('TC', N'Tabasco'), ('TS', N'Tamaulipas'),
     ('TL', N'Tlaxcala'), ('VZ', N'Veracruz de Ignacio de la Llave'), ('YN', N'Yucatán'), ('ZS', N'Zacatecas'),
     ('NE', N'Nacido en el extranjero');
END
GO
-- La persona guarda su lugar de nacimiento como referencia a ese catálogo
IF COL_LENGTH('dbo.personas', 'id_entidad_nacimiento') IS NULL
BEGIN
    ALTER TABLE dbo.personas ADD id_entidad_nacimiento INT NULL;
    ALTER TABLE dbo.personas ADD CONSTRAINT fk_personas_entidad_nacimiento
        FOREIGN KEY (id_entidad_nacimiento) REFERENCES dbo.entidades_federativas (id_entidad);
    CREATE NONCLUSTERED INDEX ix_personas_id_entidad_nacimiento ON dbo.personas (id_entidad_nacimiento);
END
GO
SELECT COUNT(*) AS entidades_cargadas FROM dbo.entidades_federativas;   -- debe dar 33
GO
