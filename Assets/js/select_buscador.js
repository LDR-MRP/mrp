/**
 * select_buscador.js — Buscador dentro de los <select> de todo el panel admin.
 *
 * Al dar clic en un <select> con muchas opciones se abre, en lugar de la lista
 * nativa, un panel con una caja de búsqueda y la lista filtrada. Al elegir una
 * opción se escribe en el <select> original y se dispara su evento "change".
 *
 * El <select> nativo NO se reemplaza: sigue siendo el que guarda el valor, así
 * que funcionan igual los formularios, select.value = x, $(sel).val(x), reset,
 * opciones cargadas por fetch, validaciones, etc. Las opciones se leen cada vez
 * que se abre el panel.
 *
 * Reglas:
 *   - Aplica a <select> con MIN_OPCIONES opciones o más.
 *   - data-buscar="true"  lo fuerza aunque tenga pocas opciones.
 *   - data-buscar="false" lo desactiva para ese select.
 *   - No aplica a selects múltiples, con size > 1, deshabilitados, de Select2,
 *     ni en pantallas táctiles (ahí se deja el selector nativo del teléfono).
 */
(function () {
  "use strict";

  if (window.__selectBuscadorCargado) return; // evita doble registro
  window.__selectBuscadorCargado = true;

  const MIN_OPCIONES = 8;

  let panel = null;
  let selectActivo = null;
  let itemsVisibles = [];
  let indiceActivo = -1;

  const normalizar = (t) =>
    (t || "")
      .toString()
      .toLowerCase()
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .trim();

  function aplica(sel) {
    if (!(sel instanceof HTMLSelectElement)) return false;
    if (sel.dataset.buscar === "false") return false;
    if (sel.closest("[data-sin-select-buscador]")) return false; // <-- nuevo
    if (sel.multiple || sel.size > 1 || sel.disabled) return false;
    if (sel.classList.contains("select2-hidden-accessible") || sel.tomselect) return false;
    if (sel.closest(".bootstrap-select") || sel.classList.contains("selectpicker")) return false; // bootstrap-select ya trae buscador
    if (sel.dataset.buscar === "true") return true;
    return sel.options.length >= MIN_OPCIONES;
  }

  function esTactil() {
    return window.matchMedia && window.matchMedia("(pointer: coarse)").matches;
  }

  /* ---------- Panel ---------- */

  function crearPanel(sel) {
    const p = document.createElement("div");
    // OJO: no usar la clase "dropdown-menu": el tema le fuerza top:6px !important /
    // width:100% y Bootstrap le engancha su manejo de teclado (truena con Esc).
    p.className = "select-buscador-panel";
    p.innerHTML =
      '<input type="text" class="form-control form-control-sm mb-2 select-buscador-input" ' +
      'placeholder="Buscar..." autocomplete="off">' +
      '<div class="select-buscador-lista"></div>';

    // Dentro de un modal se agrega al modal: Bootstrap regresa el foco al modal
    // si el input queda fuera de él.
    const contenedor = sel.closest(".modal") || document.body;
    contenedor.appendChild(p);
    return p;
  }

  function posicionar() {
    if (!panel || !selectActivo) return;
    const r = selectActivo.getBoundingClientRect();
    const alto = Math.min(360, window.innerHeight - 20);
    const abajo = window.innerHeight - r.bottom;
    const ancho = Math.max(r.width, 220);

    panel.style.position = "fixed";
    panel.style.zIndex = "2000";
    panel.style.width = ancho + "px";
    panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - ancho - 8)) + "px";
    panel.style.maxHeight = alto + "px";
    panel.style.display = "flex";
    panel.style.flexDirection = "column";
    panel.style.margin = "0";
    panel.style.animation = "none";

    // OJO: el tema (app.min.css) trae ".dropdown-menu{top:6px!important}" y
    // ".dropdown-menu.show{top:13px!important}": hay que posicionar con !important.
    const haciaArriba = abajo < 260 && r.top > abajo;
    // Que no se salga de la pantalla: alto máximo = espacio disponible
    panel.style.maxHeight = Math.max(160, Math.min(alto, (haciaArriba ? r.top : abajo) - 10)) + "px";
    if (haciaArriba) {
      panel.style.setProperty("top", "auto", "important");
      panel.style.setProperty("bottom", window.innerHeight - r.top + 2 + "px", "important");
    } else {
      panel.style.setProperty("bottom", "auto", "important");
      panel.style.setProperty("top", r.bottom + 2 + "px", "important");
    }
    panel.querySelector(".select-buscador-lista").style.cssText = "overflow-y:auto;flex:1 1 auto;min-height:0;";
  }

  function construirLista(filtro) {
    const lista = panel.querySelector(".select-buscador-lista");
    const f = normalizar(filtro);
    lista.innerHTML = "";
    itemsVisibles = [];
    indiceActivo = -1;

    const agregarOpcion = (opt) => {
      if (opt.hidden) return;
      const texto = opt.textContent;
      if (f && !normalizar(texto).includes(f) && !normalizar(opt.value).includes(f)) return;

      const item = document.createElement("button");
      item.type = "button";
      item.className = "select-buscador-item";
      item.textContent = texto;
      if (opt.disabled) {
        item.disabled = true;
        item.classList.add("disabled");
      } else {
        item.addEventListener("mousedown", (e) => e.preventDefault());
        item.addEventListener("click", () => elegir(opt));
        if (opt.selected) item.classList.add("select-buscador-sel");
        itemsVisibles.push({ item, opt });
      }
      lista.appendChild(item);
    };

    Array.from(selectActivo.children).forEach((nodo) => {
      if (nodo.tagName === "OPTGROUP") {
        const hijos = Array.from(nodo.children);
        const antes = lista.childElementCount;
        const encabezado = document.createElement("h6");
        encabezado.className = "select-buscador-grupo";
        encabezado.textContent = nodo.label;
        lista.appendChild(encabezado);
        hijos.forEach(agregarOpcion);
        if (lista.childElementCount === antes + 1) encabezado.remove(); // grupo sin coincidencias
      } else if (nodo.tagName === "OPTION") {
        agregarOpcion(nodo);
      }
    });

    if (!itemsVisibles.length) {
      const vacio = document.createElement("div");
      vacio.className = "text-muted small px-2 py-1";
      vacio.textContent = "Sin resultados";
      lista.appendChild(vacio);
    } else {
      const sel = itemsVisibles.findIndex((x) => x.opt.selected);
      marcar(sel >= 0 && !f ? sel : 0);
    }
  }

  function marcar(i) {
    itemsVisibles.forEach((x) => x.item.classList.remove("select-buscador-foco"));
    indiceActivo = i;
    const actual = itemsVisibles[i];
    if (actual) {
      actual.item.classList.add("select-buscador-foco");
      // OJO: no usar scrollIntoView: también desplaza la PÁGINA (y si el panel aún
      // no está posicionado, la manda hasta el final). Solo se mueve la lista.
      const lista = panel && panel.querySelector(".select-buscador-lista");
      if (lista) {
        const lr = lista.getBoundingClientRect();
        const ir = actual.item.getBoundingClientRect();
        if (ir.top < lr.top) lista.scrollTop -= lr.top - ir.top;
        else if (ir.bottom > lr.bottom) lista.scrollTop += ir.bottom - lr.bottom;
      }
    }
  }

  function elegir(opt) {
    const sel = selectActivo;
    cerrar();
    if (!sel) return;
    if (sel.value !== opt.value || !opt.selected) {
      opt.selected = true;
      sel.dispatchEvent(new Event("input", { bubbles: true }));
      sel.dispatchEvent(new Event("change", { bubbles: true }));
    }
    sel.focus({ preventScroll: true });
  }

  function abrir(sel) {
    cerrar();
    selectActivo = sel;
    panel = crearPanel(sel);
    const input = panel.querySelector(".select-buscador-input");

    input.addEventListener("input", () => construirLista(input.value));
    input.addEventListener("keydown", (e) => {
      if (e.key === "ArrowDown") {
        e.preventDefault();
        marcar(Math.min(indiceActivo + 1, itemsVisibles.length - 1));
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        marcar(Math.max(indiceActivo - 1, 0));
      } else if (e.key === "Enter") {
        e.preventDefault();
        if (itemsVisibles[indiceActivo]) elegir(itemsVisibles[indiceActivo].opt);
      } else if (e.key === "Escape") {
        e.preventDefault();
        e.stopPropagation(); // que no cierre el modal
        const s = selectActivo;
        cerrar();
        s && s.focus({ preventScroll: true });
      } else if (e.key === "Tab") {
        cerrar();
      }
    });

    // Primero se posiciona (fixed, junto al select) y luego se arma la lista,
    // para que el scroll a la opción seleccionada ocurra ya dentro del panel.
    posicionar();
    construirLista("");
    // preventScroll: sin esto el navegador desplaza el modal para "mostrar" el input
    // y ese scroll cerraba el panel en cuanto se abría.
    input.focus({ preventScroll: true });
  }

  function cerrar() {
    if (panel) panel.remove();
    panel = null;
    selectActivo = null;
    itemsVisibles = [];
    indiceActivo = -1;
  }

  /* ---------- Eventos globales ---------- */

  // Clic en un select: se abre el panel en lugar de la lista nativa
  document.addEventListener(
    "mousedown",
    (e) => {
      const sel = e.target.closest ? e.target.closest("select") : null;
      if (panel && !panel.contains(e.target) && sel !== selectActivo) cerrar();
      if (!sel || e.button !== 0 || esTactil() || !aplica(sel)) return;

      e.preventDefault();
      if (selectActivo === sel) {
        cerrar();
        return;
      }
      abrir(sel);
    },
    true
  );

  // Teclado sobre el select: Alt+↓, F4, Enter o Espacio abren el panel
  document.addEventListener(
    "keydown",
    (e) => {
      const sel = e.target;
      if (!(sel instanceof HTMLSelectElement) || !aplica(sel) || esTactil()) return;
      const abre = (e.altKey && e.key === "ArrowDown") || e.key === "F4" || e.key === "Enter" || e.key === " ";
      if (abre) {
        e.preventDefault();
        abrir(sel);
      }
    },
    true
  );

  // Scroll de la página o de un modal (no dentro del panel): el panel sigue al
  // select; solo se cierra si el select sale de la pantalla.
  window.addEventListener(
    "scroll",
    (e) => {
      if (!panel || !selectActivo || panel.contains(e.target)) return;
      const r = selectActivo.getBoundingClientRect();
      if (r.bottom < 0 || r.top > window.innerHeight) cerrar();
      else posicionar();
    },
    true
  );
  window.addEventListener("resize", cerrar);

  // Estilos propios con las variables del tema (claro y oscuro)
  const css = document.createElement("style");
  css.textContent =
    ".select-buscador-panel{background:var(--vz-secondary-bg,#fff);color:var(--vz-body-color,#212529);" +
    "border:1px solid var(--vz-border-color,#dee2e6);border-radius:.4rem;box-shadow:0 5px 10px rgba(30,32,37,.12);" +
    "padding:.5rem;font-size:.875rem;text-align:left}" +
    "[data-bs-theme=dark] .select-buscador-panel{background:#292e33}" +
    ".select-buscador-item{display:block;width:100%;text-align:left;background:none;border:0;padding:.35rem .75rem;" +
    "color:inherit;border-radius:.25rem;white-space:normal;cursor:pointer}" +
    ".select-buscador-item:hover,.select-buscador-item.select-buscador-foco{background:var(--vz-tertiary-bg,#f3f6f9)}" +
    ".select-buscador-item.select-buscador-sel{font-weight:600;color:var(--vz-primary,#405189)}" +
    ".select-buscador-item.disabled{opacity:.5;cursor:default}" +
    ".select-buscador-grupo{font-size:.75rem;font-weight:600;text-transform:uppercase;color:#878a99;padding:.4rem .75rem .2rem;margin:0}";
  document.head.appendChild(css);
})();
