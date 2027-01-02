<?php
/**
 * La web en inglés, en /en/…
 *
 * No hay páginas nuevas en WordPress: /en/tarifas/ es la página /tarifas/ con sus frases cambiadas por las de
 * en/web.php y en/guia.php («español» => «inglés»). Así las fotos, los precios y el diseño se cambian una sola vez.
 * Si una frase no está en la lista, sale en español. Los números (precios, minutos, porcentajes)
 * se copian de la página, no de la lista.
 */
namespace GuiaTordu;

if (!defined('ABSPATH')) exit;

// Páginas con versión inglesa ('' es la portada). El blog y sus artículos siguen solo en español.
const EN_INGLES = ['', 'habitaciones', 'historia', 'tarifas', 'reservas', 'ubicacion', 'contacto', SLUG, LEGAL];

function en_ingles(): bool { return defined('TORDU_EN'); }

/** Dirección de una página en el idioma pedido. */
function direccion(string $slug, bool $en): string { return home_url(($en ? '/en/' : '/') . ($slug === '' ? '' : "$slug/")); }

/** La página que se está viendo, si tiene versión inglesa; si no, null. */
function pagina_bilingue(): ?string {
    if (is_front_page()) return '';
    $p = is_page() ? get_queried_object() : null;
    return $p && !$p->post_parent && in_array($p->post_name, EN_INGLES, true) ? $p->post_name : null;
}

/** Enlace para cambiar de idioma: a la misma página o, si no la hay, a la portada. */
function enlace_idioma(): string {
    $en = !en_ingles();
    return '<a href="' . esc_url(direccion((string) pagina_bilingue(), $en)) . '" hreflang="' . ($en ? 'en' : 'es') . '" lang="' . ($en ? 'en' : 'es') . '" data-idioma>' . ($en ? 'English' : 'Español') . '</a>';
}

/** Selector «ES | EN»: el idioma de la página, marcado, y el enlace al otro. */
function selector_idioma(): string {
    $r = '';
    foreach (['es' => 'Español', 'en' => 'English'] as $l => $nombre) {
        $r .= ($l === 'en') === en_ingles()
            ? '<span lang="' . $l . '" aria-current="true">' . strtoupper($l) . '</span>'
            : '<a href="' . esc_url(direccion((string) pagina_bilingue(), $l === 'en')) . '" hreflang="' . $l . '" lang="' . $l . '" aria-label="' . $nombre . '" data-idioma>' . strtoupper($l) . '</a>';
    }
    return '<span class="tordu-sel">' . $r . '</span>';
}

/* ---------- Direcciones /en/… ---------- */

// WordPress recibe la dirección sin «/en», así que carga la página española de siempre.
(function () {
    $partes = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? ''), 2);
    $raiz = rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
    if (!preg_match('#^' . preg_quote($raiz, '#') . '/en(/.*)?$#D', $partes[0], $m)) return;
    $slug = trim($m[1] ?? '', '/');
    if (preg_match('#^reservar(/|$)#', $slug)) return;   // Las reservas llevan su propio inglés, en Tordugest.
    $cola = isset($partes[1]) ? '?' . $partes[1] : '';
    $vale = in_array($slug, EN_INGLES, true);
    if (!$vale || substr($partes[0], -1) !== '/') {
        add_action('init', function () use ($slug, $cola, $vale) { wp_safe_redirect(direccion($slug, $vale) . $cola, $vale ? 301 : 302); exit; }, 1);
        return;
    }
    define('TORDU_EN', true);
    $_SERVER['REQUEST_URI'] = "$raiz/" . ($slug === '' ? '' : "$slug/") . $cola;
})();

if (en_ingles()) {
    add_filter('locale', function () { return 'en_GB'; });
    add_filter('redirect_canonical', '__return_false');
    add_filter('get_canonical_url', function ($u) { $s = pagina_bilingue(); return $s === null ? $u : direccion($s, true); });
    add_filter('render_block', function ($html, $b) { return ($b['attrs']['className'] ?? '') === 'bl' ? '' : $html; }, 10, 2);   // Los últimos artículos, en la portada.
    add_action('template_redirect', function () { ob_start(__NAMESPACE__ . '\traducir'); }, 0);
}

// Para los buscadores: qué dirección corresponde a cada idioma.
function etiquetas_idioma(): string {
    $s = pagina_bilingue();
    if ($s === null) return '';
    $r = '';
    foreach (['es' => false, 'en' => true, 'x-default' => true] as $l => $en) $r .= '<link rel="alternate" hreflang="' . $l . '" href="' . esc_url(direccion($s, $en)) . "\">\n";
    return $r;
}
add_action('wp_head', function () { echo etiquetas_idioma(); }, 5);

// Arriba a la derecha de toda la web, fuera del menú.
add_action('wp_body_open', function () { echo '<div id="tordu-idioma">' . selector_idioma() . '</div>'; }, 20);

/* ---------- Traducción de la página ya montada ---------- */

