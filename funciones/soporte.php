<?php
date_default_timezone_set('America/Merida');
if(!defined('TIEMPO_INICIO')) define('TIEMPO_INICIO', microtime(true));
if(!defined('DEBUG')) define('DEBUG',FALSE);
if(!defined('RUTA_RAIZ')) define('RUTA_RAIZ', getenv("HOME"));

/**
 * Prepara comando para ejecucion en shell
 * @param array $argumentos
 * @return string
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
 * @param string $ruta              La ruta de la imagen que se convertirá.
 * @param string $nuevaRuta         La ruta donde se guardará la imagen WebP.
 * @param array $dimensiones = []   Array con dos enteros de dimensiones, opcional.
 * @param bool $sobreescribir = false  true para sobreescribir el archivo si existe.
 *
 * @return string JSON con la ruta de la imagen resultante o un mensaje de error.
 */
function convertirImgConCwebp(string $ruta, string $nuevaRuta, array $dimensiones = [], bool $sobreescribir = false): string {
	$vdt = 'soporte.php convertirImgConCwebp() ';//varDump Titulo
	$tmp =false;
	$cwebp = rutaEjecutable('cwebp');
	if($cwebp === null):
		return json_encode([
			'datos' => null,
			'error' => 'cwebp no encontrado.'
		]);
	endif;

	if(!is_file($ruta) || !is_readable($ruta)):
		return json_encode([
			'datos' => null,
			'error' => 'No se pudo leer el archivo.',
		]);
	endif;

	// Si ya existe, y no se sobreescribe, devuelve el existente con una nota
	if(file_exists($nuevaRuta)):
		if(!$sobreescribir):
			return json_encode([
				'datos' => $nuevaRuta,
				'info' => 'Archivo existente devuelto.'
			]);
		elseif(!is_readable($nuevaRuta)):
			return json_encode([
				'datos' => $nuevaRuta,
				'error' => 'No se pudo reemplazar el archivo existente.',
			]);
		else:
			// Intenta respaldar el archivo existente por si falla mas adelante
			$tmp = pathinfo($nuevaRuta);
			$tmp = $tmp['dirname'].DIRECTORY_SEPARATOR.$tmp['filename'].'-tmp.'. ($tmp['extension'] ?? '');
			$tmp = rtrim($tmp, '.');;
			if(!@rename($nuevaRuta, $tmp)):
				$tmp = false;
			endif;
			@unlink($nuevaRuta);
		endif;
	endif;

	$comando = "{$cwebp} -quiet -q 88 ";
	if(!empty($dimensiones)
	&& (array_key_exists(0, $dimensiones) && is_numeric($dimensiones[0]))
	&& (array_key_exists(1, $dimensiones) && is_numeric($dimensiones[1]))):
		$comando .= "-resize {$dimensiones[0]} {$dimensiones[1]}";
	endif;
	$comando .= escapeshellarg($ruta).' -o '.escapeshellarg($nuevaRuta);
	// varDump($comando, $vdt.'$comando');

	$salida = [];
	$codigo = 1;
	exec($comando . ' 2>&1', $salida, $codigo);

	if ($codigo !== 0):
		@unlink($nuevaRuta);
		if($tmp) @rename($tmp, $nuevaRuta);
		return json_encode([
			'datos' => null,
			'error' => implode("\n", $salida),
		]);
	elseif(!is_file($nuevaRuta) || filesize($nuevaRuta) <= 0):
		if($tmp) @rename($tmp, $nuevaRuta);
		return json_encode([
			'datos' => null,
			'error' => 'No se pudo convertir el archivo.',
		]);
	endif;

	// Borra la copia temporal si existe
	if($tmp) @unlink($tmp);
	return json_encode(['datos'=>$nuevaRuta]);
}
/**
 * Convierte una imagen a un formato específico utilizando la biblioteca GD.
 *
 * @param string $ruta La ruta del archivo de origen.
 * @param string $nuevaRuta La ruta donde se guardará la nueva imagen.
 * @param array $dimensiones Dimensiones de la imagen, opcional.
 * @param string $formato Formato de destino, por defecto 'avif'.
 * @param bool $sobreescribir Indica si se sobreescribe el archivo existente.
 *
 * @return string JSON con la nueva ruta o información/error.
 */
