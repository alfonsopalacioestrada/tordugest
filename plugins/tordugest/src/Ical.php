<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

final class Ical
{
    /**
     * Devuelve [['uid','summary','start','end'], ...]. Rechaza el calendario entero si algo no se
     * entiende: la lista se trata como completa, y omitir un evento reabriría noches vendidas.
     */
    public static function parse(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $text = preg_replace('/\r?\n[ \t]/', '', $text);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $text)), 'strlen'));
        if (!$lines || strtoupper($lines[0]) !== 'BEGIN:VCALENDAR' || strtoupper(end($lines)) !== 'END:VCALENDAR') {
            throw new \RuntimeException('El calendario recibido está incompleto o no es un calendario');
        }
        $stack = [];
        $f = [];
        $events = [];
        foreach ($lines as $line) {
            $colon = self::valueColon($line);
            if ($colon === null) throw new \RuntimeException('Línea de calendario no válida');
            $name = strtoupper(explode(';', substr($line, 0, $colon))[0]);
            $value = (string)substr($line, $colon + 1);
            if ($name === 'BEGIN') {
                $stack[] = strtoupper($value);
                if (strtoupper($value) === 'VEVENT') $f = [];
            } elseif ($name === 'END') {
                if (array_pop($stack) !== strtoupper($value)) throw new \RuntimeException('Calendario mal cerrado');
                if (strtoupper($value) !== 'VEVENT' || strtoupper($f['STATUS'] ?? '') === 'CANCELLED') continue;
                if (isset($f['RRULE']) || isset($f['RDATE'])) throw new \RuntimeException('El calendario tiene eventos repetidos, que no se admiten');
                $uid = $f['UID'] ?? '';
                if ($uid === '' || strlen($uid) > 500 || isset($events['u' . $uid])) throw new \RuntimeException('Evento sin identificador o repetido');
                $start = self::date($f['DTSTART'] ?? '');
                $end = isset($f['DTEND']) ? self::date($f['DTEND']) : Dates::add($start, 1);
                if ($end <= $start) throw new \RuntimeException('Evento con fechas imposibles');
                $events['u' . $uid] = ['uid' => $uid, 'summary' => mb_substr($f['SUMMARY'] ?? '', 0, 300), 'start' => $start, 'end' => $end];
            } elseif (end($stack) === 'VEVENT') {
                $f[$name] = $value;
            }
        }
        if ($stack) throw new \RuntimeException('Calendario mal cerrado');
        return array_values($events);
    }

    /** El separador es el primer «:» fuera de comillas. */
    private static function valueColon(string $line): ?int
    {
        $quoted = false;
        for ($i = 0, $n = strlen($line); $i < $n; $i++) {
            if ($line[$i] === '"') $quoted = !$quoted;
            elseif ($line[$i] === ':' && !$quoted) return $i > 0 ? $i : null;
        }
        return null;
    }

    private static function date(string $v): string
    {
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})(T\d{6}Z?)?$/i', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new \RuntimeException('Evento con fecha no válida');
        }
        return "$m[1]-$m[2]-$m[3]";
    }

    /** $events: [['uid','start','end'], ...]. No incluye ningún dato del huésped. */
    public static function build(array $events): string
    {
        // Algunos importadores rechazan un calendario sin eventos: se envía uno del pasado.
        $events = $events ?: [['uid' => 'tordugest-vacio', 'start' => '2000-01-01', 'end' => '2000-01-02']];
        $out = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Tordugest//Reservas//ES', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Tordugest'];
        foreach ($events as $e) {
            array_push($out, 'BEGIN:VEVENT', 'UID:' . $e['uid'], 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
                'DTSTART;VALUE=DATE:' . str_replace('-', '', $e['start']), 'DTEND;VALUE=DATE:' . str_replace('-', '', $e['end']),
                'SUMMARY:Tordugest - No disponible', 'END:VEVENT');
        }
        $out[] = 'END:VCALENDAR';
        return implode("\r\n", $out) . "\r\n";
    }
}
