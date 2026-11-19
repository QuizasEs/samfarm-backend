-- SQL script: Finalizar lotes de una sucursal
-- ============================================================================
--
-- PROPÓSITO:
--   Marca como 'terminado' todos los lotes ACTIVOS de una sucursal
--   elegida por ti, sin afectar a ninguna otra sucursal.
--
-- ¿QUÉ hace?
--   1. Usa una variable @sucursal_a_finalizar con el nombre de la sucursal.
--   2. Verifica que la sucursal exista.
--   3. Muestra un resumen de los lotes que se van a finalizar.
--   4. Ejecuta la operación en una transacción:
--      - lote_medicamento  ? lm_estado = 'terminado'
--      - inventarios       ? se recalcula a 0
--      - movimiento_inventario ? registro de salida
--      - historial_lote    ? registro de acción 'terminacion'
--
-- CÓMO USAR:
--   1. Cambiar el valor de @sucursal_a_finalizar con el nombre exacto
--      de la sucursal (ej: 'Sucursal 2', 'San Roque', 'Sucursal Central').
--   2. Ejecutar este archivo completo en MySQL / phpMyAdmin / terminal.
--
-- ============================================================================

-- ===================== CONFIGURACIÓN =====================
-- CAMBIA ESTE VALOR con el nombre EXACTO de la sucursal
SET @sucursal_a_finalizar = 'SUCURSAL_QUE_DESESAS_REEMPLAZAR';
-- ========================================================

SELECT @sucursal_a_finalizar AS SUCURSAL_CONFIGURADA;

-- ========================================================
-- 1. VALIDAR SUCURSAL Y OBTENER SU ID
-- ========================================================
CREATE TEMPORARY TABLE IF NOT EXISTS tmp_sucursal_buscar (
    su_id BIGINT UNSIGNED,
    su_nombre VARCHAR(120),
    su_direccion VARCHAR(250)
);

DELETE FROM tmp_sucursal_buscar;
INSERT INTO tmp_sucursal_buscar
SELECT su_id, su_nombre, su_direccion
FROM sucursales
WHERE su_estado = 1
  AND su_nombre = @sucursal_a_finalizar;

SELECT
    'ERROR: Sucursal no encontrada. Verifique el nombre.' AS MENSAJE
FROM dual
WHERE NOT EXISTS (SELECT 1 FROM tmp_sucursal_buscar);

SELECT
    'OK: Sucursal encontrada. Procediendo...' AS MENSAJE
FROM tmp_sucursal_buscar
LIMIT 1;

SET @su_id = (SELECT su_id FROM tmp_sucursal_buscar LIMIT 1);

SELECT
    'Detalle:' AS MENSAJE,
    su_id AS ID,
    su_nombre AS NOMBRE,
    su_direccion AS DIRECCION
FROM tmp_sucursal_buscar;

-- ========================================================
-- 2. RESUMEN DE LOS LOTS A FINALIZAR
-- ========================================================
CREATE TEMPORARY TABLE IF NOT EXISTS tmp_resumen (
    total_lotes BIGINT,
    total_medicamentos BIGINT,
    total_unidades BIGINT,
    total_cajas BIGINT
);

DELETE FROM tmp_resumen;
INSERT INTO tmp_resumen
SELECT
    COUNT(*) AS total_lotes,
    COUNT(DISTINCT lm.med_id) AS total_medicamentos,
    COALESCE(SUM(lm.lm_cant_actual_unidades), 0) AS total_unidades,
    COALESCE(SUM(lm.lm_cant_actual_cajas), 0) AS total_cajas
FROM lote_medicamento lm
INNER JOIN tmp_sucursal_buscar t ON t.su_id = lm.su_id
WHERE lm.lm_estado = 'activo'
  AND lm.lm_cant_actual_unidades > 0;

SELECT
    'Lotes a finalizar:' AS MENSAJE,
    total_lotes AS CANTIDAD_LOTES,
    total_medicamentos AS MEDICAMENTOS_AFETERADOS,
    total_unidades AS UNIDADES_A_QUITAR,
    total_cajas AS CAJAS_A_QUITAR
FROM tmp_resumen;

SELECT
    'No hay lotes activos con existencia. Sin cambios.' AS MENSAJE
FROM dual
WHERE (SELECT total_lotes FROM tmp_resumen) = 0;

SELECT
    'Lotes encontrados. ¿Confirmar? Ejecuta el script completo.' AS MENSAJE;

-- ========================================================
-- 3. EJECUCIÓN (TRANSACCIÓN)
-- ========================================================
START TRANSACTION;

