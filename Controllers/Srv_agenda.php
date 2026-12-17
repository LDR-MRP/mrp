<?php

class Srv_agenda extends Controllers
{
    public function __construct()
    {
        parent::__construct();
        getPermisos(SRV_AGENDA);
    }

    public function Srv_agenda()
    {
        $this->index();
    }

    public function index()
    {
        $this->views->getView($this, '../Srv_agenda/index', [
            'page_tag' => 'Agenda del taller',
            'page_title' => 'Agenda del taller',
            'page_name' => 'Agenda del taller',
            'page_functions_js' => 'servicios/agenda/index.js',
        ]);
    }
}
