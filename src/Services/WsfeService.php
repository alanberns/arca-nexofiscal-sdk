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
        parent::__construct($cuit, $certArca, $keyArca, $production, $ApiToken);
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
        $api_url = $this->getApiBaseUrl() . '/dummy?production=' . ($this->production ? '1' : '0');
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200){
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FECompUltimoAutorizado) Obtiene el último número de comprobante autorizado para un punto de venta y tipo de comprobante.
     *
     * @param int $puntoVenta Punto de venta
     * @param int $tipoComprobante Tipo de comprobante (ej: 1=Factura A, 6=Factura B, etc)
     * @return mixed Último número de comprobante o array con 'errores'
     */
    public function obtenerUltimoComprobante($puntoVenta, $tipoComprobante) {
        // Validar parámetros
        $errores = SolicitudesWSFEValidator::validarSolUltComprobante($puntoVenta, $tipoComprobante);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }
        
        // 1. Obtener token/sign
        $auth_result = $this->obtenerTokenSign('wsfe');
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
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if (isset($data['cbteNro'])) {
            return $data['cbteNro'];
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FECAESolicitar) Solicita un CAE para un comprobante.
     * 
     * @param array $datosComprobante Datos del comprobante según manual ARCA
     * @return mixed Resultado de la solicitud o array con 'errores'
     */
    public function solicitarCAE($datosComprobante) {
        // Validar datos del comprobante
        $errores = SolicitarCAEValidator::validarComprobante($datosComprobante);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign('wsfe');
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
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if (isset($data['CAE'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FEParamGetTiposIva) Obtiene los tipos de IVA disponibles.
     * 
     * @return mixed Tipos de IVA o array con 'errores'
     */
    public function obtenerTiposIVA() {
        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de IVA (GET)
        $api_url = $this->getApiBaseUrl() . '/tiposIVA?production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if (is_array($data) && !isset($data['errores']) && $httpcode === 200) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FEParamGetCondicionIvaReceptor) Obtiene la condición de IVA del receptor según el comprobante.
     * 
     * @param mixed $claseCmp Clase de comprobante (opcional). Ej 'A'.
     * @return mixed Condición de IVA o array con 'errores'
     */
    public function obtenerCondicionIvaReceptor($claseCmp = null) {
        // Validar claseCmp
        $errores = SolicitudesWSFEValidator::validarCmpClase($claseCmp);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener la condición de IVA del receptor (GET)
        $api_url = $this->getApiBaseUrl() . '/condicionIVAReceptor?production=' . ($this->production ? '1' : '0');
        if ($claseCmp !== null) {
            $api_url .= '&claseCmp=' . urlencode($claseCmp);
        }
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FECAEASolicitar) Obtiene el CAEA vigente para un período determinado.
     * 
     * @param string $periodo Período en formato AAAAMM.
     * @param int $orden Orden del CAEA. (1 o 2 según quincena del mes)
     * @return mixed CAEA o array con 'errores'
     */
    public function obtenerCAEA($periodo, $orden) {
        // Validar parametros 
        $errores = CAEAValidator::validarSolicitarCAEA($periodo, $orden);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener el CAEA vigente para el período (GET)
        $api_url = $this->getApiBaseUrl() . '/solicitarCAEA?periodo=' . urlencode($periodo) . '&orden=' . urlencode($orden) . '&production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['CAEA'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FECAEASinMovimientoInformar) Informa a ARCA que un CAEA otorgado no tuvo movimientos para un punto de venta determinado.
     * 
     * @param string $caea Numero de CAEA (14 dígitos)
     * @param int $puntoVenta Punto de venta para el cual se informa la falta
     * @return mixed Resultado de la solicitud o array con 'errores'
     */
    public function informarSinMovimientoCAEA($caea, $puntoVenta) {
        // Validar parametros 
        $errores = CAEAValidator::validarInformarSinMovimientoCAEA($caea, $puntoVenta);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para informar que un CAEA no tuvo movimientos (POST)
        $api_url = $this->getApiBaseUrl() . '/caeaSinMovimiento';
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
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200) {
            return [
                'CAEA' => $data['CAEA'],
                'FchProceso' => $data['FchProceso'],
                'Resultado' => $data['Resultado'],
                'PtoVta' => $data['PtoVta']
            ];
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FECAEARegInformativo) Registrar comrpobante con CAEA
     * 
     * @param array $datosComprobante Datos del comprobante según manual ARCA
     * @return mixed Resultado de la solicitud o array con 'errores'
     */
    public function registrarComprobanteCAEA($datosComprobante) {
        // Validar datos del comprobante
        $errores = RegistrarCompCAEAValidator::validarRegistrarComprobanteCAEA($datosComprobante);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para registrar comprobante con CAEA
        $api_url = $this->getApiBaseUrl() . '/registrarComprobanteCAEA';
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
     * @return mixed CAEA o array con 'errores'
     */
    public function consultarCAEA($periodo, $orden) {
        // Validar parametros
        $errores = CAEAValidator::validarSolicitarCAEA($periodo, $orden);
        if (!empty($errores)) {
            return ['errores' => $errores];
        }

        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para consultar el CAEA (GET)
        $api_url = $this->getApiBaseUrl() . '/consultarCAEA?periodo=' . urlencode($periodo) . '&orden=' . urlencode($orden) . '&production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['CAEA'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FEParamGetTiposCbte) Obtiene los tipos de comprobante habilitados.
     * 
     * @return mixed Tipos de comprobante o array con 'errores'
     */
    public function obtenerTiposComprobante() {
        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de comprobante (GET)
        $api_url = $this->getApiBaseUrl() . '/tiposComprobante?production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['tiposComprobante'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FEParamGetTiposConcepto) Obtiene los tipos de conceptos posibles para un comprobante.
     * 
     * @return mixed Tipos de conceptos o array con 'errores'
     */
    public function obtenerTiposConcepto() {
        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de conceptos (GET)
        $api_url = $this->getApiBaseUrl() . '/tiposConcepto?production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['tiposConcepto'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FEParamGetTiposDoc) Obtiene los tipos de documentos disponibles.
     * 
     * @return mixed Tipos de documentos o array con 'errores'
     */
    public function obtenerTiposDocumento() {
        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de documentos (GET)
        $api_url = $this->getApiBaseUrl() . '/tiposDocumento?production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['tiposDocumento'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }

    /**
     * (FEParamGetTiposMonedas) Obtiene los tipos de monedas disponibles.
     * 
     * @return mixed Tipos de monedas o array con 'errores'
     */
    public function obtenerTiposMoneda() {
        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }
        $auth = $auth_result['auth'];
        // Llamar a la API para obtener los tipos de monedas (GET)
        $api_url = $this->getApiBaseUrl() . '/tiposMoneda?production=' . ($this->production ? '1' : '0');
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['tiposMoneda'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }
    
    /**
     * (FEParamGetCotizacion) Obtiene la cotización de una moneda para una fecha determinada.
     * 
     * @param string $monId Código de la moneda (ej: 'DOL', '002', etc)
     * @param string|null $fchCotiz Fecha de la cotización en formato AAAAMMDD. Si no se proporciona, se obtiene la cotización del día actual.
     * @return mixed Cotización o array con 'errores'
     */
    public function obtenerCotizacionMoneda($monId, $fchCotiz = null) {
        // Validar parametros
        $errores = SolicitudesWSFEValidator::validarCotizacionMoneda($monId, $fchCotiz);
        if (!empty($errores)) {
            return ['errores' => $errores];
        } 

        $auth_result = $this->obtenerTokenSign('wsfe');
        if (isset($auth_result['errores']) && !empty($auth_result['errores'])) {
            return [ 'errores' => $auth_result['errores'] ];
        }

        $auth = $auth_result['auth'];
        // Llamar a la API para obtener la cotización de la moneda (GET)
        $api_url = $this->getApiBaseUrl() . '/cotizacionMoneda?monId=' . urlencode($monId) . '&production=' . ($this->production ? '1' : '0');
        if ($fchCotiz !== null) {
            $api_url .= '&fchCotiz=' . urlencode($fchCotiz);
        }
        $auth_b64 = base64_encode(json_encode($auth));
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        $headers = [
            'Authorization: Bearer ' . $auth_b64
        ];
        if ($this->ApiToken) {
            $headers[] = 'ApiToken: ' . $this->ApiToken;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($response, true);
        if ($httpcode !== 200) {
            return is_array($data) ? $data : ['errores' => ['Error al conectar con la API']];
        }
        if ($httpcode === 200 && isset($data['cotizacionMoneda'])) {
            return $data;
        }
        return ['errores' => ['Respuesta inesperada de la API']];
    }        
}