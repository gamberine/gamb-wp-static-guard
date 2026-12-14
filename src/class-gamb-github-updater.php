<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

final class Gamb_GitHub_Updater {
    public const TOKEN_OPTION = 'gamb_wp_static_guard_github_token';
    private const SLUG = 'gamb-wp-static-guard';
    private bool $downloading = false;
    private static ?self $instance = null;
    public static function instance(): self { return self::$instance ??= new self(); }
    public static function register(): void {
        $updater = self::instance();
        add_filter('pre_set_site_transient_update_plugins', array($updater, 'filter_updates'));
        add_filter('plugin_row_meta', array($updater, 'plugin_row_meta'), 20, 2);
        add_action('admin_enqueue_scripts', array($updater, 'enqueue_plugin_row'));
        add_action('wp_ajax_gamb_static_guard_check_release', array($updater, 'ajax_check_release'));
        add_filter('plugins_api', array($updater, 'plugin_information'), 20, 3);
        add_filter('http_request_args', array($updater, 'download_headers'), 20, 2);
        add_action('http_api_curl', array($updater, 'native_system_ca'), 20, 3);
        add_filter('upgrader_pre_download', array($updater, 'pre_download'), 20, 4);
        add_filter('upgrader_source_selection', array($updater, 'source_selection'), 20, 4);
        add_action('upgrader_process_complete', array($updater, 'after_update'), 20, 2);
        add_action('gamb_static_guard_post_update_audit', array(Gamb_Static_Auditor::class, 'revalidate'));
        add_action('admin_notices', array($updater, 'audit_notice'));
        if (get_option('gamb_wp_static_guard_audit_version', '') !== GAMB_STATIC_WP_VERSION) {
            update_option('gamb_wp_static_guard_audit_version', GAMB_STATIC_WP_VERSION, false);
            if (class_exists(Gamb_Security_Suite::class)) { Gamb_Security_Suite::maybe_install_mu_plugin(); }
            Gamb_Static_Auditor::mark_pending();
        }
    }
    public function installed_plugin_file(): string {
        $entry = defined('GAMB_STATIC_WP_FILE') ? (string)constant('GAMB_STATIC_WP_FILE') : GAMB_STATIC_WP_PATH . self::SLUG . '.php';
        return plugin_basename($entry);
    }

    private function can_check_release(): bool {
        return current_user_can('update_plugins') ||
            current_user_can(is_multisite() ? 'manage_network_plugins' : 'manage_options');
    }

    private function cached_release(): ?array {
        try { $key = $this->cache_key(); } catch (\RuntimeException $error) { return null; }
        $cached = get_transient($key);
        return is_array($cached) && !empty($cached['version']) ? $cached : null;
    }

    private function upgrade_action_url(): string {
        return add_query_arg(array(
            'action' => 'upgrade-plugin',
            'plugin' => $this->plugin_file(),
            '_wpnonce' => wp_create_nonce('upgrade-plugin_' . $this->plugin_file()),
        ), network_admin_url('update.php'));
    }

    public function plugin_row_meta(array $meta, string $file): array {
        if ($file !== $this->installed_plugin_file() || !$this->can_check_release()) {
            return $meta;
        }
        $ajax_attr = function_exists('admin_url') ? ' data-ajax-url="' . esc_attr(admin_url('admin-ajax.php')) . '"' : '';
        $initial_status = '';
        $cached = $this->cached_release();
        if ($cached && version_compare((string)$cached['version'], GAMB_STATIC_WP_VERSION, '>')) {
            $can_upgrade = current_user_can('update_plugins') && $this->installed_plugin_file() === $this->plugin_file();
            $version_text = function_exists('esc_html') ? esc_html((string)$cached['version']) : esc_attr((string)$cached['version']);
            $initial_status = 'Versão ' . $version_text . ' disponível.';
            if ($can_upgrade && function_exists('network_admin_url') && function_exists('add_query_arg')) {
                $href = function_exists('esc_url') ? esc_url($this->upgrade_action_url()) : esc_attr($this->upgrade_action_url());
                $initial_status .= ' <a href="' . $href . '">Atualizar agora</a>';
            }
        }
        $action = '<button type="button" class="button-link gamb-check-release" data-gamb-check-release data-nonce="' .
            esc_attr(wp_create_nonce('gamb_static_guard_check_release')) .
            '"' . $ajax_attr . '><span aria-hidden="true">⟳</span> Buscar atualizações</button>' .
            ' <span role="status" aria-live="polite" data-gamb-release-status>' . $initial_status . '</span>';
        array_splice($meta, 1, 0, array($action));
        return $meta;
    }

