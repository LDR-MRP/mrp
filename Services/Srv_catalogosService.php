<?php

/**
 * Administración de los catálogos de servicio. Los payload llegan validados por
 * Requests/Srv_catalogos; aquí viven las reglas que dependen de la BD.
 * Los catálogos son globales: no tienen alcance por planta.
 */
class Srv_catalogosService
{
    use Loggable;

    private const ACTIVO = 2;
    /** Reactivos activos por checklist: cada uno negativo exige su foto y el envío admite 20 archivos. */
    private const MAX_REACTIVOS = 15;
    private const NOMBRES = [
        Srv_catalogoModel::TIPO => 'tipo de servicio',
        Srv_catalogoModel::CAMPO => 'campo técnico',
        Srv_catalogoModel::OPCION => 'opción',
        Srv_catalogoModel::REACTIVO => 'reactivo de inspección final',
        Srv_catalogoModel::REACTIVO_INICIAL => 'reactivo de inspección inicial',
    ];
    private const CLAVE_MAX = [
        Srv_catalogoModel::TIPO => 20, Srv_catalogoModel::CAMPO => 60,
        Srv_catalogoModel::REACTIVO => 60, Srv_catalogoModel::REACTIVO_INICIAL => 60,
    ];
    /** Valor interno del checklist (API y srv_cat_checklist.checklist) y su sección del modelo. */
    private const CHECKLISTS = [
        'inicial' => Srv_catalogoModel::REACTIVO_INICIAL,
        'calidad' => Srv_catalogoModel::REACTIVO,
    ];
    private const CHECKLIST_NOMBRES = [
        Srv_catalogoModel::REACTIVO_INICIAL => 'checklist de inspección inicial',
        Srv_catalogoModel::REACTIVO => 'checklist de inspección final',
    ];

    private Srv_catalogoModel $model;
    private Srv_permisosService $policy;
    private PDO $db;

    public function __construct(?Srv_catalogoModel $model = null, ?Srv_permisosService $policy = null)
    {
        $this->model = $model ?? new Srv_catalogoModel();
        $this->db = $this->model->getConexion();
        $this->policy = $policy ?? new Srv_permisosService();
    }

    public function index(array $user): ServiceResponse
    {
        return $this->run(function () use ($user): array {
            $this->permission($user, 'r');
            return array_map(fn(array $row): array => $this->typeData($row) + [
                'campos_activos' => (int)$row['campos_activos'],
                'reactivos_activos' => (int)$row['reactivos_activos'],
                'reactivos_inicial_activos' => (int)$row['reactivos_inicial_activos'],
                'checklists_faltantes' => $this->missing(
                    (int)$row['reactivos_inicial_obligatorios'], (int)$row['reactivos_obligatorios']),
                'disponible' => $this->available($row),
            ], $this->model->types());
        });
    }

    /**
     * Tipos para las pantallas de la OT. Incluye los no disponibles, que siguen sirviendo como
     * filtro. Uso interno: quien llama valida el permiso de operar OT.
     */
    public function typeOptions(): array
    {
        return array_map(fn(array $row): array => [
            'valor' => $row['clave'], 'etiqueta' => $row['nombre'], 'disponible' => $this->available($row),
        ], $this->model->types());
    }

