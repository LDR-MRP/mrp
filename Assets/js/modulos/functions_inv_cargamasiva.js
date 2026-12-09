/* =====================================================================
   CARGA MASIVA DE INVENTARIO (alta y actualización por Excel)
===================================================================== */
let divLoading = null;
const CM_MAX_MB = 15;

document.addEventListener("DOMContentLoaded", function () {
  divLoading = document.querySelector("#divLoading");

  // Plantilla
  document.querySelector("#btnDescargarPlantilla")?.addEventListener("click", function () {
    window.open(base_url + "/Inv_cargamasiva/descargarPlantilla", "_blank");
  });

  // Tarjetas "¿Qué quieres hacer?" -> cambian de pestaña
  document.querySelectorAll(".cm-opcion").forEach((card) => {
    const activar = () => {
      document.querySelectorAll(".cm-opcion").forEach((c) => c.classList.toggle("activa", c === card));
      const link = document.querySelector(`#nav-tab-carga a[href="${card.dataset.tab}"]`);
      if (link) bootstrap.Tab.getOrCreateInstance(link).show();
    };
    card.addEventListener("click", activar);
    card.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        activar();
      }
    });
  });

  // Zonas para arrastrar el archivo
  document.querySelectorAll(".cm-drop").forEach(prepararZona);

  // Alta masiva
  const formAltas = document.querySelector("#formAltasMasivas");
  formAltas?.addEventListener("submit", function (e) {
    e.preventDefault();
    subirArchivo({
      form: formAltas,
      url: base_url + "/Inv_cargamasiva/procesarAltas",
      boxResultado: document.querySelector("#resultadoAltas"),
      alertBox: document.querySelector("#alertResultadoAltas"),
      btnLog: document.querySelector("#btnLogAltas"),
      campoOk: "insertados",
      etiquetaOk: "Dados de alta",
      verbo: "dar de alta",
    });
  });

  // Actualización masiva
  const formActualizacion = document.querySelector("#formActualizacionMasiva");
  formActualizacion?.addEventListener("submit", function (e) {
    e.preventDefault();
    subirArchivo({
      form: formActualizacion,
      url: base_url + "/Inv_cargamasiva/procesarActualizacion",
      boxResultado: document.querySelector("#resultadoActualizacion"),
      alertBox: document.querySelector("#alertResultadoActualizacion"),
      btnLog: document.querySelector("#btnLogActualizacion"),
      campoOk: "actualizados",
      etiquetaOk: "Actualizados",
      verbo: "actualizar",
    });
  });

  document.querySelector("#btnLogAltas")?.addEventListener("click", () =>
    window.open(base_url + "/Inv_cargamasiva/exportarLog/altas", "_blank"),
  );
  document.querySelector("#btnLogActualizacion")?.addEventListener("click", () =>
    window.open(base_url + "/Inv_cargamasiva/exportarLog/actualizacion", "_blank"),
  );
});

