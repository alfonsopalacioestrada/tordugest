<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

class UserError extends \RuntimeException {}
final class NotAvailable extends UserError {}
final class InvalidStay extends UserError {}

/** Reglas de reserva: precio, disponibilidad, solicitudes, confirmación y cancelación. */
final class Booking
{
    public function houses(): array { return Db::all('SELECT * FROM {houses} ORDER BY id'); }
    public function house(int $id): ?array { return Db::row('SELECT * FROM {houses} WHERE id=?', [$id]); }
    public function houseBySlug(string $slug): ?array { return Db::row('SELECT * FROM {houses} WHERE slug=?', [$slug]); }
    public function stay(int $id): ?array { return Db::row('SELECT * FROM {stays} WHERE id=?', [$id]); }

    /** Fecha => id de estancia de las noches ocupadas en [from, to). */
    public function taken(int $house, string $from, string $to): array
    {
        return array_map('intval', array_column(Db::all('SELECT date, stay_id FROM {nights} WHERE house_id=? AND date>=? AND date<? ORDER BY date', [$house, $from, $to]), 'stay_id', 'date'));
    }

    public static function nightPrice(array $h, string $date): int
    {
        $m = (int)substr($date, 5, 2);
        $a = (int)$h['high_from'];
        $z = (int)$h['high_to'];
        $high = $a <= $z ? ($m >= $a && $m <= $z) : ($m >= $a || $m <= $z);
        return (int)($high ? $h['price_high'] : $h['price_low']);
    }

    /** Devuelve ['nights' => n, 'total' => céntimos] o lanza el motivo por el que no se puede. */
    public function quote(array $h, string $in, string $out, int $guests): array
    {
        $this->check($h, $in, $out, $guests);
        $n = Dates::nights($in, $out);
        if (count($n) < (int)$h['min_nights']) throw new InvalidStay(t('La estancia mínima es de %s noches.', $h['min_nights']));
        if ($this->taken((int)$h['id'], $in, $out)) throw new NotAvailable(t('Alguna de esas noches ya está ocupada.'));
        $total = 0;
        foreach ($n as $d) $total += self::nightPrice($h, $d);
        return ['nights' => count($n), 'total' => $total];
    }

    private function check(array $h, string $in, string $out, ?int $guests): void
    {
        if (!Dates::valid($in) || !Dates::valid($out) || $out <= $in) throw new InvalidStay(t('Revisa las fechas de entrada y salida.'));
        if ($in < Dates::today()) throw new InvalidStay(t('La fecha de entrada ya ha pasado.'));
        if ($out > Dates::add(Dates::today(), 730)) throw new InvalidStay(t('Solo se admiten reservas a dos años vista.'));
        if ($guests !== null && ($guests < 1 || $guests > (int)$h['capacity'])) throw new InvalidStay(t('%s admite de 1 a %s personas.', $h['name'], $h['capacity']));
    }

    /** Solicitud desde la web. No ocupa noches hasta que el propietario la confirma. */
    public function request(array $h, string $in, string $out, int $guests, array $who): int
    {
        return Db::write(function () use ($h, $in, $out, $guests, $who) {
            $q = $this->quote($h, $in, $out, $guests);
            $id = $this->insert((int)$h['id'], 'web', 'pending', $in, $out, $guests, $q['total'], $who);
            // Sin la columna (si no se pudo crear) la solicitud entra igual y el correo saldrá en español.
            if (Lang::$en && Db::hasLang()) Db::run("UPDATE {stays} SET lang='en' WHERE id=?", [$id]);
            return $id;
        });
    }

    /** Reserva por teléfono o bloqueo de fechas. Ocupa las noches al momento. */
    public function add(array $h, string $source, string $in, string $out, ?int $guests, ?int $total, array $who): int
    {
        if (!in_array($source, ['manual', 'block'], true)) throw new InvalidStay('Tipo de reserva no válido.');
        return Db::write(function () use ($h, $source, $in, $out, $guests, $total, $who) {
            $this->check($h, $in, $out, $guests);
            $id = $this->insert((int)$h['id'], $source, 'confirmed', $in, $out, $guests, $total, $who);
            $this->occupy($id);
            return $id;
        });
    }

    public function confirm(int $id): void
    {
        Db::write(function () use ($id) {
            $s = $this->stay($id);
            if (!$s || $s['status'] !== 'pending') throw new InvalidStay('Esa solicitud ya no está pendiente.');
            // created_at pasa a ser el momento desde el que ocupa y se envía a los canales.
            Db::run("UPDATE {stays} SET status='confirmed', created_at=? WHERE id=?", [Dates::now(), $id]);
            $this->occupy($id);
        });
    }

