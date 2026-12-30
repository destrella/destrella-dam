<?php

/**
 * Prepara un comando para su ejecución en shell escapando cada argumento.
 *
 * @param array $argumentos Argumentos del comando.
 *
 * @return string Resultado en forma de cadena.
 */
function comandoSeguro(array $argumentos): string
{
	$argumentos = array_map(
		static fn($argumento) => escapeshellarg((string) $argumento),
		$argumentos
	);

	return implode(' ', $argumentos);
}

/**
 * Convierte una imagen al formato WebP usando el comando cwebp.
 *
 * @param string $ruta Ruta del archivo.
 * @param string $nuevaRuta Ruta del archivo resultante.
 * @param array $dimensiones Dimensiones deseadas [ancho, alto]; vacío para conservarlas. Por defecto: [].
 * @param bool $sobreescribir Si se debe reemplazar el archivo existente. Por defecto: false.
 *
 * @return string Resultado en forma de cadena.
 */
function convertirImgConCwebp(string $ruta, string $nuevaRuta, array $dimensiones = [], bool $sobreescribir = false): string {
	$vdt = 'soporte.php convertirImgConCwebp() ';//varDump Titulo
	$tmp =false;
	$cwebp = rutaEjecutable('cwebp');
	if($cwebp === null):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'cwebp no encontrado.'
		]);
	endif;

	if(!is_file($ruta) || !is_readable($ruta)):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'No se pudo leer el archivo.',
		]);
	endif;

	// Si ya existe, y no se sobreescribe, devuelve el existente con una nota
	if(file_exists($nuevaRuta)):
		if(!$sobreescribir):
			return jsonUnescaped([
				'datos' => $nuevaRuta,
				'info' => 'Archivo existente devuelto.'
			]);
		elseif(!is_writable($nuevaRuta)):
			return jsonUnescaped([
				'datos' => $nuevaRuta,
				'error' => 'No se pudo reemplazar el archivo existente.',
			]);
		else:
			// Intenta respaldar el archivo existente por si falla mas adelante
			$tmp = pathinfo($nuevaRuta);
			$tmp = $tmp['dirname'].DIRECTORY_SEPARATOR.$tmp['filename'].'-tmp.'. ($tmp['extension'] ?? '');
			$tmp = rtrim($tmp, '.');;
			if(!rename($nuevaRuta, $tmp)):
				$tmp = false;
			endif;
			if(is_file($nuevaRuta)):
				unlink($nuevaRuta);
			endif;
		endif;
	endif;

	$comando = "{$cwebp} -quiet -q 88 ";
	if(!empty($dimensiones)
	&& (array_key_exists(0, $dimensiones) && is_numeric($dimensiones[0]))
	&& (array_key_exists(1, $dimensiones) && is_numeric($dimensiones[1]))):
		$comando .= "-resize {$dimensiones[0]} {$dimensiones[1]} ";
	endif;
	$comando .= escapeshellarg($ruta) . ' -o ' . escapeshellarg($nuevaRuta);
	// varDump($comando, $vdt.'$comando');

	$salida = [];
	$codigo = 1;
	exec($comando . ' 2>&1', $salida, $codigo);

	if ($codigo !== 0):
		if(is_file($nuevaRuta)):
			unlink($nuevaRuta);
		endif;
		if ($tmp && is_file($tmp)):
			rename($tmp, $nuevaRuta);
		endif;
		return jsonUnescaped([
			'datos' => null,
			'error' => implode("\n", $salida),
		]);
	elseif(!is_file($nuevaRuta) || filesize($nuevaRuta) <= 0):
		if ($tmp):
			rename($tmp, $nuevaRuta);
		endif;
		return jsonUnescaped([
			'datos' => null,
			'error' => 'No se pudo convertir el archivo.',
		]);
	endif;

	// Borra la copia temporal si existe
	if ($tmp && is_file($tmp)):
		unlink($tmp);
	endif;
	return jsonUnescaped(['datos'=>$nuevaRuta]);
}

/**
 * Convierte una imagen a un formato específico utilizando la biblioteca GD.
 *
 * @param string $ruta Ruta del archivo.
 * @param string $nuevaRuta Ruta del archivo resultante.
 * @param array $dimensiones Dimensiones deseadas [ancho, alto]; vacío para conservarlas. Por defecto: [].
 * @param string $formato Formato de destino. Por defecto: 'avif'.
 * @param bool $sobreescribir Si se debe reemplazar el archivo existente. Por defecto: false.
 *
 * @return string Resultado en forma de cadena.
 */
