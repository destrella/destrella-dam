<?php
declare(strict_types=1);

if($_SERVER['REQUEST_METHOD'] !== 'GET'):
	http_response_code(404);
	exit;
endif;

// Validamos entrada
$ruta = $_GET['r'] ?? '';

if(!is_string($ruta) || empty($ruta)):
	http_response_code(422);
	exit;
endif;

$recrear = false;
if(array_key_exists('recrear', $_GET)):
	$recrear = true;
endif;

$tipo = $_GET['tipo'] ?? '';
$tiposSoportados = ['image', 'video', 'audio'];
if(!in_array($tipo, $tiposSoportados)):
	http_response_code(422);
	exit;
endif;

require_once dirname(__DIR__, 2) . '/funciones/soporte.php';
require_once dirname(__DIR__, 2) . '/funciones/sistema_archivos.php';
require_once dirname(__DIR__, 2) . '/funciones/endpoints.php';

emitirRespuestaJson(construirRespuestaMiniatura($ruta, $tipo, $recrear));
?>