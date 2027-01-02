<?php
/**
 * Plugin Name: Guía del Tordu
 * Description: Muestra la guía de recomendaciones de La Quintana del Tordu en la página «Guía del Tordu». También pone en toda la web el aviso legal, las cookies, WhatsApp y el logo al compartir enlaces.
 * Version: 2027.10
 * Requires at least: 5.2
 * Requires PHP: 7.3
 * Author: La Quintana del Tordu
 * Update URI: https://github.com/alfonsopalacioestrada/tordugest
 */
namespace GuiaTordu;

if (!defined('ABSPATH')) exit;

(require __DIR__ . '/actualizar.php')->iniciar(__FILE__);

const VERSION = '2027.10';
const SLUG = 'guia-del-tordu';   // Página de WordPress que se sustituye por la guía.

require __DIR__ . '/web.php';
require __DIR__ . '/ventajas.php';
require __DIR__ . '/mapa.php';
require __DIR__ . '/ingles.php';

// Los apartados de la web, en el mismo orden que su menú principal: [texto, dirección, ¿es esta página?, ¿es Reservas?].
function menu(): array {
    $sitios = get_nav_menu_locations();
    $id = $sitios['menu-1'] ?? (reset($sitios) ?: 0);
    $items = $id ? (wp_get_nav_menu_items($id) ?: []) : [];
    $lista = [['Inicio', home_url('/'), false, false]];
    foreach ($items as $i) {
        if ((int) $i->menu_item_parent || untrailingslashit($i->url) === untrailingslashit(home_url('/'))) continue;
        $lista[] = [html_entity_decode(wp_strip_all_tags($i->title), ENT_QUOTES, 'UTF-8'), $i->url, (int) $i->object_id === get_queried_object_id(), (bool) preg_match('#/reservas/?$#', $i->url)];
    }
    if (count($lista) === 1) {   // Sin menú asignado en WordPress: los apartados conocidos.
        foreach (['habitaciones' => 'Casas', 'historia' => 'Historia del Tordu', 'tarifas' => 'Nuestras Tarifas', 'reservas' => 'Reservas', 'ubicacion' => 'Ubicación', SLUG => 'Guía del Tordu', 'blog' => 'Blog'] as $s => $t) {
            $lista[] = [$t, home_url("/$s/"), $s === SLUG, $s === 'reservas'];
        }
    }
    return $lista;
}

// La página original no se toca: solo cambia lo que ve el visitante.
add_action('template_redirect', function () {
    if (!is_page(SLUG) || is_preview() || isset($_GET['elementor-preview'])) return;
    $base = plugins_url('', __FILE__);
    $home = home_url('/');
    $menu = menu();
    $guide = require __DIR__ . '/datos.php';
    require __DIR__ . '/vista.php';
    exit;
}, 1);

// Botón del menú en el móvil para el resto de la web: el del tema Hello Elementor sale casi invisible, sin su icono.
add_action('wp_head', function () {
    $css = @file_get_contents(__DIR__ . '/assets/boton-menu.css');
    if ($css) echo '<style id="tordu-boton-menu">' . $css . "</style>\n";
}, 100);

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($l) {
    array_unshift($l, '<a href="' . esc_url(home_url('/' . SLUG . '/')) . '">Ver la guía</a>');
    return $l;
});
