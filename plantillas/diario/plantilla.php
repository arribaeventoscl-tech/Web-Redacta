<?php /* Plantilla Diario. Variables: $pagina, $logoHtml, $lema, $redes, $textoPie, $zonaLateral, $zonaArriba */ ?>
<header class="cabecera">
  <?php $banner = Bloques::zona('junto_logo'); ?>
  <div class="contenedor mancheta<?= $banner ? ' con-banner' : '' ?>">
    <div class="identidad">
      <a class="marca" href="<?= e(url()) ?>"><?= $logoHtml ?></a>
      <?php if ($lema): ?><p><?= e($lema) ?></p><?php endif; ?>
    </div>
    <?= $banner ?>
  </div>
  <div class="barra"><div class="contenedor"><?= Bloques::zona('cabecera') ?></div></div>
</header>
<?php if ($zonaArriba): ?><div class="contenedor franja-portada"><?= $zonaArriba ?></div><?php endif; ?>
<div class="contenedor columnas<?= $zonaLateral ? '' : ' sola' ?>">
  <main id="principal">
    <?= Bloques::zona('contenido_superior') ?>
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