function convertirImgConGd(string $ruta, string $nuevaRuta, array $dimensiones = [], string $formato = 'avif', bool $sobreescribir = false): string {
	$vdt = basename(__FILE__).' convertirImgConGd() [';//varDump Titulo
	$tmp =false;
	$advertencia = [];

	// Cpmprueba que el formato solicitado esté soportado por gd
	$constante = 'IMG_' . strtoupper($formato);
	//varDump($constante, $vdt.__LINE__.' $constante');
	if(!defined($constante) || !constant($constante)):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'Formato no soportado por GD.',
		]);
	endif;

	// Verifica que el archivo de origen exista y sea legible
	if(!is_file($ruta) || !is_readable($ruta)):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'No se pudo leer el archivo.',
		]);
	endif;

	// Si ya existe, y no se sobreescribe, devuelve el existente con una nota
	if(file_exists($nuevaRuta)):
		if(!$sobreescribir):
			return jsonUnescaped([
				'datos' => $nuevaRuta,
				'info' => 'Archivo existente devuelto.'
			]);
		elseif(!is_writable($nuevaRuta)):
			return jsonUnescaped([
				'datos' => $nuevaRuta,
				'error' => 'No se pudo reemplazar el archivo existente.',
			]);
		else:
			// Intenta respaldar el archivo existente por si falla mas adelante
			$tmp = pathinfo($nuevaRuta);
			$tmp = $tmp['dirname'].DIRECTORY_SEPARATOR.$tmp['filename'].'-tmp.'. ($tmp['extension'] ?? '');
			$tmp = rtrim($tmp, '.');;
			if(!rename($nuevaRuta, $tmp)):
				$tmp = false;
			endif;
			if(is_file($nuevaRuta) && is_writable($nuevaRuta)):
				unlink($nuevaRuta);
			endif;
		endif;
	endif;

	// Establece el formato en minúsculas
	$formato = strtolower($formato);

	// Carga la imagen
	$img = file_get_contents($ruta);
	if($img === false):
		throw new RuntimeException("Error al obtener el archivo {$ruta}", 404);
	endif;
	$img = imagecreatefromstring($img);
	if(!$img):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'No se pudo crear el archivo.',
		]);
	endif;

	// Escala la imagen si hay dimensiones
	$imgEscalada = false;
	if(isset($dimensiones[0]) && !empty((int)$dimensiones[0])):
		$imgEscalada = imagescale($img, (int)$dimensiones[0], -1);
	endif;
	if($imgEscalada):
		$img = $imgEscalada;
		unset($imgEscalada);
	else:
		$advertencia[] = 'No se pudo escalar el archivo.';
	endif;

	// Conserva rotación exif si existe
	try {
		$exif = exif_read_data($ruta);
	} catch (Throwable $e) {
		$exif = null;
	}
	//varDump($exif['Orientation'], $vdt.__LINE__.'] $exif[Orientation]');
	if($exif && isset($exif['Orientation'])):
		$o = $exif['Orientation'];
		$img_rotada = false;
		if (in_array($o, [6, 5])):
			$img_rotada = imagerotate($img, 270, 0);
		elseif (in_array($o, [3, 4])):
			$img_rotada = imagerotate($img, 180, 0);
		elseif (in_array($o, [8, 7])):
			$img_rotada = imagerotate($img, 90, 0);
		endif;
		if($img_rotada):
			$img = $img_rotada;
		endif;
		if (in_array($o, [2, 4, 5, 7])):
			imageflip($img, IMG_FLIP_HORIZONTAL);
		endif;
	endif;

	// Guarda la imagen en el formato solicitado
	$error = false;
	if($formato == 'avif'):
		if(!imageavif($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
		//varDump(file_exists($nuevaRuta), $vdt.__LINE__.'] file_exists($nuevaRuta)');
	elseif($formato == 'webp'):
		if(!imagewebp($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
	elseif($formato == 'jpg' || $formato == 'jpeg'):
		if(!imagejpeg($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
	elseif($formato == 'png'):
		if(!imagepng($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
	elseif($formato == 'gif'):
		if(!imagegif($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
	elseif($formato == 'bmp'):
		if(!imagebmp($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
	elseif($formato == 'wbmp'):
		if(!imagewbmp($img, $nuevaRuta) || !file_exists($nuevaRuta)):
			$error = true;
		endif;
	endif;

	// Borra la copia temporal si existe
	if ($tmp && is_file($tmp)):
		unlink($tmp);
	endif;

	if($error):
		return jsonUnescaped(['datos'=>null, 'error'=>'No se pudo convertir.']);
	endif;

	$respuesta = ['datos' => $nuevaRuta];
	if(!empty($advertencia)):
		$respuesta['advertencia'] = implode("\n", $advertencia);
	endif;
	return jsonUnescaped($respuesta);
}

/**
 * Convierte una imagen utilizando la herramienta sips de macOS.
 *
 * @param string $ruta Ruta del archivo.
 * @param string $nuevaRuta Ruta del archivo resultante.
 * @param array $dimensiones Dimensiones deseadas [ancho, alto]; vacío para conservarlas. Por defecto: [].
 * @param string $formato Formato de destino. Por defecto: 'png'.
 * @param bool $sobreescribir Si se debe reemplazar el archivo existente. Por defecto: false.
 *
 * @return string Resultado en forma de cadena.
 */
function convertirImgConSips(string $ruta, string $nuevaRuta, array $dimensiones = [], string $formato = 'png', bool $sobreescribir = false): string {
	$vdt = 'soporte.php convertirImgConSips() ';//varDump Titulo
	$tmp =false;
	$sips = rutaEjecutable('sips');
	if($sips === null):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'sips no encontrado.'
		]);
	endif;

	if(!is_file($ruta) || !is_readable($ruta)):
		return jsonUnescaped([
			'datos' => null,
			'error' => 'No se pudo leer el archivo.',
		]);
	endif;

	// Si ya existe, y no se sobreescribe, devuelve el existente con una nota
	if(file_exists($nuevaRuta)):
		if(!$sobreescribir):
			return jsonUnescaped([
				'datos' => $nuevaRuta,
				'info' => 'Archivo existente devuelto.'
			]);
		elseif(!is_writable($nuevaRuta)):
			return jsonUnescaped([
				'datos' => $nuevaRuta,
				'error' => 'No se pudo reemplazar el archivo existente.',
			]);
		else:
			// Intenta respaldar el archivo existente por si falla mas adelante
			$tmp = pathinfo($nuevaRuta);
			$tmp = $tmp['dirname'].DIRECTORY_SEPARATOR.$tmp['filename'].'-tmp.'. ($tmp['extension'] ?? '');
			$tmp = rtrim($tmp, '.');;
			if(!rename($nuevaRuta, $tmp)):
				$tmp = false;
			endif;
			if(is_file($nuevaRuta)):
				unlink($nuevaRuta);
			endif;
		endif;
	endif;

	$comando = $sips.' --setProperty format '.$formato.' '.escapeshellarg($ruta);

	if(!empty($dimensiones)
	&& (array_key_exists(0, $dimensiones) && is_numeric($dimensiones[0]))
	&& (array_key_exists(1, $dimensiones) && is_numeric($dimensiones[1]))):
		$comando .= ' --resampleHeightWidth '.$dimensiones[1].' '.$dimensiones[0];
	endif;
	$comando .= ' --out '.escapeshellarg($nuevaRuta);
	//varDump($comando, $vdt.__LINE__.' $comando');

	$salida = [];
	$codigo = 1;
	exec($comando . ' 2>&1', $salida, $codigo);
	//varDump($salida, $vdt.__LINE__.' $salida');
	if ($codigo !== 0):
		if(is_file($nuevaRuta)):
			unlink($nuevaRuta);
		endif;
		if ($tmp && is_file($tmp)):
			rename($tmp, $nuevaRuta);
		endif;
		return jsonUnescaped([
			'datos' => null,
			'error' => implode("\n", $salida),
		]);
	elseif(!is_file($nuevaRuta) || filesize($nuevaRuta) <= 0):
		if ($tmp && is_file($tmp)):
			rename($tmp, $nuevaRuta);
		endif;
		return jsonUnescaped([
			'datos' => null,
			'error' => 'No se pudo convertir el archivo.',
		]);
	endif;

	// Borra la copia temporal si existe
	if ($tmp && is_file($tmp)):
		unlink($tmp);
	endif;
	return jsonUnescaped(['datos'=>$nuevaRuta]);
}

/**
 * Crea un hash a partir de una ruta y, opcionalmente, de su tiempo de modificación.
 *
 * @param string $ruta Ruta del archivo.
 * @param bool $tiempo Si se incluye el tiempo de modificación en el hash. Por defecto: true.
 * @param string $algo Algoritmo de hash. Por defecto: 'xxh128'.
 *
 * @return string Resultado en forma de cadena.
 * @throws RuntimeException Si se produce un error durante la operación.
 */
function crearHash(string $ruta, bool $tiempo = true, string $algo = 'xxh128'): string {
	if(!in_array($algo, hash_algos())):
		$algo = 'xxh128';
	endif;
	$hash = hash($algo, $ruta, false);
	if($tiempo):
		$prefijo = RUTA_RAIZ . DIRECTORY_SEPARATOR;
		$rutaReal = str_starts_with($ruta, $prefijo)
			? $ruta
			: $prefijo . ltrim($ruta, DIRECTORY_SEPARATOR);
		$mtime = filemtime($rutaReal);
		if($mtime === false):
			throw new RuntimeException("crearHash(): no se pudo leer mtime de " . rutaLimpia($rutaReal), 404);
		endif;
		$hash .= '-' . $mtime;
	endif;
	return $hash;
}

/**
 * Genera un nombre de archivo consecutivo que no colisione con uno existente.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return string Resultado en forma de cadena.
 * @throws \Exception Si se produce un error durante la operación.
 */
function crearNombreConsecutivo (string $ruta): string {
	$archivos = glob($ruta . '(*)');
	if ($archivos === false || empty($archivos)):
		throw new \Exception("No se encontraron archivos en la ruta: " . $ruta);
	endif;

	$max = 0;
	foreach ($archivos as $archivo):
		preg_match('/\((\d+)\)/', $archivo, $coincidencias);
		if (isset($coincidencias[1]) && $coincidencias[1] > $max):
			$max = $coincidencias[1];
		endif;
	endforeach;

	return $ruta . '(' . ($max + 1) . ')';
}

/**
 * Detecta una red social mencionada en un texto.
 *
 * @param string $texto Texto de entrada.
 *
 * @return string Resultado en forma de cadena.
 */
function detectarRedSocialEnTexto(string $texto): string
{	$vdt = basename(__FILE__).' detectarRedSocialEnTexto() ';
	if (empty($texto)):
		return '';
	endif;

	$texto = mb_strtolower($texto, 'UTF-8');
	$archivoRedes = DIR_DATOS . DIRECTORY_SEPARATOR . "origenes.json";
	if(is_file($archivoRedes)):
		$redes = file_get_contents($archivoRedes);
		$redes = json_decode($redes, true);
	else:
		$redes = ["Instagram"=>["instagram.", "cdninstagram.com"]];
		file_put_contents($archivoRedes, jsonUnescaped($redes));
	endif;

	foreach ($redes as $red => $patrones):
		foreach ($patrones as $patron):
			if (str_contains($texto, $patron)):
				return $red;
			endif;
		endforeach;
	endforeach;

	return '';
}

/**
 * Calcula las dimensiones proporcionales de una miniatura.
 *
 * @param int $ancho Ancho original.
 * @param int $alto Alto original.
 * @param int $maximo Dimensión máxima de la miniatura. Por defecto: 360.
 *
 * @return ?array Datos obtenidos o null si no se pudieron obtener.
 */
function dimensionesMiniatura(int $ancho, int $alto, int $maximo = 360): ?array {
	if ($ancho < 1 || $alto < 1):
		return null;
	endif;

	$escala = min(
		$maximo / $ancho,
		$maximo / $alto,
		1
	);

	$nuevoAncho = max(1, (int) floor($ancho * $escala));
	$nuevoAlto = max(1, (int) floor($alto * $escala));

	return [$nuevoAncho, $nuevoAlto];
}

/**
 * Formatea una duración en segundos en notación sexagesimal.
 *
 * @param float $segundos Duración en segundos.
 * @param bool $completa Si se incluye el componente completo de horas. Por defecto: FALSE.
 *
 * @return string Resultado en forma de cadena.
 */
function duracionSexagesimal(float $segundos, bool $completa = FALSE): string {
	if ($segundos <= 0):
		return '00:00:00';
	endif;

	$horas = floor($segundos / 3600);

	$remanente = fmod($segundos, 3600);
	$minutos = floor($remanente / 60);

	$segundosRemanentes = fmod($remanente, 60);
	$segundosFormateados = floor($segundosRemanentes);

	$microsegundos = round(($segundosRemanentes - $segundosFormateados) * 1000000);

	if($completa):
		return sprintf("%02d:%02d:%02d.%06d", $horas, $minutos, $segundosFormateados, $microsegundos);
	else:
		$duracion = [sprintf("%02d", $minutos), sprintf("%02d", $segundosFormateados)];
		if ($horas > 0):
			array_unshift($duracion, sprintf("%02d", $horas));
		endif;
		return implode(':', $duracion);
	endif;
}

/**
 * Escapa un valor para su inserción segura en HTML.
 *
 * @param mixed $valor Valor que se va a escapar.
 *
 * @return string Resultado en forma de cadena.
 */
function escaparHtml(mixed $valor): string
{
	return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/**
 * Comprueba si la miniatura identificada por hash está obsoleta.
 *
 * @param string $nombreMini Nombre de la miniatura.
 * @param string $cacheDir Directorio de caché de miniaturas. Por defecto: CACHE_MINIS.
 *
 * @return bool true si la operación o comprobación tiene éxito; false en caso contrario.
 */
function esHashObsoleto(string $nombreMini, string $cacheDir = CACHE_MINIS): bool {
	list($hash, $mtime) = explode('-', $nombreMini);

	$archivos = glob($cacheDir . DIRECTORY_SEPARATOR. $hash . '-*');
	// Si no existe el archivo, ya no es válido
	if (!$archivos):
		return true;
	endif;

	foreach($archivos as $archivo):
		$a = pathinfo($archivo);
		// Si el tiempo de modificación ha cambiado, ya no es válido
		if (!str_ends_with($a['filename'], $mtime)):
			return true;
		endif;
	endforeach;

	// El hash es válido
	return false;
}

/**
 * Comprueba si una ruta es absoluta.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return bool true si la operación o comprobación tiene éxito; false en caso contrario.
 */
function esRutaAbsoluta(string $ruta): bool
{
	if ($ruta === ''):
		return false;
	endif;
	if ($ruta[0] === DIRECTORY_SEPARATOR):
		return true;
	endif;
	// Windows: 'C:\...' o 'C:/...'
	return PHP_OS_FAMILY === 'Windows'
		&& preg_match('/^[A-Za-z]:[\\\\\\/]/', $ruta) === 1;
}

/**
 * Resuelve una ruta a una forma canónica dentro de RUTA_RAIZ.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return ?string Resultado o null si no se pudo obtener.
 * @throws RuntimeException Si se produce un error durante la operación.
 */
function expandirRuta(string $ruta): ?string
{
	$raizReal = realpath(RUTA_RAIZ);
	if ($raizReal === false):
		throw new RuntimeException("Ruta raíz no resoluble.");
	endif;

	// ~  →  raíz permitida
	if ($ruta === '~'):
		$ruta = $raizReal;
	elseif (str_starts_with($ruta, '~' . DIRECTORY_SEPARATOR)):
		$ruta = $raizReal . substr($ruta, 1);
	endif;

	// Relativa → absoluta
	if (!esRutaAbsoluta($ruta)):
		$ruta = $raizReal . DIRECTORY_SEPARATOR . $ruta;
	endif;

	// Resolver la ruta final
	$rutaReal = realpath($ruta);
	if ($rutaReal === false):
		return null;
	endif;

	// Punto único de autorización
	if (!rutaDentroDeRaiz($rutaReal, $raizReal)):
		return null;
	endif;

	return $rutaReal;
}

/**
 * Extrae un fotograma de un video para usarlo como póster.
 *
 * @param string $rutaVideo Ruta del video.
 * @param string $rutaPoster Ruta del póster resultante.
 * @param float $segundo Segundo del fotograma que se va a extraer.
 * @param bool $soloKeyframe Si se limita la extracción a fotogramas clave. Por defecto: false.
 *
 * @return bool true si la operación o comprobación tiene éxito; false en caso contrario.
 */
function extraerFramePosterVideo(string $rutaVideo, string $rutaPoster, float $segundo, bool $soloKeyframe = false): bool {
	$ffmpeg = rutaEjecutable('ffmpeg');
	if (!$ffmpeg):
		return false;
	endif;

	$segundo = max(0, $segundo);
	$comando = [$ffmpeg, '-hide_banner', '-loglevel', 'error', '-y', '-ss'];
	$comando[] = number_format($segundo, 6, '.', '');
	if($soloKeyframe):
		$comando[] = '-skip_frame';
		$comando[] = 'nokey';
	endif;
	$comando2 = ['-i', $rutaVideo, '-frames:v', 1, '-q:v', 2, '-update', 1, $rutaPoster];
	$comando = array_merge($comando, $comando2);
	$salida = [];
	$codigo = 1;
	//varDump(comandoSeguro($comando), 'extraerFramePosterVideo $comando (seguro)');
	exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);

	return file_exists($rutaPoster) && filesize($rutaPoster) > 0;
}

/**
 * Devuelve la fecha normalizada más antigua de una lista.
 *
 * @param array $fechasCrudas Fechas sin normalizar.
 *
 * @return string Resultado en forma de cadena.
 */
function fechaMasAntigua(array $fechasCrudas): string {
	$timestamps = [];
	$fechasNormalizadas = [];
	foreach ($fechasCrudas as $clave => $fecha):
		$normalizada = normalizarFecha($fecha);
		if (!empty($normalizada)):
			$fechasNormalizadas[$clave] = $normalizada;
			$timestamps[$clave] = strtotime($normalizada);
		endif;
	endforeach;

	if (empty($fechasNormalizadas)):
		return '';
	endif;

	$unicos = array_unique($timestamps);
	if (count($unicos) === 1):
		$masLargo = '';
		foreach($fechasNormalizadas as $fn):
			if(strlen($fn) > strlen($masLargo)):
				$masLargo = $fn;
			endif;
		endforeach;
		return $masLargo;
	endif;

	asort($timestamps);
	return $fechasNormalizadas[array_key_first($timestamps)];
}

/**
 * Formatea una marca de tiempo Unix como fecha legible.
 *
 * @param int $timestamp Marca de tiempo Unix.
 *
 * @return string Resultado en forma de cadena.
 */
function formatearFecha(int $timestamp): string {
	return date('Y-m-d H:i:s', $timestamp);
}

/**
 * Genera el póster de un video a partir de su información multimedia.
 *
 * @param array $info Información multimedia del video.
 * @param string $rutaVideo Ruta del video.
 * @param string $rutaPoster Ruta del póster resultante.
 *
 * @return bool true si la operación o comprobación tiene éxito; false en caso contrario.
 */
function generarPosterVideo(array $info, string $rutaVideo, string $rutaPoster): bool
{
	//varDump($info, 'generarPosterVideo() $info');
	if(empty($info) || str_starts_with($info['mime'], 'image')):
		return false;
	endif;
	//varDump($rutaVideo, 'generarPosterVideo() $rutaVideo');
	//varDump($rutaPoster, 'generarPosterVideo() $rutaPoster');

	$duracion = $info['duracion'];
	$limite = $duracion > 0 ? max(0, $duracion - 0.15) : 0;
	$candidatos = [1.0, 2.0];
	$candidatos = [];
	if ($duracion > 0):
		$candidatos[] = $duracion * 0.25;
		$candidatos[] = $duracion * 0.5;
		$candidatos[] = $duracion * 0.75;
	endif;
	$candidatos[] = 0.0;

	$tiempos = [];
	foreach ($candidatos as $tiempo):
		$tiempo = (float) $tiempo;
		if ($limite > 0):
			$tiempo = min($tiempo, $limite);
		endif;
		$clave = number_format(max(0, $tiempo), 3, '.', '');
		$tiempos[$clave] = (float) $clave;
	endforeach;

	$rutaTemporal = $rutaPoster . '.png';
	$rutaFallback = $rutaPoster . '.fallback.png';
	if(is_file($rutaTemporal)):
		unlink($rutaTemporal);
	endif;
	if(is_file($rutaFallback)):
		unlink($rutaFallback);
	endif;
	//varDump($rutaTemporal, 'generarPosterVideo() $rutaTemporal');
	//varDump($rutaFallback, 'generarPosterVideo() $rutaFallback');

	foreach ($tiempos as $tiempo):
		if(is_file($rutaTemporal)):
			unlink($rutaTemporal);
		endif;
		if (!extraerFramePosterVideo($rutaVideo, $rutaTemporal, $tiempo)):
			continue;
		endif;
		if (!file_exists($rutaFallback)):
			copy($rutaTemporal, $rutaFallback);
		endif;
		if (posterPNGEsAprovechable($rutaTemporal)):
			// No es necesario renombrar ya que con la extension es "temporal"
			//rename($rutaTemporal, $rutaPoster);
			//varDump($rutaTemporal, 'generarPosterVideo $rutaTemporal (candidato '.$tiempo.')');
			if(is_file($rutaFallback)):
				unlink($rutaFallback);
			endif;
			return true;
		endif;
	endforeach;

	$keyframe = obtenerTiempoKeyframePoster($rutaVideo, 1.0);
	if ($limite > 0):
		$keyframe = min($keyframe, $limite);
	endif;
	if(is_file($rutaTemporal)):
		unlink($rutaTemporal);
	endif;
	if (extraerFramePosterVideo($rutaVideo, $rutaTemporal, $keyframe, true)):
		if (!file_exists($rutaFallback)):
			copy($rutaTemporal, $rutaFallback);
		endif;
		if (posterPNGEsAprovechable($rutaTemporal)):
			//rename($rutaTemporal, $rutaPoster);
			//varDump($rutaTemporal, 'generarPosterVideo $rutaTemporal (bloque "fallback")');
			if(is_file($rutaFallback)):
				unlink($rutaFallback);
			endif;
			return true;
		endif;
	endif;

	if (file_exists($rutaFallback)):
		if(is_file($rutaTemporal)):
			unlink($rutaTemporal);
		endif;
		rename($rutaFallback, $rutaTemporal);
		return true;
	endif;

	// Si llegó hasta aquí, todo falló
	if(is_file($rutaTemporal)):
		unlink($rutaTemporal);
	endif;
	return false;
}

/**
 * Guarda una ubicación con sus coordenadas geográficas.
 *
 * @param string $ubicacion Nombre de la ubicación.
 * @param string $geo Coordenadas en formato «latitud,longitud».
 *
 * @return void Sin valor de retorno.
 */
function guardarUbicacion(string $ubicacion, string $geo): void{
	$vdt = 'soporte.php guardarUbicacion() ';

	if (empty($ubicacion) || empty($geo)):
		return;
	endif;
	if (!preg_match('/^[+-]?\d+\.\d+, ?[+-]?\d+\.\d+$/', $geo)):
		return;
	endif;

	$geo = str_replace(', ', ',', $geo);
	list($lat, $long) = explode(',', $geo);
	$lat = round($lat, 3);
	$long = round($long, 3);
	$cacheKey = $lat.','.$long;
	$archivo = DIR_DATOS . DIRECTORY_SEPARATOR . 'ubicaciones.json';

	if(is_file($archivo) && is_readable($archivo)):
		$ubicaciones = file_get_contents($archivo);
		$ubicaciones = json_decode($ubicaciones, true);
	else:
		$ubicaciones = [];
	endif;

	if ($ubicaciones === false):
		return;
	endif;

	$hashUbicacion = md5($ubicacion);

	$ubicaciones[] = [
		"GPSPosition" => $geo,
		"Location" => $ubicacion,
		"cache_key" => $cacheKey,
		"id" => $hashUbicacion,
	];
	usort($ubicaciones, function ($a, $b) {
		return strnatcasecmp($a['Location'], $b['Location']);
	});
	$ubicaciones = jsonUnescaped($ubicaciones);
	//varDump($ubicaciones, $vdt.'$ubicaciones');
	file_put_contents($archivo, $ubicaciones, LOCK_EX);
}

/**
 * Codifica un valor como JSON legible sin escapar Unicode ni barras.
 *
 * @param mixed $contenido Valor que se va a codificar.
 *
 * @return string JSON codificado.
 * @throws JsonException Si el valor no se puede codificar
 */
function jsonUnescaped(mixed $contenido): string {
	return json_encode($contenido,
		JSON_UNESCAPED_UNICODE
		| JSON_UNESCAPED_SLASHES
		| JSON_INVALID_UTF8_SUBSTITUTE
		| JSON_THROW_ON_ERROR
		| JSON_PRETTY_PRINT,
	);
}

/**
 * Lee metadatos de un archivo usando exiftool.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return string Resultado en forma de cadena.
 */
function leerExiftool(string $ruta): string {
	if (!is_file($ruta) || !is_readable($ruta)):
		return jsonUnescaped(['error'=>'El archivo no se ha encontrado o no es accesible.']);
	endif;
	$exiftool = rutaEjecutable('exiftool');
	if (!$exiftool):
		return jsonUnescaped(['error' => 'exiftool no encontrado.']);
	endif;

	$comando = [$exiftool, '-j', '-n', '-all:all', $ruta];
	//varDump($comando, 'leerExiftool() $comando');
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);
	if ($codigo !== 0):
		return jsonUnescaped(['error' => $salida]);
	endif;

	//varDump($salida, 'leerExiftool() - $salida');
	return implode(PHP_EOL, $salida);
}

/**
 * Lee la fecha de creación de un archivo.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return ?string Resultado o null si no se pudo obtener.
 */
function leerFechaCreacion (string $ruta): ?string {
	$rutaReal = expandirRuta($ruta);
	if ($rutaReal === null):
		return null;
	endif;

	$comando = ['stat', '-f', '%B', $rutaReal];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);
	if($codigo != 0):
		return null;
	endif;

	if (isset($salida[0]) && is_numeric($salida[0]) && $salida[0] > 0):
		return $salida[0];
		// $fechaCreacion = formatearFecha($salida[0]);
	endif;
	return null;
}

/**
 * Lee un metadato extendido de un archivo usando mdls.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return string Resultado en forma de cadena.
 */
function leerMetadatoExtendido(string $ruta): string {
	if (!is_file($ruta) || !is_readable($ruta)):
		return jsonUnescaped(['error'=>'El archivo no se ha encontrado o no es accesible.']);
	endif;
	$mdls = rutaEjecutable('mdls');
	if (!$mdls):
		return jsonUnescaped(['error'=>'mdls no encontrado.']);
	endif;

	// mdls devuelve metadatos de Spotlight en formato texto
	$comando = ['mdls', '-name', 'kMDItemWhereFroms', $ruta];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando), $salida, $codigo);

	if ($codigo !== 0):
		return jsonUnescaped(['error'=>'No se pudo ejecutar mdls.' . implode("\n", $salida)]);
	endif;

	$elvalor = $salida[array_key_last($salida) - 1] ?? implode("\n", $salida);
	$elvalor = trim($elvalor);
	if(str_starts_with($elvalor, 'kMDItemWhereFroms = (')):
		$elvalor = trim(substr($elvalor, strlen('kMDItemWhereFroms = (')), " \t\n\r\0\x0B)");
		$elvalor = trim($elvalor, '"');
	endif;
	if ($elvalor === 'null'):
		return '{}';
	endif;

	return jsonUnescaped(['kMDItemWhereFroms'=>trim($elvalor)]);
}

/**
 * Normaliza una fecha textual a un formato común.
 *
 * @param string $texto Texto de entrada.
 *
 * @return string Resultado en forma de cadena.
 */
function normalizarFecha(string $texto): string {
	$texto = trim($texto);
	if (empty($texto)):
		return '';
	endif;

	$desplazamientoHorario = '';
	$hora = str_replace('-', ':', substr($texto, 11, 8));
	$fecha = str_replace(':', '-', substr($texto, 0, 10));
	$laFecha = $fecha . 'T' . $hora;
	$f = DateTime::createFromFormat('Y-m-d\TH:i:s', $laFecha);

	if ($f === false):
		if (strpos($texto, 'a la(s)') !== false):
			// Grabación de pantalla 2026-07-03 a la(s) 21.11.16.mov
			// Foto el 22-07-26 a la(s) 19.57.jpg
			list($fecha, $hora) = explode(' a la(s) ', $texto);
			$fecha = str_replace(['Captura de pantalla ', 'Foto el '], '', $fecha);
			list($parte1, $parte2, $parte3) = explode('-', $fecha);
			if(strlen($parte1) === 4):
				$laFecha = trim($parte1) . '-' . trim($parte2) . '-' . trim($parte3);
			else:
				$laFecha = '20'.trim($parte3) . '-' . trim($parte2) . '-' . trim($parte1);
				//varDump($laFecha, '$laFecha');
			endif;
			$tiempo = explode('.', $hora);
			$tiempo[0] = str_pad($tiempo[0], 2, '0', STR_PAD_LEFT);
			if(!array_key_exists(2, $tiempo) || !is_numeric($tiempo[2])):
				$tiempo[2] = '00';
			endif;
			$laFecha .= 'T' . $tiempo[0].':'.$tiempo[1].':'.$tiempo[2];
			$desplazamientoHorario = date('P');
		elseif(str_starts_with($texto, 'ScreenRecording_')):
			// ScreenRecording_07-22-2026 16-04-12_1.mp4
			$fecha = explode('_', $texto)[1];
			list($fecha, $hora) = explode(' ', $fecha);

			$fecha = explode('-', $fecha);
			$fecha = $fecha[2].'-'.$fecha[0].'-'.$fecha[1];
			$hora = str_replace('-', ':', $hora);

			$laFecha = $fecha.'T'.$hora;
			$desplazamientoHorario = date('P');
		endif;
	endif;

	$f = DateTime::createFromFormat('Y-m-d\TH:i:s', $laFecha);
	if ($f === false):
		return '';
	endif;

	if(isset($texto[19])):
		switch($texto[19]):
			case 'Z':
				$desplazamientoHorario = '-00:00';
				break;
			case '.':
				$desp = substr($texto, 20, 4);
				if(is_numeric(substr($desp, 0, 3))):
					if(str_ends_with($desp, 'Z')):
						$desplazamientoHorario = '-00:00';
					else:
						$desplazamientoHorario = $desp;
					endif;
				endif;
				break;
			case '-':
			case '+':
				if(isset($texto[22])):
					if($texto[22] == ':'):
						$desplazamientoHorario = substr($texto, 19, 6);
					elseif($texto[22] == '-' && isset($texto[24]) && is_numeric($texto[24])):
						$desplazamientoHorario = $texto[19] . str_replace('-', ':', substr($texto, 20, 6));
					elseif(is_numeric($texto[22])):
						$desplazamientoHorario = substr($texto, 19, 3);
						$desplazamientoHorario .= ':';
						$desplazamientoHorario .= substr($texto, 22, 2);
					endif;
				endif;
				break;
		endswitch;
	endif;

	$f = DateTime::createFromFormat('Y-m-d\TH:i:s', $laFecha);
	if ($f === false):
		return '';
	endif;

	if (str_starts_with($laFecha, '0000')):
		return '';
	endif;

	return $laFecha.$desplazamientoHorario;
}

/**
 * Obtiene datos de geolocalización usando exiftool.
 *
 * @param string $coordenadas Coordenadas geográficas.
 *
 * @return array Datos obtenidos.
 */
function obtenerGeoExiftool(string $coordenadas): array {
	$vdt = 'soporte.php obtenerGeoExiftool() ';
	if (empty($coordenadas)):
		return [];
	endif;

	$exiftool = rutaEjecutable('exiftool');
	if (!$exiftool):
		return [];
	endif;

	$comando = [$exiftool, '-s', -'-j', '-api', 'geolocation='.$coordenadas];
	$salida = [];
	$codigo = 1;
	// varDump($comando, $vdt.' $comando');
	exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);
	// varDump($salida, $vdt.'$salida');
	if($codigo != 0 || (isset($salida[0]) && $salida[0] === 'NAME')):
		$salida = implode("\n", $salida);
		//varDump($salida, $vdt.' salida fallida');
		$arreglo = json_decode($salida, true);
		if($arreglo):
			return ['error' => $arreglo ];
		else:
			return ['error' => 'Error al obtener datos.'];
		endif;
	endif;

	$salida = implode("\n", $salida);
	$salida = str_replace(['Geolocation', '[', ']'], '', $salida);
	$salida = json_decode($salida, true);

	if($salida === null):
		return ['error' => 'Error al decodificar el JSON.'];
	endif;

	if (isset($salida['SourceFile'])):
		unset($salida['SourceFile']);
	endif;
	// varDump($salida, $vdt.'$salida');

	return $salida;
}

/**
 * Obtiene información de un video usando ffprobe.
 *
 * @param string $rutaVideo Ruta del video.
 *
 * @return array Datos obtenidos.
 */
function obtenerInformacionVideo(string $rutaVideo): array
{
	//varDump($rutaVideo, 'obtenerInformacionVideo() $rutaVideo');
	$ffprobe = rutaEjecutable('ffprobe');
	//varDump($ffprobe, 'obtenerInformacionVideo() $ffprobe');
	if (!$ffprobe || !is_file($rutaVideo)):
		return [];
	endif;

	$comando = [
		$ffprobe, '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height,nb_frames,avg_frame_rate,r_frame_rate,duration:format=duration', '-of', 'json', $rutaVideo
	];
	//varDump(comandoSeguro($comando), 'obtenerInformacionVideo() $comando (seguro)');

	$salida = $salidaCruda = [];
	$codigo = 1;
	exec(comandoSeguro($comando) . ' 2>&1', $salidaCruda, $codigo);
	//varDump($salidaCruda, 'obtenerInformacionVideo $salidaCruda');
	$salida = json_decode(implode("\n",$salidaCruda), true);
	//varDump($salida, 'obtenerInformacionVideo() $salida');
	//varDump($codigo, 'obtenerInformacionVideo $codigo');
	if($codigo !== 0 || !is_array($salida)):
		return ['error' => $salidaCruda];
	endif;

	$stream = $salida['streams'][0] ?? [];
	$formato = $salida['format'] ?? [];
	$duracion = (float) ($stream['duration'] ?? $formato['duration'] ?? 0);
	$fps = tasaVideoDesdeFraccion((string) ($stream['avg_frame_rate'] ?? $stream['r_frame_rate'] ?? '0/1'));
	$frames = (int) ($stream['nb_frames'] ?? 0);
	$estimados = true;

	if ($frames > 0):
		$estimados = false;
	elseif ($duracion > 0 && $fps > 0):
		$frames = (int) round($duracion * $fps);
	endif;

	$ancho = (int) ($stream['width'] ?? 0);
	$alto = (int) ($stream['height'] ?? 0);
	return [
		'0' => $ancho,
		'1' => $alto,
		'2' => 0,
		'3' => 'width="'.$ancho.'" height="'.$alto.'"',
		'duracion' => $duracion,
		'duracion_legible' => duracionSexagesimal($duracion),
		'fps' => $fps,
		'frames' => max(0, $frames),
		'frames_estimados' => $estimados,
		'mime' => mime_content_type($rutaVideo),
	];
}

/**
 * Obtiene información multimedia de una imagen o un video.
 *
 * @param string $ruta Ruta del archivo.
 * @param string $tipo Tipo de medio: image o video. Por defecto: 'image'.
 *
 * @return ?array Datos obtenidos o null si no se pudieron obtener.
 */
function obtenerMediaInfo(string $ruta, string $tipo = 'image'): ?array {
	if (!is_file($ruta) || !is_readable($ruta)):
		return null;
	endif;

	switch($tipo):
		case 'image':
			$inf = getimagesize($ruta);
			if(!$inf):
				$inf = obtenerMediaInfoSips($ruta);
			endif;
			return  $inf ?? null;
		case 'video':
			return obtenerInformacionVideo($ruta) ?? null;
		default:
			return null;
	endswitch;
}

/**
 * Obtiene las dimensiones de una imagen usando sips.
 *
 * @param string $ruta Ruta del archivo.
 *
 * @return ?array Datos obtenidos o null si no se pudieron obtener.
 */
function obtenerMediaInfoSips(string $ruta): ?array {
	if (!is_file($ruta) || !is_readable($ruta)):
		return null;
	endif;

	$sips = rutaEjecutable('sips');
	if (!$sips):
		return null;
	endif;

	$comando = [$sips, '-g', 'pixelWidth', '-g', 'pixelHeight', $ruta];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando), $salida, $codigo);
	if ($codigo !== 0):
		return null;
	endif;

	$ancho = $alto = '';
	foreach($salida as $sal):
		$s = explode(':', $sal);
		if(isset($s[0]) && isset($s[1])):
			if (str_ends_with($s[0], 'Width')):
				$ancho = trim($s[1]);
			endif;
			if (str_ends_with($s[0], 'Height')):
				$alto = trim($s[1]);
			endif;
		endif;
	endforeach;

	return [
		(int) $ancho,
		(int) $alto,
		0,
		'width="'.$ancho.'" height="'.$alto.'"',
		'mime' => mime_content_type($ruta),
	];

}

/**
 * Obtiene el tiempo de un fotograma clave cercano al segundo objetivo.
 *
 * @param string $rutaAbsoluta Ruta absoluta del video.
 * @param float $segundoObjetivo Segundo objetivo. Por defecto: 1.0.
 *
 * @return float Valor numérico resultante.
 */
function obtenerTiempoKeyframePoster(string $rutaAbsoluta, float $segundoObjetivo = 1.0): float
{
	$ffprobe = rutaEjecutable('ffprobe');
	if (!$ffprobe):
		return $segundoObjetivo;
	endif;

	$comando = [
		$ffprobe,
		'-v', 'error',
		'-select_streams', 'v:0',
		'-skip_frame', 'nokey',
		'-show_entries', 'frame=best_effort_timestamp_time,pkt_pts_time',
		'-of', 'csv=p=0',
		$rutaAbsoluta
	];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando) . ' 2>/dev/null', $salida, $codigo);

	if ($codigo !== 0 || empty($salida)):
		return $segundoObjetivo;
	endif;

	$tiempos = [];
	foreach ($salida as $linea):
		foreach (explode(',', trim($linea)) as $valor):
			$valor = trim($valor);
			if ($valor !== '' && is_numeric($valor)):
				$tiempos[] = (float) $valor;
				break;
			endif;
		endforeach;
	endforeach;

	if (empty($tiempos)):
		return $segundoObjetivo;
	endif;

	sort($tiempos, SORT_NUMERIC);
	$mejor = $tiempos[0];
	foreach ($tiempos as $tiempo):
		if (abs($tiempo - $segundoObjetivo) < abs($mejor - $segundoObjetivo)):
			$mejor = $tiempo;
		endif;
	endforeach;

	return $mejor;
}

