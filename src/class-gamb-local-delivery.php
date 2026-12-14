<?php
declare(strict_types=1);
namespace GambWPStaticGuard;

if (!defined('ABSPATH')) { exit; }

/** Journal the managed files before changing the public directory. */
final class Local_Delivery {
    public const JOURNAL = 'gamb_static_guard_local_delivery_journal';
    private const MANIFEST = '.gamb-static-files.json';

    private static function recovery_root(): string {
        $root = Storage::configured() ? Storage::private_root() : realpath(sys_get_temp_dir());
        if (!$root) { throw new \RuntimeException('Armazenamento temporário indisponível.'); }
        return untrailingslashit(wp_normalize_path($root));
    }

    private static function prefix(): string {
        return 'gamb-delivery-' . md5(ABSPATH) . '-';
    }

    private static function target(string $root, string $relative): string {
        if ($relative === '' || preg_match('~^/|[\\\\:\x00-\x1f]|(?:^|/)\.{1,2}(?:/|$)|//~', $relative)) {
            throw new \RuntimeException('Caminho inválido na entrega.');
        }
        $target = $root;
        foreach (explode('/', $relative) as $part) {
            $target .= '/' . $part;
            if (is_link($target)) { throw new \RuntimeException('Entrega com link simbólico no destino.'); }
            $real = realpath($target);
            if ($real !== false) {
                $actual = wp_normalize_path($real);
                $matches = DIRECTORY_SEPARATOR === '\\' ? strcasecmp($actual, $target) === 0 : $actual === $target;
                if (!$matches) { throw new \RuntimeException('Entrega com junção ou caminho redirecionado no destino.'); }
            }
        }
        if (file_exists($target) && !is_file($target)) {
            throw new \RuntimeException('Um caminho da entrega já está ocupado por uma pasta.');
        }
        return $target;
    }

    private static function replace_file(string $source, string $target, int $mode): void {
        $directory = dirname($target);
        if (!is_dir($directory) && !wp_mkdir_p($directory)) { throw new \RuntimeException('Não foi possível criar uma pasta da entrega.'); }
        $temporary = @tempnam($directory, '.gamb-write-');
        if ($temporary === false) { throw new \RuntimeException('Não foi possível preparar um arquivo da entrega.'); }
        try {
            if (wp_normalize_path(realpath(dirname($temporary)) ?: '') !== wp_normalize_path(realpath($directory) ?: '') ||
                !@copy($source, $temporary) || !@chmod($temporary, $mode) || !@rename($temporary, $target)) {
                throw new \RuntimeException('Permissões insuficientes para substituir um arquivo da entrega.');
            }
        } finally {
            if (is_file($temporary)) { @unlink($temporary); }
        }
    }

    /** Run only under the publication operation lock or its administrative recovery lock. */
    public static function recover(): bool {
        $journal = get_option(self::JOURNAL, array());
        if (empty($journal)) { return true; }
        try {
            $root = self::recovery_root();
            $name = $journal['backup'] ?? '';
            if (!is_string($name) || !preg_match('/^' . self::prefix() . '[a-f0-9]{24}$/D', $name)) { return false; }
            $backup = $root . '/' . $name;
            if (!is_dir($backup) || is_link($backup)) { return false; }
            $destination = Publication_Destination::validate($journal['destination'] ?? '');
            if (is_wp_error($destination) || !is_array($journal['files'] ?? null)) { return false; }
            foreach (array_reverse($journal['files'], true) as $index => $entry) {
                $target = self::target($destination, $entry['name']);
                if ($entry['mode'] === null) {
                    if (is_file($target) && !@unlink($target)) { return false; }
                    continue;
                }
                $previous = $backup . '/' . (int) $index;
                if (!is_file($previous) || is_link($previous)) { return false; }
                if (!is_file($target) || hash_file('sha256', $target) !== hash_file('sha256', $previous)) {
                    self::replace_file($previous, $target, (int) $entry['mode']);
                }
            }
            if (!delete_option(self::JOURNAL)) { return false; }
            self::remove_backup($backup);
            return true;
        } catch (\Throwable $error) {
            return false;
        }
    }

    private static function remove_backup(string $backup): void {
        foreach (glob($backup . '/*') ?: array() as $file) {
            if (is_file($file)) { @unlink($file); }
        }
        @rmdir($backup);
    }

