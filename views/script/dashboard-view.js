async function loadChartVentasMargen() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_ventas_margen_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        if (!response.ok) { console.error('HTTP error:', response.status); return; }
        const result = await response.json();
        if (!result.success) { console.error('Failed:', result.message); return; }

        const data = result.data || [];
        const chartDom = document.getElementById('chartVentasMargen');
        const emptyEl = document.getElementById('chart-empty');
        if (!chartDom) return;

        if (data.length === 0) {
            if (echarts.getInstanceByDom(chartDom)) echarts.dispose(chartDom);
            if (emptyEl) emptyEl.style.display = 'flex';
            return;
        }
        if (emptyEl) emptyEl.style.display = 'none';

        if (echarts.getInstanceByDom(chartDom)) echarts.dispose(chartDom);
        const chart = echarts.init(chartDom);

        const fechas = data.map(item => {
            const d = new Date(item.fecha + 'T00:00:00');
            return d.toLocaleDateString('es-ES', { day: '2-digit', month: '2-digit' });
        });
        const ventas = data.map(item => parseFloat(item.ventas_dia) || 0);
        const margen = data.map(item => parseFloat(item.margen_pct) || 0);

        const option = {
            animationDuration: 500,
            tooltip: {
                trigger: 'axis',
                axisPointer: { type: 'cross' }
            },
            legend: {
                data: ['Ventas (Bs)', 'Margen %'],
                top: 0, textStyle: { fontSize: 11 }
            },
            grid: {
                left: '3%', right: '10%', bottom: '3%', containLabel: true
            },
            xAxis: {
                type: 'category',
                data: fechas,
                axisLabel: { rotate: 45, fontSize: 10, interval: 0 }
            },
            yAxis: [
                {
                    type: 'value', name: 'Ventas (Bs)', position: 'left',
                    axisLabel: { formatter: '{value}', fontSize: 10 }
                },
                {
                    type: 'value', name: 'Margen %', position: 'right',
                    axisLabel: { formatter: '{value}%', fontSize: 10 }, min: 0, max: 100
                }
            ],
            series: [
                {
                    name: 'Ventas (Bs)', type: 'line', data: ventas, smooth: true, yAxisIndex: 0,
                    itemStyle: { color: '#1b9c1b' },
                    lineStyle: { width: 2.5 },
                    areaStyle: {
                        color: {
                            type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
                            colorStops: [
                                { offset: 0, color: 'rgba(27, 156, 27, 0.2)' },
                                { offset: 1, color: 'rgba(27, 156, 27, 0)' }
                            ]
                        }
                    }
                },
                {
                    name: 'Margen %', type: 'line', data: margen, smooth: true, yAxisIndex: 1,
                    itemStyle: { color: '#f39e00' },
                    lineStyle: { width: 2, type: 'dashed' }
                }
            ]
        };
        chart.setOption(option, true);
        window.addEventListener('resize', () => chart.resize());
    } catch (error) {
        console.error('Error loading ventas margen chart:', error);
    }
}