/**
 * Obtiene las ubicaciones almacenadas.
 *
 * @return array Datos obtenidos.
 */
function obtenerUbicaciones(): array
{
	$dbFile = DIR_DATOS . DIRECTORY_SEPARATOR . 'ubicaciones.sqlite';
	if (!file_exists($dbFile)):
		trigger_error("Archivo de base de datos no encontrado: $dbFile", E_USER_WARNING);
		return [];
	endif;

	try {
		$pdo = new PDO("sqlite:$dbFile");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	} catch (\PDOException $e) {
		trigger_error("Error al conectar a la base de datos: [{$e->getCode()}] {$e->getMessage()}", E_USER_WARNING);
		return [];
	}

	$sql = "
	SELECT u.Location, u.GPSPosition,
		c.Country, c.CountryCode, c.State, c.City
	FROM ubicaciones u
	JOIN cache_geo c ON u.cache_key = c.cache_key
	";

	try {
		$filas = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	} catch (\PDOException $e) {
		trigger_error("Error al obtener ubicaciones: [{$e->getCode()}] {$e->getMessage()}", E_USER_WARNING);
		return [];
	} finally {
		$pdo = null;
	}

	$ubicaciones = [];
	foreach ($filas as $fila):
		if (
			array_key_exists('Location', $fila)
			&& !empty($fila['Location'])
		):
			$locationHash = md5($fila['Location']);
		else:
			continue;
		endif;
		$campos = ['Location', 'GPSPosition', 'Country', 'CountryCode', 'State', 'City'];
		foreach ($campos as $campo):
			if (array_key_exists($campo, $fila)):
				$ubicaciones[$locationHash][$campo] = $fila[$campo];
			else:
				$ubicaciones[$locationHash][$campo] = null;
			endif;
		endforeach;
	endforeach;

	return $ubicaciones;
}

