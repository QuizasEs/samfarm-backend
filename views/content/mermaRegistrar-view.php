<?php
if (isset($_SESSION['id_smp']) && ($_SESSION['rol_smp'] == 1 || $_SESSION['rol_smp'] == 2)) {
    require_once "./controllers/medicamentoController.php";
    $ins_med = new medicamentoController();
    $datos_select = $ins_med->datos_extras_controller();

    require_once "./controllers/inventarioController.php";
    $ins_inventario = new inventarioController();

    $rol_usuario = (int)$_SESSION['rol_smp'];
    $sucursales = $ins_inventario->sucursales_permitidas_controlador($rol_usuario, (int)($_SESSION['sucursal_smp'] ?? 0));

    $segmentos = isset($_GET['views']) ? explode('/', (string)$_GET['views']) : array();
    $sucursal_elegida = isset($segmentos[1]) && $segmentos[1] !== '' ? (int)$segmentos[1] : 0;

    $sucursal_nombre = '';
    $sucursal_permitida = 0;
    if ($sucursal_elegida > 0) {
        foreach ($sucursales as $s) {
            if ((int)$s['su_id'] === $sucursal_elegida) {
                $sucursal_permitida = (int)$s['su_id'];
                $sucursal_nombre = $s['su_nombre'];
            }
        }
    }
?>

<?php if ($sucursal_permitida === 0): ?>

    <div class="ph">
        <div>
            <div class="ptit"><ion-icon name="alert-circle-outline"></ion-icon> Registrar Merma</div>
            <div class="psub">Elija la sucursal cuyos lotes desea revisar</div>
        </div>
    </div>

    <div class="card mb16">
        <div class="ch">
            <div class="ct"><ion-icon name="business-outline"></ion-icon> Sucursal</div>
        </div>
        <div class="cb">
            <?php if (empty($sucursales)): ?>
                <p class="txctr tmut" style="padding: 20px;">
                    <ion-icon name="alert-circle-outline" style="font-size: 48px;"></ion-icon><br>
                    No tiene ninguna sucursal activa asignada para registrar mermas
                </p>
            <?php else: ?>
                <div class="grid3">
                    <?php foreach ($sucursales as $s) { ?>
                        <a class="card" style="text-decoration:none;color:inherit;display:block;"
                           href="<?php echo SERVER_URL; ?>mermaRegistrar/<?php echo (int)$s['su_id']; ?>/">
                            <div class="cb" style="display:flex;align-items:center;gap:14px;">
                                <div class="siw bl" style="width:48px;height:48px;">
                                    <ion-icon name="business-outline" style="font-size:24px"></ion-icon>
                                </div>
                                <div style="flex:1;">
                                    <div class="th4"><?php echo htmlspecialchars($s['su_nombre']); ?></div>
                                    <div class="tbs tmut">Revisar lotes de esta sucursal</div>
                                </div>
                                <ion-icon name="chevron-forward" style="font-size:22px;color:var(--text-faint)"></ion-icon>
                            </div>
                        </a>
                    <?php } ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>

    <div class="tabla-dinamica"
        data-ajax-table="true"
        data-ajax-url="ajax/mermaRegistrarAjax.php"
        data-ajax-param="mermaRegistrarAjax"
        data-ajax-action="listar"
        data-ajax-registros="10">

        <div class="ph">
            <div>
                <div class="ptit">
                    <ion-icon name="alert-circle-outline"></ion-icon> Registrar Merma
                </div>
                <div class="psub">Sucursal: <strong><?php echo htmlspecialchars($sucursal_nombre); ?></strong> &mdash; Lotes con riesgo de caducidad</div>
            </div>
            <div class="tbr">
                <a class="btn btn-def" href="<?php echo SERVER_URL; ?>mermaRegistrar/">
                    <ion-icon name="arrow-back-outline"></ion-icon> Cambiar sucursal
                </a>
            </div>
        </div>

        <div class="card mb20">
            <div class="ch">
                <div class="ct"><ion-icon name="filter-outline"></ion-icon> Filtros de Búsqueda</div>
            </div>
            <div class="cb">
                <form class="filtro-dinamico">
                    <div class="fr3">
                        <div class="fg">
                            <label class="fl">Tipo de Lote</label>
                            <select class="sel" name="select1">
                                <option value="">Todos los tipos</option>
                                <option value="caducado">Caducados (Hoy o Anterior)</option>
                                <option value="proximo">Próximos a Vencer (1 - 10 días)</option>
                            </select>
                        </div>

                        <div class="fg" style="display:none;">
                            <label class="fl">Sucursal</label>
                            <select class="sel" name="select2">
                                <option value="">Todas las sucursales</option>
                                <?php foreach ($datos_select['sucursales'] as $sucursal) { ?>
                                    <option value="<?php echo $sucursal['su_id'] ?>" <?php echo ($sucursal['su_id'] == $sucursal_permitida) ? 'selected' : ''; ?>><?php echo $sucursal['su_nombre'] ?></option>
                                <?php } ?>
                            </select>
                        </div>

                        <div class="fg">
                            <label class="fl">Búsqueda</label>
                            <div class="inpg">
                                <input type="text" class="inp" name="busqueda" placeholder="Buscar por medicamento o lote...">
                                <button type="button" class="btn btn-def">
                                    <ion-icon name="search-outline"></ion-icon> Buscar
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="tabla-contenedor"></div>
        </div>

    </div>

<?php endif; ?>

    <div class="mov" id="modalMermaRegistro">
        <div class="modal msm">
            <div class="mh">
                <div>
                    <div class="mt">
                        <ion-icon name="alert-circle-outline"></ion-icon> Registrar Merma de Lote
                    </div>
                </div>
                <button class="mcl" onclick="cerrarModalMermaRegistro()">
                    <ion-icon name="close-outline"></ion-icon>
                </button>
            </div>

            <form id="formMermaRegistro" class="FormularioAjax" action="<?php echo SERVER_URL; ?>ajax/mermaRegistrarAjax.php" method="POST" data-form="save" autocomplete="off">
                <input type="hidden" name="mermaRegistrarAjax" value="crear">
                <input type="hidden" id="lm_id" name="lm_id">
                <input type="hidden" id="me_cantidad" name="me_cantidad" value="0">

                <div class="mb">
                    <div class="fg">
                        <label class="fl">Medicamento</label>
                        <input type="text" class="inp" id="medicamentoNombre" readonly>
                    </div>

                    <div class="fg">
                        <label class="fl">Total de Unidades</label>
                        <input type="text" class="inp" id="cantidadDisponible" readonly>
                        <div class="fh">Se registrarán TODAS las unidades del lote como merma</div>
                    </div>

                    <div class="fg">
                        <label class="fl">Motivo de la Merma</label>
                        <textarea class="ta" id="me_motivo" name="me_motivo" placeholder="Ej: Producto caducado, Vencimiento próximo, Daño físico, etc."></textarea>
                        <div class="fh">Si no ingresa un motivo, la merma se registrará como caducado</div>
                    </div>
                </div>

                <div class="mf">
                    <button type="button" class="btn btn-war" onclick="cerrarModalMermaRegistro()">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-dan">
                        <ion-icon name="checkmark-circle-outline"></ion-icon> Registrar Merma
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo SERVER_URL; ?>views/script/mermaRegistrar-view.js?v=<?php echo filemtime(__DIR__ . '/../script/mermaRegistrar-view.js'); ?>"></script>

<?php } else { ?>
    <div style="text-align: center; padding: 60px;">
        <h2><ion-icon name="lock-closed-outline"></ion-icon> Acceso Denegado</h2>
        <p>No tiene permisos para acceder a esta sección.</p>
    </div>
<?php } ?>