    public function enqueue_plugin_row(string $hook): void {
        if ('plugins.php' === $hook && $this->can_check_release()) {
            wp_enqueue_script('gamb-plugin-updates', GAMB_STATIC_WP_URL . '/assets/plugin-updates.js', array(), GAMB_STATIC_WP_VERSION, true);
        }
    }

    public function ajax_check_release(): void {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || !$this->can_check_release() ||
            !check_ajax_referer('gamb_static_guard_check_release', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Não foi possível autorizar a consulta. Recarregue a página.'), 403);
            return;
        }
        $release = $this->latest(true);
        if (!$release) {
            wp_send_json_error(array('message' => 'Não foi possível consultar uma release estável. Verifique a conexão e a configuração do GitHub.'), 502);
            return;
        }

        $available = version_compare($release['version'], GAMB_STATIC_WP_VERSION, '>');
        $can_upgrade = current_user_can('update_plugins') && $this->installed_plugin_file() === $this->plugin_file();
        $message = $available ? 'Versão ' . $release['version'] . ' disponível.' : 'Você já está na versão mais recente.';
        $upgrade_url = '';
        if ($can_upgrade) {
            // Atualiza somente a entrada deste plugin, sem forçar a atualização dos demais.
            $transient = get_site_transient('update_plugins');
            $transient = is_object($transient) ? $transient : (object) array();
            set_site_transient('update_plugins', $this->filter_updates($transient));
            if ($available) {
                $upgrade_url = add_query_arg(array(
                    'action' => 'upgrade-plugin',
                    'plugin' => $this->plugin_file(),
                    '_wpnonce' => wp_create_nonce('upgrade-plugin_' . $this->plugin_file()),
                ), network_admin_url('update.php'));
            }
        } elseif ($available) {
            $message .= $this->installed_plugin_file() !== $this->plugin_file()
                ? ' A pasta instalada não corresponde ao pacote oficial.'
                : ' A instalação não está liberada para este usuário ou site.';
        }
        wp_send_json_success(array('message' => $message, 'update_url' => $upgrade_url));
    }

    public static function valid_repository(string $repository): bool { return (bool)preg_match('~^[A-Za-z0-9][A-Za-z0-9_.-]*/[A-Za-z0-9][A-Za-z0-9_.-]*$~D', $repository); }
    public function repository(): string {
        $repository = defined('GAMB_GITHUB_REPOSITORY') ? (string)constant('GAMB_GITHUB_REPOSITORY') : (string)Options::instance()->get('github_update_repository', 'gamberine/gamb-wp-static-guard');
        if (!self::valid_repository($repository)) { throw new \RuntimeException('Repositório GitHub inválido. Informe owner/repo.'); }
        return $repository;
    }
    public function plugin_file(): string { return self::SLUG . '/' . self::SLUG . '.php'; }
    private function cache_key(): string { return 'gamb_github_' . hash('sha256', $this->repository() . '|' . hash('sha256', $this->token())); }
    public function clear_cache(): void { try { delete_transient($this->cache_key()); } catch (\RuntimeException $error) { /* Configuração inválida será apresentada na verificação administrativa. */ } delete_site_transient('update_plugins'); }

