/* =====================================================================
   KARDEX DE INVENTARIO
   - Buscador de producto (con tipo: Componente / Refacción / ...)
   - Ficha del producto, indicadores y tabla de movimientos
   - Los indicadores se calculan sobre los movimientos filtrados, para que
     siempre coincidan con lo que se ve en la tabla.
===================================================================== */
let productosCache = [];
let tableKardex;
let fotosProducto = [];
let indexFotoActual = 0;
let indiceSugerencia = -1;

const KX_TIPOS = { P: "Producto", C: "Componente", R: "Refacción", H: "Herramienta", K: "Kit", S: "Servicio", I: "Insumo" };
const KX_TIPO_CLASE = { C: "bg-primary", R: "bg-warning text-dark", P: "bg-success", H: "bg-info text-dark" };
const KX_RUTA_FOTOS = () => base_url + "/Assets/uploads/inventario_imagenes/";

/* ---------- Utilidades de formato ---------- */
const kxNum = (v, dec = 2) =>
  (parseFloat(v) || 0).toLocaleString("es-MX", { minimumFractionDigits: dec, maximumFractionDigits: dec });
const kxCant = (v) =>
  (parseFloat(v) || 0).toLocaleString("es-MX", { minimumFractionDigits: 0, maximumFractionDigits: 4 });
const kxMoneda = (v) => "$" + kxNum(v, 2);
const kxEsc = (t) =>
  String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

function kxFecha(valor, conHora = true) {
  if (!valor) return "—";
  const [f, h = ""] = String(valor).split(" ");
  const [a, m, d] = f.split("-");
  if (!d) return valor;
  return `${d}/${m}/${a}` + (conHora && h ? ` <span class="text-muted">${h.substring(0, 5)}</span>` : "");
}

function kxTipoBadge(tipo, extraClase = "") {
  const txt = KX_TIPOS[tipo] || tipo || "";
  if (!txt) return "";
  return `<span class="badge ${KX_TIPO_CLASE[tipo] || "bg-secondary"} ${extraClase}">${txt}</span>`;
}

function kxAviso(msg) {
  if (window.Swal) Swal.fire({ icon: "info", title: "Kardex", text: msg, confirmButtonText: "Entendido" });
  else alert(msg);
}

/* ---------- Inicio ---------- */
document.addEventListener("DOMContentLoaded", function () {
  cargarProductos();
  cargarCatalogos();

  tableKardex = $("#tableKardex").DataTable({
    deferRender: true,
    pageLength: 25,
    order: [[0, "desc"]],
    dom:
      "<'row align-items-center mb-2'<'col-sm-6'l><'col-sm-6 d-flex justify-content-sm-end gap-2'Bf>>" +
      "<'row'<'col-12'tr>>" +
      "<'row align-items-center mt-2'<'col-sm-5'i><'col-sm-7'p>>",
    buttons: [
      {
        extend: "excelHtml5",
        text: '<i class="ri-file-excel-2-line align-middle me-1"></i>Excel',
        className: "btn btn-sm btn-soft-success",
        title: () => "Kardex " + (document.querySelector("#kxClave").textContent || ""),
        exportOptions: { orthogonal: "export" },
      },
      {
        extend: "print",
        text: '<i class="ri-printer-line align-middle me-1"></i>Imprimir',
        className: "btn btn-sm btn-soft-secondary",
        title: () => "Kardex " + (document.querySelector("#kxClave").textContent || ""),
        exportOptions: { orthogonal: "export" },
      },
    ],
    language: {
      processing: "Procesando...",
      search: "Buscar:",
      lengthMenu: "Mostrar _MENU_",
      info: "Mostrando _START_ a _END_ de _TOTAL_ movimientos",
      infoEmpty: "Sin movimientos",
      infoFiltered: "(filtrado de _MAX_)",
      loadingRecords: "Cargando...",
      zeroRecords: "No hay movimientos con estos filtros",
      emptyTable: "Este producto no tiene movimientos",
      paginate: { first: "Primero", last: "Último", next: "Siguiente", previous: "Anterior" },
    },
    columns: [
      {
        data: "fecha_movimiento",
        render: (d, t) => (t === "display" ? kxFecha(d) : t === "export" ? kxFecha(d, false) : d),
      },
      { data: "numero_movimiento", render: (d, t) => (t === "display" ? `<span class="fw-medium">${kxEsc(d)}</span>` : d) },
      { data: "concepto", render: (d, t) => (t === "display" ? kxEsc(d) : d) },
      { data: "almacen", render: (d, t) => (t === "display" ? kxEsc(d) : d) },
      {
        data: null,
        className: "kx-num",
        render: (d, t, r) => {
          const v = r.signo == 1 ? parseFloat(r.cantidad) : 0;
          if (t !== "display") return v;
          return v ? `<span class="text-success fw-medium">+${kxCant(v)}</span>` : '<span class="text-muted">—</span>';
        },
      },
      {
        data: null,
        className: "kx-num",
        render: (d, t, r) => {
          const v = r.signo == -1 ? parseFloat(r.cantidad) : 0;
          if (t !== "display") return v;
          return v ? `<span class="text-danger fw-medium">−${kxCant(v)}</span>` : '<span class="text-muted">—</span>';
        },
      },
      {
        data: "costo_cantidad",
        className: "kx-num",
        render: (d, t) => (t === "display" ? kxMoneda(d) : parseFloat(d) || 0),
      },
      {
        data: "existencia",
        className: "kx-num",
        render: (d, t) => (t === "display" ? `<span class="fw-semibold">${kxCant(d)}</span>` : parseFloat(d) || 0),
      },
    ],
  });

  document.querySelector("#btnBuscar").addEventListener("click", consultar);
  document.querySelector("#btnNuevaConsulta").addEventListener("click", nuevaConsulta);

  document.querySelector("#btnFiltrar").addEventListener("click", () => {
    if (!document.querySelector("#inventarioid").value) return kxAviso("Primero selecciona un producto.");
    cargarKardex();
  });

  document.querySelector("#btnLimpiarFiltros").addEventListener("click", () => {
    ["#filtroAlmacen", "#filtroConcepto", "#filtroFechaInicio", "#filtroFechaFin"].forEach(
      (s) => (document.querySelector(s).value = ""),
    );
    if (document.querySelector("#inventarioid").value) cargarKardex();
  });

  // Los selects aplican el filtro al cambiar; las fechas también
  ["#filtroAlmacen", "#filtroConcepto", "#filtroFechaInicio", "#filtroFechaFin"].forEach((s) =>
    document.querySelector(s).addEventListener("change", () => {
      if (document.querySelector("#inventarioid").value) cargarKardex();
    }),
  );
});

