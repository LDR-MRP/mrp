<?php

class Srv_tarifas extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_TARIFAS);
    }

    public function Srv_tarifas()
    {
        $this->index();
    }

    public function index()
    {
        if (empty($_SESSION['permisos'][SRV_TARIFAS]['r'])) {
            http_response_code(403);
            exit('Acceso restringido.');
        }

        $this->views->getView($this, '../Srv_tarifas/index', [
            'page_tag' => 'Tarifas',
            'page_title' => 'Tarifas',
            'page_name' => 'Tarifas',
            'page_functions_js' => 'servicios/tarifas/index.js',
        ]);
    }
}
