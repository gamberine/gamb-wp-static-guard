<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/**
 * Resolução estrita de autoridades certificadoras (CA) do sistema para requisições HTTPS.
 *
 * Nunca desabilita a verificação TLS (sslverify=true, VERIFYPEER=true, VERIFYHOST=2).
 */
final class TLS_Trust {
    private static ?string $working_bundle = null;
    private static ?string $active_url = null;
    private static ?string $active_capath = null;
    private static bool $active_native_ca = false;
    private static bool $used_system_ca = false;

    public static function reset(): void {
        self::$working_bundle = null;
        self::$active_url = null;
        self::$active_capath = null;
        self::$active_native_ca = false;
        self::$used_system_ca = false;
    }

    public static function used_system_ca(): bool {
        return self::$used_system_ca;
    }

    public static function is_ca_trust_error($response): bool {
        if (!is_wp_error($response)) { return false; }
        $message = (string)$response->get_error_message();
        return (bool)preg_match('/\bcURL error 60\b|SSL certificate problem|unable to get local issuer certificate|self[- ]signed certificate|certificate verify failed/i', $message);
    }

    /** @return string[] Caminhos absolutos legíveis de bundles CA confiáveis do ambiente. */
    public static function system_ca_bundles(array $extra = array()): array {
        $candidates = array();
        foreach ($extra as $path) {
            if (is_string($path) && '' !== trim($path)) { $candidates[] = trim($path); }
        }
        if (defined('GAMB_CA_BUNDLE') && is_string(constant('GAMB_CA_BUNDLE'))) {
            $candidates[] = trim((string)constant('GAMB_CA_BUNDLE'));
        }
        foreach (array('curl.cainfo', 'openssl.cafile') as $ini) {
            $val = ini_get($ini);
            if (is_string($val) && '' !== trim($val)) { $candidates[] = trim($val); }
        }
        $env = getenv('SSL_CERT_FILE');
        if (is_string($env) && '' !== trim($env)) { $candidates[] = trim($env); }
        if (function_exists('openssl_get_cert_locations')) {
            $locations = openssl_get_cert_locations();
            foreach (array('ini_cafile', 'default_cert_file') as $key) {
                if (!empty($locations[$key]) && is_string($locations[$key])) { $candidates[] = $locations[$key]; }
            }
        }
        foreach (array(
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/ca-bundle.pem',
            '/etc/ssl/cert.pem',
            '/usr/local/etc/openssl/cert.pem',
        ) as $system_path) {
            $candidates[] = $system_path;
        }

        $wp_bundle = defined('ABSPATH') && defined('WPINC')
            ? wp_normalize_path(realpath(ABSPATH . WPINC . '/certificates/ca-bundle.crt') ?: (ABSPATH . WPINC . '/certificates/ca-bundle.crt'))
            : '';

        $bundles = array();
        $seen = array();
        foreach ($candidates as $path) {
            if ('' === $path || !@is_file($path) || !@is_readable($path)) { continue; }
            $real = realpath($path);
            if (false === $real || !is_file($real) || filesize($real) < 32) { continue; }
            $normalized = wp_normalize_path($real);
            if (isset($seen[$normalized]) || ('' !== $wp_bundle && $normalized === $wp_bundle)) { continue; }
            $seen[$normalized] = true;
            $bundles[] = $real;
        }
        return $bundles;
    }

    /** @return string[] Diretórios de CAs confiáveis do sistema operacional. */
    public static function system_ca_dirs(): array {
        $candidates = array();
        $ini = ini_get('openssl.capath');
        if (is_string($ini) && '' !== trim($ini)) { $candidates[] = trim($ini); }
        $env = getenv('SSL_CERT_DIR');
        if (is_string($env) && '' !== trim($env)) { $candidates[] = trim($env); }
        if (function_exists('openssl_get_cert_locations')) {
            $locations = openssl_get_cert_locations();
            foreach (array('ini_capath', 'default_cert_dir') as $key) {
                if (!empty($locations[$key]) && is_string($locations[$key])) { $candidates[] = $locations[$key]; }
            }
        }
        foreach (array('/etc/ssl/certs', '/etc/pki/tls/certs') as $dir) { $candidates[] = $dir; }

        $dirs = array();
        $seen = array();
        foreach ($candidates as $dir) {
            if ('' === $dir || !@is_dir($dir) || !@is_readable($dir)) { continue; }
            $real = realpath($dir);
            if (false === $real || isset($seen[$real])) { continue; }
            $seen[$real] = true;
            $dirs[] = $real;
        }
        return $dirs;
    }

