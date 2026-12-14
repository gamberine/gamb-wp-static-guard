<?php
declare(strict_types=1);
use GambWPStaticGuard\Admin_Controller as FlowAdmin;
use GambWPStaticGuard\Options as FlowOptions;
use GambWPStaticGuard\Plugin_State as FlowState;
use GambWPStaticGuard\Publication_Destination as FlowDestination;
use GambWPStaticGuard\Original_Access as FlowOriginal;
use GambWPStaticGuard\Origin_Context as FlowOrigin;
use GambWPStaticGuard\Static_Engine as FlowEngine;
if (!function_exists('sanitize_textarea_field')) { function sanitize_textarea_field($v) { return strip_tags($v); } }
if (!function_exists('sanitize_text_field')) { function sanitize_text_field($v) { return strip_tags($v); } }
if (!function_exists('do_action')) { function do_action($hook) { $GLOBALS['fixture_actions'][]=$hook; } }
$stored=$GLOBALS['fixture_options'];$values=FlowOptions::instance()->get_all();
$folder=wp_normalize_path(__DIR__.'/runtime/flow-publication-'.bin2hex(random_bytes(6)));wp_mkdir_p($folder);
$request=new class {
    public $params=array();public $nonce='test-rest-nonce';
    public function get_param($key){return $this->params[$key]??null;}
    public function get_params(){return $this->params;}
    public function get_header($key){return $this->nonce;}
};
$controller=(new ReflectionClass(FlowAdmin::class))->newInstanceWithoutConstructor();
$engine=(new ReflectionClass(FlowEngine::class))->newInstanceWithoutConstructor();
try {
    $o=FlowOptions::instance();$o->set('public_site_mode','wordpress')->set('delivery_method','local')->set('local_dir',$folder)->set('destination_host','example.test')->set('destination_scheme','https://')->set('relative_path','site');
    delete_option(FlowDestination::REVIEW_OPTION);
    expect(FlowDestination::review_required(),'Exigir confirmação na primeira abertura do destino.');
    expect(!$engine->run_export('export')['success'],'Impedir exportação direta sem confirmar o destino.');
    FlowDestination::confirm_review();expect(!FlowDestination::review_required(),'Registrar confirmação do destino atual.');
    $o->set('destination_environment','preview');expect(FlowDestination::review_required(),'Mudança de ambiente invalida confirmação anterior.');$o->set('destination_environment','production');
    $request->params=array('custom'=>true,'public_url'=>'https://other.example.org/portal/');
    $before=$GLOBALS['fixture_options'];expect(is_wp_error($controller->rest_public_url($request))&&$before===$GLOBALS['fixture_options'],'Não gravar URL sem confirmação.');
    $request->params['confirmed']=true;$request->nonce='invalid';
    expect(is_wp_error($controller->rest_public_url($request))&&$before===$GLOBALS['fixture_options'],'Exigir nonce ao trocar URL.');$request->nonce='test-rest-nonce';
    $GLOBALS['fixture_manage_options']=false;expect(is_wp_error($controller->rest_public_url($request)),'Exigir administrador no callback da URL.');unset($GLOBALS['fixture_manage_options']);
    $request->params['public_url']='https://user:secret@other.example.org/';expect(is_wp_error($controller->rest_public_url($request)),'Recusar credencial na URL antes de persistir.');
    $request->params['public_url']='http://other.example.org/';$https=$controller->rest_public_url($request);expect(!is_wp_error($https)&&str_starts_with($https['url'],'https://'),'Preservar normalização HTTPS no autosave.');
    $request->params['public_url']='https://other.example.org/portal/';$request->params['use_search']=!$o->get('use_search');$search=$o->get('use_search');
    $result=$controller->rest_public_url($request);
    expect(!is_wp_error($result)&&$result['custom']&&$result['url']==='https://other.example.org/portal/','Persistir URL personalizada confirmada.');
    expect($o->get('use_search')===$search,'Autosave da URL não grava outros campos enviados.');
    expect(FlowDestination::review_required(),'Nova URL exige conferir novamente o destino.');
    $request->params=array('destination_host'=>'third.example.org','_confirmed_public_url'=>true);expect(is_wp_error($controller->rest_save_settings($request)),'Não contornar trava de URL por parâmetros do formulário geral.');
    $request->params=array('custom'=>false,'confirmed'=>true,'public_url'=>'https://ignored.example.org/');$result=$controller->rest_public_url($request);
    expect(!is_wp_error($result)&&!$result['custom']&&$result['url']===FlowOrigin::canonical(),'Switch padrão usa somente a origem canônica.');
    $request->params=array('use_search'=>false,'_destination_reviewed'=>true);$result=$controller->rest_save_settings($request);
    expect(!is_wp_error($result)&&!$result['destination_review_required']&&!$o->get('use_search'),'Salvar configuração confirma destino e persiste campos.');
    $request->params=array('public_site_mode'=>'static');
    $before=$GLOBALS['fixture_options'];$result=$controller->rest_save_settings($request);
    expect(is_wp_error($result)&&$GLOBALS['fixture_options']===$before&&$o->get('public_site_mode')==='wordpress','Bloquear a troca antes da primeira entrega estática sem gravar configuração.');
    file_put_contents($folder.'/index.html','home estática');
    file_put_contents($folder.'/.gamb-static-files.json',json_encode(array('index.html')));
    file_put_contents($folder.'/'.GambWPStaticGuard\Publication_View::RECEIPT,json_encode(array('public_url'=>FlowOrigin::canonical(),'environment'=>$o->get('destination_environment'))));
    $result=$controller->rest_save_settings($request);
    expect(!is_wp_error($result)&&$o->get('public_site_mode')==='static','Permitir troca explícita após uma entrega local válida.');
    \GambWPStaticGuard\Publication_Destination::remember_configuration();
    $diagnostics = array('version'=>GAMB_STATIC_WP_VERSION, 'configuration'=>\GambWPStaticGuard\Installation_Checks::configuration_signature(), 'checks'=>array(array('id'=>'home','status'=>'error')));
    update_option(\GambWPStaticGuard\Installation_Checks::REPORT_OPTION, $diagnostics);
    $request->params = array('custom'=>true, 'public_url'=>'https://publication.example.org/homologacao/', 'confirmed'=>true);
    $result = $controller->rest_public_url($request);
    expect(!is_wp_error($result) && $result['custom'] && $result['url']==='https://publication.example.org/homologacao/', 'Salvar outro destino enquanto a origem estática está ativa e o diagnóstico reprovou.');
    expect(\GambWPStaticGuard\Publication_View::status()['ready'], 'Conservar a apresentação da última entrega válida após editar a URL.');
    expect(\GambWPStaticGuard\Installation_Checks::latest() === array('stale'=>true), 'Invalidar o resultado antigo imediatamente após salvar a URL.');
    expect(\GambWPStaticGuard\Publication_View::delivery_conflict($o->get_all(), $folder), 'Impedir outro destino de sobrescrever a pasta da origem estática.');
    $request->params = array('local_dir'=>$folder.'-missing', '_destination_reviewed'=>true);
    $result = $controller->rest_save_settings($request);
    expect(!is_wp_error($result)&&$result['destination_review_required'], 'Salvar uma pasta futura e manter a exigência de confirmação da entrega.');
    expect(\GambWPStaticGuard\Publication_View::status()['ready'], 'Preservar a apresentação ativa com a nova pasta indisponível.');
    $request->params = array('confirmed'=>true);
    expect(!is_wp_error($controller->rest_restore_settings($request)) && $o->get('local_dir')===$folder && $o->get('destination_host')==='example.test', 'Restaurar os ajustes da publicação completa sem tocar nos arquivos.');
    expect(\GambWPStaticGuard\Publication_View::status()['ready'], 'Manter a entrega estática depois da restauração.');
    $o->set('public_site_mode','wordpress')->save();
    $request->params=array('paused'=>true,'confirmed'=>true);$request->nonce='invalid';expect(is_wp_error(FlowState::toggle($request))&&!FlowState::paused(),'Pausa exige nonce válido.');$request->nonce='test-rest-nonce';
    $GLOBALS['fixture_capabilities']=array('activate_plugins'=>false);expect(is_wp_error(FlowState::toggle($request))&&!FlowState::paused(),'Pausa exige permissão de ativação de plugins.');unset($GLOBALS['fixture_capabilities']);
    $request->params['confirmed']=false;expect(is_wp_error(FlowState::toggle($request))&&!FlowState::paused(),'Pausa cancelada não altera o estado.');$request->params['confirmed']=true;
    $o->set('first_full_export_completed',false);
    expect(!FlowState::paused()&&!FlowState::status()['can_toggle'],'O plugin começa ativo e o switch bloqueado até a publicação.');
    $denied=FlowState::toggle($request);
    expect(is_wp_error($denied)&&$denied->code==='publication_required'&&!FlowState::paused(),'Não contornar a primeira publicação pelo REST, mesmo com artefatos copiados.');
    $o->set('first_full_export_completed',true)->set('delivery_method','zip');
    expect(!FlowState::status()['can_toggle'],'ZIP criado não confirma publicação no destino.');
    $o->set('delivery_method','local')->set('destination_environment','preview');
    expect(!FlowState::status()['can_toggle'],'A entrega de outro ambiente não libera a pausa.');
    $o->set('destination_environment','production');
    expect(FlowState::status()['can_toggle'],'A publicação completa válida libera o switch.');
    update_option(FlowOriginal::OPTION,array('enabled'=>true,'expires_at'=>time()+3600));
    $beforeOptions=$o->get_all();$result=FlowState::toggle($request);
    expect(!is_wp_error($result)&&FlowState::paused()&&!FlowOriginal::enabled(),'Pausar revoga o acesso privado e conserva painel.');
    expect($beforeOptions===$o->get_all(),'Pausa não altera configurações de publicação.');
    $o->save();expect(FlowState::paused(),'Gravação de opções antigas não desfaz a pausa independente.');
    expect(!$engine->run_export('export')['success'],'Impedir exportação por chamada direta durante pausa.');
    $request->params=array('enabled'=>true,'confirmed'=>true);expect(is_wp_error(FlowOriginal::toggle($request)),'Não habilitar acesso privado durante pausa.');
    unlink($folder.'/index.html');
    expect(FlowState::status()['can_toggle'],'Entrega indisponível não bloqueia a saída da pausa.');
    $request->params=array('paused'=>false,'confirmed'=>true);$result=FlowState::toggle($request);expect(!is_wp_error($result)&&!FlowState::paused()&&!FlowState::status()['can_toggle'],'Reativar sem entrega e bloquear nova pausa até publicar.');
    $shield=WP_CONTENT_DIR.'/mu-plugins/gamb-static-origin-shield.php';expect(str_contains(file_get_contents($shield),'gamb_static_guard_paused'),'Proteção MU reconhece a pausa persistida.');
} finally {
    $GLOBALS['fixture_options']=$stored;foreach($values as $key=>$value)FlowOptions::instance()->set($key,$value);
    unset($GLOBALS['fixture_capabilities'],$GLOBALS['fixture_manage_options']);
    foreach (array('index.html','.gamb-static-files.json',GambWPStaticGuard\Publication_View::RECEIPT) as $file) { if (is_file($folder.'/'.$file)) unlink($folder.'/'.$file); }
    if(is_dir($folder))rmdir($folder);
}
