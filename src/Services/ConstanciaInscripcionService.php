<?php
namespace NexoFiscal\ArcaNexoFiscalSdk\Services;


use NexoFiscal\ArcaNexoFiscalSdk\ArcaService;


/**
 * Servicio para Constancia de Inscripción de ARCA.
 * Implementa métodos específicos para interactuar con la API de ARCA
 * relacionados con Constancia de Inscripción.
 */
class ConstanciaInscripcionService extends ArcaService {
    public function __construct($cuit, $certArca, $keyArca, $production, $ApiToken) {
        $service = 'ws_sr_constancia_inscripcion';
        parent::__construct($cuit, $certArca, $keyArca, $production, $ApiToken, $service);
    }

    /**
     * Devuelve la URL base de la API para Constancia de Inscripción.
     *
     * @return string
     */
    protected function getApiBaseUrl() {
        return parent::getApiBaseUrl() . '/constanciaInscripcion';
    }

    #------------------------------------------------------------------------------
    # METODOS PUBLICOS PARA USO EXTERNO -
    #==============================================================================

    /**
     * (dummy) Comprobar conexión con ARCA.
     */
    public function dummy() {
        $api_url = $this->getApiBaseUrl() . '/dummy';

        $postData = [
            'production' => $this->production,
            'cuit' => $this->cuit
        ];

        $ch = curl_init($api_url);

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);

        $headers = [
            'Content-Type: application/json'
        ];

        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));

        $response = curl_exec($ch);
        $curlerr = curl_error($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $data = json_decode($response, true);

        if ($httpcode !== 200) {
            $errorDetail = [];

            if ($curlerr) {
                $errorDetail[] = 'cURL error: ' . $curlerr;
            }

            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;

            return is_array($data)
                ? $data
                : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }

        if ($httpcode === 200) {
            return $data;
        }

        $errorDetail = [
            'HTTP code: ' . $httpcode,
            'Raw response: ' . $response
        ];

        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }


    /**
     * (getPersona_v2) Obtiene la constancia de inscripción de un contribuyente por CUIT.
     *
     * @param int|string $cuitConsulta CUIT del contribuyente a consultar.
     * @return array Información de la constancia o array con errores.
     */
    public function consultarConstanciaPorCuit($cuitConsulta) {

        // Validar parámetros
        if ($cuitConsulta === null || $cuitConsulta === '') {
            return ['errores' => ['Falta parámetro requerido: cuitConsulta']];
        }

        // 1. Obtener token/sign
        $auth_result = $this->obtenerTokenSign();

        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return ['errores' => $auth_result['errores']];
        }

        $auth = $auth_result['auth'];

        // 2. Llamar a la API
        $api_url = $this->getApiBaseUrl() . '/consultarConstanciaPorCuit';

        $postData = [
            'cuitConsulta' => $cuitConsulta,
            'production' => $this->production
        ];

        $auth_b64 = base64_encode(json_encode($auth));

        $ch = curl_init($api_url);

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $auth_b64
        ];

        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));

        $response = curl_exec($ch);
        $curlerr = curl_error($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $data = json_decode($response, true);

        if ($httpcode !== 200) {
            $errorDetail = [];

            if ($curlerr) {
                $errorDetail[] = 'cURL error: ' . $curlerr;
            }

            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;

            return is_array($data)
                ? $data
                : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }

        if ($httpcode === 200) {
            return $data;
        }

        $errorDetail = [
            'HTTP code: ' . $httpcode,
            'Raw response: ' . $response
        ];

        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }
}