    /**
     * Executa uma requisição GET com verificação TLS obrigatória.
     * Em erro de cadeia CA (cURL 60), tenta os repositórios CA oficiais do sistema mantendo VERIFYPEER=true.
     */
    public static function get(string $url, array $args = array(), bool $safe = true, array $extra_bundles = array(), ?callable $http = null) {
        self::$used_system_ca = false;
        $args['sslverify'] = true;

        $transport = $http ?? ($safe
            ? static fn(string $target, array $opts) => wp_safe_remote_get($target, $opts)
            : static fn(string $target, array $opts) => wp_remote_get($target, $opts));

        $explicit = self::explicit_bundle($extra_bundles);
        if (null !== $explicit && empty($args['sslcertificates'])) {
            $args['sslcertificates'] = $explicit;
        } elseif (null !== self::$working_bundle && empty($args['sslcertificates']) && @is_readable(self::$working_bundle)) {
            $args['sslcertificates'] = self::$working_bundle;
        }

        $first = $transport($url, $args);
        if (!self::is_ca_trust_error($first)) {
            if (!is_wp_error($first) && !empty($args['sslcertificates']) && $args['sslcertificates'] === self::$working_bundle) {
                self::$used_system_ca = true;
            }
            return $first;
        }

        $tried = array();
        if (!empty($args['sslcertificates']) && is_string($args['sslcertificates'])) {
            $real = realpath($args['sslcertificates']);
            if ($real) { $tried[wp_normalize_path($real)] = true; }
        }

        $capaths = self::system_ca_dirs();
        $primary_capath = $capaths[0] ?? null;

        foreach (self::system_ca_bundles($extra_bundles) as $bundle) {
            $norm = wp_normalize_path($bundle);
            if (isset($tried[$norm])) { continue; }
            $tried[$norm] = true;
            $retry_args = $args;
            $retry_args['sslverify'] = true;
            $retry_args['sslcertificates'] = $bundle;
            $retry = self::run_with_curl_trust($url, $primary_capath, false, static fn() => $transport($url, $retry_args));
            if (!is_wp_error($retry)) {
                self::$working_bundle = $bundle;
                self::$used_system_ca = true;
                return $retry;
            }
            if (!self::is_ca_trust_error($retry)) { return $retry; }
        }

        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $native_args = $args;
            $native_args['sslverify'] = true;
            $retry = self::run_with_curl_trust($url, $primary_capath, true, static fn() => $transport($url, $native_args));
            if (!is_wp_error($retry)) {
                self::$used_system_ca = true;
                return $retry;
            }
        }

        return $first;
    }

    private static function explicit_bundle(array $extra_bundles): ?string {
        foreach ($extra_bundles as $candidate) {
            if (is_string($candidate) && '' !== $candidate && @is_file($candidate) && @is_readable($candidate)) {
                $real = realpath($candidate);
                if (false !== $real) { return $real; }
            }
        }
        if (defined('GAMB_CA_BUNDLE') && is_string(constant('GAMB_CA_BUNDLE'))) {
            $candidate = trim((string)constant('GAMB_CA_BUNDLE'));
            if ('' !== $candidate && @is_file($candidate) && @is_readable($candidate)) {
                $real = realpath($candidate);
                if (false !== $real) { return $real; }
            }
        }
        return null;
    }

    private static function run_with_curl_trust(string $url, ?string $capath, bool $native_ca, callable $call) {
        $can_hook = function_exists('add_action') && function_exists('remove_action');
        self::$active_url = $url;
        self::$active_capath = $capath;
        self::$active_native_ca = $native_ca;
        if ($can_hook) { add_action('http_api_curl', array(__CLASS__, 'apply_curl_trust'), 25, 3); }
        try {
            return $call();
        } finally {
            if ($can_hook) { remove_action('http_api_curl', array(__CLASS__, 'apply_curl_trust'), 25); }
            self::$active_url = null;
            self::$active_capath = null;
            self::$active_native_ca = false;
        }
    }

    public static function apply_curl_trust($handle, array $args, string $url): void {
        if (null === self::$active_url || $url !== self::$active_url) { return; }
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 2);
        if (null !== self::$active_capath && is_dir(self::$active_capath)) {
            curl_setopt($handle, CURLOPT_CAPATH, self::$active_capath);
        }
        if (self::$active_native_ca && PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
    }
}
