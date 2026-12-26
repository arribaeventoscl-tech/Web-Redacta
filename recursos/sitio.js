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

  /* Grupos de noticias: aparecen al llegar a ellos */
  if ('IntersectionObserver' in window) {
    var observador = new IntersectionObserver(function (entradas) {
      entradas.forEach(function (en) {
        if (!en.isIntersecting) return;
        en.target.classList.remove('oculto');
        en.target.classList.add('visible');
        observador.unobserve(en.target);
      });
    }, { rootMargin: '0px 0px -40px 0px' });
    document.querySelectorAll('.grupo').forEach(function (g) {
      if (g.getBoundingClientRect().top > window.innerHeight) { g.classList.add('oculto'); observador.observe(g); }
    });
  }
  document.addEventListener('click', function (e) {
    var flecha = e.target.closest('.grupo .flecha');
    if (!flecha) return;
    var tira = flecha.parentNode.querySelector('.grupo-items');
    tira.scrollBy({ left: (flecha.classList.contains('anterior') ? -1 : 1) * tira.clientWidth * 0.8 });
  });

  /* Los banners de imagen cuentan el clic en el servidor; los HTML, aquí */
  document.addEventListener('click', function (e) {
    var banner = e.target.closest('.banner[data-tipo="html"]');
    if (banner && e.target.closest('a')) enviar({ c: banner.dataset.banner });
  });
})();
