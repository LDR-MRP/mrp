/* ==========================================================
   IMPORTACIONES > AVISOS DE LLEGADA (pestaña 1 de Imp_contenedores)
   Formato del agente (Flete marítimo FCL - Aviso de llegada):
   - Encabezado: embarque, consolidado, fecha, transportista,
     nombre del transportista e identificación oficial (adicionales),
     números orden / referencia, bultos.
   - Información de la ruta: modo, buque, viaje, IMO, transportista,
     carga, descarga, ETD, ETA, ATD, ATA (uno o varios tramos).
   - Contenedores: contenedor, sello, tipo, peso, volumen, bultos.
   Cada contenedor se recibe después en la pestaña 2 (functions_imp_contenedores.js).
========================================================== */
(function () {
  "use strict";

  const AV = { lista: [], actual: null, editable: true };
  const PERM = typeof IMP_PERM === "object" ? IMP_PERM : { w: true, u: true, d: true };
  const UPLOADS = () => base_url + "/Assets/uploads/importaciones/avisos/";
  const EST_RCT = {
    abierta: { t: "En proceso", c: "warning" },
    cerrada: { t: "Recibido", c: "success" },
    no_conforme: { t: "No conforme", c: "danger" },
  };

  const $ = (id) => document.getElementById(id);
  const h = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const getJSON = (url) => fetch(url).then((r) => r.json());
  const aviso = (icon, title, text) =>
    Swal.fire({ icon, title, text, confirmButtonColor: "#405189", confirmButtonText: "Aceptar" });
  const tostada = (icon, title) =>
    Swal.fire({ toast: true, position: "top-end", icon, title, showConfirmButton: false, timer: 2200, timerProgressBar: true });
  const num = (v) => (v === null || v === undefined || v === "" ? "" : String(parseFloat(v)));

  document.addEventListener("DOMContentLoaded", () => {
    if (!$("tabAvisos")) return;
    cargar();
    $("avBuscar").addEventListener("input", render);
    $("avFiltro").addEventListener("change", render);
    $("avBtnRefrescar").addEventListener("click", cargar);
    $("avBtnNuevo").classList.toggle("d-none", !PERM.w);
    $("avBtnNuevo").addEventListener("click", () => abrir(null));
    $("avTabla").addEventListener("click", (e) => {
      const b = e.target.closest("[data-av-abrir]");
      if (b) abrir(parseInt(b.dataset.avAbrir, 10));
    });

    // ---- Modal ----
    $("avBtnRuta").addEventListener("click", () => {
      const t = agregarRuta({});
      numerar();
      t.querySelector("input").focus();
      refrescar();
    });
    $("avBtnContenedor").addEventListener("click", () => {
      const c = agregarContenedor({});
      numerar();
      c.querySelector(".av-num").focus();
      refrescar();
    });
    $("avBtnGuardar").addEventListener("click", guardar);
    $("avBtnEliminar").addEventListener("click", eliminar);
    document.querySelectorAll("#avModal [data-carga-todos]").forEach((b) =>
      b.addEventListener("click", () => {
        const pend = filas().filter((c) => c.dataset.recibido !== "1");
        if (!pend.length) return tostada("info", "Primero agrega contenedores");
        pend.forEach((c) => ponerCarga(c, b.dataset.cargaTodos));
        refrescar();
      })
    );

    $("avRutas").addEventListener("click", (e) => {
      const q = e.target.closest("[data-quitar]");
      if (!q) return;
      q.closest(".av-tramo").remove();
      numerar();
      refrescar();
    });
    $("avContenedores").addEventListener("click", (e) => {
      const cb = e.target.closest(".av-carga [data-carga]");
      if (cb && !cb.disabled) {
        ponerCarga(cb.closest(".av-cont"), cb.dataset.carga);
        refrescar();
        return;
      }
      const q = e.target.closest("[data-quitar]");
      if (q) {
        q.closest("tr").remove();
        numerar();
        refrescar();
        return;
      }
      const r = e.target.closest("[data-recibir]");
      if (r) recibir(parseInt(r.dataset.recibir, 10));
    });
    $("avForm").addEventListener("input", (e) => {
      if (e.target.classList.contains("is-invalid")) e.target.classList.remove("is-invalid");
      refrescar();
    });
    document.addEventListener("imp:recepcion", cargar);
  });

  /* ---------------- Listado ---------------- */
  function cargar() {
    return fetch(base_url + "/Imp_contenedores/getAvisos")
      .then((r) => r.text())
      .then((txt) => {
        let data;
        try {
          data = JSON.parse(txt);
        } catch (e) {
          throw new Error(txt.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim().slice(0, 400) || "Respuesta vacía del servidor");
        }
        if (!Array.isArray(data)) throw new Error((data && data.msg) || "Respuesta inesperada del servidor");
        AV.lista = data;
        render();
      })
      .catch((err) => {
        console.error("getAvisos:", err);
        $("avTabla").innerHTML = `<tr><td colspan="9" class="text-center text-danger py-4">
          No se pudieron cargar los avisos de llegada.<div class="small text-muted mt-1">${h(err.message || err)}</div></td></tr>`;
      });
  }

  function render() {
    const q = $("avBuscar").value.trim().toLowerCase();
    const filtro = $("avFiltro").value;
    const pendientesTotal = AV.lista.reduce((n, a) => n + pendientes(a), 0);
    $("badgeAvPendientes").textContent = pendientesTotal;
    $("badgeAvPendientes").classList.toggle("d-none", !pendientesTotal);

    const items = AV.lista.filter((a) => {
      if (filtro === "pendientes" && pendientes(a) === 0) return false;
      if (filtro === "completos" && pendientes(a) > 0) return false;
      if (!q) return true;
      return [a.embarque, a.consolidado, a.transportista, a.nombre_transportista, a.numeros_referencia, a.contenedores]
        .join(" ")
        .toLowerCase()
        .includes(q);
    });
    if (!items.length) {
      $("avTabla").innerHTML = `<tr><td colspan="9"><div class="rc-empty py-5"><i class="ri-mail-send-line"></i>${
        AV.lista.length ? "No hay avisos con ese filtro." : "Aún no hay avisos de llegada. Registra el primero con «Nuevo aviso de llegada»."
      }</div></td></tr>`;
      return;
    }
    $("avTabla").innerHTML = items
      .map((a) => {
        const total = parseInt(a.total, 10) || 0;
        const rec = parseInt(a.recibidos, 10) || 0;
        const proc = parseInt(a.en_proceso, 10) || 0;
        const eta = (a.etas || "").split(",")[0] || "—";
        const chips = (a.contenedores || "")
          .split(" ")
          .filter(Boolean)
          .map((c) => `<span class="badge bg-light text-body border av-chip">${h(c)}</span>`)
          .join(" ");
        const color = rec === total && total ? "success" : rec || proc ? "info" : "warning";
        return `<tr>
          <td><a href="javascript:void(0)" class="fw-semibold ct-numero-lg" data-av-abrir="${h(a.idaviso)}">${h(a.embarque)}</a></td>
          <td class="ct-numero-lg">${h(a.consolidado || "—")}</td>
          <td class="text-nowrap">${h(a.fecha_aviso_fmt)}</td>
          <td>${h(a.transportista || "—")}${a.nombre_transportista ? `<div class="small text-muted">${h(a.nombre_transportista)}</div>` : ""}</td>
          <td class="small">${h(a.numeros_referencia || "—")}</td>
          <td class="text-nowrap">${h(eta)}</td>
          <td style="max-width:280px">${chips}${cargaTxt(a)}</td>
          <td class="text-center"><span class="badge bg-${color}-subtle text-${color} fs-12">${rec} / ${total}</span>${
          proc ? `<div class="small text-muted">${proc} en proceso</div>` : ""
        }</td>
          <td class="text-end"><button class="btn btn-sm btn-soft-primary" data-av-abrir="${h(a.idaviso)}"><i class="ri-eye-line"></i> Ver</button></td>
        </tr>`;
      })
      .join("");
  }

  const cargaTxt = (a) => {
    const cab = parseInt(a.cabinas, 10) || 0;
    const cha = parseInt(a.chasis, 10) || 0;
    const t = [cab ? `${cab} cabina${cab > 1 ? "s" : ""}` : "", cha ? `${cha} chasis` : ""].filter(Boolean).join(" · ");
    return t
      ? `<div class="mt-1">${cab ? `<span class="ct-pill-carga cabina py-0 px-2 small">${cab} cabina${cab > 1 ? "s" : ""}</span> ` : ""}${
          cha ? `<span class="ct-pill-carga chasis py-0 px-2 small">${cha} chasis</span>` : ""
        }</div>`
      : "";
  };

  const pendientes = (a) => (parseInt(a.total, 10) || 0) - (parseInt(a.recibidos, 10) || 0) - (parseInt(a.en_proceso, 10) || 0);

  /* ---------------- Modal ---------------- */
  const filas = () => Array.from($("avContenedores").querySelectorAll(".av-cont"));
  const tramos = () => Array.from($("avRutas").querySelectorAll(".av-tramo"));

  async function abrir(id) {
    AV.actual = null;
    $("avForm").reset();
    $("avForm").querySelectorAll(".is-invalid").forEach((x) => x.classList.remove("is-invalid"));
    $("avId").value = 0;
    $("avRutas").innerHTML = "";
    $("avContenedores").innerHTML = "";
    $("avArchivoActual").innerHTML = "";
    $("avArchivoIdActual").innerHTML = "";
    $("avInfoRegistro").textContent = "";

    if (id) {
      const data = await getJSON(base_url + "/Imp_contenedores/getAviso/" + id).catch(() => null);
      if (!data || !data.status) return aviso("error", "Aviso de llegada", (data && data.msg) || "No se pudo cargar el aviso.");
      AV.actual = data;
      const a = data.aviso;
      $("avId").value = a.idaviso;
      $("avEmbarque").value = a.embarque || "";
      $("avConsolidado").value = a.consolidado || "";
      $("avFecha").value = a.fecha_aviso_input || "";
      $("avBultos").value = a.bultos || "";
      $("avTransportista").value = a.transportista || "";
      $("avNombreTransp").value = a.nombre_transportista || "";
      $("avIdentificacion").value = a.identificacion_oficial || "";
      $("avReferencia").value = a.numeros_referencia || "";
      $("avObs").value = a.observaciones || "";
      $("avArchivoActual").innerHTML = enlace(a.archivo_aviso, a.archivo_aviso_nombre, "Ver PDF adjunto");
      $("avArchivoIdActual").innerHTML = enlace(a.archivo_identificacion, a.archivo_identificacion_nombre, "Ver identificación adjunta");
      $("avInfoRegistro").textContent = `Registró ${a.usuario_nombre || "-"} · aviso del ${a.fecha_aviso_fmt || ""}`;
      (data.rutas || []).forEach(agregarRuta);
      (data.contenedores || []).forEach(agregarContenedor);
      if (!tramos().length) agregarRuta({});
    } else {
      const ahora = new Date();
      ahora.setMinutes(ahora.getMinutes() - ahora.getTimezoneOffset());
      $("avFecha").value = ahora.toISOString().slice(0, 16);
      agregarRuta({});
    }

    AV.editable = id ? !!PERM.u : !!PERM.w;
    const recibidos = filas().some((c) => c.dataset.recibido === "1");
    $("avBtnEliminar").classList.toggle("d-none", !id || !PERM.d || recibidos);
    aplicarEditable();
    numerar();
    refrescar();
    bootstrap.Modal.getOrCreateInstance($("avModal")).show();
    document.querySelector("#avModal .modal-body").scrollTop = 0;
    if (!id) setTimeout(() => $("avEmbarque").focus(), 350);
  }

  const enlace = (ruta, nombre, texto) =>
    ruta
      ? `<a target="_blank" href="${UPLOADS()}${encodeURIComponent(ruta)}"><i class="ri-attachment-2"></i> ${h(texto)}</a> <span class="text-muted">· ${h(nombre || "")} (si eliges otro, se reemplaza)</span>`
      : "";

  function aplicarEditable() {
    const ed = AV.editable;
    $("avForm")
      .querySelectorAll("input, select, textarea")
      .forEach((el) => {
        if (el.type === "hidden") return;
        el.disabled = !ed || el.dataset.bloqueado === "1";
      });
    document.querySelectorAll("#avModal .av-editable").forEach((el) => el.classList.toggle("d-none", !ed));
    filas().forEach(aplicarEditableCont);
    tramos().forEach((t) => t.querySelectorAll("[data-quitar]").forEach((b) => b.classList.toggle("d-none", !ed)));
    $("avModalSub").textContent = AV.actual
      ? `Registró ${AV.actual.aviso.usuario_nombre || "-"} · aviso del ${AV.actual.aviso.fecha_aviso_fmt || ""}`
      : "Captura los datos tal como vienen en el aviso del agente.";
    $("avModalTitulo").textContent = AV.actual
      ? `Aviso de llegada · Embarque ${AV.actual.aviso.embarque}${ed ? "" : " (solo consulta)"}`
      : "Nuevo aviso de llegada";
  }

  /* ---------- Tramos de ruta ---------- */
  function agregarRuta(r) {
    const d = document.createElement("div");
    d.className = "av-tramo";
    const c = (k, label, ph = "", tipo = "text", col = "col-md-3") =>
      `<div class="${col}"><label class="form-label">${label}</label>
        <input type="${tipo}" class="form-control form-control-sm" data-k="${k}" value="${h(r[k] || "")}" placeholder="${h(ph)}" maxlength="${
        k === "modo" ? 50 : 150
      }"></div>`;
    d.innerHTML = `
      <div class="av-tramo-tit"><span class="badge bg-primary-subtle text-primary" data-tit>Tramo</span>
        <button type="button" class="btn btn-sm btn-ghost-danger ms-auto py-0" data-quitar><i class="ri-delete-bin-line align-middle"></i> Quitar</button></div>
      <div class="row g-2 mb-2">
        ${c("modo", "Modo", "SEA", "text", "col-md-2")}${c("buque", "Buque", "KMTC SHENZHEN")}${c("viaje", "Viaje", "2509E", "text", "col-md-2")}
        ${c("imo", "IMO (Lloyds)", "9626417", "text", "col-md-2")}${c("transportista", "Transportista", "KMTC KOREA MARINE")}
      </div>
      <div class="row g-2 mb-2">
        ${c("puerto_carga", "Puerto de carga", "CNQDG = Qingdao Pt", "text", "col")}
        <div class="col-auto av-flecha"><i class="ri-arrow-right-line"></i></div>
        ${c("puerto_descarga", "Puerto de descarga", "MXZLO = Manzanillo", "text", "col")}
      </div>
      <div class="row g-2">
        ${c("etd", "Salida estimada (ETD)", "", "date")}${c("eta", "Llegada estimada (ETA)", "", "date")}
        ${c("atd", "Salida real (ATD)", "", "date")}${c("ata", "Llegada real (ATA)", "", "date")}
      </div>`;
    $("avRutas").appendChild(d);
    if (!AV.editable) d.querySelectorAll("input").forEach((x) => (x.disabled = true));
    return d;
  }

  /* ---------- Contenedores ---------- */
  function agregarContenedor(c) {
    const d = document.createElement("tr");
    d.className = "av-cont";
    d.dataset.id = c.idavisocont || 0;
    const recibido = !!c.idcontenedor;
    d.dataset.recibido = recibido ? "1" : "0";
    if (recibido) d.classList.add("av-recibido");
    const est = EST_RCT[c.estatus_recepcion] || { t: c.estatus_recepcion, c: "secondary" };
    const estado = recibido
      ? `<span class="badge bg-${est.c}-subtle text-${est.c}">${h(est.t)}</span>
         <div class="fs-11 text-muted mt-1">${h(c.folio || "")}${c.vin_origen ? "<br>" + h(c.vin_origen) : ""}</div>`
      : c.idavisocont && PERM.w
      ? `<button type="button" class="btn btn-sm btn-success w-100" data-recibir="${h(c.idavisocont)}"><i class="ri-inbox-archive-line align-middle"></i> Recibir</button>`
      : `<span class="fs-11 text-muted">Se recibe al guardar</span>`;
    const campo = (k, ph, v = c[k], cls = "", tdCls = "") =>
      `<td class="${tdCls}"><input type="text" class="form-control form-control-sm ${cls}" data-k="${k}" value="${h(v ?? "")}" placeholder="${h(ph)}"${
        recibido && k === "numero_contenedor" ? ' data-bloqueado="1"' : ""
      }${k === "numero_contenedor" ? ' maxlength="13"' : ""}></td>`;
    d.innerHTML = `
      <td class="text-muted fw-medium" data-tit>1</td>
      ${campo("numero_contenedor", "BEAU4860190", c.numero_contenedor, "av-num av-mono text-uppercase")}
      <td><input type="hidden" data-k="carga" value="">
        <div class="av-carga">
          <button type="button" class="btn btn-sm" data-carga="cabina"><i class="ri-truck-line align-middle"></i> Cabina</button>
          <button type="button" class="btn btn-sm" data-carga="chasis"><i class="ri-road-map-line align-middle"></i> Chasis</button>
        </div></td>
      ${campo("sello", "CF728230")}${campo("tipo", "40HC FCL")}${campo("peso", "5826", num(c.peso), "", "text-end")}${campo("volumen", "27.79", num(c.volumen), "", "text-end")}${campo(
      "bultos",
      "4 PKG"
    )}
      <td>${estado}</td>
      <td class="av-editable"><button type="button" class="btn btn-sm btn-ghost-danger p-1" data-quitar title="Quitar contenedor"><i class="ri-delete-bin-line fs-16"></i></button></td>`;
    $("avContenedores").appendChild(d);
    ponerCarga(d, c.carga || "");
    aplicarEditableCont(d);
    return d;
  }

  /** Marca cabina / chasis en la tarjeta (botón relleno + franja de color) */
  function ponerCarga(card, v) {
    card.querySelector('[data-k="carga"]').value = v;
    card.querySelectorAll(".av-carga [data-carga]").forEach((b) => b.classList.toggle("active", b.dataset.carga === v));
    card.classList.toggle("av-cab", v === "cabina");
    card.classList.toggle("av-cha", v === "chasis");
    card.classList.toggle("av-sin-carga", !v);
  }

  function aplicarEditableCont(card) {
    const ed = AV.editable;
    const rec = card.dataset.recibido === "1";
    card.querySelectorAll("input").forEach((el) => {
      if (el.type !== "hidden") el.disabled = !ed || el.dataset.bloqueado === "1";
    });
    card.querySelectorAll(".av-carga [data-carga]").forEach((b) => (b.disabled = !ed || rec));
    card.querySelectorAll("[data-quitar]").forEach((b) => b.classList.toggle("d-none", !ed || rec));
  }

  function numerar() {
    filas().forEach((c, k) => (c.querySelector("[data-tit]").textContent = k + 1));
    const ts = tramos();
    ts.forEach((t, k) => {
      t.querySelector("[data-tit]").textContent = ts.length > 1 ? `Tramo ${k + 1}` : "Tramo";
      t.querySelector("[data-quitar]").classList.toggle("d-none", !AV.editable || ts.length === 1);
    });
    if (!filas().length) {
      $("avContenedores").innerHTML = `<tr class="av-vacio"><td colspan="10" class="text-center text-muted py-4">
        <i class="ri-ship-2-line fs-24 d-block opacity-50"></i>Aún no hay contenedores. Usa <strong>Agregar contenedor</strong>.</td></tr>`;
    } else {
      const v = $("avContenedores").querySelector(".av-vacio");
      if (v) v.remove();
    }
  }

  /* ---------- Resumen en vivo (encabezado, pasos y pie) ---------- */
  function refrescar() {
    const cs = filas();
    const cab = cs.filter((c) => c.querySelector('[data-k="carga"]').value === "cabina").length;
    const cha = cs.filter((c) => c.querySelector('[data-k="carga"]').value === "chasis").length;
    const sin = cs.filter((c) => !c.querySelector('[data-k="carga"]').value).length;
    const etas = tramos()
      .map((t) => t.querySelector('[data-k="eta"]').value)
      .filter(Boolean);
    const eta = etas.length ? etas[etas.length - 1].split("-").reverse().join("/") : "—";
    $("avTotalCont").textContent = cs.length;
    const kpi = (lbl, val, icono, color, cls = "") =>
      `<div class="col-6 col-md-3"><div class="card av-card av-kpi mb-0 h-100 ${cls}"><div class="card-body d-flex align-items-center gap-3">
        <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-${color}-subtle text-${color} rounded-circle fs-3"><i class="${icono}"></i></span></div>
        <div><div class="av-kpi-lbl">${lbl}</div><p class="av-kpi-val">${val}</p></div></div></div></div>`;
    $("avResumen").innerHTML =
      kpi("Contenedores", cs.length, "ri-ship-2-line", "primary") +
      kpi("Cabinas", cab, "ri-truck-line", "info") +
      kpi("Chasis", cha, "ri-road-map-line", "warning") +
      (sin
        ? kpi("Sin cabina / chasis", sin, "ri-error-warning-line", "danger", "falta")
        : kpi("ETA", h(eta), "ri-calendar-event-line", "success"));

    // Totales de peso y volumen
    const suma = (k) =>
      cs.reduce((t, c) => t + (parseFloat((c.querySelector(`[data-k="${k}"]`).value || "").replace(/,/g, "")) || 0), 0);
    const fmt = (n) => n.toLocaleString("es-MX", { maximumFractionDigits: 3 });
    $("avTotPeso").textContent = fmt(suma("peso")) + " kg";
    $("avTotVol").textContent = fmt(suma("volumen")) + " m³";
    $("avPie").className = "small me-2 d-none d-md-inline " + (!cs.length || sin ? "text-danger" : "text-success");
    $("avPie").textContent = !cs.length
      ? "Agrega al menos un contenedor."
      : sin
      ? `Falta indicar cabina o chasis en ${sin} contenedor(es).`
      : `${cs.length} contenedor(es): ${[cab ? cab + " cabina(s)" : "", cha ? cha + " chasis" : ""].filter(Boolean).join(" y ")}.`;
  }

  /* ---------------- Guardar / eliminar ---------------- */
  function leer(items, conId) {
    return items.map((el) => {
      const o = conId ? { idavisocont: parseInt(el.dataset.id || "0", 10) } : {};
      el.querySelectorAll("[data-k]").forEach((x) => (o[x.dataset.k] = x.value.trim()));
      return o;
    });
  }

  function marcarError(el, titulo, texto) {
    el.classList.add("is-invalid");
    el.scrollIntoView({ behavior: "smooth", block: "center" });
    setTimeout(() => el.focus && el.focus(), 300);
    tostada("warning", texto || titulo);
  }

  async function guardar() {
    if (!AV.editable) return;
    if (!$("avEmbarque").value.trim()) return marcarError($("avEmbarque"), "Embarque", "Captura el número de embarque");
    if (!$("avFecha").value) return marcarError($("avFecha"), "Fecha", "Captura la fecha del aviso");
    const cs = filas().filter((c) => c.querySelector(".av-num").value.trim());
    if (!cs.length) {
      $("avContenedores").scrollIntoView({ behavior: "smooth", block: "center" });
      return aviso("warning", "Contenedores", "Agrega al menos un contenedor al aviso.");
    }
    for (const c of cs) {
      const inp = c.querySelector(".av-num");
      inp.value = inp.value.replace(/[^A-Za-z0-9]/g, "").toUpperCase();
      if (!/^[A-Z]{4}[0-9]{7}$/.test(inp.value)) return marcarError(inp, "Contenedor", `${inp.value}: 4 letras y 7 dígitos`);
      if (!c.querySelector('[data-k="carga"]').value) {
        c.scrollIntoView({ behavior: "smooth", block: "center" });
        return tostada("warning", `Indica si ${inp.value} trae CABINA o CHASIS`);
      }
    }

    const fd = new FormData($("avForm"));
    fd.set("rutas", JSON.stringify(leer(tramos(), false)));
    fd.set("contenedores", JSON.stringify(leer(cs, true)));
    const btn = $("avBtnGuardar");
    btn.disabled = true;
    Swal.fire({ title: "Guardando...", allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    try {
      const res = await fetch(base_url + "/Imp_contenedores/guardarAviso", { method: "POST", body: fd }).then((r) => r.json());
      Swal.close();
      if (!res.status) return aviso("error", "No se guardó", res.msg);
      bootstrap.Modal.getOrCreateInstance($("avModal")).hide();
      tostada("success", res.msg);
      await cargar();
    } catch (err) {
      Swal.close();
      aviso("error", "Error", "No se pudo comunicar con el servidor.");
    } finally {
      btn.disabled = false;
    }
  }

  async function eliminar() {
    const id = parseInt($("avId").value || "0", 10);
    if (!id) return;
    const r = await Swal.fire({
      icon: "warning",
      title: "Eliminar aviso de llegada",
      text: `Se eliminará el aviso ${$("avEmbarque").value} y sus contenedores por recibir. ¿Continuar?`,
      showCancelButton: true,
      confirmButtonText: "Sí, eliminar",
      cancelButtonText: "Cancelar",
      confirmButtonColor: "#f06548",
    });
    if (!r.isConfirmed) return;
    const fd = new FormData();
    fd.append("idaviso", id);
    const res = await fetch(base_url + "/Imp_contenedores/eliminarAviso", { method: "POST", body: fd })
      .then((x) => x.json())
      .catch(() => null);
    if (!res || !res.status) return aviso("error", "No se eliminó", (res && res.msg) || "Error de comunicación.");
    bootstrap.Modal.getOrCreateInstance($("avModal")).hide();
    tostada("success", res.msg);
    cargar();
  }

  async function recibir(idAvisoCont) {
    bootstrap.Modal.getOrCreateInstance($("avModal")).hide();
    if (typeof window.CTRecibirAviso === "function") await window.CTRecibirAviso(idAvisoCont);
  }
})();