/**
 * Obtiene la vista previa y la duración de un archivo de audio.
 *
 * @param string $ruta Ruta del archivo.
 * @param string $rutaMini Ruta de la miniatura.
 *
 * @return string Resultado en forma de cadena.
 * @throws RuntimeException Si se produce un error durante la operación.
 */
function obtenerVistaPreviaAudio(string $ruta, string $rutaMini): string {
	$vdt = 'soporte.php obtenerVistaPreviaAudio() ';
	$rutaReal = expandirRuta($ruta);
	if ($rutaReal === null):
		throw new RuntimeException("Ruta fuera de la raíz permitida o no resoluble: {$ruta}", 404);
	endif;
	if (!is_file($rutaReal)):
		throw new RuntimeException("La ruta no es un archivo: {$ruta}", 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El archivo no es legible: {$ruta}", 403);
	endif;

	$exiftool = rutaEjecutable('exiftool');
	if(!$exiftool):
		throw new RuntimeException("No se encontró exiftool.", 500);
	endif;

	$comando = [$exiftool, '-s', '-MediaDuration', $rutaReal];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);
	$salida = implode("\n", $salida);
	if(str_starts_with($salida, 'MediaDuration')):
		$salida = str_replace('MediaDuration', '', $salida);
		$salida = trim($salida, ': ');
		if(str_starts_with($salida, '0:')):
			$salida = substr($salida, 2);
		endif;
	endif;

	$respuesta = [
		'url' => '',
		'ancho' => '',
		'alto' => '',
		'mime' => '',
		'duracion' => null,
		'duracion_legible' => $salida,
	];
	if(is_file($rutaMini) && is_readable($rutaMini)):
		$info = getimagesize($rutaMini);
		if($info !== false && $info[0] > 0 && $info[1] > 0):
			$respuesta['url'] = $rutaMini;
			$respuesta['ancho'] = $info[0];
			$respuesta['alto'] = $info[1];
			$respuesta['mime'] = $info['mime'];

			return jsonUnescaped($respuesta);
		endif;
		// Corrupto, regenerar
		unlink($rutaMini);
	endif;

	$etiquetas = ['CoverArt', 'Picture'];
	foreach($etiquetas as $et):
		if(is_file($rutaMini)):
			unlink($rutaMini);
		endif;

		$comando = $exiftool.' -b -'.$et.' '.escapeshellarg($rutaReal) .' > ' . escapeshellarg($rutaMini);
		$salida = [];
		$codigo = 1;
		exec($comando, $salida, $codigo);
		if($codigo !== 0 || !is_file($rutaMini)):
			continue;
		endif;
		if(filesize($rutaMini) === 0):
			unlink($rutaMini);
			continue;
		endif;
		
		$info = getimagesize($rutaMini);
		if($info === false):
			unlink($rutaMini);
			continue;
		endif;

		$respuesta['url'] = $rutaMini;
		$respuesta['ancho'] = $info[0];
		$respuesta['alto'] = $info[1];
		$respuesta['mime'] = $info['mime'];
		return jsonUnescaped($respuesta);
	endforeach;

	throw new RuntimeException("No se pudo obtener la imagen.", 500);
}

