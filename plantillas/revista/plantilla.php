<?php /* Plantilla Revista: en la portada la columna lateral pasa bajo las noticias. */ ?>
<header class="cabecera">
  <div class="contenedor fila-cabecera">
    <a class="marca" href="<?= e(url()) ?>"><?= $logoHtml ?></a>
    <?= Bloques::zona('junto_logo') ?>
    <?= Bloques::zona('cabecera') ?>
  </div>
</header>
<div class="contenedor columnas<?= $zonaLateral && !$pagina['portada'] ? '' : ' sola' ?>">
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
