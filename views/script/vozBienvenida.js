(function () {
    'use strict';

    const endpoint = window.__SF_VOZ_BIENVENIDA_URL;
    if (!endpoint) {
        return;
    }

    if (!('speechSynthesis' in window) || typeof SpeechSynthesisUtterance === 'undefined') {
        return;
    }

    let reproduccionIniciada = false;
    let fallbackMostrado = false;
    let bannerEl = null;

    function elegirVozEspanol() {
        const voces = window.speechSynthesis.getVoices() || [];
        if (!voces.length) return null;

        const prioridades = ['es-BO', 'es-419', 'es-MX', 'es-AR', 'es-ES'];
        for (const lang of prioridades) {
            const encontrada = voces.find(v => (v.lang || '').toLowerCase() === lang.toLowerCase());
            if (encontrada) return encontrada;
        }
        return voces.find(v => (v.lang || '').toLowerCase().startsWith('es')) || null;
    }

    function obtenerVocesListas() {
        return new Promise((resolve) => {
            const iniciales = window.speechSynthesis.getVoices();
            if (iniciales && iniciales.length > 0) {
                resolve(iniciales);
                return;
            }

            let resuelto = false;
            const finalizar = () => {
                if (resuelto) return;
                resuelto = true;
                window.speechSynthesis.removeEventListener('voiceschanged', finalizar);
                resolve(window.speechSynthesis.getVoices() || []);
            };

            window.speechSynthesis.addEventListener('voiceschanged', finalizar);
            setTimeout(finalizar, 350);
        });
    }

    function construirPartesDetalle(origen) {
        const partes = [];
        const caducados = Number(origen.caducados || 0);
        const proximos = Number(origen.proximos_vencer || 0);
        const criticos = Number(origen.criticos || 0);
        const agotados = Number(origen.agotados || 0);

        if (caducados > 0) {
            partes.push(`${caducados} ${caducados === 1 ? 'caducado' : 'caducados'}`);
        }
        if (proximos > 0) {
            partes.push(`${proximos} ${proximos === 1 ? 'próximo a vencer' : 'próximos a vencer'}`);
        }
        if (criticos > 0) {
            partes.push(`${criticos} con stock crítico`);
        }
        if (agotados > 0) {
            partes.push(`${agotados} ${agotados === 1 ? 'agotado' : 'agotados'}`);
        }

        return partes;
    }

    function construirSegmentos(data) {
        const nombre = (data.usuario || '').trim();
        const saludo = nombre
            ? `Bienvenido al sistema Sasuke, ${nombre}.`
            : 'Bienvenido al sistema Sasuke.';

        const fechaHora = `Hoy es ${data.fecha_texto}, y son las ${data.hora_texto}.`;

        const segmentos = [saludo, fechaHora];

        const r = data.resumen || {};
        const total = Number(r.total_medicamentos || 0);
        const sucursales = Array.isArray(r.por_sucursal) ? r.por_sucursal : [];

        if (total > 0) {
            if (sucursales.length > 0) {
                const sucursalesConAtencion = sucursales.filter(s => Number(s.total_medicamentos || 0) > 0);
                const cantSucursales = sucursalesConAtencion.length;
                const verboTotal = total === 1 ? 'hay 1 medicamento que requiere' : `hay ${total} medicamentos que requieren`;
                const textoSuc = cantSucursales === 1 ? 'en 1 sucursal activa' : `en ${cantSucursales} sucursales activas`;

                segmentos.push(`Atención, ${verboTotal} revisión ${textoSuc}.`);

                sucursales.forEach((suc) => {
                    const totalSuc = Number(suc.total_medicamentos || 0);
                    const nombreSuc = (suc.su_nombre || 'Sucursal').trim();

                    if (totalSuc > 0) {
                        const partesSuc = construirPartesDetalle(suc);
                        const verboSuc = totalSuc === 1 ? '1 producto requiere' : `${totalSuc} productos requieren`;
                        const detalleSuc = partesSuc.length > 0 ? `: ${partesSuc.join(', ')}` : '';
                        segmentos.push(`En ${nombreSuc}, ${verboSuc} atención${detalleSuc}.`);
                    } else {
                        segmentos.push(`En ${nombreSuc}, no hay productos pendientes.`);
                    }
                });
            } else {
                const partes = construirPartesDetalle(r);
                const verbo = total === 1 ? 'hay 1 medicamento que requiere' : `hay ${total} medicamentos que requieren`;
                const detalle = partes.length > 0 ? `: ${partes.join(', ')}` : '';
                segmentos.push(`Atención, ${verbo} revisión${detalle}.`);
            }
        }

        return segmentos;
    }

    function quitarBanner() {
        if (bannerEl && bannerEl.parentNode) {
            bannerEl.parentNode.removeChild(bannerEl);
        }
        bannerEl = null;
    }

    function hablarSegmentos(segmentos, voz, alBloquear) {
        const synth = window.speechSynthesis;
        synth.cancel();

        let inicioConfirmado = false;
        let canceladoPorBloqueo = false;

        const timerBloqueo = setTimeout(() => {
            if (!inicioConfirmado && !reproduccionIniciada && typeof alBloquear === 'function') {
                canceladoPorBloqueo = true;
                synth.cancel();
                alBloquear();
            }
        }, 700);

        function encolar(indice) {
            if (canceladoPorBloqueo || indice >= segmentos.length) {
                return;
            }

            const utter = new SpeechSynthesisUtterance(segmentos[indice]);
            utter.lang = (voz && voz.lang) ? voz.lang : 'es-BO';
            if (voz) utter.voice = voz;
            utter.rate = 1.0;
            utter.pitch = 1.0;
            utter.volume = 1.0;

            utter.onstart = function () {
                inicioConfirmado = true;
                reproduccionIniciada = true;
                clearTimeout(timerBloqueo);
                quitarBanner();
            };

            utter.onend = function () {
                if (!canceladoPorBloqueo) {
                    encolar(indice + 1);
                }
            };

            utter.onerror = function (ev) {
                clearTimeout(timerBloqueo);
                if (!inicioConfirmado && !reproduccionIniciada && typeof alBloquear === 'function') {
                    canceladoPorBloqueo = true;
                    synth.cancel();
                    if (!ev || ev.error === 'not-allowed' || ev.error === 'canceled' || ev.error === 'audio-busy') {
                        alBloquear();
                    }
                }
            };

            synth.speak(utter);
        }

        encolar(0);
    }

    function mostrarFallbackInteractivo(segmentos, voz, totalAtencion) {
        if (fallbackMostrado || reproduccionIniciada) {
            return;
        }
        fallbackMostrado = true;

        const contenedor = document.createElement('div');
        contenedor.id = 'sf-voz-bienvenida-banner';
        contenedor.setAttribute('role', 'status');
        contenedor.style.cssText = [
            'position:fixed',
            'right:20px',
            'bottom:20px',
            'z-index:9999',
            'display:flex',
            'align-items:center',
            'gap:12px',
            'padding:12px 16px',
            'border-radius:12px',
            'background:var(--bg-primary, #ffffff)',
            'color:var(--text-primary, #1f2937)',
            'border:1px solid var(--border-light, #e5e7eb)',
            'box-shadow:0 8px 24px var(--shadow-md, rgba(0,0,0,0.14))',
            'max-width:360px'
        ].join(';');

        const resumenTexto = totalAtencion > 0
            ? `${totalAtencion} medicamento${totalAtencion === 1 ? '' : 's'} requieren atención`
            : 'Bienvenida al sistema Sasuke';

        const btnEscuchar = document.createElement('button');
        btnEscuchar.type = 'button';
        btnEscuchar.className = 'btn btn-def';
        btnEscuchar.style.cssText = 'display:inline-flex;align-items:center;gap:6px;padding:7px 12px;font-size:13px;';
        btnEscuchar.innerHTML = '<ion-icon name="volume-high-outline"></ion-icon><span>Escuchar</span>';

        const info = document.createElement('div');
        info.style.cssText = 'flex:1;min-width:0;';
        const titulo = document.createElement('div');
        titulo.style.cssText = 'font-weight:600;font-size:13px;';
        titulo.textContent = 'Resumen de ingreso';
        const sub = document.createElement('div');
        sub.style.cssText = 'font-size:12px;color:var(--text-muted, #6b7280);';
        sub.textContent = resumenTexto;
        info.appendChild(titulo);
        info.appendChild(sub);

        const btnCerrar = document.createElement('button');
        btnCerrar.type = 'button';
        btnCerrar.ariaLabel = 'Cerrar aviso';
        btnCerrar.style.cssText = 'background:none;border:none;cursor:pointer;color:var(--text-muted, #6b7280);font-size:18px;display:flex;padding:2px;';
        btnCerrar.innerHTML = '<ion-icon name="close-outline"></ion-icon>';

        contenedor.appendChild(info);
        contenedor.appendChild(btnEscuchar);
        contenedor.appendChild(btnCerrar);
        document.body.appendChild(contenedor);
        bannerEl = contenedor;

        const limpiarListeners = () => {
            document.removeEventListener('pointerdown', activarConGesto);
            document.removeEventListener('keydown', activarConGesto);
        };

        const activarConGesto = (ev) => {
            if (ev && bannerEl && ev.target && btnCerrar.contains(ev.target)) {
                return;
            }
            limpiarListeners();
            if (!reproduccionIniciada) {
                hablarSegmentos(segmentos, voz, null);
            }
        };

        btnEscuchar.addEventListener('click', (e) => {
            e.stopPropagation();
            limpiarListeners();
            if (!reproduccionIniciada) {
                hablarSegmentos(segmentos, voz, null);
            }
        });

        btnCerrar.addEventListener('click', (e) => {
            e.stopPropagation();
            limpiarListeners();
            quitarBanner();
        });

        document.addEventListener('pointerdown', activarConGesto, { once: true });
        document.addEventListener('keydown', activarConGesto, { once: true });
    }

    async function iniciarAnuncioBienvenida() {
        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });

            if (!resp.ok) return;
            const data = await resp.json();
            if (!data || !data.ok || !data.activar) return;

            await obtenerVocesListas();
            const voz = elegirVozEspanol();
            const segmentos = construirSegmentos(data);
            const totalAtencion = Number((data.resumen && data.resumen.total_medicamentos) || 0);

            hablarSegmentos(segmentos, voz, () => {
                mostrarFallbackInteractivo(segmentos, voz, totalAtencion);
            });
        } catch (err) {
            // Fallo silencioso para no interferir con la vista principal
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarAnuncioBienvenida);
    } else {
        iniciarAnuncioBienvenida();
    }
})();