async function loadKPIs() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_kpis_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        if (!result.success) return;

        const c = result.data.current;
        const p = result.data.previous;

        const fmtNum = (n) => Number(n || 0).toLocaleString('es-BO');
        const fmtPct = (n) => Number(n || 0).toFixed(1) + '%';

        const ventasEl = document.getElementById('kpi-ventas');
        const transEl = document.getElementById('kpi-transacciones');
        const margenEl = document.getElementById('kpi-margen');
        const unidEl = document.getElementById('kpi-unidades');

        if (ventasEl) ventasEl.textContent = fmtNum(c.ventas_totales) + ' Bs';
        if (transEl) transEl.textContent = fmtNum(c.transacciones);
        if (margenEl) margenEl.textContent = fmtPct(c.margen_bruto);
        if (unidEl) unidEl.textContent = fmtNum(c.unidades_vendidas);

        const trend = (curr, prev, isPct = false) => {
            const currNum = Number(curr || 0);
            const prevNum = Number(prev || 0);
            if (!prevNum) return '';
            const diff = isPct ? currNum - prevNum : ((currNum - prevNum) / Math.abs(prevNum)) * 100;
            const icon = diff >= 0 ? 'trending-up-outline' : 'trending-down-outline';
            const sign = diff >= 0 ? '+' : '';
            const val = isPct ? (sign + diff.toFixed(1) + ' pp') : (sign + diff.toFixed(1) + '%');
            return '<ion-icon name="' + icon + '"></ion-icon> ' + val + ' vs período anterior';
        };

        const vTrend = document.getElementById('kpi-ventas-trend');
        const tTrend = document.getElementById('kpi-transacciones-trend');
        const mTrend = document.getElementById('kpi-margen-trend');
        const uTrend = document.getElementById('kpi-unidades-trend');

        if (vTrend) { vTrend.innerHTML = trend(c.ventas_totales, p.ventas_totales); vTrend.className = 'str ' + ((Number(c.ventas_totales || 0) >= Number(p.ventas_totales || 0)) ? 'up' : 'dn'); }
        if (tTrend) { tTrend.innerHTML = trend(c.transacciones, p.transacciones); tTrend.className = 'str ' + ((Number(c.transacciones || 0) >= Number(p.transacciones || 0)) ? 'up' : 'dn'); }
        if (mTrend) { mTrend.innerHTML = trend(c.margen_bruto, p.margen_bruto, true); mTrend.className = 'str ' + ((Number(c.margen_bruto || 0) >= Number(p.margen_bruto || 0)) ? 'up' : 'dn'); }
        if (uTrend) { uTrend.innerHTML = trend(c.unidades_vendidas, p.unidades_vendidas); uTrend.className = 'str ' + ((Number(c.unidades_vendidas || 0) >= Number(p.unidades_vendidas || 0)) ? 'up' : 'dn'); }
    } catch (error) {
        console.error('Error loading KPIs:', error);
    }
}

function alertasToRows(data) {
    const tipoClass = {
        'expirado': 'expired',
        'proximo': 'expiring',
        'sin_stock': 'nostock',
        'bajo_stock': 'low',
        'reorder': 'reorder'
    };
    const tipoEstado = {
        'expirado': 'Caducado',
        'proximo': 'Vence pronto',
        'sin_stock': 'Sin stock',
        'bajo_stock': 'Bajo stock',
        'reorder': 'Reabastecer'
    };
    return data.map(a => {
        const cls = tipoClass[a.tipo] || '';
        const estado = tipoEstado[a.tipo] || (a.tipo || '');
        const badgeCls = (cls === 'expired' || cls === 'nostock') ? 'bdan-sm' : ((cls === 'expiring' || cls === 'low') ? 'bwar-sm' : 'bin-sm');
        const meta = a.meta || [];
        // meta[0]=Sucursal, meta[1]=detalle (caducidad/stock), meta[2]=unidades + caja (xN)
        const sucursal = meta[0] ? meta[0].replace(/^Sucursal:\s*/, '') : '';
        const detalle = meta[1] || '';
        const unidad = meta[2] || '';
        return '<tr>' +
            '<td>' +
                '<div class="td-main">' + a.titulo + '</div>' +
                '<div class="td-sub">' + detalle + '</div>' +
            '</td>' +
            '<td>' + sucursal + '</td>' +
            '<td><span class="badge-sm ' + badgeCls + '">' + estado + '</span></td>' +
            '<td class="num">' + unidad + '</td>' +
            '<td><button class="btn btn-xs btn-out" onclick="location.href=\'' + getBaseURL() + a.accion + '\'"><ion-icon name="search-outline"></ion-icon> Ver</button></td>' +
        '</tr>';
    });
}

async function loadAlertas() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_alertas_ajax' +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        const tbody = document.getElementById('alertas-body');
        if (!tbody) return;

        if (!result.success) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando alertas</td></tr>';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Sin alertas en este período</td></tr>';
            return;
        }

        tbody.innerHTML = alertasToRows(data);
    } catch (error) {
        console.error('Error loading alertas:', error);
        const tbody = document.getElementById('alertas-body');
        if (tbody) tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando alertas</td></tr>';
    }
}

