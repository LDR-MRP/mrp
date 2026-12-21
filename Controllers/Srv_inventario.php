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

        $this->views->getView($this, '../Srv_inventario/index', [
            'page_tag' => 'Almacén',
            'page_title' => 'Almacén',
            'page_name' => 'Almacén',
        ]);
    }
}
