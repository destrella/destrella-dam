<?php
ob_start();
try {
	$ruta = $_POST['ruta'];
	$rutaRecibida = $_POST['ruta'];
	$ruta = expandirRuta($ruta);
} catch(Throwable $e) {
	varDump($e);
	return json_encode(['datos' => null, 'error' => 'Archivo no legible.']);
}
define('EXT_ARCHIVO', strtolower(pathinfo($ruta)['extension']));

$tipo = $_POST['tipo'] ?? '';

if($tipo == 'audio'):
	require 'guardarMetaAudio.php';
	exit;
endif;

$exiftool = rutaEjecutable('exiftool');
if($exiftool === null):
	return json_encode(['datos' => null, 'error' => 'exiftool no encontrado.']);
endif;

/* ---- NORMALIZAR MP4 FRAGMENTADO (DASH) ----
   Los vídeos DASH de Instagram son MP4 fragmentados (cajas moof/mdat)
   con la caja meta como fullbox, y exiftool se niega a escribir en
   ellos («Movie-Meta appears to be a fullbox»), incluso con -m.
   Antes de tocar metadatos, se hace remux con ffmpeg -c copy a un
   MP4 estándar, sin recodificar, y se reemplaza el original. */
if(EXT_ARCHIVO === 'mp4'):
	$esFragmentado = false;
	$fh = @fopen($ruta, 'rb');
	if($fh !== false):
		// Las cajas moof aparecen tras el moov inicial; basta revisar
		// el primer megabyte buscando el tipo de caja 'moof'.
		$inicio = fread($fh, 1048576);
		fclose($fh);
		$esFragmentado = $inicio !== false && strpos($inicio, 'moof') !== false;
	endif;
	if($esFragmentado):
		$ffmpeg = rutaEjecutable('ffmpeg');
		if($ffmpeg !== null):
			$temporal = $ruta . '.remux.mp4';
			$mtime = @filemtime($ruta);
			$comandoRemux = $ffmpeg . ' -nostdin -v error -y -i ' . escapeshellarg($ruta)
				. ' -map 0 -c copy -movflags +faststart ' . escapeshellarg($temporal) . ' 2>&1';
			$salidaRemux = [];
			$codigoRemux = 1;
			exec($comandoRemux, $salidaRemux, $codigoRemux);
			if($codigoRemux === 0 && is_file($temporal) && filesize($temporal) > 0):
				rename($temporal, $ruta);
				if($mtime !== false):
					touch($ruta, $mtime);
				endif;
			else:
				@unlink($temporal);
			endif;
		endif;
	endif;
endif;

$comando = $exiftool. ' -P -overwrite_original -charset utf8 ';
if(EXT_ARCHIVO !== 'png'):
	$comando .= '-IPTC:CodedCharacterSet=UTF8 ';
endif;

//$dumpPost = jsonUnescaped($_POST);// Guarda $_POST para revisión posterior
/* ---- FECHA, HORA, OFFSET ---- */
$fechaHora = [];
$offset = '';
if(!empty($_POST['fecha']) && preg_match("/^\d{4}-\d{2}-\d{2}$/", trim($_POST['fecha']))):

	$fechaHora[] = trim($_POST['fecha']);
	if(!empty($_POST['hora']) && preg_match("/^\d{2}:\d{2}:\d{2}$/", trim($_POST['hora']))):
		$fechaHora[] = trim($_POST['hora']);
	else:
		$fechaHora[] = '00:00:00';
	endif;
	$fechaHora = implode('T', $fechaHora);
	if(!empty($_POST['offset']) && preg_match("/^[-+]\d{2}:\d{2}$/", trim($_POST['offset']))):
		$offset = trim($_POST['offset']);
	endif;
endif;

if(!empty($fechaHora) && is_string($fechaHora)):
	$comando .= ' -allDates=' . escapeshellarg($fechaHora . $offset);
	if($tipo == 'video'):
		$escapado = escapeshellarg($fechaHora);
		$comando .=
		' -MediaCreateDate=' . $escapado.
		' -MediaModifyDate=' . $escapado.
		' -TrackCreateDate=' . $escapado.
		' -TrackModifyDate=' . $escapado;
	endif;
endif;

if(!empty($offset)):
	$escapado = escapeshellarg($offset);
	$comando .=
	' -OffsetTime=' . $escapado.
	' -OffsetTimeOriginal=' . $escapado.
	' -OffsetTimeDigitized=' . $escapado;
endif;

/* ---- TITULO ---- */
$titulo = $_POST['titulo'] ?? '';
if(!empty($titulo)):
	$comando .= ' -Title=' . escapeshellarg($_POST['titulo']);
endif;

/* ---- DESCRIPCIÓN ---- */
$descripcion = $_POST['descripcion'] ?? '';
if(!empty($descripcion)):
	$escapado = escapeshellarg($_POST['descripcion']);
	$comando .=
	' -Description=' . $escapado.
	' -LongDescription=' . $escapado.
	' -XPComment=' . $escapado;
	if($tipo == 'image'):
		$comando .=
		' -ImageDescription=' . $escapado.
		' -UserComment=' . $escapado;
	elseif($tipo == 'video'):
		$comando .= ' -StoreDescription=' . $escapado;
	endif;
endif;

