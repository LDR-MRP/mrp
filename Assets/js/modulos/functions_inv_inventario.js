let tableInventarios;
let currentInventarioId = null;
let modoEdicion = false;
let idLineaEditando = null;
let inventarioActual = null;
let inventarioIdReal = null;

const rutas = {
  lineas: base_url + "/Inv_lineasdproducto/getSelectLineasProductos",
  impuestos: base_url + "/Inv_inventario/getSelectImpuestos",
  marcas: base_url + "/Inv_inventario/getSelectMarcas",
  almacenes: base_url + "/Inv_inventario/getSelectAlmacenes",
  save: base_url + "/Inv_inventario/setInventario",
};

document.addEventListener("DOMContentLoaded", () => {
  const modalInv = document.getElementById("modalConfigInventario");

  if (modalInv) {
    modalInv.addEventListener("hidden.bs.modal", function () {
      limpiarModalInventario();
    });
  }

  ocultarMovimientoInicial();
  // Listado paginado del lado del servidor: solo se pide la pagina visible.
  // Busqueda, orden y filtros (Tipo / Estado) se resuelven en MySQL
  // (Inv_inventario::getInventarios -> selectInventariosPaginado).
  tableInventarios = $("#tableInventarios").DataTable({
    destroy: true,
    processing: true,
    serverSide: true,
    searchDelay: 400,
    pageLength: 10,
    // Sin orden inicial: el servidor muestra primero lo último que se dio de alta.
    // Al dar clic en un encabezado se ordena por esa columna como siempre.
    order: [],
    ajax: {
      url: base_url + "/Inv_inventario/getInventarios",
      type: "POST",
      data: function (d) {
        d.filtro_tipo =
          document.getElementById("filtroTipoInventario")?.value || "";
        d.filtro_estado =
          document.getElementById("filtroEstadoInventario")?.value || "";
      },
    },
    columns: [
      { data: "cve_articulo", render: (d, t) => (t === "display" ? `<span class="inv-clave">${d}</span>` : d) },
      { data: "descripcion" },
      { data: "tipo_elemento", render: (d, t) => (t === "display" ? invTipoBadge(d) : d) },
      { data: "estado" },
      { data: "options", orderable: false, searchable: false },
    ],
    language: {
      url: "https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json",
    },
  });

  // Indicadores de arriba (clic = filtrar)
  cargarResumenInventario();
  document.querySelectorAll("#invKpis .inv-kpi").forEach((card) =>
    card.addEventListener("click", () => {
      const fTipo = document.getElementById("filtroTipoInventario");
      const fEstado = document.getElementById("filtroEstadoInventario");
      const yaActivo = card.classList.contains("inv-kpi-activo");
      // Clic en la tarjeta ya activa = quitar el filtro
      fTipo.value = yaActivo ? "" : card.dataset.filtroTipo;
      fEstado.value = yaActivo ? "" : card.dataset.filtroEstado;
      marcarKpiActivo();
      tableInventarios.ajax.reload();
    }),
  );

  // ================================
  // FILTROS DE LA TABLA (Tipo / Estado)
  // Se mandan al servidor en ajax.data; aqui solo se recarga la tabla.
  // ================================

  document
    .getElementById("filtroTipoInventario")
    ?.addEventListener("change", function () {
      marcarKpiActivo();
      tableInventarios.ajax.reload();
    });

  document
    .getElementById("filtroEstadoInventario")
    ?.addEventListener("change", function () {
      marcarKpiActivo();
      tableInventarios.ajax.reload();
    });

  document
    .getElementById("btnLimpiarFiltrosInventario")
    ?.addEventListener("click", function () {
      const filtroTipo = document.getElementById("filtroTipoInventario");
      const filtroEstado = document.getElementById("filtroEstadoInventario");

      if (filtroTipo) filtroTipo.value = "";
      if (filtroEstado) filtroEstado.value = "";

      marcarKpiActivo();
      tableInventarios.search("").draw();
    });

  // ================================
  // IMÁGENES
  // ================================

  const contenedor = document.getElementById("contenedorImagenes");
  const btnAgregar = document.getElementById("btnAgregarImagen");

  let maxImagenes = 5;

  if (contenedor && btnAgregar) {
    let maxImagenes = 5;

    // ================================
    // AGREGAR NUEVA IMAGEN
    // ================================

    btnAgregar.addEventListener("click", () => {
      const totalActual = document.querySelectorAll(
        "#imagenesActuales .imagen-existente",
      ).length;

      const totalNuevas = contenedor.querySelectorAll(".input-imagen").length;

      if (totalActual + totalNuevas >= maxImagenes) {
        Swal.fire(
          "Límite alcanzado",
          "Solo puedes subir máximo 5 imágenes",
          "warning",
        );

        return;
      }

      const div = document.createElement("div");

      div.classList.add("input-group", "mb-2", "input-imagen-wrapper");

      div.innerHTML = `
            <input
                type="file"
                name="imagenes[]"
                class="form-control input-imagen"
                accept="image/*"
                capture="environment"
            >

            <button
                class="btn btn-danger btnEliminarImagen"
                type="button">

                <i class="bi bi-trash"></i>

            </button>
        `;

      contenedor.appendChild(div);
    });

    // ================================
    // ELIMINAR NUEVA IMAGEN
    // ================================

    contenedor.addEventListener("click", (e) => {
      const boton = e.target.closest(".btnEliminarImagen");

      if (!boton) return;

      const wrapper = boton.closest(".input-imagen-wrapper");

      if (wrapper) {
        wrapper.remove();
      }
    });
  }

  //limpiar modal
  function limpiarModalInventario() {
    console.log("Limpiando modalConfigInventario...");

    // ---------- HIDDEN  de impuestos----------
    const hidImp = document.getElementById("imp_inventarioid");
    if (hidImp) hidImp.value = "";

    // ---------- HIDDEN  de proveedores----------
    const hidProv = document.getElementById("prov_inventarioid");
    if (hidProv) hidProv.value = "";

    // ---------- HIDDEN de portal web ----------
    const hidPw = document.getElementById("pw_inventarioid");
    if (hidPw) hidPw.value = "";

    const hidPwUnidad = document.getElementById("pw_idunidad");
    if (hidPwUnidad) hidPwUnidad.value = "";

    const avisoPw = document.getElementById("avisoGuardarAntesImagenesPw");
    if (avisoPw) avisoPw.style.display = "none";

    pwTipoElementoActual = null;
    pwModoActual = null;
    const liTabPortalWebReset = document.getElementById("liTabPortalWeb");
    if (liTabPortalWebReset) liTabPortalWebReset.hidden = true;

    const liTabVinesReset = document.getElementById("liTabVines");
    if (liTabVinesReset) liTabVinesReset.hidden = true;

    const tbodyVinesLoteReset = document.getElementById("tbodyVinesLote");
    if (tbodyVinesLoteReset) tbodyVinesLoteReset.innerHTML = "";

    const tbodyVinesOrdenReset = document.getElementById("tbodyVinesOrden");
    if (tbodyVinesOrdenReset) tbodyVinesOrdenReset.innerHTML = "";

    const vinesTotalLoteReset = document.getElementById("vinesTotalLote");
    if (vinesTotalLoteReset) vinesTotalLoteReset.textContent = "0";

    const vinesTotalOrdenReset = document.getElementById("vinesTotalOrden");
    if (vinesTotalOrdenReset) vinesTotalOrdenReset.textContent = "0";

    vinesLoteRows = [];
    vinesLotePagina = 1;
    vinesOrdenRows = [];
    vinesOrdenPagina = 1;
    const seccionUnidadReset = document.getElementById("pw_seccionUnidad");
    if (seccionUnidadReset) seccionUnidadReset.hidden = true;

    const caratulaInputReset = document.getElementById("pw_imagen_caratula");
    if (caratulaInputReset) {
      caratulaInputReset.value = "";
      caratulaInputReset.style.display = "";
    }

    const caratulaActualReset = document.getElementById("pw_caratula_actual");
    toggleCaratulaActualPw(caratulaActualReset, false);

    const caratulaPreviewReset = document.getElementById("pw_caratula_preview");
    if (caratulaPreviewReset) caratulaPreviewReset.src = "";

    // ---------- SELECT impuesto ----------
    const selImp = document.getElementById("cfg_impuesto");
    if (selImp) {
      selImp.innerHTML = `<option value="">Seleccione un impuesto</option>`;
      selImp.value = "";
    }

    // ---------- SELECT proveedor ----------
    const selProv = document.getElementById("cfg_proveedor");
    if (selProv) {
      selProv.innerHTML = `<option value="">Seleccione un proveedor</option>`;
      selProv.value = "";
    }

    // ---------- TABLAS ----------
    const t1 = document.getElementById("tbodyImpuestosCfg");
    if (t1) t1.innerHTML = "";

    const t2 = document.getElementById("tbodyFiscal");
    if (t2) t2.innerHTML = "";

    const t3 = document.getElementById("tbodyMonedas");
    if (t3) t3.innerHTML = "";

    const t4 = document.getElementById("tbodyLineasAsignadas");
    if (t4) t4.innerHTML = "";

    const t6 = document.getElementById("tbodyProveedoresCfg");
    if (t6) t6.innerHTML = "";

    // ---------- PORTAL WEB: galería e inputs nuevos ----------
    const galeriaPw = document.getElementById("galeriaPortalWeb");
    if (galeriaPw) galeriaPw.innerHTML = "";

    const contNuevasPw = document.getElementById("contenedorNuevasImagenesPortalWeb");
    if (contNuevasPw) {
      contNuevasPw.innerHTML = `
        <div class="col-md-4 col-sm-6 input-imagen-pw-wrapper">
          <input type="file" class="form-control input-imagen-pw" accept="image/*">
        </div>
      `;
    }

    // ---------- FORMS ----------
    document
      .querySelectorAll("#modalConfigInventario form")
      .forEach((f) => f.reset());

    // =====================================================
    // LIMPIEZA TAB FISCAL
    // =====================================================

    const sat = document.querySelector(".satSearch");
    if (sat) sat.value = "";

    const unidad = document.querySelector(".unidadSatInput");
    if (unidad) unidad.value = "";

    const fraccion = document.querySelector(".fraccionInput");
    if (fraccion) fraccion.value = "";

    const aduana = document.querySelector(".aduanaInput");
    if (aduana) aduana.value = "";

    const c1 = document.querySelector('[name="clave_sat"]');
    if (c1) c1.value = "";

    const d1 = document.querySelector('[name="desc_sat"]');
    if (d1) d1.value = "";

    const c2 = document.querySelector('[name="clave_unidad_sat"]');
    if (c2) c2.value = "";

    const d2 = document.querySelector('[name="desc_clave_unidad_sat"]');
    if (d2) d2.value = "";

    const c3 = document.querySelector('[name="clave_fraccion_sat"]');
    if (c3) c3.value = "";

    const d3 = document.querySelector('[name="desc_clave_fraccion_sat"]');
    if (d3) d3.value = "";

    const c4 = document.querySelector('[name="clave_aduana_sat"]');
    if (c4) c4.value = "";

    const d4 = document.querySelector('[name="desc_clave_aduana_sat"]');
    if (d4) d4.value = "";

    const bloque = document.getElementById("bloqueFiscalTabla");
    if (bloque) bloque.classList.add("d-none");

    // ---------- VOLVER A PRIMER TAB ----------
    const firstTab = document.querySelector("#modalConfigInventario .nav-link");
    if (firstTab) {
      new bootstrap.Tab(firstTab).show();
    }

    // ---------- RESET ID GLOBAL ----------
    currentInventarioId = null;
  }

  /* =============================
     CONFIGURACIÓN
  ============================= */

  const tabsConfig = {
    agregarProducto: {
      form: "#formInventarioProducto",
      selectLinea: "#lineaproductoid_producto",
      selectAlmacen: "#almacenid",
      tipo: "P",
    },
    agregarServicio: {
      form: "#formInventarioServicio",
      tipo: "S",
    },
    agregarKit: {
      form: "#formInventarioKit",
      tipo: "K",
    },
  };

  /* =============================
   NUEVO INVENTARIO
============================= */
  document
    .querySelector('a[href="#agregarProducto"]')
    ?.addEventListener("click", () => {
      resetFormularioInventario();
      if (typeof cargarAlmacenes === "function") cargarAlmacenes("#almacenid"); // no existe en este módulo: tronaba y ya no cargaba impuestos/marcas/proveedores
      cargarImpuestos("#idimpuesto"); //
      cargarMarcas("#idmarca"); //
      cargarProveedores("#id_proveedor"); //
    });

  /* =============================
     CARGA SELECT LÍNEAS
  ============================= */
  function cargarLineas(selectId, selectedValue = "") {
    const select = document.querySelector(selectId);
    if (!select) return;

    const request = new XMLHttpRequest();
    request.open("GET", rutas.lineas, true);
    request.send();

    request.onreadystatechange = () => {
      if (request.readyState === 4 && request.status === 200) {
        select.innerHTML = request.responseText;
        if (selectedValue) select.value = selectedValue;
      }
    };
  }

  // 🔥 ESTA LÍNEA ES LA CLAVE
  window.cargarLineas = cargarLineas;

  function cargarImpuestos(selectId, selectedValue = "") {
    const select = document.querySelector(selectId);
    if (!select) return;

    const request = new XMLHttpRequest();
    request.open("GET", rutas.impuestos, true);
    request.send();

    request.onreadystatechange = () => {
      if (request.readyState === 4 && request.status === 200) {
        select.innerHTML = request.responseText;
        if (selectedValue) select.value = selectedValue;
      }
    };
  }
  // 🔹 HACERLA GLOBAL
  window.cargarImpuestos = cargarImpuestos;

  function cargarMarcas(selectId, selectedValue = "") {
    const select = document.querySelector(selectId);
    if (!select) return;

    const request = new XMLHttpRequest();
    request.open("GET", rutas.marcas, true);
    request.send();

    request.onreadystatechange = () => {
      if (request.readyState === 4 && request.status === 200) {
        select.innerHTML = request.responseText;
        if (selectedValue) select.value = selectedValue;
      }
    };
  }
  // 🔹 HACERLA GLOBAL
  window.cargarMarcas = cargarMarcas;

  function cargarProveedores(selectId, selectedValue = "") {
    const select = document.querySelector(selectId);
    if (!select) return;

    const request = new XMLHttpRequest();
    request.open("GET", rutas.impuestos, true);
    request.send();

    request.onreadystatechange = () => {
      if (request.readyState === 4 && request.status === 200) {
        select.innerHTML = request.responseText;
        if (selectedValue) select.value = selectedValue;
      }
    };
  }
  // 🔹 HACERLA GLOBAL
  window.cargarProveedores = cargarProveedores;

  /* =============================
     EVENTOS DE TABS
  ============================= */
  document.querySelectorAll('[data-bs-toggle="tab"]').forEach((tab) => {
    tab.addEventListener("shown.bs.tab", (e) => {
      const targetId = e.target.getAttribute("href").replace("#", "");
      const config = tabsConfig[targetId];

      // =====================================================
      // SOLO LIMPIAR SI NO ESTAMOS EDITANDO
      // =====================================================

      if (!modoEdicion) {
        resetFormularioInventario();
      }

      // =====================================================
      // OCULTAR KIT SI NO ES KIT
      // =====================================================

      if (targetId !== "agregarKit") {
        const kitContainer = document.getElementById("kit_config_container");

        if (kitContainer) {
          kitContainer.style.display = "none";
        }
      }

      // =====================================================
      // CARGAR SELECTS
      // =====================================================

      if (config) {
        cargarImpuestos("#idimpuesto");
        cargarMarcas("#idmarca");
        cargarProveedores("#id_proveedor");
      }

      // =====================================================
      // BOTÓN
      // =====================================================

      const btnText = document.querySelector("#btnText");

      if (btnText) {
        if (modoEdicion) {
          btnText.textContent = "ACTUALIZAR";
        } else {
          btnText.textContent = "GUARDAR";
        }
      }
    });
  });

  /* =============================
     SUBMIT GENÉRICO
  ============================= */
  Object.values(tabsConfig).forEach((config) => {
    const form = document.querySelector(config.form);
    if (!form) return;

    form.addEventListener("submit", (e) => {
      e.preventDefault();

      //  Crear FormData
      const formData = new FormData(form);

      //  Envío AJAX
      const request = new XMLHttpRequest();
      request.open("POST", rutas.save, true);
      request.send(formData);

      request.onload = () => {
        try {
          const res = JSON.parse(request.responseText);

          if (res.status === true) {
            Swal.fire("Correcto", res.msg, "success");

            // 🔄 Recargar tabla SIEMPRE
            if (typeof tableInventarios !== "undefined") {
              tableInventarios.ajax.reload();
            }
            cargarResumenInventario();

            // 🔹 PRODUCTO / SERVICIO
            if (
              res.tipo === "P" ||
              res.tipo === "S" ||
              res.tipo === "C" ||
              res.tipo === "H" ||
              res.tipo === "R" ||
              res.tipo === "I"
            ) {
              // ================================
              // LIMPIAR FORMULARIO
              // ================================

              form.reset();
              modoTipoElemento(false);

              // ================================
              // LIMPIAR INPUTS DE IMÁGENES
              // ================================

              const contenedorImagenes =
                document.getElementById("contenedorImagenes");

              if (contenedorImagenes) {
                contenedorImagenes.innerHTML = "";
              }

              // ================================
              // LIMPIAR IMÁGENES EXISTENTES
              // ================================

              const imagenesActuales =
                document.getElementById("imagenesActuales");

              if (imagenesActuales) {
                imagenesActuales.innerHTML = "";
              }

              // ================================
              // VOLVER A LISTADO
              // ================================

              const tabTabla = document.querySelector(
                'a[href="#listInventarios"]',
              );

              if (tabTabla) {
                new bootstrap.Tab(tabTabla).show();
              }
            }

            // 🔹 KIT
            if (res.tipo === "K") {
              inventarioIdReal = res.id; // 🔥 GUARDAR ID REAL

              const container = document.getElementById("kit_config_container");
              const inputKitId = document.getElementById("kitid");

              if (container && inputKitId) {
                inputKitId.value = "";
                container.style.display = "block";
                container.scrollIntoView({ behavior: "smooth" });
              }
            }
          } else {
            Swal.fire({
              icon: "warning",
              title: "Atención",
              text: res.msg,
              confirmButtonColor: "#3085d6",
            });

            const inputClave = form.querySelector("#cve_articulo");
            if (inputClave) inputClave.focus();

            return;
          }

          console.log(res);
        } catch (err) {
          console.error("Respuesta inválida:", request.responseText);
          Swal.fire("Error", "Respuesta inválida del servidor", "error");
        }
      };

      request.onerror = () => {
        Swal.fire("Error", "No se pudo conectar con el servidor", "error");
      };
    });
  });
  // 🔹 GUARDAR UBICACION
  const form = document.getElementById("formUbicacionInventario");

  if (form) {
    form.addEventListener("submit", guardarUbicacion);
  } else {
    console.warn("No se encontró el formulario de ubicaciones");
  }

  // HABILITAR CLAVE ALTERNA
  document
    .getElementById("btn_habilitar_clave_alterna")
    .addEventListener("click", function () {
      const inputClave = document.getElementById("clave_alterna");
      const contenedorTipo = document.getElementById(
        "tipo_asignacion_container",
      );

      inputClave.disabled = false;
      inputClave.required = true;

      contenedorTipo.style.display = "block";
    });

  /* =============================
     KIT CONFIG (NUEVO)
  ============================= */
  initKitConfig();

  function initKitConfig() {
    const kitContainer = document.getElementById("kit_config_container");
    if (!kitContainer) return; // ⛔ no estamos en kits

    let tbody = document.querySelector("#tabla_componentes tbody");
    let btnAgregar = document.getElementById("btn_agregar_fila");

    if (!tbody || !btnAgregar) return;

    let index = 0;

    /* =============================
     AGREGAR FILA
  ============================= */
    btnAgregar.addEventListener("click", () => {
      index++;

      const tr = document.createElement("tr");
      tr.innerHTML = `
      <td>
        <input type="number" min="0.0001" step="0.0001"
          class="form-control form-control-sm cantidad"
          name="componentes[${index}][cantidad]">
      </td>

      <td>
        <input type="text"
          class="form-control form-control-sm buscarProducto"
          placeholder="Buscar por clave o descripción">

        <input type="hidden"
          class="producto_id"
          name="componentes[${index}][idinventario]">

        <div class="list-group position-absolute z-3 d-none resultados"></div>
      </td>


      <td>
        <input type="number"
          class="form-control form-control-sm porcentaje"
          readonly>
      </td>

      <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger btnEliminar">
          <i class="bi bi-trash"></i>
        </button>
      </td>
    `;

      tbody.appendChild(tr);

      actualizarTotales();
    });
    /* =============================
     BUSCADOR DE PRODUCTOS
  ============================= */

    document.addEventListener("input", function (e) {
      if (!e.target.classList.contains("buscarProducto")) return;

      const input = e.target;
      const query = input.value.trim();
      const contenedor = input.closest("td").querySelector(".resultados");

      if (query.length < 2) {
        contenedor.classList.add("d-none");
        contenedor.innerHTML = "";
        return;
      }

      const request = new XMLHttpRequest();
      request.open(
        "GET",
        base_url +
          "/Inv_inventario/buscarProductoKit?term=" +
          encodeURIComponent(query),
        true,
      );
      request.send();

      request.onload = () => {
        if (request.status === 200) {
          const data = JSON.parse(request.responseText);
          contenedor.innerHTML = "";

          data.forEach((item) => {
            const a = document.createElement("a");
            a.className = "list-group-item list-group-item-action";
            a.innerHTML = `<strong>${item.cve_articulo}</strong> - ${item.descripcion}`;
            a.onclick = () => {
              input.value = item.descripcion;
              input.closest("td").querySelector(".producto_id").value =
                item.idinventario;
              contenedor.classList.add("d-none");
            };
            contenedor.appendChild(a);
          });

          contenedor.classList.remove("d-none");
        }
      };
    });

    /* =============================
     ELIMINAR FILA
  ============================= */
    tbody.addEventListener("click", (e) => {
      if (e.target.closest(".btnEliminar")) {
        e.target.closest("tr").remove();
        actualizarTotales();
      }
    });

    /* =============================
     RECÁLCULO
  ============================= */
    tbody.addEventListener("input", actualizarTotales);
  }

  /* =============================
     GUARDAR CONFIGURACIÓN KIT
  ============================= */
  document.getElementById("btnGuardarKit").addEventListener("click", () => {
    const kitid = document.getElementById("kitid").value || null;

    const formData = new FormData();
    const kitConfigId = document.getElementById("kitid").value;

    if (kitConfigId) {
      formData.append("kitid", kitConfigId);
    }

    formData.append("inventarioid", inventarioIdReal);
    formData.append("precio", document.getElementById("precio").value || 0);
    formData.append(
      "descripcion",
      document.getElementById("descripcion_kit").value,
    );

    document
      .querySelectorAll("#tabla_componentes tbody tr")
      .forEach((tr, i) => {
        const producto = tr.querySelector(".producto_id")?.value;
        const cantidad = tr.querySelector(".cantidad")?.value;
        const porcentaje = tr.querySelector(".porcentaje")?.value;

        if (producto && cantidad) {
          formData.append(`componentes[${i}][idinventario]`, producto);
          formData.append(`componentes[${i}][cantidad]`, cantidad);
          formData.append(`componentes[${i}][porcentaje]`, porcentaje || 0);
        }
      });

    // 🔥 decidir si es editar o nuevo
    const url = "/Inv_inventario/setKitConfig";

    console.log("inventarioIdReal:", inventarioIdReal);
    console.log("kitid:", document.getElementById("kitid").value);

    fetch(base_url + url, {
      method: "POST",
      body: formData,
    })
      .then((res) => res.text()) // 🔥 CAMBIO IMPORTANTE
      .then((text) => {
        console.log("RESPUESTA DEL SERVIDOR:", text); // 🔥 VER ERROR REAL

        let res;
        try {
          res = JSON.parse(text);
        } catch (e) {
          Swal.fire(
            "Error",
            "El servidor devolvió un error (no es JSON)",
            "error",
          );
          return;
        }
        if (res.status) {
          Swal.fire("Correcto", res.msg, "success");

          // 🔹 Limpiar formulario kit
          document.getElementById("precio").value = "";
          document.getElementById("descripcion_kit").value = "";

          // 🔹 Limpiar tabla de componentes
          const tbody = document.querySelector("#tabla_componentes tbody");
          tbody.innerHTML = "";

          // 🔹 Ocultar configuración
          document.getElementById("kit_config_container").style.display =
            "none";

          // 🔹 Limpiar kitid
          document.getElementById("kitid").value = "";

          // 🔄 Recargar tabla principal
          if (typeof tableInventarios !== "undefined") {
            tableInventarios.ajax.reload(null, false);
          }
          cargarResumenInventario();

          // 🔁 Volver a tabla principal
          setTimeout(() => {
            const tabTabla = document.querySelector(
              'a[data-bs-toggle="tab"][href="#listInventarios"]',
            );
            if (tabTabla) {
              bootstrap.Tab.getOrCreateInstance(tabTabla).show();
            }
          }, 300);
        } else {
          Swal.fire("Error", res.msg, "error");
        }
      });
  });
});

