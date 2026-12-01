/* =====================================================================
 * Parámetros del glosario VIN (modal en Inv_captura_vin)
 * Catálogos de las posiciones 1-3, 4, 6, 10 y 11 y reglas de rango de
 * las posiciones 5, 7 y 8. El backend valida todo al guardar
 * (Inv_glosario_vinService); aquí solo se arma la captura.
 *
 * Al guardar un parámetro se dispara el evento "glosario:actualizado"
 * para que la captura de modelos NIV recargue catálogos y reglas.
 * ===================================================================== */

(function () {
  "use strict";

  const ESTATUS_TXT = { REGISTRADO: "Registrado", ACTUALIZACION: "Actualización", PROPUESTA: "Propuesta" };
  const ESTATUS_CLS = { REGISTRADO: "success", ACTUALIZACION: "info", PROPUESTA: "warning" };
  const MEDICION_TXT = { DISTANCIA_EJES: "Distancia entre ejes (mm)", LONGITUD_TOTAL: "Longitud total (m)" };

  const esc = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

  const num = (v) => (v === null || v === "" || v === undefined ? "" : Number(v).toLocaleString("es-MX", { maximumFractionDigits: 2 }));

  // Campos comunes
  const F_CARACTER = { name: "caracter", label: "Carácter", type: "char", req: true, help: "Una letra (sin I, O, Q) o un número" };
  const F_ESTATUS = { name: "estatus_repuve", label: "Estatus REPUVE", type: "estatus" };
  const F_OBS = { name: "observaciones", label: "Observaciones", type: "text", maxlength: 255, col: 12 };
  const F_ESTADO = { name: "estado", label: "Estado", type: "estado" };

  /**
   * Definición de cada pestaña.
   * - datos: llave en la respuesta de getParametros
   * - filtro: para las reglas (por medición)
   */
  const TABS = [
    {
      id: "wmi", pos: "1–3", titulo: "Fabricante (WMI)", cat: "FABRICANTE", datos: "fabricante", codigo: "wmi",
      columnas: [
        { t: "WMI", v: (r) => `<span class="gl-code">${esc(r.wmi)}</span>` },
        { t: "Fabricante", v: (r) => esc(r.fabricante) },
        { t: "Observaciones", v: (r) => `<span class="text-muted fs-12">${esc(r.observaciones)}</span>` },
      ],
      campos: [
        { name: "wmi", label: "WMI", type: "text", maxlength: 3, upper: true, req: true, help: "3 caracteres" },
        { name: "fabricante", label: "Fabricante", type: "text", maxlength: 100, req: true },
        F_ESTADO, F_OBS,
      ],
    },
    {
      id: "tipo", pos: "4", titulo: "Tipo de vehículo", cat: "TIPO_VEHICULO", datos: "tipo_vehiculo", codigo: "caracter",
      columnas: [
        { t: "Carácter", v: (r) => `<span class="gl-code">${esc(r.caracter)}</span>` },
        { t: "Descripción", v: (r) => esc(r.descripcion) + obs(r) },
        { t: "Categoría", v: (r) => esc(r.categoria) },
        { t: "Pos. 8 mide", v: (r) => `<span class="fs-12">${esc(MEDICION_TXT[r.medicion_pos8] || r.medicion_pos8)}</span>` },
        { t: "REPUVE", v: (r) => estatus(r.estatus_repuve) },
      ],
      campos: [
        F_CARACTER,
        { name: "descripcion", label: "Descripción", type: "text", maxlength: 100, req: true },
        { name: "categoria", label: "Categoría", type: "select", req: true, opciones: (o) => o.categorias.map((c) => [c, c]) },
        {
          name: "medicion_pos8", label: "Qué mide la posición 8", type: "select", req: true,
          opciones: () => Object.entries(MEDICION_TXT),
          help: "Automóviles, pick up y vans: distancia entre ejes. Camiones y autobuses: longitud total.",
        },
        F_ESTATUS, F_ESTADO, F_OBS,
      ],
    },
    reglaTab("peso", "5", "Peso bruto", ["PESO_BRUTO"]),
    {
      id: "motor", pos: "6", titulo: "Tipo de motor", cat: "TIPO_MOTOR", datos: "tipo_motor", codigo: "caracter",
      columnas: [
        { t: "Carácter", v: (r) => `<span class="gl-code">${esc(r.caracter)}</span>` },
        { t: "Descripción", v: (r) => esc(r.descripcion) + obs(r) },
        { t: "Clave SKU", v: (r) => (r.clave_sku ? `<span class="badge bg-light text-body">${esc(r.clave_sku)}</span>` : '<span class="text-warning fs-12">Sin clave</span>') },
        { t: "REPUVE", v: (r) => estatus(r.estatus_repuve) },
      ],
      campos: [
        F_CARACTER,
        {
          name: "clave_sku", label: "Clave SKU (combustible)", type: "text", maxlength: 10, upper: true,
          help: "Código que entra al SKU de Ingeniería (ej. DSL). Sin clave no se puede elegir en Configuraciones. Cambiarla solo afecta configuraciones que cambien de tipo de motor.",
        },
        { name: "descripcion", label: "Descripción", type: "text", maxlength: 50, req: true },
        F_ESTATUS, F_ESTADO, F_OBS,
      ],
    },
    reglaTab("potencia", "7", "Potencia", ["POTENCIA"]),
    reglaTab("distancia", "8", "Distancia / longitud", ["DISTANCIA_EJES", "LONGITUD_TOTAL"]),
    {
      id: "anio", pos: "10", titulo: "Año modelo", cat: "ANIO", datos: "anio", codigo: "codigo",
      columnas: [
        { t: "Código", v: (r) => `<span class="gl-code">${esc(r.codigo)}</span>` },
        { t: "Año", v: (r) => esc(r.anio) },
      ],
      campos: [
        { name: "anio", label: "Año", type: "number", req: true, step: 1 },
        { name: "codigo", label: "Código", type: "char", req: true, help: "Sin I, O, Q, U, Z ni 0" },
        F_ESTADO,
      ],
    },
    {
      id: "planta", pos: "11", titulo: "Planta", cat: "PLANTA", datos: "planta", codigo: "caracter",
      columnas: [
        { t: "Carácter", v: (r) => `<span class="gl-code">${esc(r.caracter)}</span>` },
        { t: "Planta", v: (r) => esc(r.planta) + obs(r) },
        { t: "Domicilio", v: (r) => `<span class="fs-12 text-wrap d-inline-block" style="max-width:360px">${esc(r.domicilio)}</span>` },
        { t: "REPUVE", v: (r) => estatus(r.estatus_repuve) },
      ],
      campos: [
        F_CARACTER,
        { name: "planta", label: "Planta", type: "text", maxlength: 100, req: true },
        { name: "domicilio", label: "Domicilio", type: "text", maxlength: 255, col: 12 },
        F_ESTATUS, F_ESTADO, F_OBS,
      ],
    },
  ];

  function reglaTab(id, pos, titulo, mediciones) {
    return {
      id, pos, titulo, cat: "REGLA", datos: "regla", codigo: "caracter", mediciones,
      filtro: (r) => mediciones.includes(r.medicion),
      agrupar: mediciones.length > 1 ? (r) => MEDICION_TXT[r.medicion] : null,
      columnas: [
        { t: "Carácter", v: (r) => `<span class="gl-code">${esc(r.caracter)}</span>` },
        { t: "Rango", v: (r) => `<span class="fw-medium">${textoRango(r)}</span>` },
        { t: "Descripción", v: (r) => esc(r.descripcion) + obs(r) },
        { t: "Orden", v: (r) => esc(r.orden) },
        { t: "REPUVE", v: (r) => estatus(r.estatus_repuve) },
      ],
      campos: [
        {
          name: "medicion", label: "Mide", type: "select", req: true,
          opciones: (o) => mediciones.map((m) => [m, `${o.mediciones[m].nombre} (${o.mediciones[m].unidad})`]),
          fijo: mediciones.length === 1 ? mediciones[0] : null,
        },
        F_CARACTER,
        { name: "valor_min", label: "Mínimo", type: "number", step: "any", help: "Vacío = sin límite inferior" },
        { name: "min_inclusivo", label: "Incluye el mínimo (≥)", type: "check", def: 1 },
        { name: "valor_max", label: "Máximo", type: "number", step: "any", help: "Vacío = sin límite superior" },
        { name: "max_inclusivo", label: "Incluye el máximo (≤)", type: "check", def: 0 },
        { name: "descripcion", label: "Descripción", type: "text", maxlength: 255, req: true, col: 12 },
        { name: "orden", label: "Orden", type: "number", step: 1, def: 0 },
        F_ESTATUS, F_ESTADO, F_OBS,
      ],
    };
  }

  function textoRango(r) {
    const u = r.unidad || "";
    const min = r.valor_min !== null && r.valor_min !== "" ? `${+r.min_inclusivo ? "≥" : ">"} ${num(r.valor_min)}` : "";
    const max = r.valor_max !== null && r.valor_max !== "" ? `${+r.max_inclusivo ? "≤" : "<"} ${num(r.valor_max)}` : "";
    return esc([min, max].filter(Boolean).join(" y ") + " " + u);
  }

  function estatus(e) {
    if (!e) return '<span class="text-muted fs-12">—</span>';
    return `<span class="badge bg-${ESTATUS_CLS[e] || "secondary"}-subtle text-${ESTATUS_CLS[e] || "secondary"}">${esc(ESTATUS_TXT[e] || e)}</span>`;
  }

  function obs(r) {
    return r.observaciones ? `<div class="text-muted fs-11">${esc(r.observaciones)}</div>` : "";
  }

  /* ------------------------------------------------------------------- */

  let datos = null;
  // Permisos del rol (módulo "Parámetros del glosario VIN"); el backend los vuelve a validar
  const PERM = { w: false, u: false };
  let tabActiva = TABS[0].id;
  let modalLista = null;
  let modalForm = null;
  let modalHist = null;

  document.addEventListener("DOMContentLoaded", function () {
    const btn = document.getElementById("btnParametrosGlosario");
    if (!btn) return; // el rol no tiene permiso de ver los parámetros
    PERM.w = btn.dataset.w === "1";
    PERM.u = btn.dataset.u === "1";

    modalLista = new bootstrap.Modal(document.getElementById("modalGlosario"));
    modalForm = new bootstrap.Modal(document.getElementById("modalParametro"));
    modalHist = new bootstrap.Modal(document.getElementById("modalHistorialParametro"));

    pintarPestanas();

    btn.addEventListener("click", () => {
      modalLista.show();
      cargar();
    });

    document.getElementById("glosarioTabs").addEventListener("click", (e) => {
      const a = e.target.closest("[data-tab]");
      if (!a) return;
      e.preventDefault();
      tabActiva = a.dataset.tab;
      pintarPestanas();
      pintarTabla();
    });

    document.getElementById("glosarioVerInactivos").addEventListener("change", pintarTabla);

    document.getElementById("glosarioBody").addEventListener("click", (e) => {
      const ed = e.target.closest("[data-editar]");
      if (ed) return abrirForm(Number(ed.dataset.editar));
      const hi = e.target.closest("[data-hist]");
      if (hi) return abrirHistorial(Number(hi.dataset.hist));
      if (e.target.closest("[data-agregar]")) abrirForm(0);
    });

    document.getElementById("formParametro").addEventListener("submit", guardar);

    // Modales encimados: al cerrar el de captura/historial, el de parámetros
    // sigue abierto y el body debe conservar el bloqueo de scroll
    ["modalParametro", "modalHistorialParametro"].forEach((id) =>
      document.getElementById(id).addEventListener("hidden.bs.modal", () => {
        if (document.querySelector(".modal.show")) document.body.classList.add("modal-open");
      }),
    );
  });

  function tab() {
    return TABS.find((t) => t.id === tabActiva);
  }

  function pintarPestanas() {
    document.getElementById("glosarioTabs").innerHTML = TABS.map(
      (t) => `<li class="nav-item">
        <a class="nav-link ${t.id === tabActiva ? "active" : ""}" href="#" data-tab="${t.id}">
          <span class="badge bg-light text-body me-1">${t.pos}</span>${esc(t.titulo)}
        </a></li>`,
    ).join("");
  }

  function cargar() {
    document.getElementById("glosarioBody").innerHTML =
      '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-1"></span> Cargando...</div>';
    return fetch(base_url + "/Inv_captura_vin/getParametros")
      .then((r) => r.json())
      .then((r) => {
        if (!r.success) throw new Error(r.message || "Sin datos");
        datos = r.data;
        pintarTabla();
      })
      .catch(() => {
        document.getElementById("glosarioBody").innerHTML =
          '<div class="alert alert-danger m-3">No se pudieron cargar los parámetros. ¿Ya se corrió la migración 2026-11-30_glosario_vin_parametros.sql?</div>';
      });
  }

  function filasDeTab(t) {
    let filas = (datos[t.datos] || []).filter((r) => (t.filtro ? t.filtro(r) : true));
    if (!document.getElementById("glosarioVerInactivos").checked) filas = filas.filter((r) => +r.estado === 1);
    return filas;
  }

  function pintarTabla() {
    if (!datos) return;
    const t = tab();
    const filas = filasDeTab(t);
    const cols = t.columnas.length + 3;

    // Avisos de huecos en reglas
    let avisos = [];
    if (t.mediciones) t.mediciones.forEach((m) => (avisos = avisos.concat((datos.avisos_reglas[m] || []).map((a) => (t.mediciones.length > 1 ? `${MEDICION_TXT[m]}: ${a}` : a)))));

    const ayuda = t.cat === "REGLA"
      ? `<p class="text-muted fs-12 mb-2"><i class="ri-information-line align-bottom"></i> El sistema toma el carácter de la regla <b>activa</b> cuyo rango contiene el valor. Los rangos activos no pueden encimarse.</p>`
      : `<p class="text-muted fs-12 mb-2"><i class="ri-information-line align-bottom"></i> Un valor inactivo ya no se puede elegir en capturas nuevas; los modelos NIV que ya lo usan conservan su VIN base.</p>`;

    let cuerpo = "";
    let grupo = null;
    filas.forEach((r) => {
      if (t.agrupar && t.agrupar(r) !== grupo) {
        grupo = t.agrupar(r);
        cuerpo += `<tr class="table-light"><td colspan="${cols}" class="fw-semibold fs-12 text-uppercase">${esc(grupo)}</td></tr>`;
      }
      const inactivo = +r.estado !== 1;
      const usos = +r.modelos_usan > 0 ? `<span class="badge bg-light text-body" title="Modelos NIV que lo usan">${r.modelos_usan} modelo(s)</span>` : "";
      cuerpo += `<tr class="${inactivo ? "opacity-50" : ""}">
          ${t.columnas.map((c) => `<td>${c.v(r)}</td>`).join("")}
          <td>${inactivo ? '<span class="badge bg-danger-subtle text-danger">Inactivo</span>' : '<span class="badge bg-success-subtle text-success">Activo</span>'} ${usos}</td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-soft-dark" data-hist="${r.id}" title="Historial"><i class="ri-history-line align-bottom"></i></button>
            ${PERM.u ? `<button type="button" class="btn btn-sm btn-soft-primary" data-editar="${r.id}" title="Editar"><i class="ri-pencil-line align-bottom"></i></button>` : ""}
          </td>
        </tr>`;
    });
    if (!filas.length) cuerpo = `<tr><td colspan="${cols}" class="text-center text-muted py-4">Sin registros</td></tr>`;

    document.getElementById("glosarioBody").innerHTML = `
      <div class="d-flex align-items-center gap-2 mb-2">
        <h6 class="mb-0 flex-grow-1">Posición ${t.pos} · ${esc(t.titulo)}</h6>
        ${PERM.w ? '<button type="button" class="btn btn-sm btn-success" data-agregar="1"><i class="ri-add-line align-bottom me-1"></i>Agregar</button>' : '<span class="badge bg-light text-muted">Solo consulta</span>'}
      </div>
      ${ayuda}
      ${avisos.length ? `<div class="alert alert-warning py-2 fs-13"><i class="ri-error-warning-line align-bottom me-1"></i>${avisos.map(esc).join("<br>")}</div>` : ""}
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light"><tr>
            ${t.columnas.map((c) => `<th>${c.t}</th>`).join("")}<th>Estado</th><th></th>
          </tr></thead>
          <tbody>${cuerpo}</tbody>
        </table>
      </div>`;
  }

  /* ----------------------------- formulario ----------------------------- */

  function abrirForm(id) {
    const t = tab();
    const r = id ? (datos[t.datos] || []).find((x) => +x.id === id) : null;
    const form = document.getElementById("formParametro");
    form.dataset.cat = t.cat;
    document.getElementById("parametroTitulo").textContent = `${r ? "Editar" : "Agregar"} · Posición ${t.pos} · ${t.titulo}`;

    const usado = r && +r.modelos_usan > 0;
    const html = t.campos
      .map((c) => {
        let v = r ? r[c.name] : c.fijo ?? c.def ?? (c.type === "estado" ? 1 : "");
        if (v === null || v === undefined) v = "";
        const col = c.col || (c.type === "check" ? 6 : 6);
        const bloqueado = usado && (c.name === t.codigo || (t.cat === "TIPO_VEHICULO" && c.name === "medicion_pos8"));
        const req = c.req ? "required" : "";
        const dis = bloqueado || c.fijo ? "disabled" : "";
        let input = "";
        switch (c.type) {
          case "check":
            return `<div class="col-md-${col} d-flex align-items-end"><div class="form-check mb-2">
                <input type="hidden" name="${c.name}" value="0">
                <input class="form-check-input" type="checkbox" name="${c.name}" id="p_${c.name}" value="1" ${+v === 1 ? "checked" : ""}>
                <label class="form-check-label" for="p_${c.name}">${esc(c.label)}</label></div></div>`;
          case "select":
            input = `<select class="form-select" name="${c.name}" ${req} ${dis}><option value="">Seleccionar</option>${c
              .opciones(datos.opciones)
              .map(([val, txt]) => `<option value="${esc(val)}" ${String(val) === String(v) ? "selected" : ""}>${esc(txt)}</option>`)
              .join("")}</select>`;
            break;
          case "estatus":
            input = `<select class="form-select" name="${c.name}"><option value="">Sin estatus</option>${datos.opciones.estatus_repuve
              .map((e) => `<option value="${e}" ${e === v ? "selected" : ""}>${ESTATUS_TXT[e] || e}</option>`)
              .join("")}</select>`;
            break;
          case "estado":
            input = `<select class="form-select" name="${c.name}"><option value="1" ${+v === 1 ? "selected" : ""}>Activo</option><option value="0" ${+v !== 1 ? "selected" : ""}>Inactivo</option></select>`;
            break;
          case "char":
            input = `<input type="text" class="form-control text-uppercase gl-code-input" name="${c.name}" maxlength="1" value="${esc(v)}" ${req} ${dis}>`;
            break;
          case "number":
            input = `<input type="number" class="form-control" name="${c.name}" step="${c.step || "any"}" value="${esc(v)}" ${req}>`;
            break;
          default:
            input = `<input type="text" class="form-control ${c.upper ? "text-uppercase" : ""}" name="${c.name}" maxlength="${c.maxlength || 255}" value="${esc(v)}" ${req} ${dis}>`;
        }
        // Un campo deshabilitado no se envía: se manda su valor en un hidden
        const oculto = dis ? `<input type="hidden" name="${c.name}" value="${esc(v)}">` : "";
        const ayuda = bloqueado
          ? `<small class="text-warning"><i class="ri-lock-line align-bottom"></i> Lo usan ${r.modelos_usan} modelo(s) NIV: no se puede cambiar.</small>`
          : c.help ? `<small class="text-muted">${esc(c.help)}</small>` : "";
        return `<div class="col-md-${col}"><label class="form-label">${esc(c.label)}${c.req ? ' <span class="text-danger">*</span>' : ""}</label>${input}${oculto}${ayuda}</div>`;
      })
      .join("");

    form.querySelector(".gl-campos").innerHTML =
      `<input type="hidden" name="catalogo" value="${t.cat}"><input type="hidden" name="id" value="${r ? r.id : ""}">` + html;
    modalForm.show();
  }

  function guardar(e) {
    e.preventDefault();
    const form = e.currentTarget;
    const fd = new FormData(form);
    // Checkbox marcado: el hidden "0" y el "1" llegan juntos; nos quedamos con el último
    ["min_inclusivo", "max_inclusivo"].forEach((k) => {
      const v = fd.getAll(k);
      if (v.length) fd.set(k, v[v.length - 1]);
    });

    const btn = form.querySelector("[type=submit]");
    const txt = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';

    fetch(base_url + "/Inv_captura_vin/guardarParametro", { method: "POST", body: fd })
      .then((r) => r.json())
      .then((r) => {
        if (!r.success) {
          Swal.fire({ icon: "error", title: "No se guardó", text: r.message || "Error" });
          return;
        }
        modalForm.hide();
        const avisos = (r.data && r.data.avisos) || [];
        Swal.fire({
          icon: avisos.length ? "warning" : "success",
          title: r.message,
          html: avisos.length ? avisos.map(esc).join("<br>") : "",
          timer: avisos.length ? undefined : 1500,
          showConfirmButton: !!avisos.length,
        });
        cargar();
        document.dispatchEvent(new CustomEvent("glosario:actualizado"));
      })
      .catch(() => Swal.fire({ icon: "error", title: "Error", text: "Ocurrió un error al guardar" }))
      .finally(() => {
        btn.disabled = false;
        btn.innerHTML = txt;
      });
  }

  /* ------------------------------ historial ----------------------------- */

  function abrirHistorial(id) {
    const t = tab();
    const r = (datos[t.datos] || []).find((x) => +x.id === id);
    document.getElementById("historialParametroTitulo").textContent =
      `Posición ${t.pos} · ${t.titulo} · ${r ? r[t.codigo] : ""}`;
    const body = document.getElementById("historialParametroBody");
    body.innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm"></span></div>';
    modalHist.show();

    fetch(`${base_url}/Inv_captura_vin/getHistorialParametro?catalogo=${encodeURIComponent(t.cat)}&id=${id}`)
      .then((x) => x.json())
      .then((x) => {
        const items = x.success ? x.data : [];
        if (!items.length) {
          body.innerHTML = '<div class="text-center text-muted py-4">Sin cambios registrados (los valores cargados por la migración no tienen historial).</div>';
          return;
        }
        body.innerHTML = `<ul class="hist-list">${items
          .map(
            (h) => `<li class="hist-item">
              <div class="fs-12 text-muted">${esc(h.fecha)} · ${esc(h.usuario || "Sistema")}</div>
              <div class="fw-medium">${h.accion === "ALTA" ? "Alta" : esc(h.campo)}</div>
              <div class="hist-cambio">${
                h.accion === "ALTA" ? esc(h.valor_nuevo) : `<del>${esc(h.valor_anterior ?? "—")}</del> → <ins>${esc(h.valor_nuevo ?? "—")}</ins>`
              }</div></li>`,
          )
          .join("")}</ul>`;
      })
      .catch(() => (body.innerHTML = '<div class="alert alert-danger">No se pudo cargar el historial.</div>'));
  }
})();
