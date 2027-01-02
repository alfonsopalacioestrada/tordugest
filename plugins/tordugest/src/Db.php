<?php
namespace Tordugest;
if (!defined('ABSPATH')) exit;

/** Acceso a la base de datos de WordPress. En las consultas, {tabla} es la tabla de Tordugest y ? un valor. */
final class Db
{
    private static function sql(string $sql, array $p): string
    {
        global $wpdb;
        $parts = explode('?', $sql);
        if (count($parts) !== count($p) + 1) throw new \LogicException('Número de valores incorrecto');
        $out = array_shift($parts);
        foreach (array_values($p) as $i => $v) {
            $out .= ($v === null ? 'NULL' : (is_int($v) ? (string)$v : "'" . $wpdb->remove_placeholder_escape($wpdb->_real_escape((string)$v)) . "'")) . $parts[$i];
        }
        return $out;
    }
    private static function prepare(string $sql, array $p): string
    {
        global $wpdb;
        // Las tablas se sustituyen antes que los valores, para no tocar nunca el texto del usuario.
        return self::sql(preg_replace_callback('/\{(\w+)\}/', function ($m) use ($wpdb) { return '`' . $wpdb->prefix . 'tordugest_' . $m[1] . '`'; }, $sql), $p);
    }
    private static function check(): void
    {
        global $wpdb;
        if ($wpdb->last_error !== '') throw new \RuntimeException('Error de base de datos: ' . $wpdb->last_error);
    }
    /** Ejecuta y devuelve las filas afectadas. */
    public static function run(string $sql, array $p = []): int
    {
        global $wpdb;
        $n = $wpdb->query(self::prepare($sql, $p));
        self::check();
        return (int)$n;
    }
    public static function all(string $sql, array $p = []): array
    {
        global $wpdb;
        $r = $wpdb->get_results(self::prepare($sql, $p), ARRAY_A);
        self::check();
        return $r ?: [];
    }
    public static function row(string $sql, array $p = []): ?array { $r = self::all($sql, $p); return $r ? $r[0] : null; }
    public static function value(string $sql, array $p = []) { $r = self::row($sql, $p); return $r ? reset($r) : null; }
    public static function id(): int { global $wpdb; return (int)$wpdb->insert_id; }

    /** Transacción con turno: dos cambios de reservas nunca se mezclan. */
    public static function write(callable $fn)
    {
        global $wpdb;
        $lock = substr('tordugest_' . md5(DB_NAME . $wpdb->prefix), 0, 60);
        if ((string)self::value('SELECT GET_LOCK(?, 15)', [$lock]) !== '1') throw new \RuntimeException('El sistema está ocupado. Inténtalo de nuevo.');
        try {
            self::run('START TRANSACTION');
            try {
                $r = $fn();
                self::run('COMMIT');
                return $r;
            } catch (\Throwable $e) {
                $wpdb->query('ROLLBACK');
                throw $e;
            }
        } finally {
            $wpdb->query("SELECT RELEASE_LOCK('$lock')");
        }
    }

    public static function hasLang(): bool { return (bool)self::all("SHOW COLUMNS FROM {stays} LIKE 'lang'"); }

    /** Al actualizar el plugin no se ejecuta install(): los cambios de tablas se aplican aquí, una sola vez. */
    public static function upgrade(): void
    {
        if ((int)get_option('tordugest_db') >= 2) return;
        try {
            if (!self::hasLang()) self::run("ALTER TABLE {stays} ADD lang CHAR(2) NOT NULL DEFAULT 'es'");   // 1.2.2: idioma del huésped
        } catch (\Throwable $x) {
            // Otra visita a la vez puede haberla creado ya; si no, se reintenta en la siguiente.
            if (!self::hasLang()) { error_log('Tordugest: ' . $x->getMessage()); return; }
        }
        update_option('tordugest_db', 2);
    }

    public static function install(): void
    {
        global $wpdb;
        $end = ' ENGINE=InnoDB ' . $wpdb->get_charset_collate();
        self::run('CREATE TABLE IF NOT EXISTS {houses} (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
            capacity INT NOT NULL, summary TEXT NOT NULL, details TEXT NOT NULL,
            price_low INT NOT NULL, price_high INT NOT NULL,
            high_from INT NOT NULL DEFAULT 6, high_to INT NOT NULL DEFAULT 10, min_nights INT NOT NULL DEFAULT 1)' . $end);
        self::run('CREATE TABLE IF NOT EXISTS {stays} (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, house_id INT NOT NULL, source VARCHAR(10) NOT NULL, status VARCHAR(10) NOT NULL,
            checkin CHAR(10) NOT NULL, checkout CHAR(10) NOT NULL, guests INT NULL, total INT NULL,
            name VARCHAR(200) NOT NULL, email VARCHAR(200) NOT NULL, phone VARCHAR(40) NOT NULL, notes TEXT NOT NULL,
            uid VARCHAR(500) NULL, summary VARCHAR(500) NOT NULL, echo INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, lang CHAR(2) NOT NULL DEFAULT \'es\',
            KEY house (house_id, checkin))' . $end);
        // Una fila por noche ocupada: la clave primaria hace imposible vender dos veces la misma noche.
        self::run('CREATE TABLE IF NOT EXISTS {nights} (house_id INT NOT NULL, date CHAR(10) NOT NULL, stay_id INT NOT NULL,
            PRIMARY KEY (house_id, date), KEY stay (stay_id))' . $end);
        self::run('CREATE TABLE IF NOT EXISTS {channels} (house_id INT NOT NULL, name VARCHAR(10) NOT NULL, import_url VARCHAR(1000) NOT NULL,
            token CHAR(40) NOT NULL UNIQUE, last_ok DATETIME NULL, last_read_by_channel DATETIME NULL, last_error TEXT NULL,
            failures INT NOT NULL DEFAULT 0, PRIMARY KEY (house_id, name))' . $end);
        if (self::value('SELECT count(*) FROM {houses}')) return;

        // Datos publicados en laquintanadeltordu.es. Los precios van en céntimos.
        $houses = [
            ['casona-de-armanda', 'La Casona de Armanda', 6, 'Casa familiar de piedra con más de cien años, restaurada en 2005. Desde ella se ve el mar.',
                "4 habitaciones: 2 matrimoniales, 1 doble y 1 individual\nBaño con bañera y plato de ducha\nCocina completa con horno y lavadora\nComedor y salón con televisión\nTerraza con mesa y sillas\nCésped, barbacoa y aparcamiento", 20000, 26000],
            ['casina-de-luis', 'La Casina de Luis', 4, 'Casa de mediados del siglo XX rehabilitada en 2020, con corredor de madera y zona privada bajo el hórreo.',
                "2 habitaciones: 1 matrimonial y 1 doble\nBaño con ducha de obra y aseo\nCocina completa con horno y lavadora\nSalón con televisión\nComedor privado bajo el hórreo\nCorredor, barbacoa y aparcamiento", 16500, 20000],
        ];
        foreach ($houses as $h) {
            self::run('INSERT INTO {houses}(slug,name,capacity,summary,details,price_low,price_high) VALUES(?,?,?,?,?,?,?)', $h);
            $id = self::id();
            foreach (['airbnb', 'booking'] as $n) self::run("INSERT INTO {channels}(house_id,name,import_url,token) VALUES(?,?,'',?)", [$id, $n, bin2hex(random_bytes(20))]);
        }
    }
}