    public function token(): string {
        if (defined('GAMB_GITHUB_TOKEN')) { return trim((string)constant('GAMB_GITHUB_TOKEN')); }
        $stored = get_option(self::TOKEN_OPTION, '');
        if (!is_string($stored) || '' === $stored || !function_exists('openssl_decrypt')) { return ''; }
        $bytes = base64_decode($stored, true);
        if (false === $bytes || strlen($bytes) < 29) { return ''; }
        $plain = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', hash('sha256', wp_salt('auth') . '|gamb-github', true), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), self::SLUG);
        return false === $plain ? '' : $plain;
    }
    public function set_token(string $token): bool {
        if ('' === trim($token)) { delete_option(self::TOKEN_OPTION); return true; }
        if (!function_exists('openssl_encrypt') || strlen($token) > 512 || preg_match('/[\x00-\x20\x7f]/', $token)) { return false; }
        $iv = random_bytes(12); $tag = '';
        $encrypted = openssl_encrypt($token, 'aes-256-gcm', hash('sha256', wp_salt('auth') . '|gamb-github', true), OPENSSL_RAW_DATA, $iv, $tag, self::SLUG);
        if (false === $encrypted) { return false; }
        update_option(self::TOKEN_OPTION, base64_encode($iv . $tag . $encrypted), false);
        return true;
    }
    private function api_headers(): array {
        $headers = array('Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'Gamb-WP-Static-Guard/' . GAMB_STATIC_WP_VERSION);
        $token = $this->token(); if ('' !== $token) { $headers['Authorization'] = 'Bearer ' . $token; }
        return $headers;
    }

    public function normalize_release(array $release): ?array {
        if (!empty($release['draft']) || !empty($release['prerelease']) || !preg_match('/^v?(\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?)$/D', (string)($release['tag_name'] ?? ''), $matches)) { return null; }
        $repository = $this->repository(); $asset = null;
        foreach ((array)($release['assets'] ?? array()) as $candidate) {
            if (!is_array($candidate) || !preg_match('/\.zip$/iD', (string)($candidate['name'] ?? ''))) { continue; }
            if (!$this->allowed_initial_url((string)($candidate['browser_download_url'] ?? ''), $repository)) { continue; }
            if (null === $asset || in_array($candidate['name'], array(self::SLUG . '-' . $matches[1] . '.zip', self::SLUG . '.zip'), true)) { $asset = $candidate; }
        }
        $package = $asset['browser_download_url'] ?? ($release['zipball_url'] ?? '');
        if ($asset && '' !== $this->token() && $this->allowed_initial_url((string)($asset['url'] ?? ''), $repository)) { $package = $asset['url']; }
        if (!$this->allowed_initial_url((string)$package, $repository)) { return null; }
        $digest = is_string($asset['digest'] ?? null) && preg_match('/^sha256:[a-f0-9]{64}$/D', $asset['digest']) ? substr($asset['digest'], 7) : '';
        return array('version' => $matches[1], 'package' => $package, 'url' => 'https://github.com/' . $repository . '/releases/tag/' . rawurlencode($release['tag_name']), 'body' => substr((string)($release['body'] ?? ''), 0, 100000), 'digest' => $digest);
    }
    public function latest(bool $force = false): ?array {
        try { $repository = $this->repository(); $key = $this->cache_key(); } catch (\RuntimeException $error) { return null; }
        $cached = get_transient($key);
        if (!$force && is_array($cached)) { return empty($cached['version']) ? null : $cached; }
        $extra_ca = defined('GAMB_GITHUB_CA_BUNDLE') ? array((string)constant('GAMB_GITHUB_CA_BUNDLE')) : array();
        $request_args = array('timeout' => 15, 'redirection' => 0, 'limit_response_size' => 1048576, 'headers' => $this->api_headers());
        $response = class_exists(TLS_Trust::class)
            ? TLS_Trust::get('https://api.github.com/repos/' . $this->repository() . '/releases/latest', $request_args, true, $extra_ca)
            : wp_safe_remote_get('https://api.github.com/repos/' . $this->repository() . '/releases/latest', $request_args);
        if (is_wp_error($response) || (int)wp_remote_retrieve_response_code($response) !== 200) { set_transient($key, array(), 5 * MINUTE_IN_SECONDS); return null; }
        $decoded = json_decode((string)wp_remote_retrieve_body($response), true);
        $release = is_array($decoded) ? $this->normalize_release($decoded) : null;
        set_transient($key, $release ?? array(), 12 * HOUR_IN_SECONDS);
        return $release;
    }
    public function filter_updates($transient) {
        if (!is_object($transient)) { return $transient; }
        $release = $this->latest();
        if (!$release) { return $transient; }
        $item = (object)array('id' => 'https://github.com/' . $this->repository(), 'slug' => self::SLUG, 'plugin' => $this->plugin_file(), 'new_version' => $release['version'], 'url' => $release['url'], 'package' => $release['package'], 'requires' => '6.2', 'requires_php' => '7.4');
        if (version_compare($release['version'], GAMB_STATIC_WP_VERSION, '>')) { $transient->response[$this->plugin_file()] = $item; unset($transient->no_update[$this->plugin_file()]); }
        else { $transient->no_update[$this->plugin_file()] = $item; unset($transient->response[$this->plugin_file()]); }
        return $transient;
    }
    public function plugin_information($result, string $action, $args) {
        if ('plugin_information' !== $action || !is_object($args) || ($args->slug ?? '') !== self::SLUG) { return $result; }
        $release = $this->latest(); if (!$release) { return $result; }
        return (object)array('name' => 'Gamb WP Static Guard', 'slug' => self::SLUG, 'version' => $release['version'], 'author' => 'Gamb', 'homepage' => 'https://github.com/' . $this->repository(), 'requires' => '6.2', 'requires_php' => '7.4', 'download_link' => $release['package'], 'sections' => array('description' => 'Publicação estática com auditoria e controles de exposição.', 'changelog' => wp_kses_post(wpautop(esc_html($release['body'])))));
    }
    private function own_operation(array $extra): bool {
        if (isset($extra['plugin'])) { return $extra['plugin'] === $this->plugin_file(); }
        $plugins = (array)($extra['plugins'] ?? array());
        return count($plugins) === 1 && in_array($this->plugin_file(), $plugins, true);
    }
    public function allowed_initial_url(string $url, ?string $repository = null): bool {
        $repository ??= $this->repository(); $parts = wp_parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || !empty($parts['user']) || !empty($parts['pass']) || !empty($parts['query']) || !empty($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)) { return false; }
        $path = $parts['path'] ?? ''; $host = strtolower($parts['host'] ?? '');
        return ('github.com' === $host && str_starts_with($path, '/' . $repository . '/releases/download/')) || ('api.github.com' === $host && (preg_match('~^/repos/' . preg_quote($repository, '~') . '/releases/assets/\d+$~D', $path) || str_starts_with($path, '/repos/' . $repository . '/zipball/')));
    }
    private function allowed_redirect(string $url): bool {
        $parts = wp_parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || !empty($parts['user']) || !empty($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) { return false; }
        $host = strtolower($parts['host'] ?? '');
        if (in_array($host, array('release-assets.githubusercontent.com', 'objects.githubusercontent.com'), true)) { return true; }
        if ('codeload.github.com' === $host) { return str_starts_with($parts['path'] ?? '', '/' . $this->repository() . '/'); }
        return $this->allowed_initial_url($url);
    }
    public function download_headers(array $args, string $url): array {
        try { $own_api = $url === 'https://api.github.com/repos/' . $this->repository() . '/releases/latest'; } catch (\RuntimeException $error) { $own_api = false; }
        if (($this->downloading || $own_api) && defined('GAMB_GITHUB_CA_BUNDLE') && is_readable((string)constant('GAMB_GITHUB_CA_BUNDLE'))) { $args['sslcertificates'] = (string)constant('GAMB_GITHUB_CA_BUNDLE'); }
        if (!$this->downloading) { return $args; }
        $args['headers'] = (array)($args['headers'] ?? array());
        foreach (array_keys($args['headers']) as $key) { if (strtolower((string)$key) === 'authorization') { unset($args['headers'][$key]); } }
        if ('api.github.com' === wp_parse_url($url, PHP_URL_HOST) && $this->allowed_initial_url($url)) {
            $args['headers'] = array_merge($args['headers'], $this->api_headers()); $args['headers']['Accept'] = 'application/octet-stream';
        }
        return $args;
    }
    public function native_system_ca($handle, array $args, string $url): void {
        if (PHP_OS_FAMILY !== 'Windows' || !defined('CURLSSLOPT_NATIVE_CA')) { return; }
        try { $own_api = $url === 'https://api.github.com/repos/' . $this->repository() . '/releases/latest'; } catch (\RuntimeException $error) { return; }
        if (!$this->downloading && !$own_api) { return; }
        // Certificados corporativos já confiados pelo Windows; a verificação TLS permanece obrigatória.
        curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 2);
    }
    public function pre_download($reply, string $package, $upgrader, array $extra) {
        if (false !== $reply || !$this->own_operation($extra)) { return $reply; }
        $release = $this->latest();
        if (!$release || !hash_equals($release['package'], $package) || !$this->allowed_initial_url($package)) { return new \WP_Error('gamb_untrusted_package', 'Pacote GitHub não autorizado para esta atualização.'); }
        $file = wp_tempnam('gamb-static-guard.zip');
        if (!$file) { return new \WP_Error('gamb_temp_file', 'Não foi possível preparar o pacote de atualização.'); }
        $this->downloading = true; $url = $package;
        try {
            for ($redirect = 0; $redirect < 5; $redirect++) {
                if (!$this->allowed_redirect($url)) { throw new \RuntimeException('Destino do download recusado.'); }
                $extra_ca = defined('GAMB_GITHUB_CA_BUNDLE') ? array((string)constant('GAMB_GITHUB_CA_BUNDLE')) : array();
                $download_args = array('timeout' => 60, 'redirection' => 0, 'stream' => true, 'filename' => $file, 'limit_response_size' => 104857601, 'headers' => $this->download_headers(array(), $url)['headers']);
                $response = class_exists(TLS_Trust::class)
                    ? TLS_Trust::get($url, $download_args, true, $extra_ca)
                    : wp_safe_remote_get($url, $download_args);
                if (is_wp_error($response)) { throw new \RuntimeException('Falha de comunicação durante o download.'); }
                $status = (int)wp_remote_retrieve_response_code($response);
                if (in_array($status, array(301, 302, 303, 307, 308), true)) { $url = \WP_Http::make_absolute_url((string)wp_remote_retrieve_header($response, 'location'), $url); continue; }
                if ($status !== 200 || !is_file($file) || filesize($file) < 4 || filesize($file) > 104857600) { throw new \RuntimeException('Pacote vazio, inválido ou acima do limite de 100 MiB.'); }
                $handle = fopen($file, 'rb'); $signature = $handle ? fread($handle, 2) : ''; if ($handle) { fclose($handle); }
                if ('PK' !== $signature || ('' !== $release['digest'] && !hash_equals($release['digest'], hash_file('sha256', $file)))) { throw new \RuntimeException('Integridade do pacote GitHub inválida.'); }
                return $file;
            }
            throw new \RuntimeException('Limite de redirecionamentos do pacote atingido.');
        } catch (\Throwable $error) {
            if (is_file($file)) { unlink($file); }
            return new \WP_Error('gamb_download_failed', $error->getMessage());
        } finally { $this->downloading = false; }
    }
    public function source_selection($source, string $remote_source, $upgrader, array $extra) {
        if (is_wp_error($source) || !$this->own_operation($extra)) { return $source; }
        global $wp_filesystem;
        $source = trailingslashit(wp_normalize_path((string)$source)); $parent = trailingslashit(wp_normalize_path($remote_source));
        if (!str_starts_with($source, $parent) || str_contains(substr($source, strlen($parent)), '..') || !$wp_filesystem || !$wp_filesystem->exists($source . self::SLUG . '.php')) { return new \WP_Error('gamb_invalid_source', 'A distribuição não contém o plugin esperado.'); }
        $destination = $parent . self::SLUG . '/';
        if ($source === $destination) { return $source; }
        if ($wp_filesystem->exists($destination) || !$wp_filesystem->move(untrailingslashit($source), untrailingslashit($destination))) { return new \WP_Error('gamb_source_rename', 'Não foi possível normalizar a pasta do plugin.'); }
        return $destination;
    }
    public function after_update($upgrader, array $extra): void {
        if (($extra['action'] ?? '') !== 'update' || !in_array($extra['type'] ?? '', array('core', 'theme', 'plugin'), true)) { return; }
        Gamb_Static_Sanitizer::invalidate_sri_cache(); $this->clear_cache(); Gamb_Static_Auditor::mark_pending();
    }
    public function audit_notice(): void {
        if (!current_user_can('manage_options')) { return; }
        $pending = get_option(Gamb_Static_Auditor::PENDING_OPTION, false);
        $report = get_option(Gamb_Static_Auditor::REPORT_OPTION, array());
        if (!$pending && (empty($report) || !empty($report['success']))) { return; }
        echo '<div class="notice notice-warning"><p>' . esc_html($pending ? 'Gamb Static Guard: revalidação de segurança agendada após atualização.' : 'Gamb Static Guard: a auditoria encontrou impedimentos. Consulte Atualizações e auditoria antes de publicar.') . ' <a href="' . esc_url(admin_url('admin.php?page=' . self::SLUG)) . '">Abrir painel</a></p></div>';
    }
}
