<?php

if ($peticionAjax) {
    require_once '../models/inventarioModel.php';
    require_once '../models/loteModel.php';
    require_once '../models/preciosModel.php';
} else {
    require_once './models/inventarioModel.php';
    require_once './models/loteModel.php';
    require_once './models/preciosModel.php';
}
class inventarioController extends inventarioModel
{

    /**
     * Devuelve las sucursales permitidas para el usuario según su rol.
     * Admin: todas las activas. Gerente: solo la suya.
     */
    public function sucursales_permitidas_controlador($rol, $su_propia)
    {
        if ((int)$rol !== 1) {
            $su_propia = (int)$su_propia;
            $sql = mainModel::conectar()->prepare("
                SELECT su_id, su_nombre FROM sucursales
                WHERE su_id = :su_id AND su_estado = 1
                LIMIT 1
            ");
            $sql->bindParam(":su_id", $su_propia, PDO::PARAM_INT);
            $sql->execute();
            $propia = $sql->fetch(PDO::FETCH_ASSOC);
            return $propia ? [$propia] : [];
        }

        $sql = mainModel::conectar()->query("
            SELECT su_id, su_nombre FROM sucursales
            WHERE su_estado = 1
            ORDER BY su_nombre ASC
        ");
        return $sql->fetchAll(PDO::FETCH_ASSOC);
    }

    public function paginado_inventario_controller($pagina, $registros, $url, $busqueda = "", $f1 = "", $f2 = "", $f3 = "", $f4 = "")
    {
        /* ===== VALIDAR PERMISOS ===== */
        $rol_usuario = $_SESSION['rol_smp'] ?? 0;
        $sucursal_usuario = $_SESSION['sucursal_smp'] ?? 1;

        // Vendedores NO pueden acceder al inventario
        if ($rol_usuario == 3) {
            return '<div class="error" style="padding:30px;text-align:center;">
                            <h3> Acceso Denegado</h3>
                            <p>No tiene permisos para ver el inventario</p>
                        </div>';
        }

        /* ===== LIMPIAR PARÁMETROS ===== */
        $pagina = mainModel::limpiar_cadena($pagina);
        $registros = mainModel::limpiar_cadena($registros);
        $url = mainModel::limpiar_cadena($url);
        $url = SERVER_URL . $url . '/';
        $busqueda = mainModel::limpiar_cadena($busqueda);
        $f1 = mainModel::limpiar_cadena($f1); // Proveedor
        $f2 = mainModel::limpiar_cadena($f2); // Estado
        $f3 = mainModel::limpiar_cadena($f3); // Sucursal
        $f4 = mainModel::limpiar_cadena($f4); // Forma

        $tabla = '';
        $pagina = (isset($pagina) && $pagina > 0) ? (int) $pagina : 1;
        $inicio = ($pagina > 0) ? (($pagina * $registros) - $registros) : 0;

        /* ===== CONSTRUIR FILTROS ===== */
        $filtros = [];

        // 🔒 Filtro por sucursal según rol
        if ($rol_usuario == 1) {
            // Admin: puede ver todas o filtrar
            if ($f3 !== '') {
                $filtros['su_id'] = (int)$f3;
            }
        } elseif ($rol_usuario == 2) {
            // Gerente: solo su sucursal
            $filtros['su_id'] = $sucursal_usuario;
        }

        if (!empty($busqueda)) {
            $filtros['busqueda'] = $busqueda;
        }

        if ($f2 !== '') {
            $estados_validos = ['agotado', 'critico', 'bajo', 'normal', 'exceso', 'sin_definir'];
            if (in_array($f2, $estados_validos)) {
                $filtros['estado'] = $f2;
            }
        }

        if ($f4 !== '' && is_numeric($f4)) {
            $filtros['forma'] = (int)$f4;
        }

        if ($f1 !== '' && is_numeric($f1)) {
            $filtros['proveedor'] = (int)$f1;
        }

        /* ===== RECALCULAR VALORADO ANTES DE MOSTRAR ===== */
        try {
            inventarioModel::recalcular_valorado_inventario_model();
            error_log(" Valorado de inventario recalculado");
        } catch (Exception $e) {
            error_log("⚠️ Error en recalcular_valorado_inventario_model: " . $e->getMessage());
        }

        /* ===== CONSULTAR DATOS ===== */
        try {
            $conexion = mainModel::conectar();

            $datosStmt = self::datos_inventario_model($inicio, $registros, $filtros);
            $datos = $datosStmt->fetchAll(PDO::FETCH_ASSOC);

            $total = self::contar_inventarios_model($filtros);
        } catch (PDOException $e) {
            error_log("  ERROR SQL: " . $e->getMessage());
            return '<div class="error" style="padding:20px;color:red;">
                        <strong>Error en la consulta:</strong><br>' .
                htmlspecialchars($e->getMessage()) .
                '</div>';
        }

        $Npaginas = ceil($total / $registros);

        // Determinar si es vista agregada (sin filtro de sucursal)
        $es_vista_agregada = ($rol_usuario == 1 && empty($f3));
        $colspan_total = 5;

        /* ===== CONSTRUIR TABLA ===== */
        $tabla .= '
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                 <th>MEDICAMENTO</th>
                                <th>STOCK</th>
                                <th>ESTADO</th>
                                <th>DETALLES</th>
                                <th>ACCIONES</th>
                            </tr>
                        </thead>
                        <tbody>
            ';

        if ($pagina <= $Npaginas && $total >= 1) {
            $contador = $inicio + 1;
            $reg_inicio = $inicio + 1;

            foreach ($datos as $row) {
                // Badge de estado
                $estado_html = self::generar_badge_estado($row['estado_stock'], $row['inv_total_unidades'], $row['inv_minimo']);

                // Calcular días para vencer
                $dias_vencer = '';
                if ($row['fecha_vencimiento_proximo']) {
                    $fecha_venc = new DateTime($row['fecha_vencimiento_proximo']);
                    $hoy = new DateTime();
                    $diff = $hoy->diff($fecha_venc);
                    $dias = (int)$diff->format('%R%a');

                    if ($dias < 0) {
                        $dias_vencer = '<span style="color:red;font-weight:bold;">VENCIDO</span>';
                    } elseif ($dias <= 30) {
                        $dias_vencer = '<span style="color:orange;font-weight:bold;">' . $dias . ' días</span>';
                    } elseif ($dias <= 90) {
                        $dias_vencer = '<span style="color:#ff9800;">' . $dias . ' días</span>';
                    } else {
                        $dias_vencer = $dias . ' días';
                    }
                } else {
                    $dias_vencer = '<span style="color:#999;">N/A</span>';
                }

                $tabla .= '
                        <tr class="tr-click" onclick="InventarioModals.verDetalle(' . $row['inv_id'] . ', ' . $row['med_id'] . ', ' . ($row['su_id'] ?: 'null') . ', \'' . addslashes($row['med_nombre_quimico']) . '\')">
                            <td>
                                <div class="td-main"><strong>' . htmlspecialchars($row['med_nombre_quimico']) . '</strong></div>
                                <div class="td-sub">' . htmlspecialchars($row['proveedor']) .
                    ($es_vista_agregada && $row['sucursal_nombre'] ? ' · ' . htmlspecialchars($row['sucursal_nombre']) : '') . '</div>
                            </td>
                            <td>
                                <div class="td-main"><strong style="color:#1976D2;">' . number_format($row['inv_total_unidades']) . '</strong> unidades</div>
                                <div class="td-sub">' . number_format($row['inv_total_cajas']) . ' cajas · Bs. ' . number_format($row['inv_total_valorado'], 2) . '</div>
                            </td>
                            <td>
                                <div class="td-main">' . $estado_html . '</div>
                                <div class="td-sub">Lotes: ' . $row['lotes_activos'] . '</div>
                            </td>
                            <td>
                                <div class="td-main">Vence: ' . $dias_vencer . '</div>
                                <div class="td-sub">Min: ' . number_format($row['inv_minimo'] ?? 0) . ' / Max: ' . ($row['inv_maximo'] !== null ? number_format($row['inv_maximo']) : 'Sin límite') . '</div>
                            </td>
                            <td class="buttons">
                                ' . ($rol_usuario == 1 && $row['su_id'] !== null ? '
                                <a href="javascript:void(0)"
                                class="btn btn-douc"
                                title="Configurar minimo y maximo"
                                onclick="event.stopPropagation(); InventarioModals.abrirConfiguracion(' . $row['inv_id'] . ', ' . $row['med_id'] . ', ' . $row['su_id'] . ', \'' . addslashes($row['med_nombre_quimico']) . '\', ' . ($row['inv_minimo'] ?? 0) . ', ' . ($row['inv_maximo'] ?? 'null') . ')">
                                    <ion-icon name="settings-outline"></ion-icon>
                                </a>
                                ' : '') . '
                                <a href="javascript:void(0)"
                                class="btn btn-out"
                                title="Ver historial"
                                onclick="event.stopPropagation(); InventarioModals.verHistorial(' . $row['med_id'] . ', ' . ($row['su_id'] ?? 'null') . ', \'' . addslashes($row['med_nombre_quimico']) . '\')">
                                    <ion-icon name="time-outline"></ion-icon>
                                </a>
                            </td>
                        </tr>
                    ';
                $contador++;
            }
            $reg_final = $contador - 1;
        } else {
            $tabla .= '<tr><td colspan="' . $colspan_total . '" style="text-align:center;padding:20px;color:#999;">
                            <ion-icon name="cube-outline"></ion-icon> No hay registros
                        </td></tr>';
        }

        $tabla .= '</tbody></table></div>';

        if ($pagina <= $Npaginas && $total >= 1) {
            $tabla .= '<p class="table-page-footer">Mostrando registros ' . $reg_inicio . ' al ' . $reg_final . ' de un total de ' . $total . '</p>';
            $tabla .= mainModel::paginador_tablas_main($pagina, $Npaginas, $url, 5);
        }

        return $tabla;
    }


    private static function generar_badge_estado($estado, $unidades, $minimo)
    {
        if ($unidades == 0) {
            return '<span class="badge bdan"><ion-icon name="close-circle-outline"></ion-icon> AGOTADO</span>';
        }

        if ($minimo == 0 || $minimo === null) {
            return '<span class="badge bgry"><ion-icon name="help-circle-outline"></ion-icon> SIN DEFINIR</span>';
        }

        if ($unidades < $minimo) {
            return '<span class="badge bdan"><ion-icon name="alert-circle-outline"></ion-icon> CRÍTICO</span>';
        }

        if ($unidades < ($minimo * 1.5)) {
            return '<span class="badge bwar"><ion-icon name="warning-outline"></ion-icon> BAJO</span>';
        }

        return '<span class="badge bgr"><ion-icon name="checkmark-circle-outline"></ion-icon> NORMAL</span>';
    }

    public function detalle_inventario_controller()
    {
        $inv_id = isset($_POST['inv_id']) ? (int)$_POST['inv_id'] : 0;
        $med_id = isset($_POST['med_id']) ? (int)$_POST['med_id'] : 0;
        $su_id = isset($_POST['su_id']) ? (int)$_POST['su_id'] : 0;

        // Validar parámetros - para vista agregada, su_id puede ser 0 o null
        if ($inv_id == 0 || $med_id <= 0) {
            return json_encode(['error' => 'Parámetros inválidos']);
        }

        // Si inv_id es negativo, es vista agregada
        $es_agregado = $inv_id < 0;
        if (!$es_agregado && $su_id <= 0) {
            return json_encode(['error' => 'Parámetros inválidos']);
        }

        try {
            // Obtener datos del inventario
            $stmt = self::detalle_inventario_con_lotes_model($inv_id);
            $inv = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$inv) {
                return json_encode(['error' => 'Inventario no encontrado']);
            }

            // Para vista agregada, usar su_id = null para obtener lotes de todas las sucursales
            $su_id_para_lotes = $es_agregado ? null : $su_id;

            // Obtener lotes activos
            $lotesStmt = self::lotes_por_inventario_model($med_id, $su_id_para_lotes);
            $lotes = $lotesStmt->fetchAll(PDO::FETCH_ASSOC);

            // Formatear lotes
            $lotesFormateados = array_map(function ($lote) {
                return [
                    'numero_lote' => $lote['lm_numero_lote'],
                    'unidades' => $lote['lm_cant_actual_unidades'],
                    'precio' => $lote['lm_precio_venta'],
                    'precio_lista' => $lote['lm_costo_lista'],
                    'vencimiento' => $lote['lm_fecha_vencimiento'],
                    'estado' => ucfirst($lote['lm_estado']),
                    'dias_vencer' => $lote['dias_para_vencer'],
                    'sucursal' => $lote['sucursal'] ?? '',
                    'proveedor' => $lote['proveedor'] ?? 'Sin proveedor'
                ];
            }, $lotes);

            // Generar badge de estado
            $estado_html = self::generar_badge_estado(
                $inv['inv_total_unidades'] == 0 ? 'agotado' : 'normal',
                $inv['inv_total_unidades'],
                $inv['inv_minimo']
            );

            $response = [
                'proveedor' => $inv['proveedor'] ?? 'Sin proveedor',
                'sucursal' => $inv['sucursal_nombre'],
                'cajas' => $inv['inv_total_cajas'],
                'unidades' => $inv['inv_total_unidades'],
                'valorado' => $inv['inv_total_valorado'],
                'estado_html' => $estado_html,
                'lotes' => $lotesFormateados,
                'es_agregado' => $es_agregado
            ];

            return json_encode($response, JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            error_log("Error en detalle_inventario_controller: " . $e->getMessage());
            return json_encode(['error' => 'Error al cargar detalle']);
        }
    }


    public function lotes_transferibles_controller()
    {
        $med_id = isset($_POST['med_id']) ? (int)$_POST['med_id'] : 0;
        $su_id = isset($_POST['su_id']) ? (int)$_POST['su_id'] : 0;

        if ($med_id <= 0 || $su_id <= 0) {
            return json_encode(['error' => 'Parámetros inválidos']);
        }

        try {
            $stmt = self::lotes_por_inventario_model($med_id, $su_id);
            $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Filtrar solo lotes activos con stock
            $lotesDisponibles = array_filter($lotes, function ($lote) {
                return $lote['lm_estado'] === 'activo' && $lote['lm_cant_actual_unidades'] > 0;
            });

            $lotesFormateados = array_map(function ($lote) {
                return [
                    'lm_id' => $lote['lm_id'],
                    'numero_lote' => $lote['lm_numero_lote'],
                    'stock' => $lote['lm_cant_actual_unidades']
                ];
            }, array_values($lotesDisponibles));

            return json_encode(['lotes' => $lotesFormateados], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            error_log("Error en lotes_transferibles_controller: " . $e->getMessage());
            return json_encode(['error' => 'Error al cargar lotes']);
        }
    }


    public function historial_movimientos_controller()
    {
        $med_id = isset($_POST['med_id']) ? (int)$_POST['med_id'] : 0;
        $su_id = isset($_POST['su_id']) ? $_POST['su_id'] : null;

        // Convertir string 'null' a null
        if ($su_id === 'null') {
            $su_id = null;
        } elseif (is_numeric($su_id)) {
            $su_id = (int)$su_id;
        }

        if ($med_id <= 0) {
            return json_encode(['error' => 'Parámetros inválidos']);
        }

        try {
            $stmt = self::historial_movimientos_inventario_model($med_id, $su_id, 30);
            $movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $movimientosFormateados = array_map(function ($mov) {
                return [
                    'fecha' => date('d/m/Y H:i', strtotime($mov['mi_creado_en'])),
                    'tipo' => $mov['mi_tipo'],
                    'cantidad' => $mov['mi_cantidad'],
                    'unidad' => $mov['mi_unidad'],
                    'lote' => $mov['lm_numero_lote'],
                    'sucursal' => $mov['sucursal'] ?? '',
                    'usuario' => trim(($mov['us_nombres'] ?? '') . ' ' . ($mov['us_apellido_paterno'] ?? '')),
                    'motivo' => $mov['mi_motivo']
                ];
            }, $movimientos);

            return json_encode(['movimientos' => $movimientosFormateados], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            error_log("Error en historial_movimientos_controller: " . $e->getMessage());
            return json_encode(['error' => 'Error al cargar historial']);
        }
    }


    public function exportar_inventario_excel_controller()
    {
        $rol_usuario = $_SESSION['rol_smp'] ?? 0;
        $sucursal_usuario = $_SESSION['sucursal_smp'] ?? 1;

        $filtros = [];

        // 🔒 Filtro por sucursal según rol
        if ($rol_usuario == 1) {
            // Admin: puede ver todas o filtrar
            $f3 = isset($_GET['select3']) ? $_GET['select3'] : '';
            if ($f3 !== '') {
                $filtros['su_id'] = (int)$f3;
            }
        } elseif ($rol_usuario == 2) {
            // Gerente: solo su sucursal
            $filtros['su_id'] = $sucursal_usuario;
        }

        // Demás filtros
        $busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
        $f1 = isset($_GET['select1']) ? $_GET['select1'] : '';
        $f2 = isset($_GET['select2']) ? $_GET['select2'] : '';
        $f4 = isset($_GET['select4']) ? $_GET['select4'] : '';

        if (!empty($busqueda)) {
            $filtros['busqueda'] = $busqueda;
        }

        if ($f1 !== '' && is_numeric($f1)) {
            $filtros['proveedor'] = (int)$f1;
        }

        if ($f2 !== '') {
            $estados_validos = ['agotado', 'bajo', 'normal', 'exceso', 'sin_definir', 'critico'];
            if (in_array($f2, $estados_validos)) {
                $filtros['estado'] = $f2;
            }
        }

        if ($f4 !== '' && is_numeric($f4)) {
            $filtros['forma'] = (int)$f4;
        }

        // Extraer su_id de filtros para usar en el reporte
        $su_id = $filtros['su_id'] ?? null;

        try {
            // Obtener datos con filtros
            $stmt = self::exportar_inventario_excel_model($filtros);
            $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($datos)) {
                echo "No hay datos para exportar";
                return;
            }

            // Nombre del archivo
            $fecha = date('Y-m-d_His');
            $sucursal_nombre = $su_id ? 'Sucursal_' . $su_id : 'Todas_Sucursales';
            $filename = "Inventario_{$sucursal_nombre}_{$fecha}.xls";

            $headers = array_keys($datos[0]);

            $info_superior = [
                'Fecha de Generación' => date('d/m/Y H:i:s'),
                'Usuario' => $_SESSION['nombre_smp'] ?? 'Sistema',
                'Sucursal' => ($su_id ? 'Sucursal ID ' . $su_id : 'Todas las Sucursales'),
                'Total de Registros' => count($datos)
            ];

            mainModel::generar_excel_reporte([
                'titulo' => 'REPORTE DE INVENTARIO POR PRODUCTO',
                'datos' => $datos,
                'headers' => $headers,
                'nombre_archivo' => $filename,
                'formato_columnas' => [
                    'Cajas Ingresadas' => 'numero',
                    'Cajas Actuales' => 'numero',
                    'Unidades Actuales' => 'numero',
                    'Costo Lista (Bs)' => 'moneda',
                    'Precio Compra (Bs)' => 'moneda',
                    'Precio Venta (Bs)' => 'moneda',
                    'Precio Min. Unitario (Bs)' => 'moneda',
                    'Precio Min. Caja (Bs)' => 'moneda',
                    'Valorado Compra (Bs)' => 'moneda',
                    'Valorado Venta (Bs)' => 'moneda'
                ],
                'columnas_totales' => ['Valorado Compra (Bs)', 'Valorado Venta (Bs)'],
                'info_superior' => $info_superior
            ]);

        } catch (Exception $e) {
            error_log("Error exportando Excel: " . $e->getMessage());
            echo "Error al generar archivo: " . htmlspecialchars($e->getMessage());
        }
    }

    public function guardar_configuracion_inventario_controller()
    {
        $rol_usuario = $_SESSION['rol_smp'] ?? 0;

        // Solo administradores pueden configurar mínimos y máximos
        if ($rol_usuario != 1) {
            return json_encode([
                'Alerta' => 'simple',
                'Titulo' => 'Acceso denegado',
                'texto' => 'Solo los administradores pueden configurar mínimos y máximos de inventario',
                'Tipo' => 'error'
            ]);
        }

        $inv_id = isset($_POST['inv_id']) ? (int)$_POST['inv_id'] : 0;
        $inv_minimo = isset($_POST['inv_minimo']) ? (int)$_POST['inv_minimo'] : 0;
        $inv_maximo = isset($_POST['inv_maximo']) && $_POST['inv_maximo'] !== '' ? (int)$_POST['inv_maximo'] : null;

        if ($inv_id <= 0) {
            return json_encode([
                'Alerta' => 'simple',
                'Titulo' => 'Error',
                'texto' => 'Inventario no válido',
                'Tipo' => 'error'
            ]);
        }

        if ($inv_minimo < 0) {
            return json_encode([
                'Alerta' => 'simple',
                'Titulo' => 'Validación',
                'texto' => 'La cantidad mínima no puede ser negativa',
                'Tipo' => 'error'
            ]);
        }

        if ($inv_maximo !== null && $inv_maximo < $inv_minimo) {
            return json_encode([
                'Alerta' => 'simple',
                'Titulo' => 'Validación',
                'texto' => 'La cantidad máxima debe ser mayor o igual a la mínima',
                'Tipo' => 'error'
            ]);
        }

        try {
            $resultado = self::actualizar_configuracion_inventario_model($inv_id, $inv_minimo, $inv_maximo);

            if ($resultado) {
                return json_encode([
                    'Alerta' => 'recargar',
                    'Titulo' => 'Configuración actualizada',
                    'texto' => 'Los valores de mínimo y máximo se guardaron correctamente',
                    'Tipo' => 'success'
                ]);
            } else {
                return json_encode([
                    'Alerta' => 'simple',
                    'Titulo' => 'Error',
                    'texto' => 'No se pudo guardar la configuración',
                    'Tipo' => 'error'
                ]);
            }
        } catch (Exception $e) {
            error_log("Error en guardar_configuracion_inventario_controller: " . $e->getMessage());
            return json_encode([
                'Alerta' => 'simple',
                'Titulo' => 'Error',
                'texto' => 'Error al guardar configuración',
                'Tipo' => 'error'
            ]);
        }
    }

    public function exportar_pdf_inventario_controller()
    {
        $rol_usuario = $_SESSION['rol_smp'] ?? 0;
        $sucursal_usuario = $_SESSION['sucursal_smp'] ?? 1;

        $filtros = [];

        if ($rol_usuario == 1) {
            $f3 = isset($_GET['select3']) ? $_GET['select3'] : '';
            if ($f3 !== '') {
                $filtros['su_id'] = (int)$f3;
            }
        } elseif ($rol_usuario == 2) {
            $filtros['su_id'] = $sucursal_usuario;
        }

        $busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
        $f1 = isset($_GET['select1']) ? $_GET['select1'] : '';
        $f2 = isset($_GET['select2']) ? $_GET['select2'] : '';
        $f4 = isset($_GET['select4']) ? $_GET['select4'] : '';

        if (!empty($busqueda)) {
            $filtros['busqueda'] = $busqueda;
        }

        if ($f1 !== '' && is_numeric($f1)) {
            $filtros['proveedor'] = (int)$f1;
        }

        if ($f2 !== '') {
            $estados_validos = ['agotado', 'bajo', 'normal', 'exceso', 'sin_definir', 'critico'];
            if (in_array($f2, $estados_validos)) {
                $filtros['estado'] = $f2;
            }
        }

        if ($f4 !== '' && is_numeric($f4)) {
            $filtros['forma'] = (int)$f4;
        }

        $su_id = $filtros['su_id'] ?? null;

        try {
            $stmt = self::exportar_inventario_excel_model($filtros);
            $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($datos)) {
                echo "No hay datos para exportar con los filtros aplicados.";
                return;
            }

            $periodo = '';
            if (!empty($filtros['fecha_desde']) && !empty($filtros['fecha_hasta'])) {
                $periodo = date('d/m/Y', strtotime($filtros['fecha_desde'])) . ' al ' . date('d/m/Y', strtotime($filtros['fecha_hasta']));
            } else {
                $periodo = 'Todo el período';
            }

            $info_superior = [
                'Sucursal' => ($su_id ? 'Sucursal ID ' . $su_id : 'Todas las Sucursales'),
                'Total de Productos' => count($datos),
                'Generado' => date('d/m/Y H:i:s'),
                'Usuario' => $_SESSION['nombre_smp'] ?? 'Sistema'
            ];

            $headers = [
                ['text' => 'N°', 'width' => 8],
                ['text' => 'MEDICAMENTO', 'width' => 50],
                ['text' => 'N° LOTE', 'width' => 20],
                ['text' => 'UNIDADES', 'width' => 15],
                ['text' => 'PRECIO VENTA', 'width' => 20],
                ['text' => 'F. VENCIMIENTO', 'width' => 20],
                ['text' => 'ESTADO', 'width' => 15]
            ];

            $rows = [];
            foreach ($datos as $index => $row) {
                $cells = [
                    ['text' => ($index + 1), 'align' => 'C'],
                    ['text' => substr($row['Medicamento'] ?? 'N/A', 0, 40), 'align' => 'L'],
                    ['text' => $row['Número Lote'] ?? 'N/A', 'align' => 'L'],
                    ['text' => number_format($row['Unidades Actuales'] ?? 0), 'align' => 'C'],
                    ['text' => $row['Precio Venta (Bs)'] ? 'Bs. ' . number_format($row['Precio Venta (Bs)'], 2) : '-', 'align' => 'R'],
                    ['text' => $row['Fecha Vencimiento'] ?? '-', 'align' => 'C'],
                    ['text' => $row['Estado Lote'] ?? 'N/A', 'align' => 'C']
                ];

                $rows[] = ['cells' => $cells];
            }

            $total_valorado_compra = array_sum(array_column($datos, 'Valorado Compra (Bs)'));
            $total_valorado_venta = array_sum(array_column($datos, 'Valorado Venta (Bs)'));
            $total_lotes = count($datos);

            $resumen = [
                'Total de Lotes' => ['text' => $total_lotes],
                'Valor Total Compra' => ['text' => 'Bs ' . number_format($total_valorado_compra, 2)],
                'Valor Total Venta' => ['text' => 'Bs ' . number_format($total_valorado_venta, 2), 'color' => [46, 125, 50]]
            ];

            $datos_pdf = [
                'titulo' => 'REPORTE DE INVENTARIO',
                'nombre_archivo' => 'Inventario_' . date('Y-m-d_His') . '.pdf',
                'info_superior' => $info_superior,
                'tabla' => [
                    'headers' => $headers,
                    'rows' => $rows
                ],
                'resumen' => $resumen
            ];

            // Generar y descargar PDF directamente
            $content = self::generar_pdf_reporte_fpdf($datos_pdf);

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $datos_pdf['nombre_archivo'] . '"');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('Pragma: no-cache');
            header('Expires: 0');

            echo $content;
            exit();

        } catch (Exception $e) {
            error_log("Error exportando PDF inventario: " . $e->getMessage());
            echo "Error al generar PDF: " . $e->getMessage();
        }
    }

    /**
     * Informe de reabastecimiento (solo administradores)
     * Agrupa por proveedor los medicamentos con stock bajo mínimo
     * o próximos a vencer, sugiriendo cantidad a reabastecer
     * Se exporta a Excel (mainModel::generar_excel_reporte) para que
     * las columnas no se sobrepongan con grandes volúmenes de datos
     */
    public function exportar_reabastecimiento_controller()
    {
        $rol_usuario = $_SESSION['rol_smp'] ?? 0;

        // Solo administradores pueden generar el informe
        if ($rol_usuario != 1) {
            echo "Acceso denegado: solo los administradores pueden generar el informe de reabastecimiento.";
            return;
        }

        $dias_vencimiento = 90;

        // Filtro opcional de sucursal (selector de la vista)
        $su_id = null;
        $sucursal_nombre = 'Todas las Sucursales';
        $f3 = isset($_GET['select3']) ? $_GET['select3'] : '';
        if ($f3 !== '' && is_numeric($f3) && (int)$f3 > 0) {
            $su_id = (int)$f3;
            try {
                $stmt_su = mainModel::conectar()->prepare("SELECT su_nombre FROM sucursales WHERE su_id = :su_id");
                $stmt_su->bindParam(':su_id', $su_id, PDO::PARAM_INT);
                $stmt_su->execute();
                $dato_su = $stmt_su->fetch(PDO::FETCH_ASSOC);
                $sucursal_nombre = $dato_su ? $dato_su['su_nombre'] : 'Sucursal ID ' . $su_id;
            } catch (PDOException $e) {
                error_log("Error obteniendo nombre de sucursal: " . $e->getMessage());
            }
        }

        try {
            $stmt = self::informe_reabastecimiento_model($su_id, $dias_vencimiento);
            $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($datos)) {
                echo "No hay medicamentos que requieran reabastecimiento (stock bajo mínimo ni próximos a vencer).";
                return;
            }

            $info_superior = [
                'Sucursal' => $sucursal_nombre,
                'Productos a reabastecer' => count($datos),
                'Vencimiento' => 'Dentro de ' . $dias_vencimiento . ' días',
                'Generado' => date('d/m/Y H:i:s'),
                'Usuario' => $_SESSION['nombre_smp'] ?? 'Sistema'
            ];

            // Encabezados planos: cada clave es una columna de las filas
            // (contrato de mainModel::generar_excel_reporte)
            $headers = [
                'PROVEEDOR',
                'MEDICAMENTO',
                'UNIDADES / CAJA',
                'STOCK (UDS)',
                'MÍNIMO',
                'MÁXIMO',
                'SUGERIDO',
                'MOTIVO',
                'F. VENCIMIENTO'
            ];

            $filas = [];
            $proveedor_actual = null;
            $subtotal_sugerido = 0;
            $subtotal_productos = 0;
            $total_sugerido = 0;
            $total_productos = 0;
            $total_vencimiento = 0;

            foreach ($datos as $row) {
                // Cambio de proveedor: agregar fila de subtotal
                if ($proveedor_actual !== null && $row['proveedor'] !== $proveedor_actual) {
                    $filas[] = self::fila_subtotal_reabastecimiento($proveedor_actual, $subtotal_productos, $subtotal_sugerido);
                    $subtotal_sugerido = 0;
                    $subtotal_productos = 0;
                }
                $proveedor_actual = $row['proveedor'];

                // Motivo de inclusión en el informe
                $motivos = [];
                if ($row['inv_total_unidades'] == 0) {
                    $motivos[] = 'Agotado';
                } elseif ($row['inv_minimo'] > 0 && $row['inv_total_unidades'] < $row['inv_minimo']) {
                    $motivos[] = 'Bajo stock';
                }
                if (!empty($row['proximo_vencimiento'])) {
                    $motivos[] = 'Vence pronto';
                }

                // Máximo sin configurar: se indica en texto (el helper lo deja pasar tal cual)
                $maximo_excel = ($row['inv_maximo'] !== null && $row['inv_maximo'] > 0)
                    ? (int) $row['inv_maximo']
                    : 'Sin límite';

                // Fila asociativa: los valores numéricos van en crudo para que
                // Excel los reconozca como números (igual que 'Mínimo'/'Máximo'
                // de la exportación de inventario)
                $filas[] = [
                    'PROVEEDOR' => $row['proveedor'],
                    'MEDICAMENTO' => $row['med_nombre_quimico'],
                    'UNIDADES / CAJA' => (int)($row['unidades_por_caja'] ?? 0),
                    'STOCK (UDS)' => (int) $row['inv_total_unidades'],
                    'MÍNIMO' => (int) $row['inv_minimo'],
                    'MÁXIMO' => $maximo_excel,
                    'SUGERIDO' => (int) $row['cantidad_sugerida'],
                    'MOTIVO' => implode(' / ', $motivos),
                    'F. VENCIMIENTO' => !empty($row['proximo_vencimiento'])
                        ? $row['proximo_vencimiento']
                        : ''
                ];

                $subtotal_sugerido += $row['cantidad_sugerida'];
                $subtotal_productos++;
                $total_sugerido += $row['cantidad_sugerida'];
                $total_productos++;
                if (!empty($row['proximo_vencimiento'])) {
                    $total_vencimiento++;
                }
            }

            // Subtotal del último proveedor
            if ($proveedor_actual !== null) {
                $filas[] = self::fila_subtotal_reabastecimiento($proveedor_actual, $subtotal_productos, $subtotal_sugerido);
            }

            // Total general
            $filas[] = self::fila_subtotal_reabastecimiento('TOTAL GENERAL', $total_productos, $total_sugerido, true);

            // Resumen del informe (antes se dibujaba al pie del PDF)
            $info_superior['Unidades sugeridas'] = number_format($total_sugerido) . ' unidades';
            $info_superior['Próximos a vencer'] = $total_vencimiento . ' productos';

            $fecha = date('Y-m-d_His');

            // Generar y descargar Excel directamente (HTML tabular .xls,
            // con el helper compartido, igual que los demás reportes del sistema)
            // Ojo: NO se usa 'columnas_totales' porque los subtotales por proveedor
            // y el total general ya vienen armados como filas dentro de $filas
            mainModel::generar_excel_reporte([
                'titulo' => 'INFORME DE REABASTECIMIENTO',
                'datos' => $filas,
                'headers' => $headers,
                'nombre_archivo' => 'Reabastecimiento_' . $fecha . '.xls',
                'formato_columnas' => [
                    'F. VENCIMIENTO' => 'fecha'
                ],
                'info_superior' => $info_superior
            ]);

        } catch (Exception $e) {
            error_log("Error exportando informe reabastecimiento: " . $e->getMessage());
            echo "Error al generar el informe: " . $e->getMessage();
        }
    }

