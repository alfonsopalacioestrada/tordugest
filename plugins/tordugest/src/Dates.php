<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

final class Dates
{
    public static function valid($d): bool
    {
        return is_string($d) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
    public static function add(string $d, int $days): string
    {
        return (new \DateTimeImmutable($d . ' 12:00', new \DateTimeZone('UTC')))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }
    /** Noches de una estancia: la de salida no cuenta. */
    public static function nights(string $in, string $out): array
    {
        $r = [];
        for ($d = $in; $d < $out; $d = self::add($d, 1)) $r[] = $d;
        return $r;
    }
    /** Lunes = 1 … domingo = 7. */
    public static function weekday(string $d): int
    {
        return (int)(new \DateTimeImmutable($d . ' 12:00', new \DateTimeZone('UTC')))->format('N');
    }
    public static function today(): string { return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d'); }
    /** Los instantes se guardan en UTC. */
    public static function now(int $offset = 0): string { return gmdate('Y-m-d H:i:s', time() + $offset); }
    public static function show(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('d/m/Y H:i');
    }
}
