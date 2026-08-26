<?php

namespace NexoFiscal\ArcaNexoFiscalSdk\Validators;

class RegistrarCompCAEAValidator{
    /**
     * Validador para registrar un comprobante con CAEA.
    * @param array $datosComprobante Datos del comprobante según manual ARCA
    * @return array Lista de errores encontrados
    */
    public static function validarRegistrarComprobanteCAEA($datosComprobante) {
        $errores = [];
        // Validar campos obligatorios (igual que CAE, pero CAEA requiere campo CAEA obligatorio)
        $errores = array_merge($errores, self::validarCamposObligatorios($datosComprobante));
        // Validar montos
        $errores = array_merge($errores, self::validarMontos($datosComprobante));
        // Validar IDs de catálogos oficiales
        $errores = array_merge($errores, self::validarIdsOficiales($datosComprobante));
        // Validar coherencia de fechas
        $errores = array_merge($errores, self::validarFechas($datosComprobante));
        // Validar IVA y tributos
        $errores = array_merge($errores, self::validarIVAyTributos($datosComprobante));
        // Validar comprobantes asociados
        $errores = array_merge($errores, self::validarComprobantesAsociados($datosComprobante));
        // Validar productos
        $errores = array_merge($errores, self::validarProductos($datosComprobante));
        return $errores;
    }

    /**
     * Valida que estén presentes los campos obligatorios para CAEA.
     */
    private static function validarCamposObligatorios(array $datos) {
        $obligatorios = [
            'PtoVta', 'CbteTipo', 'CantReg', 'Concepto', 'DocTipo', 'DocNro',
            'CbteDesde', 'CbteHasta', 'CbteFch', 'ImpTotal', 'ImpNeto',
            'ImpTotConc', 'ImpOpEx', 'ImpIVA', 'ImpTrib', 'MonId', 'MonCotiz', 'CAEA'
        ];
        $faltantes = [];
        foreach ($obligatorios as $campo) {
            if (!isset($datos[$campo])) {
                $faltantes[] = $campo;
            }
        }
        if (!empty($faltantes)) {
            return ['Faltan informar datos obligatorios. [campos obligatorios: ' . implode(', ', $faltantes) . ']'];
        }
        return [];
    }

    /**
     * Valida los montos principales del comprobante CAEA.
     */
    private static function validarMontos(array $datos) {
        $errores = [];
        if (isset($datos['ImpTotal']) && $datos['ImpTotal'] <= 0) {
            $errores[] = 'El total debe ser mayor a 0 [ImpTotal]';
        }
        $itemsImp = ['ImpNeto', 'ImpIVA', 'ImpOpEx', 'ImpTrib', 'ImpTotConc'];
        foreach ($itemsImp as $itemImp) {
            if (isset($datos[$itemImp]) && $datos[$itemImp] < 0) {
                $errores[] = "Los montos no pueden ser negativos.[$itemImp]";
            }
        }
        // Suma de montos ≈ ImpTotal (tolerancia $0.02)
        if (isset($datos['ImpNeto'], $datos['ImpIVA'], $datos['ImpOpEx'], $datos['ImpTrib'], $datos['ImpTotConc'], $datos['ImpTotal'])) {
            $suma = $datos['ImpNeto'] + $datos['ImpIVA'] + $datos['ImpOpEx'] + $datos['ImpTrib'] + $datos['ImpTotConc'];
            if (abs($suma - $datos['ImpTotal']) > 0.02) {
                $errores[] = 'La suma de los montos no coincide con el total. [ImpTotal - tolerancia $0.02]';
            }
        }
        return $errores;
    }

    /**
     * Valida coherencia de fechas para CAEA.
     */
    private static function validarFechas(array $datos) {
        $errores = [];
        if (isset($datos['CbteFch'])) {
            $fecha = $datos['CbteFch'];
            $hoy = date('Ymd');
            if ($fecha > $hoy) {
                $errores[] = 'Fecha de comprobante no puede ser en el futuro';
            }
            if ($fecha < date('Ymd', strtotime('-1 month'))) {
                $errores[] = 'Fecha de comprobante demasiado antigua';
            }
        }
        $concepto = isset($datos['Concepto']) ? intval($datos['Concepto']) : null;
        if ($concepto === 2 || $concepto === 3) {
            $fechas_servicio = ['FchServDesde', 'FchServHasta', 'FchVtoPago'];
            foreach ($fechas_servicio as $campo) {
                if (empty($datos[$campo]) || !preg_match('/^\d{8}$/', $datos[$campo])) {
                    $errores[] = "Fecha de servicio debe estar presente y en formato aaaammdd para comprobante con servicios. [$campo]";
                }
            }
            if (isset($datos['FchServDesde'], $datos['FchServHasta']) && $datos['FchServDesde'] > $datos['FchServHasta']) {
                $errores[] = 'La fecha de inicio de servicio no puede ser posterior a la fecha de fin de servicio. [FchServDesde <= FchServHasta]';
            }
        } else if ($concepto === 1 || $concepto === 4) {
            $fechas_servicio = ['FchServDesde', 'FchServHasta', 'FchVtoPago'];
            foreach ($fechas_servicio as $campo) {
                if (!empty($datos[$campo])) {
                    $errores[] = "No enviar fechas de servicio para comprobantes sin servicios. [$campo]";
                }
            }
        }
        return $errores;
    }

