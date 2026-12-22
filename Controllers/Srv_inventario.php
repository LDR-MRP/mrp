<?php

class Srv_inventario extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_ALMACEN);
    }

    public function Srv_inventario()
    {
        $this->index();
    }

    public function index()
    {
        if (empty($_SESSION['permisos'][SRV_ALMACEN]['r'])) {
            http_response_code(403);
            exit('Acceso restringido.');
        }

        // Mismo contexto de sesión que Inv_llaves::getPlantaFiltro().
        $scope = (new Srv_permisosService())->plantScopeFilters([
            'id' => $_SESSION['idUser'] ?? 0,
            'rolid' => $_SESSION['userData']['idrol'] ?? $_SESSION['rolid'] ?? 0,
            'plantaid' => $_SESSION['userData']['plantaid'] ?? $_SESSION['plantaid'] ?? 0,
        ]);
        $this->views->getView($this, '../Srv_inventario/index', [
            'page_tag' => 'Almacén',
            'page_title' => 'Almacén',
            'page_name' => 'Almacén',
            'plant_scope' => $scope,
        ]);
    }
}
