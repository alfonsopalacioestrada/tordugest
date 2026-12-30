<?php
/** Simula Airbnb y Booking leyendo y publicando calendarios a destiempo, con reservas, bloqueos y cancelaciones al azar. */
namespace Tordugest;
$_SERVER['HTTP_HOST'] = '127.0.0.1:8098'; require '/home/user/wp/wp-load.php'; $first = (int)($argv[1] ?? 1); $runs = (int)($argv[2] ?? 60); $GLOBALS['wpdb']->prefix = "sim{$first}_"; $GLOBALS['wpdb']->options = 'o' . $first; $GLOBALS['wpdb']->query("CREATE TABLE IF NOT EXISTS o$first LIKE mod_options"); wp_suspend_cache_addition(true); wp_cache_flush();

final class Plat {
    public $n, $own = [], $blocked = [], $echo, $seq = 0;
    function __construct($n, $echo) { $this->n = $n; $this->echo = $echo; }
    function read(string $ics) { $this->blocked = []; foreach (Ical::parse($ics) as $e) if ($e['start'] > '2001') $this->blocked[] = [$e['start'], $e['end']]; }
    function publish(): string {
        $o = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"; $r = $this->own; if ($this->echo) foreach ($this->blocked as $b) $r['eco' . $b[0] . $b[1]] = $b;
        foreach ($r as $u => $b) { $real = strpos($u, 'eco') !== 0; $s = $this->n === 'booking' ? 'CLOSED - Not available' : ($real ? 'Reserved' : 'Airbnb (Not available)');
            $o .= "BEGIN:VEVENT\r\nUID:{$this->n}-$u\r\nDTSTART;VALUE=DATE:" . str_replace('-', '', $b[0]) . "\r\nDTEND;VALUE=DATE:" . str_replace('-', '', $b[1]) . "\r\nSUMMARY:$s\r\nEND:VEVENT\r\n"; }
        return $o . "END:VCALENDAR\r\n";
    }
    function free($a, $z) { foreach (array_merge($this->own, $this->blocked) as $b) if ($b[0] < $z && $b[1] > $a) return false; return true; }
}
$bad = 0; $real = 0; $warned = 0; $silent = 0; $false = 0; $ops = 0; $asked = 0; $none = 0;
for ($seed = $first; $seed < $first + $runs; $seed++) {
    mt_srand($seed); foreach (['houses', 'stays', 'nights', 'channels'] as $t) Db::run('DROP TABLE IF EXISTS {' . $t . '}'); Db::install(); foreach (['airbnb', 'booking'] as $n) delete_option("tordugest_empty_1_$n");
    Db::run("UPDATE {channels} SET import_url='x' WHERE house_id=1"); $b = new Booking(); $h = $b->house(1);
    $P = ['airbnb' => new Plat('airbnb', $seed % 2 === 0), 'booking' => new Plat('booking', $seed % 3 !== 0)];
    $s = new Sync($b, function ($c) use (&$P) { return $P[$c]->publish(); });
    $tok = array_column(Db::all('SELECT name, token FROM {channels} WHERE house_id=1'), 'token', 'name'); $mine = [];
    // Reloj simulado: cada paso separa un minuto los sellos de tiempo guardados
    $age = function () { Db::run('UPDATE {stays} SET created_at=created_at - INTERVAL 40 MINUTE'); Db::run('UPDATE {channels} SET last_read_by_channel=last_read_by_channel - INTERVAL 40 MINUTE, last_ok=last_ok - INTERVAL 40 MINUTE'); foreach (['airbnb', 'booking'] as $n) if ($o = get_option("tordugest_empty_1_$n")) { global $first; update_option("tordugest_empty_1_$n", $o - 2400, false); } };
    $truth = function () use (&$P, &$mine) { $u = []; foreach (array_merge(array_values($P['airbnb']->own), array_values($P['booking']->own), array_values($mine)) as $r) foreach (Dates::nights($r[0], $r[1]) as $d) $u[$d] = ($u[$d] ?? 0) + 1; ksort($u); return $u; };
    $double = [];
    for ($i = 0; $i < 60; $i++) {
        $ops++; $age(); $a = Dates::add(Dates::today(), mt_rand(3, 45)); $z = Dates::add($a, mt_rand(1, 6)); $p = $P[mt_rand(0, 1) ? 'airbnb' : 'booking'];
        switch (mt_rand(0, 8)) {
            case 0: case 1: if ($p->free($a, $z)) $p->own['r' . ++$p->seq] = [$a, $z]; break;
            case 2: if ($p->own) unset($p->own[array_rand($p->own)]); break;
            case 3: try { $mine[$b->add($h, mt_rand(0, 1) ? 'block' : 'manual', $a, $z, 2, null, [])] = [$a, $z]; } catch (NotAvailable $e) {} break;
            case 4: if ($mine) { $k = array_rand($mine); $b->cancel($k); unset($mine[$k]); } break;
            case 5: case 6: $s->all(); break;
            default: $p->read($s->feed($tok[$p->n]));
        }
        $age();
        // ¿Hay ya una doble reserva real conocida por Tordugest? Se comprueba tras sincronizar.
        if ($i % 10 === 9) { $s->all(); $dbl = array_filter($truth(), function ($n) { return $n > 1; }); $c = $b->conflicts(); $ec = Db::all("SELECT * FROM {stays} WHERE echo>0 AND status='confirmed'");
            if ($dbl) { $real++; if ($c) $warned++; else { $silent++; $soft = 0; foreach ($ec as $x) foreach (Dates::nights($x['checkin'], $x['checkout']) as $q) if (isset($dbl[$q])) $soft = 1; $none += 1 - $soft; if (getenv('V')) echo "semilla $seed paso $i sin aviso claro; ecos " . count($ec) . "\n"; } } elseif ($c) $false++; }
    }
    // Reposo: todo el mundo lee varias veces y debe quedar exactamente la realidad
    for ($k = 0; $k < 5; $k++) { $age(); $s->all(); $age(); foreach ($P as $p) $p->read($s->feed($tok[$p->n])); }
    // El propietario atiende los avisos: si en la plataforma no hay huésped, pulsa el botón
    foreach ($b->conflicts() as $c) if (Sync::generic($c['summary']) && strpos($c['uid'], '-eco') !== false) { $asked++; Db::run('UPDATE {stays} SET echo=2 WHERE id=?', [(int)$c['id']]); $b->refill(1); }
    for ($k = 0; $k < 4; $k++) { $age(); $s->all(); $age(); foreach ($P as $p) $p->read($s->feed($tok[$p->n])); }
    $s->all(); $t = $truth(); $got = array_keys($b->taken(1, Dates::today(), '2100-01-01'));
    $ok = $got === array_keys($t);
    foreach ($P as $n => $p) { $known = []; foreach (array_merge(array_values($p->own), $p->blocked) as $r) foreach (Dates::nights($r[0], $r[1]) as $d) $known[$d] = 1; ksort($known); if (array_keys($known) !== array_keys($t)) $ok = false; }
    if (!$ok) { $bad++; echo "semilla $seed: noches distintas. Sobran: " . implode(',', array_diff($got, array_keys($t))) . ' Faltan: ' . implode(',', array_diff(array_keys($t), $got)) . "\n"; if (getenv('V')) { foreach (Db::all("SELECT id,source,status,echo,checkin,checkout,uid,created_at FROM {stays} WHERE status='confirmed'") as $x) echo implode(' ', $x), "\n"; foreach ($P as $p) echo $p->n, json_encode([$p->own, $p->blocked]), "\n"; echo json_encode(array_values($mine)), "\n"; } }
}
echo "$runs simulaciones, $ops operaciones. Con noches incorrectas al final: $bad. Momentos con doble reserva real: $real; avisados: $warned; solo aviso suave: $silent (sin ninguno: $none); falsas alarmas: $false. Avisos finales que resolvió el propietario: $asked\n";
