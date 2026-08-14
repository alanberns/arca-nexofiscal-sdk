<?php
namespace NexoFiscal\ArcaNexoFiscalSdk\Services;

use NexoFiscal\ArcaNexoFiscalSdk\ArcaService;
use NexoFiscal\ArcaNexoFiscalSdk\Validators\SolicitarCAEValidator;
use NexoFiscal\ArcaNexoFiscalSdk\Validators\SolicitudesWSFEValidator;
use NexoFiscal\ArcaNexoFiscalSdk\Validators\CAEAValidator;
use NexoFiscal\ArcaNexoFiscalSdk\Validators\RegistrarCompCAEAValidator;


/**
 * Servicio para WSFE (Factura Electrónica) de ARCA.
 * Implementa métodos específicos para interactuar con la API de ARCA relacionados con WSFE.
 */
class WsfeService extends ArcaService {
    public function __construct($cuit, $certArca, $keyArca, $production, $ApiToken) {
        $service = 'wsfe';
        parent::__construct($cuit, $certArca, $keyArca, $production, $ApiToken, $service);
    }
        
    /**
     * Devuelve la URL base de la API para WSFE.
     * @return string
     */
    protected function getApiBaseUrl() {
        return parent::getApiBaseUrl() . '/wsfe';
    }
    
    #------------------------------------------------------------------------------
    # METODOS PUBLICOS PARA USO EXTERNO -
    #==============================================================================

    /**
     * (FEDummy) Comprobar conexion con ARCA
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200){
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECompUltimoAutorizado) Obtiene el último número de comprobante autorizado para un punto de venta y tipo de comprobante.
     *
     * @param int $puntoVenta Punto de venta
     * @param int $tipoComprobante Tipo de comprobante (ej: 1=Factura A, 6=Factura B, etc)
     * @return int|array{errores: string[]} Último número de comprobante autorizado o array con errores
     */
    public function obtenerUltimoComprobante($puntoVenta, $tipoComprobante) {
        // Validar parámetros
        $errores = SolicitudesWSFEValidator::validarSolUltComprobante($puntoVenta, $tipoComprobante);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }
        
