# Integración ARCA

### Estructura principal
- **src/ArcaService.php**: Clase base abstracta. Centraliza credenciales, ambiente y utilidades comunes (login, token/sign, etc). Documentada y preparada para herencia.
- **src/services/**: Cada servicio ARCA (ej: WSFE, PadronA5) tiene su propia clase, que hereda de ArcaService. Ejemplo: `WsfeService`.
- **src/validators/**: Para validaciones previas a la comunicación con ARCA, evitando errores y rechazos.

## Principios aplicados
- **Herencia y encapsulamiento**: Cada servicio es una subclase, con métodos públicos claros y lógica interna protegida.
- **Documentación**: Todas las clases y métodos principales cuentan con PHPDoc para facilitar el uso y la integración.
- **Escalabilidad**: Es sencillo agregar nuevos servicios ARCA o validadores siguiendo el mismo patrón.


## Organización de archivos y flujo de funciones

- **ArcaService**: Clase base abstracta. Contiene las credenciales y ambiente, y el método protegido `obtenerTokenSign`. Este método es llamado por cada servicio hijo para obtener el token/sign específico de ambiente y servicio. Si no hay token/sign vigente en cache, se comunica automáticamente con la API para obtener uno nuevo.

- **Clases de servicio (ejemplo: WsfeService)**: Heredan de ArcaService. Cada clase expone métodos públicos para acceder a los distintos endpoints del servicio ARCA correspondiente (por ejemplo, solicitarCAE, obtenerUltimoComprobante, etc).
    - Cada método público:
        - Llama a `obtenerTokenSign` para autenticarse (este método gestiona el cache y la comunicación con la API).
        - Puede realizar validaciones previas sobre los datos.
        - Llama a la API para realizar la operación solicitada (por ejemplo, obtener último comprobante, solicitar CAE, etc).
    - Toda la comunicación con ARCA se realiza a través de la API.

Este diseño separa claramente responsabilidades, centraliza la autenticación y la comunicación con ARCA en la API, y hace que el código sea fácil de mantener, auditar y extender.

## Ejemplo de uso
```php
use NexoFiscal\ArcaNexoFiscalSdk\Services\WsfeService;

$wsfe = new WsfeService($cuit, $cert, $key, false, $apiToken); // homologación
$last_voucher = $wsfe->obtenerUltimoComprobante($punto_de_venta, $tipo_comprobante);
```

```php
use NexoFiscal\ArcaNexoFiscalSdk\Services\PadronA13Service;

$padronA13 = new PadronA13Service($cuit, $cert, $key, false, $apiToken); // homologación
$cuitObtenido = $padronA13->consultarCuitPorDni($documento);
```

```php
use NexoFiscal\ArcaNexoFiscalSdk\Services\ConstanciaInscripcionService;

$constInscripcion = new ConstanciaInscripcionService($cuit, $cert, $key, false, $apiToken); // homologación
$infoCuit = $constInscripcion->obtenerUltimoComprobante($cuitConsulta);
```

Capturar errores:
```php
$respuesta = $wsfe->obtenerUltimoComprobante($punto_de_venta, $tipo_comprobante);

if isset($respuesta['errores']) { $errores = $respuesta['errores']}
```
---
