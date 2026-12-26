/* Tablas: buscar, filtrar, ordenar, paginar, seleccionar y exportar.
   <section data-tabla data-por-pagina="8">
     <input data-buscar> <select data-filtro="estado"> ... <tr data-estado="Activo">
   Para datasets grandes, pagina y filtra en el servidor. */
(function () {
  'use strict';
  var $ = function (s, c) { return c.querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call(c.querySelectorAll(s)); };
  var limpiar = function (t) { return String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); };

  $$('[data-tabla]', document).forEach(function (raiz) {
    var tabla = $('table', raiz);
    var cuerpo = tabla.tBodies[0];
    var porPagina = Number(raiz.dataset.porPagina) || 8;
    var pagina = 1;
    var segmento = {};
    var filas = $$('tr', cuerpo);
    var visibles = [];

    function coincide(fila) {
      var buscar = $('[data-buscar]', raiz);
      if (buscar && buscar.value && limpiar(fila.textContent).indexOf(limpiar(buscar.value)) < 0) return false;
      var ok = $$('[data-filtro]', raiz).every(function (s) { return !s.value || fila.dataset[s.dataset.filtro] === s.value; });
      ok = ok && Object.keys(segmento).every(function (k) { return !segmento[k] || fila.dataset[k] === segmento[k]; });
      ok = ok && $$('[data-desde]', raiz).every(function (i) { return !i.value || fila.dataset[i.dataset.desde] >= i.value; });
      return ok && $$('[data-hasta]', raiz).every(function (i) { return !i.value || fila.dataset[i.dataset.hasta] <= i.value; });
    }

    function pintar() {
      visibles = filas.filter(coincide);
      var paginas = Math.max(1, Math.ceil(visibles.length / porPagina));
      pagina = Math.min(pagina, paginas);
      var inicio = (pagina - 1) * porPagina;
      var actuales = visibles.slice(inicio, inicio + porPagina);
      filas.forEach(function (f) { f.hidden = actuales.indexOf(f) < 0; });

      var vacio = $('[data-vacio]', raiz);
      if (vacio) vacio.hidden = visibles.length > 0;
      $('.tabla-contenedor', raiz).hidden = visibles.length === 0;

      var contador = $('[data-contador]', raiz);
      if (contador) contador.textContent = visibles.length
        ? 'Mostrando ' + (inicio + 1) + '–' + (inicio + actuales.length) + ' de ' + visibles.length + ' registros'
        : 'Sin registros';

      /* Totales de las filas filtradas: <td data-total="x"> suma los <td data-suma="x"> */
      $$('[data-total]', raiz).forEach(function (celda) {
        var suma = visibles.reduce(function (total, f) {
          var c = $('[data-suma="' + celda.dataset.total + '"]', f);
          return total + (c ? Number(c.dataset.valor) : 0);
        }, 0);
        celda.textContent = (celda.hasAttribute('data-moneda') ? '$' : '') + suma.toLocaleString('es-CL');
      });

      var nav = $('[data-paginacion]', raiz);
      if (nav) {
        nav.innerHTML = '';
        var boton = function (texto, destino, activo, inactivo, nombre) {
          var b = document.createElement('button');
          b.type = 'button';
          b.textContent = texto;
          b.disabled = inactivo;
          if (activo) { b.className = 'activo'; b.setAttribute('aria-current', 'page'); }
          if (nombre) b.setAttribute('aria-label', nombre);
          b.addEventListener('click', function () { pagina = destino; pintar(); });
          nav.appendChild(b);
        };
        boton('‹', pagina - 1, false, pagina === 1, 'Anterior');
        var desde = Math.max(1, Math.min(pagina - 2, paginas - 4));
        for (var p = desde; p <= Math.min(paginas, desde + 4); p++) boton(p, p, p === pagina, false);
        boton('›', pagina + 1, false, pagina === paginas, 'Siguiente');
      }
      seleccion();
    }

    function marcadas() {
      return filas.filter(function (f) { var c = $('[data-sel]', f); return c && c.checked; });
    }
    function seleccion() {
      var m = marcadas();
      filas.forEach(function (f) { f.classList.toggle('seleccionada', m.indexOf(f) >= 0); });
      var barra = $('[data-barra-seleccion]', raiz);
      if (barra) {
        barra.hidden = !m.length;
        $('[data-cantidad]', barra).textContent = m.length + (m.length === 1 ? ' seleccionado' : ' seleccionados');
      }
      var todo = $('[data-sel-todo]', raiz);
      if (todo) {
        var enPagina = filas.filter(function (f) { return !f.hidden; });
        var n = enPagina.filter(function (f) { return m.indexOf(f) >= 0; }).length;
        todo.checked = n > 0 && n === enPagina.length;
        todo.indeterminate = n > 0 && n < enPagina.length;
      }
    }

    /* Muestra filas "esqueleto" mientras cargan los datos */
    function simularCarga() {
      var cols = tabla.tHead.rows[0].cells.length;
      var falso = document.createElement('tbody');
      for (var i = 0; i < 5; i++) {
        var tr = falso.insertRow();
        for (var j = 0; j < cols; j++) tr.insertCell().innerHTML = '<span class="esqueleto"></span>';
      }
      cuerpo.hidden = true;
      tabla.appendChild(falso);
      setTimeout(function () { falso.remove(); cuerpo.hidden = false; }, 700);
    }

    raiz.addEventListener('input', function (e) {
      if (e.target.matches('[data-buscar], [data-filtro], [data-desde], [data-hasta]')) { pagina = 1; pintar(); }
    });
    raiz.addEventListener('change', function (e) {
      if (e.target.matches('[data-sel-todo]')) {
        filas.forEach(function (f) { var c = $('[data-sel]', f); if (c && !f.hidden) c.checked = e.target.checked; });
      }
      if (e.target.matches('[data-sel], [data-sel-todo]')) seleccion();
    });

    raiz.addEventListener('click', function (e) {
      var el;
      if ((el = e.target.closest('[data-segmento] button'))) {
        var grupo = el.parentElement;
        $$('button', grupo).forEach(function (b) { b.classList.toggle('activo', b === el); });
        segmento[grupo.dataset.segmento] = el.dataset.valor;
        pagina = 1; pintar();
      }
      if ((el = e.target.closest('th[data-orden] button'))) {
        var th = el.parentElement;
        var col = th.cellIndex;
        var tipo = th.dataset.orden;
        var asc = th.getAttribute('aria-sort') !== 'ascending';
        $$('th', tabla).forEach(function (h) { h.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
        var valor = function (f) {
          var c = f.cells[col];
          return c.dataset.valor !== undefined ? c.dataset.valor : c.textContent.trim();
        };
        filas.sort(function (a, b) {
          var x = valor(a), y = valor(b);
          var r = tipo === 'numero' ? Number(x) - Number(y) : x.localeCompare(y, 'es', { numeric: true });
          return asc ? r : -r;
        });
        filas.forEach(function (f) { cuerpo.appendChild(f); });
        pintar();
      }
      if (e.target.closest('[data-limpiar]')) {
        $$('[data-buscar], [data-filtro], [data-desde], [data-hasta]', raiz).forEach(function (c) { c.value = ''; });
        segmento = {};
        $$('[data-segmento]', raiz).forEach(function (g) {
          $$('button', g).forEach(function (b) { b.classList.toggle('activo', !b.dataset.valor); });
        });
        pagina = 1; pintar();
      }
      if (e.target.closest('[data-actualizar]')) { simularCarga(); }
      if (e.target.closest('[data-exportar]')) exportar();
    });

    /* Borrado de varios: se activa tras confirmar el diálogo */
    raiz.addEventListener('confirmado', function (e) {
      if (!e.target.matches('[data-eliminar-seleccion]')) return;
      marcadas().forEach(function (f) { f.remove(); });
      raiz.dispatchEvent(new CustomEvent('tabla:cambio'));
    });
    raiz.addEventListener('tabla:cambio', function () {
      filas = filas.filter(function (f) { return f.isConnected; });
      pintar();
    });

    function exportar() {
      var celda = function (t) {
        t = t.replace(/\s+/g, ' ').trim();
        if (/^[=+\-@]/.test(t)) t = "'" + t; /* evita fórmulas inyectadas en Excel */
        return '"' + t.replace(/"/g, '""') + '"';
      };
      var columnas = $$('th', tabla).map(function (th, i) { return { i: i, t: th.textContent.trim(), no: th.hasAttribute('data-no-exportar') }; })
        .filter(function (c) { return !c.no; });
      var lineas = [columnas.map(function (c) { return celda(c.t); }).join(';')];
      var elegidas = marcadas().length ? marcadas() : visibles;
      elegidas.forEach(function (f) {
        lineas.push(columnas.map(function (c) { return celda(f.cells[c.i].textContent); }).join(';'));
      });
      var enlace = document.createElement('a');
      enlace.href = URL.createObjectURL(new Blob(['\ufeff' + lineas.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
      enlace.download = (raiz.dataset.tabla || 'datos') + '.csv';
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(enlace.href);
      window.UI.aviso('Archivo CSV generado con ' + elegidas.length + ' registros');
    }

    pintar();
  });
})();
