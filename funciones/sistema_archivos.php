<?php
const CLAVES_ORDEN_VALIDAS = [
	'ruta', 'rutaNombre', 'rutaReal', 'nombreBase', 'nombreArchivo',
	'tipo', 'peso', 'modificacion', 'creacion', 'extension',
];
const EXT_IMAGENES = ["jpg", "jpeg", "png", "gif", "bmp", "webp", "svg", "tiff", "ico", "heic", "avif", "psd", "tga", "jp2", "pict", "qtif", "sgi"];
const EXT_AUDIOS = ["mp3", "wav", "aac", "flac", "ogg", "m4a", "wma", "aiff", "opus"];
const EXT_VIDEOS = ["mp4", "avi", "mkv", "mov", "wmv", "flv", "webm", "m4v", "3gp", "3g2", "qt", "mts", "ts", "apng", "asf", "av1", "mpeg", "ogv", "swf"];
const EXT_APPS = ["app", "sh", "exe"];
define("CACHE_DIR", dirname(__DIR__) . DIRECTORY_SEPARATOR . '.cache');
define("CACHE_MINIS", dirname(__DIR__) . DIRECTORY_SEPARATOR . '.minis');

if(!is_dir(CACHE_DIR)) mkdir(CACHE_DIR, 0777, true);
if(!is_dir(CACHE_MINIS)) mkdir(CACHE_MINIS, 0777, true);

function obtenerContenido(
	string $ruta = RUTA_RAIZ,
	bool $incluirArchivos = true,
	bool $incluirDirectorios = true,
	bool $incluirOcultos = false,
	string $ordenar = 'nombreArchivo',
	bool $ascendente = true,
	string $raiz = RUTA_RAIZ,
): string {
	// 1. Resolver y validar la raíz permitida
	$raizReal = realpath($raiz);
	if ($raizReal === false || !is_dir($raizReal)) {
		throw new RuntimeException("RUTA_RAIZ inválida o inaccesible: {$raiz}", 500);
	}

	// 2. Resolver y validar la ruta solicitada
	$ruta = trim($ruta);
	$rutaReal = expandirRuta($ruta, $raiz);
	if ($rutaReal === null) {
		throw new RuntimeException("Ruta fuera de la raíz permitida o no resoluble: {$ruta}", 404);
	}

	// 2b. Validar que la ruta expandida existe y es un directorio
	if (!is_dir($rutaReal)) {
		throw new RuntimeException("La ruta no es un directorio: {$ruta}", 400);
	}
	if (!is_readable($rutaReal)) {
		throw new RuntimeException("El directorio no es legible: {$ruta}", 403);
	}

	// 3. Iterator
	try {
		$iterator = new FilesystemIterator($rutaReal, FilesystemIterator::SKIP_DOTS);
	} catch (UnexpectedValueException $e) {
		throw new RuntimeException("No se puede leer el directorio: {$ruta}", 500, $e);
	}

	$contenido = [];

	/** @var SplFileInfo $archivo */
	foreach ($iterator as $archivo) {
		$nombre = $archivo->getFilename();

		if (!$incluirOcultos && str_starts_with($nombre, '.')) continue;

		$esDir = $archivo->isDir();
		if (!$incluirArchivos && !$esDir)     continue;
		if (!$incluirDirectorios && $esDir)   continue;
		if (!$archivo->isReadable())          continue;

		$rutaNombre = $real = $archivo->getPathname();
		if ($archivo->isLink()):
			try {
				$real = $archivo->getRealPath();
				if ($real === false) {
					// Symlink roto, bucle, o inaccesible
					continue;
				}
				// Verificación clave: symlinks (o cualquier entrada) que apunten fuera
				// Mismo helper de contención que usa expandirRuta
				if (!rutaDentroDeRaiz($real, $raizReal)) continue;
			} catch (RuntimeException) {
				// Archivo eliminado entre la iteración y el stat
				continue;
			}
		endif;

		try {
			$tamano = $esDir ? null : $archivo->getSize();
			$mtime  = $archivo->getMTime();
		} catch(RuntimeException) {
			// Archivo eliminado entre la iteración y el stat
			continue;
		}

		$tipo = $archivo->getType();
		$extension = $archivo->getExtension();
		$extMin = strtolower($extension);
		$dimensiones = $duracion = '';
		if($archivo->isFile()):
			// Ajustar "tipo" para reflejar tipos de archivo
			if(in_array($extMin, EXT_IMAGENES)):
				$tipo = 'image';
				// Obtener dimensiones
				$imagenInfo = getimagesize($rutaNombre);
				if($imagenInfo):
					$dimensiones = number_format($imagenInfo[0]) . '×' . number_format($imagenInfo[1]);
				endif;
			elseif(in_array($extMin, EXT_VIDEOS)):
				$tipo = 'video';
				// Obtener información
				/* FFPROBE: Muy lento en directorios enormes (~12,500 elementos)
				$videoInfo = obtenerInformacionVideo($rutaNombre);
				if($videoInfo):
					$dimensiones = number_format($videoInfo['ancho']) . '×' . number_format($videoInfo['alto']);
					$duracion = $videoInfo['duracion'];
				endif;
				*/
			elseif(in_array($extMin, EXT_AUDIOS)):
				$tipo = 'audio';
			elseif(in_array($extMin, EXT_APPS)):
				$tipo = 'exec';
			endif;
		elseif($archivo->isDir()):
			if(in_array($extMin, EXT_APPS)):
				$tipo = 'exec';
			endif;
			// Borra la extensión para evitar conflictos en directorios
			$extension = '';
		endif;

		// Obtener fecha de creacion (MUY LENTO)
		$fechaCreacion = null;
		//$fechaCreacion = leerFechaCreacion($real);

		// Envia rutas relativas por la API
		$rutaNombre = str_replace([RUTA_RAIZ . DIRECTORY_SEPARATOR, $rutaReal . DIRECTORY_SEPARATOR], '', $rutaNombre);

		$contenido[] = [
			'ruta'          => $archivo->getPath(),
			'rutaNombre'    => $rutaNombre,
			'rutaReal'      => $real,
			'nombreBase'    => pathinfo($nombre, PATHINFO_FILENAME),
			'nombreArchivo' => $nombre,
			'tipo'          => $tipo,
			'peso'          => $tamano,
			'dimensiones'   => $dimensiones,
			'modificacion'  => $mtime === false ? null : $mtime,
			'creacion'      => $fechaCreacion,
			'extension'     => $extension,
		];
	}

	// 4. Ordenamiento
	if (!in_array($ordenar, CLAVES_ORDEN_VALIDAS, true)) {
		$ordenar = 'nombreArchivo';
	}

	usort($contenido, static function (array $a, array $b) use ($ordenar, $ascendente): int {
		$va = $a[$ordenar];
		$vb = $b[$ordenar];

		// nulls siempre al final, sin importar la dirección
		if ($va === null && $vb === null) return 0;
		if ($va === null)                 return 1;
		if ($vb === null)                 return -1;

		if (is_int($va) && is_int($vb)) {
			$cmp = $va <=> $vb;
		} else {
			$cmp = strnatcasecmp((string) $va, (string) $vb);
		}

		return $ascendente ? $cmp : -$cmp;
	});

	return json_encode(
		[
			'contenido' => $contenido,
			'total' => count($contenido)
		],
		JSON_UNESCAPED_UNICODE
		| JSON_UNESCAPED_SLASHES
		| JSON_INVALID_UTF8_SUBSTITUTE
		| JSON_THROW_ON_ERROR
	);
}