/** Separa los números: «Desde 200 € la noche» => [«Desde {€} la noche», ['200']]. Con $en, lee números ingleses (€1,250.50). */
function sin_numeros(string $s, bool $en): array {
    $n = [];
    $s = preg_replace_callback($en ? '/(€)?(\d[\d.,]*\d|\d)(%)?/u' : '/()(\d[\d.,]*\d|\d)(?: ?([€%]))?/u', function ($m) use (&$n, $en) {
        $n[] = $en ? strtr($m[2], ',.', '.,') : $m[2];
        return '{' . ($m[1] ?: ($m[3] ?? '')) . '}';
    }, $s);
    return [(string) $s, $n];
}

/** La frase en inglés, o null si no está en la lista. Recibe y devuelve texto sin codificar. */
function frase(string $s): ?string {
    static $lista = null, $plantillas = [];
    if ($lista === null) {
        $web = require __DIR__ . '/en/web.php';
        $guia = require __DIR__ . '/en/guia.php';
        $lista = is_page(SLUG) ? $guia + $web : $web;
        // Una frase vale también con otros números, siempre que en los dos idiomas vayan en el mismo orden.
        foreach ($lista as $es => $en) {
            $a = sin_numeros((string) $es, false);
            $b = sin_numeros($en, true);
            if ($a[1] && $a[1] === $b[1]) $plantillas[$a[0]] = $b[0];
        }
    }
    if (isset($lista[$s])) return $lista[$s];
    $a = sin_numeros($s, false);
    if (!$a[1] || !isset($plantillas[$a[0]])) return null;
    return preg_replace_callback('/\{([€%]?)\}/u', function ($m) use (&$a) {
        $v = strtr((string) array_shift($a[1]), ',.', '.,');
        return ($m[1] === '€' ? '€' : '') . $v . ($m[1] === '%' ? '%' : '');
    }, $plantillas[$a[0]]);
}

/** Traduce un trozo de HTML sin etiquetas, conservando los espacios de los lados. */
function trozo(string $html, bool $atributo = false): string {
    if (!preg_match('/^(\s*)(.*?)(\s*)$/su', $html, $m) || $m[2] === '') return $html;
    $en = frase(trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'))));
    return $en === null ? $html : $m[1] . htmlspecialchars($en, $atributo ? ENT_QUOTES : ENT_NOQUOTES, 'UTF-8') . $m[3];
}

/** Los enlaces a páginas con versión inglesa llevan a ella; los mensajes ya escritos de WhatsApp y correo, en inglés. */
function destino(string $html): string {
    $u = html_entity_decode($html, ENT_QUOTES, 'UTF-8');
    if (preg_match('#^(https://wa\.me/|mailto:)#', $u)) {
        $u = preg_replace_callback('/([?&](?:text|subject|body)=)([^&]*)/', function ($m) {
            $en = frase(trim((string) preg_replace('/\s+/u', ' ', rawurldecode($m[2]))));
            return $m[1] . ($en === null ? $m[2] : rawurlencode($en));
        }, $u);
        return htmlspecialchars($u, ENT_QUOTES, 'UTF-8');
    }
    $casa = rtrim(home_url(), '/');
    if (strpos($u, "$casa/") === 0) $r = substr($u, strlen($casa));
    elseif (preg_match('#^/(?!/)#', $u)) $r = $u;
    else return $html;
    if (!preg_match('~^/([^?#]*)(.*)$~s', $r, $m)) return $html;
    $slug = trim($m[1], '/');
    $reservar = preg_match('#^reservar(/(?!panel|ical)|$)#', $slug) && defined('Tordugest\EN');
    return in_array($slug, EN_INGLES, true) || $reservar ? htmlspecialchars(direccion($slug, true) . $m[2], ENT_QUOTES, 'UTF-8') : $html;
}

function etiqueta(string $t): string {
    if (stripos($t, 'data-idioma') !== false) return $t;
    return (string) preg_replace_callback('/(\s)(alt|title|aria-label|placeholder|content|href)=(["\'])(.*?)\3/si', function ($m) use ($t) {
        $a = strtolower($m[2]);
        if ($a === 'href') $v = stripos($t, '<a') === 0 ? destino($m[4]) : $m[4];
        else $v = trozo($m[4], true);
        return $m[1] . $m[2] . '=' . $m[3] . $v . $m[3];
    }, $t);
}

/** Traduce la página entera. Ante cualquier fallo la devuelve como estaba. */
function traducir(string $html): string {
    $partes = preg_split('#(<script\b.*?</script>|<style\b.*?</style>|<svg\b.*?</svg>|<!--.*?-->|<[^>]+>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$partes) return $html;
    foreach ($partes as $i => $p) {
        if ($p === '') continue;
        if ($i % 2 === 0) $partes[$i] = trozo($p);
        elseif (preg_match('/^<(script|style|svg|!--)/i', $p, $m)) {
            // El formulario de Contacto (Ninja Forms) viaja dentro de un script, como textos JSON.
            if (strtolower($m[1]) === 'script' && strpos($p, 'nfForms') !== false) $partes[$i] = (string) preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/', function ($m) {
                $s = json_decode($m[0]);
                $en = is_string($s) && $s !== '' ? frase($s) : null;
                return $en === null ? $m[0] : json_encode($en, JSON_HEX_TAG | JSON_HEX_AMP);
            }, $p);
        } else $partes[$i] = etiqueta($p);
    }
    return implode('', $partes);
}
