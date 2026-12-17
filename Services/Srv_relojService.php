<?php

/** Única fuente de hora del taller. Las pruebas la sustituyen por un reloj fijo. */
class Srv_relojService
{
    public const FORMATO = 'Y-m-d H:i:s';

    public function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format(self::FORMATO);
    }
}
