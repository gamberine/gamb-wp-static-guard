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
        $residual = sprintf($base, '<img src="/wp-content/uploads/fixture.png?opaque=do-not-log" alt=""><script type="application/ld+json">{"image":' . $escaped_asset . '}</script>');
        $locations = StrictAuditor::unresolved_reference_locations($residual);
        expect($locations === array('img[src] · wp-content', 'script JSON-LD · wp-content'), 'Auditor localiza rota residual literal e JSON-LD escapado, sem armazenar URLs ou parametros.');
        expect(in_array('unresolved_cms_reference', StrictAuditor::inspect($residual, false, true), true), 'Detalhamento nao enfraquece o bloqueio de rota interna.');

        // 4. Native fix for the exact Acolher CF7 REST configuration.
        $cf7 = '<script src="/wp-content/plugins/contact-form-7/includes/js/index.js"></script>'
            . '<script id="contact-form-7-js-translations">( function(domain,translations){wp.i18n.setLocaleData(translations,domain);} )("contact-form-7",{});</script>'
            . '<script id="contact-form-7-js-before">var wpcf7 = {"api":{"root":"https:\\/\\/example.test\\/wp-json\\/","namespace":"contact-form-7\\/v1"}};</script>';
        $shared = '<script>wp.i18n.setLocaleData({"text direction\\u0004ltr":["ltr"]});</script>';
        $candidate = sprintf($base, $shared.$cf7.'<p>WordPress, PHP e theme sao termos editoriais.</p>');
        $removed=0;
        $fixed=StrictSanitizer::remove_unused_contact_form_assets($candidate,$removed);
        expect($removed===3 && !str_contains($fixed,'contact-form-7') && !str_contains($fixed,'wp-json') && str_contains($fixed,'wp.i18n.setLocaleData') && str_contains($fixed,'WordPress, PHP'), 'Remove bundle CF7 sem formulario e conserva biblioteca e texto editorial.');
        $with_source = str_replace('}};</script>', '}};' . "\n//# sourceURL=contact-form-7-js-before\n</script>", $candidate);
        expect(str_contains($with_source,'sourceURL=contact-form-7-js-before') && !str_contains(StrictSanitizer::remove_unused_contact_form_assets($with_source),'wp-json'),'Reconhece anotacao sourceURL real do WordPress.');
        expect(StrictSanitizer::remove_unused_contact_form_assets($fixed,$removed)===$fixed && $removed===0, 'Correcao CF7 idempotente.');
        $form=sprintf($base,$cf7.'<form class="wpcf7-form"><input name="your-name"></form>');
        expect(StrictSanitizer::remove_unused_contact_form_assets($form)===$form, 'Preserva formulario CF7 real e toda sua configuracao.');
        $dynamic=sprintf($base,$cf7.'<script>window.wpcf7.init(document.querySelector("form"));</script>');
        expect(StrictSanitizer::remove_unused_contact_form_assets($dynamic)===$dynamic, 'Preserva consumidor dinamico desconhecido.');
        $options->set('guard_hide_language_stack',false);
        expect(StrictSanitizer::remove_unused_contact_form_assets($candidate)===$candidate,'Respeita o controle GUARD desligado.');
        $options->set('guard_hide_language_stack',true);
        $dist=ABSPATH.'wp-includes/js/dist/';
        if (!is_dir($dist)) { mkdir($dist,0777,true); }
        file_put_contents($dist.'hooks.min.js','window.wp={hooks:{}};');
        file_put_contents($dist.'i18n.min.js','window.wp.i18n={setLocaleData:function(){}};');
        $locale='<script id="wp-i18n-js-after">wp.i18n.setLocaleData( { \'text direction\u0004ltr\': [ \'ltr\' ] } );' . "\n//# sourceURL=wp-i18n-js-after\n" . '</script>';
        $core='<script id="wp-hooks-js" src="/wp-includes/js/dist/hooks.min.js"></script><script id="wp-i18n-js" src="/wp-includes/js/dist/i18n.min.js"></script>'.$locale;
        $orphan=sprintf($base,$core.$cf7.'<script>document.querySelector("body");</script>');
        $fixed=StrictSanitizer::remove_unused_contact_form_assets($orphan,$removed);
        expect($removed===6 && !str_contains($fixed,'wp.i18n') && !str_contains($fixed,'wp-includes') && str_contains($fixed,'document.querySelector'),'Remove i18n/hooks orfaos sem remover JS independente.');
        $used=sprintf($base,$core.$cf7.'<script>wp.i18n.__("Hello")</script>');
        $fixed=StrictSanitizer::remove_unused_contact_form_assets($used,$removed);
        expect($removed===3 && str_contains($fixed,'wp.i18n.__') && str_contains($fixed,'wp-includes'),'Preserva i18n compartilhado quando existe consumidor.');
        $unknown=sprintf($base,$core.$cf7.'<script src="https://cdn.example.test/widget.js"></script>');
        expect(StrictSanitizer::remove_unused_contact_form_assets($unknown)===$unknown,'Preserva dependencias quando ha JavaScript externo nao inspecionavel.');

        $trace=StrictAuditor::technical_references("<p>WordPress PHP theme</p>\n<script>wp.i18n.setLocaleData({});\nvar a='/wp-json/';</script>",'html');
        expect(count($trace)===2 && $trace[0]['category']==='cms_route' && $trace[0]['line']===3 && $trace[1]['category']==='wp_runtime' && $trace[1]['line']===2,'Classifica rota e biblioteca, localiza linhas e nao sinaliza texto editorial.');
        expect(StrictAuditor::technical_references("<p>WordPress PHP theme</p>",'html')===array(),'Nao confunde conteudo editorial com codigo.');
        $trace=StrictAuditor::technical_references(".wp-block-test{}\nurl('/wp-content/themes/a.png')",'css');
        expect($trace[0]['line']===2 && $trace[0]['severity']==='WARN','Rastreia CSS com rota residual.');
        $trace=StrictAuditor::technical_references("var a='https://example.test/endpoint.php?key=private';",'js');
        expect($trace[0]['category']==='php_endpoint' && !str_contains(json_encode($trace),'private'),'Rastreia PHP sem armazenar parametros.');
        StrictAuditor::begin('conversion');
        StrictAuditor::record_repair('index.html',3);
        $repair=StrictAuditor::save(true);
        expect($repair['success'] && $repair['repairs'][0]['removed']===3,'Registra reparo automatico sem sinalizar erro.');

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
