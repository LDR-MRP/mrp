<?php

class Srv_indicadores extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_ORDENES);
        if (defined('SRV_TARIFAS')) {
            getPermisos(SRV_TARIFAS);
        }
    }

    public function Srv_indicadores()
    {
        $this->index();
    }

    public function index()
    {
        if (empty($_SESSION['permisos'][SRV_ORDENES]['r']) || !defined('SRV_TARIFAS')
            || empty($_SESSION['permisos'][SRV_TARIFAS]['r'])) {
            http_response_code(403);
            exit('Acceso restringido.');
        }

        $this->views->getView($this, '../Srv_indicadores/index', [
            'page_tag' => 'Indicadores',
            'page_title' => 'Indicadores',
            'page_name' => 'Indicadores',
            'page_functions_js' => 'servicios/indicadores/index.js',
        ]);
    }
}
