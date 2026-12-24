<?php
$ruta = '/Users/destrella/Music/Piezo/My Recording.m4a';
require_once dirname(__DIR__, 2) . '/funciones/soporte.php';
$ffmpeg = rutaEjecutable('ffmpeg');
if($ffmpeg === null):
	return json_encode(['datos' => null, 'error' => 'ffmpeg no encontrado.']);
endif;

$campos = ['titulo', 'artista', 'album', 'albumArtista', 'compositor', 'genero', 'año', 'pista', 'pistas', 'disco', 'discos', 'recopilacion', 'explicito'];

foreach($campos as $campo):
	$$campo = $_POST[$campo] ?? '';
endforeach;

$comando = $ffmpeg .' -hide_banner -i ' . escapeshellarg($ruta);
$m = ' -metadata ';
if($titulo !== ''):
	$comando .= $m.'title='.escapeshellarg($titulo);
endif;
if($artista !== ''):
	$comando .= $m.'artist='.escapeshellarg($artista);
endif;
if($album !== ''):
	$comando .= $m.'album='.escapeshellarg($album);
endif;
if($albumArtista !== ''):
	$comando .= $m.'album_artist='.escapeshellarg($albumArtista);
endif;
if($compositor !== ''):
	$comando .= $m.'composer='.escapeshellarg($compositor);
endif;
if($genero !== ''):
	$comando .= $m.'genre='.escapeshellarg($genero);
endif;
if($año !== ''):
	$comando .= $m.'date='.escapeshellarg($año);
endif;
if($pista !== ''):
	if($pistas != ''):
		$comando .= $m.'track='.escapeshellarg($pista.'/'.$pistas);
	else:
		$comando .= $m.'track='.escapeshellarg($pista);
	endif;
endif;
if($disco !== ''):
	if($discos != ''):
		$comando .= $m.'disc='.escapeshellarg($disco.'/'.$discos);
	else:
		$comando .= $m.'disc='.escapeshellarg($disco);
	endif;
endif;
if($recopilacion !== ''):
	$comando .= $m.'compilation=1';
endif;
if($explicito !== ''):
	$comando .= $m.'rating=1';
endif;

$info = pathinfo($ruta);
$tmp = $info['dirname'].DIRECTORY_SEPARATOR.$info['filename'].'-tmp.'.$info['extension'];
if(is_file($tmp)):
	@unlink($tmp);
endif;
$comando .= ' -c copy '.escapeshellarg($tmp).' 2>&1';

$salida = [];
$codigo = 0;
exec($comando, $salida, $codigo);

$salidaVisible = str_replace([$ffmpeg, RUTA_RAIZ], ['ffmpeg', ''], implode("\n", $salida));
if($codigo !== 0):
	$status = 500;
	$respuesta = jsonUnescaped(['datos' => null, 'error' => $salidaVisible]);
	if(is_file($tmp)):
		@unlink($tmp);
	endif;
else:
	$status = 200;
	$comandoVisible = str_replace([$ffmpeg, RUTA_RAIZ], ['ffmpeg', ''], $comando);
	$respuesta = jsonUnescaped([
		'datos' => $comandoVisible."\n".$salidaVisible,
	]);
	@unlink($ruta);
	@rename($tmp, $ruta);
endif;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

http_response_code($status);

ob_end_clean();
echo $respuesta;

varDump($comando, '['.__LINE__.'] $comando');
varDump($salida, '['.__LINE__.'] $salida');
?>