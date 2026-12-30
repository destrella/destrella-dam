<?php
date_default_timezone_set('America/Merida');
define('DEBUG', TRUE);
define('RUTA_RAIZ', getenv("HOME"));
define('RAIZ_PROYECTO', __DIR__);
define('DIR_FUNCIONES', RAIZ_PROYECTO . DIRECTORY_SEPARATOR . 'funciones');
define('DIR_DATOS', RAIZ_PROYECTO . DIRECTORY_SEPARATOR . 'datos');
define("CACHE_DIR", RAIZ_PROYECTO . DIRECTORY_SEPARATOR . '.cache');
define("CACHE_MINIS", RAIZ_PROYECTO . DIRECTORY_SEPARATOR . '.minis');
define('TIEMPO_INICIO', microtime(true));

set_error_handler(function ($severidad, $mensaje, $archivo, $linea) {
	throw new \ErrorException($mensaje, 0, $severidad, $archivo, $linea);
});

require_once(DIR_FUNCIONES . DIRECTORY_SEPARATOR . "soporte.php");
require_once(DIR_FUNCIONES . DIRECTORY_SEPARATOR . "bd.php");
require_once(DIR_FUNCIONES . DIRECTORY_SEPARATOR . "sistema_archivos.php");
require_once(DIR_FUNCIONES . DIRECTORY_SEPARATOR . "endpoints.php");
?>