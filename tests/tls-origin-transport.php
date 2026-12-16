<?php
declare(strict_types=1);

use GambWPStaticGuard\Frontend_Policy;
use GambWPStaticGuard\Installation_Checks;
use GambWPStaticGuard\Origin_Transport;
use GambWPStaticGuard\TLS_Trust;

(static function () use ($options) {
    $saved_opts = $GLOBALS['fixture_options'];
    $saved_settings = $options->get_all();
    $saved_server = $_SERVER;
    $ca_fixture = tempnam(sys_get_temp_dir(), 'gamb-ca-');
    file_put_contents($ca_fixture, "-----BEGIN CERTIFICATE-----\n" . str_repeat('A', 64) . "\n-----END CERTIFICATE-----\n");

    try {
        TLS_Trust::reset();
        Origin_Transport::reset();

        // 1. sslverify nunca pode ser desabilitado.
        $captured_args = array();
        $res = TLS_Trust::get('https://example.test/site/', array('sslverify' => false, 'timeout' => 10), false, array(), static function (string $url, array $args) use (&$captured_args) {
            $captured_args = $args;
            return array('response' => array('code' => 200), 'headers' => array(), 'body' => 'ok');
        });
        expect(!is_wp_error($res) && $captured_args['sslverify'] === true, 'TLS_Trust impõe sslverify=true mesmo se o chamador enviar false.');

        // 2. Retry em cURL 60 usa CA verificada do sistema mantendo sslverify=true e guarda cache em memória.
        TLS_Trust::reset();
        $calls = array();
        $res = TLS_Trust::get('https://example.test/site/', array('timeout' => 10), false, array($ca_fixture), static function (string $url, array $args) use (&$calls, $ca_fixture) {
            $calls[] = $args;
            if (count($calls) === 1) {
                return new WP_Error('http_request_failed', 'cURL error 60: SSL certificate problem: unable to get local issuer certificate');
            }
            return array('response' => array('code' => 200), 'headers' => array(), 'body' => 'verified');
        });
        expect(!is_wp_error($res) && $calls[0]['sslverify'] === true && ($calls[0]['sslcertificates'] ?? '') === realpath($ca_fixture), 'TLS_Trust usa bundle CA explícito quando configurado.');

        // Retry sem bundle explícito no primeiro envio (simulando falha do bundle WP seguida de sucesso via CA do sistema).
        TLS_Trust::reset();
        $calls = array();
        $res = TLS_Trust::get('https://example.test/site/', array('timeout' => 10, 'sslcertificates' => '/nonexistent/wp-ca.crt'), false, array($ca_fixture), static function (string $url, array $args) use (&$calls, $ca_fixture) {
            $calls[] = $args;
            if (($args['sslcertificates'] ?? '') !== realpath($ca_fixture)) {
                return new WP_Error('http_request_failed', 'cURL error 60: unable to get local issuer certificate');
            }
            return array('response' => array('code' => 200), 'headers' => array(), 'body' => 'system-ca-ok');
        });
        expect(!is_wp_error($res) && TLS_Trust::used_system_ca() && count($calls) >= 2 && $calls[count($calls) - 1]['sslverify'] === true, 'TLS_Trust recupera cURL 60 via bundle CA oficial mantendo verificação TLS obrigatória.');

        // 3. Se todas as CAs falham, retorna o erro original (jamais degrada para sslverify=false).
        TLS_Trust::reset();
        $all_strict = true;
        $failed = TLS_Trust::get('https://example.test/site/', array('timeout' => 10), false, array($ca_fixture), static function (string $url, array $args) use (&$all_strict) {
            if (($args['sslverify'] ?? null) !== true) { $all_strict = false; }
            return new WP_Error('http_request_failed', 'cURL error 60: untrusted root');
        });
        expect(is_wp_error($failed) && $all_strict && str_contains($failed->get_error_message(), 'cURL error 60'), 'TLS_Trust preserva falha TLS quando nenhuma CA confiável valida o certificado.');

        // 4. Origin_Transport bloqueia URLs de outra origem (anti-SSRF).
        $foreign = Origin_Transport::get('https://other.invalid/page/');
        expect(is_wp_error($foreign) && $foreign->get_error_code() === 'gamb_foreign_origin', 'Origin_Transport recusa qualquer URL fora da origem canônica.');

        // 5. Loopback autenticado rejeita ausência de prova, prova adulterada e redirecionamentos.
        TLS_Trust::reset();
        Origin_Transport::reset();
        $GLOBALS['fixture_http'] = static fn($url, $args) => new WP_Error('http_request_failed', 'cURL error 60: SSL certificate problem: unable to get local issuer certificate');

        Origin_Transport::set_loopback_http(static fn($url, $args) => array('response' => array('code' => 200), 'headers' => array('x-gamb-static-context' => 'front=1;error=0'), 'body' => 'spoof'));
        expect(is_wp_error(Origin_Transport::get(home_url('/'))), 'Loopback sem cabeçalho X-Gamb-Static-Proof é recusado.');

        Origin_Transport::reset();
        Origin_Transport::set_loopback_http(static fn($url, $args) => array('response' => array('code' => 200), 'headers' => array('x-gamb-static-context' => 'front=1;error=0', 'x-gamb-static-proof' => str_repeat('0', 64)), 'body' => 'spoof'));
        expect(is_wp_error(Origin_Transport::get(home_url('/'))), 'Loopback com prova criptográfica inválida é recusado.');

        Origin_Transport::reset();
        Origin_Transport::set_loopback_http(static function ($url, $args) {
            $challenge = $args['headers']['X-Gamb-Static-Challenge'] ?? '';
            return array('response' => array('code' => 301), 'headers' => array('x-gamb-static-proof' => Origin_Transport::proof_for($challenge), 'location' => 'https://example.test/site/'), 'body' => '');
        });
        expect(is_wp_error(Origin_Transport::get(home_url('/'))), 'Loopback que retorna redirecionamento 3xx é recusado.');

        // 6. Loopback com prova criptográfica HMAC-SHA256 válida confirma origem e elimina impedimento cURL 60 no diagnóstico!
        Origin_Transport::reset();
        $loopback_calls = array();
        Origin_Transport::set_loopback_http(static function ($url, $args) use (&$loopback_calls) {
            $loopback_calls[] = array($url, $args);
            $challenge = $args['headers']['X-Gamb-Static-Challenge'] ?? '';
            expect(str_starts_with($url, 'http://127.0.0.1:'), 'Loopback conecta estritamente em 127.0.0.1.');
            expect(($args['headers']['Host'] ?? '') === 'example.test', 'Loopback envia Host da origem canônica.');
            expect(($args['headers']['X-Forwarded-Proto'] ?? '') === 'https', 'Loopback informa HTTPS quando a origem canônica é HTTPS.');
            expect($args['redirection'] === 0 && $args['cookies'] === array(), 'Loopback não segue redirecionamentos nem envia cookies.');
            expect(Origin_Transport::valid_challenge($challenge), 'Loopback envia desafio aleatório por requisição.');
            return array(
                'response' => array('code' => 200),
                'headers' => array(
                    'x-gamb-static-context' => 'front=1;error=0',
                    'x-gamb-static-proof' => Origin_Transport::proof_for($challenge),
                ),
                'body' => '<!doctype html><html lang="pt-BR"><head><title>Home</title><link rel="canonical" href="https://example.test/site/"></head><body>OK</body></html>',
            );
        });

        $options->set('delivery_method', 'zip')->set('generate_404', false);
        if (class_exists('WP_HTML_Tag_Processor')) {
            $report = Installation_Checks::run();
            $checks = array_column($report['checks'], null, 'id');
            expect($checks['home']['status'] === 'ok' && str_contains($checks['home']['message'], 'loopback local autenticado'), 'Diagnóstico confirma Home sem impedimento via loopback local autenticado quando cURL 60 ocorre na CA externa.');
        } else {
            $ok = Origin_Transport::get(home_url('/'));
            expect(!is_wp_error($ok) && Origin_Transport::last_mode() === 'loopback_authenticated', 'Origin_Transport autentica loopback com prova HMAC-SHA256.');
        }

        // Segunda página reutiliza porta verificada com novo desafio aleatório.
        $second = Origin_Transport::get(home_url('/pagina/'));
        expect(!is_wp_error($second) && count($loopback_calls) >= 2, 'Páginas subsequentes usam loopback autenticado em cache.');
        $c1 = $loopback_calls[0][1]['headers']['X-Gamb-Static-Challenge'];
        $c2 = $loopback_calls[count($loopback_calls) - 1][1]['headers']['X-Gamb-Static-Challenge'];
        expect($c1 !== $c2, 'Cada requisição loopback gera um novo desafio criptográfico único.');

        // 6b. Proxy externo retornando HTTP 302/403 sem x-gamb-static-context também se autocorrige via loopback autenticado.
        Origin_Transport::reset();
        $GLOBALS['fixture_http'] = static fn($url, $args) => array('response' => array('code' => 302), 'headers' => array('location' => 'https://sso.example.test/login'), 'body' => '');
        Origin_Transport::set_loopback_http(static function ($url, $args) {
            $challenge = $args['headers']['X-Gamb-Static-Challenge'] ?? '';
            return array('response' => array('code' => 200), 'headers' => array('x-gamb-static-context' => 'front=1;error=0', 'x-gamb-static-proof' => Origin_Transport::proof_for($challenge)), 'body' => 'ok');
        });
        $proxy_healed = Origin_Transport::get(home_url('/'));
        expect(!is_wp_error($proxy_healed) && wp_remote_retrieve_response_code($proxy_healed) === 200 && Origin_Transport::last_mode() === 'loopback_authenticated', 'Proxy externo 302 sem confirmação do WordPress se autocorrige via loopback autenticado.');

        // 7. normalize_loopback_export_https só ativa HTTPS para loopback + token HMAC válido.
        $_SERVER = array('REMOTE_ADDR' => '203.0.113.10', 'HTTP_X_GAMB_STATIC_EXPORT' => Frontend_Policy::export_context_token());
        Frontend_Policy::normalize_loopback_export_https();
        expect(empty($_SERVER['HTTPS']), 'Não ativar HTTPS em IP externo mesmo com cabeçalho.');

        $_SERVER = array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_GAMB_STATIC_EXPORT' => 'invalido');
        Frontend_Policy::normalize_loopback_export_https();
        expect(empty($_SERVER['HTTPS']), 'Não ativar HTTPS em loopback sem token HMAC válido.');

        $_SERVER = array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_GAMB_STATIC_EXPORT' => Frontend_Policy::export_context_token());
        Frontend_Policy::normalize_loopback_export_https();
        expect(($_SERVER['HTTPS'] ?? '') === 'on', 'Ativar HTTPS em loopback quando token HMAC é válido e origem canônica usa HTTPS.');
    } finally {
        TLS_Trust::reset();
        Origin_Transport::reset();
        unset($GLOBALS['fixture_http']);
        $_SERVER = $saved_server;
        $GLOBALS['fixture_options'] = $saved_opts;
        foreach ($saved_settings as $k => $v) { $options->set($k, $v); }
        if (is_file($ca_fixture)) { @unlink($ca_fixture); }
    }
})();
