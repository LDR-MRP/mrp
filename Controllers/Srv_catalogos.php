<?php

class Srv_catalogos extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_CATALOGOS);
    }

    public function Srv_catalogos()
    {
        $this->index();
    }

    public function index()
    {
        $this->views->getView($this, '../Srv_catalogos/index', [
            'page_tag' => 'Catálogos de servicio',
            'page_title' => 'Catálogos de servicio',
            'page_name' => 'Catálogos de servicio',
            'page_functions_js' => 'servicios/catalogos/index.js',
        ]);
    }
}
