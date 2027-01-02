<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

const EN = '1';   // La Guía del Tordu lo mira para enlazar a /en/reservar/.

/** Idioma de lo que ve el huésped. El panel y los avisos al propietario van siempre en español. */
final class Lang
{
    public static $en = false;
    private static $list = null;

    public static function text(string $es): string
    {
        if (!self::$en) return $es;
        if (self::$list === null) self::$list = require dirname(__DIR__) . '/en.php';
        return self::$list[$es] ?? $es;
    }

    /** Ejecuta algo en el idioma indicado y vuelve al de antes. */
    public static function with(bool $en, callable $fn)
    {
        $was = self::$en;
        self::$en = $en;
        try { return $fn(); } finally { self::$en = $was; }
    }
}

/** Texto en el idioma del huésped. Los %s se rellenan con los demás valores. */
function t(string $es, ...$v): string { $s = Lang::text($es); return $v ? vsprintf($s, $v) : $s; }
/** Dirección de la web de reservas en el idioma del huésped. */
function web_link(string $p = ''): string { return home_url((Lang::$en ? '/en/' : '/') . BASE . '/' . $p); }
function web_url(string $p = ''): string { return e(web_link($p)); }
/** Dirección del resto de la web: en inglés solo si la Guía del Tordu instalada la ofrece. */
function site_url_to(string $p = ''): string { return e(home_url((Lang::$en && function_exists('GuiaTordu\en_ingles') ? '/en/' : '/') . $p)); }
