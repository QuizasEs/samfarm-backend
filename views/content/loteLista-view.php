<?php
if (isset($_SESSION['id_smp']) && ($_SESSION['rol_smp'] == 1 || $_SESSION['rol_smp'] == 2)) {
    /* en caso que el rol del usuario este en admin o genrente */
    require_once "./controllers/medicamentoController.php";
    $ins_med = new medicamentoController();
    $datos_select = $ins_med->datos_extras_controller();

?>

    <div class="tabla-dinamica"
        data-ajax-table="true"
        data-ajax-url="ajax/loteAjax.php"
        data-ajax-param="loteAjax"
        data-ajax-registros="10">

        <div class="ph">
            <div>
                <div class="ptit">Lotes de Medicamentos</div>
                <div class="psub">Seguimiento y gestión de stock por lotes y fechas de vencimiento</div>
            </div>
            <div class="tbr">
                <button type="button" style="display:none;" class="btn btn-out" id="btnExportarExcelLote" data-tip="Exportar a Excel">
                    <ion-icon name="download-outline"></ion-icon> Excel
                </button>
                <button type="button" style="display:none;" class="btn btn-out" id="btnExportarPDFLote" data-tip="Exportar a PDF">
                    <ion-icon name="document-text-outline"></ion-icon> PDF
                </button>
            </div>
        </div>

        <div class="card mb16">
            <div class="ch">
                <div class="ct"><ion-icon name="filter-outline"></ion-icon> Filtros de Búsqueda</div>
            </div>
            <div class="cb">
                <form class="filtro-dinamico">
                    <div class="fr3">
                        <div class="fg">
                            <label class="fl">Desde</label>
                            <input class="inp" type="date" name="fecha_desde">
                        </div>
                        <div class="fg">
                            <label class="fl">Hasta</label>
                            <input class="inp" type="date" name="fecha_hasta">
                        </div>
                        <div class="fg">
                            <label class="fl">Estado</label>
                            <select class="sel select-filtro" name="select1">
                                <option value="">Todos</option>
                                <option value="en_espera">En Espera</option>
                                <option value="activo">Activo</option>
                                <option value="terminado">Terminado</option>
                                <option value="caducado">Caducado</option>
                            </select>
                        </div>
                        <?php if ($_SESSION['rol_smp'] == 1) { ?>
                            <div class="fg">
                                <label class="fl">Sucursal</label>
                                <select class="sel select-filtro" name="select3">
                                    <option value="">Todas</option>
                                    <?php foreach ($datos_select['sucursales'] as $sucursal) { ?>
                                        <option value="<?php echo $sucursal['su_id'] ?>"><?php echo $sucursal['su_nombre'] ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                        <?php } ?>
                    </div>

                    <div class="fr1">
                        <div class="fg">
                            <label class="fl">Búsqueda rápida</label>
                            <div class="inpg">
                                <input class="inp" type="text" name="busqueda" placeholder="Buscar por nombre o principio activo...">
                                <button type="button" class="btn btn-def btn-search">
                                    <ion-icon name="search-outline"></ion-icon>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="cb">
                <div class="tw">
                    <div class="tabla-contenedor"></div>
                </div>
            </div>
        </div>
    </div>




    <!-- Modal Activar Lote -->
    <div class="mov" id="modalActivarLote">
        <div class="modal">
            <div class="mh">
                <div>
                    <div class="mt">Activar Lote</div>
                    <div class="ms">Confirme la activación del lote seleccionado</div>
                </div>
                <button class="mcl" onclick="closeM('modalActivarLote')">
                    <ion-icon name="close-outline"></ion-icon>
                </button>
            </div>
            <div class="mb">
                <div id="detalleLote"></div>

                <div class="card mt16" style="background: var(--btn-warning-pale); border-color: var(--btn-warning);">
                    <div class="cb">
                        <div class="litem" style="border:none">
                            <ion-icon name="alert-circle-outline" style="font-size:20px;color:var(--btn-warning)"></ion-icon>
                            <div class="f1">
                                <div class="th5" style="color:var(--btn-warning)">Atención</div>
                                <div class="tc" style="color:var(--btn-warning)">La activación del lote solo puede hacerse una vez. Luego la edición será limitada.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mf">
                <button type="button" class="btn btn-war" onclick="closeM('modalActivarLote')">Cancelar</button>
                <button type="button" id="btnConfirmarActivacion" class="btn btn-def">Activar Lote</button>
            </div>
        </div>
    </div>

    <!-- Modal Editar Lote -->
    <div class="mov" id="modalEditarLote">
        <div class="modal mxl">
            <div class="mh ">
                <div>
                    <div class="mt">Editar Lote</div>
                    <div class="ms" id="modalEditarLoteTitulo">...</div>
                </div>
                <button class="mcl" onclick="LoteModals.cerrarEdicion()">
                    <ion-icon name="close-outline"></ion-icon>
                </button>
            </div>
            <form class="FormularioAjax" action="<?php echo SERVER_URL; ?>ajax/loteAjax.php" method="POST" data-form="update" autocomplete="off" id="formEditarLote">
                <div class="mb" style="max-height: 400px; overflow-y: auto;">
                    <input type="hidden" name="loteAjax" value="update">
                    <input type="hidden" name="id" id="editarLoteId">

                    <div class="stit">Información del Lote</div>
                    <div class="fr">
                        <div class="card">
                            <div class="cb">
                                <div class="litem"><ion-icon name="cube-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Número de lote</div><div class="th5" id="detalleEditarNumero">-</div></div></div>
                                <div class="litem"><ion-icon name="medical-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Medicamento</div><div class="th5" id="detalleEditarMedicamento">-</div></div></div>
                                <div class="litem"><ion-icon name="business-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Proveedor</div><div class="th5" id="detalleEditarProveedor">-</div></div></div>
                                <div class="litem"><ion-icon name="calendar-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Fecha Ingreso</div><div class="th5" id="detalleEditarIngreso">-</div></div></div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="cb">
                                <div class="litem"><ion-icon name="pricetag-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Estado</div><div class="th5" id="detalleEditarEstado">-</div></div></div>
                                <div class="litem"><ion-icon name="cart-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Precio Compra Actual</div><div class="th5" id="detalleEditarPrecioCompra">-</div></div></div>
                                <div class="litem"><ion-icon name="cash-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Precio Venta Actual</div><div class="th5" id="detalleEditarPrecioVenta">-</div></div></div>
                                <div class="litem" style="border:none"><ion-icon name="time-outline" style="font-size:18px;color:var(--accent-primary)"></ion-icon><div class="f1"><div class="tc">Vencimiento Actual</div><div class="th5" id="detalleEditarVencimiento">-</div></div></div>
                            </div>
                        </div>
                    </div>

                    <div class="stit">Datos Editables (Cantidades y Vencimiento)</div>
                    <div class="card">
                        <div class="cb">
                            <div class="fr3">
                                 <div class="fg">
                                     <label class="fl">Cajas del lote</label>
                                     <input class="inp" type="number" name="Cantidad_caja_up" id="editarCantidadCaja" min="0">
                                 </div>
                                 <div class="fg">
                                     <label class="fl">Unidades por caja</label>
                                     <input class="inp" type="number" name="Cantidad_unidades_up" id="editarCantidadUnidades" min="1" value="1">
                                 </div>
                                 <div class="fg">
                                     <label class="fl">Fecha de vencimiento</label>
                                     <input class="inp" type="date" name="Fecha_vencimiento_up" id="editarFechaVencimiento" required>
                                 </div>
                            </div>
                         </div>
                     </div>

                     <div class="stit">Precios por Caja (lógica Costo Lista / Precio Costo)</div>
                     <div class="card">
                         <div class="cb">
                             <div class="fr3">
                                 <div class="fg">
                                     <label class="fl" for="costo_lista">Costo Lista <small>(por caja)</small></label>
                                     <input class="inp" type="number" step="0.01" name="lm_costo_lista" id="editarCostoLista" min="0" placeholder="0.00">
                                 </div>
                                 <div class="fg">
                                     <label class="fl" for="precio_costo">Precio Costo <small>(por caja)</small></label>
                                     <input class="inp" type="number" step="0.01" name="lm_precio_costo" id="editarPrecioCosto" min="0" placeholder="0.00">
                                 </div>
                                 <div class="fg">
                                     <label class="fl" for="margen_unitario">Margen Unitario (%)</label>
                                     <input class="inp" type="number" step="0.01" name="lm_margen_u" id="editarMargenU" min="0" max="100" value="0">
                                 </div>
                             </div>
                             <div class="fr3">
                                 <div class="fg">
                                     <label class="fl" for="margen_caja">Margen Caja (%)</label>
                                     <input class="inp" type="number" step="0.01" name="lm_margen_c" id="editarMargenC" min="0" max="100" value="0">
                                 </div>
                                 <div class="fg">
                                     <label class="fl">Precio Compra <small>(unitario, derivado)</small></label>
                                     <input class="inp" type="number" step="0.01" name="Precio_compra_up" id="editarPrecioCompra" min="0" readonly style="background: var(--bg-soft);">
                                 </div>
                                 <div class="fg">
                                     <label class="fl">Precio Venta <small>(por unidad, derivado)</small></label>
                                     <input class="inp" type="number" step="0.01" name="Precio_venta_up" id="editarPrecioVenta" min="0" readonly style="background: var(--bg-soft);">
                                 </div>
                             </div>
                             <div class="fr3">
                                 <div class="fg">
                                     <label class="fl" for="precio_min_caja">Precio Mín. por Caja <small>(derivado)</small></label>
                                     <input class="inp" type="number" step="0.01" name="lm_precio_min_c" id="editarPrecioMinC" min="0" readonly style="background: var(--bg-soft);">
                                 </div>
                                 <div class="fg">
                                     <label class="fl" for="precio_min_unitario">Precio Mín. Unitario <small>(derivado)</small></label>
                                     <input class="inp" type="number" step="0.01" name="lm_precio_min_u" id="editarPrecioMinU" min="0" readonly style="background: var(--bg-soft);">
                                 </div>
                                 <div class="fg" style="display:flex;align-items:flex-end;">
                                     <small style="color:#666;line-height:1.4;">
                                         <ion-icon name="information-circle-outline"></ion-icon>
                                         El sistema convierte los precios de caja a precios unitarios para almacenar.
                                     </small>
                                 </div>
                             </div>
                         </div>
                     </div>

                    <div class="card mt16" style="background: var(--btn-warning-pale); border-color: var(--btn-warning);">
                        <div class="cb">
                            <div class="litem" style="border:none">
                                <ion-icon name="alert-circle-outline" style="font-size:20px;color:var(--btn-warning)"></ion-icon>
                                <div class="f1">
                                    <div class="th5" style="color:var(--btn-warning)">Atención</div>
                                    <div class="tc" style="color:var(--btn-warning)">Verifique apropiadamente la información que desea modificar, cualquier cambio puede influir de manera negativa al inventario.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mf">
                    <button type="button" class="btn btn-war" onclick="LoteModals.cerrarEdicion()">Cancelar</button>
                    <button type="submit" class="btn btn-def"><ion-icon name="save-outline"></ion-icon> Actualizar Lote</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function deshabilitarLote(lote_id) {
            Swal.fire({
                title: 'Eliminar lote',
                text: '¿Estás seguro de eliminar este lote?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('loteAjax', 'deshabilitar');
                    formData.append('lote_id', lote_id);

                    fetch('<?php echo SERVER_URL; ?>ajax/loteAjax.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(r => r.json())
                    .then(data => {
                        alertas_ajax(data);
                        document.querySelector('.tabla-dinamica .btn-search')?.click();
                    })
                    .catch(error => {
                        Swal.fire('Error', 'Error al eliminar el lote', 'error');
                    });
                }
            });
        }
    </script>
    <script src="<?php echo SERVER_URL; ?>views/script/loteLista-view.js"></script>

<?php } else {
    echo "que miras bobo";
?>
    <!-- en caso que no tenga el rol determinado -->
    <!-- eliminar sesion -->

<?php } ?>
