<?php

namespace NexoFiscal\ArcaNexoFiscalSdk\Validators;

/**
 * Validadores para comprobantes y datos enviados a AFIP.
 *
 * Cada función debe lanzar una excepción o devolver un array de errores si la validación falla.
 *
 * Ejemplo de uso:
 *   require_once 'validators/SolicitarCAEValidator.php';
 *   SolicitarCAEValidator::validarDatosComprobante($datos);
 */

class SolicitarCAEValidator {
    /**
     * Función principal: valida un comprobante completo.
     * Llama a sub-validadores y acumula errores.
     * @param array $comprobante
     * @return array Lista de errores encontrados (vacía si todo OK)
     */
    public static function validarComprobante(array $comprobante) {
        $errores = [];
        // Validar campos obligatorios
        $errores = array_merge($errores, self::validarCamposObligatorios($comprobante));
        // Validar montos
        $errores = array_merge($errores, self::validarMontos($comprobante));
        // Validar IDs de catálogos oficiales
        $errores = array_merge($errores, self::validarIdsOficiales($comprobante));
        // Validar coherencia de fechas (para comprobantes con fechas)
        $errores = array_merge($errores, self::validarFechas($comprobante));
        // Validar IVA y tributos
        $errores = array_merge($errores, self::validarIVAyTributos($comprobante));
        // Validar comprobantes asociados (para notas de crédito/débito)
        $errores = array_merge($errores, self::validarComprobantesAsociados($comprobante));
        // Validar productos (si el comprobante tiene productos)
        $errores = array_merge($errores, self::validarProductos($comprobante));
        // Validar opcionales
        $errores = array_merge($errores, self::validarOpcionales($comprobante));
        return $errores;
    }

    /**
     * Valida coherencia de campos con fechas.
     */
    private static function validarFechas(array $datos) {
        $errores = [];
        // Fecha de comprobante no en el futuro ni muy antigua
        if (isset($datos['CbteFch'])) {
            $fecha = $datos['CbteFch'];
            $hoy = date('Ymd');
            if ($fecha > $hoy) {
                $errores[] = 'Fecha de comprobante demasiado lejana en el futuro';
            }
            if ($fecha < date('Ymd', strtotime('-1 month'))) {
                $errores[] = 'Fecha de comprobante demasiado antigua';
            }
        }

        // Validación de fechas de servicio según Concepto
        $concepto = isset($datos['Concepto']) ? intval($datos['Concepto']) : null;
        $cbteTipo = isset($datos['CbteTipo']) ? intval($datos['CbteTipo']) : null;
        $facturasFCE = [201, 206, 211];
        $notasFCE = [202, 203, 207, 208, 212, 213];

        // Fechas de servicio solo para concepto 2 o 3
        if ($concepto === 2 || $concepto === 3) {
            $fechas_servicio = ['FchServDesde', 'FchServHasta'];
            foreach ($fechas_servicio as $campo) {
                if (empty($datos[$campo]) || !preg_match('/^\d{8}$/', $datos[$campo])) {
                    $errores[] = "Fecha de servicio debe estar presente y en formato aaaammdd para comprobante con servicios. [$campo]";
                }
            }
            if (isset($datos['FchServDesde'], $datos['FchServHasta']) && $datos['FchServDesde'] > $datos['FchServHasta']) {
                $errores[] = 'La fecha de inicio de servicio no puede ser posterior a la fecha de fin de servicio. [FchServDesde <= FchServHasta]';
            }
        } else if ($concepto === 1) {
            $fechas_servicio = ['FchServDesde', 'FchServHasta'];
            foreach ($fechas_servicio as $campo) {
                if (!empty($datos[$campo])) {
                    $errores[] = "No enviar fechas de servicio para comprobantes sin servicios. [$campo]";
                }
            }
        }

        // FchVtoPago: obligatorio para FCE (CbteTipo FCE)
        if (in_array($cbteTipo, $facturasFCE)) {
            if (empty($datos['FchVtoPago']) || !preg_match('/^\d{8}$/', $datos['FchVtoPago'])) {
                $errores[] = 'FchVtoPago debe estar presente y en formato aaaammdd para Factura de Crédito Electrónica';
            } else if (!empty($datos['CbteFch']) && $datos['FchVtoPago'] < $datos['CbteFch']) {
                $errores[] = 'La fecha de vencimiento debe ser igual o posterior a la fecha del comprobante. [FchVtoPago >= CbteFch]';
            }
        } else if (in_array($cbteTipo, $notasFCE)) {
            // Para notas FCE no debe enviarse FchVtoPago
            if (!empty($datos['FchVtoPago'])) {
                $errores[] = 'Fecha de vencimiento no debe enviarse para notas de crédito/débito electrónicas [FchVtoPago]';
            }
        }
        return $errores;
    }

