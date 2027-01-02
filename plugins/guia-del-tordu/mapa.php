<?php
/* El Tordumapa: dónde cae cada sitio de datos.php.
   Los fondos (assets/mapa-*.svg) los dibuja herramientas/tordumapa.py con estos mismos límites: si cambian aquí, hay que volver a ejecutarlo.
   Los textos van en HTML, no en el SVG, para que se puedan traducir (en/guia.php). */
namespace GuiaTordu;
if (!defined('ABSPATH')) exit;

// Límites de cada mapa: oeste, sur, este, norte. El ancho del dibujo es siempre 1000.
const MAPAS = [
    'comarca' => [-5.585, 43.412, -5.355, 43.570],
    'oles' => [-5.458, 43.5155, -5.388, 43.5575],
    'villa' => [-5.4408, 43.4755, -5.4286, 43.4832],
];
const MAPA_CASA = [43.53896, -5.41829];

/* nombre en datos.php => [mapa, latitud, longitud, rótulo, lado del rótulo (d derecha, i izquierda, b debajo), separación de la chincheta en píxeles (x, y)].
   Con «fuera» el sitio no cabe en el mapa y sale en la lista de más lejos. */
const MAPA_SITIOS = [
    'Quesería Los Caserinos' => ['comarca', 43.46818, -5.46722, 'Los Caserinos', 'i'],
    'Bodegas Sidra El Gaitero' => ['comarca', 43.49295, -5.42385, 'El Gaitero', 'd'],
    'Museo de la Semana Santa' => ['villa', 43.47891, -5.43410, 'Museo Semana Santa', 'd'],
    'Conjunto monumental de Valdediós' => ['comarca', 43.43714, -5.50659, 'Valdediós', 'd'],
    'Llagar Sidra Castañón' => ['comarca', 43.51430, -5.56890, 'Sidra Castañón', 'd'],
    'Llagar Sidra Cortina' => ['comarca', 43.46573, -5.44369, 'Sidra Cortina', 'd'],
    'Finca El Malaín' => ['comarca', 43.50313, -5.48590, 'El Malaín', 'd'],
    'Sidra Coro' => ['villa', 43.47642, -5.43421, 'Sidra Coro', 'd'],
    'Ultramarinos Coral' => ['villa', 43.48093, -5.43411, 'Coral', 'i', -28, -20],
    'Plaza de abastos' => ['villa', 43.48024, -5.43409, 'Plaza de abastos', 'i', -36, 4],
    'Carnicería Nachón' => ['villa', 43.48024, -5.43409, 'Nachón', 'i', -44, 36],
    'Tienda de Argüero' => ['comarca', 43.53205, -5.46801, 'Argüero', 'b'],
    'Tiendas y puerto de Tazones' => ['oles', 43.54560, -5.39950, 'Tazones', 'b', 2, 27],
    'La Llosa' => ['oles', 43.53972, -5.42768, 'La Llosa', 'i'],
    'Casa Nino' => ['oles', 43.53590, -5.44763, 'Casa Nino', 'd'],
    'Les Nueves Mestes' => ['oles', 43.54189, -5.40675, 'Les Nueves Mestes', 'b', -6, 44],
    'Sidrería El Tonel' => ['villa', 43.48188, -5.43151, 'El Tonel', 'd'],
    'Sidrería El Portal' => ['villa', 43.48042, -5.43373, 'El Portal', 'd', 24, 0],
    'Casa Kilo' => ['comarca', 43.53176, -5.54314, 'Casa Kilo', 'd'],
    'La Jaula de los 3 Grillos' => ['fuera'],
    'Soda 917' => ['oles', 43.52020, -5.43956, 'Soda 917', 'd'],
    'Tierra Astur Poniente' => ['fuera'],
    'Ruta del Azabache' => ['oles', 43.54917, -5.39806, 'Ruta Azabache', 'i', -10, -12],
    'Molinos del río Merón' => ['comarca', 43.54400, -5.49413, 'Molinos del Merón', 'i'],
    'Ruta de Carlos V' => ['oles', 43.54497, -5.40188, 'Ruta Carlos V', 'i', -32, -12],
    'Las Cercanías del Cielo' => ['comarca', 43.42250, -5.51300, 'Cercanías del Cielo', 'd'],
    'De Poncebos a Bulnes por la Canal del Texu' => ['fuera'],
];

