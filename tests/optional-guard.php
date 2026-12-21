<?php
declare(strict_types=1);

use GambWPStaticGuard\Gamb_Static_Auditor as OptionalAuditor;
use GambWPStaticGuard\Gamb_Static_Sanitizer as OptionalSanitizer;
use GambWPStaticGuard\Gamb_Security_Suite as OptionalGuard;
use GambWPStaticGuard\Output_Inventory as OptionalInventory;

(static function () use ($options) {
    $saved = $options->get_all();
    try {
        foreach ($saved as $key => $value) {
            if (strpos($key, 'guard_') === 0 || $key === 'hide_comments') { $options->set($key, false); }
        }
        $html = '<!doctype html><html lang="pt-BR"><head><title>Portal</title>'
            . '<style id="wp-block-library">:root{--wp--preset--color:red}</style>'
            . '<script type="speculationrules">{}</script></head><body class="wp-page theme">'
            . '<!-- preserved --><div class="wp-block-image"><img src="/wp-content/uploads/image.png"></div>'
            . '<script>const asset="/wp-content/themes/example/app.js";</script>'
            . '<a href="javascript:void(0)" target="_blank">Menu</a></body></html>';
        OptionalAuditor::begin();
        OptionalAuditor::assert_safe($html, 'index.html', true, true);
        $report = OptionalAuditor::save(true);
        expect($report['success'] && $report['documents'] === 1, 'Publicar sem exigir os controles GUARD desligados.');
        expect(!in_array('unresolved_cms_reference', array_column($report['checks'], 'code'), true), 'Nao certificar um controle opcional que nao foi aplicado.');
        $sanitized = OptionalSanitizer::sanitize($html);
        foreach (array('wp-block-library', '--wp--preset--color', 'wp-page', 'wp-block-image', '<!-- preserved -->', 'speculationrules') as $marker) {
            expect(str_contains($sanitized, $marker), 'Preservar conteudo com limpeza desligada: ' . $marker);
        }
        expect(!str_contains($sanitized, 'noopener'), 'Respeitar a protecao de links desligada.');
        wp_mkdir_p(get_stylesheet_directory() . '/assets/fonts');
        file_put_contents(get_stylesheet_directory() . '/assets/fonts/relative.woff2', 'wOF2fixture');
        $css = 'body{src:url(../fonts/relative.woff2#font)}';
        $guard = OptionalGuard::get_instance();
        expect($guard->cloak_css_content($css, 't', 'assets/css/main.css') === $css, 'Preservar CSS da origem com camuflagem desligada.');
        $export_css = $guard->cloak_css_content($css, 't', 'assets/css/main.css', true);
        expect(str_contains($export_css, '/v/') && str_contains($export_css, '#font') && !str_contains($export_css, '../fonts/'), 'Resolver recurso relativo e preservar fragmento na copia exportada.');
        expect(OptionalInventory::content_error('legacy.svg', '<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"></svg>') === null, 'Aceitar declaracao publica padrao de fontes SVG legadas.');
        expect(OptionalInventory::content_error('unsafe.svg', '<!DOCTYPE svg [<!ENTITY local SYSTEM "file:///etc/passwd">]><svg></svg>') !== null, 'Recusar declaracoes e entidades XML personalizadas.');
        $directory = __DIR__ . '/runtime/optional-guard';
        wp_mkdir_p($directory);
        file_put_contents($directory . '/index.html', '<html><head><title>Portal</title></head><body><img src="missing.png"></body></html>');
        if (class_exists('WP_HTML_Tag_Processor')) {
            $inventory = new OptionalInventory($directory, home_url('/'), 'https://example.test/release/', 'relative', $options->get_all());
            $inventory_report = $inventory->prepare();
            $missing = array_values(array_filter($inventory_report['findings'], static function ($finding) { return $finding['code'] === 'missing_asset'; }));
            expect($inventory_report['success'] && $missing[0]['severity'] === 'WARN', 'Relatar recurso ausente sem impedir entrega com verificacao estrita desligada.');
        }
        $options->set('guard_strict_static_html', true);
        expect(in_array('unresolved_cms_reference', OptionalAuditor::inspect($html, true, true), true), 'Ativar a verificacao de rotas somente quando solicitada.');
        $blocked = false;
        try { OptionalAuditor::assert_safe($html, 'index.html', true, true); }
        catch (RuntimeException $error) { $blocked = true; }
        expect($blocked, 'Manter o bloqueio de rotas quando o controle esta ativo.');
        $options->set('guard_strict_static_html', false);
        expect(in_array('runtime_error', OptionalAuditor::inspect('Fatal error: fixture'), true), 'Manter a verificacao de erro de execucao na conversao basica.');
        if (class_exists('WP_HTML_Tag_Processor')) {
            $rewritten = OptionalInventory::markup('<div data-mobile-bg="/wp-content/uploads/mobile.jpg" data-caption="Preserve"></div>', static function ($url) { return '/static/mobile.jpg'; }, OptionalInventory::custom_attributes(array()));
            expect(str_contains($rewritten, 'data-mobile-bg="/static/mobile.jpg"') && str_contains($rewritten, 'data-caption="Preserve"'), 'Converter imagem mobile sem exigir cadastro manual do atributo.');
            $color = '<div data-bg="#fff" data-src="placeholder"></div>';
            expect(OptionalInventory::markup($color, static function ($url) { return '/incorrect'; }, OptionalInventory::custom_attributes(array())) === $color, 'Preservar cores e marcadores nos atributos reconhecidos automaticamente.');
        }
        $options->set('guard_hide_theme_identity', true);
        $before_calls = count($GLOBALS['fixture_http_calls'] ?? array());
        $analytics = OptionalSanitizer::sanitize('<html><head><title>Portal</title></head><body><script async src="https://www.googletagmanager.com/gtag/js?id=G-EXAMPLE"></script></body></html>');
        expect(!str_contains($analytics, 'integrity=') && count($GLOBALS['fixture_http_calls'] ?? array()) === $before_calls, 'Preservar endpoint dinamico do Analytics sem SRI remoto fixo nem download durante o tratamento.');
        $large = '/*! @license Fixture */' . str_repeat('/* header */', 20000) . "\nconst text='preserved';\n" . str_repeat('const x=1; ', 200000);
        $result = OptionalGuard::get_instance()->sanitize_js_content($large);
        expect(is_string($result) && str_contains($result, '@license Fixture') && str_contains($result, "const text='preserved';"), 'Sanitizar JavaScript grande sem estouro de regex e preservar licencas e codigo.');
    } finally {
        foreach ($saved as $key => $value) { $options->set($key, $value); }
    }
})();
