<?php
/**
 * IMPORTACIONES > Recepción de contenedores (sin OC).
 * Se separó de Inv_recepcion (antes era la pestaña "Contenedores").
 * Permiso propio: módulo MIMPCONTENEDORES (89).
 * Tablas: wms_recepcion_contenedores, _detalle, _archivos, _hallazgos;
 *         imp_avisos_llegada, _rutas, _contenedores (avisos de llegada).
 */
class Imp_contenedores extends Controllers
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
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['login'])) {
            header('Location: ' . base_url() . '/login');
            die();
        }
        // 89 = MIMPCONTENEDORES (Config.php); respaldo por si el Config local no la tiene
        getPermisos(defined('MIMPCONTENEDORES') ? MIMPCONTENEDORES : 89);
    }

    public function Imp_contenedores()
    {
        if (empty($_SESSION['permisosMod']['r'])) {
            header('Location: ' . base_url() . '/dashboard');
            die();
        }
        $data['page_tag'] = "Recepción de contenedores";
        $data['page_title'] = "Recepción de contenedores";
        $data['page_name'] = "Contenedores";
        $data['page_functions_js'] = ["modulos/functions_imp_avisos.js", "modulos/functions_imp_contenedores.js"];
        $this->views->getView($this, "imp_contenedores", $data);
    }

    /** Lectura (r) o escritura (w) del módulo; responde JSON si no tiene permiso */
    private function requierePermiso(string $tipo)
    {
        if (empty($_SESSION['permisosMod'][$tipo])) {
            $this->responder(false, "No tienes permiso para esta acción en Recepción de contenedores.");
        }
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
        $this->requierePermiso('r');
        $this->json([
            'almacenes'   => $this->model->selectAlmacenesActivos(),
            'proveedores' => $this->model->selectProveedoresActivos(),
        ]);
    }

    public function getContenedores()
    {
        $this->requierePermiso('r');
        $this->json($this->model->selectContenedores());
    }

    public function getContenedor($id)
    {
        $this->requierePermiso('r');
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
        $this->requierePermiso('r');
        $q = strtoupper(trim($_GET['q'] ?? ''));
        if (mb_strlen($q) < 3) {
            $this->json([]);
        }
        $this->json($this->model->buscarVinesOrigen($q, intval($_GET['contenedor'] ?? 0)));
    }

    public function buscarProductos()
    {
        $this->requierePermiso('r');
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
        $this->requierePermiso('w');
        $id        = intval($_POST['idcontenedor'] ?? 0);
        $usuarioId = intval($_SESSION['idUser'] ?? 0);

        $previo = $id > 0 ? $this->model->getContenedor($id) : null;
        if ($id > 0 && empty($previo)) {
            $this->responder(false, "El contenedor no existe.");
        }
        // El contenedor se registra primero en un aviso de llegada; al recibirlo se elige de ese aviso.
        // Una vez registrado, el número de contenedor ya no cambia.
        $idAvisoCont = null;
        if ($id <= 0) {
            $idAvisoCont = intval($_POST['id_aviso_contenedor'] ?? 0);
            $ac = $idAvisoCont > 0 ? $this->model->getContenedorAviso($idAvisoCont) : null;
            if (empty($ac)) {
                $this->responder(false, "Selecciona el contenedor de un aviso de llegada. Si no aparece, primero registra el aviso de llegada.");
            }
            if (!empty($ac['idcontenedor'])) {
                $this->responder(false, "El contenedor {$ac['numero_contenedor']} de ese aviso ya tiene una recepción.");
            }
            $numero = $ac['numero_contenedor'];
            $cargaAviso = $ac['carga'] ?? null;
        } else {
            $numero = $previo['numero_contenedor'];
            $cargaAviso = $previo['carga_aviso'] ?? null;
        }
        // Cabina o chasis: la define el aviso de llegada (recepciones anteriores conservan la suya).
        // El VIN origen y el producto se capturan en la revisión (etapa 2).
        $tipoCarga = in_array($cargaAviso, ['cabina', 'chasis'], true)
            ? $cargaAviso
            : (!empty($previo['tipo_carga']) ? $previo['tipo_carga'] : ($_POST['tipo_carga'] ?? ''));
        if (!in_array($tipoCarga, ['cabina', 'chasis'], true)) {
            $this->responder(false, "El aviso de llegada no indica si el contenedor trae cabina o chasis. Corrígelo en el aviso.");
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

        $dup = $this->model->getContenedorAbiertoPorNumero($numero, $id);
        if (!empty($dup)) {
            $this->responder(false, "El contenedor {$numero} ya tiene una recepción abierta ({$dup['folio']}).");
        }

        $apertura = ($_POST['apertura'] ?? '0') === '1';
        $obsApertura = trim($_POST['obs_apertura'] ?? '');

        $proveedor = intval($_POST['id_proveedor'] ?? 0);
        $datos = [
            'id_aviso_contenedor' => $idAvisoCont,
            'numero_contenedor' => $numero,
            'tipo_carga'        => $tipoCarga,
            'sello'             => $estadoSello === 'sin_sello' ? null : mb_substr($sello, 0, 50),
            'estado_sello'      => $estadoSello,
            'referencia'        => mb_substr(trim($_POST['referencia'] ?? ''), 0, 100) ?: null,
            'id_proveedor'      => $proveedor > 0 ? $proveedor : null,
            'almacenid'         => $almacenid,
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
        $this->requierePermiso('w');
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
        // VIN origen (módulo de VIN, no campo abierto; fuera los tatuados) y producto de la pieza
        $idSerie = intval($_POST['id_numeros_serie'] ?? 0);
        $mismoVin = intval($cont['id_numeros_serie'] ?? 0) === $idSerie && $idSerie > 0;
        $asoc = $this->model->getVinOrigen($idSerie, !$mismoVin);
        if (empty($asoc)) {
            $this->responder(false, "Selecciona el VIN origen de la lista. Debe estar asociado en el módulo de VIN y no estar tatuado.");
        }
        $vin = strtoupper(trim($asoc['vin_origen']));
        $dupVin = $this->model->getContenedorPorVin($vin, $componente, $id);
        if (!empty($dupVin)) {
            $this->responder(false, "La {$componente} del VIN origen {$vin} ya se registró en el contenedor {$dupVin['numero_contenedor']} ({$dupVin['folio']}).");
        }
        $producto = $this->model->getProductoActivo(intval($_POST['inventarioid'] ?? 0));
        if (empty($producto)) {
            $this->responder(false, "Selecciona el producto de la {$componente}.");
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
            $this->model->updateVinContenedor($id, $vin, intval($asoc['id_numeros_serie']));
            $this->model->upsertComponente($id, $componente, $producto['idinventario'], $producto['cve_articulo'], $vin);
            $det = $this->model->getComponente($id, $componente);
            if (empty($det)) throw new RuntimeException("No se pudo registrar la pieza.");
            $this->model->guardarRevisionComponente($det['iddetalle'], $resultado, trim($_POST['observaciones'] ?? '') ?: null, $usuarioId);
            $this->model->reemplazarHallazgos($id, $det['iddetalle'], $vin, $componente, $hallazgos, $usuarioId);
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
        $this->requierePermiso('w');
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
        $this->requierePermiso('w');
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
        if (empty($det) && $estatus !== 'no_conforme') {
            $this->responder(false, "Falta la revisión: captura el VIN origen y el producto en la etapa 2.");
        }
        // No conforme antes de la revisión: se cierra sin mover inventario (no hay pieza identificada)
        if (empty($det)) {
            if ($this->model->finalizarContenedor($id, $estatus, $almacenid, $motivo, $usuarioId) !== 1) {
                $this->responder(false, "La recepción ya fue cerrada por otro usuario.");
            }
            $alm = $this->model->getAlmacenActivo($almacenid);
            $this->json([
                'status' => true,
                'msg'    => "El contenedor {$cont['numero_contenedor']} quedó como no conforme (" . ($alm['descripcion'] ?? 'almacén') . "). "
                          . "No se movió inventario porque la pieza aún no se había identificado.",
            ]);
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
            error_log("Imp_contenedores::finalizar {$cont['folio']}: " . $e->getMessage());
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
       AVISOS DE LLEGADA
       Formato del agente aduanal (Flete marítimo FCL - Aviso de llegada):
       encabezado (embarque, consolidado, fecha, transportista + nombre e
       identificación de quien entrega, referencias, bultos), información de
       la ruta (tramos) y contenedores (contenedor, sello, tipo, peso, volumen, bultos).
       Cada contenedor del aviso se recibe después en la recepción física.
    ========================================================= */
    private const DIR_AVISOS = __DIR__ . "/../Assets/uploads/importaciones/avisos/";

    public function getAvisos()
    {
        $this->requierePermiso('r');
        try {
            $this->json($this->model->selectAvisos());
        } catch (Throwable $e) {
            error_log("Imp_contenedores::getAvisos " . $e->getMessage());
            $this->json(['status' => false, 'msg' => 'Error de base de datos: ' . $e->getMessage()]);
        }
    }

    public function getAviso($id)
    {
        $this->requierePermiso('r');
        $id = intval($id);
        $aviso = $this->model->getAviso($id);
        if (empty($aviso)) {
            $this->responder(false, "El aviso de llegada no existe.");
        }
        $this->json([
            'status'       => true,
            'aviso'        => $aviso,
            'rutas'        => $this->model->selectRutasAviso($id),
            'contenedores' => $this->model->selectContenedoresAviso($id),
        ]);
    }

    /** Contenedores de avisos que aún no se reciben (para iniciar la recepción física) */
    public function getContenedoresPorRecibir()
    {
        $this->requierePermiso('r');
        $this->json($this->model->selectContenedoresPorRecibir());
    }

    public function guardarAviso()
    {
        $id = intval($_POST['idaviso'] ?? 0);
        $this->requierePermiso($id > 0 ? 'u' : 'w');
        $usuarioId = intval($_SESSION['idUser'] ?? 0);

        $txt = function ($k, $max) {
            $v = trim((string)($_POST[$k] ?? ''));
            return $v === '' ? null : mb_substr($v, 0, $max);
        };
        $embarque = strtoupper((string)$txt('embarque', 30));
        if ($embarque === '') {
            $this->responder(false, "Captura el número de embarque.");
        }
        $fecha = trim($_POST['fecha_aviso'] ?? '');
        $ts = $fecha !== '' ? strtotime($fecha) : false;
        if ($ts === false) {
            $this->responder(false, "Captura la fecha del aviso.");
        }
        if ($id > 0 && empty($this->model->getAviso($id))) {
            $this->responder(false, "El aviso de llegada no existe.");
        }
        if (!empty($this->model->getAvisoPorEmbarque($embarque, $id))) {
            $this->responder(false, "Ya existe un aviso de llegada con el embarque {$embarque}.");
        }

        $datos = [
            'embarque'               => $embarque,
            'consolidado'            => ($c = $txt('consolidado', 30)) !== null ? strtoupper($c) : null,
            'fecha_aviso'            => date('Y-m-d H:i:s', $ts),
            'transportista'          => $txt('transportista', 150),
            'nombre_transportista'   => $txt('nombre_transportista', 150),
            'identificacion_oficial' => $txt('identificacion_oficial', 100),
            'numeros_referencia'     => $txt('numeros_referencia', 255),
            'bultos'                 => $txt('bultos', 100),
            'observaciones'          => $txt('observaciones', 2000),
        ];

        // ---- Ruta (tramos) ----
        $rutas = [];
        $fechaRuta = function ($v) {
            $v = trim((string)$v);
            if ($v === '') return null;
            $t = strtotime($v);
            return $t === false ? null : date('Y-m-d', $t);
        };
        foreach ((array)json_decode($_POST['rutas'] ?? '[]', true) as $r) {
            $r = is_array($r) ? $r : [];
            $limpio = [
                'modo'            => mb_substr(trim((string)($r['modo'] ?? '')), 0, 50) ?: null, // campo abierto
                'buque'           => mb_substr(trim((string)($r['buque'] ?? '')), 0, 100) ?: null,
                'viaje'           => mb_substr(trim((string)($r['viaje'] ?? '')), 0, 50) ?: null,
                'imo'             => mb_substr(trim((string)($r['imo'] ?? '')), 0, 20) ?: null,
                'transportista'   => mb_substr(trim((string)($r['transportista'] ?? '')), 0, 150) ?: null,
                'puerto_carga'    => mb_substr(trim((string)($r['puerto_carga'] ?? '')), 0, 120) ?: null,
                'puerto_descarga' => mb_substr(trim((string)($r['puerto_descarga'] ?? '')), 0, 120) ?: null,
                'etd'             => $fechaRuta($r['etd'] ?? ''),
                'eta'             => $fechaRuta($r['eta'] ?? ''),
                'atd'             => $fechaRuta($r['atd'] ?? ''),
                'ata'             => $fechaRuta($r['ata'] ?? ''),
            ];
            if (count(array_filter($limpio, function ($x) { return $x !== null; })) > 0) {
                $rutas[] = $limpio;
            }
        }

        // ---- Contenedores ----
        $numero = function ($v) {
            return $v === '' || $v === null ? null : round(floatval(str_replace(',', '', (string)$v)), 3);
        };
        $conts = [];
        $vistos = [];
        foreach ((array)json_decode($_POST['contenedores'] ?? '[]', true) as $c) {
            $c = is_array($c) ? $c : [];
            $num = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($c['numero_contenedor'] ?? '')));
            if ($num === '') continue;
            if (!preg_match('/^[A-Z]{4}[0-9]{7}$/', $num)) {
                $this->responder(false, "El contenedor {$num} no es válido: debe tener 4 letras y 7 dígitos (ej. BEAU4860190).");
            }
            if (isset($vistos[$num])) {
                $this->responder(false, "El contenedor {$num} está repetido en el aviso.");
            }
            $vistos[$num] = true;
            $carga = strtolower(trim((string)($c['carga'] ?? '')));
            if (!in_array($carga, ['cabina', 'chasis'], true)) {
                $this->responder(false, "Indica si el contenedor {$num} trae cabina o chasis.");
            }
            $otro = $this->model->getContenedorPendienteOtroAviso($num, $id);
            if (!empty($otro)) {
                $this->responder(false, "El contenedor {$num} ya está en el aviso {$otro['embarque']} y todavía no se recibe.");
            }
            $conts[] = [
                'idavisocont'       => intval($c['idavisocont'] ?? 0),
                'numero_contenedor' => $num,
                'carga'             => $carga,
                'sello'             => mb_substr(strtoupper(trim((string)($c['sello'] ?? ''))), 0, 50) ?: null,
                'tipo'              => mb_substr(strtoupper(trim((string)($c['tipo'] ?? ''))), 0, 30) ?: null,
                'peso'              => $numero($c['peso'] ?? ''),
                'volumen'           => $numero($c['volumen'] ?? ''),
                'bultos'            => mb_substr(strtoupper(trim((string)($c['bultos'] ?? ''))), 0, 30) ?: null,
            ];
        }
        if (!$conts) {
            $this->responder(false, "Agrega al menos un contenedor al aviso.");
        }

        $nuevo = $id <= 0;
        $pdo = $this->model->getConexion();
        try {
            $pdo->beginTransaction();
            if ($nuevo) {
                $id = intval($this->model->insertAviso($datos, $usuarioId));
                if (!$id) throw new RuntimeException("No se pudo registrar el aviso de llegada.");
            } else {
                $this->model->updateAviso($id, $datos);
            }
            $this->model->reemplazarRutas($id, $rutas);

            // Los contenedores que ya tienen recepción física no se cambian ni se quitan
            $actuales = [];
            foreach ($this->model->selectContenedoresAviso($id) as $a) {
                $actuales[intval($a['idavisocont'])] = $a;
            }
            $enviados = [];
            foreach ($conts as $c) {
                $idc = $c['idavisocont'];
                if ($idc > 0 && isset($actuales[$idc])) {
                    $enviados[$idc] = true;
                    $a = $actuales[$idc];
                    if (!empty($a['idcontenedor']) && $a['numero_contenedor'] !== $c['numero_contenedor']) {
                        throw new RuntimeException("El contenedor {$a['numero_contenedor']} ya se recibió ({$a['folio']}); no se puede cambiar su número.");
                    }
                    if (!empty($a['idcontenedor']) && !empty($a['tipo_carga']) && $a['tipo_carga'] !== $c['carga']) {
                        throw new RuntimeException("El contenedor {$a['numero_contenedor']} ya se recibió como {$a['tipo_carga']} ({$a['folio']}); no se puede cambiar a {$c['carga']}.");
                    }
                    $this->model->updateContenedorAviso($idc, $c);
                } else {
                    $this->model->insertContenedorAviso($id, $c);
                }
            }
            foreach ($actuales as $idc => $a) {
                if (isset($enviados[$idc])) continue;
                if (!empty($a['idcontenedor'])) {
                    throw new RuntimeException("El contenedor {$a['numero_contenedor']} ya se recibió ({$a['folio']}); no se puede quitar del aviso.");
                }
                $this->model->deleteContenedorAviso($idc);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log("Imp_contenedores::guardarAviso {$embarque}: " . $e->getMessage());
            $msg = $e instanceof RuntimeException ? $e->getMessage() : "No se pudo guardar el aviso de llegada. Detalle: " . $e->getMessage();
            $this->responder(false, $msg);
        }

        $this->guardarArchivoAviso($id, 'aviso', 'archivo_aviso');
        $this->guardarArchivoAviso($id, 'identificacion', 'archivo_identificacion');

        $this->json([
            'status'  => true,
            'idaviso' => $id,
            'msg'     => $nuevo ? "Aviso de llegada {$embarque} registrado con " . count($conts) . " contenedor(es)." : "Aviso de llegada {$embarque} actualizado.",
        ]);
    }

    public function eliminarAviso()
    {
        $this->requierePermiso('d');
        $id = intval($_POST['idaviso'] ?? 0);
        $aviso = $this->model->getAviso($id);
        if (empty($aviso)) {
            $this->responder(false, "El aviso de llegada no existe.");
        }
        foreach ($this->model->selectContenedoresAviso($id) as $a) {
            if (!empty($a['idcontenedor'])) {
                $this->responder(false, "No se puede eliminar: el contenedor {$a['numero_contenedor']} ya tiene recepción ({$a['folio']}).");
            }
        }
        $this->model->eliminarAviso($id);
        $this->responder(true, "Aviso de llegada {$aviso['embarque']} eliminado.");
    }

    /** Un archivo por campo: el PDF del aviso o la identificación de quien entrega */
    private function guardarArchivoAviso($id, $campo, $input)
    {
        if (empty($_FILES[$input]['tmp_name']) || is_array($_FILES[$input]['tmp_name'])) return;
        $nombre = basename($_FILES[$input]['name']);
        $partes = array_map('strtolower', explode('.', $nombre));
        if (array_intersect($partes, self::EXT_DOCS_BLOQUEADAS)) return;
        if (!file_exists(self::DIR_AVISOS)) {
            mkdir(self::DIR_AVISOS, 0777, true);
        }
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($nombre, PATHINFO_EXTENSION))) ?: 'bin';
        $final = uniqid($campo === 'aviso' ? 'avl_' : 'avid_') . "_" . time() . "." . $ext;
        if (move_uploaded_file($_FILES[$input]['tmp_name'], self::DIR_AVISOS . $final)) {
            $this->model->updateArchivoAviso($id, $campo, $final, $nombre);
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
