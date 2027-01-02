<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

final class Mail
{
    public static function owner(): string { return (string)get_option('tordugest_email', get_option('admin_email')); }

    private static function send(string $to, string $subject, string $title, array $paras, array $rows, array $headers = [], string $button = ''): bool
    {
        $o = '#f69d02'; $n = '#1b2244';
        $html = '<div style="background:#fff4de;padding:24px 12px;font-family:Arial,sans-serif;color:' . $n . '"><div style="max-width:560px;margin:auto;background:#fff;border-top:6px solid ' . $o . ';border-radius:12px;padding:28px">'
            . '<img src="' . e(plugins_url('assets/logo.jpg', dirname(__DIR__) . '/tordugest.php')) . '" alt="La Quintana del Tordu" width="220" style="display:block;margin:0 0 20px"><h1 style="font-size:25px;line-height:1.2;margin:0 0 14px">' . e($title) . '</h1>';
        foreach ($paras as $i => $p) {
            if ($i === 1) $html .= self::table($rows);
            $html .= '<p style="font-size:16px;line-height:1.5;margin:0 0 14px">' . nl2br(e($p)) . '</p>';
        }
        if (count($paras) < 2) $html .= self::table($rows);
        if ($button !== '') $html .= '<p><a href="' . e($button) . '" style="display:inline-block;background:' . $o . ';color:' . $n . ';font-weight:bold;text-decoration:none;padding:13px 22px;border-radius:9px">Abrir el panel</a></p>';
        $html .= '</div></div>';
        $name = function () { return 'La Quintana del Tordu'; };
        add_filter('wp_mail_from_name', $name, 99);
        try { return (bool)wp_mail($to, $subject, $html, array_merge(['Content-Type: text/html; charset=UTF-8'], $headers)); }
        finally { remove_filter('wp_mail_from_name', $name, 99); }
    }
    private static function table(array $rows): string
    {
        $r = '';
        foreach ($rows as $k => $v) if ((string)$v !== '') $r .= '<tr><td style="padding:8px 16px 8px 0;border-bottom:1px solid #e8e6e1;color:#5c617a">' . e($k) . '</td><td style="padding:8px 0;border-bottom:1px solid #e8e6e1;font-weight:bold">' . nl2br(e($v)) . '</td></tr>';
        return '<table style="border-collapse:collapse;width:100%;font-size:16px;margin:0 0 20px">' . $r . '</table>';
    }
    private static function rows(array $h, array $s): array
    {
        return [t('Casa') => $h['name'], t('Entrada') => fecha($s['checkin']), t('Salida') => fecha($s['checkout']), t('Personas') => $s['guests'], t('Importe') => $s['total'] === null ? '' : euros((int)$s['total'])];
    }
    public static function requested(array $h, array $s): bool
    {
        return Lang::with(false, function () use ($h, $s) { return self::send(self::owner(), 'Nueva solicitud: ' . $h['name'], 'Nueva solicitud de reserva', ['Las noches siguen libres hasta que la confirmes.'],
            self::rows($h, $s) + ['Nombre' => $s['name'], 'Teléfono' => $s['phone'], 'Correo' => $s['email'], 'Idioma' => ($s['lang'] ?? '') === 'en' ? 'Inglés' : '', 'Mensaje' => $s['notes']], ['Reply-To: ' . $s['email']], link_to('panel/')); });
    }
    /** Al huésped solo se le escribe cuando el propietario confirma. */
    public static function confirmed(array $h, array $s): bool
    {
        if (!is_email($s['email'])) return false;
        return Lang::with(($s['lang'] ?? '') === 'en', function () use ($h, $s) { return self::send($s['email'], t('Reserva confirmada en La Quintana del Tordu'), t('Tu reserva está confirmada'),
            [($s['name'] !== '' ? t('Hola, %s:', $s['name']) . "\n" : '') . t('Te esperamos en Oles. Estos son los datos de tu estancia.'), t('Si necesitas algo, responde a este correo o llámanos al 686 38 25 44.') . "\n\nLa Quintana del Tordu\n" . t('Oles, Villaviciosa, Asturias')],
            self::rows($h, $s), ['Reply-To: ' . self::owner()]); });
    }
}