/* ---------- Zona de archivo (clic o arrastrar) ---------- */
function prepararZona(zona) {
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
      cmAviso("Archivo no válido", "Sube el archivo en formato Excel (.xlsx), de preferencia la plantilla descargada.");
      return false;
    }
    if (f.size > CM_MAX_MB * 1024 * 1024) {
      cmAviso("Archivo muy grande", `El archivo supera el límite de ${CM_MAX_MB} MB.`);
      return false;
    }
    return true;
  };

  input.addEventListener("change", () => {
    if (input.files[0] && !validar(input.files[0])) input.value = "";
    mostrar();
  });

  zona.querySelector(".cm-quitar").addEventListener("click", (e) => {
    e.preventDefault(); // que no abra el selector de archivos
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

function cmAviso(titulo, texto, icono = "warning") {
  if (window.Swal) Swal.fire(titulo, texto, icono);
  else alert(titulo + "\n" + texto);
}

function cmEsc(t) {
  return String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

/* ---------- Subir y mostrar el resultado ---------- */
function subirArchivo(cfg) {
  const inputArchivo = cfg.form.querySelector('input[type="file"]');
  if (!inputArchivo || !inputArchivo.files || inputArchivo.files.length === 0) {
    cmAviso("Falta el archivo", "Elige o arrastra el archivo antes de continuar.");
    return;
  }

  const btnSubmit = cfg.form.querySelector('button[type="submit"]');
  const txt = btnSubmit.querySelector(".cm-btn-txt");
  const txtOriginal = txt ? txt.textContent : "";
  const icono = btnSubmit.querySelector("i");
  const iconoOriginal = icono ? icono.className : "";

  const terminar = () => {
    if (divLoading) divLoading.style.display = "none";
    btnSubmit.disabled = false;
    if (txt) txt.textContent = txtOriginal;
    if (icono) icono.className = iconoOriginal;
  };

  if (divLoading) divLoading.style.display = "flex";
  btnSubmit.disabled = true;
  if (txt) txt.textContent = "Procesando archivo…";
  if (icono) icono.className = "spinner-border spinner-border-sm align-middle me-1";

  fetch(cfg.url, { method: "POST", body: new FormData(cfg.form) })
    .then((resp) => resp.json())
    .then((objData) => {
      terminar();

      if (!objData.status) {
        cmAviso("No se pudo procesar", objData.msg || "No fue posible procesar el archivo.");
        return;
      }

      const ok = objData[cfg.campoOk] || 0;
      const omitidos = objData.omitidos || 0;
      const total = objData.totalFilas || ok + omitidos;

      // Mensaje principal
      cfg.boxResultado.style.display = "block";
      cfg.alertBox.className = "alert mb-3 " + (omitidos === 0 ? "alert-success" : ok === 0 ? "alert-danger" : "alert-warning");
      cfg.alertBox.innerHTML =
        omitidos === 0
          ? `<i class="ri-checkbox-circle-line align-middle me-1"></i> Listo: se procesaron las <strong>${total}</strong> filas del archivo.`
          : ok === 0
            ? `<i class="ri-close-circle-line align-middle me-1"></i> No se pudo ${cfg.verbo} ninguna fila. Revisa los motivos abajo.`
            : `<i class="ri-error-warning-line align-middle me-1"></i> Se procesaron <strong>${ok}</strong> de ${total} filas. <strong>${omitidos}</strong> no se procesaron; revisa los motivos abajo.`;

      // Resumen en números
      cfg.boxResultado.querySelector(".cm-resumen").innerHTML = `
        <div class="row g-3">
          <div class="col-4"><div class="cm-res-kpi"><div class="cm-res-label">Filas en el archivo</div><div class="cm-res-valor">${total}</div></div></div>
          <div class="col-4"><div class="cm-res-kpi"><div class="cm-res-label">${cfg.etiquetaOk}</div><div class="cm-res-valor text-success">${ok}</div></div></div>
          <div class="col-4"><div class="cm-res-kpi"><div class="cm-res-label">No procesadas</div><div class="cm-res-valor ${omitidos ? "text-danger" : ""}">${omitidos}</div></div></div>
        </div>`;

      // Filas no procesadas: vista previa en pantalla + log completo en Excel
      const encabezado = cfg.boxResultado.querySelector(".cm-log-encabezado");
      const tabla = cfg.boxResultado.querySelector(".cm-log-tabla");
      const log = Array.isArray(objData.log) ? objData.log : [];
      if (omitidos > 0) {
        encabezado.style.setProperty("display", "flex", "important");
        cfg.btnLog.style.display = "inline-block";
        tabla.innerHTML = `
          <div class="table-responsive border rounded" style="max-height: 360px; overflow-y: auto;">
            <table class="table table-sm table-hover align-middle mb-0 cm-log">
              <thead class="table-light" style="position: sticky; top: 0;">
                <tr><th style="width:80px">Fila</th><th>Clave</th><th>Descripción</th><th>Motivo</th></tr>
              </thead>
              <tbody>
                ${log
                  .map(
                    (r) => `<tr>
                      <td class="text-muted">${cmEsc(r.fila)}</td>
                      <td class="fw-semibold">${cmEsc(r.clave) || '<span class="text-muted">—</span>'}</td>
                      <td>${cmEsc(r.descripcion)}</td>
                      <td class="text-danger">${cmEsc(r.motivo)}</td>
                    </tr>`,
                  )
                  .join("")}
              </tbody>
            </table>
          </div>
          ${omitidos > log.length ? `<div class="text-muted fs-12 mt-1">Se muestran las primeras ${log.length} de ${omitidos}. Descarga el log para verlas todas.</div>` : ""}`;
      } else {
        encabezado.style.setProperty("display", "none", "important");
        cfg.btnLog.style.display = "none";
        tabla.innerHTML = "";
      }

      cfg.form.reset();
      cfg.boxResultado.scrollIntoView({ behavior: "smooth", block: "start" });
    })
    .catch(function (err) {
      terminar();
      console.error(err);
      cmAviso("Error", "Ocurrió un error en el servidor. Inténtalo de nuevo.", "error");
    });
}