function actualizarTotales() {
  let totalCantidad = 0;
  let partidas = 0;

  const filas = document.querySelectorAll("#tabla_componentes tbody tr");

  // 🔹 Sumar cantidades
  filas.forEach((tr) => {
    const cantidad = parseFloat(tr.querySelector(".cantidad")?.value || 0);
    if (cantidad > 0) {
      totalCantidad += cantidad;
      partidas++;
    }
  });

  // 🔹 Calcular porcentajes
  filas.forEach((tr) => {
    const cantidad = parseFloat(tr.querySelector(".cantidad")?.value || 0);
    const porcentajeInput = tr.querySelector(".porcentaje");

    if (cantidad > 0 && totalCantidad > 0) {
      const porcentaje = (cantidad / totalCantidad) * 100;
      porcentajeInput.value = porcentaje.toFixed(2);
    } else {
      porcentajeInput.value = "0.00";
    }
  });

  // 🔹 Mostrar totales
  document.getElementById("total_partidas").textContent = partidas;
  document.getElementById("total_kit").textContent = totalCantidad.toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// ------------------------------------------------------------------------
//  VER EL DETALLE DEL INVENTARIO
// ------------------------------------------------------------------------
function fntViewInventario(idinventario) {
  let request = new XMLHttpRequest();
  let ajaxUrl = base_url + "/Inv_inventario/getInventario/" + idinventario;

  request.open("GET", ajaxUrl, true);
  request.send();

  request.onreadystatechange = function () {
    if (request.readyState == 4 && request.status == 200) {
      let objData = JSON.parse(request.responseText);

      if (objData.status) {
        const data = objData.data;

        let estadoHtml =
          data.estado == 2
            ? '<span class="badge bg-success-subtle text-success">Activo</span>'
            : '<span class="badge bg-danger-subtle text-danger">Inactivo</span>';

        const txt = (v) => (v === null || v === undefined || v === "" ? "—" : invEsc(v));

        document.querySelector("#celClave").innerHTML = txt(data.cve_articulo);
        document.querySelector("#celDescripcion").innerHTML = txt(data.descripcion);
        document.querySelector("#celNotas").innerHTML = txt(data.notas);
        document.querySelector("#celTipo").innerHTML = invTipoBadge(INV_TIPOS[data.tipo_elemento] || data.tipo_elemento);
        document.querySelector("#celUnidadEntrada").innerHTML = txt(data.unidad_entrada);
        document.querySelector("#celUnidadSalida").innerHTML = txt(data.unidad_salida);
        // 1.000000 -> 1 ; 0.250000 -> 0.25
        const num = (v) => (v === null || v === undefined || v === "" || isNaN(v) ? txt(v) : String(parseFloat(v)));
        document.querySelector("#celFactor").innerHTML = num(data.factor_unidades);
        document.querySelector("#celPeso").innerHTML = num(data.peso);
        document.querySelector("#celVolumen").innerHTML = num(data.volumen);
        document.querySelector("#celSerie").innerHTML =
          data.serie === "S" ? "Sí" : "No";
        document.querySelector("#celLote").innerHTML =
          data.lote === "S" ? "Sí" : "No";
        document.querySelector("#celPedimiento").innerHTML =
          data.pedimiento === "S" ? "Sí" : "No";
        document.querySelector("#celFecha").innerHTML = data.fecha_creacion
          ? String(data.fecha_creacion).substring(0, 10).split("-").reverse().join("/")
          : "—";
        document.querySelector("#celEstado").innerHTML = estadoHtml;

        // ✅ CLAVES ALTERNAS
        let htmlClave = "Sin clave alterna";

        const claves = data.claves || [];

        if (claves.length > 0 && claves[0].cve_alterna) {
          htmlClave = claves
            .map((c) => {
              let tipo = "Interna";
              if (c.tipo_clave === "C") tipo = "Cliente";
              if (c.tipo_clave === "V") tipo = "Proveedor";
              if (c.tipo_clave === "I") tipo = "Interna";

              return `<span class="me-1">
                ${c.cve_alterna} (${tipo})
              </span>`;
            })
            .join("");
        }

        document.querySelector("#celClaveAlterna").innerHTML = htmlClave;

        // 🔥 IMÁGENES (YA CORRECTO)
        const contenedor = document.querySelector("#contenedorImagenesView");
        contenedor.innerHTML = "";

        // 🔹 contenedor tipo grid
        contenedor.classList.add("d-flex", "flex-wrap", "gap-2");

        if (data.imagenes && data.imagenes.length > 0) {
          data.imagenes.forEach((img) => {
            const ruta =
              base_url + "/Assets/uploads/inventario_imagenes/" + img.foto;

            const wrapper = document.createElement("div");
            wrapper.style.cursor = "pointer";

            const image = document.createElement("img");
            image.src = ruta;
            image.style.width = "120px";
            image.style.height = "120px";
            image.style.objectFit = "cover";
            image.classList.add("rounded", "shadow-sm", "border");

            // 🔥 hover effect
            image.onmouseover = () => {
              image.style.transform = "scale(1.05)";
              image.style.transition = "0.2s";
            };

            image.onmouseout = () => {
              image.style.transform = "scale(1)";
            };

            // 🔥 click para ver grande
            image.onclick = () => abrirImagenGrande(ruta);

            wrapper.appendChild(image);
            contenedor.appendChild(wrapper);
          });
        } else {
          contenedor.innerHTML = "<span class='text-muted'>Sin imágenes</span>";
        }

        $("#modalViewInventario").modal("show");
      } else {
        Swal.fire("Error", objData.msg, "error");
      }
    }
  };
}

function abrirImagenGrande(ruta) {
  const img = document.getElementById("imgGrande");
  img.src = ruta;

  const modal = new bootstrap.Modal(
    document.getElementById("modalImagenGrande"),
  );

  modal.show();
}

function fntEditInventario(idinventario) {
  modoEdicion = true;

  bloquearTipoElemento();
  ocultarMovimientoInicial();

  const request = new XMLHttpRequest();

  request.open(
    "GET",
    base_url + "/Inv_inventario/getInventario/" + idinventario,
    true,
  );

  request.send();

  request.onload = () => {
    const res = JSON.parse(request.responseText);

    if (!res.status) {
      Swal.fire("Error", res.msg, "error");
      return;
    }

    const data = res.data;

    // =====================================================
    // IMÁGENES EXISTENTES
    // =====================================================

    const contenedorActuales = document.getElementById("imagenesActuales");

    if (contenedorActuales) {
      contenedorActuales.innerHTML = "";

      if (data.imagenes && data.imagenes.length > 0) {
        data.imagenes.forEach((img) => {
          const ruta =
            base_url + "/Assets/uploads/inventario_imagenes/" + img.foto;

          console.log("IMAGEN:", img);
          console.log("ID FOTOINVENTARIO:", img.idfotoinventario);

          contenedorActuales.innerHTML += `
                        <div
                            class="imagen-existente border rounded p-2"
                            style="width:180px;"
                        >

                            <img
                                src="${ruta}"
                                alt="${img.foto}"
                                class="img-fluid rounded border mb-2"
                                style="
                                    width:150px;
                                    height:150px;
                                    object-fit:cover;
                                    cursor:pointer;
                                "
                                onclick="abrirImagenGrande('${ruta}')"
                            >

                            <div
                                class="small text-muted text-truncate mb-2"
                                title="${img.foto}"
                            >
                                ${img.foto}
                            </div>

                            <button
                                type="button"
                                class="btn btn-danger btn-sm w-100 btnEliminarImagenExistente"
                                data-id="${img.idfotoinventario}"
                            >
                                <i class="bi bi-trash"></i>
                                Eliminar
                            </button>

                        </div>
                    `;
        });
      } else {
        contenedorActuales.innerHTML = `
                    <span class="text-muted">
                        Sin imágenes
                    </span>
                `;
      }
    }

    // =====================================================
// ABRIR TAB
// =====================================================

abrirTabEdicion(data.tipo_elemento);

// =====================================================
// ESPERAR A QUE BOOTSTRAP CAMBIE EL TAB
// Y DESPUÉS LLENAR FORMULARIO
// =====================================================

setTimeout(() => {

    llenarFormularioInventario(data);

    if (data.tipo_elemento === "K") {
        cargarKitParaEdicion(data.idinventario);
    }

    document.querySelector("#btnText").textContent = "ACTUALIZAR";

}, 100);
  };
}

// =====================================================
// ELIMINAR IMAGEN EXISTENTE
// =====================================================

document.addEventListener("click", function (e) {
  const boton = e.target.closest(".btnEliminarImagenExistente");

  // No fue un click sobre el botón
  if (!boton) return;

  const id = boton.dataset.id;

  if (!id) {
    console.error("No se encontró idfotoinventario");
    return;
  }

  Swal.fire({
    title: "¿Eliminar imagen?",
    text: "La imagen será eliminada permanentemente.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Sí, eliminar",
    cancelButtonText: "Cancelar",
    confirmButtonColor: "#d33",
  }).then((result) => {
    if (!result.isConfirmed) return;

    // Deshabilitar botón mientras procesa
    boton.disabled = true;

    fetch(base_url + "/Inv_inventario/deleteImagen", {
      method: "POST",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
      },
      body: new URLSearchParams({
        idfotoinventario: id,
      }),
    })
      .then((response) => {
        return response.text().then((text) => {
          console.log("STATUS HTTP:", response.status);
          console.log("RESPUESTA DELETE:", text);

          if (!response.ok) {
            throw new Error("HTTP " + response.status + ": " + text);
          }

          return text;
        });
      })

      .then((text) => {
        console.log("RESPUESTA deleteImagen:", text);

        let res;

        try {
          res = JSON.parse(text);
        } catch (error) {
          console.error("La respuesta no es JSON:", text);

          throw new Error("El servidor no devolvió JSON válido.");
        }

        if (res.status) {
          Swal.fire({
            icon: "success",
            title: "Imagen eliminada",
            text: res.msg || "La imagen fue eliminada correctamente.",
            timer: 1500,
            showConfirmButton: false,
          });

          // Eliminar visualmente la imagen
          const contenedor =
            boton.closest(".imagen-existente") || boton.closest(".border");

          if (contenedor) {
            contenedor.remove();
          }
        } else {
          boton.disabled = false;

          Swal.fire(
            "Error",
            res.msg || "No se pudo eliminar la imagen.",
            "error",
          );
        }
      })
      .catch((error) => {
        console.error("ERROR ELIMINANDO IMAGEN:", error);

        boton.disabled = false;

        Swal.fire(
          "Error",
          error.message || "No se pudo conectar con el servidor.",
          "error",
        );
      });
  });
});

function cargarKitParaEdicion(idinventario) {
  inventarioIdReal = idinventario; // 🔥 IMPORTANTE
  // 🔥 CAMBIAR BOTÓN
  const btnText = document.querySelector("#btnText");
  if (btnText) btnText.textContent = "ACTUALIZAR";
  fetch(base_url + "/Inv_inventario/getKitCompleto/" + idinventario)
    .then((res) => res.json())
    .then((res) => {
      if (!res.status) {
        Swal.fire("Aviso", res.msg, "warning");
        return;
      }

      const { config, detalle } = res.data;

      // 🔹 Mostrar contenedor
      const container = document.getElementById("kit_config_container");
      container.style.display = "block";

      // 🔹 Set header
      document.getElementById("kitid").value = config.idkitconfig;
      document.getElementById("precio").value = config.precio;
      document.getElementById("descripcion_kit").value = config.descripcion;

      const tbody = document.querySelector("#tabla_componentes tbody");
      tbody.innerHTML = "";

      let index = 0;

      detalle.forEach((item) => {
        index++;

        const tr = document.createElement("tr");

        tr.innerHTML = `
          <td>
            <input type="number" class="form-control form-control-sm cantidad"
              value="${item.cantidad}">
          </td>

          <td>
            <input type="text" class="form-control form-control-sm"
              value="${item.cve_articulo} - ${item.descripcion}" readonly>

            <input type="hidden" class="producto_id"
              value="${item.producto_id}">
          </td>

          <td>
            <input type="number" class="form-control form-control-sm porcentaje"
              value="${item.porcentaje}" readonly>
          </td>

          <td class="text-center">
            <button type="button" class="btn btn-sm btn-danger btnEliminar">
              🗑
            </button>
          </td>
        `;

        tbody.appendChild(tr);
      });

      actualizarTotales();
    });
}

function abrirTabEdicion(tipo) {
  let tabId = null;

  if (tipo === "P" || tipo === "C" || tipo === "H" || tipo === "R" || tipo === "I") {
    tabId = "#agregarProducto";
  }

  if (tipo === "S") {
    tabId = "#agregarServicio";
  }

  if (tipo === "K") {
    tabId = "#agregarKit";
  }

  if (tabId) {
    const tab = document.querySelector(`a[href="${tabId}"]`);
    if (tab) {
      new bootstrap.Tab(tab).show();
    }
  }
}

function llenarFormularioInventario(data) {
  // 🔥 RESET CLAVE ALTERNA SIEMPRE
  const inputClave = document.getElementById("clave_alterna");
  const tipoSelect = document.getElementById("tipo_asignacion");
  const contenedorTipo = document.getElementById("tipo_asignacion_container");

  if (inputClave) {
    inputClave.value = "";
    inputClave.disabled = true;
  }

  if (tipoSelect) {
    tipoSelect.value = "";
  }

  if (contenedorTipo) {
    contenedorTipo.style.display = "none";
  }
  let form = null;

  // 🔹 marcar tipo_elemento (radio)
  const radios = document.querySelectorAll('input[name="tipo_elemento"]');

  radios.forEach((r) => {
    r.checked = r.value === data.tipo_elemento;
  });
  modoTipoElemento(data.tipo_elemento === "P");

  // 🔹 detectar formulario activo
  if (
    data.tipo_elemento === "P" ||
    data.tipo_elemento === "C" ||
    data.tipo_elemento === "H" ||
    data.tipo_elemento === "R" ||
    data.tipo_elemento === "I"
  ) {
    form = document.querySelector("#formInventarioProducto");
  }

  if (data.tipo_elemento === "S") {
    form = document.querySelector("#formInventarioServicio");
  }

  if (data.tipo_elemento === "K") {
    form = document.querySelector("#formInventarioKit");
  }

  if (!form) return;

  // 🔹 helper local
  const set = (selector, value) => {
    const el = form.querySelector(selector);
    if (el && value !== undefined && value !== null) {
      el.value = value;
    }
  };

  // 🔹 llenar campos
  set('[name="idinventario"]', data.idinventario);
  set('[name="cve_articulo"]', data.cve_articulo);
  set('[name="descripcion"]', data.descripcion);
  // 🔒 BLOQUEAR SKU/CLAVE EN EDICIÓN
  const inputCve = form.querySelector('[name="cve_articulo"]');

  if (inputCve) {
    inputCve.readOnly = true;
    inputCve.classList.add("bg-light");
  }
  set('[name="notas"]', data.notas);
// =====================================================
// UNIDADES
// =====================================================

console.log("UNIDAD ENTRADA BD:", data.unidad_entrada);
console.log("UNIDAD SALIDA BD:", data.unidad_salida);

const selectEntrada = form.querySelector('[name="unidad_entrada"]');
const selectSalida = form.querySelector('[name="unidad_salida"]');

console.log("SELECT ENTRADA:", selectEntrada);
console.log("SELECT SALIDA:", selectSalida);

if (selectEntrada) {
    selectEntrada.value = data.unidad_entrada || "";
}

if (selectSalida) {
    selectSalida.value = data.unidad_salida || "";
}

console.log(
    "VALOR FINAL ENTRADA:",
    selectEntrada ? selectEntrada.value : "NO ENCONTRADO"
);

console.log(
    "VALOR FINAL SALIDA:",
    selectSalida ? selectSalida.value : "NO ENCONTRADO"
);
  set('[name="factor_unidades"]', data.factor_unidades);
  set('[name="tiempo_surtido"]', data.tiempo_surtido);
  set('[name="peso"]', data.peso);
  set('[name="volumen"]', data.volumen);
  set('[name="unidad_empaque"]', data.unidad_empaque);
  set('[name="ultimo_costo"]', data.ultimo_costo);
  set('[name="ubicacion"]', data.ubicacion);
  set('[name="estado"]', data.estado);

  // CARGAR MARCA SELECCIONADA
  cargarMarcas("#idmarca", data.idmarca);

  //  CHECKS
  document.getElementById("serie").checked = data.serie === "S";
  document.getElementById("lote").checked = data.lote === "S";
  document.getElementById("pedimiento").checked = data.pedimiento === "S";

  //  CLAVE ALTERNA
  if (data.claves && data.claves.length > 0) {
    const clave = data.claves[0];

    const inputClave = document.getElementById("clave_alterna");
    const tipoSelect = document.getElementById("tipo_asignacion");
    const contenedorTipo = document.getElementById("tipo_asignacion_container");

    inputClave.disabled = false;
    inputClave.value = clave.cve_alterna;

    if (clave.tipo) {
      contenedorTipo.style.display = "block";
      tipoSelect.value = clave.tipo;
    }
  }

  console.log("===== FINAL LLENAR FORMULARIO =====");

console.log(
    "Entrada FINAL:",
    document.getElementById("unidad_entrada")?.value
);

console.log(
    "Salida FINAL:",
    document.getElementById("unidad_salida")?.value
);
}

