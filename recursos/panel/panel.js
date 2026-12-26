/* Comportamientos propios de Web Redacta. Requiere app.js. */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var csrf = ($('meta[name="csrf"]') || {}).content;
  var panel = ($('meta[name="panel"]') || {}).content;

  function crear(tipo, atributos, hijos) {
    var el = document.createElement(tipo);
    Object.keys(atributos || {}).forEach(function (k) {
      if (k === 'texto') el.textContent = atributos[k];
      else el.setAttribute(k, atributos[k]);
    });
    (hijos || []).forEach(function (h) { el.appendChild(h); });
    return el;
  }
  var esc = function (t) { return String(t).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); };
  var direccion = function (ruta, q) {
    var u = panel + '/' + ruta;
    return q ? u + (u.indexOf('?') < 0 ? '?' : '&') + q : u;
  };

  $$('[data-destello]').forEach(function (d, i) {
    setTimeout(function () { window.UI.aviso(d.textContent, d.dataset.destello); }, 450 + i * 150);
  });

  /* ---------- Ventanas modales con formularios ---------- */
  var recordado = null;
  try { recordado = JSON.parse(sessionStorage.getItem('modal')); sessionStorage.removeItem('modal'); } catch (err) { /* */ }
  var hayError = !!$('[data-destello="error"]');
  $$('dialog.dialogo-form').forEach(function (ventana) {
    var volver = ventana.dataset.volver;
    if (volver) ventana.addEventListener('close', function () { location.replace(volver); });
    /* Si el servidor rechazó el envío, se reabre con lo que se había escrito (sin contraseñas) */
    $$('form', ventana).forEach(function (form, i) {
      form.addEventListener('submit', function () {
        setTimeout(function () {
          var datos = [];
          $$('input, select, textarea', form).forEach(function (c) {
            if (!c.name || c.type === 'password' || c.type === 'file' || c.name === 'csrf') return;
            datos.push([c.name, c.type === 'checkbox' ? c.checked : c.value]);
          });
          try { sessionStorage.setItem('modal', JSON.stringify({ id: ventana.id, i: i, datos: datos })); } catch (err) { /* */ }
        }, 0);
      });
    });
    if (hayError && recordado && recordado.id === ventana.id) {
      var form = $$('form', ventana)[recordado.i];
      recordado.datos.forEach(function (d) {
        var c = form && form.elements[d[0]];
        if (!c) return;
        if (c.type === 'checkbox') c.checked = d[1]; else if (c.tagName) c.value = d[1];
      });
      ventana.showModal();
    } else if (ventana.hasAttribute('data-abierto')) {
      ventana.showModal();
    }
  });

  /* ---------- Vista ampliada de fotos y videos ---------- */
  var visor = $('#modal-ver');
  if (visor) {
    var lienzo = $('.visor', visor);
    document.addEventListener('click', function (e) {
      var a = e.target.closest('[data-ampliar]');
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      var esVideo = a.dataset.ampliar === 'video';
      var medio = crear(esVideo ? 'video' : 'img', esVideo ? { src: a.href, controls: '', autoplay: '', playsinline: '' } : { src: a.href, alt: a.dataset.nombre });
      lienzo.textContent = '';
      lienzo.appendChild(medio);
      $('h2', visor).textContent = a.dataset.nombre;
      visor.showModal();
    });
    /* Al cerrar se quita el contenido para que el video deje de sonar */
    visor.addEventListener('close', function () { lienzo.textContent = ''; });
    visor.addEventListener('click', function (e) { if (e.target === visor || e.target === lienzo) visor.close(); });
  }

  /* ---------- Subida de archivos ---------- */
  function subir(archivo) {
    var datos = new FormData();
    datos.append('archivo', archivo);
    datos.append('csrf', csrf);
    return fetch(direccion('medios/subir'), { method: 'POST', body: datos, headers: { 'X-CSRF': csrf } })
      .then(function (r) { return r.json().catch(function () { throw new Error('El archivo es demasiado grande para el hosting o la sesión expiró.'); }); })
      .then(function (r) { if (r.error) throw new Error(r.error); return r.medio; });
  }
  function subirVarios(archivos, listo) {
    var cola = Array.prototype.slice.call(archivos), subidos = [];
    if (!cola.length) return;
    window.UI.cargando(true, 'Subiendo y optimizando…');
    (function siguiente() {
      var archivo = cola.shift();
      if (!archivo) { window.UI.cargando(false); listo(subidos); return; }
      subir(archivo).then(function (m) { subidos.push(m); })
        .catch(function (e) { window.UI.aviso(archivo.name + ': ' + e.message, 'error'); })
        .then(siguiente);
    })();
  }

  $$('[data-subir-medios]').forEach(function (zona) {
    var entrada = $('input[type="file"]', zona);
    zona.addEventListener('dragover', function (e) { e.preventDefault(); zona.classList.add('encima'); });
    zona.addEventListener('dragleave', function () { zona.classList.remove('encima'); });
    zona.addEventListener('drop', function (e) { e.preventDefault(); zona.classList.remove('encima'); procesar(e.dataTransfer.files); });
    entrada.addEventListener('change', function () { procesar(entrada.files); });
    function procesar(f) { subirVarios(f, function (s) { if (s.length) setTimeout(function () { location.reload(); }, 600); }); }
  });

  /* ---------- Selector de medios ---------- */
  var selector = null;
  function abrirSelector(opciones, elegir) {
    if (selector) selector.remove();
    var soloImagen = opciones.tipo === 'imagen';
    selector = crear('dialog', { 'class': 'dialogo dialogo-l selector' });
    selector.innerHTML = '<h2>' + esc(opciones.titulo) + '</h2>' +
      '<div class="filtros"><label class="btn">Subir desde el equipo<input type="file" multiple hidden></label>' +
      '<input class="control buscador" type="search" placeholder="Buscar en la biblioteca">' +
      (soloImagen ? '' : '<select class="control"><option value="">Todo</option><option value="imagen">Imágenes</option><option value="video">Videos</option><option value="archivo">Archivos</option></select>') + '</div>' +
      '<div class="selector-rejilla"></div><button type="button" class="btn btn-blanco btn-s" data-mas hidden>Ver más</button>' +
      (opciones.enlaceVideo ? '<div class="fila"><input class="control" data-video placeholder="Pega aquí un enlace de YouTube o Vimeo"><button type="button" class="btn btn-blanco" data-insertar-video>Insertar video</button></div>' : '') +
      '<div class="dialogo-botones"><button type="button" class="btn btn-blanco" data-cancelar>Cancelar</button><button type="button" class="btn" data-aceptar>Insertar</button></div>';
    document.body.appendChild(selector);

    var rejilla = $('.selector-rejilla', selector), pagina = 1, marcados = [];
    function tarjeta(m) {
      var b = crear('button', { type: 'button', 'class': 'selector-item', title: m.nombre + ' · ' + m.peso });
      b.innerHTML = (m.tipo === 'imagen' ? '<img loading="lazy" src="' + esc(m.miniatura) + '" alt="">' : '<span class="medio-icono">' + (m.tipo === 'video' ? '▶' : '📄') + '</span>') + '<small>' + esc(m.nombre) + '</small>';
      b.addEventListener('click', function () {
        var i = marcados.indexOf(m);
        if (i >= 0) { marcados.splice(i, 1); b.classList.remove('marcado'); return; }
        if (!opciones.multiple) { marcados = []; $$('.marcado', rejilla).forEach(function (x) { x.classList.remove('marcado'); }); }
        marcados.push(m);
        b.classList.add('marcado');
      });
      b.medio = m;
      return b;
    }
    function cargar(reiniciar) {
      if (reiniciar) { pagina = 1; marcados = []; rejilla.innerHTML = ''; }
      var tipo = soloImagen ? 'imagen' : $('select', selector).value;
      fetch(direccion('medios/lista', 'p=' + pagina + '&tipo=' + tipo + '&q=' + encodeURIComponent($('input[type="search"]', selector).value)))
        .then(function (r) { return r.json(); })
        .then(function (r) {
          r.medios.forEach(function (m) { rejilla.appendChild(tarjeta(m)); });
          $('[data-mas]', selector).hidden = !r.mas;
          if (!rejilla.children.length) rejilla.innerHTML = '<p class="nota">Sin archivos todavía. Usa «Subir desde el equipo».</p>';
        });
    }
    var espera;
    $('input[type="search"]', selector).addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(function () { cargar(true); }, 300); });
    if (!soloImagen) $('select', selector).addEventListener('change', function () { cargar(true); });
    $('input[type="file"]', selector).addEventListener('change', function (e) {
      subirVarios(e.target.files, function (subidos) {
        if (!subidos.length) return;
        var nota = $('.nota', rejilla); if (nota) nota.remove();
        subidos.reverse().forEach(function (m) {
          var t = tarjeta(m);
          rejilla.insertBefore(t, rejilla.firstChild);
          if (opciones.multiple || !marcados.length) t.click();
        });
      });
      e.target.value = '';
    });
    selector.addEventListener('click', function (e) {
      if (e.target.closest('[data-mas]')) { pagina++; cargar(false); }
      if (e.target.closest('[data-cancelar]')) selector.close();
      if (e.target.closest('[data-aceptar]')) {
        if (!marcados.length) { window.UI.aviso('Elige al menos un archivo', 'alerta'); return; }
        selector.close(); elegir(marcados);
      }
      if (e.target.closest('[data-insertar-video]')) {
        var html = videoExterno($('[data-video]', selector).value);
        if (!html) { window.UI.aviso('El enlace no es de YouTube ni de Vimeo', 'error'); return; }
        selector.close(); opciones.enlaceVideo(html);
      }
    });
    selector.showModal();
    cargar(true);
  }

  function videoExterno(url) {
    var m = String(url).match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))([\w-]{11})/);
    var src = m ? 'https://www.youtube-nocookie.com/embed/' + m[1] : null;
    if (!src) { m = String(url).match(/vimeo\.com\/(?:video\/)?(\d+)/); if (m) src = 'https://player.vimeo.com/video/' + m[1]; }
    return src ? '<p><iframe src="' + src + '" width="560" height="315" allowfullscreen></iframe></p><p><br></p>' : null;
  }

  function htmlDeMedios(lista) {
    var imagen = function (m) {
      return '<img src="' + esc(m.url) + '"' + (m.srcset ? ' srcset="' + esc(m.srcset) + '" sizes="(max-width: 900px) 100vw, 800px"' : '') +
        ' alt="' + esc(m.alt) + '" width="' + m.ancho + '" height="' + m.alto + '">';
    };
    var imagenes = lista.filter(function (m) { return m.tipo === 'imagen'; });
    var html = '';
    if (imagenes.length > 1) html += '<div class="galeria">' + imagenes.map(imagen).join('') + '</div>';
    else if (imagenes.length) html += '<figure>' + imagen(imagenes[0]) + (imagenes[0].alt ? '<figcaption>' + esc(imagenes[0].alt) + '</figcaption>' : '') + '</figure>';
    lista.forEach(function (m) {
      if (m.tipo === 'video') html += '<p><video controls preload="metadata" src="' + esc(m.url) + '"></video></p>';
      if (m.tipo === 'archivo') html += '<p><a href="' + esc(m.url) + '" target="_blank">📎 ' + esc(m.nombre) + ' (' + esc(m.peso) + ')</a></p>';
    });
    return html + '<p><br></p>';
  }

  /* Imagen única: portada, logo o banner */
  document.addEventListener('click', function (e) {
    var vista = $('#vista-portada'), campo = $('#imagen_id');
    if (e.target.closest('[data-portada]')) {
      abrirSelector({ titulo: 'Elegir imagen', tipo: 'imagen' }, function (m) {
        campo.value = m[0].id;
        vista.innerHTML = '';
        vista.appendChild(crear('img', { src: m[0].miniatura, alt: '' }));
      });
    }
    if (e.target.closest('[data-quitar-portada]')) { campo.value = ''; vista.innerHTML = ''; }
  });

  /* ---------- Editor de texto ---------- */
  var area = $('textarea[data-editor]');
  if (area && window.Jodit) {
    var formulario = area.form;
    var banners = {};
    try { banners = JSON.parse(formulario.dataset.banners || '{}'); } catch (err) { /* */ }
    var botones = ['paragraph', 'fontsize', '|', 'bold', 'italic', 'underline', 'strikethrough', 'brush', '|', 'ul', 'ol', 'align', 'outdent', 'indent', '|',
      'medios', 'link', 'table', 'hr', '|', 'eraser', 'copyformat', 'undo', 'redo', '|', 'source', 'fullsize'];
    if (Object.keys(banners).length) botones.splice(botones.indexOf('hr'), 0, 'publicidad');
    var editor = window.Jodit.make(area, {
      language: 'es', height: 560, toolbarAdaptive: false, buttons: botones,
      askBeforePasteHTML: false, askBeforePasteFromWord: true,
      sourceEditor: 'area', beautifyHTML: false, spellcheck: true, showXPathInStatusbar: false, hidePoweredByJodit: true,
      uploader: { insertImageAsBase64URI: true },
      controls: {
        medios: {
          text: '＋ Imagen / video', tooltip: 'Insertar imagen, galería, video o archivo',
          exec: function (ed) {
            ed.s.save();
            var insertar = function (html) { ed.s.restore(); ed.s.insertHTML(html); ed.synchronizeValues(); };
            abrirSelector({ titulo: 'Insertar en el texto', multiple: true, enlaceVideo: insertar }, function (m) { insertar(htmlDeMedios(m)); });
          }
        },
        publicidad: {
          text: 'Publicidad', tooltip: 'Insertar un banner en este punto',
          list: banners,
          exec: function (ed, t, opciones) {
            var id = opciones && opciones.control && opciones.control.args && opciones.control.args[0];
            if (id) ed.s.insertHTML('<p>[banner:' + id + ']</p>');
          }
        }
      }
    });

    /* Copia de seguridad en el navegador mientras se escribe */
    var clave = formulario.dataset.autoguardar;
    if (clave) {
      var titulo = $('[name="titulo"]', formulario), bajada = $('[name="bajada"]', formulario);
      var original = editor.value, guardado = null;
      try { guardado = JSON.parse(localStorage.getItem(clave)); } catch (err) { /* */ }
      if (guardado && guardado.contenido !== original && guardado.contenido) {
        window.UI.confirmar('guardar', { titulo: '¿Recuperar texto sin guardar?', mensaje: 'Hay cambios de ' + guardado.hora + ' que no se guardaron.', boton: 'Recuperar' }).then(function (ok) {
          if (ok) { editor.value = guardado.contenido; titulo.value = guardado.titulo; bajada.value = guardado.bajada; }
          else localStorage.removeItem(clave);
        });
      }
      var cambiado = false;
      var marcar = function () { cambiado = true; };
      editor.events.on('change', marcar);
      formulario.addEventListener('input', marcar);
      setInterval(function () {
        if (!cambiado) return;
        try { localStorage.setItem(clave, JSON.stringify({ titulo: titulo.value, bajada: bajada.value, contenido: editor.value, hora: new Date().toLocaleString('es-CL') })); } catch (err) { /* sin espacio */ }
      }, 10000);
      formulario.addEventListener('submit', function () { cambiado = false; try { localStorage.removeItem(clave); } catch (err) { /* */ } });
      window.addEventListener('beforeunload', function (e) { if (cambiado) { e.preventDefault(); e.returnValue = ''; } });
    }
  }

  /* ---------- Arrastrar y soltar ---------- */
  var arrastrado = null;
  function arrastrable(el) {
    el.draggable = false;
    /* Solo se arrastra tomándolo desde el asa, para poder escribir en los campos */
    var asa = $('.asa', el);
    asa.addEventListener('pointerdown', function () { el.draggable = true; });
    el.addEventListener('dragstart', function (e) { arrastrado = el; e.dataTransfer.setData('text/plain', ''); el.classList.add('arrastrando'); e.stopPropagation(); });
    el.addEventListener('dragend', function () { el.draggable = false; el.classList.remove('arrastrando'); arrastrado = null; });
  }
  function recibir(lista, aceptar) {
    lista.addEventListener('dragover', function (e) {
      if (!arrastrado || !aceptar(arrastrado)) return;
      e.preventDefault();
      var despues = $$(':scope > li', lista).find(function (li) {
        var r = li.getBoundingClientRect();
        return li !== arrastrado && e.clientY < r.top + r.height / 2;
      });
      var el = arrastrado.nuevo ? arrastrado.nuevo(lista) : arrastrado;
      if (arrastrado.nuevo) arrastrado = el;
      lista.insertBefore(el, despues || null);
    });
    lista.addEventListener('drop', function (e) { e.preventDefault(); });
  }
  function botonesOrden(el) {
    var caja = crear('span', { 'class': 'orden-botones' });
    [['↑', 'Subir'], ['↓', 'Bajar'], ['✕', 'Quitar']].forEach(function (b) {
      var boton = crear('button', { type: 'button', 'class': 'btn-icono', title: b[1], 'aria-label': b[1], texto: b[0] });
      boton.addEventListener('click', function () {
        if (b[0] === '✕') el.remove();
        if (b[0] === '↑' && el.previousElementSibling) el.parentNode.insertBefore(el, el.previousElementSibling);
        if (b[0] === '↓' && el.nextElementSibling) el.parentNode.insertBefore(el.nextElementSibling, el);
      });
      caja.appendChild(boton);
    });
    return caja;
  }
  function selectDe(opciones, valor) {
    var s = crear('select', { 'class': 'control' });
    opciones.forEach(function (o) { s.appendChild(crear('option', { value: o.id, texto: o.nombre })); });
    if (valor !== undefined && valor !== null) s.value = valor;
    return s;
  }
  function campo(texto, control) { return crear('label', { 'class': 'campo' }, [crear('span', { 'class': 'etiqueta-campo', texto: texto }), control]); }

  /* ---------- Menús ---------- */
  var formMenu = $('[data-menu-editor]');
  if (formMenu) {
    var opc = JSON.parse(formMenu.dataset.opciones);
    var listaMenu = $('[data-lista]', formMenu);
    var nombres = { inicio: 'Portada', categoria: 'Categoría', pagina: 'Página', publicacion: 'Noticia', enlace: 'Enlace' };
    var elemento = function (d) {
      var li = crear('li', { 'class': 'ordenable-item' });
      var nivel = d.nivel || 0;
      var pintar = function () { li.style.marginLeft = (nivel * 28) + 'px'; li.dataset.nivel = nivel; };
      var titulo = crear('input', { 'class': 'control', placeholder: 'Texto a mostrar (opcional)' });
      titulo.value = d.titulo || '';
      var destino, control = null;
      if (d.tipo === 'enlace') {
        control = crear('input', { 'class': 'control', placeholder: 'https://… o ruta interna' });
        control.value = d.url || '';
        destino = campo('Dirección', control);
      } else if (d.tipo !== 'inicio') {
        control = selectDe(opc[d.tipo], d.referencia || undefined);
        destino = campo(nombres[d.tipo], control);
      }
      var nueva = crear('input', { type: 'checkbox' });
      nueva.checked = !!d.nueva;
      var cabeza = crear('div', { 'class': 'ordenable-cabeza' }, [crear('span', { 'class': 'asa', texto: '⠿', title: 'Arrastrar' }), crear('strong', { texto: nombres[d.tipo] })]);
      var menos = crear('button', { type: 'button', 'class': 'btn-icono', texto: '←', title: 'Subir de nivel' });
      var mas = crear('button', { type: 'button', 'class': 'btn-icono', texto: '→', title: 'Convertir en submenú' });
      menos.addEventListener('click', function () { nivel = Math.max(0, nivel - 1); pintar(); });
      mas.addEventListener('click', function () { nivel = Math.min(2, nivel + 1); pintar(); });
      var acciones = botonesOrden(li);
      acciones.insertBefore(mas, acciones.firstChild);
      acciones.insertBefore(menos, mas);
      cabeza.appendChild(acciones);
      var cuerpo = crear('div', { 'class': 'ordenable-cuerpo' }, [campo('Texto', titulo)]);
      if (destino) cuerpo.appendChild(destino);
      cuerpo.appendChild(crear('label', { 'class': 'casilla' }, [nueva, document.createTextNode(' Abrir en pestaña nueva')]));
      li.appendChild(cabeza);
      li.appendChild(cuerpo);
      li.leer = function () {
        return { tipo: d.tipo, titulo: titulo.value, nivel: nivel, nueva: nueva.checked,
          url: d.tipo === 'enlace' ? control.value : '', referencia: control && d.tipo !== 'enlace' ? Number(control.value) : 0 };
      };
      pintar();
      arrastrable(li);
      return li;
    };
    JSON.parse(formMenu.dataset.elementos).forEach(function (d) { listaMenu.appendChild(elemento(d)); });
    recibir(listaMenu, function (el) { return el.parentNode === listaMenu; });
    $('[data-agregar]', formMenu).addEventListener('click', function () {
      var tipo = $('[data-nuevo-tipo]', formMenu).value;
      if (opc[tipo] && !opc[tipo].length) { window.UI.aviso('Todavía no hay elementos de ese tipo', 'alerta'); return; }
      listaMenu.appendChild(elemento({ tipo: tipo }));
    });
    formMenu.addEventListener('submit', function () {
      formMenu.elements.elementos.value = JSON.stringify($$(':scope > li', listaMenu).map(function (li) { return li.leer(); }));
    });
  }

  /* ---------- Diseño de bloques ---------- */
  var formDiseno = $('[data-diseno]');
  if (formDiseno) {
    var op = JSON.parse(formDiseno.dataset.opciones);
    var zonas = {};
    /* Para distinguir varios grupos sin tener que abrirlos */
    var resumen = function (tipo, c) {
      if (tipo !== 'grupo') return '';
      var nombre = function (lista, id) { var x = lista.filter(function (o) { return String(o.id) === String(id); })[0]; return x ? x.nombre.replace(/^(— )+/, '') : ''; };
      return ' · ' + (nombre(op.categorias, c.categoria || 0) || 'Todas') + ' · ' + (nombre(op.estilos, c.estilo || 'mosaico'));
    };
    var bloque =function (d) {
      var c = d.config || {};
      var li = crear('li', { 'class': 'ordenable-item' });
      var titulo = crear('input', { 'class': 'control' });
      titulo.value = d.titulo || '';
      var cuerpo = crear('div', { 'class': 'ordenable-cuerpo', hidden: '' }, [campo('Título (opcional)', titulo)]);
      var leer = {};
      var numero = function (nombre, texto, defecto) {
        var i = crear('input', { 'class': 'control', type: 'number', min: '1', max: '30' });
        i.value = c[nombre] || defecto;
        cuerpo.appendChild(campo(texto, i));
        leer[nombre] = function () { return Number(i.value); };
      };
      var lista = function (nombre, texto, opciones) {
        var s = selectDe(opciones, c[nombre]);
        cuerpo.appendChild(campo(texto, s));
        leer[nombre] = function () { return s.value; };
      };
      var texto = function (nombre, etiqueta, filas) {
        var t = crear('textarea', { 'class': 'control', rows: filas });
        t.value = c[nombre] || '';
        cuerpo.appendChild(campo(etiqueta, t));
        leer[nombre] = function () { return t.value; };
      };
      if (d.tipo === 'grupo') {
        lista('categoria', 'Categoría', op.categorias);
        lista('estilo', 'Tipo de grupo', op.estilos);
        lista('efecto', 'Efecto al pasar el mouse', op.efectos);
        numero('cantidad', 'Cuántas noticias (vacío = según el tipo)', '');
      }
      if (d.tipo === 'menu') lista('menu', 'Menú', op.menus);
      if (d.tipo === 'ultimas' || d.tipo === 'mas_leidas') { numero('cantidad', 'Cuántas', 5); lista('categoria', 'Categoría', op.categorias); }
      if (d.tipo === 'suscripcion') { lista('lista', 'Para qué', op.listas); texto('texto', 'Texto de invitación', 2); }
      if (d.tipo === 'html') texto('html', 'Texto o código HTML', 5);
      if (d.tipo === 'publicidad') {
        numero('cantidad', 'Banners visibles a la vez', 1);
        var casillas = op.banners.map(function (b) {
          var i = crear('input', { type: 'checkbox', value: b.id });
          i.checked = (c.banners || []).indexOf(Number(b.id)) >= 0;
          return crear('label', { 'class': 'casilla' }, [i, document.createTextNode(' ' + b.nombre)]);
        });
        cuerpo.appendChild(crear('p', { 'class': 'nota', texto: 'Banners que rotan aquí (ninguno marcado = todos):' }));
        casillas.forEach(function (x) { cuerpo.appendChild(x); });
        leer.banners = function () { return casillas.filter(function (x) { return x.firstChild.checked; }).map(function (x) { return Number(x.firstChild.value); }); };
      }
      var abrir = crear('button', { type: 'button', 'class': 'btn-icono', texto: '⚙', title: 'Configurar' });
      abrir.addEventListener('click', function () { cuerpo.hidden = !cuerpo.hidden; });
      var acciones = botonesOrden(li);
      acciones.insertBefore(abrir, acciones.firstChild);
      li.appendChild(crear('div', { 'class': 'ordenable-cabeza' }, [crear('span', { 'class': 'asa', texto: '⠿', title: 'Arrastrar' }), crear('strong', { texto: op.tipos[d.tipo] + resumen(d.tipo, c) }), acciones]));
      li.appendChild(cuerpo);
      li.leer = function (zona) {
        var config = {};
        Object.keys(leer).forEach(function (k) { config[k] = leer[k](); });
        return { zona: zona, tipo: d.tipo, titulo: titulo.value, config: config };
      };
      arrastrable(li);
      return li;
    };

    var contenedor = $('[data-zonas]', formDiseno);
    Object.keys(op.zonas).forEach(function (z) {
      var ul = crear('ul', { 'class': 'ordenable' });
      zonas[z] = ul;
      contenedor.appendChild(crear('section', { 'class': 'zona-diseno zona-' + z }, [crear('h3', { texto: op.zonas[z] }), ul]));
      recibir(ul, function () { return true; });
    });
    JSON.parse(formDiseno.dataset.bloques).forEach(function (d) { if (zonas[d.zona]) zonas[d.zona].appendChild(bloque(d)); });

    var paleta = $('[data-paleta]', formDiseno);
    Object.keys(op.tipos).forEach(function (tipo) {
      var ficha = crear('button', { type: 'button', 'class': 'btn btn-blanco btn-s', draggable: 'true', texto: '＋ ' + op.tipos[tipo] });
      var nuevo = function () { return bloque({ tipo: tipo, config: {} }); };
      ficha.addEventListener('dragstart', function (e) { e.dataTransfer.setData('text/plain', ''); arrastrado = { nuevo: nuevo }; });
      ficha.addEventListener('dragend', function () { if (arrastrado && arrastrado.classList) { arrastrado.draggable = false; arrastrado.classList.remove('arrastrando'); } arrastrado = null; });
      /* Sin arrastre (celular): un toque lo agrega a la columna lateral */
      ficha.addEventListener('click', function () {
        var li = nuevo();
        var destino = tipo === 'grupo' ? 'contenido_superior' : 'lateral';
        zonas[destino].appendChild(li);
        li.scrollIntoView({ block: 'center' });
        window.UI.aviso('Bloque agregado a «' + op.zonas[destino] + '»', 'info');
      });
      paleta.appendChild(ficha);
    });
    formDiseno.addEventListener('submit', function () {
      var todos = [];
      Object.keys(zonas).forEach(function (z) { $$(':scope > li', zonas[z]).forEach(function (li) { todos.push(li.leer(z)); }); });
      formDiseno.elements.bloques.value = JSON.stringify(todos);
    });
  }
})();
