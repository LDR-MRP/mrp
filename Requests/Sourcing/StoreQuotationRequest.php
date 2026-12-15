<?php

declare(strict_types=1);

namespace Requests\Sourcing;

use Requests;

/**
 * Validador para el registro de cotizaciones de proveedores (Sourcing).
 * HU #3: Cuadro Comparativo.
 */
class StoreQuotationRequest extends Requests
{
    /**
     * Define las reglas de integridad para las propuestas económicas de proveedores.
     */
    public function rules(): void
    {
        // 1. Identificadores Base
        if (empty($this->data['idrequisicionarticulo']) || !is_numeric($this->data['idrequisicionarticulo'])) {
            $this->addError('idrequisicionarticulo', 'La vinculación con la partida de la requisición es obligatoria.');
        }

        // --- INICIO LÓGICA PROSPECTO VS CATÁLOGO ---
        $esProspecto = ($this->data['es_prospecto'] ?? '0') === '1';
        // Estado "Sin cotización": el proveedor no puede suministrar; precio forzado a 0 y sin PDF obligatorio.
        $sinCotizacion = ($this->data['sin_cotizacion'] ?? '0') === '1';

        if ($esProspecto) {
            if (empty($this->data['nombre_prospecto'])) {
                $this->addError('nombre_prospecto', 'El nombre del prospecto o tienda es obligatorio.');
            }
        } else {
            if (empty($this->data['id_proveedor']) || !is_numeric($this->data['id_proveedor'])) {
                $this->addError('id_proveedor', 'Debe seleccionar un proveedor del catálogo.');
            }
        }
        // --- FIN LÓGICA PROSPECTO ---

        // 2. Validación Financiera (se omite cuando la cotización se marca como "sin cotización")
        $precio = (float)($this->data['precio_unitario'] ?? 0);
        if (!$sinCotizacion && $precio <= 0) {
            $this->addError('precio_unitario', 'El precio unitario cotizado debe ser mayor a cero.');
        }

        // --- INICIO: LÓGICA DE IMPUESTOS (NUEVO) ---
        // Validamos que el switch de IVA sea estrictamente binario
        if (isset($this->data['iva_inc'])) {
            $ivaInc = $this->data['iva_inc'];
            if (!in_array($ivaInc, ['0', '1', 0, 1], true)) {
                $this->addError('iva_inc', 'El indicador de IVA incluido tiene un formato inválido.');
            }
        }
        // --- FIN: LÓGICA DE IMPUESTOS ---

        if (empty($this->data['moneda'])) {
            $this->addError('moneda', 'Especifique la moneda de la cotización (MXN/USD).');
        }

        // Si la moneda no es MXN, el tipo de cambio es obligatorio y debe ser > 1
        if (($this->data['moneda'] ?? '') !== 'MXN') {
            $tc = (float)($this->data['tipo_cambio'] ?? 0);
            if ($tc <= 1) {
                $this->addError('tipo_cambio', 'Para moneda extranjera, debe proporcionar un tipo de cambio válido.');
            }
        }

        // 3. Validación de Evidencia Física (PDF) - no aplica para "sin cotización"
        // Usamos el método files() de tu clase base
        $files = $this->files();
        if ($sinCotizacion) {
            // Sin validación de PDF ni precio para cotizaciones marcadas como no disponibles
        } elseif (empty($files['cotizacion_pdf']) || $files['cotizacion_pdf']['error'] !== UPLOAD_ERR_OK) {
            $this->addError('cotizacion_pdf', 'Es obligatorio adjuntar la cotización oficial en formato PDF.');
        } else {
            // Verificación de MIME Type real (Seguridad DevSecOps)
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($files['cotizacion_pdf']['tmp_name']);
            if ($mimeType !== 'application/pdf') {
                $this->addError('cotizacion_pdf', 'El archivo cargado no es un PDF válido.');
            }
        }

        // 4. Comentarios (Opcional, pero limitamos longitud por cordura de DB)
        if (strlen((string)($this->data['comentarios_comprador'] ?? '')) > 1000) {
            $this->addError('comentarios_comprador', 'El comentario es demasiado largo (máximo 1000 caracteres).');
        }

         // 5. NUEVO: Fotografía del Producto (Opcional pero validada)
        // Solo validamos si REALMENTE se subió un archivo (error === 0)
        if (isset($files['foto_producto']) && $files['foto_producto']['error'] === UPLOAD_ERR_OK) {
            $photo = $files['foto_producto'];
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($photo['tmp_name']);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

            if (!in_array($mimeType, $allowedMimes)) {
                $this->addError('foto_producto', 'Formato de imagen inválido.');
            }
            if ($photo['size'] > 5 * 1024 * 1024) {
                $this->addError('foto_producto', 'La foto excede 5MB.');
            }
        }

        // 6. VALIDACIÓN DE URL (Lógica Selectiva)
        // Solo exigimos URL si el tipo de fuente es estrictamente RETAIL.
        // Para Prospectos manuales, el PDF es evidencia suficiente.
        $tipoFuente = $this->data['tipo_fuente'] ?? 'REGISTRADO';

        if ($tipoFuente === 'RETAIL' && empty($this->data['url_referencia'])) {
            $this->addError('url_referencia', 'Para cotizaciones de Retail (Amazon, ML, etc.), la URL de referencia es obligatoria.');
        }
    }
}