function bloquearTipoElemento() {
  document
    .querySelectorAll('input[name="tipo_elemento"]')
    .forEach((radio) => {});
}

/* Los productos (P) los da de alta Ingeniería:
   - Alta nueva: no se ofrece "Producto" (se elige Componente, Herramienta, Refacción o Insumo).
   - Edición de un producto existente: se muestra "Producto" y se bloquean los demás tipos,
     para no convertir una unidad de Ingeniería en otro tipo de artículo. */
function modoTipoElemento(editandoProducto) {
  const wrap = document.getElementById("wrapTipoProducto");
  const aviso = document.getElementById("avisoAltaProductos");
  if (wrap) wrap.classList.toggle("d-none", !editandoProducto);
  if (aviso) aviso.classList.toggle("d-none", !!editandoProducto);
  document.querySelectorAll('#formInventarioProducto input[name="tipo_elemento"]').forEach((r) => {
    r.disabled = editandoProducto ? r.value !== "P" : r.value === "P";
  });
  if (!editandoProducto) {
    const p = document.getElementById("producto");
    if (p && p.checked) document.getElementById("componente").checked = true;
  }
}

document.addEventListener("DOMContentLoaded", () => modoTipoElemento(false));

function resetFormularioInventario() {
  // 🔹 Reset TODOS los forms
  document
    .querySelectorAll(
      `
    #formInventarioProducto,
    #formInventarioServicio,
    #formInventarioKit
  `,
    )
    .forEach((form) => form.reset());
  modoTipoElemento(false);

  // =====================================================
  // LIMPIAR IMÁGENES
  // =====================================================

  // Limpiar inputs de imágenes nuevas
  const contenedorImagenes = document.getElementById("contenedorImagenes");

  if (contenedorImagenes) {
    contenedorImagenes.innerHTML = "";
  }

  // Limpiar imágenes existentes
  const imagenesActuales = document.getElementById("imagenesActuales");

  if (imagenesActuales) {
    imagenesActuales.innerHTML = "";
  }

  // 🔹 Limpiar IDs (modo edición)
  document
    .querySelectorAll('[name="idinventario"]')
    .forEach((el) => (el.value = ""));

  // 🔹 Reset selects
  ["#almacenid"].forEach((sel) => {
    const s = document.querySelector(sel);
    if (s) s.innerHTML = "";
  });

  // 🔹 Reset botón
  const btnText = document.querySelector("#btnText");
  if (btnText) btnText.textContent = "GUARDAR";

  // 🔹 Quitar modo edición
  modoEdicion = false;

  // 🔹 Ocultar kit
  const kitContainer = document.getElementById("kit_config_container");
  if (kitContainer) kitContainer.style.display = "none";

  // 🔹 Limpiar tabla kit
  const tbody = document.querySelector("#tabla_componentes tbody");
  if (tbody) tbody.innerHTML = "";

  // 🔹 Limpiar kitid
  const kitid = document.getElementById("kitid");
  if (kitid) kitid.value = "";

  // 🔥 RESET CLAVE ALTERNA
  const inputClave = document.getElementById("clave_alterna");
  const tipoSelect = document.getElementById("tipo_asignacion");
  const contenedorTipo = document.getElementById("tipo_asignacion_container");

  if (inputClave) {
    inputClave.value = "";
    inputClave.disabled = true;
  }

  if (tipoSelect) {
    tipoSelect.value = "";
  }

  if (contenedorTipo) {
    contenedorTipo.style.display = "none";
  }
  // 🔓 HABILITAR SKU/CLAVE PARA NUEVO REGISTRO
  document.querySelectorAll('[name="cve_articulo"]').forEach((el) => {
    el.readOnly = false;
    el.classList.remove("bg-light");
  });
}

function setValue(selector, value) {
  const el = document.querySelector(selector);
  if (el !== null && value !== undefined && value !== null) {
    el.value = value;
  }
}

function ocultarMovimientoInicial() {
  const bloque = document.getElementById("bloqueMovimientoInicial");
  if (bloque) bloque.classList.add("d-none");

  ["almacenid", "cantidad_inicial", "costo"].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {
      el.disabled = true;
      el.value = "";
    }
  });
}

function mostrarMovimientoInicial() {
  const bloque = document.getElementById("bloqueMovimientoInicial");
  if (bloque) bloque.classList.remove("d-none");

  ["almacenid", "cantidad_inicial", "costo"].forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.disabled = false;
  });
}

//---------------------------------------------------------------------------------------------------------------------
//------------------configuracio del inventario PCH para asignarle monedas, lotes/pedimentos/etc-----------------------
//---------------------------------------------------------------------------------------------------------------------

//-----------------------------------------------------------------------------------------------------------------
//----------------------------------------- PERMISOS CONFIGURACIÓN DE PRODUCTO ------------------------------------
//-----------------------------------------------------------------------------------------------------------------
// Cada pestaña del modal tiene su propio módulo de permisos (constantes MICFG_* de Config.php):
// r = ver la pestaña, w = crear/registrar, u = actualizar/editar, d = eliminar.
// El backend valida lo mismo; aquí solo se oculta lo que el rol no puede usar.
const CFG_TABS_PERMISO = {
  "#tabMoneda": "MONEDA",
  "#tabPrecio": "PRECIO",
  "#tabFiscal": "FISCAL",
  "#tabImpuesto": "IMPUESTO",
  "#tabLinea": "LINEA",
  "#tabUbicaciones": "UBICACIONES",
  "#tabProveedores": "PROVEEDORES",
  "#tabCantidades": "CANTIDADES",
  "#tabPortalWeb": "PORTALWEB",
  "#tabFotosWeb": "FOTOSWEB",
  "#tabVines": "VINES",
};

// Encabezado de tarjeta de las pestañas de configuración (estilo común, ver <style> del modal)
function cfgHeader(icono, titulo, subtitulo) {
  return `<div class="card-header">
      <h6 class="cfg-titulo"><i class="${icono}"></i> ${titulo}</h6>
      <div class="cfg-subtitulo">${subtitulo}</div>
    </div>`;
}

// Badge de estado (2 = activo)
function cfgBadgeEstado(estado) {
  return Number(estado) === 2
    ? '<span class="badge bg-success-subtle text-success">Activo</span>'
    : '<span class="badge bg-secondary-subtle text-secondary">Inactivo</span>';
}

function cfgPuede(clave, accion = "r") {
  try {
    const idModulo = MODS["MICFG_" + clave];
    const permisos = USER_PERMS && idModulo ? USER_PERMS[idModulo] : null;
    return !!(permisos && parseInt(permisos[accion], 10) === 1);
  } catch (e) {
    return false;
  }
}

function aplicarPermisosCfg() {
  const links = document.querySelectorAll("#modalConfigInventario .nav-tabs .nav-link");

  links.forEach((link) => {
    const clave = CFG_TABS_PERMISO[link.getAttribute("href")];
    const li = link.closest("li");
    if (!clave || !li) return;

    if (clave === "PORTALWEB" || clave === "VINES" || clave === "FOTOSWEB") {
      // Estas dos además dependen del tipo de elemento (lo decide su cargarTab*)
      if (!cfgPuede(clave)) li.hidden = true;
    } else {
      li.hidden = !cfgPuede(clave);
    }
  });

  // Si la pestaña activa quedó oculta, abrir la primera visible
  const activa = document.querySelector("#modalConfigInventario .nav-tabs .nav-link.active");
  if (!activa || activa.closest("li").hidden) {
    const primera = Array.from(links).find((l) => !l.closest("li").hidden);
    if (primera) new bootstrap.Tab(primera).show();
  }

  // Formularios de alta (Crear)
  const formsAlta = {
    formImpuestoInventario: "IMPUESTO",
    formUbicacionInventario: "UBICACIONES",
    formProveedores: "PROVEEDORES",
  };
  Object.entries(formsAlta).forEach(([id, clave]) => {
    const f = document.getElementById(id);
    if (f) f.classList.toggle("d-none", !cfgPuede(clave, "w"));
  });

  // Portal Web: subir imágenes = Crear, cambiar carátula = Actualizar, borrar carátula = Eliminar
  const pwW = cfgPuede("PORTALWEB", "w");
  ["contenedorNuevasImagenesPortalWeb", "btnAgregarImagenPortalWeb", "btnSubirImagenesPortalWeb"].forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.classList.toggle("d-none", !pwW);
  });
  const btnActCaratula = document.getElementById("pw_btn_actualizar_caratula");
  if (btnActCaratula) btnActCaratula.classList.toggle("d-none", !cfgPuede("PORTALWEB", "u"));
  const btnDelCaratula = document.getElementById("pw_btn_eliminar_caratula");
  if (btnDelCaratula) btnDelCaratula.classList.toggle("d-none", !cfgPuede("PORTALWEB", "d"));
}

// Fiscal: los bloques vacíos son altas (Crear); editar uno existente es Actualizar
function cfgAjustarFiscal(enEdicion = false) {
  if (!enEdicion && !cfgPuede("FISCAL", "w")) {
    document.querySelectorAll(".bloqueFiscalForm").forEach((b) => b.classList.add("d-none"));
  }
  const hayVisible = Array.from(document.querySelectorAll(".bloqueFiscalForm")).some(
    (b) => !b.classList.contains("d-none"),
  );
  const btn = document.getElementById("btnGuardarFiscal");
  if (btn) btn.classList.toggle("d-none", !hayVisible);
  const card = document.getElementById("cardFiscalForm");
  if (card) card.classList.toggle("d-none", !hayVisible);
}

// Línea: el mismo formulario sirve para alta (Crear) y edición (Actualizar)
function cfgAjustarFormLinea() {
  const card = document.querySelector("#contentLinea .cfg-card-form");
  if (card) card.classList.toggle("d-none", !cfgPuede("LINEA", "w") && !modoEdicion);
}

// Tipo de elemento del producto abierto en el modal de configuración.
// Solo las unidades (P) manejan año modelo en sus precios.
let cfgTipoElemento = "";

function fntConfigInventario(idinventario) {
  currentInventarioId = idinventario; // 👈 AQUI
  cfgTipoElemento = "";

  fetch(base_url + "/Inv_inventario/getInventario/" + idinventario)
    .then((res) => res.json())
    .then((res) => {
      if (!res.status) return;

      const d = res.data;
      cfgTipoElemento = d.tipo_elemento || "";

      document.getElementById("cfg_cve").innerText = d.cve_articulo;
      document.getElementById("cfg_desc").innerText = d.descripcion;
      let tipo = d.tipo_elemento;
      switch (tipo) {
        case "P":
          tipo = "Producto";
          break;
        case "H":
          tipo = "Herramienta";
          break;
        case "C":
          tipo = "Componente";
          break;
        case "R":
          tipo = "Refacción";
          break;
        case "I":
          tipo = "Insumo";
          break;
      }
      document.getElementById("cfg_tipo").innerText = tipo;

      const modal = document.getElementById("modalConfigInventario");
      bootstrap.Modal.getOrCreateInstance(modal).show();

      setTimeout(() => {
        if (cfgPuede("MONEDA")) cargarTabMoneda(idinventario);
        if (cfgPuede("PRECIO")) cargartabPrecio(idinventario);
        if (cfgPuede("LINEA")) cargarTabLineas(idinventario);
        if (cfgPuede("FISCAL")) refrescarFiscal(idinventario);
        if (cfgPuede("IMPUESTO")) cargarTabImpuestos(idinventario);
        if (cfgPuede("UBICACIONES")) cargarTabUbicaciones(idinventario);
        if (cfgPuede("PROVEEDORES")) cargarTabProveedores(idinventario);
        if (cfgPuede("PORTALWEB")) cargarTabPortalWeb(idinventario, d.tipo_elemento);
        if (cfgPuede("VINES")) cargarTabVines(idinventario, d.tipo_elemento);
        if (cfgPuede("FOTOSWEB")) cargarTabFotosWeb(idinventario, d.tipo_elemento);
        aplicarPermisosCfg();
      }, 150);
    });
}
//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------MONEDAS----------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------
function cargarTabMoneda(idinventario) {
  fetch(base_url + "/Inv_moneda/getSelectMonedas")
    .then((res) => res.text())
    .then((html) => {
      const cont = document.getElementById("contentMoneda");
      if (!cont) return;

      cont.innerHTML = `
        <div class="card cfg-card cfg-card-form">
          ${cfgHeader("ri-money-dollar-circle-line", "Asignar moneda", "Moneda en la que se maneja el producto y su tipo de cambio")}
          <div class="card-body">
        <div class="row g-3">

          <div class="col-md-5">
            <label class="form-label">Moneda</label>
            <select id="cfg_moneda" class="form-select">
              ${html}
            </select>
          </div>

          <div class="col-md-5">
            <label class="form-label">Tipo de cambio</label>
            <input type="number" step="0.0001" id="cfg_tipo_cambio" class="form-control">
          </div>

          <div class="col-md-2 align-self-end">
            <button class="btn btn-primary w-100"
              onclick="guardarMoneda(${idinventario})">
              <i class="ri-save-line"></i> Guardar
            </button>
          </div>

        </div>
          </div>
        </div>

        <div class="card cfg-card cfg-card-tabla">
          ${cfgHeader("ri-list-check-2", "Monedas asignadas", "Monedas registradas para este producto")}
          <div class="card-body table-responsive">
          <table class="table table-hover align-middle cfg-tabla">
            <thead>
              <tr>
                <th>ID</th>
                <th>Moneda</th>
                <th class="text-end">Tipo de cambio</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody id="tbodyMonedas"></tbody>
          </table>
          </div>
        </div>
      `;

      if (!cfgPuede("MONEDA", "w")) cont.querySelector(".cfg-card-form")?.remove();

      // ✅ ahora sí existe el tbody
      refrescarTablaMonedas(idinventario);
    })
    .catch((err) => console.error(err));
}

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------Precios----------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------
function cargartabPrecio(idinventario) {
  fetch(base_url + "/Inv_precios/getSelectPrecios")
    .then((res) => res.text())
    .then((html) => {
      const cont = document.getElementById("contentPrecio");
      if (!cont) return;
      const esUnidad = cfgTipoElemento === "P";

      cont.innerHTML = `
        <div class="card cfg-card cfg-card-form">
          ${cfgHeader("ri-price-tag-3-line", "Asignar precio", esUnidad ? "Precio de la unidad por lista de precios y año modelo" : "Precio del artículo por lista de precios")}
          <div class="card-body">
        <div class="row g-3">

          <div class="${esUnidad ? "col-md-4" : "col-md-5"}">
            <label class="form-label">Lista de precios</label>
            <select id="cfg_precio" class="form-select">
              ${html}
            </select>
          </div>
          ${esUnidad ? `
          <div class="col-md-2">
            <label class="form-label">Año modelo</label>
            <input type="number" id="cfg_precio_anio" class="form-control" min="2000" max="2100" step="1" placeholder="Ej. 2027">
          </div>` : ""}

          <div class="${esUnidad ? "col-md-4" : "col-md-5"}">
            <label class="form-label">Precio actual</label>
            <input type="number" step="any" id="cfg_precio_num" class="form-control">
          </div>

          <div class="col-md-2 align-self-end">
            <button class="btn btn-primary w-100"
              onclick="guardarPrecio(${idinventario})">
              <i class="ri-save-line"></i> Guardar
            </button>
          </div>

        </div>
          </div>
        </div>

        <div class="card cfg-card cfg-card-tabla">
          ${cfgHeader("ri-list-check-2", "Precios asignados", "Los precios activos se pueden publicar en Portal Web")}
          <div class="card-body table-responsive">
          <table class="table table-hover align-middle cfg-tabla">
            <thead>
              <tr>
                <th>Lista</th>
                ${esUnidad ? "<th>Año modelo</th>" : ""}
                <th>Descripción</th>
                <th class="text-end">Precio</th>
                <th>Fecha</th>
                ${cfgPuede("PRECIO", "w") ? '<th class="text-center" style="width:110px;">Acciones</th>' : ""}
              </tr>
            </thead>
            <tbody id="tbodyPrecios"></tbody>
          </table>
          </div>
        </div>
      `;

      if (!cfgPuede("PRECIO", "w")) cont.querySelector(".cfg-card-form")?.remove();

      refrescarTablaPrecios(idinventario);
    });
}
function guardarPrecio(idinventario) {
  let select = document.getElementById("cfg_precio");
  let idprecio = select.value;
  let precio = document.getElementById("cfg_precio_num").value;

  if (!precio || precio <= 0) {
    Swal.fire("Atención", "Ingrese un precio válido", "warning");
    return;
  }

  let formData = new FormData();
  formData.append("inventarioid", idinventario);
  formData.append("idprecio", idprecio);
  formData.append("precio", precio);
  formData.append("anio_precio", document.getElementById("cfg_precio_anio")?.value || "");

  fetch(base_url + "/Inv_inventario/setPrecioInventario", {
    method: "POST",
    body: formData,
  })
    .then((res) => res.json())
    .then((data) => {
      if (data.status) {
        Swal.fire("Correcto", data.msg, "success");

        // ✅ LIMPIAR SELECT
        select.selectedIndex = 0;

        // ✅ LIMPIAR INPUT PRECIO
        document.getElementById("cfg_precio_num").value = "";
        const anioInp = document.getElementById("cfg_precio_anio");
        if (anioInp) anioInp.value = "";

        // O también puedes usar:
        // select.value = "";

        pwRecargaPendiente = true; // Portal Web depende de Línea y Precio
        refrescarTablaPrecios(idinventario);
      } else {
        Swal.fire("Error", data.msg, "error");
      }
    });
}

function refrescarTablaPrecios(idinventario) {
  // La lista de precios de la pestaña Portal Web también depende de estos precios
  refrescarPreciosPortalWeb(idinventario);

  fetch(base_url + "/Inv_inventario/getPreciosAsignados/" + idinventario)
    .then((res) => res.json())
    .then((data) => {
      let tbody = document.getElementById("tbodyPrecios");
      if (!tbody) return;

      tbody.innerHTML = "";
      const puedeEditar = cfgPuede("PRECIO", "w");
      const esUnidad = cfgTipoElemento === "P";
      const cols = (puedeEditar ? 5 : 4) + (esUnidad ? 1 : 0);

      if (data.status && data.data.length > 0) {
        data.data.forEach((item) => {
          const activo = Number(item.estado) === 2;
          const btnEditar = puedeEditar
            ? `<td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-primary" title="Editar precio"
                  onclick="editarPrecio(${item.id_inv_precio}, ${idinventario}, ${Number(item.precio) || 0}, ${item.anio_precio ? Number(item.anio_precio) : "null"})">
                  <i class="ri-pencil-line"></i>
                </button>
                ${activo
                  ? `<button type="button" class="btn btn-sm btn-outline-danger" title="Inhabilitar (ya no se mostrará en Portal Web)"
                      onclick="cambiarEstadoPrecio(${item.id_inv_precio}, ${idinventario}, 1)">
                      <i class="ri-forbid-line"></i>
                    </button>`
                  : `<button type="button" class="btn btn-sm btn-outline-success" title="Habilitar"
                      onclick="cambiarEstadoPrecio(${item.id_inv_precio}, ${idinventario}, 2)">
                      <i class="ri-checkbox-circle-line"></i>
                    </button>`}
              </td>`
            : "";
          tbody.innerHTML += `
            <tr class="${activo ? "" : "text-muted"}">
              <td class="fw-semibold">${item.cve_precio}${activo ? "" : ' <span class="badge bg-secondary-subtle text-secondary">Inactivo</span>'}</td>
              ${esUnidad ? `<td>${item.anio_precio ? `<span class="badge bg-primary-subtle text-primary">${item.anio_precio}</span>` : '<span class="text-muted">—</span>'}</td>` : ""}
              <td>${item.descripcion}</td>
              <td class="text-end">${formatoPrecioPw(item.precio)}</td>
              <td>${item.fecha_creacion ?? ""}</td>
              ${btnEditar}
            </tr>
          `;
        });
      } else {
        tbody.innerHTML = `<tr><td colspan="${cols}" class="text-center text-muted py-3">Sin precios asignados</td></tr>`;
      }
    });
}

