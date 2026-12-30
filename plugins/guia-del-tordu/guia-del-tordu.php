<?php
/**
 * Plugin Name: Guía del Tordu
 * Description: Muestra la guía de recomendaciones de La Quintana del Tordu en la página «Guía del Tordu». Al desactivarlo vuelve la página anterior.
 * Version: 2027.3
 * Requires at least: 5.2
 * Requires PHP: 7.3
 * Author: La Quintana del Tordu
 * Update URI: https://github.com/alfonsopalacioestrada/tordugest
 */
namespace GuiaTordu;

if (!defined('ABSPATH')) exit;

(require __DIR__ . '/actualizar.php')->iniciar(__FILE__);

const VERSION = '2027.3';
const SLUG = 'guia-del-tordu';   // Página de WordPress que se sustituye por la guía.

// La página original no se toca: solo cambia lo que ve el visitante.
add_action('template_redirect', function () {
    if (!is_page(SLUG) || is_preview() || isset($_GET['elementor-preview'])) return;
    $base = plugins_url('', __FILE__);
    $home = home_url('/');
    $guide = require __DIR__ . '/datos.php';
    require __DIR__ . '/vista.php';
    exit;
}, 1);

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($l) {
    array_unshift($l, '<a href="' . esc_url(home_url('/' . SLUG . '/')) . '">Ver la guía</a>');
    return $l;
});
