<?php
declare(strict_types=1);
/** Estados administrativos não podem declarar aprovação sem evidência atual. */
require_once dirname(__DIR__) . '/src/class-gamb-origin-context.php';
require_once dirname(__DIR__) . '/src/class-gamb-plugin-state.php';
require dirname(__DIR__) . '/src/class-gamb-admin.php';
use GambWPStaticGuard\Admin_Controller as Admin;
use GambWPStaticGuard\Installation_Checks as Installation;
use GambWPStaticGuard\Gamb_Static_Auditor as Audit;

$saved_options = $GLOBALS['fixture_options'];
$signature = Installation::configuration_signature();
$good = array('version'=>GAMB_STATIC_WP_VERSION, 'configuration'=>$signature, 'checked_at'=>'2026-11-23', 'checks'=>array(
    array('id'=>'html_parser','status'=>'ok'), array('id'=>'crypto','status'=>'ok'),
    array('id'=>'dependencies','status'=>'ok'), array('id'=>'zip','status'=>'ok'),
));
$approved = array('version'=>GAMB_STATIC_WP_VERSION,'configuration'=>$signature,'checked_at'=>'2026-11-23','success'=>true,'documents'=>22,'findings'=>array());
$cases = array(
    array('Sem diagnóstico',array(),array(),false,'neutral','neutral'),
    array('Diagnóstico e auditoria aprovados',$good,$approved,false,'success','success'),
    array('Sem auditoria',$good,array(),false,'success','neutral'),
    array('Revalidação pendente',$good,$approved,true,'success','warning'),
);
$report=$good; $report['checks'][3]['status']='warning'; $cases[]=array('ZIP não altera aprovação do GUARD',$report,$approved,false,'warning','success');
$report=$good; $report['checks'][0]['status']='error'; $cases[]=array('Parser impede conversão e auditoria',$report,$approved,false,'error','error');
$report=$good; $report['checks'][1]['status']='error'; $cases[]=array('Criptografia indisponível',$report,$approved,false,'error','error');
$report=$good; $report['checks'][2]['status']='warning'; $cases[]=array('Dependências geram atenção',$report,$approved,false,'warning','warning');
$report=$good; $report['version']='0.0.0'; $cases[]=array('Diagnóstico de outra versão',$report,$approved,false,'warning','warning');
$audit=$approved; $audit['success']=false; $cases[]=array('Auditoria reprovada',$good,$audit,false,'success','error');
$audit=$approved; $audit['findings']=array(array('severity'=>'CRITICAL')); $cases[]=array('Achado crítico prevalece sobre sucesso',$good,$audit,false,'success','error');
$audit=$approved; $audit['findings']=array(array('severity'=>'WARNING')); $cases[]=array('Achado de atenção',$good,$audit,false,'success','warning');
$audit=$approved; $audit['version']='0.0.0'; $cases[]=array('Auditoria de outra versão',$good,$audit,false,'success','warning');
$audit=$approved; $audit['documents']=0; $cases[]=array('Não aprovar zero documentos',$good,$audit,false,'success','neutral');
try {
    Audit::begin('processing');
    Audit::record_unresolved_reference('https://example.test/news/?fixture=not-for-report');
    Audit::processing_failure();
    $blocked = get_option(Audit::PUBLICATION_OPTION);
    expect($blocked['findings'][0]['code'] === 'unresolved_cms_reference' && $blocked['findings'][0]['source'] === '/news/', 'Registrar o motivo e a rota sem parâmetros.');
    expect(!isset(Admin::configuration_blockers()['guard_strict_static_html']), 'Alertas do conteúdo não bloqueiam a configuração.');
    Audit::begin('conversion');
    Audit::assert_safe("<form>\n<input name=\"_wpnonce\" value=\"temporary-test-value\">\n</form>",
        'https://example.test/contato/', false, false, true, 'contato/index.html');
    $report = Audit::save(true);
    $f = $report['findings'][0];
    expect($f['file']==='contato/index.html' && $f['html_line']===2 && $f['severity']==='WARNING' && $f['identifier']==='_wpnonce', 'Localizar o formulário sem impedir a geração.');
    expect(!str_contains(json_encode($report), 'temporary-test-value') && str_contains($f['how_to_fix'],'formulário'), 'Relatório não inclui o valor do formulário.');
    $locations = array();
    $escaped = "<html lang=\"pt-BR\">\n<script>var root='https:" . chr(92) . "/".chr(92)."/example.test".chr(92)."/wp-json".chr(92)."/';</script>\n</html>";
    $codes = Audit::inspect($escaped, false, true, $locations);
    expect(in_array('unresolved_cms_reference',$codes,true) && ($locations['unresolved_cms_reference']['html_line']??null)===2, 'Informar a linha original da referência JSON escapada.');
    Audit::begin('conversion');
    Audit::assert_safe('<html lang="pt-BR"><script>var wpcf7={"api":{"root":"https://example.test/wp-json/","namespace":"contact-form-7/v1"}};</script></html>', 'https://example.test/contato/', false, true, true, 'contato/index.html');
    $cf = Audit::save(true);
    $cfFinding = array_values(array_filter($cf['findings'],static fn($entry)=>$entry['code']==='unresolved_cms_reference'))[0];
    expect(str_contains($cfFinding['probable_cause'],'Contact Form 7') && str_contains($cfFinding['how_to_fix'],'Nenhum formulário'), 'Identificar a configuração Contact Form 7 sem inventar presença de formulário.');
    foreach ($cases as [$name,$installation,$audit,$pending,$static_tone,$guard_tone]) {
        unset($GLOBALS['fixture_options'][Audit::PUBLICATION_OPTION]);
        $GLOBALS['fixture_options'][Installation::REPORT_OPTION]=$installation;
        $GLOBALS['fixture_options'][Audit::REPORT_OPTION]=$audit;
        $GLOBALS['fixture_options'][Audit::PENDING_OPTION]=$pending;
        $before=$GLOBALS['fixture_options'];
        $badges=Admin::section_badges();
        expect($badges['static']['tone']===$static_tone && $badges['guard']['tone']===$guard_tone,$name);
        expect($GLOBALS['fixture_options']===$before,'Ler badges sem alterar opções ou executar diagnóstico.');
    }
} finally { $GLOBALS['fixture_options']=$saved_options; }

