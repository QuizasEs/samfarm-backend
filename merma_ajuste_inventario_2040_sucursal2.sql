-- Script 2: Registrar como merma productos que caducan en el año 2040
-- Solo para sucursal 2 (su_id = 5)
-- Motivo: 'ajuste de inventario'

START TRANSACTION;

-- Verificar lotes que aplican (debug - descomenta para probar)
-- SELECT lm_id, med_id, lm_numero_lote, lm_fecha_vencimiento, lm_cant_actual_unidades, lm_estado
-- FROM lote_medicamento
-- WHERE su_id = 5
--   AND lm_estado = 'activo'
--   AND lm_cant_actual_unidades > 0
--   AND YEAR(lm_fecha_vencimiento) = 2040
--   AND NOT EXISTS (SELECT 1 FROM merma m WHERE m.lm_id = lote_medicamento.lm_id);

-- 1. Insertar mermas para lotes con vencimiento en 2040 en sucursal 2
--    Solo lotes que NO tienen merma previa (evita duplicados)
INSERT INTO `merma` (`med_id`, `lm_id`, `su_id`, `us_id`, `me_cantidad`, `me_motivo`, `me_fecha`)
SELECT 
    lm.`med_id`,
    lm.`lm_id`,
    lm.`su_id`,
    1, -- us_id = 1 (usuario admin/sistema)
    lm.`lm_cant_actual_unidades`,
    'ajuste de inventario',
    NOW()
FROM `lote_medicamento` lm
WHERE lm.`su_id` = 5
  AND lm.`lm_estado` = 'activo'
  AND lm.`lm_cant_actual_unidades` > 0
  AND YEAR(lm.`lm_fecha_vencimiento`) = 2040
  AND NOT EXISTS (
      SELECT 1 FROM `merma` m WHERE m.`lm_id` = lm.`lm_id`
  );

-- 2. Actualizar estado de lotes a 'caducado' para los MISMOS lotes que acabamos de insertar en merma
UPDATE `lote_medicamento` lm
INNER JOIN `merma` m ON m.`lm_id` = lm.`lm_id`
SET lm.`lm_estado` = 'caducado',
    lm.`lm_actualizado_en` = NOW()
WHERE m.`su_id` = 5
  AND m.`me_motivo` = 'ajuste de inventario'
  AND m.`me_fecha` >= DATE_SUB(NOW(), INTERVAL 1 MINUTE);

-- 3. Actualizar inventarios restando las unidades
UPDATE `inventarios` inv
INNER JOIN (
    SELECT 
        m.`med_id`,
        m.`su_id`,
        SUM(m.`me_cantidad`) as total_merma
    FROM `merma` m
    INNER JOIN `lote_medicamento` lm ON lm.`lm_id` = m.`lm_id`
    WHERE m.`su_id` = 5
      AND m.`me_motivo` = 'ajuste de inventario'
      AND m.`me_fecha` >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
      AND YEAR(lm.`lm_fecha_vencimiento`) = 2040
    GROUP BY m.`med_id`, m.`su_id`
) merma_agg ON merma_agg.`med_id` = inv.`med_id` AND merma_agg.`su_id` = inv.`su_id`
SET 
    inv.`inv_total_unidades` = GREATEST(0, inv.`inv_total_unidades` - merma_agg.`total_merma`),
    inv.`inv_total_cajas` = GREATEST(0, inv.`inv_total_cajas` - CEIL(merma_agg.`total_merma` / COALESCE((
        SELECT (lm2.`lm_cant_blister` * lm2.`lm_cant_unidad`)
        FROM `lote_medicamento` lm2
        WHERE lm2.`med_id` = inv.`med_id` AND lm2.`su_id` = inv.`su_id`
        ORDER BY lm2.`lm_fecha_ingreso` DESC
        LIMIT 1
    ), 1))),
    inv.`inv_total_valorado` = GREATEST(0, inv.`inv_total_valorado` - (
        merma_agg.`total_merma` * COALESCE((
            SELECT lm3.`lm_precio_venta`
            FROM `lote_medicamento` lm3
            WHERE lm3.`med_id` = inv.`med_id` AND lm3.`su_id` = inv.`su_id`
            ORDER BY lm3.`lm_fecha_ingreso` DESC
            LIMIT 1
        ), 0)
    )),
    inv.`inv_actualizado_en` = NOW()
WHERE inv.`su_id` = 5;

-- 4. Registrar movimientos de inventario
INSERT INTO `movimiento_inventario` 
(`lm_id`, `med_id`, `su_id`, `us_id`, `mi_tipo`, `mi_cantidad`, `mi_unidad`, `mi_referencia_tipo`, `mi_referencia_id`, `mi_motivo`, `mi_creado_en`, `mi_estado`)
SELECT 
    m.`lm_id`,
    m.`med_id`,
    m.`su_id`,
    m.`us_id`,
    'salida',
    m.`me_cantidad`,
    'unidad',
    'merma',
    m.`me_id`,
    CONCAT('Merma: ', m.`me_motivo`),
    NOW(),
    1
FROM `merma` m
WHERE m.`su_id` = 5
  AND m.`me_motivo` = 'ajuste de inventario'
  AND m.`me_fecha` >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
  AND NOT EXISTS (
      SELECT 1 FROM `movimiento_inventario` mi 
      WHERE mi.`mi_referencia_tipo` = 'merma' 
      AND mi.`mi_referencia_id` = m.`me_id`
  );

COMMIT;

-- Verificación: mostrar resumen de lo procesado
SELECT 
    COUNT(*) as total_mermas_creadas,
    SUM(me_cantidad) as total_unidades,
    GROUP_CONCAT(DISTINCT med_id) as medicamentos_afectados
FROM `merma`
WHERE `su_id` = 5
  AND `me_motivo` = 'ajuste de inventario'
  AND `me_fecha` >= DATE_SUB(NOW(), INTERVAL 1 MINUTE);