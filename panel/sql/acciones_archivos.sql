-- ************************************************************
-- Fulltrust Software
-- Archivos adjuntos de las acciones (una acción puede tener 0 a n archivos)
-- Los archivos quedan en adjuntos/acciones/ y aquí se guarda su referencia.
-- Requiere haber ejecutado antes acciones_carga_v13.sql
-- Fecha: 2026-12-21
-- ************************************************************

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `acciones_archivos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `acciones_id` int(11) NOT NULL COMMENT 'acciones.id',
  `codigo_accion` varchar(20) DEFAULT NULL COMMENT 'acciones.codigo_accion, permite reenlazar si se recarga la matriz',
  `archivo` varchar(180) NOT NULL COMMENT 'Nombre en disco: codigo-fecha-nombre.ext',
  `nombre_original` varchar(255) NOT NULL COMMENT 'Nombre con que se subió',
  `extension` varchar(10) NOT NULL,
  `tamano` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Bytes',
  `usuario_id` int(11) DEFAULT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_archivo` (`archivo`),
  KEY `idx_acciones_id` (`acciones_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Si más adelante se vacía y recarga la tabla acciones, los id cambian.
-- Para volver a enlazar los archivos por el código de la acción:
--
-- UPDATE acciones_archivos f
-- INNER JOIN acciones a ON a.codigo_accion = f.codigo_accion
-- SET f.acciones_id = a.id;
