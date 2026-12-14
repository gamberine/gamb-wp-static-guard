<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/**
 * Transporte seguro exclusivamente para captura da própria origem WordPress.
 *
 * Ordem estrita:
 * 1) HTTPS canônico com verificação TLS obrigatória (bundle WP -> CAs oficiais do SO).
 * 2) Em erro de transporte da origem externa (ex.: CA institucional não presente no container
 *    atrás de proxy reverso TLS), loopback local autenticado em 127.0.0.1 exigindo prova
 *    criptográfica HMAC-SHA256 por requisição (X-Gamb-Static-Proof) de que o servidor local
 *    é exatamente esta instalação WordPress.
 */
final class Origin_Transport {
    private static ?int $verified_loopback_port = null;
    private static string $last_mode = 'https';
    private static string $last_external_error = '';
    /** @var callable|null */
    private static $loopback_http = null;

    public static function reset(): void {
        self::$verified_loopback_port = null;
        self::$last_mode = 'https';
        self::$last_external_error = '';
        self::$loopback_http = null;
    }

    /** Exclusivo para testes automatizados injetarem o transporte de loopback. */
    public static function set_loopback_http(?callable $handler): void {
        self::$loopback_http = $handler;
    }

    public static function last_mode(): string {
        return self::$last_mode;
    }

    public static function last_external_error(): string {
        return self::$last_external_error;
    }

    public static function proof_for(string $challenge): string {
        return hash_hmac('sha256', 'gamb-loopback-proof|' . $challenge . '|' . ABSPATH . '|' . home_url('/'), wp_salt('nonce'));
    }

    public static function valid_challenge($challenge): bool {
        return is_string($challenge) && (bool)preg_match('/^[a-f0-9]{32,64}$/D', $challenge);
    }

