<?php

require_once "mainModel.php";

class inventarioModel extends mainModel
{
    protected static function datos_inventario_model($inicio, $registros, $filtros = [])
    {
        // Determinar si es vista agregada
        $es_agregada = empty($filtros['su_id']);

        if ($es_agregada) {
            $sql = "
                SELECT
                    CONCAT('-', m.med_id) AS inv_id,
                    m.med_id,
                    NULL AS su_id,
                    SUM(i.inv_total_cajas) AS inv_total_cajas,
                    SUM(i.inv_total_unidades) AS inv_total_unidades,
                    SUM(i.inv_total_valorado) AS inv_total_valorado,
                    MIN(i.inv_minimo) AS inv_minimo,
                    MAX(i.inv_maximo) AS inv_maximo,
                    MAX(i.inv_actualizado_en) AS inv_actualizado_en,
                    m.med_nombre_quimico,
                    m.med_principio_activo,
                    m.med_presentacion,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                    COALESCE(ff.ff_nombre, '') AS forma_farmaceutica,
                    GROUP_CONCAT(DISTINCT s.su_nombre ORDER BY s.su_nombre SEPARATOR ', ') AS sucursal_nombre,
                    CASE
                        WHEN SUM(i.inv_total_unidades) = 0 THEN 'agotado'
                        WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < MIN(i.inv_minimo) THEN 'critico'
                        WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < (MIN(i.inv_minimo) * 1.5) THEN 'bajo'
                        WHEN MAX(i.inv_maximo) > 0 AND SUM(i.inv_total_unidades) > MAX(i.inv_maximo) THEN 'exceso'
                        ELSE 'normal'
                    END AS estado_stock,
                    (SELECT COUNT(*) FROM lote_medicamento lm WHERE lm.med_id = m.med_id AND lm.lm_estado = 'activo') AS lotes_activos,
                    (SELECT MIN(lm.lm_fecha_vencimiento) FROM lote_medicamento lm WHERE lm.med_id = m.med_id AND lm.lm_estado = 'activo' AND lm.lm_fecha_vencimiento IS NOT NULL) AS fecha_vencimiento_proximo
                FROM inventarios i
                INNER JOIN medicamento m ON m.med_id = i.med_id
                INNER JOIN sucursales s ON s.su_id = i.su_id
                LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                WHERE 1=1
            ";
        } else {
            $sql = "
                SELECT
                    i.inv_id,
                    i.med_id,
                    i.su_id,
                    i.inv_total_cajas,
                    i.inv_total_unidades,
                    i.inv_total_valorado,
                    i.inv_minimo,
                    i.inv_maximo,
                    i.inv_actualizado_en,
                    m.med_nombre_quimico,
                    m.med_principio_activo,
                    m.med_presentacion,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor,
                    COALESCE(ff.ff_nombre, '') AS forma_farmaceutica,
                    s.su_nombre AS sucursal_nombre,
                    CASE
                        WHEN i.inv_total_unidades = 0 THEN 'agotado'
                        WHEN i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo THEN 'critico'
                        WHEN i.inv_minimo > 0 AND i.inv_total_unidades < (i.inv_minimo * 1.5) THEN 'bajo'
                        WHEN i.inv_maximo > 0 AND i.inv_total_unidades > i.inv_maximo THEN 'exceso'
                        ELSE 'normal'
                    END AS estado_stock,
                    (SELECT COUNT(*) FROM lote_medicamento lm WHERE lm.med_id = i.med_id AND lm.su_id = i.su_id AND lm.lm_estado = 'activo') AS lotes_activos,
                    (SELECT MIN(lm.lm_fecha_vencimiento) FROM lote_medicamento lm WHERE lm.med_id = i.med_id AND lm.su_id = i.su_id AND lm.lm_estado = 'activo' AND lm.lm_fecha_vencimiento IS NOT NULL) AS fecha_vencimiento_proximo
                FROM inventarios i
                INNER JOIN medicamento m ON m.med_id = i.med_id
                INNER JOIN sucursales s ON s.su_id = i.su_id
                LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                WHERE 1=1
            ";
        }

        $params = [];

        // Filtro por sucursal
        if (!$es_agregada) {
            $sql .= " AND i.su_id = :su_id";
            $params[':su_id'] = (int)$filtros['su_id'];
        }

        // Filtro por búsqueda (por palabras: cada palabra debe aparecer en algún campo)
        if (!empty($filtros['busqueda'])) {
            $palabras = array_values(array_filter(array_map('trim', explode(' ', $filtros['busqueda'])), 'strlen'));
            foreach ($palabras as $i => $palabra) {
                $param = ":busqueda{$i}";
                $sql .= " AND (m.med_nombre_quimico LIKE $param OR m.med_principio_activo LIKE $param OR m.med_codigo_barras LIKE $param)";
                $params[$param] = '%' . $palabra . '%';
            }
        }

        // Filtro por forma farmacéutica
        if (!empty($filtros['forma'])) {
            $sql .= " AND m.ff_id = :forma";
            $params[':forma'] = (int)$filtros['forma'];
        }

        // Filtro por proveedor
        if (!empty($filtros['proveedor'])) {
            $sql .= " AND m.pr_id = :proveedor";
            $params[':proveedor'] = (int)$filtros['proveedor'];
        }

        // Filtro por estado (No agregada)
        if (!$es_agregada && !empty($filtros['estado'])) {
            switch ($filtros['estado']) {
                case 'agotado': $sql .= " AND i.inv_total_unidades = 0"; break;
                case 'critico': $sql .= " AND i.inv_total_unidades > 0 AND i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo"; break;
                case 'bajo': $sql .= " AND i.inv_total_unidades >= i.inv_minimo AND i.inv_total_unidades < (i.inv_minimo * 1.5) AND i.inv_total_unidades > 0 AND i.inv_minimo > 0"; break;
                case 'normal': $sql .= " AND i.inv_total_unidades >= (i.inv_minimo * 1.5) AND (i.inv_maximo IS NULL OR i.inv_maximo = 0 OR i.inv_total_unidades <= i.inv_maximo) AND i.inv_total_unidades > 0 AND i.inv_minimo > 0"; break;
                case 'exceso': $sql .= " AND i.inv_maximo > 0 AND i.inv_total_unidades > i.inv_maximo"; break;
                case 'sin_definir': $sql .= " AND (i.inv_minimo IS NULL OR i.inv_minimo = 0) AND i.inv_total_unidades > 0"; break;
            }
        }

        if ($es_agregada) {
            $sql .= " GROUP BY m.med_id, m.med_nombre_quimico, m.med_principio_activo, m.med_presentacion, ff.ff_nombre";
            
            // Filtro por estado (Agregada - HAVING)
            if (!empty($filtros['estado'])) {
                switch ($filtros['estado']) {
                    case 'agotado': $sql .= " HAVING SUM(i.inv_total_unidades) = 0"; break;
                    case 'critico': $sql .= " HAVING SUM(i.inv_total_unidades) > 0 AND MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < MIN(i.inv_minimo)"; break;
                    case 'bajo': $sql .= " HAVING SUM(i.inv_total_unidades) >= MIN(i.inv_minimo) AND SUM(i.inv_total_unidades) < (MIN(i.inv_minimo) * 1.5) AND SUM(i.inv_total_unidades) > 0 AND MIN(i.inv_minimo) > 0"; break;
                    case 'normal': $sql .= " HAVING SUM(i.inv_total_unidades) >= (MIN(i.inv_minimo) * 1.5) AND (MAX(i.inv_maximo) IS NULL OR MAX(i.inv_maximo) = 0 OR SUM(i.inv_total_unidades) <= MAX(i.inv_maximo)) AND SUM(i.inv_total_unidades) > 0 AND MIN(i.inv_minimo) > 0"; break;
                    case 'exceso': $sql .= " HAVING MAX(i.inv_maximo) > 0 AND SUM(i.inv_total_unidades) > MAX(i.inv_maximo)"; break;
                    case 'sin_definir': $sql .= " HAVING (MIN(i.inv_minimo) IS NULL OR MIN(i.inv_minimo) = 0) AND SUM(i.inv_total_unidades) > 0"; break;
                }
            }
        }

        $sql .= " ORDER BY m.med_nombre_quimico ASC LIMIT :inicio, :registros";

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);
        foreach ($params as $key => $value) { $stmt->bindValue($key, $value); }
        $stmt->bindParam(':inicio', $inicio, PDO::PARAM_INT);
        $stmt->bindParam(':registros', $registros, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt;
    }


