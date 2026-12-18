/* ==========================================================
   IMPORTACIONES > RECEPCIÓN DE CONTENEDORES (módulo Imp_contenedores)
   El contenedor se elige de un AVISO DE LLEGADA ya registrado (functions_imp_avisos.js).
   Sin OC. Un contenedor trae CABINA o CHASIS (nunca ambos), con su VIN origen.
   Etapa 1 - Recepción del contenedor (una sola pantalla):
             alta + inspección exterior (sello) + apertura (cómo viene la carga)
   Etapa 2 - Revisión de la cabina o del chasis
   - Detalles leves => bandera ligada al VIN origen (entra igual a su almacén destino)
   - Problema del contenedor completo => no conforme / cuarentena
========================================================== */
(function () {
  "use strict";

  const CT = {
    lista: [],
    grupo: "abierta",
    id: null,
    nuevo: false,
    header: null,
    comp: null, // renglón del componente (cabina o chasis)
    hallazgos: [],
    archivos: [],
    etapa: "recepcion",
    hzEdit: [],
    fotos: { exterior: [], apertura: [], rev: [] }, // { file, url }
    fotoTarget: "exterior",
    catalogos: null,
    dirty: false,
    auto: [],
    vines: [],
    porRecibir: [], // contenedores de avisos de llegada sin recepción
    selloElegido: false, // en un alta nueva, el estado del sello se elige explícitamente
  };

  const SELLO = {
    integro: { t: "Sello íntegro", c: "success" },
    violado: { t: "Sello violado", c: "danger" },
    sin_sello: { t: "Sin sello", c: "warning" },
  };
  const ESTATUS = {
    abierta: { t: "En proceso", c: "warning" },
    cerrada: { t: "Recibido", c: "success" },
    no_conforme: { t: "No conforme", c: "danger" },
  };
  const TIPOS_HZ = {
    golpe_leve: "Golpe leve",
    rayon: "Rayón",
    pieza_faltante: "Pieza faltante",
    pieza_danada: "Pieza dañada",
    otro: "Otro",
  };
  const CARGA = { cabina: "Cabina", chasis: "Chasis" };
  const DE_LA = { cabina: "de la cabina", chasis: "del chasis" };
  const UPLOADS = () => base_url + "/Assets/uploads/recepciones/contenedores/";

  /* ---------- utilidades ---------- */
  const h = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const $ = (id) => document.getElementById(id);
  const chip = (map, key) => {
    const b = map[key] || { t: key || "-", c: "secondary" };
    return `<span class="badge bg-${b.c}-subtle text-${b.c} border border-${b.c}-subtle">${h(b.t)}</span>`;
  };
  const aviso = (icon, title, text) =>
    Swal.fire({ icon, title, text, confirmButtonColor: "#405189", confirmButtonText: "Aceptar" });
  const tostada = (icon, title) =>
    Swal.fire({ toast: true, position: "top-end", icon, title, showConfirmButton: false, timer: 2200, timerProgressBar: true });
  const getJSON = (url) => fetch(url).then((r) => r.json());
  const postForm = (url, fd) => fetch(base_url + url, { method: "POST", body: fd }).then((r) => r.json());
  const abierta = () => CT.nuevo || (CT.header && CT.header.estatus === "abierta");
  const aperturaLista = () => !!(CT.header && CT.header.apertura_fecha);
  const revisionLista = () => !!(CT.comp && CT.comp.resultado && CT.comp.resultado !== "pendiente");
  const tipoForm = () => (document.querySelector('input[name="tipo_carga"]:checked') || {}).value || "";
  const esVideo = (tipo, nombre) => tipo === "video" || /\.(mp4|mov|m4v|3gp|webm|avi|mkv)$/i.test(nombre || "");

  async function confirmarDescartar(texto) {
    if (!CT.dirty) return true;
    const r = await Swal.fire({
      icon: "warning",
      title: "Cambios sin guardar",
      text: texto || "Hay captura sin guardar. ¿Descartarla?",
      showCancelButton: true,
      confirmButtonText: "Descartar",
      cancelButtonText: "Seguir capturando",
      confirmButtonColor: "#f06548",
    });
    return r.isConfirmed;
  }

  function limpiarFotos(keys = Object.keys(CT.fotos)) {
    keys.forEach((k) => {
      CT.fotos[k].forEach((x) => URL.revokeObjectURL(x.url));
      CT.fotos[k] = [];
    });
  }

  /* ==========================================================
     INICIO
  ========================================================== */
  document.addEventListener("DOMContentLoaded", () => {
    if (!$("tabRecepCont")) return;

    const params = new URLSearchParams(window.location.search);
    const idInicial = parseInt(params.get("contenedor") || "0", 10);
    if (idInicial || params.get("tab") === "recepcion") {
      bootstrap.Tab.getOrCreateInstance($("btnTabRecepCont")).show();
    }
    cargarLista(idInicial || null);

    $("ctBuscar").addEventListener("input", renderLista);
    $("ctBtnRefrescar").addEventListener("click", () => cargarLista(CT.id));
    $("ctBtnNuevo").addEventListener("click", () => nuevoContenedor());
    $("ctBtnCancelarNuevo").addEventListener("click", async () => {
      if (!(await confirmarDescartar())) return;
      CT.dirty = false;
      CT.nuevo = false;
      $("ctPanel").classList.add("d-none");
      $("ctPanelVacio").classList.remove("d-none");
    });

    document.querySelectorAll("#tabRecepCont [data-ct-grupo]").forEach((el) =>
      el.addEventListener("click", () => cambiarGrupo(el.dataset.ctGrupo))
    );
    $("ctLista").addEventListener("click", (e) => {
      const item = e.target.closest("[data-ct-id]");
      if (item) seleccionar(parseInt(item.dataset.ctId, 10));
    });

    // Etapas
    $("ctSteps").addEventListener("click", async (e) => {
      const st = e.target.closest("[data-etapa]");
      if (!st || st.dataset.etapa === CT.etapa) return;
      if (CT.nuevo) return tostada("info", "Primero registra el contenedor");
      if (!(await confirmarDescartar("Hay cambios sin guardar en esta etapa. ¿Descartarlos?"))) return;
      if (CT.dirty) {
        CT.dirty = false;
        await seleccionar(CT.id, true, st.dataset.etapa);
        return;
      }
      cambiarEtapa(st.dataset.etapa);
    });

    // Etapa 1
    const form = $("ctEtapaRecepcion");
    form.addEventListener("input", () => (CT.dirty = true));
    form.addEventListener("change", () => (CT.dirty = true));
    document.querySelectorAll('input[name="tipo_carga"]').forEach((r) => r.addEventListener("change", actualizarTipo));
    $("ctFEstadoSello").addEventListener("change", () => {
      $("ctFSello").disabled = $("ctFEstadoSello").value === "sin_sello" || !abierta();
      pintarSello();
    });
    $("ctFApertura").addEventListener("change", () => {
      $("ctAperturaWrap").classList.toggle("d-none", !$("ctFApertura").checked);
    });
    $("ctBtnEtapa1").addEventListener("click", guardarEtapa1);
    $("ctFAvisoCont").addEventListener("change", aplicarContenedorAviso);
    // Estado del sello con botones grandes
    document.querySelectorAll("#ctEtapaRecepcion [data-sello]").forEach((b) =>
      b.addEventListener("click", () => {
        if (b.disabled) return;
        $("ctFEstadoSello").value = b.dataset.sello;
        CT.selloElegido = true;
        $("ctFEstadoSello").dispatchEvent(new Event("change", { bubbles: true }));
      })
    );
    form.addEventListener("input", renderGuia);
    form.addEventListener("change", renderGuia);
    $("ctFSello").addEventListener("input", compararSello);
    $("ctGuia").addEventListener("click", (e) => {
      const c = e.target.closest("[data-ir]");
      if (!c) return;
      const paso = document.querySelector(`#ctEtapaRecepcion .ct-paso[data-paso="${c.dataset.ir}"]`);
      if (paso) paso.scrollIntoView({ behavior: "smooth", block: "center" });
    });
    initAutoProducto();
    initVinOrigen();

    // Evidencias
    document.querySelectorAll("#tabRecepCont [data-ct-foto]").forEach((b) =>
      b.addEventListener("click", () => {
        CT.fotoTarget = b.dataset.etapaFoto;
        const input = { camara: "ctInputCamara", video: "ctInputVideo", galeria: "ctInputGaleria" }[b.dataset.ctFoto];
        $(input).click();
      })
    );
    ["ctInputCamara", "ctInputVideo", "ctInputGaleria"].forEach((idInput) =>
      $(idInput).addEventListener("change", (e) => {
        Array.from(e.target.files).forEach((file) => {
          if (file.type && !file.type.startsWith("image/") && !file.type.startsWith("video/")) return;
          CT.fotos[CT.fotoTarget].push({ file, url: URL.createObjectURL(file) });
        });
        e.target.value = "";
        CT.dirty = true;
        renderGalerias();
      })
    );
    document.querySelectorAll("#tabRecepCont [data-galeria]").forEach((g) =>
      g.addEventListener("click", (e) => {
        const del = e.target.closest("[data-quitar-foto]");
        if (del) {
          const lista = CT.fotos[g.dataset.galeria];
          const k = parseInt(del.dataset.quitarFoto, 10);
          URL.revokeObjectURL(lista[k].url);
          lista.splice(k, 1);
          renderGalerias();
          return;
        }
        const ft = e.target.closest("[data-src]");
        if (ft) verEvidencia(ft.dataset.src, ft.dataset.video === "1", ft.dataset.titulo);
      })
    );
    $("ctModalFoto").addEventListener("hidden.bs.modal", () => ($("ctModalFotoBody").innerHTML = ""));

    // Revisión
    document.querySelectorAll('input[name="ctResultado"]').forEach((r) =>
      r.addEventListener("change", () => {
        CT.dirty = true;
        if (r.value === "con_detalle" && !CT.hzEdit.length) CT.hzEdit.push({ tipo: "golpe_leve", descripcion: "" });
        renderHallazgos();
      })
    );
    $("ctBtnAgregarHallazgo").addEventListener("click", () => {
      CT.hzEdit.push({ tipo: "golpe_leve", descripcion: "" });
      CT.dirty = true;
      renderHallazgos();
      const inputs = $("ctHallazgos").querySelectorAll("input");
      if (inputs.length) inputs[inputs.length - 1].focus();
    });
    $("ctHallazgos").addEventListener("input", onCambioHallazgo);
    $("ctHallazgos").addEventListener("change", onCambioHallazgo);
    $("ctHallazgos").addEventListener("click", (e) => {
      const q = e.target.closest("[data-quitar-hz]");
      if (!q) return;
      CT.hzEdit.splice(parseInt(q.dataset.quitarHz, 10), 1);
      CT.dirty = true;
      renderHallazgos();
    });
    $("ctRevObs").addEventListener("input", () => (CT.dirty = true));
    $("ctBtnRevision").addEventListener("click", guardarRevision);

    // Final
    $("ctBtnCerrar").addEventListener("click", cerrarRecepcion);
    $("ctBtnNoConforme").addEventListener("click", abrirNoConforme);
    $("ctNCConfirmar").addEventListener("click", enviarNoConforme);

    window.addEventListener("beforeunload", (e) => {
      if (CT.dirty) {
        e.preventDefault();
        e.returnValue = "";
      }
    });
  });

  /* ==========================================================
     LISTADO
  ========================================================== */
  function cargarLista(seleccionarId = null) {
    return getJSON(base_url + "/Imp_contenedores/getContenedores")
      .then((data) => {
        CT.lista = Array.isArray(data) ? data : [];
        renderKpis();
        renderLista();
        if (seleccionarId) return seleccionar(seleccionarId, true);
      })
      .catch(() => {
        $("ctLista").innerHTML = `<div class="rc-empty py-4 text-danger">No se pudo cargar la lista de contenedores.</div>`;
      });
  }

  function cambiarGrupo(grupo) {
    CT.grupo = grupo;
    document
      .querySelectorAll("#tabRecepCont [data-ct-grupo]")
      .forEach((b) => b.classList.toggle("active", b.dataset.ctGrupo === CT.grupo));
    renderLista();
  }

  function renderKpis() {
    const cuenta = (e) => CT.lista.filter((c) => c.estatus === e).length;
    const ab = cuenta("abierta");
    $("ctKpiAbierta").textContent = ab;
    $("ctKpiCerrada").textContent = cuenta("cerrada");
    $("ctKpiNoConforme").textContent = cuenta("no_conforme");
    $("ctKpiBanderas").textContent = CT.lista.filter((c) => parseInt(c.banderas, 10) > 0).length;
    $("ctTabAbierta").textContent = ab;
    $("ctTabCerrada").textContent = cuenta("cerrada");
    $("ctTabNoConforme").textContent = cuenta("no_conforme");
  }

  function renderLista() {
    const q = $("ctBuscar").value.trim().toLowerCase();
    const items = CT.lista.filter((c) => {
      if (CT.grupo === "banderas" ? !(parseInt(c.banderas, 10) > 0) : c.estatus !== CT.grupo) return false;
      if (!q) return true;
      return [c.numero_contenedor, c.vin_origen, c.folio, c.almacen, c.almacen_final, c.tipo_carga, c.embarque]
        .join(" ")
        .toLowerCase()
        .includes(q);
    });

    if (!items.length) {
      const msg = {
        abierta: "No hay contenedores en proceso.",
        cerrada: "No hay contenedores recibidos.",
        no_conforme: "No hay contenedores en no conforme.",
        banderas: "No hay VIN con bandera.",
      }[CT.grupo];
      $("ctLista").innerHTML = `<div class="rc-empty py-5"><i class="ri-ship-line"></i>${msg}</div>`;
      return;
    }

    $("ctLista").innerHTML = items
      .map((c) => {
        const ban = parseInt(c.banderas, 10) || 0;
        const pasoRev = c.revision === "ok" ? "ok" : c.revision === "con_detalle" ? "det" : "";
        return `
      <div class="rc-oc-item ct-item g-${h(c.estatus)} ${parseInt(c.idcontenedor, 10) === CT.id ? "active" : ""}" data-ct-id="${h(c.idcontenedor)}">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span class="ct-numero">${h(c.numero_contenedor)}</span>
          <span>${ban ? `<span class="badge bg-warning text-dark" title="Detalles abiertos"><i class="ri-flag-2-fill"></i> ${ban}</span> ` : ""}${
          c.tipo_carga ? `<span class="ct-pill-carga ${h(c.tipo_carga)} py-0 px-2 small">${h(CARGA[c.tipo_carga])}</span>` : ""
        }</span>
        </div>
        <div class="small text-muted d-flex justify-content-between">
          <span>${h(c.folio)} · ${c.vin_origen ? "VIN " + h(c.vin_origen) : "VIN pendiente"}${c.embarque ? " · " + h(c.embarque) : ""}</span>
          <span>${h(c.fecha_llegada)}</span>
        </div>
        <div class="small mt-1 d-flex justify-content-between align-items-center">
          <span class="text-muted">${h(c.estatus === "abierta" ? c.almacen : c.almacen_final || c.almacen)}</span>
          ${
            c.estatus === "abierta"
              ? `<span class="ct-pasos-mini" title="Exterior · Apertura · Revisión">
                  <span class="${c.etapa1_fecha ? "ok" : ""}"></span><span class="${c.apertura_fecha ? "ok" : ""}"></span><span class="${pasoRev}"></span></span>`
              : chip(ESTATUS, c.estatus)
          }
        </div>
      </div>`;
      })
      .join("");
  }

  /* ==========================================================
     NUEVO / SELECCIÓN
  ========================================================== */
  async function nuevoContenedor(idAvisoCont = null) {
    if (!(await confirmarDescartar("Hay captura sin guardar. ¿Descartarla y recibir otro contenedor?"))) return false;
    try {
      await cargarCatalogos();
      await cargarPorRecibir();
    } catch (e) {
      aviso("error", "Error", "No se pudieron cargar los catálogos.");
      return false;
    }
    if (!CT.porRecibir.length) {
      const r = await Swal.fire({
        icon: "info",
        title: "Sin contenedores por recibir",
        text: "Primero registra el aviso de llegada con sus contenedores.",
        showCancelButton: true,
        confirmButtonText: "Ir a avisos de llegada",
        cancelButtonText: "Cerrar",
        confirmButtonColor: "#405189",
      });
      if (r.isConfirmed) bootstrap.Tab.getOrCreateInstance($("btnTabAvisos")).show();
      return false;
    }
    CT.id = null;
    CT.nuevo = true;
    CT.header = null;
    CT.comp = null;
    CT.hallazgos = [];
    CT.archivos = [];
    limpiarFotos();
    renderLista();

    $("ctPanelVacio").classList.add("d-none");
    $("ctPanel").classList.remove("d-none");
    $("ctHeaderCard").classList.add("d-none");
    llenarFormulario();
    cambiarEtapa("recepcion");
    renderFinal();
    if (idAvisoCont) {
      $("ctFAvisoCont").value = String(idAvisoCont);
      aplicarContenedorAviso();
    }
    CT.dirty = false;
    $("ctFAvisoCont").focus();
    return true;
  }

  /* ---------- Contenedor tomado del aviso de llegada ---------- */
  async function cargarPorRecibir() {
    const data = await getJSON(base_url + "/Imp_contenedores/getContenedoresPorRecibir");
    CT.porRecibir = Array.isArray(data) ? data : [];
    return CT.porRecibir;
  }

  function opcionesAviso() {
    const grupos = {};
    CT.porRecibir.forEach((c) => {
      (grupos[c.embarque] = grupos[c.embarque] || []).push(c);
    });
    return (
      `<option value="">Selecciona el contenedor...</option>` +
      Object.keys(grupos)
        .map(
          (emb) =>
            `<optgroup label="Aviso ${h(emb)}">` +
            grupos[emb]
              .map(
                (c) =>
                  `<option value="${h(c.idavisocont)}">${h(c.numero_contenedor)}${c.carga ? " · " + h(CARGA[c.carga] || c.carga) : ""}${c.sello ? " · sello " + h(c.sello) : ""}${
                    c.tipo ? " · " + h(c.tipo) : ""
                  }</option>`
              )
              .join("") +
            `</optgroup>`
        )
        .join("")
    );
  }

  function aplicarContenedorAviso() {
    const id = parseInt($("ctFAvisoCont").value || "0", 10);
    const c = CT.porRecibir.find((x) => parseInt(x.idavisocont, 10) === id);
    $("ctFNumero").value = c ? c.numero_contenedor : "";
    CT.cargaAviso = c && c.carga ? c.carga : null;
    if (CT.cargaAviso) {
      $("ctFTipoCabina").checked = CT.cargaAviso === "cabina";
      $("ctFTipoChasis").checked = CT.cargaAviso === "chasis";
      actualizarTipo();
    }
    bloquearCarga();
    $("ctAvisoCard").classList.toggle("d-none", !c);
    if (c) $("ctAvisoCard").innerHTML = tarjetaAviso(c);
    if (!c) {
      $("ctFAvisoInfo").textContent = "Si no aparece, primero registra su aviso de llegada.";
      renderGuia();
      return;
    }
    $("ctFAvisoInfo").innerHTML = `Aviso <strong>${h(c.embarque)}</strong>${c.consolidado ? " · " + h(c.consolidado) : ""} · ${h(
      [c.tipo, c.peso ? fmtNum(c.peso) + " kg" : "", c.volumen ? fmtNum(c.volumen) + " m³" : "", c.bultos].filter(Boolean).join(" · ")
    )}`;
    // Sello y referencia del aviso como punto de partida (el sello se verifica en la inspección)
    if (c.sello) {
      $("ctFSello").value = c.sello;
      if ($("ctFEstadoSello").value === "sin_sello") $("ctFEstadoSello").value = "integro";
      $("ctFSello").disabled = false;
    }
    if (!$("ctFReferencia").value.trim()) {
      $("ctFReferencia").value = [c.embarque, c.numeros_referencia].filter(Boolean).join(" / ").slice(0, 100);
    }
    $("ctFAvisoInfo").textContent = "Datos tomados del aviso de llegada.";
    compararSello();
    renderGuia();
  }

  function tarjetaAviso(c) {
    const dato = (lbl, v) => (v ? `<div class="col-6 ct-dato"><small>${lbl}</small><strong>${h(v)}</strong></div>` : "");
    return `<div class="d-flex justify-content-between align-items-center mb-2">
        <span class="fw-semibold"><i class="ri-mail-send-line text-primary"></i> Aviso ${h(c.embarque)}</span>
        ${c.carga ? `<span class="ct-pill-carga ${h(c.carga)}"><i class="ri-${c.carga === "chasis" ? "road-map" : "truck"}-line"></i> ${h(CARGA[c.carga])}</span>` : ""}
      </div>
      <div class="row g-2">
        ${dato("Sello esperado", c.sello)}${dato("Tipo", c.tipo)}
        ${dato("Peso", c.peso ? fmtNum(c.peso) + " kg" : "")}${dato("Volumen", c.volumen ? fmtNum(c.volumen) + " m³" : "")}
        ${dato("Bultos", c.bultos)}${dato("Consolidado", c.consolidado)}
      </div>`;
  }

  /* ---------- Sello: botones y comparación con el aviso ---------- */
  function pintarSello() {
    const v = $("ctFEstadoSello").value;
    document.querySelectorAll("#ctEtapaRecepcion [data-sello]").forEach((b) =>
      b.classList.toggle("active", CT.selloElegido && b.dataset.sello === v)
    );
    $("ctSelloWrap").classList.toggle("d-none", v === "sin_sello");
    $("ctEvidReq").classList.toggle("d-none", !CT.selloElegido || v === "integro");
    compararSello();
  }

  function selloAviso() {
    if (CT.nuevo) {
      const id = parseInt($("ctFAvisoCont").value || "0", 10);
      const c = CT.porRecibir.find((x) => parseInt(x.idavisocont, 10) === id);
      return c ? c.sello || "" : "";
    }
    return (CT.header && CT.header.sello_aviso) || "";
  }

  function compararSello() {
    const esperado = selloAviso().trim().toUpperCase();
    const capturado = $("ctFSello").value.trim().toUpperCase();
    const el = $("ctSelloComp");
    if (!esperado || !capturado || $("ctFEstadoSello").value === "sin_sello") {
      el.innerHTML = esperado ? `<span class="text-muted">Sello del aviso: <strong>${h(esperado)}</strong></span>` : "";
      return;
    }
    el.innerHTML =
      esperado === capturado
        ? `<span class="text-success"><i class="ri-checkbox-circle-fill"></i> Coincide con el aviso</span>`
        : `<span class="text-danger"><i class="ri-error-warning-fill"></i> No coincide con el aviso (${h(esperado)}). Marca "Violado / dañado" y toma evidencias.</span>`;
  }

  /* ---------- Guía: qué falta por llenar ---------- */
  const evidExterior = () =>
    CT.fotos.exterior.length + CT.archivos.filter((a) => a.tipo !== "documento" && ["exterior", "recepcion"].includes(a.etapa)).length;

  function estadoPasos() {
    const conCont = !CT.nuevo || !!$("ctFAvisoCont").value;
    const sello = $("ctFEstadoSello").value;
    const selloOk = CT.selloElegido && (sello === "sin_sello" || $("ctFSello").value.trim() !== "");
    const evidOk = sello === "integro" || evidExterior() > 0;
    const esperado = selloAviso().trim().toUpperCase();
    const noCoincide = sello === "integro" && esperado && $("ctFSello").value.trim() && $("ctFSello").value.trim().toUpperCase() !== esperado;
    return {
      contenedor: { ok: conCont, falta: "Elegir el contenedor" },
      destino: { ok: !!$("ctFAlmacen").value, falta: "Almacén destino" },
      exterior: {
        ok: selloOk && evidOk && !noCoincide,
        falta: !CT.selloElegido
          ? "Estado del sello"
          : !selloOk
          ? "Número de sello"
          : noCoincide
          ? "El sello no coincide: márcalo como violado"
          : "Evidencias del sello",
      },
      apertura: { ok: $("ctFApertura").checked, falta: "Apertura (puede ser después)", opcional: true },
      documentos: { ok: true },
    };
  }

  function renderGuia() {
    const ro = !abierta();
    const st = estadoPasos();
    const conCont = st.contenedor.ok;
    let actual = null;
    document.querySelectorAll("#ctEtapaRecepcion .ct-paso").forEach((p) => {
      const k = p.dataset.paso;
      const e = st[k];
      const ok = k === "documentos" ? false : e.ok;
      p.classList.toggle("ok", ok);
      p.classList.toggle("bloqueado", !ro && !conCont && k !== "contenedor");
      const esActual = !ro && !actual && !ok && k !== "documentos";
      if (esActual) actual = k;
      p.classList.toggle("actual", esActual);
      const est = p.querySelector("[data-estado]");
      if (est) {
        est.innerHTML = ro
          ? ""
          : ok
          ? `<span class="badge bg-success-subtle text-success">Listo</span>`
          : e.opcional
          ? `<span class="badge bg-light text-muted">Pendiente</span>`
          : `<span class="badge bg-danger-subtle text-danger">Falta</span>`;
      }
    });

    const guia = $("ctGuia");
    guia.classList.toggle("d-none", ro);
    if (ro) return;
    const req = ["contenedor", "destino", "exterior"];
    const faltan = req.filter((k) => !st[k].ok);
    guia.innerHTML =
      `<span class="ct-guia-tit">${faltan.length ? '<i class="ri-list-check-2 text-primary"></i> Para guardar te falta:' : '<i class="ri-checkbox-circle-fill text-success"></i> Listo para guardar'}</span>` +
      req
        .map(
          (k) =>
            `<span class="ct-chk ${st[k].ok ? "ok" : "falta"}" data-ir="${k}"><i class="ri-${st[k].ok ? "check" : "close"}-line"></i> ${
              st[k].ok ? { contenedor: "Contenedor", destino: "Almacén", exterior: "Sello y evidencias" }[k] : st[k].falta
            }</span>`
        )
        .join("") +
      `<span class="ct-chk ${st.apertura.ok ? "ok" : ""}" data-ir="apertura"><i class="ri-${st.apertura.ok ? "check" : "time"}-line"></i> ${
        st.apertura.ok ? "Apertura" : "Apertura (puede ser después)"
      }</span>`;
    const pie = $("ctE1Pie");
    pie.className = "small me-auto " + (faltan.length ? "text-danger" : "text-success");
    pie.textContent = faltan.length
      ? `Falta: ${faltan.map((k) => st[k].falta.toLowerCase()).join(", ")}.`
      : st.apertura.ok
      ? "Todo listo. Al guardar podrás pasar a la revisión de la pieza."
      : "Listo para guardar. Registra la apertura para pasar a la revisión.";
  }

  /** La carga (cabina / chasis) la define el aviso de llegada: no se cambia en la recepción */
  function bloquearCarga() {
    const fija = !!CT.cargaAviso;
    const ro = !abierta();
    $("ctFTipoCabina").disabled = ro || fija;
    $("ctFTipoChasis").disabled = ro || fija;
  }

  const fmtNum = (n) => Number(n).toLocaleString("es-MX", { maximumFractionDigits: 3 });

  // Desde la pestaña de avisos: "Recibir" un contenedor
  window.CTRecibirAviso = async (idAvisoCont) => {
    bootstrap.Tab.getOrCreateInstance($("btnTabRecepCont")).show();
    await nuevoContenedor(idAvisoCont);
  };

  async function seleccionar(id, forzar = false, etapaForzada = null) {
    if (!forzar && id === CT.id && !CT.nuevo) return;
    if (!forzar && !(await confirmarDescartar())) return;

    const [data] = await Promise.all([
      getJSON(base_url + "/Imp_contenedores/getContenedor/" + id).catch(() => null),
      cargarCatalogos().catch(() => null),
    ]);
    if (!data || !data.status) {
      aviso("error", "Error", (data && data.msg) || "No se pudo cargar el contenedor.");
      return;
    }

    const mismo = CT.id === parseInt(id, 10) && !CT.nuevo;
    CT.id = parseInt(id, 10);
    CT.nuevo = false;
    CT.header = data.header;
    CT.comp = (data.componentes || []).find((c) => c.componente === data.header.tipo_carga) || null;
    CT.hallazgos = data.hallazgos || [];
    CT.archivos = data.archivos || [];
    limpiarFotos();

    if (CT.grupo !== "banderas" && CT.grupo !== data.header.estatus) cambiarGrupo(data.header.estatus);
    else renderLista();

    $("ctPanelVacio").classList.add("d-none");
    $("ctPanel").classList.remove("d-none");
    $("ctHeaderCard").classList.remove("d-none");
    renderHeader();
    llenarFormulario();

    let etapa = etapaForzada || (mismo ? CT.etapa : null);
    if (!etapa) etapa = aperturaLista() && (abierta() || revisionLista()) ? "revision" : "recepcion";
    cambiarEtapa(etapa);
    renderFinal();
    CT.dirty = false;
  }

  function renderHeader() {
    const c = CT.header;
    $("ctHdrNumero").textContent = c.numero_contenedor;
    $("ctHdrVin").textContent = c.vin_origen || "pendiente (se captura en la revisión)";
    $("ctHdrFolio").textContent = c.folio || "";
    $("ctHdrProveedor").textContent = c.proveedor ? "· " + c.proveedor : "";
    $("ctHdrEstatus").innerHTML = chip(ESTATUS, c.estatus);
    const abiertos = CT.hallazgos.filter((x) => x.estatus === "abierto").length;
    $("ctHdrBandera").innerHTML = abiertos
      ? `<span class="badge bg-warning text-dark"><i class="ri-flag-2-fill"></i> ${abiertos} detalle(s)</span>`
      : "";
    $("ctHdrCarga").innerHTML = c.tipo_carga
      ? `<span class="ct-pill-carga ${h(c.tipo_carga)}">${h(CARGA[c.tipo_carga])}</span>${
          CT.comp ? ` <small class="text-muted">${h(CT.comp.cve_articulo || CT.comp.codigo)}</small>` : ""
        }`
      : "Sin definir";
    $("ctHdrSello").innerHTML = `${h(c.sello || "—")} ${chip(SELLO, c.estado_sello)}`;
    $("ctHdrAlmacen").textContent = c.almacen || "-";
    $("ctHdrFecha").textContent = c.fecha_llegada_fmt || "-";
    $("ctHdrVinNac").textContent = c.vin_nacional || "—";
    $("ctHdrMotor").textContent = c.numero_motor || "—";
    $("ctHdrReferencia").textContent = c.referencia || "—";
    $("ctHdrProveedor2").textContent = c.proveedor || "—";
    $("ctHdrAviso").textContent = c.embarque ? c.embarque + (c.consolidado ? " · " + c.consolidado : "") : "—";
    $("ctHdrTipoCont").textContent = c.tipo_contenedor || "—";
    $("ctHdrPesoVol").textContent =
      c.peso_aviso || c.volumen_aviso
        ? [c.peso_aviso ? fmtNum(c.peso_aviso) + " kg" : "", c.volumen_aviso ? fmtNum(c.volumen_aviso) + " m³" : ""].filter(Boolean).join(" · ")
        : "—";
    $("ctHdrBultos").textContent = c.bultos_aviso || "—";
  }

  function renderSteps() {
    const st1 = document.querySelector('#ctSteps [data-etapa="recepcion"]');
    const st2 = document.querySelector('#ctSteps [data-etapa="revision"]');
    const tipo = CT.header ? CT.header.tipo_carga : tipoForm();

    let t1 = "Por registrar";
    let c1 = "";
    if (!CT.nuevo && CT.header) {
      if (aperturaLista()) {
        c1 = "s-ok";
        t1 = "Abierto " + (CT.header.apertura_fecha_fmt || "");
      } else {
        c1 = "s-det";
        t1 = "Exterior revisado · falta apertura";
      }
    }
    $("ctStep2Titulo").textContent = tipo ? `Revisión ${DE_LA[tipo]}` : "Revisión de la carga";
    let t2 = "Pendiente";
    let c2 = "";
    if (CT.comp && CT.comp.resultado === "ok") {
      c2 = "s-ok";
      t2 = "Sin detalles";
    } else if (CT.comp && CT.comp.resultado === "con_detalle") {
      c2 = "s-det";
      t2 = `Con ${CT.hallazgos.length} detalle(s)`;
    }
    [
      [st1, c1, t1, "recepcion"],
      [st2, c2, t2, "revision"],
    ].forEach(([el, cls, txt, e]) => {
      el.classList.remove("s-ok", "s-det");
      if (cls) el.classList.add(cls);
      el.classList.toggle("active", CT.etapa === e);
      el.querySelector("[data-estado]").textContent = txt;
    });
    st2.disabled = CT.nuevo;
  }

  function cambiarEtapa(etapa) {
    CT.etapa = etapa;
    limpiarFotos(["rev"]);
    renderSteps();
    const esRec = etapa === "recepcion";
    $("ctEtapaRecepcion").classList.toggle("d-none", !esRec);
    $("ctEtapaRevision").classList.toggle("d-none", esRec);
    if (!esRec) renderRevision();
    renderGalerias();
    aplicarBloqueo();
  }

  /* ==========================================================
     ETAPA 1: ALTA + INSPECCIÓN EXTERIOR + APERTURA
  ========================================================== */
  function llenarFormulario() {
    const c = CT.header || {};
    const nuevo = CT.nuevo;
    $("ctFId").value = nuevo ? 0 : c.idcontenedor;
    $("ctFNumero").value = c.numero_contenedor || "";
    if (nuevo) {
      $("ctFAvisoCont").innerHTML = opcionesAviso();
      $("ctFAvisoInfo").textContent = "Si no aparece, primero registra su aviso de llegada.";
    } else {
      $("ctFAvisoCont").innerHTML = `<option value="">${h(c.numero_contenedor)}${c.embarque ? " · aviso " + h(c.embarque) : ""}</option>`;
      $("ctFAvisoInfo").innerHTML = c.embarque
        ? `Aviso <strong>${h(c.embarque)}</strong>${c.consolidado ? " · " + h(c.consolidado) : ""}. El contenedor ya no se cambia.`
        : `<span class="text-warning">Recepción registrada antes de los avisos de llegada.</span>`;
    }
    elegirVin(
      c.id_numeros_serie
        ? { id_numeros_serie: c.id_numeros_serie, vin_origen: c.vin_origen, vin_nacional: c.vin_nacional, numero_motor: c.numero_motor }
        : null
    );
    if (!c.id_numeros_serie && c.vin_origen) {
      $("ctFVinInfo").innerHTML = `<span class="text-danger">El VIN ${h(c.vin_origen)} no está ligado al módulo de VIN. Selecciónalo de la lista.</span>`;
    }
    CT.cargaAviso = nuevo ? null : c.carga_aviso || null;
    $("ctFTipoCabina").checked = c.tipo_carga === "cabina";
    $("ctFTipoChasis").checked = c.tipo_carga === "chasis";
    $("ctFProductoId").value = CT.comp ? CT.comp.inventarioid : "";
    $("ctFProducto").value = CT.comp ? `${CT.comp.cve_articulo || CT.comp.codigo} - ${CT.comp.descripcion || ""}` : "";
    $("ctFAlmacen").value = c.almacenid || "";
    $("ctFProveedor").value = c.id_proveedor || "";
    $("ctFReferencia").value = c.referencia || "";
    $("ctFSello").value = c.sello || "";
    $("ctFEstadoSello").value = c.estado_sello || "integro";
    $("ctFObsExterior").value = c.observaciones || "";
    $("ctFObsApertura").value = c.obs_apertura || "";
    $("ctFApertura").checked = aperturaLista();
    $("ctAperturaWrap").classList.toggle("d-none", !aperturaLista());
    $("ctAperturaInfo").textContent = aperturaLista()
      ? `Abrió ${c.apertura_usuario_nombre || "-"} · ${c.apertura_fecha_fmt || ""}`
      : "";
    $("ctDocumentos").value = "";

    CT.selloElegido = !nuevo;
    $("ctAvisoCard").classList.toggle("d-none", nuevo || !c.embarque);
    if (!nuevo && c.embarque) $("ctAvisoCard").innerHTML = tarjetaAviso({
      embarque: c.embarque, consolidado: c.consolidado, carga: c.tipo_carga, sello: c.sello_aviso,
      tipo: c.tipo_contenedor, peso: c.peso_aviso, volumen: c.volumen_aviso, bultos: c.bultos_aviso,
    });

    $("ctE1Info").textContent = !nuevo && c.etapa1_fecha_fmt ? `Registró ${c.etapa1_usuario_nombre || "-"} · ${c.etapa1_fecha_fmt}` : "";
    $("ctBtnEtapa1").querySelector("span").textContent = nuevo ? "Registrar contenedor" : "Guardar recepción";
    $("ctBtnCancelarNuevo").classList.toggle("d-none", !nuevo);
    actualizarTipo();
    pintarSello();

    const docs = CT.archivos.filter((a) => a.tipo === "documento");
    $("ctListaDocumentos").innerHTML = docs.length
      ? docs
          .map(
            (d) => `<a class="list-group-item list-group-item-action d-flex justify-content-between" target="_blank"
              href="${UPLOADS()}${encodeURIComponent(d.ruta)}"><span><i class="ri-file-line me-1"></i>${h(d.nombre)}</span>
              <small class="text-muted">${h(d.fecha)}</small></a>`
          )
          .join("")
      : `<div class="text-muted">Sin documentos.</div>`;
  }

  function actualizarTipo() {
    const t = tipoForm();
    $("ctFProductoLbl").textContent = t ? DE_LA[t] : "";
    renderSteps();
  }

  function initAutoProducto() {
    const input = $("ctFProducto");
    const box = $("ctFProductoRes");
    const hidden = $("ctFProductoId");
    let t = null;
    input.addEventListener("input", () => {
      hidden.value = "";
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 2) return box.classList.add("d-none");
      t = setTimeout(async () => {
        const data = await getJSON(base_url + "/Imp_contenedores/buscarProductos?q=" + encodeURIComponent(q)).catch(() => []);
        CT.auto = Array.isArray(data) ? data : [];
        box.innerHTML = CT.auto.length
          ? CT.auto
              .map(
                (p, k) => `<div class="ct-res" data-res="${k}"><div class="fw-semibold">${h(p.cve_articulo)}
                  <span class="badge bg-light text-muted ms-1">${h(p.tipo_elemento)}</span></div>
                  <div class="small text-muted">${h(p.descripcion)}</div></div>`
              )
              .join("")
          : `<div class="ct-res text-muted">Sin resultados</div>`;
        box.classList.remove("d-none");
      }, 300);
    });
    box.addEventListener("mousedown", (e) => {
      const r = e.target.closest("[data-res]");
      if (!r) return;
      e.preventDefault();
      const p = CT.auto[parseInt(r.dataset.res, 10)];
      hidden.value = p.idinventario;
      input.value = `${p.cve_articulo} - ${p.descripcion}`;
      box.classList.add("d-none");
      CT.dirty = true;
    });
    input.addEventListener("blur", () => setTimeout(() => box.classList.add("d-none"), 150));
  }

  /* ---------- VIN origen: buscador sobre el módulo de VIN (no campo abierto) ---------- */
  function elegirVin(v) {
    const input = $("ctFVin");
    $("ctFVinId").value = v ? v.id_numeros_serie : "";
    input.value = v ? v.vin_origen : "";
    input.readOnly = !!v;
    $("ctFVinQuitar").classList.toggle("d-none", !v || !abierta());
    $("ctFVinInfo").innerHTML = v
      ? `VIN nacional <strong class="ct-numero-lg">${h(v.vin_nacional || "—")}</strong> · Motor <strong>${h(v.numero_motor || "—")}</strong>`
      : "Del módulo de VIN: solo VINs que no estén tatuados.";
  }

  function initVinOrigen() {
    const input = $("ctFVin");
    const box = $("ctFVinRes");
    let t = null;
    input.addEventListener("input", () => {
      if (input.readOnly) return;
      $("ctFVinId").value = "";
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 3) return box.classList.add("d-none");
      t = setTimeout(async () => {
        const url = `${base_url}/Imp_contenedores/buscarVinOrigen?q=${encodeURIComponent(q)}&contenedor=${CT.id || 0}`;
        const data = await getJSON(url).catch(() => []);
        CT.vines = Array.isArray(data) ? data : [];
        box.innerHTML = CT.vines.length
          ? CT.vines
              .map(
                (v, k) => `<div class="ct-res" data-res="${k}">
                  <div class="fw-semibold ct-numero-lg">${h(v.vin_origen)}</div>
                  <div class="small text-muted">Nacional ${h(v.vin_nacional)} · Motor ${h(v.numero_motor || "—")}${v.producto ? " · " + h(v.producto) : ""}</div>
                  ${v.recibido ? `<div class="small text-success"><i class="ri-checkbox-circle-line"></i> Ya llegó: ${h(v.recibido.replace(",", " y "))}</div>` : ""}</div>`
              )
              .join("")
          : `<div class="ct-res text-muted">Sin VIN origen disponibles con "${h(q)}". Debe estar asociado en el módulo de VIN, no estar tatuado y no tener ya recibidas su cabina y su chasis.</div>`;
        box.classList.remove("d-none");
      }, 300);
    });
    box.addEventListener("mousedown", (e) => {
      const r = e.target.closest("[data-res]");
      if (!r) return;
      e.preventDefault();
      const v = CT.vines[parseInt(r.dataset.res, 10)];
      elegirVin(v);
      // Si ya llegó una de las dos piezas, propone la que falta
      if (!CT.cargaAviso && (v.recibido === "cabina" || v.recibido === "chasis")) {
        const falta = v.recibido === "cabina" ? "ctFTipoChasis" : "ctFTipoCabina";
        $(falta).checked = true;
        actualizarTipo();
      }
      box.classList.add("d-none");
      CT.dirty = true;
    });
    input.addEventListener("blur", () => setTimeout(() => box.classList.add("d-none"), 150));
    $("ctFVinQuitar").addEventListener("click", () => {
      elegirVin(null);
      CT.dirty = true;
      input.focus();
    });
  }

  async function guardarEtapa1() {
    if (!abierta()) return;
    const tipo = tipoForm();

    if (CT.nuevo && !$("ctFAvisoCont").value) {
      return aviso("warning", "Contenedor", "Selecciona el contenedor del aviso de llegada. Si no aparece, primero registra el aviso.");
    }
    if (!tipo) return aviso("warning", "Cabina o chasis", "El aviso de llegada no indica si el contenedor trae cabina o chasis. Corrígelo en el aviso.");
    const st = estadoPasos();
    const pend = ["contenedor", "destino", "exterior"].find((k) => !st[k].ok);
    if (pend) {
      document.querySelector(`#ctEtapaRecepcion .ct-paso[data-paso="${pend}"]`).scrollIntoView({ behavior: "smooth", block: "center" });
      return tostada("warning", "Falta: " + st[pend].falta.toLowerCase());
    }
    if (CT.header && CT.header.tipo_carga && CT.header.tipo_carga !== tipo && revisionLista()) {
      const r = await Swal.fire({
        icon: "warning",
        title: "Cambiar tipo de carga",
        text: `Ya hay una revisión ${DE_LA[CT.header.tipo_carga]}. Si cambias a ${CARGA[tipo].toLowerCase()} se borrará esa revisión y sus detalles. ¿Continuar?`,
        showCancelButton: true,
        confirmButtonText: "Sí, cambiar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#f06548",
      });
      if (!r.isConfirmed) return;
    }

    const apertura = $("ctFApertura").checked;
    const fd = new FormData($("ctEtapaRecepcion"));
    fd.set("sello", $("ctFSello").value);
    fd.append("apertura", apertura ? "1" : "0");
    CT.fotos.exterior.forEach((x) => fd.append("evid_exterior[]", x.file));
    if (apertura) CT.fotos.apertura.forEach((x) => fd.append("evid_apertura[]", x.file));
    Array.from($("ctDocumentos").files).forEach((f) => fd.append("documentos[]", f));

    const eraNuevo = CT.nuevo;
    const res = await enviar("/Imp_contenedores/guardarRecepcionContenedor", fd, $("ctBtnEtapa1"));
    if (!res) return;
    document.dispatchEvent(new CustomEvent("imp:recepcion"));
    await cargarLista();
    // Si ya se abrió, pasa a la revisión; si no, se queda en la etapa 1
    await seleccionar(res.idcontenedor, true, aperturaListaTras(res) ? "revision" : "recepcion");
    if (eraNuevo) tostada("success", res.msg + (apertura ? "" : " Falta la apertura."));
  }

  const aperturaListaTras = () => $("ctFApertura").checked;

  /* ==========================================================
     ETAPA 2: REVISIÓN DE CABINA O CHASIS
  ========================================================== */
  function renderRevision() {
    const tipo = CT.header ? CT.header.tipo_carga : "";
    const d = CT.comp;
    $("ctRevTitulo").innerHTML = `<i class="ri-${tipo === "chasis" ? "road-map" : "truck"}-line me-1"></i> 2. Revisión ${
      tipo ? DE_LA[tipo] : "de la carga"
    }`;
    $("ctRevInfo").textContent = d && d.fecha_revision ? `Revisó ${d.revisor || "-"} · ${d.fecha_revision}` : "";
    $("ctRevObs").value = (d && d.observaciones) || "";
    $("ctBtnRevision").querySelector("span").textContent = tipo ? `Guardar revisión ${DE_LA[tipo]}` : "Guardar revisión";

    const r = d ? d.resultado : "pendiente";
    $("ctResOk").checked = r === "ok";
    $("ctResDet").checked = r === "con_detalle";
    CT.hzEdit = CT.hallazgos.map((x) => ({ tipo: x.tipo, descripcion: x.descripcion || "" }));
    renderHallazgos();
  }

  function renderHallazgos() {
    $("ctHallazgosWrap").classList.toggle("d-none", !$("ctResDet").checked);
    const ro = !abierta() || !aperturaLista() ? "disabled" : "";
    $("ctHallazgos").innerHTML = CT.hzEdit
      .map(
        (x, i) => `<div class="ct-hz" data-hz="${i}">
          <select class="form-select form-select-sm" data-campo="tipo" data-buscar="false" ${ro}>
            ${Object.entries(TIPOS_HZ).map(([k, t]) => `<option value="${k}" ${x.tipo === k ? "selected" : ""}>${t}</option>`).join("")}
          </select>
          <input type="text" class="form-control form-control-sm" data-campo="descripcion" value="${h(x.descripcion)}"
            placeholder="Ej. golpe leve en puerta izquierda" maxlength="1000" ${ro}>
          ${ro ? "" : `<button type="button" class="btn btn-sm btn-soft-danger" data-quitar-hz="${i}" title="Quitar"><i class="ri-delete-bin-line"></i></button>`}
        </div>`
      )
      .join("");
  }

  function onCambioHallazgo(e) {
    const campo = e.target.dataset.campo;
    const row = e.target.closest("[data-hz]");
    if (!campo || !row) return;
    CT.hzEdit[parseInt(row.dataset.hz, 10)][campo] = e.target.value;
    CT.dirty = true;
  }

  async function guardarRevision() {
    if (!abierta() || CT.nuevo) return;
    if (!aperturaLista()) return aviso("warning", "Falta la apertura", "Primero registra la apertura del contenedor en la etapa 1.");
    if (!$("ctFVinId").value) {
      $("ctFVin").focus();
      return aviso("warning", "VIN origen", "Busca y selecciona el VIN origen de la pieza.");
    }
    if (!$("ctFProductoId").value) {
      $("ctFProducto").focus();
      return aviso("warning", "Producto", `Busca y selecciona el producto ${DE_LA[CT.header.tipo_carga] || ""}.`);
    }
    const res = $("ctResOk").checked ? "ok" : $("ctResDet").checked ? "con_detalle" : "";
    if (!res) return aviso("warning", "Resultado", "Indica si la pieza está sin detalles o con detalles.");
    const hz = CT.hzEdit.filter((x) => (x.descripcion || "").trim());
    if (res === "con_detalle" && !hz.length) {
      return aviso("warning", "Detalles", "Describe al menos un detalle (ej. golpe leve en puerta).");
    }

    const fd = new FormData();
    fd.append("idcontenedor", CT.id);
    fd.append("resultado", res);
    fd.append("id_numeros_serie", $("ctFVinId").value);
    fd.append("inventarioid", $("ctFProductoId").value);
    fd.append("observaciones", $("ctRevObs").value);
    fd.append("hallazgos", JSON.stringify(res === "con_detalle" ? hz : []));
    CT.fotos.rev.forEach((x) => fd.append("evid_revision[]", x.file));
    const r = await enviar("/Imp_contenedores/guardarRevisionComponente", fd, $("ctBtnRevision"));
    if (!r) return;
    await cargarLista();
    await seleccionar(CT.id, true, "revision");
    tostada("success", r.msg);
  }

  /* ==========================================================
     EVIDENCIAS (fotos y videos)
  ========================================================== */
  function renderGalerias() {
    const tipo = CT.header ? CT.header.tipo_carga : "";
    const etapas = { exterior: ["exterior", "recepcion", "no_conforme"], apertura: ["apertura"], rev: [tipo] };
    const item = (src, video, titulo, extra = "", nueva = false) =>
      `<div class="ct-ft ${nueva ? "ct-nueva" : ""}" data-src="${h(src)}" data-video="${video ? 1 : 0}" data-titulo="${h(titulo)}">
        ${video ? `<div class="ct-video" title="${h(titulo)}"><i class="ri-play-circle-line"></i></div>` : `<img src="${h(src)}" alt="${h(titulo)}" loading="lazy">`}
        ${extra}</div>`;

    document.querySelectorAll("#tabRecepCont [data-galeria]").forEach((g) => {
      const key = g.dataset.galeria;
      const guardadas = CT.archivos.filter((a) => a.tipo !== "documento" && etapas[key].includes(a.etapa));
      const html = [
        ...guardadas.map((a) => item(UPLOADS() + encodeURIComponent(a.ruta), esVideo(a.tipo, a.ruta), `${a.nombre || ""} · ${a.fecha}`)),
        ...CT.fotos[key].map((x, k) =>
          item(
            x.url,
            (x.file.type || "").startsWith("video/"),
            "Nueva: " + x.file.name,
            `<button type="button" class="rc-thumb-del" data-quitar-foto="${k}" title="Quitar">&times;</button>`,
            true
          )
        ),
      ];
      g.innerHTML = html.length ? html.join("") : `<div class="text-muted small">Sin evidencias.</div>`;
    });
    if (CT.header || CT.nuevo) renderGuia();
  }

  function verEvidencia(src, video, titulo) {
    $("ctModalFotoTitulo").textContent = titulo || "Evidencia";
    $("ctModalFotoBody").innerHTML = video
      ? `<video src="${h(src)}" controls autoplay style="max-width:100%; max-height:75vh; border-radius:8px;"></video>`
      : `<img src="${h(src)}" alt="" style="max-width:100%; max-height:75vh; border-radius:8px;">`;
    bootstrap.Modal.getOrCreateInstance($("ctModalFoto")).show();
  }

  /* ==========================================================
     BLOQUEO / CIERRE / NO CONFORME
  ========================================================== */
  function aplicarBloqueo() {
    const ro = !abierta();
    const sinApertura = !aperturaLista();
    document.querySelectorAll("#tabRecepCont .ct-editable").forEach((el) => el.classList.toggle("d-none", ro));
    $("ctEtapaRecepcion")
      .querySelectorAll("input, select, textarea")
      .forEach((el) => {
        if (el.type !== "hidden") el.disabled = ro;
      });
    $("ctFAvisoCont").disabled = !CT.nuevo;
    bloquearCarga();
    if (!ro) {
      $("ctFSello").disabled = $("ctFEstadoSello").value === "sin_sello";
      $("ctFApertura").disabled = aperturaLista(); // una vez abierto ya no se "cierra"
    }
    // Etapa 2: VIN y producto se capturan después de la apertura
    const bloqueoPieza = ro || sinApertura;
    $("ctFVin").disabled = bloqueoPieza;
    $("ctFProducto").disabled = bloqueoPieza;
    $("ctFVinQuitar").classList.toggle("d-none", bloqueoPieza || !$("ctFVinId").value);
    document.querySelectorAll("#ctEtapaRecepcion [data-sello]").forEach((b) => (b.disabled = ro));
    renderGuia();
    $("ctRevObs").readOnly = ro || sinApertura;
    $("ctResOk").disabled = ro || sinApertura;
    $("ctResDet").disabled = ro || sinApertura;
    $("ctBtnRevision").disabled = sinApertura;
    $("ctBtnAgregarHallazgo").disabled = sinApertura;
    $("ctRevBloqueo").classList.toggle("d-none", ro || !sinApertura);
    $("ctSaveBar").classList.toggle("d-none", ro || CT.nuevo);
  }

  function renderFinal() {
    const av = $("ctAvisoFinal");
    av.classList.remove("alert-success", "alert-danger", "d-flex");
    av.classList.add("d-none");
    if (CT.nuevo || !CT.header) return;
    const c = CT.header;
    if (c.estatus === "abierta") {
      const hechas = [aperturaLista(), revisionLista()].filter(Boolean).length;
      $("ctResumen").textContent = `Etapas completas: ${hechas} de 2`;
      $("ctBtnCerrar").disabled = hechas < 2;
      return;
    }
    av.classList.remove("d-none");
    av.classList.add("d-flex");
    if (c.estatus === "cerrada") {
      av.classList.add("alert-success");
      $("ctAvisoFinalIcono").className = "ri-lock-line fs-18";
      $("ctAvisoFinalTxt").innerHTML = `Recepción <strong>cerrada</strong> el ${h(c.fecha_cierre_fmt)} por ${h(
        c.cierre_usuario_nombre || "-"
      )}: la ${h((CARGA[c.tipo_carga] || "carga").toLowerCase())} entró a <strong>${h(c.almacen_final_desc || c.almacen)}</strong>.${
        CT.hallazgos.length ? " Lleva <strong>bandera</strong> por los detalles registrados." : ""
      } Solo es consulta.`;
    } else {
      av.classList.add("alert-danger");
      $("ctAvisoFinalIcono").className = "ri-forbid-2-line fs-18";
      $("ctAvisoFinalTxt").innerHTML = `<div><strong>No conforme:</strong> enviado a <strong>${h(
        c.almacen_final_desc
      )}</strong> el ${h(c.fecha_cierre_fmt)} por ${h(c.cierre_usuario_nombre || "-")}.</div><div class="small">Motivo: ${h(
        c.motivo_no_conforme || "-"
      )}</div>`;
    }
  }

  async function cerrarRecepcion() {
    if (!abierta() || CT.nuevo) return;
    if (!(await confirmarDescartar("Hay cambios sin guardar. ¿Cerrar sin guardarlos?"))) return;
    const c = CT.header;
    const banderas = CT.hallazgos.length;
    const r = await Swal.fire({
      icon: "question",
      title: "¿Cerrar recepción?",
      html: `La <strong>${h((CARGA[c.tipo_carga] || "").toLowerCase())}</strong> del VIN <strong>${h(c.vin_origen)}</strong>
             entrará a <strong>${h(c.almacen)}</strong>.
             ${banderas ? `<br><span class="text-warning">Lleva ${banderas} detalle(s) con bandera.</span>` : ""}
             <br><br>Después ya no se podrá modificar.`,
      showCancelButton: true,
      confirmButtonText: "Sí, cerrar",
      cancelButtonText: "Cancelar",
      confirmButtonColor: "#0ab39c",
    });
    if (!r.isConfirmed) return;
    const fd = new FormData();
    fd.append("idcontenedor", CT.id);
    CT.dirty = false;
    const res = await enviar("/Imp_contenedores/cerrarContenedor", fd, $("ctBtnCerrar"));
    if (res) document.dispatchEvent(new CustomEvent("imp:recepcion"));
    if (!res) return;
    await cargarLista();
    await seleccionar(CT.id, true);
    aviso("success", "Recepción cerrada", res.msg);
  }

  async function abrirNoConforme() {
    if (!abierta() || CT.nuevo) return;
    try {
      await cargarCatalogos();
    } catch (e) {
      return aviso("error", "Error", "No se pudieron cargar los almacenes.");
    }
    // Por ahora se muestran todos los almacenes
    $("ctNCAlmacen").innerHTML =
      `<option value="">Selecciona...</option>` +
      (CT.catalogos.almacenes || [])
        .map((a) => `<option value="${h(a.idalmacen)}">${h(a.cve_almacen)} - ${h(a.descripcion)}</option>`)
        .join("");
    $("ctNCVin").textContent = CT.header.vin_origen || CT.header.numero_contenedor || "";
    $("ctNCCarga").textContent = (CARGA[CT.header.tipo_carga] || "carga").toLowerCase();
    $("ctNCMotivo").value = "";
    $("ctNCFotos").value = "";
    bootstrap.Modal.getOrCreateInstance($("ctModalNC")).show();
  }

  async function enviarNoConforme() {
    const alm = $("ctNCAlmacen").value;
    const motivo = $("ctNCMotivo").value.trim();
    if (!alm) return aviso("warning", "Almacén", "Selecciona el almacén de no conforme / cuarentena.");
    if (!motivo) return aviso("warning", "Motivo", "Escribe el motivo.");
    const fd = new FormData();
    fd.append("idcontenedor", CT.id);
    fd.append("almacenid", alm);
    fd.append("motivo", motivo);
    Array.from($("ctNCFotos").files).forEach((f) => fd.append("evid_nc[]", f));
    CT.dirty = false;
    const res = await enviar("/Imp_contenedores/enviarNoConforme", fd, $("ctNCConfirmar"));
    if (res) document.dispatchEvent(new CustomEvent("imp:recepcion"));
    if (!res) return;
    bootstrap.Modal.getOrCreateInstance($("ctModalNC")).hide();
    await cargarLista();
    await seleccionar(CT.id, true);
    aviso("success", "Enviado a no conforme", res.msg);
  }

  /** POST común. Devuelve la respuesta si fue exitosa, o null. */
  async function enviar(url, fd, btn) {
    btn.disabled = true;
    Swal.fire({ title: "Guardando...", allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    try {
      const res = await postForm(url, fd);
      Swal.close();
      if (!res.status) {
        aviso("error", "No se guardó", res.msg);
        return null;
      }
      CT.dirty = false;
      return res;
    } catch (err) {
      Swal.close();
      aviso("error", "Error", "No se pudo comunicar con el servidor. Si subiste videos pesados, puede ser el límite de tamaño del servidor.");
      return null;
    } finally {
      btn.disabled = false;
      if (CT.header || CT.nuevo) {
        aplicarBloqueo();
        renderFinal();
      }
    }
  }

  async function cargarCatalogos() {
    if (CT.catalogos) return CT.catalogos;
    const data = await getJSON(base_url + "/Imp_contenedores/getCatalogosContenedor");
    CT.catalogos = data;
    $("ctFAlmacen").innerHTML =
      `<option value="">Selecciona...</option>` +
      (data.almacenes || [])
        .map((a) => `<option value="${h(a.idalmacen)}">${h(a.cve_almacen)} - ${h(a.descripcion)}</option>`)
        .join("");
    $("ctFProveedor").innerHTML =
      `<option value="">Sin proveedor</option>` +
      (data.proveedores || []).map((p) => `<option value="${h(p.id_proveedor)}">${h(p.razon_social)}</option>`).join("");
    return data;
  }
})();
