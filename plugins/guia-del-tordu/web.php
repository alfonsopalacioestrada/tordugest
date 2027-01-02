<?php
/**
 * Lo común a toda la web: aviso legal, cookies, WhatsApp, logo al compartir y retirada de páginas antiguas.
 * Las páginas siguen en WordPress; aquí solo se cambia lo que ve el visitante.
 */
namespace GuiaTordu;

if (!defined('ABSPATH')) exit;

const LEGAL = 'politica-de-privacidad-politica-de-cookies-aviso-legal';
const WHATSAPP = '34686382544';
const DATOS = 'tordu_datos_legales';
const LOGO_COMPARTIR = '/assets/compartir.jpg';   // 1200 x 630

// Páginas de la plantilla de pintores, del calendario anterior y portadas antiguas: [ID => dirección].
const RETIRADAS = [248 => 'home', 241 => 'services', 230 => 'about-us', 218 => 'gallery', 209 => 'contact-us', 16 => 'inicio',
    406 => 'wpbc-booking', 407 => 'wpbc-booking-received', 466 => 'wpbc-bfb-preview', 467 => 'wp-booking-calendar-full-day',
    468 => 'wp-booking-calendar-time-slots', 469 => 'wp-booking-calendar-time-appointments', 470 => 'wp-booking-calendar-contact', 472 => 'wpbc-appointment-booking'];

function recurso(string $r): string { return plugins_url('', __FILE__) . $r . '?v=' . VERSION; }
function enlace_legal(string $ancla = ''): string { return home_url('/' . LEGAL . '/') . $ancla; }
function whatsapp(string $texto = ''): string { return 'https://wa.me/' . WHATSAPP . ($texto !== '' ? '?text=' . rawurlencode($texto) : ''); }
function datos(): array { $d = get_option(DATOS); return array_map('strval', array_intersect_key(is_array($d) ? $d : [], ['titular' => 1, 'nif' => 1, 'domicilio' => 1])) + ['titular' => '', 'nif' => '', 'domicilio' => '']; }

/* ---------- Páginas antiguas ---------- */

// Una sola vez: pasan a Borradores, de donde se pueden recuperar. Solo si coinciden el ID y la dirección.
add_action('init', function () {
    if (get_option('tordu_paginas_retiradas') !== false || !add_option('tordu_paginas_retiradas', VERSION)) return;
    global $wpdb;
    $en_uso = [(int) get_option('page_on_front'), (int) get_option('page_for_posts')];
    foreach (RETIRADAS as $id => $slug) {
        if (in_array($id, $en_uso, true)) continue;
        // Directo a la base de datos: wp_update_post, sin usuario, limpiaría el contenido de la página.
        if ($wpdb->update($wpdb->posts, ['post_status' => 'draft'], ['ID' => $id, 'post_name' => $slug, 'post_type' => 'page', 'post_status' => 'publish'])) clean_post_cache($id);
    }
}, 20);

// Sus direcciones: la portada antigua lleva a la actual; el resto avisa a Google de que ya no existe.
add_action('template_redirect', function () {
    if (!is_404()) return;
    $slug = trim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (!in_array($slug, RETIRADAS, true)) return;
    if ($slug === 'home' || $slug === 'inicio') { wp_safe_redirect(home_url('/'), 301); exit; }
    remove_action('template_redirect', 'redirect_canonical');   // Evita que WordPress adivine otra página parecida.
    status_header(410);
}, 1);

/* ---------- Aviso de cookies ---------- */

// El aviso del plugin GDPR y sus cookies se sustituyen por el nuestro. El plugin no se toca: se puede desactivar.
add_action('plugins_loaded', function () {
    global $wp_filter;
    foreach (['init', 'wp_enqueue_scripts', 'wp_footer'] as $gancho) {
        if (empty($wp_filter[$gancho])) continue;
        foreach ($wp_filter[$gancho]->callbacks as $orden => $lista) {
            foreach ($lista as $c) {
                $f = $c['function'];
                if (is_array($f) && is_object($f[0]) && get_class($f[0]) === 'GDPR_Public') remove_action($gancho, $f, $orden);
            }
        }
    }
}, 99);

