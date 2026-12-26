<?php
define('DEBUG', TRUE);
define('RUTA_RAIZ', getenv("HOME"));
define('RUTA', '~/');
define('RAIZ_PROYECTO', __DIR__);

require_once(RAIZ_PROYECTO . "/funciones/soporte.php");
require_once(RAIZ_PROYECTO . "/funciones/bd.php");
require_once(RAIZ_PROYECTO . "/funciones/sistema_archivos.php");
require_once(RAIZ_PROYECTO . "/funciones/endpoints.php");
?>