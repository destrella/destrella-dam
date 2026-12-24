<?php
declare(strict_types=1);

if($_SERVER['REQUEST_METHOD'] !== 'GET'):
	http_response_code(404);
	exit;
endif;

define('RUTA_RAIZ', getenv("HOME"));

// Valores por defecto
$ruta = RUTA_RAIZ;
$incluirArchivos = TRUE;
$incluirDirectorios = TRUE;
$incluirOcultos = FALSE;
$ordenar = 'nombreArchivo';
$ascendente = TRUE;

if (isset($_GET['ruta']) && !empty($_GET['ruta'])) $ruta = $_GET['ruta'];
if (isset($_GET['arc']) && $_GET['arc'] != '1') $incluirArchivos = FALSE;
if (isset($_GET['dir']) && $_GET['dir'] != '1') $incluirDirectorios = FALSE;
if (isset($_GET['inv']) && $_GET['inv'] != '1') $incluirOcultos = FALSE;
if (isset($_GET['orden']) && !empty($_GET['orden'])) $ordenar = $_GET['orden'];
if (isset($_GET['asc']) && $_GET['asc'] != '1') $ascendente = FALSE;


require_once dirname(__DIR__, 2) . '/funciones/soporte.php';
require_once dirname(__DIR__, 2) . '/funciones/sistema_archivos.php';
require_once dirname(__DIR__, 2) . '/funciones/endpoints.php';


emitirRespuestaJson(
	construirRespuestaContenido($ruta, $incluirArchivos, $incluirDirectorios, $incluirOcultos, $ordenar, $ascendente)
);
?>