<?php

enum ServiceOrderActionEnum: string
{
    case ABRIR = 'abrir';
    case INSPECCIONAR = 'inspeccionar';
    case ENVIAR_AUTORIZACION = 'enviar_autorizacion';
    case AUTORIZAR = 'autorizar';
    case NO_AUTORIZAR = 'no_autorizar';
    case INICIAR = 'iniciar';
    case SOLICITAR_ADICIONAL = 'solicitar_adicional';
    case AUTORIZAR_ADICIONAL = 'autorizar_adicional';
    case RECHAZAR_ADICIONAL = 'rechazar_adicional';
    case ENVIAR_CALIDAD = 'enviar_calidad';
    case APROBAR_CALIDAD = 'aprobar_calidad';
    case RECHAZAR_CALIDAD = 'rechazar_calidad';
    case CERRAR = 'cerrar';
    case CANCELAR = 'cancelar';

    /** @return ServiceOrderStatusEnum[] */
    public function fromStatuses(): array
    {
        return match ($this) {
            self::ABRIR => [],
            self::INSPECCIONAR => [ServiceOrderStatusEnum::REGISTRADA],
            self::ENVIAR_AUTORIZACION => [ServiceOrderStatusEnum::INSPECCIONADA],
            self::AUTORIZAR, self::NO_AUTORIZAR => [ServiceOrderStatusEnum::POR_AUTORIZAR],
            self::INICIAR => [ServiceOrderStatusEnum::AUTORIZADA],
            self::SOLICITAR_ADICIONAL, self::ENVIAR_CALIDAD => [ServiceOrderStatusEnum::EN_PROCESO],
            self::AUTORIZAR_ADICIONAL, self::RECHAZAR_ADICIONAL => [ServiceOrderStatusEnum::ADICIONAL_POR_AUTORIZAR],
            self::APROBAR_CALIDAD, self::RECHAZAR_CALIDAD => [ServiceOrderStatusEnum::EN_CALIDAD],
            self::CERRAR => [ServiceOrderStatusEnum::LIBERADA],
            self::CANCELAR => array_values(array_filter(
                ServiceOrderStatusEnum::cases(),
                static fn(ServiceOrderStatusEnum $status): bool => !$status->isFinal()
            )),
        };
    }

    public function to(): ServiceOrderStatusEnum
    {
        return match ($this) {
            self::ABRIR => ServiceOrderStatusEnum::REGISTRADA,
            self::INSPECCIONAR => ServiceOrderStatusEnum::INSPECCIONADA,
            self::ENVIAR_AUTORIZACION => ServiceOrderStatusEnum::POR_AUTORIZAR,
            self::AUTORIZAR => ServiceOrderStatusEnum::AUTORIZADA,
            self::NO_AUTORIZAR, self::CANCELAR => ServiceOrderStatusEnum::CANCELADA,
            self::INICIAR, self::AUTORIZAR_ADICIONAL, self::RECHAZAR_ADICIONAL,
            self::RECHAZAR_CALIDAD => ServiceOrderStatusEnum::EN_PROCESO,
            self::SOLICITAR_ADICIONAL => ServiceOrderStatusEnum::ADICIONAL_POR_AUTORIZAR,
            self::ENVIAR_CALIDAD => ServiceOrderStatusEnum::EN_CALIDAD,
            self::APROBAR_CALIDAD => ServiceOrderStatusEnum::LIBERADA,
            self::CERRAR => ServiceOrderStatusEnum::FINALIZADA,
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::AUTORIZAR, self::NO_AUTORIZAR, self::AUTORIZAR_ADICIONAL,
            self::RECHAZAR_ADICIONAL, self::APROBAR_CALIDAD, self::RECHAZAR_CALIDAD,
            self::CERRAR => 'u',
            self::CANCELAR => 'd',
            default => 'w',
        };
    }

    public function auditAction(): AuditAction
    {
        return match ($this) {
            self::ABRIR => AuditAction::CREATED,
            self::AUTORIZAR, self::AUTORIZAR_ADICIONAL, self::APROBAR_CALIDAD => AuditAction::APPROVED,
            self::NO_AUTORIZAR, self::RECHAZAR_ADICIONAL, self::RECHAZAR_CALIDAD => AuditAction::REJECTED,
            self::CERRAR => AuditAction::FINALIZED,
            self::CANCELAR => AuditAction::CANCELED,
            default => AuditAction::UPDATED,
        };
    }

    public function requiresComment(): bool
    {
        return in_array($this, [
            self::NO_AUTORIZAR, self::RECHAZAR_ADICIONAL, self::RECHAZAR_CALIDAD, self::CANCELAR,
        ], true);
    }

    /** @return self[] */
    public static function allowedFor(ServiceOrderStatusEnum $s): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn(self $action): bool => in_array($s, $action->fromStatuses(), true)
        ));
    }
}
