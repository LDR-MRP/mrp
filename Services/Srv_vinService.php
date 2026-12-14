<?php

class Srv_vinService
{
    private Srv_vinConsultaModel $model;

    public function __construct(?Srv_vinConsultaModel $model = null)
    {
        $this->model = $model ?? new Srv_vinConsultaModel();
    }

    /** No confunde una falla de consulta con un VIN inexistente. */
    public function lookup(string $vin): ?array
    {
        if (strlen($vin) !== 17) {
            throw new InvalidArgumentException(json_encode(['vin' => 'Debe tener 17 caracteres.']));
        }
        $row = $this->model->findByVin($vin);
        if (!$row) {
            return null;
        }
        return [
            'vin' => $row['numero_serie'],
            'marca' => $row['marca'], 'modelo' => $row['modelo'],
            'anio' => $row['anio'] === null ? null : (int)$row['anio'], 'color' => $row['color'],
            'id_numeros_serie' => (int)$row['id_numeros_serie'],
            'estado_wms' => (int)$row['estado_wms'], 'descripcion' => $row['descripcion'],
        ];
    }

    public function history(string $vin, array $user): ServiceResponse
    {
        return (new Srv_ordenesService(vinService: $this))->byVin($vin, $user);
    }
}
