<?php

if ($peticionAjax) {
    require_once "../models/medicamentoModel.php";
} else {
    require_once "./models/medicamentoModel.php";
}



class medicamentoController extends medicamentoModel
{

    /* -----------------------------------controlador para recabar datos de los selects------------------------------------------ */
    public function datos_extras_controller()
    {


        return mainModel::datos_extras_model();
    }



    /* -----------------------------------controlador para agregar medicamentos------------------------------------------ */
    public function agregar_medicamento_controller()
    {
        $privilegio = $_SESSION['rol_smp'] ?? 0;

        if ($privilegio == 3) {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Acceso denegado",
                "texto" => "Solo los administradores y gerentes pueden agregar medicamentos",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }

        /* limpiamos cadena de caracteres ingresados en POST */
        $nombre = mainModel::limpiar_cadena($_POST['Nombre_reg']);
        $principio = mainModel::limpiar_cadena($_POST['Principio_reg']);
        $accion = mainModel::limpiar_cadena($_POST['Accion_reg']);
        $descripcion = mainModel::limpiar_cadena($_POST['Descripcion_reg']);
        $presentacion = mainModel::limpiar_cadena($_POST['Presentacion_reg']);
        $codigoBarras = mainModel::limpiar_cadena($_POST['CodigoBarras_reg']);
        /* Código de producto del catálogo SIAT (siat_productos.pro_codigo).
           Se guarda como string porque med_codigo_sin es varchar y referencia
           un código del catálogo oficial del SIN, no un número entero. */
        $codigoSin = mainModel::limpiar_cadena($_POST['CodigoSin_reg']);
        /* "Sin codigo SIN" llega como cadena vacia. med_codigo_sin tiene FK a
           siat_productos, y MySQL trata '' como un valor distinto de NULL: '' no
           existe en el catalogo y viola la FK (error 1452) al guardar. NULL si se
           permite (la columna es anulable), asi que el vacio se convierte en NULL
           para que un medicamento sin homologacion se pueda registrar. */
        if ($codigoSin === '') {
            $codigoSin = null;
        }

        $uso = mainModel::limpiar_cadena($_POST['Uso_reg']);
        $forma = mainModel::limpiar_cadena($_POST['Forma_reg']);
        $via = mainModel::limpiar_cadena($_POST['Via_reg']);
        $proveedor = mainModel::limpiar_cadena($_POST['Proveedor_reg']);

        $uso = (int)$uso;
        $forma = (int)$forma;
        $via = (int)$via;
        $proveedor = (int)$proveedor;

        /* verificamos que los campos requeridos no esten vacios */
        if ($nombre == "" || $principio == "" || $accion == "" || $presentacion == "" || $uso == "" || $forma == "" || $via == "") {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Ocurrió un error inesperado",
                "texto" => "No se ha podido registrar el medicamento, por favor intente nuevamente!",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }
        /* Validaciones simples: solo verificar campos obligatorios no vacíos */
        if (mb_strlen($nombre) < 1) {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto" => "El NOMBRE COMERCIAL es obligatorio",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }

        if (mb_strlen($principio) < 1) {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto" => "El PRINCIPIO ACTIVO es obligatorio",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }

        if (mb_strlen($accion) < 1) {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto" => "La ACCION FARMACOLOGICA es obligatoria",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }

        if (mb_strlen($presentacion) < 1) {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto" => "La PRESENTACION es obligatoria",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }


        /* verificar valor de selects no negativo */
        if ($uso <= 0 || $forma <= 0 || $via <= 0) {
            $uso = ($uso > 0) ? $uso : 10;
            $forma = ($forma > 0) ? $forma : 10;
            $via = ($via > 0) ? $via : 10;
            $proveedor = ($proveedor > 0) ? $proveedor : 10;
        }
        $datos_med = [
            "Nombre" =>  $nombre,
            "Principio" => $principio,
            "Accion" => $accion,
            "Presentacion" => $presentacion,
            "Uso" => $uso,
            "Forma" => $forma,
            "Via" => $via,
            "Proveedor" => $proveedor,
            "Descripcion" => $descripcion,
            "CodigoBarras" => $codigoBarras,
            "CodigoSin" => $codigoSin
        ];
        $agregar_datos = medicamentoModel::agregar_medicamento_model($datos_med);

        /* verificamos que el modelo inserto la informacion en la base de datos */

        if ($agregar_datos->rowCount() == 1) {
            $alerta = [
                "Alerta" => "recargar",
                "Titulo" => "Medicamento Registrado correctamente",
                "texto" => "Medicamento se ha registrado con exito",
                "Tipo" => "success"
            ];
            echo json_encode($alerta);
            exit();
        } else {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Ocurrió un error inesperado",
                "texto" => "No se ha podido registrar el medicamento, por favor intente nuevamente.",
                "Tipo" => "error"
            ];
            echo json_encode($alerta);
            exit();
        }
    }

    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */

    public function paginado_medicamento_controller($pagina, $registros, $privilegio, $url, $busqueda = "", $f1 = "", $f2 = "", $f3 = "", $f4 = "")
    {
        /* Limpiar parámetros */
        $pagina = mainModel::limpiar_cadena($pagina);
        $registros = mainModel::limpiar_cadena($registros);
        $privilegio = mainModel::limpiar_cadena($privilegio); 
        $url = mainModel::limpiar_cadena($url);
        $url = SERVER_URL . $url . '/';
        $busqueda = mainModel::limpiar_cadena($busqueda);
        $f1 = mainModel::limpiar_cadena($f1); 
        $f2 = mainModel::limpiar_cadena($f2); 
        $f3 = mainModel::limpiar_cadena($f3); 
        $f4 = mainModel::limpiar_cadena($f4); 

        $tabla = '';
        $pagina = (isset($pagina) && $pagina > 0) ? (int) $pagina : 1;
        $inicio = ($pagina > 0) ? (($pagina * $registros) - $registros) : 0;

        /* ===== CONSTRUIR WHERE DINÁMICO ===== */
        $whereParts = [];

        // Validar estados activos (comentado para mostrar todos)
        // $whereParts[] = "(ff.ff_estado = 1 OR ff.ff_estado IS NULL)";
        // $whereParts[] = "(vd.vd_estado = 1 OR vd.vd_estado IS NULL)";
        // $whereParts[] = "(uf.uf_estado = 1 OR uf.uf_estado IS NULL)";

        // Búsqueda por texto
        if (!empty($busqueda)) {
            $whereParts[] = "(
                    m.med_nombre_quimico LIKE '%$busqueda%' OR
                    m.med_principio_activo LIKE '%$busqueda%' OR
                    m.med_presentacion LIKE '%$busqueda%' OR
                    m.med_accion_farmacologica LIKE '%$busqueda%' OR
                    m.med_codigo_barras LIKE '%$busqueda%'
                )";
        }

        // Filtros por selects
        if ($f1 !== '' && is_numeric($f1)) {
            $whereParts[] = "m.pr_id = " . (int)$f1;
        }

        if ($f2 !== '' && is_numeric($f2)) {
            $whereParts[] = "m.vd_id = " . (int)$f2;
        }

        if ($f3 !== '' && is_numeric($f3)) {
            $whereParts[] = "m.ff_id = " . (int)$f3;
        }

        if ($f4 !== '' && is_numeric($f4)) {
            $whereParts[] = "m.uf_id = " . (int)$f4;
        }

        $whereSQL = count($whereParts) > 0 ? "WHERE " . implode(' AND ', $whereParts) : "";

        /* ===== CONSULTA SQL ===== */
        $consulta = "
                SELECT
                    SQL_CALC_FOUND_ROWS
                    m.med_id,
                    m.med_nombre_quimico,
                    m.med_principio_activo,
                    m.med_accion_farmacologica,
                    m.med_presentacion,
                    m.med_codigo_barras,
                    m.med_creado_en,
                    m.med_actualizado_en,
                    ff.ff_nombre AS forma_farmaceutica,
                    vd.vd_nombre AS via_administracion,
                    uf.uf_nombre AS uso_farmacologico
                FROM medicamento AS m
                LEFT JOIN forma_farmaceutica AS ff ON m.ff_id = ff.ff_id
                LEFT JOIN via_de_administracion AS vd ON m.vd_id = vd.vd_id
                LEFT JOIN uso_farmacologico AS uf ON m.uf_id = uf.uf_id
                LEFT JOIN proveedores AS pr ON m.pr_id = pr.pr_id
                $whereSQL
                ORDER BY m.med_nombre_quimico ASC
                LIMIT $inicio, $registros
            ";

        /* ===== EJECUTAR CONSULTA ===== */
        try {
            $conexion = mainModel::conectar();

            // 🛠️ DEBUG: Mostrar la consulta generada
            error_log("=== SQL GENERADO ===");
            error_log($consulta);

            $datos = $conexion->query($consulta);
            $datos = $datos->fetchAll();

            $total = $conexion->query("SELECT FOUND_ROWS()");
            $total = (int)$total->fetchColumn();

            error_log("Total registros encontrados: $total");
        } catch (PDOException $e) {
            error_log("  ERROR SQL: " . $e->getMessage());
            return '<div class="error" style="padding:20px;color:red;">
                            <strong>Error en la consulta:</strong><br>' .
                htmlspecialchars($e->getMessage()) .
                '</div>';
        }

        $Npaginas = ceil($total / $registros);

        /* ===== CONSTRUIR TABLA ===== */
        $tabla .= '
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width: 5%;">N°</th>
                                <th style="width: 30%;">NOMBRE Y PRINCIPIO</th>
                                <th style="width: 20%;">FORMA VÍA USO</th>
                                <th style="width: 15%;">PRESENTACIÓN</th>
                                <th style="width: 15%;">CÓDIGO DE BARRAS</th>
                            </tr>
                        </thead>
                        <tbody>
            ';

        if ($pagina <= $Npaginas && $total >= 1) {
            $contador = $inicio + 1;
            $reg_inicio = $inicio + 1;

            foreach ($datos as $rows) {
                $barcodeText = $rows['med_codigo_barras'];
                if (!empty($barcodeText)) {
                    $barcodeDisplay = '<span class="barcode-text">' . htmlspecialchars($barcodeText) . '</span>';
                } else {
                    $barcodeDisplay = '<span class="barcode-cell-empty">—</span>';
                }

                $onclick = ($privilegio != 3) ? ' onclick="MedicamentosModals.abrirModalEditar(' . $rows['med_id'] . ')" style="cursor: pointer;"' : '';

                $tabla .= '
                        <tr' . $onclick . '>
                            <td>' . $contador . '</td>
                            <td>
                                <div class="td-main"><strong>' . htmlspecialchars($rows['med_nombre_quimico']) . '</strong></div>
                                <div class="td-sub">' . htmlspecialchars($rows['med_principio_activo']) . '</div>
                            </td>
                            <td>
                                <div class="td-main">' . htmlspecialchars($rows['forma_farmaceutica'] ?? 'Sin forma') . '</div>
                                <div class="td-sub">' . htmlspecialchars($rows['via_administracion'] ?? 'Sin vía') . ' - ' . htmlspecialchars($rows['uso_farmacologico'] ?? 'Sin uso') . '</div>
                            </td>
                            <td>' . htmlspecialchars($rows['med_presentacion']) . '</td>
                             <td>' . $barcodeDisplay . '</td>
                         </tr>
                    ';
                $contador++;
            }
            $reg_final = $contador - 1;
        } else {
            if ($total >= 1) {
                $tabla .= '<tr><td colspan="5"><a class="btn-primary" href="' . $url . '">Recargar</a></td></tr>';
                    } else {
                        $tabla .= '<tr><td colspan="5" style="text-align:center;"><ion-icon name="medical-outline"></ion-icon> Sin medicamentos registrados</td></tr>';
                    }
        }

        $tabla .= '
                        </tbody>
                    </table>
                </div>
            ';

        if ($pagina <= $Npaginas && $total >= 1) {
            $tabla .= '<p class="table-page-footer">Mostrando registros' . $reg_inicio . ' al ' . $reg_final . ' de un total de ' . $total . '</p>';
            $tabla .= mainModel::paginador_tablas_main($pagina, $Npaginas, $url, 5);
        }



        return $tabla;
    }


    /* -----------------------------------controlador para recuperar datos de un medicamento en especifico------------------------------------------ */
    public function datos_medicamento_controller($med_id)
    {
        $med_id = (int)$med_id;

        if ($med_id <= 0) {
            return json_encode(['error' => 'ID inválido']);
        }

        try {
            $stmt = self::datos_medicamento_single_model($med_id);
            $medicamento = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$medicamento) {
                return json_encode(['error' => 'Medicamento no encontrado']);
            }

            return json_encode($medicamento, JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            error_log("Error en datos_medicamento_controller: " . $e->getMessage());
            return json_encode(['error' => 'Error al cargar datos']);
        }
    }

    /* -----------------------------------controlador para actualizar medicamentos------------------------------------------ */
    public function actualizar_medicamento_controller()
    {
        $privilegio = $_SESSION['rol_smp'] ?? 0;

        if ($privilegio == 3) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Acceso denegado",
                "texto"  => "Solo los administradores y gerentes pueden actualizar medicamentos",
                "Tipo"   => "error"
            ]);
            exit();
        }