/* ---------- Catálogos ---------- */
function cargarProductos() {
  fetch(base_url + "/Inv_kardex/getProductos")
    .then((res) => res.json())
    .then((data) => (productosCache = Array.isArray(data) ? data : []));
}

function cargarCatalogos() {
  fetch(base_url + "/Inv_kardex/getSelectAlmacenes")
    .then((res) => res.text())
    .then((html) => (document.querySelector("#filtroAlmacen").innerHTML = html));

  fetch(base_url + "/Inv_kardex/getSelectConceptos")
    .then((res) => res.text())
    .then((html) => (document.querySelector("#filtroConcepto").innerHTML = html));
}

/* ---------- Buscador de producto ---------- */
const inputBuscar = document.querySelector("#inventarioSearch");

inputBuscar.addEventListener("input", function () {
  // Si el usuario cambia el texto, el producto elegido deja de ser válido
  document.querySelector("#inventarioid").value = "";
  mostrarSugerencias(this.value);
});

inputBuscar.addEventListener("keydown", function (e) {
  const items = document.querySelectorAll(".kx-search .autocomplete-items .list-group-item");
  if (!items.length) {
    if (e.key === "Enter") {
      e.preventDefault();
      consultar();
    }
    return;
  }
  if (e.key === "ArrowDown") {
    e.preventDefault();
    marcarSugerencia(Math.min(indiceSugerencia + 1, items.length - 1));
  } else if (e.key === "ArrowUp") {
    e.preventDefault();
    marcarSugerencia(Math.max(indiceSugerencia - 1, 0));
  } else if (e.key === "Enter") {
    e.preventDefault();
    (items[indiceSugerencia] || items[0]).click();
  } else if (e.key === "Escape") {
    cerrarLista();
  }
});