    public static function is_loopback_remote_addr(?string $addr = null): bool {
        $ip = trim((string)($addr ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        return in_array($ip, array('127.0.0.1', '::1', '::ffff:127.0.0.1'), true);
    }

    public static function is_transport_error($response): bool {
        if (!is_wp_error($response)) { return false; }
        $message = (string)$response->get_error_message();
        return TLS_Trust::is_ca_trust_error($response)
            || (bool)preg_match('/\bcURL error (?:6|7|28|35|51|58|60)\b/i', $message);
    }

    public static function is_unconfirmed_proxy_response($response): bool {
        if (is_wp_error($response) || !function_exists('wp_remote_retrieve_response_code') || !function_exists('wp_remote_retrieve_header')) { return false; }
        $status = (int)wp_remote_retrieve_response_code($response);
        if (!in_array($status, array(301, 302, 303, 307, 308, 401, 403, 502, 503, 504), true)) {
            return false;
        }
        $context = trim((string)wp_remote_retrieve_header($response, 'x-gamb-static-context'));
        return '' === $context;
    }

    public static function same_origin_url(string $url): bool {
        return Static_Engine::same_origin($url, home_url('/'));
    }

    /**
     * Captura uma URL pertencente exclusivamente à origem canônica desta instalação.
     *
     * @param string $url          URL da origem (deve compartilhar a mesma origem de home_url('/')).
     * @param array  $args         Argumentos HTTP (timeout, headers, etc.).
     * @param bool   $expected_404 Quando true, adiciona sonda anti-cache sem redirecionamento.
     */
    public static function get(string $url, array $args = array(), bool $expected_404 = false) {
        if (!self::same_origin_url($url)) {
            return new \WP_Error('gamb_foreign_origin', 'A captura da origem aceita somente URLs da instalação atual.');
        }

        $headers = isset($args['headers']) && is_array($args['headers']) ? $args['headers'] : array();
        $headers['X-Gamb-Static-Export'] = Frontend_Policy::export_context_token();
        if ($expected_404) {
            $headers['Cache-Control'] = 'no-cache, no-store, max-age=0';
            $headers['Pragma'] = 'no-cache';
            $args['redirection'] = 0;
        }
        $args['headers'] = $headers;
        $args['sslverify'] = true;

        $request_url = $expected_404
            ? $url . (strpos($url, '?') === false ? '?' : '&') . 'gamb_404_probe=' . bin2hex(random_bytes(12))
            : $url;

        if (null !== self::$verified_loopback_port && self::loopback_allowed()) {
            $cached = self::try_loopback_port($request_url, $args, self::$verified_loopback_port);
            if (null !== $cached) {
                self::$last_mode = 'loopback_authenticated';
                return $cached;
            }
            self::$verified_loopback_port = null;
        }

        self::$last_external_error = '';
        $response = TLS_Trust::get($request_url, $args, false);
        if (!is_wp_error($response) && !self::is_unconfirmed_proxy_response($response)) {
            self::$last_mode = TLS_Trust::used_system_ca() ? 'https_system_ca' : 'https';
            return $response;
        }

        if ((self::is_transport_error($response) || self::is_unconfirmed_proxy_response($response)) && self::loopback_allowed()) {
            foreach (self::candidate_loopback_ports() as $port) {
                $loopback = self::try_loopback_port($request_url, $args, $port);
                if (null !== $loopback) {
                    self::$verified_loopback_port = $port;
                    self::$last_mode = 'loopback_authenticated';
                    self::$last_external_error = is_wp_error($response)
                        ? Installation_Checks::origin_transport_error($response)
                        : 'HTTP ' . (int)wp_remote_retrieve_response_code($response) . ' sem confirmação do WordPress';
                    return $loopback;
                }
            }
        }

        self::$last_mode = is_wp_error($response) ? 'failed' : (TLS_Trust::used_system_ca() ? 'https_system_ca' : 'https');
        return $response;
    }

    private static function loopback_allowed(): bool {
        if (null !== self::$loopback_http) { return true; }
        if (PHP_SAPI !== 'cli') { return true; }
        return (defined('WP_CLI') && WP_CLI) || (defined('DOING_CRON') && DOING_CRON);
    }

    /** @return int[] */
    public static function candidate_loopback_ports(): array {
        $ports = array();
        if (defined('GAMB_LOCAL_ORIGIN_PORT')) {
            $configured = (int)constant('GAMB_LOCAL_ORIGIN_PORT');
            if ($configured >= 1 && $configured <= 65535) { $ports[] = $configured; }
        }
        $server_port = isset($_SERVER['SERVER_PORT']) ? (int)$_SERVER['SERVER_PORT'] : 0;
        if ($server_port >= 1 && $server_port <= 65535 && 443 !== $server_port) {
            $ports[] = $server_port;
        }
        $home_port = wp_parse_url(home_url('/'), PHP_URL_PORT);
        if (is_int($home_port) && $home_port >= 1 && $home_port <= 65535 && 443 !== $home_port) {
            $ports[] = $home_port;
        }
        $ports[] = 80;
        $ports[] = 8080;
        return array_values(array_unique($ports));
    }

    private static function port_accepts_tcp(int $port): bool {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1.0);
        if (is_resource($socket)) {
            fclose($socket);
            return true;
        }
        return false;
    }

    private static function try_loopback_port(string $url, array $args, int $port) {
        if (null === self::$loopback_http && !self::port_accepts_tcp($port)) {
            return null;
        }
        $parts = wp_parse_url($url);
        if (!$parts || empty($parts['host'])) { return null; }
        $scheme = strtolower((string)($parts['scheme'] ?? 'https'));
        $host = strtolower((string)$parts['host']);
        $canonical_port = isset($parts['port']) ? (int)$parts['port'] : null;
        $default_port = 'https' === $scheme ? 443 : 80;
        $host_header = $host . (null !== $canonical_port && $canonical_port !== $default_port ? ':' . $canonical_port : '');
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) && '' !== $parts['query'] ? '?' . $parts['query'] : '');

        $challenge = bin2hex(random_bytes(16));
        $loopback_url = 'http://127.0.0.1:' . $port . $path;
        $loopback_args = $args;
        $loopback_args['redirection'] = 0;
        $loopback_args['cookies'] = array();
        $loopback_headers = isset($loopback_args['headers']) && is_array($loopback_args['headers']) ? $loopback_args['headers'] : array();
        $loopback_headers['Host'] = $host_header;
        if ('https' === $scheme) {
            $loopback_headers['X-Forwarded-Proto'] = 'https';
        }
        $loopback_headers['X-Gamb-Static-Export'] = Frontend_Policy::export_context_token();
        $loopback_headers['X-Gamb-Static-Challenge'] = $challenge;
        $loopback_args['headers'] = $loopback_headers;

        $response = null !== self::$loopback_http
            ? (self::$loopback_http)($loopback_url, $loopback_args)
            : wp_remote_get($loopback_url, $loopback_args);

        if (is_wp_error($response)) { return null; }
        $status = (int)wp_remote_retrieve_response_code($response);
        if ($status >= 300 && $status < 400) { return null; }
        $proof = wp_remote_retrieve_header($response, 'x-gamb-static-proof');
        if (!is_string($proof) || '' === $proof || !hash_equals(self::proof_for($challenge), trim($proof))) {
            return null;
        }
        return $response;
    }
}