// Inhabilitar (estado 1) o habilitar (estado 2) un precio asignado.
// Los inactivos no aparecen en la lista de precios de Portal Web.
function cambiarEstadoPrecio(id_inv_precio, idinventario, estado) {
  const inhabilitar = estado === 1;
  Swal.fire({
    title: inhabilitar ? "¿Inhabilitar precio?" : "¿Habilitar precio?",
    text: inhabilitar
      ? "Ya no aparecerá en la lista de precios de Portal Web."
      : "Volverá a aparecer en la lista de precios de Portal Web.",
    icon: "question",
    target: document.getElementById("modalConfigInventario") || "body",
    showCancelButton: true,
    confirmButtonText: inhabilitar ? "Inhabilitar" : "Habilitar",
    cancelButtonText: "Cancelar",
  }).then((result) => {
    if (!result.isConfirmed) return;

    const fd = new FormData();
    fd.append("id_inv_precio", id_inv_precio);
    fd.append("inventarioid", idinventario);
    fd.append("estado", estado);

    fetch(base_url + "/Inv_inventario/setEstadoPrecioInventario", {
      method: "POST",
      body: fd,
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.status) {
          Swal.fire({ title: "Correcto", text: data.msg, icon: "success", target: document.getElementById("modalConfigInventario") || "body" });
          pwRecargaPendiente = true; // Portal Web depende de Línea y Precio
          refrescarTablaPrecios(idinventario);
        } else {
          Swal.fire("Error", data.msg, "error");
        }
      })
      .catch(() => Swal.fire("Error", "No se pudo cambiar el estado del precio", "error"));
  });
}

function editarPrecio(id_inv_precio, idinventario, precioActual, anioActual = null) {
  Swal.fire({
    title: "Editar precio",
    // Renderizar dentro del modal de Bootstrap: su focus-trap bloquea inputs fuera de él
    target: document.getElementById("modalConfigInventario") || "body",
    html: `
      <div class="text-start">
        ${cfgTipoElemento === "P" ? `
        <label class="form-label fw-semibold" for="swal_precio_anio">Año modelo</label>
        <input type="number" id="swal_precio_anio" class="form-control mb-3" min="2000" max="2100" step="1"
          placeholder="Ej. 2027 (vacío = sin año)" value="${anioActual ?? ""}">` : ""}
        <label class="form-label fw-semibold" for="swal_precio_valor">Precio</label>
        <input type="number" id="swal_precio_valor" class="form-control" step="any" min="0.000001" value="${precioActual}">
      </div>`,
    focusConfirm: false,
    showCancelButton: true,
    confirmButtonText: "Guardar",
    cancelButtonText: "Cancelar",
    preConfirm: () => {
      const precio = document.getElementById("swal_precio_valor").value;
      const anio = (document.getElementById("swal_precio_anio")?.value || "").trim();
      if (!precio || Number(precio) <= 0) {
        Swal.showValidationMessage("Ingrese un precio válido");
        return false;
      }
      if (anio !== "" && (!/^\d{4}$/.test(anio) || Number(anio) < 2000 || Number(anio) > 2100)) {
        Swal.showValidationMessage("El año modelo debe ser de 4 dígitos (por ejemplo 2027)");
        return false;
      }
      return { precio, anio };
    },
  }).then((result) => {
    if (!result.isConfirmed) return;

    const fd = new FormData();
    fd.append("id_inv_precio", id_inv_precio);
    fd.append("inventarioid", idinventario);
    fd.append("precio", result.value.precio);
    fd.append("anio_precio", result.value.anio);

    fetch(base_url + "/Inv_inventario/updatePrecioInventario", {
      method: "POST",
      body: fd,
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.status) {
          Swal.fire("Correcto", data.msg, "success");
          pwRecargaPendiente = true; // Portal Web depende de Línea y Precio
          refrescarTablaPrecios(idinventario);
        } else {
          Swal.fire("Error", data.msg, "error");
        }
      })
      .catch(() => Swal.fire("Error", "No se pudo actualizar el precio", "error"));
  });
}

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------LINEAS----------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------
function cargarTabLineas(idinventario) {
  fetch(base_url + "/Inv_inventario/getSelectLineas")
    .then((res) => res.text())
    .then((htmlLineas) => {
      const cont = document.getElementById("contentLinea");

      cont.innerHTML = `
        <div class="card cfg-card cfg-card-form">
          ${cfgHeader("ri-node-tree", "Asignar línea", "Línea y sublínea (segmento) a la que pertenece el producto")}
          <div class="card-body">
        <div class="row g-3">

          <!-- LINEA -->
          <div class="col-md-5">
            <label class="form-label">Línea</label>
            <select id="cfg_linea" class="form-select">
              ${htmlLineas}
            </select>
          </div>

          <!-- SUBLINEA -->
          <div class="col-md-5">
            <label class="form-label">Sublínea</label>
            <select id="cfg_sublinea" class="form-select">
              <option value="">Seleccione una sublínea</option>
            </select>
          </div>

          <div class="col-md-2 align-self-end">
            <button class="btn btn-primary w-100" onclick="guardarLinea(${idinventario})">
              <i class="ri-save-line"></i> Guardar
            </button>
          </div>
        </div>
          </div>
        </div>

        <div class="card cfg-card cfg-card-tabla">
          ${cfgHeader("ri-list-check-2", "Líneas asignadas", "Líneas registradas para este producto")}
          <div class="card-body table-responsive">
          <table class="table table-hover align-middle cfg-tabla">
            <thead>
              <tr>
                <th>ID</th>
                <th>Línea</th>
                <th>Sublínea</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody id="tbodyLineasAsignadas"></tbody>
          </table>
          </div>
        </div>
      `;

      cfgAjustarFormLinea();

      // 🔥 evento cambio línea
      document
        .getElementById("cfg_linea")
        .addEventListener("change", function () {
          cargarSublineasPorLinea(this.value);
        });

      refrescarTablaLineas(idinventario);
    });
}

function cargarSublineasPorLinea(idLinea) {
  return fetch(base_url + "/Inv_lineasdproducto/getSublineas/" + idLinea)
    .then((res) => res.json())
    .then((data) => {
      let options = `<option value="">Seleccione sublínea</option>`;

      data.forEach((s) => {
        options += `<option value="${s.idsublineaproducto}">
          ${s.cve_sublinea_producto} - ${s.descripcion}
        </option>`;
      });

      document.getElementById("cfg_sublinea").innerHTML = options;
    });
}

function refrescarTablaLineas(idinventario) {
  fetch(base_url + "/Inv_inventario/getLineasAsignadas/" + idinventario)
    .then((res) => res.json())
    .then((data) => {
      const tbody = document.getElementById("tbodyLineasAsignadas");
      tbody.innerHTML = "";

      data.data.forEach((linea) => {
        tbody.innerHTML += `
          <tr>
            <td>${linea.id_inv_linea}</td>
            <td>${linea.linea}</td>
            <td>${linea.sublinea}</td>
            <td>${linea.fecha_creacion}</td>
            <td>${cfgBadgeEstado(linea.estado)}</td>
            <td>
              ${cfgPuede("LINEA", "u") ? `<button class="btn btn-sm btn-outline-primary" title="Editar línea"
                onclick="editarLinea(${linea.id_inv_linea}, ${linea.idsublineaproducto}, ${linea.idlinea})">
                <i class="ri-pencil-line"></i>
              </button>` : ""}
            </td>
          </tr>
        `;
      });
    });
}

function guardarLinea(idinventario) {
  const sublinea = document.getElementById("cfg_sublinea").value;

  if (!sublinea) {
    Swal.fire("Aviso", "Selecciona una sublínea", "warning");
    return;
  }

  const fd = new FormData();

  if (modoEdicion) {
    fd.append("id_inv_linea", idLineaEditando);
    fd.append("sublineaproductoid", sublinea);

    fetch(base_url + "/Inv_inventario/updateLinea", {
      method: "POST",
      body: fd,
    })
      .then((r) => r.json())
      .then((res) => {
        if (res.status) {
          Swal.fire("Actualizado", res.msg, "success");
          limpiarFormularioLinea();
          pwRecargaPendiente = true; // Portal Web depende de Línea y Precio
          refrescarTablaLineas(idinventario);
        } else {
          Swal.fire("Error", res.msg, "warning"); // 🔥 IMPORTANTE
        }
      });
  } else {
    fd.append("inventarioid", idinventario);
    fd.append("sublineaproductoid", sublinea);

    fetch(base_url + "/Inv_inventario/setLinea", {
      method: "POST",
      body: fd,
    })
      .then((r) => r.json())
      .then((res) => {
        if (res.status) {
          Swal.fire("OK", res.msg, "success");
          limpiarFormularioLinea();
          pwRecargaPendiente = true; // Portal Web depende de Línea y Precio
          refrescarTablaLineas(idinventario);
        } else {
          Swal.fire("Error", res.msg, "warning"); // 🔥 ESTA LÍNEA FALTABA
        }
      });
  }
}

function editarLinea(id_inv_linea, idsublinea, idlinea) {
  const selectLinea = document.getElementById("cfg_linea");
  const selectSublinea = document.getElementById("cfg_sublinea");
  const btn = document.querySelector("#contentLinea button");

  // 🔹 seleccionar línea
  selectLinea.value = idlinea;

  // 🔹 cargar sublíneas y luego seleccionar la correcta
  cargarSublineasPorLinea(idlinea).then(() => {
    selectSublinea.value = idsublinea;
  });

  // 🔹 activar modo edición
  modoEdicion = true;
  idLineaEditando = id_inv_linea;
  cfgAjustarFormLinea();

  btn.textContent = "Actualizar Línea";
  btn.classList.remove("btn-primary");
  btn.classList.add("btn-warning");
}

function limpiarFormularioLinea() {
  document.getElementById("cfg_linea").selectedIndex = 0;

  document.getElementById("cfg_sublinea").innerHTML =
    '<option value="">Seleccione una sublínea</option>';

  // 🔥 RESET MODO EDICIÓN
  modoEdicion = false;
  idLineaEditando = null;

  // 🔥 RESET BOTÓN
  const btn = document.querySelector("#contentLinea button");
  btn.textContent = "Guardar";
  btn.classList.remove("btn-warning");
  btn.classList.add("btn-primary");

  cfgAjustarFormLinea();
}

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------MONEDAS----------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------

