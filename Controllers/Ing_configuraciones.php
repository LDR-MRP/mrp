<?php
class Ing_configuraciones extends Controllers
{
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
        getPermisos(ING_CONFIGURACIONES);
    }

    // Estados que se pueden capturar manualmente. AUTORIZADO y BLOQUEADO
    // quedan reservados para el motor de reglas automático (Épica 3).
    const ESTADOS_MANUALES = ['BORRADOR', 'EN_REVISION', 'EN_CORRECCION', 'OBSOLETO'];

    public function Ing_configuraciones()
    {
        if (empty($_SESSION['permisosMod']['r'])) {
            header("Location:" . base_url() . '/dashboard');
        }
        $data['page_tag'] = "Configuraciones";
        $data['page_title'] = "Configuraciones de vehículo";
        $data['page_name'] = "Configuraciones";
        $data['page_functions_js'] = "functions_ing_configuraciones.js";
        $this->views->getView($this, "ing_configuraciones", $data);
    }

    public function getConfiguraciones()
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $arrData = $this->model->selectConfiguraciones();
            for ($i = 0; $i < count($arrData); $i++) {
                $arrData[$i]['tipo_origen_label'] = $arrData[$i]['tipo_origen'] == 'NACIONAL' ? 'Nacional' : 'Importado';
                $arrData[$i]['motor_label'] = trim(($arrData[$i]['motor_fabricante'] ?? ''));
                $arrData[$i]['transmision_label'] = trim(($arrData[$i]['transmision_fabricante'] ?? '') . ' ' . ($arrData[$i]['transmision_modelo'] ?? ''));
                $arrData[$i]['estado_label'] = $this->estadoBadge($arrData[$i]['estado']);
                // SKU generado al dar de alta en inventario (wms_inventario.cve_articulo) [22-oct-2026]
                $arrData[$i]['sku_label'] = !empty($arrData[$i]['sku'])
                    ? '<span class="fw-semibold">' . htmlspecialchars($arrData[$i]['sku']) . '</span>'
                    : '<span class="badge bg-light text-muted">Sin alta</span>';

                $btnEdit = '';
                $btnDelete = '';
                if (!empty($_SESSION['permisosMod']['u'])) {
                    $btnEdit = '<button class="btn btn-sm btn-soft-warning edit-list" title="Editar configuración" onClick="fntEditInfo(' . $arrData[$i]['id_configuracion'] . ')"><i class="ri-pencil-fill align-bottom"></i></button>';
                }
                if (!empty($_SESSION['permisosMod']['d'])) {
                    $btnDelete = '<button class="btn btn-sm btn-soft-danger remove-list" title="Eliminar configuración" onClick="fntDelInfo(' . $arrData[$i]['id_configuracion'] . ')"><i class="ri-delete-bin-5-fill align-bottom"></i></button>';
                }
                $arrData[$i]['options'] = '<div class="text-center">' . $btnEdit . ' ' . $btnDelete . '</div>';
            }
            echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    public function getConfiguracion($id)
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $intId = intval($id);
            $arrData = $this->model->selectConfiguracion($intId);
            if (empty($arrData)) {
                $arrResponse = array('status' => false, 'msg' => 'Datos no encontrados.');
            } else {
                $arrResponse = array('status' => true, 'data' => $arrData);
            }
            echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    public function setConfiguracion()
    {
        if ($_POST) {
            if (empty($_POST['id-sublinea-select']) || empty($_POST['nombre-unidad-input']) || empty($_POST['clave-vehicular-input'])) {
                $arrResponse = array('status' => false, 'msg' => 'El modelo, el nombre de unidad y la clave vehicular son obligatorios.');
            } else {
                $intIdConfiguracion = intval($_POST['id_configuracion']);
                $request = false;
                $option = 1;
                $idusuario = $_SESSION['userData']['idusuario'] ?? null;
                $antes = $intIdConfiguracion > 0 ? $this->model->selectConfiguracion($intIdConfiguracion) : [];

                $estado = strClean($_POST['estado-select'] ?? 'BORRADOR');
                if (!in_array($estado, self::ESTADOS_MANUALES)) {
                    $estado = 'BORRADOR';
                }

                $data = [
                    'id_sublineaproducto' => intval($_POST['id-sublinea-select']),
                    'tipo_origen'         => in_array(($_POST['tipo-origen-select'] ?? ''), ['NACIONAL', 'IMPORTADO']) ? $_POST['tipo-origen-select'] : 'NACIONAL',
                    'nombre_unidad'       => strClean($_POST['nombre-unidad-input']),
                    'nombre_comercial'    => strClean($_POST['nombre-comercial-input'] ?? ''),
                    'codigo_modelo'       => strClean($_POST['codigo-modelo-input'] ?? ''),
                    'clave_vehicular'     => strClean($_POST['clave-vehicular-input']),
                    'peso_bruto'          => $_POST['peso-bruto-input'] !== '' ? floatval($_POST['peso-bruto-input']) : null,
                    'nivel_emisiones'     => strClean($_POST['nivel-emisiones-input'] ?? ''),
                    'id_motor'            => !empty($_POST['id-motor-select']) ? intval($_POST['id-motor-select']) : null,
                    'id_transmision'      => !empty($_POST['id-transmision-select']) ? intval($_POST['id-transmision-select']) : null,
                    // Combustible = tipo de motor del glosario VIN (posición 6). El código
                    // para el SKU se toma de cat_vin_tipo_motor.clave_sku (ver abajo) [01-dic-2026]
                    'id_tipo_motor_vin'   => !empty($_POST['id-tipo-motor-vin-select']) ? intval($_POST['id-tipo-motor-vin-select']) : null,
                    'combustible'         => '',
                    // Posición 4 del NIV; la captura del VIN base lo toma de aquí (30-nov-2026)
                    'id_tipo_vehiculo_vin' => !empty($_POST['id-tipo-vehiculo-vin-select']) ? intval($_POST['id-tipo-vehiculo-vin-select']) : null,
                    'estado'              => $estado,
                    'version'             => strClean($_POST['version-input'] ?? ''),
                    'version_unidad'      => strClean($_POST['version-unidad-input'] ?? ''),
                    // Solo HEAVY DUTY TRUCK; en otros modelos se guarda NULL. Entra al SKU al final (ej. -3.78) desde el 20-oct-2026.
                    'paso_diferencial'    => null,
                ];

                // Tipo de motor / combustible (cat_vin_tipo_motor): debe existir, estar
                // activo (salvo que no haya cambiado) y tener clave para el SKU.
                if ($data['id_tipo_motor_vin'] !== null) {
                    $mismoMotor = intval($antes['id_tipo_motor_vin'] ?? 0) === $data['id_tipo_motor_vin'];
                    $tm = $this->model->selectTipoMotorVin($data['id_tipo_motor_vin']);
                    if (empty($tm) || (intval($tm['estado']) !== 1 && !$mismoMotor)) {
                        echo json_encode(array('status' => false, 'msg' => 'El tipo de motor / combustible seleccionado no es válido o está inactivo.'), JSON_UNESCAPED_UNICODE);
                        die();
                    }
                    // Si no cambió, se conserva el código que ya tenía (no mueve el SKU,
                    // ej. LNG dentro de Gas Natural)
                    $data['combustible'] = ($mismoMotor && trim((string) ($antes['combustible'] ?? '')) !== '')
                        ? $antes['combustible']
                        : trim((string) $tm['clave_sku']);
                    if ($data['combustible'] === '') {
                        echo json_encode(array('status' => false, 'msg' => "El tipo de motor \"{$tm['descripcion']}\" no tiene clave SKU. Defínala en Captura de VIN › Parámetros del glosario (Tipo de motor)."), JSON_UNESCAPED_UNICODE);
                        die();
                    }
                }

                // Tipo de vehículo del NIV: debe existir y estar activo, salvo que sea
                // el mismo que ya tenía la configuración (pudo desactivarse después)
                if ($data['id_tipo_vehiculo_vin'] !== null
                    && intval($antes['id_tipo_vehiculo_vin'] ?? 0) !== $data['id_tipo_vehiculo_vin']
                    && !$this->model->existeTipoVehiculoVinActivo($data['id_tipo_vehiculo_vin'])) {
                    echo json_encode(array('status' => false, 'msg' => 'El tipo de vehículo (NIV) seleccionado no es válido o está inactivo.'), JSON_UNESCAPED_UNICODE);
                    die();
                }

                $requierePasoDif = $this->model->requierePasoDiferencial($data['id_sublineaproducto']);
                if ($requierePasoDif) {
                    $pasoDif = strClean($_POST['paso-diferencial-input'] ?? '');
                    if ($pasoDif === '') {
                        echo json_encode(array('status' => false, 'msg' => 'El paso diferencial es obligatorio para el modelo HEAVY DUTY TRUCK.'), JSON_UNESCAPED_UNICODE);
                        die();
                    }
                    $data['paso_diferencial'] = mb_substr($pasoDif, 0, 50);
                }

                if ($intIdConfiguracion == 0) {
                    if (!empty($_SESSION['permisosMod']['w'])) {
                        $request = $this->model->insertConfiguracion($data);
                        $option = 1;

                        if (!empty($request) && $request !== 'exist') {
                            $this->model->logAudit(
                                intval($request),
                                AuditAction::CREATED,
                                "Alta de configuración: {$data['nombre_unidad']} (clave vehicular {$data['clave_vehicular']})",
                                $idusuario
                            );
                        }
                    }
                } else {
                    if (!empty($_SESSION['permisosMod']['u'])) {
                        $request = $this->model->updateConfiguracion($intIdConfiguracion, $data);
                        $option = 2;

                        if (!empty($request) && $request !== 'exist') {
                            $this->model->logAudit(
                                $intIdConfiguracion,
                                AuditAction::UPDATED,
                                auditDiff($antes, $data),
                                $idusuario
                            );
                        }
                    }
                }

                if ($request === 'exist') {
                    $arrResponse = array('status' => false, 'msg' => '¡Atención! Ya existe una configuración con ese modelo, origen, clave vehicular, configuración, versión y paso diferencial. Cambie la configuración, la versión o el paso diferencial para registrarla como una variante.');
                } else if (!empty($request)) {
                    $idConfiguracionGuardada = $option == 1 ? intval($request) : $intIdConfiguracion;
                    $arrResponse = $option == 1
                        ? array('status' => true, 'msg' => 'La configuración se registró exitosamente.', 'tipo' => 'insert', 'id_configuracion' => $idConfiguracionGuardada)
                        : array('status' => true, 'msg' => 'La configuración se actualizó correctamente.', 'tipo' => 'update', 'id_configuracion' => $idConfiguracionGuardada);

                    $evaluacion = (new Ing_reglasService())->evaluarConfiguracion($idConfiguracionGuardada, 'GUARDADO');
                    if ($evaluacion['cambio']) {
                        $arrResponse['msg'] .= ' ' . $this->mensajeEvaluacion($evaluacion);
                    }
                    $arrResponse['evaluacion'] = $evaluacion;
                } else {
                    $arrResponse = array('status' => false, 'msg' => 'No fue posible guardar la configuración.');
                }
            }
            echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    public function delConfiguracion()
    {
        if ($_POST) {
            if (!empty($_SESSION['permisosMod']['d'])) {
                $intId = intval($_POST['id_configuracion']);
                $request = $this->model->deleteConfiguracion($intId);
                $arrResponse = $request
                    ? array('status' => true, 'msg' => 'La configuración fue eliminada satisfactoriamente.')
                    : array('status' => false, 'msg' => 'Error al eliminar la configuración.');
                echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
            }
        }
        die();
    }

    // ------------------------------------------------------------------
    // ESPECIFICACIONES TÉCNICAS
    // ------------------------------------------------------------------
    public function getEspecificaciones($idConfiguracion)
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $arrData = $this->model->selectEspecificacionesConfiguracion(intval($idConfiguracion));
            echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    public function setEspecificaciones()
    {
        if ($_POST) {
            $intIdConfiguracion = intval($_POST['id_configuracion'] ?? 0);
            if ($intIdConfiguracion <= 0) {
                $arrResponse = array('status' => false, 'msg' => 'Primero guarda los datos generales de la configuración.');
            } else if (empty($_SESSION['permisosMod']['u']) && empty($_SESSION['permisosMod']['w'])) {
                $arrResponse = array('status' => false, 'msg' => 'No tienes permiso para esta acción.');
            } else {
                $idusuario = $_SESSION['userData']['idusuario'] ?? null;
                $valores = $_POST['valor'] ?? [];
                $ok = true;
                foreach ($valores as $idEspecificacion => $valor) {
                    $result = $this->model->upsertEspecificacionValor($intIdConfiguracion, intval($idEspecificacion), strClean($valor));
                    if (!$result) {
                        $ok = false;
                    }
                }
                if ($ok) {
                    $this->model->logAudit(
                        $intIdConfiguracion,
                        AuditAction::UPDATED,
                        'Especificaciones actualizadas (' . count($valores) . ' campos capturados).',
                        $idusuario
                    );
                    $arrResponse = array('status' => true, 'msg' => 'Las especificaciones se guardaron correctamente.');
                    $evaluacion = (new Ing_reglasService())->evaluarConfiguracion($intIdConfiguracion, 'GUARDADO');
                    if ($evaluacion['cambio']) {
                        $arrResponse['msg'] .= ' ' . $this->mensajeEvaluacion($evaluacion);
                    }
                    $arrResponse['evaluacion'] = $evaluacion;
                } else {
                    $arrResponse = array('status' => false, 'msg' => 'Ocurrió un error al guardar alguna de las especificaciones.');
                }
            }
            echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    // ------------------------------------------------------------------
    // CERTIFICACIONES
    // ------------------------------------------------------------------
    public function getCertificaciones($idConfiguracion)
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $arrData = $this->model->selectCertificacionesConfiguracion(intval($idConfiguracion));
            echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    public function setCertificaciones()
    {
        if ($_POST) {
            $intIdConfiguracion = intval($_POST['id_configuracion'] ?? 0);
            if ($intIdConfiguracion <= 0) {
                $arrResponse = array('status' => false, 'msg' => 'Primero guarda los datos generales de la configuración.');
            } else if (empty($_SESSION['permisosMod']['u']) && empty($_SESSION['permisosMod']['w'])) {
                $arrResponse = array('status' => false, 'msg' => 'No tienes permiso para esta acción.');
            } else {
                $certificaciones = json_decode($_POST['certificaciones'] ?? '[]', true);
                $arrResponse = (new Ing_certificacionesService())->guardar(
                    $intIdConfiguracion,
                    is_array($certificaciones) ? $certificaciones : [],
                    $_FILES,
                    $_SESSION['userData']['idusuario'] ?? null,
                    'Ingeniería'
                );
            }
            echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    // ------------------------------------------------------------------
    // MOTOR DE REGLAS (Épica 3)
    // ------------------------------------------------------------------
    public function getHistorial($idConfiguracion)
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $reglasModel = new Ing_reglasModel();
            $arrData = $reglasModel->selectLogConfiguracion(intval($idConfiguracion));
            foreach ($arrData as &$row) {
                $row['origen_label'] = [
                    'GUARDADO'          => 'Al guardar',
                    'MANUAL'            => 'Reevaluación manual',
                    'TAREA_PROGRAMADA'  => 'Tarea programada',
                ][$row['origen']] ?? $row['origen'];
            }
            echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    // Permite forzar la reevaluación de todas las configuraciones vigilables
    // sin esperar a la tarea programada diaria (útil mientras esta se configura
    // en el servidor, o para revisar el efecto de un cambio en un catálogo).
    public function ejecutarReglasManual()
    {
        if ($_POST) {
            if (empty($_SESSION['permisosMod']['u'])) {
                $arrResponse = array('status' => false, 'msg' => 'No tienes permiso para esta acción.');
            } else {
                $resumen = (new Ing_reglasService())->evaluarTodas('MANUAL');
                $arrResponse = array(
                    'status' => true,
                    'msg' => 'Reevaluación completada: ' . $resumen['autorizadas'] . ' autorizada(s), '
                        . $resumen['bloqueadas'] . ' bloqueada(s), ' . $resumen['correccion'] . ' en corrección, '
                        . $resumen['sin_cambio'] . ' sin cambio (de ' . $resumen['total'] . ' evaluadas).',
                    'resumen' => $resumen,
                );
            }
            echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    // ------------------------------------------------------------------
    // PROGRESO (línea de proceso: datos generales / especificaciones /
    // certificaciones / autorizado). Solo lectura, reutiliza el motor de
    // reglas de la Épica 3 (Ing_reglasService) sin cambiar el estado.
    // ------------------------------------------------------------------
    public function getProgreso($idConfiguracion)
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $progreso = (new Ing_reglasService())->evaluarProgreso(intval($idConfiguracion));

            if (empty($progreso)) {
                echo json_encode(array('status' => false, 'msg' => 'Datos no encontrados.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $progreso['status'] = true;
            $progreso['estado_label'] = $this->estadoBadge($progreso['estado']);
            echo json_encode($progreso, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    // ------------------------------------------------------------------
    // ALTA EN INVENTARIO (WMS) — botón en la ficha técnica cuando AUTORIZADO.
    // Crea el SKU en wms_inventario (tipo_elemento='P'); el VIN de cada
    // unidad física se genera después en el módulo VIN (Inv_series).
    // ------------------------------------------------------------------
    public function setAltaInventario()
    {
        if ($_POST) {
            if (empty($_SESSION['permisosMod']['w'])) {
                echo json_encode(array('status' => false, 'msg' => 'No tienes permiso para esta acción.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $intId = intval($_POST['id_configuracion'] ?? 0);
            if ($intId == 0) {
                echo json_encode(array('status' => false, 'msg' => 'Configuración no válida.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $config = $this->model->selectConfiguracionParaAltaInventario($intId);
            if (empty($config)) {
                echo json_encode(array('status' => false, 'msg' => 'La configuración no existe.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            if (!empty($config['id_inventario'])) {
                $sku = $this->model->selectSkuInventario((int) $config['id_inventario']);
                echo json_encode(array(
                    'status'        => true,
                    'msg'           => 'Esta configuración ya estaba dada de alta en inventario.',
                    'cve_articulo'  => $sku['cve_articulo'] ?? null,
                    'id_inventario' => (int) $config['id_inventario'],
                ), JSON_UNESCAPED_UNICODE);
                die();
            }


            if ($config['estado'] !== 'AUTORIZADO') {
                echo json_encode(array('status' => false, 'msg' => 'Solo se puede dar de alta en inventario una configuración AUTORIZADA. Estado actual: ' . $config['estado'] . '.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            if (empty($config['idlineaproducto'])) {
                echo json_encode(array('status' => false, 'msg' => 'La configuración no tiene línea de producto (segmento) asociada.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $sku = $this->model->generarSkuUnico($config);

            $pdo = $this->model->getConexion();
            $pdo->beginTransaction();
            try {
                $idInventario = $this->model->crearInventarioParaConfiguracion($config, $sku);
                if (empty($idInventario)) {
                    throw new Exception('No fue posible crear el artículo de inventario.');
                }

                if (!empty($config['id_sublineaproducto'])) {
                    $idLinea = $this->model->insertarSublineaInventario((int) $idInventario, (int) $config['id_sublineaproducto']);
                    if (empty($idLinea)) {
                        throw new Exception('No fue posible registrar la sublínea del artículo de inventario.');
                    }
                }

                $ok = $this->model->vincularInventarioConfiguracion($intId, $idInventario);
                if (!$ok) {
                    throw new Exception('No fue posible vincular el artículo de inventario a la configuración.');
                }

                $pdo->commit();

                $skuRow = $this->model->selectSkuInventario($idInventario);

                $this->model->logAudit(
                    $intId,
                    AuditAction::UPDATED,
                    "Dada de alta en inventario. SKU generado: " . ($skuRow['cve_articulo'] ?? $sku),
                    $_SESSION['userData']['idusuario'] ?? null
                );

                echo json_encode(array(
                    'status'        => true,
                    'msg'           => 'Configuración dada de alta en inventario correctamente.',
                    'cve_articulo'  => $skuRow['cve_articulo'] ?? null,
                    'id_inventario' => $idInventario,
                ), JSON_UNESCAPED_UNICODE);
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(array('status' => false, 'msg' => 'Error al dar de alta en inventario: ' . $e->getMessage()), JSON_UNESCAPED_UNICODE);
            }
        }
        die();
    }

    // ------------------------------------------------------------------
    // ACTUALIZAR SKU — vuelve a generar el SKU interno con los datos actuales
    // de la configuración (ya dada de alta) y lo aplica a wms_inventario.
    // confirmar=0 solo calcula y compara (vista previa); confirmar=1 aplica.
    // ------------------------------------------------------------------
    public function setActualizarSku()
    {
        if ($_POST) {
            if (empty($_SESSION['permisosMod']['w'])) {
                echo json_encode(array('status' => false, 'msg' => 'No tienes permiso para esta acción.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $intId = intval($_POST['id_configuracion'] ?? 0);
            $confirmar = !empty($_POST['confirmar']);
            $config = $intId > 0 ? $this->model->selectConfiguracionParaAltaInventario($intId) : null;

            if (empty($config)) {
                echo json_encode(array('status' => false, 'msg' => 'La configuración no existe.'), JSON_UNESCAPED_UNICODE);
                die();
            }
            if (empty($config['id_inventario'])) {
                echo json_encode(array('status' => false, 'msg' => 'La configuración todavía no está dada de alta en inventario.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $idInventario = (int) $config['id_inventario'];
            $inv = $this->model->selectSkuInventario($idInventario);
            $actual = $inv['cve_articulo'] ?? '';
            $descActual = $inv['descripcion'] ?? '';
            $nuevo = $this->model->generarSkuUnico($config, $idInventario);
            $descNueva = $this->model->descripcionInventario($config);
            $notasActual = $inv['notas'] ?? '';
            $notasNueva = $this->model->notasInventario($config);

            $cambiaSku = $nuevo !== $actual;
            $cambiaDesc = $descNueva !== $descActual;
            $cambiaNotas = $notasNueva !== $notasActual;
            $datos = array(
                'status'      => true,
                'cambia'      => ($cambiaSku || $cambiaDesc || $cambiaNotas),
                'cambia_sku'  => $cambiaSku,
                'cambia_desc' => $cambiaDesc,
                'actual'      => $actual,
                'nuevo'       => $nuevo,
                'desc_actual' => $descActual,
                'desc_nueva'  => $descNueva,
            );

            if (!$datos['cambia']) {
                $datos['msg'] = 'El SKU y la descripción ya están actualizados.';
                echo json_encode($datos, JSON_UNESCAPED_UNICODE);
                die();
            }

            if (!$confirmar) {
                echo json_encode($datos, JSON_UNESCAPED_UNICODE);
                die();
            }

            if (!$this->model->actualizarSkuInventario($idInventario, $nuevo, $descNueva, $notasNueva)) {
                echo json_encode(array('status' => false, 'msg' => 'No fue posible actualizar el SKU en inventario.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $detalle = array();
            if ($cambiaSku) {
                $detalle[] = "SKU: '" . $actual . "' -> '" . $nuevo . "'";
            }
            if ($cambiaDesc) {
                $detalle[] = "descripción: '" . $descActual . "' -> '" . $descNueva . "'";
            }
            if ($cambiaNotas) {
                $detalle[] = "notas: '" . $notasActual . "' -> '" . $notasNueva . "'";
            }
            $this->model->logAudit(
                $intId,
                AuditAction::UPDATED,
                'Inventario actualizado (' . implode('; ', $detalle) . ')',
                $_SESSION['userData']['idusuario'] ?? null
            );

            $datos['msg'] = 'SKU y descripción actualizados correctamente.';
            echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    // ------------------------------------------------------------------
    // FICHA TÉCNICA (vista de solo lectura con todo lo capturado)
    // ------------------------------------------------------------------
    public function getFichaTecnica($idConfiguracion)
    {
        if (!empty($_SESSION['permisosMod']['r'])) {
            $intId = intval($idConfiguracion);
            $config = $this->model->selectFichaTecnica($intId);

            if (empty($config)) {
                echo json_encode(array('status' => false, 'msg' => 'Datos no encontrados.'), JSON_UNESCAPED_UNICODE);
                die();
            }

            $config['tipo_origen_label'] = $config['tipo_origen'] == 'NACIONAL' ? 'Nacional' : 'Importado';
            $config['estado_label'] = $this->estadoBadge($config['estado']);

            $especificaciones = $this->model->selectEspecificacionesConfiguracion($intId);
            $grupos = [];
            foreach ($especificaciones as $esp) {
                $grupos[$esp['categoria']][] = $esp;
            }

            $certificaciones = $this->model->selectCertificacionesConfiguracion($intId);
            foreach ($certificaciones as &$cert) {
                $cert['estado_label'] = $this->certificacionBadge($cert['estado'] ?? null);
            }
            unset($cert);

            $arrResponse = array(
                'status'           => true,
                'configuracion'    => $config,
                'especificaciones' => $grupos,
                'certificaciones'  => $certificaciones,
            );
            echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
        }
        die();
    }

    private function mensajeEvaluacion(array $evaluacion): string
    {
        switch ($evaluacion['estado_nuevo']) {
            case 'AUTORIZADO':
                return 'El sistema la autorizó automáticamente al cumplir todas las reglas.';
            case 'BLOQUEADO':
                return 'El sistema la bloqueó automáticamente: ' . implode('; ', $evaluacion['motivos']) . '.';
            case 'EN_CORRECCION':
                return 'Quedó en corrección: ' . implode('; ', $evaluacion['motivos']) . '.';
            default:
                return '';
        }
    }

    private function estadoBadge($estado)
    {
        $map = [
            'BORRADOR'     => 'bg-secondary',
            'EN_REVISION'  => 'bg-info',
            'EN_CORRECCION' => 'bg-warning text-dark',
            'AUTORIZADO'   => 'bg-success',
            'BLOQUEADO'    => 'bg-danger',
            'OBSOLETO'     => 'bg-dark',
        ];
        $labels = [
            'BORRADOR'     => 'Borrador',
            'EN_REVISION'  => 'En revisión',
            'EN_CORRECCION' => 'En corrección',
            'AUTORIZADO'   => 'Autorizado',
            'BLOQUEADO'    => 'Bloqueado',
            'OBSOLETO'     => 'Obsoleto',
        ];
        $class = $map[$estado] ?? 'bg-secondary';
        $label = $labels[$estado] ?? $estado;
        return '<span class="badge ' . $class . '">' . $label . '</span>';
    }

    private function certificacionBadge($estado)
    {
        $map = [
            'NO_APLICA'     => 'bg-secondary',
            'PENDIENTE'     => 'bg-secondary',
            'EN_PROCESO'    => 'bg-info',
            'VIGENTE'       => 'bg-success',
            'POR_VENCER'    => 'bg-warning text-dark',
            'VENCIDA'       => 'bg-danger',
            'POR_REVISAR'   => 'bg-warning text-dark',
            'NO_DISPONIBLE' => 'bg-dark',
        ];
        $labels = [
            'NO_APLICA'     => 'No aplica',
            'PENDIENTE'     => 'Pendiente',
            'EN_PROCESO'    => 'En proceso',
            'VIGENTE'       => 'Vigente',
            'POR_VENCER'    => 'Por vencer',
            'VENCIDA'       => 'Vencida',
            'POR_REVISAR'   => 'Por revisar',
            'NO_DISPONIBLE' => 'No disponible',
        ];
        if (empty($estado)) {
            return '<span class="badge bg-secondary">Sin capturar</span>';
        }
        $class = $map[$estado] ?? 'bg-secondary';
        $label = $labels[$estado] ?? $estado;
        return '<span class="badge ' . $class . '">' . $label . '</span>';
    }

    // Catálogo de tipo de vehículo del NIV (posición 4) para el select de Configuraciones
    public function getSelectTiposVehiculoVin()
    {
        if (empty($_SESSION['permisosMod']['r'])) {
            echo json_encode([]);
            die();
        }
        echo json_encode($this->model->selectTiposVehiculoVin() ?: [], JSON_UNESCAPED_UNICODE);
        die();
    }

    // Catálogo de tipo de motor / combustible del NIV (posición 6) para Configuraciones
    public function getSelectTiposMotorVin()
    {
        if (empty($_SESSION['permisosMod']['r'])) {
            echo json_encode([]);
            die();
        }
        echo json_encode($this->model->selectTiposMotorVin() ?: [], JSON_UNESCAPED_UNICODE);
        die();
    }
}
