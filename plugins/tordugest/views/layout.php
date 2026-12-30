<?php namespace Tordugest; if (!defined('ABSPATH')) exit; $inPanel = in_array($view, ['panel', 'ajustes'], true); ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f69d02"><?php if ($inPanel): ?><meta name="robots" content="noindex"><?php endif ?>
<title><?= e($title) ?> · La Quintana del Tordu</title><link rel="stylesheet" href="<?= e($assets . 'style.css?v=' . VERSION) ?>"><script src="<?= e($assets . 'app.js?v=' . VERSION) ?>" defer></script></head>
<body class="v-<?= e($view) ?><?= $inPanel ? ' admin' : '' ?>">
<header><a class="brand" href="<?= $inPanel ? url('panel/') : e(home_url('/')) ?>"><img src="<?= e($assets . 'logo.jpg') ?>" alt="La Quintana del Tordu"></a>
<nav><?php if ($inPanel): ?><a href="<?= url('panel/') ?>"<?= $view === 'panel' ? ' aria-current="page"' : '' ?>>Reservas</a><a href="<?= url('panel/ajustes/') ?>"<?= $view === 'ajustes' ? ' aria-current="page"' : '' ?>>Canales y precios</a><a href="<?= url() ?>">Ver web</a><a href="<?= e(wp_specialchars_decode(wp_logout_url(link_to()))) ?>">Salir</a>
<?php else: ?><a href="<?= url() ?>#casas">Las casas</a><a href="tel:+34686382544">686 38 25 44</a><?php if ($isOwner): ?><a href="<?= url('panel/') ?>">Panel</a><?php endif; endif ?></nav></header>
<main><?php if ($flash): ?><p class="flash<?= $flash[1] ? ' bad' : '' ?>" role="status"><?= e($flash[0]) ?></p><?php endif ?>
<?= $body ?></main>
<?php if (!$inPanel): ?><footer><div><strong>La Quintana del Tordu</strong><br>Oles, Villaviciosa, Asturias</div><div><a href="tel:+34686382544">686 38 25 44</a><br><a href="mailto:info@laquintanadeltordu.es">info@laquintanadeltordu.es</a></div></footer><?php endif ?>
</body></html>