function mostrarSugerencias(texto) {
  cerrarLista();
  const val = (texto || "").toLowerCase().trim();
  if (!val) return;

  const lista = document.createElement("div");
  lista.className = "autocomplete-items list-group position-absolute w-100";
  inputBuscar.parentNode.appendChild(lista);

  const resultados = productosCache
    .filter(
      (p) =>
        (p.cve_articulo || "").toLowerCase().includes(val) || (p.descripcion || "").toLowerCase().includes(val),
    )
    .slice(0, 15);

  if (!resultados.length) {
    lista.innerHTML = '<div class="list-group-item text-muted">Sin coincidencias</div>';
    return;
  }

  resultados.forEach((p) => {
    // La clave es única POR TIPO (puede existir como Componente y como Refacción):
    // se muestra el tipo para distinguirlas.
    const item = document.createElement("div");
    item.className = "list-group-item list-group-item-action d-flex align-items-center gap-2";
    item.innerHTML =
      `<strong>${kxEsc(p.cve_articulo)}</strong>${kxTipoBadge(p.tipo_elemento)}` +
      `<span class="text-muted text-truncate">${kxEsc(p.descripcion)}</span>`;

    item.addEventListener("mousedown", (e) => e.preventDefault());
    item.addEventListener("click", function () {
      const tipoTxt = KX_TIPOS[p.tipo_elemento] || "";
      inputBuscar.value = p.cve_articulo + (tipoTxt ? " [" + tipoTxt + "]" : "") + " - " + p.descripcion;
      document.querySelector("#inventarioid").value = p.idinventario;
      cerrarLista();
      consultar(); // al elegir el producto se consulta de inmediato
    });
    lista.appendChild(item);
  });
  marcarSugerencia(0);
}

function marcarSugerencia(i) {
  const items = document.querySelectorAll(".kx-search .autocomplete-items .list-group-item");
  items.forEach((x) => x.classList.remove("kx-foco"));
  indiceSugerencia = i;
  if (items[i]) {
    items[i].classList.add("kx-foco");
    items[i].scrollIntoView({ block: "nearest" });
  }
}

function cerrarLista() {
  document.querySelectorAll(".autocomplete-items").forEach((e) => e.remove());
  indiceSugerencia = -1;
}

document.addEventListener("click", (e) => {
  if (!e.target.closest(".kx-search")) cerrarLista();
});

/* ---------- Consulta ---------- */
function consultar() {
  const inventarioid = document.querySelector("#inventarioid").value;
  if (!inventarioid) {
    kxAviso("Busca un producto y elígelo de la lista.");
    inputBuscar.focus();
    return;
  }
  document.querySelector("#kxVacio").classList.add("d-none");
  document.querySelector("#kxContenido").classList.remove("d-none");
  document.querySelector("#btnNuevaConsulta").classList.remove("d-none");
  cargarInfoProducto(inventarioid);
  cargarKardex();
}

function nuevaConsulta() {
  inputBuscar.value = "";
  document.querySelector("#inventarioid").value = "";
  ["#filtroAlmacen", "#filtroConcepto", "#filtroFechaInicio", "#filtroFechaFin"].forEach(
    (s) => (document.querySelector(s).value = ""),
  );
  tableKardex.clear().draw();
  document.querySelector("#kxContenido").classList.add("d-none");
  document.querySelector("#kxVacio").classList.remove("d-none");
  document.querySelector("#btnNuevaConsulta").classList.add("d-none");
  inputBuscar.focus();
}

function cargarKardex() {
  const params = new URLSearchParams({
    inventarioid: document.querySelector("#inventarioid").value,
    almacen: document.querySelector("#filtroAlmacen").value,
    concepto: document.querySelector("#filtroConcepto").value,
    fechaInicio: document.querySelector("#filtroFechaInicio").value,
    fechaFin: document.querySelector("#filtroFechaFin").value,
  });

  fetch(base_url + "/Inv_kardex/getKardex?" + params.toString())
    .then((res) => res.json())
    .then((data) => {
      const filas = Array.isArray(data) ? data : [];
      tableKardex.clear();
      tableKardex.rows.add(filas);
      tableKardex.draw();
      actualizarIndicadores(filas);
    });
}

