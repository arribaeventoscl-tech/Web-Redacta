/* Comportamientos generales. Todo se activa con atributos data-*, por lo que
   el HTML generado por el servidor funciona sin modificar este archivo.
   API pública: UI.confirmar(), UI.aviso(), UI.cargando(), UI.ir() */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var icono = function (n, clase) { return '<svg class="icono ' + (clase || '') + '" aria-hidden="true"><use href="#i-' + n + '"></use></svg>'; };

  /* ---------- Carga ---------- */
  var cargador = $('#cargador');
  var barra = document.createElement('div');
  barra.className = 'barra-progreso';
  document.body.appendChild(barra);

  function cargando(activo, texto) {
    if (!cargador) return;
    cargador.style.animation = activo ? 'none' : '';
    if (texto) $('span', cargador).textContent = texto;
    cargador.classList.toggle('oculto', !activo);
  }
  setTimeout(function () { cargando(false); }, 350);
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) { cargando(false); barra.classList.remove('activa'); }
  });

  function ir(url) {
    barra.classList.add('activa');
    window.location.href = url;
  }

  /* ---------- Avisos (toast) ---------- */
  var zona = document.createElement('div');
  zona.className = 'avisos';
  zona.setAttribute('aria-live', 'polite');
  document.body.appendChild(zona);

  var tipos = { exito: ['check', '#1f9d45'], error: ['x', '#ff3b30'], alerta: ['alerta', '#e07b00'], info: ['info', '#007aff'] };

  function aviso(mensaje, tipo) {
    var t = tipos[tipo] || tipos.exito;
    var el = document.createElement('div');
    el.className = 'aviso';
    el.innerHTML = '<span class="ficha" style="--c:' + t[1] + '">' + icono(t[0]) + '</span><span></span>';
    el.lastChild.textContent = mensaje;
    zona.appendChild(el);
    setTimeout(function () {
      el.classList.add('saliendo');
      setTimeout(function () { el.remove(); }, 300);
    }, 3800);
  }
  /* Guarda un aviso para mostrarlo en la página siguiente */
  function avisoDespues(mensaje, tipo) {
    try { sessionStorage.setItem('aviso', JSON.stringify([mensaje, tipo])); } catch (e) { /* sin almacenamiento */ }
  }
  try {
    var pendiente = JSON.parse(sessionStorage.getItem('aviso'));
    if (pendiente) { sessionStorage.removeItem('aviso'); setTimeout(function () { aviso(pendiente[0], pendiente[1]); }, 450); }
  } catch (e) { /* sin almacenamiento */ }

  /* ---------- Confirmaciones ---------- */
  var modos = {
    borrar: { titulo: '¿Eliminar registro?', mensaje: 'Esta acción no se puede deshacer.', boton: 'Sí, eliminar', icono: 'borrar', color: '#ff3b30', clase: 'btn-rojo' },
    guardar: { titulo: '¿Guardar cambios?', mensaje: 'Se actualizará la información registrada.', boton: 'Sí, guardar', icono: 'guardar', color: '#007aff', clase: '' },
    estado: { titulo: '¿Cambiar estado?', mensaje: 'El registro quedará con un estado distinto.', boton: 'Sí, cambiar', icono: 'pregunta', color: '#e07b00', clase: 'btn-naranja' },
    salir: { titulo: '¿Cerrar sesión?', mensaje: 'Tendrás que ingresar nuevamente.', boton: 'Cerrar sesión', icono: 'salir', color: '#af52de', clase: 'btn-morado' },
    descartar: { titulo: '¿Salir sin guardar?', mensaje: 'Los cambios que hiciste se perderán.', boton: 'Salir sin guardar', icono: 'alerta', color: '#e07b00', clase: 'btn-naranja' }
  };

  var dialogo = document.createElement('dialog');
  dialogo.className = 'dialogo dialogo-confirmar';
  dialogo.innerHTML = '<div class="dialogo-icono"></div><h2></h2><p></p><div class="dialogo-botones">' +
    '<button type="button" class="btn btn-blanco" data-r="no">Cancelar</button><button type="button" class="btn" data-r="si"></button></div>';
  document.body.appendChild(dialogo);
  var responder = null;

  function confirmar(tipo, opciones) {
    var m = Object.assign({}, modos[tipo] || modos.guardar, opciones || {});
    var circulo = $('.dialogo-icono', dialogo);
    circulo.style.setProperty('--c', m.color);
    circulo.innerHTML = icono(m.icono);
    $('h2', dialogo).textContent = m.titulo;
    $('p', dialogo).textContent = m.mensaje;
    var si = $('[data-r="si"]', dialogo);
    si.textContent = m.boton;
    si.className = 'btn ' + m.clase;
    dialogo.returnValue = '';
    dialogo.showModal();
    $('[data-r="no"]', dialogo).focus();
    return new Promise(function (resolver) { responder = resolver; });
  }
  dialogo.addEventListener('click', function (e) {
    var b = e.target.closest('[data-r]');
    if (b) dialogo.close(b.dataset.r);
  });
  dialogo.addEventListener('close', function () {
    if (responder) { responder(dialogo.returnValue === 'si'); responder = null; }
  });

  function opcionesDe(el) {
    var o = {};
    if (el.dataset.titulo) o.titulo = el.dataset.titulo;
    if (el.dataset.mensaje) o.mensaje = el.dataset.mensaje;
    return o;
  }

  /* Botones y enlaces con data-confirmar="borrar|guardar|estado|salir" */
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirmar]');
    if (!el || el.matches('input, form')) return;
    if (el.dataset.confirmado) { delete el.dataset.confirmado; return; }
    e.preventDefault();
    confirmar(el.dataset.confirmar, opcionesDe(el)).then(function (ok) {
      if (!ok) return;
      /* El backend puede escuchar "confirmado" y llamar preventDefault() para tomar el control */
      var seguir = el.dispatchEvent(new CustomEvent('confirmado', { bubbles: true, cancelable: true }));
      if (!seguir) return;
      if (el.tagName === 'A' && el.getAttribute('href') && el.getAttribute('href') !== '#') {
        if (el.dataset.exito) avisoDespues(el.dataset.exito);
        ir(el.href);
        return;
      }
      if (el.hasAttribute('data-eliminar-fila')) {
        var fila = el.closest('tr, li');
        var tabla = el.closest('[data-tabla]');
        fila.remove();
        if (tabla) tabla.dispatchEvent(new CustomEvent('tabla:cambio'));
      } else if (el.type === 'submit' && el.form) {
        el.dataset.confirmado = '1';
        el.form.requestSubmit(el);
        return;
      }
      if (el.dataset.exito) aviso(el.dataset.exito);
    });
  });

  /* Interruptores: se revierte si el usuario cancela */
  document.addEventListener('change', function (e) {
    var el = e.target;
    if (!el.matches('input[data-confirmar]')) return;
    var nuevo = el.checked;
    el.checked = !nuevo;
    confirmar(el.dataset.confirmar, opcionesDe(el)).then(function (ok) {
      if (!ok) return;
      el.checked = nuevo;
      el.dispatchEvent(new CustomEvent('confirmado', { bubbles: true }));
      aviso(el.dataset.exito || (nuevo ? 'Activado correctamente' : 'Desactivado correctamente'));
    });
  });

  /* ---------- Navegación y menús ---------- */
  var cuerpo = document.body;
  try { if (localStorage.getItem('lateral') === 'mini') cuerpo.classList.add('lateral-mini'); } catch (e) { /* */ }

  function cerrarDesplegables(excepto) {
    $$('.desplegable-menu').forEach(function (m) {
      if (m === excepto) return;
      m.hidden = true;
      var b = $('[data-menu="' + m.id + '"]');
      if (b) b.setAttribute('aria-expanded', 'false');
    });
  }
  function lateral(abrir) {
    cuerpo.classList.toggle('lateral-abierto', abrir);
    var velo = $('.velo');
    if (velo) velo.hidden = !abrir;
  }

  document.addEventListener('click', function (e) {
    var el;
    if ((el = e.target.closest('[data-menu]'))) {
      var menu = document.getElementById(el.dataset.menu);
      cerrarDesplegables(menu);
      menu.hidden = !menu.hidden;
      el.setAttribute('aria-expanded', String(!menu.hidden));
    } else if (!e.target.closest('.desplegable-menu')) {
      cerrarDesplegables();
    }
    if (e.target.closest('[data-abrir-lateral]')) lateral(!cuerpo.classList.contains('lateral-abierto'));
    if (e.target.closest('.velo')) lateral(false);
    if (e.target.closest('[data-contraer]')) {
      cuerpo.classList.toggle('lateral-mini');
      try { localStorage.setItem('lateral', cuerpo.classList.contains('lateral-mini') ? 'mini' : ''); } catch (err) { /* */ }
      setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 300);
    }
    if ((el = e.target.closest('[data-abrir]'))) document.getElementById(el.dataset.abrir).showModal();
    if ((el = e.target.closest('[data-cerrar]'))) el.closest('dialog').close();
    if ((el = e.target.closest('[data-aviso]'))) aviso(el.dataset.aviso, el.dataset.tipo);
    if ((el = e.target.closest('[data-quitar]'))) el.closest('.alerta').remove();
    if ((el = e.target.closest('[data-demo-carga]'))) {
      var boton = el;
      var pantalla = boton.dataset.demoCarga === 'pantalla';
      if (pantalla) cargando(true, 'Procesando…'); else boton.classList.add('cargando');
      setTimeout(function () {
        if (pantalla) cargando(false); else boton.classList.remove('cargando');
        aviso('Proceso completado');
      }, 1800);
    }
    if ((el = e.target.closest('[data-ver-clave]'))) {
      var campo = document.getElementById(el.dataset.verClave);
      var ver = campo.type === 'password';
      campo.type = ver ? 'text' : 'password';
      el.setAttribute('aria-pressed', String(ver));
      el.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
    }
    if ((el = e.target.closest('[data-pestana]'))) {
      var grupo = el.closest('.pestanas');
      $$('[data-pestana]', grupo).forEach(function (b) {
        b.classList.toggle('activo', b === el);
        b.setAttribute('aria-selected', String(b === el));
      });
      $$('[data-panel]', grupo).forEach(function (p) { p.hidden = p.dataset.panel !== el.dataset.pestana; });
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { cerrarDesplegables(); lateral(false); }
  });

  /* ---------- Formularios ---------- */
  var sucio = false;
  var mensajes = function (c) {
    var v = c.validity;
    if (v.valueMissing) return 'Este campo es obligatorio.';
    if (v.typeMismatch) return c.type === 'email' ? 'Escribe un correo válido.' : 'El formato no es válido.';
    if (v.tooShort) return 'Debe tener al menos ' + c.minLength + ' caracteres.';
    if (v.patternMismatch) return c.dataset.formato || 'El formato no es válido.';
    if (v.rangeUnderflow) return 'El valor mínimo es ' + c.min + '.';
    if (v.rangeOverflow) return 'El valor máximo es ' + c.max + '.';
    if (v.stepMismatch) return 'El número no es válido.';
    return c.validationMessage;
  };
  function revisar(c) {
    var caja = c.closest('.campo');
    if (!caja) return c.validity.valid;
    var error = $('.mensaje-error', caja);
    if (c.dataset.igualA) {
      var otro = document.getElementById(c.dataset.igualA);
      c.setCustomValidity(otro && otro.value !== c.value ? 'Las contraseñas no coinciden.' : '');
    }
    var ok = c.validity.valid;
    caja.classList.toggle('invalido', !ok);
    c.setAttribute('aria-invalid', String(!ok));
    if (ok) { if (error) error.remove(); return true; }
    if (!error) {
      error = document.createElement('span');
      error.className = 'mensaje-error';
      caja.appendChild(error);
    }
    error.textContent = mensajes(c);
    return false;
  }

  $$('form[data-validar]').forEach(function (form) {
    form.noValidate = true;
    var autorizado = false;
    form.addEventListener('input', function (e) {
      if (e.target.closest('.invalido')) revisar(e.target);
      if (form.hasAttribute('data-avisar-cambios')) sucio = true;
    });
    form.addEventListener('submit', function (e) {
      var malos = $$('input, select, textarea', form).filter(function (c) { return c.willValidate && !revisar(c); });
      if (malos.length) {
        e.preventDefault();
        malos[0].focus();
        aviso('Revisa los campos marcados en rojo', 'error');
        return;
      }
      if (form.dataset.confirmarEnvio && !autorizado) {
        e.preventDefault();
        var enviador = e.submitter;
        confirmar(form.dataset.confirmarEnvio, opcionesDe(form)).then(function (ok) {
          if (ok) { autorizado = true; form.requestSubmit(enviador || undefined); }
        });
        return;
      }
      autorizado = false;
      sucio = false;
      var boton = e.submitter || $('[type="submit"]', form);
      /* data-demo: simula el proceso. Quítalo para enviar el formulario al servidor. */
      if (form.hasAttribute('data-demo')) {
        e.preventDefault();
        if (boton) boton.classList.add('cargando');
        setTimeout(function () {
          if (boton) boton.classList.remove('cargando');
          var exito = form.dataset.exito || 'Guardado correctamente';
          if (form.dataset.destino) { avisoDespues(exito); ir(form.dataset.destino); return; }
          var ventana = form.closest('dialog');
          if (ventana) { ventana.close(); form.reset(); }
          aviso(exito);
        }, 1200);
      } else if (boton) {
        setTimeout(function () { boton.classList.add('cargando'); }, 0);
      }
    });
    form.addEventListener('reset', function () {
      sucio = false;
      $$('.invalido', form).forEach(function (c) { c.classList.remove('invalido'); });
      $$('.mensaje-error', form).forEach(function (m) { m.remove(); });
    });
  });

  window.addEventListener('beforeunload', function (e) {
    if (sucio) { e.preventDefault(); e.returnValue = ''; }
  });

  /* Barra de progreso al navegar y aviso de cambios sin guardar */
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || a.target === '_blank') return;
    var href = a.getAttribute('href');
    if (href.charAt(0) === '#' || /^(mailto|tel):/.test(href)) return;
    if (sucio) {
      e.preventDefault();
      confirmar('descartar').then(function (ok) { if (ok) { sucio = false; ir(a.href); } });
      return;
    }
    barra.classList.add('activa');
  });

  /* ---------- Carga de imagen con vista previa ---------- */
  $$('[data-subir]').forEach(function (zonaSubir) {
    var entrada = $('input[type="file"]', zonaSubir);
    var vista = $('[data-vista]', zonaSubir);
    ['dragenter', 'dragover'].forEach(function (t) { zonaSubir.addEventListener(t, function () { zonaSubir.classList.add('encima'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zonaSubir.addEventListener(t, function () { zonaSubir.classList.remove('encima'); }); });
    entrada.addEventListener('change', function () {
      var f = entrada.files[0];
      if (!f) return;
      if (!/^image\//.test(f.type) || f.size > 2 * 1024 * 1024) {
        entrada.value = '';
        aviso('Sube una imagen de hasta 2 MB', 'error');
        return;
      }
      var lector = new FileReader();
      lector.onload = function () {
        vista.innerHTML = '';
        var img = document.createElement('img');
        img.src = lector.result;
        img.alt = 'Vista previa de ' + f.name;
        vista.appendChild(img);
      };
      lector.readAsDataURL(f);
    });
  });

  window.UI = { confirmar: confirmar, aviso: aviso, cargando: cargando, ir: ir };
})();
