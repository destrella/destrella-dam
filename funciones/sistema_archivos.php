<?php
/** Claves válidas para ordenar el listado de obtenerContenido(). */
const CLAVES_ORDEN_VALIDAS = [
	'ruta', 'rutaNombre', 'rutaReal', 'nombreBase', 'nombreArchivo',
	'tipo', 'peso', 'modificacion', 'creacion', 'extension',
];
/** Extensiones consideradas imágenes. */
const EXT_IMAGENES = ["jpg", "jpeg", "png", "gif", "bmp", "webp", "svg", "tiff", "ico", "heic", "avif", "psd", "tga", "jp2", "pict", "qtif", "sgi", "pdf"];
/** Extensiones consideradas audio. */
const EXT_AUDIOS = ["mp3", "wav", "aac", "flac", "ogg", "m4a", "wma", "aiff", "opus"];
/** Extensiones consideradas video. */
const EXT_VIDEOS = ["mp4", "avi", "mkv", "mov", "wmv", "flv", "webm", "m4v", "3gp", "3g2", "qt", "mts", "ts", "apng", "asf", "av1", "mpeg", "ogv", "swf"];
/** Extensiones consideradas aplicaciones o ejecutables. */
const EXT_APPS = ["app", "sh", "exe"];


// FIX: mkdir() su resultado no se comprueba; si falla, el error aparecerá más tarde al guardar miniaturas.
if (!is_dir(CACHE_DIR)):
	mkdir(CACHE_DIR, 0775, true);
endif;
// FIX: mkdir() su resultado no se comprueba; si falla, el error aparecerá más tarde al guardar miniaturas.
if (!is_dir(CACHE_MINIS)):
	mkdir(CACHE_MINIS, 0775, true);
endif;