function id_sitio(string $nombre): string {
    return 'sitio-' . sanitize_title($nombre);
}

function en_mapa(string $mapa, float $lat, float $lon): string {
    [$o, $s, $e, $n] = MAPAS[$mapa];
    return sprintf('left:%s%%;top:%s%%', number_format(($lon - $o) / ($e - $o) * 100, 2, '.', ''), number_format(($n - $lat) / ($n - $s) * 100, 2, '.', ''));
}

function tordumapa(array $guide, callable $h, callable $img, callable $size, callable $tordos): void {
    $pins = ['comarca' => '', 'oles' => '', 'villa' => ''];
    $fuera = $fichas = '';
    $num = ['oles' => 0, 'villa' => 0, 'comarca' => 0];
    $icono = function ($c) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><use href="#m-' . $c . '"/></svg>'; };
    foreach ($guide as $s) foreach ($s['sitios'] as $p) {
        $m = MAPA_SITIOS[$p['nombre']] ?? null;
        if (!$m) continue;   // Sitio nuevo sin situar: sale en la guía, pero no en el mapa.
        $id = id_sitio($p['nombre']);
        $n = $p['tordos'] ?? 0;
        $clase = 'pin c-' . $s['id'] . ($n === 3 ? ' t3' : '');
        if ($m[0] === 'fuera') {
            $fuera .= '<li><a class="' . $clase . '" href="#' . $id . '"><i>' . $icono($s['id']) . '</i><b>' . $h($p['nombre']) . '</b></a><span>' . $h($p['lugar']) . '</span></li>';
        } else {
            $x = $m[5] ?? 0; $y = $m[6] ?? 0; $num[$m[0]]++;
            $pins[$m[0]] .= '<a class="' . $clase . (['i' => ' izq', 'b' => ' abajo'][$m[4]] ?? '') . '" href="#' . $id . '" style="' . en_mapa($m[0], $m[1], $m[2]) . ($x || $y ? ";--x:{$x}px;--y:{$y}px" : '') . '">'
                . ($x || $y ? '<em style="width:' . round(hypot($x, $y)) . 'px;transform:rotate(' . round(rad2deg(atan2($y, $x))) . 'deg)"></em>' : '')
                . '<i>' . $icono($s['id']) . '</i><b>' . $h($m[3]) . '</b></a>';
        }
        $fichas .= '<div class="ficha" id="ficha-' . $id . '" role="dialog" aria-label="' . $h($p['nombre']) . '" tabindex="-1" hidden>'
            . (empty($p['foto']) ? '' : '<img src="' . $img($p['foto']) . '" ' . $size($p['foto']) . ' alt="" loading="lazy">')
            . '<div><h3>' . $h($p['nombre']) . '</h3><p class="where">' . $h($p['lugar']) . '</p>' . ($n ? $tordos($n) : '')
            . '<p class="go"><a class="btn" href="#' . $id . '">Ver en la guía</a> <a class="btn line" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=' . rawurlencode($p['mapa']) . '">Cómo llegar</a></p></div>'
            . '<button type="button" class="cerrar" aria-label="Cerrar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button></div>';
    }
    $fondo = function ($m) use ($h) {
        [$o, $s, $e, $n] = MAPAS[$m];
        $alto = round(1000 * ($n - $s) / (($e - $o) * cos(deg2rad(($n + $s) / 2))));
        return '<img src="' . $h(recurso("/assets/mapa-$m.svg")) . '" width="1000" height="' . $alto . '" alt="" loading="lazy">';
    };
    $casa = function ($m) use ($icono) {
        return '<span class="pin casa abajo" style="' . en_mapa($m, ...MAPA_CASA) . '"><i>' . $icono('casa') . '</i><b>La Quintana</b></span>';
    };
    $pueblo = function ($m, $lat, $lon, $t, $c = '') use ($h) { return '<span class="pueblo ' . $c . '" style="' . en_mapa($m, $lat, $lon) . '">' . $h($t) . '</span>'; };
    [$o, $su, $e, $n] = MAPAS['oles']; [$O, $S, $E, $N] = MAPAS['comarca'];
    $marco = en_mapa('comarca', $n, $o) . sprintf(';width:%.2F%%;height:%.2F%%', ($e - $o) / ($E - $O) * 100, ($n - $su) / ($N - $S) * 100);
    ?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
<symbol id="m-visitar" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M8.500 4h7L17 7h3.500A1.500 1.500 0 0 1 22 8.500v10a1.500 1.500 0 0 1-1.500 1.500h-17A1.500 1.500 0 0 1 2 18.500v-10A1.500 1.500 0 0 1 3.500 7H7zM12 8.500a4.800 4.800 0 1 0 0 9.600 4.800 4.800 0 0 0 0-9.600zm0 2.200a2.600 2.600 0 1 1 0 5.200 2.600 2.600 0 0 1 0-5.200z"/></symbol>
<symbol id="m-comprar" viewBox="0 0 24 24"><path d="M8 9l3-6 1.8.9L10.3 9h3.400l-2.500-5.100L13 3l3 6h5.500l-2 11h-15l-2-11zM7.500 12v5h2v-5zm3.500 0v5h2v-5zm3.500 0v5h2v-5z" fill-rule="evenodd"/></symbol>
<symbol id="m-comer" viewBox="0 0 24 24"><path d="M5 2h1.500v6H8V2h1.500v6H11V2h1.500v7.500A3.500 3.500 0 0 1 10 12.800V22H7.500v-9.200A3.500 3.500 0 0 1 5 9.500zM15 2c3 0 4.500 3.500 4.500 7 0 2.500-.8 4-2 4.600V22H15z"/></symbol>
<symbol id="m-rutas" viewBox="0 0 24 24"><path d="M9 4l5.200 8.300L16 9.500 23 20H1zM9 7.800L6.500 12l1.500 1.200L9 12l1.500 1.200 1.100-1z" fill-rule="evenodd"/></symbol>
<symbol id="m-casa" viewBox="0 0 24 24"><path d="M12 3L2 11.500h3V21h5v-6h4v6h5v-9.500h3z"/></symbol>
</svg>
<section class="mapa" id="mapa"><header><h2>El Tordumapa</h2><p>Todos los sitios de la guía, a vista de tordu. <span>Toca uno para ver qué es y cómo llegar.</span></p></header>
<div class="leyenda" role="group" aria-label="Filtrar el mapa"><?php foreach ($guide as $s): ?><button type="button" class="c-<?= $h($s['id']) ?>" data-c="<?= $h($s['id']) ?>" aria-pressed="false"><i><?= $icono($s['id']) ?></i><?= $h($s['corto']) ?></button><?php endforeach ?></div>
<div class="mapas">
<figure id="mapa-comarca" class="m-comarca"><figcaption>La comarca</figcaption><div class="lienzo"><?= $fondo('comarca') ?>
<?= $pueblo('comarca', 43.5625, -5.455, 'Mar Cantábrico', 'mar') . $pueblo('comarca', 43.5290, -5.3760, 'Rodiles') ?>
<a class="marco" href="#mapa-oles" style="<?= $marco ?>"><b>Oles y Tazones</b></a><?= $casa('comarca') ?>
<a class="marco punto" href="#mapa-villa" style="<?= en_mapa('comarca', 43.4805, -5.4335) ?>"><b>Villaviciosa</b></a>
<a class="borde oeste" href="#mapa-lejos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5l-7 7 7 7M4 12h16"/></svg>Gijón</a><a class="borde este" href="#mapa-lejos">Picos de Europa<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 5l7 7-7 7M20 12H4"/></svg></a>
<?= $pins['comarca'] ?></div></figure>
<figure id="mapa-oles" class="m-oles"><figcaption>Oles y Tazones</figcaption><div class="lienzo"><?= $fondo('oles') . $pueblo('oles', 43.5322, -5.4285, 'Oles') . $casa('oles') . $pins['oles'] ?></div></figure>
<figure id="mapa-villa" class="m-villa"><figcaption>Villaviciosa, a pie</figcaption><div class="lienzo"><?= $fondo('villa') . $pins['villa'] ?></div></figure>
<div class="lejos" id="mapa-lejos"><h3>Un poco más lejos</h3><ul><?= $fuera ?></ul></div>
</div>
<div id="fichas"><?= $fichas ?></div>
<p class="fuente">Posiciones orientativas: para llegar, usa «Cómo llegar». Datos del mapa: © colaboradores de <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> y Overture Maps. Relieve: EU-DEM, Copernicus.</p>
</section>
<?php
}
