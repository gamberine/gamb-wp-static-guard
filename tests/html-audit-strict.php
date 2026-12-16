<?php
declare(strict_types=1);

use GambWPStaticGuard\Gamb_Security_Suite;
use GambWPStaticGuard\Gamb_Static_Auditor as StrictAuditor;
use GambWPStaticGuard\Gamb_Static_Sanitizer as StrictSanitizer;
use GambWPStaticGuard\Installation_Checks as StrictChecks;

(static function () use ($options) {
    $saved = $options->get_all();
    try {
        // 1. Tags void em HTML5 sem barra final legada (W3C Nu Validator).
        if (class_exists('WP_HTML_Tag_Processor')) {
            $options->set('destination_environment', 'preview')->set('destination_host', 'portal.example.org')->set('relative_path', '');
            $final_home = StrictChecks::finalize_document('<!doctype html><html lang="pt-BR"><head><title>Portal</title></head><body>OK</body></html>', 'index.html');
            expect(str_contains($final_home, '<link rel="canonical" href="https://portal.example.org/">') && !str_contains($final_home, '/>'), 'Canonical emitida em HTML5 puro sem barra de fechamento legada.');
            expect(str_contains($final_home, '<meta name="robots" content="noindex, nofollow">') && !str_contains($final_home, '/>'), 'Meta robots emitida em HTML5 puro sem barra de fechamento legada.');
            $final_404 = StrictChecks::finalize_document('<!doctype html><html lang="pt-BR"><head><title>Erro</title></head><body>404</body></html>', '404.html');
            expect(!str_contains($final_404, '/>'), 'Documento 404 emitido em HTML5 puro sem barra de fechamento legada.');
        }

        // 2. Comentários internos em <style> removidos preservando licenças; comentários em <svg> removidos.
        $raw = '<!doctype html><html><head><title>Auditoria</title><style>/* interno */ /*! Copyright MIT */ body{color:#111}</style></head><body>'
            . '<svg viewBox="0 0 10 10"><!-- comentario svg --><circle cx="5" cy="5" r="4"></circle></svg>'
            . '<h1 id="titulo">Inicio</h1><p id="desc">Resumo</p>'
            . '<section aria-labelledby="titulo desc inexistente" aria-describedby="inexistente"><p id="titulo">Dup</p></section>'
            . '<div role="dialog" aria-modal="true" aria-labelledby="orfao">Modal</div>'
            . '<img src="/foto.png"><a href="https://ext.example.org" target="_blank">Abrir</a>'
            . '</body></html>';
        $sanitized = StrictSanitizer::sanitize($raw);
        expect(!str_contains($sanitized, 'interno') && str_contains($sanitized, 'Copyright MIT'), 'Sanitizer remove comentários internos de CSS inline preservando licença.');
        expect(!str_contains($sanitized, 'comentario svg') && !str_contains($sanitized, '<!--'), 'Sanitizer remove comentários inclusive dentro de SVG inline.');
        expect(str_contains($sanitized, 'aria-labelledby="titulo desc"'), 'Sanitizer preserva múltiplos IDs válidos e remove apenas referências órfãs.');
        expect(!str_contains($sanitized, 'aria-describedby='), 'Sanitizer remove aria-describedby totalmente órfão.');
        $sanitized_doc = \GambWPStaticGuard\Gamb_DOM_Parser::parse($sanitized);
        $dialog_label = '';
        foreach ($sanitized_doc->getElementsByTagName('div') as $div) {
            if ($div->getAttribute('role') === 'dialog') { $dialog_label = $div->getAttribute('aria-label'); }
        }
        expect($dialog_label === 'Diálogo', 'Sanitizer garante rótulo acessível em diálogo sem aria-labelledby válido.');
        expect(str_contains($sanitized, 'id="titulo-2"'), 'Sanitizer deduplica IDs repetidos no DOM.');
        expect(str_contains($sanitized, 'alt=""') && str_contains($sanitized, 'decoding="async"'), 'Sanitizer garante alt e decoding=async em imagens.');
        expect(str_contains($sanitized, 'rel="noopener noreferrer"'), 'Sanitizer garante rel=noopener noreferrer em target=_blank.');
        expect(!StrictAuditor::inspect($sanitized, true, true), 'HTML sanitizado é 100% aprovado em todos os controles finais do auditor.');

        // 3. Auditor bloqueia brechas residuais no HTML final.
        $base = '<!doctype html><html lang="pt-BR"><head><title>Portal</title></head><body>%s</body></html>';
        expect(in_array('unsafe_url_scheme', StrictAuditor::inspect(sprintf($base, '<a href="javascript:alert(1)">X</a>'), false, true), true), 'Auditor bloqueia link javascript:.');
        expect(in_array('unsafe_url_scheme', StrictAuditor::inspect(sprintf($base, '<a href="java&#x09;script:alert(1)">X</a>'), false, true), true), 'Auditor bloqueia link javascript: ofuscado.');
        expect(in_array('unsafe_target_blank', StrictAuditor::inspect(sprintf($base, '<a href="https://ext.test" target="_blank">X</a>'), false, true), true), 'Auditor bloqueia target=_blank sem noopener.');
        expect(in_array('duplicate_id', StrictAuditor::inspect(sprintf($base, '<div id="x">1</div><div id="x">2</div>'), false, true), true), 'Auditor bloqueia IDs duplicados.');
        expect(in_array('missing_img_alt', StrictAuditor::inspect(sprintf($base, '<img src="/a.png">'), false, true), true), 'Auditor bloqueia <img> sem atributo alt.');
        expect(in_array('missing_html_lang', StrictAuditor::inspect('<!doctype html><html><head><title>T</title></head><body>OK</body></html>', false, true), true), 'Auditor bloqueia <html> sem lang.');

        $escaped_asset = json_encode('/wp-content/uploads/fixture.png?opaque=do-not-log');
        $residual = sprintf($base, '<img src="/wp-content/uploads/fixture.png?opaque=do-not-log" alt=""><script>window.fixture = true;</script><script type="application/ld+json">{"image":' . $escaped_asset . '}</script>');
        $locations = StrictAuditor::unresolved_reference_locations($residual);
        expect($locations === array('img[src] · wp-content', 'script JSON-LD · wp-content'), 'Auditor localiza rota residual literal e JSON-LD escapado, sem armazenar URLs ou parametros.');
        expect(in_array('unresolved_cms_reference', StrictAuditor::inspect($residual, false, true), true), 'Detalhamento nao enfraquece o bloqueio de rota interna.');

        // 4. CSP estática usa base-uri 'none' (ASVS V3.4.3).
        expect(str_contains(Gamb_Security_Suite::get_htaccess_content(), "base-uri 'none'"), 'Apache .htaccess define base-uri none na CSP.');
        expect(str_contains(Gamb_Security_Suite::get_headers_file_content(), "base-uri 'none'"), 'Arquivo _headers define base-uri none na CSP.');

        // 5. Manual público livre de corrupção de codificação e aprovado no auditor.
        $manual = (string)file_get_contents(dirname(__DIR__) . '/assets/docs/manual.html');
        expect(!preg_match('/\xEF\xBF\xBD|subdom\?nios|n\?o\s|publica\?\?o/', $manual), 'Manual público sem caracteres corrompidos.');
        expect(preg_match('/^\s*\* Version:\s*(\S+)/m', (string) file_get_contents(dirname(__DIR__) . '/gamb-wp-static-guard.php'), $pluginVersion) && str_contains($manual, $pluginVersion[1]), 'Manual público atualizado para a versão atual.');
        expect(!StrictAuditor::inspect($manual, false, true), 'Manual público aprovado em todos os controles estritos.');
    } finally {
        foreach ($saved as $k => $v) { $options->set($k, $v); }
    }
})();