function guardarMoneda(idinventario) {
  const moneda = document.getElementById("cfg_moneda").value;
  const tipoCambio = document.getElementById("cfg_tipo_cambio").value;

  if (!moneda) {
    Swal.fire("Aviso", "Selecciona una moneda", "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", idinventario);
  fd.append("idmoneda", moneda);
  fd.append("tipo_cambio", tipoCambio);

  fetch(base_url + "/Inv_inventario/setMoneda", {
    method: "POST",
    body: fd,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.status) {
        Swal.fire("OK", res.msg, "success");

        document.getElementById("cfg_tipo_cambio").value = "";
        document.getElementById("cfg_moneda").value = "";

        // 🔹 REFRESCAR LA TABLA
        refrescarTablaMonedas(idinventario);
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    });
}

function refrescarTablaMonedas(idinventario) {
  fetch(base_url + "/Inv_inventario/getMonedasAsignadas/" + idinventario)
    .then((res) => res.json())
    .then((data) => {
      console.log("Monedas asignadas:", data);

      const tbody = document.getElementById("tbodyMonedas");
      if (!tbody) return;

      tbody.innerHTML = "";

      if (!data.data || data.data.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="4" class="text-center text-muted py-3">No hay monedas asignadas</td>
          </tr>`;
        return;
      }

      data.data.forEach((moneda) => {
        tbody.innerHTML += `
          <tr>
            <td>${moneda.idmoneda}</td>
            <td>${moneda.descripcion}</td>
            <td class="text-end">${moneda.tipo_cambio ?? ""}</td>
            <td>${cfgBadgeEstado(moneda.estado)}</td>
          </tr>
        `;
      });
    });
}

// Cuando se abra el modal, refrescar la tabla de monedas
$("#modalConfigInventario").on("shown.bs.modal", function () {
  if (currentInventarioId && cfgPuede("MONEDA")) {
    refrescarTablaMonedas(currentInventarioId);
  }
});

//---------------------------------------------------------------------------------------------------------------------------------
//-----------------------------------------------------------------lote y pedimento------------------------------------------------
//---------------------------------------------------------------------------------------------------------------------------------

document.addEventListener("change", (e) => {
  if (e.target.id === "ltpd_tipo") {
    let tipo = e.target.value;
    let cont = document.getElementById("ltpdCampos");
    if (!cont) return;

    if (tipo === "L") {
      cont.innerHTML = htmlLote();
      cargarAlmacenesLtpd();
    }

    if (tipo === "P") {
      cont.innerHTML = htmlPedimento();
      cargarAlmacenesLtpd();
    }
  }
});

function htmlLote() {
  return `
  <div class="row g-3">

    <div class="col-md-4">
      <label class="form-label">Almacén</label>
      <select id="ltpd_almacen" class="form-select"></select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Cantidad</label>
      <input type="number" step="any" id="ltpd_cantidad" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Lote</label>
      <input type="text" id="ltpd_lote" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha producción</label>
      <input type="date" id="ltpd_fprod" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha caducidad</label>
      <input type="date" id="ltpd_fcad" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Observaciones</label>
      <input type="text" id="ltpd_obs" class="form-control">
    </div>

  </div>
  `;
}

function htmlPedimento() {
  return `
  <div class="row g-3">

    <div class="col-md-4">
      <label class="form-label">Almacén</label>
      <select id="ltpd_almacen" class="form-select"></select>
    </div>

    <div class="col-md-4">
      <label class="form-label">Cantidad</label>
      <input type="number" step="any" id="ltpd_cantidad" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Pedimento</label>
      <input type="text" id="ltpd_pedimento" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Pedimento SAT</label>
      <input type="text" id="ltpd_pedimentosat" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha frontera</label>
      <input type="date" id="ltpd_ffrontera" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Aduana</label>
      <input type="text" id="ltpd_aduana" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">GLN</label>
      <input type="text" id="ltpd_gln" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Ciudad</label>
      <input type="text" id="ltpd_ciudad" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha producción</label>
      <input type="date" id="ltpd_fprod" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Fecha caducidad</label>
      <input type="date" id="ltpd_fcad" class="form-control">
    </div>

    <div class="col-md-4">
      <label class="form-label">Observaciones</label>
      <input type="text" id="ltpd_obs" class="form-control">
    </div>

  </div>
  `;
}
function cargarAlmacenesLtpd() {
  fetch(base_url + "/Inv_almacenes/getSelectAlmacenes")
    .then((r) => r.text())
    .then((html) => {
      let sel = document.getElementById("ltpd_almacen");
      if (sel) sel.innerHTML = html;
    });
}

function guardarLtpd() {
  const tipo = document.getElementById("ltpd_tipo").value;

  const formData = new FormData();
  formData.append("inventarioid", currentInventarioId);
  formData.append("almacenid", document.getElementById("ltpd_almacen").value);

  if (tipo === "L") {
    formData.append(
      "lote_cantidad",
      document.getElementById("ltpd_cantidad").value,
    );
    formData.append("lote_lote", document.getElementById("ltpd_lote").value);
    formData.append(
      "lote_fecha_produccion",
      document.getElementById("ltpd_fprod").value,
    );
    formData.append(
      "lote_fecha_caducidad",
      document.getElementById("ltpd_fcad").value,
    );
    formData.append(
      "cve_observacion",
      document.getElementById("ltpd_obs").value || "",
    );

    fetch(base_url + "/Inv_lotespedimentos/setLote", {
      method: "POST",
      body: formData,
    })
      .then((r) => r.json())
      .then((res) => {
        if (res.status) {
          Swal.fire("OK", res.msg, "success");
          refrescarTablaLtpd();
          // ✅ LIMPIAR
          document
            .querySelector("#ltpdCampos")
            .querySelectorAll("input")
            .forEach((i) => (i.value = ""));
        } else {
          Swal.fire("Error", res.msg, "error");
        }
      });
  }

  if (tipo === "P") {
    formData.append(
      "ped_cantidad",
      document.getElementById("ltpd_cantidad").value,
    );
    formData.append(
      "pedimento",
      document.getElementById("ltpd_pedimento").value,
    );
    formData.append(
      "pedimento_SAT",
      document.getElementById("ltpd_pedimentosat").value,
    );
    formData.append(
      "ped_fecha_produccion",
      document.getElementById("ltpd_fprod").value,
    );
    formData.append(
      "ped_fecha_caducidad",
      document.getElementById("ltpd_fcad").value,
    );
    formData.append(
      "fecha_aduana",
      document.getElementById("ltpd_ffrontera").value,
    );
    formData.append(
      "nombre_aduana",
      document.getElementById("ltpd_aduana").value,
    );
    formData.append("gln", document.getElementById("ltpd_gln").value);
    formData.append("ciudad", document.getElementById("ltpd_ciudad").value);
    formData.append(
      "cve_observacion",
      document.getElementById("ltpd_obs").value || "",
    );

    fetch(base_url + "/Inv_lotespedimentos/setPedimento", {
      method: "POST",
      body: formData,
    })
      .then((r) => r.json())
      .then((res) => {
        if (res.status) {
          Swal.fire("OK", res.msg, "success");
          refrescarTablaLtpd();
          // ✅ LIMPIAR
          document
            .querySelector("#ltpdCampos")
            .querySelectorAll("input")
            .forEach((i) => (i.value = ""));
        } else {
          Swal.fire("Error", res.msg, "error");
        }
      });
  }
}
function refrescarTablaLtpd() {
  fetch(
    base_url + "/Inv_lotespedimentos/getLtpdAsignados/" + currentInventarioId,
  )
    .then((r) => r.json())
    .then((res) => {
      console.log("LTPD:", res);

      const tbody = document.getElementById("tbodyLtpd");
      if (!tbody) {
        console.warn("No existe tbodyLtpd");
        return;
      }

      tbody.innerHTML = "";

      if (!res.data || res.data.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="7" class="text-center">No hay registros</td>
          </tr>`;
        return;
      }

      res.data.forEach((r) => {
        tbody.innerHTML += `
          <tr>
            <td>${r.tipo === "L" ? "Lote" : "Pedimento"}</td>
            <td>${r.almacen}</td>
            <td>${r.clave}</td>
            <td class="text-end">${formatoNumero(r.cantidad)}</td>
            <td>${r.fecha_produccion_lote ?? ""}</td>
            <td>${r.fecha_caducidad ?? ""}</td>
            <td>${r.estado == 2 ? "Activo" : "Inactivo"}</td>
          </tr>
        `;
      });
    });
}
document.addEventListener("shown.bs.tab", function (e) {
  if (e.target.getAttribute("href") === "#tabLtpd") {
    if (currentInventarioId) {
      refrescarTablaLtpd();
    } else {
      console.warn("currentInventarioId vacío");
    }
  }
});

//---------------------------------------------------------------------------------------------------------------------------------
//-----------------------------------------------------------------Datos fiscales SAT----------------------------------------------
//---------------------------------------------------------------------------------------------------------------------------------

//********************CLAVE SAT PRODUCTO O SERVICIO *************************/
document.querySelector(".btnsatSearch").addEventListener("click", () => {
  new bootstrap.Modal(document.getElementById("modalSAT")).show();
  document.querySelector("#satSearchInput").focus();
});

document.getElementById("modalSAT").addEventListener("shown.bs.modal", () => {
  document.querySelector("#satSearchInput").value = "";
  document.querySelector("#satResultados").innerHTML = "";
});

document
  .querySelector("#satSearchInput")
  .addEventListener("input", function () {
    let term = this.value.trim();
    if (term.length < 2) return;

    fetch(
      base_url + "/Inv_inventario/searchSAT?term=" + encodeURIComponent(term),
    )
      .then((r) => r.json())
      .then((data) => {
        let html = "";

        data.forEach((g) => {
          html += `<div class="mb-3">
          <div class="fw-bold text-primary">${g.clase}</div>`;

          g.items.forEach((i) => {
            html += `
            <div class="sat-item ps-3 py-1"
                 data-clave="${i.clave}"
                 data-desc="${i.descripcion}">
              ${i.clave} - ${i.descripcion}
            </div>`;
          });

          html += `</div>`;
        });

        document.querySelector("#satResultados").innerHTML = html;
      });
  });

document
  .querySelector("#satResultados")
  .addEventListener("click", function (e) {
    let item = e.target.closest(".sat-item");
    if (!item) return;

    document.querySelector('[name="clave_sat"]').value = item.dataset.clave;
    document.querySelector('[name="desc_sat"]').value = item.dataset.desc;
    document.querySelector(".satSearch").value = item.dataset.clave;

    bootstrap.Modal.getInstance(document.getElementById("modalSAT")).hide();
  });

// ================== UNIDAD SAT =====================
document.querySelector(".btnUnidadSat").addEventListener("click", () => {
  new bootstrap.Modal(document.getElementById("modalUNIDSAT")).show();
  document.querySelector("#unidadSatSearchInput").focus();
});

document
  .getElementById("modalUNIDSAT")
  .addEventListener("shown.bs.modal", () => {
    document.querySelector("#unidadSatSearchInput").value = "";
    document.querySelector("#unidadSatResultados").innerHTML = "";
  });

document
  .querySelector("#unidadSatSearchInput")
  .addEventListener("input", function () {
    let term = this.value.trim();
    if (term.length < 2) return;

    fetch(
      base_url +
        "/Inv_inventario/searchUNIDADSAT?term=" +
        encodeURIComponent(term),
    )
      .then((r) => r.json())
      .then((data) => {
        let html = "";

        data.forEach((i) => {
          html += `
          <div class="satunidad-item ps-3 py-1"
               data-clave="${i.clave}"
               data-desc="${i.descripcion}">
            ${i.clave} - ${i.descripcion}
          </div>`;
        });

        document.querySelector("#unidadSatResultados").innerHTML = html;
      });
  });

document
  .querySelector("#unidadSatResultados")
  .addEventListener("click", function (e) {
    let item = e.target.closest(".satunidad-item");
    if (!item) return;

    document.querySelector('[name="clave_unidad_sat"]').value =
      item.dataset.clave;
    document.querySelector('[name="desc_clave_unidad_sat"]').value =
      item.dataset.desc;
    document.querySelector(".unidadSatInput").value = item.dataset.clave;

    bootstrap.Modal.getInstance(document.getElementById("modalUNIDSAT")).hide();
  });

// ================== FRACCION ARANCELARIA =====================

document
  .querySelector(".fraccionArancelariaSearch")
  .addEventListener("click", () => {
    new bootstrap.Modal(document.getElementById("modalFRACCIONSAT")).show();
    document.querySelector("#satFraccionSearchInput").focus();
  });

document
  .getElementById("modalFRACCIONSAT")
  .addEventListener("shown.bs.modal", () => {
    document.querySelector("#satFraccionSearchInput").value = "";
    document.querySelector("#satFraccionResultados").innerHTML = "";
  });

document
  .querySelector("#satFraccionSearchInput")
  .addEventListener("input", function () {
    let term = this.value.trim();
    if (term.length < 2) return;

    fetch(
      base_url +
        "/Inv_inventario/searchFRACCIONSAT?term=" +
        encodeURIComponent(term),
    )
      .then((r) => r.json())
      .then((data) => {
        let html = "";

        data.forEach((i) => {
          html += `
          <div class="satfraccion-item ps-3 py-1"
               data-clave="${i.clave}"
               data-desc="${i.descripcion}">
            ${i.clave} - ${i.descripcion}
          </div>`;
        });

        document.querySelector("#satFraccionResultados").innerHTML = html;
      });
  });

document
  .querySelector("#satFraccionResultados")
  .addEventListener("click", function (e) {
    let item = e.target.closest(".satfraccion-item");
    if (!item) return;

    document.querySelector('[name="clave_fraccion_sat"]').value =
      item.dataset.clave;
    document.querySelector('[name="desc_clave_fraccion_sat"]').value =
      item.dataset.desc;
    document.querySelector(".fraccionInput").value = item.dataset.clave;

    bootstrap.Modal.getInstance(
      document.getElementById("modalFRACCIONSAT"),
    ).hide();
  });

// ================== UNIDAD ADUANA SAT =====================

document.querySelector(".aduanaSearch").addEventListener("click", () => {
  new bootstrap.Modal(document.getElementById("modalADUANASAT")).show();
  document.querySelector("#satAduanaSearchInput").focus();
});

document
  .getElementById("modalADUANASAT")
  .addEventListener("shown.bs.modal", () => {
    document.querySelector("#satAduanaSearchInput").value = "";
    document.querySelector("#satAduanaResultados").innerHTML = "";
  });

document
  .querySelector("#satAduanaSearchInput")
  .addEventListener("input", function () {
    let term = this.value.trim();
    if (term.length < 2) return;

    fetch(
      base_url +
        "/Inv_inventario/searchADUANASAT?term=" +
        encodeURIComponent(term),
    )
      .then((r) => r.json())
      .then((data) => {
        let html = "";

        data.forEach((i) => {
          html += `
          <div class="sataduana-item ps-3 py-2 border-bottom"
               data-clave="${i.clave}"
               data-desc="${i.descripcion}">
            <strong>${i.clave}</strong> - ${i.descripcion}
          </div>`;
        });

        document.querySelector("#satAduanaResultados").innerHTML = html;
      });
  });

document
  .querySelector("#satAduanaResultados")
  .addEventListener("click", function (e) {
    let item = e.target.closest(".sataduana-item");
    if (!item) return;

    document.querySelector('[name="clave_aduana_sat"]').value =
      item.dataset.clave;
    document.querySelector('[name="desc_clave_aduana_sat"]').value =
      item.dataset.desc;
    document.querySelector(".aduanaInput").value = item.dataset.clave;

    bootstrap.Modal.getInstance(
      document.getElementById("modalADUANASAT"),
    ).hide();
  });

// ================== guardar datos fiscales =====================
function guardarFiscal(inventarioid) {
  let form = document.querySelector("#formInventario"); // o el que uses
  let data = new FormData(form);
  data.append("inventarioid", inventarioid);

  fetch(base_url + "/Inv_inventario/setFiscal", {
    method: "POST",
    body: data,
  })
    .then((r) => r.json())
    .then((resp) => {
      if (resp.status) {
        console.log("Fiscal guardado");
        rememberToast("Fiscal guardado correctamente", "success");
      } else {
        rememberToast(resp.msg, "error");
      }
    });
}

document
  .querySelector("#btnGuardarFiscal")
  .addEventListener("click", function () {
    let inventarioid = currentInventarioId;

    if (!inventarioid) {
      Swal.fire("Aviso", "Primero guarda el inventario", "warning");
      return;
    }

    let data = new FormData();

    let grupo =
      document.querySelector(".bloqueFiscalForm:not(.d-none)")?.dataset.grupo ||
      "";

    data.append("inventarioid", inventarioid);
    data.append("grupo", grupo);

    data.append(
      "clave_sat",
      document.querySelector('[name="clave_sat"]').value,
    );
    data.append("desc_sat", document.querySelector('[name="desc_sat"]').value);

    data.append(
      "clave_unidad_sat",
      document.querySelector('[name="clave_unidad_sat"]').value,
    );
    data.append(
      "desc_clave_unidad_sat",
      document.querySelector('[name="desc_clave_unidad_sat"]').value,
    );

    data.append(
      "clave_fraccion_sat",
      document.querySelector('[name="clave_fraccion_sat"]').value,
    );
    data.append(
      "desc_clave_fraccion_sat",
      document.querySelector('[name="desc_clave_fraccion_sat"]').value,
    );

    data.append(
      "clave_aduana_sat",
      document.querySelector('[name="clave_aduana_sat"]').value,
    );
    data.append(
      "desc_clave_aduana_sat",
      document.querySelector('[name="desc_clave_aduana_sat"]').value,
    );

    fetch(base_url + "/Inv_inventario/setFiscal", {
      method: "POST",
      body: data,
    })
      .then((r) => r.json())
      .then((resp) => {
        if (resp.status) {
          Swal.fire("OK", "Datos fiscales guardados", "success");
          refrescarFiscal(inventarioid);
        } else {
          Swal.fire("Error", resp.msg, "error");
        }
      });
  });

function refrescarFiscal(idinventario) {
  fetch(base_url + "/Inv_inventario/getFiscalByInventario/" + idinventario)
    .then((r) => r.json())
    .then((res) => {
      const bloque = document.getElementById("bloqueFiscalTabla");
      const tbody = document.getElementById("tbodyFiscal");

      if (!res.status) {
        bloque.classList.add("d-none");
        mostrarFormularioFiscal();
        return;
      }

      const f = res.data;
      let html = "";

      if (f.clave_sat) {
        html += `
        <tr>
          <td>Clave SAT</td>
          <td>${f.clave_sat}</td>
          <td>${f.desc_sat}</td>
          <td class="text-center">
            ${cfgPuede("FISCAL", "u") ? `<button class="btn btn-sm btn-outline-primary" title="Editar" onclick="editarFiscal('sat')"><i class="ri-pencil-line"></i></button>` : ""}
          </td>
        </tr>`;
      }

      if (f.clave_unidad_sat) {
        html += `
        <tr>
          <td>Unidad SAT</td>
          <td>${f.clave_unidad_sat}</td>
          <td>${f.desc_unidad_sat}</td>
          <td class="text-center">
            ${cfgPuede("FISCAL", "u") ? `<button class="btn btn-sm btn-outline-primary" title="Editar" onclick="editarFiscal('unidad')"><i class="ri-pencil-line"></i></button>` : ""}
          </td>
        </tr>`;
      }

      if (f.clave_fraccion_sat) {
        html += `
        <tr>
          <td>Fracción</td>
          <td>${f.clave_fraccion_sat}</td>
          <td>${f.desc_fraccion_sat}</td>
          <td class="text-center">
            ${cfgPuede("FISCAL", "u") ? `<button class="btn btn-sm btn-outline-primary" title="Editar" onclick="editarFiscal('fraccion')"><i class="ri-pencil-line"></i></button>` : ""}
          </td>
        </tr>`;
      }

      if (f.clave_aduana_sat) {
        html += `
        <tr>
          <td>Aduana</td>
          <td>${f.clave_aduana_sat}</td>
          <td>${f.desc_aduana_sat}</td>
          <td class="text-center">
            ${cfgPuede("FISCAL", "u") ? `<button class="btn btn-sm btn-outline-primary" title="Editar" onclick="editarFiscal('aduana')"><i class="ri-pencil-line"></i></button>` : ""}
          </td>
        </tr>`;
      }

      tbody.innerHTML = html;
      bloque.classList.remove("d-none");

      ocultarBloquesConValor(f);
    });
}

function ocultarBloquesConValor(f) {
  document.querySelectorAll(".bloqueFiscalForm").forEach((b) => {
    const grupo = b.dataset.grupo;
    let ocultar = false;

    if (grupo === "sat" && f.clave_sat) ocultar = true;
    if (grupo === "unidad" && f.clave_unidad_sat) ocultar = true;
    if (grupo === "fraccion" && f.clave_fraccion_sat) ocultar = true;
    if (grupo === "aduana" && f.clave_aduana_sat) ocultar = true;

    if (ocultar) {
      b.classList.add("d-none");
    } else {
      b.classList.remove("d-none");
    }
  });

  cfgAjustarFiscal();
}

function ocultarFormularioFiscal() {
  document.querySelectorAll(".bloqueFiscalForm").forEach((b) => {
    b.classList.add("d-none");
  });
  cfgAjustarFiscal(); // oculta también la tarjeta y el botón si no queda ningún bloque
}

function mostrarFormularioFiscal() {
  document.querySelectorAll(".bloqueFiscalForm").forEach((b) => {
    b.classList.remove("d-none");
  });

  cfgAjustarFiscal();
}

function editarFiscal(grupo) {
  document.querySelectorAll(".bloqueFiscalForm").forEach((b) => {
    if (b.dataset.grupo === grupo) {
      b.classList.remove("d-none");
    } else {
      b.classList.add("d-none");
    }
  });

  document.getElementById("bloqueFiscalTabla").classList.add("d-none");

  cfgAjustarFiscal(true);
}

document.addEventListener("shown.bs.tab", function (e) {
  if (e.target.getAttribute("href") === "#tabFiscal") {
    if (currentInventarioId && cfgPuede("FISCAL")) {
      refrescarFiscal(currentInventarioId);
    }
  }
});

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------IMPUESTOS-------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------
document
  .getElementById("formImpuestoInventario")
  .addEventListener("submit", function (e) {
    e.preventDefault();

    const idinv = document.getElementById("imp_inventarioid").value;
    guardarImpuesto(idinv);
  });

function cargarTabImpuestos(idinventario) {
  // setear hidden
  const hid = document.getElementById("imp_inventarioid");
  if (hid) hid.value = idinventario;

  fetch(base_url + "/Inv_inventario/getSelectImpuestosCfg")
    .then((r) => r.text())
    .then((html) => {
      document.getElementById("cfg_impuesto").innerHTML = html;
      refrescarTablaImpuestos(idinventario);
    });
}

function guardarImpuesto(idinventario) {
  console.log("ID inventario:", idinventario);
  const impuesto = document.getElementById("cfg_impuesto").value;

  if (!impuesto) {
    Swal.fire("Aviso", "Selecciona un impuesto", "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", idinventario);
  fd.append("idimpuesto", impuesto);

  fetch(base_url + "/Inv_inventario/setImpuesto", {
    method: "POST",
    body: fd,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.status) {
        Swal.fire("OK", res.msg, "success");

        document.getElementById("cfg_impuesto").value = "";

        refrescarTablaImpuestos(idinventario);
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    });
}
function refrescarTablaImpuestos(idinventario) {
  fetch(base_url + "/Inv_inventario/getImpuestosAsignados/" + idinventario)
    .then((r) => r.json())
    .then((res) => {
      console.log("Respuesta impuestos:", res);

      const tbody = document.getElementById("tbodyImpuestosCfg");
      if (!tbody) {
        console.log("No existe tbodyImpuestosCfg");
        return;
      }

      tbody.innerHTML = "";

      if (!res.data || res.data.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="2" class="text-center text-muted py-3">
              Sin impuestos asignados
            </td>
          </tr>`;
        return;
      }

      res.data.forEach((i) => {
        tbody.innerHTML += `
          <tr>
            <td>${i.descripcion}</td>
            <td>${cfgBadgeEstado(i.estado)}</td>
          </tr>
        `;
      });
    });
}

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------ubicaciones-------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------
//----------------------------- CARGAR TAB
document
  .querySelector('a[href="#tabUbicaciones"]')
  .addEventListener("shown.bs.tab", function () {
    if (!inventarioActual) {
      console.warn("No hay inventario seleccionado");
      return;
    }

    cargarTabUbicaciones(inventarioActual);
  });

function cargarTabUbicaciones(idinventario) {
  // 🔹 GUARDAR ID
  document.getElementById("inv_id").value = idinventario;

  // 🔹 CARGAR SELECT
  cargarSelectUbicaciones();

  // 🔹 CARGAR TABLA
  refrescarTablaUbicaciones(idinventario);
}

function cargarSelectUbicaciones() {
  fetch(base_url + "/Inv_inventario/getSelectUbicaciones")
    .then((res) => res.text())
    .then((html) => {
      document.getElementById("ubicacion_id").innerHTML = html;
    })
    .catch((err) => console.error("Error cargando ubicaciones:", err));
}

//----------------------------- REFRESCAR TABLA
function refrescarTablaUbicaciones(idinventario) {
  fetch(base_url + "/Inv_inventario/getUbicacionesAsignadas/" + idinventario)
    .then((res) => res.json())
    .then((data) => {
      const tbody = document.getElementById("tbodyUbicaciones");
      tbody.innerHTML = "";

      data.data.forEach((u) => {
        tbody.innerHTML += `
          <tr>
            <td class="text-end">${formatoNumero(u.cantidad)}</td>
            <td>${u.ubicacion}</td>
            <td>${u.fecha_creacion}</td>
          </tr>
        `;
      });
    });
}

//----------------------------- GUARDAR
function guardarUbicacion(e) {
  e.preventDefault();

  const inventarioid = document.getElementById("inv_id").value;
  const ubicacion = document.getElementById("ubicacion_id").value;
  const cantidad = document.getElementById("cantidad").value;

  if (!inventarioid) {
    Swal.fire("Error", "No hay inventario seleccionado", "error");
    return;
  }

  if (!ubicacion) {
    Swal.fire("Aviso", "Selecciona una ubicación", "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", inventarioid);
  fd.append("ubicacionid", ubicacion);
  fd.append("cantidad", cantidad);

  fetch(base_url + "/Inv_inventario/setUbicacion", {
    method: "POST",
    body: fd,
  })
    .then((res) => res.json())
    .then((res) => {
      if (res.status) {
        Swal.fire("OK", res.msg, "success");
        document.getElementById("formUbicacionInventario").reset();
        refrescarTablaUbicaciones(inventarioid);
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    });
}

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------PROVEEDORES-------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------
document
  .getElementById("formProveedores")
  .addEventListener("submit", function (e) {
    e.preventDefault();

    const idinv = document.getElementById("prov_inventarioid").value;
    guardarProveedor(idinv);
  });

function cargarTabProveedores(idinventario) {
  // setear hidden
  const hid = document.getElementById("prov_inventarioid");
  if (hid) hid.value = idinventario;

  fetch(base_url + "/Inv_inventario/getSelectProveedoresCfg")
    .then((r) => r.text())
    .then((html) => {
      document.getElementById("cfg_proveedor").innerHTML = html;
      refrescarTablaProveedores(idinventario);
    });
}

function guardarProveedor(idinventario) {
  console.log("ID inventario:", idinventario);
  const proveedor = document.getElementById("cfg_proveedor").value;

  if (!proveedor) {
    Swal.fire("Aviso", "Selecciona un proveedor", "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", idinventario);
  fd.append("id_proveedor", proveedor);

  fetch(base_url + "/Inv_inventario/setProveedor", {
    method: "POST",
    body: fd,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.status) {
        Swal.fire("OK", res.msg, "success");

        document.getElementById("cfg_proveedor").value = "";

        refrescarTablaProveedores(idinventario);
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    });
}
function refrescarTablaProveedores(idinventario) {
  fetch(base_url + "/Inv_inventario/getProveedoresAsignados/" + idinventario)
    .then((r) => r.json())
    .then((res) => {
      console.log("Respuesta impuestos:", res);

      const tbody = document.getElementById("tbodyProveedoresCfg");
      if (!tbody) {
        console.log("No existe tbodyProveedoresCfg");
        return;
      }

      tbody.innerHTML = "";

      if (!res.data || res.data.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="2" class="text-center text-muted py-3">
              Sin proveedores asignados
            </td>
          </tr>`;
        return;
      }

      res.data.forEach((i) => {
        tbody.innerHTML += `
          <tr>
            <td>${i.nombre_comercial}</td>
            <td>${cfgBadgeEstado(i.estado)}</td>
          </tr>
        `;
      });
    });
}

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------CANTIDADES-------------------------------------------------
//-----------------------------------------------------------------------------------------------------------------

function cargarCantidades(inventarioid) {
  $("#inventarioid_cantidades").val(inventarioid);

  // limpiar visual
  $("#tbodyAlmacenes").html(`
    <tr>
      <td colspan="5" class="text-center">Cargando...</td>
    </tr>
  `);
  $("#contenedorAlmacenes").show();

  // ===============================
  // RESUMEN GENERAL (wms_inventario)
  // ===============================
  $.ajax({
    url: base_url + "/Inv_inventario/getCantidadesProducto",
    type: "POST",
    data: { inventarioid: inventarioid },
    dataType: "json",
    success: function (res) {
      $("#existencia_total").val(formatoNumero(res.existencia_total ?? 0));
      $("#stock_minimo").val(formatoNumero(res.stock_minimo ?? 0));
      $("#stock_maximo").val(formatoNumero(res.stock_maximo ?? 0));
      $("#apartado").val(formatoNumero(res.apartado ?? 0));
    },
    error: function () {
      $("#existencia_total").val(0);
      $("#stock_minimo").val(0);
      $("#stock_maximo").val(0);
      $("#apartado").val(0);
    },
  });

  // ===============================
  // DETALLE POR ALMACÉN (wms_multialmacen)
  // ===============================
  $.ajax({
    url: base_url + "/Inv_inventario/getAlmacenesProducto",
    type: "POST",
    data: { inventarioid: inventarioid },
    dataType: "json",
    success: function (res) {
      let html = "";

      if (res.length > 0) {
        res.forEach((row) => {
          html += `
            <tr>
              <td>${row.almacen}</td>
              <td class="text-end">${formatoNumero(row.existencia ?? 0)}</td>
              <td class="text-end">${formatoNumero(row.stock_minimo ?? 0)}</td>
              <td class="text-end">${formatoNumero(row.stock_maximo ?? 0)}</td>
              <td class="text-end">${formatoNumero(row.apartado ?? 0)}</td>
            </tr>
          `;
        });
      } else {
        html = `
          <tr>
            <td colspan="5" class="text-center">Sin almacenes asignados</td>
          </tr>
        `;
      }

      $("#tbodyAlmacenes").html(html);
      $("#contenedorAlmacenes").show();
    },
    error: function () {
      $("#tbodyAlmacenes").html(`
        <tr>
          <td colspan="5" class="text-center text-danger">
            Error al consultar almacenes
          </td>
        </tr>
      `);
      $("#contenedorAlmacenes").show();
    },
  });
}

document
  .querySelector('a[href="#tabCantidades"]')
  .addEventListener("shown.bs.tab", function () {
    if (!currentInventarioId) return;
    cargarCantidades(currentInventarioId);
  });

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------VINES (wms_numeros_series)----------------------------------
//-----------------------------------------------------------------------------------------------------------------

function cargarTabVines(idinventario, tipoElemento) {
  const liVines = document.getElementById("liTabVines");
  if (!liVines) return;

  // Solo 'P' (Producto) tiene VINes -- se generan en Inv_series contra
  // wms_inventario tipo_elemento = 'P'.
  liVines.hidden = tipoElemento !== "P";

  if (tipoElemento !== "P") return;

  const idCampo = document.getElementById("vines_inventarioid");
  if (idCampo) idCampo.value = idinventario;

  const tbodyLote = document.getElementById("tbodyVinesLote");
  const tbodyOrden = document.getElementById("tbodyVinesOrden");

  const cargando = `
    <tr>
      <td colspan="6" class="text-center py-4">Cargando...</td>
    </tr>
  `;

  if (tbodyLote) tbodyLote.innerHTML = cargando;
  if (tbodyOrden) tbodyOrden.innerHTML = cargando;

  $.ajax({
    url: base_url + "/Inv_inventario/getVinesProducto",
    type: "POST",
    data: { inventarioid: idinventario },
    dataType: "json",
    success: function (res) {
      vinesLoteRows = res.lote || [];
      vinesOrdenRows = res.orden || [];
      vinesLotePagina = 1;
      vinesOrdenPagina = 1;

      pintarPaginaVines("lote");
      pintarPaginaVines("orden");

      const totalLote = document.getElementById("vinesTotalLote");
      if (totalLote) totalLote.textContent = vinesLoteRows.length;

      const totalOrden = document.getElementById("vinesTotalOrden");
      if (totalOrden) totalOrden.textContent = vinesOrdenRows.length;
    },
    error: function () {
      const errorHtml = `
        <tr>
          <td colspan="6" class="text-center text-danger py-4">
            <i class="ri-error-warning-line me-1"></i> Error al consultar VINes
          </td>
        </tr>
      `;
      if (tbodyLote) tbodyLote.innerHTML = errorHtml;
      if (tbodyOrden) tbodyOrden.innerHTML = errorHtml;
    },
  });
}

function renderVinesTabla(tbody, filas, tipo) {
  if (!tbody) return;

  if (!filas.length) {
    tbody.innerHTML = `
      <tr>
        <td colspan="6" class="text-center text-muted py-4">
          <i class="ri-inbox-line fs-3 d-block mb-1"></i>
          Sin VINes generados
        </td>
      </tr>
    `;
    return;
  }

  // chip del VIN pintado del color de su sección (lote = primary, orden = warning)
  const claseVin =
    tipo === "orden"
      ? "badge bg-warning-subtle text-warning font-monospace fs-12"
      : "badge bg-primary-subtle text-primary font-monospace fs-12";

  tbody.innerHTML = filas
    .map(
      (row) => `
        <tr>
          <td><span class="${claseVin}">${row.numero_serie}</span></td>
          <td>${row.referencia}</td>
          <td>${row.almacen}</td>
          <td>${row.fecha}</td>
          <td>${row.estado}</td>
          <td class="text-center">
            <a href="${base_url}/Inv_series/generarCodigoPDF/${row.numero_serie}"
               target="_blank"
               class="btn btn-sm btn-soft-primary"
               title="Código de barras">
              <i class="ri-barcode-line"></i>
            </a>
          </td>
        </tr>
      `,
    )
    .join("");
}

// ================================
// PAGINACIÓN (VINes por lote / por orden)
// ================================
const VINES_POR_PAGINA = 8;

let vinesLoteRows = [];
let vinesLotePagina = 1;
let vinesOrdenRows = [];
let vinesOrdenPagina = 1;

function pintarPaginaVines(tipo) {
  const esLote = tipo === "lote";

  const rows = esLote ? vinesLoteRows : vinesOrdenRows;
  const pagina = esLote ? vinesLotePagina : vinesOrdenPagina;

  const tbody = document.getElementById(
    esLote ? "tbodyVinesLote" : "tbodyVinesOrden",
  );
  const info = document.getElementById(
    esLote ? "infoVinesLote" : "infoVinesOrden",
  );
  const btnPrev = document.getElementById(
    esLote ? "btnVinesLotePrev" : "btnVinesOrdenPrev",
  );
  const btnNext = document.getElementById(
    esLote ? "btnVinesLoteNext" : "btnVinesOrdenNext",
  );

  const totalPaginas = Math.max(
    1,
    Math.ceil(rows.length / VINES_POR_PAGINA),
  );

  const inicio = (pagina - 1) * VINES_POR_PAGINA;
  const filasPagina = rows.slice(inicio, inicio + VINES_POR_PAGINA);

  renderVinesTabla(tbody, filasPagina, tipo);

  if (info) {
    info.textContent = rows.length
      ? `Página ${pagina} de ${totalPaginas} (${rows.length} en total)`
      : "";
  }

  if (btnPrev) btnPrev.disabled = pagina <= 1;
  if (btnNext) btnNext.disabled = pagina >= totalPaginas;
}

document.getElementById("btnVinesLotePrev")?.addEventListener("click", () => {
  if (vinesLotePagina > 1) {
    vinesLotePagina--;
    pintarPaginaVines("lote");
  }
});

document.getElementById("btnVinesLoteNext")?.addEventListener("click", () => {
  const totalPaginas = Math.max(
    1,
    Math.ceil(vinesLoteRows.length / VINES_POR_PAGINA),
  );
  if (vinesLotePagina < totalPaginas) {
    vinesLotePagina++;
    pintarPaginaVines("lote");
  }
});

document.getElementById("btnVinesOrdenPrev")?.addEventListener("click", () => {
  if (vinesOrdenPagina > 1) {
    vinesOrdenPagina--;
    pintarPaginaVines("orden");
  }
});

document.getElementById("btnVinesOrdenNext")?.addEventListener("click", () => {
  const totalPaginas = Math.max(
    1,
    Math.ceil(vinesOrdenRows.length / VINES_POR_PAGINA),
  );
  if (vinesOrdenPagina < totalPaginas) {
    vinesOrdenPagina++;
    pintarPaginaVines("orden");
  }
});

//-----------------------------------------------------------------------------------------------------------------
//------------------------------------------------------PORTAL WEB (web_unidades)------------------------------------
//-----------------------------------------------------------------------------------------------------------------

const MAX_IMAGENES_PORTAL_WEB = 5;

function buildRutaCaratulaPortalWeb(ruta) {
  if (!ruta) return "";
  if (ruta.indexOf("Assets/") === 0) {
    return base_url + "/" + ruta;
  }
  return base_url + "/Assets/" + ruta;
}

function toggleCaratulaActualPw(el, mostrar) {
  if (!el) return;
  el.classList.toggle("d-flex", mostrar);
  el.classList.toggle("d-none", !mostrar);
}

let pwTipoElementoActual = null;
let pwModoActual = null;

// Portal Web usa la línea/sublínea (marca, fondo de publicidad) y los precios
// asignados. Si se cambian en sus pestañas, se recarga al volver a Portal Web
// (solo entonces, para no perder lo que se esté capturando ahí).
let pwRecargaPendiente = false;
document.addEventListener("shown.bs.tab", function (e) {
  if (e.target.getAttribute("href") !== "#tabPortalWeb") return;
  if (pwRecargaPendiente && currentInventarioId && cfgPuede("PORTALWEB")) {
    cargarTabPortalWeb(currentInventarioId);
  }
});

function cargarTabPortalWeb(idinventario, tipoElemento) {
  pwRecargaPendiente = false;
  if (tipoElemento !== undefined) {
    pwTipoElementoActual = tipoElemento;
  }

  // Solo 'P' (Producto = unidad ensamblada) y 'R' (Refaccion) tienen pestaña
  // Portal Web. Herramienta, Componente, Kit y Servicio ya no la ven.
  const liPortalWeb = document.getElementById("liTabPortalWeb");

  if (pwTipoElementoActual === "P") {
    pwModoActual = "unidad";
  } else if (pwTipoElementoActual === "R") {
    pwModoActual = "refaccion";
  } else {
    pwModoActual = null;
  }

  if (liPortalWeb) {
    liPortalWeb.hidden = pwModoActual === null;
  }

  if (pwModoActual === null) {
    return;
  }

  const seccionUnidad = document.getElementById("pw_seccionUnidad");
  if (seccionUnidad) {
    seccionUnidad.hidden = false;
  }

  // Version, motor y año solo aplican a Producto (unidad ensamblada);
  // Refaccion no los usa.
  const soloUnidad = ["pw_wrap_version", "pw_wrap_motor", "pw_wrap_anio"];
  soloUnidad.forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.hidden = pwModoActual !== "unidad";
  });

  // En Productos las imágenes (carátula y galería) se manejan en la pestaña
  // "Fotos portal"; aquí solo quedan para Refacciones.
  const esProducto = pwModoActual === "unidad";
  ["pw_bloque_caratula", "pw_bloque_imagenes"].forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.hidden = esProducto;
  });
  const avisoFotos = document.getElementById("pw_aviso_fotos_portal");
  if (avisoFotos) avisoFotos.hidden = !esProducto;

  const hid = document.getElementById("pw_inventarioid");
  if (hid) hid.value = idinventario;

  fetch(base_url + "/Inv_inventario/getPortalWeb/" + idinventario)
    .then((r) => r.json())
    .then((res) => {
      if (!res.status) return;

      pwModoActual = res.data.modo || pwModoActual;

      const idUnidadInput = document.getElementById("pw_idunidad");
      const claveModelo = document.getElementById("pw_clave_modelo");
      const nombre = document.getElementById("pw_nombre");
      const version = document.getElementById("pw_version");
      const marca = document.getElementById("pw_marca");
      const motor = document.getElementById("pw_motor");
      const anio = document.getElementById("pw_anio");
      const descripcion = document.getElementById("pw_descripcion");
      const chk = document.getElementById("pw_web_distribuidores");
      const radioActivo = document.getElementById("pw_estatus_activo");
      const radioInactivo = document.getElementById("pw_estatus_inactivo");
      const stock = document.getElementById("pw_stock");
      const aviso = document.getElementById("avisoGuardarAntesImagenesPw");
      const caratulaInput = document.getElementById("pw_imagen_caratula");
      const caratulaPreview = document.getElementById("pw_caratula_preview");
      const caratulaActual = document.getElementById("pw_caratula_actual");

      if (caratulaInput) {
        caratulaInput.value = "";
        caratulaInput.style.display = "";
      }

      const registro = res.data.unidad;
      const sugerencias = res.data.sugerencias || {};

      if (registro) {
        if (idUnidadInput) idUnidadInput.value = registro.idunidad || registro.idportalweb || "";
        if (claveModelo) claveModelo.value = registro.clave_modelo || "";
        if (nombre) nombre.value = registro.nombre || "";
        if (version) version.value = registro.version || "";
        // En unidades marca es el id de la sublínea; se muestra su clave
        if (marca) marca.value = (pwModoActual === "unidad" ? registro.marca_texto : registro.marca) || "";
        if (motor) motor.value = registro.motor || "";
        if (anio) anio.value = registro.anio || "";
        if (descripcion) descripcion.value = registro.descripcion || "";

        const estadoRegistro = parseInt(registro.estado, 10);
        if (chk) chk.checked = estadoRegistro === 1 || estadoRegistro === 2;
        if (estadoRegistro === 1) {
          if (radioInactivo) radioInactivo.checked = true;
        } else {
          if (radioActivo) radioActivo.checked = true;
        }
      } else {
        if (idUnidadInput) idUnidadInput.value = "";
        if (claveModelo) claveModelo.value = sugerencias.clave_modelo || "";
        if (nombre) nombre.value = sugerencias.nombre || "";
        if (version) version.value = "";
        if (marca) marca.value = (pwModoActual === "unidad" ? sugerencias.marca_texto : sugerencias.marca) || "";
        if (motor) motor.value = "";
        if (anio) anio.value = new Date().getFullYear();
        if (descripcion) descripcion.value = "";
        if (chk) chk.checked = false;
        if (radioActivo) radioActivo.checked = true;
      }

      const puedeGuardarPw = cfgPuede("PORTALWEB", registro ? "u" : "w");
      const btnGuardarPw = document.getElementById("btnGuardarPortalWeb");
      if (btnGuardarPw) {
        btnGuardarPw.classList.toggle("d-none", !puedeGuardarPw);
      }

      // Productos: nombre comercial, versión y motor vienen de Ingeniería
      const ing = pwModoActual === "unidad" ? res.data.ingenieria || {} : null;
      aplicarDatoIngenieriaPw(nombre, "pw_nombre_hint", ing, "nombre", "nombre comercial");
      aplicarDatoIngenieriaPw(version, "pw_version_hint", ing, "version", "versión");
      aplicarDatoIngenieriaPw(motor, "pw_motor_hint", ing, "motor", "motor");

      // Productos: la marca es la sublínea asignada en la pestaña Línea (solo lectura)
      if (marca) {
        const esUnidad = pwModoActual === "unidad";
        marca.readOnly = esUnidad;
        marca.classList.toggle("bg-light", esUnidad);
        marca.placeholder = esUnidad ? "Sin línea asignada (pestaña Línea)" : "Se sugiere según la línea del producto";
      }
      const marcaHint = document.getElementById("pw_marca_hint");
      if (marcaHint) marcaHint.textContent = pwModoActual === "unidad" ? "Se toma de la sublínea asignada en la pestaña Línea." : "";

      renderPreciosPortalWeb(res.data.precios || [], registro, puedeGuardarPw);

      if (stock) stock.value = res.data.stock_actual ?? 0;
      if (aviso) aviso.style.display = registro ? "none" : "block";

      if (registro && registro.imagen_caratula) {
        if (caratulaPreview) caratulaPreview.src = buildRutaCaratulaPortalWeb(registro.imagen_caratula);
        toggleCaratulaActualPw(caratulaActual, true);
        if (caratulaInput) caratulaInput.style.display = "none";
      } else {
        if (caratulaPreview) caratulaPreview.src = "";
        toggleCaratulaActualPw(caratulaActual, false);
        if (caratulaInput) caratulaInput.style.display = "";
      }

      renderGaleriaPortalWeb(res.data.imagenes || [], pwModoActual);
    })
    .catch((err) => console.error(err));
}