/**
 * Comprueba si un póster PNG existente puede aprovecharse.
 *
 * @param string $rutaPoster Ruta del póster resultante.
 *
 * @return bool true si la operación o comprobación tiene éxito; false en caso contrario.
 */
function posterPNGEsAprovechable(string $rutaPoster): bool
{
	// desactivado para agilizar creación
	return true;
	if (!file_exists($rutaPoster) || filesize($rutaPoster) === 0):
		return false;
	endif;
	if (!extension_loaded('gd')):
		return true;
	endif;

	$imagen = imagecreatefrompng($rutaPoster);
	if (!$imagen):
		return true;
	endif;

	$ancho = imagesx($imagen);
	$alto = imagesy($imagen);
	$pasoX = max(1, (int) floor($ancho / 32));
	$pasoY = max(1, (int) floor($alto / 32));
	$suma = 0;
	$maximo = 0;
	$muestras = 0;

	for ($y = 0; $y < $alto; $y += $pasoY):
		for ($x = 0; $x < $ancho; $x += $pasoX):
			$rgb = imagecolorat($imagen, $x, $y);
			$r = ($rgb >> 16) & 0xFF;
			$g = ($rgb >> 8) & 0xFF;
			$b = $rgb & 0xFF;
			$luma = ($r * 0.299) + ($g * 0.587) + ($b * 0.114);
			$suma += $luma;
			$maximo = max($maximo, $luma);
			$muestras++;
		endfor;
	endfor;
	if ($muestras === 0):
		return true;
	endif;

	$promedio = $suma / $muestras;

	return $promedio > 10 || $maximo > 35;
}

