<?php
use GambWPStaticGuard\Destination_Audit as Defensive;
use GambWPStaticGuard\Audit_Connectors as Connectors;
require_once dirname(__DIR__).'/src/class-gamb-destination-audit.php';
require dirname(__DIR__).'/src/class-gamb-audit-connectors.php';

(function()use($options){
    $settings=$options->get_all();$saved=$GLOBALS['fixture_options'];$root=wp_normalize_path(sys_get_temp_dir()).'/gamb-defensive-'.bin2hex(random_bytes(6));
    mkdir($root);mkdir($root.'/interno');mkdir($root.'/v');$base='https://preview.example.test/site/';
    $css='body{color:#123456}';$hash='sha384-'.base64_encode(hash('sha384',$css,true));
    $html=static fn($path,$robots,$sri)=>'<!doctype html><html><head><title>Teste</title><link rel="canonical" href="'.$base.$path.'"><meta name="robots" content="'.$robots.'"><link rel="stylesheet" href="/site/v/style" integrity="'.$sri.'"><link rel="stylesheet" href="https://external.invalid/x.css"></head><body>Teste</body></html>';
    $paths=array('index.html','interno/index.html','v/style','v/style.css','v/pdf','v/pdf.pdf','v/docx','v/docx.docx');
    foreach(array('v/style'=>$css,'v/style.css'=>$css,'v/pdf'=>'pdf','v/pdf.pdf'=>'pdf','v/docx'=>'docx','v/docx.docx'=>'docx')as$file=>$content)file_put_contents($root.'/'.$file,$content);
    $write=static function($robots,$sri)use($root,$html){file_put_contents($root.'/index.html',$html('',$robots,$sri));file_put_contents($root.'/interno/index.html',$html('interno/',$robots,$sri));};
    $write('noindex, nofollow',$hash);file_put_contents($root.'/.gamb-static-files.json',json_encode($paths));
    $context=array('public_url'=>$base,'environment'=>'preview','method'=>'local','directory'=>$root,'inventory_available'=>true,'published_at'=>'24/11/2026 10:00:00','processed_units'=>8,'files'=>array_map(static fn($p)=>array('path'=>$p),$paths));
    $calls=array();$makeHttp=static function($robots='noindex, nofollow',$code=200)use(&$calls,$base){return static function($url,$args)use(&$calls,$base,$robots,$code){$calls[]=array($url,$args);expect(str_starts_with($url,$base),'Consultar somente o destino salvo.');expect($args['redirection']===0&&$args['timeout']===6&&empty($args['cookies'])&&!isset($args['headers']['Authorization']),'Sem redirects, sessão ou credenciais no destino.');$headers=array('x-robots-tag'=>$robots,'x-content-type-options'=>'nosniff','content-type'=>str_ends_with($url,'v/pdf')?'application/pdf':(str_ends_with($url,'v/docx')?'application/vnd.openxmlformats-officedocument.wordprocessingml.document':'text/html'),'server'=>'Apache/2.4.0 PHP/8.3.0','via'=>'example-proxy');return fixture_response('not consumed',$code,$headers);};};
    $find=static fn($r,$id)=>array_values(array_filter($r['checks'],static fn($c)=>$c['id']===$id));
    try{
        $options->set('refresh_local_integrity',true)->set('disable_local_integrity',false);
        $result=(new Defensive($makeHttp()))->inspect($context);
        expect(count($calls)===4,'Amostra de duas páginas e dois anexos.');
        expect($result['summary']['failed']===0&&count($find($result,'canonical'))===2,'Preview: canonical e políticas válidas.');
        expect($find($result,'sri')[0]['state']==='approved','SRI corresponde aos bytes exportados.');
        $js='console.log("fixture");';$jsHash='sha384-'.base64_encode(hash('sha384',$js,true));
        file_put_contents($root.'/v/script.mjs',$js);$paths[]='v/script.mjs';
        file_put_contents($root.'/.gamb-static-files.json',json_encode($paths));
        $jsContext=$context;$jsContext['files'][]=array('path'=>'v/script.mjs');
        $source=file_get_contents($root.'/index.html');
        $scripts='<script type="module" src="v/script.mjs" integrity="'.$jsHash.'"></script><script>console.log("inline");</script><script src="https://external.invalid/x.js"></script>';
        $withJs=str_replace('</head>',$scripts.'</head>',$source);
        file_put_contents($root.'/index.html',$withJs);$calls=array();
        $byResource=static fn($r,$resource)=>array_values(array_filter($find($r,'sri'),static fn($c)=>$c['path']===$resource));
        $result=(new Defensive($makeHttp()))->inspect($jsContext);
        expect(count($calls)===4&&count($find($result,'sri'))===3,'CSS e JS locais auditados sem ler scripts inline, externos ou adicionar HTTP.');
        expect($byResource($result,'v/script.mjs')[0]['state']==='approved','SRI do módulo JS confere com seus bytes exportados.');
        file_put_contents($root.'/v/script.mjs',$js.'//alterado');$result=(new Defensive($makeHttp()))->inspect($jsContext);
        expect($byResource($result,'v/script.mjs')[0]['state']==='failed','Detectar conteúdo JS alterado.');
        file_put_contents($root.'/index.html',str_replace('<head>','<head><base href="https://elsewhere.invalid/">',$withJs));
        $result=(new Defensive($makeHttp()))->inspect($jsContext);
        expect(!$byResource($result,'v/script.mjs')&&count(array_filter($find($result,'sri'),static fn($c)=>$c['state']==='unverified'&&str_contains($c['observed'],'base href')))===2,'Base alternativa mantém URLs relativas não verificadas, sem ler arquivos.');
        $write('noindex, nofollow',$hash);
        $sha512='sha512-'.base64_encode(hash('sha512',$css,true));
        $write('noindex, nofollow',$sha512);
        $result=(new Defensive($makeHttp()))->inspect($context);
        expect($find($result,'sri')[0]['state']==='approved','Auditoria respeita SHA-512 válido já declarado antes da exportação.');
        $write('noindex, nofollow',$hash);
        expect($find($result,'mime-docx')[0]['state']==='approved','MIME e nosniff do DOCX.');
        expect($find($result,'version')[0]['state']==='attention','Divulgação de versão sinalizada.');
        expect($find($result,'waf')[0]['state']==='unverified'&&str_contains($find($result,'waf')[0]['observed'],'WAF não confirmado'),'Proxy é indício, sem alegação de WAF.');
        foreach(array(
            'max-age=31536000'=>'attention',
            'max-age=31536000; includeSubDomains'=>'approved',
            'includeSubDomains; MAX-AGE = 63072000'=>'approved',
            'max-age=300; includeSubDomains'=>'attention',
            'max-age=31536000; includeSubDomains=0'=>'attention',
            'max-age=31536000; x-includeSubDomains'=>'attention',
            'x-max-age=31536000; includeSubDomains'=>'attention',
            'max-age=31536000junk; includeSubDomains'=>'attention',
            'max-age=0; max-age=31536000; includeSubDomains'=>'attention',
        )as$hsts=>$state){
            $http=$makeHttp();
            $result=(new Defensive(static function($url,$args)use($http,$hsts){$response=$http($url,$args);$response['headers']['strict-transport-security']=$hsts;return $response;}))->inspect($context);
            expect($find($result,'strict-transport-security')[0]['state']===$state,'Validar diretivas HSTS completas: '.$hsts);
        }
        $httpContext=$context;$httpContext['public_url']=str_replace('https://','http://',$base);
        $result=(new Defensive(static fn()=>fixture_response('',200,array('strict-transport-security'=>'max-age=31536000; includeSubDomains'))))->inspect($httpContext);
        expect($find($result,'strict-transport-security')[0]['state']==='attention','HSTS recebido por HTTP não comprova proteção.');
        $write('max-image-preview:large',$hash);$context['environment']='production';$calls=array();
        $result=(new Defensive($makeHttp('')))->inspect($context);expect($find($result,'robots-meta')[0]['state']==='approved'&&$find($result,'robots-header')[0]['state']==='approved','Produção indexável preservada.');
        $write('noindex, nofollow',$hash);$result=(new Defensive($makeHttp()))->inspect($context);expect($find($result,'robots-meta')[0]['state']==='failed'&&$find($result,'robots-header')[0]['state']==='failed','Produção com noindex inesperado sinalizada.');
        $context['environment']='homologation';$result=(new Defensive(static fn()=>new WP_Error('unreachable','raw private error')))->inspect($context);expect($find($result,'canonical')[0]['state']==='approved'&&$find($result,'robots-header')[0]['state']==='unverified','Destino indisponível preserva análise local.');expect(!str_contains(json_encode($result),'raw private error'),'Não persistir erros brutos.');
        $result=(new Defensive($makeHttp('noindex, nofollow',302)))->inspect($context);expect($find($result,'http')[0]['state']==='failed'&&$find($result,'robots-header')[0]['state']==='unverified','Redirecionamento não certifica headers do documento esperado.');
        file_put_contents($root.'/v/style','changed');$result=(new Defensive($makeHttp()))->inspect($context);expect($find($result,'sri')[0]['state']==='failed','Detectar SRI divergente.');
        $options->set('disable_local_integrity',true);$write('noindex, nofollow','');$result=(new Defensive($makeHttp()))->inspect($context);expect($find($result,'sri')[0]['state']==='attention','Desativação explícita respeitada e visível.');
        $options->set('disable_local_integrity',false)->set('refresh_local_integrity',false);$result=(new Defensive($makeHttp()))->inspect($context);expect($find($result,'sri')[0]['state']==='attention','Ausência de hash com recálculo desligado não é declarada aprovada.');
        file_put_contents($root.'/backup.sql','SECRET DATABASE CONTENT');file_put_contents($root.'/debug.log','SECRET LOG CONTENT');file_put_contents($root.'/.env','SECRET CONFIG CONTENT');file_put_contents($root.'/internal.js','fetch("http://localhost/wp-json/test")');
        $result=(new Defensive($makeHttp()))->inspect($context);expect(count($find($result,'package-exposure'))===3&&count($find($result,'package-reference'))===2,'EXPOSURES='.count($find($result,'package-exposure')).' REFS='.count($find($result,'package-reference')).' '.'Classificar nomes suspeitos e referências internas.');expect(!str_contains(json_encode($result),'SECRET'),'Não apresentar conteúdo de backups, logs ou configurações.');
        expect(Defensive::base('https://user:secret@target.test/')===''&&Defensive::base('file:///etc/')===''&&Defensive::base('https://target.test/../private')==='','Rejeitar destinos ambíguos.');
        $invalid=$context;$invalid['public_url']='https://target.test/?secret=x';$calls=array();$result=(new Defensive($makeHttp()))->inspect($invalid);expect(!$calls&&$find($result,'context')[0]['state']==='unverified','Contexto inválido não gera consultas.');
        $GLOBALS['fixture_options'][Connectors::OPTION]=array('enabled'=>true,'readonly_confirmed'=>true,'scan_id'=>'11111111-1111-1111-1111-111111111111','target'=>$base,'environment'=>'homologation');
        $externalCalls=array();$never=static function()use(&$externalCalls){$externalCalls[]=true;throw new RuntimeException('not expected');};
        $integrations=Connectors::consult($context,$never);expect(!$externalCalls&&str_contains($integrations[0]['reason'],'Credenciais'),'Sem credencial não consultar provedor.');
        putenv('GAMB_TENABLE_ACCESS_KEY=fixtureAccessKey');putenv('GAMB_TENABLE_SECRET_KEY=fixtureSecretKey');
        $transport=static function($url,$args)use(&$externalCalls,$base){$externalCalls[]=$url;expect(str_starts_with($url,'https://cloud.tenable.com/was/v2/scans/11111111-1111-1111-1111-111111111111')&&$args['redirection']===0,'Tenable limitado a GET de avaliação existente no host fixo.');return fixture_response(json_encode(str_ends_with($url,'/report')?array('report'=>array('created_at'=>'2026-11-23T12:05:00Z'),'vulnerabilities'=>array(array('severity'=>3,'details'=>'secret raw payload'))):array('scan_id'=>'11111111-1111-1111-1111-111111111111','target'=>$base,'status'=>'completed','finalized_at'=>'2026-11-23T12:00:00Z')));};
        $integrations=Connectors::consult($context,$transport);expect(count($externalCalls)===2&&$integrations[0]['findings']['high']===1,'Consultar detalhes e relatório existentes.');expect($integrations[0]['report_at']==='2026-11-23T12:00:00Z'&&$integrations[0]['queried_at']!==$integrations[0]['report_at'],'Distinguir data externa e consulta.');expect(!str_contains(json_encode($integrations),'secret raw payload')&&!str_contains(json_encode(Connectors::status()),'fixtureSecretKey'),'Não expor payloads nem chaves.');
        expect($integrations[1]['state']==='unverified'&&$integrations[1]['queried_at']===null,'Cymulate pendente não interfere.');
        foreach(array(401,403,404,429,302)as$code){$r=Connectors::consult($context,static fn()=>fixture_response('private error',$code));expect($r[0]['state']==='unverified'&&!str_contains(json_encode($r),'private error'),'Falha de provedor sem conteúdo bruto.');}
        $changed=$context;$changed['environment']='production';$externalCalls=array();$r=Connectors::consult($changed,$never);expect(!$externalCalls&&str_contains($r[0]['reason'],'Associação'),'Não associar relatório a outro ambiente.');
        $r=Connectors::consult($context,static fn()=>fixture_response(json_encode(array('target'=>'https://wrong.test/','scan_id'=>'11111111-1111-1111-1111-111111111111'))));expect($r[0]['state']==='unverified','Rejeitar alvo divergente.');
    }finally{
        putenv('GAMB_TENABLE_ACCESS_KEY');putenv('GAMB_TENABLE_SECRET_KEY');$GLOBALS['fixture_options']=$saved;foreach($settings as$key=>$value)$options->set($key,$value);
        $remove=static function(string $path,bool $directory=false):void{
            for($attempt=0;$attempt<10;$attempt++){if($directory?@rmdir($path):@unlink($path))return;clearstatcache(true,$path);if(!file_exists($path)&&!is_link($path))return;usleep(50000);}
            throw new RuntimeException('Falha ao limpar a fixture temporária de auditoria.');
        };
        foreach(array_merge($paths,array('.gamb-static-files.json','backup.sql','debug.log','.env','internal.js')) as$file){if(is_file($root.'/'.$file))$remove($root.'/'.$file);}$remove($root.'/interno',true);$remove($root.'/v',true);$remove($root,true);
    }
})();
