/* ==========================================================
   RECEPCIÓN DE CONTENEDORES (pestaña "Contenedores" de Inv_recepcion)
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
    if (params.get("tab") === "contenedores" || idInicial) {
      bootstrap.Tab.getOrCreateInstance($("btnTabRecepCont")).show();
    }
    cargarLista(idInicial || null);

    $("ctBuscar").addEventListener("input", renderLista);
    $("ctBtnRefrescar").addEventListener("click", () => cargarLista(CT.id));
    $("ctBtnNuevo").addEventListener("click", nuevoContenedor);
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
    });
    $("ctFApertura").addEventListener("change", () => {
      $("ctAperturaWrap").classList.toggle("d-none", !$("ctFApertura").checked);
    });
    $("ctBtnEtapa1").addEventListener("click", guardarEtapa1);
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
    return getJSON(base_url + "/Inv_recepcion/getContenedores")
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
    const badge = $("badgeTabCont");
    badge.textContent = ab;
    badge.classList.toggle("d-none", ab === 0);
  }

  function renderLista() {
    const q = $("ctBuscar").value.trim().toLowerCase();
    const items = CT.lista.filter((c) => {
      if (CT.grupo === "banderas" ? !(parseInt(c.banderas, 10) > 0) : c.estatus !== CT.grupo) return false;
      if (!q) return true;
      return [c.numero_contenedor, c.vin_origen, c.folio, c.almacen, c.almacen_final, c.tipo_carga]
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
          <span class="ct-numero">${h(c.vin_origen || "Sin VIN origen")}</span>
          <span>${ban ? `<span class="badge bg-warning text-dark" title="Detalles abiertos"><i class="ri-flag-2-fill"></i> ${ban}</span> ` : ""}${
          c.tipo_carga ? `<span class="badge bg-primary-subtle text-primary">${h(CARGA[c.tipo_carga])}</span>` : ""
        }</span>
        </div>
        <div class="small text-muted d-flex justify-content-between">
          <span>${h(c.numero_contenedor)} · ${h(c.folio)}</span>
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
  async function nuevoContenedor() {
    if (!(await confirmarDescartar("Hay captura sin guardar. ¿Descartarla y recibir otro contenedor?"))) return;
    try {
      await cargarCatalogos();
    } catch (e) {
      return aviso("error", "Error", "No se pudieron cargar los almacenes.");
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
    CT.dirty = false;
    $("ctFNumero").focus();
  }

  async function seleccionar(id, forzar = false, etapaForzada = null) {
    if (!forzar && id === CT.id && !CT.nuevo) return;
    if (!forzar && !(await confirmarDescartar())) return;

    const [data] = await Promise.all([
      getJSON(base_url + "/Inv_recepcion/getContenedor/" + id).catch(() => null),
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
    $("ctHdrVin").textContent = c.vin_origen || "Sin VIN origen";
    $("ctHdrNumero").textContent = c.numero_contenedor;
    $("ctHdrFolio").textContent = c.folio || "";
    $("ctHdrProveedor").textContent = c.proveedor ? "· " + c.proveedor : "";
    $("ctHdrEstatus").innerHTML = chip(ESTATUS, c.estatus);
    const abiertos = CT.hallazgos.filter((x) => x.estatus === "abierto").length;
    $("ctHdrBandera").innerHTML = abiertos
      ? `<span class="badge bg-warning text-dark"><i class="ri-flag-2-fill"></i> ${abiertos} detalle(s)</span>`
      : "";
    $("ctHdrCarga").textContent = c.tipo_carga
      ? `${CARGA[c.tipo_carga]}${CT.comp ? " · " + (CT.comp.cve_articulo || CT.comp.codigo) : ""}`
      : "Sin definir";
    $("ctHdrSello").innerHTML = `${h(c.sello || "—")} ${chip(SELLO, c.estado_sello)}`;
    $("ctHdrAlmacen").textContent = c.almacen || "-";
    $("ctHdrFecha").textContent = c.fecha_llegada_fmt || "-";
    $("ctHdrVinNac").textContent = c.vin_nacional || "—";
    $("ctHdrMotor").textContent = c.numero_motor || "—";
    $("ctHdrReferencia").textContent = c.referencia || "—";
    $("ctHdrProveedor2").textContent = c.proveedor || "—";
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
    elegirVin(
      c.id_asociacion
        ? { id_asociacion: c.id_asociacion, vin_origen: c.vin_origen, vin_nacional: c.vin_nacional, numero_motor: c.numero_motor }
        : null
    );
    if (!c.id_asociacion && c.vin_origen) {
      $("ctFVinInfo").innerHTML = `<span class="text-danger">El VIN ${h(c.vin_origen)} no está ligado al módulo de VIN. Selecciónalo de la lista.</span>`;
    }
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

    const ahora = new Date();
    ahora.setMinutes(ahora.getMinutes() - ahora.getTimezoneOffset());
    $("ctFFecha").value = nuevo ? ahora.toISOString().slice(0, 16) : c.fecha_llegada_input || "";

    $("ctE1Info").textContent = !nuevo && c.etapa1_fecha_fmt ? `Registró ${c.etapa1_usuario_nombre || "-"} · ${c.etapa1_fecha_fmt}` : "";
    $("ctBtnEtapa1").querySelector("span").textContent = nuevo ? "Registrar contenedor" : "Guardar recepción";
    $("ctBtnCancelarNuevo").classList.toggle("d-none", !nuevo);
    actualizarTipo();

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
        const data = await getJSON(base_url + "/Inv_recepcion/buscarProductos?q=" + encodeURIComponent(q)).catch(() => []);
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
    $("ctFVinId").value = v ? v.id_asociacion : "";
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
        const url = `${base_url}/Inv_recepcion/buscarVinOrigen?q=${encodeURIComponent(q)}&contenedor=${CT.id || 0}`;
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
      if (v.recibido === "cabina" || v.recibido === "chasis") {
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
    const num = $("ctFNumero").value.replace(/[^A-Za-z0-9]/g, "").toUpperCase();
    $("ctFNumero").value = num;
    const tipo = tipoForm();

    if (!/^[A-Z]{4}[0-9]{7}$/.test(num)) return aviso("warning", "Número de contenedor", "Debe tener 4 letras y 7 dígitos (ej. MSCU1234567).");
    if (!$("ctFVinId").value) return aviso("warning", "VIN origen", "Busca y selecciona el VIN origen de la lista.");
    if (!tipo) return aviso("warning", "Carga", "Indica si el contenedor trae cabina o chasis.");
    if (!$("ctFProductoId").value) return aviso("warning", "Producto", `Busca y selecciona el producto ${DE_LA[tipo]}.`);
    if (!$("ctFAlmacen").value) return aviso("warning", "Almacén", "Selecciona el almacén destino.");
    if ($("ctFEstadoSello").value !== "sin_sello" && !$("ctFSello").value.trim()) {
      return aviso("warning", "Sello", 'Captura el número de sello o marca "Llegó sin sello".');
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
    const res = await enviar("/Inv_recepcion/guardarRecepcionContenedor", fd, $("ctBtnEtapa1"));
    if (!res) return;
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
    $("ctRevProducto").textContent = d ? `${d.cve_articulo || d.codigo} — ${d.descripcion || ""}` : "Sin producto";
    $("ctRevVin").textContent = (CT.header && CT.header.vin_origen) || "-";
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
    const res = $("ctResOk").checked ? "ok" : $("ctResDet").checked ? "con_detalle" : "";
    if (!res) return aviso("warning", "Resultado", "Indica si la pieza está sin detalles o con detalles.");
    const hz = CT.hzEdit.filter((x) => (x.descripcion || "").trim());
    if (res === "con_detalle" && !hz.length) {
      return aviso("warning", "Detalles", "Describe al menos un detalle (ej. golpe leve en puerta).");
    }

    const fd = new FormData();
    fd.append("idcontenedor", CT.id);
    fd.append("resultado", res);
    fd.append("observaciones", $("ctRevObs").value);
    fd.append("hallazgos", JSON.stringify(res === "con_detalle" ? hz : []));
    CT.fotos.rev.forEach((x) => fd.append("evid_revision[]", x.file));
    const r = await enviar("/Inv_recepcion/guardarRevisionComponente", fd, $("ctBtnRevision"));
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
    if (!ro) {
      $("ctFSello").disabled = $("ctFEstadoSello").value === "sin_sello";
      $("ctFApertura").disabled = aperturaLista(); // una vez abierto ya no se "cierra"
    }
    $("ctFVinQuitar").classList.toggle("d-none", ro || !$("ctFVinId").value);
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
    const res = await enviar("/Inv_recepcion/cerrarContenedor", fd, $("ctBtnCerrar"));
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
    $("ctNCVin").textContent = CT.header.vin_origen || "";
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
    const res = await enviar("/Inv_recepcion/enviarNoConforme", fd, $("ctNCConfirmar"));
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
    const data = await getJSON(base_url + "/Inv_recepcion/getCatalogosContenedor");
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