add_action('wp_body_open', function () { ?>
<section id="tordu-cookies" aria-label="Aviso de cookies" hidden><p>Solo usamos las cookies necesarias. El mapa de Google de Ubicación guarda las suyas si lo aceptas. <a href="<?= esc_url(enlace_legal('#cookies')) ?>">Más información</a></p>
<div><button type="button" data-cookies="no">Rechazar</button><button type="button" data-cookies="si">Aceptar</button></div></section>
<script>if(!/(^|; )tordu_cookies=(si|no)/.test(document.cookie))document.getElementById('tordu-cookies').hidden=false</script>
<?php });

// Los mapas de Google esperan a que el visitante los pida o haya aceptado.
function mapas(string $html): string {
    return preg_replace_callback('#<iframe\b[^>]*\bsrc="(https://(?:www|maps)\.google\.[a-z.]+/maps[^"]*)"[^>]*>\s*</iframe>#i', function ($m) {
        return '<div class="tordu-mapa" data-mapa="' . $m[1] . '"><p>El mapa es de Google y guarda sus propias cookies.</p><button type="button">Ver el mapa</button></div>';
    }, $html) ?? $html;
}

/* ---------- Bloque de WhatsApp ---------- */

function bloque_whatsapp(): string {
    $preguntas = ['¿Está libre en mis fechas?' => 'Hola, ¿tenéis libre en estas fechas? Entrada: , salida: , personas: ', '¿Se admiten mascotas?' => 'Hola, ¿se admiten mascotas?',
        '¿Hay wifi?' => 'Hola, ¿hay wifi en las casas?', '¿A qué hora se entra y se sale?' => 'Hola, ¿a qué hora se entra y se sale?', '¿Cómo puedo cancelar?' => 'Hola, ¿cuáles son las condiciones de cancelación?'];
    $h = '<section class="tordu-wa"><div><h2>Pregúntanos por WhatsApp</h2><p>Elige una pregunta y se abrirá el mensaje ya escrito.</p><ul>';
    foreach ($preguntas as $p => $texto) $h .= '<li><a href="' . esc_url(whatsapp($texto)) . '" target="_blank" rel="noopener">' . esc_html($p) . '</a></li>';
    return $h . '</ul><a class="tordu-wa-b" href="' . esc_url(whatsapp('Hola, tengo una pregunta sobre las casas: ')) . '" target="_blank" rel="noopener">' . icono_whatsapp() . 'Escribir otra cosa</a></div></section>';
}

function icono_whatsapp(): string {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 20.5l1.3-4.4a8.5 8.5 0 1 1 3.2 3.1z"/><path d="M9 8.2c-.6 3.600 3.100 7.300 6.800 6.800l.5-1.800-2.100-1-1 1c-1.100-.5-1.900-1.300-2.400-2.400l1-1-1-2.100z" fill="currentColor" stroke="none"/></svg>';
}

/* ---------- Contenido de las páginas ---------- */

add_filter('the_content', function ($html) {
    if (!is_page() || !in_the_loop() || !is_main_query()) return $html;
    if (is_page(LEGAL)) {
        ob_start();
        $d = datos();
        require __DIR__ . '/legal.php';
        return ob_get_clean();
    }
    $html = mapas($html);
    if (is_front_page() || is_page(['habitaciones', 'tarifas', 'reservas'])) {
        // Justo antes del cierre azul, que en algunas páginas va en su propia caja.
        $fin = '<section class="end">';
        $caja = '<div class="qt">' . $fin;
        $i = strrpos($html, $caja);
        if ($i === false) $i = strrpos($html, $fin);
        $html = $i === false ? $html . bloque_whatsapp() : substr($html, 0, $i) . bloque_whatsapp() . substr($html, $i);
        $html = poner_ventajas($html);
    } elseif (is_page('contacto')) $html .= bloque_whatsapp();
    return $html;
}, 9999);

// Las páginas no llevan comentarios (salían debajo del pie del Blog); los artículos conservan los suyos.
add_filter('comments_open', function ($si, $id) { return get_post_type($id) === 'page' ? false : $si; }, 10, 2);

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('tordu-web', plugins_url('assets/web.css', __FILE__), [], VERSION);
    wp_enqueue_script('tordu-web', plugins_url('assets/web.js', __FILE__), [], VERSION, true);
});