/**
 * Resuelve coordenadas geográficas a una dirección usando Nominatim.
 *
 * @param float $lat Latitud.
 * @param float $lon Longitud.
 *
 * @return array Datos obtenidos.
 */
function resolverGeoNominatim(float $lat, float $lon): array
{
	$latCache = round($lat, 3);
	$lonCache = round($lon, 3);
	$cacheKey = $latCache . ',' . $lonCache;

	$dbFile = DIR_DATOS . DIRECTORY_SEPARATOR . 'ubicaciones.sqlite';
	$pdoExiste = is_file($dbFile);

	if ($pdoExiste):
		try {
			$pdo = new PDO("sqlite:$dbFile");
			$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$stmt = $pdo->prepare("SELECT Country, CountryCode, State, City FROM cache_geo WHERE cache_key = ?");
			$stmt->execute([$cacheKey]);
			$geo = $stmt->fetch(PDO::FETCH_ASSOC);
			if ($geo && ($geo['Country'] !== null || $geo['City'] !== null)):
				return $geo;
			endif;
		} catch (\PDOException $e) {
			$pdoExiste = false;
		}
	endif;

	$url = "https://nominatim.openstreetmap.org/reverse?"
		. "format=json"
		. "&lat=" . rawurlencode((string) $latCache)
		. "&lon=" . rawurlencode((string) $lonCache)
		. "&addressdetails=1"
		. "&accept-language=es,en";

	$opts = [
		'http' => [
			'header' => "User-Agent: DAM-PHP-Geo/1.0\r\n",
			'timeout' => 10,
		]
	];

	$context = stream_context_create($opts);
	$json = file_get_contents($url, false, $context);

	if (!$json):
		return ['Country' => null, 'CountryCode' => null, 'State' => null, 'City' => null];
	endif;

	$data = json_decode($json, true);
	$address = $data['address'] ?? [];

	$country = $address['country'] ?? null;
	$countryCode = strtoupper($address['country_code'] ?? '');
	$state = $address['state'] ?? $address['province'] ?? $address['region'] ?? $address['state_district'] ?? $address['county'] ?? null;
	$city = $address['city'] ?? $address['town'] ?? $address['village'] ?? $address['municipality'] ?? $address['suburb'] ?? null;

	// Guardar en caché
	if ($pdoExiste):
		try {
			$pdo->exec("
				CREATE TABLE IF NOT EXISTS cache_geo (
					cache_key TEXT PRIMARY KEY,
					lat REAL, lon REAL,
					Country TEXT, CountryCode TEXT,
					State TEXT, City TEXT
				)
			");
			$stmt = $pdo->prepare("
				INSERT OR REPLACE INTO cache_geo
				(cache_key, lat, lon, Country, CountryCode, State, City)
				VALUES (?, ?, ?, ?, ?, ?, ?)
			");
			$stmt->execute([$cacheKey, $latCache, $lonCache, $country, $countryCode, $state, $city]);
		} catch (\PDOException $e) {
			// Ignorar errores de caché
		}
	endif;

	return [
		'Country' => $country,
		'CountryCode' => $countryCode,
		'State' => $state,
		'City' => $city,
	];
}

/**
 * Comprueba si una ruta canónica está contenida en una raíz canónica.
 *
 * @param string $rutaReal Ruta canónica que se va a comprobar.
 * @param string $raizReal Ruta canónica de la raíz permitida.
 *
 * @return bool true si la operación o comprobación tiene éxito; false en caso contrario.
 */
function rutaDentroDeRaiz(string $rutaReal, string $raizReal): bool
{
	$raizReal = rtrim($raizReal, DIRECTORY_SEPARATOR);

	if ($rutaReal === $raizReal):
		return true;
	endif;

	$prefijo = $raizReal . DIRECTORY_SEPARATOR;

	if (PHP_OS_FAMILY === 'Windows'):
		return strncasecmp($rutaReal, $prefijo, strlen($prefijo)) === 0;
	endif;

	return str_starts_with($rutaReal, $prefijo);
}

/**
 * Busca la ruta absoluta de un ejecutable en el PATH.
 *
 * @param string $binario Nombre del ejecutable.
 *
 * @return ?string Resultado o null si no se pudo obtener.
 */
function rutaEjecutable(string $binario): ?string {
	if (empty($binario) || basename($binario) !== $binario):
		return null;
	endif;

	$esWindows = PHP_OS_FAMILY === 'Windows';

	if($esWindows):
		$separador = ';';
		$path = getenv('PATH') ?: getenv('Path') ?: '';
		$extensiones = array_filter(explode(';', getenv('PATHTEXT') ?: '.COM;.EXE;.BAT;.CMD'));
		// Si ya incluye extensión, probar primero tal cual.
		$tieneExtension = pathinfo($binario, PATHINFO_EXTENSION) !== '';
		$candidatos = $tieneExtension ? array_merge([''], $extensiones) : $extensiones;
	else:
		$separador = PATH_SEPARATOR;
		$path = getenv('PATH') ?: '';
		if(strpos($path, 'homebrew') === false):
			$path = '/opt/homebrew/bin:'.$path;
		endif;
		$candidatos = [];
	endif;
	//varDump($path, __LINE__.' $path');

	$i = 1;
	foreach (explode($separador, $path) as $directorio):
		if (empty($directorio)):
			continue;
		endif;

		$ruta = rtrim($directorio, "/\\") . DIRECTORY_SEPARATOR . $binario;
		if(!$esWindows && is_file($ruta) && is_executable($ruta)):
			return $ruta;
		endif;

		foreach ($candidatos as $extension):
			$ruta .= $extension;

			if (!is_file($ruta)):
				continue;
			endif;

			$extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));

			if ($esWindows):
				$extensionesPathext = array_map(
					static fn($ext) => strtolower(ltrim($ext, '.')),
					explode(';', getenv('PATHEXT') ?: '.COM;.EXE;.BAT;.CMD')
				);

				if (in_array($extension, ['exe', 'com'], true)
				&& is_file($ruta)
				&& is_executable($ruta)):
					return $ruta;
				endif;

				if (in_array($extension, ['bat', 'cmd'], true)
				&& in_array($extension, $extensionesPathext, true)
				&& is_file($ruta)):
					return $ruta;
				endif;
			endif;
		endforeach;

	endforeach;
	return null;
}