function obtenerVistaPrevia(
	string $ruta,
	string $tipoSolicitado = 'image',
	bool $recrear = false,
	string $cacheDir = CACHE_MINIS,
	string $raiz = RUTA_RAIZ,
): string {
	$ruta = trim($ruta);
	// 1. Resolver y validar la ruta solicitada
	$rutaReal = expandirRuta($ruta, $raiz);
	if ($rutaReal === null):
		throw new RuntimeException("Ruta no resoluble: {$ruta}", 404);
	endif;

	// 2. Validar que la ruta expandida existe y es un archivo
	if (!is_file($rutaReal)):
		throw new RuntimeException("La ruta no es un archivo: {$ruta}", 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El archivo no es legible: {$ruta}", 403);
	endif;

	$redimensionar = true;
	if($cacheDir === CACHE_DIR):
		$redimensionar = false;
	endif;

	$nombreMini = crearHash($ruta);
	$rutaMini = $cacheDir . DIRECTORY_SEPARATOR . $nombreMini;
	$aBorrar = dirname(__DIR__) . '/';
	// 3. Comprueba se haya solicitado de una imagen, video o audio
	if($tipoSolicitado == 'audio'):
		$respuesta = json_decode(obtenerVistaPreviaAudio($rutaReal, $rutaMini), true);
		$respuesta['url'] = str_replace($aBorrar, '', $respuesta['url']);
		$respuesta = ['contenido' => $respuesta];
		return jsonUnescaped($respuesta);
	elseif($tipoSolicitado != 'image' && $tipoSolicitado != 'video'):
		throw new RuntimeException("El archivo debe ser una imagen o video: {$ruta}", 422);
	endif;

	$respuesta = [
		'url' => '',
		'ancho' => '',
		'alto' => '',
		'mime' => '',
		'duracion' => null,
		'duracion_legible' => null,
	];

	$tmpPng = false;

	// Obtener información multimedia
	$mediaInfo = obtenerMediaInfo($rutaReal, $tipoSolicitado);

	// Obtener claves para guardar en base de datos
	$datos = json_decode(leerExiftool($rutaReal), true);
	if($datos && isset($datos[0]['Subject']) && !empty($datos[0]['Subject'])):
		if(!is_array($datos[0]['Subject'])):
			$claves = [$datos[0]['Subject']];
		else:
			$claves = $datos[0]['Subject'];
		endif;
		$claves = array_values(array_unique(array_filter(
			array_map('strval', $claves),
			fn($c) => $c !== ''
		)));
		if(!empty($claves)):
			guardarClaves($claves, $ruta);
		endif;
	endif;

	if($mediaInfo && !array_key_exists('error', $mediaInfo)):
		$respuesta['mime'] = $mediaInfo['mime'];
		$respuesta['ancho_original'] = $mediaInfo[0];
		$respuesta['alto_original'] = $mediaInfo[1];
		$respuesta['duracion'] = $mediaInfo['duracion'] ?? null;
		$respuesta['duracion_legible'] = $mediaInfo['duracion_legible'] ?? null;
		if(isset($mediaInfo['duracion']) && !empty($mediaInfo['duracion']) && $mediaInfo[0] == 0):
			// Archivo de video sin stream de video
			$respuesta = ['contenido' => $respuesta];
			return jsonUnescaped($respuesta);
		endif;
	else:
		if(array_key_exists('error', $mediaInfo)):
			$mensajeError = implode("\n", $mediaInfo['error']);
			$mensajeError = str_replace(getenv("HOME").'/', '', $mensajeError);
			throw new RuntimeException($mensajeError, 500);
		endif;
	endif;

	// Si ya existe la miniatura y no se necesita recrear se toma la actual
	if(!$recrear):
		$recrear = esHashObsoleto($nombreMini)??$recrear;
	endif;
	//$recrear = true;

	if(is_file($rutaMini)
	&& is_readable($rutaMini)
	&& !$recrear):
		// Comparar tiempos de modificacion para actualizar dimensiones si es necesario (??)
		if(str_ends_with($rutaMini, filemtime($rutaReal))):
			$miniInfo = getimagesize($rutaMini);
			$respuesta['url'] = str_replace($aBorrar, '', $rutaMini);
			$respuesta['ancho'] = $miniInfo[0];
			$respuesta['alto'] = $miniInfo[1];

			$respuesta = ['contenido' => $respuesta];
			return jsonUnescaped($respuesta);
		endif;
	endif;

	// PROCESO DE GENERACIÓN DE IMAGENES
	// DEPENDIENTE DEL FORMATO [image | video]
	$formatoActual = '';
	if(!$mediaInfo):
		$puedeEscalar = false;
		$nuevasDimensiones = [];
		$respuesta['mime'] = mime_content_type($rutaReal) ?? '';
		$formatoActual = explode('/', $respuesta['mime'])[1];
	else:
		$puedeEscalar = true;
		$formatoActual = explode('/', $mediaInfo['mime'])[1];
		$respuesta['mime'] = $mediaInfo['mime'];
		if($redimensionar):
			$nuevasDimensiones = dimensionesMiniatura($mediaInfo[0], $mediaInfo[1]);
			$respuesta['ancho'] = $nuevasDimensiones[0];
			$respuesta['alto'] = $nuevasDimensiones[1];
		else:
			$nuevasDimensiones = [$mediaInfo[0], $mediaInfo[1]];
			$respuesta['ancho'] = $mediaInfo[0];
			$respuesta['alto'] = $mediaInfo[1];
		endif;
		if(array_key_exists('duracion', $mediaInfo) && !empty($mediaInfo['duracion'])):
			$respuesta['duracion'] = $mediaInfo['duracion'];
			$respuesta['duracion_legible'] = $mediaInfo['duracion_legible'];
		endif;
	endif;

	// Si es video primero hay que extraer el frame
	$desdeVideo = FALSE;
	if($tipoSolicitado == 'video'):
		if(!generarPosterVideo($mediaInfo, $rutaReal, $rutaMini)):
			throw new RuntimeException("Sin stream de video en archivo.", 422);
		endif;
		$rutaPng = $rutaMini . '.png';
		$tmpPng = true;
		$formatoActual = 'png';
		$desdeVideo = TRUE;
	endif;

	// Convertir directo a avif con gd
	$convertido = convertirImgConGd(($rutaPng??$rutaReal), $rutaMini, $nuevasDimensiones, 'avif', $recrear);
	$convertido = json_decode($convertido, true);
	if(is_array($convertido) && $convertido['datos']):
		if($tmpPng):
			@unlink($rutaPng);
		endif;
		$respuesta['url'] = str_replace($aBorrar, '', $rutaMini);
		$respuesta = ['contenido' => $respuesta];
		return jsonUnescaped($respuesta);
	endif;

	// Si el formato no fue soportado por gd, ej.: HEIC
	// Convierte la imagen a PNG con sips
	$fuenteSips = ($desdeVideo && is_file($rutaPng)) ? $rutaPng : $rutaReal;
	$rutaPng = $rutaMini . '.png';
	$rutaCreada = convertirImgConSips($fuenteSips, $rutaPng, $nuevasDimensiones, 'png', true);
	$rutaCreada = json_decode($rutaCreada, true);
	if (!$rutaCreada):
		throw new RuntimeException('No se pudo convertir con sips: '.$ruta, 500);
	elseif(is_array($rutaCreada) && array_key_exists('error', $rutaCreada)):
		throw new RuntimeException('No se pudo convertir con sips: '.$rutaCreada['error'], 500);
	endif;
	$rutaPng = $rutaCreada['datos'];
	$tmpPng = true;

	// Si antes no se obtuvo informacion, se intenta de nuevc
	if(!$mediaInfo):
		$mediaInfo = obtenerMediaInfo($rutaPng);
		// Dejamos la comprobación por cualquier cosa
		if($mediaInfo):
			if($redimensionar):
				$nuevasDimensiones = dimensionesMiniatura($mediaInfo[0], $mediaInfo[1]);
			else:
				$nuevasDimensiones = [$mediaInfo[0], $mediaInfo[1]];
			endif;
		endif;
	endif;

	if(!$nuevasDimensiones):
		$nuevasDimensiones = [];
		$respuesta['ancho'] = $mediaInfo[0];
		$respuesta['alto'] = $mediaInfo[1];
	endif;

	// Si ya escaló, ya no hay que mandar las nuevas dimensiones
	// Si se extrajo de video, aún no ha sido escalada
	if($puedeEscalar && $tmpPng && !$desdeVideo):
		$nuevasDimensiones = [];
	endif;

	// Segundo intento: Convertir directo a avif con gd
	$convertido = convertirImgConGd(($rutaPng), $rutaMini, $nuevasDimensiones, 'avif', $recrear);
	$convertido = json_decode($convertido, true);
	if(is_array($convertido) && $convertido['datos']):
		if($tmpPng):
			@unlink($rutaPng);
		endif;
		$respuesta['url'] = str_replace($aBorrar, '', $rutaMini);
		$respuesta = ['contenido' => $respuesta];
		return jsonUnescaped($respuesta);
	endif;

	throw new RuntimeException('No se pudo crear la miniatura: '.$ruta, 500);
}
function obtenerMetadatos (string $ruta): string {
	$vdt = 'sistema_archivos.php obtenerMetadata() ';
	$ruta = expandirRuta($ruta);
	if(!$ruta || !is_file($ruta) || !is_readable($ruta)) throw new RuntimeException("No se pudo encontrar el archivo.", 404);

	$datos = json_decode(leerExiftool($ruta), true);
	//varDump($datos, $vdt.'$datos');
	if(isset($datos['error'])):
		$error = implode("\n", $datos['error']);
		$error = json_decode($error, true);
		$error = $error[0]['Error'];
		//varDump($error, $vdt.'$error');
		return jsonUnescaped(['contenido' => null, 'error' => $error]);
		throw new RuntimeException("Error al leer los metadatos: " . $error, 500);
	endif;
	//varDump($datos, 'obtenerMetadatos() $datos');

	if(isset($datos[0]['SourceFile'])):
		$datos[0]['SourceFile'] = str_replace(RUTA_RAIZ, '', $datos[0]['SourceFile']);
	endif;
	if(isset($datos[0]['Directory'])):
		$datos[0]['Directory'] = str_replace(RUTA_RAIZ, '', $datos[0]['Directory']);
	endif;

	/* ---- Fecha ---- */
	$fechasCrudas = [];
	if(isset($datos[0]['DateTimeOriginal'])) $fechasCrudas[] = $datos[0]['DateTimeOriginal'];
	if(isset($datos[0]['CreateDate'])) $fechasCrudas[] = $datos[0]['CreateDate'];
	if(isset($datos[0]['TrackCreateDate'])) $fechasCrudas[] = $datos[0]['TrackCreateDate'];
	if(isset($datos[0]['FileName'])):
		$fechasCrudas[] = $datos[0]['FileName'];
	endif;

	$masAntigua = fechaMasAntigua($fechasCrudas);
	$datoArtist = $copyrightSugerido = '';
	if(!empty($masAntigua)):
		$datos[0]['CreateDateSugerido'] = substr($masAntigua, 0, 19);
		$copyrightSugerido = '©' . substr($masAntigua, 0, 4) . ' ';
		if(strlen($masAntigua) > 19):
			$datos[0]['OffsetTimeSugerido'] = substr($masAntigua, 19);
		endif;
		if(isset($datos[0]['Artist'])):
			$datoArtist = $datos[0]['Artist'];
		endif;
	endif;

	/* ---- Coincidencias de textos ---- */
	$datoNombre = '';
	$reemplazos = json_decode(file_get_contents(dirname(__DIR__).DIRECTORY_SEPARATOR.'datos'.DIRECTORY_SEPARATOR.'nombres.json'), true);
	foreach($reemplazos as $r):
		$palabras = explode(',', $r[0]);
		foreach($palabras as $p):
			if(strpos($datos[0]['FileName'], $p) !== FALSE && isset($r[1])):
				$datoNombre = $r[1];
				break 2;
			endif;
		endforeach;
	endforeach;
	unset($reemplazos);

	/* ---- Copyright / Nombre ---- */
	if(!empty($copyrightSugerido)):
		if(!empty($datoNombre)):
			$datos[0]['CopyrightSugerido'] = $copyrightSugerido.str_replace(',', ' ', $datoNombre);
			$datos[0]['NombreSugerido'] = $datoNombre;
		elseif(!empty($datoArtist)):
			$datos[0]['CopyrightSugerido'] = $copyrightSugerido.$datoArtist;
		endif;
	endif;

	/* ---- Descripción ---- */
	$sugerenciaDescription = [];
	
	$etiquetas = ['ImageDescription', 'UserComment', 'XPComment', 'Description', 'Comment', 'XPKeywords'];
	foreach($etiquetas as $et):
		if(isset($datos[0][$et])):
			if ($et == 'XPKeywords'):
				if (str_starts_with($datos[0][$et], 'https://www.instagram.com/p/')):
					$sugerenciaDescription[] = $datos[0][$et];
					continue;
				else:
					continue;
				endif;
			endif;

			$vals = explode("\n", $datos[0][$et]);
			$sugerenciaDescription = array_merge($sugerenciaDescription, $vals);
		endif;
	endforeach;

	$sugerenciaDescription = array_map("trim", $sugerenciaDescription);
	$sugerenciaDescription = array_unique($sugerenciaDescription);

	if(isset($datos[0]['Description'])):
		$existente = preg_replace('/[\r\n]/', '∎', $datos[0]['Description']);
		$sugerente = implode('∎', $sugerenciaDescription);
		//varDump($existente, $vdt.'$existente');
		//varDump($sugerente, $vdt.'$sugerente');
		$existente === $sugerente;
		// Evita "sugerir" lo que ya existe
		$sugerenciaDescription = [];
	endif;

	$sugerenciaDescription = implode(PHP_EOL, $sugerenciaDescription);
	if(!empty($sugerenciaDescription)):
			$datos[0]['DescriptionSugerido'] = $sugerenciaDescription;
	endif;

	/* ---- Palabras clave ---- */
	$sugerenciaClaves = [];
	if(!empty($datoNombre)):
		foreach(explode(',', $datoNombre) as $kNombre):
			$sugerenciaClaves[] = trim($kNombre);
		endforeach;
	endif;

	$etiquetas = ['Keywords', 'Subject', 'XPKeywords'];
	foreach($etiquetas as $et):
		if(isset($datos[0][$et])):
			if(is_string($datos[0][$et])):
				if(!str_starts_with($datos[0][$et], 'https://www.instagram.com/p/')):
					$vals = explode(';', $datos[0][$et]);
					$sugerenciaClaves = array_merge($sugerenciaClaves, $vals);
				endif;
				continue;
			endif;
			$sugerenciaClaves = array_merge($sugerenciaClaves, $datos[0][$et]);
		endif;
	endforeach;
	$sugerenciaClaves = array_map("trim", $sugerenciaClaves);
	$sugerenciaClaves = array_unique($sugerenciaClaves);

	if(isset($datos[0]['Subject'])):
		$existente = $datos[0]['Subject'];
		//varDump($existente, '$existente');
		if(is_array($existente)):
			sort($existente);
		else:
			$existente = [$existente];
		endif;
		sort($sugerenciaClaves);
		// varDump($existente, $vdt.'$existente');
		// varDump($sugerenciaClaves, $vdt.'$sugerente');
		if($existente == $sugerenciaClaves):
		// Evita "sugerir" lo que ya existe
			$sugerenciaClaves = [];
		endif;
	endif;

	if(!empty($sugerenciaClaves)):
		$datos[0]['KeywordsSugerido'] = $sugerenciaClaves;
	endif;

	/* ---- Location ---- */
	if(isset($datos[0]['Location'])):
		if(!isset($datos[0]['GPSPosition'])):
			// intenta leer de la cache
			$ubis = file_get_contents(dirname(__DIR__).DIRECTORY_SEPARATOR.'datos'.DIRECTORY_SEPARATOR.'ubicaciones.json');
			$ubis = json_decode($ubis, true);
			$hashLocation = md5($datos[0]['Location']);
			foreach($ubis as $u):
				if($hashLocation == $u['id']):
					$datos[0]['GPSPositionSugerido'] = $u['GPSPosition'];
					$datos[0]['GPSLocationSugerido'] = $u['Location'];
					break;
				endif;
			endforeach;
		endif;
	endif;

	/* ---- Geolocalización ---- */
	if(isset($datos[0]['GPSPosition'])):
		if(!isset($datos[0]['CountryCode'])):
			// Obtener desde la api de exitool
			$infoGeo = obtenerGeoExiftool($datos[0]['GPSPosition']);
			$datos[0]['CitySugerido'] = $infoGeo['City'];
			$datos[0]['StateSugerido'] = $infoGeo['Region'];
			$datos[0]['CountrySugerido'] = $infoGeo['Country'];
			$datos[0]['CountryCodeSugerido'] = $infoGeo['CountryCode'];
		endif;
	elseif(isset($datos[0]['GPSPositionSugerido'])):
		// Obtener desde la api de exitool
		$infoGeo = obtenerGeoExiftool($datos[0]['GPSPositionSugerido']);
		$datos[0]['CitySugerido'] = $infoGeo['City'];
		$datos[0]['StateSugerido'] = $infoGeo['Region'];
		$datos[0]['CountrySugerido'] = $infoGeo['Country'];
		$datos[0]['CountryCodeSugerido'] = $infoGeo['CountryCode'];
	endif;

	/* ---- kMDItemWhereFroms ---- */
	$extendido = json_decode(leerMetadatoExtendido($ruta), true);
	if($extendido && is_array($extendido) && !empty($extendido) && !isset($extendido['error'])):
		$datos[0] = array_merge($extendido, $datos[0]);
		$socialModel = detectarRedSocialEnTexto($extendido['kMDItemWhereFroms']);
		if (!empty($socialModel)):
			$datos[0]['ModelSugerido'] = $socialModel;
			$datos[0]['MakeSugerido'] = 'Red social';
		endif;
	endif;

	$datos = ['contenido' => $datos[0]];

	return json_encode($datos);
}
function archivarMedia(string $origen): string {
	$vdt = basename(__FILE__).' archivarMedia() ';
	$mensaje = [];
	$origen = trim($origen);
	$origenReal = expandirRuta($origen);
	if(!$origenReal) throw new RuntimeException("Ruta no resoluble: {$origen}", 404);
	if(!is_file($origenReal)) throw new RuntimeException("El origen no es un archivo: {$origen}", 400);
	if(!is_readable($origenReal)) throw new RuntimeException("El archivo no es legible: {$origen}", 403);

	$datos = json_decode(leerExiftool($origenReal), true);
	//varDump($datos, $vdt.'$datos');
	if(isset($datos['error'])):
		$error = implode("\n", $datos['error']);
		$error = json_decode($error, true);
		$error = $error[0]['Error'];
		//varDump($error, $vdt.'$error');
		return jsonUnescaped(['contenido' => null, 'error' => $error]);
		throw new RuntimeException("Error al leer los metadatos: " . $error, 500);
	endif;
	//varDump($datos, 'obtenerMetadatos() $datos');

	if(!isset($datos[0]['CreateDate']) && !isset($datos[0]['TrackCreateDate'])):
		throw new RuntimeException("El archivo no está fechado: {$origen}", 422);
	endif;

	$fecha = $datos[0]['CreateDate'] ?? $datos[0]['TrackCreateDate'] ?? '0000-00-00T00:00:00';

	if ($fecha == '0000-00-00T00:00:00'):
		throw new RuntimeException("El archivo no está fechado: {$origen}", 422);
	endif;
	$meses = [null, 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

	if(strpos($fecha,'T') !== false):
		list($año, $mes, $dia) = explode('-', explode('T', $fecha)[0]);
	else:
		list($año, $mes, $dia) = explode(':', explode(' ', $fecha)[0]);
	endif;
	$destino = implode(DIRECTORY_SEPARATOR, ['Media', 'Feed', $año, $mes.'-'.$meses[ltrim($mes, '0')], $dia, basename($origen)]);
	//varDump($destino, $vdt.__LINE__.' $destino');
	$mensaje = moverArchivo($origen, $destino);

	return $mensaje;
}
function moverArchivo(string $origen, string $destino): string {
	$vdt = basename(__FILE__).' moverArchivo() ';
	$mensaje = [];

	$origen = trim($origen);
	$origenReal = expandirRuta($origen);
	if(!$origenReal) throw new RuntimeException("Ruta no resoluble: {$origen}", 404);
	if(!is_file($origenReal)) throw new RuntimeException("El origen no es un archivo: {$origen}", 400);
	if(!is_readable($origenReal)) throw new RuntimeException("El archivo no es legible: {$origen}", 403);
	if(strpos($destino, '..') !== false) throw new RuntimeException("Ruta destino irresoluble: {$destino}", 500);

	$origen = str_replace(RUTA_RAIZ.DIRECTORY_SEPARATOR, '', $origen);
	if (str_starts_with($destino, RUTA_RAIZ)):
		$destino = ltrim(substr($destino, strlen(RUTA_RAIZ)), DIRECTORY_SEPARATOR);
	endif;

	if (str_starts_with($origen, '~/')) $origen = substr($origen, 2);
	if (str_starts_with($destino, '~/')) $destino = substr($destino, 2);

	if(!str_starts_with($destino, RUTA_RAIZ)):
		if(str_starts_with($destino, '/')):
			throw new RuntimeException("Ruta destino irresoluble: {$destino}", 500);
		else:
			$destinoReal = RUTA_RAIZ.DIRECTORY_SEPARATOR.$destino;
		endif;
	endif;

	$hashOrigen = crearHash($origen);
	$miniOrigen = CACHE_MINIS . DIRECTORY_SEPARATOR . $hashOrigen;

	if(basename($origen) !== basename($destino)):
		// No existe nombre de archivo, hay que agregarlo
		$destino = rtrim($destino, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.basename($origen);
		$destinoReal = RUTA_RAIZ.DIRECTORY_SEPARATOR.$destino;
	endif;
	$directorioDestino = dirname($destinoReal);

	if($origenReal === $destinoReal) throw new RuntimeException("El destino es el mismo que el origen: ".$destino, 500);

	if(!is_dir($directorioDestino) && !mkdir($directorioDestino, 0755, true)):
		throw new RuntimeException("No se pudo crear el directorio destino: ".dirname($destino), 500);
	endif;

	if(!rename($origenReal, $destinoReal)):
		if(copy($origenReal, $destinoReal)):
			if(!unlink($origenReal)):
				$mensaje['salida'] = "Archivo {$destino} creado. No se pudo borrar el original {$origen}";
			endif;
		else:
			throw new RuntimeException("No se pudo mover el archivo: {$origen}", 500);
		endif;
	endif;

	// Actualizar entrada en base de datos si existe
	$mensajeCatalogo = "\nCatálogo actualizado.";
	try { !actualizarRutas($origen, $destino); }
	catch(Throwable $e) {
		$mensajeCatalogo = "\n⚠️ No se pudo actualizar el catálogo.";
	}

	$mensajeMiniatura = "\nMiniatura actualizada.";
	if(is_file($miniOrigen)):
		$hashDestino = crearHash($destino);
		$miniDestino = CACHE_MINIS . DIRECTORY_SEPARATOR . $hashDestino;
		try {renombrarArchivoFS($miniOrigen, $miniDestino);}
		catch (Throwable $e) { $mensajeMiniatura = "\n⚠️ No se pudo actualizar la miniatura: {$e->getMessage()}";}
	endif;

	if(!isset($mensaje['salida'])):
		$mensaje['salida'] = 'Archivo movido con éxito: ' . $destino . $mensajeCatalogo . $mensajeMiniatura;
	endif;

	return jsonUnescaped($mensaje);
}
function renombrarArchivoFS(string $origenReal, string $destinoReal): void {
	if (!rename($origenReal, $destinoReal)):
		if (copy($origenReal, $destinoReal)):
			if (!unlink($origenReal)):
				throw new RuntimeException("Archivo {$destinoReal} creado. No se pudo borrar el original {$origenReal}");
			endif;
		else:
			throw new RuntimeException("No se pudo renombrar el archivo: {$origenReal}", 500);
		endif;
	endif;
}
function renombrarArchivo(string $origen, string $nuevoNombre): string {
	$vdt = basename(__FILE__).' renombrarArchivo() ';
	$origen = trim($origen);
	$origenReal = expandirRuta($origen);

	if(!$origenReal) throw new RuntimeException("Ruta no resoluble: {$origen}", 404);
	if(!is_file($origenReal)) throw new RuntimeException("El origen no es un archivo: {$origen}", 400);
	if(!is_readable($origenReal)) throw new RuntimeException("El archivo no es legible: {$origen}", 403);

	$origen = ltrim(str_replace(RUTA_RAIZ.DIRECTORY_SEPARATOR, '', $origen), '~/');

	$nuevoNombre = trim($nuevoNombre);
	$nuevoNombreReal = dirname($origenReal) . DIRECTORY_SEPARATOR . basename($nuevoNombre);

	if($origenReal === $nuevoNombreReal) throw new RuntimeException("El nuevo nombre es el mismo que el original: ".basename($nuevoNombre), 422);

	$hashOrigen = crearHash($origen);
	try {
		renombrarArchivoFS($origenReal, $nuevoNombreReal);
	} catch (Throwable $e) {
		return jsonUnescaped(["salida"=>null, "error"=>"No se pudo renombrar el archivo. {$e->getMessage()}"]);
	}

	// Actualizar entrada en base de datos si existe
	$nuevoNombre = str_replace(RUTA_RAIZ.DIRECTORY_SEPARATOR, '', $nuevoNombreReal);
	// Actualizar entrada en base de datos si existe
	$mensajeCatalogo = "\nCatálogo actualizado.";
	try {
		actualizarRutas($origen, $nuevoNombre);
	} catch (Throwable $e) {
		$mensajeCatalogo = "\n{$e->getMessage()}";
	}



	$mensajeMiniatura = "";
	$miniOrigen = CACHE_MINIS . DIRECTORY_SEPARATOR . $hashOrigen;
	if(is_file($miniOrigen)):
		$nuevaRuta = dirname($origen) .DIRECTORY_SEPARATOR . basename($nuevoNombre);
		$hashDestino = crearHash($nuevaRuta);
		$miniDestino = CACHE_MINIS . DIRECTORY_SEPARATOR . $hashDestino;
		try {renombrarArchivoFS($miniOrigen, $miniDestino);}
		catch (Throwable $e) { $mensajeMiniatura = "\n⚠️ No se pudo actualizar la miniatura: {$e->getMessage()}";}
		$mensajeMiniatura = "\nMiniatura actualizada.";
	endif;

	return jsonUnescaped(['salida' => "Archivo renombrado con éxito: {$nuevoNombre}{$mensajeCatalogo}{$mensajeMiniatura}"]);
}
function guardarFrame(string $ruta, string $destino): string {

	// 1) Validar ruta destino
	$origen = expandirRuta($ruta) ?? '';
	if (!$origen) throw new RuntimeException("Ruta no resoluble: {$ruta}", 404);
	if (!is_file($origen)) throw new RuntimeException("El origen no es un archivo: {$ruta}", 400);
	$rutaDestino = dirname($origen).DIRECTORY_SEPARATOR.basename($destino);

	// 2) Validar extensión
	$ext = strtolower(pathinfo($destino, PATHINFO_EXTENSION));
	if (!in_array($ext, ['avif', 'png', 'webp', 'jpg', 'jpeg'], true)):
		throw new RuntimeException('Extensión no permitida: ' . $ext, 400);
	endif;

	// 3) Validar upload
	if (!isset($_FILES['frame']) || $_FILES['frame']['error'] !== UPLOAD_ERR_OK):
		throw new RuntimeException('No se recibió el frame o hubo un error de subida', 400);
	endif;

	// 4) Directorio destino debe existir (es el mismo del video)
	$dir = dirname($rutaDestino);
	if(!is_dir($dir)):
		throw new RuntimeException('El directorio destino no existe', 400);
	endif;

	// 5) Mover el archivo
	if (!move_uploaded_file($_FILES['frame']['tmp_name'], $rutaDestino)):
		throw new RuntimeException('No se pudo guardar el frame', 500);
	endif;

	$exiftool = rutaEjecutable('exiftool');
	$comando = $exiftool . ' -overwrite_original -tagsFromFile ' . escapeshellarg($origen) . ' ' . escapeshellarg($rutaDestino);
	$salida = [];
	$codigo = 0;
	exec($comando, $salida, $codigo);
	$mensajeMetadatos = '';
	if($codigo !== 0):
		$mensajeMetadatos = "\n⚠️ No se pudieron copiar los metadatos.";
	endif;

	return jsonUnescaped([
		'salida' => 'Frame guardado: ' . basename($rutaDestino) . $mensajeMetadatos,
	]);
} 
function borrarArchivoMacOS(string $archivo): string {
	$vdt = basename(__FILE__).' borrarArchivoMacOS() ';
	if(PHP_OS !== 'Darwin') throw new RuntimeException("Sistema operativo incompatible", 500);
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if(!$rutaReal) throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	if(!is_file($rutaReal) && !is_dir($rutaReal)) throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	if(!is_readable($rutaReal)) throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	if(strpos($archivo, '..') !== false) throw new RuntimeException("Ruta irresoluble: {$archivo}", 500);

	$trash = rutaEjecutable('trash');
	if(!$trash) throw new RuntimeException("Comando no disponible.", 500);

	$comando = $trash . ' ' . escapeshellarg($rutaReal);
	$salida = [];
	$codigo = 0;
	exec($comando . ' 2>&1', $salida, $codigo);
	if($codigo != 0):
		throw new RuntimeException("Error: ".implode("\n", $salida), 500);
	endif;
	$respuesta = ['salida' => 'Archivo '. basename($archivo) .' enviado a la papelera. ' . implode("\n", $salida)];
	return jsonUnescaped($respuesta);
}
function borrarArchivoLinux(string $archivo): string {
	$vdt = basename(__FILE__).' borrarArchivoLinux() ';
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if(!$rutaReal) throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	if(!is_file($rutaReal) && !is_dir($rutaReal)) throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	if(!is_readable($rutaReal)) throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	if(strpos($archivo, '..') !== false) throw new RuntimeException("Ruta irresoluble: {$archivo}", 500);

	$trash = rutaEjecutable('trash-put');
	if(!$trash) throw new RuntimeException("Comando no disponible.", 500);

	$comando = $trash . ' ' . escapeshellarg($rutaReal);
	$salida = [];
	$codigo = 0;
	exec($comando . ' 2>&1', $salida, $codigo);
	if($codigo != 0):
		throw new RuntimeException("Error: ".implode("\n", $salida), 500);
	endif;
	$respuesta = ['salida' => 'Archivo '. basename($archivo) .' enviado a la papelera. ' . implode("\n", $salida)];
	return jsonUnescaped($respuesta);
}
function eliminarArchivo(string $archivo): string {
	$vdt = basename(__FILE__).' eliminarArchivo() ';
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if(!$rutaReal) throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	if(!is_file($rutaReal) && !is_dir($rutaReal)) throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	if(!is_readable($rutaReal)) throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	if(strpos($archivo, '..') !== false) throw new RuntimeException("Ruta irresoluble: {$archivo}", 500);

	if(is_file($rutaReal)):
		if(@unlink($rutaReal)):
			$respuesta = ['salida' => 'Archivo '. basename($archivo) .' eliminado.'];
		else:
			throw new RuntimeException("Error al eliminar el archivo {$archivo}", 500);
		endif;
	elseif(is_dir($rutaReal)):
		if(@rmdir($rutaReal)):
			$respuesta = ['salida' => 'Directorio '. basename($archivo) .' eliminado.'];
		else:
			throw new RuntimeException("Error al eliminar el directorio {$archivo}", 500);
		endif;
	endif;

	return jsonUnescaped($respuesta);
}
function mostrarEnFinder(string $archivo): string {
	$vdt = basename(__FILE__).' mostrarEnFinder() ';
	if(PHP_OS !== 'Darwin') throw new RuntimeException("Sistema operativo incompatible", 500);
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if(!$rutaReal) throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	if(!is_file($rutaReal) && !is_dir($rutaReal)) throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	if(!is_readable($rutaReal)) throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	if(strpos($archivo, '..') !== false) throw new RuntimeException("Ruta irresoluble: {$archivo}", 500);

	$open = rutaEjecutable('open');
	$comando = $open. ' -R '.escapeshellarg($rutaReal);
	$salida = [];
	$codigo = 0;

	exec($comando, $salida, $codigo);
	if($codigo != 0):
		throw new RuntimeException("No se pudo mostrar en Finder. ".implode("\n", $salida), 500);
	endif;
	$respuesta = ['salida'=>'Archivo '.basename($archivo).' abierto en Finder.'];
	return jsonUnescaped($respuesta);

}
?>