    protected static function contar_inventarios_model($filtros = [])
    {
        // Determinar si es vista agregada
        $es_agregada = empty($filtros['su_id']);

        if ($es_agregada) {
            // Conteo para vista agregada (productos únicos)
            $sql = "
                SELECT COUNT(DISTINCT m.med_id) as total
                FROM inventarios i
                INNER JOIN medicamento m ON m.med_id = i.med_id
                INNER JOIN sucursales s ON s.su_id = i.su_id
                LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
                WHERE 1=1
            ";
        } else {
            // Conteo para vista normal (registros individuales)
            $sql = "
                SELECT COUNT(*) as total
                FROM inventarios i
                INNER JOIN medicamento m ON m.med_id = i.med_id
                INNER JOIN sucursales s ON s.su_id = i.su_id
                LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
                WHERE 1=1
            ";
        }

        $params = [];

        // Aplicar filtros comunes (búsqueda por palabras)
        if (!empty($filtros['busqueda'])) {
            $palabras = array_values(array_filter(array_map('trim', explode(' ', $filtros['busqueda'])), 'strlen'));
            foreach ($palabras as $i => $palabra) {
                $param = ":busqueda{$i}";
                $sql .= " AND (m.med_nombre_quimico LIKE $param OR m.med_principio_activo LIKE $param OR m.med_codigo_barras LIKE $param)";
                $params[$param] = '%' . $palabra . '%';
            }
        }

        if (!empty($filtros['forma'])) {
            $sql .= " AND m.ff_id = :forma";
            $params[':forma'] = (int)$filtros['forma'];
        }

        // Filtro por proveedor
        if (!empty($filtros['proveedor'])) {
            $sql .= " AND m.pr_id = :proveedor";
            $params[':proveedor'] = (int)$filtros['proveedor'];
        }

        // Filtro por estado de stock
        if (!empty($filtros['estado'])) {
            if ($es_agregada) {
                // Filtros para vista agregada
                switch ($filtros['estado']) {
                    case 'agotado':
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) = 0";
                        break;

                    case 'critico':
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT MIN(i2.inv_minimo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) < (
                            SELECT MIN(i2.inv_minimo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        )";
                        break;

                    case 'bajo':
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT MIN(i2.inv_minimo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) >= (
                            SELECT MIN(i2.inv_minimo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        )";
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) < (
                            SELECT MIN(i2.inv_minimo) * 1.5
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        )";
                        break;

                    case 'normal':
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT MIN(i2.inv_minimo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) >= (
                            SELECT MIN(i2.inv_minimo) * 1.5
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        )";
                        $sql .= " AND (
                            SELECT CASE
                                WHEN MAX(i2.inv_maximo) IS NULL OR MAX(i2.inv_maximo) = 0 THEN 1
                                WHEN SUM(i2.inv_total_unidades) <= MAX(i2.inv_maximo) THEN 1
                                ELSE 0
                            END
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) = 1";
                        break;

                    case 'exceso':
                        $sql .= " AND (
                            SELECT MAX(i2.inv_maximo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > (
                            SELECT MAX(i2.inv_maximo)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        )";
                        break;

                    case 'sin_definir':
                        $sql .= " AND (
                            (SELECT MIN(i2.inv_minimo) FROM inventarios i2 WHERE i2.med_id = m.med_id) IS NULL 
                            OR 
                            (SELECT MIN(i2.inv_minimo) FROM inventarios i2 WHERE i2.med_id = m.med_id) = 0
                        )";
                        $sql .= " AND (
                            SELECT SUM(i2.inv_total_unidades)
                            FROM inventarios i2
                            WHERE i2.med_id = m.med_id
                        ) > 0";
                        break;
                }
            } else {
                // Filtros para vista normal
                if (!empty($filtros['su_id'])) {
                    $sql .= " AND i.su_id = :su_id";
                    $params[':su_id'] = (int)$filtros['su_id'];
                }

                switch ($filtros['estado']) {
                    case 'agotado':
                        $sql .= " AND i.inv_total_unidades = 0";
                        break;

                    case 'critico':
                        $sql .= " AND i.inv_total_unidades > 0";
                        $sql .= " AND i.inv_minimo > 0";
                        $sql .= " AND i.inv_total_unidades < i.inv_minimo";
                        break;

                    case 'bajo':
                        $sql .= " AND i.inv_total_unidades > 0";
                        $sql .= " AND i.inv_minimo > 0";
                        $sql .= " AND i.inv_total_unidades >= i.inv_minimo";
                        $sql .= " AND i.inv_total_unidades < (i.inv_minimo * 1.5)";
                        break;

                    case 'normal':
                        $sql .= " AND i.inv_total_unidades > 0";
                        $sql .= " AND i.inv_minimo > 0";
                        $sql .= " AND i.inv_total_unidades >= (i.inv_minimo * 1.5)";
                        $sql .= " AND (i.inv_maximo IS NULL OR i.inv_maximo = 0 OR i.inv_total_unidades <= i.inv_maximo)";
                        break;

                    case 'exceso':
                        $sql .= " AND i.inv_maximo > 0";
                        $sql .= " AND i.inv_total_unidades > i.inv_maximo";
                        break;

                    case 'sin_definir':
                        $sql .= " AND (i.inv_minimo IS NULL OR i.inv_minimo = 0)";
                        $sql .= " AND i.inv_total_unidades > 0";
                        break;
                }
            }
        } else {
            // Si no hay filtro de estado pero sí hay filtro de sucursal
            if (!$es_agregada) {
                $sql .= " AND i.su_id = :su_id";
                $params[':su_id'] = (int)$filtros['su_id'];
            }
        }

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$resultado['total'];
    }

    protected static function detalle_inventario_con_lotes_model($inv_id)
    {
        // Si es un ID negativo, es una vista agregada
        if ($inv_id < 0) {
            return self::detalle_inventario_agregado_model(abs($inv_id));
        }

        $sql = "
            SELECT
                i.*,
                m.med_nombre_quimico,
                m.med_principio_activo,
                m.med_presentacion,
                m.med_codigo_barras,
                m.med_accion_farmacologica,
                ff.ff_nombre AS forma_farmaceutica,
                uf.uf_nombre AS uso_farmacologico,
                vd.vd_nombre AS via_administracion,
                s.su_nombre AS sucursal_nombre,
                -- Obtener proveedor desde los lotes activos
                COALESCE((
                    SELECT COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor')
                    FROM lote_medicamento lm
                    INNER JOIN proveedores p ON p.pr_id = lm.pr_id
                    WHERE lm.med_id = i.med_id
                    AND lm.su_id = i.su_id
                    AND lm.lm_estado = 'activo'
                    AND lm.pr_id IS NOT NULL
                    LIMIT 1
                ), 'Proveedor eliminado') AS proveedor
            FROM inventarios i
            INNER JOIN medicamento m ON m.med_id = i.med_id
            INNER JOIN sucursales s ON s.su_id = i.su_id
            LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
            LEFT JOIN uso_farmacologico uf ON uf.uf_id = m.uf_id
            LEFT JOIN via_de_administracion vd ON vd.vd_id = m.vd_id
            WHERE i.inv_id = :inv_id
            LIMIT 1
        ";

        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->bindParam(':inv_id', $inv_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt;
    }

    /**
     * Obtener detalle de inventario agregado (sin filtro de sucursal)
     */
    protected static function detalle_inventario_agregado_model($med_id)
    {
        $sql = "
            SELECT
                CONCAT('-', m.med_id) AS inv_id,
                m.med_id,
                NULL AS su_id,
                SUM(i.inv_total_cajas) AS inv_total_cajas,
                SUM(i.inv_total_unidades) AS inv_total_unidades,
                SUM(i.inv_total_valorado) AS inv_total_valorado,
                MIN(i.inv_minimo) AS inv_minimo,
                MAX(i.inv_maximo) AS inv_maximo,
                MAX(i.inv_actualizado_en) AS inv_actualizado_en,
                m.med_nombre_quimico,
                m.med_principio_activo,
                m.med_presentacion,
                m.med_codigo_barras,
                m.med_accion_farmacologica,
                ff.ff_nombre AS forma_farmaceutica,
                uf.uf_nombre AS uso_farmacologico,
                vd.vd_nombre AS via_administracion,
                GROUP_CONCAT(DISTINCT s.su_nombre ORDER BY s.su_nombre SEPARATOR ', ') AS sucursal_nombre,
                -- Obtener proveedor desde los lotes activos
                COALESCE((
                    SELECT COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor')
                    FROM lote_medicamento lm
                    INNER JOIN proveedores p ON p.pr_id = lm.pr_id
                    WHERE lm.med_id = m.med_id
                    AND lm.lm_estado = 'activo'
                    AND lm.pr_id IS NOT NULL
                    GROUP BY lm.pr_id
                    ORDER BY COUNT(*) DESC
                    LIMIT 1
                ), 'Proveedor eliminado') AS proveedor
            FROM inventarios i
            INNER JOIN medicamento m ON m.med_id = i.med_id
            INNER JOIN sucursales s ON s.su_id = i.su_id
            LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
            LEFT JOIN uso_farmacologico uf ON uf.uf_id = m.uf_id
            LEFT JOIN via_de_administracion vd ON vd.vd_id = m.vd_id
            WHERE m.med_id = :med_id
            GROUP BY m.med_id, m.med_nombre_quimico, m.med_principio_activo, m.med_presentacion,
                     m.med_codigo_barras, m.med_accion_farmacologica, ff.ff_nombre,
                     uf.uf_nombre, vd.vd_nombre
            LIMIT 1
        ";

        $stmt = mainModel::conectar()->prepare($sql);
        $stmt->bindParam(':med_id', $med_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt;
    }

    /**
     * Obtener lotes activos de un inventario
     */
    protected static function lotes_por_inventario_model($med_id, $su_id)
    {
        // Si su_id es NULL, es vista agregada - mostrar lotes de todas las sucursales
        if ($su_id === null || $su_id === 0) {
            $sql = "
                SELECT
                    lm.lm_id,
                    lm.lm_numero_lote,
                    lm.lm_cant_actual_cajas,
                    lm.lm_cant_actual_unidades,
                    lm.lm_precio_compra,
                    lm.lm_precio_venta,
                    lm.lm_costo_lista,
                    lm.lm_fecha_ingreso,
                    lm.lm_fecha_vencimiento,
                    lm.lm_estado,
                    s.su_nombre AS sucursal,
                    DATEDIFF(lm.lm_fecha_vencimiento, CURDATE()) AS dias_para_vencer,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor
                FROM lote_medicamento lm
                INNER JOIN sucursales s ON s.su_id = lm.su_id
                LEFT JOIN proveedores p ON p.pr_id = lm.pr_id
                WHERE lm.med_id = :med_id
                AND lm.lm_estado = 'activo'
                ORDER BY s.su_nombre, lm.lm_fecha_vencimiento ASC
            ";

            $stmt = mainModel::conectar()->prepare($sql);
            $stmt->bindParam(':med_id', $med_id, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt;
        } else {
            // Vista normal por sucursal
            $sql = "
                SELECT
                    lm.lm_id,
                    lm.lm_numero_lote,
                    lm.lm_cant_actual_cajas,
                    lm.lm_cant_actual_unidades,
                    lm.lm_precio_compra,
                    lm.lm_precio_venta,
                    lm.lm_costo_lista,
                    lm.lm_fecha_ingreso,
                    lm.lm_fecha_vencimiento,
                    lm.lm_estado,
                    s.su_nombre AS sucursal,
                    DATEDIFF(lm.lm_fecha_vencimiento, CURDATE()) AS dias_para_vencer,
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS proveedor
                FROM lote_medicamento lm
                INNER JOIN sucursales s ON s.su_id = lm.su_id
                LEFT JOIN proveedores p ON p.pr_id = lm.pr_id
                WHERE lm.med_id = :med_id
                AND lm.su_id = :su_id
                AND lm.lm_estado = 'activo'
                ORDER BY lm.lm_fecha_vencimiento ASC
            ";

            $stmt = mainModel::conectar()->prepare($sql);
            $stmt->bindParam(':med_id', $med_id, PDO::PARAM_INT);
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt;
        }
    }

    /**
     * Obtener historial de movimientos de inventario
     */
    protected static function historial_movimientos_inventario_model($med_id, $su_id, $limit = 20)
    {
        if ($su_id === null) {
            // Vista agregada - mostrar movimientos de todas las sucursales
            $sql = "
                SELECT
                    mi.mi_id,
                    mi.mi_tipo,
                    mi.mi_cantidad,
                    mi.mi_unidad,
                    mi.mi_referencia_tipo,
                    mi.mi_referencia_id,
                    mi.mi_motivo,
                    mi.mi_creado_en,
                    lm.lm_numero_lote,
                    u.us_nombres,
                    u.us_apellido_paterno,
                    s.su_nombre as sucursal
                FROM movimiento_inventario mi
                INNER JOIN sucursales s ON s.su_id = mi.su_id
                LEFT JOIN lote_medicamento lm ON lm.lm_id = mi.lm_id
                LEFT JOIN usuarios u ON u.us_id = mi.us_id
                WHERE mi.med_id = :med_id
                ORDER BY mi.mi_creado_en DESC
                LIMIT :limit
            ";

            $stmt = mainModel::conectar()->prepare($sql);
            $stmt->bindParam(':med_id', $med_id, PDO::PARAM_INT);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        } else {
            // Vista por sucursal
            $sql = "
                SELECT
                    mi.mi_id,
                    mi.mi_tipo,
                    mi.mi_cantidad,
                    mi.mi_unidad,
                    mi.mi_referencia_tipo,
                    mi.mi_referencia_id,
                    mi.mi_motivo,
                    mi.mi_creado_en,
                    lm.lm_numero_lote,
                    u.us_nombres,
                    u.us_apellido_paterno,
                    s.su_nombre as sucursal
                FROM movimiento_inventario mi
                INNER JOIN sucursales s ON s.su_id = mi.su_id
                LEFT JOIN lote_medicamento lm ON lm.lm_id = mi.lm_id
                LEFT JOIN usuarios u ON u.us_id = mi.us_id
                WHERE mi.med_id = :med_id
                AND mi.su_id = :su_id
                ORDER BY mi.mi_creado_en DESC
                LIMIT :limit
            ";

            $stmt = mainModel::conectar()->prepare($sql);
            $stmt->bindParam(':med_id', $med_id, PDO::PARAM_INT);
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt;
    }

    /**
     * Obtener todas las sucursales para transferencias
     */
    protected static function listar_sucursales_activas_model()
    {
        $sql = "SELECT su_id, su_nombre FROM sucursales WHERE su_estado = 1 ORDER BY su_nombre ASC";
        return mainModel::conectar()->query($sql);
    }

    /**
     * Exportar inventario a Excel
     */
    protected static function exportar_inventario_excel_model($filtros = [])
    {
        $params = [];

        // Determinar si es vista agregada (sin su_id)
        $es_agregada = empty($filtros['su_id']);

        if ($es_agregada) {
            // Vista agregada por medicamento (para Admin sin filtro de sucursal)
            $sql = "
                SELECT
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS 'Proveedor',
                    m.med_nombre_quimico AS 'Medicamento',
                    m.med_principio_activo AS 'Principio Activo',
                    COALESCE(ff.ff_nombre, '') AS 'Forma',
                    SUM(i.inv_total_unidades) AS 'Unidades Totales',
                    (SELECT COALESCE(MAX(lm.lm_cant_unidad), 1)
                     FROM lote_medicamento lm
                     WHERE lm.med_id = m.med_id
                       AND lm.lm_estado = 'activo'
                       AND lm.lm_cant_unidad > 0) AS 'Unidades / Caja',
                    SUM(i.inv_total_valorado) AS 'Valorado Total (Bs)',
                    CASE
                        WHEN SUM(i.inv_total_unidades) = 0 THEN 'AGOTADO'
                        WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < MIN(i.inv_minimo) THEN 'CRÍTICO'
                        WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < (MIN(i.inv_minimo) * 1.5) THEN 'BAJO'
                        WHEN MAX(i.inv_maximo) > 0 AND SUM(i.inv_total_unidades) > MAX(i.inv_maximo) THEN 'EXCESO'
                        ELSE 'NORMAL'
                    END AS 'Estado',
                    (SELECT COUNT(*) FROM lote_medicamento lm2 WHERE lm2.med_id = m.med_id AND lm2.lm_estado = 'activo') AS 'Lotes Activos',
                    MIN(i.inv_minimo) AS 'Mínimo',
                    MAX(i.inv_maximo) AS 'Máximo'
                FROM inventarios i
                INNER JOIN medicamento m ON m.med_id = i.med_id
                LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                WHERE 1=1
            ";

            // Filtro por búsqueda (por palabras)
            if (!empty($filtros['busqueda'])) {
                $palabras = array_values(array_filter(array_map('trim', explode(' ', $filtros['busqueda'])), 'strlen'));
                foreach ($palabras as $i => $palabra) {
                    $param = ":busqueda{$i}";
                    $sql .= " AND (m.med_nombre_quimico LIKE $param OR m.med_principio_activo LIKE $param OR m.med_codigo_barras LIKE $param)";
                    $params[$param] = '%' . $palabra . '%';
                }
            }

            // Filtro por forma
            if (!empty($filtros['forma'])) {
                $sql .= " AND m.ff_id = :forma";
                $params[':forma'] = (int)$filtros['forma'];
            }

            // Filtro por proveedor
            if (!empty($filtros['proveedor'])) {
                $sql .= " AND m.pr_id = :proveedor";
                $params[':proveedor'] = (int)$filtros['proveedor'];
            }

            $sql .= " GROUP BY m.med_id, m.med_nombre_quimico, m.med_principio_activo, ff.ff_nombre";

            // Filtro por estado (usando la misma lógica del listado)
            if (!empty($filtros['estado'])) {
                switch ($filtros['estado']) {
                    case 'agotado':
                        $sql .= " HAVING SUM(i.inv_total_unidades) = 0";
                        break;
                    case 'critico':
                        $sql .= " HAVING SUM(i.inv_total_unidades) > 0 AND MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < MIN(i.inv_minimo)";
                        break;
                    case 'bajo':
                        $sql .= " HAVING SUM(i.inv_total_unidades) >= MIN(i.inv_minimo) AND SUM(i.inv_total_unidades) < (MIN(i.inv_minimo) * 1.5) AND SUM(i.inv_total_unidades) > 0 AND MIN(i.inv_minimo) > 0";
                        break;
                    case 'normal':
                        $sql .= " HAVING SUM(i.inv_total_unidades) >= (MIN(i.inv_minimo) * 1.5) AND (MAX(i.inv_maximo) IS NULL OR MAX(i.inv_maximo) = 0 OR SUM(i.inv_total_unidades) <= MAX(i.inv_maximo)) AND SUM(i.inv_total_unidades) > 0 AND MIN(i.inv_minimo) > 0";
                        break;
                    case 'exceso':
                        $sql .= " HAVING MAX(i.inv_maximo) > 0 AND SUM(i.inv_total_unidades) > MAX(i.inv_maximo)";
                        break;
                    case 'sin_definir':
                        $sql .= " HAVING (MIN(i.inv_minimo) IS NULL OR MIN(i.inv_minimo) = 0) AND SUM(i.inv_total_unidades) > 0";
                        break;
                }
            }

            $sql .= " ORDER BY m.med_nombre_quimico ASC";

        } else {
            // Vista por sucursal (cuando hay su_id - Gerente o Admin filtrando)
            $sql = "
                SELECT
                    COALESCE(p.pr_razon_social, p.pr_nombre_comercial, 'Sin proveedor') AS 'Proveedor',
                    m.med_nombre_quimico AS 'Medicamento',
                    m.med_principio_activo AS 'Principio Activo',
                    COALESCE(ff.ff_nombre, '') AS 'Forma',
                    i.inv_total_unidades AS 'Unidades Totales',
                    (SELECT COALESCE(MAX(lm.lm_cant_unidad), 1)
                     FROM lote_medicamento lm
                     WHERE lm.med_id = i.med_id
                       AND lm.su_id = i.su_id
                       AND lm.lm_estado = 'activo'
                       AND lm.lm_cant_unidad > 0) AS 'Unidades / Caja',
                    i.inv_total_valorado AS 'Valorado Total (Bs)',
                    CASE
                        WHEN i.inv_total_unidades = 0 THEN 'AGOTADO'
                        WHEN i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo THEN 'CRÍTICO'
                        WHEN i.inv_minimo > 0 AND i.inv_total_unidades < (i.inv_minimo * 1.5) THEN 'BAJO'
                        WHEN i.inv_maximo > 0 AND i.inv_total_unidades > i.inv_maximo THEN 'EXCESO'
                        ELSE 'NORMAL'
                    END AS 'Estado',
                    (SELECT COUNT(*) FROM lote_medicamento lm2 WHERE lm2.med_id = i.med_id AND lm2.su_id = i.su_id AND lm2.lm_estado = 'activo') AS 'Lotes Activos',
                    i.inv_minimo AS 'Mínimo',
                    i.inv_maximo AS 'Máximo'
                FROM inventarios i
                INNER JOIN medicamento m ON m.med_id = i.med_id
                INNER JOIN sucursales s ON s.su_id = i.su_id
                LEFT JOIN forma_farmaceutica ff ON ff.ff_id = m.ff_id
                LEFT JOIN proveedores p ON p.pr_id = m.pr_id
                WHERE 1=1
            ";

            // Filtro por sucursal (ya viene en $filtros)
            $sql .= " AND i.su_id = :su_id";
            $params[':su_id'] = (int)$filtros['su_id'];

            // Filtro por búsqueda (por palabras)
            if (!empty($filtros['busqueda'])) {
                $palabras = array_values(array_filter(array_map('trim', explode(' ', $filtros['busqueda'])), 'strlen'));
                foreach ($palabras as $i => $palabra) {
                    $param = ":busqueda{$i}";
                    $sql .= " AND (m.med_nombre_quimico LIKE $param OR m.med_principio_activo LIKE $param OR m.med_codigo_barras LIKE $param)";
                    $params[$param] = '%' . $palabra . '%';
                }
            }

            // Filtro por forma
            if (!empty($filtros['forma'])) {
                $sql .= " AND m.ff_id = :forma";
                $params[':forma'] = (int)$filtros['forma'];
            }

            // Filtro por proveedor
            if (!empty($filtros['proveedor'])) {
                $sql .= " AND m.pr_id = :proveedor";
                $params[':proveedor'] = (int)$filtros['proveedor'];
            }

            // Filtro por estado (misma lógica del listado)
            if (!empty($filtros['estado'])) {
                switch ($filtros['estado']) {
                    case 'agotado':
                        $sql .= " AND i.inv_total_unidades = 0";
                        break;
                    case 'critico':
                        $sql .= " AND i.inv_total_unidades > 0 AND i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo";
                        break;
                    case 'bajo':
                        $sql .= " AND i.inv_total_unidades >= i.inv_minimo AND i.inv_total_unidades < (i.inv_minimo * 1.5) AND i.inv_total_unidades > 0 AND i.inv_minimo > 0";
                        break;
                    case 'normal':
                        $sql .= " AND i.inv_total_unidades >= (i.inv_minimo * 1.5) AND (i.inv_maximo IS NULL OR i.inv_maximo = 0 OR i.inv_total_unidades <= i.inv_maximo) AND i.inv_total_unidades > 0 AND i.inv_minimo > 0";
                        break;
                    case 'exceso':
                        $sql .= " AND i.inv_maximo > 0 AND i.inv_total_unidades > i.inv_maximo";
                        break;
                    case 'sin_definir':
                        $sql .= " AND (i.inv_minimo IS NULL OR i.inv_minimo = 0) AND i.inv_total_unidades > 0";
                        break;
                }
            }

            $sql .= " ORDER BY m.med_nombre_quimico ASC";
        }

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->execute();
        return $stmt;
    }

    protected static function actualizar_configuracion_inventario_model($inv_id, $inv_minimo, $inv_maximo)
    {
        try {
            $db = mainModel::conectar();

            $sql = "UPDATE inventarios 
                    SET inv_minimo = :inv_minimo,
                        inv_maximo = :inv_maximo,
                        inv_actualizado_en = NOW()
                    WHERE inv_id = :inv_id";

            $stmt = $db->prepare($sql);
            $stmt->bindParam(':inv_id', $inv_id, PDO::PARAM_INT);
            $stmt->bindParam(':inv_minimo', $inv_minimo, PDO::PARAM_INT);
            $stmt->bindParam(':inv_maximo', $inv_maximo, is_null($inv_maximo) ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->execute();

            error_log("Configuración actualizada: inv_id={$inv_id}, minimo={$inv_minimo}, maximo={$inv_maximo}");
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Error en actualizar_configuracion_inventario_model: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Medicamentos que requieren reabastecimiento:
     * - Stock por debajo del mínimo configurado (incluye agotados con mínimo definido)
     * - Lotes próximos a vencer dentro de los días indicados
     * Se calcula la cantidad sugerida para reabastecer hasta el máximo (o el doble del mínimo si no hay máximo)
     */
    protected static function informe_reabastecimiento_model($su_id = null, $dias_vencimiento = 90)
    {
        $sql = "
            SELECT
                i.inv_id,
                i.med_id,
                i.su_id,
                m.med_nombre_quimico,
                m.med_principio_activo,
                COALESCE(p.pr_razon_social, 'Sin proveedor') AS proveedor,
                s.su_nombre,
                (SELECT COALESCE(MAX(lm.lm_cant_unidad), 1)
                 FROM lote_medicamento lm
                 WHERE lm.med_id = i.med_id
                   AND lm.su_id = i.su_id
                   AND lm.lm_estado = 'activo'
                   AND lm.lm_cant_unidad > 0) AS unidades_por_caja,
                i.inv_total_cajas,
                i.inv_total_unidades,
                i.inv_minimo,
                i.inv_maximo,
                GREATEST(0, COALESCE(NULLIF(i.inv_maximo, 0), i.inv_minimo * 2) - i.inv_total_unidades) AS cantidad_sugerida,
                (SELECT MIN(lm.lm_fecha_vencimiento)
                 FROM lote_medicamento lm
                 WHERE lm.med_id = i.med_id
                   AND lm.su_id = i.su_id
                   AND lm.lm_estado = 'activo'
                   AND lm.lm_cant_actual_unidades > 0
                   AND lm.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL :dias_venc1 DAY)
                ) AS proximo_vencimiento
            FROM inventarios i
            INNER JOIN medicamento m ON m.med_id = i.med_id
            INNER JOIN sucursales s ON s.su_id = i.su_id
            LEFT JOIN proveedores p ON p.pr_id = m.pr_id
            WHERE (
                (i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo)
                OR EXISTS (
                    SELECT 1 FROM lote_medicamento lm2
                    WHERE lm2.med_id = i.med_id
                      AND lm2.su_id = i.su_id
                      AND lm2.lm_estado = 'activo'
                      AND lm2.lm_cant_actual_unidades > 0
                      AND lm2.lm_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL :dias_venc2 DAY)
                )
            )
        ";

        $params = [
            ':dias_venc1' => (int)$dias_vencimiento,
            ':dias_venc2' => (int)$dias_vencimiento
        ];

        if ($su_id) {
            $sql .= " AND i.su_id = :su_id";
            $params[':su_id'] = (int)$su_id;
        }

        $sql .= " ORDER BY proveedor ASC, m.med_nombre_quimico ASC";

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return $stmt;
    }

    public static function margen_bruto_por_medicamento_model($su_id = null)
    {
        $sql = "
            SELECT 
                m.med_nombre_quimico,
                COALESCE(p.pr_razon_social, 'Proveedor eliminado') AS proveedor,
                SUM(dv.dv_cantidad) AS unidades_vendidas,
                ROUND(SUM(dv.dv_subtotal), 2) AS ingresos_totales,
                ROUND(SUM(dv.dv_cantidad * lm.lm_precio_compra), 2) AS costo_ventas,
                ROUND(SUM(dv.dv_subtotal) - SUM(dv.dv_cantidad * lm.lm_precio_compra), 2) AS margen_bruto_bs,
                ROUND(((SUM(dv.dv_subtotal) - SUM(dv.dv_cantidad * lm.lm_precio_compra)) / SUM(dv.dv_subtotal)) * 100, 2) AS margen_bruto_pct
            FROM detalle_venta dv
            INNER JOIN ventas v ON v.ve_id = dv.ve_id
            INNER JOIN medicamento m ON m.med_id = dv.med_id
            INNER JOIN lote_medicamento lm ON lm.lm_id = dv.lm_id
            LEFT JOIN proveedores p ON p.pr_id = lm.pr_id
            WHERE v.ve_estado = 1
              AND v.ve_fecha_emision >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
        ";

        if ($su_id !== null) {
            $sql .= " AND v.su_id = :su_id";
        }

        $sql .= " GROUP BY m.med_nombre_quimico
                 ORDER BY margen_bruto_bs DESC
                 LIMIT 10";

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);

        if ($su_id !== null) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function margen_bruto_diario_model($su_id = null)
    {
        $sql = "
            SELECT 
                DATE(v.ve_fecha_emision) AS fecha,
                COUNT(DISTINCT v.ve_id) AS num_ventas,
                ROUND(SUM(v.ve_total), 2) AS ingresos,
                ROUND(SUM(dv.dv_cantidad * lm.lm_precio_compra), 2) AS costos,
                ROUND(SUM(v.ve_total) - SUM(dv.dv_cantidad * lm.lm_precio_compra), 2) AS margen_bruto,
                ROUND(((SUM(v.ve_total) - SUM(dv.dv_cantidad * lm.lm_precio_compra)) / SUM(v.ve_total)) * 100, 2) AS margen_pct
            FROM ventas v
            INNER JOIN detalle_venta dv ON dv.ve_id = v.ve_id
            INNER JOIN lote_medicamento lm ON lm.lm_id = dv.lm_id
            WHERE v.ve_estado = 1
              AND v.ve_fecha_emision >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ";

        if ($su_id !== null) {
            $sql .= " AND v.su_id = :su_id";
        }

        $sql .= " GROUP BY DATE(v.ve_fecha_emision)
                 ORDER BY fecha DESC";

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);

        if ($su_id !== null) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function margen_bruto_por_sucursal_model($su_id = null)
    {
        $sql = "
            SELECT 
                s.su_nombre,
                DATE_FORMAT(v.ve_fecha_emision, '%Y-%m') AS mes,
                ROUND(SUM(v.ve_total), 2) AS ingresos_totales,
                ROUND(SUM(dv.dv_cantidad * lm.lm_precio_compra), 2) AS costo_ventas,
                ROUND(SUM(v.ve_total) - SUM(dv.dv_cantidad * lm.lm_precio_compra), 2) AS margen_bruto_bs,
                ROUND(((SUM(v.ve_total) - SUM(dv.dv_cantidad * lm.lm_precio_compra)) / SUM(v.ve_total)) * 100, 2) AS margen_bruto_pct
            FROM ventas v
            INNER JOIN detalle_venta dv ON dv.ve_id = v.ve_id
            INNER JOIN lote_medicamento lm ON lm.lm_id = dv.lm_id
            INNER JOIN sucursales s ON s.su_id = v.su_id
            WHERE v.ve_estado = 1
              AND v.ve_fecha_emision >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        ";

        if ($su_id !== null) {
            $sql .= " AND v.su_id = :su_id";
        }

        $sql .= " GROUP BY s.su_nombre, DATE_FORMAT(v.ve_fecha_emision, '%Y-%m')
                 ORDER BY mes DESC, s.su_nombre";

        $conexion = mainModel::conectar();
        $stmt = $conexion->prepare($sql);

        if ($su_id !== null) {
            $stmt->bindParam(':su_id', $su_id, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * RECALCULAR VALORADO DE INVENTARIO
     * Fórmula: inv_total_valorado = SUM(lm_cant_actual_unidades * lm_precio_venta)
     * Solo de lotes activos
     * Ejecutado por cronjob cada 1-2 horas
     */
    public static function recalcular_valorado_inventario_model()
    {
        try {
            $conexion = mainModel::conectarTransaccional();
            $conexion->beginTransaction();

            $sql = "
                UPDATE inventarios i
                SET i.inv_total_valorado = COALESCE((
                    SELECT SUM(lm.lm_cant_actual_unidades * lm.lm_precio_compra)
                    FROM lote_medicamento lm
                    WHERE lm.med_id = i.med_id 
                    AND lm.su_id = i.su_id 
                    AND lm.lm_estado = 'activo'
                    AND lm.lm_cant_actual_unidades > 0
                ), 0),
                i.inv_actualizado_en = NOW()
                WHERE i.inv_total_unidades >= 0
            ";

            $stmt = $conexion->prepare($sql);
            $stmt->execute();
            $actualizados = $stmt->rowCount();

            $contar_sql = "SELECT COUNT(*) as total FROM inventarios";
            $stmt_count = $conexion->prepare($contar_sql);
            $stmt_count->execute();
            $resultado_count = $stmt_count->fetch(PDO::FETCH_ASSOC);
            $total = $resultado_count['total'];

            $conexion->commit();

            error_log("Valorado recalculado: {$actualizados} registros de {$total} total");

            return [
                'actualizados' => $actualizados,
                'total' => $total,
                'timestamp' => date('Y-m-d H:i:s')
            ];

        } catch (PDOException $e) {
            if (isset($conexion)) {
                $conexion->rollBack();
            }
            error_log("Error recalculando valorado: " . $e->getMessage());
            throw new Exception("No se pudo recalcular el valorado: " . $e->getMessage());
        }
    }

    /**
     * OBTENER TIMESTAMP DEL ÚLTIMO RECÁLCULO
     */
    public static function obtener_timestamp_ultimo_recalculo_model()
    {
        $sql = "
            SELECT MAX(inv_actualizado_en) as ultimo_recalculo
            FROM inventarios
        ";

        try {
            $conexion = mainModel::conectar();
            $stmt = $conexion->prepare($sql);
            $stmt->execute();
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            return $resultado['ultimo_recalculo'] ?? null;
        } catch (PDOException $e) {
            error_log("Error obteniendo timestamp de recálculo: " . $e->getMessage());
            return null;
        }
    }
}
