/* Gráficos SVG propios.
   <div class="grafico" data-grafico="lineas|barras|dona"
        data-etiquetas='["Ene","Feb"]'
        data-series='[{"nombre":"Ventas","color":"#007aff","valores":[10,20]}]'></div> */
(function () {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var formato = new Intl.NumberFormat('es-CL');

  function crear(tipo, atributos, padre) {
    var el = document.createElementNS(NS, tipo);
    Object.keys(atributos || {}).forEach(function (k) { el.setAttribute(k, atributos[k]); });
    if (padre) padre.appendChild(el);
    return el;
  }
  function texto(padre, x, y, contenido, ancla) {
    var t = crear('text', { x: x, y: y, 'text-anchor': ancla || 'middle' }, padre);
    t.textContent = contenido;
    return t;
  }
  function globo(caja, el, contenido) {
    var g = caja.querySelector('.globo');
    el.addEventListener('pointerenter', function () {
      var r = el.getBoundingClientRect(), c = caja.getBoundingClientRect();
      g.textContent = contenido;
      g.style.left = (r.left - c.left + r.width / 2) + 'px';
      g.style.top = (r.top - c.top) + 'px';
      g.hidden = false;
    });
    el.addEventListener('pointerleave', function () { g.hidden = true; });
  }

  function cartesiano(caja, tipo, etiquetas, series) {
    var ancho = caja.clientWidth, alto = 260, izq = 42, der = 12, arr = 12, aba = 28;
    var svg = crear('svg', { viewBox: '0 0 ' + ancho + ' ' + alto, height: alto, role: 'img' }, caja);
    var mayor = Math.max.apply(null, series.reduce(function (a, s) { return a.concat(s.valores); }, [1]));
    var paso = Math.pow(10, Math.floor(Math.log10(mayor)));
    var tope = Math.ceil(mayor / paso) * paso;
    var h = alto - arr - aba, w = ancho - izq - der;
    var y = function (v) { return arr + h - (v / tope) * h; };
    for (var i = 0; i <= 4; i++) {
      var v = tope * i / 4;
      crear('line', { x1: izq, x2: ancho - der, y1: y(v), y2: y(v), 'class': 'eje' }, svg);
      texto(svg, izq - 8, y(v) + 4, formato.format(v), 'end');
    }
    var banda = w / etiquetas.length;
    var x = function (i) { return izq + banda * i + banda / 2; };
    var salto = Math.ceil(36 / banda);
    etiquetas.forEach(function (e, i) { if (i % salto === 0) texto(svg, x(i), alto - 8, e); });

    var defs = crear('defs', {}, svg);
    series.forEach(function (s, n) {
      if (tipo === 'barras') {
        var grosor = Math.min(26, banda * 0.7 / series.length);
        s.valores.forEach(function (val, i) {
          var barra = crear('rect', {
            x: x(i) - (grosor * series.length) / 2 + grosor * n + 1,
            y: y(val), width: Math.max(1, grosor - 2), height: Math.max(0, arr + h - y(val)),
            rx: Math.min(6, grosor / 2), fill: s.color
          }, svg);
          globo(caja, barra, etiquetas[i] + ' · ' + s.nombre + ': ' + formato.format(val));
        });
        return;
      }
      var puntos = s.valores.map(function (val, i) { return [x(i), y(val)]; });
      var d = puntos.map(function (p, i) {
        if (!i) return 'M' + p[0] + ' ' + p[1];
        var a = puntos[i - 1], medio = (a[0] + p[0]) / 2;
        return 'C' + medio + ' ' + a[1] + ' ' + medio + ' ' + p[1] + ' ' + p[0] + ' ' + p[1];
      }).join('');
      var id = 'deg-' + Math.random().toString(36).slice(2);
      var deg = crear('linearGradient', { id: id, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
      crear('stop', { offset: 0, 'stop-color': s.color, 'stop-opacity': 0.35 }, deg);
      crear('stop', { offset: 1, 'stop-color': s.color, 'stop-opacity': 0 }, deg);
      crear('path', { d: d + 'L' + x(puntos.length - 1) + ' ' + (arr + h) + 'L' + x(0) + ' ' + (arr + h) + 'Z', fill: 'url(#' + id + ')' }, svg);
      crear('path', { d: d, fill: 'none', stroke: s.color, 'stroke-width': 3, 'stroke-linecap': 'round' }, svg);
      puntos.forEach(function (p, i) {
        var c = crear('circle', { cx: p[0], cy: p[1], r: 4.5, fill: '#fff', stroke: s.color, 'stroke-width': 3 }, svg);
        globo(caja, c, etiquetas[i] + ' · ' + s.nombre + ': ' + formato.format(s.valores[i]));
      });
    });
  }

  /* En la dona: etiquetas = porciones; series[0] = { valores, colores } */
  function dona(caja, etiquetas, serie) {
    var svg = crear('svg', { viewBox: '0 0 220 220', height: 230, role: 'img' }, caja);
    var total = serie.valores.reduce(function (a, b) { return a + b; }, 0) || 1;
    var radio = 82, largo = 2 * Math.PI * radio, acumulado = 0;
    serie.valores.forEach(function (v, i) {
      var tramo = (v / total) * largo;
      var arco = crear('circle', {
        cx: 110, cy: 110, r: radio, fill: 'none', stroke: serie.colores[i], 'stroke-width': 30,
        'stroke-dasharray': Math.max(0, tramo - 3) + ' ' + (largo - tramo + 3),
        'stroke-dashoffset': -acumulado, transform: 'rotate(-90 110 110)'
      }, svg);
      acumulado += tramo;
      globo(caja, arco, etiquetas[i] + ': ' + formato.format(v) + ' (' + Math.round(v / total * 100) + '%)');
    });
    texto(svg, 110, 110, formato.format(total)).setAttribute('style', 'font-size:30px;font-weight:800;fill:#0b0b0f');
    texto(svg, 110, 132, serie.nombre || 'Total');
  }

  function dibujar() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-grafico]'), function (caja) {
      if (!caja.clientWidth) return;
      var etiquetas = JSON.parse(caja.dataset.etiquetas), series = JSON.parse(caja.dataset.series);
      caja.innerHTML = '<div class="globo" hidden></div>';
      if (caja.dataset.grafico === 'dona') dona(caja, etiquetas, series[0]);
      else cartesiano(caja, caja.dataset.grafico, etiquetas, series);
    });
  }

  var espera;
  window.addEventListener('resize', function () { clearTimeout(espera); espera = setTimeout(dibujar, 150); });
  dibujar();
})();
