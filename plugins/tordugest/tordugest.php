<?php
/**
 * Plugin Name: Tordugest
 * Description: Reservas directas de La Quintana del Tordu, con panel propio y calendarios conectados a Airbnb y Booking.com.
 * Version: 1.2.3
 * Requires at least: 5.2
 * Requires PHP: 7.3
 * Author: La Quintana del Tordu
 * Update URI: https://github.com/alfonsopalacioestrada/tordugest
 */
namespace Tordugest;

if (!defined('ABSPATH')) exit;

(require __DIR__ . '/actualizar.php')->iniciar(__FILE__);

const VERSION = '1.2.3';
const BASE = 'reservar';          // La web de reservas vive en /reservar/ y el panel en /reservar/panel/
const CRON = 'tordugest_sync';

foreach (['Dates', 'Lang', 'Db', 'Ical', 'Booking', 'Sync', 'Mail', 'App'] as $c) require_once __DIR__ . "/src/$c.php";

register_activation_hook(__FILE__, function () {
    Db::install();
    if (!wp_next_scheduled(CRON)) wp_schedule_event(time() + 60, 'tordugest_10min', CRON);
});
// Al desactivar se detiene la sincronización, pero las reservas se conservan.
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook(CRON); });

add_filter('cron_schedules', function ($s) {
    $s['tordugest_10min'] = ['interval' => 600, 'display' => 'Cada 10 minutos (Tordugest)'];
    return $s;
});
add_action(CRON, function () { (new Sync(new Booking()))->all(); });

add_action('wp_loaded', function () { (new App(__DIR__, plugins_url('', __FILE__)))->handle(); });

add_action('admin_menu', function () {
    add_menu_page('Tordugest', 'Tordugest', 'manage_options', 'tordugest', function () {
        echo '<div class="wrap"><h1>Tordugest</h1><p><a class="button button-primary button-hero" href="' . esc_url(home_url('/' . BASE . '/panel/')) . '">Abrir el panel de reservas</a></p>'
            . '<p>Web para los huéspedes: <a href="' . esc_url(home_url('/' . BASE . '/')) . '">' . esc_html(home_url('/' . BASE . '/')) . '</a></p></div>';
    }, 'dashicons-calendar-alt', 3);
});
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($l) {
    array_unshift($l, '<a href="' . esc_url(home_url('/' . BASE . '/panel/')) . '">Abrir panel</a>');
    return $l;
});
