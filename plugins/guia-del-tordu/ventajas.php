<?php
/**
 * Ventajas de reservar directamente (portada, Casas, Tarifas y Reservas) y nota de Google (portada).
 */
namespace GuiaTordu;

if (!defined('ABSPATH')) exit;

const GOOGLE = 'tordu_google';
// Ficha «La Quintana del Tordu» de Google: la misma que señala el mapa de la página Ubicación.
const FICHA_GOOGLE = 'https://www.google.com/maps/search/?api=1&query=La+Quintana+del+Tordu&query_place_id=ChIJPVPzDZJzNg0RX68_UqDxYwQ';
const NOTA_INICIAL = ['nota' => 5, 'total' => 10];   // La del 2-1-2027, hasta que se guarde otra en Ajustes.

function bloque_ventajas(): string {
    return '<section class="tordu-ventajas"><div><h2>Ventajas de reservar con nosotros</h2><ul>'
        . '<li><strong>10 % menos</strong><p>que en plataformas como Airbnb o Booking. Los precios de esta web ya llevan el descuento.</p></li>'
        . '<li><strong>Kit de bienvenida</strong><p>Una botella de sidra y un pequeño aperitivo con productos de kilómetro cero.</p></li></ul>'
        . (is_page('reservas') ? '' : '<a href="' . esc_url(home_url('/reservas/')) . '">Consultar fechas</a>') . '</div></section>';
}

// Delante de la primera marca que aparezca; si no hay ninguna, la página se queda como está.
function insertar_antes(string $html, string $nuevo, array $marcas): string {
    foreach ($marcas as $m) {
        $i = strpos($html, $m);
        if ($i !== false) return substr($html, 0, $i) . $nuevo . substr($html, $i);
    }
    return $html;
}

function poner_ventajas(string $html): string {
    if (is_front_page()) {
        $html = insertar_antes($html, bloque_ventajas(), ['<section class="w sec hi">', '<section class="op">', '<section class="tordu-wa">']);
        return preg_replace_callback('#(<section class="op">.*?</h2>)#s', function ($m) { return $m[1] . nota_google(); }, $html, 1) ?? $html;
    }
    return insertar_antes($html, bloque_ventajas(), ['<section class="tordu-wa">']);
}

/* ---------- Nota de Google: se escribe en Ajustes > Nota de Google ---------- */

function google(): array {
    $g = get_option(GOOGLE, NOTA_INICIAL);
    $g = is_array($g) ? $g : [];
    return ['nota' => (float) ($g['nota'] ?? 0), 'total' => (int) ($g['total'] ?? 0)];
}

function nota_google(): string {
    $g = google();
    if ($g['nota'] < 1 || $g['total'] < 1) return '';
    return '<p class="tordu-google"><span aria-hidden="true">★</span> <strong>' . number_format($g['nota'], 1, ',', '') . ' sobre 5 en Google</strong> '
        . '<a href="' . esc_url(FICHA_GOOGLE) . '" target="_blank" rel="noopener">' . ($g['total'] === 1 ? 'Ver la reseña' : 'Ver las ' . $g['total'] . ' reseñas') . '</a></p>';
}

add_action('admin_init', function () {
    register_setting('tordu_google', GOOGLE, ['type' => 'array', 'sanitize_callback' => function ($v) {
        $v = is_array($v) ? $v : [];
        $nota = is_scalar($v['nota'] ?? null) ? round((float) str_replace(',', '.', trim((string) $v['nota'])), 1) : 0;
        $total = is_scalar($v['total'] ?? null) ? (int) preg_replace('/\D/', '', (string) $v['total']) : 0;
        if ($nota < 1 || $nota > 5) {
            if (trim((string) ($v['nota'] ?? '')) !== '') add_settings_error(GOOGLE, 'nota', 'La nota tiene que estar entre 1 y 5.');
            $nota = 0;
        }
        return ['nota' => $nota, 'total' => $total];
    }]);
});

add_action('admin_menu', function () {
    add_options_page('Nota de Google', 'Nota de Google', 'manage_options', 'tordu-google', function () {
        $g = google(); ?>
<div class="wrap"><h1>Nota de Google</h1><p>Sale en la portada, encima de las opiniones. Copia los dos números de <a href="<?= esc_url(FICHA_GOOGLE) ?>" target="_blank" rel="noopener">tu ficha de Google</a> y cámbialos cuando cambien. Si los dejas vacíos, no sale nada.</p>
<form method="post" action="options.php"><?php settings_fields('tordu_google') ?><table class="form-table" role="presentation">
<tr><th scope="row"><label for="tordu-nota">Nota</label></th><td><input class="small-text" inputmode="decimal" id="tordu-nota" name="<?= GOOGLE ?>[nota]" value="<?= $g['nota'] ? esc_attr(number_format($g['nota'], 1, ',', '')) : '' ?>"><p class="description">De 1 a 5, por ejemplo 4,8.</p></td></tr>
<tr><th scope="row"><label for="tordu-total">Número de reseñas</label></th><td><input class="small-text" inputmode="numeric" id="tordu-total" name="<?= GOOGLE ?>[total]" value="<?= $g['total'] ?: '' ?>"></td></tr>
</table><?php submit_button('Guardar y publicar') ?></form></div><?php
    });
});
