/* =====================================================================
 * Glosario NIV (Inv_captura_vin)
 * Captura del modelo NIV base: posiciones 1-8, 10 y 11.
 * La posición 9 (verificador) y 12-17 (consecutivo) se calculan en
 * Inv_series al generar los VIN. El vin_base se guarda con "-" en la
 * posición 9 (ej. 3LD12B2J-VA): NO cambiar ese formato.
 * ===================================================================== */

// Segmento de cada posición (para colores)
const NIV_SEG = {
  1: "wmi", 2: "wmi", 3: "wmi",
  4: "vds", 5: "vds", 6: "vds", 7: "vds", 8: "vds",
  9: "chk",
  10: "vis", 11: "vis",
};

let modelosNivCache = [];
// Reglas de rango activas (posiciones 5, 7 y 8), de cat_vin_reglas_rango.
// Son las mismas con las que el backend vuelve a calcular al guardar.
let reglasVin = [];

/* ---------------------------------------------------------------------
 * Reglas de cálculo (vista previa). El VIN base que se guarda lo arma
 * el backend (VinBaseCalculadora) con estas mismas reglas.
 * ------------------------------------------------------------------- */

// Qué mide la posición 8 según el tipo de vehículo (cat_vin_tipo_vehiculo.medicion_pos8)
const MEDICION_DISTANCIA = "DISTANCIA_EJES"; // milímetros
const MEDICION_LONGITUD = "LONGITUD_TOTAL"; // metros

function reglaContiene(r, v) {
  if (r.valor_min !== null && r.valor_min !== "") {
    const min = parseFloat(r.valor_min);
    if (+r.min_inclusivo === 1 ? v < min : v <= min) return false;
  }
  if (r.valor_max !== null && r.valor_max !== "") {
    const max = parseFloat(r.valor_max);
    if (+r.max_inclusivo === 1 ? v > max : v >= max) return false;
  }
  return true;
}

// Carácter de la regla activa cuyo rango contiene al valor ("" si no hay)
function caracterPorRegla(medicion, valor) {
  if (valor === "" || valor === null || valor === undefined || isNaN(valor) || !medicion) return "";
  const v = parseFloat(valor);
  if (!(v > 0)) return "";
  const r = reglasVin
    .filter((x) => x.medicion === medicion && +x.estado === 1 && reglaContiene(x, v))
    .sort((a, b) => +a.orden - +b.orden || +a.id_regla - +b.id_regla)[0];
  return r ? String(r.caracter).toUpperCase() : "";
}

/**
 * d = { wmi, tipo, peso, motor, hp, medicion, distancia, anio, planta }
 * Regresa { wmi:"3LD", 4:"1", ... , 11:"A" } con "" donde falte el dato.
 */
function calcularPosiciones(d) {
  return {
    wmi: d.wmi || "",
    4: d.tipo || "",
    5: caracterPorRegla("PESO_BRUTO", d.peso),
    6: d.motor || "",
    7: caracterPorRegla("POTENCIA", d.hp),
    8: caracterPorRegla(d.medicion, d.distancia),
    10: d.anio || "",
    11: d.planta || "",
  };
}

// Mismo formato que siempre: 8 chars + "-" + año + planta
function armarVinBase(p) {
  return (
    (p.wmi || "---") +
    (p[4] || "-") + (p[5] || "-") + (p[6] || "-") + (p[7] || "-") + (p[8] || "-") +
    "-" +
    (p[10] || "-") + (p[11] || "-")
  );
}

function escapeHtml(str) {
  return String(str ?? "").replace(/[&<>"']/g, (c) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
  })[c]);
}

/* =====================================================================
 * Historial del VIN base (wms_vin_historial, modulo = VIN_BASE)
 * ===================================================================== */
