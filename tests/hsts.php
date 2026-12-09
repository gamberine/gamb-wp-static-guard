<?php
/** Exercise the origin hook and both export formats without loading WordPress. */
namespace GambWPStaticGuard;

function is_ssl() { return $GLOBALS['fixture_hsts_ssl'] ?? false; }
function add_filter($name, $callback, $priority = 10, $accepted = 1) { $GLOBALS['fixture_hsts_filters'][$name][] = $callback; }
function add_action($name, $callback, $priority = 10, $accepted = 1) {}
function remove_action($name, $callback, $priority = 10) {}

(static function () {
    $options = Options::instance();
    $settings = $options->get_all();
    $method = new \ReflectionMethod(Gamb_Security_Suite::class, 'enforce_origin_hardening');
    $method->setAccessible(true);
    try {
        $options->set('guard_security_headers', true);
        $GLOBALS['fixture_hsts_filters'] = array();
        $method->invoke(Gamb_Security_Suite::get_instance());
        $filter = $GLOBALS['fixture_hsts_filters']['wp_headers'][0];
        $GLOBALS['fixture_hsts_ssl'] = true;
        $headers = $filter(array('Existing-Header' => 'preserved'));
        \expect($headers['Strict-Transport-Security'] === 'max-age=31536000; includeSubDomains', 'HTTPS origin protects subdomains for one year.');
        \expect($headers['Existing-Header'] === 'preserved', 'Origin preserves unrelated headers.');
        $GLOBALS['fixture_hsts_ssl'] = false;
        \expect(!isset($filter(array())['Strict-Transport-Security']), 'HTTP origin does not emit HSTS.');

        $apache = Gamb_Security_Suite::get_htaccess_content();
        \expect(strpos($apache, 'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains" env=HTTPS') !== false, 'Apache export protects subdomains only over HTTPS.');
        \expect(substr_count($apache, 'Strict-Transport-Security') === 1, 'Apache export has a single HSTS policy.');
        $headersFile = Gamb_Security_Suite::get_headers_file_content();
        \expect(strpos($headersFile, "  Strict-Transport-Security: max-age=31536000; includeSubDomains\n") !== false, 'Static host rules and publication view protect subdomains.');
        \expect(substr_count($headersFile, 'Strict-Transport-Security') === 1, 'Static host rules have a single HSTS policy.');
        \expect(stripos($headersFile, 'preload') === false, 'HSTS does not opt the domain into preload.');

        $options->set('guard_security_headers', false);
        $GLOBALS['fixture_hsts_filters'] = array();
        $method->invoke(Gamb_Security_Suite::get_instance());
        \expect(!isset($GLOBALS['fixture_hsts_filters']['wp_headers']), 'Disabling origin headers preserves the administrator choice.');
    } finally {
        foreach ($settings as $key => $value) { $options->set($key, $value); }
        unset($GLOBALS['fixture_hsts_filters'], $GLOBALS['fixture_hsts_ssl']);
    }
})();
