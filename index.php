<?php
$ruta = '<input type="hidden" name="ruta" value="">';
$asc = ' checked';
$orden = 'nombreArchivo';
$opciones = [
	'nombreArchivo' => 'Nombre',
	'peso' => 'Tamaño',
	'tipo' => 'Clase',
	'extension' => 'Extensión',
	'modificacion' => 'Modificación',
];
if(array_key_exists('ruta', $_GET)) $ruta = '<input type="hidden" name="ruta" value="'.$_GET['ruta'].'">';
if(array_key_exists('asc', $_GET) && is_numeric($_GET['asc'])):
	if($_GET['asc'] == 0) $asc = '';
endif;
if(array_key_exists('orden', $_GET)) $orden = $_GET['orden'];
?><!DOCTYPE html>
<html lang="es-mx">
	<head>
		<meta charset="utf-8">
		<title>DDAMP</title>
		<link href="css/?e=variables,animaciones,esqueleto,botones,elementos,infopanel" rel="stylesheet">
	</head>
	<body>
		<aside id="columnaExploracion" aria-label="Exploración" class="columna izquierda">
			<div class="botonera">
				<button id="botonConfiguracion" class="pestaña">⚙️</button>
			</div>
			<section id="panelExploracion" class="panel">
				<header>Árbol de directorios</header>
				<ul id="arbolDirectorios" class="parpadeante"><li>Cargando…</li></ul>
			</section>
		</aside>
		<main>
			<nav id="navegacionElementos">
				<form id="ordenElementos">
					<span class="vacio">Orden:</span><select name="orden"><?php
					foreach($opciones as  $k => $v):
						echo
						'<option value="'.$k.'"'.($orden == $k? 'selected':'').'>'.
						$v.
						'</option>';
					endforeach;
					?></select>
					<label><input type="checkbox" name="asc"<?php echo $asc ?>><span>AZ</span></label>
					<?php
					echo $ruta
					?><button name="orden">Ordenar</button>
				</form>
			</nav>
			<section id="contenedorElementos">
				<div class="parpadeante">Cargando…</div>
			</section>
			<footer id="barraEstado">
				Notas al pie
			</footer>
		</main>
		<aside id="columnaInformacion" aria-label="Información" class="columna derecha">
			<figure class="vistaPrevia vacio"></figure>
			<section id="panelInformacion" class="panel">
				<div id="contenidoPanelInformacion"></div>
			</section>
		</aside>
		<script async src="js/js.js?v=<?php echo filemtime('js/js.js') ?>"></script>
	</body>
</html>