<?php

class Inv_movalmcargamasivaModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    public function selectAlmacenesActivos(): array
    {
        $sql = "SELECT idalmacen, descripcion
            FROM wms_almacenes
            WHERE estado = 2
            ORDER BY descripcion";
        return $this->select_all($sql);
    }

    /**
     * Recibe un arreglo de claves (cve_articulo) y regresa un mapa
     * [cve_articulo => [tipo_elemento => idinventario]] solo con productos ACTIVOS.
     * La clave es única por tipo: una misma pieza puede existir como R y como C.
     */
    public function mapInventarioPorClaves(array $claves): array
    {
        if (empty($claves)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($claves), '?'));
        $sql = "SELECT idinventario, cve_articulo, tipo_elemento
            FROM wms_inventario
            WHERE estado = 2
              AND cve_articulo IN ($placeholders)";
        $rows = $this->select_all($sql, $claves);

        $map = [];
        foreach ($rows as $row) {
            $tipo = strtoupper(trim((string) $row['tipo_elemento']));
            $map[$row['cve_articulo']][$tipo] = (int) $row['idinventario'];
        }
        return $map;
    }
}