async function loadTopMargen() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_top_margen_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        const tbody = document.getElementById('top-margen-body');
        if (!tbody) return;

        if (!result.success) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Sin datos en este período</td></tr>';
            return;
        }

        tbody.innerHTML = data.map(item => {
            const margenPct = parseFloat(item.margen_pct) || 0;
            let badgeClass = 'bgr-sm';
            if (margenPct < 20) badgeClass = 'bdan-sm';
            else if (margenPct < 25) badgeClass = 'bwar-sm';

            const stock = parseInt(item.stock_actual || 0);
            let stockBadge = '<span class="badge-sm bwar-sm">' + stock + '</span>';
            if (stock <= 0) stockBadge = '<span class="badge-sm bdan-sm">0</span>';

            return '<tr>' +
                '<td><div class="td-main">' + item.med_nombre_quimico + '</div><div class="td-sub">' + (item.proveedor || '') + ' · ' + (item.med_presentacion || '') + '</div></td>' +
                '<td class="num">' + parseFloat(item.ingreso || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num">' + parseFloat(item.margen_bs || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num"><span class="badge-sm ' + badgeClass + '">' + margenPct.toFixed(1) + '%</span></td>' +
                '<td class="num">' + stockBadge + '</td>' +
            '</tr>';
        }).join('');
    } catch (error) {
        console.error('Error loading top margen:', error);
        const tbody = document.getElementById('top-margen-body');
        if (tbody) tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
    }
}

async function loadTopUnidades() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_top_unidades_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        const tbody = document.getElementById('top-unidades-body');
        if (!tbody) return;

        if (!result.success) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Sin datos en este período</td></tr>';
            return;
        }

        const posIcon = { 1: 'trophy-outline', 2: 'medal-outline', 3: 'medal-outline' };
        const posColor = { 1: '#f39e00', 2: '#a0a0a0', 3: '#cd7f32' };

        tbody.innerHTML = data.map((item, i) => {
            const pos = parseInt(item.posicion) || (i + 1);
            let posBadge = '<span style="color:var(--text-faint); font-weight:600;">' + pos + '°</span>';
            if (posIcon[pos]) {
                posBadge = '<span style="color:' + (posColor[pos] || 'var(--text-faint)') + ';"><ion-icon name="' + posIcon[pos] + '"></ion-icon> ' + pos + '°</span>';
            }

            const stock = parseInt(item.stock_actual || 0);
            let stockBadge = stock.toLocaleString('es-BO');
            if (stock <= 0) stockBadge = '<span class="badge-sm bdan-sm">0</span>';
            else if (stock < 50) stockBadge = '<span class="badge-sm bwar-sm">' + stock + '</span>';

            return '<tr>' +
                '<td><div class="td-main">' + item.med_nombre_quimico + '</div><div class="td-sub">' + (item.proveedor || '') + ' · ' + (item.med_presentacion || '') + '</div></td>' +
                '<td class="num">' + parseInt(item.unidades_vendidas || 0).toLocaleString('es-BO') + '</td>' +
                '<td class="num">' + parseFloat(item.ingreso || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num">' + parseFloat(item.ticket_promedio || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num">' + stockBadge + '</td>' +
                '<td class="num">' + posBadge + '</td>' +
            '</tr>';
        }).join('');
    } catch (error) {
        console.error('Error loading top unidades:', error);
        const tbody = document.getElementById('top-unidades-body');
        if (tbody) tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
    }
}

async function loadComparativoSucursales() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_comparativo_sucursales_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '');

        const response = await fetch(url);
        const result = await response.json();
        const container = document.getElementById('comparativo-container');
        if (!container) return;

        if (!result.success) {
            container.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:20px; color:var(--text-muted);">Error cargando comparativo</div>';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            container.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:20px; color:var(--text-muted);">Sin datos en este período</div>';
            return;
        }

        const colors = ['red', 'orange', 'green', 'blue'];
        const badgeCls = { red: 'bdan-sm', orange: 'bwar-sm', green: 'bgr-sm', blue: 'bin-sm' };
        container.innerHTML = data.map((item, i) => {
            const color = colors[i] || 'blue';
            return '<div class="sucursal-card dash-comp-card ' + color + '">' +
                '<div class="sucursal-header">' +
                '<div class="sucursal-nombre"><ion-icon name="storefront-outline"></ion-icon>' + item.su_nombre + '</div>' +
                '<span class="sucursal-estado activo">' + (item.badge || 'Sucursal') + '</span>' +
                '</div>' +
                '<div class="sucursal-info">' +
                '<div class="sucursal-info-item"><ion-icon name="cash-outline"></ion-icon><span>Ventas: <strong>' + parseFloat(item.ventas_totales || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + ' Bs</strong></span></div>' +
                '<div class="sucursal-info-item"><ion-icon name="receipt-outline"></ion-icon><span>Transacciones: <strong>' + parseInt(item.transacciones || 0).toLocaleString('es-BO') + '</strong></span></div>' +
                '<div class="sucursal-info-item"><ion-icon name="ticket-outline"></ion-icon><span>Ticket prom.: <strong>' + parseFloat(item.ticket_promedio || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + ' Bs</strong></span></div>' +
                '<div class="sucursal-info-item"><ion-icon name="pricetag-outline"></ion-icon><span>Margen bruto: <strong><span class="badge-sm ' + badgeCls[color] + '">' + parseFloat(item.margen_bruto || 0).toFixed(1) + '%</span></strong></span></div>' +
                '</div>' +
                '</div>';
        }).join('');
    } catch (error) {
        console.error('Error loading comparativo:', error);
        const container = document.getElementById('comparativo-container');
        if (container) container.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:20px; color:var(--text-muted);">Error cargando comparativo</div>';
    }
}