        /* obtenemos la id de medicamento */
        $id = mainModel::limpiar_cadena($_POST['med_id'] ?? '');
        /* verificamos que el medicamento exista en la base de datos */
        $check_med = mainModel::ejecutar_consulta_simple("SELECT * FROM medicamento WHERE med_id = '$id'");
        if ($check_med->rowCount() <= 0) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Error inesperado",
                "texto"  => "No se encontró el medicamento solicitado para actualizar.",
                "Tipo"   => "error"
            ]);
            exit();
        }
        /* en caso que el medicamento exista reserbamos la informacion actual  */
        $campos = $check_med->fetch();
        /*  con el metodo post tomamos todos los datos del formulario */
        $nombre        = mainModel::limpiar_cadena($_POST['Nombre_up']);
        $principio     = mainModel::limpiar_cadena($_POST['Principio_up']);
        $accion        = mainModel::limpiar_cadena($_POST['Accion_up']);
        $descripcion   = mainModel::limpiar_cadena($_POST['Descripcion_up']);
        $presentacion  = mainModel::limpiar_cadena($_POST['Presentacion_up']);
        $codigoBarras  = mainModel::limpiar_cadena($_POST['CodigoBarras_up']);
        /* Código de producto del catálogo SIAT (siat_productos.pro_codigo) */
        $codigoSin     = mainModel::limpiar_cadena($_POST['CodigoSin_up']);
        /* Vacio -> NULL: '' viola la FK a siat_productos (ver agregar). Asi un
           medicamento sin homologacion se puede editar y quedar en NULL. */
        if ($codigoSin === '') {
            $codigoSin = null;
        }
        $uso           = mainModel::limpiar_cadena($_POST['Uso_up']);
        $forma         = mainModel::limpiar_cadena($_POST['Forma_up']);
        $via           = mainModel::limpiar_cadena($_POST['Via_up']);
        $proveedor     = mainModel::limpiar_cadena($_POST['Proveedor_up']);
        /* verificamos que los campos obligatorios sean llenados correctamente */
        if (
            $nombre == "" || $principio == "" || $accion == "" || $presentacion == "" ||
            $uso == "" || $forma == "" || $via == ""
        ) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Error de validación",
                "texto"  => "Por favor, completa todos los campos obligatorios.",
                "Tipo"   => "error"
            ]);
            exit();
        }
        /* Validaciones simples: solo verificar campos obligatorios no vacíos */
        if (mb_strlen($nombre) < 1) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto"  => "El NOMBRE COMERCIAL es obligatorio",
                "Tipo"   => "error"
            ]);
            exit();
        }

        if (mb_strlen($principio) < 1) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto"  => "El PRINCIPIO ACTIVO es obligatorio",
                "Tipo"   => "error"
            ]);
            exit();
        }

        if (mb_strlen($accion) < 1) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto"  => "La ACCION FARMACOLOGICA es obligatoria",
                "Tipo"   => "error"
            ]);
            exit();
        }

        if (mb_strlen($presentacion) < 1) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Campo requerido",
                "texto"  => "La PRESENTACION es obligatoria",
                "Tipo"   => "error"
            ]);
            exit();
        }
        /* validamos en enteros los campos con id foraneas */
        $uso = (int)$uso;
        $forma = (int)$forma;
        $via = (int)$via;

        /* preguntamos si estan vacios */
        if ($uso <= 0 || $forma <= 0 || $via <= 0) {
            $uso = ($uso > 0) ? $uso : 10;
            $forma = ($forma > 0) ? $forma : 10;
            $via = ($via > 0) ? $via : 10;
            $proveedor = ($proveedor > 0) ? $proveedor : 10;
        }
        /* en caso que se quiera restringir el duplicado de informacion */
        /*         if ($nombre != $campos['med_nombre_quimico']) {
            $check_nombre = mainModel::ejecutar_consulta_simple("SELECT med_id FROM medicamento WHERE med_nombre_quimico = '$nombre'");
            if ($check_nombre->rowCount() > 0) {
                echo json_encode([
                    "Alerta" => "simple",
                    "Titulo" => "Duplicado",
                    "texto"  => "Ya existe un medicamento con ese nombre comercial.",
                    "Tipo"   => "error"
                ]);
                exit();
            }
        } */
        /* alacenamos la informacion ya procesada y filtrada */
        $datos_med_up = [
            "Nombre"         => $nombre,
            "Principio"      => $principio,
            "Accion"         => $accion,
            "Descripcion"    => $descripcion,
            "Presentacion"   => $presentacion,
            "CodigoBarras"   => $codigoBarras,
            "Uso"            => $uso,
            "Forma"          => $forma,
            "Via"            => $via,
            "Proveedor"      => $proveedor,
            "CodigoSin"      => $codigoSin,
            "Id"             => $id
        ];
        /* preguntamos si se actualizo correctamente los datos */
        if (medicamentoModel::actualizar_medicamento_model($datos_med_up)) {
            $alerta = [
                "Alerta" => "recargar",
                "Titulo" => "Actualizado correctamente",
                "texto"  => "El medicamento se actualizó exitosamente.",
                "Tipo"   => "success"
            ];
        } else {
            $alerta = [
                "Alerta" => "simple",
                "Titulo" => "Error inesperado",
                "texto"  => "No se pudo actualizar el medicamento, intenta nuevamente.",
                "Tipo"   => "error"
            ];
        }

        echo json_encode($alerta);
    }

    public function eliminar_medicamento_controller()
    {
        $privilegio = $_SESSION['rol_smp'] ?? 0;
        
        if ($privilegio == 3) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Acceso denegado",
                "texto" => "Solo administradores y gerentes pueden eliminar medicamentos",
                "Tipo" => "error"
            ]);
            exit();
        }
        
        $med_id = mainModel::limpiar_cadena($_POST['med_id'] ?? 0);
        
        if (empty($med_id) || !is_numeric($med_id)) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Error",
                "texto" => "ID de medicamento no válido",
                "Tipo" => "error"
            ]);
            exit();
        }
        
        $check_med = mainModel::ejecutar_consulta_simple("SELECT med_id FROM medicamento WHERE med_id = '$med_id'");
        if ($check_med->rowCount() <= 0) {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Error",
                "texto" => "El medicamento no existe",
                "Tipo" => "error"
            ]);
            exit();
        }
        
        $eliminado = medicamentoModel::eliminar_medicamento_model($med_id);
        
        if ($eliminado->rowCount() > 0) {
            echo json_encode([
                "Alerta" => "recargar",
                "Titulo" => "Eliminado",
                "texto" => "Medicamento eliminado correctamente",
                "Tipo" => "success"
            ]);
        } else {
            echo json_encode([
                "Alerta" => "simple",
                "Titulo" => "Error",
                "texto" => "No se pudo eliminar el medicamento",
                "Tipo" => "error"
            ]);
        }
    }

    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */
    public function paginado_medicamento_via_controller($pagina, $registros, $privilegio, $url, $busqueda)
    {
        $pagina = mainModel::limpiar_cadena($pagina);
        $registros = mainModel::limpiar_cadena($registros);
        $privilegio = mainModel::limpiar_cadena($privilegio);
        $url = mainModel::limpiar_cadena($url);
        $url = SERVER_URL . $url . "/";
        $busqueda = mainModel::limpiar_cadena($busqueda);

        $tabla = "";

        $pagina = (isset($pagina) && $pagina > 0) ? (int)$pagina : 1;
        $inicio = ($pagina > 0) ? (($pagina * $registros) - $registros) : 0;

        if (isset($busqueda) && $busqueda != "") {
            $consulta = "
                    SELECT SQL_CALC_FOUND_ROWS *
                    FROM via_de_administracion
                    WHERE vd_nombre LIKE '%$busqueda%'
                    ORDER BY vd_nombre ASC
                    LIMIT $inicio, $registros
                ";
        } else {
            $consulta = "
                    SELECT SQL_CALC_FOUND_ROWS *
                    FROM via_de_administracion
                    ORDER BY vd_nombre ASC
                    LIMIT $inicio, $registros
                ";
        }

        $conexion = mainModel::conectar();
        $datos = $conexion->query($consulta);
        $datos = $datos->fetchAll();

        $total = $conexion->query("SELECT FOUND_ROWS()");
        $total = (int)$total->fetchColumn();
        $Npaginas = ceil($total / $registros);

        $tabla .= '
            <div class="table-container">
                <table class="table">
                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>NOMBRE</th>
                            <th>CREADO EN</th>
                            <th>ACTUALIZADO EN</th>
                            <th>ESTADO</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
            ';

        if ($pagina <= $Npaginas && $total >= 1) {
            $contador = $inicio + 1;
            $reg_inicio = $inicio + 1;

            foreach ($datos as $rows) {
                // Estado visual
                $estado = $rows['vd_estado'] == 1 ? '<span class="estado-activo">Activo</span>' : '<span class="estado-inactivo">Inactivo</span>';

                $tabla .= '
                        <tr>
                            <td>' . $contador . '</td>
                            <td>' . htmlspecialchars($rows["vd_nombre"]) . '</td>
                            <td>' . date('d/m/Y H:i', strtotime($rows["vd_creado_en"])) . '</td>
                            <td>' . date('d/m/Y H:i', strtotime($rows["vd_actualizado_en"])) . '</td>
                            <td>' . $estado . '</td>
                            <td>
                                <a href="' . SERVER_URL . 'viaActualizar/' . mainModel::encryption($rows['vd_id']) . '/" class="btn-editar">Editar</a>
                                <form action="' . SERVER_URL . 'ajax/medicamentoAjax.php" class="FormularioAjax" method="POST" data-form="delete" autocomplete="off">
                                    <input type="hidden" name="medicamento_del" value="' . mainModel::encryption($rows['med_id']) . '">
                                    <button type="submit" class="btn-disable">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    ';
                $contador++;
            }

            $reg_final = $contador - 1;
        } else {
            if ($total >= 1) {
                $tabla .= '<tr><td colspan="6"><a class="btn-primary" href="' . $url . '">Recargar</a></td></tr>';
            } else {
                $tabla .= '<tr><td colspan="6">No hay registros en el sistema.</td></tr>';
            }
        }

        $tabla .= '
                    </tbody>
                </table>
            </div>
            ';

        if ($pagina <= $Npaginas && $total >= 1) {
            $tabla .= '<p>Mostrando registros ' . $reg_inicio . ' al ' . $reg_final . ' de un total de ' . $total . '</p>';
            $tabla .= mainModel::paginador_tablas($pagina, $Npaginas, $url, 5);
        }

        return $tabla;
    }
    /* -----------------------------------controlador saber el ultimo id de lote------------------------------------------ */
    public function ultimo_lote_controller()
    {
        $sql = mainModel::ejecutar_consulta_simple("
            SELECT lm_numero_lote FROM `lote_medicamento` WHERE lm_numero_lote REGEXP '^MED-[0-9]+$' ORDER BY CAST(SUBSTRING_INDEX(lm_numero_lote, '-', -1) AS UNSIGNED) DESC LIMIT 1
        ");

        $data = $sql->fetch();
        return $data['lm_numero_lote'] ?? 0;
    }
    /* -----------------------------------controlador para optener ultimos datos de  compra----------------------------------------- */

    public function ultima_compra_controller()
    {
        /* Solo se toman los folios del año actual: así el correlativo no se reinicia por un folio
           de otro año con número más alto (ese folio no corresponde a la serie que se está numerando) */
        $anio_actual = date('Y');
        $patron_anio = '^COMP-' . $anio_actual . '-[0-9]+$';

        $sql = mainModel::conectar()->prepare("
            SELECT co_numero FROM `compras` WHERE co_numero REGEXP :patron ORDER BY CAST(SUBSTRING_INDEX(co_numero, '-', -1) AS UNSIGNED) DESC LIMIT 1
        ");
        $sql->bindParam(":patron", $patron_anio);
        $sql->execute();

        $resultado = $sql->fetch();
        return $resultado['co_numero'] ?? 0;
    }
    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */
    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */
    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */
    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */
    /* -----------------------------------controlador para agregar usuarios------------------------------------------ */
}