// Pie común, con los enlaces legales. Sustituye al de la plantilla.
add_action('wp_footer', function () { ?>
<div id="tordu-pie"><span>© <?= esc_html(wp_date('Y')) ?> La Quintana del Tordu</span><nav aria-label="Información legal"><a href="<?= esc_url(enlace_legal()) ?>">Aviso legal</a><a href="<?= esc_url(enlace_legal('#privacidad')) ?>">Privacidad</a><a href="<?= esc_url(enlace_legal('#cookies')) ?>">Cookies</a><button type="button" id="tordu-cambiar">Cambiar cookies</button></nav></div>
<a id="tordu-wa" href="<?= esc_url(whatsapp()) ?>" target="_blank" rel="noopener" aria-label="Escribir por WhatsApp"><?= icono_whatsapp() ?></a>
<?php }, 5);

/* ---------- Logo al compartir un enlace y en la pestaña ---------- */

add_filter('get_site_icon_url', function () { return recurso('/assets/icono.png'); });

add_action('wp_head', function () {
    if (is_404()) return;
    $portada = is_front_page();
    $titulo = $portada ? 'La Quintana del Tordu' : (is_page(LEGAL) ? 'Aviso legal' : wp_strip_all_tags(single_post_title('', false) ?: 'La Quintana del Tordu'));
    $desc = is_single() ? wp_trim_words(wp_strip_all_tags(get_the_excerpt()), 28) : 'Dos casas de piedra en la aldea de Oles, entre Villaviciosa y Gijón.';
    $m = ['og:site_name' => 'La Quintana del Tordu', 'og:locale' => en_ingles() ? 'en_GB' : 'es_ES', 'og:type' => is_single() ? 'article' : 'website', 'og:title' => html_entity_decode($titulo, ENT_QUOTES, 'UTF-8'),
        'og:description' => html_entity_decode($desc, ENT_QUOTES, 'UTF-8'), 'og:url' => en_ingles() ? direccion((string) pagina_bilingue(), true) : ($portada ? home_url('/') : (string) get_permalink(get_queried_object_id())),
        'og:image' => recurso(LOGO_COMPARTIR), 'og:image:width' => '1200', 'og:image:height' => '630', 'og:image:alt' => 'Logo de La Quintana del Tordu'];
    foreach ($m as $k => $v) if ($v !== '') echo '<meta property="' . $k . '" content="' . esc_attr($v) . "\">\n";
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}, 5);

/* ---------- Ajustes > Datos legales ---------- */

add_action('admin_init', function () {
    register_setting('tordu_datos', DATOS, ['type' => 'array', 'sanitize_callback' => function ($v) {
        $r = [];
        foreach (['titular', 'nif', 'domicilio'] as $k) $r[$k] = is_array($v) && is_string($v[$k] ?? null) ? sanitize_text_field($v[$k]) : '';
        return $r;
    }]);
});

add_action('admin_menu', function () {
    add_options_page('Datos legales', 'Datos legales', 'manage_options', 'tordu-datos', function () {
        $d = datos(); ?>
<div class="wrap"><h1>Datos legales</h1><p>Salen en el <a href="<?= esc_url(enlace_legal()) ?>">aviso legal</a> de la web, a la vista de cualquiera. La ley pide identificar a quien explota las casas.</p>
<form method="post" action="options.php"><?php settings_fields('tordu_datos') ?><table class="form-table" role="presentation">
<?php foreach (['titular' => ['Nombre y apellidos, o empresa', 'El titular de la actividad.'], 'nif' => ['NIF', ''], 'domicilio' => ['Domicilio', 'Calle, código postal y localidad.']] as $k => $t): ?>
<tr><th scope="row"><label for="tordu-<?= $k ?>"><?= $t[0] ?></label></th><td><input class="regular-text" id="tordu-<?= $k ?>" name="<?= DATOS ?>[<?= $k ?>]" value="<?= esc_attr($d[$k]) ?>"><?php if ($t[1]): ?><p class="description"><?= $t[1] ?></p><?php endif ?></td></tr>
<?php endforeach ?></table><?php submit_button('Guardar y publicar') ?></form></div><?php
    });
});

add_action('admin_notices', function () {
    if (!current_user_can('manage_options') || !in_array('', datos(), true)) return;
    echo '<div class="notice notice-warning"><p>Al aviso legal de la web le faltan datos del titular. <a href="' . esc_url(admin_url('options-general.php?page=tordu-datos')) . '">Completarlos</a></p></div>';
});
