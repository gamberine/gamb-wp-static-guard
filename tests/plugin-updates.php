<?php
declare(strict_types=1);

use GambWPStaticGuard\Gamb_GitHub_Updater as Updater;

define('ABSPATH', __DIR__);
define('GAMB_STATIC_WP_VERSION', '5.6.7');
define('GAMB_STATIC_WP_PATH', '/plugins/gamb-wp-static-guard/');
define('GAMB_STATIC_WP_URL', 'https://example.test/plugins/gamb-wp-static-guard');
define('GAMB_GITHUB_REPOSITORY', 'gamberine/gamb-wp-static-guard');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
// Neste teste isolado o WordPress não carrega wp-includes/compat.php.
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) === 0;
    }
}
function expect($ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function current_user_can($capability) { return ($capability === 'update_plugins' && $GLOBALS['allow']) || ($capability === 'manage_options' && !empty($GLOBALS['manage'])); }
function is_multisite() { return false; }
function plugin_basename($file) { return $GLOBALS['installed'] ?? substr($file, strlen('/plugins/')); }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function wp_create_nonce($action) { return 'nonce-' . $action; }
function check_ajax_referer($action, $field, $stop) { return $field === 'nonce' && $GLOBALS['nonce'] === wp_create_nonce($action); }
function wp_enqueue_script(...$args) { $GLOBALS['scripts'][] = $args; }
function get_option($key, $default) { return $default; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['transients'][$key] = $value; }
function get_site_transient($key) { return clone $GLOBALS['wordpress_updates']; }
function set_site_transient($key, $value) { $GLOBALS['wordpress_updates'] = $value; $GLOBALS['update_writes']++; }
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function wp_safe_remote_get($url, $args) { $GLOBALS['http_calls']++; return $GLOBALS['fixture']; }
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function is_wp_error($response) { return false; }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function network_admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_send_json_error($data, $status) { $GLOBALS['answer'] = array('success' => false, 'data' => $data, 'status' => $status); }
function wp_send_json_success($data) { $GLOBALS['answer'] = array('success' => true, 'data' => $data); }
function release(string $version): array {
    $base = 'https://github.com/gamberine/gamb-wp-static-guard/releases/download/v';
    return array('code' => 200, 'body' => json_encode(array('tag_name' => 'v' . $version, 'assets' => array(
        array('name' => "gamb-wp-static-guard-$version.zip", 'browser_download_url' => "$base$version/gamb-wp-static-guard-$version.zip"),
    ))));
}

require dirname(__DIR__) . '/src/class-gamb-github-updater.php';
$updater = Updater::instance();
$plugin = $updater->plugin_file();
$meta = array('Versão 5.6.7', 'Por Gamb', 'Ver detalhes');
$GLOBALS['allow'] = false;
expect($updater->plugin_row_meta($meta, $plugin) === $meta, 'Ocultar ação de usuário sem permissão');
$GLOBALS['allow'] = true;
expect($updater->plugin_row_meta($meta, 'other/other.php') === $meta, 'Preservar a linha de outros plugins');
$row = $updater->plugin_row_meta($meta, $plugin);
expect($row[0] === $meta[0] && strpos($row[1], 'Buscar atualizações') !== false && strpos($row[1], 'data-ajax-url="https://example.test/wp-admin/admin-ajax.php"') !== false && $row[2] === $meta[1], 'Renderizar ícone, rótulo e endpoint após a versão');
$GLOBALS['scripts'] = array();
$updater->enqueue_plugin_row('themes.php');
expect(count($GLOBALS['scripts']) === 0, 'Não carregar JS em telas não relacionadas');
$updater->enqueue_plugin_row('plugins.php');
expect(count($GLOBALS['scripts']) === 1, 'Carregar JS na lista de plugins');

$GLOBALS['transients'] = array();
$GLOBALS['http_calls'] = 0;
$GLOBALS['update_writes'] = 0;
$other = (object) array('new_version' => '9.0');
$GLOBALS['wordpress_updates'] = (object) array('response' => array('other/other.php' => $other), 'last_checked' => 123);
$GLOBALS['fixture'] = release('5.6.8');
$_SERVER['REQUEST_METHOD'] = 'POST';
$GLOBALS['nonce'] = 'invalid';
$updater->ajax_check_release();
expect($GLOBALS['answer']['status'] === 403 && $GLOBALS['http_calls'] === 0 && $GLOBALS['update_writes'] === 0, 'Nonce inválido não consulta nem grava');
$GLOBALS['nonce'] = wp_create_nonce('gamb_static_guard_check_release');
$GLOBALS['allow'] = false;
$updater->ajax_check_release();
expect($GLOBALS['answer']['status'] === 403 && $GLOBALS['http_calls'] === 0, 'Permissão obrigatória no servidor');
$GLOBALS['allow'] = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
$updater->ajax_check_release();
expect($GLOBALS['answer']['status'] === 403 && $GLOBALS['http_calls'] === 0, 'GET não consulta nem grava');
$_SERVER['REQUEST_METHOD'] = 'POST';

$updater->ajax_check_release();
expect($GLOBALS['answer']['success'] && strpos($GLOBALS['answer']['data']['update_url'], 'action=upgrade-plugin') !== false, 'Nova versão oferece ação nativa separada');
expect($GLOBALS['http_calls'] === 1 && $GLOBALS['wordpress_updates']->response[$plugin]->new_version === '5.6.8', 'Consulta única registra a versão atualizável');
$cached_row = $updater->plugin_row_meta($meta, $plugin);
expect($GLOBALS['http_calls'] === 1 && strpos($cached_row[1], 'Versão 5.6.8 disponível.') !== false && strpos($cached_row[1], 'action=upgrade-plugin') !== false && strpos($cached_row[1], 'Atualizar agora') !== false, 'Exibir link Atualizar agora imediatamente ao lado da versão quando release está em cache');
expect($GLOBALS['wordpress_updates']->response['other/other.php'] === $other && $GLOBALS['wordpress_updates']->last_checked === 123, 'Preserva atualização de terceiros e agendamento');

$GLOBALS['fixture'] = array('code' => 503, 'body' => '');
$updater->ajax_check_release();
expect($GLOBALS['answer']['status'] === 502 && $GLOBALS['update_writes'] === 1, 'Erro do GitHub não vira ausência de atualização nem apaga resultado anterior');
$GLOBALS['fixture'] = release('5.6.7');
$updater->ajax_check_release();
expect($GLOBALS['answer']['success'] && $GLOBALS['answer']['data']['update_url'] === '' && !isset($GLOBALS['wordpress_updates']->response[$plugin]), 'Versão atual não oferece instalação');
$GLOBALS['fixture'] = release('5.6.8');
$writes = $GLOBALS['update_writes'];
$GLOBALS['allow'] = false;
$GLOBALS['manage'] = true;
$row_readonly = $updater->plugin_row_meta($meta,$plugin);
expect($row_readonly !== $meta && strpos($row_readonly[1], 'Buscar atualizações') !== false && strpos($row_readonly[1], 'Atualizar agora') === false, 'Consultar sem permissão de instalação sem oferecer link de upgrade');
$updater->ajax_check_release();
expect($GLOBALS['answer']['success'] && $GLOBALS['answer']['data']['update_url'] === '' && $writes === $GLOBALS['update_writes'], 'Não oferecer instalar nem gravar cache quando atualização está bloqueada');
$GLOBALS['allow'] = true;
$GLOBALS['installed'] = 'gamb-static-teste/gamb-wp-static-guard.php';
expect($updater->plugin_row_meta($meta,$GLOBALS['installed']) !== $meta, 'Mostrar botão na pasta real');
expect($updater->plugin_row_meta($meta,$plugin) === $meta, 'Não mostrar na linha de outra cópia');
$updater->ajax_check_release();
expect($GLOBALS['answer']['success'] && $GLOBALS['answer']['data']['update_url'] === '' && $writes === $GLOBALS['update_writes'], 'Não instalar por cima de pasta não canônica');
echo "Linha de atualizações: OK\n";
