<?php
class Inv_captura_vin extends Controllers
{
	public function __construct()
	{
		parent::__construct();
		if (session_status() === PHP_SESSION_NONE) {
		    session_start();
		}
		//session_regenerate_id(true);
		if (empty($_SESSION['login'])) {
			header('Location: ' . base_url() . '/login');
			die();
		}
		getPermisos(MICAPTURAVIN);
		// Se libera el candado de la sesión: este módulo solo LEE $_SESSION.
		// Sin esto, las llamadas AJAX de la pantalla se atienden una por una.
		session_write_close();

		$this->service = new Inv_captura_vinService();
		$this->service->model = $this->model; //  importante
	}


	public function Inv_captura_vin()
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			header("Location:" . base_url() . '/dashboard');
			exit;
		}
		$data['page_tag'] = "Captura de vin";
		// Permisos del módulo para la pantalla (crear = w, editar = u)
		$data['permisos'] = [
			'w' => !empty($_SESSION['permisosMod']['w']),
			'u' => !empty($_SESSION['permisosMod']['u']),
		];
		$data['page_title'] = "Captura de vin";
		$data['page_name'] = "Captura de vin";
		// Parámetros del glosario: permiso propio (módulo MIGLOSARIOVIN)
		$data['glosario_permisos'] = self::permisosGlosario();
		// Captura de modelos NIV + parámetros del glosario (catálogos y reglas)
		$data['page_functions_js'] = ["modulos/functions_inv_captura_vin.js", "modulos/functions_inv_glosario_vin.js"];
		$this->views->getView($this, "inv_captura_vin", $data);
	}



	public function store()
	{
		try {
			$data = $_POST;

			// Permisos: alta (sin id) requiere 'w'; edición (con id) requiere 'u'
			$esEdicion = !empty($data['id']);
			$permiso = $esEdicion ? 'u' : 'w';
			if (empty($_SESSION['permisosMod'][$permiso])) {
				echo json_encode([
					"status" => false,
					"success" => false,
					"msg" => $esEdicion ? "No tiene permiso para editar modelos NIV" : "No tiene permiso para crear modelos NIV",
					"message" => $esEdicion ? "No tiene permiso para editar modelos NIV" : "No tiene permiso para crear modelos NIV",
				], JSON_UNESCAPED_UNICODE);
				die();
			}

			$request = $this->service->store($data);

			echo json_encode($request, JSON_UNESCAPED_UNICODE);
		} catch (Exception $e) {
			echo json_encode([
				"status" => false,
				"msg" => $e->getMessage()
			]);
		}
		die();
	}
	public function getAniosVin()
	{
		$arrData = $this->model->selectAniosVin();
		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	// Todo lo que la pantalla necesita al abrir, en UNA sola llamada
	// (antes eran 7: 6 catálogos + el listado de modelos NIV)
	public function getInicial()
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			echo json_encode(["success" => false, "data" => null]);
			die();
		}
		echo json_encode([
			"success" => true,
			"data" => [
				"modelos" => $this->service->modelosConCalculo(),
				"productos" => $this->model->selectModelosInventario(),
				"fabricantes" => $this->model->selectFabricantes(),
				"tipos_vehiculo" => $this->model->selectTiposVehiculo(),
				"tipos_motor" => $this->model->selectTiposMotor(),
				"plantas" => $this->model->selectPlantas(),
				"anios" => $this->model->selectAniosVin(),
				// Reglas de rango activas (pos. 5, 7 y 8): la pantalla arma la
				// vista previa con ellas; el backend vuelve a calcular al guardar
				"reglas" => $this->model->selectReglasRango(true),
			],
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getModelosVin()
	{
		$request = $this->service->getAll();
		echo json_encode($request, JSON_UNESCAPED_UNICODE);
		die();
	}
	public function getFabricantes()
	{
		$arrData = $this->model->selectFabricantes();

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getTiposVehiculo()
	{
		$arrData = $this->model->selectTiposVehiculo();

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getTiposMotor()
	{
		$arrData = $this->model->selectTiposMotor();

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getPlantas()
	{
		$arrData = $this->model->selectPlantas();

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getModelosInventario()
	{
		$arrData = $this->model->selectModelosInventario();

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	// Datos de Ingeniería para precargar el NIV base al elegir el modelo
	public function getDatosIngenieria()
	{
		$request = $this->service->getDatosIngenieria($_GET['id_inventario'] ?? 0);
		echo json_encode($request, JSON_UNESCAPED_UNICODE);
		die();
	}

	// Historial de cambios del VIN base (modelo del glosario)
	public function getHistorial()
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			echo json_encode(["success" => false, "data" => []]);
			die();
		}
		$request = $this->service->getHistorial($_GET['id'] ?? 0);
		echo json_encode($request, JSON_UNESCAPED_UNICODE);
		die();
	}

	/*
	|--------------------------------------------------------------------------
	| PARÁMETROS DEL GLOSARIO VIN
	|--------------------------------------------------------------------------
	*/

	public function getParametros()
	{
		if (empty(self::permisosGlosario()['r'])) {
			echo json_encode(["success" => false, "data" => null, "message" => "Sin permiso"]);
			die();
		}
		echo json_encode($this->glosarioService()->getParametros(), JSON_UNESCAPED_UNICODE);
		die();
	}

	public function guardarParametro()
	{
		try {
			$request = $this->glosarioService()->guardar($_POST, self::permisosGlosario());
			echo json_encode($request, JSON_UNESCAPED_UNICODE);
		} catch (Exception $e) {
			error_log('Inv_captura_vin::guardarParametro: ' . $e->getMessage());
			echo json_encode(["success" => false, "message" => "Ocurrió un error al guardar el parámetro"], JSON_UNESCAPED_UNICODE);
		}
		die();
	}

	public function getHistorialParametro()
	{
		if (empty(self::permisosGlosario()['r'])) {
			echo json_encode(["success" => false, "data" => []]);
			die();
		}
		$request = $this->glosarioService()->getHistorial($_GET['catalogo'] ?? '', $_GET['id'] ?? 0);
		echo json_encode($request, JSON_UNESCAPED_UNICODE);
		die();
	}

	/**
	 * Permisos del rol sobre "Parámetros del glosario VIN" (módulo propio,
	 * se asigna en Roles › Permisos). getPermisos() ya dejó en
	 * $_SESSION['permisos'] los de todos los módulos del rol.
	 * Si la constante no existe en el Config del servidor, nadie tiene acceso.
	 */
	private static function permisosGlosario(): array
	{
		if (!defined('MIGLOSARIOVIN')) {
			return ['r' => 0, 'w' => 0, 'u' => 0, 'd' => 0];
		}
		$m = MIGLOSARIOVIN;
		return [
			'r' => hasPermissions($m, 'r') ? 1 : 0,
			'w' => hasPermissions($m, 'w') ? 1 : 0,
			'u' => hasPermissions($m, 'u') ? 1 : 0,
			'd' => hasPermissions($m, 'd') ? 1 : 0,
		];
	}

	private function glosarioService(): Inv_glosario_vinService
	{
		$service = new Inv_glosario_vinService();
		$service->model = $this->model;
		return $service;
	}
}
