<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const ORIGEN = ['web' => 'Web', 'manual' => 'Directa', 'block' => 'Bloqueo', 'airbnb' => 'Airbnb', 'booking' => 'Booking'];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function link_to(string $p = ''): string { return home_url('/' . BASE . '/' . $p); }
function url(string $p = ''): string { return e(link_to($p)); }
function csrf(): string { return '<input type="hidden" name="_tg" value="' . e(wp_create_nonce('tordugest')) . '">'; }
function euros(int $c): string { $d = $c % 100 ? 2 : 0; return Lang::$en ? '€' . number_format($c / 100, $d, '.', ',') : number_format($c / 100, $d, ',', '.') . ' €'; }
function fecha(string $d): string { return (int)substr($d, 8) . ' ' . substr(mes((int)substr($d, 5, 2)), 0, 3) . ' ' . substr($d, 0, 4); }
function mes(int $n): string { return (Lang::$en ? MONTHS : MESES)[$n - 1]; }
function in(string $k, int $max = 200): string
{
    $v = $_POST[$k] ?? $_GET[$k] ?? '';
    return is_string($v) ? mb_substr(trim(wp_check_invalid_utf8(wp_unslash($v))), 0, $max) : '';
}

/** Páginas de /reservar/: web pública, calendarios para los canales y panel. */
final class App
{
    private $dir;
    private $assets;
    private $b;

    public function __construct(string $dir, string $pluginUrl)
    {
        $this->dir = $dir;
        $this->assets = $pluginUrl . '/assets/';
        $this->b = new Booking();
    }

    private function path(): ?string
    {
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $home = rtrim((string)parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home !== '' && strpos($path, $home . '/') !== 0) return null;
        return trim(substr($path, strlen($home)), '/');
    }

    public function handle(): void
    {
        if (wp_doing_cron() || wp_doing_ajax() || (defined('WP_CLI') && WP_CLI)) return;
        $path = $this->path();
        if ($path === 'reservas' && get_option('tordugest_redirect') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !isset($_GET['elementor-preview']) && !isset($_GET['preview'])) {
            Lang::$en = defined('TORDU_EN');   // Venía de /en/reservas/, que la Guía del Tordu sirve como /reservas/.
            wp_redirect(web_link(), 302, 'Tordugest');
            exit;
        }
        if ($path === null || !preg_match('#^(en/)?' . BASE . '(/|$)#', $path, $m)) return;
        if (!empty($m[1])) {
            $path = substr($path, 3);
            // El panel y los calendarios solo existen en español.
            if (preg_match('#^' . BASE . '/(panel|ical)(/|$)#', $path)) { wp_redirect(home_url("/$path/"), 302, 'Tordugest'); exit; }
            Lang::$en = true;
        }
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        $path = trim(substr($path, strlen(BASE)), '/');
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        try {
            Db::upgrade();
            if (preg_match('#^ical/([a-f0-9]{40})\.ics$#D', $path, $m)) $this->ical($m[1]);
            elseif ($path === 'panel' || strpos($path, 'panel/') === 0) $this->panel((string)substr($path, 6));
            else $this->site($path);
        } catch (UserError $x) {
            $this->message(t('No se ha podido'), $x->getMessage(), 400);
        } catch (\Throwable $x) {
            error_log('Tordugest: ' . $x->getMessage());
            while (ob_get_level() > 1) ob_end_clean();
            $this->message(t('Algo ha fallado'), t('No hemos podido completar la operación. Inténtalo de nuevo en unos minutos o llámanos al 686 38 25 44.'), 500);
        }
        exit;
    }

    private function ical(string $token): void
    {
        $ics = (new Sync($this->b))->feed($token);
        if ($ics === null) { status_header(404); echo 'No existe'; return; }
        header('Content-Type: text/calendar; charset=utf-8');
        echo $ics;
    }

    private function form(): array
    {
        return ['in' => in('in', 10), 'out' => in('out', 10), 'guests' => (int)(in('guests', 3) ?: 2), 'name' => sanitize_text_field(in('name')),
            'email' => in('email'), 'phone' => sanitize_text_field(in('phone', 40)), 'notes' => sanitize_textarea_field(in('notes', 1000))];
    }

