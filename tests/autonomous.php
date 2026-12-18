<?php
declare(strict_types=1);
use GambWPStaticGuard\Output_Inventory as Output;
use GambWPStaticGuard\Local_Delivery as Delivery;
use GambWPStaticGuard\Publication_Error as ErrorPage;
use GambWPStaticGuard\Installation_Checks as Checks;
use GambWPStaticGuard\Static_Engine as Engine;

(static function()use($options){
    $saved=$options->get_all();$fixtures=require __DIR__.'/fixtures/autonomous.php';
    $base=__DIR__.'/runtime/autonomous';wp_mkdir_p($base);
    $write=static function(string $root,array $files):void{foreach($files as$name=>$data){wp_mkdir_p(dirname($root.'/'.$name));file_put_contents($root.'/'.$name,$data);}};
    $reset=static function(string $root)use($base):void{
        if(!str_starts_with(wp_normalize_path($root),wp_normalize_path($base).'/'))throw new RuntimeException('Invalid fixture root');
        $erase=static function(string $path,bool $directory):void{for($attempt=0;$attempt<20;$attempt++){if($directory?@rmdir($path):@unlink($path))return;clearstatcache(true,$path);if(!file_exists($path)&&!is_link($path))return;usleep(50000);}throw new RuntimeException('Fixture remains locked after bounded cleanup.');};
        if(is_dir($root)){foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST)as$file){$erase($file->getPathname(),$file->isDir()&&!$file->isLink());}}
        else wp_mkdir_p($root);
    };
    try{
        $archive=$base.'/transaction';$destination=$base.'/destination';$reset($archive);$reset($destination);
        $write($destination,array('index.html'=>'last valid delivery','old.css'=>'body{}','config.json'=>'{"old":"private"}','.htaccess'=>'original server policy','.gamb-static-files.json'=>json_encode(array('index.html','old.css','config.json','.htaccess'))));
        $write($archive,array('index.html'=>'new delivery','app.js'=>'window.ready=true;'));
        try{Delivery::publish($archive,$destination,true,static function($done){if($done===1)throw new RuntimeException('Synthetic interruption');});expect(false,'Interromper entrega sintética.');}catch(RuntimeException $error){expect(file_get_contents($destination.'/index.html')==='last valid delivery','Restaurar bytes anteriores após falha de entrega.');}
        expect(is_file($destination.'/old.css')&&!is_file($destination.'/app.js'),'Preservar obsoletos e remover novos após rollback.');
        expect(json_decode(file_get_contents($destination.'/.gamb-static-files.json'),true)===array('index.html','old.css','config.json','.htaccess')&&file_get_contents($destination.'/config.json')==='{"old":"private"}','Restaurar manifesto anterior e seus arquivos gerenciados.');
        Delivery::publish($archive,$destination,true);
        expect(file_get_contents($destination.'/index.html')==='new delivery'&&!is_file($destination.'/old.css')&&!is_file($destination.'/config.json'),'Entrega concluída remove arquivos gerenciados obsoletos, inclusive configurações antigas.');
        expect(file_get_contents($destination.'/.htaccess')==='original server policy','Não modificar a política existente do servidor.');
        $write($destination,array('foreign.json'=>'{"foreign":true}'));$write($archive,array('foreign.json'=>'{"new":true}'));
        try{Delivery::publish($archive,$destination,true);expect(false,'Recusar colisão com arquivo não gerenciado.');}catch(RuntimeException $error){expect(file_get_contents($destination.'/foreign.json')==='{"foreign":true}','Preservar arquivo de outro trabalho.');}

        foreach(array('css','js','json','pdf')as$type){expect(Output::content_error('resource.'.$type,'<!doctype html><html><body>HTTP 200 error</body></html>')!==null,'Recusar HTML HTTP 200 como '.$type);}
        expect(Output::normalize_url_path('/')==='/' && Output::normalize_url_path('/noticias/')==='/noticias/','Normalizar a raiz da entrega sem duplicar barra, preservando subpastas.');
        expect(Output::content_error('guide.pdf',"%PDF-1.4\n%%EOF\n")===null,'Aceitar assinatura de PDF.');
        expect(!Output::permitted('settings.php')&&!Output::permitted('backups/site.zip')&&!Output::permitted('config.json')&&!Output::permitted('app.js.map'),'Excluir código, configurações, backups e mapas da saída.');
        expect(!GambWPStaticGuard\Gamb_Security_Suite::is_public_asset('config.json')&&!GambWPStaticGuard\Gamb_Security_Suite::is_public_asset('secrets.local.json'),'Impedir tokenização que oculte o nome de um arquivo privado.');

        if(!class_exists('WP_HTML_Tag_Processor'))return;
        foreach(array('destination_host'=>'delivery.example','destination_scheme'=>'https://','relative_path'=>'release','destination_url_type'=>'relative','destination_environment'=>'production','static_url_attributes'=>'data-file','static_external_hosts'=>'cdn.example','search_bind_theme_fields'=>false)as$key=>$value)$options->set($key,$value);
        $engine=(new ReflectionClass(Engine::class))->newInstanceWithoutConstructor();$singleton=(new ReflectionClass(Engine::class))->getProperty('instance');$singleton->setAccessible(true);$singleton->setValue(null,$engine);
        $inject=new ReflectionMethod(Engine::class,'inject_local_search_script');$inject->setAccessible(true);
        $prepare=static function(string $name,string $mode='relative')use($fixtures,$base,$reset,$write,$options,$engine,$inject):array{
            $root=$base.'/'.$name.'-'.$mode;$reset($root);$files=$fixtures[$name];$options->set('destination_url_type',$mode);
            if($name==='alpha'){foreach(array('layout'=>'css','app'=>'js','picture'=>'svg','symbols'=>'svg')as$alias=>$ext)$files['v/'.$alias]=$files['v/'.$alias.'.'.$ext];}
            foreach($files as$file=>&$data){if(substr($file,-5)==='.html'){$data=$engine->apply_url_replacement_mode($data,$file);$data=Checks::finalize_document($data,$file);if($file!=='404.html')$data=$inject->invoke($engine,$data,$file);}}unset($data);
            $approved=array();
            if($name==='alpha'){
                $files['static/search.js']=file_get_contents(dirname(__DIR__).'/assets/static-search.js');$approved=array('index.html','news/deep/index.html');
                $files['search-index.json']=json_encode(array(array('url'=>$mode==='offline'?'news/deep/index.html':'/release/news/deep/','title'=>'Educação <img src=x onerror="window.injected=true">','content'=>'Educação pública aprovada','excerpt'=>'Resumo <b>literal</b>')));
            }
            $files['private.php']='<?php secret';$files['config.json']='{"private":true}';$files['backups/archive.zip']='private';$files['debug.log']='private';$files['app.js.map']='private';
            $write($root,$files);
            $graph=new Output($root,home_url('/'),'https://delivery.example/release/',$mode,array_merge($options->get_all(),array('approved_search_pages'=>$approved)));
            $report=$graph->prepare();Checks::finalize_integrity($root);$graph->refresh_hashes();
            return array($root,$report);
        };
        foreach(array('relative','absolute','offline')as$mode){
            list($alpha,$reportA)=$prepare('alpha',$mode);list($beta,$reportB)=$prepare('beta',$mode);
            $htmlA=file_get_contents($alpha.'/index.html');$htmlB=file_get_contents($beta.'/index.html');
            expect(str_contains($htmlA,'gamb-static-search')&&!str_contains($htmlB,'gamb-static-search'),'Busca apenas em montagem explícita: '.$mode);
            expect(!is_file($alpha.'/v/layout')&&str_contains($htmlA,'layout.css'),'Alias com extensão e tipo estático: '.$mode);
            expect(file_get_contents($alpha.'/v/app.js')===$fixtures['alpha']['v/app.js'],'Preservar JavaScript sem substituição cega: '.$mode);
            expect(str_contains($htmlA,'https://outside.example/site/news/'),'Preservar navegação externa: '.$mode);
            expect(str_contains($htmlA,'content="https://delivery.example/release/"')&&str_contains($htmlA,'Texto original Alpha'),'Ajustar URL social e preservar texto: '.$mode);
            expect(str_contains($htmlB,'id="same"')&&substr_count($htmlB,'id="same"')===2&&str_contains($htmlB,'aria-labelledby="absent"')&&!str_contains($htmlB,'alt=""'),'Preservar IDs, ARIA e alt para revisão editorial: '.$mode);
            $codes=array_column($reportB['findings'],'code');expect(in_array('duplicate_id',$codes,true)&&in_array('missing_anchor',$codes,true),'Diagnosticar IDs e âncoras com página e elemento: '.$mode);
            expect(!is_file($alpha.'/private.php')&&!is_file($alpha.'/config.json')&&!is_file($alpha.'/backups/archive.zip')&&!is_file($alpha.'/app.js.map'),'Remover arquivos privados do pacote: '.$mode);
            $processor=new WP_HTML_Tag_Processor($htmlA);$validSri=false;
            while($processor->next_tag('LINK')){if($processor->get_attribute('rel')==='stylesheet'){$validSri=$processor->get_attribute('integrity')==='sha384-'.base64_encode(hash_file('sha384',$alpha.'/v/layout.css',true));}}
            expect($validSri,'SRI calculado sobre CSS final com referências convertidas: '.$mode);
            expect($reportA['network_requests']===0&&$reportB['network_requests']===0,'Inventariar sem acesso à origem: '.$mode);
        }
        $options->set('destination_url_type','relative');
        list($invalid)=$prepare('alpha');file_put_contents($invalid.'/v/app.js','<!doctype html><html>HTTP 200</html>');
        try{(new Output($invalid,home_url('/'),'https://delivery.example/release/','relative',array_merge($options->get_all(),array('approved_search_pages'=>array('index.html','news/deep/index.html')))))->prepare();expect(false,'Recusar recurso com MIME incompatível.');}catch(RuntimeException $error){expect(!get_option(Output::REPORT_OPTION)['success'],'Registrar MIME incompatível como impedimento.');}
        list($invalid)=$prepare('alpha');unlink($invalid.'/images/tile.svg');
        try{(new Output($invalid,home_url('/'),'https://delivery.example/release/','relative',array_merge($options->get_all(),array('approved_search_pages'=>array('index.html','news/deep/index.html')))))->prepare();expect(false,'Recusar recurso obrigatório ausente.');}catch(RuntimeException $error){expect(in_array('missing_asset',array_column(get_option(Output::REPORT_OPTION)['findings'],'code'),true),'Distinguir recurso obrigatório ausente de link quebrado.');}
        list($invalid)=$prepare('alpha');file_put_contents($invalid.'/search-index.json',json_encode(array(array('url'=>'https://outside.example/private/','title'=>'private','excerpt'=>'private','content'=>'private'))));
        try{(new Output($invalid,home_url('/'),'https://delivery.example/release/','relative',array_merge($options->get_all(),array('approved_search_pages'=>array('index.html')))))->prepare();expect(false,'Recusar índice fora do conteúdo aprovado.');}catch(RuntimeException $error){expect(in_array('unapproved_search_page',array_column(get_option(Output::REPORT_OPTION)['findings'],'code'),true),'Validar escopo público do índice.');}
        foreach(array('alpha','beta')as$name){$html=ErrorPage::replace_content($fixtures[$name]['404.html'],'Mensagem de espera <literal>',503);expect($html!==null&&str_contains($html,'Layout '.ucfirst($name))&&str_contains($html,'Rodap')&&str_contains($html,'&lt;literal&gt;'),'Manter layout e escapar mensagem na fixture '.$name);expect(!str_contains($html,'404 '.ucfirst($name)),'Substituir somente o conteúdo do modelo de erro '.$name);}
        foreach(array('cdn.example'=>true,'unapproved.example'=>false)as$host=>$allowed){
            list($external)=$prepare('beta');$html=file_get_contents($external.'/index.html');file_put_contents($external.'/index.html',str_replace('</head>','<link rel="stylesheet" href="https://'.$host.'/theme.css"></head>',$html));
            try{$report=(new Output($external,home_url('/'),'https://delivery.example/release/','relative',$options->get_all()))->prepare();expect($allowed&&in_array('external_allowed',array_column($report['findings'],'code'),true),'Distinguir dependência externa permitida.');}
            catch(RuntimeException $error){expect(!$allowed&&in_array('external_dependency',array_column(get_option(Output::REPORT_OPTION)['findings'],'code'),true),'Bloquear dependência externa não autorizada.');}
        }
        list($wrongImport)=$prepare('beta');file_put_contents($wrongImport.'/assets/site.css','@import url("site.js");');
        try{(new Output($wrongImport,home_url('/'),'https://delivery.example/release/','relative',$options->get_all()))->prepare();expect(false,'Recusar JavaScript no lugar de CSS importado.');}catch(RuntimeException $error){expect(in_array('mime_mismatch',array_column(get_option(Output::REPORT_OPTION)['findings'],'code'),true),'Verificar tipo esperado de @import url.');}
        list($wrongImage)=$prepare('beta');file_put_contents($wrongImage.'/assets/shape.svg','<html><svg></svg></html>');
        try{(new Output($wrongImage,home_url('/'),'https://delivery.example/release/','relative',$options->get_all()))->prepare();expect(false,'Recusar HTML com SVG no lugar de imagem SVG.');}catch(RuntimeException $error){expect(in_array('mime_mismatch',array_column(get_option(Output::REPORT_OPTION)['findings'],'code'),true),'Validar documento SVG, além da extensão.');}
        $script='<script>const path="/site/wp-content/themes/example/style.css";const re=/^#([^\\/]+)$/;</script>';
        expect(GambWPStaticGuard\Gamb_Security_Suite::get_instance()->rewrite_wp_paths_to_tokens($script)===$script,'Não tokenizar strings dentro de JavaScript.');
        $token=GambWPStaticGuard\Gamb_Security_Suite::encrypt_token('t','style.css');
        expect(GambWPStaticGuard\Publication_View::waiting_asset('/site/v/'.$token.'.css','/site/'),'Atender somente arquivo estático válido do tema durante espera.');
        expect(!GambWPStaticGuard\Publication_View::waiting_asset('/site/v/'.$token.'.js','/site/')&&!GambWPStaticGuard\Publication_View::waiting_asset('/site/wp-login.php','/site/'),'Página de espera não libera página original nem tipo de recurso incorreto.');
        $editorial='<html><head><title>Original</title></head><body><h2>Texto original</h2><p id="duplicate">A</p><p id="duplicate" aria-labelledby="absent">B</p><img src="data:image/svg+xml,svg"></body></html>';
        $preserved=GambWPStaticGuard\Gamb_Security_Suite::get_instance()->cloak_html_content($editorial);
        expect(substr_count($preserved,'id="duplicate"')===2&&str_contains($preserved,'aria-labelledby="absent"')&&!str_contains($preserved,'alt=""')&&str_contains($preserved,'<h2>Texto original</h2>'),'Não corrigir automaticamente IDs, ARIA, alt ou headings na conversão.');
        $overflow=$base.'/bounded';$reset($overflow);$write($overflow,array('index.html'=>'<!doctype html><html><head><title>Bounded</title></head><body>'.str_repeat('<p id="duplicate">x</p>',1100).'<img src="missing.svg"></body></html>'));
        try{(new Output($overflow,home_url('/'),'https://delivery.example/release/','relative'))->prepare();expect(false,'Limite de avisos não deve esconder impedimento.');}catch(RuntimeException $error){$report=get_option(Output::REPORT_OPTION);expect(!$report['success']&&$report['limited']&&in_array('missing_asset',array_column($report['findings'],'code'),true),'Preservar impedimento mesmo após limite de achados.');}
        list($alpha)=$prepare('alpha');list($beta)=$prepare('beta'); // Leave independent, valid outputs for the offline browser test.
        $options->set('destination_environment','preview');$seo=Checks::finalize_document($fixtures['alpha']['index.html'],'index.html');expect(str_contains($seo,'noindex, nofollow'),'Preservar regras de indexação por ambiente.');
        $theme=get_stylesheet_directory();$themeBackup=$theme.'-connector-fixture';
        expect(!file_exists($themeBackup),'Reservar pasta sintética para ensaio do conector.');rename($theme,$themeBackup);mkdir($theme);
        try{
            file_put_contents($theme.'/style.css','body{color:#164b30}');
            $guardReflection=new ReflectionClass(GambWPStaticGuard\Gamb_Security_Suite::class);$property=$guardReflection->getProperty('instance');$property->setAccessible(true);$property->setValue(null,$guardReflection->newInstanceWithoutConstructor());
            if(!class_exists('ZipArchive'))require_once rtrim(getenv('GAMB_WP_HTML_API'),'/\\').'/wp-admin/includes/class-pclzip.php';
            foreach(array('first_full_export_completed'=>true,'clear_directory_before_export'=>true,'auto_backup_before_export'=>true,'delivery_method'=>'local','local_dir'=>$destination,'public_site_mode'=>'static','publication_email_enabled'=>true,'webhook_url'=>'https://unreachable.example/hook')as$key=>$value)$options->set($key,$value);
            $publication=get_option(GambWPStaticGuard\Publication_Status::OPTION);$mail=$GLOBALS['fixture_sent_mail'];$original=file_get_contents($destination.'/index.html');
            $method=new ReflectionMethod(Engine::class,'perform_export');$method->setAccessible(true);$result=$method->invoke($engine,'theme',0,true);
            expect(!empty($result['success'])&&!empty($result['package_only'])&&$result['delivery_method']==='zip','Conector gera e valida um ZIP usando a configuração local sem publicar.');
            expect(file_get_contents($destination.'/index.html')===$original&&$options->get('delivery_method')==='local'&&$options->get('public_site_mode')==='static','Conector preserva destino e roteamento.');
            expect(get_option(GambWPStaticGuard\Publication_Status::OPTION)===$publication&&$GLOBALS['fixture_sent_mail']===$mail,'Conector não marca publicação nem envia notificação.');
        }finally{unlink($theme.'/style.css');rmdir($theme);rename($themeBackup,$theme);}
    }finally{foreach($saved as$key=>$value)$options->set($key,$value);}
})();
