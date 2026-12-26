<?php
function inicializarCatalogo(PDO $pdo): void {
	$pdo->exec("PRAGMA foreign_keys = ON");
	$pdo->exec('PRAGMA journal_mode = WAL');
	$pdo->exec('PRAGMA busy_timeout = 5000');
	$pdo->exec('CREATE TABLE IF NOT EXISTS "archivos" (
		"id_archivo"	TEXT NOT NULL UNIQUE COLLATE NOCASE,
		"ruta_archivo"	TEXT NOT NULL,
		"nombre_archivo"	TEXT NOT NULL,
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
		trigger_error("Error al conectar al catálogo: [{$e->getCode()}] {$e->getMessage()}", E_USER_WARNING);
		$fallo = true;
		return null;
	}

	return $pdo;
}
function guardarClaves(array $claves, string $archivo): bool {
	// Normalizar claves: sin vacíos, sin duplicados
	$claves = array_values(array_unique(array_filter(
		array_map('strval', $claves),
		fn($c) => $c !== ''
	)));
	if(empty($claves) || empty($archivo)) return false;

	$rutaArchivo = dirname($archivo);
	$nombreArchivo = basename($archivo);
	$hashArchivo = hash('xxh128', $archivo, false);

	$pdo = abrirCatalogo();
	if(!$pdo) return false;

	try {
		$pdo->beginTransaction();
		// 1) Inserta sólo si no existe
		$stmt = $pdo->prepare(
			'INSERT OR IGNORE INTO archivos (id_archivo, ruta_archivo, nombre_archivo)
			VALUES (:id, :ruta, :nombre)'
		);
		$stmt->execute([
			':id' => $hashArchivo,
			':ruta' => $rutaArchivo,
			':nombre' => $nombreArchivo,
		]);
		// 2) Claves: insertar sólo las que no existan
		$phs = implode(',', array_fill(0, count($claves), '(?)'));
		$stmt = $pdo->prepare(
			'INSERT OR IGNORE INTO claves (clave) VALUES ' . $phs
		);
		$stmt->execute($claves);

		// 3) Reacer asociación del archivo
		$stmt = $pdo->prepare(
			'DELETE FROM archivos_claves WHERE id_archivo = :id'
		);
		$stmt->execute([':id' => $hashArchivo]);

		$in = implode(',', array_fill(0, count($claves), '?'));
		$stmt = $pdo->prepare(
			'INSERT INTO archivos_claves (id_archivo, id_clave)
			SELECT ?, id_clave FROM claves WHERE clave IN (' . $in . ')'
		);
		$stmt->execute([$hashArchivo, ...$claves]);
		$pdo->commit();
		return true;

	} catch (\PDOException $e) {
		trigger_error("Error al guardar las claves en la base de datos. [{$e->getCode()} L{$e->getLine()} {$e->getMessage()}]", E_USER_WARNING);
		return false;
	}
}
function actualizarRutas(string $rutaOriginal, string $rutaNueva): bool {
	if (empty($rutaOriginal) || empty($rutaNueva)) return false;
	if ($rutaOriginal === $rutaNueva) return true;

	$idViejo = hash('xxh128', $rutaOriginal, false);
	$idNuevo = hash('xxh128', $rutaNueva,    false);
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
			trigger_error(
				"No existe el archivo original en el catálogo: $rutaOriginal",
				E_USER_WARNING
			);
			return false;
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
		trigger_error(
			"Error al actualizar rutas en el catálogo. [{$e->getCode()} {$e->getMessage()}]",
			E_USER_WARNING
		);
		return false;
	}
}
?>