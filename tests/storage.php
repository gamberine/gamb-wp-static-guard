<?php
declare(strict_types=1);

use GambWPStaticGuard\Backup_Service;
use GambWPStaticGuard\Publication_Destination;
use GambWPStaticGuard\Storage;

$root = wp_normalize_path(__DIR__ . '/runtime/private-storage');
wp_mkdir_p($root);
define('GAMB_STATIC_GUARD_STORAGE_DIR', $root);
$documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$_SERVER['DOCUMENT_ROOT'] = dirname($root);
try { Storage::private_root(); expect(false, 'Recusar uma raiz servida pelo site.'); }
catch (RuntimeException $error) { expect(strpos($error->getMessage(), 'raiz pública') !== false, 'Recusar uma raiz servida pelo site.'); }
$_SERVER['DOCUMENT_ROOT'] = $documentRoot;

$marker = $root . '/.gamb-static-guard-storage';
if (is_file($marker)) { unlink($marker); }
try { Storage::directory('work'); expect(false, 'Exigir pasta explicitamente dedicada.'); }
catch (RuntimeException $error) { expect(strpos($error->getMessage(), '.gamb-static-guard-storage') !== false, 'Exigir pasta explicitamente dedicada.'); }
file_put_contents($marker, '');
expect(Storage::directory('work') === $root . '/work', 'Trabalho fora da pasta de mídias.');
expect(Backup_Service::get_backup_dir() === $root . '/backups', 'Backups fora da pasta de mídias.');
expect(Storage::directory('packages') === $root . '/packages', 'ZIPs fora da pasta de mídias.');
expect(is_wp_error(Publication_Destination::inspect($root . '/packages')), 'Impedir publicação em área privada.');
expect(is_wp_error(Publication_Destination::inspect(dirname($root))), 'Impedir entrega em pasta que contém a área privada.');

$originalDb = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_test_';
    public $queries = array();
    public function esc_like($value) { return addcslashes($value, '_%\\'); }
    public function prepare($query, $value) { return array($query, $value); }
    public function get_col($query) { $this->queries[] = $query; return array('another_site_posts'); }
};
$dump = $root . '/backups/fixture.sql';
expect(is_wp_error(Backup_Service::dump_database($dump)), 'Recusar backup fora do prefixo do WordPress.');
expect(!is_file($dump) && count($GLOBALS['wpdb']->queries) === 1, 'Arquivo parcial é removido sem ampliar o escopo do banco.');
$GLOBALS['wpdb'] = $originalDb;