async function loadUltimasCompras() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_ultimas_compras_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        const tbody = document.getElementById('ultimas-compras-body');
        if (!tbody) return;

        if (!result.success) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Sin compras en este período</td></tr>';
            return;
        }

        tbody.innerHTML = data.map(item => {
            return '<tr>' +
                '<td>' + (item.fecha_fmt || '') + '</td>' +
                '<td>' + (item.proveedor || '') + '</td>' +
                '<td><div class="td-main">' + (item.med_nombre_quimico || '') + '</div><div class="td-sub">' + (item.producto_lote || '') + '</div></td>' +
                '<td class="num">' + parseInt(item.unidades || 0).toLocaleString('es-BO') + '</td>' +
                '<td class="num">' + parseInt(item.num_lotes || 0) + '</td>' +
                '<td class="num">' + parseFloat(item.monto || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + ' Bs</td>' +
                '<td>' + (item.n_compra || '') + '</td>' +
            '</tr>';
        }).join('');
    } catch (error) {
        console.error('Error loading ultimas compras:', error);
        const tbody = document.getElementById('ultimas-compras-body');
        if (tbody) tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
    }
}

async function loadMermas() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_mermas_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        const tbody = document.getElementById('mermas-body');
        if (!tbody) return;

        if (!result.success) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
            document.getElementById('mermas-total').textContent = 'Total merma período: 0 Bs';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px; color:var(--text-muted);">Sin mermas en este período</td></tr>';
            document.getElementById('mermas-total').textContent = 'Total merma período: 0 Bs';
            return;
        }

        let totalMerma = 0;
        tbody.innerHTML = data.map(item => {
            totalMerma += parseFloat(item.valor_costo) || 0;
            return '<tr>' +
                '<td><div class="td-main">' + (item.med_nombre_quimico || '') + '</div><div class="td-sub">' + (item.lm_numero_lote || '') + '</div></td>' +
                '<td>' + (item.su_nombre || '') + '</td>' +
                '<td class="num">' + parseInt(item.me_cantidad || 0).toLocaleString('es-BO') + '</td>' +
                '<td><span class="motivo-merma ' + (item.motivo_class || '') + '">' + (item.motivo_display || '') + '</span></td>' +
                '<td class="num">' + parseFloat(item.valor_costo || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + ' Bs</td>' +
                '<td class="num">' + (item.fecha_fmt || '') + '</td>' +
            '</tr>';
        }).join('');

        document.getElementById('mermas-total').textContent = 'Total merma período: ' + totalMerma.toLocaleString('es-BO', { minimumFractionDigits: 2 }) + ' Bs';
    } catch (error) {
        console.error('Error loading mermas:', error);
        const tbody = document.getElementById('mermas-body');
        if (tbody) tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
    }
}

