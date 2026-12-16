<?php

require_once __DIR__ . '/../models/mainModel.php';

class dashboardController extends mainModel
{
    public static function obtener_sucursales_activas_controller()
    {
        $sql = "SELECT su_id, su_nombre FROM sucursales WHERE su_estado = 1 ORDER BY su_nombre ASC";
        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function contar_sucursales_controller()
    {
        $sql = "SELECT COUNT(*) as total FROM sucursales WHERE su_estado = 1";
        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$resultado['total'];
    }

    public static function contar_medicamentos_inventario_controller()
    {
        $sql = "SELECT SUM(i.inv_total_cajas) as total 
                FROM inventarios i";
        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($resultado['total'] ?? 0);
    }

    public static function contar_clientes_controller()
    {
        $sql = "SELECT COUNT(*) as total FROM clientes WHERE cl_estado = 1";
        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$resultado['total'];
    }

    public static function contar_usuarios_controller()
    {
        $sql = "SELECT COUNT(*) as total FROM usuarios WHERE us_estado = 1 AND us_id != 1";
        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$resultado['total'];
    }

    public static function contar_categorias_controller()
    {
        $sql = "SELECT 
                    (SELECT COUNT(*) FROM via_de_administracion WHERE vd_estado = 1) +
                    (SELECT COUNT(*) FROM forma_farmaceutica WHERE ff_estado = 1) +
                    (SELECT COUNT(*) FROM proveedores WHERE pr_estado = 1)
                    as total";
        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$resultado['total'];
    }

    public static function obtener_proximos_vencimientos_controller($param_su_id = null)
    {
        $su_id = null;
        $rol = $_SESSION['rol_smp'] ?? 0;
        if (in_array($rol, [2, 3])) {
            $su_id = $_SESSION['sucursal_smp'] ?? null;
        }

        $sql = "SELECT
                     m.med_id,
                     m.med_nombre_quimico,
                     lm.lm_numero_lote,
                     lm.lm_fecha_vencimiento,
                     lm.lm_cant_actual_unidades,
                     s.su_nombre,
                     CASE
                         WHEN lm.lm_fecha_vencimiento < CURDATE() THEN 'expirado'
                         WHEN lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'proximo'
                         ELSE 'disponible'
                     END as estado_vencimiento
                 FROM lote_medicamento lm
                 JOIN medicamento m ON lm.med_id = m.med_id
                 JOIN sucursales s ON lm.su_id = s.su_id
                 WHERE lm.lm_estado IN ('activo', 'terminado')
                 AND lm.lm_fecha_vencimiento IS NOT NULL
                 AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                 AND lm.lm_fecha_vencimiento >= CURDATE()";

        if ($su_id) {
            $sql .= " AND lm.su_id = :su_id";
        }

        $sql .= " ORDER BY lm.lm_fecha_vencimiento ASC LIMIT 6";

        $stmt = mainModel::conectar()->prepare($sql);

        if ($su_id) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtener_stock_minimo_controller($param_su_id = null)
    {
        $su_id = null;
        $rol = $_SESSION['rol_smp'] ?? 0;
        if (in_array($rol, [2, 3])) {
            $su_id = $_SESSION['sucursal_smp'] ?? null;
        }

        $sql = "SELECT
                     i.inv_id,
                     m.med_nombre_quimico,
                     i.inv_total_unidades,
                     i.inv_minimo,
                     s.su_nombre,
                     CASE
                         WHEN i.inv_total_unidades <= 0 THEN 'sin_stock'
                         WHEN i.inv_total_unidades < i.inv_minimo THEN 'bajo_stock'
                         ELSE 'adecuado'
                     END as estado_stock
                 FROM inventarios i
                 JOIN medicamento m ON i.med_id = m.med_id
                 JOIN sucursales s ON i.su_id = s.su_id
                 WHERE i.inv_minimo > 0
                 AND i.inv_total_unidades > 0
                 AND i.inv_total_unidades <= i.inv_minimo";

        if ($su_id) {
            $sql .= " AND i.su_id = :su_id";
        }

        $sql .= " ORDER BY i.inv_total_unidades ASC LIMIT 6";

        $stmt = mainModel::conectar()->prepare($sql);

        if ($su_id) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtener_productos_mas_vendidos_controller($su_id = null)
    {
        $sql = "SELECT 
                    m.med_id,
                    m.med_nombre_quimico,
                    SUM(dv.dv_cantidad) as cantidad_vendida,
                    SUM(dv.dv_subtotal) as total_vendido,
                    s.su_nombre
                FROM detalle_venta dv
                JOIN medicamento m ON dv.med_id = m.med_id
                JOIN ventas v ON dv.ve_id = v.ve_id
                JOIN sucursales s ON v.su_id = s.su_id
                WHERE dv.dv_estado = 1";
        
        if ($su_id) {
            $sql .= " AND v.su_id = :su_id";
        }
        
        $sql .= " GROUP BY m.med_id, m.med_nombre_quimico, s.su_nombre, s.su_id
                ORDER BY cantidad_vendida DESC LIMIT 6";
        
        $stmt = mainModel::conectar()->prepare($sql);
        
        if ($su_id) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtener_ventas_mensuales_controller($su_id = null)
    {
        $sql = "SELECT 
                    DATE_FORMAT(v.ve_fecha_emision, '%Y-%m') as mes,
                    MONTH(v.ve_fecha_emision) as num_mes,
                    YEAR(v.ve_fecha_emision) as año,
                    SUM(v.ve_total) as total_mes,
                    COUNT(v.ve_id) as cantidad_ventas,
                    s.su_nombre
                FROM ventas v
                JOIN sucursales s ON v.su_id = s.su_id
                WHERE v.ve_estado = 1";
        
        if ($su_id) {
            $sql .= " AND v.su_id = :su_id";
        }
        
        $sql .= " GROUP BY DATE_FORMAT(v.ve_fecha_emision, '%Y-%m'), MONTH(v.ve_fecha_emision), YEAR(v.ve_fecha_emision), s.su_nombre, s.su_id
                ORDER BY v.ve_fecha_emision DESC LIMIT 12";
        
        $stmt = mainModel::conectar()->prepare($sql);
        
        if ($su_id) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }
        
        $stmt->execute();
        return array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function contar_vencimientos_por_estado_controller($su_id = null)
    {
        $sql = "SELECT 
                    CASE 
                        WHEN lm.lm_fecha_vencimiento < CURDATE() THEN 'expirado'
                        WHEN lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'proximo'
                        ELSE 'disponible'
                    END as estado,
                    COUNT(*) as cantidad
                FROM lote_medicamento lm
                WHERE lm.lm_estado IN ('activo', 'terminado')
                AND lm.lm_fecha_vencimiento IS NOT NULL";
        
        if ($su_id) {
            $sql .= " AND lm.su_id = :su_id";
        }
        
        $sql .= " GROUP BY estado";
        
        $stmt = mainModel::conectar()->prepare($sql);
        
        if ($su_id) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtener_kpis_periodo_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null)
    {
        $where = "v.ve_estado = 1 AND dv.dv_estado = 1";
        $params = [];

        if ($su_id) {
            $where .= " AND v.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('v.ve_fecha_emision', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    COALESCE(SUM(v.ve_total), 0) as ventas_totales,
                    COUNT(DISTINCT v.ve_id) as transacciones,
                    COALESCE(SUM(dv.dv_cantidad), 0) as unidades_vendidas,
                    COALESCE(SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)), 0) as costo_total
                FROM ventas v
                JOIN detalle_venta dv ON dv.ve_id = v.ve_id
                LEFT JOIN lote_medicamento lm ON dv.lm_id = lm.lm_id
                WHERE {$where}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $current = $stmt->fetch(PDO::FETCH_ASSOC);

        $current['margen_bruto'] = $current['ventas_totales'] > 0 
            ? round(($current['ventas_totales'] - $current['costo_total']) / $current['ventas_totales'] * 100, 1)
            : 0;

        $prevWhere = $where;
        $prevParams = $params;
        if (strpos($fechaCondition, 'DATE_SUB') !== false || strpos($fechaCondition, 'DATE_ADD') !== false || strpos($fechaCondition, 'BETWEEN') !== false) {
            if ($periodo === 'hoy') {
                $prevWhere = preg_replace('/v\.ve_fecha_emision\s*(>=|<=|=)\s*CURDATE\(\)/', 'v.ve_fecha_emision = DATE_SUB(CURDATE(), INTERVAL 1 DAY)', $prevWhere);
            } elseif ($periodo === 'ayer') {
                $prevWhere = preg_replace('/v\.ve_fecha_emision\s*(>=|<=|=)\s*DATE_SUB\(CURDATE\(\), INTERVAL 1 DAY\)/', 'v.ve_fecha_emision = DATE_SUB(CURDATE(), INTERVAL 2 DAY)', $prevWhere);
            } elseif (preg_match('/DATE_SUB\(CURDATE\(\), INTERVAL (\d+) DAY\)/', $fechaCondition, $m)) {
                $days = (int)$m[1];
                $prevDays = $days * 2;
                $prevWhere = preg_replace('/DATE_SUB\(CURDATE\(\), INTERVAL \d+ DAY\)/', "DATE_SUB(CURDATE(), INTERVAL {$prevDays} DAY)", $prevWhere);
            } elseif (preg_match('/DATE_SUB\(CURDATE\(\), INTERVAL (\d+) MONTH\)/', $fechaCondition, $m)) {
                $months = (int)$m[1];
                $prevMonths = $months * 2;
                $prevWhere = preg_replace('/DATE_SUB\(CURDATE\(\), INTERVAL \d+ MONTH\)/', "DATE_SUB(CURDATE(), INTERVAL {$prevMonths} MONTH)", $prevWhere);
            } elseif ($periodo === 'mes') {
                $prevWhere = preg_replace('/v\.ve_fecha_emision\s*>=\s*DATE_FORMAT\(CURDATE\(\), \'%Y-%m-01\'\)/', "v.ve_fecha_emision >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01') AND v.ve_fecha_emision < DATE_FORMAT(CURDATE(), '%Y-%m-01')", $prevWhere);
            } elseif ($periodo === 'mes-prev') {
                $prevWhere = preg_replace('/v\.ve_fecha_emision\s*>=\s*DATE_FORMAT\(DATE_SUB\(CURDATE\(\), INTERVAL 1 MONTH\), \'%Y-%m-01\'\)/', "v.ve_fecha_emision >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 2 MONTH), '%Y-%m-01') AND v.ve_fecha_emision < DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01')", $prevWhere);
            }
        }

        $prevSql = "SELECT 
                        COALESCE(SUM(v.ve_total), 0) as ventas_totales,
                        COUNT(DISTINCT v.ve_id) as transacciones,
                        COALESCE(SUM(dv.dv_cantidad), 0) as unidades_vendidas,
                        COALESCE(SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)), 0) as costo_total
                    FROM ventas v
                    JOIN detalle_venta dv ON dv.ve_id = v.ve_id
                    LEFT JOIN lote_medicamento lm ON dv.lm_id = lm.lm_id
                    WHERE {$prevWhere}";

        $stmt = mainModel::conectar()->prepare($prevSql);
        foreach ($prevParams as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $prev = $stmt->fetch(PDO::FETCH_ASSOC);

        $prev['margen_bruto'] = $prev['ventas_totales'] > 0
            ? round(($prev['ventas_totales'] - $prev['costo_total']) / $prev['ventas_totales'] * 100, 1)
            : 0;

        return [
            'current' => $current,
            'previous' => $prev
        ];
    }

    public static function obtener_alertas_controller($su_id = null, $limit = 20)
    {
        $where = "lm.lm_estado = 'activo'";
        $params = [];

        if ($su_id) {
            $where .= " AND lm.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $sql = "SELECT 
                    lm.lm_id,
                    m.med_id,
                    m.med_nombre_quimico,
                    lm.lm_numero_lote,
                    lm.lm_fecha_vencimiento,
                    lm.lm_cant_actual_unidades,
                    lm.lm_precio_costo,
                    lm.lm_cant_blister,
                    lm.lm_cant_unidad,
                    s.su_id,
                    s.su_nombre,
                    i.inv_minimo,
                    i.inv_total_unidades,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                    CASE
                        WHEN lm.lm_fecha_vencimiento < CURDATE() THEN 'expirado'
                        WHEN lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'proximo'
                        ELSE 'vigente'
                    END as estado_vencimiento
                FROM lote_medicamento lm
                JOIN medicamento m ON lm.med_id = m.med_id
                JOIN sucursales s ON lm.su_id = s.su_id
                LEFT JOIN inventarios i ON i.med_id = m.med_id AND i.su_id = lm.su_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                WHERE {$where}
                ORDER BY 
                    CASE
                        WHEN lm.lm_fecha_vencimiento < CURDATE() THEN 0
                        WHEN lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1
                        ELSE 2
                    END,
                    lm.lm_fecha_vencimiento ASC,
                    i.inv_total_unidades ASC
                LIMIT {$limit}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $alerts = [];
        foreach ($lotes as $lote) {
            $dias = 0;
            if ($lote['lm_fecha_vencimiento']) {
                $fechaVenc = new DateTime($lote['lm_fecha_vencimiento']);
                $hoy = new DateTime();
                $dias = $fechaVenc->diff($hoy)->days;
            }

            $costoUnitario = ($lote['lm_cant_blister'] ?? 1) && ($lote['lm_cant_unidad'] ?? 1)
                ? (($lote['lm_precio_costo'] ?? 0) / (($lote['lm_cant_blister'] ?? 1) * ($lote['lm_cant_unidad'] ?? 1)))
                : 0;
            $riesgo = $lote['lm_cant_actual_unidades'] * $costoUnitario;

            if ($lote['estado_vencimiento'] === 'expirado') {
                $alerts[] = [
                    'tipo' => 'expirado',
                    'icon' => 'close-circle-outline',
                    'titulo' => "{$lote['med_nombre_quimico']} — Lote {$lote['lm_numero_lote']}",
                    'meta' => [
                        "Sucursal: {$lote['su_nombre']}",
                        "Caducado: " . date('d/m/Y', strtotime($lote['lm_fecha_vencimiento'])) . " ({$dias} días)",
                        "{$lote['lm_cant_actual_unidades']} u. (Caja x" . (($lote['lm_cant_blister'] ?? 1) * ($lote['lm_cant_unidad'] ?? 1)) . ")"
                    ],
                    'accion' => "inventarioLista/{$lote['su_id']}/?buscar=" . urlencode($lote['med_nombre_quimico']),
                    'accion_text' => 'Ver en inventario'
                ];
            } elseif ($lote['estado_vencimiento'] === 'proximo') {
                $alerts[] = [
                    'tipo' => 'proximo',
                    'icon' => 'time-outline',
                    'titulo' => "{$lote['med_nombre_quimico']} — Lote {$lote['lm_numero_lote']}",
                    'meta' => [
                        "Sucursal: {$lote['su_nombre']}",
                        "Vence en {$dias} días (" . date('d/m/Y', strtotime($lote['lm_fecha_vencimiento'])) . ")",
                        "{$lote['lm_cant_actual_unidades']} u. (Caja x" . (($lote['lm_cant_blister'] ?? 1) * ($lote['lm_cant_unidad'] ?? 1)) . ")"
                    ],
                    'accion' => "inventarioLista/{$lote['su_id']}/?buscar=" . urlencode($lote['med_nombre_quimico']),
                    'accion_text' => 'Ver en inventario'
                ];
            }
        }

        $stockWhere = "i.inv_minimo > 0 AND i.inv_total_unidades >= 0";
        $stockParams = [];
        if ($su_id) {
            $stockWhere .= " AND i.su_id = :su_id";
            $stockParams[':su_id'] = $su_id;
        }

        $sqlStock = "SELECT 
                        i.inv_id,
                        m.med_id,
                        m.med_nombre_quimico,
                        i.inv_total_unidades,
                        i.inv_minimo,
                        s.su_id,
                        s.su_nombre,
                        COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                        COALESCE((SELECT MIN(lm.lm_cant_blister * lm.lm_cant_unidad) FROM lote_medicamento lm WHERE lm.med_id = m.med_id AND lm.su_id = s.su_id AND lm.lm_estado = 'activo' AND lm.lm_cant_blister IS NOT NULL AND lm.lm_cant_unidad IS NOT NULL), 1) AS tam_paquete
                    FROM inventarios i
                    JOIN medicamento m ON i.med_id = m.med_id
                    JOIN sucursales s ON i.su_id = s.su_id
                    LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                    WHERE {$stockWhere}
                    ORDER BY 
                        CASE 
                            WHEN i.inv_total_unidades <= 0 THEN 0
                            WHEN i.inv_total_unidades < i.inv_minimo THEN 1
                            ELSE 2
                        END,
                        i.inv_total_unidades ASC
                    LIMIT 50";

        $stmt = mainModel::conectar()->prepare($sqlStock);
        foreach ($stockParams as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $stock = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($stock as $item) {
            if ($item['inv_total_unidades'] > 0 && $item['inv_total_unidades'] < $item['inv_minimo']) {
                $pct = $item['inv_minimo'] > 0 ? round(($item['inv_total_unidades'] / $item['inv_minimo']) * 100) : 0;
                $deficit = $item['inv_minimo'] - $item['inv_total_unidades'];
                $alerts[] = [
                    'tipo' => 'bajo_stock',
                    'icon' => 'trending-down-outline',
                    'titulo' => $item['med_nombre_quimico'],
                    'meta' => [
                        "Sucursal: {$item['su_nombre']}",
                        "Stock: {$item['inv_total_unidades']} u. / Mín: {$item['inv_minimo']} u. ({$pct}%)",
                        "{$item['inv_total_unidades']} u. (Caja x" . (int)($item['tam_paquete'] ?? 1) . ")"
                    ],
                    'accion' => "inventarioLista/{$item['su_id']}/?buscar=" . urlencode($item['med_nombre_quimico']),
                    'accion_text' => 'Ver en inventario'
                ];
            }
        }

        $reorderSql = "SELECT 
                            i.inv_id,
                            m.med_id,
                            m.med_nombre_quimico,
                            i.inv_total_unidades,
                            i.inv_minimo,
                            i.inv_maximo,
                            s.su_id,
                            s.su_nombre,
                            COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                            (SELECT MIN(lm.lm_fecha_vencimiento) FROM lote_medicamento lm WHERE lm.med_id = m.med_id AND lm.su_id = s.su_id AND lm.lm_estado = 'activo' AND lm.lm_fecha_vencimiento IS NOT NULL) AS prox_vencimiento,
                            COALESCE((SELECT MIN(lm.lm_cant_blister * lm.lm_cant_unidad) FROM lote_medicamento lm WHERE lm.med_id = m.med_id AND lm.su_id = s.su_id AND lm.lm_estado = 'activo' AND lm.lm_cant_blister IS NOT NULL AND lm.lm_cant_unidad IS NOT NULL), 1) AS tam_paquete
                        FROM inventarios i
                        JOIN medicamento m ON i.med_id = m.med_id
                        JOIN sucursales s ON i.su_id = s.su_id
                        LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                        WHERE i.inv_total_unidades > 0
                        AND i.inv_total_unidades < i.inv_minimo
                        AND i.inv_maximo > 0
                        " . ($su_id ? " AND i.su_id = :su_id" : "") . "
                        ORDER BY i.inv_total_unidades ASC
                        LIMIT 10";

        $stmt = mainModel::conectar()->prepare($reorderSql);
        if ($su_id) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }
        $stmt->execute();
        $reorder = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($reorder as $item) {
            $sugerido = min($item['inv_maximo'] - $item['inv_total_unidades'], $item['inv_minimo'] * 2);
            if ($sugerido > 0) {
                $proxVenc = $item['prox_vencimiento'] ? date('d/m/Y', strtotime($item['prox_vencimiento'])) : 'N/A';
                $alerts[] = [
                    'tipo' => 'reorder',
                    'icon' => 'refresh-outline',
                    'titulo' => "{$item['med_nombre_quimico']} — Reabastecimiento sugerido",
                    'meta' => [
                        "Sucursal: {$item['su_nombre']}",
                        "Stock: {$item['inv_total_unidades']} u. / Mín: {$item['inv_minimo']} u.",
                        "{$item['inv_total_unidades']} u. (Caja x" . (int)($item['tam_paquete'] ?? 1) . ")",
                        "Sugerido: {$sugerido} u. (hasta máximo {$item['inv_maximo']})",
                        "Proveedor: {$item['proveedor']}",
                        "Próx. vencimiento: {$proxVenc}"
                    ],
                    'accion' => "inventarioLista/{$item['su_id']}/?buscar=" . urlencode($item['med_nombre_quimico']),
                    'accion_text' => 'Ver en inventario'
                ];
            }
        }

        usort($alerts, function($a, $b) {
            $order = ['expirado' => 0, 'proximo' => 1, 'bajo_stock' => 2, 'reorder' => 3];
            return ($order[$a['tipo']] ?? 99) - ($order[$b['tipo']] ?? 99);
        });

        return array_slice($alerts, 0, $limit);
    }

    public static function obtener_top_margen_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null, $limit = 15)
    {
        $where = "v.ve_estado = 1 AND dv.dv_estado = 1";
        $params = [];

        if ($su_id) {
            $where .= " AND v.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('v.ve_fecha_emision', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    m.med_id,
                    m.med_nombre_quimico,
                    m.med_presentacion,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                    SUM(dv.dv_cantidad) as unidades_vendidas,
                    SUM(dv.dv_subtotal) as ingreso,
                    SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)) as costo_total,
                    (SUM(dv.dv_subtotal) - SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0))) as margen_bs,
                    CASE 
                        WHEN SUM(dv.dv_subtotal) > 0 
                        THEN ROUND((SUM(dv.dv_subtotal) - SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0))) / SUM(dv.dv_subtotal) * 100, 1)
                        ELSE 0 
                    END as margen_pct,
                    COALESCE(i.inv_total_unidades, 0) as stock_actual
                FROM detalle_venta dv
                JOIN ventas v ON dv.ve_id = v.ve_id
                JOIN medicamento m ON dv.med_id = m.med_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                LEFT JOIN lote_medicamento lm ON dv.lm_id = lm.lm_id
                LEFT JOIN inventarios i ON i.med_id = m.med_id AND i.su_id = v.su_id
                WHERE {$where}
                GROUP BY m.med_id, m.med_nombre_quimico, m.med_presentacion, p.pr_razon_social, p.pr_nombre_comercial, i.inv_total_unidades
                HAVING unidades_vendidas > 0
                ORDER BY margen_bs DESC
                LIMIT {$limit}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtener_top_unidades_vendidas_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null, $limit = 15)
    {
        $where = "v.ve_estado = 1 AND dv.dv_estado = 1";
        $params = [];

        if ($su_id) {
            $where .= " AND v.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('v.ve_fecha_emision', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    m.med_id,
                    m.med_nombre_quimico,
                    m.med_presentacion,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                    SUM(dv.dv_cantidad) as unidades_vendidas,
                    SUM(dv.dv_subtotal) as ingreso,
                    CASE 
                        WHEN SUM(dv.dv_cantidad) > 0 
                        THEN ROUND(SUM(dv.dv_subtotal) / SUM(dv.dv_cantidad), 2)
                        ELSE 0 
                    END as ticket_promedio,
                    COALESCE(i.inv_total_unidades, 0) as stock_actual
                FROM detalle_venta dv
                JOIN ventas v ON dv.ve_id = v.ve_id
                JOIN medicamento m ON dv.med_id = m.med_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                LEFT JOIN inventarios i ON i.med_id = m.med_id AND i.su_id = v.su_id
                WHERE {$where}
                GROUP BY m.med_id, m.med_nombre_quimico, m.med_presentacion, p.pr_razon_social, p.pr_nombre_comercial, i.inv_total_unidades
                HAVING unidades_vendidas > 0
                ORDER BY unidades_vendidas DESC
                LIMIT {$limit}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $i => &$row) {
            $row['posicion'] = $i + 1;
        }
        return $rows;
    }

    public static function obtener_comparativo_sucursales_controller($periodo = '30d', $fecha_desde = null, $fecha_hasta = null)
    {
        $where = "v.ve_estado = 1 AND dv.dv_estado = 1";
        $params = [];

        $fechaCondition = self::buildFechaCondition('v.ve_fecha_emision', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    s.su_id,
                    s.su_nombre,
                    COALESCE(SUM(v.ve_total), 0) as ventas_totales,
                    COUNT(DISTINCT v.ve_id) as transacciones,
                    CASE 
                        WHEN COUNT(DISTINCT v.ve_id) > 0 
                        THEN ROUND(SUM(v.ve_total) / COUNT(DISTINCT v.ve_id), 2)
                        ELSE 0 
                    END as ticket_promedio,
                    CASE 
                        WHEN COALESCE(SUM(v.ve_total), 0) > 0 
                        THEN ROUND((COALESCE(SUM(v.ve_total), 0) - COALESCE(SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)), 0)) / COALESCE(SUM(v.ve_total), 0) * 100, 1)
                        ELSE 0 
                    END as margen_bruto
                FROM sucursales s
                LEFT JOIN ventas v ON v.su_id = s.su_id AND v.ve_estado = 1
                LEFT JOIN detalle_venta dv ON dv.ve_id = v.ve_id AND dv.dv_estado = 1
                LEFT JOIN lote_medicamento lm ON dv.lm_id = lm.lm_id
                WHERE s.su_estado = 1
                " . ($fechaCondition ? " AND " . str_replace('v.ve_fecha_emision', 'v.ve_fecha_emision', $fechaCondition) : "") . "
                GROUP BY s.su_id, s.su_nombre
                ORDER BY ventas_totales DESC";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $i => &$row) {
            if ($i === 0) $row['badge'] = 'Principal';
            elseif ($i === 1) $row['badge'] = 'Sucursal';
            elseif ($i === 2) $row['badge'] = 'Sucursal';
            else $row['badge'] = 'Sucursal';
        }
        return $rows;
    }

    public static function obtener_ultimas_compras_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null, $limit = 50)
    {
        $where = "c.co_estado = 1 AND dc.dc_estado = 1";
        $params = [];

        if ($su_id) {
            $where .= " AND c.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('c.co_creado_en', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    DATE(c.co_creado_en) as fecha,
                    COALESCE(lp.pr_razon_social, lp.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                    m.med_nombre_quimico,
                    lm.lm_numero_lote,
                    dc.dc_cantidad as unidades,
                    COUNT(DISTINCT lm.lm_id) as num_lotes,
                    (dc.dc_cantidad * COALESCE(dc.dc_precio_unitario, 0)) as monto,
                    c.co_numero as n_compra
                FROM compras c
                JOIN detalle_compra dc ON dc.co_id = c.co_id
                JOIN medicamento m ON dc.med_id = m.med_id
                LEFT JOIN lote_medicamento lm ON dc.lm_id = lm.lm_id
                LEFT JOIN proveedores lp ON lm.pr_id = lp.pr_id
                WHERE {$where}
                ORDER BY c.co_creado_en DESC
                LIMIT {$limit}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['fecha_fmt'] = date('d/m/Y', strtotime($row['fecha']));
            $row['producto_lote'] = $row['med_nombre_quimico'] . ' · ' . ($row['lm_numero_lote'] ?? 'S/L');
        }
        return $rows;
    }

    public static function obtener_mermas_periodo_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null, $limit = 15)
    {
        $where = "1=1";
        $params = [];

        if ($su_id) {
            $where .= " AND m.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('m.me_fecha', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    m.me_id,
                    m.me_fecha,
                    m.me_cantidad,
                    m.me_motivo,
                    med.med_nombre_quimico,
                    lm.lm_numero_lote,
                    s.su_nombre,
                    COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0) as precio_costo_unitario,
                    (m.me_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)) as valor_costo
                FROM merma m
                JOIN medicamento med ON m.med_id = med.med_id
                JOIN lote_medicamento lm ON m.lm_id = lm.lm_id
                JOIN sucursales s ON m.su_id = s.su_id
                WHERE {$where}
                ORDER BY m.me_fecha DESC
                LIMIT {$limit}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['fecha_fmt'] = date('d/m/Y', strtotime($row['me_fecha']));
            $row['producto_lote'] = $row['med_nombre_quimico'] . ' · ' . $row['lm_numero_lote'];
            $motivoLower = strtolower($row['me_motivo']);
            if (strpos($motivoLower, 'caduc') !== false) $row['motivo_class'] = 'caducado';
            elseif (strpos($motivoLower, 'dañ') !== false || strpos($motivoLower, 'dan') !== false) $row['motivo_class'] = 'danado';
            elseif (strpos($motivoLower, 'muestra') !== false) $row['motivo_class'] = 'muestra';
            elseif (strpos($motivoLower, 'robo') !== false) $row['motivo_class'] = 'robo';
            else $row['motivo_class'] = '';
            $row['motivo_display'] = $row['me_motivo'];
        }
        return $rows;
    }

    public static function obtener_cajas_cerradas_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null, $limit = 10)
    {
        $where = "c.caja_cerrado_en IS NOT NULL";
        $params = [];

        if ($su_id) {
            $where .= " AND c.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('c.caja_cerrado_en', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    c.caja_id,
                    c.caja_saldo_inicial,
                    c.caja_saldo_final,
                    c.caja_creado_en,
                    c.caja_cerrado_en,
                    u.us_nombres,
                    u.us_apellido_paterno,
                    s.su_nombre,
                    (c.caja_saldo_final - c.caja_saldo_inicial) AS diferencia_arqueo,
                    COALESCE(SUM(CASE WHEN mc.mc_tipo = 'venta' THEN mc.mc_monto ELSE 0 END), 0) AS total_ventas
                FROM caja c
                INNER JOIN usuarios u ON c.us_id = u.us_id
                INNER JOIN sucursales s ON c.su_id = s.su_id
                LEFT JOIN movimiento_caja mc ON c.caja_id = mc.caja_id
                WHERE {$where}
                GROUP BY c.caja_id
                ORDER BY c.caja_cerrado_en DESC
                LIMIT {$limit}";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['fecha_fmt'] = date('d/m', strtotime($row['caja_cerrado_en']));
            $row['cajero'] = $row['us_nombres'] . ' ' . $row['us_apellido_paterno'];
            $diferencia = (float)$row['diferencia_arqueo'];
            if ($diferencia > 0) {
                $row['diferencia_class'] = 'bdan-sm';
                $row['diferencia_display'] = '+' . number_format($diferencia, 0);
            } elseif ($diferencia < 0) {
                $row['diferencia_class'] = 'bdan-sm';
                $row['diferencia_display'] = number_format($diferencia, 0);
            } else {
                $row['diferencia_class'] = 'bgr-sm';
                $row['diferencia_display'] = '0';
            }
        }
        return $rows;
    }

    public static function obtener_ventas_margen_diario_controller($su_id = null, $periodo = '30d', $fecha_desde = null, $fecha_hasta = null)
    {
        $where = "v.ve_estado = 1 AND dv.dv_estado = 1";
        $params = [];

        if ($su_id) {
            $where .= " AND v.su_id = :su_id";
            $params[':su_id'] = $su_id;
        }

        $fechaCondition = self::buildFechaCondition('v.ve_fecha_emision', $periodo, $fecha_desde, $fecha_hasta);
        if ($fechaCondition) {
            $where .= " AND " . $fechaCondition;
        }

        $sql = "SELECT 
                    DATE(v.ve_fecha_emision) as fecha,
                    COALESCE(SUM(v.ve_total), 0) as ventas_dia,
                    COALESCE(SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)), 0) as costo_dia,
                    CASE 
                        WHEN COALESCE(SUM(v.ve_total), 0) > 0 
                        THEN ROUND((COALESCE(SUM(v.ve_total), 0) - COALESCE(SUM(dv.dv_cantidad * COALESCE(lm.lm_precio_costo / NULLIF(lm.lm_cant_blister * lm.lm_cant_unidad, 0), 0)), 0)) / COALESCE(SUM(v.ve_total), 0) * 100, 1)
                        ELSE 0 
                    END as margen_pct
                FROM ventas v
                JOIN detalle_venta dv ON dv.ve_id = v.ve_id
                LEFT JOIN lote_medicamento lm ON dv.lm_id = lm.lm_id
                WHERE {$where}
                GROUP BY DATE(v.ve_fecha_emision)
                ORDER BY DATE(v.ve_fecha_emision) ASC";

        $stmt = mainModel::conectar()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function buildFechaCondition($campo, $periodo, $fecha_desde = null, $fecha_hasta = null)
    {
        switch ($periodo) {
            case 'hoy':
                return "DATE({$campo}) = CURDATE()";
            case 'ayer':
                return "DATE({$campo}) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
            case '7d':
                return "DATE({$campo}) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            case '30d':
                return "DATE({$campo}) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
            case 'mes':
                return "DATE({$campo}) >= DATE_FORMAT(CURDATE(), '%Y-%m-01')";
            case 'mes-prev':
                return "DATE({$campo}) >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01') AND DATE({$campo}) < DATE_FORMAT(CURDATE(), '%Y-%m-01')";
            case 'custom':
                $conds = [];
                if ($fecha_desde) $conds[] = "DATE({$campo}) >= '" . $fecha_desde . "'";
                if ($fecha_hasta) $conds[] = "DATE({$campo}) <= '" . $fecha_hasta . "'";
                return count($conds) > 0 ? implode(' AND ', $conds) : null;
            default:
                return "DATE({$campo}) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
    }
}