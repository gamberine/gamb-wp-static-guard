<?php
declare(strict_types=1);
namespace GambWPStaticGuard;

if (!defined('ABSPATH')) { exit; }

final class Storage {
    public static function configured(): bool {
        return defined('GAMB_STATIC_GUARD_STORAGE_DIR');
    }

    private static function overlaps(string $first, string $second): bool {
        $first = strtolower(trailingslashit(wp_normalize_path($first)));
        $second = strtolower(trailingslashit(wp_normalize_path($second)));
        return strpos($first, $second) === 0 || strpos($second, $first) === 0;
    }

    public static function private_root(): string {
        $root = self::existing_directory((string)constant('GAMB_STATIC_GUARD_STORAGE_DIR'));
        $uploads = wp_upload_dir(null, false);
        $protected = array(ABSPATH, WP_CONTENT_DIR, $uploads['basedir'] ?? '', $_SERVER['DOCUMENT_ROOT'] ?? '');
        foreach ($protected as $path) {
            if ($path !== '' && self::overlaps($root, realpath($path) ?: $path)) {
                throw new \RuntimeException('A pasta privada deve ficar fora do WordPress, dos uploads e da raiz pública do servidor.');
            }
        }
        $marker = $root . '/.gamb-static-guard-storage';
        if (!is_file($marker) || is_link($marker)) {
            throw new \RuntimeException('Marque a pasta dedicada com o arquivo .gamb-static-guard-storage.');
        }
        return $root;
    }

    private static function existing_directory(string $path): string {
        $path = untrailingslashit(wp_normalize_path(trim($path)));
        if (!preg_match('~^(?:[A-Za-z]:/|/(?!/)).+~D', $path) || preg_match('~[\x00-\x1f<>"|?*]|(?:^|/)\.{1,2}(?:/|$)|[. ](?:/|$)~', $path) || strpos(substr($path, 2), ':') !== false) {
            throw new \RuntimeException('Informe um caminho absoluto e dedicado para os arquivos privados.');
        }
        $real = realpath($path);
        if ($real === false || !is_dir($real) || strcasecmp(wp_normalize_path($real), $path) !== 0) {
            throw new \RuntimeException('A pasta privada precisa existir e não pode usar links ou junções.');
        }
        for ($part = $path; ; $part = dirname($part)) {
            if (is_link($part)) { throw new \RuntimeException('Links simbólicos não são aceitos no armazenamento privado.'); }
            if (dirname($part) === $part) { break; }
        }
        return wp_normalize_path($real);
    }

    public static function directory(string $kind): string {
        $legacy = array('work' => 'gamb-static-guard-archive', 'backups' => 'gamb-backups', 'packages' => '');
        if (!array_key_exists($kind, $legacy)) { throw new \InvalidArgumentException('Tipo de armazenamento inválido.'); }
        if (!self::configured()) {
            $uploads = wp_upload_dir();
            $path = trailingslashit($uploads['basedir'] ?? WP_CONTENT_DIR . '/uploads') . $legacy[$kind];
            if (!is_dir($path)) { wp_mkdir_p($path); }
            return untrailingslashit($path);
        }
        $path = self::private_root() . '/' . $kind;
        if (!file_exists($path) && !is_link($path) && !@mkdir($path, 0700) && !is_dir($path)) {
            throw new \RuntimeException('Não foi possível criar a subpasta privada do plugin.');
        }
        return self::existing_directory($path);
    }

    public static function conflicts_with_delivery(string $path): bool {
        return self::configured() && self::overlaps(self::private_root(), $path);
    }
}
