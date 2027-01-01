const dominio = "http://example.com"
const raiz = '/api';
const endpointContenido = '/obtener-contenido/';
const nombreApp = 'DDAMP';
let observadorMedia;

const videoSoportado = ['mp4', 'webm', 'av1', 'mpg', '3gp', 'mov'];
const audioSoportado = ['mp3', 'm4a', 'ogg', 'oga', 'flac', 'wav'];
const audioMetadatos = ['mp3', 'm4a'];
const imagenSoportada = ['jpg', 'jpeg', 'avif', 'webp', 'png'];

let metaToken = 0;
// --- Manejo de URL e historial ----------------------------------------
// Esquema:
//   ?ruta=X[&orden=Y&asc=Z]   → vista de directorio
//   ?vista=claves             → lista de palabras clave
//   ?vista=claves&clave=X     → archivos con clave X
// Cada cambio de vista hace pushState; el evento popstate dispara
// manejarPopstate() que re-renderiza según la URL.
let enPopstate = false;
let ultimaRutaDirectorio = '';

// Compara dos query strings semánticamente (independiente de orden)
function queryEqual(a, b) {
	const pa = new URLSearchParams((a || '').replace(/^\?/, ''));
	const pb = new URLSearchParams((b || '').replace(/^\?/, ''));
	const sa = [...pa.entries()].map(([k, v]) => k + '=' + v).sort().join('&');
	const sb = [...pb.entries()].map(([k, v]) => k + '=' + v).sort().join('&');
	return sa === sb;
}

// pushState sólo si la URL es diferente (evita duplicados en guardados,
// refrescos y dobles disparos)
function pushUrlIfChanged(query, state) {
	if (!queryEqual(location.search, query)) {
		history.pushState(state, "", query);
	}
}
// Cancelación peticiones
let controladorActual = null;
function nuevaPeticion() {
	controladorActual?.abort();
	controladorActual = new AbortController();
	return controladorActual.signal;
}
// Evitar clics extras
let temporizadorClick = null;
let articuloActivo = null;
const RETRASO_CLICK = 250; //ms
// --- Selección real (resaltar + panel) ---
function seleccionarArticulo(articulo, doble = false) {
	if(!doble){
		if (articulo !== articuloActivo) {
			if (articuloActivo) articuloActivo.classList.remove('activo');
			articuloActivo = articulo;
		}
		articulo.classList.add('activo');
	}

	resaltarElemento(articulo);
	if(doble) {
		if(articulo.classList.contains('dir')) {
			abrirRuta(articulo);
		} else if(tieneClase(articulo, imagenSoportada)
			|| tieneClase(articulo, videoSoportado)
			|| tieneClase(articulo, audioSoportado)) {
				abrirMedia(articulo);
		} else if (tieneClase(articulo, ['image', 'video'])) {
			abrirMediaNoSoportada(articulo);
		}
	}
}
function tieneClase(elemento, clases){
	return clases.some(clase => elemento.classList.contains(clase));
}
function urlServir (ruta) {
	return `servir.php?f=${encodeURIComponent(ruta)}`;
}

/* ============================================================
   Utilidad: obtener el botón sin depender del binding de `this`
   Permite llamar como: addEventListener, fn.call(btn), fn(btn)
   ============================================================ */
function obtenerBoton(ctx, event) {
	if (ctx instanceof HTMLElement) return ctx;
	if (event instanceof HTMLElement) return event;
	if (event && event.currentTarget instanceof HTMLElement) return event.currentTarget;
	return null;
}
/* Contrae los hermanos <li> expandidos del mismo nivel (excluye `rama`) */
function contraerHermanos(rama) {
	const contenedor = rama.parentElement;         // el <ul> padre
	if (!contenedor) return;

	// Importante: recorrer SOLO los <li> hijos directos, NO los botones
	Array.from(contenedor.children).forEach((hermano) => {
		if (hermano === rama) return;
		if (hermano.tagName !== 'LI') return;
		if (!hermano.classList.contains('expandida')) return;

		const btn = hermano.querySelector(':scope > .ramaContraer');
		if (btn) contraerRama.call(btn, null);
	});
}
function alternarRama(event) {
	const btn = obtenerBoton(this, event);
	const rama = btn.parentElement;
	rama.classList.contains('expandida') ? contraerRama(event) : expandirRama(event);
}
/* ============================================================
   expandirRama
   ============================================================ */
async function expandirRama(event) {
	const boton = obtenerBoton(this, event);
	if (!boton) return;

	const rama = boton.parentElement;
	if (!rama || rama.classList.contains('expandida')) return;   // ya expandida → no-op

	// 1) Contraer hermanos del mismo nivel
	// Desactivado para evitar confusiones al navegar
	//contraerHermanos(rama);

	const nivel   = boton.dataset.nivel;
	const ramaID  = boton.dataset.id;
	const identificador = `rama-${nivel}-${ramaID}`;

	// 2) Placeholder "Cargando…"
	const subRama = document.createElement('ul');
	subRama.id = 'sub' + identificador;
	subRama.classList.add('subRama', 'parpadeante');
	const tempLi = document.createElement('li');
	tempLi.textContent = 'Cargando…';
	subRama.appendChild(tempLi);
	rama.appendChild(subRama);

	// 3) Cambiar el botón 📁 → 📂 (solo el botón directo del li)
	const btn = rama.querySelector(':scope > .ramaExpandir');
	if (btn) {
		btn.addEventListener('click', alternarRama);
		btn.classList.remove('ramaExpandir');
		btn.classList.add('ramaContraer');
		btn.classList.remove('contraida');
		btn.classList.add('expandida');
		btn.textContent = '📂';
	}
	rama.classList.remove('contraida');
	rama.classList.add('expandida');

	// 4) Cargar contenido
	const siguienteNivel = String(Number(nivel) + 1);
	const url = raiz + '/obtener-contenido/?arc=0&ruta=' + encodeURIComponent(boton.dataset.ruta);
	try {
		await obtenerContenido(url, subRama, true, siguienteNivel);
	} catch (err) {
		console.error('Error cargando contenido:', err);
	} finally {
		subRama.classList.remove('parpadeante');

		// ¿Quedó vacía o solo con el placeholder "Cargando…"?
		const hijos = subRama.children.length;
		const soloPlaceholder =
			hijos === 0 ||
			(hijos === 1 && (
				subRama.firstElementChild === tempLi ||
				subRama.firstElementChild.textContent.trim() === 'Cargando…'
			));

		if (soloPlaceholder) {
			subRama.innerHTML = '';
			const msg = document.createElement('li');
			msg.className = 'sinSubdirectorios vacio';
			msg.textContent = '— Sin subdirectorios —';
			subRama.appendChild(msg);

			// Marca la rama para no volver a pedir lo mismo al reexpandir
			rama.dataset.vacia = 'true';
		}
	}
}
/* ============================================================
   contraerRama
   ============================================================ */
function contraerRama(event) {
	const boton = obtenerBoton(this, event);
	if (!boton) return;

	const rama = boton.parentElement;
	if (!rama) return;

	// 1) Eliminar la subrama (buscándola por selector, no por posición)
	const subRama = rama.querySelector(':scope > ul.subRama');
	if (subRama) rama.removeChild(subRama);

	rama.classList.remove('expandida');
	rama.classList.add('contraida');

	// 2) Cambiar el botón 📂 → 📁
	const btn = rama.querySelector(':scope > .ramaContraer');
	if (btn) {
		btn.addEventListener('click', alternarRama);
		btn.classList.remove('ramaContraer');
		btn.classList.add('ramaExpandir');
		btn.classList.remove('expandida');
		btn.classList.add('contraida');
		btn.textContent = '📁';
	}
}
async function mostrarContenido(event) {
	const boton = obtenerBoton(this, event);
	if (!boton) return;

	abrirRuta(event);
}
function mostrarCargando(){
	const contenedorElementos = document.getElementById('contenedorElementos');
	const tempDiv = document.createElement('div');
	tempDiv.id = 'tempCargando';
	tempDiv.classList.add('parpadeante');
	tempDiv.textContent = 'Cargando…';
	contenedorElementos.replaceChildren(tempDiv);
}
function tamanoLegible(bytes) {
	const unidades = [' bytes', ' KB', ' MB', ' GB', 'TB', 'PB'];

	for (let i = 1; i < unidades.length; i++) {
		if (bytes < Math.pow(1024, i)) {
			return (Math.round((bytes / Math.pow(1024, i - 1)) * 100) / 100) + unidades[i - 1];
		}
	}
	return bytes + unidades[0];
}
function fechaLegible(timestamp) {
	const fecha = new Date(timestamp * 1000);
	const agregaZero = (val, tam = 2) => `${val}`.padStart(tam, '0');
	let valores = {
		yyyy: fecha.getUTCFullYear(),
		m: fecha.getUTCMonth() + 1,
		d: fecha.getUTCDate(),
		h: fecha.getUTCHours(),
		mi: fecha.getUTCMinutes(),
		s: fecha.getUTCSeconds(),
		ms: fecha.getUTCMilliseconds(),
	}
	// Agregar ceros iniciales a todos excepto el año
	Object.keys(valores).filter(k => k != 'yyyy').forEach(k => {
		valores[k] = agregaZero(valores[k], k == 'ms' ? 3 : 2);
	});

	return `${valores.yyyy}/${valores.m}/${valores.d} ${valores.h}:${valores.mi}:${valores.s}`;
}
async function mostrarArchivosConClave(ev) {
	const lista = document.getElementById('listaPalabrasClave');
	lista.querySelectorAll('button.activo').forEach(b => b.classList.remove('activo'));
	ev.target.classList.add('activo');
	const clave = ev.target.dataset.clave;
	const orden = ev.target.dataset.orden ?? 'asc';
	await mostrarArchivosConClavePorClave(clave, orden);
}

