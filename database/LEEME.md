# Scripts de la base de datos (SQL Server)

Base de datos: **ControlPlazas**. Ejecutar en SQL Server Management Studio, en este orden:

| Orden | Archivo | Qué hace |
|------:|---------|----------|
| 1 | `01_ControlPlazas_v1_esquema.sql` | Crea la base, tablas, vistas, procedimientos y catálogos iniciales |
| 2 | `02_datos_tabulador_2026.sql` | Carga el tabulador salarial 2026 |
| 3 | `03_actualizacion_v1_1.sql` | Estado «Cancelada» y concentrado de plazas |
| 4 | `04_actualizacion_v1_2.sql` | Plazas disponibles y asignación de plazas |
| 5 | `06_actualizacion_v1_4.sql` | Resumen del tablero |
| – | `07_limpiar_datos_prueba.sql` | **Opcional.** Borra datos de prueba (no ejecutar si ya hay datos reales) |
| 6 | `08_actualizacion_v1_5.sql` | Entidades federativas |
| 7 | `09_actualizacion_v1_6.sql` | Títulos académicos y sexo de las personas |
| 8 | `10_actualizacion_v1_8.sql` | Reglas de plazo para personal no docente |
| 9 | `11_actualizacion_v2_4.sql` | Roles vigentes y catálogo de municipios |
| 10 | `12_actualizacion_v2_5.sql` | Catálogo de sexo editable |

> No existe el script `05`: la numeración salta del 04 al 06.
> La versión 2.6 de la aplicación **no requiere** scripts nuevos.
