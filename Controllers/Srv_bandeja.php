<?php

class Srv_bandeja extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_BANDEJA);
    }

    public function Srv_bandeja()
    {
        $this->index();
    }

    public function index()
    {
        $this->views->getView($this, '../Srv_bandeja/index', [
            'page_tag' => 'Bandeja del técnico',
            'page_title' => 'Bandeja del técnico',
            'page_name' => 'Bandeja del técnico',
            'page_functions_js' => 'servicios/bandeja/index.js',
        ]);
    }
}
