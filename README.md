# DAM (DDAMP)

Administrador de archivos digitales (Digital Asset Manager) en PHP y
JavaScript sin frameworks, pensado para revisar, etiquetar y organizar una
biblioteca multimedia desde el navegador.

Esta es una **nueva versión desarrollada desde cero**. Reemplaza a la
implementación anterior, que había crecido con muchas pruebas y se había
vuelto lenta de usar; aquella se conserva en la historia del repositorio
(hasta el commit que lo vacía) y esta versión prioriza ser ligera y fácil de
usar, aunque todavía no incluye todas las características de la anterior.

## Funcionalidad incluida

- Exploración del árbol de directorios del home del usuario, con listado de
  elementos ordenable por nombre, tamaño, tipo, extensión y fecha de
  modificación, en orden ascendente o descendente.
- Miniaturas de imágenes, video (poster extraído con FFmpeg) y audio, con
  caché local en `.minis/` y `.cache/`.
- Visor de medios con navegación por teclado y panel de información.
- Lectura y edición de metadatos con ExifTool: título, descripción, palabras
  clave, copyright, fecha y hora con zona horaria, ubicación y coordenadas
  GPS, y rotación. Para audio, lectura de metadatos con FFmpeg.
- Organización de archivos: archivar en `~/Media/Feed/AÑO/MES-día/`, mover,
  renombrar (con nombres sugeridos), enviar a la Papelera de macOS y mostrar
  en Finder.
- Ubicaciones guardadas y geocodificación inversa con exiftool.
- Detección de la red social de origen en textos y nombres de archivo, y
  sugerencias de nombres a partir de los datos locales.
- Servido de archivos multimedia que están fuera del document root mediante
  `servir.php`, validando que la ruta quede dentro del home del usuario.

## Requisitos

- macOS (usa `sips` y la Papelera del sistema).
- PHP 8.1 o superior con las extensiones `gd`, `mbstring` y `pdo_sqlite`.
- ExifTool, FFmpeg y FFprobe (por ejemplo, desde Homebrew en
  `/opt/homebrew/bin/`).

## Puesta en marcha

1. Servir la raíz del proyecto con un servidor web local. La app espera
   estar en la raíz del dominio: en `js/js.js`, la constante `raiz` vale
   `/api`. Si se sirve desde una subcarpeta, hay que ajustar esa constante
   (por ejemplo, `/dam2/api`).
2. Crear los datos locales a partir de los ejemplos versionados:

   ```bash
   cd datos
   cp nombres_ejemplo.json nombres.json
   cp ubicaciones_ejemplo.json ubicaciones.json
   cp origenes_ejemplo.json origenes.json
   ```

3. Las carpetas `.minis/` y `.cache/` se crean solas al usarse y su
   contenido no se versiona, igual que el de `pruebas/`.

## Estructura

- `index.php`: interfaz principal (exploración, listado y panel de
  información).
- `js/js.js`: interacción en el navegador.
- `css/`: hojas de estilo, servidas combinadas por `css/index.php`.
- `api/obtener-contenido/`: listado de directorios y archivos.
- `api/mini/`: generación y caché de miniaturas.
- `api/metadatos/`: lectura y guardado de metadatos.
- `api/organizar/`: archivar, mover, renombrar, borrar y mostrar en Finder.
- `funciones/sistema_archivos.php`: contenido, miniaturas, metadatos y
  operaciones sobre archivos.
- `funciones/soporte.php`: conversión de imágenes, fechas, ubicaciones,
  nombres sugeridos y utilidades compartidas.
- `funciones/endpoints.php`: respuestas JSON de la API.
- `servir.php`: proxy de archivos multimedia fuera del document root.
- `datos/`: datos locales (solo se versionan los `*_ejemplo.json`).
- `pruebas/`: scripts de prueba locales; su contenido no se versiona.