async function loadCajasCerradas() {
    try {
        const params = getFilterParams();
        const url = getBaseURL() + 'ajax/dashboardAjax.php?dashboardAjax=obtener_cajas_cerradas_ajax' +
            '&periodo=' + params.periodo +
            (params.fecha_desde ? '&fecha_desde=' + encodeURIComponent(params.fecha_desde) : '') +
            (params.fecha_hasta ? '&fecha_hasta=' + encodeURIComponent(params.fecha_hasta) : '') +
            (params.su_id && params.su_id !== 'todas' ? '&su_id=' + params.su_id : '');

        const response = await fetch(url);
        const result = await response.json();
        const tbody = document.getElementById('cajas-body');
        if (!tbody) return;

        if (!result.success) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
            return;
        }

        const data = result.data || [];
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Sin cajas cerradas en este período</td></tr>';
            return;
        }

        tbody.innerHTML = data.map(item => {
            return '<tr>' +
                '<td>' + (item.fecha_fmt || '') + '</td>' +
                '<td>' + (item.su_nombre || '') + '</td>' +
                '<td>' + (item.cajero || '') + '</td>' +
                '<td class="num">' + parseFloat(item.caja_saldo_inicial || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num">' + parseFloat(item.caja_saldo_final || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num">' + parseFloat(item.total_ventas || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) + '</td>' +
                '<td class="num"><span class="badge-sm ' + (item.diferencia_class || 'bgr-sm') + '">' + (item.diferencia_display || '0') + '</span></td>' +
            '</tr>';
        }).join('');
    } catch (error) {
        console.error('Error loading cajas cerradas:', error);
        const tbody = document.getElementById('cajas-body');
        if (tbody) tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:20px; color:var(--text-muted);">Error cargando datos</td></tr>';
    }
}

function getFilterParams() {
    const periodo = document.getElementById('periodo');
    const desde = document.getElementById('fecha-desde');
    const hasta = document.getElementById('fecha-hasta');
    const su_id = document.getElementById('sucursal-filtro');
    return {
        periodo: periodo ? periodo.value : '7d',
        fecha_desde: desde ? desde.value : '',
        fecha_hasta: hasta ? hasta.value : '',
        su_id: su_id ? su_id.value : 'todas'
    };
}

function updatePeriodoLabel() {
    const p = document.getElementById('periodo');
    const s = document.getElementById('sucursal-filtro');
    if (!p || !s) return;
    const sn = s.options[s.selectedIndex].text;
    let txt = '';
    if (p.value === 'hoy') txt = 'Hoy';
    else if (p.value === 'ayer') txt = 'Ayer';
    else if (p.value === '7d') txt = 'Últimos 7 días';
    else if (p.value === '30d') txt = 'Últimos 30 días';
    else if (p.value === 'mes') txt = 'Este mes';
    else if (p.value === 'mes-prev') txt = 'Mes anterior';
    else txt = 'Personalizado';
    const label = document.getElementById('periodo-label');
    if (label) label.textContent = 'Mostrando: ' + txt + ' | ' + sn;
}

function refreshAllData() {
    loadKPIs();
    loadAlertas();
    loadChartVentasMargen();
    loadTopMargen();
    loadTopUnidades();
    if (document.getElementById('comparativo-container')) loadComparativoSucursales();
    loadUltimasCompras();
    loadMermas();
    loadCajasCerradas();
}

function initializeCharts() {
    if (typeof echarts === 'undefined') {
        console.warn('ECharts not loaded, retrying in 500ms...');
        setTimeout(initializeCharts, 500);
        return;
    }
}

const periodo = document.getElementById('periodo');
const desde = document.getElementById('fecha-desde');
const hasta = document.getElementById('fecha-hasta');
const sucursalSel = document.getElementById('sucursal-filtro');

if (periodo) {
    periodo.addEventListener('change', () => {
        const custom = periodo.value === 'custom';
        if (desde) desde.style.display = custom ? 'inline-block' : 'none';
        if (hasta) hasta.style.display = custom ? 'inline-block' : 'none';
        updatePeriodoLabel();
        refreshAllData();
    });
}

if (desde) {
    desde.addEventListener('change', () => {
        if (periodo && periodo.value === 'custom') { updatePeriodoLabel(); refreshAllData(); }
    });
}

if (hasta) {
    hasta.addEventListener('change', () => {
        if (periodo && periodo.value === 'custom') { updatePeriodoLabel(); refreshAllData(); }
    });
}

if (sucursalSel) {
    sucursalSel.addEventListener('change', () => {
        updatePeriodoLabel();
        refreshAllData();
    });
}

function getBaseURL() {
    const serverUrl = document.documentElement.dataset.serverUrl;
    if (serverUrl) {
        return serverUrl.replace('ajax/notificacionesAjax.php', '');
    }
    const path = window.location.pathname;
    const match = path.match(/^\/([^\/]+)\//);
    return match ? "/" + match[1] + "/" : "/";
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        initializeCharts();
        updatePeriodoLabel();
        refreshAllData();
    });
} else {
    initializeCharts();
    updatePeriodoLabel();
    refreshAllData();
}