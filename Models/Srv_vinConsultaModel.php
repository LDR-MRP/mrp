<?php

class Srv_vinConsultaModel extends Mysql
{
    protected string $table = 'wms_numeros_series';

    public function __construct()
    {
        parent::__construct();
    }

    /** Sin JOIN textual entre cotejamientos distintos; no modifica el WMS. */
    public function findByVin(string $vin): array|false
    {
        $statement = $this->getConexion()->prepare(
            "SELECT numero_serie FROM {$this->table} WHERE numero_serie = ? AND estado != 0 LIMIT 1"
        );
        $statement->execute([$vin]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }
}
