<?php /* Plantilla Institucional. */ ?>
<header class="cabecera">
  <div class="contenedor fila-cabecera">
    <a class="marca" href="<?= e(url()) ?>"><?= $logoHtml ?></a>
    <?= Bloques::zona('junto_logo') ?>
    <?= Bloques::zona('cabecera') ?>
  </div>
</header>
<?php if ($pagina['portada']): ?>
<div class="bienvenida"><div class="contenedor">
  <h1><?= e(Ajustes::obtener('nombre_sitio')) ?></h1>
  <?php if ($lema): ?><p><?= e($lema) ?></p><?php endif; ?>
</div></div>
<?php endif; ?>
<div class="contenedor columnas<?= $zonaLateral ? '' : ' sola' ?>">
  <main id="principal">
    <?= $zonaArriba ?><?= Bloques::zona('contenido_superior') ?>
    <?= $pagina['contenido'] ?>
    <?= Bloques::zona('contenido_inferior') ?>
  </main>
  <?php if ($zonaLateral): ?><aside class="lateral"><?= $zonaLateral ?></aside><?php endif; ?>
</div>
<footer class="pie">
  <div class="contenedor">
    <?= Bloques::zona('pie') ?>
    <?php if ($redes): ?><p class="redes"><?= $redes ?></p><?php endif; ?>
    <p class="nota"><?= e($textoPie) ?></p>
  </div>
</footer>
