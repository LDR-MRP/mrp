<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Prueba autónoma: no carga bootstrap, configuración, modelos ni conexión de BD.
$root = dirname(__DIR__, 2);
foreach (['AuditAction', 'Srv_estatusEnum', 'Srv_accionEnum', 'Srv_checklistEnum'] as $enum) {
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
    verify(count(Srv_estatusEnum::cases()) === 10, 'Deben existir exactamente 10 estatus.');
    verify(count(Srv_accionEnum::cases()) === 14, 'Deben existir exactamente 14 acciones.');
    verify(Srv_accionEnum::ABRIR->fromStatuses() === [], 'Abrir corresponde a creación.');
    verify(count(Srv_accionEnum::CANCELAR->fromStatuses()) === 8, 'Cancelar debe tener 8 estatus de origen.');
    foreach (Srv_accionEnum::cases() as $action) {
        verify(Srv_accionEnum::from($action->value) === $action, 'Falló la conversión nativa from().');
        verify(Srv_accionEnum::tryFrom($action->value) === $action, 'Falló la conversión nativa tryFrom().');
    }
    verify(Srv_accionEnum::tryFrom('accion_inexistente') === null, 'tryFrom() debe rechazar acciones desconocidas.');
    $invalidActionRejected = false;
    try {
        Srv_accionEnum::from('accion_inexistente');
    } catch (ValueError) {
        $invalidActionRejected = true;
    }
    verify($invalidActionRejected, 'from() debe lanzar ValueError para una acción desconocida.');

    $valid = [
        [Srv_estatusEnum::REGISTRADA, Srv_accionEnum::INSPECCIONAR, Srv_estatusEnum::INSPECCIONADA],
        [Srv_estatusEnum::POR_AUTORIZAR, Srv_accionEnum::AUTORIZAR, Srv_estatusEnum::AUTORIZADA],
        [Srv_estatusEnum::EN_CALIDAD, Srv_accionEnum::RECHAZAR_CALIDAD, Srv_estatusEnum::EN_PROCESO],
    ];
    foreach ($valid as [$from, $action, $to]) {
        verify(in_array($action, Srv_accionEnum::allowedFor($from), true) && $action->to() === $to,
            'Transición válida rechazada: ' . $action->value);
    }
    $invalid = [
        [Srv_estatusEnum::REGISTRADA, Srv_accionEnum::CERRAR],
        [Srv_estatusEnum::FINALIZADA, Srv_accionEnum::CANCELAR],
        [Srv_estatusEnum::CANCELADA, Srv_accionEnum::INSPECCIONAR],
    ];
    foreach ($invalid as [$from, $action]) {
        verify(!in_array($action, Srv_accionEnum::allowedFor($from), true),
            'Transición inválida aceptada: ' . $action->value);
    }

    // Matriz independiente de estados.md: origen, destino, permiso, auditoría, comentario.
    $matrix = [
        [Srv_accionEnum::ABRIR, [], Srv_estatusEnum::REGISTRADA, 'w', AuditAction::CREATED, false],
        [Srv_accionEnum::INSPECCIONAR, [Srv_estatusEnum::REGISTRADA], Srv_estatusEnum::INSPECCIONADA, 'w', AuditAction::UPDATED, false],
        [Srv_accionEnum::ENVIAR_AUTORIZACION, [Srv_estatusEnum::INSPECCIONADA], Srv_estatusEnum::POR_AUTORIZAR, 'w', AuditAction::UPDATED, false],
        [Srv_accionEnum::AUTORIZAR, [Srv_estatusEnum::POR_AUTORIZAR], Srv_estatusEnum::AUTORIZADA, 'u', AuditAction::APPROVED, false],
        [Srv_accionEnum::NO_AUTORIZAR, [Srv_estatusEnum::POR_AUTORIZAR], Srv_estatusEnum::CANCELADA, 'u', AuditAction::REJECTED, true],
        [Srv_accionEnum::INICIAR, [Srv_estatusEnum::AUTORIZADA], Srv_estatusEnum::EN_PROCESO, 'w', AuditAction::UPDATED, false],
        [Srv_accionEnum::SOLICITAR_ADICIONAL, [Srv_estatusEnum::EN_PROCESO], Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR, 'w', AuditAction::UPDATED, false],
        [Srv_accionEnum::AUTORIZAR_ADICIONAL, [Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR], Srv_estatusEnum::EN_PROCESO, 'u', AuditAction::APPROVED, false],
        [Srv_accionEnum::RECHAZAR_ADICIONAL, [Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR], Srv_estatusEnum::EN_PROCESO, 'u', AuditAction::REJECTED, true],
        [Srv_accionEnum::ENVIAR_CALIDAD, [Srv_estatusEnum::EN_PROCESO], Srv_estatusEnum::EN_CALIDAD, 'w', AuditAction::UPDATED, false],
        [Srv_accionEnum::APROBAR_CALIDAD, [Srv_estatusEnum::EN_CALIDAD], Srv_estatusEnum::LIBERADA, 'u', AuditAction::APPROVED, false],
        [Srv_accionEnum::RECHAZAR_CALIDAD, [Srv_estatusEnum::EN_CALIDAD], Srv_estatusEnum::EN_PROCESO, 'u', AuditAction::REJECTED, false],
        [Srv_accionEnum::CERRAR, [Srv_estatusEnum::LIBERADA], Srv_estatusEnum::FINALIZADA, 'u', AuditAction::FINALIZED, false],
        [Srv_accionEnum::CANCELAR, [
            Srv_estatusEnum::REGISTRADA, Srv_estatusEnum::INSPECCIONADA,
            Srv_estatusEnum::POR_AUTORIZAR, Srv_estatusEnum::AUTORIZADA,
            Srv_estatusEnum::EN_PROCESO, Srv_estatusEnum::ADICIONAL_POR_AUTORIZAR,
            Srv_estatusEnum::EN_CALIDAD, Srv_estatusEnum::LIBERADA,
        ], Srv_estatusEnum::CANCELADA, 'd', AuditAction::CANCELED, true],
    ];
    foreach ($matrix as [$action, $from, $to, $permission, $audit, $comment]) {
        verify($action->fromStatuses() === $from && $action->to() === $to && $action->permission() === $permission
            && $action->auditAction() === $audit && $action->requiresComment() === $comment,
            'La acción no coincide con estados.md: ' . $action->value);
        foreach (Srv_estatusEnum::cases() as $status) {
            verify(in_array($action, Srv_accionEnum::allowedFor($status), true) === in_array($status, $from, true),
                'allowedFor no coincide con el origen: ' . $action->value);
        }
    }
    foreach (Srv_estatusEnum::cases() as $status) {
        verify($status->label() !== '', 'Falta etiqueta de estatus.');
        verify($status->isFinal() === in_array($status, [Srv_estatusEnum::FINALIZADA, Srv_estatusEnum::CANCELADA], true),
            'Estatus final incorrecto.');
    }

    verify(count(Srv_checklistEnum::cases()) === 1, 'Solo la inspección inicial vive en código.');
    $expectedKeys = [
        Srv_checklistEnum::INSPECCION_INICIAL->value => ['carroceria', 'danos_visibles', 'pintura', 'cristales_faros_espejos', 'accesorios', 'fluidos', 'llaves', 'interior', 'combustible'],
    ];
    foreach (Srv_checklistEnum::cases() as $checklist) {
        $items = Srv_checklistEnum::items($checklist->value);
        verify(array_column($items, 'clave') === $expectedKeys[$checklist->value], 'Reactivos distintos al contrato.');
        $answers = [];
        foreach ($items as $item) {
            $options = $item['clave'] === 'combustible'
                ? ['vacio', '1/4', '1/2', '3/4', 'lleno'] : ['ok', 'con_observacion', 'no_aplica'];
            verify($item['obligatorio'] === true && $item['opciones'] === $options && $item['descripcion'] !== '',
                'Metadatos incorrectos del reactivo.');
            $answers[] = ['clave' => $item['clave'], 'valor' => $item['opciones'][0], 'comentario' => ''];
        }
        verify(Srv_checklistEnum::validate($checklist->value, $answers) === [], 'Checklist válido rechazado.');
        $firstKey = $answers[0]['clave'];
        $bad = $answers;
        $bad[0]['valor'] = 'opcion_inexistente';
        verify(isset(Srv_checklistEnum::validate($checklist->value, $bad)[$firstKey]), 'Aceptó una opción inválida.');
        $bad = $answers;
        array_shift($bad);
        verify(isset(Srv_checklistEnum::validate($checklist->value, $bad)[$firstKey]), 'Aceptó una respuesta faltante.');
        $bad = $answers;
        $bad[] = ['clave' => 'desconocida', 'valor' => 'ok'];
        verify(isset(Srv_checklistEnum::validate($checklist->value, $bad)['desconocida']), 'Aceptó una clave desconocida.');
        $bad = $answers;
        $bad[] = $answers[0];
        verify(isset(Srv_checklistEnum::validate($checklist->value, $bad)[$firstKey]), 'Aceptó una clave duplicada.');
        $bad = $answers;
        $bad[0] = null;
        verify(isset(Srv_checklistEnum::validate($checklist->value, $bad)['respuestas.0']), 'Aceptó una respuesta mal formada.');
    }
    verify(isset(Srv_checklistEnum::validate('desconocido', [])['tipo']), 'Aceptó un checklist desconocido.');
    verify(Srv_checklistEnum::tryFrom('calidad_pintura') === null, 'El checklist de calidad ya no vive en código.');
    // Inspección inicial configurable (versión 2): solo OK o Con observación.
    $initial = Srv_checklistEnum::initialItems([['clave' => 'llantas', 'descripcion' => 'Llantas', 'obligatorio' => true]]);
    verify($initial[0]['opciones'] === ['ok', 'con_observacion'] && $initial[0]['descripcion'] === 'Llantas', 'Opciones de la inspección inicial.');
    verify(Srv_checklistEnum::validateItems($initial, [['clave' => 'llantas', 'valor' => 'con_observacion']]) === [], 'Rechazó Con observación.');
    foreach (['no_aplica', 'lleno', 'rechazado'] as $value) {
        verify(isset(Srv_checklistEnum::validateItems($initial, [['clave' => 'llantas', 'valor' => $value]])['llantas']), "Aceptó {$value} en la inspección inicial.");
    }
    verify(Srv_checklistEnum::NEGATIVAS === ['con_observacion' => 'Con observación', 'rechazado' => 'Rechazado']
        && Srv_checklistEnum::MAX_FOTOS_REACTIVO === 3, 'Respuestas negativas o máximo de fotos por reactivo.');
    $quality = Srv_checklistEnum::qualityItems([
        ['clave' => 'color', 'descripcion' => 'Color', 'obligatorio' => true, 'requiere_foto' => false],
        ['clave' => 'brillo', 'descripcion' => 'Brillo', 'obligatorio' => false, 'requiere_foto' => false],
    ]);
    verify(Srv_checklistEnum::validateItems($quality, [['clave' => 'color', 'valor' => 'aprobado']]) === [], 'Opcional sin contestar rechazado.');
    verify(array_keys(Srv_checklistEnum::validateItems($quality, [['clave' => 'brillo', 'valor' => 'ok']])) === ['brillo', 'color'],
        'Reactivos de calidad mal validados.');

    echo "OK: 14 acciones, 10 estatus, cancelar con 8 orígenes; from()/tryFrom() nativos.\n";
    echo "3 transiciones válidas, 3 inválidas; matriz de 14 acciones y checklist inicial. {$checks} comprobaciones; sin BD.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
