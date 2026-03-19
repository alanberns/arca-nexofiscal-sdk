<?php

namespace NexoFiscal\ArcaNexoFiscalSdk\Validators;

class CAEAValidator{
    
    /**
     * Validador para solicitud de CAEA.
     * 
     * @param string $periodo Periodo en formato AAAAMM
     * @param string $orden Orden de solicitud (1 o 2)
     * @return array Lista de errores encontrados
     */
    public static function validarSolicitarCAEA($periodo, $orden) {  
        $errores = [];
        // Validar formato de periodo (AAAAMM)
        if (!$periodo || !preg_match('/^\d{6}$/', $periodo)) {
            $errores[] = 'Periodo debe estar presente y en formato AAAAMM';
        } else {
            $anio = substr($periodo, 0, 4);
            $mes = substr($periodo, 4, 2);
            if (!checkdate((int)$mes, 1, (int)$anio)) {
                $errores[] = 'Periodo inválido';
            } else {
                $orden = intval($orden);
                $hoy = new \DateTime();
                // Calcular rango de fechas válidas para solicitud CAEA
                if ($orden === 1) {
                    // Primer quincena: 1 al 15
                    $inicio = new \DateTime("$anio-$mes-01");
                    $fin = new \DateTime("$anio-$mes-15");
                    // Rango permitido: desde 5 días antes del inicio hasta el 15
                    $rango_inicio = clone $inicio;
                    $rango_inicio->modify('-5 days');
                    $rango_fin = clone $fin;
                } elseif ($orden === 2) {
                    // Segunda quincena: 16 al último día del mes
                    $inicio = new \DateTime("$anio-$mes-16");
                    $fin = new \DateTime("$anio-$mes-" . date('t', strtotime("$anio-$mes-01")));
                    // Rango permitido: desde el 11 hasta el último día del mes
                    $rango_inicio = new \DateTime("$anio-$mes-11");
                    $rango_fin = clone $fin;
                } else {
                    $errores[] = 'Orden debe ser 1 o 2';
                    return $errores;
                }

                if ($hoy < $rango_inicio || $hoy > $rango_fin) {
                    $errores[] = "Fecha de envío podrá ser desde 5 días corridos anteriores al inicio hasta el último dia de cada quincena. Del "
                        . $rango_inicio->format('d/m/Y') . " hasta " . $rango_fin->format('d/m/Y');
                }
            }
        }
        // Validar orden (1 o 2)
        if (!in_array(intval($orden), [1, 2], true)) {
            $errores[] = 'Orden debe ser 1 o 2';
        }
        return $errores;
    }

    /**
     * Validador para informar que un CAEA no tuvo movimientos.
     * 
     * @param string $caea Numero de CAEA (14 dígitos)
     * @param string $puntoVenta Punto de venta (número entero positivo)
     * @return array Lista de errores encontrados
     */
    public static function validarInformarSinMovimientoCAEA($caea, $puntoVenta) {
        $errores = [];
        // Validar formato de caea
        if (!is_numeric($caea) || strlen($caea) != 14) {
            $errores[] = 'CAEA debe estar presente y tener 14 dígitos.';
        }
        // Validar punto de venta (debe ser un número entero positivo)
        if (!is_numeric($puntoVenta) || intval($puntoVenta) <= 0) {
            $errores[] = 'Punto de venta debe ser un número entero positivo';
        }
        return $errores;
    }
}