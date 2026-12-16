
<?php if (in_array($_SESSION['rol_smp'], [1, 2, 3])) {
    require_once './controllers/dashboardController.php';

    $rol = (int)($_SESSION['rol_smp'] ?? 0);
    $su_id = isset($_SESSION['sucursal_smp']) && $_SESSION['sucursal_smp'] !== '' ? (int)$_SESSION['sucursal_smp'] : null;
    $sucursal_nombre = $_SESSION['sucursal_nombre_smp'] ?? 'Mi Sucursal';

    if (in_array($rol, [2, 3])) {
        if ($su_id && !$sucursal_nombre) {
            require_once './models/sucursalModel.php';
            $stmt = sucursalModel::obtener_sucursal_model($su_id);
            $suc = $stmt->fetch(PDO::FETCH_ASSOC);
            $sucursal_nombre = $suc['su_nombre'] ?? 'Mi Sucursal';
        }
    }

    $total_sucursales = 0;
    $total_medicamentos = 0;
    $total_clientes = 0;
    $total_usuarios = 0;
    $total_categorias = 0;
    $sucursales_list = [];

    if ($rol === 1) {
        $total_sucursales = dashboardController::contar_sucursales_controller();
        $total_medicamentos = dashboardController::contar_medicamentos_inventario_controller();
        $total_clientes = dashboardController::contar_clientes_controller();
        $total_usuarios = dashboardController::contar_usuarios_controller();
        $total_categorias = dashboardController::contar_categorias_controller();

        // Listar sucursales activas (método público del controlador)
        $sucursales_list = dashboardController::obtener_sucursales_activas_controller();
    }
?>

<style>
  /* Estilos específicos del dashboard: cabeceras pegajosas en tablas con scroll y alineación numérica.
     Base.css no incluye .num ni thead sticky genérico; se necesitan para los requisitos de scroll. */
  .dash-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
  .dash-table thead th { position: sticky; top: 0; z-index: 2; background: var(--bg-secondary); box-shadow: inset 0 -1px 0 var(--border-light); }
  .dash-table th { padding: 12px 14px; text-align: left; font-size: 14.5px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--text-primary); background: var(--bg-secondary); border-bottom: 2px solid var(--border-strong); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .dash-table td { padding: 12px 14px; font-size: 15px; color: var(--text-secondary); border-bottom: 1px solid var(--border-light); vertical-align: top; word-wrap: break-word; overflow-wrap: anywhere; }
  .dash-table td.num, .dash-table th.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
  .dash-table tbody tr:last-child td { border-bottom: none; }
  .dash-table tbody tr:hover td { background: var(--bg-secondary); }
  .dash-table .td-main { font-size: 15px; font-weight: 600; color: var(--text-primary); line-height: 1.25; }
  .dash-table .td-sub { font-size: 13px; color: var(--text-muted); margin-top: 3px; }

  /* Indicadores del período: se amplían los valores/etiquetas, pero NO los títulos (.th2) ni subtítulos (.psub) de cada área */
  #kpis-container .sv { font-size: 24px; }
  #kpis-container .sl { font-size: 13.5px; }
  #kpis-container .str { font-size: 12px; }

  /* Centrado del gráfico y estado vacío */
  .dash-chart-wrap { position: relative; width: 100%; height: 300px; display: flex; align-items: center; justify-content: center; }
  .dash-chart-center { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; color: var(--text-muted); font-size: 13px; pointer-events: none; }
  .dash-chart-center ion-icon { font-size: 32px; color: var(--text-faint); }
  .dash-chart-center strong { color: var(--text-secondary); font-size: 14px; }
  #chartVentasMargen { width: 100%; height: 100%; }
  .dash-chart-wrap:has(#chartVentasMargen:empty) { display: flex; }
  .motivo-merma { font-size: 13px; color: var(--text-secondary); font-weight: 500; }
  .motivo-merma.caducado { color: var(--btn-danger); }
  .motivo-merma.danado { color: var(--btn-warning); }
  .motivo-merma.muestra { color: var(--info); }
  .motivo-merma.robo { color: var(--text-primary); }

  /* Comparativo por sucursal: usa las clases base de base.css (.sucursal-card, .sucursal-header, .sucursal-nombre, .sucursal-info, .sucursal-info-item) */
  .dash-comp-card { border-left-width: 6px; }
  .dash-comp-card::before { display: none; }
  .dash-comp-card.red { border-left-color: var(--btn-danger); }
  .dash-comp-card.orange { border-left-color: var(--btn-warning); }
  .dash-comp-card.green { border-left-color: var(--btn-success); }
  .dash-comp-card.blue { border-left-color: var(--accent-primary); }
  .dash-comp-card .sucursal-info-item { font-size: 14px; }
  .dash-comp-card .sucursal-info-item strong { color: var(--text-primary); }
  .dash-comp-card .sucursal-estado { font-size: 12px; padding: 4px 12px; }
</style>

    <div class="ph">
        <div>
            <div class="ptit">Panel de Control</div>
            <div class="psub">Resumen operativo de tu sucursal</div>
        </div>
    </div>

    <?php if ($rol === 1) { ?>
        <h2 class="th2">Enlaces directos</h2>
        <div class="card mb16" style="padding: 12px 16px;">
            <div class="container-direct-links">
                <div class="direct-link-item red">
                    <a href="<?php echo SERVER_URL; ?>sucursalLista/">
                        <div class="direct-link-text">
                            <h3><?php echo $total_sucursales; ?></h3>
                            <p>sucursales</p>
                        </div>
                        <div class="direct-link-image">
                            <ion-icon name="git-branch-outline"></ion-icon>
                        </div>
                        <div class="direct-link-collapsed">
                            <h3>Abrir</h3>
                        </div>
                    </a>
                </div>
                <div class="direct-link-item orange">
                    <a href="<?php echo SERVER_URL; ?>inventarioLista/">
                        <div class="direct-link-text">
                            <h3><?php echo $total_medicamentos; ?></h3>
                            <p>Inventario</p>
                        </div>
                        <div class="direct-link-image">
                            <ion-icon name="cube"></ion-icon>
                        </div>
                        <div class="direct-link-collapsed">
                            <h3>Abrir</h3>
                        </div>
                    </a>
                </div>
                <div class="direct-link-item green">
                    <a href="<?php echo SERVER_URL; ?>clienteLista/">
                        <div class="direct-link-text">
                            <h3><?php echo $total_clientes; ?></h3>
                            <p>clientes</p>
                        </div>
                        <div class="direct-link-image">
                            <ion-icon name="people-outline"></ion-icon>
                        </div>
                        <div class="direct-link-collapsed">
                            <h3>Abrir</h3>
                        </div>
                    </a>
                </div>
                <div class="direct-link-item blue">
                    <a href="<?php echo SERVER_URL; ?>usuarioLista/">
                        <div class="direct-link-text">
                            <h3><?php echo $total_usuarios; ?></h3>
                            <p>usuario</p>
                        </div>
                        <div class="direct-link-image">
                            <ion-icon name="person-outline"></ion-icon>
                        </div>
                        <div class="direct-link-collapsed">
                            <h3>Abrir</h3>
                        </div>
                    </a>
                </div>
                <div class="direct-link-item blue">
                    <a href="<?php echo SERVER_URL; ?>categoriaLista/">
                        <div class="direct-link-text">
                            <h3><?php echo $total_categorias; ?></h3>
                            <p>categorias</p>
                        </div>
                        <div class="direct-link-image">
                            <ion-icon name="apps-outline"></ion-icon>
                        </div>
                        <div class="direct-link-collapsed">
                            <h3>Abrir</h3>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    <?php } ?>

    <div class="card mb16" style="padding: 0; overflow: visible;">
        <div class="ch flx fwrap g14" style="padding: 12px 16px; background: var(--bg-secondary);">
            <div class="flx flxc g12">
                <label class="fl" style="margin:0; font-size:13px; font-weight:600;">Período:</label>
                <select class="sel" id="periodo" style="width:auto; min-width:170px; height:32px; font-size:13px; padding:0 32px 0 10px;">
                    <option value="hoy">Hoy</option>
                    <option value="ayer">Ayer</option>
                    <option value="7d" selected>Últimos 7 días</option>
                    <option value="30d">Últimos 30 días</option>
                    <option value="mes">Este mes</option>
                    <option value="mes-prev">Mes anterior</option>
                    <option value="custom">Personalizado…</option>
                </select>
                <input type="date" class="inp" id="fecha-desde" style="display:none; width:auto; min-width:140px; height:32px; font-size:13px;" placeholder="Desde">
                <input type="date" class="inp" id="fecha-hasta" style="display:none; width:auto; min-width:140px; height:32px; font-size:13px;" placeholder="Hasta">
            </div>
            <div class="flx flxc" style="width:1px; height:28px; background:var(--border-light); margin:0 8px;"></div>
            <div class="flx flxc g12">
                <label class="fl" style="margin:0; font-size:13px; font-weight:600;">Sucursal:</label>
                <select class="sel" id="sucursal-filtro" style="width:auto; min-width:200px; height:32px; font-size:13px; padding:0 32px 0 10px;">
                    <?php if ($rol === 1) { ?>
                        <option value="todas">Todas las sucursales</option>
                        <?php foreach ($sucursales_list as $suc): ?>
                            <option value="<?php echo $suc['su_id']; ?>"><?php echo htmlspecialchars($suc['su_nombre']); ?></option>
                        <?php endforeach; ?>
                    <?php } else { ?>
                        <option value="<?php echo $su_id; ?>" selected><?php echo htmlspecialchars($sucursal_nombre); ?></option>
                    <?php } ?>
                </select>
            </div>
            <span id="periodo-label" class="flx flxc" style="margin-left:auto; font-size:12px; color:var(--text-muted);">Mostrando: Últimos 7 días | <?php echo $rol === 1 ? 'Todas las sucursales' : $sucursal_nombre; ?></span>
        </div>
    </div>

    <h2 class="th2">Indicadores del Período</h2>
    <div class="grid4" id="kpis-container">
        <div class="statc">
            <div class="siw bl"><ion-icon name="cash-outline"></ion-icon></div>
            <div>
                <div class="sv" id="kpi-ventas">—</div>
                <div class="sl">Ventas totales</div>
                <div class="str" id="kpi-ventas-trend"></div>
            </div>
        </div>
        <div class="statc">
            <div class="siw gr"><ion-icon name="receipt-outline"></ion-icon></div>
            <div>
                <div class="sv" id="kpi-transacciones">—</div>
                <div class="sl">Transacciones</div>
                <div class="str" id="kpi-transacciones-trend"></div>
            </div>
        </div>
        <div class="statc">
            <div class="siw ww"><ion-icon name="pricetag-outline"></ion-icon></div>
            <div>
                <div class="sv" id="kpi-margen">—</div>
                <div class="sl">Margen bruto</div>
                <div class="str" id="kpi-margen-trend"></div>
            </div>
        </div>
        <div class="statc">
            <div class="siw rd"><ion-icon name="cube-outline"></ion-icon></div>
            <div>
                <div class="sv" id="kpi-unidades">—</div>
                <div class="sl">Unidades vendidas</div>
                <div class="str" id="kpi-unidades-trend"></div>
            </div>
        </div>
    </div>

    <?php if (in_array($rol, [1, 2])) { ?>
        <h2 class="th2">Requiere Atención <span style="font-weight:400; color:var(--text-muted); font-size:13px;">(máx. 20 · solo lotes activos y vigentes · tabla scrolleable con cabecera fija)</span></h2>
        <div class="card mb16">
            <div class="cb" style="padding:0;">
                <div class="dash-table-scroll" style="max-height:420px; overflow-y:auto; overflow-x:auto; position:relative;">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th style="width:45%">Producto / Lote</th>
                                <th style="width:16%">Sucursal</th>
                                <th style="width:14%">Estado</th>
                                <th class="num" style="width:15%">Unidades (Caja x)</th>
                                <th style="width:10%">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="alertas-body">
                            <tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Cargando alertas…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <h2 class="th2">Análisis del Período</h2>
        <div class="grid2">
            <div class="card">
                <div class="ch"><div class="ct">Tendencia Ventas y Margen</div></div>
                <div class="cb" style="padding:0;">
                    <div class="dash-chart-wrap">
                        <div id="chartVentasMargen"></div>
                        <div class="dash-chart-center" id="chart-empty" style="display:none;">
                            <ion-icon name="chart-line-outline"></ion-icon>
                            <strong>Sin información para graficar</strong>
                            <span>Ajusta el período o la sucursal para ver la tendencia.</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="ch"><div class="ct">Top 15 por Margen (Bs)</div></div>
                <div class="cb" style="padding:0;">
                    <div class="dash-table-scroll" style="max-height:420px; overflow-y:auto; overflow-x:auto;">
                        <table class="dash-table">
                            <thead>
                                <tr>
                                    <th style="width:42%">Producto</th>
                                    <th class="num" style="width:15%">Ingreso</th>
                                    <th class="num" style="width:15%">Margen Bs</th>
                                    <th class="num" style="width:14%">Margen %</th>
                                    <th class="num" style="width:14%">Stock</th>
                                </tr>
                            </thead>
                            <tbody id="top-margen-body">
                                <tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Cargando…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <h2 class="th2">Top 15 Productos por Unidades Vendidas</h2>
        <div class="card mb16">
            <div class="cb" style="padding:0;">
                <div class="dash-table-scroll" style="max-height:420px; overflow-y:auto; overflow-x:auto;">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th style="width:42%">Producto</th>
                                <th class="num" style="width:12%">Unid. vend.</th>
                                <th class="num" style="width:18%">Ingreso</th>
                                <th class="num" style="width:18%">Ticket prom.</th>
                                <th class="num" style="width:12%">Posición</th>
                            </tr>
                        </thead>
                        <tbody id="top-unidades-body">
                            <tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Cargando…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php if ($rol === 1) { ?>
        <h2 class="th2">Comparativo por Sucursal <span style="font-weight:400; color:var(--text-muted); font-size:13px;">(solo administrador)</span></h2>
        <div class="grid3" style="gap:14px;" id="comparativo-container">
        </div>
    <?php } ?>

        <h2 class="th2">Últimas Compras — Productos Registrados</h2>
        <div class="card mb16">
            <div class="cb" style="padding:0;">
                <div class="dash-table-scroll" style="max-height:380px; overflow-y:auto; overflow-x:auto;">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th style="width:11%">Fecha</th>
                                <th style="width:20%">Proveedor</th>
                                <th style="width:36%">Producto / Lote</th>
                                <th class="num" style="width:9%">Unid.</th>
                                <th class="num" style="width:8%">Lotes</th>
                                <th class="num" style="width:12%">Monto</th>
                                <th style="width:14%">N° Compra</th>
                            </tr>
                        </thead>
                        <tbody id="ultimas-compras-body">
                            <tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Cargando…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="cf">
                <a class="btn btn-xs btn-out" href="<?php echo SERVER_URL; ?>comprasHistorialLista/">Ver historial completo de compras</a>
            </div>
        </div>

        <h2 class="th2">Mermas del Período</h2>
        <div class="card mb16">
            <div class="cb" style="padding:0;">
                <div class="dash-table-scroll" style="max-height:380px; overflow-y:auto; overflow-x:auto;">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th style="width:38%">Producto / Lote</th>
                                <th style="width:18%">Sucursal</th>
                                <th class="num" style="width:10%">Unid.</th>
                                <th style="width:18%">Motivo</th>
                                <th class="num" style="width:18%">Valor costo</th>
                                <th class="num" style="width:16%">Fecha</th>
                            </tr>
                        </thead>
                        <tbody id="mermas-body">
                            <tr><td colspan="6" style="text-align:center; padding:20px; color:var(--text-muted);">Cargando…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="cf flxb">
                <strong style="color:var(--btn-danger);" id="mermas-total">Total merma período: 0 Bs</strong>
                <a class="btn btn-xs btn-out" href="<?php echo SERVER_URL; ?>mermaLista/">Ver historial completo de mermas</a>
            </div>
        </div>

        <h2 class="th2">Cajas Cerradas — Diferencias</h2>
        <div class="card mb16">
            <div class="cb" style="padding:0;">
                <div class="dash-table-scroll" style="max-height:320px; overflow-y:auto; overflow-x:auto;">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th style="width:11%">Fecha</th>
                                <th style="width:16%">Sucursal</th>
                                <th style="width:24%">Cajero</th>
                                <th class="num" style="width:14%">Saldo Inicial</th>
                                <th class="num" style="width:14%">Saldo Final</th>
                                <th class="num" style="width:13%">Ventas</th>
                                <th class="num" style="width:12%">Diferencia</th>
                            </tr>
                        </thead>
                        <tbody id="cajas-body">
                            <tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Cargando…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="cf">
                <a class="btn btn-xs btn-out" href="<?php echo SERVER_URL; ?>cajaHistorialLista/">Ver arqueo completo</a>
            </div>
        </div>
    <?php } ?>

    <script src="<?php echo SERVER_URL; ?>views/script/dashboard-view.js"></script>

<?php } else { ?>
    <div style="text-align: center; padding: 60px;">
        <h2><ion-icon name="lock-closed-outline"></ion-icon> Acceso Denegado</h2>
        <p>No tiene permisos para acceder a esta sección.</p>
    </div>
<?php } ?>