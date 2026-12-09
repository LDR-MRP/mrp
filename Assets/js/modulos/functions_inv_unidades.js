/* Inventario de unidades PT (productos tipo P).
 * Una sola carga (getDatos) y todo se calcula en el navegador:
 *  - Por unidad: matriz sublínea > modelo > año [> color] × almacén (como el Excel de inventario).
 *  - Por almacén: una tarjeta por almacén con los modelos que tiene.
 *  - Listado de VIN.
 * Clic en cualquier número abre el panel lateral con los VIN que lo forman.
 * Excel: botones html5 de DataTables (jszip viene en el footer). PDF: reportePDF en el servidor. */
document.addEventListener("DOMContentLoaded", function () {
  const esc = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  const fmt = (n) => Number(n || 0).toLocaleString("es-MX");
  const byId = (id) => document.getElementById(id);
  const corto = (cve) => String(cve).replace(/^PL\d{2}-ALM-/, "");
  // Nombre de planta tal como viene de mrp_planta (wms_almacenes.plantaid); se llena al cargar
  const nombresPlanta = {};
  const nombrePlanta = (p) => nombresPlanta[p] || (p === "SIN" ? "Sin planta asignada" : String(p));
  const anioDe = (u) => String(u.anio ?? "S/A");
  const colorDe = (u) => u.color || "Sin color";
  const plural = (n, s, p) => `${fmt(n)} ${n === 1 ? s : p || s + "s"}`;
  const sinMovimiento = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  // Paleta categórica fija para sublíneas (mismo color en KPIs, filtros, barras y encabezados)
  const PALETA = ["#25a0e2", "#0ab39c", "#f7b84b", "#6559cc", "#f06548", "#e83e8c", "#20c997", "#405189", "#fd7e14", "#878a99"];
  const COLORES_UNIDAD = {
    blanco: "#ffffff", blanca: "#ffffff", negro: "#222222", rojo: "#d63939", azul: "#2c6ecb", gris: "#9aa0a6",
    plata: "#c7cbd1", naranja: "#f08c00", verde: "#2f9e44", amarillo: "#fcc419", cafe: "#8d6e63", "café": "#8d6e63",
  };
  const dot = (c) => {
    const hex = COLORES_UNIDAD[String(c).toLowerCase()] || "transparent";
    return `<span class="iu-dot" style="background:${hex}${hex === "transparent" ? ";border-style:dashed" : ""}"></span>`;
  };
  const vacio = (titulo, texto) =>
    `<div class="iu-vacio"><div class="ico"><i class="ri-inbox-2-line"></i></div><h6>${titulo}</h6><div class="fs-13">${texto}</div>` +
    `<button type="button" class="btn btn-sm btn-soft-primary mt-3" data-accion="limpiar"><i class="ri-filter-off-line align-bottom me-1"></i>Limpiar filtros</button></div>`;

  let datos = [];
  let transito = []; // Order delivery plan por producto y mes de carga (sin entrada al inventario)
  let contratosODP = []; // mismo plan, por contrato (detalle)
  let ordenSub = [];
  const colorSub = {};
  let dtListado = null;

  // alms: null = todos los almacenes; Set = solo esos ids (String(almacenid), "null" = sin almacén)
  const estado = { vista: "unidad", q: "", subs: new Set(), anios: new Set(), color: "", alms: null, porColor: false };
  let catalogoAlm = []; // wms_almacenes activos con planta y banderas pt / facturable
  const almKey = (u) => String(u.almacenid ?? "null");
  try {
    const v = localStorage.getItem("iu_vista");
    if (["unidad", "almacen", "listado", "transito", "salidas"].includes(v)) estado.vista = v;
    estado.porColor = localStorage.getItem("iu_porColor") === "1";
  } catch (e) {}

  const rankSub = (s) => {
    const i = ordenSub.indexOf(s);
    return i === -1 ? 99 : i;
  };
  const cmpSub = (a, b) => rankSub(a) - rankSub(b) || String(a).localeCompare(String(b));
  // Plantas en orden de clave (PL01, PL02…), luego "En tránsito" y "Sin planta asignada" al final
  const sinPlanta = (p) => p === "SIN" || p === "OTROS" || p === "TRANSITO";
  const rankPlanta = (p) => (p === "TRANSITO" ? 1 : p === "SIN" || p === "OTROS" ? 2 : 0);
  const cmpPlanta = (a, b) => rankPlanta(a) - rankPlanta(b) || String(a).localeCompare(String(b));
  const esTransito = (u) => String(u.en_transito) === "1";
  const badgeTransito = (u) => (esTransito(u) ? '<span class="badge bg-warning-subtle text-warning ms-1">En tránsito</span>' : "");

  /* ---------------- Utilidades de UI ---------------- */
  // Cuenta animada del valor anterior al nuevo
  function animarNumero(el, valor) {
    const desde = Number(el.dataset.v || 0);
    el.dataset.v = valor;
    if (sinMovimiento || desde === valor) {
      el.textContent = fmt(valor);
      return;
    }
    const t0 = performance.now();
    const dur = 450;
    const paso = (t) => {
      const p = Math.min(1, (t - t0) / dur);
      const e = 1 - Math.pow(1 - p, 3);
      el.textContent = fmt(Math.round(desde + (valor - desde) * e));
      if (p < 1 && Number(el.dataset.v) === valor) requestAnimationFrame(paso);
    };
    requestAnimationFrame(paso);
  }

  let tToast;
  function aviso(msg) {
    const t = byId("iuToast");
    t.innerHTML = `<i class="ri-checkbox-circle-line align-bottom me-1"></i>${esc(msg)}`;
    t.classList.add("on");
    clearTimeout(tToast);
    tToast = setTimeout(() => t.classList.remove("on"), 1800);
  }

  function copiar(texto, msg) {
    const ok = () => aviso(msg || "Copiado al portapapeles");
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(texto).then(ok, () => copiarViejo(texto, ok));
    } else copiarViejo(texto, ok);
  }
  function copiarViejo(texto, ok) {
    const ta = document.createElement("textarea");
    ta.value = texto;
    ta.style.cssText = "position:fixed;left:-9999px";
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand("copy");
      ok();
    } catch (e) {}
    ta.remove();
  }
  const esSinVin = (u) => String(u.sin_vin) === "1";
  // Unidades de XIAN / VELCEN: se controlan por existencia, todavía sin VIN
  const vinHtml = (u) => (esSinVin(u) ? '<span class="badge bg-secondary-subtle text-secondary">Sin VIN</span>' : `<span class="iu-vin">${esc(u.numero_serie)}</span>${btnCopiar(u.numero_serie)}`);
  const btnCopiar = (vin) => `<button type="button" class="iu-copy" data-copiar="${esc(vin)}" title="Copiar VIN"><i class="ri-file-copy-line"></i></button>`;

  /* ---------------- Filtros ---------------- */
  function pasa(u, ignorar) {
    if (ignorar !== "subs" && estado.subs.size && !estado.subs.has(u.sublinea)) return false;
    if (ignorar !== "anios" && estado.anios.size && !estado.anios.has(anioDe(u))) return false;
    if (ignorar !== "color" && estado.color && colorDe(u) !== estado.color) return false;
    if (ignorar !== "alms" && estado.alms && !estado.alms.has(almKey(u))) return false;
    if (estado.q) {
      const t = (u.cve_articulo + " " + u.descripcion + " " + u.numero_serie + " " + u.sublinea).toLowerCase();
      if (!t.includes(estado.q)) return false;
    }
    return true;
  }
  const filtrados = () => datos.filter((u) => pasa(u));

  function contarPor(lista, fn) {
    const m = new Map();
    lista.forEach((u) => {
      const k = fn(u);
      m.set(k, (m.get(k) || 0) + 1);
    });
    return m;
  }

  // Opciones de los desplegables de Sublínea, Año y Color: el número es lo que habría con los demás filtros
  const opcion = (attr, valor, on, texto, n, extra = "", radio = false) =>
    `<button type="button" class="iu-opt ${radio ? "radio" : ""} ${on ? "on" : ""} ${n ? "" : "vacio"}" ${attr}="${esc(valor)}" aria-pressed="${on}"><span class="ck"></span>${extra}<span class="nm">${texto}</span><span class="n">${fmt(n)}</span></button>`;
  function pintarChips() {
    const cSub = contarPor(datos.filter((u) => pasa(u, "subs")), (u) => u.sublinea);
    byId("fSublineas").innerHTML = [...new Set(datos.map((u) => u.sublinea))]
      .sort(cmpSub)
      .map((s) => opcion("data-sub", s, estado.subs.has(s), esc(s), cSub.get(s) || 0, `<span class="sw" style="background:${colorSub[s]}"></span>`))
      .join("");
    const cAn = contarPor(datos.filter((u) => pasa(u, "anios")), anioDe);
    byId("fAnios").innerHTML = [...new Set(datos.map(anioDe))]
      .sort()
      .reverse()
      .map((a) => opcion("data-anio", a, estado.anios.has(a), a === "S/A" ? "Sin año" : esc(a), cAn.get(a) || 0))
      .join("");
    const cCol = contarPor(datos.filter((u) => pasa(u, "color")), colorDe);
    const colores = [...new Set(datos.map(colorDe))].sort();
    byId("fColorLista").innerHTML =
      opcion("data-color", "", !estado.color, "Todos", datos.filter((u) => pasa(u, "color")).length, "", true) +
      colores.map((c) => opcion("data-color", c, estado.color === c, esc(c), cCol.get(c) || 0, dot(c), true)).join("");
  }

  // Texto de cada botón de filtro y botón "Limpiar filtros"
  function pintarActivos() {
    const resumen = (set, todos, orden) => {
      if (!set.size) return todos;
      const v = [...set].sort(orden);
      return v.length <= 2 ? v.join(", ") : `${v[0]} +${v.length - 1}`;
    };
    const fija = (btn, txt, valor, activo) => {
      byId(txt).textContent = valor;
      byId(btn).classList.toggle("activo", activo);
    };
    fija("btnAlmSel", "almSelTxt", estado.alms ? textoSeleccionAlm() : "Todos", !!estado.alms);
    fija("btnSub", "subTxt", resumen(estado.subs, "Todas", cmpSub), estado.subs.size > 0);
    fija("btnAnio", "anioTxt", resumen(estado.anios, "Todos", (a, b) => String(b).localeCompare(String(a))), estado.anios.size > 0);
    fija("btnColor", "colorTxt", estado.color || "Todos", !!estado.color);
    const hay = estado.q || estado.subs.size || estado.anios.size || estado.alms || estado.color;
    byId("btnLimpiar").classList.toggle("d-none", !hay);
  }

  /* ---------------- KPIs ---------------- */
  function pintarKpis(lista) {
    animarNumero(byId("kUnidades"), lista.length);
    const sinVin = lista.filter(esSinVin).length;
    byId("kUnidadesSub").textContent = sinVin ? `${fmt(lista.length - sinVin)} con VIN · ${fmt(sinVin)} sin VIN` : "Todas con VIN";
    animarNumero(byId("kPorLlegar"), transitoFiltrado().reduce((s, t) => s + Number(t.qty || 0), 0));
    const modelos = new Set(lista.map((u) => u.inventarioid));
    const subs = new Set(lista.map((u) => u.sublinea));
    animarNumero(byId("kModelos"), modelos.size);
    byId("kModelosSub").textContent = subs.size ? `en ${plural(subs.size, "sublínea")}` : "Sin modelos con estos filtros";
    const alms = new Set(lista.map(almKey));
    const plantas = new Set(lista.map((u) => u.planta));
    animarNumero(byId("kAlmacenes"), alms.size);
    byId("kAlmacenesSub").textContent = plantas.size ? `en ${plural(plantas.size, "planta")}` : "";
    byId("kAlmacenesSub").title = [...plantas].sort(cmpPlanta).map(nombrePlanta).join(" · ");
  }

  /* ---------------- Vista: por unidad (matriz) ---------------- */
  // Almacenes (columnas) presentes en la lista, ordenados por planta
  function columnasAlmacen(lista) {
    const m = new Map();
    lista.forEach((u) => m.set(String(u.almacenid), { id: String(u.almacenid), cve: u.cve_almacen, desc: u.almacen, planta: u.planta }));
    return [...m.values()].sort((a, b) => cmpPlanta(a.planta, b.planta) || a.cve.localeCompare(b.cve));
  }
  const claveFila = (u) => u.sublinea + "|" + u.inventarioid + "|" + anioDe(u) + (estado.porColor ? "|" + colorDe(u) : "");

  function armarFilas(lista) {
    const filas = new Map();
    lista.forEach((u) => {
      const k = claveFila(u);
      if (!filas.has(k))
        filas.set(k, {
          k, sub: u.sublinea, subDesc: u.sublinea_desc, cve: u.cve_articulo,
          modelo: u.descripcion, anio: anioDe(u), color: colorDe(u), alm: {}, total: 0,
        });
      const f = filas.get(k);
      f.alm[u.almacenid] = (f.alm[u.almacenid] || 0) + 1;
      f.total++;
    });
    return [...filas.values()].sort(
      (a, b) => cmpSub(a.sub, b.sub) || a.modelo.localeCompare(b.modelo) || a.anio.localeCompare(b.anio) || a.color.localeCompare(b.color),
    );
  }

  // Sombreado según cantidad: ayuda a ver de un vistazo dónde se concentra el inventario
  const alfaTinte = (v, max) => (0.05 + (0.3 * v) / max).toFixed(3);
  byId("heatLeg").innerHTML = [1, 2, 3, 4, 5].map((i) => `<i style="background:rgba(var(--vz-primary-rgb),${alfaTinte(i, 5)})"></i>`).join("");

  // Sublíneas contraídas en la matriz. Al entrar, todas inician contraídas (se llena en la primera carga).
  const cerradas = new Set();
  let primeraCarga = true;
  function pintarMatriz(lista) {
    const t = byId("tMatriz");
    byId("mBar").classList.toggle("invisible", !lista.length);
    if (!lista.length) {
      t.innerHTML = `<tbody><tr><td>${vacio("No hay unidades con esos filtros", "Prueba quitando algún filtro o cambiando la búsqueda.")}</td></tr></tbody>`;
      return;
    }
    const cols = columnasAlmacen(lista);
    const filas = armarFilas(lista);
    const max = Math.max(...filas.flatMap((f) => Object.values(f.alm)));
    const tinte = (v) => `background-color:rgba(var(--vz-primary-rgb),${alfaTinte(v, max)})`;

    const plantas = [];
    cols.forEach((c, i) => {
      if (!plantas.length || plantas[plantas.length - 1].p !== c.planta) plantas.push({ p: c.planta, n: 0, i });
      plantas[plantas.length - 1].n++;
    });
    const iniPl = new Set(plantas.map((p) => p.i));

    let h = '<thead><tr class="plantas"><th class="col-mod"></th>';
    plantas.forEach((p) => (h += `<th class="pl" colspan="${p.n}" title="${esc(p.p)}">${esc(nombrePlanta(p.p))}</th>`));
    h += '<th class="ini-pl"></th></tr><tr class="cols"><th class="col-mod">Modelo · año' + (estado.porColor ? " · color" : "") + "</th>";
    cols.forEach(
      (c, i) => (h += `<th class="num${iniPl.has(i) ? " ini-pl" : ""}" data-c="${c.id}" title="${esc(c.cve)} · ${esc(c.desc)}">${esc(corto(c.cve))}</th>`),
    );
    h += '<th class="num ini-pl" data-c="tot">Total</th></tr></thead><tbody>';

    const celdas = (vals, total, clic) =>
      cols
        .map((c, i) => {
          const v = vals[c.id] || 0;
          const cls = "num" + (iniPl.has(i) ? " ini-pl" : "") + (v && clic ? " cel" : "");
          const attr = v && clic ? ` style="${tinte(v)}" title="${esc(c.cve)}: ${fmt(v)} — clic para ver VIN"` : "";
          return `<td class="${cls}" data-alm="${c.id}"${attr}>${v ? fmt(v) : '<span class="cero">–</span>'}</td>`;
        })
        .join("") + `<td class="num ini-pl col-tot" data-alm="tot">${fmt(total)}</td>`;

    let sub = null;
    const totCol = {};
    filas.forEach((f) => {
      if (f.sub !== sub) {
        sub = f.sub;
        const delSub = filas.filter((x) => x.sub === sub);
        const st = {};
        delSub.forEach((x) => Object.entries(x.alm).forEach(([a, v]) => (st[a] = (st[a] || 0) + v)));
        h += `<tr class="sub${cerradas.has(sub) ? " cerrado" : ""}" data-sub="${esc(sub)}" style="--iu-sc:${colorSub[sub]}"><td class="col-mod"><span class="caret"><i class="ri-arrow-down-s-line"></i></span><span class="iu-dot" style="background:${colorSub[sub]};border:0;margin-right:.45rem"></span>${esc(sub)}<span class="cnt">${esc(f.subDesc)} · ${plural(delSub.length, "renglón", "renglones")}</span></td>${celdas(st, delSub.reduce((s, x) => s + x.total, 0), false)}</tr>`;
      }
      Object.entries(f.alm).forEach(([a, v]) => (totCol[a] = (totCol[a] || 0) + v));
      h += `<tr class="fila${cerradas.has(sub) ? " d-none" : ""}" data-sub="${esc(sub)}" data-k="${esc(f.k)}"><td class="col-mod" title="Ver todas las unidades de este modelo"><span class="iu-mod-nom">${esc(f.modelo)}</span><span class="iu-anio">${esc(f.anio)}</span>${
        estado.porColor ? `<span class="iu-color">${dot(f.color)}${esc(f.color)}</span>` : ""
      }<span class="iu-mod-cve">${esc(f.cve)}</span></td>${celdas(f.alm, f.total, true)}</tr>`;
    });
    h += `</tbody><tfoot><tr><td class="col-mod">TOTAL GENERAL</td>${celdas(totCol, lista.length, false)}</tr></tfoot>`;
    t.innerHTML = h;
  }

  function alternarSub(s, cerrar) {
    if (cerrar) cerradas.add(s);
    else cerradas.delete(s);
    const t = byId("tMatriz");
    t.querySelectorAll("tr.sub").forEach((r) => {
      if (r.dataset.sub === s) r.classList.toggle("cerrado", cerrar);
    });
    t.querySelectorAll("tr.fila").forEach((r) => {
      if (r.dataset.sub === s) r.classList.toggle("d-none", cerrar);
    });
  }
  byId("btnExpandir").addEventListener("click", () => [...cerradas].forEach((s) => alternarSub(s, false)));
  byId("btnContraer").addEventListener("click", () =>
    byId("tMatriz").querySelectorAll("tr.sub").forEach((r) => alternarSub(r.dataset.sub, true)),
  );

  // Resalta el encabezado del almacén bajo el cursor (lectura de columna)
  let colHl = null;
  byId("tMatriz").addEventListener("mouseover", (e) => {
    const td = e.target.closest("td[data-alm]");
    const c = td ? td.dataset.alm : null;
    if (c === colHl) return;
    const t = byId("tMatriz");
    if (colHl) t.querySelectorAll(`th[data-c="${colHl}"]`).forEach((th) => th.classList.remove("hl"));
    colHl = c;
    if (c) t.querySelectorAll(`th[data-c="${c}"]`).forEach((th) => th.classList.add("hl"));
  });
  byId("tMatriz").addEventListener("mouseleave", () => {
    if (colHl) byId("tMatriz").querySelectorAll(`th[data-c="${colHl}"]`).forEach((th) => th.classList.remove("hl"));
    colHl = null;
  });

  byId("tMatriz").addEventListener("click", (e) => {
    const subRow = e.target.closest("tr.sub");
    if (subRow) {
      alternarSub(subRow.dataset.sub, !cerradas.has(subRow.dataset.sub));
      return;
    }
    const fila = e.target.closest("tr.fila");
    if (!fila) return;
    const cel = e.target.closest("td.cel");
    if (!cel && !e.target.closest("td.col-mod")) return;
    const k = fila.dataset.k;
    const lista = filtrados().filter((u) => claveFila(u) === k && (!cel || String(u.almacenid) === cel.dataset.alm));
    if (!lista.length) return;
    const u0 = lista[0];
    abrirDetalle(
      `${u0.descripcion} · ${anioDe(u0)}`,
      [u0.cve_articulo, u0.sublinea, estado.porColor ? colorDe(u0) : null, cel ? u0.cve_almacen : "Todos los almacenes"].filter(Boolean).join(" · "),
      lista,
      cel ? "Modelo en un almacén" : "Modelo en todos los almacenes",
    );
  });

  /* ---------------- Vista: por almacén ---------------- */
  function pintarAlmacenes(lista) {
    const cont = byId("panelAlmacen");
    if (!lista.length) {
      cont.innerHTML = vacio("No hay unidades con esos filtros", "Prueba quitando algún filtro o cambiando la búsqueda.");
      return;
    }
    const cols = columnasAlmacen(lista);
    const porPlanta = contarPor(lista, (u) => u.planta);
    const almsPlanta = contarPor(cols, (c) => c.planta);
    let h = "";
    let planta = null;
    cols.forEach((c) => {
      if (c.planta !== planta) {
        if (planta !== null) h += "</div>";
        planta = c.planta;
        h += `<div class="iu-planta-tit"><span><i class="ri-map-pin-2-line align-bottom me-1"></i>${esc(nombrePlanta(planta))}</span><span class="n">${plural(porPlanta.get(planta), "unidad", "unidades")} · ${plural(almsPlanta.get(planta), "almacén", "almacenes")}</span></div><div class="row g-3 mb-4">`;
      }
      const delAlm = lista.filter((u) => String(u.almacenid) === c.id);
      const an = contarPor(delAlm, anioDe);
      const mod = new Map();
      delAlm.forEach((u) => {
        const k = u.inventarioid + "|" + anioDe(u);
        if (!mod.has(k)) mod.set(k, { inv: String(u.inventarioid), modelo: u.descripcion, sub: u.sublinea, anio: anioDe(u), n: 0 });
        mod.get(k).n++;
      });
      const mods = [...mod.values()].sort((a, b) => b.n - a.n || a.modelo.localeCompare(b.modelo));
      const maxN = mods[0].n;
      const pct = (delAlm.length * 100) / lista.length;
      h += `<div class="col-md-6 col-xxl-4"><div class="iu-alm">
              <div class="iu-alm-head">
                <div class="r1">
                  <div><div class="cve">${esc(c.cve)}</div><div class="desc">${esc(c.desc)}</div></div>
                  <div class="tot">${fmt(delAlm.length)}<small>${delAlm.length === 1 ? "unidad" : "unidades"}</small></div>
                </div>
                <div class="iu-share" title="Participación sobre el total filtrado"><span class="trk"><span style="width:${pct}%"></span></span>${pct.toFixed(1)}% del total</div>
                <div class="iu-chips">${[...an.keys()].sort().map((a) => `<span class="iu-chip">${esc(a)} <b>${fmt(an.get(a))}</b></span>`).join("")}<span class="iu-chip">${plural(mods.length, "modelo")}</span></div>
              </div>
              <ul class="iu-alm-list">${mods
                .map(
                  (m) => `<li data-alm="${c.id}" data-inv="${m.inv}" data-anio="${esc(m.anio)}" title="Ver VIN">
                    <span class="m">${esc(m.modelo)}<span class="iu-anio">${esc(m.anio)}</span><span class="subl">${esc(m.sub)}</span></span>
                    <span class="n">${fmt(m.n)}</span>
                    <span class="bar"><span style="width:${(m.n * 100) / maxN}%;background:${colorSub[m.sub]}"></span></span></li>`,
                )
                .join("")}</ul></div></div>`;
    });
    cont.innerHTML = h + "</div>";
  }

  byId("panelAlmacen").addEventListener("click", (e) => {
    const li = e.target.closest("li[data-alm]");
    if (!li) return;
    const lista = filtrados().filter(
      (u) => String(u.almacenid) === li.dataset.alm && String(u.inventarioid) === li.dataset.inv && anioDe(u) === li.dataset.anio,
    );
    if (!lista.length) return;
    const u0 = lista[0];
    abrirDetalle(`${u0.descripcion} · ${anioDe(u0)}`, `${u0.cve_articulo} · ${u0.sublinea} · ${u0.cve_almacen}`, lista, "Modelo en un almacén");
  });

  /* ---------------- Vista: listado de VIN ---------------- */
  function pintarListado(lista) {
    if (!dtListado) {
      dtListado = $("#tListado").DataTable({
        data: lista,
        columns: [
          { data: "numero_serie", render: (d, t, u) => (t === "display" ? `${vinHtml(u)}${badgeTransito(u)}` : d) },
          { data: anioDe, render: (d, t) => (t === "display" ? `<span class="iu-anio ms-0">${esc(d)}</span>` : d) },
          { data: colorDe, render: (d, t) => (t === "display" ? `${dot(d)} ${esc(d)}` : d) },
          {
            data: "sublinea",
            render: (d, t) => (t === "display" ? `<span class="iu-sub-tag"><span class="iu-dot" style="background:${colorSub[d]};border:0"></span>${esc(d)}</span>` : d),
          },
          { data: "descripcion", render: (d, t) => (t === "display" ? `<span class="fw-medium">${esc(d)}</span>` : d) },
          { data: "cve_articulo", render: (d, t) => (t === "display" ? `<span class="text-muted">${esc(d)}</span>` : d) },
          { data: "cve_almacen", render: (d, t, r) => (t === "display" ? `<span title="${esc(r.almacen)}">${esc(d)}</span>` : d) },
          { data: "numero_motor", defaultContent: "", render: (d, t) => (t === "display" ? (d ? esc(d) : '<span class="text-muted">—</span>') : d || "") },
          { data: "vin_origen", defaultContent: "", render: (d, t) => (t === "display" ? (d ? `<span class="iu-vin fw-normal">${esc(d)}</span>` : '<span class="text-muted">—</span>') : d || "") },
          { data: "referencia", defaultContent: "", render: (d, t) => (t === "display" ? esc(d) : d) },
        ],
        order: [[4, "asc"], [1, "asc"], [0, "asc"]],
        pageLength: 25,
        lengthMenu: [25, 50, 100, 500],
        dom: "<'table-responsive't><'d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3'<'d-flex align-items-center gap-3'li>p>",
        language: {
          lengthMenu: "Mostrar _MENU_",
          info: "_START_–_END_ de _TOTAL_ unidades",
          infoEmpty: "Sin unidades",
          zeroRecords: "No hay unidades con esos filtros",
          paginate: { previous: "‹", next: "›" },
        },
      });
    } else {
      dtListado.clear().rows.add(lista).draw();
    }
    dtListado.columns.adjust();
  }

  byId("panelListado").addEventListener("click", (e) => {
    const b = e.target.closest("[data-copiar]");
    if (b) copiar(b.dataset.copiar, "VIN copiado");
  });

  /* ---------------- Panel de detalle ---------------- */
  let detalleActual = [];
  let detalleVisible = [];
  function abrirDetalle(titulo, sub, lista, contexto) {
    detalleActual = lista.slice().sort((a, b) => a.numero_serie.localeCompare(b.numero_serie));
    byId("iuDetalleEye").textContent = contexto || "Detalle de unidades";
    byId("iuDetalleTit").textContent = titulo;
    byId("iuDetalleSub").textContent = sub;
    const porAlm = contarPor(lista, (u) => u.cve_almacen);
    const porColor = contarPor(lista, colorDe);
    byId("dUnidades").textContent = fmt(lista.length);
    byId("dAlmacenes").textContent = fmt(porAlm.size);
    byId("dColores").textContent = fmt(porColor.size);
    byId("dPorAlm").innerHTML = [...porAlm.keys()].sort().map((a) => `<span class="iu-chip">${esc(a)} <b>${fmt(porAlm.get(a))}</b></span>`).join("");
    byId("dPorColor").innerHTML = [...porColor.keys()].sort().map((c) => `<span class="iu-chip">${dot(c)} ${esc(c)} <b>${fmt(porColor.get(c))}</b></span>`).join("");
    byId("dBuscar").value = "";
    pintarDetalle();
    bootstrap.Offcanvas.getOrCreateInstance(byId("iuDetalle")).show();
  }

  function pintarDetalle() {
    const q = byId("dBuscar").value.trim().toLowerCase();
    detalleVisible = q
      ? detalleActual.filter((u) => (u.numero_serie + " " + (u.numero_motor || "") + " " + (u.vin_origen || "") + " " + u.cve_almacen + " " + colorDe(u)).toLowerCase().includes(q))
      : detalleActual;
    byId("iuDetalleBody").innerHTML = detalleVisible.length
      ? detalleVisible
          .map(
            (u, i) =>
              `<tr><td class="text-muted">${i + 1}</td><td>${vinHtml(u)}${badgeTransito(u)}</td><td><span class="iu-anio ms-0">${esc(anioDe(u))}</span></td><td>${dot(colorDe(u))} ${esc(colorDe(u))}</td><td title="${esc(u.almacen)}">${esc(u.cve_almacen)}</td><td>${u.numero_motor ? esc(u.numero_motor) : '<span class="text-muted">—</span>'}</td><td>${u.vin_origen ? `<span class="iu-vin fw-normal">${esc(u.vin_origen)}</span>` : '<span class="text-muted">—</span>'}</td></tr>`,
          )
          .join("")
      : `<tr><td colspan="7" class="text-center text-muted py-4">Ningún VIN coincide con “${esc(q)}”</td></tr>`;
    byId("dPie").textContent =
      detalleVisible.length === detalleActual.length
        ? `${plural(detalleActual.length, "VIN")}`
        : `Mostrando ${fmt(detalleVisible.length)} de ${plural(detalleActual.length, "VIN")}`;
  }
  byId("dBuscar").addEventListener("input", pintarDetalle);
  byId("iuDetalleBody").addEventListener("click", (e) => {
    const b = e.target.closest("[data-copiar]");
    if (b) copiar(b.dataset.copiar, "VIN copiado");
  });
  byId("btnDetalleCopiar").addEventListener("click", () => {
    if (!detalleVisible.length) return;
    const vins = detalleVisible.filter((u) => !esSinVin(u));
    if (!vins.length) return aviso("Estas unidades aún no tienen VIN");
    copiar(vins.map((u) => u.numero_serie).join("\n"), `${plural(vins.length, "VIN")} copiados`);
  });

  function descargarCSV(nombre, filas) {
    const csv = filas.map((r) => r.map((v) => `"${String(v ?? "").replace(/"/g, '""')}"`).join(",")).join("\r\n");
    const a = document.createElement("a");
    a.href = URL.createObjectURL(new Blob(["﻿" + csv], { type: "text/csv;charset=utf-8" }));
    a.download = nombre;
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
      URL.revokeObjectURL(a.href);
      a.remove();
    }, 0);
  }
  byId("btnDetalleCSV").addEventListener("click", () =>
    descargarCSV("unidades_detalle.csv", [
      ["VIN", "Año modelo", "Color", "Clave", "Modelo", "Sublínea", "Almacén", "No. motor", "VIN origen", "Referencia"],
      ...detalleVisible.map((u) => [u.numero_serie, anioDe(u), colorDe(u), u.cve_articulo, u.descripcion, u.sublinea, u.cve_almacen, u.numero_motor, u.vin_origen, u.referencia]),
    ]),
  );

  /* ---------------- Exportar a Excel (xlsx real con los botones de DataTables) ---------------- */
  function exportarXlsx(titulo, archivo, columnas, filas) {
    const cont = byId("iuExport");
    cont.innerHTML = '<table id="tExport"></table>';
    const dt = $("#tExport").DataTable({
      data: filas,
      columns: columnas.map((c, i) => ({ title: c, data: i })),
      paging: false,
      ordering: false,
      searching: false,
      info: false,
      dom: "t",
    });
    new $.fn.dataTable.Buttons(dt, { buttons: [{ extend: "excelHtml5", title: titulo, filename: archivo }] });
    dt.button(0).trigger();
    setTimeout(() => {
      dt.destroy();
      cont.innerHTML = "";
    }, 500);
    aviso("Generando Excel…");
  }

  /* ---------------- Generar reporte (Dirección / Finanzas) ----------------
     Reporte ejecutivo: inventario real (izq.) vs. tránsito del Order delivery plan (der.).
     Respeta todos los filtros de la pantalla (sublínea, año, color, almacenes y búsqueda).
     direccion = solo unidades con VIN asignado; finanzas = todo (sin VIN y, si se elige, tránsito). */
  const modalRep = () => bootstrap.Modal.getOrCreateInstance(byId("iuModalReporte"));
  const repOpc = { tipo: "direccion", formato: "xlsx", transito: true };
  try {
    Object.assign(repOpc, JSON.parse(localStorage.getItem("iu_reporte") || "{}"));
  } catch (e) {}

  function pintarModalReporte() {
    const fin = repOpc.tipo === "finanzas";
    byId("repWrapTransito").classList.toggle("d-none", !fin);

    // Tránsito: no tiene año y todo cuenta como Blanco
    const colorOk = !estado.color || ["blanco", "blanca", "sin color"].includes(estado.color.toLowerCase());
    const bloqueo = estado.anios.size ? "año" : !colorOk ? "color" : "";
    const conTransito = fin && repOpc.transito && !bloqueo;
    const aviso = byId("repTransitoAviso");
    aviso.classList.toggle("d-none", !(fin && repOpc.transito && bloqueo));
    aviso.innerHTML = bloqueo ? `<i class="ri-error-warning-line align-bottom"></i> El tránsito no se incluirá porque tienes filtro de ${bloqueo} (las unidades por llegar no tienen ${bloqueo === "año" ? "año" : "color distinto de Blanco"}).` : "";

    // Filtros que se aplicarán
    const tags = [];
    const tag = (l, v) => tags.push(`<span class="iu-rep-tag"><small>${l}:</small> ${v}</span>`);
    tag(estado.alms && estado.alms.size === 1 ? "Almacén" : "Almacenes", esc(estado.alms ? textoSeleccionAlm() : "Todos"));
    if (estado.subs.size) tag("Sublínea", esc([...estado.subs].sort(cmpSub).join(", ")));
    if (estado.anios.size) tag("Año", esc([...estado.anios].sort().join(", ")));
    if (estado.color) tag("Color", `${dot(estado.color)} ${esc(estado.color)}`);
    if (estado.q) tag("Búsqueda", `“${esc(estado.q)}”`);
    byId("repFiltros").innerHTML = tags.join("");

    // Lo que saldrá (con los datos de la pantalla)
    const lista = filtrados();
    const sinVin = lista.filter(esSinVin).length;
    const conVin = lista.length - sinVin;
    const porLlegar = transitoFiltrado().reduce((a, t) => a + Number(t.qty || 0), 0);
    const stat = (l, v, off, tip) =>
      `<div class="col-6 col-md-3"><div class="iu-rep-stat ${off ? "off" : ""}" title="${esc(tip || "")}"><div class="l">${l}</div><div class="v">${fmt(v)}</div></div></div>`;
    const almsN = new Set(lista.map(almKey)).size;
    byId("repStats").innerHTML =
      stat("Con VIN", conVin) +
      stat("Sin VIN", sinVin, !fin, fin ? "" : "No van en el reporte para Dirección") +
      stat("Por llegar (ODP)", porLlegar, !conTransito, conTransito ? "" : "No se incluye") +
      stat("Almacenes", almsN);
    const total = conVin + (fin ? sinVin : 0) + (conTransito ? porLlegar : 0);
    byId("repNota").innerHTML =
      `Total aproximado del reporte: <b>${fmt(total)}</b> unidades.` +
      (fin ? " El reporte de Finanzas además suma los VIN disponibles que ya tienen almacén asignado." : "");
    byId("btnRepDescargar").disabled = !lista.length && !conTransito;
  }

  function abrirModalReporte() {
    byId(repOpc.tipo === "finanzas" ? "repFinanzas" : "repDireccion").checked = true;
    byId(repOpc.formato === "pdf" ? "repPDF" : "repXLSX").checked = true;
    byId("repTransito").checked = !!repOpc.transito;
    pintarModalReporte();
    modalRep().show();
  }

  function descargarReporte() {
    const p = new URLSearchParams({
      formato: repOpc.formato,
      tipo: repOpc.tipo,
      sub: [...estado.subs].join(","),
      anio: [...estado.anios].join(","),
      color: estado.color,
      alms: estado.alms ? [...estado.alms].join(",") : "",
      alm_preset: presetActivo(),
      q: estado.q,
      transito: repOpc.transito ? "1" : "0",
    });
    try {
      localStorage.setItem("iu_reporte", JSON.stringify(repOpc));
    } catch (e) {}
    window.open(base_url + "/Inv_unidades/reporteEjecutivo?" + p.toString(), "_blank");
    modalRep().hide();
    aviso(`Generando reporte de ${repOpc.tipo === "finanzas" ? "Finanzas" : "Dirección"} (${repOpc.formato === "pdf" ? "PDF" : "Excel"})…`);
  }

  byId("btnGenerarReporte").addEventListener("click", abrirModalReporte);
  byId("iuModalReporte").addEventListener("change", (e) => {
    if (e.target.name === "repTipo") repOpc.tipo = e.target.value;
    else if (e.target.name === "repFormato") repOpc.formato = e.target.value;
    else if (e.target.id === "repTransito") repOpc.transito = e.target.checked;
    pintarModalReporte();
  });
  byId("btnRepDescargar").addEventListener("click", descargarReporte);

  /* ---------------- Vista: en tránsito (Order delivery plan) ---------------- */
  const MESES_C = ["Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"];
  const mesTxt = (ym) => (ym ? MESES_C[Number(ym.slice(5, 7)) - 1] + " " + ym.slice(0, 4) : "");
  const fechaTxt = (v) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || "");
    return m ? `${m[3]}/${m[2]}/${m[1]}` : v || "—";
  };
  // Texto de contratos por producto, para que la búsqueda también encuentre por contrato
  let textoContratos = {};
  function pasaTransito(t) {
    if (estado.subs.size && !estado.subs.has(t.sublinea)) return false;
    if (estado.q) {
      const txt = (t.cve_articulo + " " + t.descripcion + " " + t.sublinea + " " + (textoContratos[t.inventarioid] || "")).toLowerCase();
      if (!txt.includes(estado.q)) return false;
    }
    return true;
  }
  function transitoFiltrado() {
    return transito.filter(pasaTransito);
  }

  const abiertosODP = new Set();
  function pintarTransito(lista) {
    const t = byId("tTransito");
    if (!lista.length) {
      t.innerHTML = `<tbody><tr><td>${
        transito.length
          ? vacio("No hay unidades por llegar con esos filtros", "Prueba quitando la sublínea o cambiando la búsqueda.")
          : '<div class="iu-vacio"><div class="ico"><i class="ri-ship-2-line"></i></div><h6>Sin unidades en tránsito</h6><div class="fs-13">Aún no hay cargas del Order delivery plan.</div></div>'
      }</td></tr></tbody>`;
      return;
    }
    const meses = [...new Set(lista.map((x) => x.mes))].sort();
    const filas = new Map();
    lista.forEach((x) => {
      if (!filas.has(x.inventarioid))
        filas.set(x.inventarioid, { id: x.inventarioid, sub: x.sublinea, subDesc: x.sublinea_desc, cve: x.cve_articulo, modelo: x.descripcion, mes: {}, total: 0 });
      const f = filas.get(x.inventarioid);
      f.mes[x.mes] = (f.mes[x.mes] || 0) + Number(x.qty || 0);
      f.total += Number(x.qty || 0);
    });
    const orden = [...filas.values()].sort((a, b) => cmpSub(a.sub, b.sub) || a.modelo.localeCompare(b.modelo));
    const max = Math.max(1, ...orden.flatMap((f) => Object.values(f.mes)));
    const tinte = (v) => `background-color:rgba(212,98,42,${(0.05 + (0.3 * v) / max).toFixed(3)})`;
    const celdas = (vals, total, sombra) =>
      meses
        .map((m, i) => {
          const v = vals[m] || 0;
          return `<td class="num${i === 0 ? " ini-pl" : ""}"${v && sombra ? ` style="${tinte(v)}"` : ""}>${v ? fmt(v) : '<span class="cero">–</span>'}</td>`;
        })
        .join("") + `<td class="num ini-pl col-tot">${fmt(total)}</td>`;

    let h = `<thead><tr class="plantas"><th class="col-mod"></th><th class="pl" colspan="${meses.length}">ALM-TRANSITO · por mes de carga</th><th class="ini-pl"></th></tr>`;
    h += `<tr class="cols"><th class="col-mod">Modelo</th>${meses.map((m, i) => `<th class="num${i === 0 ? " ini-pl" : ""}">${esc(mesTxt(m))}</th>`).join("")}<th class="num ini-pl">Total</th></tr></thead><tbody>`;
    let sub = null;
    const tot = {};
    let gran = 0;
    orden.forEach((f) => {
      if (f.sub !== sub) {
        sub = f.sub;
        const delSub = orden.filter((x) => x.sub === sub);
        const st = {};
        delSub.forEach((x) => Object.entries(x.mes).forEach(([m, v]) => (st[m] = (st[m] || 0) + v)));
        h += `<tr class="sub" style="--iu-sc:${colorSub[sub] || "#878a99"}"><td class="col-mod"><span class="iu-dot" style="background:${colorSub[sub] || "#878a99"};border:0;margin-right:.45rem"></span>${esc(sub)}<span class="cnt">${esc(f.subDesc)} · ${plural(delSub.length, "modelo")}</span></td>${celdas(st, delSub.reduce((s, x) => s + x.total, 0), false)}</tr>`;
      }
      Object.entries(f.mes).forEach(([m, v]) => (tot[m] = (tot[m] || 0) + v));
      gran += f.total;
      const abierta = abiertosODP.has(String(f.id));
      h += `<tr class="fila${abierta ? " abierta" : ""}" data-inv="${esc(f.id)}" title="Ver contratos"><td class="col-mod"><i class="ri-arrow-${abierta ? "down" : "right"}-s-line text-muted me-1"></i><span class="iu-mod-nom">${esc(f.modelo)}</span><span class="iu-mod-cve">${esc(f.cve)}</span></td>${celdas(f.mes, f.total, true)}</tr>`;
      if (abierta) {
        contratosODP
          .filter((c) => String(c.inventarioid) === String(f.id) && meses.includes(c.mes))
          .forEach((c) => {
            h += `<tr class="det"><td class="col-mod ps-4"><span class="ct">${esc(c.contrato || "Sin contrato")}</span>${
              c.modelo ? ` · ${esc(c.modelo)}` : ""
            } · ETA ${esc(fechaTxt(c.eta))}${c.status ? ` <span class="st">${esc(c.status)}</span>` : ""}</td>${meses
              .map((m, i) => `<td class="num${i === 0 ? " ini-pl" : ""}">${m === c.mes ? fmt(c.qty) : ""}</td>`)
              .join("")}<td class="num ini-pl"></td></tr>`;
          });
      }
    });
    h += `</tbody><tfoot><tr><td class="col-mod">TOTAL POR LLEGAR</td>${celdas(tot, gran, false)}</tr></tfoot>`;
    t.innerHTML = h;
  }
  byId("tTransito").addEventListener("click", (e) => {
    const fila = e.target.closest("tr.fila");
    if (!fila) return;
    const id = fila.dataset.inv;
    if (abiertosODP.has(id)) abiertosODP.delete(id);
    else abiertosODP.add(id);
    pintarTransito(transitoFiltrado());
  });

  /* ---------------- Vista: salidas (vendidas, a proveedor, bajas) ---------------- */
  // Se carga la primera vez que se abre la vista (getSalidas) y con «Actualizar».
  let salidas = null;
  let salidasCargando = false;
  let dtSalidas = null;
  const salFiltro = { situacion: "", tipo: "" };
  const SITUACIONES = {
    SALIO: { txt: "Ya salió", cls: "salio", ico: "ri-logout-box-r-line", tip: "Su último movimiento de inventario es una salida" },
    EN_ALMACEN: { txt: "Facturada, en almacén", cls: "almacen", ico: "ri-store-2-line", tip: "Vendida, pero su último movimiento es una entrada: sigue físicamente en el almacén" },
    PENDIENTE: { txt: "Facturada, sin movimiento", cls: "pendiente", ico: "ri-time-line", tip: "Tiene factura pero ningún movimiento de inventario" },
  };
  const destinatarioDe = (s) => s.destinatario || "";
  const fechaSalida = (s) => s.fecha_salida || s.fecha_factura || "";

  function pasaSalida(s, ignorar) {
    if (estado.subs.size && !estado.subs.has(s.sublinea)) return false;
    if (estado.anios.size && !estado.anios.has(anioDe(s))) return false;
    if (ignorar !== "situacion" && salFiltro.situacion && s.situacion !== salFiltro.situacion) return false;
    if (ignorar !== "tipo" && salFiltro.tipo && s.tipo_salida !== salFiltro.tipo) return false;
    if (estado.q) {
      const t = [s.numero_serie, s.cve_articulo, s.descripcion, s.sublinea, s.factura, s.destinatario, s.tipo_salida, s.numero_movimiento]
        .join(" ")
        .toLowerCase();
      if (!t.includes(estado.q)) return false;
    }
    return true;
  }
  const salidasFiltradas = () => (salidas || []).filter((s) => pasaSalida(s));

  function cargarSalidas() {
    if (salidasCargando) return Promise.resolve();
    salidasCargando = true;
    byId("salCargando").classList.remove("d-none");
    return fetch(base_url + "/Inv_unidades/getSalidas")
      .then((r) => r.json())
      .then((d) => {
        salidas = d.salidas || [];
      })
      .catch(() => {
        salidas = salidas || [];
        aviso("No se pudieron cargar las salidas");
      })
      .finally(() => {
        salidasCargando = false;
        byId("salCargando").classList.add("d-none");
        render();
      });
  }

  function pintarFiltrosSalidas() {
    const base = salidas || [];
    const cSit = contarPor(base.filter((s) => pasaSalida(s, "situacion")), (s) => s.situacion);
    byId("fSalSituacion").innerHTML = Object.entries(SITUACIONES)
      .map(([k, v]) => {
        const n = cSit.get(k) || 0;
        const on = salFiltro.situacion === k;
        return `<button type="button" class="iu-toggle ${on ? "on" : ""} ${n ? "" : "vacio"}" data-salsit="${k}" aria-pressed="${on}" title="${esc(v.tip)}"><i class="${v.ico}"></i> ${esc(v.txt)}<span class="n">${fmt(n)}</span></button>`;
      })
      .join("");
    const cTipo = contarPor(base.filter((s) => pasaSalida(s, "tipo")), (s) => s.tipo_salida);
    byId("fSalTipo").innerHTML = [...new Set(base.map((s) => s.tipo_salida))]
      .sort()
      .map((t) => {
        const n = cTipo.get(t) || 0;
        const on = salFiltro.tipo === t;
        return `<button type="button" class="iu-toggle ${on ? "on" : ""} ${n ? "" : "vacio"}" data-saltipo="${esc(t)}" aria-pressed="${on}">${esc(t)}<span class="n">${fmt(n)}</span></button>`;
      })
      .join("");
  }

  function pintarSalidas() {
    if (salidas === null) {
      cargarSalidas();
      return;
    }
    pintarFiltrosSalidas();
    const lista = salidasFiltradas();
    if (!dtSalidas) {
      dtSalidas = $("#tSalidas").DataTable({
        data: lista,
        columns: [
          { data: "numero_serie", render: (d, t) => (t === "display" ? `<span class="iu-vin">${esc(d)}</span> ${btnCopiar(d)}` : d) },
          { data: "descripcion", render: (d, t) => (t === "display" ? `<span class="fw-medium">${esc(d)}</span>` : d) },
          { data: "cve_articulo", render: (d, t) => (t === "display" ? `<span class="text-muted">${esc(d)}</span>` : d) },
          { data: anioDe, render: (d, t) => (t === "display" ? `<span class="iu-anio ms-0">${esc(d)}</span>` : d) },
          { data: "tipo_salida", defaultContent: "" },
          {
            data: "situacion",
            render: (d, t) => {
              const s = SITUACIONES[d] || { txt: d, cls: "pendiente", ico: "ri-question-line", tip: "" };
              return t === "display" ? `<span class="iu-sit ${s.cls}" title="${esc(s.tip)}"><i class="${s.ico}"></i>${esc(s.txt)}</span>` : s.txt;
            },
          },
          {
            data: destinatarioDe,
            render: (d, t, s) =>
              t === "display"
                ? d
                  ? `${esc(d)}${s.tipo_destinatario === "Proveedor" ? ' <span class="badge bg-info-subtle text-info">Proveedor</span>' : ""}`
                  : '<span class="text-muted" title="El distribuidor no se capturó (o se cargó como fórmula de Excel)">Sin dato</span>'
                : d,
          },
          { data: "factura", defaultContent: "", render: (d, t) => (t === "display" ? (d ? esc(d) : '<span class="text-muted">—</span>') : d || "") },
          { data: fechaSalida, render: (d, t) => (t === "display" ? fechaTxt(d) : d) },
          { data: "almacen_salida", defaultContent: "", render: (d, t) => (t === "display" ? (d ? esc(d) : '<span class="text-muted">—</span>') : d || "") },
        ],
        order: [[8, "desc"], [0, "asc"]],
        pageLength: 25,
        lengthMenu: [25, 50, 100, 500],
        dom: "<'table-responsive't><'d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3'<'d-flex align-items-center gap-3'li>p>",
        language: {
          lengthMenu: "Mostrar _MENU_",
          info: "_START_–_END_ de _TOTAL_ unidades",
          infoEmpty: "Sin unidades",
          zeroRecords: "No hay salidas con esos filtros",
          paginate: { previous: "‹", next: "›" },
        },
      });
    } else {
      dtSalidas.clear().rows.add(lista).draw();
    }
    dtSalidas.columns.adjust();
  }

  byId("panelSalidas").addEventListener("click", (e) => {
    const c = e.target.closest("[data-copiar]");
    if (c) return copiar(c.dataset.copiar, "VIN copiado");
    const sit = e.target.closest("[data-salsit]");
    if (sit) {
      salFiltro.situacion = salFiltro.situacion === sit.dataset.salsit ? "" : sit.dataset.salsit;
      return render();
    }
    const tipo = e.target.closest("[data-saltipo]");
    if (tipo) {
      salFiltro.tipo = salFiltro.tipo === tipo.dataset.saltipo ? "" : tipo.dataset.saltipo;
      return render();
    }
  });

  byId("btnSalidasXLSX").addEventListener("click", () => {
    const filas = salidasFiltradas();
    if (!filas.length) return aviso("No hay salidas para exportar");
    exportarXlsx(
      "Unidades que salieron",
      "Salidas_unidades_" + new Date().toISOString().slice(0, 10),
      ["VIN", "Modelo", "SKU", "Sublínea", "Año", "Color", "Tipo de salida", "Situación", "Distribuidor / proveedor", "Factura", "Fecha factura", "Fecha salida", "Salió de", "Almacén actual", "Movimiento"],
      filas.map((s) => [
        s.numero_serie, s.descripcion, s.cve_articulo, s.sublinea, anioDe(s), colorDe(s), s.tipo_salida,
        (SITUACIONES[s.situacion] || {}).txt || s.situacion, destinatarioDe(s) || "Sin dato", s.factura || "",
        s.fecha_factura || "", s.fecha_salida || "", s.almacen_salida || "", s.almacen_actual || "", s.numero_movimiento || "",
      ]),
    );
  });

  /* ---------------- Render general ---------------- */
  const PANELES = { unidad: "panelUnidad", almacen: "panelAlmacen", listado: "panelListado", transito: "panelTransito", salidas: "panelSalidas" };
  let vistaPintada = null;
  function render() {
    const lista = filtrados();
    pintarChips();
    pintarPickerAlm();
    pintarActivos();
    pintarKpis(lista);

    // Contadores de cada pestaña y resumen
    byId("nVUnidad").textContent = fmt(new Set(lista.map((u) => u.inventarioid)).size);
    byId("nVAlmacen").textContent = fmt(new Set(lista.map((u) => u.almacenid)).size);
    byId("nVListado").textContent = fmt(lista.length);
    const listaTr = transitoFiltrado();
    byId("nVTransito").textContent = fmt(listaTr.reduce((s, t) => s + Number(t.qty || 0), 0));
    byId("nVSalidas").textContent = salidas === null ? "–" : fmt(salidasFiltradas().length);
    byId("iuResumen").innerHTML =
      lista.length === datos.length
        ? `<b>${fmt(datos.length)}</b> unidades en total`
        : `Mostrando <b>${fmt(lista.length)}</b> de ${fmt(datos.length)} unidades`;

    document.querySelectorAll(".iu-tab").forEach((b) => {
      const on = b.dataset.vista === estado.vista;
      b.classList.toggle("on", on);
      b.setAttribute("aria-selected", on);
    });
    Object.entries(PANELES).forEach(([v, id]) => {
      const p = byId(id);
      const ver = estado.vista === v;
      p.classList.toggle("d-none", !ver);
      // Reinicia la animación de entrada solo al cambiar de vista
      if (ver && vistaPintada !== v) {
        p.style.animation = "none";
        void p.offsetWidth;
        p.style.animation = "";
      }
    });
    vistaPintada = estado.vista;
    byId("wrapPorColor").classList.toggle("d-none", estado.vista !== "unidad");
    if (estado.vista === "unidad") pintarMatriz(lista);
    else if (estado.vista === "almacen") pintarAlmacenes(lista);
    else if (estado.vista === "transito") pintarTransito(listaTr);
    else if (estado.vista === "salidas") pintarSalidas();
    else pintarListado(lista);
  }

  function llenarSelects() {
    if (estado.color && !datos.some((u) => colorDe(u) === estado.color)) estado.color = "";
  }

  /* ---------------- Selector de almacenes (multi) ---------------- */
  // Almacenes que se ofrecen: los del catálogo marcados como PT o facturables, más todos los que tienen unidades
  function almacenesDisponibles() {
    const m = new Map();
    catalogoAlm.forEach((a) => {
      if (String(a.pt) === "1" || String(a.facturable) === "1")
        m.set(String(a.almacenid), { id: String(a.almacenid), cve: a.cve_almacen, desc: a.almacen, planta: a.planta, pt: String(a.pt) === "1", fact: String(a.facturable) === "1" });
    });
    const cat = new Map(catalogoAlm.map((a) => [String(a.almacenid), a]));
    datos.forEach((u) => {
      const k = almKey(u);
      if (m.has(k)) return;
      const c = cat.get(k);
      m.set(k, {
        id: k, cve: u.cve_almacen, desc: u.almacen, planta: u.planta,
        pt: !!c && String(c.pt) === "1", fact: !!c && String(c.facturable) === "1",
      });
    });
    return [...m.values()].sort((a, b) => cmpPlanta(a.planta, b.planta) || String(a.cve).localeCompare(String(b.cve)));
  }
  const idsPreset = (tipo) => {
    const alms = almacenesDisponibles();
    if (tipo === "pt") return alms.filter((a) => a.pt).map((a) => a.id);
    if (tipo === "fact") return alms.filter((a) => a.fact).map((a) => a.id);
    if (tipo === "conunidades") return [...new Set(datos.map(almKey))];
    return [];
  };
  const mismoConjunto = (set, ids) => set && ids.length && set.size === ids.length && ids.every((i) => set.has(i));
  function presetActivo() {
    if (!estado.alms) return "";
    if (mismoConjunto(estado.alms, idsPreset("pt"))) return "pt";
    if (mismoConjunto(estado.alms, idsPreset("fact"))) return "fact";
    return "";
  }
  function textoSeleccionAlm() {
    if (!estado.alms) return "Todos los almacenes";
    const n = estado.alms.size;
    const pre = presetActivo();
    if (pre === "pt") return `Producto terminado (${n})`;
    if (pre === "fact") return `Facturables (${n})`;
    if (!n) return "Ninguno";
    const porId = new Map(almacenesDisponibles().map((a) => [a.id, a.cve]));
    const cves = [...estado.alms].map((i) => porId.get(i) || i);
    return n <= 2 ? cves.join(", ") : `${fmt(n)} almacenes`;
  }
  // Normaliza: si quedaron todos marcados, equivale a "todos"
  function fijarAlms(ids) {
    const todos = almacenesDisponibles().map((a) => a.id);
    const set = new Set(ids);
    estado.alms = todos.length && todos.every((i) => set.has(i)) && set.size === todos.length ? null : set;
  }
  function aplicarPreset(tipo) {
    if (tipo === "todos") estado.alms = null;
    else if (tipo === "ninguno") estado.alms = new Set();
    else fijarAlms(idsPreset(tipo));
    render();
  }

  function pintarPickerAlm() {
    const alms = almacenesDisponibles();
    const cuenta = contarPor(datos.filter((u) => pasa(u, "alms")), almKey);
    const marcado = (id) => !estado.alms || estado.alms.has(id);
    const q = (byId("almBuscar").value || "").trim().toLowerCase();

    // Atajos visibles en el panel de filtros
    const pre = presetActivo();
    const nPT = idsPreset("pt").length;
    const nFa = idsPreset("fact").length;
    byId("nPresetPT").textContent = nPT || "";
    byId("nPresetFact").textContent = nFa || "";
    document.querySelectorAll("#fAlmPresets [data-alm-preset]").forEach((b) => {
      const t = b.dataset.almPreset;
      const on = t === "todos" ? !estado.alms : t === pre;
      b.classList.toggle("on", on);
      b.setAttribute("aria-pressed", on);
    });
    const bPT = document.querySelector('#fAlmPresets [data-alm-preset="pt"]');
    bPT.disabled = !nPT;
    bPT.title = nPT ? "" : "Ningún almacén está marcado como Producto terminado (Catálogo de almacenes → PT)";
    document.querySelector('#fAlmPresets [data-alm-preset="fact"]').disabled = !nFa;

    // Lista agrupada por planta
    const porPlanta = new Map();
    alms.forEach((a) => {
      if (q && !(a.cve + " " + a.desc + " " + nombrePlanta(a.planta) + " " + a.planta).toLowerCase().includes(q)) return;
      if (!porPlanta.has(a.planta)) porPlanta.set(a.planta, []);
      porPlanta.get(a.planta).push(a);
    });
    const caja = byId("almLista");
    const scroll = caja.scrollTop;
    caja.innerHTML = porPlanta.size
      ? [...porPlanta.entries()]
          .map(([pl, lista]) => {
            const nOn = lista.filter((a) => marcado(a.id)).length;
            const nPl = lista.reduce((s, a) => s + (cuenta.get(a.id) || 0), 0);
            const etiqueta = sinPlanta(pl) ? nombrePlanta(pl) : `${pl} · ${nombrePlanta(pl)}`;
            return (
              `<div class="iu-almg"><label class="iu-almrow pl"><input type="checkbox" class="form-check-input" data-alm-planta="${esc(pl)}" ${nOn === lista.length ? "checked" : ""} data-ind="${nOn > 0 && nOn < lista.length ? 1 : 0}">` +
              `<span class="nm">${esc(etiqueta)}</span><span class="n ${nPl ? "" : "cero"}">${fmt(nPl)}</span></label>` +
              lista
                .map((a) => {
                  const n = cuenta.get(a.id) || 0;
                  return (
                    `<label class="iu-almrow al"><input type="checkbox" class="form-check-input" data-alm-id="${esc(a.id)}" ${marcado(a.id) ? "checked" : ""}>` +
                    `<span class="nm">${esc(a.cve)} ${a.pt ? '<span class="iu-badge pt" title="Producto terminado">PT</span>' : ""} ${a.fact ? '<span class="iu-badge fa" title="Facturable">FACT</span>' : ""}<small>${esc(a.desc || "")}</small></span>` +
                    `<span class="n ${n ? "" : "cero"}">${fmt(n)}</span></label>`
                  );
                })
                .join("") +
              `</div>`
            );
          })
          .join("")
      : `<div class="text-center text-muted fs-13 py-4">Sin almacenes que coincidan</div>`;
    caja.querySelectorAll('[data-ind="1"]').forEach((c) => (c.indeterminate = true));
    caja.scrollTop = scroll;
    const nSel = estado.alms ? estado.alms.size : alms.length;
    byId("almPie").textContent = `${fmt(nSel)} de ${fmt(alms.length)} almacenes seleccionados`;
  }

  function limpiarFiltros() {
    Object.assign(estado, { q: "", color: "", alms: null });
    estado.subs.clear();
    estado.anios.clear();
    byId("fBuscar").value = "";
    byId("wrapBuscar").classList.remove("lleno");
    render();
  }

  /* ---------------- Eventos ---------------- */
  document.querySelectorAll(".iu-tab").forEach((b) =>
    b.addEventListener("click", function () {
      if (estado.vista === this.dataset.vista) return;
      estado.vista = this.dataset.vista;
      try {
        localStorage.setItem("iu_vista", estado.vista);
      } catch (e) {}
      render();
    }),
  );
  byId("fPorColor").addEventListener("change", function () {
    estado.porColor = this.checked;
    try {
      localStorage.setItem("iu_porColor", this.checked ? "1" : "0");
    } catch (e) {}
    render();
  });
  let tBus;
  byId("fBuscar").addEventListener("input", function () {
    byId("wrapBuscar").classList.toggle("lleno", this.value !== "");
    clearTimeout(tBus);
    tBus = setTimeout(() => {
      estado.q = this.value.trim().toLowerCase();
      render();
    }, 200);
  });
  byId("btnBuscarClr").addEventListener("click", () => {
    byId("fBuscar").value = "";
    byId("wrapBuscar").classList.remove("lleno");
    estado.q = "";
    render();
    byId("fBuscar").focus();
  });
  // Atajos: "/" enfoca la búsqueda, Esc la borra
  document.addEventListener("keydown", (e) => {
    const enCampo = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName);
    if (e.key === "/" && !enCampo && !document.querySelector(".offcanvas.show, .modal.show")) {
      e.preventDefault();
      byId("fBuscar").focus();
    } else if (e.key === "Escape" && document.activeElement === byId("fBuscar") && byId("fBuscar").value) {
      byId("btnBuscarClr").click();
    }
  });
  const toggleSet = (set, v) => (set.has(v) ? set.delete(v) : set.add(v));
  byId("fSublineas").addEventListener("click", (e) => {
    const b = e.target.closest("[data-sub]");
    if (!b) return;
    toggleSet(estado.subs, b.dataset.sub);
    render();
  });
  byId("fAnios").addEventListener("click", (e) => {
    const b = e.target.closest("[data-anio]");
    if (!b) return;
    toggleSet(estado.anios, b.dataset.anio);
    render();
  });
  byId("fColorLista").addEventListener("click", (e) => {
    const b = e.target.closest("[data-color]");
    if (!b) return;
    estado.color = b.dataset.color;
    render();
  });
  document.querySelectorAll("[data-limpiar]").forEach((b) =>
    b.addEventListener("click", () => {
      estado[b.dataset.limpiar].clear();
      render();
    }),
  );
  // Atajos (Todos / Producto terminado / Facturables…) en el panel y dentro del selector
  document.querySelectorAll("[data-alm-preset]").forEach((b) => b.addEventListener("click", () => aplicarPreset(b.dataset.almPreset)));
  byId("almLista").addEventListener("change", (e) => {
    const c = e.target;
    const actual = estado.alms ? new Set(estado.alms) : new Set(almacenesDisponibles().map((a) => a.id));
    if (c.dataset.almId) {
      c.checked ? actual.add(c.dataset.almId) : actual.delete(c.dataset.almId);
    } else if (c.dataset.almPlanta !== undefined) {
      almacenesDisponibles()
        .filter((a) => a.planta === c.dataset.almPlanta)
        .forEach((a) => (c.checked ? actual.add(a.id) : actual.delete(a.id)));
    } else return;
    fijarAlms([...actual]);
    render();
  });
  byId("almBuscar").addEventListener("input", pintarPickerAlm);
  byId("btnAlmSel").addEventListener("shown.bs.dropdown", () => byId("almBuscar").focus());
  document.querySelectorAll("[data-cerrar-menu]").forEach((b) =>
    b.addEventListener("click", () => bootstrap.Dropdown.getOrCreateInstance(b.closest(".dropdown").querySelector("[data-bs-toggle]")).hide()),
  );
  // Quitar un filtro desde la barra de activos / botones "Limpiar"
  document.querySelector(".iu-wrap").addEventListener("click", (e) => {
    if (e.target.closest('[data-accion="limpiar"]')) {
      limpiarFiltros();
      return;
    }
    const b = e.target.closest("[data-quitar]");
    if (!b) return;
    const v = b.dataset.valor;
    switch (b.dataset.quitar) {
      case "q":
        byId("fBuscar").value = "";
        byId("wrapBuscar").classList.remove("lleno");
        estado.q = "";
        break;
      case "sub":
        estado.subs.delete(v);
        break;
      case "anio":
        estado.anios.delete(v);
        break;
      case "alms":
        estado.alms = null;
        break;
      case "color":
        estado.color = "";
        break;
    }
    render();
  });

  /* ---------------- Carga ---------------- */
  byId("fPorColor").checked = estado.porColor;

  function cargar() {
    const btn = byId("btnRefrescar");
    const ico = btn.querySelector("i");
    btn.disabled = true;
    ico.classList.add("iu-spin");
    return fetch(base_url + "/Inv_unidades/getDatos")
      .then((r) => r.json())
      .then((d) => {
        datos = d.unidades || [];
        catalogoAlm = d.almacenes || [];
        transito = d.transito || [];
        contratosODP = d.transito_contratos || [];
        textoContratos = {};
        contratosODP.forEach((c) => (textoContratos[c.inventarioid] = (textoContratos[c.inventarioid] || "") + " " + c.contrato + " " + c.modelo));
        ordenSub = d.orden_sublineas || [];
        datos.forEach((u) => (nombresPlanta[u.planta] = u.planta_nombre || nombresPlanta[u.planta]));
        [...new Set([...datos.map((u) => u.sublinea), ...transito.map((t) => t.sublinea)])].sort(cmpSub).forEach((s, i) => (colorSub[s] = PALETA[i % PALETA.length]));
        if (primeraCarga) {
          datos.forEach((u) => cerradas.add(u.sublinea));
          primeraCarga = false;
        }
        byId("iuEstado").classList.remove("err");
        byId("iuEstado").textContent = `Existencia al ${d.generado}`;
        byId("iuGenerado").textContent = `${plural(datos.length, "unidad", "unidades")} en inventario`;
        llenarSelects();
        render();
      })
      .catch(() => {
        byId("iuEstado").classList.add("err");
        byId("iuEstado").textContent = "No se pudo cargar el inventario. Intenta con «Actualizar».";
      })
      .finally(() => {
        btn.disabled = false;
        ico.classList.remove("iu-spin");
      });
  }
  byId("btnRefrescar").addEventListener("click", () =>
    cargar().then(() => {
      if (salidas !== null) {
        salidas = null;
        if (estado.vista === "salidas") render();
      }
      if (datos.length) aviso("Existencia actualizada");
    }),
  );
  cargar();
});