/* Indicadores calculados sobre los movimientos filtrados */
function actualizarIndicadores(filas) {
  let entradas = 0, salidas = 0, compras = 0, sumaCosto = 0, nCosto = 0, ultimaCompra = "";

  filas.forEach((r) => {
    const cant = parseFloat(r.cantidad) || 0;
    const costo = parseFloat(r.costo_cantidad) || 0;
    if (r.signo == 1) {
      entradas += cant;
      compras += costo;
      sumaCosto += costo;
      nCosto++;
      if (!ultimaCompra || r.fecha_movimiento > ultimaCompra) ultimaCompra = r.fecha_movimiento;
    } else if (r.signo == -1) {
      salidas += cant;
    }
  });

  // Existencia: saldo del último movimiento (las filas vienen en orden cronológico)
  const existencia = filas.length ? parseFloat(filas[filas.length - 1].existencia) || 0 : 0;

  document.querySelector("#total_existencia").textContent = kxCant(existencia);
  document.querySelector("#total_entradas").textContent = kxCant(entradas);
  document.querySelector("#total_salidas").textContent = kxCant(salidas);
  document.querySelector("#costo_promedio").textContent = kxMoneda(nCosto ? sumaCosto / nCosto : 0);
  document.querySelector("#total_compras").textContent = kxMoneda(compras);
  document.querySelector("#fecha_ultima_compra").innerHTML = kxFecha(ultimaCompra, false);

  // Texto del alcance de los indicadores
  const selAlm = document.querySelector("#filtroAlmacen");
  const selCon = document.querySelector("#filtroConcepto");
  const fi = document.querySelector("#filtroFechaInicio").value;
  const ff = document.querySelector("#filtroFechaFin").value;
  const partes = [
    selAlm.value ? selAlm.selectedOptions[0].text : "Todos los almacenes",
    selCon.value ? selCon.selectedOptions[0].text : null,
    fi || ff ? (fi ? kxFecha(fi, false) : "inicio") + " a " + (ff ? kxFecha(ff, false) : "hoy") : "todo el periodo",
  ].filter(Boolean);
  document.querySelector("#kxAlcance").textContent = partes.join(" · ");
}

/* ---------- Ficha del producto ---------- */
function cargarInfoProducto(inventarioid) {
  fetch(base_url + "/Inv_kardex/getInfoProducto/" + inventarioid)
    .then((res) => res.json())
    .then((data) => {
      const p = data.producto || {};

      document.querySelector("#kxClave").textContent = p.cve_articulo || "";
      const tipo = document.querySelector("#kxTipo");
      tipo.className = "badge " + (KX_TIPO_CLASE[p.tipo_elemento] || "bg-secondary");
      tipo.textContent = KX_TIPOS[p.tipo_elemento] || p.tipo_elemento || "";
      tipo.classList.toggle("d-none", !p.tipo_elemento);
      document.querySelector("#kxDescripcion").textContent = p.descripcion || "";
      document.querySelector("#unidad_entrada").textContent = p.unidad_entrada || "—";
      document.querySelector("#unidad_salida").textContent = p.unidad_salida || "—";
      document.querySelector("#ubicacion").textContent = p.ubicacion || "—";

      // Fotos
      fotosProducto = Array.isArray(data.fotos) ? data.fotos : [];
      indexFotoActual = 0;
      const img = document.querySelector("#foto_producto");
      const count = document.querySelector("#kxFotoCount");
      if (fotosProducto.length) {
        img.src = KX_RUTA_FOTOS() + fotosProducto[0].foto;
        img.alt = p.cve_articulo || "";
        img.classList.remove("d-none");
        document.querySelector("#kxFotoVacia").classList.add("d-none");
        count.textContent = fotosProducto.length > 1 ? fotosProducto.length + " fotos" : "";
        count.classList.toggle("d-none", fotosProducto.length < 2);
      } else {
        img.src = "";
        img.classList.add("d-none");
        document.querySelector("#kxFotoVacia").classList.remove("d-none");
        count.classList.add("d-none");
      }
    });
}

/* ---------- Galería ---------- */
function mostrarFoto() {
  if (!fotosProducto.length) return;
  document.querySelector("#imagenGrande").src = KX_RUTA_FOTOS() + fotosProducto[indexFotoActual].foto;
  document.querySelector("#kxFotoTitulo").textContent =
    (document.querySelector("#kxClave").textContent || "") +
    (fotosProducto.length > 1 ? `  ·  ${indexFotoActual + 1} de ${fotosProducto.length}` : "");
  const varias = fotosProducto.length > 1;
  document.querySelector("#btnPrev").classList.toggle("d-none", !varias);
  document.querySelector("#btnNext").classList.toggle("d-none", !varias);
}

document.querySelector("#foto_producto").addEventListener("click", function () {
  if (!fotosProducto.length) return;
  indexFotoActual = 0;
  mostrarFoto();
  $("#modalImagen").modal("show");
});

document.querySelector("#btnNext").addEventListener("click", function () {
  if (!fotosProducto.length) return;
  indexFotoActual = (indexFotoActual + 1) % fotosProducto.length;
  mostrarFoto();
});

document.querySelector("#btnPrev").addEventListener("click", function () {
  if (!fotosProducto.length) return;
  indexFotoActual = (indexFotoActual - 1 + fotosProducto.length) % fotosProducto.length;
  mostrarFoto();
});