-- 3a. Marcar lotes activos como 'terminado'
UPDATE lote_medicamento
SET lm_estado = 'terminado',
    lm_actualizado_en = NOW()
WHERE su_id = @su_id
  AND lm_estado = 'activo'
  AND lm_cant_actual_unidades > 0;

SET @filas_actualizadas = ROW_COUNT();

SELECT
    CONCAT('Lotes actualizados: ', @filas_actualizadas) AS RESUMEN_OPERACIÓN;

DO CASE
    WHEN @filas_actualizadas = 0 THEN
        ROLLBACK;
        SELECT 'No se modificó ningún lote. Proceso abortado.' AS MENSAJE;
    ELSE
        SELECT 'Lotes marcados como terminados. Continuando...' AS MENSAJE;
END CASE;

-- 3b. Recalcular inventario por medicamento
UPDATE inventarios inv
INNER JOIN (
    SELECT lm.med_id,
           COALESCE(SUM(lm.lm_cant_actual_cajas), 0)        AS total_cajas,
           COALESCE(SUM(lm.lm_cant_actual_unidades), 0)       AS total_unidades,
           COALESCE(SUM(lm.lm_cant_actual_unidades * lm.lm_precio_venta), 0) AS total_valorado
    FROM lote_medicamento lm
    WHERE lm.su_id = @su_id
    GROUP BY lm.med_id
) AS calc ON calc.med_id = inv.med_id AND inv.su_id = @su_id
SET inv.inv_total_cajas        = calc.total_cajas,
    inv.inv_total_unidades     = calc.total_unidades,
    inv.inv_total_valorado     = calc.total_valorado,
    inv.inv_actualizado_en     = NOW();

-- 3c. Registrar movimientos de inventario
INSERT INTO movimiento_inventario
    (lm_id, med_id, su_id, us_id, mi_tipo, mi_cantidad, mi_unidad,
     mi_referencia_tipo, mi_referencia_id, mi_motivo)
SELECT
    lm.lm_id,
    lm.med_id,
    lm.su_id,
    1 AS us_id,
    'salida' AS mi_tipo,
    lm.lm_cant_actual_unidades AS mi_cantidad,
    'unidad' AS mi_unidad,
    'terminacion_sucursal' AS mi_referencia_tipo,
    lm.lm_id AS mi_referencia_id,
    CONCAT('Lote finalizado. Número de lote: ', lm.lm_numero_lote) AS mi_motivo
FROM lote_medicamento lm
WHERE lm.su_id = @su_id
  AND lm.lm_estado = 'terminado'
  AND lm.lm_cant_actual_unidades > 0;

-- 3d. Registrar historial
INSERT INTO historial_lote
    (lm_id, us_id, hl_accion, hl_descripcion)
VALUES
    (0, 1, 'terminacion', CONCAT(
        @filas_actualizadas, ' lotes finalizados en sucursal ID ', @su_id, '. '
        'Unidades retiradas: ',
        (SELECT COALESCE(SUM(lm_cant_actual_unidades), 0)
         FROM lote_medicamento WHERE su_id = @su_id)
    ));

-- ========================================================
-- 4. COMMIT Y RESULTADOS
-- ========================================================
COMMIT;

SELECT
    '==============================================================' AS MENSAJE,
    '? OPERACIÓN COMPLETADA EXITOSAMENTE' AS RESUMEN_FINAL,
    @sucursal_a_finalizar AS SUCURSAL,
    @su_id AS ID_SUCURSAL,
    @filas_actualizadas AS LOTS_FINALIZADOS,
    (SELECT COALESCE(SUM(lm_cant_actual_unidades), 0)
     FROM lote_medicamento WHERE su_id = @su_id) AS UNIDADES_RESTANTES,
    '==============================================================' AS MENSAJE_SEP;

-- ========================================================
-- 5. LIMPIEZA
-- ========================================================
DROP TEMPORARY TABLE IF EXISTS tmp_sucursal_buscar;
DROP TEMPORARY TABLE IF EXISTS tmp_resumen;

-- ========================================================
-- NOTAS IMPORTANTES:
--   - Este script SOLO afecta a la sucursal indicada.
--   - No elimina filas: es un 'borrado lógico'.
--   - Los lotes pasan a estado 'terminado'.
--   - El inventario se recalcula automáticamente.
--   - Los movimientos e historial se registran automáticamente.
--   - Si ocurre un error, se hace ROLLBACK.
-- ========================================================

