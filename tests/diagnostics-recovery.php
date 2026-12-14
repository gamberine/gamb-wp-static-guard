<?php
declare(strict_types=1);

use GambWPStaticGuard\Installation_Checks as Diagnostics;
use GambWPStaticGuard\Options as Diagnostic_Options;

function get_post_types($args, $output) { return array('page'); }
function locate_template($name) { return ''; }
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $arguments = 1) {}
}

$before = $GLOBALS['fixture_options'];
$settings = Diagnostic_Options::instance();
$previous = $settings->get_all();
try {
    $settings->set('delivery_method', 'zip')->set('generate_404', false);
    foreach (array(6, 7, 28, 60) as $errno) {
        $GLOBALS['fixture_http'] = static function ($url, $args) use ($errno) {
            expect($url === home_url('/') && $args['timeout'] === 15 && $args['redirection'] === 0, 'Consultar a origem efetiva com tempo limite e sem seguir redirecionamentos.');
            return new WP_Error('http_request_failed', 'cURL error ' . $errno . ': internal-secret');
        };
        $report = Diagnostics::run();
        $home = array_column($report['checks'], null, 'id')['home'];
        expect($home['status']==='error' && $home['field']==='origin' && str_contains($home['message'], 'cURL '.$errno) && !str_contains($home['message'], 'internal-secret'), 'Indicar motivo HTTP sem registrar detalhes privados.');
    }
    $settings->set('generate_404', true);
    expect(Diagnostics::latest() === array('stale'=>true), 'Descartar diagnóstico com configuração diferente.');
    $GLOBALS['fixture_http'] = static function ($url, $args) {
        $error = str_contains($url, 'gamb_404_probe=');
        return array('response'=>array('code'=>$error ? 404 : 200), 'headers'=>array('x-gamb-static-context'=>$error ? 'front=0;error=1' : 'front=1;error=0'), 'body'=>'<html><head></head><body>Teste</body></html>');
    };
    if (class_exists('WP_HTML_Tag_Processor')) {
        $report = Diagnostics::run();
        $probe_checks = array_column($report['checks'], null, 'id');
        expect($probe_checks['home']['status']==='ok' && $probe_checks['error']['status']==='ok', 'Uma nova execução usa a configuração e resposta atuais.');
    }
} finally {
    unset($GLOBALS['fixture_http']);
    $GLOBALS['fixture_options'] = $before;
    foreach ($previous as $key=>$value) { $settings->set($key, $value); }
}
