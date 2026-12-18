<?php
if (isset($_SESSION['id_smp']) && ($_SESSION['rol_smp'] == 1 || $_SESSION['rol_smp'] == 2)) {
    require_once './controllers/inventarioController.php';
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
            <div class="ptit">
                <ion-icon name="archive-outline"></ion-icon> Historial de Mermas Registradas
            </div>
            <div class="psub">Elija la sucursal cuyo historial de mermas desea consultar</div>
        </div>
    </div>

    <div class="card mb16">
        <div class="ch">
            <div class="ct"><ion-icon name="business-outline"></ion-icon> Sucursal</div>
        </div>
        <div class="cb">
            <?php if (empty($sucursales)): ?>
                <div class="empty">
                    <ion-icon name="alert-circle-outline" class="empi"></ion-icon>
                    <div class="empt">No hay sucursales disponibles</div>
                    <div class="empx">No tiene ninguna sucursal activa asignada para consultar el historial de mermas.</div>
                </div>
            <?php else: ?>
                <div class="grid3 inv-suc-grid">
                    <?php foreach ($sucursales as $s) { ?>
                        <a class="card inv-suc-card" href="<?php echo SERVER_URL; ?>mermaLista/<?php echo (int)$s['su_id']; ?>/">
                            <img class="inv-suc-img" src="<?php echo SERVER_URL; ?>views/assets/img/sucursal.jpg" alt="<?php echo htmlspecialchars($s['su_nombre']); ?>">
                            <div class="cb inv-suc-body">
                                <div class="th4"><?php echo htmlspecialchars($s['su_nombre']); ?></div>
                                <div class="tbs tmut">Consultar historial de mermas de esta sucursal</div>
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
        data-ajax-url="ajax/mermaAjax.php"
        data-ajax-param="mermaAjax"
        data-ajax-action="listar"
        data-ajax-registros="15">

        <div class="ph">
            <div>
                <div class="ptit">
                    <ion-icon name="archive-outline"></ion-icon> Historial de Mermas Registradas
                </div>
                <div class="psub">Sucursal: <strong><?php echo htmlspecialchars($sucursal_nombre); ?></strong> &mdash; Consulta el historial completo de mermas detectadas en esta sucursal</div>
            </div>
            <div class="tbr">
                <a class="btn btn-def" href="<?php echo SERVER_URL; ?>mermaLista/">
                    <ion-icon name="arrow-back-outline"></ion-icon> Cambiar sucursal
                </a>
            </div>
        </div>

        <div class="card mb16">
            <div class="ch">
                <div class="ct"><ion-icon name="filter-outline"></ion-icon> Filtros de Búsqueda</div>
            </div>
            <div class="cb">
                <form class="filtro-dinamico">
                    <div class="fr">
                        <div class="fg">
                            <label class="fl">Desde</label>
                            <input class="inp" type="date" name="fecha_desde">
                        </div>
                        <div class="fg">
                            <label class="fl">Hasta</label>
                            <input class="inp" type="date" name="fecha_hasta">
                        </div>
                    </div>

                    <div class="fg" style="display:none;">
                        <label class="fl">Sucursal</label>
                        <select class="sel select-filtro" name="select2">
                            <option value="">Todas las sucursales</option>
                            <?php foreach ($sucursales as $sucursal) { ?>
                                <option value="<?php echo (int)$sucursal['su_id']; ?>" <?php echo ((int)$sucursal['su_id'] === $sucursal_permitida) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sucursal['su_nombre']); ?></option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="fr1">
                        <div class="fg">
                            <label class="fl">Búsqueda</label>
                            <div class="inpg">
                                <input class="inp" type="text" name="busqueda" placeholder="Buscar por medicamento o lote...">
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
            <div class="ch">
                <div class="ct"><ion-icon name="list-outline"></ion-icon> Mermas Registradas</div>
            </div>
            <div class="cb">
                <div class="tabla-contenedor"></div>
            </div>
        </div>

    </div>

<?php endif; ?>

<?php } else { ?>
    <div class="pg">
        <div class="ph">
            <div>
                <div class="ptit">Acceso Denegado</div>
                <div class="psub">No tiene permisos para acceder a esta sección</div>
            </div>
        </div>
        <div class="card">
            <div class="cb txctr" style="padding:60px">
                <ion-icon name="lock-closed-outline" style="font-size:48px;color:var(--text-faint);margin-bottom:16px"></ion-icon>
                <div class="th3 mb8">Acceso Denegado</div>
                <div class="tbs tmut">No tiene permisos para acceder a esta sección.</div>
            </div>
        </div>
    </div>
<?php } ?>
