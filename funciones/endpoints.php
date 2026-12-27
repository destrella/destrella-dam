<?php
function emitirRespuestaJson(array $respuesta): never
{
	// Buffer: cualquier salida parásita (notice, varDump olvidado) se descarta
	ob_start();

	header('Content-Type: application/json; charset=utf-8');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: no-store');

	// Opcional si el endpoint se consume desde otro origen:
	// header('Access-Control-Allow-Origin: ' . ORIGEN_PERMITIDO);

	http_response_code($respuesta['status']);

	ob_end_clean();
	echo $respuesta['body'];
	exit;
}
function construirRespuestaError(Throwable $e): array {
	// Usamos el código de la excepción como status HTTP si es válido
	$status = ($e->getCode() >= 400 && $e->getCode() <= 599)
		? $e->getCode()
		: 500;

	$payload = [
		'contenido' => [],              // mismo tipo que en éxito: array
		'error'     => $e->getMessage(),
	];

	// Pistas útiles solo en desarrollo
	if (defined('DEBUG') && DEBUG) {
		$payload['detalle'] = [
			'clase'   => $e::class,
			'archivo' => $e->getFile(),
			'linea'   => $e->getLine(),
		];
	}

	$body = json_encode(
		$payload,
		JSON_UNESCAPED_UNICODE
		| JSON_UNESCAPED_SLASHES
		| JSON_INVALID_UTF8_SUBSTITUTE   // nunca falla por bytes inválidos
	);

	// Red de seguridad: si json_encode devolviera false
	if ($body === false) {
		$body = '{"contenido":[],"error":"Error interno al serializar la respuesta"}';
	}

	return ['status' => $status, 'body' => $body];
}
function construirRespuestaContenido(
	string $ruta = RUTA,
	bool $incluirArchivos = true,
	bool $incluirDirectorios = true,
	bool $incluirOcultos = false,
	string $ordenar = 'nombreArchivo',
	bool $ascendente = true
): array
{
	try {
		return [
			'status' => 200,
			'body'   => obtenerContenido($ruta, $incluirArchivos, $incluirDirectorios, $incluirOcultos, $ordenar, $ascendente),
		];
	} catch (Throwable $e) {
		return construirRespuestaError($e);
	}
}

function construirRespuestaMiniatura(
	string $ruta,
	string $tipo = 'image',
	bool $recrear = TRUE,
	string $cacheDir = CACHE_MINIS,
): array {
	try {
		return [
			'status' => 200,
			'body' => obtenerVistaPrevia($ruta, $tipo, $recrear, $cacheDir),
		];
	} catch (Throwable $e) {
		return construirRespuestaError($e);
	}
}

function construirRespuestaMetadatos(
	string $ruta
): array {
	try {
		return [
			'status' => 200,
			'body' => obtenerMetadatos($ruta),
		];
	} catch (Throwable $e) {
		return construirRespuestaError($e);
	}
}
function construirRespuestaOrganizar(
	string $ruta,
	string $movimiento,
	string $destino = ''
): array {
	try {
		switch($movimiento):
			case 'borrar':
				switch(PHP_OS):
					case 'Darwin':
						$body = borrarArchivoMacOS($ruta);
						break;
					case 'Linux':
						$body = borrarArchivoLinux($ruta);
						break;
					default:
						$body = eliminarArchivo($ruta);
				endswitch;
				break;
			case 'mover':
				$body = moverArchivo($ruta, $destino);
				break;
			case 'archivar':
				$body = archivarMedia($ruta);
				break;
			case 'renombrar':
				$body = renombrarArchivo($ruta, $destino);
				break;
			case 'abrir':
				switch(PHP_OS):
					case 'Darwin':
						$body = mostrarEnFinder($ruta);
						break;
					default:
						throw new RuntimeException("Acción no implementada.", 422);
				endswitch;
				break;
			case 'guardar-frame':
				$body = guardarFrame($ruta, $destino);
				break;
			default:
				throw new RuntimeException("Acción desconocida.", 422);
		endswitch;
		return ['status' => 200, 'body' => $body];
	} catch (Throwable $e) {
		return construirRespuestaError($e);
	}
}
function construirRespuestaClaves(string $clave, string $orden, string $columna): array {
	try {
		if(empty($clave)):
			$body = listarClaves($columna, $orden);
		else:
			$body = listarArchivosConClave($clave, $orden);
		endif;
		return ['status' => 200, 'body' => $body];
	} catch (Throwable $e) {
		return construirRespuestaError($e);
	}
}
?>