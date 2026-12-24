<?php
declare(strict_types=1);

// Ocultamos con 404 si no es GET (no anunciamos existencia con un 405)
if($_SERVER['REQUEST_METHOD'] !== 'GET'):
	http_response_code(404);
	exit;
endif;

// Validamos entrada
$crudo = $_GET['e'] ?? '';
if(!is_string($crudo) || empty($crudo)):
	http_response_code(422);
	exit;
endif;

// Bloqueo de path transversal
$estilos = [];
foreach(explode(',', $crudo) as $e):
	if (preg_match('/^[A-Za-z0-9_-]+$/', $e) === 1):
		$estilos[] = $e;
	endif;
endforeach;
if(empty($estilos)):
	http_response_code(422);
	exit;
endif;

// Encabezados
header('Content-Type: text/css; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');

// Imprimir contenido
foreach($estilos as $e):
	$archivo = __DIR__ . DIRECTORY_SEPARATOR . $e . '.css';
	if(is_file($archivo) && is_readable($archivo)):
		echo "/* ==== {$e}.css ==== */\n";
		readfile($archivo);
		echo "\n";
	endif;
endforeach;
