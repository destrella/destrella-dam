<?php
declare(strict_types=1);

if($_SERVER['REQUEST_METHOD'] !== 'POST'):
	http_response_code(404);
	exit;
endif;

// Validamos entrada
$ruta = $_POST['r'] ?? '';
$movimiento = $_POST['q'] ?? '';
$destino = $_POST['d'] ?? '';

if(!is_string($ruta) || empty($ruta)):
	http_response_code(422);
	exit;
endif;

require_once dirname(__DIR__, 2) . '/funciones/soporte.php';
require_once dirname(__DIR__, 2) . '/funciones/sistema_archivos.php';
require_once dirname(__DIR__, 2) . '/funciones/endpoints.php';

emitirRespuestaJson(construirRespuestaOrganizar($ruta, $movimiento, $destino));
?>