    /**
     * Valida IVA y tributos.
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
     * Valida comprobantes asociados según normativa AFIP.
     */
    private static function validarComprobantesAsociados(array $datos) {
        $errores = [];
        // Tipos de comprobantes que son notas de crédito/débito
        $tiposNota = [3, 8, 13, 21, 22, 23]; // Nota de Crédito/Débito A/B/C

        if (isset($datos['CbteTipo']) && in_array($datos['CbteTipo'], $tiposNota)) {
            // Debe existir al menos un comprobante asociado con los 3 campos
            if (empty($datos['CbtesAsoc']) || !is_array($datos['CbtesAsoc'])) {
                $errores[] = 'Nota de crédito/débito debe tener comprobante asociado válido';
            } else {
                foreach ($datos['CbtesAsoc'] as $comp) {
                    if (
                        empty($comp['Tipo']) ||
                        empty($comp['PtoVta']) ||
                        empty($comp['Nro'])
                    ) {
                        $errores[] = 'Faltan informar datos del comprobante asociado: requiere punto de venta, tipo de comprobante y número. [PtoVta, Tipo y Nro]';

                    }
                }
            }
        }
        return $errores;
    }

    /**
     * Valida productos (ningún producto con total_linea = 0).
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
     * Valida que estén presentes los campos obligatorios.
     * @param array $datos
     * @return array Errores
     */
    private static function validarCamposObligatorios(array $datos) {
        $obligatorios = [
            'PtoVta', 'CbteTipo', 'CantReg', 'Concepto', 'DocTipo', 'DocNro',
            'CbteDesde', 'CbteHasta', 'CbteFch', 'ImpTotal', 'ImpNeto',
            'ImpTotConc', 'ImpOpEx', 'ImpIVA', 'ImpTrib', 'MonId', 'MonCotiz'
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
     * Valida los montos principales del comprobante.
     * @param array $datos
     * @return array Errores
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
     * Valida que los IDs estén entre los aceptados por ARCA (catálogos oficiales).
     * @param array $datos
     * @return array Errores
     */
    private static function validarIdsOficiales(array $datos) {
        // Catálogos oficiales (deben mantenerse sincronizados con validacionesPosibles.txt)
        $cbteTiposValidos = [
            1, 2, 3, 6, 7, 8, 11, 12, 13, 15, 19, 20, 21, 22, 23, 24, 25, 26, 27, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 63, 64, 65, 66, 68, 70, 80, 81, 82, 83, 88, 89, 90, 91, 99, 109, 110, 111, 112, 113, 114, 115, 116, 117, 201, 202, 203, 206, 207, 208, 211, 212, 213, 331, 332, 991, 992, 993, 994, 995, 997, 998
        ];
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

    /**
    * Valida campos opcionales (si se envían, deben ser correctos).
    * @param array $datos
    * @return array Errores
    */
    private static function validarOpcionales(array $datos) {
        $facturasFCE = [201, 206, 211];
        $errores = [];
        if (isset($datos['CbteTipo']) && in_array(intval($datos['CbteTipo']), $facturasFCE, true)) {
            $cbuValido = false;
            $transferenciaValida = false;
            if (isset($datos['Opcionales']) && is_array($datos['Opcionales'])) {
                foreach ($datos['Opcionales'] as $opcional) {
                    if (isset($opcional['Id'], $opcional['Valor'])) {
                        if ($opcional['Id'] == 2101 && preg_match('/^\d{22}$/', $opcional['Valor'])) {
                            $cbuValido = true;
                        }
                        if ($opcional['Id'] == 27 && in_array($opcional['Valor'], ['ADC', 'SCA'], true)) {
                            $transferenciaValida = true;
                        }
                    }
                }
            }
            if (!$cbuValido) {
                $errores[] = 'Factura electrónica requiere indicar CBU. [opcional Id 2101 (CBU) con valor válido (22 dígitos)]';
            }
            if (!$transferenciaValida) {
                $errores[] = 'Factura electrónica requiere indicar transferencia. [opcional Id 27 (Transferencia) con valor válido ("ADC" o "SCA")]';
            }
        }
        return $errores;

    }
}