    /**
     * Fila de subtotal (por proveedor o total general) para el informe
     * Se arma como texto (nunca números) para que la suma automática de
     * mainModel::generar_excel_reporte jamás duplique estos valores
     */
    private static function fila_subtotal_reabastecimiento($etiqueta, $productos, $sugerido, $es_total_general = false)
    {
        $prefijo = $es_total_general ? '' : 'SUBTOTAL ';
        return [
            'PROVEEDOR' => $prefijo . $etiqueta,
            'MEDICAMENTO' => $productos . ' productos',
            'UNIDADES / CAJA' => '',
            'STOCK (UDS)' => '',
            'MÍNIMO' => '',
            'MÁXIMO' => '',
            'SUGERIDO' => number_format($sugerido, 0, ',', '.') . ' uds',
            'MOTIVO' => '',
            'F. VENCIMIENTO' => ''
        ];
    }

    /* ===== OBTENER DATOS PARA BALANCE ===== */
    public function obtener_datos_balance_controller($med_id)
    {
        try {
            $sql = mainModel::conectar()->prepare("
                SELECT
                    lm.lm_costo_lista,
                    lm.lm_precio_costo,
                    lm.lm_precio_compra,
                    lm.lm_margen_u,
                    lm.lm_margen_c,
                    lm.lm_precio_venta,
                    lm.lm_precio_min_u,
                    lm.lm_precio_min_c,
                    lm.lm_cant_unidad AS unidades_caja,
                    COALESCE(lp.pr_razon_social, mp.pr_razon_social, 'Sin proveedor') AS proveedor,
                    m.med_nombre_quimico AS medicamento
                FROM lote_medicamento lm
                LEFT JOIN proveedores lp ON lm.pr_id = lp.pr_id
                LEFT JOIN medicamento m ON lm.med_id = m.med_id
                LEFT JOIN proveedores mp ON m.pr_id = mp.pr_id
                WHERE lm.med_id = :med_id
                ORDER BY lm.lm_fecha_ingreso DESC
                LIMIT 1
            ");

            $sql->bindParam(":med_id", $med_id);
            $sql->execute();

            if ($sql->rowCount() > 0) {
                $datos = $sql->fetch(PDO::FETCH_ASSOC);
                return [
                    'success' => true,
                    'costo_lista' => $datos['lm_costo_lista'],
                    'precio_costo' => $datos['lm_precio_costo'],
                    'precio_compra' => $datos['lm_precio_compra'],
                    'unidades_caja' => $datos['unidades_caja'] ?? 1,
                    'margen_u' => $datos['lm_margen_u'],
                    'margen_c' => $datos['lm_margen_c'],
                    'precio_venta' => $datos['lm_precio_venta'],
                    'precio_min_u' => $datos['lm_precio_min_u'],
                    'precio_min_c' => $datos['lm_precio_min_c'],
                    'proveedor' => $datos['proveedor'],
                    'medicamento' => $datos['medicamento']
                ];
            } else {
                $sql_med = mainModel::conectar()->prepare("
                    SELECT
                        m.med_id,
                        m.med_nombre_quimico,
                        COALESCE(p.pr_razon_social, 'Sin proveedor') AS proveedor
                    FROM medicamento m
                    LEFT JOIN proveedores p ON m.pr_id = p.pr_id
                    WHERE m.med_id = :med_id
                ");

                $sql_med->bindParam(":med_id", $med_id);
                $sql_med->execute();

                if ($sql_med->rowCount() > 0) {
                    $datos_med = $sql_med->fetch(PDO::FETCH_ASSOC);
                    return [
                        'success' => true,
                        'costo_lista' => null,
                        'precio_costo' => null,
                        'precio_compra' => null,
                        'unidades_caja' => 1,
                        'margen_u' => null,
                        'margen_c' => null,
                        'precio_venta' => null,
                        'precio_min_u' => null,
                        'precio_min_c' => null,
                        'proveedor' => $datos_med['proveedor'],
                        'medicamento' => $datos_med['med_nombre_quimico']
                    ];
                } else {
                    return ['success' => false, 'error' => 'Medicamento no encontrado'];
                }
            }
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Error interno del servidor: ' . $e->getMessage()];
        }
    }

    /* ===== APLICAR BALANCE DE PRECIOS ===== */
    public function balance_precios_controller($med_id, $costo_lista, $precio_costo, $unidades_caja, $margen_u, $margen_c, $precio_venta, $precio_min_u, $precio_min_c)
    {
        try {
            // Validar permisos
            $rol_usuario = $_SESSION['rol_smp'] ?? 0;
            if ($rol_usuario != 1) {
                return [
                    'Alerta' => 'simple',
                    'Titulo' => 'Permiso denegado',
                    'texto' => 'Solo administradores pueden realizar balance de precios',
                    'Tipo' => 'error'
                ];
            }

            // Validar márgenes: 0-100, máximo 2 decimales
            $margen_u = round(max(0, min(100, floatval($margen_u ?? 0))), 2);
            $margen_c = round(max(0, min(100, floatval($margen_c ?? 0))), 2);
            $costo_lista = round(max(0, floatval($costo_lista ?? 0)), 2);
            $precio_costo = round(max(0, floatval($precio_costo ?? 0)), 2);
            $unidades_caja = max(1, intval($unidades_caja ?? 1));

            // Obtener todos los lotes activos de este medicamento en todas las sucursales
            $sql_lotes = mainModel::conectar()->prepare("
                SELECT lm_id, lm_numero_lote, lm_precio_venta, su_id
                FROM lote_medicamento
                WHERE med_id = :med_id
                  AND lm_estado = 'activo'
                  AND lm_cant_actual_unidades > 0
            ");

            $sql_lotes->bindParam(":med_id", $med_id);
            $sql_lotes->execute();

            $lotes = $sql_lotes->fetchAll(PDO::FETCH_ASSOC);
            $cantidad_lotes = count($lotes);

            if ($cantidad_lotes == 0) {
                return [
                    'Alerta' => 'simple',
                    'Titulo' => 'Sin lotes activos',
                    'texto' => 'No hay lotes activos para este medicamento',
                    'Tipo' => 'warning'
                ];
            }

            // Preparar datos de actualización
            $datos_up = [
                'lm_costo_lista' => $costo_lista,
                'lm_precio_costo' => $precio_costo,
                'lm_cant_unidad' => $unidades_caja,
                'lm_margen_u' => $margen_u,
                'lm_margen_c' => $margen_c,
                'lm_precio_venta' => $precio_venta,
                'lm_precio_min_u' => $precio_min_u,
                'lm_precio_min_c' => $precio_min_c
            ];

            // Actualizar cada lote
            $lotes_actualizados = 0;
            $errores = [];

            foreach ($lotes as $lote) {
                $datos_up['ID'] = $lote['lm_id'];

                try {
                    $resultado = loteModel::actualizar_lote_model(null, $datos_up);
                    if ($resultado->rowCount() == 1) {
                        $lotes_actualizados++;

                        // Registrar historial del lote
                        $historial = [
                            'lm_id' => $lote['lm_id'],
                            'us_id' => $_SESSION['id_smp'],
                            'hl_accion' => 'balance',
                            'hl_descripcion' => 'Balance de precios aplicado a lote ' . $lote['lm_numero_lote']
                        ];
                        loteModel::registrar_historial_lote_model(null, $historial);

                        // Registrar en balance_precios
                        $detalle = json_encode([
                            'costo_lista' => $costo_lista,
                            'precio_costo' => $precio_costo,
                            'unidades_caja' => $unidades_caja,
                            'margen_u' => $margen_u,
                            'margen_c' => $margen_c,
                            'precio_venta' => $precio_venta,
                            'precio_min_u' => $precio_min_u,
                            'precio_min_c' => $precio_min_c
                        ]);
                        preciosModel::registrar_balance_precio_model(
                            null,
                            $lote['lm_id'],
                            $_SESSION['id_smp'],
                            $lote['lm_precio_venta'],
                            $precio_venta,
                            $detalle
                        );
                    } else {
                        $errores[] = 'Lote ' . $lote['lm_numero_lote'];
                    }
                } catch (Exception $e) {
                    $errores[] = 'Lote ' . $lote['lm_numero_lote'] . ' (Error: ' . $e->getMessage() . ')';
                }
            }

            if ($lotes_actualizados > 0) {
                $mensaje = "Balance aplicado correctamente a $lotes_actualizados de $cantidad_lotes lotes";

                if (!empty($errores)) {
                    $mensaje .= ". Errores en: " . implode(', ', $errores);
                }

                return [
                    'Alerta' => 'recargar',
                    'Titulo' => 'Balance aplicado',
                    'texto' => $mensaje,
                    'Tipo' => $lotes_actualizados == $cantidad_lotes ? 'success' : 'warning'
                ];
            } else {
                return [
                    'Alerta' => 'simple',
                    'Titulo' => 'Error en balance',
                    'texto' => 'No se pudo aplicar el balance a ningún lote. Errores: ' . implode(', ', $errores),
                    'Tipo' => 'error'
                ];
            }

        } catch (Exception $e) {
            return [
                'Alerta' => 'simple',
                'Titulo' => 'Error interno',
                'texto' => 'Ocurrió un error interno al aplicar el balance',
                'Tipo' => 'error'
            ];
        }
    }

    /* ===== OBTENER DETALLE GENERAL DE INVENTARIO ===== */
    public function detalle_general_controller($med_id, $su_id)
    {
        try {
            // Si su_id es null o 0, es vista agregada
            if ($su_id === null || $su_id === 0) {
                $sql = mainModel::conectar()->prepare("
                    SELECT
                        SUM(i.inv_total_cajas) as total_cajas,
                        SUM(i.inv_total_unidades) as total_unidades,
                        SUM(i.inv_total_valorado) as total_valorado,
                        CASE
                            WHEN SUM(i.inv_total_unidades) <= 0 THEN 'agotado'
                            WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < MIN(i.inv_minimo) THEN 'critico'
                            WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < (MIN(i.inv_minimo) * 1.5) THEN 'bajo'
                            WHEN MAX(i.inv_maximo) > 0 AND SUM(i.inv_total_unidades) > MAX(i.inv_maximo) THEN 'exceso'
                            ELSE 'normal'
                        END as estado,
                        CASE
                            WHEN SUM(i.inv_total_unidades) <= 0 THEN '<span class=\"badge bdan\"><ion-icon name=\"close-circle-outline\"></ion-icon> AGOTADO</span>'
                            WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < MIN(i.inv_minimo) THEN '<span class=\"badge bdan\"><ion-icon name=\"alert-circle-outline\"></ion-icon> CRÍTICO</span>'
                            WHEN MIN(i.inv_minimo) > 0 AND SUM(i.inv_total_unidades) < (MIN(i.inv_minimo) * 1.5) THEN '<span class=\"badge bwar\"><ion-icon name=\"warning-outline\"></ion-icon> BAJO</span>'
                            WHEN MAX(i.inv_maximo) > 0 AND SUM(i.inv_total_unidades) > MAX(i.inv_maximo) THEN '<span class=\"badge bdan\"><ion-icon name=\"trending-up-outline\"></ion-icon> EXCESO</span>'
                            ELSE '<span class=\"badge bgr\"><ion-icon name=\"checkmark-circle-outline\"></ion-icon> NORMAL</span>'
                        END as estado_html,
                        m.med_nombre_quimico as medicamento,
                        m.med_presentacion,
                        ff.ff_nombre as forma_farmaceutica,
                        uf.uf_nombre as uso_farmacologico,
                        COALESCE(p.pr_razon_social, 'Proveedor eliminado') as laboral,
                        GROUP_CONCAT(DISTINCT s.su_nombre ORDER BY s.su_nombre SEPARATOR ', ') as sucursal
                    FROM inventarios i
                    LEFT JOIN medicamento m ON i.med_id = m.med_id
                    LEFT JOIN forma_farmaceutica ff ON m.ff_id = ff.ff_id
                    LEFT JOIN uso_farmacologico uf ON m.uf_id = uf.uf_id
                    LEFT JOIN proveedores p ON m.pr_id = p.pr_id
                    LEFT JOIN sucursales s ON i.su_id = s.su_id
                    WHERE i.med_id = :med_id
                    GROUP BY m.med_id, m.med_nombre_quimico, m.med_presentacion,
                             ff.ff_nombre, uf.uf_nombre, COALESCE(p.pr_razon_social, 'Proveedor eliminado')
                    LIMIT 1
                ");

                $sql->bindParam(":med_id", $med_id);
                $sql->execute();

                if ($sql->rowCount() > 0) {
                    $datos = $sql->fetch(PDO::FETCH_ASSOC);
                    return $datos;
                } else {
                    return null;
                }
            } else {
                // Vista normal por sucursal
                $sql = mainModel::conectar()->prepare("
                    SELECT
                        i.inv_total_cajas,
                        i.inv_total_unidades,
                        i.inv_total_valorado,
                        CASE
                            WHEN i.inv_total_unidades <= 0 THEN 'agotado'
                            WHEN i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo THEN 'critico'
                            WHEN i.inv_minimo > 0 AND i.inv_total_unidades < (i.inv_minimo * 1.5) THEN 'bajo'
                            WHEN i.inv_maximo > 0 AND i.inv_total_unidades > i.inv_maximo THEN 'exceso'
                            ELSE 'normal'
                        END as estado,
                        CASE
                            WHEN i.inv_total_unidades <= 0 THEN '<span class=\"badge bdan\"><ion-icon name=\"close-circle-outline\"></ion-icon> AGOTADO</span>'
                            WHEN i.inv_minimo > 0 AND i.inv_total_unidades < i.inv_minimo THEN '<span class=\"badge bdan\"><ion-icon name=\"alert-circle-outline\"></ion-icon> CRÍTICO</span>'
                            WHEN i.inv_minimo > 0 AND i.inv_total_unidades < (i.inv_minimo * 1.5) THEN '<span class=\"badge bwar\"><ion-icon name=\"warning-outline\"></ion-icon> BAJO</span>'
                            WHEN i.inv_maximo > 0 AND i.inv_total_unidades > i.inv_maximo THEN '<span class=\"badge bdan\"><ion-icon name=\"trending-up-outline\"></ion-icon> EXCESO</span>'
                            ELSE '<span class=\"badge bgr\"><ion-icon name=\"checkmark-circle-outline\"></ion-icon> NORMAL</span>'
                        END as estado_html,
                        m.med_nombre_quimico as medicamento,
                        m.med_presentacion,
                        ff.ff_nombre as forma_farmaceutica,
                        uf.uf_nombre as uso_farmacologico,
                        COALESCE(p.pr_razon_social, 'Proveedor eliminado') as laboral,
                        s.su_nombre as sucursal
                    FROM inventarios i
                    LEFT JOIN medicamento m ON i.med_id = m.med_id
                    LEFT JOIN forma_farmaceutica ff ON m.ff_id = ff.ff_id
                    LEFT JOIN uso_farmacologico uf ON m.uf_id = uf.uf_id
                    LEFT JOIN proveedores p ON m.pr_id = p.pr_id
                    LEFT JOIN sucursales s ON i.su_id = s.su_id
                    WHERE i.med_id = :med_id AND i.su_id = :su_id
                    LIMIT 1
                ");

                $sql->bindParam(":med_id", $med_id);
                $sql->bindParam(":su_id", $su_id);
                $sql->execute();

                if ($sql->rowCount() > 0) {
                    $datos = $sql->fetch(PDO::FETCH_ASSOC);
                    return $datos;
                } else {
                    return null;
                }
            }
        } catch (Exception $e) {
            error_log("Error obteniendo detalle general: " . $e->getMessage());
            return null;
        }
    }

    /* ===== OBTENER LOTES DISPONIBLES ===== */
    public function lotes_disponibles_controller($med_id, $su_id)
    {
        try {
            // Si su_id es null o 0, mostrar lotes de todas las sucursales
            if ($su_id === null || $su_id === 0) {
                $sql = mainModel::conectar()->prepare("
                    SELECT
                        lm.lm_numero_lote,
                        lm.lm_cant_actual_unidades,
                        lm.lm_precio_venta,
                        lm.lm_fecha_vencimiento,
                        s.su_nombre as sucursal,
                        CASE
                            WHEN lm.lm_estado = 'activo' THEN 'Activo'
                            WHEN lm.lm_estado = 'en_espera' THEN 'En Espera'
                            WHEN lm.lm_estado = 'terminado' THEN 'Terminado'
                            WHEN lm.lm_estado = 'caducado' THEN 'Caducado'
                            ELSE lm.lm_estado
                        END as estado
                    FROM lote_medicamento lm
                    INNER JOIN sucursales s ON lm.su_id = s.su_id
                    WHERE lm.med_id = :med_id
                      AND lm.lm_estado = 'activo'
                      AND lm.lm_cant_actual_unidades > 0
                    ORDER BY s.su_nombre, lm.lm_fecha_vencimiento ASC
                ");

                $sql->bindParam(":med_id", $med_id);
                $sql->execute();

                return $sql->fetchAll(PDO::FETCH_ASSOC);
            } else {
                // Vista normal por sucursal
                $sql = mainModel::conectar()->prepare("
                    SELECT
                        lm.lm_numero_lote,
                        lm.lm_cant_actual_unidades,
                        lm.lm_precio_venta,
                        lm.lm_fecha_vencimiento,
                        s.su_nombre as sucursal,
                        CASE
                            WHEN lm.lm_estado = 'activo' THEN 'Activo'
                            WHEN lm.lm_estado = 'en_espera' THEN 'En Espera'
                            WHEN lm.lm_estado = 'terminado' THEN 'Terminado'
                            WHEN lm.lm_estado = 'caducado' THEN 'Caducado'
                            ELSE lm.lm_estado
                        END as estado
                    FROM lote_medicamento lm
                    INNER JOIN sucursales s ON lm.su_id = s.su_id
                    WHERE lm.med_id = :med_id
                      AND lm.su_id = :su_id
                      AND lm.lm_estado = 'activo'
                      AND lm.lm_cant_actual_unidades > 0
                    ORDER BY lm.lm_fecha_vencimiento ASC
                ");

                $sql->bindParam(":med_id", $med_id);
                $sql->bindParam(":su_id", $su_id);
                $sql->execute();

                $lotes = $sql->fetchAll(PDO::FETCH_ASSOC);

                return $lotes;
            }
        } catch (Exception $e) {
            error_log("Error obteniendo lotes disponibles: " . $e->getMessage());
            return [];
        }
    }

    public function guardar_balance_controller($med_id, $su_id, $costo_lista, $precio_costo, $unidades_caja, $margen_u, $margen_c, $precio_venta, $precio_min_u, $precio_min_c)
    {
        try {
            $rol_usuario = $_SESSION['rol_smp'] ?? 0;
            if ($rol_usuario != 1) {
                return ['success' => false, 'error' => 'Solo administradores pueden realizar balance de precios'];
            }

            // Validar márgenes: 0-100, máximo 2 decimales
            $margen_u = round(max(0, min(100, floatval($margen_u ?? 0))), 2);
            $margen_c = round(max(0, min(100, floatval($margen_c ?? 0))), 2);
            $costo_lista = round(max(0, floatval($costo_lista ?? 0)), 2);
            $precio_costo = round(max(0, floatval($precio_costo ?? 0)), 2);
            $unidades_caja = max(1, intval($unidades_caja ?? 1));

            $sql_lotes = mainModel::conectar()->prepare("
                SELECT lm_id, lm_numero_lote, lm_precio_venta
                FROM lote_medicamento
                WHERE med_id = :med_id
                  AND lm_estado = 'activo'
                  AND lm_cant_actual_unidades > 0
            ");
            $sql_lotes->bindParam(":med_id", $med_id);
            $sql_lotes->execute();
            $lotes = $sql_lotes->fetchAll(PDO::FETCH_ASSOC);

            if (empty($lotes)) {
                return ['success' => false, 'error' => 'No hay lotes activos para este medicamento'];
            }

            $lotes_actualizados = 0;
            foreach ($lotes as $lote) {
                $datos_up = [
                    'ID' => $lote['lm_id'],
                    'lm_costo_lista' => $costo_lista,
                    'lm_precio_costo' => $precio_costo,
                    'lm_cant_unidad' => $unidades_caja,
                    'lm_margen_u' => $margen_u,
                    'lm_margen_c' => $margen_c,
                    'lm_precio_venta' => $precio_venta,
                    'lm_precio_min_u' => $precio_min_u,
                    'lm_precio_min_c' => $precio_min_c
                ];
                $resultado = loteModel::actualizar_lote_model(null, $datos_up);
                if ($resultado->rowCount() >= 0) {
                    $lotes_actualizados++;
                }
            }

            if ($lotes_actualizados > 0) {
                return ['success' => true, 'lotes_actualizados' => $lotes_actualizados];
            } else {
                return ['success' => false, 'error' => 'No se pudo actualizar ningún lote'];
            }
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Error interno del servidor'];
        }
    }
}