function abrirHistorialModelo(id, modelo) {
  const body = document.getElementById("historialModeloBody");
  document.getElementById("historialModeloTitulo").textContent = modelo;
  body.innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-1"></span> Cargando...</div>';
  bootstrap.Modal.getOrCreateInstance(document.getElementById("modalHistorialModelo")).show();

  const CAMPOS = {
    vin_base: "VIN base", modelo: "Modelo", fabricante: "Fabricante", tipo_vehiculo: "Tipo de vehículo",
    peso_bruto_kg: "Peso bruto (kg)", tipo_motor: "Tipo de motor", potencia_hp: "Potencia (HP)",
    distancia_ejes: "Distancia entre ejes", anio: "Año", planta: "Planta", estado: "Estado",
  };
  const ACCIONES = { ALTA: "Alta", MODIFICACION: "Modificación" };

  fetch(base_url + "/Inv_captura_vin/getHistorial?id=" + encodeURIComponent(id))
    .then((res) => res.json())
    .then((res) => {
      const rows = res.success ? res.data : [];
      if (!rows.length) {
        body.innerHTML = '<div class="text-center text-muted py-4"><i class="ri-inbox-line fs-20 d-block mb-1"></i>Sin cambios registrados</div>';
        return;
      }
      body.innerHTML = `<ul class="hist-list">${rows
        .map((h) => {
          const ant = h.valor_anterior;
          const cambio = ant
            ? `<del>${escapeHtml(ant)}</del> <i class="ri-arrow-right-line align-middle text-muted"></i> <ins>${escapeHtml(h.valor_nuevo ?? "—")}</ins>`
            : `<ins>${escapeHtml(h.valor_nuevo ?? "")}</ins>`;
          return `<li class="hist-item">
              <div class="d-flex flex-wrap gap-2 mb-1">
                <span class="fw-semibold fs-13">${escapeHtml(ACCIONES[h.accion] || h.accion)} · ${escapeHtml(CAMPOS[h.campo] || h.campo || "")}</span>
                <span class="ms-auto text-muted fs-12">${escapeHtml(h.fecha)}</span>
              </div>
              <div class="hist-cambio">${cambio}</div>
              ${h.detalle ? `<div class="text-muted fs-12 mt-1">${escapeHtml(h.detalle)}</div>` : ""}
              <div class="text-muted fs-11 mt-1"><i class="ri-user-line align-bottom"></i> ${escapeHtml(h.usuario || "—")}</div>
            </li>`;
        })
        .join("")}</ul>`;
    })
    .catch(() => (body.innerHTML = '<div class="text-danger">No se pudo cargar el historial.</div>'));
}

/* ===================================================================== */

