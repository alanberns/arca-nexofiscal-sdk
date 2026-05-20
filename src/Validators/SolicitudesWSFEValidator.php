<?php

namespace NexoFiscal\ArcaNexoFiscalSdk\Validators;

class SolicitudesWSFEValidator{

    /**
     * El campo <Cmp_Clase> debe ser uno de los siguientes valores: A, B, C, ALEY, 49 o estar vacío.
     * 
     * @param string $cmpClase Valor del campo <Cmp_Clase> a validar
     * @return array Lista de errores encontrados
     */
    public static function validarCmpClase($cmpClase) {
        $valoresValidos = ["A", "B", "C", "ALEY", "49", ""];
        $errores = [];
        if (!in_array(strtoupper(trim($cmpClase)), $valoresValidos, true)) {
            $errores[] = 'El valor del campo <Cmp_Clase> ingresado para la clase de comprobante no es válido. Debe ser A, B, C, ALEY, 49 o estar vacío.';
        }
        return $errores;
    }

    /**
	 * Valida los parámetros para la consulta de último comprobante.
	 * @param int $puntoVenta Punto de venta
	 * @param int $tipoComprobante Tipo de comprobante
	 * @return array Lista de errores
	 */
	public static function validarSolUltComprobante($puntoVenta, $tipoComprobante) {
		$errores = [];
		// Validar Punto de Venta
		if (!isset($puntoVenta) || !is_numeric($puntoVenta)) {
			$errores[] = 'Punto de venta debe estar presente y ser numérico';
		}
		// Validar rango de Punto de Venta
		if (isset($puntoVenta) && (intval($puntoVenta) < 1 || intval($puntoVenta) > 99998)) {
			$errores[] = 'Punto de venta debe estar entre 1 y 99998';
		}
		// Validar Tipo de Comprobante
		$cbteTiposValidos = [
			1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 43, 44, 45, 46, 47, 48, 49, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 63, 64, 66, 80, 81, 82, 83, 88, 89, 90, 91, 99, 109, 110, 111, 112, 113, 114, 115, 116, 117, 201, 202, 203, 206, 207, 208, 211, 212, 213, 331, 332, 991, 992, 993, 994, 995, 997, 998
		];
		if (!isset($tipoComprobante) || !in_array(intval($tipoComprobante), $cbteTiposValidos, true)) {
			$errores[] = 'Tipo de comprobante inválido o ausente: ' . (isset($tipoComprobante) ? $tipoComprobante : 'null');
		}
		return $errores;
	}

	/**
	 * Valida la cotización de una moneda en una fecha específica.
	 * 
	 * @param string $tipoMoneda Tipo de moneda (ej: USD, EUR, etc.)
	 * @param string $fecha Fecha de la cotización en formato YYYYMMDD
	 * @return array Lista de errores encontrados
	 */
	public static function validarCotizacionMoneda($tipoMoneda, $fecha) {
		$errores = [];
		$monedasValidas = [
            'PES', 'DOL', '002', '010', '011', '014', '015', '016', '018', '019', '021', '023', '024', '025', '026', '028', '029', '031', '032', '033', '034', '035', '040', '041', '042', '043', '044', '045', '046', '047', '049', '051', '052', '053', '054', '055', '056', '057', '059', '012', '030', '035', '060', '041', '062', '063', '064', '009', 'RUB', 'NZD'
        ];
		if (!isset($tipoMoneda) || !in_array(strtoupper(trim($tipoMoneda)), $monedasValidas, true)) {
			$errores[] = 'Tipo de moneda inválido o ausente: ' . (isset($tipoMoneda) ? $tipoMoneda : 'null');
		}
		if (isset($fecha)) {
			$date = \DateTime::createFromFormat('Ymd', $fecha);
			if (!$date || $date->format('Ymd') !== $fecha) {
				$errores[] = 'Fecha de cotización inválida. Debe tener formato YYYYMMDD.';
			}
		}
		return $errores;
	}

	public static function validarConsultarComprobante($tipoCbte, $nroCbte, $puntoVenta){
		$errores = [];
		$errores = array_merge($errores, self::validarSolUltComprobante($puntoVenta, $tipoCbte));
		if (!isset($nroCbte) || !is_numeric($nroCbte) || intval($nroCbte) < 1) {
			$errores[] = 'Número de comprobante inválido o ausente';
		}
		return $errores;
	}
}