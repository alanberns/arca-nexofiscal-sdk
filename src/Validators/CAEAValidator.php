<?php

namespace NexoFiscal\ArcaNexoFiscalSdk\Validators;

class CAEAValidator {

    /**
     * Validador para solicitud de CAEA.
     *
     * @param string|int $periodo Periodo en formato AAAAMM
     * @param string|int $orden Orden de solicitud (1 o 2)
     * @return array Lista de errores encontrados
     */
    public static function validarSolicitarCAEA($periodo, $orden) {
        $errores = [];

        // Validar que periodo sea un string numérico de 6 dígitos
        if (!is_scalar($periodo) || !preg_match('/^\d{6}$/', (string)$periodo)) {
            $errores[] = 'Periodo debe estar presente y en formato AAAAMM';
            return $errores;
        }

        $periodoStr = (string)$periodo;
        $anio = (int)substr($periodoStr, 0, 4);
        $mes = (int)substr($periodoStr, 4, 2);

        // Validar mes y año con checkdate (día 1)
        if (!checkdate($mes, 1, $anio)) {
            $errores[] = 'Periodo inválido';
            return $errores;
        }

        // Validar orden (1 o 2) y convertir a int
        if (!is_scalar($orden) || !preg_match('/^[12]$/', (string)$orden)) {
            $errores[] = 'Orden debe ser 1 o 2';
            return $errores;
        }
        $ordenInt = (int)$orden;

        // Construir rangos con try/catch para evitar excepciones no controladas
        try {
            if ($ordenInt === 1) {
                // Primer quincena: 1 al 15
                $inicio = new \DateTime(sprintf('%04d-%02d-01', $anio, $mes));
                $fin = new \DateTime(sprintf('%04d-%02d-15', $anio, $mes));
                $rango_inicio = (clone $inicio)->modify('-5 days');
                $rango_fin = clone $fin;
            } else {
                // Segunda quincena: 16 al último día del mes
                $inicio = new \DateTime(sprintf('%04d-%02d-16', $anio, $mes));
                $ultimoDia = (int)date('t', strtotime(sprintf('%04d-%02d-01', $anio, $mes)));
                $fin = new \DateTime(sprintf('%04d-%02d-%02d', $anio, $mes, $ultimoDia));
                $rango_inicio = new \DateTime(sprintf('%04d-%02d-11', $anio, $mes));
                $rango_fin = clone $fin;
            }
        } catch (\Exception $e) {
            $errores[] = 'Error al construir fechas del periodo: ' . $e->getMessage();
            return $errores;
        }

        // Comparar con la fecha actual (sin hora para evitar problemas de zona)
        $hoy = new \DateTime();
        $hoy->setTime(0, 0, 0);
        $rango_inicio->setTime(0, 0, 0);
        $rango_fin->setTime(23, 59, 59);

        if ($hoy < $rango_inicio || $hoy > $rango_fin) {
            $errores[] = sprintf(
                'Fecha de envío permitida desde %s hasta %s.',
                $rango_inicio->format('d/m/Y'),
                $rango_fin->format('d/m/Y')
            );
        }

        return $errores;
    }

    /**
     * Validador para informar que un CAEA no tuvo movimientos.
     *
     * @param string|int $caea Numero de CAEA (14 dígitos)
     * @param string|int $puntoVenta Punto de venta (número entero positivo)
     * @return array Lista de errores encontrados
     */
    public static function validarCAEAyPtoVta($caea, $puntoVenta) {
        $errores = [];

        // CAEA: debe ser numérico y 14 dígitos
        if (!is_scalar($caea) || !preg_match('/^\d{14}$/', (string)$caea)) {
            $errores[] = 'CAEA debe estar presente y tener 14 dígitos.';
        }

        // Punto de venta: entero positivo
        if (!is_scalar($puntoVenta) || !preg_match('/^[1-9]\d*$/', (string)$puntoVenta)) {
            $errores[] = 'Punto de venta debe ser un número entero positivo';
        }

        return $errores;
    }
}
