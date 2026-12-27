<?php
function inicializarCatalogo(PDO $pdo): void {
	$pdo->exec("PRAGMA foreign_keys = ON");
	$pdo->exec('PRAGMA journal_mode = WAL');
	$pdo->exec('PRAGMA busy_timeout = 5000');
	$pdo->exec('CREATE TABLE IF NOT EXISTS "archivos" (
		"id_archivo"	TEXT NOT NULL UNIQUE COLLATE NOCASE,
		"ruta_archivo"	TEXT NOT NULL COLLATE NOCASE,
		"nombre_archivo"	TEXT NOT NULL COLLATE NOCASE,
		"clase_archivo"	TEXT NOT NULL,
		"formato_archivo"	TEXT NOT NULL,
		PRIMARY KEY("id_archivo")
	)');
	$pdo->exec('CREATE TABLE IF NOT EXISTS "claves" (
		"id_clave"	INTEGER,
		"clave"	TEXT NOT NULL UNIQUE,
		PRIMARY KEY("id_clave" AUTOINCREMENT)
	)');
	$pdo->exec('CREATE TABLE IF NOT EXISTS "archivos_claves" (
		"id_archivo"	INTEGER NOT NULL,
		"id_clave"	TEXT NOT NULL,
		PRIMARY KEY("id_archivo","id_clave"),
		FOREIGN KEY("id_archivo") REFERENCES "archivos"("id_archivo") ON UPDATE CASCADE ON DELETE CASCADE,
		FOREIGN KEY("id_clave") REFERENCES "claves"("id_clave") ON DELETE CASCADE
	)');
}
function abrirCatalogo(): ?PDO {
	static $pdo = null;
	static $fallo = false;

	if ($pdo instanceof PDO):
		return $pdo;
	endif;
	if ($fallo):
		return null;
	endif;

	$datosDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'datos';
	if(!is_dir($datosDir) && !mkdir($datosDir, 0775, true)):
		trigger_error("No se pudo crear el directoriod de datos: $datosDir", E_USER_WARNING);
		$fallo = true;
		return null;
	endif;

	$catalogo = $datosDir . DIRECTORY_SEPARATOR . 'catalogo.sqlite';
	try{
		$pdo = new PDO("sqlite:$catalogo");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		inicializarCatalogo($pdo);
	} catch (\PDOException $e) {
		$fallo = true;
		throw new RuntimeException("Error al conectar al catálogo. [{$e->getCode()} L{$e->getLine()} {$e->getMessage()}]", 500);
	}

	return $pdo;
}
function guardarClaves(array $claves, string $archivo): bool {
	// Normalizar claves: sin vacíos, sin duplicados
	$claves = array_values(array_unique(array_filter(
		array_map('strval', $claves),
		fn($c) => $c !== ''
	)));

	// Sin archivo no hay nada que hacer. Claves vacías sí son válidas:
	// significan "este archivo ya no tiene palabras clave asociadas".
	if (empty($archivo)):
		trigger_error("guardarClaves() llamada sin ruta de archivo", E_USER_WARNING);
		return false;
	endif;
	if(str_starts_with($archivo, './')):
		$archivo = basename($archivo);
	endif;

	$hashArchivo    = crearHash($archivo, false);
	$rutaArchivo    = dirname($archivo);
	if($rutaArchivo == '.'):
		$rutaArchivo = '';
	endif;
	$nombreArchivo  = basename($archivo);
	$formatoArchivo = pathinfo($archivo, PATHINFO_EXTENSION);
	$claseArchivo   = 'image';
	if (in_array($formatoArchivo, EXT_VIDEOS)):
		$claseArchivo = 'video';
	endif;

	$pdo = abrirCatalogo();
	if (!$pdo) return false;

	try {
		$pdo->beginTransaction();

		// 1) Registro del archivo (idempotente). Se hace siempre, con o sin claves:
		//    si el archivo ya existía con claves y ahora vienen vacías, la fila
		//    en `archivos` debe permanecer; sólo se limpian sus asociaciones.
		$stmt = $pdo->prepare(
			'INSERT OR IGNORE INTO archivos
				(id_archivo, ruta_archivo, nombre_archivo, clase_archivo, formato_archivo)
			 VALUES (:id, :ruta, :nombre, :clase, :formato)'
		);
		$stmt->execute([
			':id'      => $hashArchivo,
			':ruta'    => $rutaArchivo,
			':nombre'  => $nombreArchivo,
			':clase'   => $claseArchivo,
			':formato' => $formatoArchivo,
		]);

		// 2) Limpiar asociaciones existentes (siempre).
		$stmt = $pdo->prepare('DELETE FROM archivos_claves WHERE id_archivo = :id');
		$stmt->execute([':id' => $hashArchivo]);

		// 3) Insertar claves y reasociar SÓLO si hay claves.
		if (!empty($claves)) {
			$phs = implode(',', array_fill(0, count($claves), '(?)'));
			$stmt = $pdo->prepare(
				'INSERT OR IGNORE INTO claves (clave) VALUES ' . $phs
			);
			$stmt->execute($claves);

			$in = implode(',', array_fill(0, count($claves), '?'));
			$stmt = $pdo->prepare(
				'INSERT INTO archivos_claves (id_archivo, id_clave)
				 SELECT ?, id_clave FROM claves WHERE clave IN (' . $in . ')'
			);
			$stmt->execute([$hashArchivo, ...$claves]);
		}

		$pdo->commit();
		return true;

	} catch (\PDOException $e) {
		if ($pdo->inTransaction()) $pdo->rollBack();
		throw new RuntimeException("Error al guardar las claves en la base de datos. [{$e->getCode()} L{$e->getLine()} {$e->getMessage()}]", 500);
	}
}
function actualizarRutas(string $rutaOriginal, string $rutaNueva): bool {
	if (empty($rutaOriginal) || empty($rutaNueva)) return false;
	if ($rutaOriginal === $rutaNueva) return true;

	$idViejo = crearHash($rutaOriginal, false);
	$idNuevo = crearHash($rutaNueva, false);
	if ($idViejo === $idNuevo) return true;

	$rutaDir    = dirname($rutaNueva);
	$nombreBase = basename($rutaNueva);

	$pdo = abrirCatalogo();
	if (!$pdo) return false;

	try {
		$pdo->beginTransaction();

		// 0) ¿Existe el original?
		$stmt = $pdo->prepare('SELECT 1 FROM archivos WHERE id_archivo = ?');
		$stmt->execute([$idViejo]);
		if (!$stmt->fetchColumn()) {
			$pdo->rollBack();
			throw new RuntimeException("No existe el archivo original en el catálogo: {$rutaOriginal}", 404);
		}

		// 1) ¿Ya existe el destino? (archivo ya catalogado en otra ruta)
		$stmt = $pdo->prepare('SELECT 1 FROM archivos WHERE id_archivo = ?');
		$stmt->execute([$idNuevo]);
		$destinoExiste = (bool) $stmt->fetchColumn();

		if ($destinoExiste):
			// 1a) Fusionar relaciones: añade las del viejo al nuevo,
			//     ignorando las que ya estén (PK compuesta).
			$stmt = $pdo->prepare('
				INSERT OR IGNORE INTO archivos_claves (id_archivo, id_clave)
				SELECT :nuevo, id_clave
				FROM archivos_claves
				WHERE id_archivo = :viejo
			');
			$stmt->execute([':nuevo' => $idNuevo, ':viejo' => $idViejo]);

			// 1b) Borrar la fila vieja; ON DELETE CASCADE limpia sus
			//     relaciones restantes en archivos_claves.
			$stmt = $pdo->prepare('DELETE FROM archivos WHERE id_archivo = ?');
			$stmt->execute([$idViejo]);

		else:
			// 2) Camino normal: un único UPDATE.
			//    ON UPDATE CASCADE propaga id_archivo a archivos_claves.
			$stmt = $pdo->prepare('
				UPDATE archivos
				SET id_archivo   = :nuevo,
					ruta_archivo = :ruta,
					nombre_archivo = :nombre
				WHERE id_archivo = :viejo
			');
			$stmt->execute([
				':nuevo'  => $idNuevo,
				':ruta'   => $rutaDir,
				':nombre' => $nombreBase,
				':viejo'  => $idViejo,
			]);
		endif;

		$pdo->commit();
		return true;

	} catch (\PDOException $e) {
		if ($pdo->inTransaction()) $pdo->rollBack();
		throw new RuntimeException("Error al actualizar rutas en el catálogo. [{$e->getCode()} {$e->getMessage()}]", 500);
	}
}
function listarClaves(string $columna = 'clave', string $orden = 'asc'): string {
	if(strtolower($columna) === 'total'):
		$col = ' total_archivos';
	else:
		$col = ' c.clave';
	endif;
	if(strtolower($orden) === 'desc'):
		$orden = ' DESC';
	else:
		$orden = ' ASC';
	endif;
	
	$pdo = abrirCatalogo();
	if(!$pdo) return '{}';
	try {
		$stmt = $pdo->prepare(
			'SELECT c.clave, COUNT(ac.id_archivo) AS total_archivos
			FROM claves c
			JOIN archivos_claves ac ON c.id_clave = ac.id_clave
			GROUP BY c.id_clave, c.clave
			ORDER BY'.$col.' COLLATE NOCASE' . $orden . ','.$col . $orden
		);
		$stmt->execute();
		$resultado = $stmt->fetchAll(PDO::FETCH_ASSOC);
		$salida = ['contenido' => $resultado, 'total' => count($resultado)];
	} catch (\PDOException $e) {
		$salida = ['contenido'=>null, 'error' => "Error al obtener las palabras clave. [{$e->getCode()}] {$e->getMessage()}"];
	}
	return jsonUnescaped($salida);
}
function listarArchivosConClave(string $clave, string $direccion = 'asc'): string {
	if(empty($clave)) return '{}';
	if(strtolower($direccion) === 'desc'):
		$orden = ' DESC';
	else:
		$orden = ' ASC';
	endif;

	$pdo = abrirCatalogo();
	if(!$pdo) return '{}';

	try {
		$stmt = $pdo->prepare(
			'SELECT a.id_archivo, a.ruta_archivo, a.nombre_archivo, a.clase_archivo, a.formato_archivo
			FROM archivos a
			JOIN archivos_claves ac ON a.id_archivo = ac.id_archivo
			JOIN claves c ON c.id_clave = ac.id_clave
			WHERE c.clave = ?
			ORDER BY a.ruta_archivo'.$orden.', a.nombre_archivo'.$orden
		);
		$stmt->execute([$clave]);
		$resultado = $stmt->fetchAll(PDO::FETCH_ASSOC);
		foreach($resultado as $k => $a):
			$archivo = RUTA_RAIZ . DIRECTORY_SEPARATOR . $a['ruta_archivo'] . DIRECTORY_SEPARATOR . $a['nombre_archivo'];
			if (!is_file($archivo)):
				$stmt = $pdo->prepare(
					'DELETE FROM archivos WHERE id_archivo = ?'
				);
				$stmt->execute([$a['id_archivo']]);
				unset($resultado[$k]);
			endif;
			$resultado = array_values($resultado);
		endforeach;
		$salida = ['contenido' => $resultado, 'total' => count($resultado)];
	} catch (\PDOException $e) {
		$salida = ['contenido' => null, 'error' => "Error al consultar la base de datos. [{$e->getCode()}] {$e->getMessage()}"];
	}

	return jsonUnescaped($salida);
}
?>