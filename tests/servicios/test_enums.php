<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Prueba autónoma: no carga bootstrap, configuración, modelos ni conexión de BD.
$root = dirname(__DIR__, 2);
foreach (['AuditAction', 'ServiceOrderStatusEnum', 'ServiceOrderActionEnum', 'ServiceChecklistEnum', 'ServiceTypeEnum'] as $enum) {
    require_once $root . '/Enums/' . $enum . '.php';
}

$checks = 0;
function verify(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    verify(count(ServiceOrderStatusEnum::cases()) === 10, 'Deben existir exactamente 10 estatus.');
    verify(count(ServiceOrderActionEnum::cases()) === 14, 'Deben existir exactamente 14 acciones.');
    verify(ServiceOrderActionEnum::ABRIR->fromStatuses() === [], 'Abrir corresponde a creación.');
    verify(count(ServiceOrderActionEnum::CANCELAR->fromStatuses()) === 8, 'Cancelar debe tener 8 estatus de origen.');
    foreach (ServiceOrderActionEnum::cases() as $action) {
        verify(ServiceOrderActionEnum::from($action->value) === $action, 'Falló la conversión nativa from().');
        verify(ServiceOrderActionEnum::tryFrom($action->value) === $action, 'Falló la conversión nativa tryFrom().');
    }
    verify(ServiceOrderActionEnum::tryFrom('accion_inexistente') === null, 'tryFrom() debe rechazar acciones desconocidas.');
    $invalidActionRejected = false;
    try {
        ServiceOrderActionEnum::from('accion_inexistente');
    } catch (ValueError) {
        $invalidActionRejected = true;
    }
    verify($invalidActionRejected, 'from() debe lanzar ValueError para una acción desconocida.');

    $valid = [
        [ServiceOrderStatusEnum::REGISTRADA, ServiceOrderActionEnum::INSPECCIONAR, ServiceOrderStatusEnum::INSPECCIONADA],
        [ServiceOrderStatusEnum::POR_AUTORIZAR, ServiceOrderActionEnum::AUTORIZAR, ServiceOrderStatusEnum::AUTORIZADA],
        [ServiceOrderStatusEnum::EN_CALIDAD, ServiceOrderActionEnum::RECHAZAR_CALIDAD, ServiceOrderStatusEnum::EN_PROCESO],
    ];
    foreach ($valid as [$from, $action, $to]) {
        verify(in_array($action, ServiceOrderActionEnum::allowedFor($from), true) && $action->to() === $to,
            'Transición válida rechazada: ' . $action->value);
    }
    $invalid = [
        [ServiceOrderStatusEnum::REGISTRADA, ServiceOrderActionEnum::CERRAR],
        [ServiceOrderStatusEnum::FINALIZADA, ServiceOrderActionEnum::CANCELAR],
        [ServiceOrderStatusEnum::CANCELADA, ServiceOrderActionEnum::INSPECCIONAR],
    ];
    foreach ($invalid as [$from, $action]) {
        verify(!in_array($action, ServiceOrderActionEnum::allowedFor($from), true),
            'Transición inválida aceptada: ' . $action->value);
    }

    // Matriz independiente de estados.md: origen, destino, permiso, auditoría, comentario.
    $matrix = [
        [ServiceOrderActionEnum::ABRIR, [], ServiceOrderStatusEnum::REGISTRADA, 'w', AuditAction::CREATED, false],
        [ServiceOrderActionEnum::INSPECCIONAR, [ServiceOrderStatusEnum::REGISTRADA], ServiceOrderStatusEnum::INSPECCIONADA, 'w', AuditAction::UPDATED, false],
        [ServiceOrderActionEnum::ENVIAR_AUTORIZACION, [ServiceOrderStatusEnum::INSPECCIONADA], ServiceOrderStatusEnum::POR_AUTORIZAR, 'w', AuditAction::UPDATED, false],
        [ServiceOrderActionEnum::AUTORIZAR, [ServiceOrderStatusEnum::POR_AUTORIZAR], ServiceOrderStatusEnum::AUTORIZADA, 'u', AuditAction::APPROVED, false],
        [ServiceOrderActionEnum::NO_AUTORIZAR, [ServiceOrderStatusEnum::POR_AUTORIZAR], ServiceOrderStatusEnum::CANCELADA, 'u', AuditAction::REJECTED, true],
        [ServiceOrderActionEnum::INICIAR, [ServiceOrderStatusEnum::AUTORIZADA], ServiceOrderStatusEnum::EN_PROCESO, 'w', AuditAction::UPDATED, false],
        [ServiceOrderActionEnum::SOLICITAR_ADICIONAL, [ServiceOrderStatusEnum::EN_PROCESO], ServiceOrderStatusEnum::ADICIONAL_POR_AUTORIZAR, 'w', AuditAction::UPDATED, false],
        [ServiceOrderActionEnum::AUTORIZAR_ADICIONAL, [ServiceOrderStatusEnum::ADICIONAL_POR_AUTORIZAR], ServiceOrderStatusEnum::EN_PROCESO, 'u', AuditAction::APPROVED, false],
        [ServiceOrderActionEnum::RECHAZAR_ADICIONAL, [ServiceOrderStatusEnum::ADICIONAL_POR_AUTORIZAR], ServiceOrderStatusEnum::EN_PROCESO, 'u', AuditAction::REJECTED, true],
        [ServiceOrderActionEnum::ENVIAR_CALIDAD, [ServiceOrderStatusEnum::EN_PROCESO], ServiceOrderStatusEnum::EN_CALIDAD, 'w', AuditAction::UPDATED, false],
        [ServiceOrderActionEnum::APROBAR_CALIDAD, [ServiceOrderStatusEnum::EN_CALIDAD], ServiceOrderStatusEnum::LIBERADA, 'u', AuditAction::APPROVED, false],
        [ServiceOrderActionEnum::RECHAZAR_CALIDAD, [ServiceOrderStatusEnum::EN_CALIDAD], ServiceOrderStatusEnum::EN_PROCESO, 'u', AuditAction::REJECTED, true],
        [ServiceOrderActionEnum::CERRAR, [ServiceOrderStatusEnum::LIBERADA], ServiceOrderStatusEnum::FINALIZADA, 'u', AuditAction::FINALIZED, false],
        [ServiceOrderActionEnum::CANCELAR, [
            ServiceOrderStatusEnum::REGISTRADA, ServiceOrderStatusEnum::INSPECCIONADA,
            ServiceOrderStatusEnum::POR_AUTORIZAR, ServiceOrderStatusEnum::AUTORIZADA,
            ServiceOrderStatusEnum::EN_PROCESO, ServiceOrderStatusEnum::ADICIONAL_POR_AUTORIZAR,
            ServiceOrderStatusEnum::EN_CALIDAD, ServiceOrderStatusEnum::LIBERADA,
        ], ServiceOrderStatusEnum::CANCELADA, 'd', AuditAction::CANCELED, true],
    ];
    foreach ($matrix as [$action, $from, $to, $permission, $audit, $comment]) {
        verify($action->fromStatuses() === $from && $action->to() === $to && $action->permission() === $permission
            && $action->auditAction() === $audit && $action->requiresComment() === $comment,
            'La acción no coincide con estados.md: ' . $action->value);
        foreach (ServiceOrderStatusEnum::cases() as $status) {
            verify(in_array($action, ServiceOrderActionEnum::allowedFor($status), true) === in_array($status, $from, true),
                'allowedFor no coincide con el origen: ' . $action->value);
        }
    }
    foreach (ServiceOrderStatusEnum::cases() as $status) {
        verify($status->label() !== '', 'Falta etiqueta de estatus.');
        verify($status->isFinal() === in_array($status, [ServiceOrderStatusEnum::FINALIZADA, ServiceOrderStatusEnum::CANCELADA], true),
            'Estatus final incorrecto.');
    }

    verify(count(ServiceChecklistEnum::cases()) === 3, 'Deben existir tres checklists.');
    $expectedKeys = [
        ServiceChecklistEnum::INSPECCION_INICIAL->value => ['carroceria', 'danos_visibles', 'pintura', 'cristales_faros_espejos', 'accesorios', 'fluidos', 'llaves', 'interior', 'combustible'],
        ServiceChecklistEnum::CALIDAD_PINTURA->value => ['color', 'acabado', 'uniformidad', 'sin_defectos', 'limpieza'],
        ServiceChecklistEnum::CALIDAD_MECANICA->value => ['funcionamiento', 'reparaciones', 'pruebas', 'sin_fallas'],
    ];
    foreach (ServiceChecklistEnum::cases() as $checklist) {
        $items = ServiceChecklistEnum::items($checklist->value);
        verify(array_column($items, 'clave') === $expectedKeys[$checklist->value], 'Reactivos distintos al contrato.');
        $answers = [];
        foreach ($items as $item) {
            $options = $checklist === ServiceChecklistEnum::INSPECCION_INICIAL
                ? ($item['clave'] === 'combustible' ? ['vacio', '1/4', '1/2', '3/4', 'lleno'] : ['ok', 'con_observacion', 'no_aplica'])
                : ['aprobado', 'rechazado'];
            verify($item['obligatorio'] === true && $item['opciones'] === $options && $item['descripcion'] !== '',
                'Metadatos incorrectos del reactivo.');
            $answers[] = ['clave' => $item['clave'], 'valor' => $item['opciones'][0], 'comentario' => ''];
        }
        verify(ServiceChecklistEnum::validate($checklist->value, $answers) === [], 'Checklist válido rechazado.');
        $firstKey = $answers[0]['clave'];
        $bad = $answers;
        $bad[0]['valor'] = 'opcion_inexistente';
        verify(isset(ServiceChecklistEnum::validate($checklist->value, $bad)[$firstKey]), 'Aceptó una opción inválida.');
        $bad = $answers;
        array_shift($bad);
        verify(isset(ServiceChecklistEnum::validate($checklist->value, $bad)[$firstKey]), 'Aceptó una respuesta faltante.');
        $bad = $answers;
        $bad[] = ['clave' => 'desconocida', 'valor' => 'ok'];
        verify(isset(ServiceChecklistEnum::validate($checklist->value, $bad)['desconocida']), 'Aceptó una clave desconocida.');
        $bad = $answers;
        $bad[] = $answers[0];
        verify(isset(ServiceChecklistEnum::validate($checklist->value, $bad)[$firstKey]), 'Aceptó una clave duplicada.');
        $bad = $answers;
        $bad[0] = null;
        verify(isset(ServiceChecklistEnum::validate($checklist->value, $bad)['respuestas.0']), 'Aceptó una respuesta mal formada.');
    }
    verify(isset(ServiceChecklistEnum::validate('desconocido', [])['tipo']), 'Aceptó un checklist desconocido.');
    verify(ServiceTypeEnum::PINTURA->qualityChecklist() === ServiceChecklistEnum::CALIDAD_PINTURA, 'Checklist de pintura incorrecto.');
    verify(ServiceTypeEnum::MECANICA->qualityChecklist() === ServiceChecklistEnum::CALIDAD_MECANICA, 'Checklist de mecánica incorrecto.');
    foreach (ServiceTypeEnum::cases() as $type) {
        verify($type->label() !== '', 'Falta etiqueta del tipo de servicio.');
    }

    echo "OK: 14 acciones, 10 estatus, cancelar con 8 orígenes; from()/tryFrom() nativos.\n";
    echo "3 transiciones válidas, 3 inválidas; matriz de 14 acciones y 3 checklists. {$checks} comprobaciones; sin BD.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
