<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

final class Coming_Soon {
    public const OPTION='gamb_static_guard_coming_soon';
    public const MENU='gamb-coming-soon';
    public static function normalize(array $v): array {
        $html=is_string($v['html']??null)?$v['html']:'';
        if(strlen($html)<=20000)$html=(string)preg_replace('~<(script|style)\b[^>]*>.*?</\\1\s*>~is','',$html);
        $tags=array_fill_keys(array('p','h1','h2','h3','ul','ol','li','strong','em','b','i','br','hr','div','span'),array());
        return array('enabled'=>($v['enabled']??false)===true,'html'=>$html!==''&&strlen($html)<=20000?wp_kses($html,$tags):'');
    }
    public static function state(): array {
        $v=get_option(self::OPTION,array());return self::normalize(is_array($v)?$v:array());
    }
    public static function register(): void {
        add_action('init',array(__CLASS__,'serve'),-10002);
        add_action('admin_menu',array(__CLASS__,'menu'),20);
        add_action('admin_post_gamb_save_coming_soon',array(__CLASS__,'save'));
        add_action('admin_bar_menu',array(__CLASS__,'toolbar'),101);
        add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'assets'));
    }
    public static function menu(): void {
        add_submenu_page('gamb-wp-static-guard','Coming Soon','Coming Soon','manage_options',self::MENU,array(__CLASS__,'render'));
    }
    public static function url(): string {return admin_url('admin.php?page='.self::MENU);}
    public static function page_target(string $uri,string $base): bool {
        $path=wp_parse_url($uri,PHP_URL_PATH);$prefix=trailingslashit('/'.trim($base,'/'));
        if(!is_string($path)||!str_starts_with($path,$prefix))return false;
        $relative=rawurldecode(substr($path,strlen($prefix)));
        if(preg_match('~^(?:wp-admin|wp-json|wp-content|wp-includes|monitor-version|v|static|assets|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-signup\.php|wp-activate\.php)(?:/|$)~i',$relative))return false;
        $ext=strtolower(pathinfo(rtrim($relative,'/'),PATHINFO_EXTENSION));
        return $relative==='index.php'||str_starts_with($relative,'index.php/')||in_array($ext,array('','html','htm'),true);
    }
    public static function should_serve(bool $enabled,bool $logged,bool $exempt,bool $target): bool {
        return $enabled&&!$logged&&!$exempt&&$target;
    }
    /** Read only registered local image media, never remote content or CMS paths. */
    public static function logo_data(): string {
        $custom=(int)get_theme_mod('custom_logo',0);$header=get_option('options_header_logo_principal',0);
        $id=(int)apply_filters('gamb_coming_soon_logo_id',$custom?:(is_numeric($header)?(int)$header:0));
        foreach(array_unique(array($id,(int)get_option('site_icon',0)))as$attachment){
            if($attachment<=0||!wp_attachment_is_image($attachment))continue;
            $path=get_attached_file($attachment);$uploads=wp_get_upload_dir();
            $base=realpath($uploads['basedir']??'');$file=is_string($path)?realpath($path):false;
            if(!$base||!$file||!is_file($file)||!is_readable($file)||!str_starts_with(wp_normalize_path($file),trailingslashit(wp_normalize_path($base)))||filesize($file)>2*1024*1024)continue;
            $info=@getimagesize($file);$mime=$info['mime']??'';
            if(!in_array($mime,array('image/png','image/jpeg','image/webp','image/gif','image/avif'),true))continue;
            $bytes=file_get_contents($file);if(is_string($bytes))return 'data:'.$mime.';base64,'.base64_encode($bytes);
        }
        return '';
    }
    public static function document(array $state,string $site,string $logo=''): string {
        $escape=static function(string $text):string{return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
        $site=$escape($site);$state=self::normalize($state);
        $brand=preg_match('~^data:image/(?:png|jpeg|webp|gif|avif);base64,[A-Za-z0-9+/=]+$~D',$logo)?'<img src="'.$escape($logo).'" alt="'.$site.'">':'<p class="brand">'.$site.'</p>';
        $content=trim($state['html'])!==''?$state['html']:'<h1>Site em manutenção</h1>';
        return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Site em manutenção | '.$site.'</title><style>*,*::before,*::after{box-sizing:border-box}body{margin:0;background:#f7f8fa;color:#253044;font:1rem/1.5 system-ui,sans-serif;min-height:100vh;min-height:100dvh;display:grid;place-items:center}main{width:90%;max-width:48rem;text-align:center;padding:1.5rem 0;overflow-wrap:anywhere}img{display:block;width:auto;height:auto;max-width:100%;max-height:38vh;object-fit:contain;margin:0 auto 1.5rem}.brand{font-size:clamp(1rem,3vw,1.25rem);font-weight:600;margin:0 0 1.5rem}h1{font-size:clamp(1.8rem,6vw,3.1rem);line-height:1.2;margin:0}ul,ol{padding-inline-start:1.5rem;text-align:left}</style></head><body><main>'.$brand.$content.'</main></body></html>';
    }
    /** Allow the exact configured Laragon .test hostname on loopback only; never relax origin controls. */
    public static function local_origin(string $canonical,array $server): bool {
        $url=wp_parse_url($canonical);$host=strtolower((string)($url['host']??''));
        $port=isset($url['port'])?':'.$url['port']:'';
        $authority=strtolower((string)($server['HTTP_HOST']??''));
        return in_array($server['REMOTE_ADDR']??'',array('127.0.0.1','::1'),true)
            && preg_match('/^[a-z0-9_-]+\.test$/D',$host)===1
            && ($authority===$host.$port||($port===''&&$authority===$host.':80'))
            && ($url['scheme']??'')==='http';
    }
    public static function serve(): void {
        $state=self::state();if(!$state['enabled'])return;
        $exempt=is_admin()||!empty($_GET['rest_route'])||Frontend_Policy::is_export_request()||Original_Access::current()||(defined('DOING_CRON')&&DOING_CRON)||(defined('WP_CLI')&&WP_CLI);
        if(!self::should_serve(true,is_user_logged_in(),$exempt,self::page_target($_SERVER['REQUEST_URI']??'',(string)wp_parse_url(home_url('/'),PHP_URL_PATH)))||(!Origin_Context::request_home()&&!self::local_origin(Origin_Context::canonical(),$_SERVER)))return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        while(ob_get_level()>0){if(!@ob_end_clean())break;}
        status_header(503);nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Retry-After: 300');header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
        header_remove('X-Powered-By');header_remove('Link');
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo self::document($state,(string)get_bloginfo('name'),self::logo_data());
        exit;
    }
    public static function save(): void {
        if(!current_user_can('manage_options'))wp_die('Acesso não autorizado.','',array('response'=>403));
        check_admin_referer('gamb_coming_soon');$old=self::state();$state=$old;
        $expected=($_POST['coming_soon_previous']??'')==='1';
        if($old['enabled']!==$expected)wp_die('O estado mudou. Recarregue a página antes de continuar.','',array('response'=>409));
        $state['enabled']=($_POST['coming_soon_enabled']??'')==='1';
        if($state['enabled']!==$old['enabled']&&($_POST['coming_soon_confirmed']??'')!=='1')wp_die('Confirme a alteração antes de continuar.','',array('response'=>400));
        if(isset($_POST['coming_soon_html'])&&is_string($_POST['coming_soon_html']))$state['html']=wp_unslash($_POST['coming_soon_html']);
        $state=self::normalize($state);
        if($old!==$state){
            update_option(self::OPTION,$state,false);
            if(self::state()!==$state)wp_die('Não foi possível salvar.','',array('response'=>500));
            Gamb_Security_Suite::purge_page_caches();
        }
        $destination=self::url();
        if(isset($_POST['coming_soon_toolbar'])&&!$state['enabled'])$destination=wp_get_referer()?:$destination;
        wp_safe_redirect($destination);exit;
    }
    public static function assets(): void {
        if(!current_user_can('manage_options')||Frontend_Policy::is_export_request())return;
        wp_enqueue_style('gamb-coming-soon',GAMB_STATIC_WP_URL.'/assets/coming-soon.css',array(),GAMB_STATIC_WP_VERSION);
        wp_enqueue_script('gamb-coming-soon',GAMB_STATIC_WP_URL.'/assets/coming-soon.js',array(),GAMB_STATIC_WP_VERSION,true);
    }
    private static function fields(bool $enabled): string {
        return '<input type="hidden" name="action" value="gamb_save_coming_soon"><input type="hidden" name="coming_soon_previous" value="'.($enabled?'1':'0').'"><input type="hidden" name="coming_soon_confirmed" value="0">'.wp_nonce_field('gamb_coming_soon','_wpnonce',true,false);
    }
    public static function toolbar($bar): void {
        if(!is_admin()||!current_user_can('manage_options')||Frontend_Policy::is_export_request())return;
        $enabled=self::state()['enabled'];
        $form='<form class="gamb-coming-toolbar" data-coming-soon-form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.self::fields($enabled).'<input type="hidden" name="coming_soon_toolbar" value="1"><input type="hidden" name="coming_soon_enabled" value="'.($enabled?'0':'1').'"><button type="submit" role="switch" aria-label="Modo manutenção" aria-checked="'.($enabled?'true':'false').'"><span class="gamb-coming-track" aria-hidden="true"></span><span>'.($enabled?'Manutenção ativa':'Ativar modo manutenção').'</span></button></form>';
        $bar->add_node(array('id'=>'gamb-coming-soon','title'=>$form));
    }
    public static function render(): void {
        if(!current_user_can('manage_options'))return;$state=self::state();
        ?>
        <div class="wrap gamb-coming-settings"><h1>Coming Soon</h1>
            <p>Apresentação temporária para visitantes não autenticados. Usuários logados, login, painel e captura da origem seguem normalmente.</p>
            <p><strong>Estado: <?php echo $state['enabled']?'Manutenção ativa':'Desativado'; ?></strong></p>
            <form data-coming-soon-form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php echo self::fields($state['enabled']); ?>
                <label><input type="checkbox" name="coming_soon_enabled" value="1" <?php checked($state['enabled']); ?>> Ativar Coming Soon</label>
                <h2><label for="gamb-coming-html">HTML personalizado (opcional)</label></h2>
                <textarea class="large-text code" id="gamb-coming-html" name="coming_soon_html" rows="7" maxlength="20000"><?php echo esc_textarea($state['html']); ?></textarea>
                <p class="description">Vazio: logo centralizada e “Site em manutenção”. HTML básico de conteúdo; scripts, atributos e recursos externos são removidos.</p>
                <?php submit_button('Salvar configuração'); ?>
            </form>
            <h2>Modelo atual</h2>
            <iframe title="Pré-visualização Coming Soon" sandbox="" class="gamb-coming-preview" srcdoc="<?php echo esc_attr(self::document($state,(string)get_bloginfo('name'),self::logo_data())); ?>"></iframe>
            <p>Confira em janela anônima. O recurso não altera arquivos ou hosts estáticos independentes nem substitui autenticação. Limpe caches externos se necessário.</p>
        </div>
        <?php
    }
}