    /** Las reservas de Airbnb y Booking se cancelan en su plataforma, nunca aquí. */
    public function cancel(int $id): void
    {
        Db::write(function () use ($id) {
            $s = $this->stay($id);
            if (!$s || $s['status'] === 'cancelled') throw new InvalidStay('Esa reserva ya está cancelada.');
            if (in_array($s['source'], ['airbnb', 'booking'], true)) throw new InvalidStay('Cancélala en ' . ucfirst($s['source']) . '; aquí se liberará sola.');
            $this->release($id);
            $this->refill((int)$s['house_id']);
        });
    }

    public function release(int $id): void
    {
        Db::run('DELETE FROM {nights} WHERE stay_id=?', [$id]);
        Db::run("UPDATE {stays} SET status='cancelled', created_at=? WHERE id=?", [Dates::now(), $id]);
    }

    /** Ocupa todas las noches o ninguna. */
    private function occupy(int $id): void
    {
        $s = $this->stay($id);
        foreach (Dates::nights($s['checkin'], $s['checkout']) as $d) {
            if (Db::run('INSERT IGNORE INTO {nights}(house_id,date,stay_id) VALUES(?,?,?)', [(int)$s['house_id'], $d, $id]) !== 1) {
                throw new NotAvailable('Alguna de esas noches ya está ocupada.');
            }
        }
    }

    /**
     * Da a cada estancia confirmada las noches que le falten y estén libres. Una reserva que llega de
     * un canal ya existe aunque choque con otra: se guarda igual y las noches que falten son el conflicto.
     */
    public function refill(int $house): void
    {
        // Los bloqueos repetidos ceden sus noches a las reservas reales y se quedan con las que sobren.
        $held = array_column(Db::all('SELECT s.id, count(*) c FROM {stays} s JOIN {nights} n ON n.stay_id=s.id WHERE s.house_id=? AND s.echo>0 GROUP BY s.id', [$house]), 'c', 'id');
        foreach ($held as $id => $c) Db::run('DELETE FROM {nights} WHERE stay_id=?', [(int)$id]);
        foreach (Db::all("SELECT * FROM {stays} WHERE house_id=? AND status='confirmed' AND checkout>=? ORDER BY echo>0, id", [$house, Dates::today()]) as $s) {
            $got = 0;
            foreach (Dates::nights($s['checkin'], $s['checkout']) as $d) {
                $got += Db::run('INSERT IGNORE INTO {nights}(house_id,date,stay_id) VALUES(?,?,?)', [$house, $d, (int)$s['id']]);
            }
            // Cambia lo que tapa a un bloqueo repetido: desde ahora se vigila si el canal lo mantiene.
            if ((int)$s['echo'] > 0 && $got !== (int)($held[$s['id']] ?? 0)) Db::run('UPDATE {stays} SET created_at=? WHERE id=?', [Dates::now(), (int)$s['id']]);
        }
    }

    /** Estancias reales que no han conseguido todas sus noches: hay dos reservas para la misma noche. */
    public function conflicts(): array
    {
        $r = Db::all("SELECT s.*, h.name house FROM {stays} s JOIN {houses} h ON h.id=s.house_id
            WHERE s.status='confirmed' AND s.echo=0 AND s.checkout>?
              AND (SELECT count(*) FROM {nights} n WHERE n.stay_id=s.id) < DATEDIFF(s.checkout, s.checkin) ORDER BY s.checkin", [Dates::today()]);
        foreach ($r as &$s) {
            $s['against'] = Db::all('SELECT DISTINCT o.id, o.source, o.checkin, o.checkout FROM {nights} n JOIN {stays} o ON o.id=n.stay_id
                WHERE n.house_id=? AND n.date>=? AND n.date<? AND o.id<>?', [(int)$s['house_id'], $s['checkin'], $s['checkout'], (int)$s['id']]);
        }
        return $r;
    }

    private function insert(int $house, string $source, string $status, string $in, string $out, ?int $guests, ?int $total, array $who): int
    {
        Db::run("INSERT INTO {stays}(house_id,source,status,checkin,checkout,guests,total,name,email,phone,notes,summary,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,'',?)",
            [$house, $source, $status, $in, $out, $guests, $total, $who['name'] ?? '', $who['email'] ?? '', $who['phone'] ?? '', $who['notes'] ?? '', Dates::now()]);
        return Db::id();
    }
}
