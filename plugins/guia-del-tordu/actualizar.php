<?php
if (!defined('ABSPATH')) exit;

/**
 * Avisa en WordPress cuando hay una versión nueva publicada en GitHub. Nunca instala nada por su cuenta:
 * la actualización empieza solo cuando el administrador pulsa «Actualizar».
 *
 * Este archivo es idéntico en todos los plugins del repositorio (lo comprueba herramientas/publicar.py).
 * Es una clase sin nombre para que las copias de varios plugins no choquen entre sí.
 */
return new class {
    const ORIGEN = 'https://raw.githubusercontent.com/alfonsopalacioestrada/tordugest/main/publicado/';
    const OPCION = 'tordugest_versiones';   // Última lista leída; la comparten los plugins.

    private $archivo;   // Ruta completa del archivo principal
    private $id;        // carpeta/archivo.php, como lo nombra WordPress
    private $slug;

    public function iniciar(string $archivo): void
    {
        $this->archivo = $archivo;
        $this->id = plugin_basename($archivo);
        $this->slug = basename($archivo, '.php');
        // Al guardar WordPress su propia comprobación, se lee la lista; al consultarla, se añade el aviso.
        add_filter('pre_set_site_transient_update_plugins', function ($t) { $this->leer(); return $t; });
        add_filter('site_transient_update_plugins', [$this, 'aviso'], 99);
        add_filter('plugins_api', [$this, 'detalles'], 20, 3);
        add_filter('upgrader_pre_download', [$this, 'descargar'], 10, 2);
        add_filter('auto_update_plugin', function ($si, $p) { return isset($p->plugin) && $p->plugin === $this->id ? false : $si; }, 99, 2);
        add_filter('plugin_row_meta', [$this, 'estado'], 10, 2);
    }

    private function leer(): void
    {
        $antes = get_site_option(self::OPCION);
        if (!is_array($antes)) $antes = ['hora' => 0, 'bien' => 0, 'lista' => []];
        if (abs(time() - $antes['hora']) < 60) return;
        $r = wp_safe_remote_get(self::ORIGEN . 'versiones.json', ['timeout' => 8, 'redirection' => 0, 'limit_response_size' => 100000]);
        $lista = wp_remote_retrieve_response_code($r) === 200 ? json_decode(wp_remote_retrieve_body($r), true) : null;
        // Si GitHub no responde se conserva la última lista buena.
        update_site_option(self::OPCION, is_array($lista)
            ? ['hora' => time(), 'bien' => time(), 'lista' => $lista]
            : ['hora' => time()] + $antes);
    }

    /** Lo publicado para este plugin, o null si falta algo o no tiene la forma esperada. */
    private function publicado(): ?array
    {
        $o = get_site_option(self::OPCION);
        $v = is_array($o) ? ($o['lista'][$this->slug] ?? null) : null;
        if (!is_array($v)) return null;
        foreach (['version' => '/^\d+(\.\d+){1,3}$/D', 'sha256' => '/^[a-f0-9]{64}$/D', 'wordpress' => '/^\d+(\.\d+)*$/D', 'php' => '/^\d+(\.\d+)*$/D'] as $k => $forma) {
            if (!is_string($v[$k] ?? null) || !preg_match($forma, $v[$k])) return null;
        }
        // La dirección no viene en la lista: siempre es la de este repositorio.
        $v['zip'] = self::ORIGEN . $this->slug . '-' . $v['version'] . '.zip';
        $v['cambios'] = array_filter((array)($v['cambios'] ?? []), 'is_string');
        return $v;
    }

    /** La versión se lee del disco: justo después de actualizar, en memoria sigue el código anterior. */
    private function instalada(): string { return (string)get_file_data($this->archivo, ['v' => 'Version'])['v']; }

    private function ficha(array $v): stdClass
    {
        return (object)['id' => $this->id, 'slug' => $this->slug, 'plugin' => $this->id, 'new_version' => $v['version'], 'package' => $v['zip'],
            'url' => 'https://github.com/alfonsopalacioestrada/tordugest', 'requires' => $v['wordpress'], 'requires_php' => $v['php'],
            'tested' => get_bloginfo('version'), 'icons' => [], 'banners' => [], 'banners_rtl' => [], 'compatibility' => new stdClass()];
    }

    public function aviso($t)
    {
        if (!is_object($t)) return $t;
        // Fuera lo que diga wordpress.org: alguien podría registrar allí un plugin con el mismo nombre.
        unset($t->response[$this->id], $t->no_update[$this->id]);
        $v = $this->publicado();
        if (!$v) return $t;
        $sitio = version_compare($v['version'], $this->instalada(), '>') ? 'response' : 'no_update';
        if (!isset($t->$sitio) || !is_array($t->$sitio)) $t->$sitio = [];
        $t->$sitio[$this->id] = $this->ficha($v);
        return $t;
    }

    /** Ventana «Ver detalles de la versión». */
    public function detalles($r, $accion, $args)
    {
        if ($accion !== 'plugin_information' || ($args->slug ?? '') !== $this->slug) return $r;
        $v = $this->publicado();
        if (!$v) return new WP_Error('tordugest', 'Todavía no se ha podido leer la lista de versiones.');
        $d = get_file_data($this->archivo, ['n' => 'Plugin Name', 'd' => 'Description', 'a' => 'Author']);
        $cambios = '';
        foreach ($v['cambios'] as $c) $cambios .= '<li>' . esc_html($c) . '</li>';
        return (object)['name' => $d['n'], 'slug' => $this->slug, 'version' => $v['version'], 'author' => esc_html($d['a']), 'requires' => $v['wordpress'],
            'requires_php' => $v['php'], 'download_link' => $v['zip'],
            'sections' => ['changelog' => '<h4>' . esc_html($v['version']) . '</h4><ul>' . $cambios . '</ul>', 'description' => '<p>' . esc_html($d['d']) . '</p>']];
    }

    /** Descarga y comprueba que el archivo es exactamente el publicado; si no, no se instala nada. */
    public function descargar($r, $paquete)
    {
        if ($r !== false || !is_string($paquete) || strpos($paquete, self::ORIGEN . $this->slug . '-') !== 0) return $r;
        $v = $this->publicado();
        if (!$v || $v['zip'] !== $paquete) return new WP_Error('tordugest', 'La versión ha cambiado. Vuelve a Escritorio > Actualizaciones y pulsa «Comprobar de nuevo».');
        $f = download_url($paquete, 120);
        if (is_wp_error($f)) return $f;
        if (hash_equals($v['sha256'], (string)hash_file('sha256', $f))) return $f;
        @unlink($f);
        return new WP_Error('tordugest', 'El archivo descargado no coincide con el publicado. No se ha cambiado nada; inténtalo de nuevo en unos minutos.');
    }

    /** En la lista de plugins: cuándo se comprobaron las versiones por última vez. */
    public function estado($m, $id)
    {
        if ($id !== $this->id) return $m;
        $o = get_site_option(self::OPCION);
        $bien = is_array($o) ? (int)$o['bien'] : 0;
        $txt = $bien ? 'Versiones comprobadas el ' . wp_date('j/n/Y \a \l\a\s H:i', $bien) : 'Versiones aún sin comprobar';
        if (is_array($o) && $o['hora'] !== $o['bien']) $txt .= ' (el último intento falló)';
        $m[] = esc_html($txt);
        return $m;
    }
};
