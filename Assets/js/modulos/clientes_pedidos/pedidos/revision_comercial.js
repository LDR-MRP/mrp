/** 2026-11-04 | Revisión comercial: módulo autónomo, cálculos por fila y descuentos MXN/%. */
(()=>{'use strict';
const cfg=window.GESTION_PEDIDO||{};if(!cfg.clave)return;
const base=(window.base_url||location.origin).replace(/\/$/,'');
const tasa=Number(window.PED_REVISION_TASA_IVA??0.16);
const dinero=n=>'$'+Number(n||0).toLocaleString('es-MX',{minimumFractionDigits:2,maximumFractionDigits:2});
const num=v=>{const n=Number(String(v??'').replace(/,/g,'').replace(/\$/g,'').trim());return Number.isFinite(n)?n:NaN};
const alerta=(title,text,icon='info')=>window.Swal?Swal.fire({title,text,icon}):Promise.reject(Error('SweetAlert2 no está disponible'));
const api=async(body)=>{if(window.Swal)Swal.fire({title:body.accion==='enviar'?'Enviando propuesta':body.accion==='guardar'?'Guardando revisión':'Preparando revisión',text:'Estamos registrando la operación. Espera un momento.',allowOutsideClick:false,allowEscapeKey:false,showConfirmButton:false,didOpen:()=>Swal.showLoading()});const r=await fetch(`${base}/ped_pedidos/revisionComercialApi`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Ped-CSRF':window.PED_REVISION_CSRF||''},body:JSON.stringify({clave:cfg.clave,...body})});const j=await r.json();if(!r.ok||!j.status)throw Error(j.msg||'No se pudo completar la operación');return j};
const abrirRevision=()=>{sessionStorage.setItem('ped_tab_gestion','tabRevision');location.hash='tabRevision';location.reload()};
const filas=()=>[...document.querySelectorAll('.revision-linea')];
function calcularFila(tr){
 const qty=num(tr.querySelector('.rc-cantidad')?.value),precio=num(tr.querySelector('.rc-precio')?.value),valor=num(tr.querySelector('.rc-descuento')?.value),tipo=tr.querySelector('.rc-descuento-tipo')?.value||'MONTO',fondo=num(tr.querySelector('.rc-fondo')?.value);
 if(!Number.isInteger(qty)||qty<0||!Number.isFinite(precio)||precio<0||!Number.isFinite(valor)||valor<0||!Number.isFinite(fondo)||fondo<0||(tipo==='PORCENTAJE'&&valor>100)){
  tr.classList.add('table-danger');return null;
 }
 const precioIncluyeIva=Number(tr.querySelector('.rc-precio-iva')?.value??1);
 const bruto=Math.round(qty*precio*100)/100;
 const factor=precioIncluyeIva?1+tasa:1;
 const fondoTotal=Math.round(qty*fondo*100)/100;
 const subtotal=Math.round((bruto+fondoTotal)/factor*100)/100;
 const descuentoCapturado=Math.round((tipo==='PORCENTAJE'?bruto*valor/100:valor)*100)/100;
 const descuento=Math.round(descuentoCapturado/factor*100)/100;
 if(descuentoCapturado>bruto){tr.classList.add('table-danger');return null;}
 tr.classList.remove('table-danger');
 const total=Math.round((bruto-descuentoCapturado+fondoTotal)*100)/100,baseImponible=Math.round((subtotal-descuento)*100)/100,iva=Math.round((total-baseImponible)*100)/100;
 const set=(selector,txt)=>{const e=tr.querySelector(selector);if(e)e.textContent=txt};
 set('.rc-operacion',`${qty.toLocaleString('es-MX')} × ${dinero(precio)} (${precioIncluyeIva?'IVA incluido':'más IVA'})`);
 set('.rc-subtotal',`Subtotal: ${dinero(subtotal)}`);
 set('.rc-descuento-aplicado',`Descuento aplicado: −${dinero(descuentoCapturado)} ${precioIncluyeIva?'(incluye IVA)':''}`);
 set('.rc-fondo-total',`Total: ${dinero(fondoTotal)}`);
 set('.rc-fondo-importe',`Publicidad: ${dinero(fondoTotal)}`);
 set('.rc-base',`Base gravable: ${dinero(baseImponible)}`);
 set('.rc-iva',`IVA (${(tasa*100).toLocaleString('es-MX',{maximumFractionDigits:2})}%): ${dinero(iva)}`);
 set('.rc-total',dinero(total));
 return {idrevision_detalle:Number(tr.dataset.id),cantidad_propuesta:qty,precio_incluye_iva:precioIncluyeIva,idunidad_color:tr.querySelector('.rc-color')?.value||'',precio_unitario:precio,fondo_publicidad_unitario:fondo,fondo_publicidad_total:fondoTotal,descuento_tipo:tipo,descuento_valor:valor,motivo_ajuste:tr.querySelector('.rc-motivo')?.value||'',subtotal,descuento,iva,total};
}
function recalcular(){let sub=0,des=0,fondo=0,iva=0,total=0,ok=true;filas().forEach(tr=>{const f=calcularFila(tr);if(!f){ok=false;return;}sub+=f.subtotal;des+=f.descuento;fondo+=f.fondo_publicidad_total;iva+=f.iva;total+=f.total});const set=(id,value)=>{const el=document.getElementById(id);if(el)el.textContent=value};set('rcSubtotal',dinero(sub));set('rcDescuento','−'+dinero(des));set('rcFondo',dinero(fondo));set('rcIva',dinero(iva));set('rcTotal',dinero(total));
 const pdf=document.getElementById('propuestaPdfData');if(pdf&&ok){try{const d=JSON.parse(pdf.textContent);d.subtotal=sub;d.descuento=des;d.fondo_publicidad=fondo;d.iva=iva;d.total=total;d.lineas=filas().map(tr=>{const f=calcularFila(tr);return {modelo:tr.querySelector('td strong')?.textContent||'',sku:tr.querySelector('td .rc-sku')?.textContent||'',color:tr.querySelector('.rc-color')?.selectedOptions?.[0]?.textContent||'',cantidad:f.cantidad_propuesta,precio:f.precio_unitario,precio_incluye_iva:f.precio_incluye_iva,subtotal:f.subtotal,descuento:f.descuento,fondo_publicidad_unitario:f.fondo_publicidad_unitario,fondo_publicidad_total:f.fondo_publicidad_total,iva:f.iva,total:f.total}});pdf.textContent=JSON.stringify(d)}catch(e){}}
 return ok;}
function recoger(){if(!recalcular())throw Error('Corrige los importes marcados en rojo. El descuento no puede superar el subtotal.');return filas().map(calcularFila).map(({subtotal,iva,total,descuento,fondo_publicidad_total,...rest})=>rest)}
async function ejecutar(accion,extra={}){try{const r=await api({accion,...extra});await alerta('Operación realizada',r.msg||'Información actualizada','success');abrirRevision()}catch(e){await alerta('Revisa la información',e.message,'error')}}
const guardar=()=>{try{ejecutar('guardar',{lineas:recoger(),observaciones:document.getElementById('rcObservaciones')?.value||''})}catch(e){alerta('Datos inválidos',e.message,'warning')}};
document.getElementById('btnCrearRevisionComercial')?.addEventListener('click',()=>ejecutar('crear'));
document.getElementById('btnGuardarRevisionComercial')?.addEventListener('click',guardar);
document.getElementById('btnEnviarRevisionComercial')?.addEventListener('click',async()=>{
 const r=window.Swal?await Swal.fire({title:'¿Enviar propuesta al distribuidor?',text:'Incluso si no modificaste las condiciones, se solicitará la aceptación formal para auditoría.',icon:'question',showCancelButton:true,confirmButtonText:'Sí, enviar',cancelButtonText:'Cancelar'}):{isConfirmed:false};if(!r.isConfirmed)return;
 try{await api({accion:'guardar',lineas:recoger(),observaciones:document.getElementById('rcObservaciones')?.value||''});await api({accion:'enviar'});Swal.close();await alerta('Propuesta enviada','La versión quedó congelada y publicada en el portal.','success');abrirRevision()}catch(e){Swal.close();alerta('No se pudo enviar',e.message,'error')}
});
document.getElementById('btnBackorderDirectoComercial')?.addEventListener('click',async()=>{
 const r=window.Swal?await Swal.fire({title:'¿Generar Backorders directamente?',html:'Se guardará la revisión actual y se generarán los Backorders de <strong>todas las unidades autorizadas</strong>, sin enviar la propuesta para aceptación del distribuidor.<br><br>La autorización quedará registrada a nombre del usuario de Comercial y no podrá repetirse.',icon:'warning',showCancelButton:true,confirmButtonText:'Sí, generar Backorders',cancelButtonText:'Cancelar',confirmButtonColor:'#0f766e'}):{isConfirmed:false};
 if(!r.isConfirmed)return;
 const boton=document.getElementById('btnBackorderDirectoComercial');if(boton)boton.disabled=true;
 try{
  const lineas=recoger();
  if(!lineas.some(x=>x.cantidad_propuesta>0))throw Error('Autoriza al menos una unidad.');
  await api({accion:'guardar',lineas,observaciones:document.getElementById('rcObservaciones')?.value||''});
  const result=await api({accion:'backorder_directo'});
  if(window.Swal)Swal.close();await alerta('Backorders generados',`Se registraron ${result.data?.unidades??''} unidades autorizadas sin requerir aceptación del distribuidor.`,'success');
  abrirRevision();
 }catch(e){if(window.Swal)Swal.close();await alerta('No se pudieron generar',e.message,'error');if(boton)boton.disabled=false;}
});
document.querySelectorAll('.rc-descuento-tipo').forEach(el=>{el.dataset.previous=el.value;el.addEventListener('change',()=>{const tr=el.closest('tr'),valor=tr.querySelector('.rc-descuento'),q=num(tr.querySelector('.rc-cantidad').value),p=num(tr.querySelector('.rc-precio').value),sub=q*p,old=num(valor.value);if(Number.isFinite(sub)&&Number.isFinite(old)&&sub>0){const convertido=el.value==='PORCENTAJE'?old/sub*100:sub*old/100;valor.value=Math.min(el.value==='PORCENTAJE'?100:sub,convertido).toFixed(2)}el.dataset.previous=el.value;recalcular()})});
document.querySelectorAll('.revision-linea input.rc-moneda').forEach(el=>{const n=num(el.value);if(Number.isFinite(n))el.value=n.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})});
document.querySelectorAll('.revision-linea input,.revision-linea select').forEach(el=>{el.addEventListener('input',recalcular);el.addEventListener('change',recalcular);if(el.classList.contains('rc-moneda')||el.classList.contains('rc-descuento')){el.addEventListener('focus',()=>{el.value=el.value.replace(/,/g,'')});el.addEventListener('blur',()=>{const n=num(el.value);if(Number.isFinite(n))el.value=n.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});recalcular()})}});
// Mantiene la pestaña activa al guardar/enviar. No afecta la navegación de otras pestañas.
if(location.hash==='#tabRevision'||sessionStorage.getItem('ped_tab_gestion')==='tabRevision'){sessionStorage.removeItem('ped_tab_gestion');const trigger=document.querySelector('[data-bs-target="#tabRevision"],a[href="#tabRevision"]');if(trigger&&window.bootstrap?.Tab){bootstrap.Tab.getOrCreateInstance(trigger).show()}}
// Acciones administrativas independientes de la revisión comercial.
async function cambiarEstadoPedidoAdmin(accion) {
 const esEliminar = accion === 'ELIMINAR';
 const confirmacion = await Swal.fire({
   title: esEliminar ? '¿Eliminar este pedido?' : '¿Cancelar este pedido?',
   text: esEliminar
     ? 'El pedido se eliminará de la lista (estado = 0) y la acción quedará registrada en bitácora.'
     : 'El pedido permanecerá visible con estatus CANCELADO y la acción quedará registrada en bitácora.',
   icon: 'warning', showCancelButton: true,
   confirmButtonText: esEliminar ? 'Sí, eliminar pedido' : 'Sí, cancelar pedido',
   cancelButtonText: 'Volver', confirmButtonColor: esEliminar ? '#dc3545' : '#d97706',
   reverseButtons: true
 });
 if (!confirmacion.isConfirmed) return;
 const botones = [document.getElementById('btnCancelarPedidoAdmin'), document.getElementById('btnEliminarPedidoAdmin')].filter(Boolean);
 botones.forEach(b => b.disabled = true);
 try {
   Swal.fire({title: esEliminar ? 'Eliminando pedido...' : 'Cancelando pedido...', text: 'Registrando el cambio y su bitácora.', allowOutsideClick:false, allowEscapeKey:false, showConfirmButton:false, didOpen:()=>Swal.showLoading()});
   const response = await fetch(`${base}/ped_pedidos/cambiarEstadoPedido`, {
     method:'POST', credentials:'same-origin',
     headers:{'Content-Type':'application/json','X-Ped-CSRF':window.PED_REVISION_CSRF||''},
     body:JSON.stringify({clave:cfg.clave,accion})
   });
   const result = await response.json();
   if (!response.ok || !result.status) throw Error(result.message || 'No fue posible actualizar el pedido.');
   await Swal.fire({title: esEliminar ? 'Pedido eliminado' : 'Pedido cancelado', text:result.message, icon:'success', confirmButtonText:'Continuar'});
   location.href = `${base}/ped_pedidos`;
 } catch(e) {
   await Swal.fire({title:'Operación no realizada',text:e.message,icon:'error'});
   botones.forEach(b=>b.disabled=false);
 }
}
document.getElementById('btnCancelarPedidoAdmin')?.addEventListener('click',()=>cambiarEstadoPedidoAdmin('CANCELAR'));
document.getElementById('btnEliminarPedidoAdmin')?.addEventListener('click',()=>cambiarEstadoPedidoAdmin('ELIMINAR'));
recalcular();
})();
