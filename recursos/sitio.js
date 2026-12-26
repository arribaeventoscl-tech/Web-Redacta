/* Rotación de publicidad y conteo de vistas, clics y lecturas. */
(function () {
  'use strict';
  var yo = document.currentScript;
  var destino = yo.dataset.contar;

  function enviar(datos) {
    var cuerpo = new URLSearchParams(datos);
    if (!navigator.sendBeacon || !navigator.sendBeacon(destino, cuerpo)) {
      fetch(destino, { method: 'POST', body: cuerpo, keepalive: true });
    }
  }

  /* De los banners de cada espacio se muestran los que correspondan, al azar */
  var vistos = [];
  document.querySelectorAll('.rotador').forEach(function (espacio) {
    var banners = Array.prototype.slice.call(espacio.querySelectorAll('.banner'));
    for (var i = banners.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = banners[i]; banners[i] = banners[j]; banners[j] = t;
    }
    var cantidad = Number(espacio.dataset.cantidad) || 1;
    banners.forEach(function (b, n) {
      b.hidden = n >= cantidad;
      espacio.appendChild(b);
      if (!b.hidden) vistos.push(b.dataset.banner);
    });
  });

  var datos = {};
  if (Number(yo.dataset.publicacion)) datos.p = yo.dataset.publicacion;
  if (vistos.length) datos.v = vistos.join(',');
  if (datos.p || datos.v) enviar(datos);

  /* Los banners de imagen cuentan el clic en el servidor; los HTML, aquí */
  document.addEventListener('click', function (e) {
    var banner = e.target.closest('.banner[data-tipo="html"]');
    if (banner && e.target.closest('a')) enviar({ c: banner.dataset.banner });
  });
})();
