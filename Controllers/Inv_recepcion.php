<?php
class Inv_recepcion extends Controllers
{
    /** Extensiones permitidas para fotos por producto y documentos generales */
    private const EXT_FOTOS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic'];
    /** Documentos: se acepta cualquier tipo excepto ejecutables / scripts del servidor */
    private const EXT_DOCS_BLOQUEADAS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht',
        'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'sh', 'bash', 'exe', 'bat', 'cmd',
        'msi', 'dll', 'vbs', 'ps1', 'js', 'html', 'htm', 'shtml', 'svg', 'htaccess', 'htpasswd', 'ini'
    ];

    public function __construct()
    {
        parent::__construct();
        session_start();
        getPermisos(COM_COMPRAS);
    }

    public function create()
    {
        $this->views->getView(
            $this,
            "../Inv_recepcion/create",
            [
                'page_tag' => "Recepción",
                'page_title' => "Recepción",
                'page_name' => "Recepción",
                'page_functions_js' => "functions_inv_recepcion_create.js",
            ]
        );

        if (empty($_SESSION['login'])) {
            header('Location: ' . base_url() . '/login');
            die();
        }

        getPermisos(MIRECEPCION);
    }

    public function Inv_recepcion()
    {
        $data['page_tag'] = "Recepciones";
        $data['page_title'] = "Recepciones";
        $data['page_name'] = "Recepción";
        $data['page_functions_js'] = [
            "modulos/functions_inv_recepcion.js",
            "modulos/functions_inv_recepcion_contenedores.js",
        ];

        $this->views->getView($this, "inv_recepcion", $data);
    }

    /* =========================================================
       CONSULTAS
    ========================================================= */
    public function getOrdenesRecepcion()
    {
        $this->json($this->model->selectOrdenesRecepcion());
    }

    public function getOrdenesCompraPendientes() { $this->json($this->model->selectOrdenesCompraPendientes()); }
    public function getOrdenesActivas()          { $this->json($this->model->selectOrdenesActivas()); }
    public function getOrdenesAbiertas()         { $this->json($this->model->selectOrdenesAbiertas()); }
    public function getOrdenesParciales()        { $this->json($this->model->selectOrdenesParciales()); }
    public function getOrdenesCerradas()         { $this->json($this->model->selectOrdenesCerradas()); }

    public function getDetalleOC($idCompra)
    {
        $this->json($this->model->selectDetalleOC(intval($idCompra)));
    }

    public function getHeaderOC($idCompra)
    {
        $this->json($this->model->selectHeaderOC(intval($idCompra)));
    }

    public function getHistorialRecepcion($idCompra)
    {
        $this->json($this->model->selectHistorialRecepcion(intval($idCompra)));
    }

    public function getRecepcionCompra($idCompra)
    {
        $this->json($this->model->getRecepcionByCompra(intval($idCompra)));
    }

    public function getEvidenciasProducto()
    {
        $this->json($this->model->getEvidenciasProducto(
            intval($_GET['recepcionid'] ?? 0),
            intval($_GET['inventarioid'] ?? 0)
        ));
    }

    public function getDocumentosRecepcion()
    {
        $this->json($this->model->getDocumentosRecepcion(intval($_GET['recepcionid'] ?? 0)));
    }

    /* =========================================================
       REGISTRAR RECEPCIÓN (parcial o total)
       - Acepta OCs en_transito / recibida_parcial (y 'cerrada' legado)
       - Al terminar actualiza la OC: recibida_parcial o recibida
         (el cierre de la OC lo hace Compras, no Almacén)
    ========================================================= */
    public function setRecepcion()
    {
        $idCompra  = intval($_POST['compraid'] ?? 0);
        $usuarioId = intval($_SESSION['idUser'] ?? 0);
        $folioOC   = 'OC-' . $idCompra;

        if ($idCompra <= 0) {
            $this->responder(false, "Selecciona una orden de compra válida.");
        }

        $oc = $this->model->getOrdenCompra($idCompra);
        if (empty($oc)) {
            $this->responder(false, "La orden de compra {$folioOC} no existe.");
        }

        if (!in_array($oc['estatus'], Inv_recepcionModel::OC_RECIBIBLES, true)) {
            $msg = $oc['estatus'] === 'emitida'
                ? "La {$folioOC} aún no está en tránsito. Compras debe marcarla como \"En tránsito\" para poder recibirla."
                : "La {$folioOC} está en estatus \"{$oc['estatus']}\" y no puede recibirse.";
            $this->responder(false, $msg);
        }

        $recepcion = $this->model->getRecepcionByCompra($idCompra);
        if (!empty($recepcion) && $recepcion['estatus'] === 'cerrada') {
            $this->responder(false, "La recepción de la {$folioOC} ya está cerrada y no puede modificarse.");
        }

        $almacenid = intval($oc['almacenid'] ?? 0);
        if ($almacenid <= 0) {
            $this->responder(false, "La {$folioOC} no tiene almacén destino asignado.");
        }

        $detalle = json_decode($_POST['detalle'] ?? '[]', true);
        if (!is_array($detalle)) {
            $this->responder(false, "El detalle de la recepción no es válido.");
        }
        $observaciones = trim($_POST['observaciones'] ?? '');

        // ---------- Validación en servidor contra lo pendiente ----------
        $pendientes = [];
        $solicitado = [];
        foreach ($this->model->selectDetalleOC($idCompra) as $row) {
            $pendientes[intval($row['inventarioid'])] = floatval($row['cantidad_pendiente']);
            $solicitado[intval($row['inventarioid'])] = floatval($row['cantidad_solicitada']);
        }

        $partidas = [];
        $totalPiezas = 0;
        foreach ($detalle as $item) {
            $cantidad = round(floatval($item['cantidad_recibida'] ?? 0), 4);
            if ($cantidad <= 0) continue;

            $inv    = intval($item['inventarioid'] ?? 0);
            $codigo = trim($item['codigo'] ?? '');

            if (!isset($pendientes[$inv])) {
                $this->responder(false, "El producto {$codigo} no pertenece a la {$folioOC}.");
            }
            if ($cantidad > $pendientes[$inv] + 0.0001) {
                $this->responder(false, "La cantidad de {$codigo} ({$cantidad}) excede lo pendiente por recibir ({$pendientes[$inv]}).");
            }

            $partidas[] = [
                'inventarioid'        => $inv,
                'codigo'              => $codigo,
                'lote'                => trim($item['lote'] ?? ''),
                'cantidad_solicitada' => $solicitado[$inv],
                'cantidad_recibida'   => $cantidad,
                'observaciones'       => trim($item['observaciones'] ?? ''),
            ];
            $totalPiezas += $cantidad;
        }

        if (empty($partidas)) {
            $this->responder(false, "Debes capturar al menos una cantidad recibida.");
        }

        // ---------- Transacción: recepción + inventario + estatus OC ----------
        $pdo = $this->model->getConexion();
        $completa = false;
        $recepcionid = 0;

        try {
            $pdo->beginTransaction();

            if (empty($recepcion)) {
                $recepcionid = $this->model->insertRecepcion($idCompra, $observaciones, $usuarioId);
            } else {
                $recepcionid = $recepcion['idrecepcion'];
                $this->model->updateRecepcionHeader($recepcionid, $observaciones);
            }

            $numeroMovimiento = 'RC-' . str_pad($recepcionid, 6, '0', STR_PAD_LEFT);

            foreach ($partidas as $item) {
                $this->model->insertDetalleRecepcion(
                    $recepcionid,
                    $item['inventarioid'],
                    $item['codigo'],
                    $item['lote'],
                    $item['cantidad_solicitada'],
                    $item['cantidad_recibida'],
                    $item['observaciones']
                );

                $detalleCompra = $this->model->getDetalleCompraProducto($idCompra, $item['inventarioid']);
                $costoUnitario = floatval($detalleCompra['costo_unitario'] ?? 0);

                $multi = $this->model->getMultiAlmacen($item['inventarioid'], $almacenid);
                if ($multi) {
                    $this->model->updateExistenciaMultiAlmacen($multi['idmultialmacen'], $item['cantidad_recibida']);
                } else {
                    $this->model->insertMultiAlmacen($item['inventarioid'], $almacenid, $item['cantidad_recibida']);
                }

                $existencia = $this->model->getExistenciaActual($item['inventarioid'], $almacenid);

                $this->model->insertMovimientoInventario(
                    $item['inventarioid'],
                    $almacenid,
                    $numeroMovimiento,
                    $folioOC,
                    $item['cantidad_recibida'],
                    $costoUnitario,
                    floatval($existencia['existencia'] ?? 0)
                );
            }

            $completa = $this->model->recepcionCompleta($idCompra);

            $this->model->updateRecepcionStatus($recepcionid, $completa ? 'cerrada' : 'parcial');
            $this->model->updateOrdenCompraEstatus($idCompra, $completa ? 'recibida' : 'recibida_parcial', $usuarioId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Inv_recepcion::setRecepcion {$folioOC}: " . $e->getMessage());
            $this->responder(false, "No se pudo registrar la recepción. No se afectó el inventario. Detalle: " . $e->getMessage());
        }

        // ---------- Archivos (después del commit) ----------
        $this->guardarDocumentos($recepcionid);
        $this->guardarEvidencias($recepcionid);

        // ---------- Bitácora de la OC ----------
        $estatusOC = $completa ? 'recibida' : 'recibida_parcial';
        try {
            $ocModel = new Com_ordenCompraModel();
            $ocModel->logAudit(
                $idCompra,
                AuditAction::RECEIVED,
                "Recepción en almacén " . 'RC-' . str_pad($recepcionid, 6, '0', STR_PAD_LEFT)
                    . ". Piezas recibidas: {$totalPiezas}. Estatus OC: {$estatusOC}",
                $usuarioId
            );
        } catch (Throwable $e) {
            error_log("Inv_recepcion auditoría {$folioOC}: " . $e->getMessage());
        }

        $this->json([
            "status"            => true,
            "msg"               => $completa
                ? "Recepción completa. La {$folioOC} quedó como RECIBIDA."
                : "Recepción parcial registrada. La {$folioOC} queda como RECIBIDA PARCIAL.",
            "idcompra"          => $idCompra,
            "recepcionid"       => $recepcionid,
            "estatus_recepcion" => $completa ? 'cerrada' : 'parcial',
            "estatus_oc"        => $estatusOC,
        ]);
    }

    /* =========================================================
       RECEPCIÓN DE CONTENEDORES (sin OC)
       Un contenedor trae CABINA o CHASIS (nunca ambos), con su VIN origen.
       Etapa 1 - Recepción del contenedor (una sola pantalla):
                 alta + inspección exterior (sello, evidencias)
                 + apertura (cómo viene la carga, evidencias)
       Etapa 2 - Revisión de la cabina o del chasis.
       - Detalle leve (golpe, rayón...) => bandera ligada al VIN origen;
         la pieza entra igual a su almacén destino.
       - Problema del contenedor completo => no conforme / cuarentena.
       Inventario al cerrar: 1 pieza del componente, lote = VIN origen, concepto RCT.
    ========================================================= */
    private const TIPOS_HALLAZGO = ['golpe_leve', 'rayon', 'pieza_faltante', 'pieza_danada', 'otro'];
    private const EXT_VIDEOS = ['mp4', 'mov', 'm4v', '3gp', 'webm', 'avi', 'mkv'];

    public function getCatalogosContenedor()
    {
        $this->json([
            'almacenes'   => $this->model->selectAlmacenesActivos(),
            'proveedores' => $this->model->selectProveedoresActivos(),
        ]);
    }

    public function getContenedores()
    {
        $this->json($this->model->selectContenedores());
    }

    public function getContenedor($id)
    {
        $id = intval($id);
        $header = $this->model->getContenedor($id);
        if (empty($header)) {
            $this->responder(false, "El contenedor no existe.");
        }
        $this->json([
            'status'      => true,
            'header'      => $header,
            'componentes' => $this->model->selectComponentes($id),
            'hallazgos'   => $this->model->selectHallazgos($id),
            'archivos'    => $this->model->selectArchivosContenedor($id),
        ]);
    }

    /** Busca VIN origen en las asociaciones del módulo de VIN (no es campo abierto) */
    public function buscarVinOrigen()
    {
        $q = strtoupper(trim($_GET['q'] ?? ''));
        if (mb_strlen($q) < 3) {
            $this->json([]);
        }
        $this->json($this->model->buscarVinesOrigen($q, intval($_GET['contenedor'] ?? 0)));
    }

    public function buscarProductos()
    {
        $q = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            $this->json([]);
        }
        $this->json($this->model->buscarProductosRecepcion($q));
    }

    /**
     * Etapa 1: alta del contenedor + inspección exterior (+ apertura si ya se abrió).
     * Se puede guardar varias veces mientras esté abierta.
     */
    public function guardarRecepcionContenedor()
    {
        $id        = intval($_POST['idcontenedor'] ?? 0);
        $usuarioId = intval($_SESSION['idUser'] ?? 0);

        $numero = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['numero_contenedor'] ?? ''));
        if (!preg_match('/^[A-Z]{4}[0-9]{7}$/', $numero)) {
            $this->responder(false, "El número de contenedor debe tener 4 letras y 7 dígitos (ej. MSCU1234567).");
        }
        // El VIN origen sale del módulo de VIN (asociación VIN nacional + motor + VIN origen)
        // Solo VIN no tatuados; si se conserva el que ya tenía el contenedor, no se vuelve a exigir
        $idAsoc = intval($_POST['id_asociacion'] ?? 0);
        $previo = $id > 0 ? $this->model->getContenedor($id) : null;
        $mismoVin = !empty($previo) && intval($previo['id_asociacion'] ?? 0) === $idAsoc;
        $asoc = $this->model->getVinOrigen($idAsoc, !$mismoVin);
        if (empty($asoc)) {
            $this->responder(false, "Selecciona el VIN origen de la lista. Debe estar asociado en el módulo de VIN y no estar tatuado.");
        }
        $vin = strtoupper(trim($asoc['vin_origen']));
        $tipoCarga = $_POST['tipo_carga'] ?? '';
        if (!in_array($tipoCarga, ['cabina', 'chasis'], true)) {
            $this->responder(false, "Indica si el contenedor trae cabina o chasis.");
        }
        $producto = $this->model->getProductoActivo(intval($_POST['inventarioid'] ?? 0));
        if (empty($producto)) {
            $this->responder(false, "Selecciona el producto de la {$tipoCarga}.");
        }

        $estadoSello = $_POST['estado_sello'] ?? 'integro';
        if (!in_array($estadoSello, ['integro', 'violado', 'sin_sello'], true)) {
            $estadoSello = 'integro';
        }
        $sello = trim($_POST['sello'] ?? '');
        if ($estadoSello !== 'sin_sello' && $sello === '') {
            $this->responder(false, "Captura el número de sello o marca \"Llegó sin sello\".");
        }

        $almacenid = intval($_POST['almacenid'] ?? 0);
        if ($almacenid <= 0 || empty($this->model->getAlmacenActivo($almacenid))) {
            $this->responder(false, "Selecciona el almacén destino.");
        }
        $fecha = trim($_POST['fecha_llegada'] ?? '');
        $ts = $fecha !== '' ? strtotime($fecha) : time();
        if ($ts === false) {
            $this->responder(false, "La fecha de llegada no es válida.");
        }

        $dup = $this->model->getContenedorAbiertoPorNumero($numero, $id);
        if (!empty($dup)) {
            $this->responder(false, "El contenedor {$numero} ya tiene una recepción abierta ({$dup['folio']}).");
        }
        $dupVin = $this->model->getContenedorPorVin($vin, $tipoCarga, $id);
        if (!empty($dupVin)) {
            $this->responder(false, "La {$tipoCarga} del VIN origen {$vin} ya se registró en el contenedor {$dupVin['numero_contenedor']} ({$dupVin['folio']}).");
        }

        $apertura = ($_POST['apertura'] ?? '0') === '1';
        $obsApertura = trim($_POST['obs_apertura'] ?? '');

        $proveedor = intval($_POST['id_proveedor'] ?? 0);
        $datos = [
            'numero_contenedor' => $numero,
            'vin_origen'        => $vin,
            'id_asociacion'     => intval($asoc['id_asociacion']),
            'tipo_carga'        => $tipoCarga,
            'sello'             => $estadoSello === 'sin_sello' ? null : mb_substr($sello, 0, 50),
            'estado_sello'      => $estadoSello,
            'referencia'        => mb_substr(trim($_POST['referencia'] ?? ''), 0, 100) ?: null,
            'id_proveedor'      => $proveedor > 0 ? $proveedor : null,
            'almacenid'         => $almacenid,
            'fecha_llegada'     => date('Y-m-d H:i:s', $ts),
            'observaciones'     => trim($_POST['observaciones'] ?? '') ?: null,
            'usuarioid'         => $usuarioId,
        ];

        $nuevo = $id <= 0;
        $pdo = $this->model->getConexion();
        try {
            $pdo->beginTransaction();
            if ($nuevo) {
                $id = $this->model->insertContenedor($datos, $usuarioId);
                if (!$id) throw new RuntimeException("No se pudo registrar el contenedor.");
            } else {
                $actual = $this->model->getContenedor($id);
                if (empty($actual)) throw new RuntimeException("El contenedor no existe.");
                if ($actual['estatus'] !== 'abierta') throw new RuntimeException("La recepción ya está cerrada y no se puede editar.");
                $this->model->updateContenedor($id, $datos);
            }
            $this->model->eliminarOtrosComponentes($id, $tipoCarga);
            $this->model->upsertComponente($id, $tipoCarga, $producto['idinventario'], $producto['cve_articulo'], $vin);
            if ($apertura) {
                $this->model->registrarApertura($id, $obsApertura !== '' ? $obsApertura : null, $usuarioId);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $this->responder(false, $e->getMessage());
        }

        $this->guardarArchivosContenedor($id, 'exterior', 'evid_exterior', $usuarioId);
        if ($apertura) {
            $this->guardarArchivosContenedor($id, 'apertura', 'evid_apertura', $usuarioId);
        }
        $this->guardarDocumentosContenedor($id, $usuarioId);

        $this->json([
            'status'       => true,
            'idcontenedor' => intval($id),
            'msg'          => $nuevo
                ? "Contenedor {$numero} registrado."
                : ($apertura ? "Apertura del contenedor registrada." : "Recepción del contenedor guardada."),
        ]);
    }

    /** Etapa 2: revisión de la cabina o del chasis */
    public function guardarRevisionComponente()
    {
        $id        = intval($_POST['idcontenedor'] ?? 0);
        $usuarioId = intval($_SESSION['idUser'] ?? 0);
        $cont = $this->contenedorAbierto($id);

        $componente = $cont['tipo_carga'];
        if (!in_array($componente, ['cabina', 'chasis'], true)) {
            $this->responder(false, "Indica primero si el contenedor trae cabina o chasis.");
        }
        if (empty($cont['apertura_fecha'])) {
            $this->responder(false, "Primero registra la apertura del contenedor (etapa 1).");
        }
        $det = $this->model->getComponente($id, $componente);
        if (empty($det)) {
            $this->responder(false, "El contenedor no tiene producto de {$componente}. Revisa la etapa 1.");
        }

        $resultado = ($_POST['resultado'] ?? '') === 'con_detalle' ? 'con_detalle' : 'ok';
        $hallazgos = [];
        if ($resultado === 'con_detalle') {
            foreach ((array)json_decode($_POST['hallazgos'] ?? '[]', true) as $h) {
                $tipo = in_array($h['tipo'] ?? '', self::TIPOS_HALLAZGO, true) ? $h['tipo'] : 'otro';
                $desc = trim($h['descripcion'] ?? '');
                if ($desc === '') continue;
                $hallazgos[] = ['tipo' => $tipo, 'descripcion' => mb_substr($desc, 0, 1000)];
            }
            if (empty($hallazgos)) {
                $this->responder(false, "Describe al menos un detalle encontrado en la {$componente}.");
            }
        }

        $pdo = $this->model->getConexion();
        try {
            $pdo->beginTransaction();
            $this->model->guardarRevisionComponente($det['iddetalle'], $resultado, trim($_POST['observaciones'] ?? '') ?: null, $usuarioId);
            $this->model->reemplazarHallazgos($id, $det['iddetalle'], $cont['vin_origen'], $componente, $hallazgos, $usuarioId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $this->responder(false, "No se pudo guardar la revisión: " . $e->getMessage());
        }

        $this->guardarArchivosContenedor($id, $componente, 'evid_revision', $usuarioId);

        $this->json([
            'status' => true,
            'msg'    => $resultado === 'ok'
                ? "Revisión de {$componente} guardada sin detalles."
                : "Revisión de {$componente} guardada con " . count($hallazgos) . " detalle(s) con bandera.",
        ]);
    }

    /** Cierre normal: el componente entra al almacén destino */
    public function cerrarContenedor()
    {
        $id = intval($_POST['idcontenedor'] ?? 0);
        $cont = $this->contenedorAbierto($id);

        if (empty($cont['apertura_fecha'])) {
            $this->responder(false, "Falta registrar la apertura del contenedor (etapa 1).");
        }
        $det = $this->model->getComponente($id, (string)$cont['tipo_carga']);
        if (empty($det) || $det['resultado'] === 'pendiente') {
            $this->responder(false, "Falta la revisión de la {$cont['tipo_carga']} (etapa 2).");
        }

        $this->finalizar($cont, 'cerrada', intval($cont['almacenid']), null);
    }

    /** Problema con el contenedor completo: entra a no conforme / cuarentena */
    public function enviarNoConforme()
    {
        $id = intval($_POST['idcontenedor'] ?? 0);
        $usuarioId = intval($_SESSION['idUser'] ?? 0);
        $cont = $this->contenedorAbierto($id);

        $almacen = $this->model->getAlmacenActivo(intval($_POST['almacenid'] ?? 0));
        if (empty($almacen)) {
            $this->responder(false, "Selecciona el almacén de no conforme / cuarentena.");
        }
        $motivo = trim($_POST['motivo'] ?? '');
        if ($motivo === '') {
            $this->responder(false, "Escribe el motivo por el que el contenedor no es conforme.");
        }

        $this->guardarArchivosContenedor($id, 'no_conforme', 'evid_nc', $usuarioId);
        $this->finalizar($cont, 'no_conforme', intval($almacen['idalmacen']), $motivo);
    }

    /** Da entrada al componente en $almacenid y finaliza la recepción */
    private function finalizar(array $cont, string $estatus, int $almacenid, ?string $motivo)
    {
        $id = intval($cont['idcontenedor']);
        $usuarioId = intval($_SESSION['idUser'] ?? 0);

        $det = $this->model->getComponente($id, (string)$cont['tipo_carga']);
        if (empty($det)) {
            $this->responder(false, "El contenedor no tiene producto de cabina o chasis. Complétalo en la etapa 1.");
        }
        $concepto = $this->model->getConceptoContenedor();
        if ($concepto <= 0) {
            $this->responder(false, "No existe el concepto de movimiento 'RCT'. Ejecuta la migración de contenedores.");
        }

        $inv = intval($det['inventarioid']);
        $pdo = $this->model->getConexion();
        try {
            $pdo->beginTransaction();

            // Evita doble cierre (dos tablets al mismo tiempo)
            if ($this->model->finalizarContenedor($id, $estatus, $almacenid, $motivo, $usuarioId) !== 1) {
                throw new RuntimeException("La recepción ya fue cerrada por otro usuario.");
            }

            $multi = $this->model->getMultiAlmacen($inv, $almacenid);
            if ($multi) {
                $this->model->updateExistenciaMultiAlmacen($multi['idmultialmacen'], 1);
            } else {
                $this->model->insertMultiAlmacen($inv, $almacenid, 1);
            }
            $existencia = $this->model->getExistenciaActual($inv, $almacenid);
            $this->model->insertMovimientoContenedor(
                $inv, $almacenid, $cont['folio'], $concepto, $cont['numero_contenedor'],
                (string)$cont['vin_origen'], 1, $this->model->getUltimoCosto($inv),
                floatval($existencia['existencia'] ?? 0)
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log("Inv_recepcion::finalizar {$cont['folio']}: " . $e->getMessage());
            $this->responder(false, "No se pudo cerrar la recepción. No se afectó el inventario. Detalle: " . $e->getMessage());
        }

        $alm = $this->model->getAlmacenActivo($almacenid);
        $this->json([
            'status' => true,
            'msg'    => ($estatus === 'no_conforme'
                ? "El contenedor {$cont['numero_contenedor']} se envió a "
                : "Recepción {$cont['folio']} cerrada. La {$cont['tipo_carga']} del VIN {$cont['vin_origen']} entró a ")
                . ($alm['descripcion'] ?? 'el almacén') . ".",
        ]);
    }

    private function contenedorAbierto($id)
    {
        $cont = $this->model->getContenedor($id);
        if (empty($cont)) {
            $this->responder(false, "El contenedor no existe.");
        }
        if ($cont['estatus'] !== 'abierta') {
            $this->responder(false, "La recepción {$cont['folio']} ya está cerrada.");
        }
        return $cont;
    }

    /** Evidencias (fotos y videos) del campo $campo[] en la etapa indicada */
    private function guardarArchivosContenedor($id, $etapa, $campo, $usuarioId)
    {
        if (empty($_FILES[$campo]['tmp_name']) || !is_array($_FILES[$campo]['tmp_name'])) return;

        $base = __DIR__ . "/../Assets/uploads/recepciones/contenedores/";
        if (!file_exists($base)) {
            mkdir($base, 0777, true);
        }
        foreach (array_slice($_FILES[$campo]['tmp_name'], 0, 30, true) as $k => $tmp) {
            if (empty($tmp)) continue;
            $nombre = basename($_FILES[$campo]['name'][$k]);
            $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
            if (in_array($ext, self::EXT_FOTOS, true)) {
                $tipo = 'foto';
            } elseif (in_array($ext, self::EXT_VIDEOS, true)) {
                $tipo = 'video';
            } else {
                continue;
            }
            $final = uniqid('rct_') . "_" . time() . "." . $ext;
            if (move_uploaded_file($tmp, $base . $final)) {
                $this->model->insertArchivoContenedor($id, $etapa, $tipo, $nombre, $final, $usuarioId);
            }
        }
    }

    private function guardarDocumentosContenedor($id, $usuarioId)
    {
        if (empty($_FILES['documentos']['tmp_name']) || !is_array($_FILES['documentos']['tmp_name'])) return;

        $base = __DIR__ . "/../Assets/uploads/recepciones/contenedores/";
        if (!file_exists($base)) {
            mkdir($base, 0777, true);
        }
        foreach ($_FILES['documentos']['tmp_name'] as $k => $tmp) {
            if (empty($tmp)) continue;
            $nombre = basename($_FILES['documentos']['name'][$k]);
            $partes = array_map('strtolower', explode('.', $nombre));
            if (array_intersect($partes, self::EXT_DOCS_BLOQUEADAS)) continue;
            $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($nombre, PATHINFO_EXTENSION))) ?: 'bin';
            $final = uniqid('rctdoc_') . "_" . time() . "." . $ext;
            if (move_uploaded_file($tmp, $base . $final)) {
                $this->model->insertArchivoContenedor($id, 'exterior', 'documento', $nombre, $final, $usuarioId);
            }
        }
    }

    /* =========================================================
       HELPERS
    ========================================================= */
    private function guardarDocumentos($recepcionid)
    {
        if (empty($_FILES['documentos']['name'][0])) return;

        $rutaBase = __DIR__ . "/../Assets/uploads/recepciones/documentos/";
        if (!file_exists($rutaBase)) {
            mkdir($rutaBase, 0777, true);
        }
        foreach ($_FILES['documentos']['tmp_name'] as $key => $tmp) {
            if (empty($tmp)) continue;

            $nombreOriginal = basename($_FILES['documentos']['name'][$key]);
            $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
            $extension = preg_replace('/[^a-z0-9]/', '', $extension);
            if ($extension === '') $extension = 'bin';
            // Bloquea también dobles extensiones tipo "archivo.php.pdf"
            $partes = array_map('strtolower', explode('.', $nombreOriginal));
            if (array_intersect($partes, self::EXT_DOCS_BLOQUEADAS)) continue;

            $nombreFinal = uniqid('doc_') . "_" . time() . "." . $extension;

            if (move_uploaded_file($tmp, $rutaBase . $nombreFinal)) {
                $this->model->insertDocumentoRecepcion($recepcionid, $nombreOriginal, $nombreFinal);
            }
        }
    }

    private function guardarEvidencias($recepcionid)
    {
        if (empty($_FILES['evidencias']['tmp_name']) || !is_array($_FILES['evidencias']['tmp_name'])) return;

        $rutaBase = __DIR__ . "/../Assets/uploads/recepciones/evidencias/";
        if (!file_exists($rutaBase)) {
            mkdir($rutaBase, 0777, true);
        }

        foreach ($_FILES['evidencias']['tmp_name'] as $detalleid => $files) {
            $inventarioid = intval($_POST['evidencias_meta'][$detalleid]['inventarioid'] ?? 0);
            if ($inventarioid <= 0) continue;

            foreach (array_slice((array)$files, 0, 5) as $key => $tmp) {
                if (empty($tmp)) continue;

                $nombreOriginal = $_FILES['evidencias']['name'][$detalleid][$key];
                $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
                if (!in_array($extension, self::EXT_FOTOS, true)) continue;

                $nombreArchivo = uniqid('evi_') . "_" . time() . "." . $extension;

                if (move_uploaded_file($tmp, $rutaBase . $nombreArchivo)) {
                    $this->model->insertEvidenciaRecepcion(
                        $recepcionid,
                        $inventarioid,
                        intval($detalleid),
                        $nombreArchivo,
                        'foto',
                        $nombreArchivo
                    );
                }
            }
        }
    }

    private function responder(bool $status, string $msg)
    {
        $this->json(["status" => $status, "msg" => $msg]);
    }

    private function json($data)
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        die();
    }
}
