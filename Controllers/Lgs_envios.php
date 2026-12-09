<?php

if (!class_exists('Lgs_tarifaCalculator') && file_exists(__DIR__ . '/../Services/Lgs_tarifaCalculator.php')) {
    require_once __DIR__ . '/../Services/Lgs_tarifaCalculator.php';
}

class Lgs_envios extends Controllers
{
    use ApiResponser;

    private Lgs_enviosService $service;
    private Lgs_enviosModel $enviosModel;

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
        
        $this->service = new Lgs_enviosService();
        $this->enviosModel = new Lgs_enviosModel();
    }

    /**
     * Renderiza la vista principal de la Bandeja de Envíos
     * URL: {{base_url}}/Lgs_envios
     */
    public function Lgs_envios(): void
    {
        $catalogos = [];
        try {
            $catalogos = $this->service->getCatalogosSelect();
        } catch (Throwable $e) {}

        $this->views->getView(
            $this,
            "../Lgs_envios/index",
            [
                'page_tag' => "Envíos de Logística",
                'page_title' => "Bandeja de Envíos",
                'page_name' => "lgs_envios",
                'page_functions_js' => "functions_lgs_envios.js",
                'catalogos' => $catalogos,
            ]
        );
    }

    /**
     * Devuelve el JSON para alimentar el DataTable de envíos
     * URL: {{base_url}}/Lgs_envios/getEnvios
     */
    public function getEnvios(): void
    {
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        try {
            $esPreEnvio = intval($_GET['es_preenvio'] ?? 0) === 1 ? 1 : 0;
            $data = $this->service->getAllEnvios($esPreEnvio);
            echo json_encode($data, JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $e) {
            error_log("ERROR en Lgs_envios::getEnvios: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            echo json_encode([]);
            exit;
        }
    }

    /**
     * Devuelve los catálogos en JSON para alimentar los dropdowns del modal
     * URL: {{base_url}}/Lgs_envios/getCatalogos
     */
    public function getCatalogos(): void
    {
        try {
            $data = $this->service->getCatalogosSelect();
            echo $this->successResponse($data, "Catálogos obtenidos correctamente");
        } catch (Exception $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Guarda o actualiza la cabecera de un envío
     * URL: {{base_url}}/Lgs_envios/store
     */
    /**
     * Endpoint AJAX para obtener las sedes de un distribuidor o cliente maestro.
     * URL: {{base_url}}/Lgs_envios/getSedesByDistribuidor?id=XX&id_cliente=YY
     */
    public function getSedesByDistribuidor(): void
    {
        $idDistribuidor = intval($_GET['id'] ?? 0);
        $idCliente      = intval($_GET['id_cliente'] ?? 0);
        if ($idDistribuidor <= 0 && $idCliente <= 0) {
            echo json_encode(['status' => false, 'data' => [], 'msg' => 'ID de distribuidor/cliente inválido']);
            return;
        }

        $ubicModel = new Lgs_ubicacionesModel();
        if ($idCliente > 0) {
            if (class_exists('Lgs_clientesSyncService')) {
                try {
                    (new Lgs_clientesSyncService($ubicModel->getConexion()))->sincronizarCliente($idCliente);
                } catch (Throwable $e) {
                }
            }
            $sedes = $ubicModel->getSedesByCliente($idCliente);
        } else {
            $sedes = $ubicModel->getSedesByDistribuidor($idDistribuidor);
        }
        echo json_encode(['status' => true, 'data' => $sedes], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Endpoint AJAX para verificar si existen distancias conocidas para una secuencia de nodos.
     * Retorna si faltan distancias y cuáles son.
     * URL: {{base_url}}/Lgs_envios/verificarDistanciasRuta
     */
    public function verificarDistanciasRuta(): void
    {
        try {
            $rawInput = file_get_contents('php://input');
            $reqData  = json_decode($rawInput, true) ?: $_POST;
            $nodos    = $reqData['nodos'] ?? [];

            if (!is_array($nodos) || count($nodos) < 2) {
                echo $this->successResponse([
                    'completo'  => true,
                    'faltantes' => [],
                    'tramos'    => [],
                    'km_total'  => 0
                ], "Ruta con menos de 2 nodos.");
                return;
            }

            $modalidad = strtoupper($reqData['modalidad_calculo'] ?? $_POST['modalidad_calculo'] ?? 'ESCALONADO');
            $tipoServicio = Lgs_tarifaCalculator::normalizarModoServicio($reqData['tipo_servicio'] ?? $_POST['tipo_servicio'] ?? 'AUTOMATICO');
            $model = new Lgs_enviosModel();
            $result = $model->verificarDistanciasRuta($nodos, null, $modalidad, $tipoServicio);

            echo $this->successResponse($result, "Verificación de distancias completada");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Guarda distancias ingresadas por el usuario en la memoria progresiva (lgs_distancias).
     * URL: {{base_url}}/Lgs_envios/guardarDistanciasFaltantes
     */
    public function guardarDistanciasFaltantes(): void
    {
        try {
            $rawInput = file_get_contents('php://input');
            $reqData  = json_decode($rawInput, true) ?: $_POST;
            $distancias = $reqData['distancias'] ?? [];

            if (!is_array($distancias) || empty($distancias)) {
                echo $this->errorResponse("No se enviaron distancias para guardar.", 400);
                return;
            }

            $model = new Lgs_enviosModel();
            $db    = $model->getConexion();
            $saved = 0;

            foreach ($distancias as $d) {
                $idA = intval($d['id_ubicacion_a'] ?? 0);
                $idB = intval($d['id_ubicacion_b'] ?? 0);
                $km  = floatval($d['km'] ?? 0);

                if ($idA > 0 && $idB > 0 && $km > 0) {
                    if ($model->saveDistancia($idA, $idB, $km, $db)) {
                        $saved++;
                    }
                }
            }

            echo $this->successResponse(['guardadas' => $saved], "Distancias registradas exitosamente en la memoria progresiva.");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Guarda o actualiza la cabecera de un envío y sus nodos de ruta (Multi-Origen y Multi-Destino)
     * URL: {{base_url}}/Lgs_envios/store
     */
    public function store(): void
    {
        try {
            $userId = $_SESSION['idUser'] ?? 1;

            // Procesar nodos (nuevo formato) o paradas (formato anterior)
            $nodosRaw = $_POST['nodos'] ?? null;
            if ($nodosRaw) {
                $nodos = is_array($nodosRaw) ? $nodosRaw : (json_decode($nodosRaw, true) ?: []);
            } else {
                // Retrocompatibilidad: Origen único + array de paradas
                $idOrigen = intval($_POST['id_origen'] ?? 0);
                $paradasRaw = $_POST['paradas'] ?? '[]';
                $paradas = is_array($paradasRaw) ? $paradasRaw : (json_decode($paradasRaw, true) ?: []);
                $nodos = [];
                if ($idOrigen > 0) {
                    $nodos[] = [
                        'orden' => 0,
                        'id_ubicacion' => $idOrigen,
                        'km_tramo' => 0.00
                    ];
                }
                foreach ($paradas as $idx => $p) {
                    $nodos[] = [
                        'orden' => $idx + 1,
                        'id_ubicacion' => !empty($p['id_destino_cat']) ? intval($p['id_destino_cat']) : (!empty($p['id_ubicacion']) ? intval($p['id_ubicacion']) : null),
                        'destino_nombre_libre' => htmlspecialchars(trim($p['destino_nombre_libre'] ?? ''), ENT_QUOTES, 'UTF-8'),
                        'km_tramo' => floatval($p['km_tramo'] ?? 0),
                        'observaciones' => htmlspecialchars(trim($p['observaciones'] ?? ''), ENT_QUOTES, 'UTF-8'),
                    ];
                }
            }

            if (count($nodos) < 2) {
                echo $this->errorResponse("La ruta debe contener al menos un punto de partida y un destino.", 400);
                return;
            }

            // Validar punto de partida (Punto 1)
            $loc0 = intval($nodos[0]['id_ubicacion'] ?? 0);
            $nom0 = trim($nodos[0]['destino_nombre_libre'] ?? '');
            if ($loc0 <= 0 && empty($nom0)) {
                echo $this->errorResponse("El Punto #1 (Punto de Partida / Carga) debe tener una ubicación del catálogo seleccionada o un nombre abierto.", 400);
                return;
            }

            // Validar tramos
            for ($i = 1; $i < count($nodos); $i++) {
                $locA = intval($nodos[$i - 1]['id_ubicacion'] ?? 0);
                $locB = intval($nodos[$i]['id_ubicacion'] ?? 0);
                if ($locA > 0 && $locB > 0 && $locA === $locB) {
                    echo $this->errorResponse("El Punto #" . ($i + 1) . " no puede ser la misma ubicación que el Punto #" . $i . ". Una ruta no puede tener tramos que salgan y lleguen al mismo punto.", 400);
                    return;
                }

                $nomLibre = trim($nodos[$i]['destino_nombre_libre'] ?? '');
                $kmTr = floatval($nodos[$i]['km_tramo'] ?? 0);
                if ($locB <= 0 && empty($nomLibre)) {
                    echo $this->errorResponse("El Punto #" . ($i + 1) . " debe tener una ubicación del catálogo seleccionada o un nombre de punto abierto.", 400);
                    return;
                }
                if ($locB <= 0 && !empty($nomLibre) && $kmTr <= 0) {
                    echo $this->errorResponse("El Punto #" . ($i + 1) . " (\"" . $nomLibre . "\") es un punto abierto y requiere indicar los kilómetros del tramo para el cálculo del flete.", 400);
                    return;
                }

                // Si el punto anterior fue abierto, este tramo también requiere indicar KM manuales
                $nomPrevLibre = trim($nodos[$i - 1]['destino_nombre_libre'] ?? '');
                if ($locA <= 0 && !empty($nomPrevLibre) && $kmTr <= 0) {
                    echo $this->errorResponse("El tramo desde el Punto #" . $i . " (\"" . $nomPrevLibre . "\") hacia el Punto #" . ($i + 1) . " requiere indicar los kilómetros del tramo.", 400);
                    return;
                }
            }

            $model = new Lgs_enviosModel();
            $db    = $model->getConexion();
            $model->ensureDistanciasTable($db);
            $db->beginTransaction();

            // Identificar primer origen y último destino para compatibilidad
            $firstLoc = intval($nodos[0]['id_ubicacion'] ?? 0);
            $lastLoc  = intval($nodos[count($nodos) - 1]['id_ubicacion'] ?? 0);
            $lastFree = $nodos[count($nodos) - 1]['destino_nombre_libre'] ?? '';

            $idTipoTraslado = intval($_POST['id_tipo_traslado'] ?? 0);
            $idProveedor    = intval($_POST['id_proveedor'] ?? 0);
            $defaultModalidad = 'ESCALONADO';
            if ($idTipoTraslado === 1 || $idTipoTraslado === 3) {
                if ($idProveedor > 0) {
                    $stmtProv = $db->prepare("SELECT modalidad_envio_default, razon_social, nombre_comercial FROM prv_cat_proveedores WHERE id_proveedor = ?");
                    $stmtProv->execute([$idProveedor]);
                    $pRow = $stmtProv->fetch(PDO::FETCH_ASSOC);
                    if ($pRow && !empty($pRow['modalidad_envio_default'])) {
                        $defaultModalidad = strtoupper($pRow['modalidad_envio_default']);
                    } else {
                        $isTeromo = ($idProveedor === 1000000202);
                        if ($pRow) {
                            $pNom = strtoupper(($pRow['razon_social'] ?? '') . ' ' . ($pRow['nombre_comercial'] ?? ''));
                            if (strpos($pNom, 'TEROMO') !== false) {
                                $isTeromo = true;
                            }
                        }
                        $defaultModalidad = $isTeromo ? 'ESCALONADO' : 'DIRECTO';
                    }
                } else {
                    $defaultModalidad = 'DIRECTO';
                }
            }
            $modalidadCalculo = in_array($_POST['modalidad_calculo'] ?? '', ['ESCALONADO', 'DIRECTO']) ? $_POST['modalidad_calculo'] : $defaultModalidad;

            $esMontoAbierto     = intval($_POST['es_monto_abierto'] ?? 0);
            $montoPactado       = ($esMontoAbierto === 1) ? floatval($_POST['monto_pactado'] ?? 0) : null;
            $motivoMontoAbierto = ($esMontoAbierto === 1) ? htmlspecialchars(trim($_POST['motivo_monto_abierto'] ?? ''), ENT_QUOTES, 'UTF-8') : null;

            if ($esMontoAbierto === 1) {
                if ($montoPactado === null || $montoPactado <= 0) {
                    echo $this->errorResponse("Para un envío con Monto Abierto, debe especificar un monto pactado mayor a cero.", 400);
                    return;
                }
                if (empty($motivoMontoAbierto)) {
                    echo $this->errorResponse("Para un envío con Monto Abierto, debe especificar la justificación o motivo del acuerdo comercial.", 400);
                    return;
                }
            }

            $data = [
                'id_tipo_traslado' => $idTipoTraslado,
                'tipo_servicio'    => in_array($_POST['tipo_servicio'] ?? '', ['AUTOMATICO', 'FORANEO', 'SLC', 'SLL']) ? $_POST['tipo_servicio'] : 'AUTOMATICO',
                'modalidad_calculo'=> $modalidadCalculo,
                'es_monto_abierto' => $esMontoAbierto,
                'monto_pactado'    => $montoPactado,
                'motivo_monto_abierto' => $motivoMontoAbierto,
                'id_motivo'        => intval($_POST['id_motivo'] ?? 0),
                'id_proveedor'     => $idProveedor,
                'id_origen'        => $firstLoc > 0 ? $firstLoc : (intval($_POST['id_origen'] ?? 0) ?: null),
                'id_destino'       => $lastLoc > 0 ? $lastLoc : (intval($_POST['id_destino'] ?? 0) ?: null),
                'destino_nombre_libre' => !empty($lastFree) ? $lastFree : ($_POST['destino_nombre_libre'] ?? ''),
                'km_total'         => 0,
                'is_lowboy'        => intval($_POST['is_lowboy'] ?? 0),
                'madrina_con_telemetria' => intval($_POST['madrina_con_telemetria'] ?? 0),
                'confirmacion_cita_cliente' => intval($_POST['confirmacion_cita_cliente'] ?? 0),
                'contacto_confirmacion_cliente' => trim($_POST['contacto_confirmacion_cliente'] ?? ''),
                'fecha_tentativa_envio'   => !empty($_POST['fecha_tentativa_envio']) ? str_replace('T', ' ', $_POST['fecha_tentativa_envio']) : null,
                'fecha_tentativa_llegada' => !empty($_POST['fecha_tentativa_llegada']) ? str_replace('T', ' ', $_POST['fecha_tentativa_llegada']) : null,
                'observaciones'    => $_POST['observaciones'] ?? '',
            ];

            $idEnvio = intval($_POST['id_envio'] ?? 0);
            $esPreEnvio = intval($_POST['es_preenvio'] ?? 0) === 1 ? 1 : 0;
            $folioGuardado = '';

            if ($idEnvio === 0) {
                // Nuevo envío o pre-envío
                $folioGuardado = $model->generarFolioTransaccional($db, $esPreEnvio === 1);
                $data['folio']       = $folioGuardado;
                $data['es_preenvio'] = $esPreEnvio;
                $data['created_by']  = $userId;
                $idEnvio = $model->insertEnvio($db, $data);
            } else {
                // Verificar que el envío pueda ser editado (solo si está en Borrador [1] o Confirmado [8])
                $existingEnvio = $model->getEnvioCabecera($idEnvio);
                if (empty($existingEnvio)) {
                    echo $this->errorResponse("El envío a actualizar no existe.", 404);
                    return;
                }
                $esPreEnvio = intval($existingEnvio['es_preenvio'] ?? $esPreEnvio);
                $folioGuardado = (string)($existingEnvio['folio'] ?? '');
                
                $idEstadoStr = intval($existingEnvio['id_estado']);
                $canEdit = ($idEstadoStr === 1 || $idEstadoStr === 8);
                if ($idEstadoStr === 2) {
                    $estadoPlan = $model->getPlaneacionEstadoByEnvio($idEnvio);
                    if ($estadoPlan === null || $estadoPlan < 3) {
                        $canEdit = true;
                    }
                }
                
                if (!$canEdit) {
                    echo $this->errorResponse("El envío no puede ser modificado porque ya está en proceso de planeación aprobada o ejecución (Estado actual: $idEstadoStr).", 400);
                    return;
                }

                // Candado de tipo de traslado si ya tiene unidades asignadas
                if (intval($existingEnvio['id_tipo_traslado']) !== intval($data['id_tipo_traslado'])) {
                    $stmtCheckVins = $db->prepare("SELECT COUNT(*) FROM lgs_envios_vins WHERE id_envio = ?");
                    $stmtCheckVins->execute([$idEnvio]);
                    if ((int)$stmtCheckVins->fetchColumn() > 0) {
                        $db->rollBack();
                        echo $this->errorResponse("No es posible cambiar el tipo de traslado porque ya existen unidades asignadas a este envío. Debe liberar las unidades en Acomodo antes de cambiar el tipo de traslado.", 400);
                        return;
                    }
                }

                // Si estaba Confirmado (8) y lo editan, lo regresamos a Borrador (1) para que deba confirmarse de nuevo
                $newEstado = ($idEstadoStr === 8) ? 1 : $idEstadoStr;

                // Actualizar cabecera existente
                $stmtUpd = $db->prepare("UPDATE lgs_envios SET 
                                            id_estado = :id_estado,
                                            id_tipo_traslado = :id_tipo_traslado,
                                            tipo_servicio = :tipo_servicio,
                                            modalidad_calculo = :modalidad_calculo,
                                            es_monto_abierto = :es_monto_abierto,
                                            monto_pactado = :monto_pactado,
                                            motivo_monto_abierto = :motivo_monto_abierto,
                                            id_motivo = :id_motivo,
                                            id_proveedor = :id_proveedor,
                                            id_origen = :id_origen,
                                            id_destino = :id_destino,
                                            destino_nombre_libre = :destino_nombre_libre,
                                            fecha_tentativa_envio = :fecha_tentativa_envio,
                                            fecha_tentativa_llegada = :fecha_tentativa_llegada,
                                            is_lowboy = :is_lowboy,
                                            madrina_con_telemetria = :madrina_con_telemetria,
                                            confirmacion_cita_cliente = :confirmacion_cita_cliente,
                                            contacto_confirmacion_cliente = :contacto_confirmacion_cliente,
                                            observaciones = :observaciones,
                                            updated_by = :updated_by,
                                            updated_at = NOW()
                                         WHERE id_envio = :id_envio");
                $stmtUpd->execute([
                    'id_estado'        => $newEstado,
                    'id_tipo_traslado' => $data['id_tipo_traslado'],
                    'tipo_servicio'    => $data['tipo_servicio'],
                    'modalidad_calculo'=> $data['modalidad_calculo'],
                    'es_monto_abierto' => $data['es_monto_abierto'],
                    'monto_pactado'    => $data['monto_pactado'],
                    'motivo_monto_abierto' => $data['motivo_monto_abierto'],
                    'id_motivo'        => $data['id_motivo'],
                    'id_proveedor'     => $data['id_proveedor'],
                    'id_origen'        => $data['id_origen'],
                    'id_destino'       => $data['id_destino'],
                    'destino_nombre_libre' => $data['destino_nombre_libre'],
                    'fecha_tentativa_envio'   => $data['fecha_tentativa_envio'],
                    'fecha_tentativa_llegada' => $data['fecha_tentativa_llegada'],
                    'is_lowboy'        => $data['is_lowboy'],
                    'madrina_con_telemetria' => $data['madrina_con_telemetria'],
                    'confirmacion_cita_cliente' => $data['confirmacion_cita_cliente'],
                    'contacto_confirmacion_cliente' => $data['contacto_confirmacion_cliente'],
                    'observaciones'    => $data['observaciones'],
                    'updated_by'       => $userId,
                    'id_envio'         => $idEnvio
                ]);
            }

            // Guardar todos los nodos de la ruta (reemplazar anteriores)
            $model->deleteParadasEnvio($db, $idEnvio);

            $kmTotalAcumulado = 0.0;
            $hasNewCols = true;
            $nodoIdMapByIndex = [];
            $oldToNewNodoMap = [];

            foreach ($nodos as $idx => $nodo) {
                $locId = !empty($nodo['id_ubicacion']) ? intval($nodo['id_ubicacion']) : (!empty($nodo['id_destino_cat']) ? intval($nodo['id_destino_cat']) : null);
                $kmTramo = floatval($nodo['km_tramo'] ?? 0);

                // Si es tramo > 0 y no trae KM explícito, intentar resolver desde memoria
                if ($idx > 0 && $kmTramo <= 0) {
                    $prevLocId = !empty($nodos[$idx - 1]['id_ubicacion']) ? intval($nodos[$idx - 1]['id_ubicacion']) : null;
                    if ($prevLocId > 0 && $locId > 0) {
                        $distMem = $model->getDistanciaEntre($prevLocId, $locId, $db);
                        if ($distMem !== null && $distMem > 0) {
                            $kmTramo = $distMem;
                        }
                    }
                } elseif ($idx > 0 && $kmTramo > 0) {
                    // Si el usuario capturó la distancia, guardarla en memoria progresiva
                    $prevLocId = !empty($nodos[$idx - 1]['id_ubicacion']) ? intval($nodos[$idx - 1]['id_ubicacion']) : null;
                    if ($prevLocId > 0 && $locId > 0) {
                        $model->saveDistancia($prevLocId, $locId, $kmTramo, $db);
                    }
                }

                $kmTotalAcumulado += $kmTramo;

                // Detectar si las columnas nuevas existen (solo en la primera iteración)
                if ($idx === 0) {
                    $hasNewCols = true;
                    try {
                        $chk = $db->query("SELECT tipo_nodo, fecha_estimada FROM lgs_envios_nodos LIMIT 0");
                    } catch (Throwable $checkEx) {
                        $hasNewCols = false;
                    }
                }

                if ($hasNewCols) {
                    $tipoNodo = !empty($nodo['tipo_nodo']) ? $nodo['tipo_nodo'] : ($idx === 0 ? 'origen' : 'entrega');
                    $fechaEstimada = !empty($nodo['fecha_estimada']) ? str_replace('T', ' ', $nodo['fecha_estimada']) : null;
                    $idOrigenRef = isset($nodo['id_origen_referencia']) && $nodo['id_origen_referencia'] !== '' && $nodo['id_origen_referencia'] !== null ? intval($nodo['id_origen_referencia']) : null;
                    $idDistribuidor = isset($nodo['id_distribuidor']) && $nodo['id_distribuidor'] !== '' && $nodo['id_distribuidor'] !== null ? intval($nodo['id_distribuidor']) : null;
                    if (!$idDistribuidor && $locId) {
                        try {
                            $ubiDistStmt = $db->prepare("SELECT id_distribuidor FROM lgs_cat_ubicaciones WHERE id_ubicacion = ?");
                            $ubiDistStmt->execute([$locId]);
                            $foundDist = $ubiDistStmt->fetchColumn();
                            if ($foundDist) {
                                $idDistribuidor = intval($foundDist);
                            }
                        } catch (Throwable $e) {}
                    }

                    $stmtInsertNodo = $db->prepare("INSERT INTO lgs_envios_nodos 
                        (id_envio, orden, tipo_nodo, id_ubicacion, id_distribuidor, id_origen_referencia, destino_nombre_libre, km_tramo_anterior, observaciones, fecha_estimada) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmtInsertNodo->execute([
                        $idEnvio,
                        $idx,
                        $tipoNodo,
                        $locId,
                        $idDistribuidor,
                        $idOrigenRef,
                        htmlspecialchars(trim($nodo['destino_nombre_libre'] ?? ''), ENT_QUOTES, 'UTF-8'),
                        $kmTramo,
                        htmlspecialchars(trim($nodo['observaciones'] ?? ''), ENT_QUOTES, 'UTF-8'),
                        $fechaEstimada
                    ]);

                    $newNodoId = (int)$db->lastInsertId();
                    $nodoIdMapByIndex[$idx] = $newNodoId;
                    if (!empty($nodo['id_nodo'])) {
                        $oldToNewNodoMap[intval($nodo['id_nodo'])] = $newNodoId;
                    }
                } else {
                    $stmtInsertNodo = $db->prepare("INSERT INTO lgs_envios_nodos 
                        (id_envio, orden, id_ubicacion, destino_nombre_libre, km_tramo_anterior, observaciones) 
                        VALUES (?, ?, ?, ?, ?, ?)");
                    $stmtInsertNodo->execute([
                        $idEnvio,
                        $idx,
                        $locId,
                        htmlspecialchars(trim($nodo['destino_nombre_libre'] ?? ''), ENT_QUOTES, 'UTF-8'),
                        $kmTramo,
                        htmlspecialchars(trim($nodo['observaciones'] ?? ''), ENT_QUOTES, 'UTF-8')
                    ]);
                }
            }

            // Mapear id_origen_referencia a los nuevos id_nodo generados
            if ($hasNewCols && !empty($nodoIdMapByIndex)) {
                foreach ($nodos as $idx => $nodo) {
                    if ($idx === 0) continue;
                    $rawRef = $nodo['id_origen_referencia'] ?? null;
                    if ($rawRef !== null && $rawRef !== '') {
                        $refInt = intval($rawRef);
                        $resolvedRef = null;
                        if (isset($nodoIdMapByIndex[$refInt])) {
                            $resolvedRef = $nodoIdMapByIndex[$refInt];
                        } elseif (isset($oldToNewNodoMap[$refInt])) {
                            $resolvedRef = $oldToNewNodoMap[$refInt];
                        } elseif (in_array($refInt, $nodoIdMapByIndex, true)) {
                            $resolvedRef = $refInt;
                        }

                        if ($resolvedRef !== null && isset($nodoIdMapByIndex[$idx])) {
                            $db->prepare("UPDATE lgs_envios_nodos SET id_origen_referencia = ? WHERE id_nodo = ?")
                               ->execute([$resolvedRef, $nodoIdMapByIndex[$idx]]);
                        }
                    }
                }
            }

            // Actualizar km_total en cabecera
            $db->prepare("UPDATE lgs_envios SET km_total = ? WHERE id_envio = ?")->execute([$kmTotalAcumulado, $idEnvio]);

            // Recomputación automática si el envío ya tenía unidades asignadas
            $recalculoWarning = null;
            try {
                $service = new Lgs_enviosService();
                $service->recalcularCostoTotal($idEnvio, $db);
            } catch (Throwable $e) {
                $recalculoWarning = $e->getMessage();
                error_log("Aviso de recálculo en Lgs_envios::store (envío #{$idEnvio}): " . $recalculoWarning);
            }

            $db->commit();

            $msgOk = ($esPreEnvio === 1)
                ? "Pre-envío {$folioGuardado} guardado exitosamente con ruta multi-nodo."
                : "Envío guardado exitosamente con ruta multi-nodo.";

            $payloadOk = [
                'id_envio'    => $idEnvio,
                'folio'       => $folioGuardado,
                'es_preenvio' => $esPreEnvio,
            ];
            if ($recalculoWarning !== null) {
                $payloadOk['recalculo_warning'] = $recalculoWarning;
            }

            echo $this->successResponse($payloadOk, $msgOk);

        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Convierte un Pre-envío (PE-xxxxxx) en un Envío Oficial (EN-xxxxxx)
     * URL: {{base_url}}/Lgs_envios/convertirAEnvioOficial
     */
    public function convertirAEnvioOficial(): void
    {
        if (ob_get_length()) {
            ob_clean();
        }
        try {
            $userId = intval($_SESSION['idUser'] ?? 1);
            $raw = file_get_contents('php://input');
            $input = $raw ? json_decode($raw, true) : null;
            if (!is_array($input)) {
                $input = $_POST;
            }
            $idEnvio = intval($input['id_envio'] ?? 0);
            if ($idEnvio <= 0) {
                echo $this->errorResponse("ID de pre-envío no válido.", 400);
                return;
            }

            // Nunca permitir bypass desde el cliente: solo pasa si cumple o ya tiene solicitud aprobada
            $res = $this->enviosModel->convertirPreEnvioAEnvioOficial($idEnvio, $userId, false);
            if (!empty($res['requires_authorization'])) {
                echo $this->successResponse($res, $res['warning_message'] ?? 'Se requiere autorización excepcional en Aprobaciones antes de convertir.');
                return;
            }
            echo $this->successResponse($res, "Pre-envío {$res['folio_anterior']} convertido exitosamente a Envío Oficial {$res['folio']}.");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 400);
        }
    }

    /**
     * POST: Crea una solicitud formal en Aprobaciones para forzar el paso de PE- (o EN- borrador)
     * con unidades sin factura, pago o autorización de movimiento.
     * URL: {{base_url}}/Lgs_envios/solicitarAutorizacionConversion
     */
    public function solicitarAutorizacionConversion(): void
    {
        if (ob_get_length()) {
            ob_clean();
        }
        try {
            $userId = intval($_SESSION['idUser'] ?? 1);
            $raw = file_get_contents('php://input');
            $input = $raw ? json_decode($raw, true) : null;
            if (!is_array($input)) {
                $input = $_POST;
            }
            $idEnvio = intval($input['id_envio'] ?? 0);
            $motivo  = trim((string)($input['motivo_solicitud'] ?? $input['motivo'] ?? ''));

            if ($idEnvio <= 0) {
                echo $this->errorResponse("ID de envío/pre-envío no válido.", 400);
                return;
            }

            $res = $this->enviosModel->solicitarAutorizacionPreEnvio($idEnvio, $motivo, $userId);
            echo $this->successResponse($res, "Solicitud {$res['folio_solicitud']} enviada a Aprobaciones correctamente.");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 400);
        }
    }

    /**
     * Renderiza la vista de detalle para el acomodo de VINs
     * URL: {{base_url}}/Lgs_envios/detalle/123
     */
    public function detalle(int $idEnvio): void
    {
        $model = new Lgs_enviosModel();
        $envio = $model->getEnvioCabecera($idEnvio);
        
        $estadoPlan = 0;
        $auditoriaFinanciera = null;
        if (!empty($envio)) {
            try {
                $estadoPlan = $model->getPlaneacionEstadoByEnvio($idEnvio);
                // Recalcular costos para evitar desfazamientos
                $this->service->recalcularCostoTotal($idEnvio);
                $this->service->asegurarCostosVins($idEnvio);
            } catch (Throwable $e) {
                // Silencioso para no bloquear la carga visual del acomodo
            }

            $idEstadoEnvio = intval($envio['id_estado'] ?? 0);
            if ($idEstadoEnvio > 0 && $idEstadoEnvio !== 4) {
                if (file_exists("Models/Lgs_gastosadicionalesModel.php")) {
                    try {
                        require_once("Models/Lgs_gastosadicionalesModel.php");
                        $gaModel = new Lgs_gastosadicionalesModel();
                        $auditoriaFinanciera = $gaModel->getAuditoriaCostoRealEnvio($idEnvio);
                    } catch (Throwable $e) {
                        $auditoriaFinanciera = null;
                    }
                }
            }
        }

        $this->views->getView(
            $this,
            "../Lgs_envios/detalle",
            [
                'page_tag' => "Acomodo de Unidades",
                'page_title' => "Detalle de Envío",
                'page_name' => "lgs_envios_detalle",
                'page_functions_js' => "functions_lgs_envios_detalle.js",
                'id_envio' => $idEnvio,
                'envio' => $envio,
                'estado_planeacion' => $estadoPlan,
                'auditoria_financiera' => $auditoriaFinanciera
            ]
        );
    }

    /**
     * Devuelve los datos necesarios para la vista de Acomodo de VINs en JSON:
     * - Datos de la cabecera del envío
     * - Madrinas del trasladista asignado
     * - Choferes del trasladista asignado
     * - VINs disponibles en el origen
     * - Asignaciones existentes
     * - Paradas y Nodos ordenados de la ruta
     * URL: {{base_url}}/Lgs_envios/getDetalleEnvioData/123
     */
    public function getDetalleEnvioData(int $idEnvio): void
    {
        try {
            $model = new Lgs_enviosModel();
            $envio = $model->getEnvioCabecera($idEnvio);
            if (empty($envio)) {
                echo $this->errorResponse("El envío especificado no existe.", 404);
                return;
            }

            $idProveedor = intval($envio['id_proveedor'] ?? 0);
            $idOrigen    = intval($envio['id_origen'] ?? 0);

            $madrinas    = $model->getMadrinasPorProveedor($idProveedor);
            $plataformas = $model->getPlataformasPorProveedor($idProveedor);
            $choferes    = $model->getChoferesPorProveedor($idProveedor);
            $vins        = $model->getVinsDisponiblesOrigen($idOrigen, $idEnvio);
            $existentes = $model->getAcomodoExistenteEnvio($idEnvio);
            $paradas    = $model->getParadasEnvio($idEnvio);
            $nodos      = $model->getNodosEnvio($idEnvio);

            // Enriquecer nodos con distancia efectiva (km_directo) y tipo_servicio_detectado
            if (!empty($nodos)) {
                $modalidadEnvio = strtoupper($envio['modalidad_calculo'] ?? 'ESCALONADO');
                $tipoServEnvio  = Lgs_tarifaCalculator::normalizarModoServicio($envio['tipo_servicio'] ?? 'AUTOMATICO');
                $dbConn         = $model->getConexion();

                foreach ($nodos as $nIdx => &$nd) {
                    if ($nIdx === 0) {
                        $nd['km_directo'] = 0.0;
                        $nd['tipo_servicio_detectado'] = 'ORIGEN';
                        continue;
                    }
                    $kmEfectivo = (float)($nd['km_tramo'] ?? 0);
                    if ($modalidadEnvio === 'DIRECTO') {
                        $nodoOrigRef = $nodos[0];
                        if (!empty($nd['id_origen_referencia'])) {
                            foreach ($nodos as $cand) {
                                if ((int)$cand['id_nodo'] === (int)$nd['id_origen_referencia']
                                    || (int)$cand['orden'] === (int)$nd['id_origen_referencia']
                                    || (int)$cand['id_ubicacion'] === (int)$nd['id_origen_referencia']) {
                                    $nodoOrigRef = $cand;
                                    break;
                                }
                            }
                        }
                        $idLocA = (int)($nodoOrigRef['id_ubicacion'] ?? 0);
                        $idLocB = (int)($nd['id_ubicacion'] ?? 0);
                        $kmDir  = 0.0;
                        if ($idLocA > 0 && $idLocB > 0) {
                            $distMem = $model->getDistanciaEntre($idLocA, $idLocB, $dbConn);
                            if ($distMem !== null && $distMem > 0) {
                                $kmDir = $distMem;
                            }
                        }
                        if ($kmDir <= 0) {
                            $ordOrig = (int)($nodoOrigRef['orden'] ?? 0);
                            $ordDest = (int)($nd['orden'] ?? 0);
                            $distAcum = 0.0;
                            foreach ($nodos as $nTmp) {
                                $ordTmp = (int)($nTmp['orden'] ?? 0);
                                if ($ordTmp > $ordOrig && $ordTmp <= $ordDest) {
                                    $distAcum += (float)($nTmp['km_tramo'] ?? 0);
                                }
                            }
                            $kmDir = ($distAcum > 0) ? $distAcum : $kmEfectivo;
                        }
                        $kmEfectivo = $kmDir;
                    }
                    $nd['km_directo'] = round($kmEfectivo, 2);
                    $nd['tipo_servicio_detectado'] = ($kmEfectivo > 0)
                        ? Lgs_tarifaCalculator::resolverTipoServicio($kmEfectivo, $tipoServEnvio)
                        : 'PENDIENTE';
                }
                unset($nd);
            }

            // Filtrar VINs para mostrar solo los que van a los destinos de la ruta
            if (!empty($nodos) && !empty($vins)) {
                $destinosValidos = [];
                foreach ($nodos as $nodo) {
                    if ($nodo['orden'] > 0) {
                        $nombreDestino = strtolower(trim($nodo['nombre'] ?? ''));
                        if (!empty($nombreDestino)) {
                            $destinosValidos[] = $nombreDestino;
                        }
                        $nombreDist = strtolower(trim($nodo['distribuidor_nombre'] ?? ''));
                        if (!empty($nombreDist)) {
                            $destinosValidos[] = $nombreDist;
                        }
                    }
                }
                
                if (!empty($destinosValidos)) {
                    $vinsFiltrados = [];
                    foreach ($vins as $vin) {
                        $destinoVin = strtolower(trim((string)($vin['destino'] ?? '')));
                        $sedeVin    = strtolower(trim((string)($vin['sede_nombre'] ?? '')));
                        $cliVin     = strtolower(trim((string)($vin['cliente_nombre'] ?? '')));
                        $coincide = false;
                        foreach ($destinosValidos as $dv) {
                            foreach ([$destinoVin, $sedeVin, $cliVin] as $cand) {
                                if ($cand !== '' && (strpos($cand, $dv) !== false || strpos($dv, $cand) !== false)) {
                                    $coincide = true;
                                    break 2;
                                }
                            }
                        }
                        $vin['coincide_destino'] = $coincide;
                        $vinsFiltrados[] = $vin;
                    }
                    $vins = array_values($vinsFiltrados);
                }
            }

            $auditoriaFinanciera = null;
            if (file_exists("Models/Lgs_gastosadicionalesModel.php")) {
                try {
                    require_once("Models/Lgs_gastosadicionalesModel.php");
                    $gaModel = new Lgs_gastosadicionalesModel();
                    $auditoriaFinanciera = $gaModel->getAuditoriaCostoRealEnvio($idEnvio);
                } catch (Throwable $e) {}
            }

            $solicitudExc = $model->getSolicitudExcepcionEnvio($idEnvio);

            $data = [
                'envio'               => $envio,
                'madrinas'            => $madrinas,
                'plataformas'         => $plataformas,
                'choferes'            => $choferes,
                'vins'                => $vins,
                'existentes'          => $existentes,
                'paradas'             => $paradas,
                'nodos'               => $nodos,
                'auditoria_financiera'=> $auditoriaFinanciera,
                'solicitud_excepcion' => $solicitudExc,
            ];

            echo $this->successResponse($data, "Datos de acomodo obtenidos correctamente");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Guarda la distribución/acomodo de VINs asignados a Madrinas/Choferes con soporte de subida y bajada por nodo
     * URL: {{base_url}}/Lgs_envios/storeAcomodo
     */
    public function storeAcomodo(): void
    {
        try {
            $rawInput = file_get_contents('php://input');
            $dataJson = json_decode($rawInput, true);

            $idEnvio     = intval($dataJson['id_envio'] ?? $_POST['id_envio'] ?? 0);
            $asignaciones= $dataJson['asignaciones'] ?? [];

            if ($idEnvio <= 0) {
                echo $this->errorResponse("ID de envío no válido.", 400);
                return;
            }

            $model = new Lgs_enviosModel();
            
            $existingEnvio = $model->getEnvioCabecera($idEnvio);
            if (empty($existingEnvio)) {
                echo $this->errorResponse("El envío no existe.", 404);
                return;
            }
            
            $idEstadoStr = intval($existingEnvio['id_estado']);
            $canEdit = ($idEstadoStr === 1 || $idEstadoStr === 8);
            if ($idEstadoStr === 2) {
                $estadoPlan = $model->getPlaneacionEstadoByEnvio($idEnvio);
                if ($estadoPlan === null || $estadoPlan < 3) {
                    $canEdit = true;
                }
            }

            if (!$canEdit) {
                echo $this->errorResponse("El acomodo no puede ser modificado porque el envío ya está asignado a una planeación aprobada o en ejecución.", 400);
                return;
            }

            $model = new Lgs_enviosModel();
            $model->ensureSolicitudesPreEnvioTable();

            $esPreEnvioActual = (intval($existingEnvio['es_preenvio'] ?? 0) === 1 || strpos((string)($existingEnvio['folio'] ?? ''), 'PE-') === 0);
            if (!$esPreEnvioActual && !empty($asignaciones)) {
                $vinsNoElegibles = $model->validarVinsElegiblesEnvioOficial($idEnvio, $asignaciones);
                if (!empty($vinsNoElegibles)) {
                    $listaTxt = implode(', ', array_slice($vinsNoElegibles, 0, 5));
                    echo $this->errorResponse(
                        "No se pueden asignar al Envío Oficial las siguientes unidades porque no cumplen ninguna condición de elegibilidad (Bandeja disponible, Factura vigente, Autorización de Movimiento o Solicitud Excepcional): {$listaTxt}",
                        400
                    );
                    return;
                }
            }

            // Resolver unidades pendientes e instanciar Lgs_bandejaModel ANTES de beginTransaction() (su __construct ejecuta DDL)
            $vinsPendSync = [];
            foreach ($asignaciones as $asig) {
                if (intval($asig['id_unidad'] ?? 0) <= 0 && !empty($asig['vin'])) {
                    $vinsPendSync[] = [
                        'vin'              => strtoupper(trim((string)$asig['vin'])),
                        'id_numeros_serie' => intval($asig['id_numeros_serie'] ?? 0),
                        'num_serie'        => (string)($asig['num_serie'] ?? ''),
                        'modelo'           => (string)($asig['modelo'] ?? 'Unidad PT'),
                        'planta_nombre'    => (string)($asig['origen'] ?? 'Planta'),
                        'destino_sugerido' => (string)($asig['destino'] ?? 'Por Asignar'),
                    ];
                }
            }
            $bandejaSync = null;
            if (!empty($vinsPendSync) && file_exists("Models/Lgs_bandejaModel.php")) {
                require_once "Models/Lgs_bandejaModel.php";
                $bandejaSync = new Lgs_bandejaModel();
            }

            $db = $model->getConexion();
            $db->beginTransaction();

            // 1. Limpiar acomodo previo de este envío
            $model->deleteAcomodoEnvio($db, $idEnvio);

            // 1b. Resolver/sincronizar unidades PT que venían del pool WMS sin id_unidad previo en lgs_unidades_envios
            $syncMapIds = [];
            if ($bandejaSync !== null && !empty($vinsPendSync)) {
                $syncRes = $bandejaSync->sincronizarUnidadesPTInternal($db, $vinsPendSync, intval($_SESSION['idUser'] ?? 1), !$esPreEnvioActual);
                $syncMapIds = $syncRes['map_ids'] ?? [];
                foreach ($asignaciones as &$asigRef) {
                    if (intval($asigRef['id_unidad'] ?? 0) <= 0 && !empty($asigRef['vin'])) {
                        $vk = strtoupper(trim((string)$asigRef['vin']));
                        if (!empty($syncMapIds[$vk])) {
                            $asigRef['id_unidad'] = intval($syncMapIds[$vk]);
                        }
                    }
                }
                unset($asigRef);
            }

            // 2. Insertar las nuevas asignaciones con id_nodo_subida e id_nodo_bajada
            $assignedUnitIds = [];
            $tipoTraslado = intval($existingEnvio['id_tipo_traslado'] ?? 0);
            $esPreEnvioActual = (intval($existingEnvio['es_preenvio'] ?? 0) === 1 || strpos((string)($existingEnvio['folio'] ?? ''), 'PE-') === 0);

            $validUnits = array_filter($asignaciones, fn($a) => intval($a['id_unidad'] ?? 0) > 0);
            if ($tipoTraslado === 1 && count($validUnits) === 1) {
                $db->rollBack();
                echo $this->errorResponse("No es posible enviar una sola unidad en Madrina. Para traslados individuales debe utilizarse Plataforma o Chofer (Rodando).", 400);
                return;
            }

            foreach ($asignaciones as $asig) {
                $uId = intval($asig['id_unidad'] ?? 0);
                if ($uId > 0) {
                    $hasMadrina = !empty($asig['id_madrina']);
                    $hasChofer = !empty($asig['id_chofer']);
                    $hasPlataforma = !empty($asig['id_plataforma']);

                    if ($tipoTraslado === 1 && ($hasChofer || $hasPlataforma)) {
                        $db->rollBack();
                        echo $this->errorResponse("Combinación inválida: El envío es por Madrina, no se permiten choferes rodando ni plataformas.", 400);
                        return;
                    }
                    if ($tipoTraslado === 2 && ($hasMadrina || $hasPlataforma)) {
                        $db->rollBack();
                        echo $this->errorResponse("Combinación inválida: El envío es Rodando (Chofer), no se permiten madrinas ni plataformas.", 400);
                        return;
                    }
                    if ($tipoTraslado === 3 && ($hasMadrina || $hasChofer)) {
                        $db->rollBack();
                        echo $this->errorResponse("Combinación inválida: El envío es por Plataforma, no se permiten madrinas ni choferes rodando.", 400);
                        return;
                    }

                    $assignedUnitIds[] = $uId;
                    $model->insertVin($db, [
                        'id_envio'         => $idEnvio,
                        'id_unidad'        => $uId,
                        'id_numeros_serie' => !empty($asig['id_numeros_serie']) ? intval($asig['id_numeros_serie']) : null,
                        'id_parada'        => !empty($asig['id_parada']) ? intval($asig['id_parada']) : null,
                        'id_nodo_subida'   => !empty($asig['id_nodo_subida']) ? intval($asig['id_nodo_subida']) : null,
                        'id_nodo_bajada'   => !empty($asig['id_nodo_bajada']) ? intval($asig['id_nodo_bajada']) : null,
                        'id_madrina'       => !empty($asig['id_madrina']) ? intval($asig['id_madrina']) : null,
                        'id_plataforma'    => !empty($asig['id_plataforma']) ? intval($asig['id_plataforma']) : null,
                        'id_chofer'        => !empty($asig['id_chofer']) ? intval($asig['id_chofer']) : null,
                        'posicion_acomodo' => !empty($asig['posicion_acomodo']) ? intval($asig['posicion_acomodo']) : null,
                        'tipo_servicio'    => !empty($asig['tipo_servicio']) ? $asig['tipo_servicio'] : 'FORANEO',
                    ]);
                }
            }

            // 3. Sincronizar estados en bandeja solo si es Envío Oficial (EN-); los Pre-envíos (PE-) no bloquean unidades
            if (!$esPreEnvioActual && !empty($assignedUnitIds)) {
                $placeholders = implode(',', array_fill(0, count($assignedUnitIds), '?'));
                $stmtState = $db->prepare("UPDATE lgs_unidades SET id_estado_proceso = 2, updated_at = NOW() WHERE id_unidad IN ({$placeholders})");
                $stmtState->execute($assignedUnitIds);
            }

            // Unidades que no estén en ningún envío oficial activo regresan a Pendiente (1)
            $stmtReset = $db->prepare("UPDATE lgs_unidades 
                                       SET id_estado_proceso = 1, updated_at = NOW() 
                                       WHERE id_estado_proceso = 2 
                                         AND id_unidad NOT IN (
                                             SELECT ev.id_unidad 
                                             FROM lgs_envios_vins ev 
                                             INNER JOIN lgs_envios e ON ev.id_envio = e.id_envio 
                                             WHERE e.deleted_at IS NULL
                                               AND COALESCE(e.es_preenvio, 0) = 0
                                               AND e.id_estado NOT IN (0, 7)
                                         )");
            $stmtReset->execute();

            // Si es Pre-envío y el usuario finaliza su simulación, pasarlo a estado 8 (listo) dentro de la transacción.
            // Si es Envío Oficial (EN-), validaremos Factura/Pago/Autorización tras guardar el acomodo antes de confirmar estado 8.
            $finalizar = !empty($dataJson['finalizar']) && $dataJson['finalizar'] == true;
            $enviosAfectados = [];
            if ($finalizar && $esPreEnvioActual) {
                $stmtFinalizar = $db->prepare("UPDATE lgs_envios SET id_estado = 8 WHERE id_envio = ?");
                $stmtFinalizar->execute([$idEnvio]);
            }

            $db->commit();

            // 4. Recalcular costos con el motor de factores y memoria de distancias
            $service = new Lgs_enviosService();
            $costoTotal = $service->recalcularCostoTotal($idEnvio);

            // Asegurar asignación unitaria de costos a cada VIN
            try {
                $service->asegurarCostosVins($idEnvio);
            } catch (Throwable $th) {}

            // Si es Envío Oficial (EN-) y se solicita finalizar, validar Factura + Pago + Aut. Movimiento (o excepción aprobada)
            if ($finalizar && !$esPreEnvioActual) {
                $val = $model->validarRequisitosConversionEnvio($idEnvio);
                if (!$val['puede_convertir_directo'] && !$val['tiene_aprobacion_vigente']) {
                    $resumenList = array_map(fn($w) => "{$w['vin']} ({$w['estatus']})", array_slice($val['vins_observados'], 0, 8));
                    echo $this->successResponse([
                        'requires_authorization' => true,
                        'id_envio'               => $idEnvio,
                        'folio_anterior'         => (string)($existingEnvio['folio'] ?? ''),
                        'costo_total'            => $costoTotal,
                        'vins_observados'        => $val['vins_observados'],
                        'vins_detalle'           => $val['vins_detalle'],
                        'solicitud_pendiente'    => $val['solicitud_pendiente'],
                        'ultima_rechazada'       => $val['ultima_rechazada'],
                        'warning_message'        => count($val['vins_observados']) . " unidad(es) requieren Factura, Pago o Autorización de Movimiento: " . implode(', ', $resumenList),
                    ], "El acomodo se guardó en borrador, pero requiere autorización en Aprobaciones para finalizarse.");
                    return;
                }

                $db->beginTransaction();
                $db->prepare("UPDATE lgs_envios SET id_estado = 8 WHERE id_envio = ?")->execute([$idEnvio]);

                if (!empty($assignedUnitIds)) {
                    $inIds = implode(',', array_fill(0, count($assignedUnitIds), '?'));
                    $sqlAfectados = "SELECT DISTINCT e.id_envio FROM lgs_envios_vins ev
                                     INNER JOIN lgs_envios e ON ev.id_envio = e.id_envio
                                     WHERE e.id_estado = 1
                                       AND COALESCE(e.es_preenvio, 0) = 0
                                       AND e.id_envio != ? 
                                       AND ev.id_unidad IN ($inIds)";
                    $stmtAf = $db->prepare($sqlAfectados);
                    $stmtAf->execute(array_merge([$idEnvio], $assignedUnitIds));
                    $enviosAfectados = $stmtAf->fetchAll(PDO::FETCH_COLUMN);

                    $sqlDelVins = "DELETE ev FROM lgs_envios_vins ev
                                   INNER JOIN lgs_envios e ON ev.id_envio = e.id_envio
                                   WHERE e.id_estado = 1
                                     AND COALESCE(e.es_preenvio, 0) = 0
                                     AND e.id_envio != ? 
                                     AND ev.id_unidad IN ($inIds)";
                    $paramsDelVins = array_merge([$idEnvio], $assignedUnitIds);
                    $stmtDelVins = $db->prepare($sqlDelVins);
                    $stmtDelVins->execute($paramsDelVins);
                }
                $db->commit();
            }

            // Recalcular los otros envíos afectados que perdieron unidades
            if (!empty($enviosAfectados)) {
                foreach ($enviosAfectados as $idAf) {
                    try {
                        $service->recalcularCostoTotal((int)$idAf);
                    } catch (Throwable $th) {}
                }
            }

            $auditoriaFinanciera = null;
            if (file_exists("Models/Lgs_gastosadicionalesModel.php")) {
                try {
                    require_once("Models/Lgs_gastosadicionalesModel.php");
                    $gaModel = new Lgs_gastosadicionalesModel();
                    $auditoriaFinanciera = $gaModel->getAuditoriaCostoRealEnvio($idEnvio);
                } catch (Throwable $e) {}
            }

            echo $this->successResponse([
                'id_envio'             => $idEnvio,
                'costo_total'          => $costoTotal,
                'auditoria_financiera' => $auditoriaFinanciera,
            ], "Acomodo de unidades guardado exitosamente");

        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Endpoint AJAX para calcular distancias y tramos de ruta con Memoria Progresiva (lgs_distancias) y Tarifario
     * URL: {{base_url}}/Lgs_envios/calcularDistanciaRuta
     */
    public function calcularDistanciaRuta(): void
    {
        try {
            $rawInput = file_get_contents('php://input');
            $reqData  = json_decode($rawInput, true) ?: $_POST;

            // Soporta tanto array de 'nodos' (nuevo) como 'paradas' (anterior)
            $nodos = $reqData['nodos'] ?? null;
            if (!$nodos) {
                $idOrigen = intval($reqData['id_origen'] ?? 0);
                $paradas  = $reqData['paradas'] ?? [];
                $nodos = [];
                if ($idOrigen > 0) {
                    $nodos[] = ['orden' => 0, 'id_ubicacion' => $idOrigen];
                }
                foreach ($paradas as $idx => $p) {
                    $nodos[] = [
                        'orden' => $idx + 1,
                        'id_ubicacion' => !empty($p['id_destino_cat']) ? intval($p['id_destino_cat']) : (!empty($p['id_ubicacion']) ? intval($p['id_ubicacion']) : null),
                        'destino_nombre_libre' => $p['destino_nombre_libre'] ?? '',
                        'km_tramo' => floatval($p['km_tramo'] ?? 0)
                    ];
                }
            }

            if (!is_array($nodos) || count($nodos) < 2) {
                echo $this->successResponse(['paradas' => [], 'km_total' => 0, 'completo' => true], "Sin tramos suficientes.");
                return;
            }

            $modalidad = strtoupper($reqData['modalidad_calculo'] ?? $_POST['modalidad_calculo'] ?? 'ESCALONADO');
            $tipoServicio = Lgs_tarifaCalculator::normalizarModoServicio($reqData['tipo_servicio'] ?? $_POST['tipo_servicio'] ?? 'AUTOMATICO');
            $model = new Lgs_enviosModel();
            $verif = $model->verificarDistanciasRuta($nodos, null, $modalidad, $tipoServicio);

            // Mapear respuesta compatible para el frontend
            $paradasCalculadas = [];
            foreach ($verif['tramos'] as $t) {
                $paradasCalculadas[] = [
                    'orden'                => $t['tramo_indice'],
                    'id_destino_cat'       => $t['id_ubicacion_b'],
                    'id_ubicacion'         => $t['id_ubicacion_b'],
                    'nombre_a'             => $t['nombre_a'],
                    'nombre_b'             => $t['nombre_b'],
                    'km_tramo'             => $t['km'],
                    'tipo_servicio'        => $t['tipo_servicio'] ?? 'PENDIENTE',
                    'tipo_servicio_label'  => $t['tipo_servicio_label'] ?? '',
                ];
            }

            echo $this->successResponse([
                'paradas'          => $paradasCalculadas,
                'km_total'         => $verif['km_total'],
                'completo'         => $verif['completo'],
                'faltantes'        => $verif['faltantes'],
                'resumen_servicio' => $verif['resumen_servicio'] ?? null,
            ], "Ruta y distancias procesadas");

        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Elimina lógicamente un envío y libera sus paradas/acomodo
     * URL: {{base_url}}/Lgs_envios/delete
     */
    public function delete(): void
    {
        try {
            $idEnvio = intval($_POST['id_envio'] ?? 0);
            if ($idEnvio <= 0) {
                echo $this->errorResponse("ID de envío no válido.", 400);
                return;
            }

            $model = new Lgs_enviosModel();
            
            $existingEnvio = $model->getEnvioCabecera($idEnvio);
            if (empty($existingEnvio)) {
                echo $this->errorResponse("El envío no existe.", 404);
                return;
            }
            
            $idEstadoStr = intval($existingEnvio['id_estado']);
            $canEdit = ($idEstadoStr === 1 || $idEstadoStr === 8);
            if ($idEstadoStr === 2) {
                $estadoPlan = $model->getPlaneacionEstadoByEnvio($idEnvio);
                if ($estadoPlan === null || $estadoPlan < 3) {
                    $canEdit = true;
                }
            }

            if (!$canEdit) {
                echo $this->errorResponse("El envío no puede ser eliminado porque ya está asignado a una planeación aprobada o en ejecución.", 400);
                return;
            }
            $db = $model->getConexion();
            $db->beginTransaction();

            // 1. Borrado lógico de la cabecera
            $stmt = $db->prepare("UPDATE lgs_envios SET deleted_at = NOW(), id_estado = 0, costo_total = 0.00 WHERE id_envio = ?");
            $stmt->execute([$idEnvio]);

            // 2. Liberar el acomodo (eliminar relaciones de lgs_envios_vins)
            $model->deleteAcomodoEnvio($db, $idEnvio);

            // 3. Eliminar paradas
            $model->deleteParadasEnvio($db, $idEnvio);

            // 4. Limpiar tramos de costos
            try {
                $db->prepare("DELETE FROM lgs_envios_tramos_costos WHERE id_envio = ?")->execute([$idEnvio]);
            } catch (Throwable $e) {}

            $db->commit();

            echo $this->successResponse(null, "Envío eliminado exitosamente");
        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Reabre / desbloquea un envío regresándolo a estado 1 (Creado / Borrador)
     * URL: {{base_url}}/Lgs_envios/reabrir
     */
    public function reabrir(): void
    {
        try {
            $idEnvio = intval($_POST['id_envio'] ?? 0);
            if ($idEnvio <= 0) {
                echo $this->errorResponse("ID de envío no válido.", 400);
                return;
            }

            $model = new Lgs_enviosModel();
            $model->reabrirEnvio($idEnvio);

            echo $this->successResponse(null, "Envío reabierto y desbloqueado exitosamente.");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Genera el PDF de la Hoja de Entrega / Traspaso por unidad
     * URL: {{base_url}}/Lgs_envios/hoja_entrega_pdf/123/456
     */
    public function hoja_entrega_pdf($idEnvio = 0, $idUnidad = 0): void
    {
        if (is_string($idEnvio) && str_contains($idEnvio, ',')) {
            [$idEnvio, $idUnidad] = array_pad(array_map('intval', explode(',', $idEnvio)), 2, 0);
        } else {
            $idEnvio = (int)$idEnvio;
            $idUnidad = (int)$idUnidad;
        }

        try {
            $model = new Lgs_enviosModel();
            $db = $model->getConexion();
            
            // Asegurar que el costo unitario por segmento esté calculado para este envío
            if (file_exists(__DIR__ . '/../sync_unit_costs.php')) { @unlink(__DIR__ . '/../sync_unit_costs.php'); }
            $this->service->asegurarCostosVins($idEnvio, $db);

            // Si no se proporcionó una unidad específica, tomar la primera unidad del envío
            if ($idUnidad <= 0) {
                $stmtFirstVin = $db->prepare("SELECT id_unidad FROM lgs_envios_vins WHERE id_envio = ? ORDER BY id ASC LIMIT 1");
                $stmtFirstVin->execute([$idEnvio]);
                $idUnidad = (int)$stmtFirstVin->fetchColumn();
            }

            $stmt = $db->prepare("
                SELECT 
                    e.folio, e.fecha_tentativa_envio, e.fecha_tentativa_llegada, e.km_total, e.costo_total,
                    e.id_tipo_traslado, e.modalidad_calculo,
                    mo.descripcion AS motivo_nombre,
                    COALESCE(u.vin, ut.clave, CONCAT('VIN-', ev.id_unidad)) AS vin,
                    COALESCE(u.modelo, 'Unidad') AS modelo,
                    'Blanco' AS color,
                    ev.costo_unidad,
                    ev.tipo_servicio,
                    COALESCE(pr.nombre_comercial, pr.razon_social, 'LDR Solutions') AS proveedor_nombre,
                    COALESCE(m.numero_economico, 'Sin Asignar') AS madrina_nombre,
                    COALESCE(m.placas, 'S/P') AS madrina_placas,
                    COALESCE(CONCAT(c.nombre, ' ', c.apellidos), 'Sin Chofer') AS chofer_nombre,
                    (SELECT nombre FROM lgs_cat_ubicaciones WHERE id_ubicacion = e.id_origen) AS origen_global,
                    (SELECT nombre FROM lgs_cat_ubicaciones WHERE id_ubicacion = e.id_destino) AS destino_global,
                    (SELECT nombre FROM lgs_cat_ubicaciones WHERE id_ubicacion = ns.id_ubicacion) AS subida_nombre,
                    (SELECT nombre FROM lgs_cat_ubicaciones WHERE id_ubicacion = nb.id_ubicacion) AS bajada_nombre,
                    (SELECT km_tramo FROM lgs_envios_tramos_costos WHERE id_envio = e.id_envio ORDER BY id_tramo_costo DESC LIMIT 1) as km_tramo,
                    (SELECT AVG(factor_aplicado) FROM lgs_envios_tramos_costos WHERE id_envio = e.id_envio) as factor_promedio
                FROM lgs_envios_vins ev
                INNER JOIN lgs_envios e ON e.id_envio = ev.id_envio
                LEFT JOIN lgs_cat_motivo_envio mo ON mo.id_motivo = e.id_motivo
                LEFT JOIN prv_cat_proveedores pr ON pr.id_proveedor = e.id_proveedor
                LEFT JOIN lgs_unidades_envios u ON ev.id_unidad = u.id_unidad
                LEFT JOIN lgs_unidades lu ON ev.id_unidad = lu.id_unidad
                LEFT JOIN mrp_unidades_terminadas ut ON ev.id_unidad = ut.idunidad
                LEFT JOIN prv_det_madrinas m ON ev.id_madrina = m.id_madrina
                LEFT JOIN prv_det_choferes c ON ev.id_chofer = c.id_chofer
                LEFT JOIN lgs_envios_nodos ns ON ns.id_nodo = ev.id_nodo_subida
                LEFT JOIN lgs_envios_nodos nb ON nb.id_nodo = ev.id_nodo_bajada
                WHERE ev.id_envio = ? AND ev.id_unidad = ?
            ");
            $stmt->execute([$idEnvio, $idUnidad]);
            $detalle = $stmt->fetch(PDO::FETCH_ASSOC);

            if (empty($detalle)) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                echo "<div style='font-family: Arial, sans-serif; padding: 40px; text-align: center; color: #333;'>";
                echo "<h2>No se encontró información</h2>";
                echo "<p>No existe registro para el Envío #{$idEnvio} con la Unidad #{$idUnidad}.</p>";
                echo "</div>";
                exit;
            }

            // Resolver información de Segmento y Tarifas
            $segId = $this->service->resolveSegmentoForUnit($db, $idUnidad);
            $idTipoTraslado = (int)($detalle['id_tipo_traslado'] ?? 1);
            if ($idTipoTraslado === 2) {
                // Tarifas rodando (Chofer)
                $segmentosInfo = [
                    1 => ['nombre' => 'LDT (Ligeros)', 'tarifa' => 18.00],
                    2 => ['nombre' => 'MDT (Medianos)', 'tarifa' => 20.00],
                    3 => ['nombre' => 'HDT (Pesados)', 'tarifa' => 25.00],
                    4 => ['nombre' => 'BUSES', 'tarifa' => 25.00],
                    5 => ['nombre' => 'LOWBOY', 'tarifa' => 25.00],
                ];
            } else {
                $segmentosInfo = [
                    1 => ['nombre' => 'LDT (Ligeros)', 'tarifa' => 27.00],
                    2 => ['nombre' => 'MDT (Medianos)', 'tarifa' => 30.00],
                    3 => ['nombre' => 'HDT (Pesados)', 'tarifa' => 40.00],
                    4 => ['nombre' => 'BUSES', 'tarifa' => 50.00],
                    5 => ['nombre' => 'LOWBOY', 'tarifa' => 60.00],
                ];
            }
            $sInfo = $segmentosInfo[$segId] ?? $segmentosInfo[1];

            $detalle['segmento'] = $sInfo['nombre'];
            $detalle['costo_base_tramo'] = (float)$sInfo['tarifa'];
            $detalle['costo_estimado'] = (float)($detalle['costo_total'] ?? 0.0);
            $detalle['costo_total_unitario'] = (float)($detalle['costo_unidad'] ?? 0.0);

            // 1. Obtener datos de este VIN (nodos de subida y bajada)
            $stmtVinInfo = $db->prepare("SELECT id, id_unidad, id_nodo_subida, id_nodo_bajada, id_parada FROM lgs_envios_vins WHERE id_envio = ? AND id_unidad = ?");
            $stmtVinInfo->execute([$idEnvio, $idUnidad]);
            $currentVin = $stmtVinInfo->fetch(PDO::FETCH_ASSOC);

            // 2. Obtener todos los nodos del envío
            $stmtNodos = $db->prepare("
                SELECT n.id_nodo, n.orden, n.id_ubicacion, 
                       COALESCE(u.nombre, n.destino_nombre_libre, CONCAT('Parada ', n.orden)) AS nombre
                FROM lgs_envios_nodos n
                LEFT JOIN lgs_cat_ubicaciones u ON n.id_ubicacion = u.id_ubicacion
                WHERE n.id_envio = ?
                ORDER BY n.orden ASC
            ");
            $stmtNodos->execute([$idEnvio]);
            $nodos = $stmtNodos->fetchAll(PDO::FETCH_ASSOC);
            $nodosMap = [];
            foreach ($nodos as $nd) {
                $nodosMap[$nd['id_nodo']] = $nd;
            }

            $ordenSubidaVin = 0;
            $ordenBajadaVin = count($nodos) > 0 ? (count($nodos) - 1) : 1;
            if (!empty($currentVin['id_nodo_subida']) && isset($nodosMap[$currentVin['id_nodo_subida']])) {
                $ordenSubidaVin = (int)$nodosMap[$currentVin['id_nodo_subida']]['orden'];
            }
            if (!empty($currentVin['id_nodo_bajada']) && isset($nodosMap[$currentVin['id_nodo_bajada']])) {
                $ordenBajadaVin = (int)$nodosMap[$currentVin['id_nodo_bajada']]['orden'];
            } elseif (!empty($currentVin['id_parada']) && isset($nodosMap[$currentVin['id_parada']])) {
                $ordenBajadaVin = (int)$nodosMap[$currentVin['id_parada']]['orden'];
            }

            // 3. Obtener todos los VINs del envío para conocer la ocupación y segmentos en cada tramo
            $stmtAllVins = $db->prepare("SELECT id, id_unidad, id_nodo_subida, id_nodo_bajada, id_parada FROM lgs_envios_vins WHERE id_envio = ?");
            $stmtAllVins->execute([$idEnvio]);
            $allVins = $stmtAllVins->fetchAll(PDO::FETCH_ASSOC);
            foreach ($allVins as &$v) {
                $v['id_segmento'] = $this->service->resolveSegmentoForUnit($db, (int)$v['id_unidad']);
                $v['ord_sub'] = 0;
                $v['ord_baj'] = count($nodos) > 0 ? (count($nodos) - 1) : 1;
                if (!empty($v['id_nodo_subida']) && isset($nodosMap[$v['id_nodo_subida']])) {
                    $v['ord_sub'] = (int)$nodosMap[$v['id_nodo_subida']]['orden'];
                }
                if (!empty($v['id_nodo_bajada']) && isset($nodosMap[$v['id_nodo_bajada']])) {
                    $v['ord_baj'] = (int)$nodosMap[$v['id_nodo_bajada']]['orden'];
                } elseif (!empty($v['id_parada']) && isset($nodosMap[$v['id_parada']])) {
                    $v['ord_baj'] = (int)$nodosMap[$v['id_parada']]['orden'];
                }
            }
            unset($v);

            // 4. Obtener tramos de costos
            $stmtTramos = $db->prepare("SELECT * FROM lgs_envios_tramos_costos WHERE id_envio = ? ORDER BY id_tramo_costo ASC");
            $stmtTramos->execute([$idEnvio]);
            $tramos = $stmtTramos->fetchAll(PDO::FETCH_ASSOC);

            $tarifasBasePond = [1 => 27.0, 2 => 30.0, 3 => 40.0, 4 => 50.0, 5 => 60.0];
            $miPeso = $tarifasBasePond[$segId] ?? 27.0;

            $tramosRecorridos = [];
            $kmRecorridosTotal = 0.0;
            $costoTotalCalculado = 0.0;

            $modalidad = strtoupper($detalle['modalidad_calculo'] ?? 'ESCALONADO');
            $nodoBajadaVinId = !empty($currentVin['id_nodo_bajada']) ? (int)$currentVin['id_nodo_bajada'] : (!empty($currentVin['id_parada']) ? (int)$currentVin['id_parada'] : (!empty($nodos) ? (int)$nodos[count($nodos) - 1]['id_nodo'] : 0));

            if (!empty($tramos)) {
                $idx = 1;
                if ($modalidad === 'DIRECTO') {
                    foreach ($tramos as $tr) {
                        // En DIRECTO cada tramo es un sub-envío hacia id_nodo_destino
                        if ((int)$tr['id_nodo_destino'] !== $nodoBajadaVinId) {
                            continue;
                        }

                        $nomOrig = 'Origen';
                        $nomDest = 'Destino';
                        if (isset($nodosMap[$tr['id_nodo_origen']])) {
                            $nomOrig = $nodosMap[$tr['id_nodo_origen']]['nombre'];
                        }
                        if (isset($nodosMap[$tr['id_nodo_destino']])) {
                            $nomDest = $nodosMap[$tr['id_nodo_destino']]['nombre'];
                        }

                        // Vins que comparten este destino
                        $vinsEnTramo = [];
                        $sumaPondTramo = 0.0;
                        foreach ($allVins as $v) {
                            $vBaj = !empty($v['id_nodo_bajada']) ? (int)$v['id_nodo_bajada'] : (!empty($v['id_parada']) ? (int)$v['id_parada'] : (!empty($nodos) ? (int)$nodos[count($nodos) - 1]['id_nodo'] : 0));
                            if ($vBaj === $nodoBajadaVinId) {
                                $vinsEnTramo[] = $v;
                                $seg = (int)($v['id_segmento'] ?? 1);
                                $sumaPondTramo += ($tarifasBasePond[$seg] ?? 27.0);
                            }
                        }
                        $volumenTramo = count($vinsEnTramo);
                        if ($sumaPondTramo <= 0) $sumaPondTramo = (float)$volumenTramo;

                        $costoTramo = (float)$tr['costo_estimado'];
                        if ($idTipoTraslado === 1 || $idTipoTraslado === 3) {
                            // En Madrina y Plataforma el costo del sub-envío se divide equitativamente
                            $cuotaUnidadTramo = ($volumenTramo > 0) ? ($costoTramo / $volumenTramo) : 0.0;
                        } else {
                            $cuotaUnidadTramo = ($sumaPondTramo > 0) ? ($costoTramo * ($miPeso / $sumaPondTramo)) : 0.0;
                        }
                        $kmTramo = (float)$tr['km_tramo'];

                        $kmRecorridosTotal += $kmTramo;
                        $costoTotalCalculado += $cuotaUnidadTramo;

                        $tramosRecorridos[] = [
                            'num' => $idx++,
                            'origen' => $nomOrig,
                            'destino' => $nomDest,
                            'km' => $kmTramo,
                            'unidades_a_bordo' => $volumenTramo,
                            'factor' => (float)$tr['factor_aplicado'],
                            'costo_tramo' => $costoTramo,
                            'cuota_unidad' => round($cuotaUnidadTramo, 2),
                            'porcentaje' => ($costoTramo > 0) ? round(($cuotaUnidadTramo / $costoTramo) * 100, 1) : 100
                        ];
                    }
                } else {
                    foreach ($tramos as $tr) {
                        $ordOrig = 0;
                        $ordDest = 1;
                        $nomOrig = 'Origen';
                        $nomDest = 'Destino';
                        if (isset($nodosMap[$tr['id_nodo_origen']])) {
                            $ordOrig = (int)$nodosMap[$tr['id_nodo_origen']]['orden'];
                            $nomOrig = $nodosMap[$tr['id_nodo_origen']]['nombre'];
                        }
                        if (isset($nodosMap[$tr['id_nodo_destino']])) {
                            $ordDest = (int)$nodosMap[$tr['id_nodo_destino']]['orden'];
                            $nomDest = $nodosMap[$tr['id_nodo_destino']]['nombre'];
                        }

                        // ¿Este VIN estuvo presente en este tramo?
                        if (!($ordenSubidaVin <= $ordOrig && $ordenBajadaVin >= $ordDest)) {
                            continue;
                        }

                        // Vins a bordo en este tramo
                        $vinsEnTramo = [];
                        $sumaPondTramo = 0.0;
                        foreach ($allVins as $v) {
                            if ($v['ord_sub'] <= $ordOrig && $v['ord_baj'] >= $ordDest) {
                                $vinsEnTramo[] = $v;
                                $seg = (int)($v['id_segmento'] ?? 1);
                                $sumaPondTramo += ($tarifasBasePond[$seg] ?? 27.0);
                            }
                        }
                        $volumenTramo = count($vinsEnTramo);
                        if ($sumaPondTramo <= 0) $sumaPondTramo = (float)$volumenTramo;

                        $costoTramo = (float)$tr['costo_estimado'];
                        if ($idTipoTraslado === 1 || $idTipoTraslado === 3) {
                            $cuotaUnidadTramo = ($volumenTramo > 0) ? ($costoTramo / $volumenTramo) : 0.0;
                        } else {
                            $cuotaUnidadTramo = ($sumaPondTramo > 0) ? ($costoTramo * ($miPeso / $sumaPondTramo)) : 0.0;
                        }
                        $kmTramo = (float)$tr['km_tramo'];

                        $kmRecorridosTotal += $kmTramo;
                        $costoTotalCalculado += $cuotaUnidadTramo;

                        $tramosRecorridos[] = [
                            'num' => $idx++,
                            'origen' => $nomOrig,
                            'destino' => $nomDest,
                            'km' => $kmTramo,
                            'unidades_a_bordo' => $volumenTramo,
                            'factor' => (float)$tr['factor_aplicado'],
                            'costo_tramo' => $costoTramo,
                            'cuota_unidad' => round($cuotaUnidadTramo, 2),
                            'porcentaje' => ($costoTramo > 0) ? round(($cuotaUnidadTramo / $costoTramo) * 100, 1) : 100
                        ];
                    }
                }
            }

            // Fallback si no hay tramos detallados
            if (empty($tramosRecorridos)) {
                $kmEnvio = (float)($detalle['km_total'] ?? 0);
                $costoEnvio = (float)($detalle['costo_total'] ?? 0);
                $costoUnidad = (float)($detalle['costo_unidad'] ?? $costoEnvio);
                $volTotal = count($allVins) > 0 ? count($allVins) : 1;
                $kmRecorridosTotal = $kmEnvio;
                $costoTotalCalculado = $costoUnidad;

                $tramosRecorridos[] = [
                    'num' => 1,
                    'origen' => $detalle['subida_nombre'] ?? $detalle['origen_global'] ?? 'Origen',
                    'destino' => $detalle['bajada_nombre'] ?? $detalle['destino_global'] ?? 'Destino',
                    'km' => $kmEnvio,
                    'unidades_a_bordo' => $volTotal,
                    'factor' => (float)($detalle['factor_promedio'] ?? 1.0),
                    'costo_tramo' => $costoEnvio,
                    'cuota_unidad' => round($costoUnidad, 2),
                    'porcentaje' => ($costoEnvio > 0) ? round(($costoUnidad / $costoEnvio) * 100, 1) : 100
                ];
            }

            // Ajustar diferencia de centavos con el costo_unidad guardado
            if ($detalle['costo_total_unitario'] > 0 && !empty($tramosRecorridos)) {
                $dif = round($detalle['costo_total_unitario'] - array_sum(array_column($tramosRecorridos, 'cuota_unidad')), 2);
                if (abs($dif) > 0.001) {
                    $lastIdx = count($tramosRecorridos) - 1;
                    $tramosRecorridos[$lastIdx]['cuota_unidad'] = round($tramosRecorridos[$lastIdx]['cuota_unidad'] + $dif, 2);
                }
            }

            // Limpiar cualquier búfer de salida antes de renderizar PDF
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            require_once("Libraries/html2pdf/vendor/autoload.php");

            ob_start();
            include "Views/Lgs_envios/hoja_entrega_pdf.php";
            $html = ob_get_clean();

            $pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es', true, 'UTF-8', [10, 10, 10, 10]);
            $pdf->pdf->SetDisplayMode('fullpage');
            $pdf->writeHTML($html);
            $pdf->output("Hoja_Entrega_" . ($detalle['vin'] ?? 'Unidad') . ".pdf", 'I');
            exit;

        } catch (Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            echo "<div style='font-family: Arial, sans-serif; padding: 40px; color: #b91c1c;'>";
            echo "<h2>Error al generar PDF</h2>";
            echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
            echo "</div>";
            exit;
        }
    }

    /**
     * Función temporal para ejecutar la migración de base de datos
     */
    public function migrarDB()
    {
        try {
            $model = new Lgs_enviosModel();
            $db = $model->getConexion();
            
            // Columna tipo_nodo
            try {
                $db->exec("ALTER TABLE `lgs_envios_nodos` ADD COLUMN `tipo_nodo` ENUM('origen','carga','entrega') NOT NULL DEFAULT 'entrega' AFTER `orden`");
                echo "Columna 'tipo_nodo' creada exitosamente.<br>";
            } catch (Throwable $e) {
                echo "Nota sobre 'tipo_nodo': " . $e->getMessage() . "<br>";
            }

            // Columna fecha_estimada
            try {
                $db->exec("ALTER TABLE `lgs_envios_nodos` ADD COLUMN `fecha_estimada` DATETIME NULL AFTER `observaciones`");
                echo "Columna 'fecha_estimada' creada exitosamente.<br>";
            } catch (Throwable $e) {
                echo "Nota sobre 'fecha_estimada': " . $e->getMessage() . "<br>";
            }

            echo "<br><b>Migración finalizada. Ya puedes cerrar esta pestaña y probar guardar tu ruta.</b>";

        } catch (Throwable $e) {
            echo "Error crítico: " . $e->getMessage();
        }
    }

    /**
     * POST: Pausa un envío por incidencia u operación y notifica a comercial
     * URL: {{base_url}}/Lgs_envios/pausarEnvio
     */
    public function pausarEnvio(): void
    {
        try {
            $idEnvio = intval($_POST['id_envio'] ?? 0);
            $motivo = trim($_POST['motivo_pausa'] ?? '');
            $userId = intval($_SESSION['idUser'] ?? 1);
            $userName = $_SESSION['userData']['nombres'] ?? 'Usuario Logística';

            if ($idEnvio <= 0) {
                throw new Exception("ID de envío no válido.");
            }

            if (empty($motivo)) {
                throw new Exception("Debe especificar el motivo o la incidencia por la cual se pausa el envío.");
            }

            $envio = $this->enviosModel->getEnvioCabecera($idEnvio);
            if (empty($envio)) {
                throw new Exception("El envío solicitado no existe.");
            }

            $ok = $this->enviosModel->pausarEnvio($idEnvio, $motivo, $userId);
            if (!$ok) {
                throw new Exception("No se pudo actualizar el estado de pausa del envío.");
            }

            // Notificar a comercial vía correo
            $this->notificarComercialPausaReanudacion($envio, 'PAUSA', $motivo, $userName);

            echo $this->successResponse([
                'id_envio' => $idEnvio,
                'is_pausado' => 1
            ], "Envío pausado correctamente. Se ha notificado al equipo comercial.");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * POST: Reanuda un envío previamente pausado y notifica a comercial
     * URL: {{base_url}}/Lgs_envios/reanudarEnvio
     */
    public function reanudarEnvio(): void
    {
        try {
            $idEnvio = intval($_POST['id_envio'] ?? 0);
            $notas = trim($_POST['notas_reanudacion'] ?? '');
            $userId = intval($_SESSION['idUser'] ?? 1);
            $userName = $_SESSION['userData']['nombres'] ?? 'Usuario Logística';

            if ($idEnvio <= 0) {
                throw new Exception("ID de envío no válido.");
            }

            $envio = $this->enviosModel->getEnvioCabecera($idEnvio);
            if (empty($envio)) {
                throw new Exception("El envío solicitado no existe.");
            }

            $ok = $this->enviosModel->reanudarEnvio($idEnvio, $notas, $userId);
            if (!$ok) {
                throw new Exception("No se pudo reanudar el envío.");
            }

            // Notificar a comercial vía correo
            $this->notificarComercialPausaReanudacion($envio, 'REANUDACION', $notas ?: 'Operación reanudada normalmente.', $userName);

            echo $this->successResponse([
                'id_envio' => $idEnvio,
                'is_pausado' => 0
            ], "Envío reanudado correctamente. Se ha notificado al equipo comercial.");
        } catch (Throwable $e) {
            echo $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Envía notificación a comercial cuando un envío se pausa o reanuda
     */
    private function notificarComercialPausaReanudacion(array $envio, string $accion, string $motivo, string $usuario): void
    {
        try {
            $folio = $envio['folio'] ?? 'Sin Folio';
            $origen = $envio['origen'] ?? '-';
            $destino = $envio['destino'] ?? '-';
            $trasladista = $envio['trasladista'] ?? '-';
            $esPausa = ($accion === 'PAUSA');

            $asunto = $esPausa 
                ? "⚠️ ALERTA LOGÍSTICA: Envío {$folio} PAUSADO en Ruta"
                : "✅ AVISO LOGÍSTICA: Envío {$folio} REANUDADO";

            // Consultar correos del equipo comercial (roles 60: Admin Clientes, 69: Pedidos a Distribuidores, 1: Admin)
            $db = $this->enviosModel->getConexion();
            $sqlUsuarios = "SELECT email_user FROM usuarios WHERE rolid IN (60, 69, 1) AND status = 1 AND email_user IS NOT NULL";
            $stmt = $db->query($sqlUsuarios);
            $correos = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

            // Filtrar correos válidos y agregar webmaster si está definido
            $destinatarios = array_filter(array_unique($correos), function($e) {
                return filter_var(trim($e), FILTER_VALIDATE_EMAIL);
            });

            if (defined('MAIL_WEBMASTER') && filter_var(MAIL_WEBMASTER, FILTER_VALIDATE_EMAIL)) {
                $destinatarios[] = MAIL_WEBMASTER;
            }

            if (empty($destinatarios)) {
                return;
            }

            // Cuerpo del correo HTML estilizado
            $colorHeader = $esPausa ? '#DC2626' : '#16A34A';
            $tituloHeader = $esPausa ? 'ENVÍO PAUSADO POR INCIDENCIA' : 'ENVÍO REANUDADO';
            $labelMotivo = $esPausa ? 'Motivo de la Pausa / Incidencia' : 'Observaciones de Reanudación';

            $cuerpoHtml = "
            <div style='font-family: Arial, sans-serif; max-width: 650px; margin: auto; border: 1px solid #E2E8F0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);'>
                <div style='background-color: {$colorHeader}; color: #ffffff; padding: 24px; text-align: center;'>
                    <h2 style='margin: 0; font-size: 20px; text-transform: uppercase; letter-spacing: 1px;'>{$tituloHeader}</h2>
                    <p style='margin: 8px 0 0 0; font-size: 14px; opacity: 0.9;'>Folio: <strong>{$folio}</strong></p>
                </div>
                <div style='padding: 24px; background-color: #ffffff;'>
                    <p style='font-size: 14px; color: #334155; margin-bottom: 20px;'>
                        Se ha registrado un evento de <strong>" . ($esPausa ? 'PAUSA' : 'REANUDACIÓN') . "</strong> en el monitoreo logístico del envío. A continuación los detalles para seguimiento comercial:
                    </p>
                    <table style='width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 20px;'>
                        <tr style='border-bottom: 1px solid #F1F5F9;'>
                            <td style='padding: 8px 0; color: #64748B; width: 35%;'><strong>Folio Envío:</strong></td>
                            <td style='padding: 8px 0; color: #0F172A;'><strong>{$folio}</strong></td>
                        </tr>
                        <tr style='border-bottom: 1px solid #F1F5F9;'>
                            <td style='padding: 8px 0; color: #64748B;'><strong>Origen ➔ Destino:</strong></td>
                            <td style='padding: 8px 0; color: #0F172A;'>{$origen} ➔ {$destino}</td>
                        </tr>
                        <tr style='border-bottom: 1px solid #F1F5F9;'>
                            <td style='padding: 8px 0; color: #64748B;'><strong>Trasladista:</strong></td>
                            <td style='padding: 8px 0; color: #0F172A;'>{$trasladista}</td>
                        </tr>
                        <tr style='border-bottom: 1px solid #F1F5F9;'>
                            <td style='padding: 8px 0; color: #64748B;'><strong>Registrado por:</strong></td>
                            <td style='padding: 8px 0; color: #0F172A;'>{$usuario}</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 0; color: #64748B;'><strong>Fecha / Hora:</strong></td>
                            <td style='padding: 8px 0; color: #0F172A;'>" . date('Y-m-d H:i:s') . "</td>
                        </tr>
                    </table>
                    <div style='background-color: " . ($esPausa ? '#FEF2F2' : '#F0FDF4') . "; border-left: 4px solid {$colorHeader}; padding: 14px 18px; border-radius: 6px; margin-bottom: 20px;'>
                        <strong style='color: " . ($esPausa ? '#991B1B' : '#166534') . "; font-size: 13px; display: block; margin-bottom: 4px;'>{$labelMotivo}:</strong>
                        <p style='margin: 0; font-size: 13px; color: #1E293B;'>{$motivo}</p>
                    </div>
                    <div style='text-align: center; margin-top: 25px;'>
                        <a href='" . base_url() . "/Lgs_envios' style='background-color: #1E293B; color: #ffffff; padding: 10px 24px; text-decoration: none; border-radius: 20px; font-size: 13px; font-weight: bold;'>Ver en Sistema de Logística</a>
                    </div>
                </div>
                <div style='background-color: #F8FAFC; padding: 14px; text-align: center; font-size: 11px; color: #94A3B8; border-top: 1px solid #E2E8F0;'>
                    Este es un aviso automático generado por el Módulo de Logística MRP LDR Solutions.
                </div>
            </div>
            ";

            // Enviar con PHPMailer
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = MAIL_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = MAIL_USER;
            $mail->Password   = MAIL_PASS;
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port       = MAIL_PORT;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom(MAIL_USER, MAIL_FROM_NAME);
            $primerDest = array_shift($destinatarios);
            $mail->addAddress($primerDest);

            foreach ($destinatarios as $correoCc) {
                $mail->addCC($correoCc);
            }

            $mail->isHTML(true);
            $mail->Subject = $asunto;
            $mail->Body    = $cuerpoHtml;
            $mail->send();
        } catch (Throwable $e) {
            error_log("Error al notificar pausa/reanudación a comercial: " . $e->getMessage());
        }
    }
}
?>