defined('GAMB_STATIC_WP_URL') || define('GAMB_STATIC_WP_URL','https://example.test/plugin');
function wp_enqueue_style($handle,$url,$dependencies=array(),$version=null) { $GLOBALS['fixture_styles'][$handle]=compact('url','dependencies','version'); }
function wp_enqueue_script($handle,$url,$dependencies=array(),$version=null,$footer=false) { $GLOBALS['fixture_scripts'][$handle]=compact('url','dependencies','version','footer'); }
function wp_localize_script($handle,$name,$data) { $GLOBALS['fixture_localized'][$handle]=$data; }
function rest_url($route='') { return 'https://example.test/wp-json/' . $route; }
$admin=(new ReflectionClass(Admin::class))->newInstanceWithoutConstructor();
foreach (array('index.php','plugins.php','edit.php','toplevel_page_gamb-wp-static-guard') as $hook) {
    $GLOBALS['fixture_styles']=array(); $GLOBALS['fixture_scripts']=array();
    $admin->enqueue_admin_assets($hook);
    $panel=str_contains($hook,Admin::MENU);
    expect(isset($GLOBALS['fixture_styles']['gamb-guard-menu']),'Carregar menu em todas as telas administrativas.');
    expect(isset($GLOBALS['fixture_styles']['gamb-guard-admin'])===$panel && isset($GLOBALS['fixture_scripts']['gamb-guard-admin'])===$panel,'Restringir CSS e JS do painel ao próprio contexto.');
}

function wp_verify_nonce($nonce, $action) { return $nonce === 'test-rest-nonce' && $action === 'wp_rest'; }
function rest_ensure_response($data) { return $data; }
$request = new class {
    public $nonce = '';
    public function get_header($header) { return $this->nonce; }
};
$updater = \GambWPStaticGuard\Gamb_GitHub_Updater::instance();
expect($updater->set_token('token-de-teste'), 'Preparar token de teste criptografado.');
expect(is_wp_error($admin->rest_remove_github_token($request)) && $updater->token() === 'token-de-teste', 'Exigir nonce para remover credencial.');
$request->nonce = 'test-rest-nonce';
$GLOBALS['fixture_manage_options'] = false;
expect(is_wp_error($admin->rest_remove_github_token($request)) && $updater->token() === 'token-de-teste', 'Proteger o token do usuário sem permissão.');
unset($GLOBALS['fixture_manage_options']);
expect($admin->rest_remove_github_token($request) === array('token_configured'=>false, 'token_locked'=>false) && $updater->token() === '', 'Remover com autorização e devolver somente o estado do token.');