/**
 * Elimina un prefijo de ruta, por defecto la raíz configurada.
 *
 * @param string $ruta Ruta del archivo.
 * @param string $borrar Prefijo que se va a eliminar. Por defecto: RUTA_RAIZ.
 *
 * @return string Resultado en forma de cadena.
 */
function rutaLimpia(string $ruta, string $borrar = RUTA_RAIZ): string {
	$borrar = rtrim($borrar, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
	return str_replace($borrar, '', $ruta);
}

/**
 * Convierte una fracción de velocidad de fotogramas a un número decimal.
 *
 * @param string $fraccion Fracción, por ejemplo «30000/1001».
 *
 * @return float Valor numérico resultante.
 */
function tasaVideoDesdeFraccion(string $fraccion): float
{
	if (!str_contains($fraccion, '/')):
		return is_numeric($fraccion) ? (float) $fraccion : 0.0;
	endif;

	[$numerador, $denominador] = array_map('floatval', explode('/', $fraccion, 2));
	if ($denominador <= 0):
		return 0.0;
	endif;

	return $numerador / $denominador;
}

/**
 * Imprime el tiempo transcurrido desde el instante indicado.
 *
 * @param string $tiempoInicio Instante inicial de referencia. Por defecto: TIEMPO_INICIO.
 *
 * @return void Sin valor de retorno.
 */
function tiempoEjecucion(string $tiempoInicio = TIEMPO_INICIO): void{
	$tiempoEjecución = microtime(true) - $tiempoInicio;
	echo '<div><b style="font-size:.8em;font-family:monospace;">Tiempo de ejecución: ' . number_format($tiempoEjecución, 4) . ' segundos.</b></div>';
}

/**
 * Genera una representación de depuración de una variable y, opcionalmente, la imprime.
 *
 * @param mixed $var Variable que se va a inspeccionar.
 * @param mixed $nom Nombre o título mostrado. Por defecto: "var_dump".
 * @param mixed $imprime Si se imprime el resultado. Por defecto: TRUE.
 * @param mixed $die Si se detiene la ejecución después de mostrarlo. Por defecto: FALSE.
 *
 * @return string Resultado en forma de cadena.
 */
function varDump($var, $nom = "var_dump", $imprime = TRUE, $die = FALSE): string
{
	$tamañoFuente = 12;
	$espaciado = $tamañoFuente / 2;
	$vardump =
		'<fieldset class="aviso vardump" style="box-sizing:border-box;min-width:auto;margin:'.$espaciado.'px;padding:'.$espaciado.'px;font-family:monospace;font-size:'.$tamañoFuente.'px;border-radius:5px;border:dotted thin;max-height:69vh;overflow:auto;box-sizing:border-box;">' .
		'<legend style="background-color:#fff;padding:0 '.$espaciado.'px;border-radius:5px;border-top:dotted thin">' . escaparHtml($nom) . '</legend>' .
		'<pre style="margin:0">';
	ob_start();
	var_dump($var);
	$vardump .= escaparHtml(ob_get_clean()) . '</pre></fieldset>';

	if ($imprime && DEBUG):
		echo $vardump;
		if ($die):
			die('<div style="text-align:center">☠️</div>');
		endif;
	endif;

	return $vardump;

}
?>