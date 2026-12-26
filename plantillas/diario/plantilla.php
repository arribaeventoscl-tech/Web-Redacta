<?php /* Plantilla Diario. Variables: $pagina, $logoHtml, $lema, $redes, $textoPie, $zonaLateral, $zonaArriba */ ?>
<header class="cabecera">
  <div class="contenedor mancheta">
    <a class="marca" href="<?= e(url()) ?>"><?= $logoHtml ?></a>
    <?php if ($lema): ?><p><?= e($lema) ?></p><?php endif; ?>
  </div>
  <div class="barra"><div class="contenedor"><?= Bloques::zona('cabecera') ?></div></div>
</header>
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
