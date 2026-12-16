<?php
/** Regressões da publicação, recursos públicos e autorização de pausa. */
use GambWPStaticGuard\Gamb_Security_Suite as ExportGuard;
use GambWPStaticGuard\Installation_Checks as ExportChecks;
use GambWPStaticGuard\Operation_Progress as ExportProgress;
use GambWPStaticGuard\Static_Engine as ExportEngine;

if (!function_exists('current_user_can')) {
    function current_user_can($capability) { return $GLOBALS['fixture_capabilities'][$capability] ?? ($GLOBALS['fixture_manage_options'] ?? true); }
}
(static function () use ($options) {
    $saved=$GLOBALS['fixture_options']; $settings=$options->get_all();
    $user=$GLOBALS['fixture_user'] ?? 1;
    try {
        foreach (array('package.json','sub/package-lock.json','composer.json','tsconfig.app.json','vite.config.mjs','library.js.map','library.js.map.br') as $file) {
            expect(!ExportGuard::is_public_asset($file),'Impedir publicação de metadados e mapas: '.$file);
        }
        expect(ExportGuard::is_public_asset('manifest.json') && ExportGuard::is_public_asset('library.mjs'),'Preservar recursos públicos e manifestos de execução.');
        expect(ExportGuard::asset_mime_types()['docx']==='application/vnd.openxmlformats-officedocument.wordprocessingml.document','DOCX usa o mesmo MIME no handler e na publicação.');
        $guard=ExportGuard::get_instance();
        expect(ExportEngine::resolve_public_base(array('delivery_method'=>'local','local_dir'=>'/srv/preview'))==='https://example.test/site/preview/','Derivar o endereço da instalação e da pasta.');
        expect(ExportEngine::resolve_public_base(array('destination_host'=>'example.test/site','relative_path'=>'site'))==='https://example.test/site/','Preservar a raiz sem duplicar o caminho.');
        expect(ExportEngine::resolve_public_base(array('destination_host'=>'public.example.org','destination_scheme'=>'http://'))==='https://public.example.org/','Forçar HTTPS externo.');
        expect(ExportEngine::resolve_public_base(array('destination_host'=>'localhost:8080','destination_scheme'=>'http://'))==='http://localhost:8080/','Permitir HTTP local.');
        foreach (array('test','example.test/other','example.test/site/%2e%2e') as $invalid) {
            $blocked = false;
            try { ExportEngine::resolve_public_base(array('destination_host'=>$invalid)); }
            catch (\RuntimeException $error) { $blocked = true; }
            expect($blocked,'Bloquear domínio pai ou caminho fora da instalação.');
        }
        $options->set('guard_hide_theme_identity',true);
        $literal='const sample="//# sourceMappingURL=literal.map";';
        expect($guard->sanitize_js_content($literal)===$literal,'Preservar texto semelhante a comentário dentro de strings JS.');
        expect(!str_contains($guard->sanitize_js_content("const sample=1;\n//# sourceMappingURL=library.js.map"),'sourceMappingURL='),'Remover diretiva final de depuração.');
        $legal='/*! Copyright authors. MIT License. */';
        expect(str_contains($guard->sanitize_js_content($legal."\nconst sample=1;"),$legal),'Preservar avisos legais das bibliotecas.');

        $options->set('destination_url_type','relative')->set('relative_path','site')->set('destination_host','example.test/site')->set('destination_scheme','https://');
        if (class_exists('WP_HTML_Tag_Processor')) {
            $engine=(new ReflectionClass(ExportEngine::class))->newInstanceWithoutConstructor();
            $metadata='<link rel="canonical" href="https://example.test/site/news/">'
                .'<meta property="og:url" content="https://example.test/site/news/">'
                .'<meta name="twitter:image" content="https://example.test/site/v/social.png">'
                .'<script type="application/ld+json">{"url":"https://example.test/site/news/"}</script>';
            $tile = '<meta name="msapplication-TileImage" content="https://example.test/site/wp-content/uploads/cropped-favicon-270x270.png">';
            $metadataTile = \GambWPStaticGuard\Output_Inventory::markup($tile, static function ($url, $kind, $element) {
                if ($kind !== 'metadata-image' || $element !== 'meta[msapplication-tileimage]') { throw new \RuntimeException('TileImage nao reconhecido como imagem.'); }
                return 'https://example.test/site/v/tile.png';
            });
            expect(str_contains($metadataTile,'/v/tile.png') && !str_contains($metadataTile,'/wp-content/'),'TileImage entra na mesma reescrita de imagens do exportador.');
            $metadata .= $metadataTile;
            foreach (array('relative','absolute','offline') as $mode) {
                $options->set('destination_url_type',$mode)->set('relative_path','preview')->set('destination_host','preview.test');
                $rewritten=$engine->apply_url_replacement_mode($metadata.'<a href="https://example.test/site/news/">News</a>','news/index.html');
                expect(strpos($rewritten,$metadata)===0,'Preservar URLs absolutas dos metadados no modo '.$mode.'.');
                expect(!str_contains(substr($rewritten,strlen($metadata)),'https://example.test/site/'),'Converter navegação sem alterar os metadados no modo '.$mode.'.');
            }
            $options->set('destination_url_type','relative')->set('relative_path','site')->set('destination_host','example.test/site');
            $inject=new ReflectionMethod(ExportEngine::class,'inject_local_search_script');$inject->setAccessible(true);
            $options->set('search_bind_theme_fields',false);
            foreach (array('<p>Sem busca</p>','<input type="search">','<input type="search" data-gamb-search hidden>','<input name="s" data-gamb-search disabled>','<input name="s" type="hidden">') as $body) {
                $html='<html><body>'.$body.'</body></html>';
                expect($inject->invoke($engine,$html)===$html,'Não inserir busca em página sem campo ativo: '.$body);
            }
            foreach (array('<input type="search" data-gamb-search>','<input name="s" data-gamb-search>','<div data-gamb-search><input class="wide search-field"></div>') as $body) {
                $html='<html><body>'.$body.'</body></html>';$withSearch=$inject->invoke($engine,$html);
                expect(str_contains($withSearch,'id="gamb-static-search"'),'Inserir busca somente para campo compatível: '.$body);
                expect($inject->invoke($engine,$withSearch)===$withSearch,'Não duplicar o script de busca.');
            }
            $options->set('search_bind_theme_fields',true);
            expect(str_contains($inject->invoke($engine,'<html><body><input name="s"></body></html>'),'data-bind-theme="1"'),'Configuração explícita permite montar nos campos do tema.');
            $options->set('search_bind_theme_fields',false);
        }
        $script = 'const re = /^#([^\/]+)$/i; const src = "/site/v/abc";';
        expect(ExportEngine::rewrite_exported_js($script,'v/script.js') === $script,'Preservar modulo e expressoes regulares na mesma raiz.');
        if ($fixture = getenv('GAMB_BROWSER_SCRIPT_FIXTURE')) {
            $js = $guard->sanitize_js_content(file_get_contents($fixture));
            $out = ExportEngine::rewrite_exported_js($js,'v/jquery.js');
            expect($out === $js,'Preservar o JavaScript real das bibliotecas.');
            file_put_contents(__DIR__.'/runtime/browser-boot-fixture.js',$out);
        }

        if (class_exists('WP_HTML_Tag_Processor')) {
            $options->set('destination_url_type','relative')->set('relative_path','preview')->set('destination_host','preview.test')->set('destination_scheme','https://')->set('destination_environment','preview');
            $engine=ExportEngine::get_instance();
            $external='https://production.test/site/news/';
            expect($engine->apply_url_replacement_mode($external,'index.html')===$external,'Preservar navegação intencional para produção.');
            expect($engine->apply_url_replacement_mode('/preview/news/','index.html')==='/preview/news/','Não duplicar o caminho do destino.');
            $html='<html><head><link rel="canonical" href="/old"><link rel="canonical" href="/duplicate"><meta name="robots" content="index"><meta name="robots" content="all"></head><body></body></html>';
            $final=ExportChecks::finalize_document($html,'news/index.html');
            expect(substr_count($final,'rel="canonical"')===1 && str_contains($final,'href="https://preview.test/preview/news/"'),'Canonical única, absoluta e baseada no destino.');
            expect(substr_count($final,'name="robots"')===1 && str_contains($final,'content="noindex, nofollow"'),'Preview usa uma única política de robôs.');
            expect($engine->apply_url_replacement_mode($final,'news/index.html')===$final,'Reescrita posterior preserva canonical absoluta.');
            expect(!str_contains(ExportChecks::finalize_document($html,'404.html'),'canonical'),'404 continua sem canonical.');
            expect(str_contains(ExportGuard::get_htaccess_content(),'Header always set X-Robots-Tag "noindex, nofollow"'),'Preview gera header no Apache.');
            $options->set('destination_environment','production');
            expect(!str_contains(ExportGuard::get_htaccess_content(),'X-Robots-Tag'),'Produção preserva sua política de headers.');
            expect(str_contains(ExportChecks::finalize_document($html,'news/index.html'),'content="index"'),'Produção preserva a política de robôs da origem.');
            $dir=sys_get_temp_dir().'/gamb-final-sri-'.bin2hex(random_bytes(8)); mkdir($dir.'/v',0777,true);
            try {
                file_put_contents($dir.'/v/final.css','body{color:green}');
                file_put_contents($dir.'/v/final.js','window.sriExample = true;');
                $asset = '<link rel="stylesheet" href="/preview/v/final.css" media="screen">';
                $script = "<script async defer src='../v/final.js?rev=2' crossorigin='use-credentials'></script>";
                $existing = '<link rel="stylesheet" href="/preview/v/final.css" crossorigin="anonymous" integrity="old">';
                $hash = 'sha384-'.base64_encode(hash_file('sha384',$dir.'/v/final.css',true));
                $js_hash = 'sha384-'.base64_encode(hash_file('sha384',$dir.'/v/final.js',true));
                $options->set('refresh_local_integrity',true)->set('disable_local_integrity',false);
                $hashes = array();
                $refreshed = ExportChecks::refresh_integrity($asset,$dir,'index.html',$hashes);
                expect(str_contains($refreshed,$hash) && str_contains($refreshed,'crossorigin="anonymous"') && str_contains($refreshed,'media="screen"'),'Adicionar SRI e crossorigin sem alterar media.');
                $updated_script = ExportChecks::refresh_integrity($script,$dir,'news/index.html',$hashes);
                expect(str_contains($updated_script,$js_hash) && str_contains($updated_script,"async defer src='../v/final.js?rev=2' crossorigin='use-credentials'"),'Resolver script aninhado e preservar os atributos e as aspas existentes.');
                $second = ExportChecks::refresh_integrity(str_replace('/preview/v/', '../v/', $asset),$dir,'news/index.html',$hashes);
                expect(str_contains($second,$hash) && count($hashes)===2,'Reutilizar um hash por caminho físico entre páginas.');
                expect(ExportChecks::refresh_integrity($existing,$dir)===$existing,'Preservar o SRI e o crossorigin já declarados na geração padrão.');
                $skipped = '<script>const x=1;</script><script src="data:text/javascript,x"></script><script src="https://cdn.test/final.js"></script><script src="https://cdn.test/final.js" integrity="sha256-external"></script>';
                expect(ExportChecks::refresh_integrity($skipped,$dir)===$skipped,'Ignorar scripts inline, data e CDN na etapa local.');
                $ambiguous = '<base href="https://cdn.test/">'.$asset;
                expect(ExportChecks::refresh_integrity($ambiguous,$dir)===$ambiguous,'Evitar hash local quando base altera a resolução da URL no navegador.');
                $missing = '<script src="/preview/v/unavailable.js?token=private"></script>';
                ExportChecks::refresh_integrity($missing,$dir,'index.html',$hashes);
                $mixed = ExportChecks::refresh_integrity($missing.$asset,$dir,'news/index.html',$hashes);
                $messages = array_column($options->get('archive_status_messages',array()),'message');
                $warnings = array_filter($messages,static fn($message)=>str_contains($message,'unavailable.js'));
                expect(str_contains($mixed,$hash) && str_contains($mixed,$missing) && count($warnings)===1 && !str_contains(implode('',$warnings),'private'),'Registrar ausência uma vez sem interromper a geração nem registrar query.');
                file_put_contents($dir.'/v/final.css','body{color:blue}');
                $new_hash = 'sha384-'.base64_encode(hash_file('sha384',$dir.'/v/final.css',true));
                $new_build = ExportChecks::refresh_integrity($asset,$dir);
                expect(str_contains($new_build,$new_hash) && !str_contains($new_build,$hash),'Uma nova execução usa os novos bytes.');
                $options->set('refresh_local_integrity',false);
                expect(!str_contains(ExportChecks::refresh_integrity($refreshed,$dir),'integrity='),'Descartar hash obsoleto com geração desligada.');
                expect(str_contains(ExportChecks::refresh_integrity($new_build,$dir),$new_hash),'Preservar hash válido com geração desligada.');
                expect(ExportChecks::refresh_integrity($asset,$dir)===$asset,'Geração desligada não acrescenta SRI.');
                $options->set('disable_local_integrity',true);
                expect(!str_contains(ExportChecks::refresh_integrity($new_build,$dir),'integrity='),'Permitir desativação explícita do SRI local.');
                expect(ExportChecks::refresh_integrity($skipped,$dir)===$skipped,'A desativação local preserva recursos externos.');
            } finally { unlink($dir.'/v/final.js'); unlink($dir.'/v/final.css'); rmdir($dir.'/v'); rmdir($dir); }
        }

        $GLOBALS['fixture_manage_options']=true; $GLOBALS['fixture_user']=1;
        $job=ExportProgress::create('export');
        expect(!is_wp_error($job),'Reservar publicação para testar controle.');
        $request=static function($id,$action){return new class($id,$action){private $id;private $action;function __construct($id,$action){$this->id=$id;$this->action=$action;}function get_param($key){return $key==='id'?$this->id:($key==='action'?$this->action:$this->id);}};};
        $paused=ExportProgress::control($request($job['id'],'pause'));
        expect(!is_wp_error($paused)&&$paused['status']==='pausing','Solicitar pausa sem executar outro worker.');
        expect(is_wp_error(ExportProgress::create('settings')),'Pausa solicitada mantém exclusão de operações concorrentes.');
        expect(is_wp_error(ExportProgress::control($request('obsolete','resume'))),'Recusar identificador obsoleto.');
        expect(is_wp_error(ExportProgress::control($request($job['id'],'invalid'))),'Recusar comando desconhecido.');
        $GLOBALS['fixture_user']=2;
        expect(is_wp_error(ExportProgress::control($request($job['id'],'resume'))),'Recusar controle de publicação de outro usuário.');
        $GLOBALS['fixture_user']=1; $GLOBALS['fixture_manage_options']=false;
        expect(is_wp_error(ExportProgress::control($request($job['id'],'resume'))),'Exigir permissão administrativa no próprio callback.');
        $GLOBALS['fixture_manage_options']=true;
        expect(!is_wp_error(ExportProgress::control($request($job['id'],'resume'))),'Autorizar continuação da operação reservada.');
        ExportProgress::execute($request($job['id'],'resume'),'export',static function(){ExportProgress::phase('export',3,6,1,2,'Processando unidade.');return array('success'=>true);});
        expect(ExportProgress::snapshot()['status']==='success','Concluir a operação controlada.');
        expect(is_wp_error(ExportProgress::control($request($job['id'],'pause'))),'Recusar pausa após conclusão.');
        $queued = ExportProgress::create('diagnostics');
        expect(ExportProgress::control($request($queued['id'],'cancel'))['status']==='cancelled','Cancelar execução reservada antes do worker iniciar.');
        expect(is_wp_error(ExportProgress::execute($request($queued['id'],'cancel'),'diagnostics',static fn()=>array('success'=>true))),'Pedido cancelado não inicia novamente com o mesmo identificador.');
        ExportProgress::execute(null, 'diagnostics', static function () {
            $state = ExportProgress::snapshot();
            update_option(ExportProgress::CONTROL_OPTION, array('id'=>$state['id'], 'action'=>'cancel'), false);
            ExportProgress::checkpoint(true);
            throw new RuntimeException('A execução cancelada não deve chegar à gravação.');
        });
        expect(ExportProgress::snapshot()['status']==='cancelled'&&!get_option(ExportProgress::CONTROL_OPTION), 'Cancelar em ponto seguro e limpar o comando concluído.');
    } finally {
        $GLOBALS['fixture_options']=$saved; $GLOBALS['fixture_user']=$user; unset($GLOBALS['fixture_manage_options']);
        foreach($settings as $key=>$value){$options->set($key,$value);}
    }
})();
