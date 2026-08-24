<?php
namespace NexoFiscal\ArcaNexoFiscalSdk\Private;

/**
 * Servicios privados de NexoFiscal para interactuar con la API de ARCA.
 * Implementa métodos específicos para interactuar con la API de ARCA
 */
class NexoFiscalService {
    protected $production; 
    protected $ApiToken;

    public function __construct($production, $ApiToken) {
        $this->production = $production;
        $this->ApiToken = $ApiToken;
    }

    /**
     * Devuelve la URL base de la API para Constancia de Inscripción.
     *
     * @return string
     */
    protected function getApiBaseUrl() {
        return 'https://api.nexofiscalsdk.com.ar/api/v2';
    }

    #------------------------------------------------------------------------------
    # METODOS PUBLICOS PARA USO EXTERNO -
    #==============================================================================

    /**
     * (getIdPersonaListByDocumento) Obtiene CUIT/CUIL/CDI asociados a un documento.
     *
     * @param int|string $documento Número de documento.
     * @return array Datos de las personas asociadas o array con errores.
     */
    public function consultarCuitPorDni($documento) {
        // Validar parámetros
        if ($documento === null || $documento === '') {
            return ['errores' => ['Falta parámetro requerido: documento']];
        }

        // Llamar a la API
        $api_url = $this->getApiBaseUrl() . '/padrona13/nexoFiscal/consultarCuitPorDni';

        $postData = [
            'documento' => $documento,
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

        // Llamar a la API
        $api_url = $this->getApiBaseUrl() . '/constanciaInscripcion/nexoFiscal/consultarConstanciaPorCuit';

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
            'ApiToken: ' . $this->ApiToken
        ];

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