function convertirImgConGd(string $ruta, string $nuevaRuta, array $dimensiones = [], string $formato = 'avif', bool $sobreescribir = false): string {
	$vdt = basename(__FILE__).' convertirImgConGd() [';//varDump Titulo
	$tmp =false;
	$advertencia = [];

	// Cpmprueba que el formato solicitado esté soportado por gd
	$constante = 'IMG_' . strtoupper($formato);
	//varDump($constante, $vdt.__LINE__.' $constante');
	if(!defined($constante) || !constant($constante)):
		return json_encode([
			'datos' => null,
			'error' => 'Formato no soportado por GD.',
		]);
	endif;

	// Verifica que el archivo de origen exista y sea legible
	if(!is_file($ruta) || !is_readable($ruta)):
		return json_encode([
			'datos' => null,
			'error' => 'No se pudo leer el archivo.',
		]);
	endif;

	// Si ya existe, y no se sobreescribe, devuelve el existente con una nota
	if(file_exists($nuevaRuta)):
		if(!$sobreescribir):
			return json_encode([
				'datos' => $nuevaRuta,
				'info' => 'Archivo existente devuelto.'
			]);
		elseif(!is_readable($nuevaRuta)):
			return json_encode([
				'datos' => $nuevaRuta,
				'error' => 'No se pudo reemplazar el archivo existente.',
			]);
		else:
			// Intenta respaldar el archivo existente por si falla mas adelante
			$tmp = pathinfo($nuevaRuta);
			$tmp = $tmp['dirname'].DIRECTORY_SEPARATOR.$tmp['filename'].'-tmp.'. ($tmp['extension'] ?? '');
			$tmp = rtrim($tmp, '.');;
			if(!@rename($nuevaRuta, $tmp)):
				$tmp = false;
			endif;
			@unlink($nuevaRuta);
		endif;
	endif;

	// Establece el formato en minúsculas
	$formato = strtolower($formato);

	// Carga la imagen
	$img = @imagecreatefromstring(file_get_contents($ruta));
	if(!$img):
		return json_encode([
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
	$exif = @exif_read_data($ruta);
	//varDump($exif['Orientation'], $vdt.__LINE__.'] $exif[Orientation]');
	if($exif && isset($exif['Orientation'])):
		$o = $exif['Orientation'];
		if(in_array($o, [6, 5])) $img = imagerotate($img, 270, 0);
		if(in_array($o, [3, 4])) $img = imagerotate($img, 180, 0);
		if(in_array($o, [8, 7])) $img = imagerotate($img, 90, 0);
		if(in_array($o, [2, 4, 5, 7])) imageflip($img, IMG_FLIP_HORIZONTAL);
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
	if($tmp) @unlink($tmp);

	if($error):
		return json_encode(['datos'=>null, 'error'=>'No se pudo convertir.']);
	endif;

	$respuesta = ['datos' => $nuevaRuta];
	if(!empty($advertencia)):
		$respuesta['advertencia'] = implode("\n", $advertencia);
	endif;
	return json_encode($respuesta);
}
/**
 * Convierte una imagen a un formato específico usando sips
 *
 * @param string $ruta La ruta del archivo de origen.
 * @param string $nuevaRuta La ruta donde se guardará la nueva imagen.
 * @param array $dimensiones Dimensiones de la imagen, opcional.
 * @param string $formato Formato de destino, por defecto 'png'.
 * @param bool $sobreescribir Indica si se sobreescribe el archivo existente.
 *
 * @return string JSON con la nueva ruta o información/error.
 */
function convertirImgConSips(string $ruta, string $nuevaRuta, array $dimensiones = [], string $formato = 'png', bool $sobreescribir = false): string {
	$vdt = 'soporte.php convertirImgConSips() ';//varDump Titulo
	$tmp =false;
	$sips = rutaEjecutable('sips');
	if($sips === null):
		return json_encode([
			'datos' => null,
			'error' => 'sips no encontrado.'
		]);
	endif;

	if(!is_file($ruta) || !is_readable($ruta)):
		return json_encode([
			'datos' => null,
			'error' => 'No se pudo leer el archivo.',
		]);
	endif;

	// Si ya existe, y no se sobreescribe, devuelve el existente con una nota
	if(file_exists($nuevaRuta)):
		if(!$sobreescribir):
			return json_encode([
				'datos' => $nuevaRuta,
				'info' => 'Archivo existente devuelto.'
			]);
		elseif(!is_readable($nuevaRuta)):
			return json_encode([
				'datos' => $nuevaRuta,
				'error' => 'No se pudo reemplazar el archivo existente.',
			]);
		else:
			// Intenta respaldar el archivo existente por si falla mas adelante
			$tmp = pathinfo($nuevaRuta);
			$tmp = $tmp['dirname'].DIRECTORY_SEPARATOR.$tmp['filename'].'-tmp.'. ($tmp['extension'] ?? '');
			$tmp = rtrim($tmp, '.');;
			if(!@rename($nuevaRuta, $tmp)):
				$tmp = false;
			endif;
			@unlink($nuevaRuta);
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
		@unlink($nuevaRuta);
		if($tmp) @rename($tmp, $nuevaRuta);
		return json_encode([
			'datos' => null,
			'error' => implode("\n", $salida),
		]);
	elseif(!is_file($nuevaRuta) || filesize($nuevaRuta) <= 0):
		if($tmp) @rename($tmp, $nuevaRuta);
		return json_encode([
			'datos' => null,
			'error' => 'No se pudo convertir el archivo.',
		]);
	endif;


	// Borra la copia temporal si existe
	if($tmp) @unlink($tmp);
	return json_encode(['datos'=>$nuevaRuta]);
}
/**
 * Genera un hash combinando el algoritmo de hashing y la fecha de modificación del archivo.
 * @param string $ruta Ruta del archivo como una cadena.
 * @param bool $tiempo Si se incluye filemtime o no. (por defecto true).
 * @param string $algo Nombre del algoritmo de hash (por defecto 'xxh128').
 * @return string Cadena combinada del hash y la fecha de modificación.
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
		$mtime = @filemtime($rutaReal);
		if($mtime === false):
			throw new RuntimeException("crearHash(): no se pudo leer mtime de {$rutaReal}", 404);
		endif;
		$hash .= '-' . $mtime;
	endif;
	return $hash;
}
/**
 * Genera un nombre de archivo consecutivo basándose
 * en los nombres existentes en una ruta dada.
 * El formato esperado es (número) al final del nombre del archivo,
 * por ejemplo: "foto(1).jpg".
 * Si el número más alto encontrado es 3, este método devolverá "foto(4).jpg".
 *
 * @param string $ruta Ruta base del archivo, sin el número entre paréntesis.
 * @return string Nombre completo con el siguiente número consecutivo, por ejemplo: "foto(4).jpg".
 * @throws \Exception Si no se encuentran archivos en la ruta proporcionada.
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
 * Calcula las dimensiones escaladas de una imagen (ancho y alto)
 * para que su mayor dimensión no exceda un valor máximo,
 * manteniendo la proporción original (aspect ratio).
 *
 * @param int $ancho Ancho de la imagen original.
 * @param int $alto Alto de la imagen original.
 * @param int $maximo Dimensión máxima (ancho o alto) permitida para la miniatura. Default es 360.
 * @return array|null Retorna un array [nuevo_ancho, nuevo_alto] si los valores son válidos, de lo contrario null.
 */
function dimensionesMiniatura(int $ancho, int $alto, int $maximo = 360): ?array {
	if($ancho < 1 || $alto < 1) return null;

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
 * Convierte una cantidad de segundos totales a su representación sexagesimal (HH:MM:SS.ffffff).
 *
 * @param float $segundos Tiempo total en segundos (positivo).
 * @param bool  $completa Si es TRUE, devuelve formato HH:MM:SS.ffffff.
 *                        Si es FALSE, devuelve MM:SS o H:MM:SS si hay horas.
 * @return string Cadena formateada según el modo seleccionado.
 */
function duracionSexagesimal(float $segundos, bool $completa = FALSE): string {
	if ($segundos <= 0) return '00:00:00';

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
		if ($horas > 0) array_unshift($duracion, sprintf("%02d", $horas));
		return implode(':', $duracion);
	endif;
}
function escaparHtml(mixed $valor): string
{
	return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
/**
 * Compara hashes creados por crearHash()
 * @param string $nombreMini
 * @return bool
 */
function esHashObsoleto(string $nombreMini, string $cacheDir = CACHE_MINIS): bool {
	list($hash, $mtime) = explode('-', $nombreMini);

	$archivos = glob($cacheDir . DIRECTORY_SEPARATOR. $hash . '-*');
	// Si no existe el archivo, ya no es válido
	if(!$archivos) return true;

	foreach($archivos as $archivo):
		$a = pathinfo($archivo);
		// Si el tiempo de modificación ha cambiado, ya no es válido
		if(!str_ends_with($a['filename'], $mtime)) return true;
	endforeach;

	// El hash es válido
	return false;
}



/**
 * Envuelve el resultado de `var_dump()` en un marco visual (fieldset HTML con estilos css en línea)
 * para facilitar su depuración en el navegador.
 *
 * @param mixed $var La variable a imprimir.
 * @param string $nom El título que identificará a este volcado en la leyenda del recuadro.
 * @param bool $imprime Determina si se imprime directamente (echo) o si solamente devuelve la cadena (return).
 * @param bool $die Si es true y $imprime es true, detiene la ejecución del script (mata el proceso).
 * @return string Retorna el string HTML si $imprime es false.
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
function tiempoEjecucion(string $tiempoInicio = TIEMPO_INICIO): void{
	$tiempoEjecución = microtime(true) - $tiempoInicio;
	echo '<div><b style="font-size:.8em;font-family:monospace;">Tiempo de ejecución: ' . number_format($tiempoEjecución, 4) . ' segundos.</b></div>';
}
/**
 * Busca la ruta ejecutable de un binario
 * @param string $binario
 * @return string|null
 */
function rutaEjecutable(string $binario): ?string {
	if(empty($binario) || basename($binario) !== $binario) return null;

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
		if(empty($directorio)) continue;

		$ruta = rtrim($directorio, "/\\") . DIRECTORY_SEPARATOR . $binario;
		if(!$esWindows && is_file($ruta) && is_executable($ruta)):
			return $ruta;
		endif;

		foreach ($candidatos as $extension):
			$ruta .= $extension;

			if(!is_file($ruta)) continue;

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



function extraerFramePosterVideo(string $rutaVideo, string $rutaPoster, float $segundo, bool $soloKeyframe = false): bool {
	$ffmpeg = rutaEjecutable('ffmpeg');
	if (!$ffmpeg) return false;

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
 * Comprueba si el JPG generado tiene suficiente información visual.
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

	$imagen = @imagecreatefrompng($rutaPoster);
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
 * Obtiene el timestamp del keyframe más útil para un poster de video.
 *
 * Usa el keyframe más cercano al segundo objetivo. Se conserva como fallback
 * para videos donde no se pueda decodificar un frame normal con precisión.
 */
function obtenerTiempoKeyframePoster(string $rutaAbsoluta, float $segundoObjetivo = 1.0): float
{
	$ffprobe = rutaEjecutable('ffprobe');
	if (!$ffprobe):
		return $segundoObjetivo;
	endif;

	$comando =
		escapeshellarg($ffprobe) . ' '.
		'-v error -select_streams v:0 -skip_frame nokey ' .
		'-show_entries frame=best_effort_timestamp_time,pkt_pts_time ' .
		'-of csv=p=0 ' .
		escapeshellarg($rutaAbsoluta) .
		' 2>/dev/null';
	$salida = [];
	exec($comando, $salida, $returnVar);

	if ($returnVar !== 0 || empty($salida)):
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
	@unlink($rutaTemporal);
	@unlink($rutaFallback);
	//varDump($rutaTemporal, 'generarPosterVideo() $rutaTemporal');
	//varDump($rutaFallback, 'generarPosterVideo() $rutaFallback');

	foreach ($tiempos as $tiempo):
		@unlink($rutaTemporal);
		if (!extraerFramePosterVideo($rutaVideo, $rutaTemporal, $tiempo)):
			continue;
		endif;
		if (!file_exists($rutaFallback)):
			@copy($rutaTemporal, $rutaFallback);
		endif;
		if (posterPNGEsAprovechable($rutaTemporal)):
			// No es necesario renombrar ya que con la extension es "temporal"
			//@rename($rutaTemporal, $rutaPoster);
			//varDump($rutaTemporal, 'generarPosterVideo $rutaTemporal (candidato '.$tiempo.')');
			@unlink($rutaFallback);
			return true;
		endif;
	endforeach;

	$keyframe = obtenerTiempoKeyframePoster($rutaVideo, 1.0);
	if ($limite > 0):
		$keyframe = min($keyframe, $limite);
	endif;
	@unlink($rutaTemporal);
	if (extraerFramePosterVideo($rutaVideo, $rutaTemporal, $keyframe, true)):
		if (!file_exists($rutaFallback)):
			@copy($rutaTemporal, $rutaFallback);
		endif;
		if (posterPNGEsAprovechable($rutaTemporal)):
			//@rename($rutaTemporal, $rutaPoster);
			//varDump($rutaTemporal, 'generarPosterVideo $rutaTemporal (bloque "fallback")');
			@unlink($rutaFallback);
			return true;
		endif;
	endif;

	if (file_exists($rutaFallback)):
		@unlink($rutaTemporal);
		@rename($rutaFallback, $rutaTemporal);
		return true;
	endif;

	// Si llegó hasta aquí, todo falló
	@unlink($rutaTemporal);
	return false;
}
function obtenerMediaInfoSips(string $ruta): ?array {
	if(!is_file($ruta) || !is_readable($ruta)) return null;

	$sips = rutaEjecutable('sips');
	if(!$sips) return null;

	$comando = [$sips, '-g', 'pixelWidth', '-g', 'pixelHeight', $ruta];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando), $salida, $codigo);
	if($codigo !== 0) return null;

	$ancho = $alto = '';
	foreach($salida as $sal):
		$s = explode(':', $sal);
		if(str_ends_with($s[0], 'Width')) $ancho = trim($s[1]);
		if(str_ends_with($s[0], 'Height')) $alto = trim($s[1]);
	endforeach;

	return [
		(int) $ancho,
		(int) $alto,
		0,
		'width="'.$ancho.'" height="'.$alto.'"',
		'mime' => mime_content_type($ruta),
	];

}
function obtenerMediaInfo(string $ruta, string $tipo = 'image'): ?array {
	if(!is_file($ruta) || !is_readable($ruta)) return null;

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
 * Obtener información de video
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
	exec(comandoSeguro($comando). ' 2>&1', $salidaCruda, $codigo);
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
 * ¿La ruta canónica $rutaReal está contenida en la raíz canónica $raizReal?
 */
function rutaDentroDeRaiz(string $rutaReal, string $raizReal): bool
{
	$raizReal = rtrim($raizReal, DIRECTORY_SEPARATOR);

	if ($rutaReal === $raizReal) {
		return true;
	}

	$prefijo = $raizReal . DIRECTORY_SEPARATOR;

	if (PHP_OS_FAMILY === 'Windows') {
		return strncasecmp($rutaReal, $prefijo, strlen($prefijo)) === 0;
	}

	return str_starts_with($rutaReal, $prefijo);
}
/**
 * Resuelve una ruta a una forma canónica dentro de RUTA_RAIZ.
 *
 * - Expande '~' a RUTA_RAIZ.
 * - Completa rutas relativas.
 * - Devuelve null si la ruta no existe o escapa de RUTA_RAIZ.
 * - NO verifica si es archivo o directorio; eso lo decide el llamador.
 */
function expandirRuta(string $ruta, string $raiz = RUTA_RAIZ): ?string
{
	$raizReal = realpath($raiz);
	if ($raizReal === false) {
		throw new RuntimeException("RUTA_RAIZ no resoluble: {$raiz}");
	}

	// ~  →  raíz permitida
	if ($ruta === '~') {
		$ruta = $raizReal;
	} elseif (str_starts_with($ruta, '~' . DIRECTORY_SEPARATOR)) {
		$ruta = $raizReal . substr($ruta, 1);
	}

	// Relativa → absoluta
	if (!esRutaAbsoluta($ruta)) {
		$ruta = $raizReal . DIRECTORY_SEPARATOR . $ruta;
	}

	// Resolver la ruta final
	$rutaReal = realpath($ruta);
	if ($rutaReal === false) {
		return null;
	}

	// Punto único de autorización
	if (!rutaDentroDeRaiz($rutaReal, $raizReal)) {
		return null;
	}

	return $rutaReal;
}
function esRutaAbsoluta(string $ruta): bool
{
	if ($ruta === '') {
		return false;
	}
	if ($ruta[0] === DIRECTORY_SEPARATOR) {
		return true;
	}
	// Windows: 'C:\...' o 'C:/...'
	return PHP_OS_FAMILY === 'Windows'
		&& preg_match('/^[A-Za-z]:[\\\\\\/]/', $ruta) === 1;
}

function proyectoRaiz(): string
{
	return dirname(__DIR__);
}

function leerFechaCreacion (string $ruta): ?string {
	$rutaReal = expandirRuta($ruta);
	if($rutaReal === null) return null;

	$comando = ['stat', '-f', '%B', $rutaReal];
	$salida = [];
	$codigo = 1;
	exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);
	if($codigo != 0):
		return null;
	endif;

	if (is_numeric($salida[0]) && $salida[0] > 0):
		return $salida[0];
		// $fechaCreacion = formatearFecha($salida[0]);
	endif;
	return null;
}
function formatearFecha(int $timestamp): string {
	return date('Y-m-d H:i:s', $timestamp);
}
function leerExiftool(string $ruta): string {
	if(!is_file($ruta) || !is_readable($ruta)) return json_encode(['error'=>'El archivo no se ha encontrado o no es accesible.']);
	$exiftool = rutaEjecutable('exiftool');
	if(!$exiftool) return json_encode([null, 'error' => 'exiftool no encontrado.']);

	$comando = implode(' ', [
		escapeshellarg($exiftool),
		'-j -n -all:all ',
		escapeshellarg($ruta)
	]);
	//varDump($comando, 'leerExiftool() $comando');
	$salida = [];
	$codigo = 1;
	exec($comando, $salida, $codigo);
	if($codigo !== 0) return json_encode([null, 'error' => $salida]);

	//varDump($salida, 'leerExiftool() - $salida');
	return implode(PHP_EOL, $salida);
}
/**
 * Lee el metadato extendido de macOS (Spotlight) llamado kMDItemWhereFroms.
 * Usado comúnmente para rastrear la URL de origen de archivos descargados en Mac.
 *
 * @param string $ruta Ruta al archivo local.
 * @return string El valor extraído o cadena vacía si falla o no existe.
 */
function leerMetadatoExtendido(string $ruta): string {
	if(!is_file($ruta) || !is_readable($ruta)) return json_encode(['error'=>'El archivo no se ha encontrado o no es accesible.']);
	$mdls = rutaEjecutable('mdls');
	if(!$mdls) return json_encode(['error'=>'mdls no encontrado.']);

	$rutaEscapada = escapeshellarg($ruta);

	// mdls devuelve metadatos de Spotlight en formato texto
	$comando = "mdls -name kMDItemWhereFroms $rutaEscapada";
	$salida = [];
	$codigo = 1;
	$linea = exec($comando, $salida, $codigo);

	if ($codigo !== 0) return json_encode(['error'=>'No se pudo ejecutar mdls.']);

	$elvalor = $salida[array_key_last($salida) - 1] ?? implode("\n", $salida);
	$elvalor = trim($elvalor);
	if(str_starts_with($elvalor, 'kMDItemWhereFroms = (')):
		$elvalor = trim(substr($elvalor, strlen('kMDItemWhereFroms = (')), " \t\n\r\0\x0B)");
		$elvalor = trim($elvalor, '"');
	endif;
	if($elvalor === 'null') return '{}';

	return jsonUnescaped(['kMDItemWhereFroms'=>trim($elvalor)]);
}
/**
 * Normaliza una fecha en formato de texto a un formato ISO 8601 (YYYY-MM-DDTHH:MM:SS).
 * Si la fecha no puede ser normalizada, devuelve una cadena vacía.
 *
 * @param string $texto Fecha en formato de texto.
 * @return string Fecha normalizada en formato ISO 8601 o cadena vacía si no se puede normalizar.
 */
function normalizarFecha(string $texto): string {
	$texto = trim($texto);
	if (empty($texto)) return '';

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
	if ($f === false) return '';

	if(strlen($texto) > 19):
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
				if($texto[22] == ':'):
					$desplazamientoHorario = substr($texto, 19, 6);
				elseif($texto[22] == '-' && is_numeric($texto[24])):
					$desplazamientoHorario = $texto[19] . str_replace('-', ':', substr($texto, 20, 6));
				elseif(is_numeric($texto[22])):
					$desplazamientoHorario = substr($texto, 19, 3);
					$desplazamientoHorario .= ':';
					$desplazamientoHorario .= substr($texto, 22, 2);
				endif;
				break;
		endswitch;
	endif;

	$f = DateTime::createFromFormat('Y-m-d\TH:i:s', $laFecha);
	if ($f === false) return '';

	if (str_starts_with($laFecha, '0000')) return '';

	return $laFecha.$desplazamientoHorario;
}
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

	if (empty($fechasNormalizadas)) return '';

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
function detectarRedSocialEnTexto(string $texto): string
{	$vdt = basename(__FILE__).' detectarRedSocialEnTexto() ';
	if (empty($texto)):
		return '';
	endif;

	$texto = mb_strtolower($texto, 'UTF-8');
	$archivoRedes = dirname(__DIR__).DIRECTORY_SEPARATOR."datos".DIRECTORY_SEPARATOR."origenes.json";
	if(is_file($archivoRedes)):
		$redes = file_get_contents($archivoRedes);
		$redes = json_decode($redes, true);
	else:
		$redes = ["Instagram"=>["instagram.", "cdninstagram.com"]];
		@file_put_contents($archivoRedes, jsonUnescaped($redes));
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
 * Obtiene las ubicaciones desde la base de datos SQLite.
 *
 * Lee los datos de ubicaciones desde un archivo SQLite combinando información
 * de las tablas 'ubicaciones' y 'cache_geo' mediante la clave de caché.
 * Cada ubicación se indexa por el hash MD5 de su nombre.
 *
 * @return array Un array asociativo donde las claves son hashes MD5 de las ubicaciones
 *               y los valores son arrays con las siguientes claves:
 *               - Location (string): Nombre de la ubicación
 *               - GPSPosition (string): Coordenadas GPS
 *               - Country (string): País
 *               - CountryCode (string): Código del país
 *               - State (string): Estado/Provincia
 *               - City (string): Ciudad
 *               Retorna un array vacío si ocurre un error o no se encuentran datos.
 *
 * @ throws E_USER_WARNING Si el archivo de base de datos no existe.
 * @ throws E_USER_WARNING Si hay error al conectar a la base de datos.
 * @ throws E_USER_WARNING Si hay error al ejecutar la consulta SQL.
 */
function obtenerUbicaciones(): array
{
	$dbFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'datos' . DIRECTORY_SEPARATOR . 'ubicaciones.sqlite';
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
 * Resuelve coordenadas geográficas a dirección (país, ciudad, estado)
 * usando Nominatim (OpenStreetMap).
 *
 * Los resultados se almacenan en cache_geo para evitar consultas repetidas.
 *
 * @param float $lat Latitud.
 * @param float $lon Longitud.
 * @return array Con claves Country, CountryCode, State, City (pueden ser null).
 */
function resolverGeoNominatim(float $lat, float $lon): array
{
	$latCache = round($lat, 3);
	$lonCache = round($lon, 3);
	$cacheKey = $latCache . ',' . $lonCache;

	$dbFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'datos' . DIRECTORY_SEPARATOR . 'ubicaciones.sqlite';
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
	$json = @file_get_contents($url, false, $context);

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

	$comando = $exiftool . ' -s -MediaDuration '.escapeshellarg($rutaReal) . ' 2>&1';
	$salida = [];
	$codigo = 0;
	exec($comando, $salida, $codigo);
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
		$info = @getimagesize($rutaMini);
		if($info !== false && $info[0] > 0 && $info[1] > 0):
			$respuesta['url'] = $rutaMini;
			$respuesta['ancho'] = $info[0];
			$respuesta['alto'] = $info[1];
			$respuesta['mime'] = $info['mime'];

			return jsonUnescaped($respuesta);
		endif;
		// Corrupto, regenerar
		@unlink($rutaMini);
	endif;

	$etiquetas = ['CoverArt', 'Picture'];
	foreach($etiquetas as $et):
		@unlink($rutaMini);

		$comando = $exiftool.' -b -'.$et.' '.escapeshellarg($rutaReal) .' > ' . escapeshellarg($rutaMini);
		$salida = [];
		$codigo = 0;
		exec($comando, $salida, $codigo);
		if($codigo !== 0):
			throw new RuntimeException("Error al obtener la imagen.", 500);
		endif;

		if(!is_file($rutaMini) || filesize($rutaMini) === 0):
			@unlink($rutaMini);
			continue;
		endif;
		
		$info = @getimagesize($rutaMini);
		if($info === false):
			@unlink($rutaMini);
			continue;
		endif;

		$respuesta['url'] = $rutaMini;
		$respuesta['ancho'] = $info[0];
		$respuesta['alto'] = $info[1];
		$respuesta['mime'] = $info['mime'];
		return jsonUnescaped($respuesta);
	endforeach;

	return jsonUnescaped($respuesta);
}
function obtenerGeoExiftool(string $coordenadas): array {
	$vdt = 'soporte.php obtenerGeoExiftool() ';
	if(empty($coordenadas)) return [];

	$exiftool = rutaEjecutable('exiftool');
	$comando = $exiftool.' -s -j -api geolocation='.escapeshellarg($coordenadas);
	$salida = [];
	$codigo = 0;
	// varDump($comando, $vdt.' $comando');
	exec($comando.' 2>&1', $salida, $codigo);
	// varDump($salida, $vdt.'$salida');
	if($codigo != 0 || $salida[0] == 'NAME'):
		$salida = implode("\n", $salida);
		//varDump($salida, $vdt.' salida fallida');
		$arreglo = json_decode($salida, true);
		if($arreglo):
			return $arreglo;
		else:
			return ['error' => 'Error al obtener datos.'];
		endif;
	endif;

	$salida = implode("\n", $salida);
	$salida = str_replace(['Geolocation', '[', ']'], '', $salida);
	$salida = json_decode($salida, true);

	if(isset($salida['SourceFile'])) unset($salida['SourceFile']);
	// varDump($salida, $vdt.'$salida');

	return $salida;
}
function guardarUbicacion(string $ubicacion, string $geo, string $hashUbicacion = ''): void{
	$vdt = 'soporte.php guardarUbicacion() ';

	if(empty($ubicacion) || empty($geo)) return;
	if(!preg_match('/^[+-]?\d+\.\d+, ?[+-]?\d+\.\d+$/', $geo)) return;

	$geo = str_replace(', ', ',', $geo);
	list($lat, $long) = explode(',', $geo);
	$lat = round($lat, 3);
	$long = round($long, 3);
	$cacheKey = $lat.','.$long;
	$archivo = dirname(__DIR__).DIRECTORY_SEPARATOR.'datos'.DIRECTORY_SEPARATOR.'ubicaciones.json';

	if(!is_file($archivo) || !is_readable($archivo)) return;

	$ubicaciones = @file_get_contents($archivo);
	$ubicaciones = @json_decode($ubicaciones, true);

	if(!$ubicaciones) return;

	if(empty($hashUbicacion)) md5($ubicacion);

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
	file_put_contents($archivo, $ubicaciones);
}

function jsonUnescaped(mixed $contenido): string|false {
	return json_encode($contenido,
		JSON_UNESCAPED_UNICODE
		| JSON_UNESCAPED_SLASHES
		| JSON_INVALID_UTF8_SUBSTITUTE
		| JSON_THROW_ON_ERROR
		| JSON_PRETTY_PRINT,
	);
}
?>