    public static function publish(string $archive, string $destination, bool $remove_stale): array {
        if (!self::recover()) { throw new \RuntimeException('A entrega anterior precisa ser recuperada antes de publicar. Confira as permissões do destino.'); }
        $destination = Publication_Destination::validate($destination);
        if (is_wp_error($destination)) { throw new \RuntimeException($destination->get_error_message()); }
        $archive = trailingslashit(wp_normalize_path($archive));
        $manifest = self::target($destination, self::MANIFEST);
        $previous = is_file($manifest) && filesize($manifest) < 2097152
            ? json_decode((string)file_get_contents($manifest), true)
            : array();
        $previous = is_array($previous) ? array_filter($previous, 'is_string') : array();
        $files = array();
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($archive, \FilesystemIterator::SKIP_DOTS));
        foreach ($items as $path => $item) {
            if (!$item->isFile() || $item->isLink()) { continue; }
            $relative = substr(wp_normalize_path($path), strlen(wp_normalize_path($archive)));
            if ($relative !== self::MANIFEST) { $files[$relative] = $path; }
        }
        ksort($files, SORT_STRING);
        $current = array_map('strval', array_keys($files));
        $remove = $remove_stale ? array_diff($previous, $current) : array();
        if (!$remove_stale) { $current = array_values(array_unique(array_merge($previous, $current))); }
        $changed = array();
        $recovery_root = self::recovery_root();
        foreach (array($destination, ABSPATH, $_SERVER['DOCUMENT_ROOT'] ?? '') as $public) {
            $public = $public !== '' ? realpath($public) : false;
            if ($public && str_starts_with(strtolower(trailingslashit($recovery_root)), strtolower(trailingslashit(wp_normalize_path($public))))) {
                throw new \RuntimeException('Configure armazenamento de recuperação fora do diretório público.');
            }
        }
        $name = self::prefix() . bin2hex(random_bytes(12));
        $backup = $recovery_root . '/' . $name;
        if (!@mkdir($backup, 0700)) { throw new \RuntimeException('Não foi possível preparar a recuperação da entrega anterior.'); }
        $journal = array('backup'=>$name, 'destination'=>$destination, 'files'=>array());
        $committed = false;
        $journal_saved = false;
        try {
            $manifest_source = $backup . '/manifest';
            if (file_put_contents($manifest_source, wp_json_encode($current)) === false) {
                throw new \RuntimeException('Não foi possível preparar o manifesto da entrega.');
            }
            foreach ($remove as $relative) {
                if ($relative !== self::MANIFEST) { $files[$relative] = null; }
            }
            $files[self::MANIFEST] = $manifest_source;
            foreach ($files as $relative => $source) {
                Operation_Progress::checkpoint();
                $relative = (string) $relative;
                $target = self::target($destination, $relative);
                if (is_file($target)) {
                    if ($source !== null && hash_file('sha256', $target) === hash_file('sha256', $source)) { continue; }
                    $mode = fileperms($target) & 0777;
                    if (!@copy($target, $backup . '/' . count($journal['files']))) {
                        throw new \RuntimeException('Não foi possível proteger um arquivo da entrega anterior.');
                    }
                } elseif ($source === null) {
                    continue;
                } else {
                    $mode = null;
                }
                $journal['files'][] = array('name'=>$relative, 'mode'=>$mode);
            }
            Operation_Progress::begin_commit();
            $journal_saved = update_option(self::JOURNAL, $journal, false);
            if (!$journal_saved) { throw new \RuntimeException('Não foi possível registrar a recuperação da entrega anterior.'); }
            $total = count($journal['files']);
            foreach ($journal['files'] as $index => $entry) {
                $relative = $entry['name'];
                $target = self::target($destination, $relative);
                $source = $files[$relative];
                if ($source === null) {
                    if (!@unlink($target)) { throw new \RuntimeException('Não foi possível remover um arquivo gerenciado desatualizado.'); }
                } else {
                    self::replace_file($source, $target, $entry['mode'] ?? (0666 & ~umask()));
                    if ($relative !== self::MANIFEST) { $changed[] = $relative; }
                }
                Operation_Progress::phase('export', 5, 6, $index + 1, $total, 'Gravando a entrega validada.');
            }
            $committed = delete_option(self::JOURNAL);
            if (!$committed) { throw new \RuntimeException('Não foi possível concluir a entrega local.'); }
            return $changed;
        } finally {
            if (!$committed && $journal_saved && !self::recover()) {
                throw new \RuntimeException('A recuperação está pendente. Confira as permissões do destino e use Limpar processamento.');
            }
            if (!$journal_saved || $committed) { self::remove_backup($backup); }
        }
    }
}