    /**
     * Valida IVA y tributos para CAEA.
     */
    private static function validarIVAyTributos(array $datos) {
        $errores = [];
        // Si ImpIVA > 0, debe existir el array Iva
        if (isset($datos['ImpIVA']) && $datos['ImpIVA'] > 0 && empty($datos['Iva'])) {
            $errores[] = 'No se informó el detalle de IVA [ImpIVA > 0 pero falta array Iva]';
        }
        // Si hay tributos, array Tributos debe estar presente y bien formado
        if (isset($datos['ImpTrib']) && $datos['ImpTrib'] > 0 && empty($datos['Tributos'])) {
            $errores[] = 'No se informó el detalle de tributos [ImpTrib > 0 pero falta array Tributos]';
        }
        // Para Factura C, no debe haber IVA ni tributos
        if (isset($datos['CbteTipo']) && in_array($datos['CbteTipo'], [11, 12, 13, 15]) &&
            ((isset($datos['ImpIVA']) && $datos['ImpIVA'] > 0) || (isset($datos['ImpTrib']) && $datos['ImpTrib'] > 0))) {
            $errores[] = 'Factura C no debe tener IVA ni tributos';
        }
        return $errores;
    }

    /**
     * Valida comprobantes asociados para CAEA.
     */
    private static function validarComprobantesAsociados(array $datos) {
        $errores = [];
        $tiposNota = [3, 8, 13, 21, 22, 23];
        if (isset($datos['CbteTipo']) && in_array($datos['CbteTipo'], $tiposNota)) {
            if (empty($datos['ComprobantesAsociados']) || !is_array($datos['ComprobantesAsociados'])) {
                $errores[] = 'Nota de crédito/débito debe tener comprobante asociado válido';
            }
        }
        return $errores;
    }

    /**
     * Valida productos para CAEA.
     */
    private static function validarProductos(array $datos) {
        $errores = [];
        if (isset($datos['Productos']) && is_array($datos['Productos'])) {
            foreach ($datos['Productos'] as $i => $prod) {
                if (isset($prod['total_linea']) && $prod['total_linea'] == 0) {
                    $errores[] = "Producto #$i tiene total_linea = 0";
                }
            }
        }
        return $errores;
    }

    /**
     * Valida que los IDs estén entre los aceptados por ARCA (catálogos oficiales).
     * @param array $datos
     * @return array Errores
     */
    private static function validarIdsOficiales(array $datos) {
        $cbteTiposValidos = [1, 2, 3, 6, 7, 8, 11, 12, 13, 15, 19, 20, 21, 22, 23, 24, 25, 26, 27, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 63, 64, 65, 66, 68, 70, 80, 81, 82, 83, 88, 89, 90, 91, 99];
        $conceptosValidos = [1, 2, 3, 4];
        $docTiposValidos = [80, 86, 96, 99];
        $condicionIVAValidos = [1, 4, 5, 6, 7, 8, 9, 10, 13, 15, 16];
        $monedasValidas = [
            'PES', 'DOL', '002', '010', '011', '014', '015', '016', '018', '019', '021', '023', '024', '025', '026', '028', '029', '031', '032', '033', '034', '035', '040', '041', '042', '043', '044', '045', '046', '047', '049', '051', '052', '053', '054', '055', '056', '057', '059', '012', '030', '035', '060', '041', '062', '063', '064', '009', 'RUB', 'NZD'
        ];

        $errores = [];
        if (isset($datos['CbteTipo']) && !in_array(intval($datos['CbteTipo']), $cbteTiposValidos, true)) {
            $errores[] = 'Tipo de comprobante no válido. [CbteTipo inválido]';
        }
        if (isset($datos['Concepto']) && !in_array(intval($datos['Concepto']), $conceptosValidos, true)) {
            $errores[] = 'Concepto no válido. [Concepto inválido]';
        }
        if (isset($datos['DocTipo']) && !in_array(intval($datos['DocTipo']), $docTiposValidos, true)) {
            $errores[] = 'Tipo de documento no válido. [DocTipo inválido]';
        }
        if (isset($datos['IdCondicionIVA']) && !in_array(intval($datos['IdCondicionIVA']), $condicionIVAValidos, true)) {
            $errores[] = 'Condición de IVA no válida. [IdCondicionIVA inválido]';
        }
        if (isset($datos['MonId']) && !in_array($datos['MonId'], $monedasValidas, true)) {
            $errores[] = 'Moneda no válida. [MonId inválido]';
        }
        return $errores;
    }
}