/**
 * Archiva un archivo multimedia en Media/Feed según su fecha de creación.
 *
 * @param string $origen Ruta de origen.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function archivarMedia(string $origen): string {
	$vdt = basename(__FILE__).' archivarMedia() ';
	$mensaje = [];
	$origen = trim($origen);
	$origenReal = expandirRuta($origen);
	if (!$origenReal):
		throw new RuntimeException("Ruta no resoluble: {$origen}", 404);
	endif;
	if (!is_file($origenReal)):
		throw new RuntimeException("El origen no es un archivo: {$origen}", 400);
	endif;
	if (!is_readable($origenReal)):
		throw new RuntimeException("El archivo no es legible: {$origen}", 403);
	endif;

	$datos = json_decode(leerExiftool($origenReal), true);
	//varDump($datos, $vdt.'$datos');
	if(isset($datos['error'])):
		if(is_array($datos['error'])):
			$error = implode("\n", $datos['error']);
			$error = json_decode($error, true);
			if(isset($error[0]) && isset($error[0]['Error'])):
				$error = $error[0]['Error'];
			else:
				$error = 'Error desconocido.';
			endif;
		else:
			$error = $datos['error'];
		endif;
		//varDump($error, $vdt.'$error');
		return jsonUnescaped(['contenido' => null, 'error' => $error]);
	endif;
	//varDump($datos, 'obtenerMetadatos() $datos');

	if(!isset($datos[0]['CreateDate']) && !isset($datos[0]['TrackCreateDate'])):
		throw new RuntimeException("El archivo no está fechado: {$origen}", 422);
	endif;

	$fecha = $datos[0]['CreateDate'] ?? $datos[0]['TrackCreateDate'] ?? '0000-00-00T00:00:00';

	if ($fecha == '0000-00-00T00:00:00'):
		throw new RuntimeException("El archivo no está fechado: {$origen}", 422);
	endif;
	$meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

	if(strpos($fecha,'T') !== false):
		list($año, $mes, $dia) = explode('-', explode('T', $fecha)[0]);
	else:
		list($año, $mes, $dia) = explode(':', explode(' ', $fecha)[0]);
	endif;

	foreach([$año, $mes, $dia] as $f):
		if(!is_numeric($f) || $f === '00' || $f === '0000'):
			throw new RuntimeException("Error al crear la ruta destino.", 500);
		endif;
	endforeach;

	$siglasMes = $meses[ltrim($mes, '0') ?? 0];
	$destino = implode(DIRECTORY_SEPARATOR, [
		'Media', 'Feed', $año, $mes . '-' . $siglasMes, $dia, basename($origen)
	]);

	//varDump($destino, $vdt.__LINE__.' $destino');
	$mensaje = moverArchivo($origen, $destino);

	return $mensaje;
}

/**
 * Envía un archivo o directorio a la papelera en Linux usando trash-put.
 *
 * @param string $archivo Ruta del archivo o directorio.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function borrarArchivoLinux(string $archivo): string {
	$vdt = basename(__FILE__).' borrarArchivoLinux() ';
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if (!$rutaReal):
		throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	endif;
	if (!is_file($rutaReal) && !is_dir($rutaReal)):
		throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	endif;

	$trash = rutaEjecutable('trash-put');
	if (!$trash):
		throw new RuntimeException("Comando no disponible.", 500);
	endif;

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

/**
 * Envía un archivo o directorio a la papelera en macOS usando trash.
 *
 * @param string $archivo Ruta del archivo o directorio.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function borrarArchivoMacOS(string $archivo): string {
	$vdt = basename(__FILE__).' borrarArchivoMacOS() ';
	if (PHP_OS !== 'Darwin'):
		throw new RuntimeException("Sistema operativo incompatible", 500);
	endif;
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if (!$rutaReal):
		throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	endif;
	if (!is_file($rutaReal) && !is_dir($rutaReal)):
		throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	endif;

	$trash = rutaEjecutable('trash');
	if (!$trash):
		throw new RuntimeException("Comando no disponible.", 500);
	endif;

	$comando = $trash . ' ' . escapeshellarg($rutaReal);
	$salida = [];
	$codigo = 1;
	exec($comando . ' 2>&1', $salida, $codigo);
	if($codigo != 0):
		throw new RuntimeException("Error: ".implode("\n", $salida), 500);
	endif;
	$respuesta = ['salida' => 'Archivo '. basename($archivo) .' enviado a la papelera. ' . implode("\n", $salida)];
	return jsonUnescaped($respuesta);
}

/**
 * Elimina definitivamente un archivo o un directorio vacío.
 *
 * @param string $archivo Ruta del archivo o directorio.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function eliminarArchivo(string $archivo): string {
	$vdt = basename(__FILE__).' eliminarArchivo() ';
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if (!$rutaReal):
		throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	endif;
	if (!is_file($rutaReal) && !is_dir($rutaReal)):
		throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	endif;

	$respuesta = null;
	if(is_file($rutaReal)):
		if(unlink($rutaReal)):
			$respuesta = ['salida' => 'Archivo '. basename($archivo) .' eliminado.'];
		else:
			throw new RuntimeException("Error al eliminar el archivo {$archivo}", 500);
		endif;
	elseif(is_dir($rutaReal)):
		if(rmdir($rutaReal)):
			$respuesta = ['salida' => 'Directorio '. basename($archivo) .' eliminado.'];
		else:
			throw new RuntimeException("Error al eliminar el directorio {$archivo}", 500);
		endif;
	endif;

	if($respuesta === null):
		throw new RuntimeException("Error al eliminar {$archivo}", 500);
	endif;

	return jsonUnescaped($respuesta);
}

/**
 * Guarda un fotograma subido junto al video de origen y le copia los metadatos.
 *
 * @param string $ruta Ruta del archivo o directorio, relativa a la raíz permitida.
 * @param string $destino Ruta o nombre de destino.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function guardarFrame(string $ruta, string $destino): string {

	// 1) Validar ruta destino
	$origen = expandirRuta($ruta) ?? '';
	if (!$origen):
		throw new RuntimeException("Ruta no resoluble: {$ruta}", 404);
	endif;
	if (!is_file($origen)):
		throw new RuntimeException("El origen no es un archivo: {$ruta}", 400);
	endif;
	// NOTA: si ya existe un archivo con ese nombre junto al video, move_uploaded_file() lo sobrescribe sin avisar.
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

	$mensajeMetadatos = '';
	$exiftool = rutaEjecutable('exiftool');
	if(!$exiftool):
		$mensajeMetadatos = "\n⚠️ No se encontró exiftool para copiar los metadatos";
	else:
		$comando = [$exiftool, '-overwrite_original', '-tagsFromFile', $origen, $rutaDestino];
		$salida = [];
		$codigo = 1;
		exec(comandoSeguro($comando) . ' 2>&1', $salida, $codigo);
		if($codigo !== 0):
			$mensajeMetadatos = "\n⚠️ No se pudieron copiar los metadatos.";
		endif;
	endif;

	return jsonUnescaped([
		'salida' => 'Frame guardado: ' . basename($rutaDestino) . $mensajeMetadatos,
	]);
}

/**
 * Muestra un archivo o directorio en Finder (macOS).
 *
 * @param string $archivo Ruta del archivo o directorio.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function mostrarEnFinder(string $archivo): string {
	$vdt = basename(__FILE__).' mostrarEnFinder() ';
	if (PHP_OS !== 'Darwin'):
		throw new RuntimeException("Sistema operativo incompatible", 500);
	endif;
	$archivo = trim($archivo);
	$rutaReal = expandirRuta($archivo);

	if (!$rutaReal):
		throw new RuntimeException("Ruta no resoluble: {$archivo}", 404);
	endif;
	if (!is_file($rutaReal) && !is_dir($rutaReal)):
		throw new RuntimeException("Origen desconocido: {$archivo}", 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El archivo no es legible: {$archivo}", 403);
	endif;

	$open = rutaEjecutable('open');
	if(!$open):
		throw new RuntimeException("Comando no disponible.", 500);
	endif;

	$comando = $open. ' -R '.escapeshellarg($rutaReal);
	$salida = [];
	$codigo = 1;
	exec($comando, $salida, $codigo);
	if($codigo != 0):
		throw new RuntimeException("No se pudo mostrar en Finder. " . implode("\n", $salida), 500);
	endif;
	$respuesta = ['salida'=>'Archivo ' . basename($archivo) . ' abierto en Finder.'];
	return jsonUnescaped($respuesta);

}

/**
 * Mueve un archivo a un destino dentro de la raíz permitida y actualiza catálogo y miniatura.
 *
 * @param string $origen Ruta de origen.
 * @param string $destino Ruta o nombre de destino.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function moverArchivo(string $origen, string $destino, bool $sobreescribir = false): string {
	$vdt = basename(__FILE__).' moverArchivo() ';
	$mensaje = [];

	$origen = trim($origen);
	$origenReal = expandirRuta($origen);
	if (!$origenReal):
		throw new RuntimeException("Ruta no resoluble: {$origen}", 404);
	endif;
	if (!is_file($origenReal)):
		throw new RuntimeException("El origen no es un archivo: {$origen}", 400);
	endif;
	if (!is_readable($origenReal)):
		throw new RuntimeException("El archivo no es legible: {$origen}", 403);
	endif;

	$origen = rutaLimpia($origen);
	if (str_starts_with($destino, RUTA_RAIZ)):
		$destino = rutaLimpia($destino);
	endif;

	if (str_starts_with($origen, '~/')):
		$origen = substr($origen, 2);
	endif;
	if (str_starts_with($destino, '~/')):
		$destino = substr($destino, 2);
	endif;

	if(str_starts_with($destino, '/')):
		throw new RuntimeException("Ruta destino irresoluble: {$destino}", 500);
	else:
		$destinoReal = RUTA_RAIZ.DIRECTORY_SEPARATOR.$destino;
	endif;

	if(is_file($destinoReal) && !$sobreescribir):
		throw new RuntimeException("Ruta destino ya existe: {$destino}", 500);
	endif;

	$hashOrigen = crearHash($origen);
	$miniOrigen = CACHE_MINIS . DIRECTORY_SEPARATOR . $hashOrigen;

	if(basename($origen) !== basename($destino)):
		// No existe nombre de archivo, hay que agregarlo
		$destino = rtrim($destino, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.basename($origen);
		$destinoReal = RUTA_RAIZ.DIRECTORY_SEPARATOR.$destino;
	endif;
	$directorioDestino = dirname($destinoReal);

	if ($origenReal === $destinoReal):
		throw new RuntimeException("El destino es el mismo que el origen: ".$destino, 500);
	endif;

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
	try {
		if(!actualizarRutas($origen, $destino)):
			$mensajeCatalogo = "\n⚠️ No se pudo actualizar la miniatura";
		endif;
	} catch (Throwable $e) {
		$mensajeCatalogo = "\n⚠️ " . $e->getMessage();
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

/**
 * Lista el contenido de un directorio dentro de la raíz permitida, con filtros y ordenamiento.
 *
 * @param string $ruta Ruta del archivo o directorio, relativa a la raíz permitida. Por defecto: ''.
 * @param bool $incluirArchivos Si se incluyen archivos en el listado. Por defecto: true.
 * @param bool $incluirDirectorios Si se incluyen directorios en el listado. Por defecto: true.
 * @param bool $incluirOcultos Si se incluyen entradas ocultas (que empiezan por punto). Por defecto: false.
 * @param string $ordenar Clave de ordenamiento; debe estar en CLAVES_ORDEN_VALIDAS. Por defecto: 'nombreArchivo'.
 * @param bool $ascendente Si el orden es ascendente. Por defecto: true.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function obtenerContenido(
	string $ruta = '',
	bool $incluirArchivos = true,
	bool $incluirDirectorios = true,
	bool $incluirOcultos = false,
	string $ordenar = 'nombreArchivo',
	bool $ascendente = true,
): string {
	// 1. Resolver y validar la raíz permitida
	$raizReal = realpath(RUTA_RAIZ);
	if ($raizReal === false || !is_dir($raizReal)):
		throw new RuntimeException("Ruta raíz inválida o inaccesible", 500);
	endif;

	// 2. Resolver y validar la ruta solicitada
	$ruta = trim($ruta);
	if ($ruta === ''):
		$rutaReal = $raizReal;
	else:
		$rutaReal = expandirRuta($ruta);
	endif;
	if ($rutaReal === null):
		throw new RuntimeException("Ruta fuera de la raíz permitida o no resoluble: " . rutaLimpia($ruta), 404);
	endif;

	// 2b. Validar que la ruta expandida existe y es un directorio
	if (!is_dir($rutaReal)):
		throw new RuntimeException("La ruta no es un directorio: " . rutaLimpia($ruta), 400);
	endif;
	if (!is_readable($rutaReal)):
		throw new RuntimeException("El directorio no es legible: " . rutaLimpia($ruta), 403);
	endif;

	// 3. Iterator
	try {
		$iterator = new FilesystemIterator($rutaReal, FilesystemIterator::SKIP_DOTS);
	} catch (UnexpectedValueException $e) {
		throw new RuntimeException("No se puede leer el directorio: " . rutaLimpia($ruta), 500, $e);
	}

	$contenido = [];

	/** @var SplFileInfo $archivo */
	foreach ($iterator as $archivo):
		$nombre = $archivo->getFilename();

		if (!$incluirOcultos && str_starts_with($nombre, '.')):
			continue;
		endif;

		$esDir = $archivo->isDir();
		if (!$incluirArchivos && !$esDir):
			continue;
		endif;
		if (!$incluirDirectorios && $esDir):
			continue;
		endif;
		if (!$archivo->isReadable()):
			continue;
		endif;

		$rutaNombre = $real = $archivo->getPathname();
		if ($archivo->isLink()):
			try {
				$real = $archivo->getRealPath();
				// Symlink roto, bucle, o inaccesible
				if ($real === false):
					continue;
				endif;
				// Verificación clave: symlinks (o cualquier entrada) que apunten fuera
				// Mismo helper de contención que usa expandirRuta
				if (!rutaDentroDeRaiz($real, $raizReal)):
					continue;
				endif;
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
		$rutaNombre = rutaLimpia($rutaNombre);

		$contenido[] = [
			'rutaNombre'    => $rutaNombre,
			'nombreBase'    => pathinfo($nombre, PATHINFO_FILENAME),
			'nombreArchivo' => $nombre,
			'tipo'          => $tipo,
			'peso'          => $tamano,
			'dimensiones'   => $dimensiones,
			'modificacion'  => $mtime === false ? null : $mtime,
			'creacion'      => $fechaCreacion,
			'extension'     => $extension,
		];
	endforeach;

	// 4. Ordenamiento
	if (!in_array($ordenar, CLAVES_ORDEN_VALIDAS, true)):
		$ordenar = 'nombreArchivo';
	endif;


	usort($contenido, static function (array $a, array $b) use ($ordenar, $ascendente): int {
		$va = $a[$ordenar];
		$vb = $b[$ordenar];

		// nulls siempre al final, sin importar la dirección
		if ($va === null && $vb === null):
			return 0;
		endif;
		if ($va === null):
			return 1;
		endif;
		if ($vb === null):
			return -1;
		endif;

		if (is_int($va) && is_int($vb)):
			$cmp = $va <=> $vb;
		else:
			$cmp = strnatcasecmp((string) $va, (string) $vb);
		endif;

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

/**
 * Obtiene los metadatos de un archivo y calcula valores sugeridos.
 *
 * @param string $ruta Ruta del archivo o directorio, relativa a la raíz permitida.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function obtenerMetadatos (string $ruta): string {
	$vdt = 'sistema_archivos.php obtenerMetadata() ';
	$ruta = expandirRuta($ruta);
	if (!$ruta || !is_file($ruta) || !is_readable($ruta)):
		throw new RuntimeException("No se pudo encontrar el archivo.", 404);
	endif;

	$datos = json_decode(leerExiftool($ruta), true);
	//varDump($datos, $vdt.'$datos');
	if(isset($datos['error'])):
		if(is_array($datos['error'])):
			$error = implode("\n", $datos['error']);
			$error = json_decode($error, true);
			if(isset($error[0]) && isset($error[0]['Error'])):
				$error = $error[0]['Error'];
			else:
				$error = 'Error desconocido.';
			endif;
		else:
			$error = $datos['error'];
		endif;
		//varDump($error, $vdt.'$error');
		return jsonUnescaped(['contenido' => null, 'error' => $error]);
	endif;
	//varDump($datos, $vdt.__LINE__.' $datos');

	if(isset($datos[0]['SourceFile'])):
		$datos[0]['SourceFile'] = rutaLimpia($datos[0]['SourceFile']);
	endif;
	if(isset($datos[0]['Directory'])):
		$datos[0]['Directory'] = rutaLimpia($datos[0]['Directory']);
	endif;
	if(!isset($datos[0]['FileName'])):
		$datos[0]['FileName'] = basename($ruta);
	endif;

	/* ---- Fecha ---- */
	$fechasCrudas = [];
	if (isset($datos[0]['DateTimeOriginal'])):
		$fechasCrudas[] = $datos[0]['DateTimeOriginal'];
	endif;
	if (isset($datos[0]['CreateDate'])):
		$fechasCrudas[] = $datos[0]['CreateDate'];
	endif;
	if (isset($datos[0]['TrackCreateDate'])):
		$fechasCrudas[] = $datos[0]['TrackCreateDate'];
	endif;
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

	$jsonNombres = DIR_DATOS.DIRECTORY_SEPARATOR.'nombres.json';
	$reemplazos = null;
	if(is_file($jsonNombres) && is_readable($jsonNombres)):
		$reemplazos = json_decode(file_get_contents($jsonNombres), true);
	endif;
	if(!$reemplazos):
		$reemplazos = [];
	endif;
	foreach($reemplazos as $r):
		if(!is_array($r)) continue;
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
		if($existente === $sugerente):
			// Evita "sugerir" lo que ya existe
			$sugerenciaDescription = [];
		endif;
	endif;
	//varDump($sugerenciaDescription, $vdt.__LINE__.' $sugerenciaDescription');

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
	// NOTA: si Keywords/Subject/XPKeywords contienen valores no textuales (arrays anidados o números), trim() provocará un TypeError; lo mismo en array_map("trim", $sugerenciaDescription).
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
			$ubis = file_get_contents(DIR_DATOS.DIRECTORY_SEPARATOR.'ubicaciones.json');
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
	$infoGeo = null;
	if(isset($datos[0]['GPSPosition'])):
		if(!isset($datos[0]['CountryCode'])):
			// Obtener desde la api de exitool
			$infoGeo = obtenerGeoExiftool($datos[0]['GPSPosition']);
		endif;
	elseif(isset($datos[0]['GPSPositionSugerido'])):
		// Obtener desde la api de exitool
		$infoGeo = obtenerGeoExiftool($datos[0]['GPSPositionSugerido']);
	endif;
	if($infoGeo && !isset($infoGeo['error'])):
		foreach(['City', 'Region', 'Country', 'CountryCode'] as $k):
			if(isset($infoGeo[$k])):
				$datos[0][$k.'Sugerido'] = $infoGeo[$k];
			endif;
		endforeach;
	endif;

	/* ---- kMDItemWhereFroms ---- */
	$extendido = json_decode(leerMetadatoExtendido($ruta), true);
	if($extendido && isset($extendido['kMDItemWhereFroms'])):
		$datos[0] = array_merge($extendido, $datos[0]);
		$socialModel = detectarRedSocialEnTexto($extendido['kMDItemWhereFroms']);
		if (!empty($socialModel)):
			$datos[0]['ModelSugerido'] = $socialModel;
			$datos[0]['MakeSugerido'] = 'Red social';
		endif;
	endif;

	$datos = ['contenido' => $datos[0]];

	return jsonUnescaped($datos);
}

/**
 * Obtiene o genera la vista previa (miniatura) de una imagen, video o audio.
 *
 * @param string $ruta Ruta del archivo o directorio, relativa a la raíz permitida.
 * @param string $tipoSolicitado Tipo de medio solicitado: image, video o audio. Por defecto: 'image'.
 * @param bool $recrear Si se regenera la miniatura aunque exista. Por defecto: false.
 * @param string $cacheDir Directorio de caché de miniaturas. Por defecto: CACHE_MINIS.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function obtenerVistaPrevia(
	string $ruta,
	string $tipoSolicitado = 'image',
	bool $recrear = false,
	string $cacheDir = CACHE_MINIS,
): string {
	$ruta = trim($ruta);
	// 1. Resolver y validar la ruta solicitada
	$rutaReal = expandirRuta($ruta);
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

	// 3. Comprueba se haya solicitado de una imagen, video o audio
	if($tipoSolicitado == 'audio'):
		$respuesta = json_decode(obtenerVistaPreviaAudio($rutaReal, $rutaMini), true);
		if(is_array($respuesta)):
			$respuesta['url'] = rutaLimpia($respuesta['url'], RAIZ_PROYECTO);
			$respuesta = ['contenido' => $respuesta];
		else:
			$respuesta = [];
		endif;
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
		if(is_array($mediaInfo) && array_key_exists('error', $mediaInfo)):
			$mensajeError = implode("\n", $mediaInfo['error']);
			$mensajeError = rutaLimpia($mensajeError);
			throw new RuntimeException($mensajeError, 500);
		endif;
		throw new RuntimeException('Error al obtener información.', 500);
	endif;

	// Si ya existe la miniatura y no se necesita recrear se toma la actual
	if(!$recrear):
		$recrear = esHashObsoleto($nombreMini)??$recrear;
	endif;
	//$recrear = true;

	if(is_file($rutaMini) && is_readable($rutaMini) && !$recrear):
		// Comparar tiempos de modificacion para actualizar dimensiones si es necesario (??)
		if(str_ends_with($rutaMini, filemtime($rutaReal))):
			$miniInfo = getimagesize($rutaMini);
			$respuesta['url'] = rutaLimpia($rutaMini, RAIZ_PROYECTO);
			if($miniInfo):
				$respuesta['ancho'] = $miniInfo[0] ?? 0;
				$respuesta['alto'] = $miniInfo[1] ?? 0;
			else:
				$respuesta['ancho'] = 0;
				$respuesta['alto'] = 0;
			endif;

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
		$respuesta['mime'] = mime_content_type($rutaReal);
		if($respuesta['mime']):
			$formatoActual = explode('/', $respuesta['mime'])[1];
		endif;
	else:
		$puedeEscalar = true;
		$formatoActual = explode('/', $mediaInfo['mime'])[1];
		$respuesta['mime'] = $mediaInfo['mime'];
		if($redimensionar):
			$nuevasDimensiones = dimensionesMiniatura($mediaInfo[0], $mediaInfo[1]);
			if($nuevasDimensiones):
				$respuesta['ancho'] = $nuevasDimensiones[0];
				$respuesta['alto'] = $nuevasDimensiones[1];
			endif;
		else:
			if(isset($mediaInfo[0]) && isset($mediaInfo[1])):
				$nuevasDimensiones = [$mediaInfo[0], $mediaInfo[1]];
				$respuesta['ancho'] = $mediaInfo[0];
				$respuesta['alto'] = $mediaInfo[1];
			endif;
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
	try {
		$convertido = convertirImgConGd(($rutaPng??$rutaReal), $rutaMini, $nuevasDimensiones, 'avif', $recrear);
		$convertido = json_decode($convertido, true);
	} catch (Throwable $e) {
		$convertido = null;
	}

	if(is_array($convertido) && !empty($convertido['datos'])):
		if($tmpPng):
			@unlink($rutaPng);
		endif;
		$respuesta['url'] = rutaLimpia($rutaMini, RAIZ_PROYECTO);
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
	elseif(!is_array($rutaCreada)):
		throw new RuntimeException('No se pudo convertir con sips: Error desconocido', 500);
	endif;

	$rutaPng = $rutaCreada['datos'];
	$tmpPng = true;

	// Si antes no se obtuvo informacion, se intenta de nuevo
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

	if(is_array($convertido) && !empty($convertido['datos'])):
		if($tmpPng):
			@unlink($rutaPng);
		endif;
		$respuesta['url'] = rutaLimpia($rutaMini, RAIZ_PROYECTO);
		$respuesta = ['contenido' => $respuesta];
		return jsonUnescaped($respuesta);
	endif;

	throw new RuntimeException('No se pudo crear la miniatura: '.$ruta, 500);
}

/**
 * Renombra un archivo dentro de su directorio y actualiza catálogo y miniatura.
 *
 * @param string $origen Ruta de origen.
 * @param string $nuevoNombre Nuevo nombre del archivo.
 *
 * @return string JSON con el resultado de la operación.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function renombrarArchivo(string $origen, string $nuevoNombre): string {
	$vdt = basename(__FILE__).' renombrarArchivo() ';
	$origen = trim($origen);
	$origenReal = expandirRuta($origen);

	if (!$origenReal):
		throw new RuntimeException("Ruta no resoluble: {$origen}", 404);
	endif;
	if (!is_file($origenReal)):
		throw new RuntimeException("El origen no es un archivo: {$origen}", 400);
	endif;
	if (!is_readable($origenReal)):
		throw new RuntimeException("El archivo no es legible: {$origen}", 403);
	endif;

	if(str_starts_with($origen, '~/')):
		$origen = substr($origen, 2);
	endif;
	$origen = rutaLimpia($origen);

	$nuevoNombre = trim($nuevoNombre);
	$nuevoNombre = basename($nuevoNombre);
	if(empty($nuevoNombre)):
		throw new RuntimeException("El nuevo nombre está vacío.", 422);
	endif;

	$nuevoNombreReal = dirname($origenReal) . DIRECTORY_SEPARATOR . $nuevoNombre;

	if ($origenReal === $nuevoNombreReal):
		throw new RuntimeException("El nuevo nombre es el mismo que el original: ".basename($nuevoNombre), 422);
	endif;

	if(file_exists($nuevoNombreReal)):
		throw new RuntimeException("Ya existe un archivo con el mismo nombre: ".basename($nuevoNombre), 422);
	endif;

	$hashOrigen = crearHash($origen);
	try {
		renombrarArchivoFS($origenReal, $nuevoNombreReal);
	} catch (Throwable $e) {
		return jsonUnescaped(["salida"=>null, "error"=>"No se pudo renombrar el archivo. {$e->getMessage()}"]);
	}

	// Actualizar entrada en base de datos si existe
	$nuevoNombre = rutaLimpia($nuevoNombreReal);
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
		catch (Throwable $e) { $mensajeMiniatura .= "\n⚠️ No se pudo actualizar la miniatura: {$e->getMessage()}";}
		$mensajeMiniatura .= "\nMiniatura actualizada.";
	endif;

	return jsonUnescaped(['salida' => "Archivo renombrado con éxito: {$nuevoNombre}{$mensajeCatalogo}{$mensajeMiniatura}"]);
}

/**
 * Renombra o mueve un archivo en el sistema de archivos, con copia como respaldo.
 *
 * @param string $origenReal Ruta real (canónica) de origen.
 * @param string $destinoReal Ruta real (canónica) de destino.
 *
 * @return void Sin valor de retorno.
 * @throws RuntimeException Si la ruta no es válida o la operación falla.
 */
function renombrarArchivoFS(string $origenReal, string $destinoReal): void {
	// NOTA: si el destino ya existe, rename()/copy() lo sobrescriben sin avisar; quien llama debería comprobarlo.
	if (!rename($origenReal, $destinoReal)):
		if (copy($origenReal, $destinoReal)):
			if (!unlink($origenReal)):
				throw new RuntimeException("Archivo ".rutaLimpia($destinoReal)." creado. No se pudo borrar el original ".rutaLimpia($origenReal));
			endif;
		else:
			throw new RuntimeException("No se pudo renombrar el archivo: ".rutaLimpia($origenReal), 500);
		endif;
	endif;
}
?>
