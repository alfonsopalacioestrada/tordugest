<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

/** Sincronización de calendarios con Airbnb y Booking.com. */
final class Sync
{
    const HOSTS = [
        'airbnb' => '/^([a-z0-9-]+\.)*airbnb\.([a-z]{2,3}|(com|co)\.[a-z]{2})$/D',
        'booking' => '/^([a-z0-9-]+\.)*booking\.com$/D',
    ];
    /** Margen para que un canal refleje en su calendario lo que acaba de leer del nuestro. */
    const GRACE = 1800;
    private $b;
    private $fetch;

    public function __construct(Booking $b, ?callable $fetch = null)
    {
        $this->b = $b;
        $this->fetch = $fetch ?: [self::class, 'download'];
    }

    public static function urlOk(string $channel, string $url): bool
    {
        $p = parse_url($url) ?: [];
        return ($p['scheme'] ?? '') === 'https' && !isset($p['user']) && (($p['port'] ?? 443) === 443)
            && isset(self::HOSTS[$channel]) && preg_match(self::HOSTS[$channel], strtolower($p['host'] ?? '')) === 1;
    }

    public static function download(string $channel, string $url): string
    {
        for ($hop = 0; $hop < 4; $hop++) {
            if (!self::urlOk($channel, $url)) throw new \RuntimeException('La dirección no es de ' . ucfirst($channel));
            $body = '';
            $c = curl_init($url);
            curl_setopt_array($c, [CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_USERAGENT => 'Tordugest/1.0', CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body) {
                    $body .= $chunk;
                    return strlen($body) > 2000000 ? 0 : strlen($chunk);
                }]);
            $ok = curl_exec($c);
            $error = curl_error($c);
            $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
            $next = curl_getinfo($c, CURLINFO_REDIRECT_URL);
            curl_close($c);
            if ($ok === false) throw new \RuntimeException('No se pudo descargar: ' . $error);
            if ($code >= 300 && $code < 400 && $next) { $url = $next; continue; }
            if ($code !== 200) throw new \RuntimeException("El canal respondió con el error $code");
            return $body;
        }
        throw new \RuntimeException('Demasiadas redirecciones');
    }

    /** Resultado por casa y canal: 'ok' o el error. */
    public function all(?int $house = null): array
    {
        $out = [];
        foreach (Db::all("SELECT * FROM {channels} WHERE import_url<>'' ORDER BY house_id, name") as $c) {
            $hid = (int)$c['house_id'];
            if ($house !== null && $hid !== $house) continue;
            $key = $this->b->house($hid)['name'] . ' / ' . ucfirst($c['name']);
            try {
                $events = Ical::parse(call_user_func($this->fetch, $c['name'], $c['import_url']));
                $this->guardEmpty($c, $events);
                Db::write(function () use ($hid, $c, $events) { $this->apply($hid, $c['name'], $events, $c['last_read_by_channel']); });
                $out[$key] = 'ok';
            } catch (\Throwable $e) {
                // Si falla, se conservan las reservas que ya se conocían.
                Db::run('UPDATE {channels} SET last_error=?, failures=failures+1 WHERE house_id=? AND name=?', [$e->getMessage(), $hid, $c['name']]);
                $out[$key] = 'error: ' . $e->getMessage();
            }
        }
        return $out;
    }

    private static function hit(array $s, array $e): bool { return $s['checkin'] < $e['end'] && $s['checkout'] > $e['start']; }

    /**
     * Si un canal con varias reservas se queda de golpe sin ninguna, puede ser un fallo suyo o un anuncio
     * pausado. No se liberan las noches hasta que siga vacío una hora después.
     */
    private function guardEmpty(array $c, array $events): void
    {
        $key = 'tordugest_empty_' . $c['house_id'] . '_' . $c['name'];
        $future = array_filter($events, function ($e) { return $e['end'] > Dates::today(); });
        $known = (int)Db::value("SELECT count(*) FROM {stays} WHERE house_id=? AND source=? AND status='confirmed' AND echo=0 AND checkout>?", [(int)$c['house_id'], $c['name'], Dates::today()]);
        if ($future || $known < 2) { delete_option($key); return; }
        $since = (int)get_option($key);
        if (!$since) update_option($key, $since = time(), false);
        if (time() - $since < HOUR_IN_SECONDS) throw new \RuntimeException("El calendario ha llegado vacío de repente y había $known reservas. Se conservan; compruébalo en la plataforma");
        delete_option($key);
    }

    private function apply(int $house, string $channel, array $events, ?string $lastRead): void
    {
        $today = Dates::today();
        $new = [];
        foreach ($events as $e) {
            // Nuestros propios bloqueos devueltos por el canal no son reservas.
            if ($e['end'] <= $today || strpos($e['uid'], 'tordugest-') === 0 || strpos($e['summary'], 'Tordugest') !== false) continue;
            $new['u' . $e['uid']] = $e;
        }
        $old = [];
        foreach (Db::all("SELECT * FROM {stays} WHERE house_id=? AND source=? AND status='confirmed' AND checkout>?", [$house, $channel, $today]) as $s) $old['u' . $s['uid']] = $s;
        $missing = array_diff_key($old, $new);
        $fresh = array_diff_key($new, $old);

        // Booking.com puede cambiar el identificador al editar una reserva. Si una que falta encaja
        // con una sola nueva, y al revés, es la misma: se conservan los datos del huésped.
        foreach ($missing as $k => $s) {
            $c = array_filter($fresh, function ($e) use ($s) { return self::hit($s, $e); });
            if (count($c) !== 1) continue;
            $e = reset($c);
            if (count(array_filter($missing, function ($o) use ($e) { return self::hit($o, $e); })) !== 1) continue;
            Db::run('UPDATE {stays} SET uid=? WHERE id=?', [$e['uid'], (int)$s['id']]);
            $old['u' . $e['uid']] = $s;
            unset($missing[$k], $fresh['u' . $e['uid']]);
        }
        foreach ($missing as $s) $this->b->release((int)$s['id']);
        foreach ($new as $k => $e) {
            if (!isset($old[$k])) continue;
            $s = $old[$k];
            if ($s['checkin'] !== $e['start'] || $s['checkout'] !== $e['end'] || $s['summary'] !== $e['summary']) {
                Db::run('UPDATE {stays} SET checkin=?, checkout=?, summary=?, created_at=? WHERE id=?', [$e['start'], $e['end'], $e['summary'], Dates::now(), (int)$s['id']]);
                Db::run('DELETE FROM {nights} WHERE stay_id=? AND (date<? OR date>=?)', [(int)$s['id'], $e['start'], $e['end']]);
            }
        }
        // Si un bloqueo repetido sigue en el canal después de que este leyera un calendario nuestro que ya
        // no lo incluye, no era una repetición: es una reserva real y hay que enviarla al otro canal.
        if ($lastRead !== null) {
            Db::run("UPDATE {stays} SET echo=0, created_at=? WHERE house_id=? AND source=? AND status='confirmed' AND echo>0
                AND created_at < ? AND EXISTS (SELECT 1 FROM {nights} n WHERE n.stay_id={stays}.id)",
                [Dates::now(), $house, $channel, gmdate('Y-m-d H:i:s', strtotime($lastRead . ' UTC') - self::GRACE)]);
        }
        foreach ($fresh as $e) {
            Db::run("INSERT INTO {stays}(house_id,source,status,checkin,checkout,uid,summary,echo,name,email,phone,notes,created_at) VALUES(?,?,'confirmed',?,?,?,?,?,'','','','',?)",
                [$house, $channel, $e['start'], $e['end'], $e['uid'], $e['summary'], $this->looksLikeEcho($house, $channel, $e, $lastRead) ? 1 : 0, Dates::now()]);
        }
        $this->b->refill($house);
        Db::run('UPDATE {channels} SET last_ok=?, last_error=NULL, failures=0 WHERE house_id=? AND name=?', [Dates::now(), $house, $channel]);
    }

    /**
     * Un «no disponible» genérico es el canal repitiendo un bloqueo nuestro solo si todas sus noches
     * estaban en el calendario que ese canal ya nos había leído. Si no lo había leído, es una reserva real. Se marca para revisar y no se reenvía, para que no rebote sin fin entre canales.
     */
    private function looksLikeEcho(int $house, string $channel, array $e, ?string $lastRead): bool
    {
        if ($lastRead === null || !self::generic($e['summary'])) return false;
        $sent = [];
        // Cuentan también las cancelaciones que ese canal aún no ha podido leer: sigue mostrando el bloqueo viejo.
        foreach (Db::all("SELECT checkin, checkout FROM {stays} WHERE house_id=? AND source<>? AND echo=0 AND checkin<? AND checkout>?
              AND ((status='confirmed' AND created_at<=?) OR (status='cancelled' AND created_at>=?))",
            [$house, $channel, $e['end'], $e['start'], $lastRead, gmdate('Y-m-d H:i:s', strtotime($lastRead . ' UTC') - self::GRACE)]) as $s) $sent += array_flip(Dates::nights($s['checkin'], $s['checkout']));
        foreach (Dates::nights($e['start'], $e['end']) as $d) if (!isset($sent[$d])) return false;
        return true;
    }

    /** Textos que usan los canales tanto para bloqueos como, en Booking.com, para reservas. */
    public static function generic(string $summary): bool { return (bool)preg_match('/not available|closed|no disponible|blocked/i', $summary); }

    /** Calendario que lee un canal: todo lo ocupado menos lo que ese mismo canal nos envió. */
    public function feed(string $token): ?string
    {
        $c = Db::row('SELECT * FROM {channels} WHERE token=?', [$token]);
        if (!$c) return null;
        $events = [];
        foreach (Db::all("SELECT * FROM {stays} WHERE house_id=? AND source<>? AND status='confirmed' AND echo=0 AND checkout>? ORDER BY checkin", [(int)$c['house_id'], $c['name'], Dates::today()]) as $s) {
            $events[] = ['uid' => 'tordugest-' . substr(hash('sha256', $token . '|' . $s['id']), 0, 32), 'start' => $s['checkin'], 'end' => $s['checkout']];
        }
        // Si lo abre el propietario en su navegador no cuenta como lectura del canal.
        if (!is_user_logged_in()) Db::run('UPDATE {channels} SET last_read_by_channel=? WHERE house_id=? AND name=?', [Dates::now(), (int)$c['house_id'], $c['name']]);
        return Ical::build($events);
    }
}