/* ---- PALABRAS CLAVE ---- */
$claves = $_POST['claves'] ?? '';
if(!empty($claves)):
	$claves = explode(',', $claves);
	$claves = array_map('trim', $claves);
	$claves = array_filter($claves);
	$claves = array_unique($claves);
	$primer = true;
	foreach($claves as $clave):
		$escapado = escapeshellarg($clave);
		if($primer):
			$comando .= ' -Subject=' . $escapado;
			if(EXT_ARCHIVO !== 'png'):
				$comando .= ' -Keywords=' . $escapado;
			endif;
			$primer = false;
		else:
			$comando .=
			' -Subject+=' . $escapado;
			if(EXT_ARCHIVO !== 'png'):
				$comando .= ' -Keywords+=' . $escapado;
			endif;
		endif;
	endforeach;
	$clavesComando = implode(';', $claves);
	$comando .= ' -XPKeywords=' . escapeshellarg($clavesComando);
endif;

/* ---- COPYRIGHT ---- */
$copyright = $_POST['copyright'] ?? '';
if(!empty($copyright)):
	$escapado = escapeshellarg($copyright);
	$comando .=
	' -Copyright=' . $escapado.
	' -Rights=' . $escapado;
endif;

/* ---- UBICACIÓN ---- */
$ubicacion = $_POST['ubicacion'] ?? '';
if(!empty($ubicacion)):
	$comando .= ' -Location=' . escapeshellarg($ubicacion);
endif;

/* ---- GEOLOCALIZACIÓN ---- */
$ubicacionEncontrada = null;
$hashUbicacion = '';
$geo = $_POST['GPSPosition'] ?? '';
if(!empty($geo) && preg_match('/^[+-]?\d+\.\d+, ?[+-]?\d+\.\d+$/', $geo)):
	$geo = str_replace(', ', ',', $geo);
	list($lat, $long) = explode(',', $geo);
	$comando .=
	' -geolocate=' . escapeshellarg($geo).
	' ' . escapeshellarg('-GPSPosition=' . $lat . ' ' . $long);
elseif(!empty($ubicacion)):
	$ubis = file_get_contents(
		dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'datos' . DIRECTORY_SEPARATOR . 'ubicaciones.json'
	);
	$ubis = json_decode($ubis, true);
	$ubicacionEncontrada = false;
	$hashLocation = md5($ubicacion);
	if(is_array($ubis)):
		foreach($ubis as $u):
			if($hashLocation == $u['id']):
				// Normalizar el formato de GPSPosition (acepta "a,b", "a, b", "a b")
				$gps = trim($u['GPSPosition']);
				list($lat, $long) = preg_split('/[,\s]+/', $gps, 2);
				$comando .=
					' -geolocate=' . escapeshellarg($lat . ',' . $long) .
					' ' . escapeshellarg('-GPSPosition=' . $lat . ' ' . $long);
				$ubicacionEncontrada = true;
				break;
			endif;
		endforeach;
	endif;
endif;

/* ---- ROTACIÓN ---- */
$rotacion = intval($_POST['rotacion'] ?? 0);
$regenerarMini = false;
if($tipo == 'image'):
	if(in_array($rotacion, [0,1,2,3,4,5,6,7,8])):
		$comando .= ' -n -Orientation=' . $rotacion;
		$regenerarMini = true;
	endif;
elseif($tipo == 'video'):
	if(in_array($rotacion, [0, 90, 180, 270])):
		$comando .= ' -Rotation=' . $rotacion;
		$regenerarMini = true;
	endif;
endif;

/* ---- MAKE, MODEL, SOFTWARE ---- */
$etiquetas = ['Make', 'Model', 'Software'];
foreach($etiquetas as $e):
	$etiqueta = $_POST[strtolower($e)] ?? '';
	if(!empty($etiqueta)):
		$comando .= ' -' . $e . '=' . escapeshellarg($etiqueta);
	endif;
endforeach;

$comando .= ' '.escapeshellarg($ruta).' 2>&1';

$comandoLimpiar = $exiftool.' -P -overwrite_original -Subject= -Keywords= -XPKeywords= '.escapeshellarg($ruta).' 2>&1';

$salida = [];
$codigo = 1;
exec($comandoLimpiar .' && '.$comando, $salida, $codigo);
//$salida['varDump'] = $dumpPost;
// array_unshift($salida, $comando);
$comandoVisible = str_replace([$exiftool, RUTA_RAIZ], ['exiftool', ''], $comando);
if ($codigo !== 0):
	$status = 500;
	$salidaVisible = str_replace([$exiftool, RUTA_RAIZ], ['exiftool', ''], implode("\n", $salida));
	$respuesta = [
		'datos' => null,
		'error' => $comandoVisible."\n".$salidaVisible,
	];
else:
	$salida = array_unique($salida);
	$salida = array_map('trim', $salida);
	$status = 200;
	$salidaVisible = str_replace([$exiftool, RUTA_RAIZ], ['exiftool', ''], implode("\n", $salida));
	$respuesta = [
		'datos' => $comandoVisible."\n".$salidaVisible,
	];
endif;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

http_response_code($status);

ob_end_clean();

try {
	// Guardar claves en base de datos
	if(!is_array($claves)) $claves = [$claves];
	if (guardarClaves($claves, $rutaRecibida)):
		$respuesta['datos'] .= "\nBase de datos actualizada.";
	else:
		$respuesta['datos'] .= "\n⚠️ No se pudo actualizar la base de datos de palabras clave.";
	endif;
	if($regenerarMini):
		obtenerVistaPrevia($rutaRecibida, $tipo, true);
	endif;
	if(!empty($ubicacion) && !empty($geo) && $ubicacionEncontrada === false):
		guardarUbicacion($ubicacion, $geo, $hashUbicacion);
	endif;
} catch (Throwable $e) {
	$respuesta['error'] = $e->getMessage();
}
echo jsonUnescaped($respuesta);
?>