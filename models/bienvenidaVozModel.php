<?php

require_once "mainModel.php";

class bienvenidaVozModel extends mainModel
{
    /**
     * Obtiene únicamente conteos agregados de medicamentos que requieren atención
     * (globales y desglosados por cada sucursal activa), evitando listar filas
     * individuales para escalar a cientos o miles de medicamentos sin impacto de rendimiento.
     */
    protected static function obtener_resumen_atencion_model()
    {
        $conexion = mainModel::conectar();

        $sqlSucursales = "
            SELECT su_id, su_nombre
            FROM sucursales
            WHERE su_estado = 1
            ORDER BY su_nombre ASC
        ";
        $stmtSuc = $conexion->prepare($sqlSucursales);
        $stmtSuc->execute();
        $sucursalesActivas = $stmtSuc->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $sqlVencimiento = "
            SELECT
                lm.su_id,
                COUNT(DISTINCT CASE WHEN lm.lm_fecha_vencimiento < CURDATE() THEN lm.med_id END) AS caducados,
                COUNT(DISTINCT CASE WHEN lm.lm_fecha_vencimiento >= CURDATE()
                                     AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                                    THEN lm.med_id END) AS proximos_vencer
            FROM lote_medicamento lm
            INNER JOIN sucursales s ON s.su_id = lm.su_id AND s.su_estado = 1
            WHERE lm.lm_estado = 'activo'
              AND lm.lm_cant_actual_unidades > 0
              AND lm.lm_fecha_vencimiento IS NOT NULL
              AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
              AND NOT EXISTS (
                  SELECT 1 FROM merma me WHERE me.lm_id = lm.lm_id
              )
            GROUP BY lm.su_id
        ";

        $stmtVenc = $conexion->prepare($sqlVencimiento);
        $stmtVenc->execute();
        $vencPorSucursal = [];
        foreach ($stmtVenc->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $vencPorSucursal[(int)$row['su_id']] = $row;
        }

        $sqlStock = "
            SELECT
                i.su_id,
                COUNT(DISTINCT CASE
                    WHEN i.inv_total_unidades <= 0
                     AND EXISTS (
                         SELECT 1
                         FROM lote_medicamento lm_hist
                         WHERE lm_hist.med_id = i.med_id
                           AND lm_hist.su_id = i.su_id
                           AND lm_hist.lm_estado <> 'deshabilitado'
                     )
                    THEN i.med_id
                END) AS agotados,
                COUNT(DISTINCT CASE WHEN i.inv_total_unidades > 0 AND i.inv_total_unidades < i.inv_minimo THEN i.med_id END) AS criticos
            FROM inventarios i
            INNER JOIN sucursales s ON s.su_id = i.su_id AND s.su_estado = 1
            WHERE i.inv_minimo > 0
              AND i.inv_total_unidades < i.inv_minimo
            GROUP BY i.su_id
        ";

        $stmtStock = $conexion->prepare($sqlStock);
        $stmtStock->execute();
        $stockPorSucursal = [];
        foreach ($stmtStock->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stockPorSucursal[(int)$row['su_id']] = $row;
        }

        $sqlTotalPorSucursal = "
            SELECT su_id, COUNT(DISTINCT med_id) AS total_medicamentos
            FROM (
                SELECT lm.su_id, lm.med_id
                FROM lote_medicamento lm
                INNER JOIN sucursales s ON s.su_id = lm.su_id AND s.su_estado = 1
                WHERE lm.lm_estado = 'activo'
                  AND lm.lm_cant_actual_unidades > 0
                  AND lm.lm_fecha_vencimiento IS NOT NULL
                  AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                  AND NOT EXISTS (
                      SELECT 1 FROM merma me WHERE me.lm_id = lm.lm_id
                  )
                UNION
                SELECT i.su_id, i.med_id
                FROM inventarios i
                INNER JOIN sucursales s ON s.su_id = i.su_id AND s.su_estado = 1
                WHERE i.inv_minimo > 0
                  AND (
                      (i.inv_total_unidades > 0 AND i.inv_total_unidades < i.inv_minimo)
                      OR (
                          i.inv_total_unidades <= 0
                          AND EXISTS (
                              SELECT 1
                              FROM lote_medicamento lm_hist
                              WHERE lm_hist.med_id = i.med_id
                                AND lm_hist.su_id = i.su_id
                                AND lm_hist.lm_estado <> 'deshabilitado'
                          )
                      )
                  )
            ) AS meds_su
            GROUP BY su_id
        ";

        $stmtTotalSuc = $conexion->prepare($sqlTotalPorSucursal);
        $stmtTotalSuc->execute();
        $totalesPorSucursal = [];
        foreach ($stmtTotalSuc->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $totalesPorSucursal[(int)$row['su_id']] = (int)$row['total_medicamentos'];
        }

        $sqlGlobal = "
            SELECT
                (SELECT COUNT(DISTINCT lm.med_id)
                 FROM lote_medicamento lm
                 INNER JOIN sucursales s ON s.su_id = lm.su_id AND s.su_estado = 1
                 WHERE lm.lm_estado = 'activo'
                   AND lm.lm_cant_actual_unidades > 0
                   AND lm.lm_fecha_vencimiento IS NOT NULL
                   AND lm.lm_fecha_vencimiento < CURDATE()
                   AND NOT EXISTS (SELECT 1 FROM merma me WHERE me.lm_id = lm.lm_id)
                ) AS caducados,
                (SELECT COUNT(DISTINCT lm.med_id)
                 FROM lote_medicamento lm
                 INNER JOIN sucursales s ON s.su_id = lm.su_id AND s.su_estado = 1
                 WHERE lm.lm_estado = 'activo'
                   AND lm.lm_cant_actual_unidades > 0
                   AND lm.lm_fecha_vencimiento IS NOT NULL
                   AND lm.lm_fecha_vencimiento >= CURDATE()
                   AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                   AND NOT EXISTS (SELECT 1 FROM merma me WHERE me.lm_id = lm.lm_id)
                ) AS proximos_vencer,
                (SELECT COUNT(DISTINCT i.med_id)
                 FROM inventarios i
                 INNER JOIN sucursales s ON s.su_id = i.su_id AND s.su_estado = 1
                 WHERE i.inv_minimo > 0
                   AND i.inv_total_unidades > 0
                   AND i.inv_total_unidades < i.inv_minimo
                ) AS criticos,
                (SELECT COUNT(DISTINCT i.med_id)
                 FROM inventarios i
                 INNER JOIN sucursales s ON s.su_id = i.su_id AND s.su_estado = 1
                 WHERE i.inv_minimo > 0
                   AND i.inv_total_unidades <= 0
                   AND EXISTS (
                       SELECT 1
                       FROM lote_medicamento lm_hist
                       WHERE lm_hist.med_id = i.med_id
                         AND lm_hist.su_id = i.su_id
                         AND lm_hist.lm_estado <> 'deshabilitado'
                   )
                ) AS agotados,
                (SELECT COUNT(DISTINCT med_id)
                 FROM (
                     SELECT lm.med_id
                     FROM lote_medicamento lm
                     INNER JOIN sucursales s ON s.su_id = lm.su_id AND s.su_estado = 1
                     WHERE lm.lm_estado = 'activo'
                       AND lm.lm_cant_actual_unidades > 0
                       AND lm.lm_fecha_vencimiento IS NOT NULL
                       AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                       AND NOT EXISTS (SELECT 1 FROM merma me WHERE me.lm_id = lm.lm_id)
                     UNION
                     SELECT i.med_id
                     FROM inventarios i
                     INNER JOIN sucursales s ON s.su_id = i.su_id AND s.su_estado = 1
                     WHERE i.inv_minimo > 0
                       AND (
                           (i.inv_total_unidades > 0 AND i.inv_total_unidades < i.inv_minimo)
                           OR (
                               i.inv_total_unidades <= 0
                               AND EXISTS (
                                   SELECT 1
                                   FROM lote_medicamento lm_hist
                                   WHERE lm_hist.med_id = i.med_id
                                     AND lm_hist.su_id = i.su_id
                                     AND lm_hist.lm_estado <> 'deshabilitado'
                               )
                           )
                       )
                 ) AS meds_unicos
                ) AS total_medicamentos
        ";

        $stmtGlobal = $conexion->prepare($sqlGlobal);
        $stmtGlobal->execute();
        $rowGlobal = $stmtGlobal->fetch(PDO::FETCH_ASSOC) ?: [];

        $porSucursal = [];
        foreach ($sucursalesActivas as $su) {
            $suId = (int)$su['su_id'];
            $venc = $vencPorSucursal[$suId] ?? [];
            $stock = $stockPorSucursal[$suId] ?? [];

            $porSucursal[] = [
                'su_id'              => $suId,
                'su_nombre'          => $su['su_nombre'],
                'total_medicamentos' => (int)($totalesPorSucursal[$suId] ?? 0),
                'caducados'          => (int)($venc['caducados'] ?? 0),
                'proximos_vencer'    => (int)($venc['proximos_vencer'] ?? 0),
                'criticos'           => (int)($stock['criticos'] ?? 0),
                'agotados'           => (int)($stock['agotados'] ?? 0),
            ];
        }

        return [
            'total_medicamentos' => (int)($rowGlobal['total_medicamentos'] ?? 0),
            'caducados'          => (int)($rowGlobal['caducados'] ?? 0),
            'proximos_vencer'    => (int)($rowGlobal['proximos_vencer'] ?? 0),
            'criticos'           => (int)($rowGlobal['criticos'] ?? 0),
            'agotados'           => (int)($rowGlobal['agotados'] ?? 0),
            'por_sucursal'       => $porSucursal,
        ];
    }
}
