/* =====================================================================
   CARGA MASIVA DE MOVIMIENTOS DE INVENTARIO (conceptos con proveedor)
===================================================================== */
let divLoadingMovCarga = null;
const MC_MAX_MB = 15;

document.addEventListener("DOMContentLoaded", function () {
  divLoadingMovCarga = document.querySelector("#divLoading");

  document.querySelector("#btnDescargarPlantillaMov")?.addEventListener("click", function () {
    window.open(base_url + "/Inv_movcargamasiva/descargarPlantilla", "_blank");
  });

  document.querySelectorAll(".cm-drop").forEach(mcPrepararZona);

  const formCarga = document.querySelector("#formCargaMovimientos");
  formCarga?.addEventListener("submit", function (e) {
    e.preventDefault();
    mcSubir(formCarga);
  });

  document.querySelector("#btnLogCargaMovimientos")?.addEventListener("click", function () {
    window.open(base_url + "/Inv_movcargamasiva/exportarLog", "_blank");
  });

  // Ver reporte de un movimiento creado
  document.addEventListener("click", function (e) {
    const btn = e.target.closest(".mcReporte");
    if (!btn) return;
    window.open(
      base_url + "/Inv_movimientosinventario/reporte/" + btn.dataset.numero + "," + btn.dataset.almacen,
      "_blank",
    );
  });
});

/* ---------- Zona de archivo (clic o arrastrar) ---------- */
function mcPrepararZona(zona) {
  const input = zona.querySelector(".cm-input");
  const form = zona.closest("form");
  const btnSubmit = form.querySelector('button[type="submit"]');

  const mostrar = () => {
    const f = input.files && input.files[0];
    zona.classList.toggle("con-archivo", !!f);
    btnSubmit.disabled = !f;
    if (f) {
      zona.querySelector(".cm-archivo-nombre").textContent = f.name;
      zona.querySelector(".cm-archivo-tam").textContent = (f.size / 1024 / 1024).toFixed(2) + " MB";
    }
  };

  const validar = (f) => {
    if (!f) return false;
    if (!/\.xlsx$/i.test(f.name)) {
      mcAviso("Archivo no válido", "Sube el archivo en formato Excel (.xlsx), de preferencia la plantilla descargada.");
      return false;
    }
    if (f.size > MC_MAX_MB * 1024 * 1024) {
      mcAviso("Archivo muy grande", `El archivo supera el límite de ${MC_MAX_MB} MB.`);
      return false;
    }
    return true;
  };

  input.addEventListener("change", () => {
    if (input.files[0] && !validar(input.files[0])) input.value = "";
    mostrar();
  });

  zona.querySelector(".cm-quitar").addEventListener("click", (e) => {
    e.preventDefault();
    e.stopPropagation();
    input.value = "";
    mostrar();
  });

  ["dragenter", "dragover"].forEach((ev) =>
    zona.addEventListener(ev, (e) => {
      e.preventDefault();
      zona.classList.add("arrastrando");
    }),
  );
  ["dragleave", "drop"].forEach((ev) =>
    zona.addEventListener(ev, (e) => {
      e.preventDefault();
      zona.classList.remove("arrastrando");
    }),
  );
  zona.addEventListener("drop", (e) => {
    const f = e.dataTransfer.files && e.dataTransfer.files[0];
    if (!validar(f)) return;
    const dt = new DataTransfer();
    dt.items.add(f);
    input.files = dt.files;
    mostrar();
  });

  form.addEventListener("reset", () => setTimeout(mostrar, 0));
  mostrar();
}

function mcAviso(titulo, texto, icono = "warning") {
  if (window.Swal) Swal.fire(titulo, texto, icono);
  else alert(titulo + "\n" + texto);
}

