/**
 * Gestión y auditoría de VIN por modelo, sin restricción de ubicación logística.
 */
(function () {
    const PAGO_BADGE = {
        0: '<span class="badge bg-warning-subtle text-warning">Pago: Pendiente</span>',
        1: '<span class="badge bg-info-subtle text-info">Pago: Crédito</span>',
        2: '<span class="badge bg-primary-subtle text-primary">Pago: Parcial</span>',
        3: '<span class="badge bg-success-subtle text-success">Pago: Pagada</span>',
    };

    const EST_COMERCIAL = {
        1: 'Disponible', 2: 'Facturado', 3: 'Reservado', 4: 'Asignado',
        5: 'Orden de venta generada', 6: 'Bloqueado'
    };
    const MOTIVOS = {
        ESTADO_COMERCIAL: 'Estado comercial no disponible',
        SIN_MOTOR: 'Sin número de motor', SIN_COLOR: 'Sin color válido',
        ASIGNADO_PEDIDO: 'Asignado a otro pedido',
        ASIGNADO_BACKORDER: 'Asignado a Backorder'
    };
    let vinList = [];
    let cambioVin = null;
    let enviandoVin = false;

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function getPedidoId() {
        return parseInt(window.GESTION_PEDIDO?.idpedido || 0, 10) || 0;
    }

    async function cargarAsignacionesPedido() {
        const idPedido = getPedidoId();
        const cont = document.getElementById('contenidoAsignacionesPedido');
        const resu = document.getElementById('resumenAsignacionesPedido');
        if (!idPedido || !cont) return;

        cont.innerHTML = '<div class="text-center py-4 text-muted">Cargando partidas y VINs asignados...</div>';
        try {
            const resp = await fetch(`${base_url}/ped_pedidos/getAsignacionesPedido/${idPedido}`);
            const json = await resp.json();
            if (!json.status) throw new Error(json.msg || 'No fue posible cargar las asignaciones.');

            const partidas = json.data?.partidas || [];
            const asignaciones = json.data?.asignaciones || [];
            const byDetalle = {};
            asignaciones.forEach(a => {
                const k = String(a.idpedido_detalle);
                if (!byDetalle[k]) byDetalle[k] = [];
                byDetalle[k].push(a);
            });

            const totalReq = partidas.reduce((acc, p) => acc + Math.max(parseInt(p.cantidad_solicitada || 0, 10), parseInt(p.cantidad_autorizada || 0, 10)), 0);
            const totalAsig = asignaciones.length;

            if (resu) {
                resu.innerHTML = `
                    <div class="row g-2">
                        <div class="col-md-4">
                            <div class="border rounded p-2 bg-light-subtle">
                                <div class="text-muted fs-12">Unidades del Pedido</div>
                                <div class="fw-bold fs-16">${totalReq}</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded p-2 bg-light-subtle">
                                <div class="text-muted fs-12">VINs PT Asignados</div>
                                <div class="fw-bold fs-16 text-success">${totalAsig}</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded p-2 bg-light-subtle">
                                <div class="text-muted fs-12">Pendientes de Asignar VIN</div>
                                <div class="fw-bold fs-16 text-warning">${Math.max(0, totalReq - totalAsig)}</div>
                            </div>
                        </div>
                    </div>`;
            }

            if (!partidas.length) {
                cont.innerHTML = '<div class="alert alert-light border text-muted">Este pedido no tiene partidas activas.</div>';
                return;
            }

            let html = '<div class="table-responsive"><table class="table table-bordered align-middle"><thead class="table-light"><tr>'
                + '<th>Unidad / Modelo</th>'
                + '<th>Entrega Solicitada</th>'
                + '<th class="text-center">Cupo / Asignados</th>'
                + '<th>VINs Asignados</th>'
                + '<th class="text-end">Acción</th>'
                + '</tr></thead><tbody>';

            partidas.forEach(p => {
                const req = Math.max(parseInt(p.cantidad_solicitada || 0, 10), parseInt(p.cantidad_autorizada || 0, 10));
                const list = byDetalle[String(p.idpedido_detalle)] || [];
                const completo = req > 0 && list.length >= req;

                const entregaHtml = p.sucursal_entrega_nombre
                    ? `<span class="badge bg-primary-subtle text-primary">${esc(p.sucursal_entrega_nombre)}</span>`
                    : (p.direccion_entrega ? `<span class="small text-muted">${esc(p.direccion_entrega)}</span>` : '<span class="text-muted small">Sin sede especificada</span>');

                const vinsHtml = list.length
                    ? list.map(a => {
                        const pago = a.estatus_pago !== null && a.estatus_pago !== undefined ? (PAGO_BADGE[parseInt(a.estatus_pago, 10)] || '') : '';
                        const fac = a.factura ? `<span class="badge bg-dark-subtle text-dark">Fac: ${esc(a.factura)}</span>` : '';
                        return `<div class="d-flex align-items-center justify-content-between gap-2 border rounded px-2 py-1 mb-1 bg-light-subtle">
                            <div>
                                <span class="font-monospace fw-semibold">${esc(a.numero_serie)}</span>
                                <div class="small text-muted">${esc(a.color || 'Sin color')} · ${esc(a.almacen)}${a.estado_logistico ? ' · ' + esc(a.estado_logistico) : ''}</div>
                                <div class="small text-muted">Motor: ${esc(a.numero_motor || 'Sin motor')}</div>
                                <div class="d-flex flex-wrap gap-1 mt-1">${fac}${pago}</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-soft-primary py-0 px-2" onclick="iniciarCambioVinPedido(${a.id_asignacion}, ${p.idpedido_detalle})" title="Cambiar VIN">
                                <i class="ri-arrow-left-right-line"></i> Cambiar
                            </button>
                            <button type="button" class="btn btn-sm btn-soft-danger py-0 px-2" onclick="liberarVinDePedido(${a.id_asignacion}, '${esc(a.numero_serie)}')" title="Liberar VIN">
                                <i class="ri-close-line"></i> Liberar
                            </button>
                        </div>`;
                    }).join('')
                    : '<span class="text-muted fs-12">Sin VINs asignados aún</span>';

                html += `<tr>
                    <td>
                        <div class="fw-semibold">${esc(p.nombre || p.modelo)}</div>
                        <small class="text-muted">${esc(p.clave_modelo || '')} · inv #${esc(p.inventarioid || 0)}</small>
                    </td>
                    <td>${entregaHtml}</td>
                    <td class="text-center">
                        <span class="badge ${completo ? 'bg-success' : 'bg-warning-subtle text-warning'} fs-12">${list.length} / ${req}</span>
                    </td>
                    <td>${vinsHtml}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-primary d-none" ${completo ? 'disabled' : ''}
                            onclick="abrirModalAsignarVinPedido(${p.idpedido_detalle}, '${esc(p.nombre || p.modelo)}')">
                            <i class="ri-add-line me-1"></i> Asignar VIN
                        </button>
                    </td>
                </tr>`;
            });

            html += '</tbody></table></div>';
            cont.innerHTML = html;
        } catch (err) {
            cont.innerHTML = `<div class="alert alert-danger">${esc(err.message || 'Error cargando asignaciones.')}</div>`;
        }
    }

    function cargarOpciones(id, valores) {
        const el = document.getElementById(id);
        if (!el) return;
        const seleccionado = el.value;
        const opciones = [...new Set(valores.map(x => String(x ?? '').trim()).filter(Boolean))].sort((a,b) => a.localeCompare(b,'es'));
        el.innerHTML = '<option value="">Todos</option>' + opciones.map(x => {
            const titulo = id === 'filtroEstadoComercialVin' ? (EST_COMERCIAL[Number(x)] || x) : x;
            return `<option value="${esc(x)}">${esc(titulo)}</option>`;
        }).join('');
        el.value = opciones.includes(seleccionado) ? seleccionado : '';
    }

    function renderVinsModal() {
        const tbody = document.getElementById('tbodyVinsDisponiblesPedido');
        if (!tbody) return;
        const texto = document.getElementById('inpBuscarVinPedido')?.value.trim().toLowerCase() || '';
        const ec = document.getElementById('filtroEstadoComercialVin')?.value || '';
        const logi = document.getElementById('filtroLogisticoVin')?.value || '';
        const col = document.getElementById('filtroColorVin')?.value || '';
        const alm = document.getElementById('filtroAlmacenVin')?.value || '';
        const solo = document.getElementById('soloAsignablesVin')?.checked || false;
        const filtrados = vinList.filter(v => {
            const motivo = v.motivo_disponibilidad || 'ESTADO_COMERCIAL';
            return (!ec || String(v.estatus_comercial) === ec)
                && (!logi || (v.estado_logistico || '') === logi)
                && (!col || (v.color || '') === col)
                && (!alm || (v.almacen || '') === alm)
                && (!solo || motivo === 'ASIGNABLE')
                && (!texto || [v.numero_serie,v.numero_motor,v.vin_origen,v.color,v.almacen,v.cve_almacen].join(' ').toLowerCase().includes(texto));
        });
        const cuenta = document.getElementById('conteoVinsModal');
        if (cuenta) cuenta.textContent = `${filtrados.length} de ${vinList.length} VIN · ${filtrados.filter(v=>v.motivo_disponibilidad==='ASIGNABLE').length} asignables en la selección`;
        if (!filtrados.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">No hay VIN para estos filtros.</td></tr>';
            return;
        }
        const idDetalle = Number(document.getElementById('asig_vin_idpedido_detalle')?.value || 0);
        tbody.innerHTML = filtrados.map(v => {
            const apto = v.motivo_disponibilidad === 'ASIGNABLE';
            const razon = apto ? '' : (v.motivo_disponibilidad === 'ESTADO_COMERCIAL'
                ? (v.estado_comercial || EST_COMERCIAL[v.estatus_comercial] || 'No disponible')
                : (MOTIVOS[v.motivo_disponibilidad] || 'No disponible'));
            const comercial = esc(v.estado_comercial || EST_COMERCIAL[v.estatus_comercial] || 'Desconocido');
            return `<tr>
                <td><span class="font-monospace fw-semibold">${esc(v.numero_serie)}</span>
                    <div class="text-muted small">Motor: ${esc(v.numero_motor || 'Sin motor')}</div>
                    <div class="text-muted small">VIN origen: ${esc(v.vin_origen || 'Sin dato')}</div></td>
                <td>${esc(v.color || 'Sin color')}</td>
                <td>${esc(v.almacen || 'Almacén sin identificar')}
                    <div class="small text-muted">${esc(v.cve_almacen || '')}${v.planta ? ' · ' + esc(v.planta) : ''}</div></td>
                <td><span class="badge ${apto ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">${comercial}</span>
                    <div class="small text-muted mt-1">Logística: ${esc(v.estado_logistico || 'Sin estado logístico')}</div>
                    <div class="small text-muted">Inventario: ${String(v.estado_vin) === '2' ? 'Tatuado' : String(v.estado_vin) === '1' ? 'Disponible' : 'Sin clasificar'}</div>
                    ${apto ? '' : `<div class="small text-danger mt-1">${esc(razon)}</div>`}</td>
                <td class="text-end"><button type="button" class="btn btn-sm ${apto?'btn-success':'btn-light'}"
                    data-vin-select="${Number(v.id_numeros_serie)}" ${apto?'':'disabled'}>${cambioVin?'Sustituir':'Asignar'}</button></td>
            </tr>`;
        }).join('');
        tbody.querySelectorAll('[data-vin-select]').forEach(btn => btn.addEventListener('click', () => {
            const v = vinList.find(v=>Number(v.id_numeros_serie)===Number(btn.dataset.vinSelect));
            if (v) confirmarAsignarVinPedido(idDetalle, Number(v.id_numeros_serie), String(v.numero_serie));
        }));
    }

    async function cargarVinsDisponiblesModal(idDetalle) {
        const tbody = document.getElementById('tbodyVinsDisponiblesPedido');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Consultando todos los VIN del modelo...</td></tr>';
        try {
            const resp = await fetch(`${base_url}/ped_pedidos/getVinsDisponiblesParaPedido?idpedido_detalle=${encodeURIComponent(idDetalle)}`);
            const json = await resp.json();
            if (!json.status) throw new Error(json.msg || 'No se pudieron consultar los VIN.');
            vinList = Array.isArray(json.data) ? json.data : [];
            cargarOpciones('filtroEstadoComercialVin',vinList.map(v=>v.estatus_comercial));
            cargarOpciones('filtroLogisticoVin',vinList.map(v=>v.estado_logistico));
            cargarOpciones('filtroColorVin',vinList.map(v=>v.color));
            cargarOpciones('filtroAlmacenVin',vinList.map(v=>v.almacen));
            renderVinsModal();
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="5" class="text-center text-danger py-4">${esc(err.message)}</td></tr>`;
        }
    }

    window.abrirModalAsignarVinPedido = function (idDetalle, nombreUnidad) {
        cambioVin = null;
        abrirSelectorVin(idDetalle, nombreUnidad);
    };

    function abrirSelectorVin(idDetalle, titulo) {
        document.getElementById('asig_vin_idpedido_detalle').value = idDetalle;
        document.getElementById('inpBuscarVinPedido').value = '';
        ['filtroEstadoComercialVin','filtroLogisticoVin','filtroColorVin','filtroAlmacenVin'].forEach(id=>{
            const el=document.getElementById(id); if(el) el.value='';
        });
        const solo = document.getElementById('soloAsignablesVin'); if (solo) solo.checked = false;
        const lbl = document.getElementById('lblSubtituloModalVinPedido');
        if (lbl) lbl.textContent = `Partida #${idDetalle} · ${titulo}`;
        const modalEl = document.getElementById('modalAsignarVinPedido');
        if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        cargarVinsDisponiblesModal(idDetalle);
    }

    window.iniciarCambioVinPedido = async function(idAsignacion, idDetalle) {
        const res = await Swal.fire({
            title: 'Cambiar VIN asignado', input: 'textarea', inputLabel: 'Motivo obligatorio',
            inputPlaceholder: 'Indica por qué se sustituye el VIN', inputValidator: v=>v.trim()?'':'Debes indicar el motivo.',
            showCancelButton: true, confirmButtonText: 'Seleccionar nuevo VIN', cancelButtonText: 'Cancelar'
        });
        if (!res.isConfirmed) return;
        cambioVin = {idAsignacion: Number(idAsignacion), motivo: res.value.trim()};
        abrirSelectorVin(idDetalle, 'Sustitución de VIN');
    };

    window.confirmarAsignarVinPedido = async function (idDetalle, idSerie, numeroSerie) {
        if (enviandoVin) return;
        const confirmacion = await Swal.fire({
            title: cambioVin ? '¿Sustituir el VIN?' : '¿Asignar VIN?',
            text: `${numeroSerie} · Esta operación quedará registrada en bitácora.`,
            icon: 'question', showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar'
        });
        if (!confirmacion.isConfirmed) return;
        enviandoVin = true;
        const idPedido = getPedidoId();
        try {
            const resp = await fetch(`${base_url}/ped_pedidos/${cambioVin ? 'cambiarVinPedido' : 'asignarVinPedido'}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    idpedido: idPedido,
                    idpedido_detalle: idDetalle,
                    id_numeros_serie: idSerie,
                    ...(cambioVin ? {id_asignacion: cambioVin.idAsignacion, motivo: cambioVin.motivo} : {})
                })
            });
            const json = await resp.json();
            if (!json.status) throw new Error(json.msg || 'No fue posible asignar el VIN.');

            const modalEl = document.getElementById('modalAsignarVinPedido');
            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            Swal.fire({ icon: 'success', title: cambioVin ? 'VIN sustituido' : 'VIN asignado', text: json.msg || `VIN ${numeroSerie} asignado.`, timer: 1600, showConfirmButton: false });
            cambioVin = null;
            cargarAsignacionesPedido();
        } catch (err) {
            Swal.fire('No se pudo guardar', err.message || 'Error en el VIN', 'error');
        } finally { enviandoVin = false; }
    };

    window.liberarVinDePedido = async function (idAsignacion, numeroSerie) {
        const res = await Swal.fire({
            title: `¿Liberar VIN ${numeroSerie}?`,
            input: 'text',
            inputLabel: 'Motivo de liberación (opcional)',
            inputPlaceholder: 'Ej. Reasignación a otro distribuidor',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, liberar',
            cancelButtonText: 'Cancelar'
        });
        if (!res.isConfirmed) return;

        try {
            const resp = await fetch(`${base_url}/ped_pedidos/liberarVinPedido`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id_asignacion: idAsignacion,
                    motivo: res.value || ''
                })
            });
            const json = await resp.json();
            if (!json.status) throw new Error(json.msg || 'No fue posible liberar el VIN.');

            Swal.fire({ icon: 'success', title: 'VIN Liberado', text: json.msg, timer: 1500, showConfirmButton: false });
            cargarAsignacionesPedido();
        } catch (err) {
            Swal.fire('Error', err.message || 'Error al liberar el VIN', 'error');
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        const btnRec = document.getElementById('btnRecargarAsignacionesVin');
        if (btnRec) btnRec.addEventListener('click', cargarAsignacionesPedido);

        const btnFilt = document.getElementById('btnFiltrarVinPedido');
        if (btnFilt) btnFilt.addEventListener('click', renderVinsModal);
        const inpFilt = document.getElementById('inpBuscarVinPedido');
        if (inpFilt) inpFilt.addEventListener('input', renderVinsModal);
        ['filtroEstadoComercialVin','filtroLogisticoVin','filtroColorVin','filtroAlmacenVin','soloAsignablesVin']
            .forEach(id => document.getElementById(id)?.addEventListener('change', renderVinsModal));

        const tabLink = document.querySelector('a[data-bs-toggle="tab"][href="#tabAsignacion"]');
        if (tabLink) {
            tabLink.addEventListener('shown.bs.tab', cargarAsignacionesPedido);
        }
        if (location.hash === '#tabAsignacion') {
            cargarAsignacionesPedido();
        }
    });
})();
