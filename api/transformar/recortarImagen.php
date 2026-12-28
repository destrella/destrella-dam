<?php
ob_start();
require_once dirname(__DIR__, 2) . '/funciones/soporte.php';

function recortarImagen(array $post): array {
    $ruta = $post['r'] ?? '';
    if ($ruta === '' || !is_string($ruta)) {
        throw new RuntimeException('Falta la ruta de la imagen', 400);
    }

    $x = (int)($post['x'] ?? 0);
    $y = (int)($post['y'] ?? 0);
    $w = (int)($post['w'] ?? 0);
    $h = (int)($post['h'] ?? 0);
    if ($w <= 0 || $h <= 0) {
        throw new RuntimeException('Dimensiones de recorte inválidas', 400);
    }

    // Resolver ruta absoluta del archivo original
    $rutaCompleta = expandirRuta($ruta);
    if ($rutaCompleta === null || !is_file($rutaCompleta)) {
        throw new RuntimeException('El archivo original no existe o no es accesible', 404);
    }

    $info = getimagesize($rutaCompleta);
    if ($info === false) {
        throw new RuntimeException('El archivo no es una imagen válida', 400);
    }
    [$anchoOrig, $altoOrig] = $info;
    $tipo = $info[2];

    if ($x < 0 || $y < 0 || $x + $w > $anchoOrig || $y + $h > $altoOrig) {
        throw new RuntimeException('El área de recorte está fuera de los límites de la imagen', 400);
    }

    // Cargar
    $src = match ($tipo) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($rutaCompleta),
        IMAGETYPE_PNG  => imagecreatefrompng($rutaCompleta),
        IMAGETYPE_GIF  => imagecreatefromgif($rutaCompleta),
        IMAGETYPE_WEBP => imagecreatefromwebp($rutaCompleta),
        IMAGETYPE_AVIF => function_exists('imagecreatefromavif') ? imagecreatefromavif($rutaCompleta) : null,
        default        => null,
    };
    if (!$src) {
        throw new RuntimeException('No se pudo procesar el archivo con GD', 500);
    }

    $dst = imagecreatetruecolor($w, $h);
    if (!$dst) {
        throw new RuntimeException('No se pudo crear el buffer de recorte', 500);
    }

    // Preservar transparencia
    if (in_array($tipo, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }

    if (!imagecopy($dst, $src, 0, 0, $x, $y, $w, $h)) {
        throw new RuntimeException('No se pudo recortar la imagen', 500);
    }

    // Guardar con sufijo -recorte
    $dirFull  = dirname($rutaCompleta);
    $base     = pathinfo($rutaCompleta, PATHINFO_FILENAME);
    $ext      = pathinfo($rutaCompleta, PATHINFO_EXTENSION);
    $nuevaRuta = $dirFull . DIRECTORY_SEPARATOR . $base . '-recorte.' . $ext;

    $guardado = match ($tipo) {
        IMAGETYPE_JPEG => imagejpeg($dst, $nuevaRuta, 95),
        IMAGETYPE_PNG  => imagepng($dst, $nuevaRuta),
        IMAGETYPE_GIF  => imagegif($dst, $nuevaRuta),
        IMAGETYPE_WEBP => imagewebp($dst, $nuevaRuta, 95),
        IMAGETYPE_AVIF => imageavif($dst, $nuevaRuta, 95),
        default        => false,
    };

    if (!$guardado) {
        throw new RuntimeException('No se pudo guardar la imagen recortada', 500);
    }

    // Ruta relativa (misma convención que el cliente)
    $dirRel = dirname($ruta);
    $rutaRel = ($dirRel === '.' || $dirRel === '')
        ? $base . '-recorte.' . $ext
        : $dirRel . '/' . $base . '-recorte.' . $ext;

    // Miniatura
    $rutaMini = obtenerVistaPrevia($rutaRel, 'image', true);
    if (empty($rutaMini)) {
        throw new RuntimeException('No se pudo generar la miniatura', 500);
    }

    // Peso legible
    $peso = filesize($nuevaRuta);
    if ($peso === false) {
        throw new RuntimeException('No se pudo determinar el peso del archivo', 500);
    }
    $unidades = [' bytes', ' KB', ' MB', ' GB', ' TB', ' PB'];
    $pesoLegible = $peso . $unidades[0];
    for ($i = 1; $i < count($unidades); $i++) {
        if ($peso < (1024 ** $i)) {
            $pesoLegible = round($peso / (1024 ** ($i - 1)), 2) . $unidades[$i - 1];
            break;
        }
    }

    return [
        'rutaMini'     => $rutaMini,
        'rutaVisor'    => 'servir.php?f=' . rawurlencode($rutaRel),
        'ancho'        => $w,
        'alto'         => $h,
        'pesoLegible'  => $pesoLegible,
    ];
}

try {
    if (($_POST['q'] ?? '') !== 'recortar') {
        throw new RuntimeException('Acción no soportada', 400);
    }
    $contenido = recortarImagen($_POST);
    $status    = 200;
    $respuesta = jsonUnescaped(['contenido' => $contenido]);
} catch (RuntimeException $e) {
    $status = $e->getCode();
    if ($status < 400 || $status > 599) $status = 400;
    $respuesta = jsonUnescaped(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    $status    = 500;
    $respuesta = jsonUnescaped(['error' => 'Error inesperado: ' . $e->getMessage()]);
}

http_response_code($status);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

ob_end_clean();
echo $respuesta;