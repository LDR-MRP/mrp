<?php

class Srv_ordenes extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_ORDENES);
    }

    public function Srv_ordenes()
    {
        $this->index();
    }

    public function index()
    {
        $this->views->getView($this, '../Srv_ordenes/index', [
            'page_tag' => 'Órdenes de servicio',
            'page_title' => 'Órdenes de servicio',
            'page_name' => 'Órdenes de servicio',
            'page_functions_js' => ['modulos/servicios/ordenes/index.js'],
        ]);
    }

    public function create()
    {
        $this->views->getView($this, '../Srv_ordenes/create', [
            'page_tag' => 'Nueva OT',
            'page_title' => 'Nueva OT',
            'page_name' => 'Nueva OT',
            'page_functions_js' => ['modulos/servicios/ordenes/create.js'],
        ]);
    }
}
