<?php
class Inv_inventario extends Controllers
{
	use ApiResponser;

	protected $inventarioService;

	public function __construct()
	{
		parent::__construct();
		if (session_status() === PHP_SESSION_NONE) {
		    session_start();
		}

		if (empty($_SESSION['login'])) {
			header('Location: ' . base_url() . '/login');
			die();
		}
		getPermisos(MIINVENTARIO);

		$this->inventarioService = new Inv_inventarioService;

		$this->inventarioService->model = $this->model;
	}

	public function Inv_inventario()
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			header("Location:" . base_url() . '/dashboard');
			die();
		}

		$data['page_tag'] = "Inventario";
		$data['page_title'] = "Inventario";
		$data['page_name'] = "inventario";
		$data['page_functions_js'] = "functions_inv_inventario.js";
		$this->views->getView($this, "inv_inventario", $data);
	}


	public function setInventario()
	{
		if ($_POST) {

			// =========================
			// VALIDACIÓN BÁSICA
			// =========================
			if (
				empty($_POST['cve_articulo']) ||
				empty($_POST['descripcion']) ||
				empty($_POST['tipo_elemento']) ||
				empty($_POST['tipo_elemento'])
			) {
				$arrResponse = [
					'status' => false,
					'msg' => 'Datos obligatorios incompletos'
				];
				echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
				die();
			}

			// =========================
			// LIMPIEZA DE DATOS
			// =========================
			$idinventario     = intval($_POST['idinventario'] ?? 0);
			$cve_articulo     = strClean($_POST['cve_articulo']);
			$descripcion      = strClean($_POST['descripcion']);
			$notas      	  = strClean($_POST['notas']);
			$tipo_elemento    = strtoupper(strClean($_POST['tipo_elemento'])); // P C H R I (S y K tienen su propio formulario)

			// Los productos (P = unidades) los da de alta Ingeniería: aquí no se crean ni se
			// convierte otro artículo en producto. Solo se permite EDITAR un producto que ya existe.
			$tiposAlta = ['C', 'H', 'R', 'I', 'S', 'K'];
			$idPrevio  = intval($_POST['idinventario'] ?? 0);
			if ($tipo_elemento === 'P') {
				$previo = $idPrevio > 0 ? $this->model->selectInventario($idPrevio) : null;
				if (empty($previo) || ($previo['tipo_elemento'] ?? '') !== 'P') {
					echo json_encode([
						'status' => false,
						'msg' => 'Los productos los da de alta Ingeniería. Aquí solo puedes registrar componentes, herramientas, refacciones e insumos.'
					], JSON_UNESCAPED_UNICODE);
					die();
				}
			} elseif (!in_array($tipo_elemento, $tiposAlta, true)) {
				echo json_encode(['status' => false, 'msg' => 'Tipo de elemento no válido'], JSON_UNESCAPED_UNICODE);
				die();
			}
			$unidad_entrada   = strClean($_POST['unidad_entrada'] ?? '');
			$unidad_salida    = strClean($_POST['unidad_salida'] ?? '');
			$unidad_empaque   = (string) floatval($_POST['unidad_empaque'] ?? 0); // opcional: vacío = 0 (columna DECIMAL NOT NULL)
			$ultimo_costo     = floatval($_POST['ultimo_costo'] ?? 0);
			$ubicacion     	  = strClean($_POST['ubicacion']);
			$factor_unidades  = (isset($_POST['factor_unidades']) && trim((string) $_POST['factor_unidades']) !== '') ? floatval($_POST['factor_unidades']) : 1; // opcional: vacío = 1
			$tiempo_surtido   = intval($_POST['tiempo_surtido'] ?? 0);
			$serie            = strClean($_POST['serie'] ?? 'N');
			$lote             = strClean($_POST['lote'] ?? 'N');
			$pedimiento       = strClean($_POST['pedimiento'] ?? 'N');
			$peso             = floatval($_POST['peso'] ?? 0);
			$volumen          = floatval($_POST['volumen'] ?? 0);
			$clave_alterna    = strClean($_POST['clave_alterna'] ?? '');
			$tipo_asignacion  = strClean($_POST['tipo_asignacion'] ?? '');
			$almacenid        = intval($_POST['almacenid'] ?? 0);
			$cantidadInicial  = floatval($_POST['cantidad_inicial'] ?? 0);
			$costoUnitario    = floatval($_POST['costo'] ?? 0);
			$precioUnitario   = floatval($_POST['precio'] ?? 0);
			$idimpuesto       = intval($_POST['idimpuesto'] ?? 1);
			$idmarca = !empty($_POST['idmarca'])
				? intval($_POST['idmarca'])
				: null;

			// =========================
			// INSERT / UPDATE
			// =========================
			if ($idinventario == 0) {

				if ($_SESSION['permisosMod']['w']) {

					$request = $this->model->insertInventario(
						$cve_articulo,
						$descripcion,
						$notas,
						$unidad_entrada,
						$unidad_salida,
						$unidad_empaque,
						$ultimo_costo,
						$ubicacion,
						$idmarca,
						$tipo_elemento,
						$factor_unidades,
						$tiempo_surtido,
						$peso,
						$volumen,
						$serie,
						$lote,
						$pedimiento
					);
					$option = 1;

					if ($request === "exist") {
						echo json_encode([
							'status' => false,
							'msg' => 'La clave del artículo ya existe con ese tipo de elemento'
						], JSON_UNESCAPED_UNICODE);
						die();
					}

					// =========================
					// INSERTAR IMPUESTO
					// =========================

					if (is_numeric($request) && $request > 0) {
						$this->model->insertInventarioImpuestoform($request, $idimpuesto, 2);
					}


					// =========================
					// INSERTAR CLAVE ALTERNA
					// =========================
					if (
						$request > 0 &&                      // ID del inventario
						!empty($clave_alterna) &&
						!empty($tipo_asignacion)
					) {
						$this->model->insertClaveAlterna(
							$request,            // inventarioid
							$clave_alterna,
							$tipo_asignacion
						);
					}
				}
			} else {

				if ($_SESSION['permisosMod']['u']) {

					$estado = 2;

					$request = $this->model->updateInventario(
						$idinventario,
						$cve_articulo,
						$descripcion,
						$notas,
						$unidad_entrada,
						$unidad_salida,
						$unidad_empaque,
						$ultimo_costo,
						$ubicacion,
						$idmarca,
						$tipo_elemento,
						$factor_unidades,
						$tiempo_surtido,
						$peso,
						$volumen,
						$serie,
						$lote,
						$pedimiento,
						$estado
					);

					// AQUI VA
					if ($request && !empty($clave_alterna) && !empty($tipo_asignacion)) {

						$this->model->upsertClaveAlterna(
							$idinventario,
							$clave_alterna,
							$tipo_asignacion
						);
					}

					$option = 2;
				}
			}

			// =========================
			// IMÁGENES
			// =========================
			$idFinal = ($option == 1) ? $request : $idinventario;

			if ($idFinal > 0) {

				if (!empty($_FILES['imagenes']['name'][0])) {

					$ruta = __DIR__ . "/../Assets/uploads/inventario_imagenes/";

					// if (!file_exists($ruta)) {
					// 	mkdir($ruta, 0777, true);
					// }

					// [DevSecOps] Permisos 0750: Solo el owner (www-data) y el grupo pueden leer/escribir.
					if (!is_dir($ruta) && !mkdir($ruta, 0750, true) && !is_dir($ruta)) {
						// Falla silenciosa o manejo de error a nivel de OS si no se puede crear el directorio
						return;
					}

					$clave = preg_replace('/[^A-Za-z0-9_\-]/', '', $cve_articulo);

					foreach ($_FILES['imagenes']['tmp_name'] as $key => $tmp) {

						if ($_FILES['imagenes']['error'][$key] === 0) {

							$ext = pathinfo($_FILES['imagenes']['name'][$key], PATHINFO_EXTENSION);
							$fecha = date("Ymd_His") . "_" . substr(microtime(), 2, 3);
							$nombre = $clave . "_" . $fecha . "." . $ext;

							$destino = $ruta . $nombre;

							if (move_uploaded_file($tmp, $destino)) {

								// CAMBIO IMPORTANTE
								$this->model->insertImagenInventario($idFinal, $nombre);
							} else {
								error_log("❌ Error al mover archivo: " . $tmp);
							}
						}
					}
				}
			}


			// =========================
			// INICIALIZAR MULTIALMACÉN CON EXISTENCIA INICIAL
			// =========================
			if (
				$request > 0 &&
				$option == 1 && // SOLO ALTA NUEVA
				in_array($tipo_elemento, ['C', 'H', 'R', 'I']) &&
				$almacenid > 0 &&
				$cantidadInicial > 0 &&
				$costoUnitario > 0
			) {
				require_once 'Models/Inv_movimientosinventarioModel.php';

				$movModel = new Inv_movimientosinventarioModel();

				$movModel->insertMovimiento(
					(int)$request,          // inventarioid
					(int)$almacenid,        // almacenid
					1,                      // concepmovid = INVENTARIO INICIAL
					'Inventario inicial',
					(float)$cantidadInicial,
					(float)$costoUnitario
				);
			}



			// =========================
			// RESPUESTA
			// =========================
			if ($request === "exist") {

				$arrResponse = [
					'status' => false,
					'msg' => 'La clave del artículo ya existe con ese tipo de elemento'
				];
			} elseif (
				($option == 1 && is_numeric($request) && $request > 0) ||  // INSERT
				($option == 2 && $request)                                 // UPDATE
			) {

				$arrResponse = [
					'status' => true,
					'msg' => ($option == 1)
						? 'Inventario registrado correctamente'
						: 'Inventario actualizado correctamente',
					'tipo' => $tipo_elemento,
					'id'   => ($option == 1) ? $request : $idinventario
				];
			} else {

				$arrResponse = [
					'status' => false,
					'msg' => 'No fue posible guardar la información'
				];
			}

			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}
		die();
	}


	/**
	 * Listado principal paginado del lado del servidor (DataTables serverSide).
	 * Antes se mandaban TODOS los registros (13k+) con su HTML de botones y el
	 * navegador los pintaba; ahora solo viaja la pagina visible.
	 */
	public function getInventarios()
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			die();
		}

		$req = $_POST + $_GET;

		$tiposMap = [
			'P' => 'Producto',
			'S' => 'Servicio',
			'K' => 'Kit',
			'C' => 'Componente',
			'H' => 'Herramienta',
			'R' => 'Refacción',
			'I' => 'Insumo',
		];

		// --- Busqueda general ---
		$search = trim((string)($req['search']['value'] ?? ''));
		$search = mb_substr($search, 0, 100);

		// Si el texto buscado coincide con el nombre de un tipo (ej. "kit", "refac")
		// tambien se incluyen los registros de ese tipo, como hacia el buscador anterior.
		$tiposBusqueda = [];
		if ($search !== '') {
			$needle = mb_strtolower($search);
			foreach ($tiposMap as $code => $label) {
				if (mb_strpos(mb_strtolower($label), $needle) !== false) {
					$tiposBusqueda[] = $code;
				}
			}
		}

		// --- Filtros de la caja "Filtros" ---
		$tipo = (string)($req['filtro_tipo'] ?? '');
		if (!isset($tiposMap[$tipo])) {
			$code = array_search($tipo, $tiposMap, true);
			$tipo = ($code !== false) ? $code : '';
		}

		$estado = mb_strtolower((string)($req['filtro_estado'] ?? ''));
		if (!in_array($estado, ['activo', 'inactivo'], true)) {
			$estado = '';
		}

		// --- Orden (lista blanca por indice de columna) ---
		$columnas = [0 => 'cve_articulo', 1 => 'descripcion', 2 => 'tipo_elemento', 3 => 'estado'];
		if (isset($req['order'][0]['column'])) {
			$orderIdx = (int)$req['order'][0]['column'];
			$orderCol = $columnas[$orderIdx] ?? 'cve_articulo';
			$orderDir = (strtolower($req['order'][0]['dir'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
		} else {
			// Sin orden elegido por el usuario: lo último que se dio de alta primero
			$orderCol = 'idinventario';
			$orderDir = 'DESC';
		}

		$result = $this->model->selectInventariosPaginado([
			'start'          => (int)($req['start'] ?? 0),
			'length'         => (int)($req['length'] ?? 10),
			'search'         => $search,
			'tipos_busqueda' => $tiposBusqueda,
			'tipo'           => $tipo,
			'estado'         => $estado,
			'order_col'      => $orderCol,
			'order_dir'      => $orderDir,
		]);

		$puedeEditar = !empty($_SESSION['permisosMod']['u']);
		$tiposConfigurables = $this->tiposConfigurablesCfg();
		$arrData = $result['data'];

		foreach ($arrData as $i => $row) {
			$id      = (int)$row['idinventario'];
			$tipoRaw = $row['tipo_elemento'];

			$arrData[$i]['cve_articulo'] = htmlspecialchars((string)$row['cve_articulo'], ENT_QUOTES, 'UTF-8');
			$arrData[$i]['descripcion']  = htmlspecialchars((string)$row['descripcion'], ENT_QUOTES, 'UTF-8');

			$arrData[$i]['estado'] = ($row['estado'] == 2)
				? '<span class="badge bg-success-subtle text-success"><i class="ri-checkbox-blank-circle-fill fs-8 align-middle me-1"></i>Activo</span>'
				: '<span class="badge bg-danger-subtle text-danger"><i class="ri-checkbox-blank-circle-fill fs-8 align-middle me-1"></i>Inactivo</span>';

			$arrData[$i]['tipo_elemento'] = $tiposMap[$tipoRaw] ?? $tipoRaw;

			$btnView = '<button class="btn btn-sm btn-icon btn-soft-info" title="Ver detalle" onClick="fntViewInventario(' . $id . ')"><i class="ri-eye-fill"></i></button>';

			$btnEdit = $puedeEditar
				? '<button class="btn btn-sm btn-icon btn-soft-warning" title="Editar" onClick="fntEditInventario(' . $id . ')"><i class="ri-pencil-fill"></i></button>'
				: '';

			$btnConfig = in_array($tipoRaw, $tiposConfigurables, true)
				? '<button class="btn btn-sm btn-icon btn-soft-primary" title="Configurar" onClick="fntConfigInventario(' . $id . ')"><i class="ri-settings-3-fill"></i></button>'
				: '';

			$arrData[$i]['options'] = '<div class="d-flex justify-content-center gap-1">' . $btnView . $btnEdit . $btnConfig . '</div>';
		}

		echo json_encode([
			'draw'            => (int)($req['draw'] ?? 0),
			'recordsTotal'    => $result['recordsTotal'],
			'recordsFiltered' => $result['recordsFiltered'],
			'data'            => $arrData,
		], JSON_UNESCAPED_UNICODE);
		die();
	}



	/**
	 * Indicadores del listado (tarjetas de arriba): total por tipo e inactivos.
	 */
	public function getResumenInventario()
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			die();
		}
		echo json_encode($this->model->selectResumenInventario(), JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getInventario($idinventario)
	{
		if ($_SESSION['permisosMod']['r']) {

			$intidalmacen = intval($idinventario);

			if ($intidalmacen > 0) {

				$arrData = $this->model->selectInventario($intidalmacen);

				if (empty($arrData)) {

					$arrResponse = [
						'status' => false,
						'msg' => 'Datos no encontrados.'
					];
				} else {

					$principal = $arrData;

					// TRAER IMÁGENES
					$imagenes = $this->model->selectImagenesInventario($intidalmacen);
					$principal['imagenes'] = $imagenes;

					$arrResponse = [
						'status' => true,
						'data' => $principal
					];
				}

				echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
			}
		}
		die();
	}


	public function delInventario()
	{
		if ($_POST) {
			if ($_SESSION['permisosMod']['d']) {
				$intidalmacen = intval($_POST['idinventario']);
				$requestDelete = $this->model->deleteInventario($intidalmacen);
				if ($requestDelete) {
					$arrResponse = array('status' => true, 'msg' => 'El registro fue eliminado satisfactoriamente.');
				} else {
					$arrResponse = array('status' => false, 'msg' => 'Error al eliminar el usuario.');
				}
				echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
			}
		}
		die();
	}

	public function deleteImagen()
{
    header('Content-Type: application/json; charset=utf-8');

    try {

        $id = intval($_POST['idfotoinventario'] ?? 0);

        if ($id <= 0) {
            echo json_encode([
                'status' => false,
                'msg' => 'ID de imagen inválido'
            ]);
            die();
        }

        // ==========================================
        // BUSCAR IMAGEN
        // ==========================================

        $imagen = $this->model->selectImagenInventario($id);

        if (!$imagen) {

            echo json_encode([
                'status' => false,
                'msg' => 'No se encontró la imagen'
            ]);
            die();
        }

        $nombreArchivo = $imagen['foto'];

        // ==========================================
        // RUTA FÍSICA DE LA IMAGEN
        // ==========================================

        $ruta = $_SERVER['DOCUMENT_ROOT']
              . "/mrp-ldr/Assets/uploads/inventario_imagenes/"
              . $nombreArchivo;

        // ==========================================
        // ELIMINAR ARCHIVO FÍSICO
        // ==========================================

        if (file_exists($ruta)) {

            if (!unlink($ruta)) {

                echo json_encode([
                    'status' => false,
                    'msg' => 'No se pudo eliminar el archivo físico'
                ]);
                die();
            }
        }

        // ==========================================
        // ELIMINAR REGISTRO BD
        // ==========================================

        $eliminado = $this->model->deleteImagenInventario($id);

        if (!$eliminado) {

            echo json_encode([
                'status' => false,
                'msg' => 'No se pudo eliminar el registro de la base de datos'
            ]);
            die();
        }

        // ==========================================
        // RESPUESTA
        // ==========================================

        echo json_encode([
            'status' => true,
            'msg' => 'Imagen eliminada correctamente'
        ]);

    } catch (Throwable $e) {

        http_response_code(500);

        echo json_encode([
            'status' => false,
            'msg' => $e->getMessage(),
            'line' => $e->getLine()
        ]);
    }

    die();
}

	public function buscarProductoKit()
	{
		// Blindaje total para AJAX
		ob_start();

		if (!isset($_SESSION['permisosMod']['r']) || !$_SESSION['permisosMod']['r']) {
			ob_clean();
			header('Content-Type: application/json');
			echo json_encode([]);
			exit;
		}

		$term = strClean($_GET['term'] ?? '');

		// SIEMPRE llamar al MODELO
		$arrData = $this->model->buscarProductoKit($term);

		ob_clean();
		header('Content-Type: application/json');
		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		exit;
	}




	public function getSelectInventarios($idprecio)
	{
		$htmlOptions = '<option value="">--Seleccione--</option>';
		$arrData = $this->model->selectOptionAlmacenes($idprecio);
		if (count($arrData) > 0) {
			for ($i = 0; $i < count($arrData); $i++) {
				if ($arrData[$i]['estado'] == 2) {
					$htmlOptions .= '<option value="' . $arrData[$i]['idinventario'] . '">' . $arrData[$i]['cve_articulo'] . '</option>';
				}
			}
		}
		echo $htmlOptions;
		die();
	}


	public function setKitDetalle()
	{
		if ($_POST) {

			$kitid = intval($_POST['kitid'] ?? 0);
			$componentes = $_POST['componentes'] ?? [];

			if ($kitid <= 0 || empty($componentes)) {
				echo json_encode([
					'status' => false,
					'msg' => 'Datos del kit incompletos'
				]);
				die();
			}

			foreach ($componentes as $item) {

				$productoId = intval($item['idinventario'] ?? 0);
				$cantidad   = floatval($item['cantidad'] ?? 0);
				$porcentaje = floatval($item['porcentaje'] ?? 0);

				if ($productoId <= 0 || $cantidad <= 0) {
					continue; // saltar inválidos
				}

				$this->model->insertKitDetalle(
					$kitid,
					$productoId,
					$cantidad,
					$porcentaje
				);
			}

			echo json_encode([
				'status' => true,
				'msg' => 'Componentes del kit guardados correctamente'
			]);
		}
		die();
	}

	public function setKitConfig()
	{
		if ($_POST) {

			$inventarioid = intval($_POST['inventarioid'] ?? 0);
			$kitid = intval($_POST['kitid'] ?? 0);
			$precio = floatval($_POST['precio'] ?? 0);
			$descripcion = strClean($_POST['descripcion'] ?? '');
			$componentes = $_POST['componentes'] ?? [];

			if ($inventarioid <= 0 || empty($componentes)) {
				echo json_encode([
					'status' => false,
					'msg' => 'Datos del kit incompletos'
				]);
				die();
			}

			// BUSCAR SI YA EXISTE CONFIG
			$existing = $this->model->selectKitConfigByInventario($inventarioid);

			if (!empty($existing)) {

				// YA EXISTE → USAR ESE ID
				$kitid = $existing['idkitconfig'];

				$this->model->updateKitConfig($kitid, $precio, $descripcion);
			} else {

				// NO EXISTE → CREAR NUEVO
				$kitid = $this->model->insertKitConfig(
					$inventarioid,
					$precio,
					$descripcion
				);
			}

			$ids = [];

			foreach ($componentes as $item) {
				$ids[] = intval($item['idinventario']);
			}

			$this->model->deleteKitDetalleExcepto($kitid, $ids);

			// INSERTAR NUEVO DETALLE
			foreach ($componentes as $item) {

				$productoId = intval($item['idinventario'] ?? 0);
				$cantidad   = floatval($item['cantidad'] ?? 0);
				$porcentaje = floatval($item['porcentaje'] ?? 0);

				if ($productoId <= 0 || $cantidad <= 0) continue;

				$this->model->insertKitDetalle(
					$kitid,
					$productoId,
					$cantidad,
					$porcentaje
				);
			}

			echo json_encode([
				'status' => true,
				'msg' => 'Kit actualizado correctamente'
			]);
		}
		die();
	}

	public function getKitCompleto($idinventario)
	{
		if ($_SESSION['permisosMod']['r']) {

			$data = $this->model->selectKitCompleto((int)$idinventario);

			if (empty($data)) {
				echo json_encode([
					"status" => false,
					"msg" => "Kit sin configuración"
				]);
				die();
			}

			echo json_encode([
				"status" => true,
				"data" => $data
			], JSON_UNESCAPED_UNICODE);
		}
		die();
	}

	//----------------------------------------------------------------------IMPUESTOS
	public function getSelectImpuestos()
	{
		$data = $this->model->selectImpuestosCfg();

		$html = '<option value="">Seleccione impuesto</option>';

		foreach ($data as $row) {
			$selected = ($row['idimpuesto'] == 1) ? 'selected' : '';

			$html .= '<option value="' . $row['idimpuesto'] . '" ' . $selected . '>'
				. $row['descripcion'] .
				'</option>';
		}

		echo $html;
		die();
	}

	//----------------------------------------------------------------------MARCAS
	public function getSelectMarcas()
	{
		$data = $this->model->selectMarcas();

		$html = '<option value="">Seleccione una marca</option>';

		foreach ($data as $row) {

			$html .= '<option value="' . $row['id'] . '" ' . $selected . '>'
				. $row['nombre'] .
				'</option>';
		}

		echo $html;
		die();
	}

	//----------------------------------------------------------------------MONEDAS
	public function getSelectMonedas()
	{
		$html = '<option value="">--Seleccione--</option>';
		$arrData = $this->model->selectMonedas();

		foreach ($arrData as $row) {
			if ($row['estado'] == 2) {
				$html .= '<option value="' . $row['idmoneda'] . '">' . $row['descripcion'] . '</option>';
			}
		}

		echo $html;
		die();
	}

	public function getSelectLineas()
	{
		$html = '<option value="">--Seleccione--</option>';
		$arrData = $this->model->selectLineas();

		foreach ($arrData as $row) {
			if ($row['estado'] == 2) {
				$html .= '<option value="' . $row['idlinea'] . '">' . $row['descripcion'] . '</option>';
			}
		}

		echo $html;
		die();
	}

	//---------------------------------------------------------------------- PERMISOS CONFIGURACIÓN DE PRODUCTO
	// Cada pestaña del modal "Configuración de productos" tiene su propio módulo
	// de permisos (MICFG_* en Config.php): r = ver pestaña, w = crear,
	// u = actualizar, d = eliminar.
	private function exigirPermisoCfg(int $modulo, string $accion): void
	{
		if (!hasPermissions($modulo, $accion)) {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['status' => false, 'msg' => 'No tienes permiso para realizar esta acción'], JSON_UNESCAPED_UNICODE);
			die();
		}
	}

	private function puedeVerConfigProducto(): bool
	{
		$modulos = [MICFG_MONEDA, MICFG_PRECIO, MICFG_FISCAL, MICFG_IMPUESTO, MICFG_LINEA, MICFG_UBICACIONES, MICFG_PROVEEDORES, MICFG_CANTIDADES, MICFG_PORTALWEB, MICFG_VINES, MICFG_FOTOSWEB];
		foreach ($modulos as $modulo) {
			if (hasPermissions($modulo, 'r')) {
				return true;
			}
		}
		return false;
	}

	// Tipos de elemento en los que el rol tiene al menos una pestaña visible del
	// modal "Configuración de productos". Portal Web solo aplica a P/R y VINes
	// solo a P/R, Fotos portal y VINes solo a P; así un rol que solo tiene
	// Fotos portal (p. ej. Marketing) no ve el
	// engrane en Componentes/Herramientas/Kits, donde el modal le saldría vacío.
	private function tiposConfigurablesCfg(): array
	{
		$todos = ['P', 'C', 'H', 'K', 'R', 'I'];
		$generales = [MICFG_MONEDA, MICFG_PRECIO, MICFG_FISCAL, MICFG_IMPUESTO, MICFG_LINEA, MICFG_UBICACIONES, MICFG_PROVEEDORES, MICFG_CANTIDADES];
		foreach ($generales as $modulo) {
			if (hasPermissions($modulo, 'r')) {
				return $todos;
			}
		}

		$tipos = [];
		if (hasPermissions(MICFG_PORTALWEB, 'r')) {
			$tipos[] = 'P';
			$tipos[] = 'R';
		}
		if (hasPermissions(MICFG_FOTOSWEB, 'r')) {
			$tipos[] = 'P'; // Fotos portal: solo Productos (unidades)
		}
		if (hasPermissions(MICFG_VINES, 'r')) {
			$tipos[] = 'P';
		}
		return array_values(array_unique($tipos));
	}

	//----------------------------------------------------------------------MONEDAS INVENTARIO
	public function setMoneda()
	{
		$this->exigirPermisoCfg(MICFG_MONEDA, 'w');

		if ($_POST) {

			if (empty($_POST['inventarioid']) || empty($_POST['idmoneda'])) {
				echo json_encode(['status' => false, 'msg' => 'Datos obligatorios']);
				die();
			}

			$inventarioid = intval($_POST['inventarioid']);
			$idmoneda = intval($_POST['idmoneda']);
			$tipo_cambio = $_POST['tipo_cambio'] ?? null;
			$estado = 2;
			$fecha = date('Y-m-d H:i:s');

			$request = $this->model->insertInventarioMoneda(
				$inventarioid,
				$idmoneda,
				$tipo_cambio,
				$fecha,
				$estado
			);

			if (is_numeric($request) && $request > 0) {
				$arrResponse = ['status' => true, 'msg' => 'Moneda asignada correctamente'];
			} else {
				$arrResponse = ['status' => false, 'msg' => 'Error al guardar moneda'];
			}

			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}

		die();
	}
	//MONEDAS ASIGNADAS
	public function getMonedasAsignadas($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_MONEDA, 'r');
		$monedas = $this->model->getMonedasAsignadas($idinventario);

		echo json_encode([
			'status' => true,
			'data' => $monedas
		], JSON_UNESCAPED_UNICODE);

		die();
	}

	//---------------------------------------------------------------------- PRECIOS
	// GUARDAR PRECIO
	public function setPrecioInventario()
	{
		$this->exigirPermisoCfg(MICFG_PRECIO, 'w');

		if ($_POST) {

			if (empty($_POST['inventarioid']) || empty($_POST['idprecio']) || empty($_POST['precio'])) {
				echo json_encode(['status' => false, 'msg' => 'Datos obligatorios']);
				die();
			}

			$inventarioid = intval($_POST['inventarioid']);
			$idprecio = intval($_POST['idprecio']);
			$precio = floatval($_POST['precio']);
			$fecha = date('Y-m-d H:i:s');
			$estado = 2;
			// Año modelo del precio (opcional)
			$txtAnio = trim((string) ($_POST['anio_precio'] ?? ''));
			$anio = null;
			if ($txtAnio !== '') {
				if (!preg_match('/^\d{4}$/', $txtAnio) || (int) $txtAnio < 2000 || (int) $txtAnio > 2100) {
					echo json_encode(['status' => false, 'msg' => 'El año modelo debe ser de 4 dígitos (por ejemplo 2027)'], JSON_UNESCAPED_UNICODE);
					die();
				}
				$anio = (int) $txtAnio;
			}

			$request = $this->model->insertInventarioPrecio(
				$inventarioid,
				$idprecio,
				$precio,
				$fecha,
				$estado,
				$anio
			);

			if ($request === 'exist') {
				$msgExiste = $this->model->esUnidadPrecio($inventarioid)
					? 'Ese precio ya está asignado al producto para ese año modelo. Usa el botón Editar en la tabla para modificarlo.'
					: 'Ese precio ya está asignado al producto. Usa el botón Editar en la tabla para modificarlo.';
				$arrResponse = ['status' => false, 'msg' => $msgExiste];
			} else if (is_numeric($request) && $request > 0) {
				if ($this->model->esListaPrecioDealer($idprecio)) {
					// El portal toma el Precio Dealer del año más reciente
					$this->sincronizarPrecioDealerPortal($inventarioid, $this->model->getPrecioDealerAuto($inventarioid));
				}
				$arrResponse = ['status' => true, 'msg' => 'Precio asignado correctamente'];
			} else {
				$arrResponse = ['status' => false, 'msg' => 'Error al guardar precio'];
			}

			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}

		die();
	}
	// EDITAR PRECIO ASIGNADO
	public function updatePrecioInventario()
	{
		$this->exigirPermisoCfg(MICFG_PRECIO, 'w');

		if ($_POST) {
			$id_inv_precio = intval($_POST['id_inv_precio'] ?? 0);
			$inventarioid  = intval($_POST['inventarioid'] ?? 0);
			$precio        = floatval($_POST['precio'] ?? 0);

			if ($id_inv_precio <= 0 || $inventarioid <= 0) {
				echo json_encode(['status' => false, 'msg' => 'Datos obligatorios'], JSON_UNESCAPED_UNICODE);
				die();
			}
			if ($precio <= 0) {
				echo json_encode(['status' => false, 'msg' => 'Ingrese un precio válido'], JSON_UNESCAPED_UNICODE);
				die();
			}
			// Año modelo del precio (opcional; vacío = sin año)
			$txtAnio = trim((string) ($_POST['anio_precio'] ?? ''));
			$anio = null;
			if ($txtAnio !== '') {
				if (!preg_match('/^\d{4}$/', $txtAnio) || (int) $txtAnio < 2000 || (int) $txtAnio > 2100) {
					echo json_encode(['status' => false, 'msg' => 'El año modelo debe ser de 4 dígitos (por ejemplo 2027)'], JSON_UNESCAPED_UNICODE);
					die();
				}
				$anio = (int) $txtAnio;
			}

			$request = $this->model->updateInventarioPrecio($id_inv_precio, $inventarioid, $precio, $anio);
			if ($request === 'exist') {
				echo json_encode(['status' => false, 'msg' => 'Ya existe otro precio de esa lista con ese año modelo para este producto.'], JSON_UNESCAPED_UNICODE);
				die();
			}

			if ($request) {
				$asignado = $this->model->selectPrecioAsignado($id_inv_precio, $inventarioid);
				if (!empty($asignado) && trim((string) $asignado['cve_precio']) === Inv_inventarioModel::CVE_PRECIO_DEALER) {
					// El portal toma el Precio Dealer del año más reciente
					$this->sincronizarPrecioDealerPortal($inventarioid, $this->model->getPrecioDealerAuto($inventarioid));
				}
			}

			$arrResponse = $request
				? ['status' => true, 'msg' => 'Precio actualizado correctamente']
				: ['status' => false, 'msg' => 'Error al actualizar el precio'];

			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}

		die();
	}
	// HABILITAR / INHABILITAR PRECIO ASIGNADO
	// Inactivo = ya no se lista en Portal Web. Si es Precio Dealer, se
	// recalcula web_unidades.precio_dealer (queda NULL si no hay otro activo).
	public function setEstadoPrecioInventario()
	{
		$this->exigirPermisoCfg(MICFG_PRECIO, 'w');

		if ($_POST) {
			$id_inv_precio = intval($_POST['id_inv_precio'] ?? 0);
			$inventarioid  = intval($_POST['inventarioid'] ?? 0);
			$estado        = intval($_POST['estado'] ?? 0);

			if ($id_inv_precio <= 0 || $inventarioid <= 0 || !in_array($estado, [1, 2], true)) {
				echo json_encode(['status' => false, 'msg' => 'Datos obligatorios'], JSON_UNESCAPED_UNICODE);
				die();
			}

			$asignado = $this->model->selectPrecioAsignadoCualquierEstado($id_inv_precio, $inventarioid);
			if (empty($asignado)) {
				echo json_encode(['status' => false, 'msg' => 'El precio no pertenece a este producto'], JSON_UNESCAPED_UNICODE);
				die();
			}

			$request = $this->model->updateEstadoInventarioPrecio($id_inv_precio, $inventarioid, $estado);

			if ($request && trim((string) $asignado['cve_precio']) === Inv_inventarioModel::CVE_PRECIO_DEALER) {
				$this->sincronizarPrecioDealerPortal($inventarioid, $this->model->getPrecioDealerAuto($inventarioid));
			}

			$arrResponse = $request
				? ['status' => true, 'msg' => $estado === 2 ? 'Precio habilitado' : 'Precio inhabilitado; ya no aparecerá en Portal Web']
				: ['status' => false, 'msg' => 'No se pudo cambiar el estado del precio'];

			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}

		die();
	}

	// Copia el Precio Dealer del producto a web_unidades.precio_dealer.
	// No debe romper el guardado del precio si la columna no existe en alguna base.
	private function sincronizarPrecioDealerPortal(int $inventarioid, $precio): void
	{
		try {
			$this->model->updatePrecioDealerWebUnidad($inventarioid, $precio);
		} catch (\Throwable $e) {
			error_log("No se pudo sincronizar precio_dealer (inventario {$inventarioid}): " . $e->getMessage());
		}
	}

	//PRECIOS ASIGNADOS
	public function getPreciosAsignados($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_PRECIO, 'r');
		$monedas = $this->model->getPreciosAsignados($idinventario);

		echo json_encode([
			'status' => true,
			'data' => $monedas
		], JSON_UNESCAPED_UNICODE);

		die();
	}



	//---------------------------------------------------------------------- LINEAS INVENTARIO
	public function setLinea()
	{
		$this->exigirPermisoCfg(MICFG_LINEA, 'w');

		if ($_POST) {

			if (empty($_POST['inventarioid']) || empty($_POST['sublineaproductoid'])) {
				echo json_encode(['status' => false, 'msg' => 'Datos obligatorios']);
				die();
			}

			$inventarioid = intval($_POST['inventarioid']);
			$sublinea = intval($_POST['sublineaproductoid']);
			$estado = 2;
			$fecha = date('Y-m-d H:i:s');

			$request = $this->model->insertInventarioLinea(
				$inventarioid,
				$sublinea,
				$fecha,
				$estado
			);

			if ($request === "exist") {

				$arrResponse = [
					'status' => false,
					'msg' => 'Este producto ya tiene una línea asignada'
				];
			} elseif (is_numeric($request) && $request > 0) {

				$this->model->sincronizarMarcaWebUnidad($inventarioid);
				$arrResponse = [
					'status' => true,
					'msg' => 'Línea asignada correctamente'
				];
			} else {

				$arrResponse = [
					'status' => false,
					'msg' => 'Error al guardar línea'
				];
			}
			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}

		die();
	}

	public function updateLinea()
	{
		$this->exigirPermisoCfg(MICFG_LINEA, 'u');
		if ($_POST) {

			$id_inv_linea = intval($_POST['id_inv_linea']);
			$sublinea = intval($_POST['sublineaproductoid']);

			$request = $this->model->updateInventarioLinea(
				$id_inv_linea,
				$sublinea
			);

			if ($request) {
				$invLinea = $this->model->getInventarioIdPorLinea($id_inv_linea);
				if ($invLinea > 0) {
					$this->model->sincronizarMarcaWebUnidad($invLinea);
				}
				$arrResponse = [
					'status' => true,
					'msg' => 'Línea actualizada correctamente'
				];
			} else {
				$arrResponse = [
					'status' => false,
					'msg' => 'Error al actualizar'
				];
			}

			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
			die();
		}
	}

	public function getSelectSublineas()
	{
		$arrData = $this->model->selectSublineas();

		$html = '<option value="">Seleccione</option>';

		foreach ($arrData as $row) {
			$html .= '<option value="' . $row['idsublineaproducto'] . '">'
				. $row['linea'] . ' - ' . $row['sublinea'] .
				'</option>';
		}

		echo $html;
		die();
	}


	public function getLineasAsignadas($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_LINEA, 'r');
		// Usar el modelo principal del controlador
		$lineas = $this->model->getLineasAsignadas($idinventario);

		echo json_encode([
			'status' => true,
			'data' => $lineas
		]);
	}

	//----------------------------------------------------Datos fiscales SAT
	//**************************** CLAVE SAT ****************************/
	public function searchSAT()
	{
		$term = strClean($_GET['term'] ?? '');
		if (strlen($term) < 2) {
			echo json_encode([]);
			die();
		}
		$path = realpath(__DIR__ . '/../Assets/sat_catalogos/CAT_PROD_SERV.xml');
		if (!file_exists($path)) {
			echo json_encode([]);
			die();
		}
		$xml = simplexml_load_file($path);
		$rows = $xml->xpath('//row');
		$term = mb_strtolower($term);
		$grupos = [];
		foreach ($rows as $row) {
			$a = $row->attributes();
			$clave = (string)$a['c_ClaveProdServ'];
			$desc  = (string)$a['Descripcion'];
			$nivel = (string)$a['Nivel'];
			$agr   = (string)$a['Agrupador'];
			$hay = mb_strtolower($clave . ' ' . $desc . ' ' . $agr);
			if (strpos($hay, $term) !== false) {
				if (!isset($grupos[$agr])) {
					$grupos[$agr] = [
						'clase' => $agr,
						'items' => []
					];
				}
				if ($nivel == 'Subclase') {
					$grupos[$agr]['items'][] = [
						'clave' => $clave,
						'descripcion' => $desc
					];
				}
			}
		}
		echo json_encode(array_values($grupos), JSON_UNESCAPED_UNICODE);
		die();
	}

	//**************************** CLAVE UNIDADSAT ****************************/
	public function searchUNIDADSAT()
	{
		$term = strClean($_GET['term'] ?? '');

		if (strlen($term) < 2) {
			echo json_encode([]);
			die();
		}

		$path = realpath(__DIR__ . '/../Assets/sat_catalogos/CAT_CLAVE_UNI.xml');


		if (!file_exists($path)) {
			echo json_encode([]);
			die();
		}

		$xml = simplexml_load_file($path);
		$rows = $xml->xpath('//row');

		$term = mb_strtolower($term);
		$res = [];

		foreach ($rows as $row) {

			$a = $row->attributes();

			$clave = (string)$a['c_ClaveUnidad'];
			$nombre = (string)$a['Nombre'];
			$desc  = (string)$a['Descripcion'];

			$hay = mb_strtolower($clave . ' ' . $nombre . ' ' . $desc);

			if (strpos($hay, $term) !== false) {
				$res[] = [
					'clave' => $clave,
					'descripcion' => $nombre . ' - ' . $desc
				];
			}

			if (count($res) >= 30) break;
		}

		echo json_encode($res, JSON_UNESCAPED_UNICODE);
		die();
	}

	//**************************** GRACCION ARANCELARIA ****************************/
	public function searchFRACCIONSAT()
	{
		$term = strClean($_GET['term'] ?? '');

		if (strlen($term) < 2) {
			echo json_encode([]);
			die();
		}

		$path = realpath(__DIR__ . '/../Assets/sat_catalogos/CAT_FRACC_ARANC.xml');


		if (!file_exists($path)) {
			echo json_encode([]);
			die();
		}

		$xml = simplexml_load_file($path);
		$rows = $xml->xpath('//row');

		$term = mb_strtolower($term);
		$res = [];

		foreach ($rows as $row) {

			$a = $row->attributes();

			$clave = (string)$a['Clave'];
			$desc  = (string)$a['Descripcion'];

			$hay = mb_strtolower($clave . ' ' .  $desc);

			if (strpos($hay, $term) !== false) {
				$res[] = [
					'clave' => $clave,
					'descripcion' => $desc
				];
			}

			if (count($res) >= 30) break;
		}

		echo json_encode($res, JSON_UNESCAPED_UNICODE);
		die();
	}

	//**************************** UNIDAD ADUANA SAT ****************************/
	public function searchADUANASAT()
	{
		$term = strClean($_GET['term'] ?? '');

		if (strlen($term) < 2) {
			echo json_encode([]);
			die();
		}

		$path = realpath(__DIR__ . '/../Assets/sat_catalogos/CAT_ADUANA.xml');


		if (!file_exists($path)) {
			echo json_encode([]);
			die();
		}

		$xml = simplexml_load_file($path);
		$rows = $xml->xpath('//row');

		$term = mb_strtolower($term);
		$res = [];

		foreach ($rows as $row) {

			$a = $row->attributes();

			$clave = (string)$a['c_Aduana'];
			$desc  = (string)$a['Descripcion'];

			$hay = mb_strtolower($clave . ' ' . $desc);

			if (strpos($hay, $term) !== false) {
				$res[] = [
					'clave' => $clave,
					'descripcion' => $desc
				];
			}

			if (count($res) >= 30) break;
		}

		echo json_encode($res, JSON_UNESCAPED_UNICODE);
		die();
	}

	//**************************** guardar datos fiscales del producto ****************************/
	public function setFiscal()
	{
		$inventarioid = intval($_POST['inventarioid'] ?? 0);
		$grupo = $_POST['grupo'] ?? '';



		if ($inventarioid <= 0) {
			echo json_encode(['status' => false, 'msg' => 'Inventario inválido']);
			die();
		}

		// Permiso: alta de un dato fiscal = Crear (w); cambiar uno que ya existe = Actualizar (u)
		$camposGrupoFiscal = ['sat' => 'clave_sat', 'unidad' => 'clave_unidad_sat', 'fraccion' => 'clave_fraccion_sat', 'aduana' => 'clave_aduana_sat'];
		$fiscalActual = $this->model->getFiscalByInventario($inventarioid);
		$campoGrupo = $camposGrupoFiscal[$grupo] ?? null;
		$esEdicionFiscal = !empty($fiscalActual) && $campoGrupo !== null && !empty($fiscalActual[$campoGrupo]);
		$this->exigirPermisoCfg(MICFG_FISCAL, $esEdicionFiscal ? 'u' : 'w');

		$data = [
			'inventarioid'        => $inventarioid,
			'clave_sat'          => strClean($_POST['clave_sat'] ?? ''),
			'desc_sat'           => strClean($_POST['desc_sat'] ?? ''),
			'clave_unidad_sat'   => strClean($_POST['clave_unidad_sat'] ?? ''),
			'desc_unidad_sat'    => strClean($_POST['desc_clave_unidad_sat'] ?? ''),
			'clave_fraccion_sat' => strClean($_POST['clave_fraccion_sat'] ?? ''),
			'desc_fraccion_sat'  => strClean($_POST['desc_clave_fraccion_sat'] ?? ''),
			'clave_aduana_sat'   => strClean($_POST['clave_aduana_sat'] ?? ''),
			'desc_aduana_sat'    => strClean($_POST['desc_clave_aduana_sat'] ?? '')
		];

		$update = [];

		if ($grupo == 'sat') {
			$update['clave_sat'] = strClean($_POST['clave_sat'] ?? '');
			$update['desc_sat']  = strClean($_POST['desc_sat'] ?? '');
		}

		if ($grupo == 'unidad') {
			$update['clave_unidad_sat'] = strClean($_POST['clave_unidad_sat'] ?? '');
			$update['desc_unidad_sat']  = strClean($_POST['desc_clave_unidad_sat'] ?? '');
		}

		if ($grupo == 'fraccion') {
			$update['clave_fraccion_sat'] = strClean($_POST['clave_fraccion_sat'] ?? '');
			$update['desc_fraccion_sat']  = strClean($_POST['desc_clave_fraccion_sat'] ?? '');
		}

		if ($grupo == 'aduana') {
			$update['clave_aduana_sat'] = strClean($_POST['clave_aduana_sat'] ?? '');
			$update['desc_aduana_sat']  = strClean($_POST['desc_clave_aduana_sat'] ?? '');
		}


		$existe = $this->model->getFiscalByInventario($inventarioid);

		if (empty($existe)) {
			$resp = $this->model->insertFiscal($data);
		} else {
			$resp = $this->model->updateFiscalParcial($existe['idfiscal'], $update);
		}

		if (!empty($existe) && empty($update)) {
			echo json_encode(['status' => false, 'msg' => 'Nada que actualizar']);
			die();
		}


		echo json_encode([
			'status' => $resp ? true : false,
			'msg'    => $resp ? 'Fiscal guardado' : 'Error al guardar fiscal'
		]);

		die();
	}

	public function getFiscalByInventario($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_FISCAL, 'r');
		$data = $this->model->getFiscalByInventario((int)$idinventario);

		if (empty($data)) {
			echo json_encode(['status' => false]);
		} else {
			echo json_encode(['status' => true, 'data' => $data]);
		}
		die();
	}


	// ================= IMPUESTOS =================

	public function getSelectImpuestosCfg()
	{
		$data = $this->model->selectImpuestosCfg();

		$html = '<option value="">Seleccione un impuesto</option>';
		foreach ($data as $row) {
			$html .= '<option value="' . $row['idimpuesto'] . '">' . $row['descripcion'] . '</option>';
		}

		echo $html;
		die();
	}

	public function setImpuesto()
	{
		$this->exigirPermisoCfg(MICFG_IMPUESTO, 'w');
		header('Content-Type: application/json; charset=utf-8');

		if (empty($_POST['inventarioid']) || empty($_POST['idimpuesto'])) {
			echo json_encode(['status' => false, 'msg' => 'Datos incompletos']);
			die();
		}

		$inventarioid = intval($_POST['inventarioid']);
		$idimpuesto   = intval($_POST['idimpuesto']);

		$resp = $this->model->insertInventarioImpuestoform($inventarioid, $idimpuesto, 2);

		if ($resp === "exist") {
			echo json_encode([
				'status' => false,
				'msg' => 'Este impuesto ya está asignado al producto'
			]);
		} elseif ($resp > 0) {
			echo json_encode([
				'status' => true,
				'msg' => 'Impuesto asignado correctamente'
			]);
		} else {
			echo json_encode([
				'status' => false,
				'msg' => 'Error al asignar impuesto'
			]);
		}

		die();
	}


	public function getImpuestosAsignados($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_IMPUESTO, 'r');
		$data = $this->model->getImpuestosAsignados($idinventario);

		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([
			'status' => true,
			'data' => $data
		]);
		die();
	}

	// ================= ubicaciones  =================
	//----------------------------- SELECT
	public function getSelectUbicaciones()
	{
		$data = $this->model->selectUbicacionesFull();

		$html = '<option value="">Seleccione ubicación</option>';

		foreach ($data as $row) {
			$html .= '<option value="' . $row['idubicaciones'] . '">'
				. $row['nombre'] . '</option>';
		}

		echo $html;
		die();
	}


	//----------------------------- INSERT
	public function setUbicacion()
	{
		$this->exigirPermisoCfg(MICFG_UBICACIONES, 'w');
		header('Content-Type: application/json');

		if (empty($_POST['inventarioid']) || empty($_POST['ubicacionid'])) {
			echo json_encode(['status' => false, 'msg' => 'Datos incompletos']);
			die();
		}

		$inventarioid = intval($_POST['inventarioid']);
		$ubicacionid = intval($_POST['ubicacionid']);
		$cantidad = intval($_POST['cantidad']);
		$fecha = date('Y-m-d H:i:s');

		$resp = $this->model->insertInventarioUbicacion(
			$inventarioid,
			$ubicacionid,
			$cantidad,
			$fecha
		);

		if ($resp === "exist") {
			echo json_encode([
				'status' => false,
				'msg' => 'Esta ubicación ya está asignada'
			]);
		} elseif ($resp > 0) {
			echo json_encode([
				'status' => true,
				'msg' => 'Ubicación asignada correctamente'
			]);
		} elseif ($resp === "ocupada") {
			echo json_encode([
				'status' => false,
				'msg' => 'La ubicación ya está ocupada'
			]);
		} else {
			echo json_encode([
				'status' => false,
				'msg' => 'Error al guardar'
			]);
		}

		die();
	}


	//----------------------------- TABLA
	public function getUbicacionesAsignadas($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_UBICACIONES, 'r');
		$data = $this->model->getUbicacionesAsignadas($idinventario);

		echo json_encode([
			'status' => true,
			'data' => $data
		]);

		die();
	}

	public function index()
	{
		return $this->apiResponse($this->inventarioService->items(sanitizeGet()));
	}


	// ================= PROVEEDORES =================

	public function getSelectProveedoresCfg()
	{
		$data = $this->model->selectProveedoresCfg();

		$html = '<option value="">Seleccione un proveedor</option>';
		foreach ($data as $row) {
			$html .= '<option value="' . $row['id_proveedor'] . '">' . $row['nombre_comercial'] . '</option>';
		}

		echo $html;
		die();
	}

	public function setProveedor()
	{
		$this->exigirPermisoCfg(MICFG_PROVEEDORES, 'w');
		header('Content-Type: application/json; charset=utf-8');

		if (empty($_POST['inventarioid']) || empty($_POST['id_proveedor'])) {
			echo json_encode(['status' => false, 'msg' => 'Datos incompletos']);
			die();
		}

		$inventarioid = intval($_POST['inventarioid']);
		$id_proveedor   = intval($_POST['id_proveedor']);

		$resp = $this->model->insertInventarioProveedorform($inventarioid, $id_proveedor, 2);

		if ($resp === "exist") {
			echo json_encode([
				'status' => false,
				'msg' => 'Este proveedor ya está asignado al producto'
			]);
		} elseif ($resp > 0) {
			echo json_encode([
				'status' => true,
				'msg' => 'Proveedor asignado correctamente'
			]);
		} else {
			echo json_encode([
				'status' => false,
				'msg' => 'Error al asignar proveedor'
			]);
		}

		die();
	}


	public function getProveedoresAsignados($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_PROVEEDORES, 'r');
		$data = $this->model->getProveedoresAsignados($idinventario);

		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([
			'status' => true,
			'data' => $data
		]);
		die();
	}

	// ================= PORTAL WEB =================
	// Dos modos segun tipo_elemento de wms_inventario. Solo 'P' y 'R' tienen
	// pestaña Portal Web (Herramienta, Componente, Kit y Servicio no la ven):
	//  - 'P' (Producto = unidad ensamblada) -> tablas del desarrollador
	//    del portal (web_unidades / web_unidades_imagenes). web_unidades tiene
	//    su propia columna inventarioid (agregada con permiso del desarrollador).
	//  - 'R' (Refaccion) -> tablas propias (wms_refacciones_portalweb /
	//    wms_refacciones_portalweb_imagenes), mismas columnas que 'P'.

	// ---- Fotos del portal (galería y carátula) ----
	// Las pueden manejar quienes tienen la pestaña Portal Web completa o solo la
	// pestaña "Fotos portal" (MICFG_FOTOSWEB, perfil Marketing), que no ve
	// precio, descripción, estatus ni datos del modelo.
	private function exigirPermisoFotos(string $accion): void
	{
		if (!hasPermissions(MICFG_PORTALWEB, $accion) && !hasPermissions(MICFG_FOTOSWEB, $accion)) {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['status' => false, 'msg' => 'No tienes permiso para realizar esta acción'], JSON_UNESCAPED_UNICODE);
			die();
		}
	}

	private function esImagenPermitida(string $nombreArchivo): bool
	{
		$ext = strtolower(pathinfo($nombreArchivo, PATHINFO_EXTENSION));
		return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
	}

	// Mueve $_FILES['imagen_caratula'] a la carpeta de carátulas y regresa la
	// ruta "Assets/uploads/..." que se guarda en BD, o null si no llegó archivo
	// válido.
	private function guardarArchivoCaratula(string $modo, int $inventarioid): ?string
	{
		if (empty($_FILES['imagen_caratula']['tmp_name']) || $_FILES['imagen_caratula']['error'] !== 0) {
			return null;
		}

		if (!$this->esImagenPermitida($_FILES['imagen_caratula']['name'])) {
			return null;
		}

		$carpetaCaratulas = ($modo === 'unidad') ? 'unidades_web' : 'refacciones_web';
		$rutaCaratulas = __DIR__ . "/../Assets/uploads/{$carpetaCaratulas}/img_caratulas/";

		// [DevSecOps] Permisos 0750: Solo el owner (www-data) y el grupo pueden leer/escribir.
		if (!is_dir($rutaCaratulas) && !mkdir($rutaCaratulas, 0750, true) && !is_dir($rutaCaratulas)) {
			echo json_encode(['status' => false, 'msg' => 'No se pudo crear el directorio de destino para la imagen principal']);
			die();
		}

		$extCaratula = strtolower(pathinfo($_FILES['imagen_caratula']['name'], PATHINFO_EXTENSION));
		$fechaCaratula = date("Ymd_His") . "_" . substr(microtime(), 2, 3);
		$nombreArchivoCaratula = "caratula_" . $inventarioid . "_" . $fechaCaratula . "." . $extCaratula;

		if (move_uploaded_file($_FILES['imagen_caratula']['tmp_name'], $rutaCaratulas . $nombreArchivoCaratula)) {
			return "Assets/uploads/{$carpetaCaratulas}/img_caratulas/" . $nombreArchivoCaratula;
		}

		error_log("❌ Error al mover archivo (imagen_caratula): " . $_FILES['imagen_caratula']['tmp_name']);
		return null;
	}

	// Registro de portal web del producto (web_unidades o wms_refacciones_portalweb)
	private function registroPortalWeb(?string $modo, int $inventarioid)
	{
		if ($modo === 'unidad') {
			return $this->model->getWebUnidadByInventario($inventarioid);
		}
		if ($modo === 'refaccion') {
			return $this->model->getPortalWebRefaccionByInventario($inventarioid);
		}
		return null;
	}

	// idsublineaproducto de la línea asignada al producto (web_unidades.marca), o null.
	private function marcaSublineaId(int $inventarioid)
	{
		$sub = $this->model->getSublineaAutoPorLinea($inventarioid);
		return $sub ? (int) $sub['idsublineaproducto'] : null;
	}

	// Lo que le falta a un producto para poder publicarse en el portal de
	// distribuidores. Arreglo vacío = puede publicarse.
	private function requisitosPublicarPortal(string $modo, int $inventarioid, float $precioPortal): array
	{
		$faltantes = [];

		if (round($precioPortal, 2) <= 0) {
			$faltantes[] = 'Precio: asigna un precio en la pestaña Precio y selecciónalo en Portal Web.';
		}

		if ($modo === 'unidad') {
			$sub = $this->model->getSublineaAutoPorLinea($inventarioid);
			if (!$sub) {
				$faltantes[] = 'Línea y sublínea: asígnalas en la pestaña Línea.';
			} elseif ((int) $sub['sublinea_estado'] !== 2 || empty($sub['idlineaproducto']) || (int) $sub['linea_estado'] !== 2) {
				$faltantes[] = 'Línea y sublínea: la asignada (' . $sub['cve_sublinea_producto'] . ') está inactiva; asigna una activa en la pestaña Línea.';
			} elseif (round((float) $sub['fondo_publicidad'], 2) <= 0) {
				$faltantes[] = 'Fondo de publicidad: la sublínea ' . $sub['cve_sublinea_producto'] . ' no tiene fondo de publicidad; captúralo en Líneas de producto.';
			}
		}

		return $faltantes;
	}

	// Si un Producto aún no tiene registro en web_unidades y se suben fotos
	// (p. ej. Marketing desde "Fotos portal"), se crea uno NO publicado
	// (estado 0) con los datos sugeridos del producto. Quien administra Portal
	// Web después revisa precio/descripción y lo publica.
	private function crearWebUnidadBorrador(int $inventarioid)
	{
		$producto = $this->model->selectInventario($inventarioid);
		if (empty($producto)) {
			return null;
		}

		$ing = $this->datosIngenieriaPortal($inventarioid);
		$nombre = $ing['nombre'] ?: ($producto['descripcion'] ?? '');
		$this->model->insertWebUnidad([
			'inventarioid' => $inventarioid,
			'modelo' => $nombre,
			'clave_modelo' => $producto['cve_articulo'] ?? '',
			'nombre' => $nombre,
			'version' => $ing['version'],
			'descripcion' => '',
			'anio' => (int) date('Y'),
			'marca' => $this->marcaSublineaId($inventarioid),
			'motor' => $ing['motor'],
			'stock' => $this->model->getStockTotalAuto($inventarioid),
			'precio_estimado' => (float) $this->model->getPrecioPublicoAuto($inventarioid),
			'imagen_caratula' => '',
			'estado' => 0,
		]);

		$dealerAuto = $this->model->getPrecioDealerAuto($inventarioid);
		if ($dealerAuto !== null) {
			$this->sincronizarPrecioDealerPortal($inventarioid, $dealerAuto);
		}

		return $this->model->getWebUnidadByInventario($inventarioid);
	}

	// Datos de Ingeniería (ing_modelo_configuracion) que se publican en el
	// portal para Productos: nombre comercial, versión y motor. Cada valor
	// viene '' si el producto no tiene ficha o Ingeniería no lo capturó.
	private function datosIngenieriaPortal(int $inventarioid): array
	{
		$vacio = ['nombre' => '', 'version' => '', 'motor' => ''];
		try {
			$c = $this->model->selectFichaIngenieriaByInventario($inventarioid);
		} catch (\Throwable $e) {
			error_log("Datos de Ingeniería no disponibles (inventario {$inventarioid}): " . $e->getMessage());
			return $vacio;
		}
		if (empty($c)) {
			return $vacio;
		}

		return [
			'nombre' => trim((string) ($c['nombre_comercial'] ?? '')),
			'version' => trim((string) ($c['version_unidad'] ?? '')),
			'motor' => trim(($c['motor_fabricante'] ?? '') . ' ' . ($c['motor_modelo'] ?? '')),
		];
	}

	// Catálogo de colores activos + los asignados a la unidad. Si las tablas
	// de colores aún no existen en esta base, no rompe la pestaña Portal Web.
	private function coloresPortalUnidad(?array $unidad): array
	{
		try {
			$catalogo = $this->model->selectColoresUnidadActivos() ?: [];
			$asignados = !empty($unidad['idunidad'])
				? $this->model->selectColoresAsignadosWebUnidad((int) $unidad['idunidad'])
				: [];
			return ['disponible' => true, 'catalogo' => $catalogo, 'asignados' => $asignados];
		} catch (\Throwable $e) {
			error_log("Colores de unidad no disponibles: " . $e->getMessage());
			return ['disponible' => false, 'catalogo' => [], 'asignados' => []];
		}
	}

	// Galería destino de una foto según $_POST['idunidad_color']: null = general
	// (sin color). Si llega un color, debe estar asignado y activo en ESA
	// unidad (el FK no valida que sea de la misma unidad); si no, responde error.
	private function idUnidadColorSolicitado(int $idunidad): ?int
	{
		$idUnidadColor = intval($_POST['idunidad_color'] ?? 0);
		if ($idUnidadColor <= 0) {
			return null;
		}

		if (empty($this->model->selectUnidadColorActivo($idUnidadColor, $idunidad))) {
			echo json_encode(['status' => false, 'msg' => 'El color seleccionado no está asignado a esta unidad'], JSON_UNESCAPED_UNICODE);
			die();
		}

		return $idUnidadColor;
	}

	private static function idUnidadColorDe(array $imagen): ?int
	{
		return !empty($imagen['idunidad_color']) ? (int) $imagen['idunidad_color'] : null;
	}

	// Datos generales de la ficha técnica de Ingeniería para mostrarlos (solo
	// lectura) en "Fotos portal". Si la tabla de Ingeniería no existe en esta
	// base o el producto no viene de Ingeniería, regresa null sin romper la pestaña.
	private function fichaGeneralIngenieria(int $inventarioid): ?array
	{
		try {
			$c = $this->model->selectFichaIngenieriaByInventario($inventarioid);
		} catch (\Throwable $e) {
			error_log("Ficha Ingeniería no disponible (inventario {$inventarioid}): " . $e->getMessage());
			return null;
		}

		if (empty($c)) {
			return null;
		}

		return [
			'nombre_unidad' => $c['nombre_unidad'] ?? '',
			'tipo_origen' => ($c['tipo_origen'] ?? '') === 'IMPORTADO' ? 'Importado' : 'Nacional',
			'estado' => $c['estado'] ?? '',
			'datos' => [
				['Segmento', $c['segmento'] ?? '', ''],
				['Modelo', $c['modelo'] ?? '', ''],
				['Nombre comercial', $c['nombre_comercial'] ?? '', ''],
				['Código de modelo', $c['codigo_modelo'] ?? '', ''],
				['Clave vehicular', $c['clave_vehicular'] ?? '', ''],
				['Combustible', $c['combustible'] ?? '', ''],
				['Peso bruto vehicular', $c['peso_bruto'] ?? '', 'kg'],
				['Nivel de emisiones', $c['nivel_emisiones'] ?? '', ''],
				['Configuración', $c['version'] ?? '', ''],
				['Versión', $c['version_unidad'] ?? '', ''],
				['Paso diferencial', $c['paso_diferencial'] ?? '', ''],
			],
		];
	}

	// Pestaña "Fotos portal": solo carátula y galería, sin datos comerciales.
	public function getFotosWeb($idinventario)
	{
		$this->exigirPermisoFotos('r');
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($idinventario);
		$modo = $inventarioid > 0 ? $this->tipoPortalWeb($inventarioid) : null;

		if ($modo !== 'unidad') {
			echo json_encode(['status' => false, 'msg' => 'Fotos portal solo aplica a Productos']);
			die();
		}

		$registro = $this->registroPortalWeb($modo, $inventarioid);
		$imagenes = [];

		if (!empty($registro)) {
			// Todas las fotos (general + por color); el JS las separa por galería
			$imagenes = $this->model->selectTodasImagenesWebUnidad((int) $registro['idunidad']);
		}

		// Catálogo de colores + los asignados a la unidad (se asignan aquí mismo)
		$colores = $this->coloresPortalUnidad($registro ?: null);

		echo json_encode([
			'status' => true,
			'data' => [
				'modo' => $modo,
				'registro_existe' => !empty($registro),
				'imagen_caratula' => $registro['imagen_caratula'] ?? '',
				'imagenes' => $imagenes,
				'colores' => $colores['asignados'],
				'catalogo_colores' => $colores['catalogo'],
				'colores_disponible' => $colores['disponible'],
				'ficha' => $this->fichaGeneralIngenieria($inventarioid),
			]
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	// "Fotos portal": colores en los que se ofrece la unidad (web_unidades_colores).
	// Se guarda al momento de marcar/desmarcar. Recibe colores[] en el orden en
	// que se muestran y color_predeterminado. Quitar un color no borra sus
	// fotos: solo se ocultan hasta que se vuelva a marcar.
	public function guardarColoresFotosWeb()
	{
		$this->exigirPermisoFotos('u');
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($_POST['inventarioid'] ?? 0);
		if ($inventarioid <= 0 || $this->tipoPortalWeb($inventarioid) !== 'unidad') {
			echo json_encode(['status' => false, 'msg' => 'Los colores solo aplican a Productos'], JSON_UNESCAPED_UNICODE);
			die();
		}

		$unidad = $this->model->getWebUnidadByInventario($inventarioid);
		if (empty($unidad)) {
			$unidad = $this->crearWebUnidadBorrador($inventarioid);
		}
		if (empty($unidad)) {
			echo json_encode(['status' => false, 'msg' => 'No se pudo crear el registro de portal web del producto'], JSON_UNESCAPED_UNICODE);
			die();
		}

		$colores = isset($_POST['colores']) && is_array($_POST['colores']) ? $_POST['colores'] : [];
		$predeterminado = intval($_POST['color_predeterminado'] ?? 0);

		try {
			$this->model->guardarColoresWebUnidad((int) $unidad['idunidad'], $colores, $predeterminado);
		} catch (\Throwable $e) {
			error_log("No se pudieron guardar los colores (unidad {$unidad['idunidad']}): " . $e->getMessage());
			echo json_encode(['status' => false, 'msg' => 'No se pudieron guardar los colores'], JSON_UNESCAPED_UNICODE);
			die();
		}

		echo json_encode(['status' => true, 'msg' => 'Colores guardados'], JSON_UNESCAPED_UNICODE);
		die();
	}

	// Sube/reemplaza solo la imagen principal (carátula), sin tocar el resto
	// de la configuración del portal.
	public function subirCaratulaPortalWeb()
	{
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($_POST['inventarioid'] ?? 0);
		$modo = $inventarioid > 0 ? $this->tipoPortalWeb($inventarioid) : null;

		// Si solo tiene Fotos portal (Marketing), únicamente Productos
		if ($modo === null || ($modo !== 'unidad' && !hasPermissions(MICFG_PORTALWEB, 'r'))) {
			echo json_encode(['status' => false, 'msg' => 'Fotos portal solo aplica a Productos']);
			die();
		}

		$registro = $this->registroPortalWeb($modo, $inventarioid);
		$rutaAnterior = $registro['imagen_caratula'] ?? '';
		$this->exigirPermisoFotos(!empty($rutaAnterior) ? 'u' : 'w');

		if (empty($registro) && $modo === 'unidad') {
			$registro = $this->crearWebUnidadBorrador($inventarioid);
		}

		if (empty($registro)) {
			echo json_encode(['status' => false, 'msg' => 'Primero guarda la configuración de portal web antes de subir imágenes']);
			die();
		}

		$rutaNueva = $this->guardarArchivoCaratula($modo, $inventarioid);

		if ($rutaNueva === null) {
			echo json_encode(['status' => false, 'msg' => 'Selecciona una imagen válida (jpg, png, webp o gif)']);
			die();
		}

		$resp = ($modo === 'unidad')
			? $this->model->updateImagenCaratulaWebUnidad((int) $registro['idunidad'], $rutaNueva)
			: $this->model->updateImagenCaratulaPortalWebRefaccion((int) $registro['idportalweb'], $rutaNueva);

		if ($resp && !empty($rutaAnterior) && $rutaAnterior !== $rutaNueva) {
			$rutaAnteriorAbsoluta = $this->rutaAbsolutaPortalWeb($rutaAnterior);
			if (file_exists($rutaAnteriorAbsoluta)) {
				@unlink($rutaAnteriorAbsoluta);
			}
		}

		echo json_encode([
			'status' => $resp ? true : false,
			'msg' => $resp ? 'Imagen principal guardada' : 'Error al guardar la imagen principal',
			'imagen_caratula' => $resp ? $rutaNueva : $rutaAnterior,
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	private function tipoPortalWeb($inventarioid)
	{
		$producto = $this->model->selectInventario($inventarioid);
		$tipo = $producto['tipo_elemento'] ?? null;

		if ($tipo === 'P') {
			return 'unidad';
		}

		if ($tipo === 'R') {
			return 'refaccion';
		}

		return null;
	}

	public function getPortalWeb($idinventario)
	{
		$this->exigirPermisoCfg(MICFG_PORTALWEB, 'r');
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($idinventario);

		if ($inventarioid <= 0) {
			echo json_encode(['status' => false, 'msg' => 'Inventario inválido']);
			die();
		}

		$modo = $this->tipoPortalWeb($inventarioid);

		if ($modo === 'unidad') {
			$unidad = $this->model->getWebUnidadByInventario($inventarioid);
			$imagenes = [];

			if (!empty($unidad)) {
				$imagenes = $this->model->selectImagenesWebUnidad((int) $unidad['idunidad']);
			}

			// Sugerencias automáticas para cuando aún no existe el registro en web_unidades
			$sugerencias = [
				'clave_modelo' => '',
				'nombre' => '',
				'marca' => $this->model->getMarcaAutoPorLinea($inventarioid),
			];
			// Texto que se muestra (solo lectura): clave - descripción de la sublínea
			$subPw = $this->model->getSublineaAutoPorLinea($inventarioid);
			$sugerencias['marca_texto'] = $subPw
				? $subPw['cve_sublinea_producto'] . ' - ' . $subPw['sublinea_descripcion']
				: '';

			// Nombre, versión y motor que se publican vienen de Ingeniería
			$ing = $this->datosIngenieriaPortal($inventarioid);

			if (empty($unidad)) {
				$producto = $this->model->selectInventario($inventarioid);
				$sugerencias['clave_modelo'] = $producto['cve_articulo'] ?? '';
				$sugerencias['nombre'] = $ing['nombre'] ?: ($producto['descripcion'] ?? '');
			}

			echo json_encode([
				'status' => true,
				'data' => [
					'modo' => 'unidad',
					'unidad' => $unidad ?: null,
					'imagenes' => $imagenes,
					'stock_actual' => $this->model->getStockTotalAuto($inventarioid),
					'sugerencias' => $sugerencias,
					'ingenieria' => $ing,
					'precios' => $this->model->selectPreciosPortal($inventarioid),
				]
			], JSON_UNESCAPED_UNICODE);
			die();
		}

		if ($modo === 'refaccion') {
			$config = $this->model->getPortalWebRefaccionByInventario($inventarioid);
			$imagenes = [];

			if (!empty($config)) {
				$imagenes = $this->model->selectImagenesPortalWebRefaccion((int) $config['idportalweb']);
			}

			// Sugerencias automáticas para cuando aún no existe el registro en wms_refacciones_portalweb
			$sugerencias = [
				'clave_modelo' => '',
				'nombre' => '',
				'marca' => $this->model->getMarcaAutoPorLinea($inventarioid),
			];

			if (empty($config)) {
				$producto = $this->model->selectInventario($inventarioid);
				$sugerencias['clave_modelo'] = $producto['cve_articulo'] ?? '';
				$sugerencias['nombre'] = $producto['descripcion'] ?? '';
			}

			echo json_encode([
				'status' => true,
				'data' => [
					'modo' => 'refaccion',
					'unidad' => $config ?: null,
					'imagenes' => $imagenes,
					'stock_actual' => $this->model->getStockTotalAuto($inventarioid),
					'sugerencias' => $sugerencias,
					'precios' => $this->model->selectPreciosPortal($inventarioid),
				]
			], JSON_UNESCAPED_UNICODE);
			die();
		}

		echo json_encode(['status' => false, 'msg' => 'Este tipo de elemento no tiene Portal Web']);
		die();
	}

	public function setPortalWeb()
	{
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($_POST['inventarioid'] ?? 0);

		if ($inventarioid <= 0) {
			echo json_encode(['status' => false, 'msg' => 'Inventario inválido']);
			die();
		}

		$modo = $this->tipoPortalWeb($inventarioid);

		// Permiso: crear el registro de portal web = Crear (w); modificar uno existente = Actualizar (u)
		$registroPw = null;
		if ($modo === 'unidad') {
			$registroPw = $this->model->getWebUnidadByInventario($inventarioid);
		} elseif ($modo === 'refaccion') {
			$registroPw = $this->model->getPortalWebRefaccionByInventario($inventarioid);
		}
		$this->exigirPermisoCfg(MICFG_PORTALWEB, !empty($registroPw) ? 'u' : 'w');

		if ($modo === 'unidad' || $modo === 'refaccion') {
			$claveModelo = strClean($_POST['clave_modelo'] ?? '');

			if (empty($claveModelo)) {
				echo json_encode(['status' => false, 'msg' => 'Falta el SKU / clave del modelo']);
				die();
			}

			$anio = intval($_POST['anio'] ?? 0);
			if ($anio <= 0) {
				$anio = (int) date('Y');
			}

			$nombre = strClean($_POST['nombre'] ?? '');

			// Productos: nombre, versión y motor se toman de Ingeniería cuando la
			// ficha los tiene; si no, se respeta lo capturado a mano.
			$ing = ($modo === 'unidad') ? $this->datosIngenieriaPortal($inventarioid) : null;
			if ($ing && $ing['nombre'] !== '') {
				$nombre = $ing['nombre'];
			}

			// Precio a publicar: uno de los precios asignados al producto
			// (pestaña Precio). Si no se elige, se conserva el ya publicado.
			$idInvPrecio = intval($_POST['id_inv_precio'] ?? 0);
			$precioDealerSel = null; // se llena si el precio elegido es de la lista Precio Dealer
			if ($idInvPrecio > 0) {
				$precioSel = $this->model->selectPrecioAsignado($idInvPrecio, $inventarioid);
				if (empty($precioSel)) {
					echo json_encode(['status' => false, 'msg' => 'El precio seleccionado no está asignado a este producto o está inactivo']);
					die();
				}
				$precioPortal = (float) $precioSel['precio'];
				if (trim((string) $precioSel['cve_precio']) === Inv_inventarioModel::CVE_PRECIO_DEALER) {
					$precioDealerSel = $precioPortal;
				}
			} else {
				$precioPortal = (float) ($registroPw['precio_estimado'] ?? 0);
			}

			$publicar = !empty($_POST['web_distribuidores']);
			$estatusRadio = $_POST['estatus'] ?? '2';

			// Requisitos para publicar en el portal de distribuidores:
			//  - Precio mayor a 0 (antes se publicaban unidades en 0.00).
			//  - Unidades: línea y sublínea activas asignadas (pestaña Línea) y
			//    la sublínea con fondo de publicidad mayor a 0.
			if ($publicar) {
				$faltantes = $this->requisitosPublicarPortal($modo, $inventarioid, $precioPortal);
				if (!empty($faltantes)) {
					echo json_encode([
						'status' => false,
						'msg' => 'No se puede publicar en el portal. Falta: ' . implode(' ', $faltantes),
						'faltantes' => $faltantes,
					], JSON_UNESCAPED_UNICODE);
					die();
				}
			}

			if (!$publicar) {
				$estadoFinal = 0;
			} elseif ($estatusRadio == '2') {
				$estadoFinal = 2;
			} else {
				$estadoFinal = 1;
			}

			// Imagen principal (caratula) - opcional, se sube junto con el formulario
			// principal. Es distinta de las imagenes adicionales (evidencias) que se
			// suben aparte en la galeria (web_unidades_imagenes / wms_refacciones_portalweb_imagenes).
			$rutaCaratulaNueva = $this->guardarArchivoCaratula($modo, $inventarioid);

			$data = [
				'inventarioid' => $inventarioid,
				'modelo' => $nombre,
				'clave_modelo' => $claveModelo,
				'nombre' => $nombre,
				'descripcion' => strClean($_POST['descripcion'] ?? ''),
				'marca' => strClean($_POST['marca'] ?? ''),
				'stock' => $this->model->getStockTotalAuto($inventarioid),
				'precio_estimado' => $precioPortal,
				'estado' => $estadoFinal,
			];

			// Version, motor y año solo aplican a Producto (unidad ensamblada);
			// Refaccion no los usa.
			if ($modo === 'unidad') {
				// web_unidades.marca es FK a la sublínea asignada en la pestaña
				// Línea; no se toma lo que venga del formulario.
				$data['marca'] = $this->marcaSublineaId($inventarioid);
				$data['version'] = ($ing && $ing['version'] !== '') ? $ing['version'] : strClean($_POST['version'] ?? '');
				$data['motor'] = ($ing && $ing['motor'] !== '') ? $ing['motor'] : strClean($_POST['motor'] ?? '');
				$data['anio'] = $anio;
			}

			if ($modo === 'unidad') {
				$unidad = $this->model->getWebUnidadByInventario($inventarioid);

				if (!empty($unidad)) {
					$idunidad = (int) $unidad['idunidad'];
					$resp = $this->model->updateWebUnidad($idunidad, $data);

					if ($resp && $rutaCaratulaNueva !== null) {
						$rutaCaratulaAnterior = $unidad['imagen_caratula'] ?? '';

						if (!empty($rutaCaratulaAnterior) && $rutaCaratulaAnterior !== $rutaCaratulaNueva) {
							$rutaRelativaAnterior = (strpos($rutaCaratulaAnterior, 'Assets/') === 0)
								? substr($rutaCaratulaAnterior, strlen('Assets/'))
								: $rutaCaratulaAnterior;
							$rutaCaratulaAnteriorAbsoluta = __DIR__ . "/../Assets/" . $rutaRelativaAnterior;

							if (file_exists($rutaCaratulaAnteriorAbsoluta)) {
								@unlink($rutaCaratulaAnteriorAbsoluta);
							}
						}

						$this->model->updateImagenCaratulaWebUnidad($idunidad, $rutaCaratulaNueva);
					}
				} else {
					$data['imagen_caratula'] = $rutaCaratulaNueva ?? '';
					$idunidad = $this->model->insertWebUnidad($data);
					$resp = $idunidad;
				}

				// Precio Dealer: si se eligió de la lista Precio Dealer se guarda en
				// precio_dealer; si la unidad es nueva, se toma el Precio Dealer
				// asignado al producto (si tiene).
				if ($resp) {
					if ($precioDealerSel !== null) {
						$this->sincronizarPrecioDealerPortal($inventarioid, $precioDealerSel);
					} elseif (empty($unidad)) {
						$dealerAuto = $this->model->getPrecioDealerAuto($inventarioid);
						if ($dealerAuto !== null) {
							$this->sincronizarPrecioDealerPortal($inventarioid, $dealerAuto);
						}
					}
				}

				echo json_encode([
					'status' => $resp ? true : false,
					'msg' => $resp ? 'Configuración de portal web guardada' : 'Error al guardar la configuración de portal web',
					'idunidad' => $idunidad,
				]);
				die();
			}

			// Modo refaccion
			$config = $this->model->getPortalWebRefaccionByInventario($inventarioid);

			if (!empty($config)) {
				$idportalweb = (int) $config['idportalweb'];
				$resp = $this->model->updatePortalWebRefaccion($idportalweb, $data);

				if ($resp && $rutaCaratulaNueva !== null) {
					$rutaCaratulaAnterior = $config['imagen_caratula'] ?? '';

					if (!empty($rutaCaratulaAnterior) && $rutaCaratulaAnterior !== $rutaCaratulaNueva) {
						$rutaRelativaAnterior = (strpos($rutaCaratulaAnterior, 'Assets/') === 0)
							? substr($rutaCaratulaAnterior, strlen('Assets/'))
							: $rutaCaratulaAnterior;
						$rutaCaratulaAnteriorAbsoluta = __DIR__ . "/../Assets/" . $rutaRelativaAnterior;

						if (file_exists($rutaCaratulaAnteriorAbsoluta)) {
							@unlink($rutaCaratulaAnteriorAbsoluta);
						}
					}

					$this->model->updateImagenCaratulaPortalWebRefaccion($idportalweb, $rutaCaratulaNueva);
				}
			} else {
				$data['imagen_caratula'] = $rutaCaratulaNueva ?? '';
				$idportalweb = $this->model->insertPortalWebRefaccion($data);
				$resp = $idportalweb;
			}

			echo json_encode([
				'status' => $resp ? true : false,
				'msg' => $resp ? 'Configuración de portal web guardada' : 'Error al guardar la configuración de portal web',
				'idportalweb' => $idportalweb,
			]);
			die();
		}

		echo json_encode(['status' => false, 'msg' => 'Este tipo de elemento no tiene Portal Web']);
		die();
	}

	public function subirImagenPortalWeb()
	{
		$this->exigirPermisoFotos('w');
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($_POST['inventarioid'] ?? 0);

		if ($inventarioid <= 0) {
			echo json_encode(['status' => false, 'msg' => 'Inventario inválido']);
			die();
		}

		if (empty($_FILES['imagenes']['name'][0])) {
			echo json_encode(['status' => false, 'msg' => 'No se recibió ninguna imagen']);
			die();
		}

		$maxImagenes = 5;
		$modo = $this->tipoPortalWeb($inventarioid);

		if ($modo === 'unidad') {
			$unidad = $this->model->getWebUnidadByInventario($inventarioid);

			if (empty($unidad)) {
				$unidad = $this->crearWebUnidadBorrador($inventarioid);
			}

			if (empty($unidad)) {
				echo json_encode(['status' => false, 'msg' => 'No se pudo crear el registro de portal web del producto']);
				die();
			}

			$idunidad = (int) $unidad['idunidad'];
			// Toda foto de unidad pertenece a un color (ya no hay galería
			// general). El máximo de fotos es por color.
			$idUnidadColor = $this->idUnidadColorSolicitado($idunidad);
			if ($idUnidadColor === null) {
				echo json_encode(['status' => false, 'msg' => 'Selecciona el color de las fotos. Si la unidad no tiene colores, márcalos en "Colores de la unidad".'], JSON_UNESCAPED_UNICODE);
				die();
			}
			$actuales = $this->model->countImagenesWebUnidad($idunidad, $idUnidadColor);
			$nuevas = count(array_filter($_FILES['imagenes']['name']));

			if ($actuales + $nuevas > $maxImagenes) {
				echo json_encode(['status' => false, 'msg' => "Solo puedes tener máximo {$maxImagenes} fotos por color"], JSON_UNESCAPED_UNICODE);
				die();
			}

			$ruta = __DIR__ . "/../Assets/uploads/unidades_web/img_slider/";

			// [DevSecOps] Permisos 0750: Solo el owner (www-data) y el grupo pueden leer/escribir.
			if (!is_dir($ruta) && !mkdir($ruta, 0750, true) && !is_dir($ruta)) {
				echo json_encode(['status' => false, 'msg' => 'No se pudo crear el directorio de destino']);
				die();
			}

			$subidas = 0;
			$orden = $this->model->siguienteOrdenImagenWebUnidad($idunidad, $idUnidadColor) - 1;
			// La principal es una sola por modelo (galería general): las fotos
			// de color nunca se marcan como principales
			$yaTienePrincipal = $idUnidadColor !== null
				|| $this->model->tienePrincipalImagenWebUnidad($idunidad, null);

			foreach ($_FILES['imagenes']['tmp_name'] as $key => $tmp) {

				if ($_FILES['imagenes']['error'][$key] === 0) {

					$nombreOriginal = $_FILES['imagenes']['name'][$key];
					if (!$this->esImagenPermitida($nombreOriginal)) {
						continue;
					}
					$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
					$fecha = date("Ymd_His") . "_" . substr(microtime(), 2, 3);
					$nombreArchivo = "unidad_" . $idunidad . "_" . $fecha . "." . $ext;

					$destino = $ruta . $nombreArchivo;
					$rutaRelativa = "Assets/uploads/unidades_web/img_slider/" . $nombreArchivo;

					if (move_uploaded_file($tmp, $destino)) {
						$orden++;
						$esPrincipal = (!$yaTienePrincipal) ? 1 : 0;

						$this->model->insertImagenWebUnidad($idunidad, $nombreOriginal, $nombreArchivo, $rutaRelativa, $orden, $esPrincipal, $idUnidadColor);

						if ($esPrincipal) {
							$yaTienePrincipal = true;
						}

						$subidas++;
					} else {
						error_log("❌ Error al mover archivo (unidades_web/img_slider): " . $tmp);
					}
				}
			}

			echo json_encode([
				'status' => $subidas > 0,
				'msg' => $subidas > 0 ? "Se subieron {$subidas} imagen(es)" : 'No se pudo subir ninguna imagen',
				'imagenes' => $this->model->selectImagenesWebUnidad($idunidad, $idUnidadColor)
			], JSON_UNESCAPED_UNICODE);
			die();
		}

		if ($modo === 'refaccion') {
			$config = $this->model->getPortalWebRefaccionByInventario($inventarioid);

			if (empty($config)) {
				echo json_encode(['status' => false, 'msg' => 'Primero guarda la configuración de portal web antes de subir imágenes']);
				die();
			}

			$idportalweb = (int) $config['idportalweb'];
			$actuales = $this->model->countImagenesPortalWebRefaccion($idportalweb);
			$nuevas = count(array_filter($_FILES['imagenes']['name']));

			if ($actuales + $nuevas > $maxImagenes) {
				echo json_encode(['status' => false, 'msg' => "Solo puedes tener máximo {$maxImagenes} evidencias"]);
				die();
			}

			$ruta = __DIR__ . "/../Assets/uploads/portalweb_imagenes/";

			// [DevSecOps] Permisos 0750: Solo el owner (www-data) y el grupo pueden leer/escribir.
			if (!is_dir($ruta) && !mkdir($ruta, 0750, true) && !is_dir($ruta)) {
				echo json_encode(['status' => false, 'msg' => 'No se pudo crear el directorio de destino']);
				die();
			}

			$subidas = 0;
			$orden = $actuales;
			$yaTienePrincipal = false;

			foreach ($this->model->selectImagenesPortalWebRefaccion($idportalweb) as $img) {
				if ((int) $img['es_principal'] === 1) {
					$yaTienePrincipal = true;
				}
			}

			foreach ($_FILES['imagenes']['tmp_name'] as $key => $tmp) {

				if ($_FILES['imagenes']['error'][$key] === 0) {

					$nombreOriginal = $_FILES['imagenes']['name'][$key];
					if (!$this->esImagenPermitida($nombreOriginal)) {
						continue;
					}
					$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
					$fecha = date("Ymd_His") . "_" . substr(microtime(), 2, 3);
					$nombreArchivo = "refaccion_" . $idportalweb . "_" . $fecha . "." . $ext;

					$destino = $ruta . $nombreArchivo;
					$rutaRelativa = "uploads/portalweb_imagenes/" . $nombreArchivo;

					if (move_uploaded_file($tmp, $destino)) {
						$orden++;
						$esPrincipal = (!$yaTienePrincipal) ? 1 : 0;

						$this->model->insertImagenPortalWebRefaccion($idportalweb, $nombreOriginal, $nombreArchivo, $rutaRelativa, $orden, $esPrincipal);

						if ($esPrincipal) {
							$yaTienePrincipal = true;
						}

						$subidas++;
					} else {
						error_log("❌ Error al mover archivo (portalweb refaccion): " . $tmp);
					}
				}
			}

			echo json_encode([
				'status' => $subidas > 0,
				'msg' => $subidas > 0 ? "Se subieron {$subidas} imagen(es)" : 'No se pudo subir ninguna imagen',
				'imagenes' => $this->model->selectImagenesPortalWebRefaccion($idportalweb)
			], JSON_UNESCAPED_UNICODE);
			die();
		}

		echo json_encode(['status' => false, 'msg' => 'Este tipo de elemento no tiene Portal Web']);
		die();
	}

	public function eliminarCaratulaPortalWeb()
	{
		$this->exigirPermisoFotos('d');
		header('Content-Type: application/json; charset=utf-8');

		$inventarioid = intval($_POST['inventarioid'] ?? 0);

		if ($inventarioid <= 0) {
			echo json_encode(['status' => false, 'msg' => 'Inventario inválido']);
			die();
		}

		$modo = $this->tipoPortalWeb($inventarioid);

		if ($modo === 'unidad') {
			$unidad = $this->model->getWebUnidadByInventario($inventarioid);

			if (empty($unidad)) {
				echo json_encode(['status' => false, 'msg' => 'No se encontró la unidad']);
				die();
			}

			$idRegistro = (int) $unidad['idunidad'];
			$rutaCaratula = $unidad['imagen_caratula'] ?? '';
		} elseif ($modo === 'refaccion') {
			$config = $this->model->getPortalWebRefaccionByInventario($inventarioid);

			if (empty($config)) {
				echo json_encode(['status' => false, 'msg' => 'No se encontró la refacción']);
				die();
			}

			$idRegistro = (int) $config['idportalweb'];
			$rutaCaratula = $config['imagen_caratula'] ?? '';
		} else {
			echo json_encode(['status' => false, 'msg' => 'Este tipo de elemento no tiene Portal Web']);
			die();
		}

		if (empty($rutaCaratula)) {
			echo json_encode(['status' => false, 'msg' => 'Este registro no tiene imagen principal']);
			die();
		}

		$rutaRelativa = (strpos($rutaCaratula, 'Assets/') === 0)
			? substr($rutaCaratula, strlen('Assets/'))
			: $rutaCaratula;
		$rutaAbsoluta = __DIR__ . "/../Assets/" . $rutaRelativa;

		if (file_exists($rutaAbsoluta)) {
			@unlink($rutaAbsoluta);
		}

		if ($modo === 'unidad') {
			$resp = $this->model->updateImagenCaratulaWebUnidad($idRegistro, '');
		} else {
			$resp = $this->model->updateImagenCaratulaPortalWebRefaccion($idRegistro, '');
		}

		echo json_encode([
			'status' => $resp ? true : false,
			'msg' => $resp ? 'Imagen principal eliminada' : 'Error al eliminar la imagen principal',
		]);
		die();
	}

	// ruta_archivo de la galería se guarda como "Assets/uploads/..." (igual que la
	// carátula). Los registros viejos pueden venir sin el prefijo "Assets/".
	private function rutaAbsolutaPortalWeb(string $rutaArchivo): string
	{
		$relativa = (strpos($rutaArchivo, 'Assets/') === 0)
			? substr($rutaArchivo, strlen('Assets/'))
			: $rutaArchivo;
		return __DIR__ . "/../Assets/" . $relativa;
	}

	public function deleteImagenPortalWeb()
	{
		$this->exigirPermisoFotos('d');
		header('Content-Type: application/json; charset=utf-8');

		// El modo se distingue por el nombre del campo recibido, para no
		// mezclar los ids de dos tablas independientes (web_unidades_imagenes
		// vs wms_refacciones_portalweb_imagenes, cada una con su propio autoincrement).
		if (isset($_POST['idfotoportalweb'])) {
			$id = intval($_POST['idfotoportalweb']);

			if ($id <= 0) {
				echo json_encode(['status' => false, 'msg' => 'ID de imagen inválido']);
				die();
			}

			$imagen = $this->model->selectImagenPortalWebRefaccion($id);

			if (!$imagen) {
				echo json_encode(['status' => false, 'msg' => 'No se encontró la imagen']);
				die();
			}

			$idportalweb = (int) $imagen['idportalweb'];
			$eraPrincipal = (int) $imagen['es_principal'] === 1;
			$ruta = $this->rutaAbsolutaPortalWeb($imagen['ruta_archivo']);

			if (file_exists($ruta)) {
				@unlink($ruta);
			}

			$resp = $this->model->deleteImagenPortalWebRefaccion($id);

			if ($resp && $eraPrincipal) {
				$restantes = $this->model->selectImagenesPortalWebRefaccion($idportalweb);

				if (!empty($restantes)) {
					$nuevaPrincipal = $restantes[0];
					$this->model->marcarPrincipalImagenPortalWebRefaccion((int) $nuevaPrincipal['idfotoportalweb'], $idportalweb);
				}
			}

			echo json_encode([
				'status' => $resp ? true : false,
				'msg' => $resp ? 'Imagen eliminada' : 'Error al eliminar la imagen',
				'imagenes' => $this->model->selectImagenesPortalWebRefaccion($idportalweb)
			], JSON_UNESCAPED_UNICODE);
			die();
		}

		$id = intval($_POST['idimagen'] ?? 0);

		if ($id <= 0) {
			echo json_encode(['status' => false, 'msg' => 'ID de imagen inválido']);
			die();
		}

		$imagen = $this->model->selectImagenWebUnidad($id);

		if (!$imagen) {
			echo json_encode(['status' => false, 'msg' => 'No se encontró la imagen']);
			die();
		}

		$idunidad = (int) $imagen['idunidad'];
		$idUnidadColor = self::idUnidadColorDe($imagen);
		$eraPrincipal = (int) $imagen['es_principal'] === 1;

		$ruta = $this->rutaAbsolutaPortalWeb($imagen['ruta_archivo']);

		if (file_exists($ruta)) {
			@unlink($ruta);
		}

		$resp = $this->model->deleteImagenWebUnidad($id);

		// Si era la principal (solo existe en la galería general) se reasigna
		if ($resp && $eraPrincipal && $idUnidadColor === null) {
			$this->model->asegurarPrincipalImagenWebUnidad($idunidad, null);
		}

		echo json_encode([
			'status' => $resp ? true : false,
			'msg' => $resp ? 'Imagen eliminada' : 'Error al eliminar la imagen',
			'imagenes' => $this->model->selectImagenesWebUnidad($idunidad, $idUnidadColor)
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	// Reemplaza el archivo de una foto de la galería de un Producto (unidad),
	// conservando su posición y si es la principal. Usado por "Fotos portal".
	public function reemplazarImagenPortalWeb()
	{
		$this->exigirPermisoFotos('u');
		header('Content-Type: application/json; charset=utf-8');

		$idimagen = intval($_POST['idimagen'] ?? 0);
		$imagen = $idimagen > 0 ? $this->model->selectImagenWebUnidad($idimagen) : null;

		if (empty($imagen)) {
			echo json_encode(['status' => false, 'msg' => 'No se encontró la foto']);
			die();
		}

		if (empty($_FILES['imagen']['tmp_name']) || $_FILES['imagen']['error'] !== 0 || !$this->esImagenPermitida($_FILES['imagen']['name'])) {
			echo json_encode(['status' => false, 'msg' => 'Selecciona una imagen válida (jpg, png, webp o gif)']);
			die();
		}

		$idunidad = (int) $imagen['idunidad'];
		$ruta = __DIR__ . "/../Assets/uploads/unidades_web/img_slider/";

		// [DevSecOps] Permisos 0750: Solo el owner (www-data) y el grupo pueden leer/escribir.
		if (!is_dir($ruta) && !mkdir($ruta, 0750, true) && !is_dir($ruta)) {
			echo json_encode(['status' => false, 'msg' => 'No se pudo crear el directorio de destino']);
			die();
		}

		$nombreOriginal = $_FILES['imagen']['name'];
		$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
		$fecha = date("Ymd_His") . "_" . substr(microtime(), 2, 3);
		$nombreArchivo = "unidad_" . $idunidad . "_" . $fecha . "." . $ext;

		if (!move_uploaded_file($_FILES['imagen']['tmp_name'], $ruta . $nombreArchivo)) {
			error_log("❌ Error al mover archivo (reemplazo unidades_web/img_slider): " . $_FILES['imagen']['tmp_name']);
			echo json_encode(['status' => false, 'msg' => 'No se pudo guardar la foto']);
			die();
		}

		$rutaRelativa = "Assets/uploads/unidades_web/img_slider/" . $nombreArchivo;
		$resp = $this->model->updateArchivoImagenWebUnidad($idimagen, $nombreOriginal, $nombreArchivo, $rutaRelativa);

		if ($resp) {
			$rutaAnterior = $this->rutaAbsolutaPortalWeb($imagen['ruta_archivo']);
			if (file_exists($rutaAnterior)) {
				@unlink($rutaAnterior);
			}
		} else {
			@unlink($ruta . $nombreArchivo);
		}

		echo json_encode([
			'status' => $resp ? true : false,
			'msg' => $resp ? 'Foto reemplazada' : 'Error al reemplazar la foto',
			'imagenes' => $this->model->selectImagenesWebUnidad($idunidad, self::idUnidadColorDe($imagen))
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	public function marcarImagenPrincipalPortalWeb()
	{
		$this->exigirPermisoFotos('u');
		header('Content-Type: application/json; charset=utf-8');

		if (isset($_POST['idfotoportalweb'])) {
			$id = intval($_POST['idfotoportalweb']);

			if ($id <= 0) {
				echo json_encode(['status' => false, 'msg' => 'ID de imagen inválido']);
				die();
			}

			$imagen = $this->model->selectImagenPortalWebRefaccion($id);

			if (!$imagen) {
				echo json_encode(['status' => false, 'msg' => 'No se encontró la imagen']);
				die();
			}

			$idportalweb = (int) $imagen['idportalweb'];

			$this->model->marcarPrincipalImagenPortalWebRefaccion($id, $idportalweb);

			echo json_encode([
				'status' => true,
				'msg' => 'Imagen marcada como principal',
				'imagenes' => $this->model->selectImagenesPortalWebRefaccion($idportalweb)
			], JSON_UNESCAPED_UNICODE);
			die();
		}

		$idimagen = intval($_POST['idimagen'] ?? 0);

		if ($idimagen <= 0) {
			echo json_encode(['status' => false, 'msg' => 'ID de imagen inválido']);
			die();
		}

		$imagen = $this->model->selectImagenWebUnidad($idimagen);

		if (!$imagen) {
			echo json_encode(['status' => false, 'msg' => 'No se encontró la imagen']);
			die();
		}

		$idunidad = (int) $imagen['idunidad'];
		$idUnidadColor = self::idUnidadColorDe($imagen);

		// La principal es una sola por modelo: solo fotos de la galería general
		if ($idUnidadColor !== null) {
			echo json_encode(['status' => false, 'msg' => 'Solo una foto de la galería general puede ser la principal'], JSON_UNESCAPED_UNICODE);
			die();
		}

		$this->model->marcarPrincipalImagenWebUnidad($idimagen, $idunidad, null);

		echo json_encode([
			'status' => true,
			'msg' => 'Imagen marcada como principal',
			'imagenes' => $this->model->selectImagenesWebUnidad($idunidad, $idUnidadColor)
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	// "Fotos portal": pasa una foto ya subida de una galería a otra (general
	// <-> color, o entre colores) sin volver a subir el archivo. Sirve para
	// acomodar por color las fotos que ya estaban en la galería general.
	public function moverImagenColorPortalWeb()
	{
		$this->exigirPermisoFotos('u');
		header('Content-Type: application/json; charset=utf-8');

		$idimagen = intval($_POST['idimagen'] ?? 0);
		$imagen = $idimagen > 0 ? $this->model->selectImagenWebUnidad($idimagen) : null;

		if (empty($imagen)) {
			echo json_encode(['status' => false, 'msg' => 'No se encontró la foto']);
			die();
		}

		$idunidad = (int) $imagen['idunidad'];
		$origen = self::idUnidadColorDe($imagen);
		$destino = $this->idUnidadColorSolicitado($idunidad);

		if ($destino === null) {
			echo json_encode(['status' => false, 'msg' => 'Selecciona el color destino'], JSON_UNESCAPED_UNICODE);
			die();
		}

		if ($origen === $destino) {
			echo json_encode(['status' => false, 'msg' => 'La foto ya está en esa galería'], JSON_UNESCAPED_UNICODE);
			die();
		}

		if ($this->model->countImagenesWebUnidad($idunidad, $destino) >= 5) {
			echo json_encode(['status' => false, 'msg' => 'La galería destino ya tiene el máximo de 5 fotos'], JSON_UNESCAPED_UNICODE);
			die();
		}

		$resp = $this->model->moverImagenWebUnidad($idimagen, $idunidad, $destino);

		// Si era la principal (galería general), la general toma otra
		if ($resp && (int) $imagen['es_principal'] === 1 && $origen === null) {
			$this->model->asegurarPrincipalImagenWebUnidad($idunidad, null);
		}

		echo json_encode([
			'status' => $resp,
			'msg' => $resp ? 'Foto movida' : 'No se pudo mover la foto',
		], JSON_UNESCAPED_UNICODE);
		die();
	}


	// ================= CANTIDADES =================

	public function getCantidadesProducto()
	{
		$this->exigirPermisoCfg(MICFG_CANTIDADES, 'r');
		if ($_POST) {

			$inventarioid = intval($_POST['inventarioid']);

			$arrData = $this->model->selectCantidadesProducto($inventarioid);

			echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
			die();
		}
	}

	public function getAlmacenesProducto()
	{
		$this->exigirPermisoCfg(MICFG_CANTIDADES, 'r');
		if ($_POST) {

			$inventarioid = intval($_POST['inventarioid']);

			$arrData = $this->model->selectAlmacenesProducto($inventarioid);

			echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
			die();
		}
	}

	public function getVinesProducto()
	{
		$this->exigirPermisoCfg(MICFG_VINES, 'r');
		if ($_POST) {

			$inventarioid = intval($_POST['inventarioid']);

			$arrData = $this->model->selectVinesProducto($inventarioid);

			$lote = [];
			$orden = [];

			foreach ($arrData as $row) {

				$row['estado'] = ($row['estado'] == 1)
					? '<span class="badge bg-success">Disponible</span>'
					: (($row['estado'] == 3)
						? '<span class="badge bg-secondary">Facturado</span>'
						: '<span class="badge bg-danger">Tatuado</span>');

				if ($row['tipo_generacion'] === 'lote') {
					$lote[] = $row;
				} else {
					$orden[] = $row;
				}
			}

			echo json_encode([
				"lote" => $lote,
				"orden" => $orden
			], JSON_UNESCAPED_UNICODE);
			die();
		}
	}
}