        // 1. Obtener token/sign
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // 2. Llamar a la API para FECompUltimoAutorizado
        $api_url = $this->getApiBaseUrl() . '/ultimoComprobante';
        // Comprobación explícita para evitar valores vacíos o null
        $postData = [
            'puntoVenta' => $puntoVenta,
            'tipoComprobante' => $tipoComprobante,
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if (isset($data['CbteNro'])) {
            return $data['CbteNro'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECAESolicitar) Solicita un CAE para un comprobante.
     * 
     * @param array $datosComprobante Datos del comprobante según manual ARCA
     * @return array{
     *   CAE: string,
     *   CAEFchVto: string,
     *   Resultado: string,
     * }
     * | array{errores: string[]}
     * Resultado exitoso: array con claves CAE, CAEFchVto, Resultado. Si hay error: array con clave 'errores'.
     */
    public function solicitarCAE($datosComprobante) {
        // Validar datos del comprobante
        $errores = SolicitarCAEValidator::validarComprobante($datosComprobante);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para solicitar CAE
        $api_url = $this->getApiBaseUrl() . '/solicitarCAE';
        $postData = [
            'comprobante' => $datosComprobante,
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if (isset($data['CAE'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposIva) Obtiene los tipos de IVA disponibles.

     * @return array
     *  [ [Id: int, Desc: string, FchDesde: string, FchHasta: string ], ... ]
     * |
     *  [ errores => string[] ]
     */
    public function obtenerTiposIVA() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de IVA (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposIVA';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if (isset($data['tiposIVA']) && is_array($data['tiposIVA']) && !isset($data['errores']) && $httpcode === 200) {
            return $data['tiposIVA'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
    * (FEParamGetCondicionIvaReceptor) Obtiene la condición de IVA del receptor según el comprobante.
    *
    * @param mixed $claseCmp Clase de comprobante (opcional). Ej 'A'.
    * @return array { 
    *    [Id: int, Desc: string, FchDesde: string, FchHasta: string ], []
     * }|array{errores: string[]}
    */
    public function obtenerCondicionIvaReceptor($claseCmp = null) {
        // Validar claseCmp
        $errores = SolicitudesWSFEValidator::validarCmpClase($claseCmp);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener la condición de IVA del receptor (POST)
        $api_url = $this->getApiBaseUrl() . '/condicionIVAReceptor';
        $postData = [
            'production' => $this->production
        ];
        if ($claseCmp !== null) {
            $postData['claseCmp'] = $claseCmp;
        }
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECAEASolicitar) Obtiene el CAEA vigente para un período determinado.
     * 
     * @param string $periodo Período en formato AAAAMM.
     * @param int $orden Orden del CAEA. (1 o 2 según quincena del mes)
     * @return array {
     *     CAEA: string,
     *     Periodo: string,
     *     Orden: int,
     *     FchVigDesde: string,
     *     FchVigHasta: string,
     *     FchTopeInf: string,
     *     FchProceso: string
     * }|array{errores: string[]}
     */
    public function solicitarCAEA($periodo, $orden) {
        // Validar parametros 
        $errores = CAEAValidator::validarSolicitarCAEA($periodo, $orden);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener el CAEA vigente para el período (POST)
        $api_url = $this->getApiBaseUrl() . '/solicitarCAEA';
        $postData = [
            'periodo' => $periodo,
            'orden' => $orden,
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['CAEA'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECAEASinMovimientoInformar) Informa a ARCA que un CAEA otorgado no tuvo movimientos para un punto de venta determinado.
     * 
     * @param string $caea Numero de CAEA (14 dígitos)
     * @param int $puntoVenta Punto de venta para el cual se informa la falta
     * @return array{ 
     *         CAEA: string,
     *         FchProceso: string,
     *         Resultado: string,
     *         PtoVta: int
     * }|array{errores: string[]}
     */
    public function informarCAEASinMovimiento($caea, $puntoVenta) {
        // Validar parametros 
        $errores = CAEAValidator::validarCAEAyPtoVta($caea, $puntoVenta);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para informar que un CAEA no tuvo movimientos (POST)
        $api_url = $this->getApiBaseUrl() . '/informarCAEASinMovimiento';
        $postData = [
            'caea' => $caea,
            'puntoVenta' => $puntoVenta,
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['CAEA'], $data['FchProceso'], $data['Resultado'], $data['PtoVta'])) {
            return [
                'CAEA' => $data['CAEA'],
                'FchProceso' => $data['FchProceso'],
                'Resultado' => $data['Resultado'],
                'PtoVta' => $data['PtoVta']
            ];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECAEASinMovimientoConsultar) Consulta los puntos de venta notificados como sin movimiento para un CAEA.
     *
     * @param string $caea Número de CAEA (14 dígitos)
     * @param int $puntoVenta Punto de venta vinculado al CAEA
     * @return array{
     *     CAEA: string,
     *     FchProceso: string,
     *     PtoVta: int
     * }|array{errores: string[]}
     */
    public function consultarCAEASinMovimiento($caea, $puntoVenta) {
        // Reusar validación de parámetros del método informarCAEASinMovimiento
        $errores = CAEAValidator::validarCAEAyPtoVta($caea, $puntoVenta);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        $api_url = $this->getApiBaseUrl() . '/consultarCAEASinMovimiento';
        $postData = [
            'caea' => $caea,
            'puntoVenta' => $puntoVenta,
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
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['sinMovimiento'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API', 'HTTP code: ' . $httpcode, 'Raw response: ' . $response]];
    }

    /**
     * (FECAEARegInformativo) Informar comprobante con CAEA
     * 
     * @param array $datosComprobante Datos del comprobante según manual ARCA
     * @return array {
     *  Cuit: string
     *  PtoVta: int
     *  CbteTipo: int
     *  FchProceso: string
     *  CantReg: int
     *  Resultado: string
     *  Concepto: string
     *  DocTipo: int
     *  DocNro: string
     *  CbteDesde: int
     *  CbteHasta: int
     *  CbteFch: string
     *  Resultado_detalle: string
     *  CAEA: string
     *  Observaciones: string
     * } | array{errores: string[]}
     */
    public function informarComprobanteCAEA($datosComprobante) {
        // Validar datos del comprobante
        $errores = RegistrarCompCAEAValidator::validarRegistrarComprobanteCAEA($datosComprobante);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para registrar comprobante con CAEA
        $api_url = $this->getApiBaseUrl() . '/informarComprobanteCAEA';
        $postData = [
            'comprobante' => $datosComprobante,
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
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if (isset($data['Resultado']) && $data['Resultado'] === 'A') {
            return [
                'CAEA' => $data['CAEA'],
                'FchProceso' => $data['FchProceso'],
                'Resultado' => $data['Resultado']
            ];
            /*
            'Cuit' 
            'PtoVta' 
            'CbteTipo' 
            'FchProceso' 
            'CantReg' 
            'Resultado' 
            'Concepto' 
            'DocTipo' 
            'DocNro' 
            'CbteDesde' 
            'CbteHasta' 
            'CbteFch' 
            'Resultado_detalle' 
            'CAEA' 
            'Observaciones'
            */
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FECAEAConsultar) Consulta el CAEA para un período y orden determinados.
     *
     * @param string $periodo Período en formato AAAAMM.
     * @param int $orden Orden del CAEA. (1 o 2 según quincena del mes)
     * @return array {
     *  CAEA: string
     *  Periodo: string
     *  Orden: int
     *  FchVigDesde: string
     *  FchVigHasta: string
     *  FchTopeInf: string
     *  FchProceso: string
     *  Observaciones: string
     * } | array{errores: string[]}
     */
    public function consultarCAEA($periodo, $orden) {
        // Validar parametros
        $errores = CAEAValidator::validarSolicitarCAEA($periodo, $orden);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para consultar el CAEA (POST)
        $api_url = $this->getApiBaseUrl() . '/consultarCAEA';
        $postData = [
            'periodo' => $periodo,
            'orden' => $orden,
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['CAEA'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposCbte) Obtiene los tipos de comprobante habilitados.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  FchHasta: string,
     *  FchDesde: string
     * } | array{errores: string[]}
     */
    public function obtenerTiposComprobante() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de comprobante (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposComprobante';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposComprobante'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposConcepto) Obtiene los tipos de conceptos posibles para un comprobante.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  FchHasta: string,
     *  FchDesde: string
     * } | array{errores: string[]}
     */
    public function obtenerTiposConcepto() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de conceptos (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposConcepto';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposConcepto'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposDoc) Obtiene los tipos de documentos disponibles.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  FchHasta: string,
     *  FchDesde: string
     * } | array{errores: string[]}
     */
    public function obtenerTiposDocumento() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de documentos (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposDocumento';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' + $curlerr;
            $errorDetail[] = 'HTTP code: ' + $httpcode;
            $errorDetail[] = 'Raw response: ' + $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposDocumento'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposMonedas) Obtiene los tipos de monedas disponibles.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  FchHasta: string,
     *  FchDesde: string
     * } | array{errores: string[]}
     */
    public function obtenerTiposMoneda() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de monedas (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposMoneda';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposMoneda'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }
    
    /**
     * (FEParamGetCotizacion) Obtiene la cotización de una moneda para una fecha determinada.
     * 
     * @param string $monId Código de la moneda (ej: 'DOL', '002', etc)
     * @param string|null $fchCotiz Fecha de la cotización en formato AAAAMMDD. Si no se proporciona, se obtiene la cotización del día actual.
     * @return array {
     *  MonId: int,
     *  FchCotiz: string,
     *  MonCotiz: float
     * } | array{errores: string[]}
     */
    public function obtenerCotizacionMoneda($monId, $fchCotiz = null) {
        // Validar parametros
        $errores = SolicitudesWSFEValidator::validarCotizacionMoneda($monId, $fchCotiz);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener la cotización de la moneda (POST)
        $api_url = $this->getApiBaseUrl() . '/cotizacionMoneda';
        $postData = [
            'monId' => $monId,
            'production' => $this->production
        ];
        if ($fchCotiz !== null) {
            $postData['fchCotiz'] = $fchCotiz;
        }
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['cotizacionMoneda'])) {
            return $data;
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }        

    /**
     * (FEParamGetTiposTributos) Obtiene los tipos de tributos disponibles para un comprobante.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  FchHasta: string,
     *  FchDesde: string
     * } | array{errores: string[]}
     */
    public function obtenerTiposTributos() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de tributos (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposTributos';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposTributos'])) {
            return $data['tiposTributos'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposOpcional) Consulta los códigos y descripciones de los tipos de datos Opcionales
     * que se encuentran habilitados para ser usados en el WS.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  FchHasta: string,
     *  FchDesde: string
     * } | array{errores: string[]}
     */
    public function obtenerTiposOpcional() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de datos opcionales (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposOpcional';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposOpcional'])) {
            return $data['tiposOpcional'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetTiposPaises) Consulta los códigos y descripciones de los países
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     * } | array{errores: string[]}
     */
    public function obtenerTiposPaises() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de países (POST)
        $api_url = $this->getApiBaseUrl() . '/tiposPaises';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['tiposPaises'])) {
            return $data['tiposPaises'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetActividades) Consulta los códigos y descripciones de las actividades económicas del CUIT de la sesión.
     * 
     * @return array {
     *  Id: int,
     *  Desc: string,
     *  Orden: int
     * } | array{errores: string[]}
     */

    public function obtenerActividades() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener las actividades económicas (POST)
        $api_url = $this->getApiBaseUrl() . '/actividades';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['actividades'])) {
            return $data['actividades'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECompConsultar) Consulta los datos de un comprobante emitido por tipo, número y punto de venta.
     * 
     * @param int $cbteTipo Tipo de comprobante (ej: 1 para factura A, 6 para factura B, etc)
     * @param int $cbteNro Número de comprobante
     * @param int $ptoVta Punto de venta
     * @return array Datos del comprobante | array{errores: string[]}
     */
    public function consultarComprobante($cbteTipo, $cbteNro, $ptoVta) {
        // Validar parametros
        $errores = SolicitudesWSFEValidator::validarConsultarComprobante($cbteTipo, $cbteNro, $ptoVta);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para consultar el comprobante (POST)
        $api_url = $this->getApiBaseUrl() . '/consultarComprobante';
        $postData = [
            'cbteTipo' => $cbteTipo,
            'cbteNro' => $cbteNro,
            'ptoVta' => $ptoVta,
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['comprobante'])) {
            return $data['comprobante'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FEParamGetPtosVenta) Consulta los puntos de venta habilitados para el CUIT del emisor.
     * 
     * @return array [
     *  [   Nro: int,
     *      EmisionTipo: string,
     *      Bloqueado: string,
     *      FchBaja: string ], []
     * ] | array{errores: string[]}
     */
    public function obtenerPuntosVenta() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los puntos de venta (POST)
        $api_url = $this->getApiBaseUrl() . '/puntosVenta';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['ptosVenta'])) {
            return $data['ptosVenta'];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }

    /**
     * (FECompTotXRequest) Devuelve la cantitidad máxima de registros permitidos en un request a FECAESolicitar o FECAEARegInformativo.
     * 
     * @return array { RegXReq: int } | array{errores: string[]}
     */
    public function obtenerRegistrosPorRequest() {
        $auth_result = $this->obtenerTokenSign();
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener la cantidad máxima de registros por request (POST)
        $api_url = $this->getApiBaseUrl() . '/registrosPorRequest';
        $postData = [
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
            if ($curlerr) $errorDetail[] = 'cURL error: ' . $curlerr;
            $errorDetail[] = 'HTTP code: ' . $httpcode;
            $errorDetail[] = 'Raw response: ' . $response;
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API', ...$errorDetail]];
        }
        if ($httpcode === 200 && isset($data['RegXReq'])) {
            return ['RegXReq' => $data['RegXReq']];
        }
        $errorDetail = ['HTTP code: ' . $httpcode, 'Raw response: ' . $response];
        return ['errores' => ['Respuesta inesperada de la API', ...$errorDetail]];
    }
}
