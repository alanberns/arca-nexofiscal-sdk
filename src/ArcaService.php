<?php

namespace NexoFiscal\ArcaNexoFiscalSdk;

/**
 * Clase base abstracta para servicios ARCA.
 *
 * @property string $cuit        CUIT del contribuyente
 * @property string $certArca    Certificado X.509 en formato PEM
 * @property string $keyArca     Clave privada en formato PEM
 * @property bool   $production  true para producción, false para homologación
 * @property string $ApiToken    Token de autenticación para la API ARCA
 */
abstract class ArcaService {
    protected $cuit;
    protected $certArca;
    protected $keyArca;
    protected $production; 
    protected $ApiToken;

    public function __construct($cuit, $certArca, $keyArca, $production, $ApiToken) {
        $this->cuit = $cuit;
        $this->certArca = $certArca;
        $this->keyArca = $keyArca;
        $this->production = $production;
        $this->ApiToken = $ApiToken;
    }

    
    // Devuelve la URL base de la API ARCA
    protected function getApiBaseUrl() {
        return 'http://localhost:2222/ARCA_API/api/v1';
    }

    #------------------------------------------------------------------------------
    # METODOS INTERNOS - LOGIN WSAA EN ARCA
    #==============================================================================


    /**
     * Obtiene el Token y Sign para autenticación con ARCA (WSAA) para un servicio y ambiente específico.
     * Por el momento: la cache es un archivo json
     *
     * - Si existe un Token/Sign vigente en cache para el servicio, lo reutiliza.
     * - Si está vencido o no existe, genera uno nuevo usando el certificado, clave y servicio indicados.
     * - El cache es por servicio: cada servicio ARCA requiere su propio token/sign.
     * - El proceso sigue el flujo oficial de ARCA: genera TRA.xml, firma, llama a loginCms y extrae token/sign.
     * - Nunca devuelve un token/sign vencido ni para otro servicio.
     * Obtiene el token/sign para un servicio ARCA
     * @param string $service Nombre del servicio (ej: 'wsfe', 'ws_sr_padron_a5', etc)
     * @return array ['auth'=>['token' => ..., 'sign' => ..., 'cuit' => ...], 'errores'=>...]
     */

    protected function obtenerTokenSign($service = 'wsfe') {
        $cuit = $this->cuit;
        $production = $this->production;
        $authPath = __DIR__ . "/cache_token_{$service}_{$cuit}_" . ($production ? 'prod' : 'homo') . ".json";

        $keyArca = $this->keyArca;
        $certArca = $this->certArca;
        // 1. Buscar en cache si hay un Token/Sign vigente (menos de 12 horas) para el service y CUIT
        if (file_exists($authPath)) {
            $cache = json_decode(file_get_contents($authPath), true);
            if (isset($cache['expira']) && strtotime($cache['expira']) > time()) {
                return [
                    'auth' => [
                        'token' => $cache['token'],
                        'sign' => $cache['sign'],
                        'cuit' => $cuit
                    ]
                ];
            }
        }
        // 2. Llamar a la API para obtener nuevo token
        $apiUrl = ArcaService::getApiBaseUrl() . '/getTokenARCA';
        $postData = [
            'cuit' => $cuit,
            'cert' => $certArca,
            'key' => $keyArca,
            'service' => $service,
            'production' => $production
        ];
        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $headers = [];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($httpCode !== 200 || !$response) {
            $detalles = [];
            $detalles[] = 'No se pudo obtener el token desde la API.';
            $detalles[] = 'Código HTTP: ' . $httpCode;
            if ($curlError) {
                $detalles[] = 'Error cURL: ' . $curlError;
            }
            if ($response) {
                $detalles[] = 'Respuesta: ' . $response;
            }
            return [
                'errores' => $detalles
            ];
        }
        $json = json_decode($response, true);
        if (isset($json['auth']['token']) && isset($json['auth']['sign'])) {
            // Guardar en cache por CUIT y servicio, restando 10 minutos a la expiración
            $expira = $json['auth']['expira'];
            $expiraMenos10Min = date('c', strtotime($expira) - 600);
            file_put_contents($authPath, json_encode([
                'token' => $json['auth']['token'],
                'sign' => $json['auth']['sign'],
                'expira' => $expiraMenos10Min
            ]));
            return [
                'auth' => [
                    'token' => $json['auth']['token'],
                    'sign' => $json['auth']['sign'],
                    'cuit' => $cuit
                ]
            ];
        } else {
            $detalles = [];
            $detalles[] = 'No se pudo obtener el token desde la API.';
            if (isset($json['error'])) {
                $detalles[] = 'Mensaje API: ' . $json['error'];
            }
            return [
                'errores' => $detalles
            ];
        }
    }
}