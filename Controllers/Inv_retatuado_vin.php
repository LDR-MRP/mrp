<?php
/**
 * Retatuado de VIN — MAQUETA (solo interfaz, sin base de datos).
 * Pantallas para presentar la propuesta: retatuar un VIN, bitácora de
 * retatuados y cadena de VINs de una unidad. Los datos son de ejemplo.
 * Usa el permiso de Captura vin (MICAPTURAVIN) mientras se define el módulo.
 */
class Inv_retatuado_vin extends Controllers
{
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
		getPermisos(MICAPTURAVIN);
		session_write_close();
	}

	private function vista(string $vista, string $titulo)
	{
		if (empty($_SESSION['permisosMod']['r'])) {
			header("Location:" . base_url() . '/dashboard');
			die();
		}
		$data['page_tag'] = $titulo;
		$data['page_title'] = $titulo;
		$data['page_name'] = $titulo;
		$this->views->getView($this, $vista, $data);
	}

	// /inv_retatuado_vin
	public function Inv_retatuado_vin()
	{
		$this->vista("inv_retatuado_vin", "Retatuado de VIN");
	}

	// /inv_retatuado_vin/bitacora
	public function bitacora()
	{
		$this->vista("bitacora", "Bitácora de retatuados");
	}

	// /inv_retatuado_vin/cadena
	public function cadena()
	{
		$this->vista("cadena", "Cadena de VINs");
	}
}
