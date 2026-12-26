/* Sprite de iconos propio (24x24, trazo redondeado).
   Uso: <svg class="icono" aria-hidden="true"><use href="#i-nombre"></use></svg> */
(function () {
  var iconos = {
    inicio: '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9a1 1 0 0 0 1 1H10v-5h4v5h3.5a1 1 0 0 0 1-1v-9"/>',
    ventas: '<path d="M5 8h14l-1 11.2a2 2 0 0 1-2 1.8H8a2 2 0 0 1-2-1.8z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/>',
    caja: '<path d="M12 3 4 7v10l8 4 8-4V7z"/><path d="m4 7 8 4 8-4M12 11v10M8 5l8 4"/>',
    personas: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.3a6.500 6.500 0 0 1 3.500 5.700"/>',
    usuario: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    usuarioMas: '<circle cx="10" cy="8" r="4"/><path d="M2.5 21a7.5 7.5 0 0 1 13-5M19 14v6M16 17h6"/>',
    ajustes: '<path d="M4 6h10M18 6h2M4 12h2M10 12h10M4 18h8M16 18h4"/><circle cx="16" cy="6" r="2"/><circle cx="8" cy="12" r="2"/><circle cx="14" cy="18" r="2"/>',
    campana: '<path d="M6 16V11a6 6 0 0 1 12 0v5l1.500 2h-15z"/><path d="M10 21h4"/>',
    menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
    lateral: '<rect x="3" y="4" width="18" height="16" rx="4"/><path d="M9.5 4v16"/>',
    buscar: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.500 4.500"/>',
    mas: '<path d="M12 5v14M5 12h14"/>',
    editar: '<path d="M4 20h4L19 9a2.800 2.800 0 0 0-4-4L4 16z"/><path d="m13.500 6.500 4 4"/>',
    borrar: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>',
    ojo: '<path d="M2 12s3.500-7 10-7 10 7 10 7-3.500 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    descargar: '<path d="M12 4v11M7.500 11 12 15.500 16.500 11M5 20h14"/>',
    subir: '<path d="M7 18a4.500 4.500 0 0 1-.5-9 6 6 0 0 1 11.500 1.500A3.800 3.800 0 0 1 17 18"/><path d="M12 20v-8M9 14.500l3-3 3 3"/>',
    refrescar: '<path d="M20 11a8 8 0 0 0-14.500-3.500L4 9M4 4v5h5M4 13a8 8 0 0 0 14.500 3.500L20 15M20 20v-5h-5"/>',
    correo: '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 8 8 5.500L20 8"/>',
    candado: '<rect x="5" y="11" width="14" height="10" rx="3"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    telefono: '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A15 15 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
    mapa: '<path d="M12 21s-7-6-7-11.500a7 7 0 0 1 14 0C19 15 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
    check: '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
    x: '<path d="M6 6l12 12M18 6 6 18"/>',
    alerta: '<path d="M12 4 2.500 20h19z"/><path d="M12 10v4M12 17.200v.1"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.800v.1"/>',
    pregunta: '<circle cx="12" cy="12" r="9"/><path d="M9.500 9.500a2.500 2.500 0 1 1 3.500 2.300c-.7.300-1 .9-1 1.700M12 17v.1"/>',
    salir: '<path d="M14 4H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h7M10 12h11M17.500 8.500 21 12l-3.500 3.500"/>',
    grafico: '<path d="M4 4v16h16M8 16v-4M12.500 16V8M17 16v-6"/>',
    dinero: '<circle cx="12" cy="12" r="9"/><path d="M14.800 9.200c-.5-.9-1.500-1.400-2.800-1.400-1.600 0-2.700.8-2.700 2.100 0 3 5.700 1.400 5.700 4.300 0 1.300-1.200 2.100-3 2.100-1.400 0-2.500-.6-3-1.600M12 6v12"/>',
    carrito: '<path d="M3 4h2.500l2 11h10l2-8H6.500"/><circle cx="9" cy="19.500" r="1.300"/><circle cx="17" cy="19.500" r="1.300"/>',
    componentes: '<rect x="3.500" y="3.500" width="7" height="7" rx="2"/><rect x="13.500" y="3.500" width="7" height="7" rx="2"/><rect x="3.500" y="13.500" width="7" height="7" rx="2"/><circle cx="17" cy="17" r="3.500"/>',
    guardar: '<path d="M5 4h11l4 4v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z"/><path d="M8 4v5h7V4M8 20v-6h8v6"/>',
    escudo: '<path d="M12 3 4.500 6v6c0 4.500 3.200 7.500 7.500 9 4.300-1.500 7.500-4.500 7.500-9V6z"/><path d="m9 12 2 2 4-4"/>',
    volver: '<path d="M19 12H5M11 6l-6 6 6 6"/>',
    camion: '<path d="M2.5 6h11v10h-11zM13.500 10h4.500l3.500 3.500V16h-8"/><circle cx="7" cy="17.500" r="1.800"/><circle cx="17" cy="17.500" r="1.800"/>',
    imprimir: '<path d="M7 8V3h10v5M7 17H4v-7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v7h-3"/><path d="M7 14h10v7H7z"/>',
    bandera: '<path d="M5 21V4M5 5h12l-2.500 4L17 13H5"/>',
    reloj:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.500 2"/>'
  };
  var simbolos = Object.keys(iconos).map(function (nombre) {
    return '<symbol id="i-' + nombre + '" viewBox="0 0 24 24">' + iconos[nombre] + '</symbol>';
  }).join('');
  document.body.insertAdjacentHTML('afterbegin',
    '<svg xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true">' + simbolos + '</svg>');
})();
