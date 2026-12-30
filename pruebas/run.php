<?php
namespace Tordugest;
$_SERVER['HTTP_HOST']='127.0.0.1:8098'; require '/home/user/wp/wp-load.php';
global $wpdb, $net; $wpdb->prefix = 'test_';
$pass = 0; $fail = 0;
function ok(bool $c, string $m): void { global $pass, $fail; $c ? $pass++ : $fail++; if (!$c) echo "FALLA: $m\n"; }
function throws(string $cls, callable $f, string $m): void { try { $f(); ok(false, $m); } catch (\Throwable $e) { ok($e instanceof $cls, $m . ' -> ' . get_class($e) . ' ' . $e->getMessage()); } }
$D = function (int $n) { return Dates::add(Dates::today(), $n); };
$ev = function ($uid, $a, $b, $s = 'Reserved') { return "BEGIN:VEVENT\r\nUID:$uid\r\nDTSTART;VALUE=DATE:" . str_replace('-', '', $a) . "\r\nDTEND;VALUE=DATE:" . str_replace('-', '', $b) . "\r\nSUMMARY:$s\r\nEND:VEVENT\r\n"; };
$cal = function (...$e) { return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n" . implode('', $e) . "END:VCALENDAR\r\n"; };

function reset_db(): void { foreach (['houses','stays','nights','channels'] as $t) Db::run("DROP TABLE IF EXISTS {" . $t . "}"); Db::install(); }
function fresh(): array {
    global $net; $net = ['airbnb' => null, 'booking' => null];
    reset_db(); $b = new Booking(); Db::run("UPDATE {channels} SET import_url='x' WHERE house_id=1");
    $s = new Sync($b, function ($c, $u) { global $net; if ($net[$c] === null) throw new \RuntimeException('caído'); return $net[$c]; });
    return [null, $b, $s, $b->house(1)];
}
$tok = function ($db, $c) { return Db::value("SELECT token FROM {channels} WHERE house_id=1 AND name=?", [$c]); };
$who = ['name' => 'Ana', 'email' => 'a@example.com'];

// Precio
[$db, $b, $s, $h] = fresh();
ok(Booking::nightPrice($h, '2027-05-31') === 20000 && Booking::nightPrice($h, '2027-06-01') === 26000 && Booking::nightPrice($h, '2027-10-31') === 26000 && Booking::nightPrice($h, '2027-11-01') === 20000, 'temporadas');
$y = (int)date('Y') + 1;
ok($b->quote($h, "$y-05-30", "$y-06-02", 6)['total'] === 66000, 'estancia a caballo de temporada');
throws(InvalidStay::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { $b->quote($h, $D(5), $D(7), 7); }, 'aforo');
throws(InvalidStay::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { $b->quote($h, $D(-1), $D(2), 2); }, 'pasado');
throws(InvalidStay::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { $b->quote($h, $D(5), $D(5), 2); }, 'cero noches');
throws(InvalidStay::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { $b->quote($h, '2027-02-30', '2027-03-04', 2); }, 'fecha imposible');

// Solicitudes y doble reserva
$r1 = $b->request($h, $D(10), $D(13), 4, $who); $r2 = $b->request($h, $D(12), $D(15), 4, $who);
ok($b->taken(1, $D(0), $D(30)) === [], 'una solicitud no ocupa');
$b->confirm($r1); ok(count($b->taken(1, $D(0), $D(30))) === 3, 'confirmada ocupa 3 noches');
throws(NotAvailable::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { $b->confirm($r2); }, 'no confirma sobre ocupado');
ok($b->stay($r2)['status'] === 'pending' && count($b->taken(1, $D(0), $D(30))) === 3, 'el fallo no deja restos');
$b->add($h, 'manual', $D(13), $D(14), 2, null, $who); ok(true, 'entrada el día de salida');
ok($b->taken(2, $D(0), $D(30)) === [], 'la otra casa no se ve afectada');
$b->cancel($r1); ok(count($b->taken(1, $D(0), $D(30))) === 1, 'cancelar libera');

// Importación
[$db, $b, $s, $h] = fresh();
$net['airbnb'] = $cal($ev('uid-airbnb', $D(20), $D(23))); $net['booking'] = $cal();
$s->all(); ok(count($b->taken(1, $D(0), $D(40))) === 3, 'importa de Airbnb');
throws(NotAvailable::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { $b->quote($h, $D(22), $D(24), 2); }, 'la web lo ve ocupado');
ok(strpos($s->feed($tok($db, 'airbnb')), str_replace('-', '', $D(20))) === false, 'no devuelve a Airbnb lo suyo');
$f = $s->feed($tok($db, 'booking')); ok(strpos($f, str_replace('-', '', $D(20))) !== false && strpos($f, 'uid-airbnb') === false && strpos($f, 'Reserved') === false, 'lo envía a Booking sin datos');
ok(count(Ical::parse($f)) === 1, 'el calendario propio es legible');
ok($s->feed('no-existe') === null, 'token desconocido');
$net['airbnb'] = null; $s->all(); ok(count($b->taken(1, $D(0), $D(40))) === 3, 'si Airbnb cae se conserva');
$net['airbnb'] = substr($cal($ev('uid-airbnb', $D(20), $D(23))), 0, 60); $s->all(); ok(count($b->taken(1, $D(0), $D(40))) === 3, 'calendario cortado se rechaza');
ok((int)Db::value("SELECT failures FROM {channels} WHERE house_id=1 AND name='airbnb'") === 2, 'cuenta fallos');
$net['airbnb'] = $cal($ev('uid-airbnb', $D(21), $D(25))); $s->all(); ok(array_keys($b->taken(1, $D(0), $D(40))) === Dates::nights($D(21), $D(25)), 'cambio de fechas');
$net['airbnb'] = $cal(); $s->all(); ok($b->taken(1, $D(0), $D(40)) === [], 'cancelación en Airbnb libera');

// Cambio de identificador conserva datos
$net['booking'] = $cal($ev('b1', $D(5), $D(8), 'CLOSED - Not available')); $s->all();
Db::run("UPDATE {stays} SET name=? WHERE uid='b1'", ["Lu'is 100% ¿{stays}? \\"]);
$net['booking'] = $cal($ev('b2', $D(5), $D(9), 'CLOSED - Not available')); $s->all();
$x = Db::row("SELECT * FROM {stays} WHERE uid='b2'"); ok($x && $x['name'] === "Lu'is 100% ¿{stays}? \\" && $x['checkout'] === $D(9) && count($b->taken(1, $D(0), $D(40))) === 4, 'identificador nuevo, mismo huésped');

// Doble reserva real entre canales
$net['airbnb'] = $cal($ev('a9', $D(7), $D(11))); $s->all();
ok(count($b->conflicts()) === 1 && $b->conflicts()[0]['uid'] === 'a9', 'avisa del choque');
ok(count($b->taken(1, $D(0), $D(40))) === 6, 'y bloquea todas las noches de ambas');
$net['booking'] = $cal(); $s->all(); ok($b->conflicts() === [] && array_keys($b->taken(1, $D(0), $D(40))) === Dates::nights($D(7), $D(11)), 'el choque se resuelve al cancelar una');

// Rebote entre canales
[$db, $b, $s, $h] = fresh();
$net['airbnb'] = $cal(); $net['booking'] = $cal(); $m = $b->add($h, 'manual', $D(3), $D(6), 2, null, $who);
$old = function ($min) { Db::run('UPDATE {stays} SET created_at=created_at - INTERVAL ' . (int)$min . ' MINUTE'); Db::run('UPDATE {channels} SET last_read_by_channel=last_read_by_channel - INTERVAL ' . (int)$min . ' MINUTE'); };
$s->feed($tok($db, 'booking')); $old(60);
$net['booking'] = $cal($ev('eco', $D(3), $D(6), 'CLOSED - Not available')); $s->all();
ok($b->conflicts() === [], 'un rebote no es un choque'); $b->cancel($m);
ok(strpos($s->feed($tok($db, 'airbnb')), str_replace('-', '', $D(3))) === false, 'el rebote no se reenvía');
ok(count($b->taken(1, $D(0), $D(10))) === 3, 'pero la web lo respeta hasta que desaparezca');
$net['booking'] = $cal(); $s->all(); ok($b->taken(1, $D(0), $D(10)) === [], 'y se limpia solo');
$net['airbnb'] = $cal($ev('tordugest-abc', $D(3), $D(6))); $s->all(); ok($b->taken(1, $D(0), $D(10)) === [], 'ignora sus propios eventos');

// Mismas noches vendidas en las dos plataformas antes de que Booking leyera nuestro calendario
[$db, $b, $s, $h] = fresh();
$net['airbnb'] = $cal($ev('a1', $D(3), $D(6))); $net['booking'] = $cal($ev('b1', $D(3), $D(6), 'CLOSED - Not available')); $s->all();
ok(count($b->conflicts()) === 1, 'doble reserva con fechas idénticas');

// Lo tomamos por repetido, el original se cancela y Booking lo mantiene tras leernos: es real y se envía a Airbnb
[$db, $b, $s, $h] = fresh(); $net['airbnb'] = $cal(); $net['booking'] = $cal();
$m = $b->add($h, 'block', $D(3), $D(6), null, null, []); $s->feed($tok($db, 'booking')); $old(60);
$net['booking'] = $cal($ev('b7', $D(3), $D(6), 'CLOSED - Not available')); $s->all(); $b->cancel($m); $old(60);
$s->feed($tok($db, 'booking')); $old(5); $s->all();
ok(strpos($s->feed($tok($db, 'airbnb')), str_replace('-', '', $D(3))) !== false, 'un falso repetido acaba enviándose');

// Bloqueo: llega a los dos canales y desaparece al quitarlo
[$db, $b, $s, $h] = fresh(); $m = $b->add($h, 'block', $D(8), $D(10), null, null, []);
$both = function () use ($s, $tok, $D) { $r = 0; foreach (['airbnb', 'booking'] as $c) $r += strpos($s->feed($tok(null, $c)), str_replace('-', '', $D(8))) !== false ? 1 : 0; return $r; };
ok($both() === 2, 'el bloqueo se envía a Airbnb y a Booking'); $b->cancel($m); ok($both() === 0, 'y se retira de ambos');

// Un canal con varias reservas llega vacío de golpe
[$db, $b, $s, $h] = fresh(); $net['booking'] = $cal(); $net['airbnb'] = $cal($ev('a1', $D(3), $D(6)), $ev('a2', $D(8), $D(9))); $s->all();
$net['airbnb'] = $cal(); $s->all(); ok(count($b->taken(1, $D(0), $D(40))) === 4, 'vacío repentino: se conservan');
update_option('tordugest_empty_1_airbnb', time() - 3700, false); $s->all(); ok($b->taken(1, $D(0), $D(40)) === [], 'si sigue vacío una hora después, se liberan');

// Lector
throws(\RuntimeException::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { Ical::parse('<html>'); }, 'html');
throws(\RuntimeException::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { Ical::parse($cal($ev('a', $D(3), $D(3)))); }, 'sin noches');
throws(\RuntimeException::class, function () use (&$b, &$h, &$D, &$cal, &$ev, &$r2) { Ical::parse($cal("BEGIN:VEVENT\r\nUID:q\r\nDTSTART:20270101\r\nRRULE:FREQ=DAILY\r\nEND:VEVENT\r\n")); }, 'repetidos');
ok(Ical::parse($cal("BEGIN:VEVENT\r\nUID:largo\r\n -uid\r\nDTSTART;TZID=\"a:b\":20270101T160000\r\nDTEND:20270103T100000Z\r\nEND:VEVENT\r\n"))[0] === ['uid' => 'largo-uid', 'summary' => '', 'start' => '2027-01-01', 'end' => '2027-01-03'], 'líneas partidas y horas');

// Direcciones admitidas
ok(Sync::urlOk('airbnb', 'https://www.airbnb.es/calendar/ical/1.ics?s=x') && Sync::urlOk('airbnb', 'https://www.airbnb.co.uk/x.ics') && Sync::urlOk('booking', 'https://ical.booking.com/v1/export?t=x'), 'válidas');
foreach (['http://www.airbnb.es/x', 'https://airbnb.es.evil.com/x', 'https://evilairbnb.com/x', 'https://127.0.0.1/x', 'https://u@airbnb.es/x', 'file:///etc/passwd'] as $u) ok(!Sync::urlOk('airbnb', $u), "rechaza $u");

// Doce confirmaciones simultáneas de las mismas noches, en procesos distintos
reset_db(); $b = new Booking(); $h = $b->house(1); $ps = [];
for ($i = 0; $i < 12; $i++) $ids[] = $b->request($h, $D(10), $D(14), 2, $who);
foreach ($ids as $id) $ps[] = proc_open('exec ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/one.php') . ' ' . $id, [1 => ['pipe', 'w']], $pp[]);
$out = []; foreach ($ps as $i => $p) { $out[] = trim(stream_get_contents($pp[$i][1])); proc_close($p); }
$n = array_count_values($out); ok(($n['si'] ?? 0) === 1 && ($n['ocupada'] ?? 0) === 11 && count($b->taken(1, $D(0), $D(30))) === 4, 'solo una de 12 gana: ' . json_encode($n));
echo "$pass comprobaciones correctas, $fail fallos\n"; exit($fail ? 1 : 0);