    private function site(string $path): void
    {
        if ($path === '') {
            $search = array_intersect_key($this->form(), ['in' => 1, 'out' => 1, 'guests' => 1]);
            $found = [];
            if ($search['in'] !== '' || $search['out'] !== '') foreach ($this->b->houses() as $h) {
                try { $found[$h['id']] = $this->b->quote($h, $search['in'], $search['out'], $search['guests']); }
                catch (UserError $x) { $found[$h['id']] = $x->getMessage(); }
            }
            $this->page('inicio', t('Reserva directa'), compact('search', 'found'));
            return;
        }
        if (!preg_match('#^casa/([a-z0-9-]+)$#D', $path, $m) || !($h = $this->b->houseBySlug($m[1]))) { $this->message(t('No encontrado'), t('Esta página no existe.'), 404); return; }
        $form = $this->form();
        $quote = null;
        $error = null;
        $sent = isset($_GET['enviada']);
        if ($form['in'] !== '' || $form['out'] !== '') {
            try {
                $quote = $this->b->quote($h, $form['in'], $form['out'], $form['guests']);
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $done = web_link('casa/' . $h['slug'] . '/?enviada=1');
                    if (in('web') !== '') { wp_redirect($done, 303); return; }   // campo trampa para robots
                    if ($form['name'] === '' || !is_email($form['email']) || strlen(preg_replace('/\D/', '', $form['phone'])) < 9) throw new InvalidStay(t('Necesitamos tu nombre, un correo válido y un teléfono.'));
                    if (in('privacy') !== '1') throw new InvalidStay(t('Acepta la política de privacidad para enviar la solicitud.'));
                    $this->limit();
                    $id = $this->b->request($h, $form['in'], $form['out'], $form['guests'], $form);
                    Mail::requested($h, $this->b->stay($id));
                    wp_redirect($done, 303);
                    return;
                }
            } catch (UserError $x) {
                $error = $x->getMessage();
                if ($x instanceof NotAvailable) $quote = null;
            }
        }
        $this->page('casa', $h['name'], compact('h', 'form', 'quote', 'error', 'sent'));
    }

    /** Cinco solicitudes por hora desde la misma conexión; la IP solo se guarda resumida y durante una hora. */
    private function limit(): void
    {
        $k = 'tordugest_' . substr(hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', wp_salt()), 0, 24);
        $n = (int)get_transient($k);
        if ($n >= 5) throw new InvalidStay(t('Has enviado varias solicitudes seguidas. Espera un rato o llámanos.'));
        set_transient($k, $n + 1, HOUR_IN_SECONDS);
    }

    private function go(string $to, string $msg, bool $bad = false): void
    {
        set_transient('tordugest_flash_' . get_current_user_id(), [$msg, $bad], 120);
        wp_redirect(link_to($to), 303);
        exit;
    }

    private function panel(string $path): void
    {
        if (!is_user_logged_in()) { wp_redirect(wp_login_url(link_to('panel/'))); return; }
        if (!current_user_can('manage_options')) { $this->message('Sin permiso', 'Tu usuario de WordPress no puede ver las reservas.', 403); return; }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            if ($path === '') $this->page('panel', 'Reservas');
            elseif ($path === 'ajustes') $this->page('ajustes', 'Canales y precios');
            else $this->message('No encontrado', 'Esta página no existe.', 404);
            return;
        }
        if (!wp_verify_nonce(in('_tg'), 'tordugest')) { $this->message('Página caducada', 'Vuelve atrás, recarga e inténtalo de nuevo.', 400); return; }
        $back = in_array($path, ['sincronizar', 'canal', 'casa', 'general'], true) ? 'panel/ajustes/' : 'panel/';
        try { $r = $this->action($path); }
        catch (UserError $x) { $r = [$x->getMessage(), true]; }
        $this->go($back, $r[0], $r[1] ?? false);
    }

    private function number(string $k, int $min, int $max): int
    {
        $v = in($k, 8);
        if (!ctype_digit($v) || (int)$v < $min || (int)$v > $max) throw new InvalidStay('Revisa los números.');
        return (int)$v;
    }

    /** Devuelve [mensaje, ¿es un aviso?]. */
    private function action(string $path): array
    {
        $b = $this->b;
        $id = (int)in('id', 12);
        $s = $b->stay($id);
        $sync = new Sync($b);
        $isBad = function ($r) { return $r !== 'ok'; };
        switch ($path) {
            case 'confirmar':
                // Antes de confirmar se leen los canales, por si acaba de entrar una reserva.
                $bad = $s ? array_filter($sync->all((int)$s['house_id']), $isBad) : [];
                $b->confirm($id);
                $sent = Mail::confirmed($b->house((int)$s['house_id']), $s);
                $msg = 'Reserva confirmada. ' . ($sent ? 'Hemos enviado el correo al huésped.' : 'No se pudo enviar el correo: avisa tú al huésped.');
                if ($bad) $msg .= ' Ojo: no se pudo leer ' . implode(' ni ', array_keys($bad)) . '; compruébalo allí.';
                return [$msg, $bad || !$sent];
            case 'cancelar':
                $b->cancel($id);
                return [$s['status'] === 'pending' ? 'Solicitud rechazada. El huésped no recibe ningún aviso automático.' : 'Reserva cancelada y noches liberadas. Avisa al huésped.'];
            case 'real':
                Db::run('UPDATE {stays} SET echo=0 WHERE id=?', [$id]);
                return ['Marcada como reserva real.'];
            case 'repetido':
                // Solo para «no disponible» genéricos: una reserva identificada por Airbnb nunca se descarta.
                if (!$s || !in_array($s['source'], ['airbnb', 'booking'], true) || !Sync::generic($s['summary'])) throw new InvalidStay('Esa reserva no se puede descartar.');
                Db::write(function () use ($b, $s, $id) { Db::run('UPDATE {stays} SET echo=2 WHERE id=?', [$id]); $b->refill((int)$s['house_id']); });
                return ['Marcado como bloqueo repetido.'];
            case 'datos':
                Db::run('UPDATE {stays} SET name=?, phone=?, notes=? WHERE id=?', [sanitize_text_field(in('name')), sanitize_text_field(in('phone', 40)), sanitize_textarea_field(in('notes', 1000)), $id]);
                return ['Datos guardados.'];
            case 'nueva':
                $h = $b->house((int)in('house', 4));
                if (!$h) throw new InvalidStay('Elige una casa.');
                $src = in('source', 10);
                $total = in('total', 12);
                if ($total !== '' && !preg_match('/^\d{1,6}([.,]\d{1,2})?$/D', $total)) throw new InvalidStay('Revisa el importe.');
                $who = $this->form();
                $notify = $src === 'manual' && in('notify') === '1';
                if (($notify || $who['email'] !== '') && !is_email($who['email'])) throw new InvalidStay('Revisa el correo del huésped.');
                $new = $b->add($h, $src, in('in', 10), in('out', 10), $src === 'block' ? null : (int)in('guests', 3),
                    $total === '' ? null : (int)round((float)str_replace(',', '.', $total) * 100), $who);
                if ($notify) return Mail::confirmed($h, $b->stay($new)) ? ['Reserva guardada y correo enviado al huésped.'] : ['Reserva guardada, pero no se pudo enviar el correo al huésped.', true];
                return [$src === 'block' ? 'Fechas bloqueadas.' : 'Reserva guardada.'];
            case 'sincronizar':
                $r = $sync->all();
                if (!$r) return ['Aún no hay ningún canal conectado.', true];
                $bad = array_filter($r, $isBad);
                $txt = [];
                foreach ($bad as $k => $v) $txt[] = "$k: $v";
                return [$bad ? implode('. ', $txt) : 'Todos los canales están al día.', (bool)$bad];
            case 'canal':
                $n = in('name', 10);
                $u = in('import_url', 1000);
                if (!isset(Sync::HOSTS[$n])) throw new InvalidStay('Canal desconocido.');
                if ($u !== '' && !Sync::urlOk($n, $u)) throw new InvalidStay('Esa dirección no es de ' . ORIGEN[$n] . '. Debe empezar por https:// y ser la que da la propia plataforma.');
                if ($u !== '' && Db::value('SELECT count(*) FROM {channels} WHERE import_url=? AND NOT (house_id=? AND name=?)', [$u, (int)in('house', 4), $n])) throw new InvalidStay('Ese enlace ya está puesto en la otra casa. Cada anuncio tiene el suyo.');
                if ($u === '') Db::write(function () use ($n) {
                    $hid = (int)in('house', 4);
                    foreach (Db::all("SELECT id FROM {stays} WHERE house_id=? AND source=? AND status='confirmed' AND checkout>?", [$hid, $n, Dates::today()]) as $x) $this->b->release((int)$x['id']);
                    $this->b->refill($hid);
                });
                Db::run('UPDATE {channels} SET import_url=?, last_error=NULL, failures=0 WHERE house_id=? AND name=?', [$u, (int)in('house', 4), $n]);
                return [$u === '' ? 'Canal desconectado. Sus reservas ya no ocupan noches aquí.' : 'Canal guardado. Pulsa «Sincronizar ahora» para probarlo.', $u === ''];
            case 'casa':
                Db::run('UPDATE {houses} SET price_low=?, price_high=?, high_from=?, high_to=?, min_nights=? WHERE id=?',
                    [$this->number('low', 1, 99999) * 100, $this->number('high', 1, 99999) * 100, $this->number('from', 1, 12), $this->number('to', 1, 12), $this->number('min', 1, 30), (int)in('house', 4)]);
                return ['Precios guardados.'];
            case 'general':
                $m = in('email');
                if (!is_email($m)) throw new InvalidStay('Revisa el correo.');
                update_option('tordugest_email', $m);
                update_option('tordugest_redirect', in('redirect') === '1' ? 1 : 0);
                return ['Ajustes guardados.'];
        }
        throw new InvalidStay('Acción desconocida.');
    }

    private function message(string $title, string $text, int $code): void
    {
        status_header($code);
        $this->page('mensaje', $title, compact('text'));
    }

    /** Fotos de una casa: assets/fotos/<casa>-1.jpg, -2.jpg… */
    private function photos(string $slug): array
    {
        $r = [];
        foreach (glob($this->dir . "/assets/fotos/$slug-*.jpg") ?: [] as $f) $r[] = $this->assets . 'fotos/' . basename($f);
        return $r;
    }

    private function page(string $view, string $title, array $vars = []): void
    {
        header('Content-Type: text/html; charset=utf-8');
        $b = $this->b;
        $assets = $this->assets;
        $isOwner = current_user_can('manage_options');
        $flash = null;
        if ($isOwner && ($flash = get_transient('tordugest_flash_' . get_current_user_id()))) delete_transient('tordugest_flash_' . get_current_user_id());
        extract($vars, EXTR_SKIP);
        ob_start();
        require $this->dir . "/views/$view.php";
        $body = ob_get_clean();
        require $this->dir . '/views/layout.php';
    }
}