async function mostrarArchivosConClavePorClave(clave, orden = 'asc') {
	limpiarContenido();

	if (!enPopstate) {
		const params = new URLSearchParams();
		params.set('vista', 'claves');
		params.set('clave', clave);
		if (orden !== 'asc') params.set('orden', orden);
		pushUrlIfChanged('?' + params.toString(), { vista: 'claves', clave, orden });
	}
	actualizarTitulo('Palabras clave: ' + clave);

	const objetivo = document.getElementById("contenedorElementos");
	const url = raiz + '/claves/?p=' + encodeURIComponent(clave) + '&o=' + encodeURIComponent(orden);
	try {
		const respuesta = await fetch(url);
		let datos;
		try { datos = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || datos.error) {
			throw new Error(datos.error ?? `Estado: (${respuesta.status})`);
		}
		if (datos.contenido.length === 0) {
			const articulo = document.createElement('article');
			articulo.innerText = 'No se encontraron elementos con la palabra clave ' + clave;
			objetivo.replaceChildren(articulo);
			return;
		}
		let i = 1;
		datos.contenido.forEach(el => {
			const articulo = document.createElement("article");
			articulo.id = `articulo-${i}`;
			const tipo = el.clase_archivo;
			const ext = el.formato_archivo;
			articulo.classList.add(tipo, ext);
			articulo.title = el.nombre_archivo;
			articulo.dataset.ruta = el.ruta_archivo + '/' + el.nombre_archivo;
			const miniatura = document.createElement("figure");
			miniatura.classList.add("miniatura");
			const encabezado = document.createElement("header");
			const nombre = document.createElement("div");
			nombre.classList.add("nombre");
			nombre.innerText = el.nombre_archivo;
			const info = document.createElement("div");
			info.classList.add("info");
			encabezado.append(nombre, info);
			const bannerExtension = document.createElement("div");
			bannerExtension.classList.add("extension");
			bannerExtension.innerText = ext;
			articulo.append(miniatura, encabezado, bannerExtension);
			if (i == 1) objetivo.replaceChildren(articulo);
			else objetivo.appendChild(articulo);
			i++;
		});
		const plural = (datos.total !== 1) ? 's' : '';
		const cantidad = Number(datos.total).toLocaleString('en-MX');
		document.getElementById('barraEstado').replaceChildren(`${cantidad} elemento${plural}.`);
		crearObservador();
	} catch (error) {
		const articulo = document.createElement('article');
		articulo.innerText = error.message;
		objetivo.replaceChildren(articulo);
		console.error(error.message);
	} finally {
		objetivo.classList.remove('parpadeante');
	}
}
async function obtenerClaves() {
	limpiarContenido();
	const contenedor = document.getElementById('contenedorElementos');
	contenedor.classList.remove('parpadeando');
	contenedor.innerText = '';
	const botones = document.querySelectorAll('#columnaExploracion .botonera button');
	botones.forEach(b => { b.disabled = false; b.classList.remove('inactivo'); });
	const boton = document.getElementById('botonEtiquetas');
	boton.disabled = true;
	boton.classList.add('inactivo');
	const objetivo = document.getElementById('panelExploracion');
	const titulo = document.createElement('header');
	titulo.innerText = 'Palabras clave';
	const ul = document.createElement('ul');
	ul.id = 'listaPalabrasClave';
	ul.classList.add('parpadeante');
	ul.innerHTML = '<li>Cargando…</li>';
	objetivo.replaceChildren(titulo, ul);

	// Actualizar URL: sólo si no estamos ya en modo claves (evita push
	// innecesario cuando se llama desde enviarMetadatos tras un guardado)
	if (!enPopstate) {
		const current = new URLSearchParams(location.search);
		if (current.get('vista') !== 'claves') {
			pushUrlIfChanged('?vista=claves', { vista: 'claves' });
		}
	}
	actualizarTitulo('Palabras clave');

	try {
		const respuesta = await fetch(raiz + '/claves/');
		let datos;
		try { datos = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || datos.error) {
			throw new Error(datos.error ?? `Estado: (${respuesta.status})`);
		}
		if (!datos.contenido || datos.contenido.length === 0) {
			const li = document.createElement('li');
			li.className = 'vacio';
			li.innerText = 'No se encontraron palabras clave.';
			ul.classList.remove('parpadeante');
			ul.replaceChildren(li);
			return;
		}
		let i = 1;
		datos.contenido.forEach(pc => {
			const li = document.createElement('li');
			li.className = 'rama';
			const boton = document.createElement('button');
			boton.dataset.clave = pc.clave;
			boton.id = 'b' + i;
			boton.innerText = '🏷️ ' + pc.clave + '(' + pc.total_archivos + ')';
			boton.addEventListener('click', mostrarArchivosConClave);
			li.append(boton);
			if (i === 1) { ul.replaceChildren(li); ul.classList.remove('parpadeante'); }
			else { ul.append(li); }
			i++;
		});
		objetivo.replaceChildren(titulo, ul);
	} catch (error) {
		console.error(error.message);
	}
}
async function obtenerDirectorios() {
	limpiarContenido();
	const contenedor = document.getElementById('contenedorElementos');
	contenedor.classList.remove('parpadeando');
	contenedor.innerText = '';
	const botones = document.querySelectorAll('#columnaExploracion .botonera button');
	botones.forEach(b => {
		b.disabled = false;
		b.classList.remove('inactivo');
	});
	const boton = document.getElementById('botonDirectorio');
	boton.disabled = true;
	boton.classList.add('inactivo');
	const objetivo = document.getElementById('panelExploracion');
	const titulo = document.createElement('header');
	titulo.innerText = 'Árbol de directorios';
	const ul = document.createElement('ul');
	ul.id = 'arbolDirectorios';
	ul.classList.add('parpadeante');
	ul.innerHTML = '<li>Cargando…</li>';
	objetivo.replaceChildren(titulo, ul);
	obtenerContenido(crearUrlContenido('', true), ul);
}
async function obtenerContenido(url, objetivo, arbol = true, nivel = 1) {

	try {
		let respuesta;
		if (arbol) {
			respuesta = await fetch(url);
		} else {
			clearTimeout(temporizadorClick);
			respuesta = await fetch(url, { signal: nuevaPeticion() });
		}

		let datos;
		try { datos = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || datos.error) {
			throw new Error(datos.error ?? `Estado: (${respuesta.status})`);
		}

		let i = 1;
		let errorElemento = 0;
		datos.contenido.forEach(el => {
			if(el.nombreBase == 'Library') {
				return;
			}
			try {
				if (arbol) {
					if(el.tipo == 'dir'){
						// Elemento <li>: la rama
						const directorio = document.createElement("li");
						directorio.id = `rama-${nivel}-${i}`;
						directorio.classList.add("rama", "contraida");

						// Botón para expandir el directorio
						const botonExpandir = document.createElement("button");
						botonExpandir.innerText = "📁";
						botonExpandir.dataset.id = i;
						botonExpandir.dataset.nivel = nivel;
						botonExpandir.dataset.ruta = el.rutaNombre;
						botonExpandir.classList.add("ramaExpandir", "contraida");
						botonExpandir.addEventListener("click", alternarRama);

						// Botón para mostrar el contenido del directorio
						const botonMostrar = document.createElement("button");
						botonMostrar.dataset.id = i;
						botonMostrar.dataset.nivel = nivel;
						botonMostrar.dataset.ruta = el.rutaNombre;
						botonMostrar.classList.add("ramaMostrar");
						botonMostrar.addEventListener("click", mostrarContenido);
						botonMostrar.innerText = el.nombreBase;

						// Agrega botones a la rama
						directorio.append(botonExpandir, botonMostrar);

						if(i == 1) {
							objetivo.replaceChildren(directorio);
						} else {
							objetivo.appendChild(directorio);
						}

						i++;
					}
				} else {
					const salto = document.createElement("br");

					const articulo = document.createElement("article");
					articulo.id = `articulo-${i}`;
					const tipo = String(el.tipo || '').trim().toLowerCase();
					if (tipo) articulo.classList.add(tipo);


					if(el.tipo !== 'dir' && el.extension) {
						const ext = String(el.extension).trim().toLowerCase();
						if (ext && /^[\w.-]+$/.test(ext)) {
							articulo.classList.add(ext);
						}
					}
					articulo.dataset.ruta = el.rutaNombre;
					articulo.title = el.nombreArchivo;

					// Contenedor de representación visual
					const miniatura = document.createElement("figure");
					miniatura.classList.add("miniatura");

					const encabezado = document.createElement("header");
					const nombre = document.createElement("div");
					nombre.classList.add("nombre");
					nombre.innerText = el.nombreArchivo;
					const info = document.createElement("div");
					info.classList.add("info");

					if(el.dimensiones) {
						const dimensiones = document.createElement("div");
						dimensiones.classList.add("mediaInfo");
						dimensiones.append(el.dimensiones);
						info.append(dimensiones);
					}
					if (el.peso) {
						info.append(tamanoLegible(el.peso));
					} else {
						// info.append('–');
					}
					if (el.creacion) {
						info.append(salto, fechaLegible(el.creacion));
					}
					encabezado.append(nombre, info);
					articulo.append(miniatura, encabezado);

					// extension a mostrar
					if(el.extension) {
						const bannerExtension = document.createElement("div");
						bannerExtension.classList.add("extension");
						bannerExtension.innerText = el.extension;
						articulo.append(bannerExtension);
					}

					if(i == 1) {
						objetivo.replaceChildren(articulo);
					} else {
						objetivo.appendChild(articulo);
					}

					i++;
				}
			} catch (err) {
				errorElemento++;
				console.warn('No se pudo renderizar el elemento', el, err);
			}
		});

		if(!arbol) {
			// Mensaje en barra de estado
			let plural = '';
			if(datos.total !== 1) {
				plural = 's'
			}
			let cantidad = Number(datos.total).toLocaleString('en-MX');
			const mensaje = `${cantidad} elemento${plural}.`;
			const barraEstado = document.getElementById('barraEstado');
			barraEstado.replaceChildren(mensaje);
			let mensajeError = '';
			if (errorElemento) {
				if (errorElemento > 1) {
					plural = 's no pudieron mostrarse';
				} else {
					plural = ' no pudo mostrarse'
				}
				plural = errorElemento > 1 ? 's' : '';
				mensajeError = ` ${errorElemento.toLocaleString('es-MX')} elemento${plural}.`;
				barraEstado.append(mensajeError);
			}

			// Observador de imagenes
			crearObservador();

		}

	} catch (error) {
		arbol = error.message;
		console.error(error.message);
	} finally {
		objetivo.style.opacity = 0;
		objetivo.classList.remove('parpadeante');
		objetivo.style.opacity = 1;
	}
}
async function cargarDirectorio(rutaPath) {
	ultimaRutaDirectorio = rutaPath;
	limpiarContenido();
	const objetivo = document.getElementById('contenedorElementos');
	const ruta = crearUrlContenido(rutaPath);
	const rutaBoton = crearUrlContenido(rutaPath, false, true);
	try { await obtenerContenido(ruta, objetivo, false); }
	catch(e) { console.error('cargarDirectorio() Error cargando contenido:', e); }
	finally { contenidoFinally(objetivo, rutaBoton); }
}

