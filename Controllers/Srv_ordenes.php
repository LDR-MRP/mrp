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

    public function vin($params)
    {
        $vin = strtoupper(trim((string) $params));
        if (!preg_match('/^[A-Z0-9]{17}$/D', $vin)) {
            header('Location: ' . base_url() . '/srv_ordenes');
            exit;
        }

        $this->views->getView($this, '../Srv_ordenes/vin', [
            'page_tag' => 'Consulta por VIN',
            'page_title' => 'Consulta por VIN',
            'page_name' => 'Consulta por VIN',
            'vin' => $vin,
            'page_functions_js' => ['modulos/servicios/ordenes/vin.js'],
        ]);
    }

    public function show($params)
    {
        $id = (int) $params;
        if ($id < 1) {
            header('Location: ' . base_url() . '/srv_ordenes');
            exit;
        }

        $data = [
            'page_tag' => 'Detalle de OT',
            'page_title' => 'Detalle de OT',
            'page_name' => 'Detalle de OT',
            'idorden' => $id,
            'page_functions_js' => ['modulos/servicios/ordenes/show.js'],
        ];
        $this->views->getView($this, '../Srv_ordenes/show', $data);
    }
}
