/* =====================================================================
   TRASPASOS ENTRE ALMACENES (Inv_movimientosalmacenes)
===================================================================== */
let tableMovimientos;
let productosMovCache = [];

const MA_TIPOS = { P: "Producto", C: "Componente", R: "Refacción", H: "Herramienta", K: "Kit", S: "Servicio", I: "Insumo" };
const MA_TIPO_CLASE = {
  P: "bg-success-subtle text-success",
  C: "bg-primary-subtle text-primary",
  R: "bg-warning-subtle text-warning",
  H: "bg-info-subtle text-info",
};

function maEsc(t) {
  return String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

function maTipoBadge(tipo) {
  const txt = MA_TIPOS[tipo];
  return txt ? `<span class="badge ${MA_TIPO_CLASE[tipo] || "bg-light text-body"} ms-1">${txt}</span>` : "";
}

function maFecha(valor, conHora = true) {
  if (!valor) return "—";
  const [f, h = ""] = String(valor).split(" ");
  const [a, m, d] = f.split("-");
  if (!d) return maEsc(valor);
  return `${d}/${m}/${a}` + (conHora && h ? ` <span class="text-muted">${h.substring(0, 5)}</span>` : "");
}

function maAviso(titulo, texto, icono = "warning") {
  if (window.Swal) Swal.fire(titulo, texto, icono);
  else alert(titulo + (texto ? "\n" + texto : ""));
}

document.addEventListener("DOMContentLoaded", function () {
  const hoy = new Date().toISOString().split("T")[0];

  tableMovimientos = $("#tableMovimientos").DataTable({
    processing: true,
    responsive: true,
    destroy: true,

    ajax: {
      url: base_url + "/Inv_movimientosalmacenes/getTransferencias",
      type: "GET",
      data: function (d) {
        d.origen = document.querySelector("#filtroOrigen").value;
        d.destino = document.querySelector("#filtroDestino").value;
        d.fechaInicio = document.querySelector("#filtroFechaInicio").value;
        d.fechaFin = document.querySelector("#filtroFechaFin").value;
      },
      dataSrc: "",
    },

    dom:
      "<'row align-items-center mb-2'<'col-md-6 d-flex gap-2'B><'col-md-6 text-md-end'f>>" +
      "<'row'<'col-12'tr>>" +
      "<'row align-items-center mt-2'<'col-sm-5'i><'col-sm-7'p>>",
    language: {
      search: "Buscar:",
      info: "Mostrando _START_ a _END_ de _TOTAL_ traspasos",
      infoEmpty: "Sin traspasos",
      infoFiltered: "(filtrado de _MAX_)",
      zeroRecords: "No hay traspasos con estos filtros",
      emptyTable: "No hay traspasos registrados",
      loadingRecords: "Cargando...",
      processing: "Procesando...",
      paginate: { first: "Primero", last: "Último", next: "Siguiente", previous: "Anterior" },
    },
    buttons: [
      {
        extend: "csvHtml5",
        text: '<i class="ri-file-excel-2-line align-middle me-1"></i> CSV',
        className: "btn btn-sm btn-soft-success",
        title: "Traspasos_Almacenes_" + hoy,
        exportOptions: { columns: ":visible:not(:last-child)", orthogonal: "export" },
      },
      {
        extend: "pdfHtml5",
        text: '<i class="ri-file-pdf-2-line align-middle me-1"></i> PDF',
        className: "btn btn-sm btn-soft-danger",
        title: "Traspasos entre almacenes",
        orientation: "landscape",
        pageSize: "A4",
        exportOptions: { columns: ":visible:not(:last-child)", orthogonal: "export" },
        customize: function (doc) {
          doc.defaultStyle.fontSize = 8;
          doc.styles.tableHeader.fontSize = 9;
          doc.styles.title = { fontSize: 14, bold: true, alignment: "center" };
        },
      },
    ],
    columns: [
      { data: "folio", render: (d, t) => (t === "display" ? `<span class="fw-semibold">${maEsc(d)}</span>` : d) },
      {
        data: "fecha",
        render: (d, t) => (t === "display" ? maFecha(d) : t === "export" ? maFecha(d, false) : d),
      },
      {
        data: "almacen_origen",
        render: (d, t) =>
          t === "display" ? `<span class="ma-ruta"><i class="ri-logout-box-r-line text-danger"></i>${maEsc(d)}</span>` : d,
      },
      {
        data: "almacen_destino",
        render: (d, t) =>
          t === "display" ? `<span class="ma-ruta"><i class="ri-login-box-line text-success"></i>${maEsc(d)}</span>` : d,
      },
      { data: "referencia", defaultContent: "", render: (d, t) => (t === "display" ? maEsc(d) : d) },
      { data: "lote", defaultContent: "", render: (d, t) => (t === "display" ? maEsc(d) || '<span class="text-muted">—</span>' : d) },
      {
        data: "idmovimientoalmacen",
        className: "text-center",
        orderable: false,
        render: (data) =>
          `<button type="button" class="btn btn-sm btn-soft-info" title="Ver partidas del traspaso" onclick="verDetalle(${parseInt(data, 10)})">
             <i class="ri-eye-line align-middle me-1"></i> Ver
           </button>`,
      },
    ],
    order: [[0, "desc"]],
  });

  // Filtros: se aplican al cambiarlos
  ["#filtroOrigen", "#filtroDestino", "#filtroFechaInicio", "#filtroFechaFin"].forEach((sel) =>
    document.querySelector(sel)?.addEventListener("change", () => tableMovimientos.ajax.reload()),
  );

  document.querySelector("#btnFiltrar")?.addEventListener("click", () => tableMovimientos.ajax.reload());

  document.querySelector("#btnLimpiar")?.addEventListener("click", function () {
    ["#filtroOrigen", "#filtroDestino", "#filtroFechaInicio", "#filtroFechaFin"].forEach(
      (sel) => (document.querySelector(sel).value = ""),
    );
    tableMovimientos.ajax.reload();
  });

  // Catálogo de almacenes (filtros y formulario)
  fetch(base_url + "/Inv_movimientosalmacenes/getSelectAlmacenes")
    .then((res) => res.text())
    .then((html) => {
      ["#filtroOrigen", "#filtroDestino", "#almacen_origenid", "#almacen_destinoid"].forEach((sel) => {
        const el = document.querySelector(sel);
        if (!el) return;
        el.innerHTML = html;
        // En los filtros la opción vacía significa "todos", no "seleccione"
        if (sel.startsWith("#filtro") && el.options[0] && el.options[0].value === "") el.options[0].text = "Todos";
      });
    });

  // Productos para el buscador de partidas
  fetch(base_url + "/Inv_movimientosalmacenes/getSelectInventarioJson")
    .then((res) => res.json())
    .then((data) => (productosMovCache = Array.isArray(data) ? data : []));

  /* ---------- Formulario ---------- */
  const formMovimiento = document.querySelector("#formMovimiento");
  const selOrigen = document.querySelector("#almacen_origenid");
  const selDestino = document.querySelector("#almacen_destinoid");

  // Origen y destino no pueden ser el mismo
  function validarRuta() {
    const igual = selOrigen.value && selOrigen.value === selDestino.value;
    selDestino.setCustomValidity(igual ? "igual" : "");
    document.querySelector("#destinoFeedback").textContent = igual
      ? "El destino debe ser distinto al origen."
      : "Elige el almacén de destino.";
    return !igual;
  }
  selOrigen?.addEventListener("change", validarRuta);
  selDestino?.addEventListener("change", validarRuta);

  formMovimiento.addEventListener("submit", function (e) {
    e.preventDefault();

    validarRuta();
    if (!this.checkValidity()) {
      this.classList.add("was-validated");
      maAviso("Faltan datos", "Revisa los campos marcados en rojo.");
      return;
    }

    const cantidades = document.querySelectorAll('[name="cantidad[]"]');
    const productos = document.querySelectorAll('[name="inventarioid[]"]');
    let ok = false;
    cantidades.forEach((c, i) => {
      if (parseFloat(c.value) > 0 && productos[i].value) ok = true;
    });
    if (!ok) {
      maAviso("Agrega al menos una partida válida", "Cada partida necesita cantidad y producto.");
      return;
    }

    fetch(base_url + "/Inv_movimientosalmacenes/setMovimiento", {
      method: "POST",
      body: new FormData(this),
    })
      .then((res) => res.json())
      .then((obj) => {
        if (obj.status) {
          maAviso("Traspaso registrado", "La transferencia se realizó correctamente.", "success");
          limpiarFormularioTraspaso();
          tableMovimientos.ajax.reload();
        } else {
          maAviso("Error", obj.msg, "error");
        }
      });
  });

  document.querySelector("#btnLimpiarMovimiento")?.addEventListener("click", () => {
    if (!window.Swal) return limpiarFormularioTraspaso();
    Swal.fire({
      title: "¿Limpiar el formulario?",
      text: "Se borrarán los datos y las partidas capturadas.",
      icon: "question",
      showCancelButton: true,
      confirmButtonText: "Sí, limpiar",
      cancelButtonText: "Cancelar",
    }).then((r) => {
      if (r.isConfirmed) limpiarFormularioTraspaso();
    });
  });

  function limpiarFormularioTraspaso() {
    formMovimiento.reset();
    formMovimiento.classList.remove("was-validated");
    selDestino.setCustomValidity("");
    document.querySelectorAll("#tablaPartidas tbody tr").forEach((tr, i) => {
      if (i > 0) tr.remove();
    });
    recalcularGranTotal();
  }
});

/* ---------- Partidas ---------- */
const tbody = document.querySelector("#tablaPartidas tbody");
const btnAddRow = document.querySelector("#btnAddRow");

if (tbody && btnAddRow) {
  btnAddRow.addEventListener("click", () => {
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td><input name="cantidad[]" type="number" min="0" step="any" class="form-control cantidad" placeholder="0"></td>
      <td>
        <div class="position-relative">
          <input type="text" class="form-control invSearch" placeholder="Buscar por clave o descripción...">
        </div>
        <input type="hidden" name="inventarioid[]">
      </td>
      <td><input name="costo_cantidad[]" type="number" class="form-control text-end costo bg-light" value="0" readonly></td>
      <td><input name="total[]" type="number" class="form-control text-end total bg-light" readonly placeholder="0.00"></td>
      <td class="text-center"><button type="button" class="btn btn-sm btn-icon btn-soft-danger btnDel" title="Quitar partida"><i class="ri-delete-bin-line"></i></button></td>
    `;
    tbody.appendChild(tr);
    tr.querySelector(".cantidad").focus();
  });
}

document.addEventListener("click", (e) => {
  const btnDel = e.target.closest(".btnDel");
  if (!btnDel) return;
  // Siempre queda al menos una partida: si es la última, solo se limpia
  const tr = btnDel.closest("tr");
  if (document.querySelectorAll("#tablaPartidas tbody tr").length > 1) {
    tr.remove();
  } else {
    tr.querySelectorAll("input").forEach((i) => (i.value = i.classList.contains("costo") ? "0" : ""));
  }
  recalcularGranTotal();
});

function recalcularGranTotal() {
  let total = 0;
  document.querySelectorAll("#tablaPartidas .total").forEach((t) => (total += parseFloat(t.value || 0)));
  document.querySelector("#granTotal").value = total.toLocaleString("es-MX", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
}

document.addEventListener("input", (e) => {
  if (!e.target.classList.contains("cantidad") && !e.target.classList.contains("costo")) return;
  const tr = e.target.closest("tr");
  if (!tr || !tr.closest("#tablaPartidas")) return;
  const cant = parseFloat(tr.querySelector(".cantidad").value || 0);
  const costo = parseFloat(tr.querySelector(".costo").value || 0);
  tr.querySelector(".total").value = (cant * costo).toFixed(2);
  recalcularGranTotal();
});

/* ---------- Buscador de producto en partidas ---------- */
document.addEventListener("input", function (e) {
  if (!e.target.classList.contains("invSearch")) return;

  const input = e.target;
  const tr = input.closest("tr");
  const hidden = tr.querySelector('input[name="inventarioid[]"]');
  hidden.value = ""; // si cambia el texto, el producto elegido deja de ser válido

  const val = input.value.toLowerCase().trim();
  cerrarListaMov();
  if (!val) return;

  const lista = document.createElement("div");
  lista.className = "autocomplete-items list-group position-absolute w-100";
  input.parentNode.appendChild(lista);

  const resultados = productosMovCache
    .filter(
      (p) =>
        (p.cve_articulo && p.cve_articulo.toLowerCase().includes(val)) ||
        (p.descripcion && p.descripcion.toLowerCase().includes(val)),
    )
    .slice(0, 10);

  if (!resultados.length) {
    lista.innerHTML = '<div class="list-group-item text-muted">Sin coincidencias</div>';
    return;
  }

  resultados.forEach((p) => {
    const item = document.createElement("div");
    item.className = "list-group-item list-group-item-action";
    // La clave es única POR TIPO: se muestra el tipo para distinguir Componente / Refacción
    item.innerHTML = `<strong>${maEsc(p.cve_articulo)}</strong>${maTipoBadge(p.tipo_elemento)} <span class="text-muted">- ${maEsc(p.descripcion)}</span>`;
    item.addEventListener("mousedown", (ev) => ev.preventDefault());
    item.addEventListener("click", function () {
      const tipoTxt = MA_TIPOS[p.tipo_elemento] || "";
      input.value = `${p.cve_articulo}${tipoTxt ? " [" + tipoTxt + "]" : ""} - ${p.descripcion}`;
      hidden.value = p.idinventario;
      cerrarListaMov();
    });
    lista.appendChild(item);
  });
});

function cerrarListaMov() {
  document.querySelectorAll(".autocomplete-items").forEach((e) => e.remove());
}

document.addEventListener("click", function (e) {
  if (!e.target.classList.contains("invSearch")) cerrarListaMov();
});

/* ---------- Reporte (se conserva por compatibilidad) ---------- */
document.addEventListener("click", function (e) {
  const btn = e.target.closest(".btnReporteMov");
  if (!btn) return;
  window.open(
    base_url + "/Inv_movimientosalmacenes/reporte/" + btn.dataset.numero + "," + btn.dataset.almacen,
    "_blank",
  );
});

/* ---------- Detalle del traspaso ---------- */
function verDetalle(id) {
  // Encabezado: se toma del renglón de la tabla
  const fila = tableMovimientos
    ? tableMovimientos.rows().data().toArray().find((r) => parseInt(r.idmovimientoalmacen, 10) === id)
    : null;
  document.querySelector("#detFolio").textContent = fila?.folio || "—";
  document.querySelector("#detFecha").innerHTML = fila ? maFecha(fila.fecha) : "—";
  document.querySelector("#detReferencia").textContent = fila?.referencia || "—";
  document.querySelector("#detRuta").innerHTML = fila
    ? `${maEsc(fila.almacen_origen)} <i class="ri-arrow-right-line"></i> ${maEsc(fila.almacen_destino)}`
    : "—";

  fetch(base_url + "/Inv_movimientosalmacenes/getDetalle/" + id)
    .then((res) => res.json())
    .then((data) => {
      const filas = Array.isArray(data) ? data : [];
      const tb = document.getElementById("tbodyDetalle");
      let piezas = 0;
      tb.innerHTML = filas.length
        ? filas
            .map((item) => {
              piezas += parseFloat(item.cantidad) || 0;
              return `<tr>
                <td><span class="fw-semibold">${maEsc(item.cve_articulo)}</span>${maTipoBadge(item.tipo_elemento)}</td>
                <td>${maEsc(item.descripcion)}</td>
                <td class="ma-num fw-medium">${(parseFloat(item.cantidad) || 0).toLocaleString("es-MX", { maximumFractionDigits: 4 })}</td>
              </tr>`;
            })
            .join("")
        : '<tr><td colspan="3" class="text-center text-muted py-3">Este traspaso no tiene partidas</td></tr>';
      document.querySelector("#detTotalPiezas").textContent = piezas.toLocaleString("es-MX", { maximumFractionDigits: 4 });
      bootstrap.Modal.getOrCreateInstance(document.getElementById("modalDetalle")).show();
    });
}
