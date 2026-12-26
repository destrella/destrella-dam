<?php
declare(strict_types=1);

if($_SERVER['REQUEST_METHOD'] !== 'GET'):
	http_response_code(404);
	exit;
endif;

// Validamos entrada
$clave = $_GET['p'] ?? '';
$orden = $_GET['o'] ?? 'asc';
$columna = $_GET['c'] ?? '';

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'incluir.php';

emitirRespuestaJson(construirRespuestaClaves($clave, $orden, $columna));
?>