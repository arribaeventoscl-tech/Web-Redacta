# Web Redacta

Manejador de contenido para sitios web, en PHP y MySQL. Se instala en la raíz de un dominio, en un subdominio o en cualquier carpeta.

## Requisitos

PHP 8.1 o superior con `pdo_mysql`, `mbstring`, `dom`, `fileinfo` y `gd` (recomendadas `zip`, `openssl`, `exif`), y MySQL 5.7+ o MariaDB 10.3+. Apache o LiteSpeed (`.htaccess`), IIS (`web.config`) o Nginx (`nginx.conf.ejemplo`).

## Instalar

1. Sube los archivos a la carpeta del sitio. `config/`, `almacen/` y `medios/` deben permitir escritura.
2. Abre la dirección del sitio: aparece el asistente.
3. Abre por FTP `almacen/codigo_instalacion.php` y copia el código (demuestra que el hosting es tuyo).
4. Completa la base de datos, tu cuenta, la **dirección secreta del panel** y la plantilla.
5. **Anota la clave de recuperación**: se muestra una sola vez.

Si la base de datos ya tiene una instalación con el mismo prefijo, marca «Reemplazar».

## Panel de administración

Se entra por `https://tu-sitio/<dirección-secreta>`. No hay enlaces hacia él desde el sitio.

| Sección | Para qué |
|---|---|
| Publicaciones | Noticias y páginas: borrador, publicada o programada. «＋ Imagen / video» inserta donde está el cursor |
| Categorías | Categorías y subcategorías |
| Medios | Biblioteca de imágenes, videos y documentos |
| Menús | Elementos de categoría, página, noticia, enlace o portada; hasta 3 niveles |
| Diseño | Plantilla, colores, logo y bloques arrastrables por zona |
| Publicidad | Clientes, banners, vistas, clics y exportación |
| Suscriptores | Inscritos y listas («para qué») |
| Boletines | Redacción, prueba y envío por lotes |
| Usuarios | Administradores (todo) y publicadores (noticias y medios propios) |
| Ajustes | Sitio, imágenes, correo, seguridad y respaldo |

Para poner publicidad dentro de una noticia usa el botón «Publicidad» del editor.

### Grupos de noticias y logo (Diseño)

- **Grupo de noticias:** bloque que muestra una categoría como Portada (1 grande y 3 al costado), Mosaico, Tres columnas, Dos grandes, Destacada con lista o Carrusel, con efecto a elección. Un grupo no repite las noticias de los anteriores y, si hay grupos en la portada, reemplazan al listado automático.
- **Publicidad:** la zona «Junto al logo» recibe el banner de la cabecera; entre los grupos se pueden intercalar bloques de publicidad.
- **Logo:** puede ser un SVG, con un alto distinto para computador y celular.

## Correo

Recién instalado, el modo es **«No enviar»**: los correos quedan en `almacen/correos/`. Configura SMTP en Ajustes → Correo. Para que los boletines salgan solos, crea en el hosting la tarea programada que se muestra en la sección Boletines.

## Imágenes y videos

Las imágenes se reducen al ancho configurado (1200 px), se crean versiones de 400 y 800 px, se quitan los metadatos y no se guarda el original. Los videos no se convierten: solo MP4 o WebM hasta el peso máximo, o enlaces de YouTube y Vimeo. El hosting impone además su propio límite (`upload_max_filesize`).

## Rescate

`https://tu-sitio/rescate` funciona sin base de datos. Permite corregir la conexión, recuperar el administrador, descargar un respaldo, reparar archivos comparándolos con el ZIP oficial y volver al estado de instalación.

Si perdiste la clave de recuperación, crea por FTP `almacen/rescate_clave.php` con:

```php
<?php return 'una-clave-larga-de-12-o-mas';
```

Entra con esa clave y borra el archivo.

Si el atacante también modificó `rescate.php`, vuelve a subir los archivos por FTP o con un nuevo despliegue. Tras un hackeo cambia además las contraseñas del hosting, del FTP y de la base de datos.

## Crear o modificar una plantilla

Copia una carpeta de `plantillas/`, cambia el nombre en `plantilla.json`, ajusta `estilos.css` (colores y letras en `:root`) y, si quieres otra estructura, `plantilla.php`. Aparece sola en Diseño. Las zonas son las mismas en todas, así que cambiar de plantilla conserva los bloques.

## Desarrollo

```
php -S localhost:8765 pruebas/enrutador.php    # sitio en http://localhost:8765/web-redacta/
php pruebas/unitarias.php
```

La carpeta `pruebas/` no se publica.

## Librerías incluidas

[Jodit](https://github.com/xdan/jodit) 4.22 (editor, licencia MIT) en `recursos/jodit/` y [PHPMailer](https://github.com/PHPMailer/PHPMailer) 7.5 (correo, LGPL 2.1) en `app/librerias/PHPMailer/`.
