CREATE TABLE brechas (
  aid                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  variable             TEXT          NULL,
  definicion           TEXT          NULL,
  unidad_escala        TEXT          NULL,
  situacion_base       TEXT          NULL,
  periodo_base         TEXT          NULL,
  medicion_t           VARCHAR(1000) NULL,
  fecha_medicion_t     VARCHAR(1000) NULL,
  descripcion          TEXT          NULL,
  referencia           TEXT          NULL,
  caracter_referencia  TEXT          NULL,
  PRIMARY KEY (aid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO brechas
  (variable, definicion, unidad_escala, situacion_base, periodo_base, medicion_t, fecha_medicion_t, descripcion, referencia, caracter_referencia)
VALUES
  ('Sobrecosto de tiempo de viaje, ida', 'Aumento relativo del tiempo de ida en fin de semana frente a día hábil en el mismo corredor y franja horaria.', '% (brecha en pp)', '0.31', 'Enero y marzo 2026. Levantamiento 31-03-2026.', NULL, NULL, 'Congestión G-25. El informe también reporta más de 20 minutos adicionales de ida.', '0', 'Referencia propuesta'),
  ('Sobrecosto de tiempo de viaje, vuelta', 'Aumento relativo del tiempo de regreso en fin de semana frente a día hábil en el mismo corredor y franja horaria.', '% (brecha en pp)', '0.43', 'Enero y marzo 2026. Levantamiento 31-03-2026.', NULL, NULL, 'Congestión G-25. El informe también reporta más de 30 minutos adicionales de vuelta.', '0', 'Referencia propuesta'),
  ('Conectividad entre riberas', 'Disponibilidad de conexiones funcionales y alternativas de circulación y evacuación entre las rutas G-25 y G-27.', 'Descripción cualitativa', 'Solo dos puentes articulan las rutas G-25 y G-27.', 'Diagnóstico del Informe 3. Fecha de terreno por confirmar.', NULL, NULL, 'Alternativas limitadas para circulación y evacuación entre riberas.', 'Conexiones suficientes, operativas y seguras según demanda y plan de evacuación.', 'Condición propuesta'),
  ('Viviendas sin agua potable', 'Viviendas sin servicio de agua potable, divididas por el total de viviendas del universo censal utilizado.', '% (brecha en pp)', '0.26', '2024', NULL, NULL, 'Déficit de cobertura de agua potable de 26%, frente a 2% regional.', '0.02', 'Comparador regional'),
  ('Viviendas sin alcantarillado', 'Viviendas sin servicio de alcantarillado según la clasificación censal, sobre el total del universo.', '% (brecha en pp)', '0.63', '2024', NULL, NULL, 'Déficit de cobertura de alcantarillado de 63%, frente a 5% regional.', '0.05', 'Comparador regional'),
  ('Viviendas sin alcantarillado ni letrina sanitaria', 'Proporción de viviendas sin alcantarillado y sin letrina sanitaria.', '% (brecha en pp)', '0.09', '2024', NULL, NULL, 'Déficit sanitario más severo de 9%, frente a 1% regional.', '0.01', 'Comparador regional'),
  ('Viviendas sin electricidad', 'Viviendas sin electricidad, divididas por el total de viviendas del universo censal empleado.', '% (brecha en pp)', '0.007', '2024', NULL, NULL, 'Déficit eléctrico de 0,7%, frente a 0,1% regional.', '0.001', 'Comparador regional'),
  ('Áreas verdes con mantenimiento', 'Superficie de áreas verdes con mantenimiento dividida por población residente.', 'm²/habitante', '4', '2024', NULL, NULL, '4,0 m²/hab, frente a 4,5 m²/hab en la RM.', '4.5', 'Comparador regional'),
  ('Dificultad de tránsito por veredas, residentes', 'Residentes encuestados que reportan dificultades para transitar con facilidad por veredas.', '% (brecha en pp)', '0.56', 'Encuesta Plan Maestro 2025', NULL, NULL, '56% de residentes declara dificultades de tránsito por veredas.', '0', 'Referencia propuesta'),
  ('Dificultad de tránsito por veredas, visitantes', 'Visitantes encuestados que reportan dificultades para transitar por veredas.', '% (brecha en pp)', '0.16', 'Encuesta Plan Maestro 2025', NULL, NULL, '16% de visitantes declara dificultades de tránsito por veredas.', '0', 'Referencia propuesta'),
  ('Residuos sólidos por residente', 'Residuos anuales informados por el estudio divididos por población residente. Indicador de presión sobre el sistema.', 'kg/habitante/año', '333.7', '2025', NULL, NULL, '333,7 kg/hab/año frente a 239,6 regional. Exceso comparativo de presión sobre gestión de residuos.', '239.6', 'Comparador regional'),
  ('Mortalidad vial anual', 'Personas fallecidas en siniestros de tránsito por cada 100.000 habitantes en un año.', 'Fallecidos / 100.000 hab.', '40.1', '2024', NULL, NULL, 'Tasa comunal 40,1 frente a 3,7 regional.', '3.7', 'Comparador regional'),
  ('Mortalidad vial promedio decenal', 'Promedio de las tasas anuales de mortalidad vial del período 2015–2024, según el informe.', 'Fallecidos / 100.000 hab.', '15.8', 'Promedio 2015–2024', NULL, NULL, 'Promedio comunal 15,8 frente a 4,7 regional.', '4.7', 'Comparador regional'),
  ('Saturación turística estacional', 'Clasificación temporal del estado de saturación del destino turístico (ISDT).', 'Categoría temporal', 'Saturación: enero–mayo y diciembre. Latencia: junio–noviembre.', 'Serie rotulada 2019. Estudio UC 2022.', NULL, NULL, 'Antecedente para interpretar necesidades. No constituye por sí mismo un déficit a eliminar.', NULL, 'Sin umbral definido'),
  ('Residuos en mes de máxima presión', 'Residuos mensuales por habitante residente durante el mes de enero.', 'kg/habitante/mes', '46', 'Enero 2025', NULL, NULL, 'Antecedente para interpretar necesidades. No constituye por sí mismo un déficit a eliminar.', NULL, 'Comparador regional'),
  ('Nivel de desarrollo del destino (IDDT)', 'Categoría de desarrollo del Cajón del Maipo en la escala SERNATUR de cinco niveles.', 'Ordinal IDDT', 'Exploración', 'IDDT 2024, según nota 11. Informe metodológico agosto 2025.', NULL, NULL, 'Antecedente para interpretar necesidades. No constituye por sí mismo un déficit a eliminar.', 'Consolidado', 'Condición propuesta');