document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("formVinModelo");
  // Permisos del rol (los pone la vista; el backend vuelve a validarlos en store)
  const PUEDE_CREAR = form.dataset.w === "1";
  const PUEDE_EDITAR = form.dataset.u === "1";
  const puedeGuardar = () => (document.getElementById("id").value ? PUEDE_EDITAR : PUEDE_CREAR);
  let vinAnterior = "";
  let vinGuardado = ""; // vin_base guardado del registro que se edita
  let ingDatos = null; // datos de Ingeniería del producto seleccionado

  // Campos que se llenan desde Ingeniería. Si Ingeniería trae el dato, el
  // campo queda bloqueado (solo lectura); si no lo trae, se captura a mano.
  const CAMPOS_ING = ["peso_bruto_kg", "potencia_hp", "distancia_ejes"];

  cargarInicial();
  setModo(false); // aplica "Solo consulta" si el rol no puede crear
  actualizarPreview();

  // Modelo: reflejar su descripción en el campo oculto "modelo"
  document.getElementById("id_inventario").addEventListener("change", function (e) {
    const sel = this.selectedOptions[0];
    document.getElementById("modelo").value = sel ? sel.dataset.descripcion || "" : "";
    if (e.isTrusted) cargarDatosIngenieria(this.value);
  });

  // La clasificación de distancia sale del tipo de vehículo; si cambia, la
  // distancia/longitud de Ingeniería se vuelve a tomar en la unidad que toca
  document.getElementById("id_tipo_vehiculo").addEventListener("change", function () {
    aplicarClasificacionDistancia();
    if (ingDatos) ponerDistanciaIngenieria();
    actualizarPreview();
  });

  form.querySelectorAll("select, input").forEach((el) => {
    el.addEventListener("change", actualizarPreview);
    el.addEventListener("input", actualizarPreview);
  });

  document.getElementById("btnCancelar").addEventListener("click", limpiarFormulario);

  document.getElementById("buscarModelo").addEventListener("input", function () {
    renderTabla(this.value);
  });

  // Editar desde la tabla (delegado)
  document.getElementById("tablaVin").addEventListener("click", function (e) {
    const btnHist = e.target.closest("[data-historial]");
    if (btnHist) {
      const item = modelosNivCache.find((m) => String(m.id_cat_modelo_vin) === btnHist.dataset.historial);
      abrirHistorialModelo(btnHist.dataset.historial, item ? item.modelo : "");
      return;
    }
    const btn = e.target.closest("[data-editar]");
    if (!btn) return;
    const item = modelosNivCache.find((m) => String(m.id_cat_modelo_vin) === btn.dataset.editar);
    if (item) editarRegistro(item);
  });

  /* ------------------------- catálogos ------------------------------ */

  function llenarSelect(id, data, mapear) {
    const select = document.getElementById(id);
    const previo = select.value; // al recargar (cambio de parámetros) se conserva lo elegido
    // Defensa contra doble carga: deja solo "Seleccionar"
    select.length = 1;
    (data || []).forEach((item) => {
      const o = mapear(item);
      const option = document.createElement("option");
      option.value = o.value;
      option.textContent = o.text;
      Object.entries(o.data || {}).forEach(([k, v]) => (option.dataset[k] = v ?? ""));
      select.appendChild(option);
    });
    if (previo && [...select.options].some((o) => o.value === previo)) select.value = previo;
  }

  // Catálogos + listado en una sola llamada al abrir la pantalla
  function cargarInicial() {
    mostrarCargandoTabla();
    fetch(base_url + "/Inv_captura_vin/getInicial")
      .then((res) => res.json())
      .then((res) => {
        const d = res.success ? res.data : {};
        reglasVin = d.reglas || [];
        llenarCatalogos(d);
        aplicarClasificacionDistancia();
        modelosNivCache = d.modelos || [];
        document.getElementById("totalModelos").textContent = modelosNivCache.length;
        renderTabla(document.getElementById("buscarModelo").value);
        actualizarPreview();
      })
      .catch((error) => {
        console.error(error);
        document.getElementById("tablaVin").innerHTML =
          '<tr><td colspan="6" class="text-center text-danger py-4">No se pudo cargar la información.</td></tr>';
      });
  }

  function llenarCatalogos(d) {
    llenarSelect("id_inventario", d.productos, (i) => ({
      value: i.idinventario,
      text: `${i.descripcion} (${i.cve_articulo})`,
      data: { descripcion: i.descripcion },
    }));

    llenarSelect("id_fabricante", d.fabricantes, (i) => ({
      value: i.id_fabricante,
      text: `${i.fabricante} (${i.wmi})`,
      data: { codigo: i.wmi, nombre: i.fabricante },
    }));

    llenarSelect("id_tipo_vehiculo", d.tipos_vehiculo, (i) => ({
      value: i.id_tipo_vehiculo,
      text: textoOpcion(i.caracter, i.descripcion, i.estatus_repuve),
      data: { codigo: i.caracter, categoria: i.categoria, medicion: i.medicion_pos8 },
    }));

    llenarSelect("id_tipo_motor", d.tipos_motor, (i) => ({
      value: i.id_tipo_motor,
      text: textoOpcion(i.caracter, i.descripcion, i.estatus_repuve),
      data: { codigo: i.caracter },
    }));

    llenarSelect("id_planta", d.plantas, (i) => ({
      value: i.id_planta,
      text: textoOpcion(i.caracter, i.planta, i.estatus_repuve),
      data: { codigo: i.caracter },
    }));

    llenarSelect("anio", d.anios, (a) => ({
      value: a.id_cat_anio_vin,
      text: `${a.anio} (${a.codigo})`,
      data: { codigo: a.codigo },
    }));
  }

  // "C · Pick Up" (+ "· Propuesta" si REPUVE aún no lo registra)
  function textoOpcion(caracter, descripcion, estatus) {
    return `${caracter} · ${descripcion}` + (estatus === "PROPUESTA" ? " · Propuesta" : "");
  }

  // Al guardar parámetros del glosario se recargan catálogos y reglas
  document.addEventListener("glosario:actualizado", cargarInicial);

  /* -------------------- datos desde Ingeniería --------------------- */

  function marcarIngenieria(id, si) {
    // Bloqueo: input en solo lectura; select sin interacción (un select
    // deshabilitado no se envía en el formulario, por eso no se usa disabled)
    const el = document.getElementById(id);
    if (el) {
      if (el.tagName === "SELECT") {
        el.classList.toggle("ing-lock", si);
        el.tabIndex = si ? -1 : 0;
      } else {
        el.readOnly = si;
        el.classList.toggle("ing-lock", si);
      }
    }
    const label = document.querySelector(`label[for="${id}"]`);
    const cont = label ? label.closest(".niv-field-label") : null;
    if (!cont) return;
    let tag = cont.querySelector(".ing-tag");
    if (si && !tag) {
      tag = document.createElement("span");
      tag.className = "ing-tag badge bg-primary-subtle text-primary ms-auto me-1";
      tag.title = "Dato tomado de Ingeniería (no editable aquí: se corrige en Ingeniería)";
      tag.innerHTML = '<i class="ri-flask-line align-bottom"></i> Ingeniería';
      label.after(tag);
    } else if (!si && tag) {
      tag.remove();
    }
  }

  // Tipo de vehículo (pos. 4) y tipo de motor (pos. 6) no se eligen aquí:
  // vienen de la configuración de Ingeniería del producto. Sin ellos no se
  // puede guardar.
  const DESDE_ING = {
    id_tipo_vehiculo: { help: "help_tipo_vehiculo", nombre: "tipo de vehículo" },
    id_tipo_motor: { help: "help_tipo_motor", nombre: "tipo de motor / combustible" },
  };

  function ponerDesdeIngenieria(campo, id) {
    const sel = document.getElementById(campo);
    sel.value = id && [...sel.options].some((o) => o.value === String(id)) ? String(id) : "";
    const help = document.getElementById(DESDE_ING[campo].help);
    if (!document.getElementById("id_inventario").value) {
      help.className = "text-muted";
      help.innerHTML = '<i class="ri-flask-line align-bottom"></i> Se toma de Ingeniería al elegir el modelo';
    } else if (!sel.value) {
      help.className = "text-danger";
      help.innerHTML = `<i class="ri-error-warning-line align-bottom"></i> Sin ${DESDE_ING[campo].nombre} en Ingeniería: asígnelo en Ingeniería › Configuraciones`;
    } else {
      help.className = "text-muted";
      help.innerHTML = '<i class="ri-flask-line align-bottom"></i> Tomado de Ingeniería';
    }
    if (campo === "id_tipo_vehiculo") {
      aplicarClasificacionDistancia();
      if (ingDatos) ponerDistanciaIngenieria();
    }
    actualizarPreview();
  }

  function limpiarIngenieria() {
    ingDatos = null;
    ponerDesdeIngenieria("id_tipo_vehiculo", null);
    ponerDesdeIngenieria("id_tipo_motor", null);
    CAMPOS_ING.forEach((id) => marcarIngenieria(id, false));
    const box = document.getElementById("ingResumen");
    box.className = "d-none";
    box.innerHTML = "";
  }

  // Automóvil: distancia entre ejes en mm · Camión/autobús: longitud total en m
  function ponerDistanciaIngenieria() {
    const clasif = document.getElementById("tipo_distancia").value;
    const input = document.getElementById("distancia_ejes");
    if (!ingDatos || !clasif) {
      marcarIngenieria("distancia_ejes", false);
      return { ok: false, etiqueta: "" };
    }
    let valor = null;
    let etiqueta = "distancia entre ejes";
    if (clasif === MEDICION_DISTANCIA) {
      valor = ingDatos.distancia_ejes_mm;
    } else {
      etiqueta = "longitud total";
      valor = ingDatos.largo_total_mm ? Math.round(ingDatos.largo_total_mm / 10) / 100 : null;
    }
    if (valor === null || valor === undefined || valor === "") {
      marcarIngenieria("distancia_ejes", false);
      return { ok: false, etiqueta };
    }
    input.value = valor;
    marcarIngenieria("distancia_ejes", true);
    return { ok: true, etiqueta };
  }

  function cargarDatosIngenieria(idInventario) {
    limpiarIngenieria();
    if (!idInventario) return;

    const box = document.getElementById("ingResumen");
    box.className = "alert alert-light border mt-3 mb-0 py-2 fs-13";
    box.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Consultando Ingeniería...';

    fetch(base_url + "/Inv_captura_vin/getDatosIngenieria?id_inventario=" + encodeURIComponent(idInventario))
      .then((res) => res.json())
      .then((res) => {
        const d = res.success ? res.data : null;

        if (!d || !d.encontrado) {
          box.className = "alert alert-warning mt-3 mb-0 py-2 fs-13";
          box.innerHTML = '<i class="ri-error-warning-line align-bottom me-1"></i> Este producto no tiene configuración en Ingeniería. Capture los datos manualmente.';
          return;
        }

        ingDatos = d;
        const llenados = [];
        const faltan = [];

        const poner = (id, valor, etiqueta) => {
          if (valor === null || valor === undefined || valor === "") {
            faltan.push(etiqueta);
            return;
          }
          document.getElementById(id).value = valor;
          marcarIngenieria(id, true);
          llenados.push(etiqueta);
        };

        // Tipo de vehículo (pos. 4) y tipo de motor (pos. 6): siempre de Ingeniería
        ponerDesdeIngenieria("id_tipo_vehiculo", d.id_tipo_vehiculo);
        if (d.id_tipo_vehiculo) llenados.push("tipo de vehículo");
        else faltan.push("tipo de vehículo");
        ponerDesdeIngenieria("id_tipo_motor", d.id_tipo_motor);
        if (d.id_tipo_motor) llenados.push("tipo de motor");
        else faltan.push("tipo de motor");

        poner("peso_bruto_kg", d.peso_bruto_kg, "peso bruto");
        poner("potencia_hp", d.potencia_hp, "potencia");
        // Distancia entre ejes (automóvil, mm) o longitud total (camión/autobús, m)
        const dist = ponerDistanciaIngenieria();
        if (dist.ok) llenados.push(dist.etiqueta);
        else if (dist.etiqueta) faltan.push(dist.etiqueta);

        actualizarPreview();

        const estadoBadge = d.configuracion.estado === "AUTORIZADO"
          ? '<span class="badge bg-success-subtle text-success">AUTORIZADO</span>'
          : `<span class="badge bg-warning-subtle text-warning">${escapeHtml(d.configuracion.estado)}</span>`;

        const motorTxt = d.configuracion.motor ? ` · Motor ${escapeHtml(d.configuracion.motor)}` : "";
        const combTxt = d.combustible ? ` · Combustible <b>${escapeHtml(d.combustible)}</b>` : "";

        box.className = "alert alert-primary bg-primary-subtle border-0 mt-3 mb-0 py-2 fs-13";
        box.innerHTML = `
          <div class="d-flex flex-wrap align-items-center gap-2">
            <i class="ri-flask-line fs-16"></i>
            <span>Ingeniería: <b>${escapeHtml(d.configuracion.nombre)}</b>${motorTxt}${combTxt}</span>
            ${estadoBadge}
          </div>
          <div class="mt-1">
            ${llenados.length ? `<i class="ri-check-line text-success"></i> Se llenó: ${llenados.join(", ")}.` : ""}
            ${faltan.length ? ` <span class="text-muted">Sin dato en Ingeniería: ${faltan.join(", ")}.</span>` : ""}
          </div>`;
      })
      .catch(() => {
        box.className = "alert alert-warning mt-3 mb-0 py-2 fs-13";
        box.innerHTML = '<i class="ri-error-warning-line align-bottom me-1"></i> No se pudieron consultar los datos de Ingeniería.';
      });
  }

  /* --------------------- distancia según tipo ---------------------- */

  function aplicarClasificacionDistancia() {
    const sel = document.getElementById("id_tipo_vehiculo").selectedOptions[0];
    const clasif = sel && sel.value ? sel.dataset.medicion || "" : "";

    const input = document.getElementById("distancia_ejes");
    const label = document.getElementById("label_distancia");
    const unidad = document.getElementById("unidad_distancia");
    const help = document.getElementById("help_distancia");

    document.getElementById("tipo_distancia").value = clasif;
    input.disabled = !clasif;

    if (clasif === MEDICION_DISTANCIA) {
      label.textContent = "Distancia entre ejes";
      unidad.textContent = "mm";
      input.placeholder = "Ej. 4500";
      input.step = "1";
      help.innerHTML = '<i class="ri-information-line align-bottom"></i> Este tipo de vehículo usa distancia entre ejes: capturar en milímetros';
    } else if (clasif === MEDICION_LONGITUD) {
      label.textContent = "Longitud total";
      unidad.textContent = "m";
      input.placeholder = "Ej. 12.5";
      input.step = "0.01";
      help.innerHTML = '<i class="ri-information-line align-bottom"></i> Este tipo de vehículo usa longitud total: capturar en metros';
    } else {
      label.textContent = "Distancia entre ejes";
      unidad.textContent = "—";
      input.placeholder = "";
      help.innerHTML = '<i class="ri-information-line align-bottom"></i> Seleccione primero el tipo de vehículo';
    }

  }

  /* ------------------------- vista previa -------------------------- */

  function codigo(id) {
    const o = document.getElementById(id).selectedOptions[0];
    return o && o.value ? o.dataset.codigo || "" : "";
  }

  function leerFormulario() {
    return {
      wmi: codigo("id_fabricante"),
      tipo: codigo("id_tipo_vehiculo"),
      peso: document.getElementById("peso_bruto_kg").value,
      motor: codigo("id_tipo_motor"),
      hp: document.getElementById("potencia_hp").value,
      medicion: document.getElementById("tipo_distancia").value,
      distancia: document.getElementById("distancia_ejes").value,
      anio: codigo("anio"),
      planta: codigo("id_planta"),
    };
  }

  function actualizarPreview() {
    const p = calcularPosiciones(leerFormulario());
    const vin = armarVinBase(p);

    document.getElementById("vinPreview").textContent = vin;
    document.getElementById("vin_base").value = vin;

    renderAnatomia(vin, vinAnterior);
    vinAnterior = vin;

    // chips en las etiquetas
    document.querySelectorAll(".pos-chip[data-pos]").forEach((chip) => {
      const key = chip.dataset.pos;
      const val = p[key];
      chip.querySelector(".v").textContent = val || (key === "wmi" ? "---" : "-");
      chip.classList.toggle("is-empty", !val);
    });

    // checklist + progreso
    const productoOk = !!document.getElementById("id_inventario").value;
    const items = [
      { pos: "—", label: "Producto", ok: productoOk, val: "" },
      { pos: "1–3", label: "Fabricante", ok: !!p.wmi, val: p.wmi },
      { pos: "4", label: "Tipo de vehículo", ok: !!p[4], val: p[4] },
      { pos: "5", label: "Peso bruto", ok: !!p[5], val: p[5] },
      { pos: "6", label: "Tipo de motor", ok: !!p[6], val: p[6] },
      { pos: "7", label: "Potencia", ok: !!p[7], val: p[7] },
      { pos: "8", label: "Distancia / longitud", ok: !!p[8], val: p[8] },
      { pos: "10", label: "Año modelo", ok: !!p[10], val: p[10] },
      { pos: "11", label: "Planta", ok: !!p[11], val: p[11] },
    ];

    document.getElementById("nivChecklist").innerHTML = items
      .map(
        (i) => `<li>
          <i class="${i.ok ? "ri-checkbox-circle-fill ok" : "ri-checkbox-blank-circle-line pending"} fs-16"></i>
          <span class="pos">${i.pos}</span>
          <span>${i.label}</span>
          <span class="val">${escapeHtml(i.val || "")}</span>
        </li>`,
      )
      .join("");

    const completos = items.filter((i) => i.ok).length;
    document.getElementById("nivProgreso").style.width = (completos / items.length) * 100 + "%";
    document.getElementById("nivProgresoTxt").textContent = `${completos} de ${items.length}`;
    document.getElementById("btnGuardar").disabled = completos !== items.length || !puedeGuardar();
  }

  function renderAnatomia(vin, anterior) {
    let html = "";
    for (let i = 1; i <= 17; i++) {
      if (i === 4 || i === 10 || i === 12) html += '<span class="niv-gap"></span>';

      if (i >= 12) {
        html += `<div class="niv-cell seg-sec is-tail"><span class="ch">#</span><span class="ix">${i}</span></div>`;
        continue;
      }

      const ch = vin[i - 1];
      const vacio = i === 9 || ch === "-";
      const cambio = anterior && anterior[i - 1] !== ch && !vacio;
      const mostrar = i === 9 ? "?" : vacio ? "" : ch;

      html += `<div class="niv-cell seg-${NIV_SEG[i]}${i !== 9 && vacio ? " is-empty" : ""}${cambio ? " is-flash" : ""}">
                 <span class="ch">${escapeHtml(mostrar)}</span><span class="ix">${i}</span>
               </div>`;
    }
    const cont = document.getElementById("nivAnatomy");
    cont.innerHTML = html;
    setTimeout(() => cont.querySelectorAll(".is-flash").forEach((c) => c.classList.remove("is-flash")), 250);
  }

  /* ---------------------------- guardar ---------------------------- */

  form.addEventListener("submit", function (e) {
    e.preventDefault();

    if (!puedeGuardar()) {
      Swal.fire({ icon: "error", title: "Sin permiso", text: document.getElementById("id").value
        ? "No tiene permiso para editar modelos NIV."
        : "No tiene permiso para crear modelos NIV." });
      return;
    }

    // Al editar, si el VIN base que se va a guardar no es el que ya tiene el
    // registro, se confirma: los VIN ya generados se quedan con el anterior.
    const vinNuevo = document.getElementById("vin_base").value;
    if (document.getElementById("id").value && vinGuardado && vinNuevo !== vinGuardado) {
      Swal.fire({
        icon: "warning",
        title: "Los datos arman otro VIN base",
        html: `Guardado (el que usa el generador): <b>${escapeHtml(vinGuardado)}</b><br>` +
              `Con los datos actuales: <b>${escapeHtml(vinNuevo)}</b><br><br>` +
              `Si lo conserva, los próximos VIN siguen saliendo con <b>${escapeHtml(vinGuardado)}</b>.`,
        showCancelButton: true,
        showDenyButton: true,
        confirmButtonText: "Conservar VIN base guardado",
        denyButtonText: "Cambiar al nuevo",
        cancelButtonText: "Cancelar",
      }).then((r) => {
        if (r.isConfirmed) {
          document.getElementById("vin_base").value = vinGuardado;
          guardar();
        } else if (r.isDenied) {
          guardar();
        }
      });
      return;
    }
    guardar();
  });

  function guardar() {
    const btn = document.getElementById("btnGuardar");
    const textoBtn = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';

    fetch(base_url + "/Inv_captura_vin/store", { method: "POST", body: new FormData(form) })
      .then((res) => res.json())
      .then((res) => {
        if (res.success) {
          const vinOk = res.data && res.data.vin_base ? ` · VIN base ${res.data.vin_base}` : "";
          Swal.fire({ icon: "success", title: "Correcto", text: res.message + vinOk, timer: 2200, showConfirmButton: false });
          limpiarFormulario();
          cargarTabla();
        } else {
          Swal.fire({ icon: "error", title: "Error", text: res.message || res.msg });
          btn.innerHTML = textoBtn;
          actualizarPreview();
        }
      })
      .catch((error) => {
        console.error(error);
        Swal.fire({ icon: "error", title: "Error", text: "Ocurrió un error al guardar" });
        btn.innerHTML = textoBtn;
        actualizarPreview();
      });
  }

  /* ------------------------- modo edición -------------------------- */

  function setModo(editando) {
    const btn = document.getElementById("btnGuardar");
    const badge = document.getElementById("modoBadge");

    btn.classList.toggle("btn-success", !editando);
    btn.classList.toggle("btn-warning", editando);
    btn.innerHTML = editando
      ? '<i class="ri-refresh-line align-bottom me-1"></i> Actualizar modelo NIV'
      : '<i class="ri-save-3-line align-bottom me-1"></i> Guardar modelo NIV';

    badge.className = editando ? "badge bg-warning-subtle text-warning fs-12" : "badge bg-success-subtle text-success fs-12";
    badge.innerHTML = editando
      ? '<i class="ri-edit-line align-bottom"></i> Editando'
      : '<i class="ri-add-line align-bottom"></i> Nuevo';

    document.getElementById("btnCancelar").classList.toggle("d-none", !editando);

    // Sin permiso para crear: el formulario queda en solo consulta
    if (!editando && !PUEDE_CREAR) {
      badge.className = "badge bg-secondary-subtle text-secondary fs-12";
      badge.innerHTML = '<i class="ri-lock-line align-bottom"></i> Solo consulta';
      btn.innerHTML = '<i class="ri-lock-line align-bottom me-1"></i> Sin permiso para crear';
    }
  }

  function limpiarFormulario() {
    vinGuardado = "";
    form.reset();
    // los hidden no se limpian con reset()
    ["id", "modelo", "vin_base", "tipo_distancia"].forEach((id) => (document.getElementById(id).value = ""));
    limpiarIngenieria();
    aplicarClasificacionDistancia();
    setModo(false);
    marcarFilaEditando(null);
    actualizarPreview();
  }

  function marcarFilaEditando(id) {
    document.querySelectorAll("#tablaVin tr").forEach((tr) => {
      tr.classList.toggle("is-editing", id !== null && tr.dataset.id === String(id));
    });
  }

  function editarRegistro(item) {
    if (!PUEDE_EDITAR) return;
    setModo(true);
    limpiarIngenieria();

    document.getElementById("id").value = item.id_cat_modelo_vin;
    vinGuardado = item.vin_base || "";
    document.getElementById("id_inventario").value = item.id_inventario ?? "";
    document.getElementById("modelo").value = item.modelo;
    document.getElementById("estado").value = item.estado;
    document.getElementById("id_fabricante").value = item.id_fabricante;
    // El tipo de vehículo se toma de Ingeniería (cargarDatosIngenieria, abajo)
    document.getElementById("id_tipo_vehiculo").value = item.id_tipo_vehiculo;
    document.getElementById("peso_bruto_kg").value = item.peso_bruto_kg;
    document.getElementById("id_tipo_motor").value = item.id_tipo_motor;
    document.getElementById("potencia_hp").value = item.potencia_hp;
    document.getElementById("anio").value = item.id_cat_anio_vin;
    document.getElementById("id_planta").value = item.id_planta;

    aplicarClasificacionDistancia();
    document.getElementById("distancia_ejes").value = item.distancia_ejes;

    actualizarPreview();
    marcarFilaEditando(item.id_cat_modelo_vin);

    // Los datos técnicos se toman siempre de Ingeniería
    if (item.id_inventario) cargarDatosIngenieria(item.id_inventario);

    if (!item.id_inventario) {
      Swal.fire({
        icon: "info",
        title: "Asigne el producto",
        text: "Este modelo NIV no está ligado a un producto de inventario. Selecciónelo antes de actualizar.",
      });
    }

    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  /* ----------------------------- tabla ----------------------------- */

  function mostrarCargandoTabla() {
    document.getElementById("tablaVin").innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">
        <span class="spinner-border spinner-border-sm me-1"></span> Cargando...</td></tr>`;
  }

  // Recarga solo el listado (después de guardar)
  function cargarTabla() {
    mostrarCargandoTabla();

    fetch(base_url + "/Inv_captura_vin/getModelosVin")
      .then((res) => res.json())
      .then((res) => {
        modelosNivCache = res.success ? res.data : [];
        document.getElementById("totalModelos").textContent = modelosNivCache.length;
        renderTabla(document.getElementById("buscarModelo").value);
      });
  }

  // VIN base que arman los datos del modelo con las reglas vigentes (lo calcula el backend)
  function vinDeItem(item) {
    return item.vin_calculado || "";
  }

  function chipVin(vin) {
    return `<span class="niv-chip">
        <span class="seg-wmi">${escapeHtml(vin.substring(0, 3))}</span><span class="seg-vds">${escapeHtml(vin.substring(3, 8))}</span><span class="seg-chk">${escapeHtml(vin.substring(8, 9))}</span><span class="seg-vis">${escapeHtml(vin.substring(9, 11))}</span>
      </span>`;
  }

  function renderTabla(filtro = "") {
    const tbody = document.getElementById("tablaVin");
    const f = filtro.trim().toLowerCase();

    const filas = modelosNivCache
      .map((item) => ({ item, vin: vinDeItem(item) }))
      .filter(({ item, vin }) =>
        !f || [item.modelo, item.cve_articulo, item.vin_base, vin, item.anio, item.planta].some((v) => String(v ?? "").toLowerCase().includes(f)),
      );

    if (filas.length === 0) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">
          <i class="ri-inbox-line fs-20 d-block mb-1"></i>${f ? "Sin coincidencias" : "Sin registros"}</td></tr>`;
      return;
    }

    const idEditando = document.getElementById("id").value;

    tbody.innerHTML = filas
      .map(({ item, vin }) => {
        const activo = item.estado == 2;
        // El chip muestra el VIN base GUARDADO (es el que usa "Generar VIN").
        // Si los datos capturados no arman ese mismo VIN base, se avisa.
        const guardadoOk = /^[A-Z0-9]{8}-[A-Z0-9]{2}$/.test(item.vin_base || "");
        const vinMostrar = guardadoOk ? item.vin_base : vin;
        const avisoDatos = !guardadoOk || vin === item.vin_base
          ? ""
          : /^[A-Z0-9]{8}-[A-Z0-9]{2}$/.test(vin)
            ? `<span class="badge bg-warning-subtle text-warning ms-1" title="Con los datos capturados se arma ${escapeHtml(vin)}">Datos no coinciden</span>`
            : `<span class="badge bg-warning-subtle text-warning ms-1" title="Faltan datos para armar el VIN base (${escapeHtml(vin)})">Datos incompletos</span>`;
        const sinProducto = !item.id_inventario
          ? '<span class="badge bg-danger-subtle text-danger ms-1" title="Sin producto de inventario ligado">Sin producto</span>'
          : "";

        return `<tr data-id="${item.id_cat_modelo_vin}" class="${String(item.id_cat_modelo_vin) === idEditando ? "is-editing" : ""}">
            <td class="ps-3">
              <div class="fw-medium">${escapeHtml(item.modelo)}${sinProducto}${avisoDatos}</div>
              ${item.cve_articulo ? `<div class="mt-1"><span class="sku-chip" title="SKU del producto"><i class="ri-barcode-line align-bottom me-1"></i>${escapeHtml(item.cve_articulo)}</span></div>` : ""}
              <div class="text-muted fs-12">${escapeHtml(item.fabricante)} · ${escapeHtml(item.tipo_vehiculo)} · ${escapeHtml(item.motor)}</div>
            </td>
            <td>${chipVin(vinMostrar)}</td>
            <td>${escapeHtml(item.anio)} <span class="text-muted fs-12">(${escapeHtml(item.codigo_anio)})</span></td>
            <td>${escapeHtml(item.planta)} <span class="text-muted fs-12">(${escapeHtml(item.caracter_planta)})</span></td>
            <td>${
              activo
                ? '<span class="badge bg-success-subtle text-success">Activo</span>'
                : '<span class="badge bg-danger-subtle text-danger">Inactivo</span>'
            }</td>
            <td class="text-end pe-3">
              <button type="button" class="btn btn-sm btn-soft-dark" data-historial="${item.id_cat_modelo_vin}" title="Historial de cambios">
                <i class="ri-history-line align-bottom"></i>
              </button>
              ${PUEDE_EDITAR ? `<button type="button" class="btn btn-sm btn-soft-primary" data-editar="${item.id_cat_modelo_vin}" title="Editar">
                <i class="ri-pencil-line align-bottom"></i> Editar
              </button>` : ""}
            </td>
          </tr>`;
      })
      .join("");
  }
});