function mcEsc(t) {
  return String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

/* ---------- Subir y mostrar el resultado ---------- */
function mcSubir(form) {
  const input = form.querySelector('input[type="file"]');
  if (!input || !input.files || input.files.length === 0) {
    mcAviso("Falta el archivo", "Elige o arrastra el archivo antes de continuar.");
    return;
  }

  const btnSubmit = form.querySelector('button[type="submit"]');
  const txt = btnSubmit.querySelector(".cm-btn-txt");
  const txtOriginal = txt ? txt.textContent : "";
  const icono = btnSubmit.querySelector("i");
  const iconoOriginal = icono ? icono.className : "";

  const terminar = () => {
    if (divLoadingMovCarga) divLoadingMovCarga.style.display = "none";
    btnSubmit.disabled = false;
    if (txt) txt.textContent = txtOriginal;
    if (icono) icono.className = iconoOriginal;
  };

  if (divLoadingMovCarga) divLoadingMovCarga.style.display = "flex";
  btnSubmit.disabled = true;
  if (txt) txt.textContent = "Procesando archivo…";
  if (icono) icono.className = "spinner-border spinner-border-sm align-middle me-1";

  fetch(base_url + "/Inv_movcargamasiva/procesarCarga", { method: "POST", body: new FormData(form) })
    .then((resp) => resp.json())
    .then((obj) => {
      terminar();

      if (!obj.status) {
        mcAviso("No se pudo procesar", obj.msg || "No fue posible procesar el archivo.");
        return;
      }

      const ok = obj.insertados || 0;
      const omitidos = obj.omitidos || 0;
      const movs = obj.movimientos || 0;
      const total = obj.totalFilas || ok + omitidos;
      const box = document.querySelector("#resultadoCargaMovimientos");
      const alertBox = document.querySelector("#alertResultadoCargaMovimientos");

      box.style.display = "block";
      alertBox.className = "alert mb-3 " + (omitidos === 0 ? "alert-success" : ok === 0 ? "alert-danger" : "alert-warning");
      alertBox.innerHTML =
        omitidos === 0
          ? `<i class="ri-checkbox-circle-line align-middle me-1"></i> Listo: se registraron las <strong>${total}</strong> filas en <strong>${movs}</strong> movimiento(s).`
          : ok === 0
            ? `<i class="ri-close-circle-line align-middle me-1"></i> No se registró ninguna fila. Revisa los motivos abajo.`
            : `<i class="ri-error-warning-line align-middle me-1"></i> Se registraron <strong>${ok}</strong> de ${total} filas en <strong>${movs}</strong> movimiento(s). <strong>${omitidos}</strong> no se procesaron; revisa los motivos abajo.`;

      box.querySelector(".cm-resumen").innerHTML = `
        <div class="row g-3">
          <div class="col-6 col-md-3"><div class="cm-res-kpi"><div class="cm-res-label">Filas en el archivo</div><div class="cm-res-valor">${total}</div></div></div>
          <div class="col-6 col-md-3"><div class="cm-res-kpi"><div class="cm-res-label">Filas registradas</div><div class="cm-res-valor text-success">${ok}</div></div></div>
          <div class="col-6 col-md-3"><div class="cm-res-kpi"><div class="cm-res-label">Movimientos creados</div><div class="cm-res-valor text-primary">${movs}</div></div></div>
          <div class="col-6 col-md-3"><div class="cm-res-kpi"><div class="cm-res-label">No procesadas</div><div class="cm-res-valor ${omitidos ? "text-danger" : ""}">${omitidos}</div></div></div>
        </div>`;

      // Movimientos creados, con su reporte
      const docs = Array.isArray(obj.documentos) ? obj.documentos : [];
      const bloqueDocs = box.querySelector(".cm-docs");
      bloqueDocs.style.display = docs.length ? "block" : "none";
      box.querySelector(".cm-docs-tabla").innerHTML = docs.length
        ? `<div class="table-responsive border rounded">
            <table class="table table-sm table-hover align-middle mb-0 cm-tabla">
              <thead class="table-light"><tr><th>Movimiento</th><th>Concepto</th><th>Almacén</th><th>Proveedor</th><th>Referencia</th><th class="text-end">Partidas</th><th></th></tr></thead>
              <tbody>${docs
                .map(
                  (d) => `<tr>
                    <td class="fw-semibold">${mcEsc(d.numero_movimiento)}</td>
                    <td>${mcEsc(d.concepto)}</td>
                    <td>${mcEsc(d.almacen)}</td>
                    <td>${mcEsc(d.proveedor)}</td>
                    <td>${mcEsc(d.referencia) || '<span class="text-muted">—</span>'}</td>
                    <td class="text-end">${mcEsc(d.partidas)}</td>
                    <td class="text-end"><button type="button" class="btn btn-sm btn-soft-danger mcReporte" data-numero="${mcEsc(d.numero_movimiento)}" data-almacen="${parseInt(d.almacenid, 10)}"><i class="ri-file-pdf-2-line align-middle me-1"></i> Reporte</button></td>
                  </tr>`,
                )
                .join("")}</tbody>
            </table>
          </div>`
        : "";

      // Filas no procesadas
      const log = Array.isArray(obj.log) ? obj.log : [];
      const bloqueLog = box.querySelector(".cm-log");
      bloqueLog.style.display = omitidos > 0 ? "block" : "none";
      document.querySelector("#btnLogCargaMovimientos").style.display = omitidos > 0 ? "inline-block" : "none";
      box.querySelector(".cm-log-tabla").innerHTML =
        omitidos > 0
          ? `<div class="table-responsive border rounded" style="max-height: 360px; overflow-y: auto;">
              <table class="table table-sm table-hover align-middle mb-0 cm-tabla">
                <thead class="table-light" style="position: sticky; top: 0;"><tr><th style="width:80px">Fila</th><th>Clave</th><th>Concepto</th><th>Motivo</th></tr></thead>
                <tbody>${log
                  .map(
                    (r) => `<tr>
                      <td class="text-muted">${mcEsc(r.fila)}</td>
                      <td class="fw-semibold">${mcEsc(r.clave) || '<span class="text-muted">—</span>'}</td>
                      <td>${mcEsc(r.concepto)}</td>
                      <td class="text-danger">${mcEsc(r.motivo)}</td>
                    </tr>`,
                  )
                  .join("")}</tbody>
              </table>
            </div>
            ${omitidos > log.length ? `<div class="text-muted fs-12 mt-1">Se muestran las primeras ${log.length} de ${omitidos}. Descarga el log para verlas todas.</div>` : ""}`
          : "";

      form.reset();
      box.scrollIntoView({ behavior: "smooth", block: "start" });
    })
    .catch(function (err) {
      terminar();
      console.error(err);
      mcAviso("Error", "Ocurrió un error en el servidor. Inténtalo de nuevo.", "error");
    });
}