async function abrirRuta(event) {
	const boton = obtenerBoton(this, event);
	if (!boton) return;
	await cargarDirectorio(boton.dataset.ruta);
}
async function obtenerDirectorios(rutaPath = null) {
	// Si se llama como listener de click, el argumento es un Event: descartarlo
	if (typeof rutaPath !== 'string') rutaPath = null;

	limpiarContenido();
	const contenedor = document.getElementById('contenedorElementos');
	contenedor.classList.remove('parpadeando');
	contenedor.innerText = '';

	const botones = document.querySelectorAll('#columnaExploracion .botonera button');
	botones.forEach(b => { b.disabled = false; b.classList.remove('inactivo'); });
	const boton = document.getElementById('botonDirectorio');
	boton.disabled = true;
	boton.classList.add('inactivo');

	const objetivo = document.getElementById('panelExploracion');
	const titulo = document.createElement('header');
	titulo.innerText = 'Árbol de directorios';
	const ul = document.createElement('ul');
	ul.id = 'arbolDirectorios';
	ul.classList.add('parpadeante');
	ul.innerHTML = '<li>Cargando…</li>';
	objetivo.replaceChildren(titulo, ul);
	obtenerContenido(crearUrlContenido('', true), ul);

	// Cargar contenido del último directorio (o raíz)
	const rutaFinal = rutaPath !== null ? rutaPath : ultimaRutaDirectorio;
	await cargarDirectorio(rutaFinal);
}
function crearVisor(){
	const visor = document.createElement('div');
	visor.id = 'visor';
	visor.addEventListener('click', cerrarVisor);
	const cerrar = document.createElement('button');
	cerrar.innerText = 'Cerrar';
	cerrar.className = 'botonCerrar';
	cerrar.addEventListener('click', cerrarVisor);
	visor.append(cerrar);

	document.addEventListener('keydown', manejarTeclasVisor);
	return visor;
}
function cerrarVisor(){
	const visor = document.getElementById('visor');
	if(!visor) return;
	liberarMediaEn(visor);
	document.removeEventListener('keydown', manejarTeclasVisor);
	visor.remove();
}
function manejarTeclasVisor(ev) {
	const visor = document.getElementById('visor');
	if (!visor) return;

	// Si el foto está en un campo editable, dejar que las flechas hagan lo suyo
	if (esCampoEditable(document.activeElement)) return;

	if(ev.key === 'ArrowRight') {
		const btn = visor.querySelector('.botonSiguiente');
		if (btn) { ev.preventDefault(); btn.click(); }
	} else if(ev.key === 'ArrowLeft') {
		const btn = visor.querySelector('.botonAnterior');
		if (btn) { ev.preventDefault(); btn.click(); }
	} else if (ev.key === 'Escape') {
		cerrarVisor();
	}
}
function esCampoEditable(el) {
	if(!el) return false;
	if(el.isContentEditable) return true;
	const tag = el.tagName;
	return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';
}
function liberarMediaEn(contenedor){
	contenedor.querySelectorAll('video, audio').forEach(m => {
		m.pause();
		m.removeAttribute('src');
		m.load();
	});
}
function abrirMedia(event) {
	cerrarVisor();
	const el = obtenerBoton(this, event);
	if (!el) return;
	const objetivo = document.getElementById('contenedorElementos');
	const ancho = objetivo.clientWidth;
	let elemento = '';
	let controls = false;
	if(el.classList.contains('image')){
		elemento = 'img';
	} else if(el.classList.contains('video')){
		elemento = 'video';
		controls = true;
	} else if(el.classList.contains('audio')){
		elemento = 'audio';
		controls = true;
	}

	const media = document.createElement(elemento);
	media.src = urlServir(el.dataset.ruta);
	media.addEventListener('click', (ev) => {ev.stopPropagation();})
	if(controls){
		media.controls = true;
		media.autoplay = true;
		media.playsInline = true;
		media.loop = true;
	}
	media.style.maxWidth = `${ancho}px`;

	const visor = crearVisor();
	visor.append(media);
	objetivo.append(visor);
	if (elemento === 'video' && !el.classList.contains('soloAudio')) {
		visor.append(crearControlesFrame(media, el.dataset.ruta));
	}
	// Botón de recorte sólo debe aparecer en imágenes soportadas
	if (elemento === 'img' && tieneClase(el, imagenSoportada)) {
		visor.append(crearControlesRecorte(media, el.dataset.ruta));
	}
	navegaciónVisor(el, objetivo, visor);
}
function agregarBotonesVisor (elemento, siguiente = true) {
	let el = elemento;
	while (el) {
		if(tieneClase(el, ['image', 'video'])) {
			const boton = document.createElement('button');
			boton.dataset.ruta = el.dataset.ruta;
			boton.dataset.articleId = el.id;
			if(tieneClase(el, ['image'])) {
				boton.classList.add('image');
			} else if (tieneClase(el, ['video'])) {
				boton.classList.add('video');
			}
			[...imagenSoportada, ...videoSoportado, ...audioSoportado].forEach(fmt => {
				if (el.classList.contains(fmt)) boton.classList.add(fmt);
			});
			if(el.classList.contains('pdf')){
				boton.classList.add('pdf');
			};
			if(siguiente) {
				boton.classList.add('botonSiguiente');
				boton.innerText = '⟫';
			} else {
				boton.classList.add('botonAnterior');
				boton.innerText = '⟪';
			}
			// Para visualizar imagenes, el servidor crea una copia en formato soportado de imagenes no soportadas, por lo que se puede usar abrirMedia() sin problema
			if(tieneClase(el, videoSoportado)
			|| (tieneClase(el, ['image']) && !tieneClase(el, ['pdf']))) { 
				boton.addEventListener('click', (ev) => {
					abrirMedia(ev);
					ev.stopPropagation();
				});
			}
			// Para los videos o PDF si se requiere usar abrirMediaNoSoportada()
			else if(tieneClase(el, ['video', 'pdf'])) {
				boton.addEventListener('click', (ev) => {
					abrirMediaNoSoportada(ev);
					ev.stopPropagation();
				});
			}
			return boton;
		}
		if(siguiente) {
			el = el.nextElementSibling;
		} else {
			el = el.previousElementSibling;
		}
	}
	return null;
}
function crearControlesFrame(video, rutaVideo) {
	const contenedor = document.createElement('div');
	contenedor.className = 'controlesFrame';

	// Solo ofrecer formatos que el navegador pueda codificar
	const formatos = [
		{ mime: 'image/avif', ext: 'avif', label: 'AVIF', quality: 0.8 },
		{ mime: 'image/webp', ext: 'webp', label: 'WEBP', quality: 0.9 },
		{ mime: 'image/jpeg', ext: 'jpg',  label: 'JPG',  quality: 0.92 },
		//PNG puede resultar excesivamente grande y fallar al enviar a guardar
		//{ mime: 'image/png',  ext: 'png',  label: 'PNG'  },   // sin quality (lossless)
	].filter(f => canvasSoportaMime(f.mime));

	const selector = document.createElement('select');
	selector.className = 'formatoFrame';
	formatos.forEach(({ mime, label }) => {
		const opt = document.createElement('option');
		opt.value = mime;
		opt.textContent = label;
		selector.append(opt);
	});
	selector.addEventListener('click', (ev) => ev.stopPropagation()); 

	const boton = document.createElement('button');
	boton.className = 'capturarFrame';
	boton.type = 'button';
	boton.innerText = '📸';
	boton.title = 'Extraer frame actual';
	boton.addEventListener('click', async (ev) => {
		ev.stopPropagation();
		const formato = formatos.find(f => f.mime === selector.value);
		if (formato) await capturarFrame(video, rutaVideo, formato);
	});

	contenedor.append(selector, boton);
	contenedor.addEventListener('click', (ev) => ev.stopPropagation());
	return contenedor;
}
function canvasSoportaMime(mime) {
	const c = document.createElement('canvas');
	c.width = c.height = 1;
	try {
		return c.toDataURL(mime).startsWith(`data:${mime}`);
	} catch {
		return false;
	}
}
async function capturarFrame(video, rutaVideo, formato) {
	if (!video || video.readyState < 2 /* HAVE_CURRENT_DATA */) {
		alert('El video aún no está listo.');
		return;
	}
	const t = video.currentTime;

	// Nombre del frame: mismo directorio, mismo nombre base + posición + ext
	const nombreVideo = rutaVideo.split('/').pop();
	const nombreBase  = nombreVideo.replace(/\.[^.]+$/, '');   // quita extensión del video
	const posicion    = t.toFixed(3);                           // "12.345"
	const nombreFrame = `${nombreBase}_${posicion}s.${formato.ext}`;
	const rutaFrame   = rutaVideo.replace(/[^/]+$/, nombreFrame);

	// Draw al canvas al tamaño nativo del video
	const canvas = document.createElement('canvas');
	canvas.width  = video.videoWidth;
	canvas.height = video.videoHeight;
	if (canvas.width === 0 || canvas.height === 0) {
		alert('El video no tiene imagen (¿solo audio?).');
		return;
	}
	const ctx = canvas.getContext('2d');
	ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

	// Codificar
	const blob = await new Promise(resolve =>
		canvas.toBlob(resolve, formato.mime, formato.quality)
	);
	if (!blob || blob.type !== formato.mime) {
		alert(`El navegador no pudo codificar en ${formato.label}.`);
		return;
	}

	// Subir
	const datos = new FormData();
	datos.append('r', rutaVideo);   // ruta video
	datos.append('q', 'guardar-frame');
	datos.append('d', rutaFrame);         // ruta destino
	datos.append('frame', blob, nombreFrame);

	try {
		const respuesta = await fetch('api/organizar/', {
			method: 'POST',
			body: datos,
		});
		
		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		mostrarMensajeVisor(info.salida ?? `Frame guardado: ${nombreFrame}`, 'success');
		agregarNuevaImagen(rutaVideo, rutaFrame, nombreFrame, formato.ext);
	} catch (e) {
		console.error(e);
		mostrarMensajeVisor(`Error: ${e.message}`, 'error');
	}
}
function mostrarMensajeVisor(texto, tipo = 'success') {
	const visor = document.getElementById('visor');
	if (!visor) return;
	let msg = visor.querySelector('.mensajeVisor');
	if (!msg) {
		msg = document.createElement('div');
		msg.className = 'mensajeVisor';
		visor.append(msg);
	}
	msg.textContent = texto;
	msg.style.color = tipo === 'error' ? 'red' : 'var(--text-success)';
	clearTimeout(msg._t);
	msg._t = setTimeout(() => msg.remove(), 3000);
}
function agregarNuevaImagen(rutaVideo, rutaImagen, nombreArchivo, extension) {
	if(rutaImagen === '' || nombreArchivo === '' || extension == '') return;

	const articulo = document.createElement('article');
	articulo.classList.add('image', extension.toLowerCase());
	articulo.dataset.ruta = rutaImagen;
	articulo.title = nombreArchivo;
	articulo.id = "nuevaImagen-" + Math.ceil(Math.random() * 9999);

	const miniatura = document.createElement("figure");
	miniatura.classList.add("miniatura");

	const encabezado = document.createElement("header");
	const nombre = document.createElement("div");
	nombre.classList.add("nombre");
	nombre.innerText = nombreArchivo;
	const info = document.createElement("div");
	info.classList.add("info");

	encabezado.append(nombre, info);
	articulo.append(miniatura, encabezado);

	const bannerExtension = document.createElement("div");
	bannerExtension.classList.add("extension");
	bannerExtension.innerText = extension;
	articulo.append(bannerExtension);

	const objetivo = document.getElementById("contenedorElementos");
	const actual = objetivo.querySelector('article[data-ruta="'+rutaVideo+'"]');
	//objetivo.prepend(articulo);
	actual.after(articulo);
	obtenerInfoMedia(articulo);
	const botonSiguiente = document.querySelector("#visor .botonSiguiente");
	botonSiguiente.dataset.ruta = rutaImagen;
	botonSiguiente.dataset.articleId = articulo.id;
	if(tieneClase(botonSiguiente, ['video'])){
		botonSiguiente.classList.replace('video', 'image');
	} else if (tieneClase(botonSiguiente, ['audio'])) {
		botonSiguiente.classList.replace('audio', 'image');
	}
}
/* PENDIENTE: Solicitar una imagen temporal a tamaño completo para mostrar en el visor para los formatos de imagenes no soportadas
 CORREGIR: Creación de la URL para la petición fetch()
*/
async function abrirMediaNoSoportada(event) {
	const articulo = obtenerBoton(this, event);
	if (!articulo) return;
	const url = new URL(`${dominio}${raiz}/mini/`);
	url.searchParams.set("r", articulo.dataset.ruta);
	url.searchParams.set("grande", "1");
	if(articulo.classList.contains("image")) {
		 url.searchParams.set("tipo", "image");
	} else if(articulo.classList.contains("video")) {
		url.searchParams.set("tipo", "video");
	} else if(articulo.classList.contains("audio")) {
		url.searchParams.set("tipo", "audio");
	} else {
		console.info("Tipo no soportado:", tipo);
		return;
	}

	const ruta = url.pathname + url.search;

	try {
		const respuesta = await fetch(ruta);

		let datos;
		try { datos = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || datos.error) {
			throw new Error(datos.error ?? `Estado: (${respuesta.status})`);
		}

		if(datos.contenido.url != "") {
			crearVistaPrevia(datos, articulo);
		} else {
			throw new Error(`URL de imagen ${ruta} vacía.`);
		}
	} catch (e) {
		console.error('No se pudo mostrar la imagen', ruta, e);
	}
}
function crearVistaPrevia(datos, articulo) {
	const objetivo = document.getElementById('contenedorElementos');
	const maximaDimension = objetivo.clientWidth;
	const imgTag = new Image();

	imgTag.height = datos.contenido.alto;
	imgTag.width = datos.contenido.ancho;
	imgTag.src = datos.contenido.url;
	imgTag.style.height = 'auto';
	imgTag.style.width = 'auto';
	imgTag.style.maxWidth = maximaDimension + 'px';
	imgTag.style.maxHeight = maximaDimension + 'px';
	imgTag.addEventListener('click', (ev) => {ev.stopPropagation();});
	if(articulo.classList.contains('pdf')) {
		imgTag.classList.add('pdf');
	}
	cerrarVisor();
	const visor = crearVisor();
	visor.append(imgTag);
	objetivo.append(visor);
	navegaciónVisor(articulo, objetivo, visor);
}
function navegaciónVisor(articulo, objetivo, visor) {
	let eb = null;
	if(articulo.id) {
		eb = articulo;
	} else if(articulo.dataset.articleId) {
		eb = objetivo.querySelector('#' + articulo.dataset.articleId);
		if (articuloActivo !== eb) {
			if (articuloActivo) articuloActivo.classList.remove('activo');
			eb.classList.add('activo');
			articuloActivo = eb;
		}
		resaltarElemento(eb);
		eb.scrollIntoView({block: "nearest"});
	}

	if (eb) {
		const botonSiguiente = agregarBotonesVisor(eb.nextElementSibling);
		const botonAnterior = agregarBotonesVisor(eb.previousElementSibling, false);

		if (botonAnterior) { visor.append(botonAnterior);}
		if (botonSiguiente) { visor.append(botonSiguiente);}
	}
}
async function resaltarElemento(articulo) {
	const panel = document.getElementById('contenidoPanelInformacion');
	if (panel.dataset.rutaActual === articulo.dataset.ruta) return;

	articulo.parentElement.querySelectorAll(".resaltado").forEach(el => {
		el.classList.remove("resaltado");
	});
	articulo.classList.add("resaltado");

	if(articulo.classList.contains('roto')){
		quitarMiniaturaDelPanel();
		return
	}

	const ruta = articulo.dataset.ruta;
	const clase = articulo.classList[0];
	let formato = '';
	if (articulo.classList[1] && articulo.classList[1] !== 'resaltado'){
		formato = articulo.classList[1];
	}

	const imgMini = articulo.querySelector('img');
	if(imgMini){
		mostrarMiniaturaEnPanel(imgMini.src, clase, formato, ruta);
	} else {
		quitarMiniaturaDelPanel(clase, formato, ruta);
	}
	panel.dataset.rutaActual = ruta;

	mostrarNombreEnPanel(articulo, clase, formato);
	if(clase == 'image' || clase == 'video'){
		if(formato !== 'pdf'){
			leerMetadatos(articulo);
		}
	} else if (clase == 'audio') {
		if(audioMetadatos.some(valor => articulo.classList.contains(valor))) {
			leerMetadatosAudio(articulo);
		}
	}

	return;
}
function banderaEmoji(codigoPais) {
	if(typeof codigoPais !== "string" || !/^[A-Za-z]{2}$/.test(codigoPais)) {
		return codigoPais;
	}
	return String.fromCodePoint(...[...codigoPais.toUpperCase()].map(char => char.charCodeAt(0) + 0x1F1A5));
}
async function obtenerJsonOpcional(url) {
	try {
		const r = await fetch(url, {signal: nuevaPeticion() });
		return r.ok ? await r.json() : {};
	} catch (e) {
		console.warn (`No se pudo leer ${url}:`, e.message);
		return {};
	}
}
async function leerMetadatos(articulo) {
	const miToken = ++metaToken;
	const urlMetadatos = new URL(`${dominio}${raiz}/metadatos/`);
	urlMetadatos.searchParams.set("r", articulo.dataset.ruta);
	const urlMeta = urlMetadatos.pathname + urlMetadatos.search;
	// Formulario
	const formulario = document.createElement('form');
	formulario.id = 'formularioMetadatos';
	formulario.method = 'post';
	formulario.action = 'api/metadatos/';

	const inputFecha = document.createElement('input');
	inputFecha.type = 'date';
	inputFecha.name = 'fecha';
	const inputHora = document.createElement('input');
	inputHora.type = 'time';
	inputHora.name = 'hora';
	inputHora.step = 1;
	const inputOffset = document.createElement('input');
	inputOffset.type = 'text';
	inputOffset.name = 'offset';
	inputOffset.placeholder = '+00:00';
	const fechaHoraOffset = document.createElement('div');
	fechaHoraOffset.id = 'fechayhora';
	fechaHoraOffset.append(inputFecha, inputHora, inputOffset);
	const inputTitulo = document.createElement('input');
	inputTitulo.type = 'text';
	inputTitulo.name = 'titulo';
	inputTitulo.placeholder = 'Título';
	const labelDescripcion = document.createElement('label');
	labelDescripcion.textContent = 'Descripción:';
	const inputDescripcion = document.createElement('textarea');
	inputDescripcion.name = 'descripcion';
	labelDescripcion.append(inputDescripcion);
	const labelClaves = document.createElement('label');
	labelClaves.textContent = 'Palabras clave:';
	const inputClaves = document.createElement('textarea');
	inputClaves.name = 'claves';
	labelClaves.append(inputClaves);
	const inputCopyright = document.createElement('input');
	inputCopyright.type = 'text';
	inputCopyright.name = 'copyright';
	inputCopyright.placeholder = 'Copyright';
	const inputUbicacion = document.createElement('input');
	inputUbicacion.type = 'text';
	inputUbicacion.name = 'ubicacion';
	inputUbicacion.placeholder = 'Ubicación';
	let datalistUbicaciones = null;

	const ubicaciones = await obtenerJsonOpcional('datos/ubicaciones.json');
	if(Object.keys(ubicaciones).length > 0) {
		datalistUbicaciones = document.createElement('datalist');
		datalistUbicaciones.id = 'listaUbicaciones';
		inputUbicacion.setAttribute('list', datalistUbicaciones.id);
		for (const [_, valor] of Object.entries(ubicaciones)) {
			const option = document.createElement('option');
			option.value = valor.Location;
			datalistUbicaciones.append(option);
		}
	}

	const inputGPS = document.createElement('input');
	inputGPS.type = 'text';
	inputGPS.name = 'GPSPosition';
	inputGPS.placeholder = 'Coordenadas (lat,lon)';
	const inputRotacion = document.createElement('select');
	inputRotacion.name = 'rotacion';
	if(articulo.classList.contains('image')){
		const opciones = {'0': '[0] Sin rotación', '1': '[1] Horizontal (normal)', '2': '[2] Reflejo horizontal', '3': '[3] Rotar 180°', '4': '[4] Reflejo vertical', '5': '[5] Transponer', '6': '[6] Rotar 90° a la derecha', '7': '[7] Transversal', '8': '[8] Rotar 90° a la izquierda'};
		for(const [value, text] of Object.entries(opciones)){
			const option = document.createElement('option');
			option.value = value;
			option.textContent = text;
			inputRotacion.append(option);
		}
	} else if (articulo.classList.contains('video')){
		const opciones = ['0', '90', '180', '270'];
		for(const opcion of opciones){
			const option = document.createElement('option');
			option.value = opcion;
			option.textContent = `${opcion}°`;
			inputRotacion.append(option);
		}
	}
	const fieldset = document.createElement('fieldset');
	const legend = document.createElement('legend');
	legend.textContent = 'Otros campos';
	const inputMake = document.createElement('input');
	inputMake.type = 'text';
	inputMake.name = 'make';
	inputMake.placeholder = 'Make';
	const listMake = document.createElement('datalist');
	listMake.id = 'listMake';
	inputMake.setAttribute('list', listMake.id);
	const optionMake = document.createElement('option');
	optionMake.value = 'Red social';
	listMake.append(optionMake);
	const inputModel = document.createElement('input');
	inputModel.type = 'text';
	inputModel.name = 'model';
	inputModel.placeholder = 'Model';

	let listModel = null;
	const origenes = await obtenerJsonOpcional('datos/origenes.json');
	if(Object.keys(origenes).length > 0){
		listModel = document.createElement('datalist');
		listModel.id = 'listModel';
		inputModel.setAttribute('list', listModel.id);
		for (const [red, _] of Object.entries(origenes)) {
			const optionModel = document.createElement('option');
			optionModel.value = red;
			listModel.append(optionModel);
		};
	}

	const inputSoftware = document.createElement('input');
	inputSoftware.type = 'text';
	inputSoftware.name = 'software';
	inputSoftware.placeholder = 'Software';
	fieldset.append(legend, inputMake, listMake, inputModel, inputSoftware);
	if(listModel) {
		fieldset.append(listModel);
	}
	const inputRuta = document.createElement('input');
	inputRuta.type = 'hidden';
	inputRuta.name = 'ruta';
	inputRuta.value = articulo.dataset.ruta;
	const inputClase = document.createElement('input');
	inputClase.type = 'hidden';
	inputClase.name = 'tipo';
	if(articulo.classList.contains('image')) {
		inputClase.value = 'image';
	} else if (articulo.classList.contains('video')) {
		inputClase.value = 'video';
	}
	const preRespuesta = document.createElement('pre');
	preRespuesta.id = 'salida';
	const inputGuardar = document.createElement('button');
	inputGuardar.type = 'submit';
	inputGuardar.textContent = '💾';
	inputGuardar.title = 'Guardar cambios';
	inputGuardar.addEventListener('click', enviarMetadatos);
	inputGuardar.disabled = true;
	formulario.append(fechaHoraOffset, inputTitulo, labelDescripcion, labelClaves, inputCopyright, inputUbicacion, inputGPS, inputRotacion, fieldset, inputRuta, inputClase, inputGuardar, preRespuesta);
	if(datalistUbicaciones) {
		formulario.insertBefore(datalistUbicaciones, inputGPS);
	}
	const panelInfo = document.getElementById('contenidoPanelInformacion');
	const salidaExiftool = panelInfo.querySelector('#salidaExiftool');
	const formularioMetadatos = panelInfo.querySelector('#formularioMetadatos');
	salidaExiftool?.remove();
	formularioMetadatos?.remove();
	panelInfo.append(formulario);
	let lista = null;
	try {
		const respuestaMeta = await fetch(urlMeta, { signal: nuevaPeticion() });
		if (miToken !== metaToken) return; // otro leerMetadatos tomó el control
		if(!respuestaMeta.ok) {
			throw new Error(`Estado de respuesta: ${respuestaMeta.status}`);
		}
		const datosMeta = await respuestaMeta.json();

		// Procesar los metadatos obtenidos
		if(Object.keys(datosMeta.contenido).length > 0) {
			lista = document.createElement('details');
			lista.className = 'metadatos';
			lista.id = 'salidaExiftool';
			const summary = document.createElement('summary');
			summary.textContent = 'Metadatos';
			lista.append(summary);
			const fte = (datosMeta.contenido['FileTypeExtension'] ?? '').toLowerCase();
			const fne = (datosMeta.contenido['FileName'] ?? '').toLowerCase().split('.').pop();
			if(fte && fne && fte !== fne) {
				if(fne === 'mp4' && (fte === 'm4a' || fte === 'm4v')){}
				else if(fne === 'jpeg' && fte === 'jpg'){}
				else {
				const mostrarError = document.createElement('pre');
				mostrarError.className = 'salida';
				mostrarError.style.color = 'red';
				mostrarError.innerHTML = 'La extensión del archivo "'+fne+'" no coincide con el tipo de archivo "'+fte+'".'
				const infoRapida = panelInfo.querySelector('.infoRapida');
				infoRapida.after(mostrarError);
				}
			}

			for (const [meta, valor] of Object.entries(datosMeta.contenido)) {
				if (meta.endsWith('Sugerido')) continue; // Filtrar metadatos sugeridos
				const elemento = document.createElement('div');
				elemento.textContent = `${meta}: ${valor}`;
				lista.append(elemento);
			};

			if(datosMeta.contenido['CreateDateSugerido']){
				const createDateNorm    = normalizarFechaExiftool(datosMeta.contenido['CreateDate'] ?? '');
				const createDateSugNorm = normalizarFechaExiftool(datosMeta.contenido['CreateDateSugerido']);

				// "YYYY-MM-DD HH:mm:ss" → fecha y hora para los <input type=date/time>
				const [fecha, hora] = createDateSugNorm.split(' ');
				inputFecha.value = fecha ?? '';
				inputHora.value  = hora  ?? '';

				const botonArchivarExistente = panelInfo.querySelector('[name=archivarMedia]');
				if(!botonArchivarExistente) {
					if (createDateNorm && createDateNorm.slice(0, createDateSugNorm.length) === createDateSugNorm){
						const botonArchivar = document.createElement('button');
						botonArchivar.name = 'archivarMedia';
						botonArchivar.innerText = '🗂️';
						botonArchivar.title = 'Archivar media.';
						botonArchivar.addEventListener('click', archivarMedia);
						const botonMover = panelInfo.querySelector('.accionesArchivo button[name=moverArchivo]');
						if(botonMover) {
							botonMover.before(botonArchivar);
						}
					} else {
						inputFecha.classList.add('sugerido');
						inputHora.classList.add('sugerido');
					}
				}
			}
			if (datosMeta.contenido['OffsetTime']) {
				inputOffset.value = datosMeta.contenido['OffsetTime'].trim();
			} else if (datosMeta.contenido['OffsetTimeSugerido']) {
				inputOffset.value = datosMeta.contenido['OffsetTimeSugerido'].trim();
				inputOffset.classList.add('sugerido');
			}
			if (!inputOffset.value) {
				const off = extraerOffsetDeFecha(datosMeta.contenido['CreateDateSugerido']);
				if (off) inputOffset.value = off;
			}

			if (datosMeta.contenido['Title']) {
				inputTitulo.value = datosMeta.contenido['Title'];
			}
			let descripcion = [];
			let dsc = '';
			let dscsug = '';
			if (datosMeta.contenido['Description']) {
				dsc = datosMeta.contenido['Description'].trim().replace(/\r\n|\r|\n/g, '\n');
				descripcion.push(dsc);
			}
			if (datosMeta.contenido['DescriptionSugerido']) {
				dscsug = datosMeta.contenido['DescriptionSugerido'].trim().replace(/\r\n|\r|\n/g, '\n');
				if(dsc !== dscsug){
					descripcion.push(dscsug);
					inputDescripcion.classList.add('sugerido');
				}
			}
			if (descripcion.length > 0) {
				descripcion = new Set(descripcion);
				descripcion = [...descripcion];
				inputDescripcion.value = descripcion.join("\n");
			}
			let makeRed = null;
			let modelRed = null;
			if(inputDescripcion.value && inputDescripcion.value != '' && inputDescripcion.value.includes('instagram.com')) {
				makeRed = 'Red social';
				modelRed = 'Instagram';
			}
			let claves = [];
			if (datosMeta.contenido['Subject']) {
				if(Array.isArray(datosMeta.contenido['Subject'])){
					datosMeta.contenido['Subject'].forEach(clave => {
						claves.push(clave.toString().trim());
					})
				} else {
					claves.push(datosMeta.contenido['Subject'].trim());
				}
			}
			if (datosMeta.contenido['KeywordsSugerido']) {
				if(Array.isArray(datosMeta.contenido['KeywordsSugerido'])){
					datosMeta.contenido['KeywordsSugerido'].forEach(clave => {
						claves.push(clave.toString().trim());
					});
				} else {
					claves.push(datosMeta.contenido['KeywordsSugerido'].trim());
				}
				inputClaves.classList.add('sugerido');
			}

			if (claves.length > 0) {
				claves = new Set(claves);
				claves = [...claves];
				inputClaves.value = claves.join(", ");
			}

			if (datosMeta.contenido['Copyright']) {
				inputCopyright.value = datosMeta.contenido['Copyright'];
			} else if (datosMeta.contenido['CopyrightSugerido']) {
				inputCopyright.value = datosMeta.contenido['CopyrightSugerido'];
				inputCopyright.classList.add('sugerido');
			}
			// --- Geolocalización ---
			if (datosMeta.contenido['Location']) {
				inputUbicacion.value = datosMeta.contenido['Location'];
			} else if (datosMeta.contenido['LocationSugerido']) {
				inputUbicacion.value = datosMeta.contenido['LocationSugerido'];
				inputUbicacion.classList.add('sugerido');
			}
			let pais = null, estado = null, ciudad = null, codigoPais = null, infoGeo = null, titGeo = null, cc = null;
			if(datosMeta.contenido['GPSPosition']) {
				inputGPS.value = datosMeta.contenido['GPSPosition'].replace(', ', ',').replace(' ', ',');
				infoGeo = document.createElement('fieldset');
				infoGeo.open = true;
				infoGeo.className = 'geolocalizacion';
				titGeo = document.createElement('legend');
				titGeo.innerText = 'Geolocalización';
				infoGeo.append(titGeo);
				formulario.insertBefore(infoGeo, inputRotacion);
			} else if(datosMeta.contenido['GPSPositionSugerido']) {
				inputGPS.value = datosMeta.contenido['GPSPositionSugerido'].replace(', ', ',').replace(' ', ',');
				inputGPS.classList.add('sugerido');
				infoGeo = document.createElement('fieldset');
				infoGeo.open = true;
				infoGeo.className = 'geolocalizacion';
				titGeo = document.createElement('legend');
				titGeo.innerText = 'Geolocalización';
				infoGeo.append(titGeo);
				formulario.insertBefore(infoGeo, inputRotacion);
			}
			if(datosMeta.contenido['City']) {
				ciudad = document.createElement('div');
				ciudad.className = 'ciudad';
				ciudad.innerText = '📍 '+datosMeta.contenido['City']+', ';
				infoGeo.append(ciudad);
			} else if (datosMeta.contenido['CitySugerido']) {
				ciudad = document.createElement('div');
				ciudad.className = 'ciudad';
				ciudad.innerText = '📍 '+datosMeta.contenido['CitySugerido']+', ';
				ciudad.classList.add('sugerido');
				infoGeo.append(ciudad);
			}
			if(datosMeta.contenido['State']) {
				ciudad.append(datosMeta.contenido['State']);
			} else if (datosMeta.contenido['StateSugerido']) {
				ciudad.append(datosMeta.contenido['StateSugerido']);
				ciudad.classList.add('sugerido');
			}
			if(datosMeta.contenido['CountryCode']) {
				pais = document.createElement('div');
				pais.classList.add('codigoPais', datosMeta.contenido
				['CountryCode']);
				pais.innerText = banderaEmoji(datosMeta.contenido
				['CountryCode']) + ' ';
				infoGeo.append(pais);
			} else if (datosMeta.contenido['CountryCodeSugerido']) {
				pais = document.createElement('div');
				pais.classList.add('codigoPais', datosMeta.contenido
				['CountryCodeSugerido'], 'sugerido');
				pais.innerText = banderaEmoji(datosMeta.contenido
				['CountryCodeSugerido']) + ' ';
				infoGeo.append(pais);
			}
			if(datosMeta.contenido['Country']) {
				pais.append(datosMeta.contenido['Country']);
			} else if (datosMeta.contenido['CountrySugerido']) {
				pais.classList.add('sugerido');
				pais.append(datosMeta.contenido['CountrySugerido']);
			}

			if (datosMeta.contenido['Make']) {
				inputMake.value = datosMeta.contenido['Make'];
			} else if (datosMeta.contenido['MakeSugerido']) {
				inputMake.value = datosMeta.contenido['MakeSugerido'];
				inputMake.classList.add('sugerido');
			} else if(makeRed) {
				inputMake.value = makeRed;
				inputMake.classList.add('sugerido');
			}
			if (datosMeta.contenido['Model']) {
				inputModel.value = datosMeta.contenido['Model'];
			} else if (datosMeta.contenido['ModelSugerido']) {
				inputModel.value = datosMeta.contenido['ModelSugerido'];
				inputModel.classList.add('sugerido');
			} else if(modelRed) {
				inputModel.value = modelRed;
				inputModel.classList.add('sugerido');
			}
			if (datosMeta.contenido['Software']) {
				inputSoftware.value = datosMeta.contenido['Software'];
			}
			if (datosMeta.contenido['Rotation']) {
				const opcionRotacion = inputRotacion.querySelector(`option[value="${datosMeta.contenido['Rotation']}"]`);
				if (opcionRotacion) {
					opcionRotacion.selected = true;
				}
			}
			if (datosMeta.contenido['Orientation']) {
				const opcionRotacion = inputRotacion.querySelector(`option[value="${datosMeta.contenido['Orientation']}"]`);
				if (opcionRotacion) {
					opcionRotacion.selected = true;
				}
			}
		} else {
			console.info('No se encontraron metadatos para el archivo:', articulo.dataset.ruta);
		}
	} catch (error) {
		console.error(error.message);
	} finally {
		inputGuardar.disabled = false;
		if (miToken === metaToken && panelInfo.dataset.rutaActual === articulo.dataset.ruta) {
			if(lista) panelInfo.append(lista);
		}
	}
}
// Normaliza los formatos de fecha de exiftool a "YYYY-MM-DD HH:mm:ss"
//   "2020:05:03 06:13:00-06:00"  →  "2020-05-03 06:13:00"
//   "2020-05-03T06:13:00"        →  "2020-05-03 06:13:00"
function normalizarFechaExiftool(str) {
	if (!str || typeof str !== 'string') return '';
	return str
		.trim()
		// exiftool nativo: YYYY:MM:DD HH:mm:ss → YYYY-MM-DD HH:mm:ss
		.replace(/^(\d{4}):(\d{2}):(\d{2})[ ](\d{2}):(\d{2}):(\d{2})/, '$1-$2-$3 $4:$5:$6')
		// ISO 8601: T → espacio
		.replace('T', ' ')
		// offset final ±HH:MM (solo si va pegado al final)
		.replace(/[+-]\d{2}:\d{2}$/, '')
		.trim();
}
function extraerOffsetDeFecha(str) {
	const m = String(str ?? '').match(/([+-]\d{2}:\d{2})$/);
	return m ? m[1] : '';
}
async function leerMetadatosAudio(articulo) {
	const miToken = ++metaToken;
	const urlMetadatos = new URL(`${dominio}${raiz}/metadatos/`);
	urlMetadatos.searchParams.set("r", articulo.dataset.ruta);
	const urlMeta = urlMetadatos.pathname + urlMetadatos.search;
	// Formulario
	const formulario = document.createElement('form');
	formulario.id = 'formularioMetadatos';
	formulario.method = 'post';
	formulario.action = 'api/metadatos/';

	const campos = new Map();
	campos.set('titulo', {'tipo':'text', 'titulo':'Título'});
	campos.set('artista', {'tipo':'text', 'titulo':'Artista'});
	campos.set('album', {'tipo':'text', 'titulo':'Álbum'});
	campos.set('albumArtista', {'tipo':'text', 'titulo':'Álbum Artista'});
	campos.set('compositor', {'tipo':'text', 'titulo':'Compositor'});
	campos.set('genero', {'tipo':'text', 'titulo':'Género'});
	campos.set('año', {'tipo':'number', 'titulo':'Año'});
	campos.set('pista', {'tipo':'number', 'titulo':'Pista'});
	campos.set('pistas', {'tipo':'number', 'titulo':'Pistas'});
	campos.set('disco', {'tipo':'number', 'titulo':'Disco'});
	campos.set('discos', {'tipo':'number', 'titulo':'Discos'});
	campos.set('recopilacion', {'tipo':'checkbox', 'titulo':'Recopilación'});
	campos.set('explicito', {'tipo':'checkbox', 'titulo':'Explícito'});
	campos.set('ruta', {'tipo':'hidden', 'titulo':articulo.dataset.ruta});
	campos.set('tipo', {'tipo':'hidden', 'titulo':'audio'});
	campos.set('guardar', {'tipo':'submit', 'titulo': 'Guardar cambios'});
	const inputs = new Map();
	const fieldsets = new Map();
	const legends = new Map();
	campos.forEach((el, nombre) => {
		if (el.tipo == 'submit') {
			inputs.set(nombre, document.createElement('button'));
			inputs.get(nombre).type = el.tipo;
			inputs.get(nombre).title= el.titulo;
		} else if (el.tipo == 'hidden') {
			inputs.set(nombre, document.createElement('input'));
			inputs.get(nombre).type = el.tipo;
			inputs.get(nombre).name = nombre;
			inputs.get(nombre).value = el.titulo;
		} else {
			inputs.set(nombre, document.createElement('input'));
			inputs.get(nombre).type = el.tipo;
			fieldsets.set(nombre, document.createElement('fieldset'));
			legends.set(nombre, document.createElement('legend'));
			legends.get(nombre).append(el.titulo + ':');
			fieldsets.get(nombre).append(legends.get(nombre), inputs.get(nombre));
			fieldsets.get(nombre).classList.add(nombre)
		}
		inputs.get(nombre).name = nombre;
	});
	inputs.get('guardar').textContent = '💾';
	inputs.get('guardar').addEventListener('click', enviarMetadatos);
	inputs.get('guardar').disabled = true;

	const pistas = document.createElement('div');
	pistas.className = 'pistas';
	pistas.append('Pista ', inputs.get('pista'), ' de ', inputs.get('pistas'));
	const discos = document.createElement('div');
	discos.className = 'discos';
	discos.append('Disco ', inputs.get('disco'), ' de ', inputs.get('discos'));
	const pistasYDiscos = document.createElement('div');
	pistasYDiscos.className = 'pistasYDiscos';
	pistasYDiscos.append(pistas, discos);
	const preRespuesta = document.createElement('pre');
	preRespuesta.id = 'salida';

	formulario.append(fieldsets.get('titulo'), fieldsets.get('artista'), fieldsets.get('album'), fieldsets.get('albumArtista'), fieldsets.get('compositor'), fieldsets.get('genero'), fieldsets.get('año'), pistasYDiscos, fieldsets.get('recopilacion'), fieldsets.get('explicito'), preRespuesta, inputs.get('ruta'), inputs.get('tipo'), inputs.get('guardar'));

	const panelInfo = document.getElementById('contenidoPanelInformacion');
	const salidaExiftool = panelInfo.querySelector('#salidaExiftool');
	const formularioMetadatos = panelInfo.querySelector('#formularioMetadatos');
	salidaExiftool?.remove();
	formularioMetadatos?.remove();
	panelInfo.append(formulario);
	let lista = null;
	try {
		const respuestaMeta = await fetch(urlMeta, {signal: nuevaPeticion()});
		if (miToken !== metaToken) return;
		if(!respuestaMeta.ok) {
			throw new Error(`Estado de respuesta: ${respuestaMeta.status}`);
		}
		const datosMeta = await respuestaMeta.json();

		// Procesar los metadatos obtenidos
		if(Object.keys(datosMeta.contenido).length > 0) {
			lista = document.createElement('details');
			lista.className = 'metadatos';
			lista.id = 'salidaExiftool';
			const summary = document.createElement('summary');
			summary.textContent = 'Metadatos';
			lista.append(summary);

			for (const [meta, valor] of Object.entries(datosMeta.contenido)) {
				if (meta.endsWith('Sugerido')) continue;
				const elemento = document.createElement('div');
				elemento.textContent = `${meta}: ${valor}`;
				lista.append(elemento);
			}

			if(datosMeta.contenido['Title']) {
				inputs.get('titulo').value = datosMeta.contenido['Title'];
			}
			if(datosMeta.contenido['Artist']) {
				inputs.get('artista').value = datosMeta.contenido['Artist'];
			}
			if(datosMeta.contenido['Album']) {
				inputs.get('album').value = datosMeta.contenido['Album'];
			}
			if(datosMeta.contenido['AlbumArtist']) {
				inputs.get('albumArtista').value = datosMeta.contenido['AlbumArtist'];
			}
			if(datosMeta.contenido['Composer']) {
				inputs.get('compositor').value = datosMeta.contenido['Composer'];
			}
			if(datosMeta.contenido['Genre']) {
				inputs.get('genero').value = datosMeta.contenido['Genre'];
			}
			if(datosMeta.contenido['ContentCreateDate']) {
				inputs.get('año').value = datosMeta.contenido['ContentCreateDate'];
			}
			if(datosMeta.contenido['TrackNumber']) {
				const tracks = datosMeta.contenido['TrackNumber'].toString().split(' of ');
				inputs.get('pista').value = tracks[0];
				if(tracks[1]) {
					inputs.get('pistas').value = tracks[1];
				}
			}
			if(datosMeta.contenido['DiskNumber']) {
				const disks = datosMeta.contenido['DiskNumber'].toString().split(' of ');
				inputs.get('disco').value = disks[0];
				if(disks[1]) {
					inputs.get('discos').value = disks[1];
				}
			}
			if(datosMeta.contenido['Compilation']) {
				inputs.get('recopilacion').checked = true;
			}
			if(datosMeta.contenido['Rating'] && datosMeta.contenido['Rating'] == 1) {
				inputs.get('explicito').checked = true;
			}
		} else {
			console.info('No se encontraron metadatos en el archivo: ', articulo.dataset.ruta);
		}
	} catch (error) {
		console.error(error.message);
	} finally {
		inputs.get('true').disabled = false;
		if (miToken === metaToken && panelInfo.dataset.rutaActual === articulo.dataset.ruta) {
			if(lista) panelInfo.append(lista);
		}
	}
}
async function enviarMetadatos(boton) {
	boton.preventDefault();
	const formulario = boton.target.form;
	const datos = new FormData(formulario);
	for (const [k, v] of datos.entries()) {
		if (typeof v === 'string') datos.set(k, v.trim());
	}

	// Helper: escribe en el <pre id="salida"> del formulario que disparó el guardado
	const escribirSalida = (texto, esError = false) => {
		const pre = formulario.querySelector('#salida');
		if (!pre) return;
		pre.style.color = esError ? 'red' : 'var(--text-success)';
		pre.textContent = texto;
	};

	try {
		const respuesta = await fetch(formulario.action, {
			signal: nuevaPeticion(),
			method: "POST",
			body: datos,
		});
		// El backend siempre responde JSON, incluso en 500
		let respuestaSalida;
		try {
			respuestaSalida = await respuesta.json();
		} catch {
			throw new Error(`Respuesta no válida del servidor (${respuesta.status})`);
		}
		// Cualquier no-2xx o un campo `error` en el JSON → error
		if (!respuesta.ok || respuestaSalida.error) {
			throw new Error(respuestaSalida.error ?? `Error del servidor (${respuesta.status})`);
		}

		// Éxito: refrescar metadatos desde el servidor
		const aBuscar = 'article[data-ruta="' + CSS.escape(datos.get('ruta')) + '"]';
		const articulo = document.querySelector(aBuscar);
		if (articulo) {
			await leerMetadatos(articulo);   // reemplaza el form; el <pre> original desaparece
		}

		// Tras leerMetadatos hay un <pre> nuevo dentro del form nuevo → buscarlo de nuevo
		const preActual = document.querySelector('#salida');
		if (preActual) {
			preActual.style.color = 'var(--text-success)';
			preActual.textContent = respuestaSalida.datos ?? 'Guardado.';
		}

		// Si está en la vista de palabras clave actualizar contenidos
		let listaClaves = document.getElementById('listaPalabrasClave');
		if(listaClaves) {
			const activo = listaClaves.querySelector('button.activo');
			let claveActiva = '';
			if (activo) {
				claveActiva = activo.dataset.clave;
			}
			await obtenerClaves();
			listaClaves = document.getElementById('listaPalabrasClave');

			if(listaClaves) {
				const selector = '[data-clave="'+ claveActiva+'"]';
				const activar = listaClaves.querySelector(selector);

				if(activar) {
					activar.classList.add('activo');
					activar.scrollIntoView({behavior: 'smooth', block: "nearest"});
					activar.click();
				} else {
					limpiarContenido();
					const contenedor = document.getElementById('contenedorElementos');
					contenedor.classList.remove('parpadeando');
					contenedor.innerText = '';
				}
			}

		}
	} catch (e) {
		console.error(e);
		escribirSalida((e instanceof Error) ? e.message : String(e), true);
	} finally {
	}
}
function mostrarMiniaturaEnPanel(srcMini, clase, formato, ruta) {
	const panelMiniatura = document.querySelector('#columnaInformacion .vistaPrevia');
	const maximaDimension = panelMiniatura.clientWidth;
	panelMiniatura.className = 'vistaPrevia';
	liberarMediaEn(panelMiniatura);
	if (clase == 'video' && videoSoportado.includes(formato) && ruta){
		const video = document.createElement('video');
		video.poster = srcMini;
		video.src = urlServir(ruta);
		video.preload = 'metadata';
		video.controls = true;
		video.style.maxWidth = maximaDimension + 'px';
		video.style.maxHeight = maximaDimension + 'px';
		video.classList.add(formato);
		panelMiniatura.replaceChildren(video);
	} else if (clase == 'audio' && audioMetadatos.includes(formato)){
		const audio = document.createElement('audio');
		audio.src = urlServir(ruta);
		audio.preload = 'metadata';
		audio.controls = true;
		audio.classList.add(formato);
		panelMiniatura.replaceChildren(audio);
		panelMiniatura.style.backgroundImage = "url(" + srcMini + ")";
	} else {
		// Si es imagen o un video no soportado
		const imagen = new Image();
		imagen.src = srcMini;
		imagen.style.maxWidth = maximaDimension + 'px';
		imagen.style.maxHeight = maximaDimension + 'px';
		imagen.classList.add(formato);
		panelMiniatura.replaceChildren(imagen);
	}
}
async function borrarArchivo(boton) {
	const dondeMostrar = boton.target.closest('#contenidoPanelInformacion');
	const ruta = dondeMostrar.dataset.rutaActual;
	const datos = new FormData();
	datos.append("r", ruta);
	datos.append("q", "borrar");
	const mostrarRespuesta = document.createElement('pre');
	mostrarRespuesta.className = 'salida';
	try {
		const respuesta = await fetch('api/organizar/', {
			signal: nuevaPeticion(),
			method: 'POST',
			body: datos,
		});

		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		mostrarRespuesta.style.color = 'var(--text-success)';
		mostrarRespuesta.innerText = info.salida;

		// Eliminar elemento del listado
		const articulo = document.querySelector("#contenedorElementos article[data-ruta=\"" + ruta + "\"]");

		articulo.remove();
		if (articuloActivo === articulo) articuloActivo = null;
		quitarMiniaturaDelPanel();
		cerrarVisor();

		// ¿Contenedor vacío?
		const contenedor = document.getElementById('contenedorElementos');
		if (contenedor.childElementCount === 0){
			const vacio = document.createElement('div');
			vacio.classList.add('vacio');
			vacio.textContent = 'Ningún elemento.';
			contenedor.append(vacio);
			if(ruta.length > 0) {
				const params = new URLSearchParams(window.location.search);
				const rutaDir = params.get('ruta');
				if(rutaDir){
					const botonBorrar = document.createElement('button');
					botonBorrar.dataset.ruta = rutaDir;
					botonBorrar.innerText = 'Borrar directorio';
					botonBorrar.addEventListener('click', borrarDirectorio);
					contenedor.append(botonBorrar);
				}
			}
		}
	} catch (e) {
		console.warn(e.message);
		mostrarRespuesta.style.color = 'red';
		mostrarRespuesta.innerHTML = (e instanceof Error) ? e.message : String(e);
	} finally {
		dondeMostrar.append(mostrarRespuesta);
	}
}
async function archivarMedia(boton) {
	const dondeMostrar = boton.target.closest('#contenidoPanelInformacion');
	const ruta = dondeMostrar.dataset.rutaActual;
	const datos = new FormData;
	datos.append("r", ruta);
	datos.append("q", "archivar");
	const mostrarRespuesta = document.createElement('pre');
	mostrarRespuesta.className = 'salida';

	try {
		const respuesta = await fetch('api/organizar/', {
			signal: nuevaPeticion(),
			method: 'POST',
			body: datos,
		});

		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		mostrarRespuesta.style.color = 'var(--text-success)';
		mostrarRespuesta.innerHTML = info.salida;

		// Eliminar elemento del listado
		const articulo = document.querySelector("#contenedorElementos article[data-ruta=\"" + ruta + "\"]");

		articulo.remove();
		if (articuloActivo === articulo) articuloActivo = null;
		quitarMiniaturaDelPanel();
		cerrarVisor();

		// ¿Contenedor vacío?
		const contenedor = document.getElementById('contenedorElementos');
		if (contenedor.childElementCount === 0){
			const vacio = document.createElement('div');
			vacio.classList.add('vacio');
			vacio.textContent = 'Ningún elemento.';
			contenedor.append(vacio);
			if(ruta.length > 0) {
				const params = new URLSearchParams(window.location.search);
				const rutaDir = params.get('ruta');
				if(rutaDir){
					const botonBorrar = document.createElement('button');
					botonBorrar.dataset.ruta = rutaDir;
					botonBorrar.innerText = 'Borrar directorio';
					botonBorrar.addEventListener('click', borrarDirectorio);
					contenedor.append(botonBorrar);
				}
			}
		}
	} catch (e) {
		console.warn(e.message);
		mostrarRespuesta.style.color = 'red';
		mostrarRespuesta.innerHTML = (e instanceof Error) ? e.message : String(e);
	} finally {
		dondeMostrar.append(mostrarRespuesta);
	}
}
async function moverArchivo(boton) {
	let nuevaUbicacion = prompt("Ruta a donde mover el archivo:");
	if(nuevaUbicacion === null || nuevaUbicacion.toLowerCase === ""){
		return
	}
	nuevaUbicacion = nuevaUbicacion.replace(/^\'+|\'+$/g, '');
	nuevaUbicacion = nuevaUbicacion.replace('\\ ', '');
	const dondeMostrar = boton.target.closest('#contenidoPanelInformacion');
	const ruta = dondeMostrar.dataset.rutaActual;
	const datos = new FormData();
	datos.append("r", ruta);
	datos.append("d", nuevaUbicacion);
	datos.append("q", 'mover');
	const mostrarRespuesta = document.createElement('pre');
	mostrarRespuesta.className = 'salida';

	try {
		const respuesta = await fetch('api/organizar/', {
			signal: nuevaPeticion(),
			method: 'POST',
			body: datos,
		});

		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		mostrarRespuesta.style.color = 'var(--text-success)';
		mostrarRespuesta.innerHTML = info.salida;

		// Eliminar elemento del listado
		const articulo = document.querySelector("#contenedorElementos article[data-ruta=\"" + ruta + "\"]");

		articulo.remove();
		if (articuloActivo === articulo) articuloActivo = null;
		quitarMiniaturaDelPanel();
		cerrarVisor();

		// ¿Contenedor vacío?
		const contenedor = document.getElementById('contenedorElementos');
		if (contenedor.childElementCount === 0){
			const vacio = document.createElement('div');
			vacio.classList.add('vacio');
			vacio.textContent = 'Ningún elemento.';
			contenedor.append(vacio);
			if(ruta.length > 0) {
				const params = new URLSearchParams(window.location.search);
				const rutaDir = params.get('ruta');
				if(rutaDir){
					const botonBorrar = document.createElement('button');
					botonBorrar.dataset.ruta = rutaDir;
					botonBorrar.innerText = 'Borrar directorio';
					botonBorrar.addEventListener('click', borrarDirectorio);
					contenedor.append(botonBorrar);
				}
			}
		}
	} catch (e) {
		console.warn(e.message);
		mostrarRespuesta.style.color = 'red';
		mostrarRespuesta.innerHTML = (e instanceof Error) ? e.message : String(e);
	} finally {
		dondeMostrar.append(mostrarRespuesta);
	}
}
async function renombrarArchivo(boton) {
	const dondeMostrar = boton.target.closest('#contenidoPanelInformacion');
	const ruta = dondeMostrar.dataset.rutaActual;
	const nombreOriginal = ruta.split(/[\\/]/).pop();
	let nuevoNombre = prompt("Nuevo nombre de archivo:", nombreOriginal);

	if(!nuevoNombre || nuevoNombre.toLowerCase === ""){
		return
	}
	nuevoNombre = nuevoNombre.split(/[\\/]/).pop();
	const articulo = document.querySelector("#contenedorElementos article[data-ruta=\"" + ruta + "\"]");
	const ext = articulo.classList[1];
	if(ext == 'activo' || ext == 'resaltado'){
		ext = '';
	}
	const nuevaExtension = nuevoNombre.split('.').pop();
	if(nuevaExtension.length > 4 || nuevaExtension.length < 2){
		nuevoNombre = nuevoNombre + '.' + ext;
	}
	/*
	if(!nuevoNombre.endsWith('.' + ext)) {
		nuevoNombre = nuevoNombre + '.' + ext;
	}*/

	const datos = new FormData();
	datos.append("r", ruta);
	datos.append("d", nuevoNombre);
	datos.append("q", 'renombrar');
	const mostrarRespuesta = document.createElement('pre');
	mostrarRespuesta.className = 'salida';

	try {
		const respuesta = await fetch('api/organizar/', {
			signal: nuevaPeticion(),
			method: 'POST',
			body: datos,
		});

		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		mostrarRespuesta.style.color = 'var(--text-success)';
		mostrarRespuesta.innerHTML = info.salida;

		// Actualizar elemento del listado
		articulo.title = nuevoNombre;
		const nombreAnterior = ruta.split(/[\\/]/).pop();
		const nuevaRuta = ruta.replace(nombreAnterior, nuevoNombre);
		articulo.dataset.ruta = nuevaRuta;
		const nombreVisible = articulo.querySelector('header .nombre');
		nombreVisible.innerText = nuevoNombre;
		dondeMostrar.dataset.rutaActual = nuevaRuta;
		const tituloInfo = dondeMostrar.querySelector('header.nombreArchivo');
		tituloInfo.innerText = nuevoNombre;
		const rutaFormulario = dondeMostrar.querySelector('input[name=ruta]');
		rutaFormulario.value = nuevaRuta;
		const ext = nuevoNombre.split(".").pop();
		if(ext !== ''){
			const extVisible = articulo.querySelector(".extension");
			if(extVisible) {
				extVisible.innerText = ext;
			}
		}
	} catch (e) {
		console.warn(e.message);
		mostrarRespuesta.style.color = 'red';
		mostrarRespuesta.innerHTML = (e instanceof Error) ? e.message : String(e);
	} finally {
		const salidaExistente = dondeMostrar.querySelector('.salida');
		if(salidaExistente) {
			salidaExistente.replaceWith(mostrarRespuesta);
		} else {
			const infoRapida = dondeMostrar.querySelector('.infoRapida');
			infoRapida.after(mostrarRespuesta);
		}
	}
}
async function mostrarEnFinder(boton) {
	const dondeMostrar = boton.target.closest('#contenidoPanelInformacion');
	const ruta = dondeMostrar.dataset.rutaActual;
	const datos = new FormData();
	datos.append("r", ruta);
	datos.append("q", 'abrir');
	const mostrarRespuesta = document.createElement('pre');
	mostrarRespuesta.className = 'salida';
	try {
		const respuesta = await fetch('api/organizar/', {
			signal: nuevaPeticion(),
			method: 'POST',
			body: datos,
		});

		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		mostrarRespuesta.style.color = 'var(--text-success)';
		mostrarRespuesta.innerHTML = info.salida;
	} catch (e) {
		console.warn(e.message);
		mostrarRespuesta.style.color = 'red';
		mostrarRespuesta.innerHTML = (e instanceof Error) ? e.message : String(e);
	} finally {
		dondeMostrar.append(mostrarRespuesta);
	}
}
function mostrarNombreEnPanel(elemento, clase = null, formato = null) {
	const nombreArchivo = elemento.title;

	if(formato == 'activo' || formato == 'resaltado') {
		formato = null;
	}

	let peso = elemento.querySelector('.info');

	if(peso && peso.lastChild && peso.lastChild.textContent){
		peso = peso.lastChild.textContent;
	} else {
		peso = null;
	}

	const panelInfo = document.getElementById('contenidoPanelInformacion');
	
	const encabezado = document.createElement('header');
	encabezado.textContent = nombreArchivo;
	encabezado.className = 'nombreArchivo';

	const infoRapida = document.createElement('div');
	infoRapida.className = 'infoRapida';
	infoRapida.append(encabezado);

	const vistazo = document.createElement('div');
	vistazo.className = 'vistazo';

	let botones = null;
	if(clase !== 'dir'){
		// PENDIENTE: Agregar boton de acciones para organizar archivos
		botones = document.createElement('footer');
		botones.className = 'accionesArchivo';

		const botonMostrar = document.createElement('button');
		botonMostrar.name = 'mostrarEnFinder';
		botonMostrar.innerText = '🗃️';
		botonMostrar.title = 'Mostrar en Finder';
		botonMostrar.addEventListener('click', mostrarEnFinder);
		const botonBorrar = document.createElement('button');
		botonBorrar.name = 'borrarArchivo';
		botonBorrar.innerText = '🗑️';
		botonBorrar.title = 'Eliminar.';
		botonBorrar.addEventListener('click', borrarArchivo);
		const botonMover = document.createElement('button');
		botonMover.name = 'moverArchivo';
		botonMover.innerText = '➚';
		botonMover.title = 'Mover a…';
		botonMover.addEventListener('click', moverArchivo);
		const botonRenombrar = document.createElement('button');
		botonRenombrar.name = 'renombrarArchivo';
		botonRenombrar.innerText = '𝚰';
		botonRenombrar.title = 'Renombrar archivo…';
		botonRenombrar.addEventListener('click', renombrarArchivo);
	
		botones.append(botonMostrar,botonRenombrar,botonMover, botonBorrar);
	}

	if(clase) {
		const extConocidas = {
			srt: 'Subtítulo SRT',
			py: 'Código python',
			php: 'Código PHP',
			sh: 'Script de Shell',
			cer: 'Certificado',
			ico: 'Imagen de ícono de Windows',
			// macOS
			xcodeproj: 'Proyecto de Xcode',
			tvlibrary: 'Biblioteca de TV',
			imovielibrary: 'Biblioteca de iMovie',
			fcpbundle: 'Biblioteca de Final Cut Pro',
			musiclibrary: 'Biblioteca musical',
		};
		let clasePersonalizada = null;
		if(clase == 'file'){
			for(const [key, value] of Object.entries(extConocidas)) {
				if(nombreArchivo.endsWith(`.${key}`)) {
					clasePersonalizada = value;
					break;
				}
			}
		}
		const extension = formato ? ` ${formato.toUpperCase()}` : '';
		const tipos = {
			dir: 'Carpeta',
			file: clasePersonalizada ?? 'Archivo' + extension,
			link: 'Alias',
			image: 'Imagen' + extension,
			video: 'Video' + extension,
			audio: 'Archivo de audio' + extension,
			exec: nombreArchivo.endsWith('.app') ? 'Aplicación' : 'Ejecutable',
		};
		if(tipos[clase]){
			vistazo.append(tipos[clase]);
		} else {
			vistazo.append('Otro');
		}
		if(peso) vistazo.append(' - ', peso);
	} else {
		vistazo.append('Otro');
		if(peso) vistazo.append(' - ', peso);
	}
	infoRapida.append(vistazo);
	if (botones) {
		infoRapida.append(botones);
	}
	panelInfo.replaceChildren(infoRapida);
}
function limpiarPanelInfo(){
	const panelInfo = document.getElementById('contenidoPanelInformacion');
	const div = document.createElement('div');
	panelInfo.replaceChildren(div);
	panelInfo.dataset.rutaActual = '';
}
function quitarMiniaturaDelPanel(clase = null, formato = null, ruta = null) {
	if(formato === 'activo' || formato === 'resaltado') {
		formato = null;
	}
	const panelMiniatura = document.querySelector('#columnaInformacion .vistaPrevia');
	panelMiniatura.innerHTML = null;
	panelMiniatura.className = 'vistaPrevia';
	panelMiniatura.style.backgroundImage = '';
	limpiarPanelInfo();

	if (clase) {
		panelMiniatura.classList.add(clase);
		if(clase == 'audio' && audioSoportado.includes(formato) && ruta){
			const audio = document.createElement('audio');
			audio.src = urlServir(ruta);
			audio.controls = true;
			panelMiniatura.replaceChildren(audio);
		}else if(clase == 'video' && videoSoportado.includes(formato) && ruta){
			const video = document.createElement('video');
			video.src = urlServir(ruta);
			video.preload = 'metadata';
			video.controls = true;
			panelMiniatura.replaceChildren(video);
		}
	} else {
		panelMiniatura.classList.add('vacio');
	}
	if(formato){
		const etiqueta = document.createElement('span');
		etiqueta.innerText = formato;
		etiqueta.classList.add('extension');
		panelMiniatura.append(etiqueta);
	}
}
function crearMiniatura(articulo, datos) {
		const imgTag = new Image();
		imgTag.draggable = false;
		imgTag.height = datos.contenido.alto;
		imgTag.width = datos.contenido.ancho;
		imgTag.src = datos.contenido.url;
		const figure = articulo.querySelector('.miniatura');
		const maximaDimension = String(Number(figure.clientWidth) - 25);
		imgTag.style.maxWidth = maximaDimension + 'px';
		imgTag.style.maxHeight = maximaDimension + 'px';
		figure.append(imgTag);
		// Si este artículo es el que está en el panel, refrescar la vista previa
		const panel = document.getElementById('contenidoPanelInformacion');
		if (articuloActivo === articulo && panel.dataset.rutaActual === articulo.dataset.ruta) {
			const ruta = articulo.dataset.ruta;
			const clase = articulo.classList[0];
			const formato = articulo.classList[1] && articulo.classList[1] !== 'resaltado' ? articulo.classList[1] : '';
			mostrarMiniaturaEnPanel(imgTag.src, clase, formato, ruta);
		}
}
function formatearDimensiones(ancho, alto){
	const nf = new Intl.NumberFormat();
	return nf.format(ancho) + '×' + nf.format(alto);
}
function agregarDimensiones(articulo, datos){
	const elInfo = articulo.querySelector('header .info');
	const agregar = document.createElement('div');
	agregar.classList.add('mediaInfo');
	let separador = '';
	if(datos.contenido.ancho_original){
		agregar.innerText = formatearDimensiones(datos.contenido.ancho_original, datos.contenido.alto_original);
		separador = ' | ';
	}
	if(datos.contenido.duracion_legible) {
		agregar.append(separador, datos.contenido.duracion_legible);
	}

	elInfo.insertBefore(agregar, elInfo.firstChild);
}
async function obtenerInfoMedia(articulo, tipo = 'image') {
	const url = new URL(`${dominio}${raiz}/mini/`);
	url.searchParams.set("r", articulo.dataset.ruta);

	switch(tipo) {
		case 'image': url.searchParams.set("tipo", "image"); break;
		case 'video': url.searchParams.set("tipo", "video"); break;
		case 'audio': url.searchParams.set("tipo", "audio"); break;
		default: console.info("Tipo no soportado:", tipo); return;
	}

	const urlMini = url.pathname + url.search;

	try {
		const respuesta = await fetch(urlMini);

		let datos;
		try { datos = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || datos.error) {
			if (respuesta.status >= 500) articulo.classList.add('roto');
			throw new Error(datos.error ?? `Estado: (${respuesta.status})`);
		}

		if(datos.contenido.url !== "") {
			crearMiniatura(articulo, datos);
		} else if(tipo == 'video') {
			articulo.classList.add('soloAudio');
		}
		if(datos.contenido.ancho_original || datos.contenido.duracion_legible) {
			let dimensiones = articulo.querySelector('.mediaInfo');
			if(!dimensiones) {
				agregarDimensiones(articulo, datos);
			}
		}

	} catch (error) {
		console.error(error.message);
	}

}
async function crearObservador() {
	if (observadorMedia){
		observadorMedia.disconnect();
	}
	let contenedor = document.getElementById("contenedorElementos");
	let media = contenedor.querySelectorAll(".image, .video, .audio");

	const opcionesObservador = {
		root: contenedor,
		rootMargin: "0px",
		threshold: 0.3,
	};

	observadorMedia = new IntersectionObserver((entradas, observador) => {
		entradas.forEach((entrada) => {
			if (entrada.isIntersecting) {
				const articulo = entrada.target;
				if(articulo.classList.contains('image')) {
					obtenerInfoMedia(articulo);
				} else if (articulo.classList.contains('video')) {
					obtenerInfoMedia(articulo, 'video');
				} else if (articulo.classList.contains('audio')) {
					obtenerInfoMedia(articulo, 'audio');
				}
				observador.unobserve(articulo);
			}
		});
	}, opcionesObservador);

	media.forEach((media) => {
		observadorMedia.observe(media);
	});
}
function actualizarUrl(ruta = null, orden = null, asc = null){
	let estado = {};
	let titulo = '';

	if(ruta){
		let parametros = ruta.split('?');
		if(parametros[1]){
			parametros[1].split('&').forEach(p => {
				let par = p.split('=');
				estado[par[0]] = par[1];
				if(par[0] == 'ruta') {
					titulo = decodeURIComponent(par[1].replaceAll('+', ' ')).replaceAll('/', '›');
				}
			});
		}
		if (!enPopstate) pushUrlIfChanged(ruta, estado);
	} else {
		if (!enPopstate) pushUrlIfChanged('?ruta=', {ruta: ""});
	}
	actualizarTitulo(titulo);
}
function actualizarTitulo(titulo = '') {
	if(titulo){
		document.title = titulo + ' | ' + nombreApp;
	} else {
		document.title = nombreApp;
	}
}
function crearUrlContenido(ruta=false, arbol = false, relativo = false) {
	let urlContenido = new URL(dominio + raiz + endpointContenido);
	const solicitud = new URLSearchParams(document.location.search);

	if(ruta){
		urlContenido.searchParams.set("ruta", ruta);
	}
	if (arbol){
		urlContenido.searchParams.set("arc", "0");
	} else {
		if (solicitud.get("orden")) {
			urlContenido.searchParams.set("orden", solicitud.get("orden"));
		}
		if (solicitud.get("asc") !== null) {
			urlContenido.searchParams.set("asc", solicitud.get("asc"));
		}
	}

	if(relativo) {
		return urlContenido.search;
	} else {
		return urlContenido.pathname + urlContenido.search;
	}
}
function actualizarFormRuta(ruta = ''){
	const formulario = document.getElementById('ordenElementos');
	const formRuta = formulario.querySelector('input[name="ruta"]');
	if(ruta){
		formRuta.value = ruta;
	} else {
		formRuta.value = '';
	}
}
function mostrarBotonVolver(ruta = null) {
	if (!ruta) {
		const solicitud = new URLSearchParams(document.location.search);
		if (solicitud.get("ruta")) {
			ruta = solicitud.get("ruta");
		} else {
			return;
		}
	} else if(ruta.startsWith('?')) {
		const tmpUrl = new URLSearchParams(ruta);
		ruta = tmpUrl.get("ruta");
	}
	actualizarFormRuta(ruta);
	// Procesar la ruta para eliminar el último directorio
	const directorios = ruta.split('/');
	const actual = directorios.pop();
	const nuevaRuta = directorios.join('/');

	// Verificar si el botón ya existe
	const navegacion = document.getElementById('navegacionElementos');
	let botonVolver = document.getElementById('botonVolver');
	let nombreDirectorio = document.getElementById('nombreDirectorioActual');
	if (botonVolver) {
		// Si el botón existe, actualizar su dataset.url
		botonVolver.title = 'Volver a ' + nuevaRuta;
		botonVolver.dataset.ruta = nuevaRuta;
	} else {
		// Crear el botón con la nueva ruta
		botonVolver = document.createElement('button');
		botonVolver.id = 'botonVolver';
		botonVolver.classList.add('navegacion');
		botonVolver.innerText = '⬅️';
		botonVolver.title = 'Volver a ' + nuevaRuta;
		botonVolver.dataset.ruta = nuevaRuta;
		botonVolver.addEventListener('click', abrirRuta);

		navegacion.prepend(botonVolver);
	}
	if(nombreDirectorio) {
		nombreDirectorio.innerText = actual;
	} else {
		// Agregar nombre actual despues del botón
		const directorio = document.createElement('span');
		directorio.id = 'nombreDirectorioActual';
		directorio.innerText = actual;
		botonVolver.after(directorio);
	}

}
function limpiarContenido(){
	clearTimeout(temporizadorClick);
	articuloActivo = null;
	mostrarCargando();
	quitarMiniaturaDelPanel();
}
function contenidoFinally(objetivo, ruta = ''){
	let tmp = document.getElementById('tempCargando');
	if(tmp) tmp.remove();
	actualizarUrl(ruta);
	sincronizarArbol();

	if(objetivo.children.length === 1) {
		objetivo.querySelectorAll('.parpadeante').forEach(el=>{
			el.remove();
		});
	}
	if(objetivo.children.length === 0) {
		const vacio = document.createElement('div');
		vacio.classList.add('vacio');
		vacio.textContent = 'Ningún elemento.';
		objetivo.append(vacio);
		if(ruta.length > 0) {
			const params = new URLSearchParams(ruta);
			const rutaDir = params.get('ruta');
			if(rutaDir){
				const botonBorrar = document.createElement('button');
				botonBorrar.dataset.ruta = rutaDir;
				botonBorrar.innerText = 'Borrar directorio';
				botonBorrar.addEventListener('click', borrarDirectorio);
				objetivo.append(botonBorrar);
			}
		}
	}
	if (ruta.length > 0 && ruta.search(/ruta/) !== -1) {
		mostrarBotonVolver(ruta);
	} else {
		const bVolver = document.getElementById('botonVolver');
		if(bVolver) bVolver.remove();
		actualizarFormRuta();
	}
}
async function borrarDirectorio (event){
	limpiarContenido();
	const rutaBorrar = event.target.dataset.ruta;
	
	const directorios = rutaBorrar.split('/');
	directorios.pop();
	const rutaMostrar = directorios.join('/');

	const datos = new FormData();
	datos.append("r", rutaBorrar);
	datos.append("q", 'borrar');
	try {
		const respuesta = await fetch('api/organizar/', {
			signal: nuevaPeticion(),
			method: 'POST',
			body: datos,
		});

		let info;
		try { info = await respuesta.json(); }
		catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
		if (!respuesta.ok || info.error) {
			throw new Error(info.error ?? `Estado: (${respuesta.status})`);
		}

		// Navegar a elemento superior
		const objetivo = document.getElementById('contenedorElementos');
		const ruta = crearUrlContenido(rutaMostrar);
		const rutaBoton = crearUrlContenido(rutaMostrar, false, true);

		try { await obtenerContenido(ruta, objetivo, false); }
		catch(e) { console.error('borrarDirectorio() Error cargando contenido:', e); }
		finally {contenidoFinally(objetivo, rutaBoton); }

		// Eliminar del árbol si existe
		const rama = document.querySelector('#arbolDirectorios .ramaMostrar[data-ruta="'+rutaBorrar+'"]');

		if(rama) {
			const aMarcar = rama.parentElement.closest('ul').previousElementSibling;

			rama.parentElement.remove();
			if (aMarcar) {
				aMarcar.classList.add('activo');
			}
		}
	} catch (e) {
		console.warn(e.message);
		return;
	}

}
async function enviarOrden(formulario){
	const formOrden = new FormData(formulario);
	const ruta = formOrden.get('ruta');
	const asc = formOrden.get('asc');
	const orden = formOrden.get('orden');
	const objetivo = document.getElementById("contenedorElementos");

	limpiarContenido();

	let rutaDatos = new URL(dominio + raiz + endpointContenido);
	if(ruta) rutaDatos.searchParams.set('ruta', ruta);
	if(asc) {
		rutaDatos.searchParams.set('asc', '1');
	} else {
		rutaDatos.searchParams.set('asc', '0');
	}
	if(orden) rutaDatos.searchParams.set('orden', orden);
	const rutaBoton = rutaDatos.search;
	rutaDatos = rutaDatos.pathname + rutaDatos.search;

	try { await obtenerContenido(rutaDatos, objetivo, false); }
	catch(e) { console.error('enviarOrden() Error cargando contenido:', e); }
	finally { contenidoFinally(objetivo, rutaBoton); }
}
// Serializa syncs para que ráfagas de navegación no dejen varios "activo" a la vez
let syncToken = 0;

async function sincronizarArbol(ruta = null) {
	const origen = document.getElementById('arbolDirectorios');
	if (!origen) return;

	const myToken = ++syncToken;

	// 1) Esperar a que el árbol esté cargado (solo pasa en la carga inicial)
	if (origen.children.length === 0) {
		await esperarCargaArbol(origen, 5000);
		if (origen.children.length === 0) return;
	}

	// 2) Si nos pasan ruta null, leerla del URL (contenidoFinally la acaba de actualizar)
	if (ruta === null) {
		ruta = new URLSearchParams(window.location.search).get('ruta') ?? '';
	}

	// 3) Limpiar marcas previas
	origen.querySelectorAll('button.activo').forEach(b => b.classList.remove('activo'));
	if (!ruta) return;

	// 4) Fast path: ¿el nodo ya está en el DOM? (típico al navegar desde el árbol)
	const btnExistente = origen.querySelector(`.ramaMostrar[data-ruta="${CSS.escape(ruta)}"]`);
	if (btnExistente) {
		btnExistente.classList.add('activo');
		btnExistente.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		return;
	}

	// 5) Slow path: expandir ancestros uno a uno
	const segmentos = ruta.split('/').filter(Boolean);
	let contenedor = origen;
	let rutaAcumulada = '';

	for (let i = 0; i < segmentos.length; i++) {
		if (myToken !== syncToken) return;  // otro sync nos reemplazó

		rutaAcumulada = rutaAcumulada ? `${rutaAcumulada}/${segmentos[i]}` : segmentos[i];
		const esUltimo = (i === segmentos.length - 1);

		const nodo = buscarNodoDirecto(contenedor, rutaAcumulada);
		if (!nodo) return;  // no está en el árbol (p. ej. la ruta ya no existe)

		if (esUltimo) {
			const btnMostrar = nodo.querySelector(':scope > .ramaMostrar');
			if (btnMostrar) {
				btnMostrar.classList.add('activo');
				btnMostrar.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
			}
			return;
		}

		// No es el último → hay que expandir esta rama para ver sus hijos
		if (!nodo.classList.contains('expandida')) {
			const btnToggle = nodo.querySelector(':scope > .ramaExpandir, :scope > .ramaContraer');
			if (!btnToggle) return;
			// expandirRama es async y hace su propio fetch; llamarlo directo con await
			await expandirRama.call(btnToggle, null);
		}
		const subRama = nodo.querySelector(':scope > ul.subRama');
		if (!subRama) return;
		contenedor = subRama;
	}
}

function buscarNodoDirecto(contenedor, ruta) {
	for (const li of contenedor.children) {
		if (li.tagName !== 'LI') continue;
		const btn = li.querySelector(':scope > .ramaMostrar');
		if (btn && btn.dataset.ruta === ruta) return li;
	}
	return null;
}

function esperarCargaArbol(origen, timeout = 5000) {
	return new Promise(resolve => {
		const obs = new MutationObserver(() => {
			if (origen.children.length > 0) {
				obs.disconnect();
				resolve();
			}
		});
		obs.observe(origen, { childList: true });
		setTimeout(() => { obs.disconnect(); resolve(); }, timeout);
	});
}
/*!---- Recortar imagen */
function inyectarEstilosRecorte() {
	if (document.getElementById('estilosRecorte')) return;
	const style = document.createElement('style');
	style.id = 'estilosRecorte';
	style.textContent = `
		.overlayRecorte {
			position: absolute;
			z-index: 10;
		}
		.overlayRecorte .rectRecorte {
			position: absolute;
			border: 2px dashed #fff;
			box-shadow: 0 0 0 1px rgba(0,0,0,.7), 0 0 0 9999px rgba(0,0,0,.45);
			cursor: move;
		}
		.overlayRecorte .handle {
			position: absolute;
			width: 12px;
			height: 12px;
			background: #fff;
			border: 1px solid #333;
			border-radius: 2px;
			box-sizing: border-box;
		}
		.overlayRecorte .handle.nw { top: -7px; left: -7px; cursor: nwse-resize; }
		.overlayRecorte .handle.n  { top: -7px; left: 50%; margin-left: -6px; cursor: ns-resize; }
		.overlayRecorte .handle.ne { top: -7px; right: -7px; cursor: nesw-resize; }
		.overlayRecorte .handle.e  { top: 50%; right: -7px; margin-top: -6px; cursor: ew-resize; }
		.overlayRecorte .handle.se { bottom: -7px; right: -7px; cursor: nwse-resize; }
		.overlayRecorte .handle.s  { bottom: -7px; left: 50%; margin-left: -6px; cursor: ns-resize; }
		.overlayRecorte .handle.sw { bottom: -7px; left: -7px; cursor: nesw-resize; }
		.overlayRecorte .handle.w  { top: 50%; left: -7px; margin-top: -6px; cursor: ew-resize; }
	`;
	document.head.appendChild(style);
}
function crearControlesRecorte(img, rutaImagen) {
	const contenedor = document.createElement('div');
	contenedor.className = 'controlesRecorte';
	contenedor.style.zIndex = '30';

	const boton = document.createElement('button');
	boton.className = 'botonRecorte';
	boton.type = 'button';
	boton.innerText = '✂️';
	boton.title = 'Recortar imagen';

	const estado = { activo: false, rect: null, overlay: null };

	function desactivar() {
		estado.activo = false;
		estado.rect = null;
		boton.innerText = '✂️';
		boton.title = 'Recortar imagen';
		if (estado.overlay) {
			if (estado.overlay._cleanup) estado.overlay._cleanup();
			estado.overlay.remove();
			estado.overlay = null;
		}
	}

	async function activar() {
		if (!img.complete || img.naturalWidth === 0) {
			alert('La imagen aún se está cargando. Intenta de nuevo en un momento.');
			return;
		}
		estado.activo = true;
		boton.innerText = '✔️';
		boton.title = 'Confirmar recorte';

		estado.rect = await detectarFondo(img);

		estado.overlay = crearOverlayRecorte(img, estado.rect, (nuevoRect) => {
			estado.rect = nuevoRect;
		});
	}

	async function confirmar() {
		if (!estado.rect) return;
		const r = { ...estado.rect };
		const datos = new FormData();
		datos.append('r', rutaImagen);
		datos.append('q', 'recortar');
		datos.append('x', String(Math.round(r.x)));
		datos.append('y', String(Math.round(r.y)));
		datos.append('w', String(Math.round(r.w)));
		datos.append('h', String(Math.round(r.h)));

		desactivar();   // limpia mousemove/mouseup del overlay antes del POST

		try {
			const respuesta = await fetch('api/transformar/', {
				method: 'POST',
				body: datos,
			});
			let info;
			try { info = await respuesta.json(); }
			catch { throw new Error(`Respuesta inválida (${respuesta.status})`); }
			if (!respuesta.ok || info.error) {
				throw new Error(info.error ?? `Estado: (${respuesta.status})`);
			}

			// ── Nombre y ruta del archivo recortado ──
			const nombreOriginal = rutaImagen.split('/').pop();
			const base = nombreOriginal.replace(/\.[^.]+$/, '');
			const ext = nombreOriginal.match(/\.([^.]+)$/)?.[1] ?? '';
			const nuevoNombre = `${base}-recorte.${ext}`;
			const nuevaRuta = rutaImagen.replace(/[^/]+$/, nuevoNombre);

			// ── Nuevo <article> insertado tras el original ──
			const articuloNuevo = crearArticuloImagen(nuevaRuta, nuevoNombre, ext);
			const original = document.querySelector(`article[data-ruta="${CSS.escape(rutaImagen)}"]`);
			if (original) original.after(articuloNuevo);
			obtenerInfoMedia(articuloNuevo);

			// ── Marcar como activo y refrescar panel ──
			if (articuloActivo) articuloActivo.classList.remove('activo');
			articuloNuevo.classList.add('activo');
			articuloActivo = articuloNuevo;
			resaltarElemento(articuloNuevo);

			// ── Actualizar visor ──
			const visor = document.getElementById('visor');
			if (visor) {
				const imgActual = visor.querySelector('img');
				if (imgActual) imgActual.src = info.contenido.rutaVisor;

				visor.querySelectorAll('.controlesRecorte, .botonAnterior, .botonSiguiente')
					 .forEach(el => el.remove());

				visor.appendChild(crearControlesRecorte(imgActual, nuevaRuta));
				navegaciónVisor(articuloNuevo, document.getElementById('contenedorElementos'), visor);
			}

			mostrarMensajeVisor('Archivo recortado', 'success');
		} catch (e) {
			console.error(e);
			mostrarMensajeVisor(`Error: ${e.message}`, 'error');
		}
	}

	boton.addEventListener('click', async (ev) => {
		ev.stopPropagation();
		if (!estado.activo) await activar();
		else await confirmar();
	});

	contenedor.append(boton);
	contenedor.addEventListener('click', (ev) => ev.stopPropagation());
	return contenedor;
}
function crearOverlayRecorte(img, rect, onChange) {
	inyectarEstilosRecorte();

	const overlay = document.createElement('div');
	overlay.className = 'overlayRecorte';
	overlay.addEventListener('click', (ev) => ev.stopPropagation());

	const rectDiv = document.createElement('div');
	rectDiv.className = 'rectRecorte';
	overlay.appendChild(rectDiv);

	['nw','n','ne','e','se','s','sw','w'].forEach(dir => {
		const h = document.createElement('div');
		h.className = 'handle ' + dir;
		h.dataset.dir = dir;
		rectDiv.appendChild(h);
	});

	// ── El overlay debe estar en el DOM ANTES de medir ──
	const visor = img.parentElement;
	if (!visor) throw new Error('La imagen no está dentro de un contenedor');
	if (getComputedStyle(visor).position === 'static') {
		visor.style.position = 'relative';
	}
	visor.appendChild(overlay);

	function posicionarOverlay() {
		const r = img.getBoundingClientRect();
		const p = overlay.parentElement.getBoundingClientRect();
		overlay.style.left   = (r.left - p.left) + 'px';
		overlay.style.top    = (r.top  - p.top ) + 'px';
		overlay.style.width  = r.width  + 'px';
		overlay.style.height = r.height + 'px';
	}

	function pintarRect() {
		const r = img.getBoundingClientRect();
		const escalaX = r.width  / img.naturalWidth;
		const escalaY = r.height / img.naturalHeight;
		rectDiv.style.left   = (rect.x * escalaX) + 'px';
		rectDiv.style.top    = (rect.y * escalaY) + 'px';
		rectDiv.style.width  = (rect.w * escalaX) + 'px';
		rectDiv.style.height = (rect.h * escalaY) + 'px';
	}

	posicionarOverlay();
	pintarRect();

	// ── Drag / resize (igual que antes) ──
	let modo = null, inicio = null;

	rectDiv.addEventListener('mousedown', (ev) => {
		ev.preventDefault();
		modo = ev.target.classList.contains('handle') ? ev.target.dataset.dir : 'move';
		inicio = { x: ev.clientX, y: ev.clientY, rect: { ...rect } };
	});

	function onMove(ev) {
		if (!modo) return;
		const r = img.getBoundingClientRect();
		const escalaX = img.naturalWidth  / r.width;
		const escalaY = img.naturalHeight / r.height;
		const dx = (ev.clientX - inicio.x) * escalaX;
		const dy = (ev.clientY - inicio.y) * escalaY;
		const s = inicio.rect;
		const W = img.naturalWidth, H = img.naturalHeight;

		let n = { ...s };
		switch (modo) {
			case 'move': n.x = Math.max(0, Math.min(W - s.w, s.x + dx));
						 n.y = Math.max(0, Math.min(H - s.h, s.y + dy)); break;
			case 'n':    n.y = Math.max(0, s.y + dy); n.h = s.h - (n.y - s.y); break;
			case 's':    n.h = Math.min(H - s.y, s.h + dy); break;
			case 'w':    n.x = Math.max(0, s.x + dx); n.w = s.w - (n.x - s.x); break;
			case 'e':    n.w = Math.min(W - s.x, s.w + dx); break;
			case 'nw':   n.x = Math.max(0, s.x + dx); n.y = Math.max(0, s.y + dy);
						 n.w = s.w - (n.x - s.x); n.h = s.h - (n.y - s.y); break;
			case 'ne':   n.y = Math.max(0, s.y + dy); n.w = Math.min(W - s.x, s.w + dx);
						 n.h = s.h - (n.y - s.y); break;
			case 'sw':   n.x = Math.max(0, s.x + dx); n.w = s.w - (n.x - s.x);
						 n.h = Math.min(H - s.y, s.h + dy); break;
			case 'se':   n.w = Math.min(W - s.x, s.w + dx);
						 n.h = Math.min(H - s.y, s.h + dy); break;
		}
		n.w = Math.max(10, n.w);
		n.h = Math.max(10, n.h);
		n.x = Math.max(0, Math.min(W - n.w, n.x));
		n.y = Math.max(0, Math.min(H - n.h, n.y));

		Object.assign(rect, n);
		pintarRect();
		onChange(rect);
	}

	function onUp() { modo = null; }

	document.addEventListener('mousemove', onMove);
	document.addEventListener('mouseup', onUp);

	overlay._cleanup = () => {
		document.removeEventListener('mousemove', onMove);
		document.removeEventListener('mouseup', onUp);
	};
	return overlay;
}
async function detectarFondo(img) {
	const full = { x: 0, y: 0, w: img.naturalWidth, h: img.naturalHeight };
	try {
		const canvas = document.createElement('canvas');
		const maxSize = 256;
		const scale = Math.min(1, maxSize / Math.max(img.naturalWidth, img.naturalHeight));
		canvas.width  = Math.max(1, Math.round(img.naturalWidth  * scale));
		canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
		const ctx = canvas.getContext('2d');
		ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

		const data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
		const W = canvas.width, H = canvas.height;
		const pixel = (x, y) => { const i = (y * W + x) * 4; return [data[i], data[i+1], data[i+2]]; };
		const diff = (a, b) => Math.hypot(a[0]-b[0], a[1]-b[1], a[2]-b[2]);
		const THRESH = 40;

		const tl = pixel(0, 0), tr = pixel(W-1, 0), bl = pixel(0, H-1), br = pixel(W-1, H-1);

		const solido   = diff(tl,tr) < THRESH && diff(tl,bl) < THRESH && diff(tl,br) < THRESH;
		const gradH    = diff(tl,bl) < THRESH && diff(tr,br) < THRESH && diff(tl,tr) >= THRESH;
		const gradV    = diff(tl,tr) < THRESH && diff(bl,br) < THRESH && diff(tl,bl) >= THRESH;

		if (!solido && !gradH && !gradV) return full;

		let esColorFondo;
		if (solido) {
			esColorFondo = (px) => diff(px, tl) < THRESH;
		} else {
			const [c1, c2] = gradH ? [tl, tr] : [tl, bl];
			const v = [c2[0]-c1[0], c2[1]-c1[1], c2[2]-c1[2]];
			const len2 = v[0]**2 + v[1]**2 + v[2]**2 || 1;
			esColorFondo = (px) => {
				const u = [px[0]-c1[0], px[1]-c1[1], px[2]-c1[2]];
				const t = Math.max(0, Math.min(1, (u[0]*v[0] + u[1]*v[1] + u[2]*v[2]) / len2));
				const proj = [c1[0] + t*v[0], c1[1] + t*v[1], c1[2] + t*v[2]];
				return diff(px, proj) < THRESH;
			};
		}

		// Bounding box de píxeles "no fondo"
		let minX = W, maxX = 0, minY = H, maxY = 0, encontrado = false;
		for (let y = 0; y < H; y++) {
			for (let x = 0; x < W; x++) {
				if (!esColorFondo(pixel(x, y))) {
					if (x < minX) minX = x;
					if (x > maxX) maxX = x;
					if (y < minY) minY = y;
					if (y > maxY) maxY = y;
					encontrado = true;
				}
			}
		}
		if (!encontrado) return full;

		const x = Math.max(0, Math.floor(minX / scale));
		const y = Math.max(0, Math.floor(minY / scale));
		const w = Math.min(img.naturalWidth  - x, Math.ceil((maxX - minX + 1) / scale));
		const h = Math.min(img.naturalHeight - y, Math.ceil((maxY - minY + 1) / scale));

		// Si apenas descarta algo, devolver imagen completa
		if (w > img.naturalWidth  * 0.98 && h > img.naturalHeight * 0.98) return full;
		return { x, y, w, h };
	} catch (e) {
		console.warn('No se pudo detectar el fondo:', e);
		return full;
	}
}
function crearArticuloImagen(ruta, nombre, ext) {
	const articulo = document.createElement('article');
	articulo.classList.add('image', ext.toLowerCase());
	articulo.dataset.ruta = ruta;
	articulo.title = nombre;
	articulo.id = 'img-' + Math.ceil(Math.random() * 999999);

	const miniatura = document.createElement('figure');
	miniatura.classList.add('miniatura');

	const encabezado = document.createElement('header');
	const nombreDiv = document.createElement('div');
	nombreDiv.classList.add('nombre');
	nombreDiv.innerText = nombre;
	const info = document.createElement('div');
	info.classList.add('info');
	encabezado.append(nombreDiv, info);
	articulo.append(miniatura, encabezado);

	const banner = document.createElement('div');
	banner.classList.add('extension');
	banner.innerText = ext;
	articulo.append(banner);

	return articulo;
}
async function manejarPopstate() {
	const params = new URLSearchParams(location.search);
	const vista = params.get('vista');

	if (vista === 'claves') {
		// Asegurar que la lista de claves esté en el DOM
		if (!document.getElementById('listaPalabrasClave')) {
			await obtenerClaves();
		}
		const clave = params.get('clave');
		if (clave) {
			const btn = document.querySelector(
				`#listaPalabrasClave button[data-clave="${CSS.escape(clave)}"]`
			);
			if (btn) {
				document.querySelectorAll('#listaPalabrasClave button.activo')
					.forEach(b => b.classList.remove('activo'));
				btn.classList.add('activo');
				await mostrarArchivosConClavePorClave(clave);
			}
		} else {
			await obtenerClaves();   // repinta lista sin activo y limpia contenido
		}
		return;
	}

	// Modo directorio
	const ruta = params.get('ruta') ?? '';
	if (!document.getElementById('arbolDirectorios')) {
		// El árbol fue reemplazado por la lista de claves: reconstruirlo
		await obtenerDirectorios(ruta);
	} else {
		// Árbol ya presente: sólo recargar el contenido
		await cargarDirectorio(ruta);
	}
}

window.addEventListener('popstate', async () => {
	enPopstate = true;
	try {
		await manejarPopstate();
	} finally {
		enPopstate = false;
	}
});

window.onload = async () => {
	const formOrden = document.getElementById('ordenElementos');
	formOrden.addEventListener("submit", (event) => {
		event.preventDefault();
		enviarOrden(formOrden);
	});

	const botonDirectorio = document.createElement('button');
	botonDirectorio.innerText = '🗃️';
	botonDirectorio.id = 'botonDirectorio';
	botonDirectorio.className = 'pestaña';
	botonDirectorio.disabled = true;
	botonDirectorio.addEventListener('click', () => obtenerDirectorios());
	const botonClaves = document.createElement('button');
	botonClaves.innerText = '🏷️';
	botonClaves.id = 'botonEtiquetas';
	botonClaves.className = 'pestaña';
	botonClaves.addEventListener('click', obtenerClaves);
	const botonera = document.querySelector('#columnaExploracion .botonera');
	botonera.prepend(botonDirectorio, botonClaves);

	const solicitud = new URLSearchParams(document.location.search);
	const vista = solicitud.get('vista');

	// Listeners del visor de artículos (sin cambios)
	const objetivo = document.getElementById("contenedorElementos");
	let ultimoClickTarget = null;
	objetivo.addEventListener('click', (e) => {
		const articulo = e.target.closest('article');
		if (!articulo) return;
		if (e.detail > 1 && articulo == ultimoClickTarget) return;
		ultimoClickTarget = articulo;
		clearTimeout(temporizadorClick);
		temporizadorClick = setTimeout(() => seleccionarArticulo(articulo), RETRASO_CLICK);
	});
	objetivo.addEventListener('dblclick', (e) => {
		const articulo = e.target.closest('article');
		if (!articulo) return;
		clearTimeout(temporizadorClick);
		ultimoClickTarget = null;
		if (articuloActivo) articuloActivo.classList.remove('activo');
		articulo.classList.add('activo');
		articuloActivo = articulo;
		seleccionarArticulo(articulo, true);
	});

	// Carga inicial según URL
	if (vista === 'claves') {
		const clave = solicitud.get('clave');
		await obtenerClaves();
		if (clave) {
			const btn = document.querySelector(
				`#listaPalabrasClave button[data-clave="${CSS.escape(clave)}"]`
			);
			if (btn) {
				btn.classList.add('activo');
				await mostrarArchivosConClavePorClave(clave);
			}
		}
	} else {
		const ruta = solicitud.get('ruta') ?? '';
		obtenerContenido(crearUrlContenido('', true), document.getElementById('arbolDirectorios'));
		await cargarDirectorio(ruta);
	}
};

window.addEventListener ('pagehide', () => {
	clearTimeout(temporizadorClick);
	observadorMedia?.disconnect();
	controladorActual?.abort();
	cerrarVisor();
});