// Llena un campo con el dato de Ingeniería y lo bloquea; si Ingeniería no lo
// tiene, el campo queda editable con lo ya guardado. ing = null -> no aplica.
function aplicarDatoIngenieriaPw(input, hintId, ing, clave, etiqueta) {
  const hint = document.getElementById(hintId);
  if (!input) return;
  const valor = ing ? ing[clave] || "" : "";

  if (ing && valor) {
    input.value = valor;
    input.readOnly = true;
    if (hint) hint.textContent = "Tomado de Ingeniería.";
  } else {
    input.readOnly = false;
    if (hint) hint.textContent = ing ? "Sin " + etiqueta + " en Ingeniería; captúralo manualmente." : "";
  }
}

function formatoPrecioPw(valor) {
  return "$" + Number(valor || 0).toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Cantidades / existencias con separador de miles (hasta 2 decimales, sin forzarlos)
function formatoNumero(valor) {
  const n = Number(valor);
  if (valor === null || valor === undefined || valor === "" || isNaN(n)) return valor ?? "";
  return n.toLocaleString("es-MX", { maximumFractionDigits: 2 });
}

// Lista de precios asignados al producto (pestaña Precio) para elegir el que
// se publica. Se preselecciona el que coincide con el precio ya publicado.
// Precio ya publicado de la unidad (para validar al publicar sin precios asignados)
let pwPrecioGuardadoActual = 0;

function renderPreciosPortalWeb(precios, registro, editable) {
  const sel = document.getElementById("pw_precio_select");
  const hint = document.getElementById("pw_precio_hint");
  if (!sel) return;

  sel.innerHTML = "";
  sel.disabled = !editable;
  const precioGuardado = registro ? parseFloat(registro.precio_estimado || 0) : 0;
  pwPrecioGuardadoActual = precioGuardado;

  if (!precios.length) {
    sel.innerHTML = '<option value="">Sin precios asignados</option>';
    sel.disabled = true;
    if (hint) {
      hint.textContent = precioGuardado > 0
        ? "Publicado actualmente en " + formatoPrecioPw(precioGuardado) + ". Asigna precios en la pestaña Precio para poder cambiarlo."
        : "Este producto no tiene precios asignados; agrégalos en la pestaña Precio.";
    }
    return;
  }

  const placeholder = document.createElement("option");
  placeholder.value = "";
  placeholder.textContent = "Selecciona el precio a publicar";
  sel.appendChild(placeholder);

  let seleccionado = false;
  precios.forEach((p) => {
    const opt = document.createElement("option");
    opt.value = p.id_inv_precio;
    opt.dataset.precio = Number(p.precio) || 0;
    opt.textContent = p.cve_precio + (p.anio_precio ? " " + p.anio_precio : "") + " — " + formatoPrecioPw(p.precio);
    if (!seleccionado && precioGuardado > 0 && Math.abs(parseFloat(p.precio) - precioGuardado) < 0.005) {
      opt.selected = true;
      seleccionado = true;
    }
    sel.appendChild(opt);
  });

  if (hint) {
    hint.textContent = precioGuardado > 0 && !seleccionado
      ? "Publicado actualmente en " + formatoPrecioPw(precioGuardado) + ", que ya no coincide con ningún precio asignado. Elige uno."
      : "Elige uno de los precios asignados al producto en la pestaña Precio.";
  }
}

// Vuelve a cargar solo el select de precios de Portal Web (p. ej. después de
// asignar o editar un precio en la pestaña Precio), sin tocar lo demás que el
// usuario ya haya capturado en Portal Web. Conserva la opción elegida si sigue existiendo.
function refrescarPreciosPortalWeb(idinventario) {
  const sel = document.getElementById("pw_precio_select");
  if (!sel || !idinventario || typeof cfgPuede !== "function" || !cfgPuede("PORTALWEB")) return;

  const elegidoAntes = sel.value;

  fetch(base_url + "/Inv_inventario/getPortalWeb/" + idinventario)
    .then((r) => r.json())
    .then((res) => {
      if (!res.status) return;
      const registro = res.data.unidad || null;
      const editable = cfgPuede("PORTALWEB", registro ? "u" : "w");
      renderPreciosPortalWeb(res.data.precios || [], registro, editable);

      if (elegidoAntes && sel.querySelector('option[value="' + elegidoAntes + '"]')) {
        sel.value = elegidoAntes;
      }
    })
    .catch(() => {});
}

function renderGaleriaPortalWeb(imagenes, modo) {
  const cont = document.getElementById("galeriaPortalWeb");
  if (!cont) return;

  const modoActual = modo || pwModoActual;

  if (!imagenes.length) {
    cont.innerHTML = `<div class="col-12 text-muted small">Sin evidencias fotográficas todavía.</div>`;
    return;
  }

  let html = "";
  const puedeMarcarPw = cfgPuede("PORTALWEB", "u");
  const puedeEliminarPw = cfgPuede("PORTALWEB", "d");

  imagenes.forEach((img) => {
    const esPrincipal = parseInt(img.es_principal, 10) === 1;
    const idImg = modoActual === "unidad" ? img.idimagen : img.idfotoportalweb;

    html += `
      <div class="col-md-3 col-sm-4 col-6 text-center imagen-portalweb-existente">
        <div class="border rounded p-1 ${esPrincipal ? "border-warning border-2" : ""}">
          <img src="${buildRutaCaratulaPortalWeb(img.ruta_archivo)}"
               class="img-fluid rounded mb-1" style="max-height:120px;object-fit:cover;">
          <div class="d-flex justify-content-center gap-1">
            ${puedeMarcarPw ? `<button type="button" class="btn btn-sm ${esPrincipal ? "btn-warning" : "btn-outline-warning"}"
              title="${esPrincipal ? "Imagen principal" : "Marcar como principal"}"
              onclick="marcarImagenPrincipalPortalWeb(${idImg}, '${modoActual}')">
              <i class="bi bi-star${esPrincipal ? "-fill" : ""}">Principal</i>
            </button>` : (esPrincipal ? `<span class="badge bg-warning">Principal</span>` : "")}
            ${puedeEliminarPw ? `<button type="button" class="btn btn-sm btn-outline-danger"
              onclick="eliminarImagenPortalWeb(${idImg}, '${modoActual}')">
              <i class="bi bi-trash">Eliminar</i>
            </button>` : ""}
          </div>
        </div>
      </div>
    `;
  });

  cont.innerHTML = html;
}

function contarInputsImagenPortalWebPendientes() {
  return document.querySelectorAll(
    "#contenedorNuevasImagenesPortalWeb .input-imagen-pw",
  ).length;
}

function contarImagenesExistentesPortalWeb() {
  return document.querySelectorAll(
    "#galeriaPortalWeb .imagen-portalweb-existente",
  ).length;
}

const btnPortalWebForm = document.getElementById("formPortalWeb");
if (btnPortalWebForm) {
  btnPortalWebForm.addEventListener("submit", function (e) {
    e.preventDefault();
    guardarPortalWeb();
  });
}

const btnActualizarCaratulaPw = document.getElementById("pw_btn_actualizar_caratula");
if (btnActualizarCaratulaPw) {
  btnActualizarCaratulaPw.addEventListener("click", function () {
    const input = document.getElementById("pw_imagen_caratula");
    const actual = document.getElementById("pw_caratula_actual");
    toggleCaratulaActualPw(actual, false);
    if (input) {
      input.style.display = "";
      input.click();
    }
  });
}

const btnEliminarCaratulaPw = document.getElementById("pw_btn_eliminar_caratula");
if (btnEliminarCaratulaPw) {
  btnEliminarCaratulaPw.addEventListener("click", function () {
    const inventarioid = document.getElementById("pw_inventarioid")?.value;
    if (!inventarioid) return;

    Swal.fire({
      title: "¿Eliminar imagen principal?",
      text: "Se quitará la imagen principal de este registro.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Sí, eliminar",
      cancelButtonText: "Cancelar",
      confirmButtonColor: "#d33",
    }).then((result) => {
      if (!result.isConfirmed) return;

      const fd = new FormData();
      fd.append("inventarioid", inventarioid);

      fetch(base_url + "/Inv_inventario/eliminarCaratulaPortalWeb", {
        method: "POST",
        body: fd,
      })
        .then((r) => r.json())
        .then((res) => {
          if (res.status) {
            Swal.fire("OK", res.msg, "success");

            const preview = document.getElementById("pw_caratula_preview");
            const actual = document.getElementById("pw_caratula_actual");
            const input = document.getElementById("pw_imagen_caratula");

            if (preview) preview.src = "";
            toggleCaratulaActualPw(actual, false);
            if (input) {
              input.value = "";
              input.style.display = "";
            }
          } else {
            Swal.fire("Error", res.msg, "error");
          }
        })
        .catch((err) => {
          console.error(err);
          Swal.fire("Error", "No se pudo eliminar la imagen principal", "error");
        });
    });
  });
}

const btnAgregarImagenPw = document.getElementById("btnAgregarImagenPortalWeb");
if (btnAgregarImagenPw) {
  btnAgregarImagenPw.addEventListener("click", function () {
    const totalActual = contarImagenesExistentesPortalWeb();
    const totalPendiente = contarInputsImagenPortalWebPendientes();

    if (totalActual + totalPendiente >= MAX_IMAGENES_PORTAL_WEB) {
      Swal.fire(
        "Límite alcanzado",
        `Solo puedes tener máximo ${MAX_IMAGENES_PORTAL_WEB} evidencias`,
        "warning",
      );
      return;
    }

    const cont = document.getElementById("contenedorNuevasImagenesPortalWeb");
    const div = document.createElement("div");
    div.classList.add("col-md-4", "col-sm-6", "input-imagen-pw-wrapper");
    div.innerHTML = `
      <div class="input-group">
        <input type="file" class="form-control input-imagen-pw" accept="image/*">
        <button class="btn btn-outline-danger btnEliminarInputImagenPw" type="button">
          <i class="bi bi-trash"></i>
        </button>
      </div>
    `;
    cont.appendChild(div);
  });
}

const contNuevasImagenesPw = document.getElementById("contenedorNuevasImagenesPortalWeb");
if (contNuevasImagenesPw) {
  contNuevasImagenesPw.addEventListener("click", function (e) {
    const boton = e.target.closest(".btnEliminarInputImagenPw");
    if (!boton) return;

    const wrapper = boton.closest(".input-imagen-pw-wrapper");
    if (wrapper) wrapper.remove();
  });
}

const btnSubirImagenesPw = document.getElementById("btnSubirImagenesPortalWeb");
if (btnSubirImagenesPw) {
  btnSubirImagenesPw.addEventListener("click", function () {
    subirImagenesPortalWeb();
  });
}

function guardarPortalWeb() {
  const idinventario = document.getElementById("pw_inventarioid").value;

  if (!idinventario) {
    Swal.fire("Aviso", "No se identificó el producto", "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", idinventario);

  if (pwModoActual === "unidad" || pwModoActual === "refaccion") {
    const claveModelo = document.getElementById("pw_clave_modelo").value.trim();

    if (!claveModelo) {
      Swal.fire("Aviso", "Captura el SKU / clave de modelo", "warning");
      return;
    }

    fd.append("clave_modelo", claveModelo);
    fd.append("nombre", document.getElementById("pw_nombre").value || "");
    fd.append("marca", document.getElementById("pw_marca").value || "");
    const selPrecio = document.getElementById("pw_precio_select");
    const publicar = document.getElementById("pw_web_distribuidores").checked;
    if (publicar) {
      // No se permite publicar sin precio (evita unidades en 0.00 en el portal)
      if (!selPrecio || (selPrecio.disabled && !(pwPrecioGuardadoActual > 0))) {
        Swal.fire("Aviso", "No se puede publicar en el portal sin precio. Asigna un precio en la pestaña Precio.", "warning");
        return;
      }
      if (!selPrecio.disabled && !selPrecio.value) {
        Swal.fire("Aviso", "Selecciona el precio que se publicará en el portal", "warning");
        return;
      }
      if (!selPrecio.disabled) {
        const optSel = selPrecio.options[selPrecio.selectedIndex];
        if (optSel && !(parseFloat(optSel.dataset.precio || 0) > 0)) {
          Swal.fire("Aviso", "El precio seleccionado es 0.00; elige o asigna un precio válido antes de publicar.", "warning");
          return;
        }
      }
    }
    fd.append("id_inv_precio", selPrecio ? selPrecio.value : "");

    if (pwModoActual === "unidad") {
      fd.append("version", document.getElementById("pw_version").value || "");
      fd.append("motor", document.getElementById("pw_motor").value || "");
      fd.append("anio", document.getElementById("pw_anio").value || "");
    }

    const caratulaInput = document.getElementById("pw_imagen_caratula");
    if (caratulaInput && caratulaInput.files && caratulaInput.files[0]) {
      fd.append("imagen_caratula", caratulaInput.files[0]);
    }
  }

  fd.append(
    "descripcion",
    document.getElementById("pw_descripcion").value || "",
  );
  fd.append(
    "web_distribuidores",
    document.getElementById("pw_web_distribuidores").checked ? 1 : 0,
  );

  const estatusSeleccionado = document.querySelector(
    '#tabPortalWeb input[name="estatus"]:checked',
  );
  fd.append("estatus", estatusSeleccionado ? estatusSeleccionado.value : 2);

  fetch(base_url + "/Inv_inventario/setPortalWeb", {
    method: "POST",
    body: fd,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.status) {
        Swal.fire("OK", res.msg, "success");
        cargarTabPortalWeb(idinventario);
      } else if (Array.isArray(res.faltantes) && res.faltantes.length) {
        // Requisitos para publicar (precio, línea/sublínea, fondo de publicidad)
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
        Swal.fire({
          icon: "warning",
          title: "No se puede publicar en el portal",
          html: `<div class="text-start">Falta:<ul class="mt-2 mb-0">${res.faltantes.map((f) => `<li>${esc(f)}</li>`).join("")}</ul></div>`,
        });
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    })
    .catch((err) => {
      console.error(err);
      Swal.fire(
        "Error",
        "No se pudo guardar la configuración de portal web",
        "error",
      );
    });
}

function subirImagenesPortalWeb() {
  const idinventario = document.getElementById("pw_inventarioid").value;
  const idunidad = document.getElementById("pw_idunidad").value;

  if (!idinventario) {
    Swal.fire("Aviso", "No se identificó el producto", "warning");
    return;
  }

  if ((pwModoActual === "unidad" || pwModoActual === "refaccion") && !idunidad) {
    Swal.fire(
      "Aviso",
      "Guarda la configuración de portal web antes de subir imágenes",
      "warning",
    );
    return;
  }

  const inputs = document.querySelectorAll(
    "#contenedorNuevasImagenesPortalWeb .input-imagen-pw",
  );
  const fd = new FormData();
  let totalArchivos = 0;

  inputs.forEach((input) => {
    if (input.files && input.files[0]) {
      fd.append("imagenes[]", input.files[0]);
      totalArchivos++;
    }
  });

  if (totalArchivos === 0) {
    Swal.fire("Aviso", "Selecciona al menos una imagen", "warning");
    return;
  }

  fd.append("inventarioid", idinventario);

  fetch(base_url + "/Inv_inventario/subirImagenPortalWeb", {
    method: "POST",
    body: fd,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.status) {
        Swal.fire("OK", res.msg, "success");
        renderGaleriaPortalWeb(res.imagenes || [], pwModoActual);

        const cont = document.getElementById(
          "contenedorNuevasImagenesPortalWeb",
        );
        if (cont) {
          cont.innerHTML = `
            <div class="col-md-4 col-sm-6 input-imagen-pw-wrapper">
              <input type="file" class="form-control input-imagen-pw" accept="image/*">
            </div>
          `;
        }
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    })
    .catch((err) => {
      console.error(err);
      Swal.fire("Error", "No se pudieron subir las imágenes", "error");
    });
}

function eliminarImagenPortalWeb(idimagen, modo) {
  const modoActual = modo || pwModoActual;

  Swal.fire({
    title: "¿Eliminar imagen?",
    text: "Esta evidencia se eliminará del portal web.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Sí, eliminar",
    cancelButtonText: "Cancelar",
    confirmButtonColor: "#d33",
  }).then((result) => {
    if (!result.isConfirmed) return;

    const fd = new FormData();
    if (modoActual === "unidad") {
      fd.append("idimagen", idimagen);
    } else {
      fd.append("idfotoportalweb", idimagen);
    }

    fetch(base_url + "/Inv_inventario/deleteImagenPortalWeb", {
      method: "POST",
      body: fd,
    })
      .then((r) => r.json())
      .then((res) => {
        if (res.status) {
          Swal.fire("OK", res.msg, "success");
          renderGaleriaPortalWeb(res.imagenes || [], modoActual);
        } else {
          Swal.fire("Error", res.msg, "error");
        }
      })
      .catch((err) => {
        console.error(err);
        Swal.fire("Error", "No se pudo eliminar la imagen", "error");
      });
  });
}

function marcarImagenPrincipalPortalWeb(idimagen, modo) {
  const modoActual = modo || pwModoActual;
  const fd = new FormData();

  if (modoActual === "unidad") {
    fd.append("idimagen", idimagen);
  } else {
    fd.append("idfotoportalweb", idimagen);
  }

  fetch(base_url + "/Inv_inventario/marcarImagenPrincipalPortalWeb", {
    method: "POST",
    body: fd,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.status) {
        renderGaleriaPortalWeb(res.imagenes || [], modoActual);
      } else {
        Swal.fire("Error", res.msg, "error");
      }
    })
    .catch((err) => {
      console.error(err);
      Swal.fire("Error", "No se pudo marcar la imagen como principal", "error");
    });
}

//-----------------------------------------------------------------------------------------------------------------
//--------------------------------------------- FOTOS PORTAL (perfil Marketing) ----------------------------------
//-----------------------------------------------------------------------------------------------------------------
// Pestaña solo de fotos del Portal Web para Productos (unidades): imagen
// principal (carátula) y galería. No muestra precio, descripción, estatus ni
// datos del modelo. Permiso propio: MICFG_FOTOSWEB.

const FW_TIPOS_PERMITIDOS = ["image/jpeg", "image/png", "image/webp", "image/gif"];
const FW_MAX_MB = 10;

let fwModoActual = null;
let fwTotalImagenes = 0;
let fwTieneCaratula = false;
let fwIdReemplazo = null;

// Fotos por color: cada color asignado a la unidad (web_unidades_colores)
// tiene su propia galería en web_unidades_imagenes (idunidad_color). Ya no
// hay galería general: toda foto pertenece a un color, así que para subir
// hay que tener un color asignado y seleccionado (fwColorActual). La "Imagen
// principal" es una sola por modelo (carátula de web_unidades, la que sale en
// el catálogo del portal) y no depende del color.
let fwColores = [];
let fwCatalogoColores = [];
let fwColoresDisponible = true;
let fwImagenesTodas = [];
let fwColorActual = null;
let fwCaratulaGeneral = "";

function fwColorSel() {
  return fwColores.find((c) => Number(c.idunidad_color) === fwColorActual) || null;
}

function fwImagenesDe(idUnidadColor) {
  return fwImagenesTodas.filter((img) =>
    idUnidadColor === null ? !img.idunidad_color : Number(img.idunidad_color) === idUnidadColor,
  );
}

function fwRecargar() {
  const idinventario = document.getElementById("fw_inventarioid")?.value;
  if (idinventario) refrescarFotosWeb(idinventario);
}

function cargarTabFotosWeb(idinventario, tipoElemento) {
  const li = document.getElementById("liTabFotosWeb");

  // Fotos portal solo aplica a Productos (unidades)
  fwModoActual = tipoElemento === "P" ? "unidad" : null;

  if (li) li.hidden = fwModoActual === null;
  if (fwModoActual === null) return;

  const hid = document.getElementById("fw_inventarioid");
  // Al abrir otro producto se vuelve a elegir el color (el predeterminado)
  if (hid && hid.value !== String(idinventario)) fwColorActual = null;
  if (hid) hid.value = idinventario;

  refrescarFotosWeb(idinventario);
}

function refrescarFotosWeb(idinventario) {
  fetch(base_url + "/Inv_inventario/getFotosWeb/" + idinventario)
    .then((r) => r.json())
    .then((res) => {
      if (!res.status) return;

      const d = res.data || {};
      // Si el producto aún no tiene registro en el portal, se crea solo (no
      // publicado) al subir la primera foto; solo se muestra el aviso.
      fwMostrarAvisoSinRegistro(!d.registro_existe);

      const contenido = document.getElementById("fw_contenido");
      if (contenido) contenido.hidden = false;

      renderFichaFotosWeb(d.ficha || null);

      fwColores = Array.isArray(d.colores) ? d.colores : [];
      fwCatalogoColores = Array.isArray(d.catalogo_colores) ? d.catalogo_colores : [];
      fwColoresDisponible = d.colores_disponible !== false;
      fwImagenesTodas = Array.isArray(d.imagenes) ? d.imagenes : [];
      fwCaratulaGeneral = d.imagen_caratula || "";
      // Si no hay color seleccionado (o ya no está asignado) se toma el
      // predeterminado, o el primero
      if (!fwColorSel()) {
        const pred = fwColores.find((c) => Number(c.es_predeterminado) === 1) || fwColores[0] || null;
        fwColorActual = pred ? Number(pred.idunidad_color) : null;
      }

      renderAsignacionColoresFotosWeb();
      renderColoresFotosWeb();
      renderVistaFotosWeb();
    })
    .catch((err) => console.error(err));
}

function fwMostrarAvisoSinRegistro(mostrar) {
  const aviso = document.getElementById("fw_aviso_sin_registro");
  if (aviso) aviso.classList.toggle("d-none", !mostrar);
}

// ---------- utilidades ----------

function fwValidarArchivos(archivos) {
  for (const f of archivos) {
    if (!FW_TIPOS_PERMITIDOS.includes(f.type)) {
      return `"${f.name}" no es una imagen válida. Usa JPG, PNG, WEBP o GIF.`;
    }
    if (f.size > FW_MAX_MB * 1024 * 1024) {
      return `"${f.name}" pesa más de ${FW_MAX_MB} MB.`;
    }
  }
  return null;
}

function fwCargando(titulo) {
  Swal.fire({
    title: titulo,
    allowOutsideClick: false,
    allowEscapeKey: false,
    showConfirmButton: false,
    didOpen: () => Swal.showLoading(),
  });
}

function fwPost(endpoint, fd) {
  return fetch(base_url + "/Inv_inventario/" + endpoint, {
    method: "POST",
    body: fd,
  }).then((r) => r.json());
}

function fwToast(msg) {
  Swal.fire({
    toast: true,
    position: "top-end",
    icon: "success",
    title: msg,
    showConfirmButton: false,
    timer: 2200,
    timerProgressBar: true,
  });
}

function fwError(msg) {
  Swal.fire("Error", msg, "error");
}

function fwVerFoto(src, titulo) {
  if (!src) return;
  Swal.fire({
    imageUrl: src,
    imageAlt: titulo || "Foto",
    title: titulo || "",
    showConfirmButton: false,
    showCloseButton: true,
    width: "min(900px, 95vw)",
    padding: "1rem",
  });
}

// ---------- ficha técnica (Ingeniería, solo lectura) ----------

function fwEscape(v) {
  return String(v ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

function renderFichaFotosWeb(ficha) {
  const wrap = document.getElementById("fw_ficha_wrap");
  const cont = document.getElementById("fw_ficha_datos");
  if (!wrap || !cont) return;

  // Productos que no vienen de Ingeniería no tienen ficha: se oculta el apartado
  if (!ficha || !Array.isArray(ficha.datos)) {
    wrap.hidden = true;
    cont.innerHTML = "";
    return;
  }

  const nombre = document.getElementById("fw_ficha_nombre");
  const origen = document.getElementById("fw_ficha_origen");
  if (nombre) nombre.textContent = ficha.nombre_unidad || "";
  if (origen) {
    origen.textContent = ficha.tipo_origen || "";
    origen.classList.toggle("d-none", !ficha.tipo_origen);
  }

  cont.innerHTML = ficha.datos
    .filter(([label, valor]) => !(label === "Paso diferencial" && (valor === null || valor === "")))
    .map(([label, valor, unidad]) => {
      const vacio = valor === null || valor === undefined || valor === "";
      const texto = vacio ? "—" : fwEscape(valor) + (unidad ? " " + fwEscape(unidad) : "");
      return `
        <div class="col-6 col-md-4 col-xl-3">
          <div class="fw-ficha-dato">
            <div class="fw-ficha-label">${fwEscape(label)}</div>
            <div class="fw-ficha-valor ${vacio ? "text-muted fw-normal" : ""}">${texto}</div>
          </div>
        </div>`;
    })
    .join("");

  wrap.hidden = false;
}

// ---------- colores de la unidad (asignación) ----------
// Los asignados salen primero en su orden; el orden en que se guardan es el
// que se ve. Se guarda en cuanto se marca/desmarca o se cambia el predeterminado.

function renderAsignacionColoresFotosWeb() {
  const cont = document.getElementById("fw_asig_colores");
  if (!cont) return;

  if (!fwColoresDisponible) {
    cont.innerHTML = '<span class="text-muted small">El catálogo de colores aún no está instalado en esta base.</span>';
    return;
  }
  if (!fwCatalogoColores.length) {
    cont.innerHTML =
      '<span class="text-muted small">No hay colores dados de alta. Agrégalos en Inventario &gt; Catálogos &gt; Colores de unidad.</span>';
    return;
  }

  const editable = cfgPuede("FOTOSWEB", "u");
  const porColor = new Map(fwColores.map((a) => [Number(a.idcolor), a]));
  const ordenados = [
    ...fwColores.map((a) => fwCatalogoColores.find((c) => Number(c.idcolor) === Number(a.idcolor))).filter(Boolean),
    ...fwCatalogoColores.filter((c) => !porColor.has(Number(c.idcolor))),
  ];

  cont.innerHTML = ordenados
    .map((c) => {
      const asignado = porColor.get(Number(c.idcolor)) || null;
      const pred = asignado && Number(asignado.es_predeterminado) === 1;
      const fotos = asignado ? Number(asignado.total_fotos) || 0 : 0;
      const hex = /^#[0-9A-Fa-f]{6}$/.test(c.codigo_hex || "") ? c.codigo_hex : "transparent";
      return `
        <div class="fw-asig-color ${asignado ? "marcado" : ""}" data-idcolor="${Number(c.idcolor)}" data-fotos="${fotos}" data-nombre="${fwEscape(c.nombre)}">
          <label>
            <input type="checkbox" class="form-check-input m-0 fw-asig-chk" ${asignado ? "checked" : ""} ${editable ? "" : "disabled"}>
            <span class="fw-color-muestra" style="background:${hex}"></span>${fwEscape(c.nombre)}
          </label>
          ${
            asignado
              ? `<button type="button" class="fw-asig-pred ${pred ? "activo" : ""}" ${editable && !pred ? "" : "disabled"}
                   title="${pred ? "Color predeterminado" : "Hacer predeterminado"}"><i class="${pred ? "ri-star-fill" : "ri-star-line"}"></i></button>`
              : ""
          }
        </div>`;
    })
    .join("");
}

function fwGuardarAsignacionColores(idPredeterminado) {
  const idinventario = document.getElementById("fw_inventarioid")?.value;
  const cont = document.getElementById("fw_asig_colores");
  if (!idinventario || !cont) return;

  const fd = new FormData();
  fd.append("inventarioid", idinventario);
  cont.querySelectorAll(".fw-asig-color").forEach((el) => {
    if (el.querySelector(".fw-asig-chk")?.checked) fd.append("colores[]", el.dataset.idcolor);
  });
  if (!idPredeterminado) {
    const actual = fwColores.find((c) => Number(c.es_predeterminado) === 1);
    idPredeterminado = actual ? actual.idcolor : "";
  }
  fd.append("color_predeterminado", idPredeterminado || "");

  fwPost("guardarColoresFotosWeb", fd)
    .then((res) => {
      if (res.status) fwToast(res.msg);
      else fwError(res.msg);
      fwRecargar();
    })
    .catch((err) => {
      console.error(err);
      fwError("No se pudieron guardar los colores");
      fwRecargar();
    });
}

function fwCambioAsignacionColor(chk) {
  const item = chk.closest(".fw-asig-color");
  const fotos = Number(item?.dataset.fotos) || 0;

  if (!chk.checked && fotos > 0) {
    Swal.fire({
      title: `¿Quitar ${item.dataset.nombre}?`,
      text: `Tiene ${fotos} foto(s). Se ocultarán del portal (no se borran) y regresan si lo vuelves a marcar.`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Sí, quitar",
      cancelButtonText: "Cancelar",
    }).then((r) => {
      if (r.isConfirmed) fwGuardarAsignacionColores();
      else chk.checked = true;
    });
    return;
  }
  fwGuardarAsignacionColores();
}

// ---------- selector de color ----------

function renderColoresFotosWeb() {
  const cont = document.getElementById("fw_colores");
  const vacio = document.getElementById("fw_colores_vacio");
  if (!cont) return;

  const chip = (id, nombre, hex, cuenta, extra) => {
    const activo = id === fwColorActual;
    const muestra = `<span class="fw-color-muestra" style="background:${/^#[0-9A-Fa-f]{6}$/.test(hex || "") ? hex : "transparent"}"></span>`;
    return `
      <button type="button" class="fw-color-chip ${activo ? "activo" : ""}" data-color="${id}">
        ${muestra}<span>${fwEscape(nombre)}</span>${extra || ""}
        <span class="fw-color-cuenta">${cuenta}/${MAX_IMAGENES_PORTAL_WEB}</span>
      </button>`;
  };

  let html = "";
  fwColores.forEach((c) => {
    const id = Number(c.idunidad_color);
    const pred = Number(c.es_predeterminado) === 1 ? ' <i class="ri-star-fill text-warning" title="Color predeterminado"></i>' : "";
    html += chip(id, c.nombre, c.codigo_hex, fwImagenesDe(id).length, pred);
  });
  cont.innerHTML = html;
  cont.classList.toggle("d-none", !fwColores.length);

  if (vacio) vacio.classList.toggle("d-none", fwColores.length > 0);
}

function fwSeleccionarColor(id) {
  fwColorActual = id;
  renderColoresFotosWeb();
  renderVistaFotosWeb();
}

// La imagen principal siempre es la del modelo; la galería es la seleccionada
function renderVistaFotosWeb() {
  const color = fwColorSel();
  const subGal = document.getElementById("fw_galeria_subtitulo");

  if (subGal) {
    subGal.textContent = color
      ? `Fotos de la unidad en color ${color.nombre}`
      : "Primero marca al menos un color de la unidad";
  }

  renderCaratulaFotosWeb(fwCaratulaGeneral);
  renderGaleriaFotosWeb(color ? fwImagenesDe(Number(color.idunidad_color)) : []);
}

// ---------- imagen principal (carátula) ----------

function renderCaratulaFotosWeb(ruta) {
  fwTieneCaratula = !!ruta;

  const box = document.getElementById("fw_caratula_box");
  const preview = document.getElementById("fw_caratula_preview");
  const vacia = document.getElementById("fw_caratula_vacia");
  const btnSubir = document.getElementById("fw_btn_subir_caratula");
  const btnSubirTxt = document.getElementById("fw_btn_subir_caratula_txt");
  const btnDel = document.getElementById("fw_btn_eliminar_caratula");

  if (preview) {
    preview.src = ruta ? buildRutaCaratulaPortalWeb(ruta) : "";
    preview.classList.toggle("d-none", !ruta);
  }
  if (vacia) vacia.classList.toggle("d-none", !!ruta);
  if (box) box.classList.toggle("tiene-imagen", !!ruta);
  if (btnSubirTxt) btnSubirTxt.textContent = ruta ? "Cambiar imagen" : "Subir imagen";
  if (btnSubir) btnSubir.classList.toggle("d-none", !cfgPuede("FOTOSWEB", ruta ? "u" : "w"));
  if (btnDel) btnDel.classList.toggle("d-none", !ruta || !cfgPuede("FOTOSWEB", "d"));

  if (ruta) fwMostrarAvisoSinRegistro(false);
}

function fwAbrirSelectorCaratula() {
  if (!cfgPuede("FOTOSWEB", fwTieneCaratula ? "u" : "w")) return;
  const input = document.getElementById("fw_input_caratula");
  if (input) {
    input.value = "";
    input.click();
  }
}

function fwSubirCaratula(archivo) {
  const idinventario = document.getElementById("fw_inventarioid")?.value;
  if (!idinventario || !archivo) return;

  const error = fwValidarArchivos([archivo]);
  if (error) {
    Swal.fire("Aviso", error, "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", idinventario);
  fd.append("imagen_caratula", archivo);

  fwCargando("Subiendo imagen principal...");
  fwPost("subirCaratulaPortalWeb", fd)
    .then((res) => {
      if (res.status) {
        fwCaratulaGeneral = res.imagen_caratula || "";
        renderCaratulaFotosWeb(fwCaratulaGeneral);
        fwToast(res.msg);
      } else {
        fwError(res.msg);
      }
    })
    .catch((err) => {
      console.error(err);
      fwError("No se pudo guardar la imagen principal");
    });
}

function fwQuitarCaratula() {
  const idinventario = document.getElementById("fw_inventarioid")?.value;
  if (!idinventario) return;


  Swal.fire({
    title: "¿Quitar imagen principal?",
    text: "La unidad se quedará sin portada en el portal.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Sí, quitar",
    cancelButtonText: "Cancelar",
    confirmButtonColor: "#d33",
  }).then((result) => {
    if (!result.isConfirmed) return;

    const fd = new FormData();
    fd.append("inventarioid", idinventario);

    fwPost("eliminarCaratulaPortalWeb", fd)
      .then((res) => {
        if (res.status) {
          fwCaratulaGeneral = "";
          renderCaratulaFotosWeb("");
          fwToast(res.msg);
        } else {
          fwError(res.msg);
        }
      })
      .catch((err) => {
        console.error(err);
        fwError("No se pudo quitar la imagen principal");
      });
  });
}

// ---------- galería ----------

function renderGaleriaFotosWeb(imagenes) {
  const cont = document.getElementById("fw_galeria");
  const contador = document.getElementById("fw_contador");
  const btnAgregar = document.getElementById("fw_btn_agregar_fotos");
  // Toda foto es de un color y no hay principal en la galería (la principal
  // es la carátula del modelo). Sin color seleccionado no se puede subir.
  const enColor = true;
  const hayColor = !!fwColorSel();

  fwTotalImagenes = imagenes.length;
  if (imagenes.length) fwMostrarAvisoSinRegistro(false);

  const puedeAgregar = hayColor && cfgPuede("FOTOSWEB", "w");
  const puedeActualizar = cfgPuede("FOTOSWEB", "u");
  const puedeEliminar = cfgPuede("FOTOSWEB", "d");
  const restantes = MAX_IMAGENES_PORTAL_WEB - fwTotalImagenes;

  if (contador) {
    contador.textContent = `${fwTotalImagenes} / ${MAX_IMAGENES_PORTAL_WEB}`;
    contador.classList.toggle("border-warning", restantes <= 0);
  }
  if (btnAgregar) {
    btnAgregar.classList.toggle("d-none", !puedeAgregar);
    btnAgregar.disabled = restantes <= 0;
    btnAgregar.title = restantes <= 0 ? "Ya tienes el máximo de fotos" : "";
  }
  if (!cont) return;

  if (!hayColor) {
    cont.innerHTML = `
      <div class="col-12">
        <div class="fw-vacio"><i class="ri-palette-line d-block mb-1"></i>Para subir fotos, primero marca arriba los colores de la unidad.</div>
      </div>`;
    return;
  }

  if (!imagenes.length && !puedeAgregar) {
    cont.innerHTML = `
      <div class="col-12">
        <div class="fw-vacio"><i class="ri-image-line d-block mb-1"></i>Sin fotos todavía.</div>
      </div>`;
    return;
  }

  let html = "";

  imagenes.forEach((img, i) => {
    const esPrincipal = !enColor && parseInt(img.es_principal, 10) === 1;
    const id = parseInt(img.idimagen, 10);
    const src = buildRutaCaratulaPortalWeb(img.ruta_archivo);

    let acciones = "";
    if (puedeActualizar && !enColor) {
      acciones += `
        <button type="button" class="fw-acc-principal ${esPrincipal ? "activa" : ""}" data-accion="principal" data-id="${id}"
          ${esPrincipal ? "disabled" : ""} title="${esPrincipal ? "Es la foto principal" : "Marcar como principal"}">
          <i class="${esPrincipal ? "ri-star-fill" : "ri-star-line"}"></i>Principal
        </button>`;
    }
    if (puedeActualizar) {
      acciones += `
        <button type="button" class="fw-acc-cambiar" data-accion="cambiar" data-id="${id}" title="Reemplazar esta foto">
          <i class="ri-image-edit-line"></i>Cambiar
        </button>`;
      if (fwColores.length > 1) {
        acciones += `
        <button type="button" class="fw-acc-color" data-accion="color" data-id="${id}" title="Pasar esta foto a otro color">
          <i class="ri-palette-line"></i>Color
        </button>`;
      }
    }
    if (puedeEliminar) {
      acciones += `
        <button type="button" class="fw-acc-eliminar" data-accion="eliminar" data-id="${id}" title="Eliminar esta foto">
          <i class="ri-delete-bin-line"></i>Eliminar
        </button>`;
    }

    html += `
      <div class="col-6 col-md-4 col-xl-3">
        <div class="fw-foto ${esPrincipal ? "es-principal" : ""}">
          <div class="fw-foto-img" data-accion="ver" data-id="${id}">
            <img src="${src}" alt="Foto ${i + 1}" loading="lazy">
            ${esPrincipal ? `<span class="fw-badge-principal"><i class="ri-star-fill"></i>Principal</span>` : ""}
            <span class="fw-num">${i + 1}</span>
          </div>
          ${acciones ? `<div class="fw-acciones">${acciones}</div>` : ""}
        </div>
      </div>`;
  });

  if (puedeAgregar && restantes > 0) {
    html += `
      <div class="col-6 col-md-4 col-xl-3">
        <button type="button" class="fw-agregar" data-accion="agregar">
          <i class="ri-add-line"></i>
          <span>Agregar foto</span>
          <small>${restantes === 1 ? "Queda 1 espacio" : `Quedan ${restantes} espacios`}</small>
        </button>
      </div>`;
  }

  cont.innerHTML = html;
}

function fwAbrirSelectorGaleria() {
  if (!cfgPuede("FOTOSWEB", "w")) return;
  if (fwTotalImagenes >= MAX_IMAGENES_PORTAL_WEB) {
    Swal.fire("Límite alcanzado", `Solo puedes tener máximo ${MAX_IMAGENES_PORTAL_WEB} fotos.`, "warning");
    return;
  }
  const input = document.getElementById("fw_input_galeria");
  if (input) {
    input.value = "";
    input.click();
  }
}

function fwSubirFotos(archivos) {
  const idinventario = document.getElementById("fw_inventarioid")?.value;
  if (!idinventario || !archivos.length) return;
  if (!fwColorSel()) {
    Swal.fire("Aviso", "Selecciona el color de las fotos", "warning");
    return;
  }

  const disponibles = MAX_IMAGENES_PORTAL_WEB - fwTotalImagenes;
  if (archivos.length > disponibles) {
    Swal.fire(
      "Límite alcanzado",
      `Solo puedes tener máximo ${MAX_IMAGENES_PORTAL_WEB} fotos. Puedes agregar ${disponibles} más.`,
      "warning",
    );
    return;
  }

  const error = fwValidarArchivos(archivos);
  if (error) {
    Swal.fire("Aviso", error, "warning");
    return;
  }

  const fd = new FormData();
  fd.append("inventarioid", idinventario);
  fd.append("idunidad_color", fwColorActual);
  archivos.forEach((f) => fd.append("imagenes[]", f));

  fwCargando(archivos.length === 1 ? "Subiendo foto..." : `Subiendo ${archivos.length} fotos...`);
  fwPost("subirImagenPortalWeb", fd)
    .then((res) => {
      if (res.status) {
        fwRecargar();
        fwToast(res.msg);
      } else {
        fwError(res.msg);
      }
    })
    .catch((err) => {
      console.error(err);
      fwError("No se pudieron subir las fotos");
    });
}

function fwAbrirSelectorReemplazo(id) {
  fwIdReemplazo = id;
  const input = document.getElementById("fw_input_reemplazo");
  if (input) {
    input.value = "";
    input.click();
  }
}

function fwReemplazarFoto(id, archivo) {
  if (!id || !archivo) return;

  const error = fwValidarArchivos([archivo]);
  if (error) {
    Swal.fire("Aviso", error, "warning");
    return;
  }

  const fd = new FormData();
  fd.append("idimagen", id);
  fd.append("imagen", archivo);

  fwCargando("Reemplazando foto...");
  fwPost("reemplazarImagenPortalWeb", fd)
    .then((res) => {
      if (res.status) {
        fwRecargar();
        fwToast(res.msg);
      } else {
        fwError(res.msg);
      }
    })
    .catch((err) => {
      console.error(err);
      fwError("No se pudo reemplazar la foto");
    });
}

function marcarPrincipalFotosWeb(id) {
  const fd = new FormData();
  fd.append("idimagen", id);

  fwPost("marcarImagenPrincipalPortalWeb", fd)
    .then((res) => {
      if (res.status) {
        fwRecargar();
        fwToast("Foto marcada como principal");
      } else {
        fwError(res.msg);
      }
    })
    .catch((err) => {
      console.error(err);
      fwError("No se pudo marcar la foto como principal");
    });
}

function eliminarFotoFotosWeb(id) {
  Swal.fire({
    title: "¿Eliminar foto?",
    text: "Esta foto se quitará del portal web.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Sí, eliminar",
    cancelButtonText: "Cancelar",
    confirmButtonColor: "#d33",
  }).then((result) => {
    if (!result.isConfirmed) return;

    const fd = new FormData();
    fd.append("idimagen", id);

    fwPost("deleteImagenPortalWeb", fd)
      .then((res) => {
        if (res.status) {
          fwRecargar();
          fwToast(res.msg);
        } else {
          fwError(res.msg);
        }
      })
      .catch((err) => {
        console.error(err);
        fwError("No se pudo eliminar la foto");
      });
  });
}

// Pasa una foto ya subida a otro color, sin volver a subirla
function fwMoverFotoColor(id) {
  const opciones = {};
  fwColores.forEach((c) => {
    const idc = Number(c.idunidad_color);
    if (idc !== fwColorActual) {
      opciones[idc] = `${c.nombre} (${fwImagenesDe(idc).length}/${MAX_IMAGENES_PORTAL_WEB})`;
    }
  });
  if (!Object.keys(opciones).length) return;

  Swal.fire({
    title: "Pasar foto al color…",
    input: "select",
    inputOptions: opciones,
    inputPlaceholder: "Selecciona el color",
    showCancelButton: true,
    confirmButtonText: "Mover",
    cancelButtonText: "Cancelar",
    inputValidator: (v) => {
      if (!v) return "Selecciona el color";
      if (fwImagenesDe(Number(v)).length >= MAX_IMAGENES_PORTAL_WEB) return `Ese color ya tiene ${MAX_IMAGENES_PORTAL_WEB} fotos`;
      return null;
    },
  }).then((result) => {
    if (!result.isConfirmed) return;

    const fd = new FormData();
    fd.append("idimagen", id);
    fd.append("idunidad_color", result.value);

    fwPost("moverImagenColorPortalWeb", fd)
      .then((res) => {
        if (res.status) {
          fwRecargar();
          fwToast(res.msg);
        } else {
          fwError(res.msg);
        }
      })
      .catch((err) => {
        console.error(err);
        fwError("No se pudo mover la foto");
      });
  });
}

// ---------- eventos ----------

(function initFotosWeb() {
  const box = document.getElementById("fw_caratula_box");
  if (box) {
    box.addEventListener("click", function () {
      if (fwTieneCaratula) {
        fwVerFoto(document.getElementById("fw_caratula_preview")?.src, "Imagen principal");
      } else {
        fwAbrirSelectorCaratula();
      }
    });
  }

  document.getElementById("fw_btn_subir_caratula")?.addEventListener("click", fwAbrirSelectorCaratula);
  document.getElementById("fw_btn_eliminar_caratula")?.addEventListener("click", fwQuitarCaratula);
  document.getElementById("fw_btn_agregar_fotos")?.addEventListener("click", fwAbrirSelectorGaleria);

  document.getElementById("fw_input_caratula")?.addEventListener("change", function () {
    if (this.files && this.files[0]) fwSubirCaratula(this.files[0]);
  });

  document.getElementById("fw_input_galeria")?.addEventListener("change", function () {
    fwSubirFotos(this.files ? Array.from(this.files) : []);
  });

  document.getElementById("fw_input_reemplazo")?.addEventListener("change", function () {
    if (this.files && this.files[0]) fwReemplazarFoto(fwIdReemplazo, this.files[0]);
    fwIdReemplazo = null;
  });

  const asig = document.getElementById("fw_asig_colores");
  if (asig) {
    asig.addEventListener("change", function (e) {
      if (e.target.classList.contains("fw-asig-chk")) fwCambioAsignacionColor(e.target);
    });
    asig.addEventListener("click", function (e) {
      const btn = e.target.closest(".fw-asig-pred");
      if (!btn || btn.disabled) return;
      fwGuardarAsignacionColores(btn.closest(".fw-asig-color").dataset.idcolor);
    });
  }

  document.getElementById("fw_colores")?.addEventListener("click", function (e) {
    const el = e.target.closest("[data-color]");
    if (!el) return;
    fwSeleccionarColor(el.dataset.color === "" ? null : Number(el.dataset.color));
  });

  const galeria = document.getElementById("fw_galeria");
  if (galeria) {
    galeria.addEventListener("click", function (e) {
      const el = e.target.closest("[data-accion]");
      if (!el || el.disabled) return;

      const id = parseInt(el.dataset.id, 10);

      switch (el.dataset.accion) {
        case "ver":
          fwVerFoto(el.querySelector("img")?.src, "Foto de galería");
          break;
        case "principal":
          marcarPrincipalFotosWeb(id);
          break;
        case "cambiar":
          fwAbrirSelectorReemplazo(id);
          break;
        case "eliminar":
          eliminarFotoFotosWeb(id);
          break;
        case "color":
          fwMoverFotoColor(id);
          break;
        case "agregar":
          fwAbrirSelectorGaleria();
          break;
      }
    });
  }

  // Limpieza al cerrar el modal de configuración
  const modal = document.getElementById("modalConfigInventario");
  if (modal) {
    modal.addEventListener("hidden.bs.modal", function () {
      fwModoActual = null;
      fwTotalImagenes = 0;
      fwIdReemplazo = null;
      fwColores = [];
      fwCatalogoColores = [];
      fwImagenesTodas = [];
      fwColorActual = null;
      fwCaratulaGeneral = "";
      const chips = document.getElementById("fw_colores");
      if (chips) chips.innerHTML = "";
      const asigCont = document.getElementById("fw_asig_colores");
      if (asigCont) asigCont.innerHTML = "";

      const li = document.getElementById("liTabFotosWeb");
      if (li) li.hidden = true;

      const hid = document.getElementById("fw_inventarioid");
      if (hid) hid.value = "";

      const contenido = document.getElementById("fw_contenido");
      if (contenido) contenido.hidden = true;

      fwMostrarAvisoSinRegistro(false);

      const galeria = document.getElementById("fw_galeria");
      if (galeria) galeria.innerHTML = "";

      renderFichaFotosWeb(null);
      renderCaratulaFotosWeb("");
    });
  }
})();


/* =====================================================================
   LISTADO: tipo con color e indicadores de arriba
===================================================================== */
const INV_TIPOS = { P: "Producto", S: "Servicio", K: "Kit", C: "Componente", H: "Herramienta", R: "Refacción", I: "Insumo" };
const INV_TIPO_CLASE = {
  Producto: "bg-success-subtle text-success",
  Componente: "bg-primary-subtle text-primary",
  "Refacción": "bg-warning-subtle text-warning",
  Herramienta: "bg-info-subtle text-info",
  Kit: "bg-secondary-subtle text-secondary",
  Servicio: "bg-dark-subtle text-body",
  Insumo: "bg-dark-subtle text-body",
};

function invEsc(t) {
  return String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

function invTipoBadge(label) {
  if (!label) return '<span class="text-muted">—</span>';
  return `<span class="badge ${INV_TIPO_CLASE[label] || "bg-light text-body"} fs-12">${invEsc(label)}</span>`;
}

function cargarResumenInventario() {
  if (!document.getElementById("invKpis")) return;
  fetch(base_url + "/Inv_inventario/getResumenInventario")
    .then((r) => r.json())
    .then((d) => {
      const fmt = (n) => (parseInt(n, 10) || 0).toLocaleString("es-MX");
      const tipos = (d && d.tipos) || {};
      document.querySelectorAll("#invKpis [data-kpi]").forEach((el) => {
        const k = el.dataset.kpi;
        el.textContent = fmt(k === "total" ? d.total : k === "inactivos" ? d.inactivos : tipos[k]);
      });
      marcarKpiActivo();
    })
    .catch(() => {});
}

// Resalta la tarjeta que corresponde a los filtros actuales
function marcarKpiActivo() {
  const tipo = document.getElementById("filtroTipoInventario")?.value || "";
  const estado = document.getElementById("filtroEstadoInventario")?.value || "";
  document.querySelectorAll("#invKpis .inv-kpi").forEach((card) => {
    const coincide =
      (tipo || estado) && card.dataset.filtroTipo === tipo && card.dataset.filtroEstado === estado;
    card.classList.toggle("inv-kpi-activo", !!coincide);
  });
}