    public function show(int $id, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $user): array {
            $this->permission($user, 'r');
            return $this->detail($id);
        });
    }

    public function storeType(array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($payload, $user): array {
            $this->permission($user, 'w');
            $this->begin();
            $id = $this->create(Srv_catalogoModel::TIPO, null, $payload['nombre'], $payload, $user);
            return $this->detail($id);
        }, 201);
    }

    public function updateType(int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $payload, $user): array {
            $this->permission($user, 'u');
            $this->begin();
            $this->openType($id);
            $this->unique(Srv_catalogoModel::TIPO, null, $payload['nombre'], $id);
            $this->save(Srv_catalogoModel::TIPO, $id, $payload, $user);
            return $this->detail($id);
        });
    }

    public function storeField(int $typeId, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($typeId, $payload, $user): array {
            $this->permission($user, 'w');
            $this->begin();
            $this->openType($typeId);
            $id = $this->create(Srv_catalogoModel::CAMPO, $typeId, $payload['etiqueta'], $payload, $user);
            $this->saveOptions($id, Srv_tipoDatoEnum::from($payload['tipo_dato']), $payload['opciones'] ?? null, $user);
            return $this->detail($typeId);
        }, 201);
    }

    public function updateField(int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $payload, $user): array {
            $this->permission($user, 'u');
            $field = $this->openChild(Srv_catalogoModel::CAMPO, $id);
            $typeId = (int)$field['idtipo_servicio'];
            $this->unique(Srv_catalogoModel::CAMPO, $typeId, $payload['etiqueta'], $id);
            $this->save(Srv_catalogoModel::CAMPO, $id, $payload, $user);
            $this->saveOptions($id, Srv_tipoDatoEnum::from($field['tipo_dato']), $payload['opciones'] ?? null, $user);
            return $this->detail($typeId);
        });
    }

    public function storeChecklistItem(int $typeId, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($typeId, $payload, $user): array {
            $this->permission($user, 'w');
            $section = self::CHECKLISTS[$payload['checklist'] ?? 'calidad'];
            $this->begin();
            $this->openType($typeId);
            $this->itemLimit($section, $typeId);
            unset($payload['checklist']);
            $this->create($section, $typeId, $payload['descripcion'], $payload, $user);
            return $this->detail($typeId);
        }, 201);
    }

    public function updateChecklistItem(int $id, array $payload, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $payload, $user): array {
            $this->permission($user, 'u');
            $section = $this->itemSection($id);
            $item = $this->openChild($section, $id);
            $typeId = (int)$item['idtipo_servicio'];
            $this->unique($section, $typeId, $payload['descripcion'], $id);
            if (!$payload['obligatorio']) {
                $this->keepMandatory($section, $item);
            }
            $this->save($section, $id, $payload, $user);
            return $this->detail($typeId);
        });
    }

    public function typeStatus(int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $active, $user): array {
            $this->permission($user, 'd');
            $this->begin();
            $this->switchStatus(Srv_catalogoModel::TIPO, $this->lockType($id), $id, $active, $user);
            return $this->detail($id);
        });
    }

    public function fieldStatus(int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $active, $user): array {
            $this->permission($user, 'd');
            $field = $this->openChild(Srv_catalogoModel::CAMPO, $id, false);
            $this->switchStatus(Srv_catalogoModel::CAMPO, $field, $id, $active, $user);
            return $this->detail((int)$field['idtipo_servicio']);
        });
    }

    public function checklistStatus(int $id, bool $active, array $user): ServiceResponse
    {
        return $this->run(function () use ($id, $active, $user): array {
            $this->permission($user, 'd');
            $section = $this->itemSection($id);
            $item = $this->openChild($section, $id, false);
            $typeId = (int)$item['idtipo_servicio'];
            if (!$active) {
                $this->keepMandatory($section, $item);
            } elseif (!$this->active($item)) {
                $this->itemLimit($section, $typeId);
            }
            $this->switchStatus($section, $item, $id, $active, $user);
            return $this->detail($typeId);
        });
    }

    /**
     * Configuración vigente de un tipo, para congelarla en srv_tra_ordenes.config_servicio.
     * Uso interno al abrir una OT, dentro de su transacción; no revisa permisos de catálogos.
     */
    public function configFor(string $clave): array
    {
        $type = $this->model->typeByClaveForShare($clave);
        if (!$type || !$this->active($type)) {
            $this->invalid(['tipo_servicio' => 'Tipo de servicio no válido o inactivo.']);
        }
        $id = (int)$type['idtipo_servicio'];
        $checklists = [];
        $missing = [];
        foreach ([Srv_catalogoModel::REACTIVO_INICIAL, Srv_catalogoModel::REACTIVO] as $section) {
            $checklists[$section] = array_map(static fn(array $r): array => [
                'clave' => $r['clave'], 'descripcion' => $r['descripcion'], 'obligatorio' => (bool)$r['obligatorio'],
            ], $this->model->children($section, $id, true, true));
            if (!in_array(true, array_column($checklists[$section], 'obligatorio'), true)) {
                $missing[] = 'el ' . ucfirst(self::CHECKLIST_NOMBRES[$section]);
            }
        }
        if ($missing) {
            $this->invalid(['tipo_servicio' => 'Falta configurar ' . implode(' y ', $missing) . ' de este tipo de servicio.']);
        }
        return [
            'version' => 2, 'clave' => $type['clave'], 'nombre' => $type['nombre'],
            'campos' => array_map(fn(array $f): array => [
                'idcampo' => (int)$f['idcampo'], 'clave' => $f['clave'], 'etiqueta' => $f['etiqueta'],
                'tipo_dato' => $f['tipo_dato'], 'obligatorio' => (bool)$f['obligatorio'],
                'opciones' => array_map(static fn(array $o): array => [
                    'idopcion' => (int)$o['idopcion'], 'etiqueta' => $o['etiqueta'],
                ], $this->model->children(Srv_catalogoModel::OPCION, (int)$f['idcampo'], true, true)),
            ], $this->model->children(Srv_catalogoModel::CAMPO, $id, true, true)),
            'checklist' => $checklists[Srv_catalogoModel::REACTIVO],
            'checklist_inicial' => $checklists[Srv_catalogoModel::REACTIVO_INICIAL],
        ];
    }

    private function detail(int $id): array
    {
        $type = $this->model->find(Srv_catalogoModel::TIPO, $id);
        if (!$type) {
            $this->notFound(Srv_catalogoModel::TIPO);
        }
        $items = $this->model->children(Srv_catalogoModel::REACTIVO, $id);
        $initial = $this->model->children(Srv_catalogoModel::REACTIVO_INICIAL, $id);
        $mandatory = fn(array $rows): int => count(array_filter($rows, fn(array $r): bool => $this->mandatory($r)));
        $missing = $this->missing($mandatory($initial), $mandatory($items));
        $checklist = fn(array $rows): array => array_map(fn(array $r): array => [
            'idreactivo' => (int)$r['idreactivo'], 'clave' => $r['clave'], 'descripcion' => $r['descripcion'],
            'obligatorio' => (bool)$r['obligatorio'], 'orden' => (int)$r['orden'], 'activo' => $this->active($r),
        ], $rows);
        return $this->typeData($type) + [
            'disponible' => $this->active($type) && $missing === [],
            'checklists_faltantes' => $missing,
            'campos' => array_map(fn(array $f): array => [
                'idcampo' => (int)$f['idcampo'], 'clave' => $f['clave'], 'etiqueta' => $f['etiqueta'],
                'tipo_dato' => $f['tipo_dato'], 'tipo_dato_label' => Srv_tipoDatoEnum::from($f['tipo_dato'])->label(),
                'obligatorio' => (bool)$f['obligatorio'], 'orden' => (int)$f['orden'], 'activo' => $this->active($f),
                'opciones' => array_map(fn(array $o): array => [
                    'idopcion' => (int)$o['idopcion'], 'etiqueta' => $o['etiqueta'], 'activo' => $this->active($o),
                ], $this->model->children(Srv_catalogoModel::OPCION, (int)$f['idcampo'])),
            ], $this->model->children(Srv_catalogoModel::CAMPO, $id)),
            'checklist' => $checklist($items),
            'checklist_inicial' => $checklist($initial),
        ];
    }

    private function typeData(array $row): array
    {
        return [
            'idtipo_servicio' => (int)$row['idtipo_servicio'], 'clave' => $row['clave'], 'nombre' => $row['nombre'],
            'descripcion' => $row['descripcion'] ?? null, 'orden' => (int)$row['orden'], 'activo' => $this->active($row),
        ];
    }

    private function create(string $section, ?int $parentId, string $label, array $data, array $user): int
    {
        $this->unique($section, $parentId, $label);
        $data['clave'] = $this->newClave($section, $parentId, $label);
        $data['orden'] ??= $this->model->nextOrder($section, $parentId);
        if ($parentId !== null) {
            $data['idtipo_servicio'] = $parentId;
        }
        $id = $this->model->createRow($section, $this->flags($data), (int)$user['id']);
        $this->persisted($id);
        $this->audit($section, $id, AuditAction::CREATED, 'Alta', $data['clave'], $user);
        return $id;
    }

    private function save(string $section, int $id, array $data, array $user): void
    {
        if (!isset($data['orden'])) {
            unset($data['orden']);
        }
        $this->persisted($this->model->updateRow($section, $id, $this->flags($data), (int)$user['id']));
        $this->audit($section, $id, AuditAction::UPDATED, 'Edición', (string)$this->model->find($section, $id)['clave'], $user);
    }

    private function switchStatus(string $section, array $row, int $id, bool $active, array $user): void
    {
        if ($this->active($row) === $active) {
            throw new Exception('El ' . self::NOMBRES[$section] . ' ya está ' . ($active ? 'activo.' : 'inactivo.'), 409);
        }
        $this->persisted($this->model->setActive($section, $id, $active, (int)$user['id']));
        $this->audit($section, $id, $active ? AuditAction::REACTIVATED : AuditAction::UPDATED,
            $active ? 'Reactivación' : 'Inactivación', $row['clave'], $user);
    }

    /**
     * La lista recibida es el estado final: se conserva y reactiva lo que trae idopcion,
     * se agrega lo que no, y se inactiva lo que falta. El orden es la posición.
     */
    private function saveOptions(int $fieldId, Srv_tipoDatoEnum $type, ?array $options, array $user): void
    {
        if ($type !== Srv_tipoDatoEnum::LISTA) {
            if ($options) {
                $this->invalid(['opciones' => 'Solo los campos de tipo lista llevan opciones.']);
            }
            return;
        }
        if (!$options) {
            $this->invalid(['opciones' => 'Se requiere al menos una opción.']);
        }
        $existing = array_column($this->model->children(Srv_catalogoModel::OPCION, $fieldId), null, 'idopcion');
        $labels = [];
        $kept = [];
        foreach ($options as $i => $option) {
            $key = $this->normalize($option['etiqueta']);
            if (isset($labels[$key])) {
                $this->invalid(["opciones.{$i}.etiqueta" => 'La opción está repetida.']);
            }
            $labels[$key] = true;
            if (isset($option['idopcion'])) {
                $id = (int)$option['idopcion'];
                if (!isset($existing[$id]) || isset($kept[$id])) {
                    $this->invalid(["opciones.{$i}.idopcion" => 'La opción no pertenece al campo o está repetida.']);
                }
                $kept[$id] = true;
            }
        }
        $missing = array_diff_key($existing, $kept);
        foreach ($missing as $row) {
            if (isset($labels[$this->normalize($row['etiqueta'])])) {
                $this->duplicate(Srv_catalogoModel::OPCION, $row['etiqueta'], $this->active($row));
            }
        }
        $uid = (int)$user['id'];
        foreach ($missing as $id => $row) {
            if ($this->active($row)) {
                $this->persisted($this->model->setActive(Srv_catalogoModel::OPCION, (int)$id, false, $uid));
                $this->auditOption((int)$id, AuditAction::UPDATED, 'Inactivación', $row['etiqueta'], $fieldId, $user);
            }
        }
        foreach ($options as $i => $option) {
            $data = ['etiqueta' => $option['etiqueta'], 'orden' => $i + 1];
            if (!isset($option['idopcion'])) {
                $id = $this->model->createRow(Srv_catalogoModel::OPCION, $data + ['idcampo' => $fieldId], $uid);
                $this->persisted($id);
                $this->auditOption($id, AuditAction::CREATED, 'Alta', $option['etiqueta'], $fieldId, $user);
                continue;
            }
            $id = (int)$option['idopcion'];
            $previous = $existing[$id];
            $this->persisted($this->model->updateRow(Srv_catalogoModel::OPCION, $id, $data, $uid));
            if ($previous['etiqueta'] !== $option['etiqueta']) {
                $this->auditOption($id, AuditAction::UPDATED, 'Renombre', $option['etiqueta'], $fieldId, $user, $previous['etiqueta']);
            }
            if (!$this->active($previous)) {
                $this->persisted($this->model->setActive(Srv_catalogoModel::OPCION, $id, true, $uid));
                $this->auditOption($id, AuditAction::REACTIVATED, 'Reactivación', $option['etiqueta'], $fieldId, $user);
            }
        }
    }

    private function lockType(int $id): array
    {
        $type = $this->model->lockType($id);
        if (!$type) {
            $this->notFound(Srv_catalogoModel::TIPO);
        }
        return $type;
    }

    /** Bloquea el tipo y exige que esté activo. */
    private function openType(int $id): void
    {
        $this->editable(Srv_catalogoModel::TIPO, $this->lockType($id));
    }

    /**
     * El padre se resuelve antes de abrir la transacción: así la primera lectura dentro
     * de ella ocurre con el tipo ya bloqueado y ve los datos vigentes.
     */
    private function openChild(string $section, int $id, bool $editable = true): array
    {
        $row = $this->model->find($section, $id);
        if (!$row) {
            $this->notFound($section);
        }
        $this->begin();
        $this->openType((int)$row['idtipo_servicio']);
        $row = $this->model->find($section, $id);
        if (!$row) {
            $this->notFound($section);
        }
        if ($editable) {
            $this->editable($section, $row);
        }
        return $row;
    }

    private function editable(string $section, array $row): void
    {
        if (!$this->active($row)) {
            throw new Exception('El ' . self::NOMBRES[$section] . ' está inactivo. Reactívalo para modificarlo.', 409);
        }
    }

    private function unique(string $section, ?int $parentId, string $label, int $exceptId = 0): void
    {
        $row = $this->model->findByLabel($section, $parentId, $label, $exceptId);
        if ($row) {
            $this->duplicate($section, $label, $this->active($row));
        }
    }

    private function duplicate(string $section, string $label, bool $active): never
    {
        $name = self::NOMBRES[$section];
        throw new Exception($active
            ? "Ya existe «{$label}» como {$name}."
            : "Ya existe «{$label}» como {$name}, en estado inactivo. Puedes reactivar ese registro en lugar de crear otro.", 409);
    }

    /** Un checklist con reactivos obligatorios no puede quedarse sin ninguno. */
    private function keepMandatory(string $section, array $item): void
    {
        if (!$this->mandatory($item)) {
            return;
        }
        foreach ($this->model->children($section, (int)$item['idtipo_servicio'], true) as $row) {
            if ((int)$row['idreactivo'] !== (int)$item['idreactivo'] && $this->mandatory($row)) {
                return;
            }
        }
        throw new Exception('El ' . self::CHECKLIST_NOMBRES[$section]
            . ' debe conservar al menos un reactivo obligatorio activo.', 409);
    }

    /** Antes de agregar o reactivar un reactivo, con el tipo ya bloqueado. */
    private function itemLimit(string $section, int $typeId): void
    {
        if (count($this->model->children($section, $typeId, true)) >= self::MAX_REACTIVOS) {
            throw new Exception('El ' . self::CHECKLIST_NOMBRES[$section] . ' admite máximo '
                . self::MAX_REACTIVOS . ' reactivos activos.', 409);
        }
    }

    /** Sección del modelo según el checklist del reactivo; 404 si no existe. */
    private function itemSection(int $id): string
    {
        $checklist = $this->model->checklistOf($id);
        if ($checklist === null || !isset(self::CHECKLISTS[$checklist])) {
            throw new Exception('Reactivo no encontrado.', 404);
        }
        return self::CHECKLISTS[$checklist];
    }

    /** Checklists sin reactivo obligatorio activo, con su valor interno. */
    private function missing(int $initialMandatory, int $finalMandatory): array
    {
        return array_keys(array_filter(['inicial' => $initialMandatory === 0, 'calidad' => $finalMandatory === 0]));
    }

    private function newClave(string $section, ?int $parentId, string $label): string
    {
        $max = self::CLAVE_MAX[$section];
        $base = trim(preg_replace('/[^a-z0-9]+/', '_', $this->normalize($label)), '_');
        if ($base === '') {
            $this->invalid([$section === Srv_catalogoModel::TIPO ? 'nombre'
                : ($section === Srv_catalogoModel::CAMPO ? 'etiqueta' : 'descripcion') => 'Debe incluir letras o números.']);
        }
        // Una clave solo numérica se confundiría con un índice de arreglo.
        $base = rtrim(substr(ctype_digit($base[0]) ? 'c_' . $base : $base, 0, $max), '_');
        $clave = $base;
        for ($n = 2; $this->model->claveExists($section, $parentId, $clave); $n++) {
            $clave = rtrim(substr($base, 0, $max - strlen("_{$n}")), '_') . "_{$n}";
        }
        return $clave;
    }

    /** Equivale a utf8mb4_general_ci para español: sin mayúsculas ni acentos. */
    private function normalize(string $value): string
    {
        return strtr(mb_strtolower(trim($value), 'UTF-8'), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
    }

    private function flags(array $data): array
    {
        if (isset($data['obligatorio'])) {
            $data['obligatorio'] = (int)$data['obligatorio'];
        }
        return $data;
    }

    private function active(array $row): bool
    {
        return (int)$row['estado'] === self::ACTIVO;
    }

    /** Fila de types(): activo y con al menos un reactivo obligatorio activo en cada checklist. */
    private function available(array $row): bool
    {
        return $this->active($row) && (int)$row['reactivos_obligatorios'] > 0
            && (int)$row['reactivos_inicial_obligatorios'] > 0;
    }

    private function mandatory(array $item): bool
    {
        return $this->active($item) && (int)$item['obligatorio'] === 1;
    }

    private function permission(array $user, string $permission): void
    {
        if (!$this->policy->can($user, $permission, SRV_CATALOGOS)) {
            throw new Exception('No tienes permiso para esta acción.', 403);
        }
    }

    private function audit(string $section, int $id, AuditAction $action, string $verb, string $clave, array $user): void
    {
        $this->persisted($this->model->audit($section, $id, $action,
            "{$verb} de " . self::NOMBRES[$section] . " ({$clave}).", (int)$user['id']));
    }

    /** Una fila por opción modificada, sobre srv_cat_campo_opciones. Recorta etiquetas largas en el comentario. */
    private function auditOption(
        int $id, AuditAction $action, string $verb, string $label, int $fieldId, array $user, ?string $previous = null
    ): void {
        $short = static fn(string $value): string => '«' . mb_strimwidth($value, 0, 60, '…', 'UTF-8') . '»';
        $text = $previous === null ? $short($label) : $short($previous) . ' a ' . $short($label);
        $this->persisted($this->model->audit(Srv_catalogoModel::OPCION, $id, $action,
            "{$verb} de opción {$text} (campo {$fieldId}).", (int)$user['id']));
    }

    private function begin(): void
    {
        $this->persisted($this->db->beginTransaction());
    }

    private function notFound(string $section): never
    {
        throw new Exception(ucfirst(self::NOMBRES[$section]) . ' no encontrado.', 404);
    }

    private function invalid(array $errors): never
    {
        throw new InvalidArgumentException(json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function persisted(mixed $result): void
    {
        if (!$result) {
            throw new RuntimeException('No se pudo persistir la operación.');
        }
    }

    /** Confirma o revierte la transacción que la operación haya abierto con begin(). */
    private function run(Closure $operation, int $code = 200): ServiceResponse
    {
        try {
            $data = $operation();
            if ($this->db->inTransaction()) {
                $this->persisted($this->db->commit());
            }
            return ServiceResponse::success($data, 'Operación exitosa', $code);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                return ServiceResponse::validation($e->getMessage());
            }
            // Respaldo de los índices únicos ante dos altas simultáneas.
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                $e = new Exception('Ya existe un registro con ese nombre. Recarga la página e intenta de nuevo.', 409);
            }
            $business = !($e instanceof PDOException) && $e->getCode() >= 400 && $e->getCode() <= 409;
            $this->logMessage($e, $business ? LogLevel::WARNING : LogLevel::CRITICAL, ['accion' => 'catalogos_servicio']);
            return ServiceResponse::error($business ? $e->getMessage() : 'No se pudo completar la operación.',
                $business ? (int)$e->getCode() : 500);
        }
    }
}
