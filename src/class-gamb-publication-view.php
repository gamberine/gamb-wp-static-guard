<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Optional presentation at the source URL, without Apache, hosts or DNS changes. */
final class Publication_View {
    public const RECEIPT='.gamb-static-publication.json';
    public const ACTIVE_OPTION = 'gamb_static_guard_active_root_delivery';
    private const DELIVERY_FIELDS = array('delivery_method', 'local_dir', 'destination_host', 'destination_scheme', 'relative_path', 'destination_url_type', 'destination_environment');
    public static function register(): void { add_action('init',array(__CLASS__,'serve'),-10000); }
    public static function settings_error(array $settings): ?string {
        if(($settings['public_site_mode']??'wordpress')!=='static')return null;
        if(($settings['delivery_method']??'')!=='local')return 'A apresentação estática na raiz requer entrega local.';
        foreach(array('destination_scheme','destination_host','relative_path')as$key){if(!is_string($settings[$key]??''))return 'Valor de destino invalido.';}
        $home=Destination_Audit::base(class_exists(Origin_Context::class)?Origin_Context::canonical():home_url('/'));
        try { $base = Static_Engine::resolve_public_base($settings); }
        catch (\RuntimeException $error) { return $error->getMessage(); }
        if(class_exists(Origin_Context::class)&&Origin_Context::parent_domain($home,$base))return 'A instalação em subdomínio não pode apontar para o domínio principal.';
        if(Destination_Audit::base($base)!==$home)return 'A entrega atual aponta para outro endereço. Para apresentar o estático na raiz, desative URL personalizada, confirme o destino padrão e gere uma publicação completa para esse endereço.';
        if(($settings['destination_url_type']??'')==='offline')return 'Use endereços relativos ao domínio ou absolutos para apresentar o estático na raiz.';
        return null;
    }
    /** Keep serving the validated root delivery while a different destination is being configured. */
    public static function active_options(): array {
        $settings = Options::instance()->get_all();
        $active = get_option(self::ACTIVE_OPTION, array());
        return ($settings['public_site_mode'] ?? '') === 'static' && is_array($active)
            ? array_replace($settings, array_intersect_key($active, array_flip(self::DELIVERY_FIELDS)))
            : $settings;
    }
    public static function remember(array $settings): void {
        if (($settings['public_site_mode'] ?? '') === 'static' && self::status($settings)['ready']) {
            update_option(self::ACTIVE_OPTION, array_intersect_key($settings, array_flip(self::DELIVERY_FIELDS)), false);
        }
    }
    public static function remember_existing(): void {
        if (!get_option(self::ACTIVE_OPTION, false)) { self::remember(Options::instance()->get_all()); }
    }
    public static function delivery_conflict(array $settings, string $destination): bool {
        $active = self::active_options();
        if (($active['public_site_mode'] ?? '') !== 'static' || empty($active['local_dir'])) { return false; }
        if (!get_option(self::ACTIVE_OPTION, false) && !self::status($active)['ready']) { return false; }
        $first = trailingslashit(wp_normalize_path($active['local_dir']));
        $second = trailingslashit(wp_normalize_path($destination));
        if (DIRECTORY_SEPARATOR === '\\') { $first = strtolower($first); $second = strtolower($second); }
        if ($first === $second) {
            $settings['public_site_mode'] = 'static';
            return self::settings_error($settings) !== null || $active['destination_environment'] !== $settings['destination_environment'];
        }
        return str_starts_with($first, $second) || str_starts_with($second, $first);
    }
    private static function readable_directory($value) {
        $result = Publication_Destination::inspect($value);
        if (is_wp_error($result)) { return $result; }
        return $result['exists'] && is_readable($result['path'])
            ? $result['path']
            : new \WP_Error('invalid_local', 'A pasta da entrega não está disponível para leitura.');
    }
    public static function status(?array $settings = null): array {
        $o=$settings??self::active_options();$mode=$o['public_site_mode']??'wordpress';
        $result=array('mode'=>$mode,'ready'=>false,'url'=>home_url('/'),'message'=>'A URL principal apresenta o WordPress.');
        if($mode!=='static')return $result;
        $error=self::settings_error($o) ?? self::local_delivery_error($o);
        if($error!==null){$result['message']=$error;return $result;}
        $root=self::readable_directory($o['local_dir']??'');
        if (is_wp_error($root) || self::file_list($root,$o,$imported)===null) { return $result; }
        $result['ready']=true;
        $result['message']=$imported ? 'A URL principal apresenta uma entrega de recuperação importada. A origem WordPress não foi convertida.' : 'A URL principal apresenta os arquivos estáticos da última entrega. WordPress permanece disponível no admin e na captura assinada.';
        return $result;
    }
    public static function local_delivery_error(array $o): ?string {
        if (($o['delivery_method']??'')!=='local') return 'O pacote ZIP não confirma publicação no destino.';
        try { $base=Destination_Audit::base(Static_Engine::resolve_public_base($o)); }
        catch (\RuntimeException $error) { return $error->getMessage(); }
        $root=self::readable_directory($o['local_dir']??'');
        if(is_wp_error($root)) return $root->get_error_message();
        $native = self::native_delivery($root, $base, $o['destination_environment'] ?? 'production');
        if (!is_string($native) || Static_Import::paths($root, $base, $o['destination_environment'] ?? 'production') !== null) { return null; }
        return $native;
    }
    private static function native_delivery(string $root, string $base, string $environment) {
        $receipt=$root.'/'.self::RECEIPT;$manifest=$root.'/.gamb-static-files.json';
        if(!is_file($receipt)||is_link($receipt)||filesize($receipt)>16384||!is_file($manifest)||is_link($manifest)||filesize($manifest)>2097152){return 'Execute uma publicação completa para gerar uma entrega válida.';}
        $meta=json_decode((string)file_get_contents($receipt),true);
        if(!is_array($meta)||($meta['public_url']??'')!==$base||($meta['environment']??'')!==$environment){return 'A entrega existente pertence a outro destino ou ambiente. Reexporte para o destino atual.';}
        $files=json_decode((string)file_get_contents($manifest),true);
        if(!is_array($files)||array_values($files)!==$files||count($files)>20000||!in_array('index.html',$files,true)||!self::resolve($root,'index.html')){return 'Home ou manifesto da entrega indisponível.';}
        return $files;
    }
    public static function file_list(string $root, array $options, ?bool &$imported = null, ?string &$profile = null): ?array {
        $imported = false;
        $base = Destination_Audit::base(Static_Engine::resolve_public_base($options));
        $environment = $options['destination_environment'] ?? 'production';
        $native = self::native_delivery($root, $base, $environment);
        if (is_array($native)) { return $native; }
        $paths = Static_Import::paths($root, $base, $environment, $profile);
        $imported = $paths !== null;
        return $paths;
    }
    public static function resolve(string $root,string $relative): ?string {
        if($relative===''||strlen($relative)>2048||preg_match('~[\x00-\x20\\\\]|^/|(?:^|/)\.{1,2}(?:/|$)~',$relative))return null;
        $candidate=$root.'/'.$relative;$real=realpath($candidate);
        if(!$real||!is_file($real)||!str_starts_with(strtolower(wp_normalize_path($real)),strtolower(trailingslashit(wp_normalize_path($root)))))return null;
        for($part=$candidate;strlen($part)>strlen($root);$part=dirname($part)){if(is_link($part))return null;}
        return $real;
    }
    public static function candidate(string $uri,string $homePath,array $manifest): ?array {
        $path=wp_parse_url($uri,PHP_URL_PATH);
        $prefix=trailingslashit('/'.trim($homePath,'/'));
        if(!is_string($path)||!str_starts_with($path,$prefix))return null;
        $relative=substr($path,strlen($prefix));
        if(preg_match('~%(?:2f|5c|00)|\\\\|[\x00-\x1f]~i',$relative))return array('status'=>404,'path'=>'404.html','mime'=>'text/html');
        $relative=rawurldecode($relative);
        if(preg_match('~^(?:wp-admin|wp-json|monitor-version|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-signup\.php|wp-activate\.php)(?:/|$)~i',$relative))return null;
        if(preg_match('~(?:^|/)\.|(?:^|/)\.\.(?:/|$)|[\x00-\x20\\\\]~',$relative))return array('status'=>404,'path'=>'404.html','mime'=>'text/html');
        $relative=(string)preg_replace('~^index\.php(?:/|$)~','',$relative);
        if(preg_match('~(?:^|/)(?:gamb-(?:backups|static-guard-(?:backups|archive))|backups?(?:[-_][^/]*)?)(?:/|$)~i',$relative))return array('status'=>404,'path'=>'404.html','mime'=>'text/html');
        $lookup=array_fill_keys(array_values(array_filter($manifest,'is_string')),true);
        $file=$relative===''?'index.html':(str_ends_with($relative,'/')?$relative.'index.html':$relative);
        if(!isset($lookup[$file])&&isset($lookup[$file.'/index.html']))$file.='/index.html';
        if(isset($lookup[$file])){
            if(str_ends_with($file,'.html'))return array('status'=>$file==='404.html'?404:200,'path'=>$file,'mime'=>'text/html');
            $map=Gamb_Security_Suite::asset_mime_types();$ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
            if(isset($map[$ext])&&Gamb_Security_Suite::is_public_asset($file))return array('status'=>200,'path'=>$file,'mime'=>$map[$ext]);
            if(preg_match('~^v/[A-Za-z0-9_-]+$~D',$file)){foreach($map as$type=>$mime){if(isset($lookup[$file.'.'.$type]))return array('status'=>200,'path'=>$file,'mime'=>$mime);}}
        }
        return array('status'=>404,'path'=>'404.html','mime'=>'text/html');
    }
    public static function serve(): void {
        if(Options::instance()->get('public_site_mode','wordpress')!=='static'||is_admin()||!empty($_GET['rest_route'])||Frontend_Policy::is_export_request()||(defined('DOING_CRON')&&DOING_CRON)||(defined('WP_CLI')&&WP_CLI))return;
        if(class_exists(Original_Access::class)&&Original_Access::current())return;
        $uri=$_SERVER['REQUEST_URI']??'';$homePath=(string)wp_parse_url(home_url('/'),PHP_URL_PATH);
        if(class_exists(Origin_Context::class)&&!Origin_Context::request_home()){self::public_error(404,'Endereço indisponível.',$uri);return;}
        $relative=substr((string)wp_parse_url($uri,PHP_URL_PATH),strlen(trailingslashit($homePath)));
        if(preg_match('~^(?:wp-admin|wp-json|monitor-version|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-signup\.php|wp-activate\.php)(?:/|$)~i',$relative))return;
        $settings=self::active_options();
        $status=self::status($settings);
        if(!$status['ready']){if(self::waiting_asset($uri,$homePath))return;self::public_error(503,'Publicação estática aguardando entrega válida. O painel administrativo permanece disponível.',$uri);return;}
        $root=self::readable_directory($settings['local_dir']??'');
        if (is_wp_error($root)) { self::public_error(503,'Aguardando uma publicação válida. Tente novamente em instantes.',$uri);return; }
        $manifest = self::file_list($root, $settings, $imported, $profile);
        if ($manifest === null) { self::public_error(503,'Aguardando uma publicação válida. Tente novamente em instantes.',$uri);return; }
        $candidate=self::candidate($uri,$homePath,$manifest);if($candidate===null)return;
        if(!in_array($_SERVER['REQUEST_METHOD']??'GET',array('GET','HEAD'),true)){header('Allow: GET, HEAD');self::public_error(405,'Esta página aceita somente leitura.',$uri);return;}
        $file=in_array($candidate['path'],$manifest,true)?self::resolve($root,$candidate['path']):null;
        if(!$file){self::public_error(404,'A página solicitada não foi encontrada.',$uri);return;}
        self::headers($candidate['status'],$candidate['mime'],$settings['destination_environment']??'production');
        if ($imported) { header('Content-Security-Policy: ' . Static_Import::content_policy($profile ?? 'passive')); }
        if(($_SERVER['REQUEST_METHOD']??'GET')==='HEAD')exit;
        if($file){if(class_exists(Origin_Context::class)&&in_array($candidate['mime'],array('text/html','application/json'),true)){echo Origin_Context::map((string)file_get_contents($file));}else{header('Content-Length: '.filesize($file));readfile($file);}}else{echo 'Página não encontrada.';}exit;
    }
    private static function public_error(int $status,string $message,string $uri): void {
        $path=(string)wp_parse_url($uri,PHP_URL_PATH);$extension=strtolower(pathinfo($path,PATHINFO_EXTENSION));
        $resource=preg_match('~/(?:v|static|assets)/~',$path)||in_array($_SERVER['HTTP_SEC_FETCH_DEST']??'',array('style','script','image','font','audio','video'),true);
        if(!$resource&&($extension===''||in_array($extension,array('html','htm'),true))){Publication_Error::schedule($status,$message);return;}
        self::headers($status,'text/plain');if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $message;exit;
    }
    public static function waiting_asset(string $uri,string $homePath): bool {
        $path=(string)wp_parse_url($uri,PHP_URL_PATH);$prefix=rtrim($homePath,'/').'/v/';
        if(!str_starts_with($path,$prefix))return false;$relative=substr($path,strlen($prefix));
        if(preg_match('~^d/([A-Za-z0-9_-]+)/(.+)$~D',$relative,$matches))return Gamb_Security_Suite::decrypt_token($matches[1],$matches[2])!==null;
        if(!preg_match('~^([A-Za-z0-9_-]+)(?:\.([a-z0-9]{2,5}))?$~iD',$relative,$matches))return false;
        $info=Gamb_Security_Suite::decrypt_token($matches[1]);
        return $info!==null&&(!isset($matches[2])||strtolower($matches[2])===strtolower(pathinfo($info['disk'],PATHINFO_EXTENSION)));
    }
    private static function headers(int $status,string $mime, ?string $environment = null): void {
        while(ob_get_level()>0){if(!@ob_end_clean())break;}
        status_header($status);header('Content-Type: '.$mime.(str_starts_with($mime,'text/')?'; charset=UTF-8':''));header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=0, must-revalidate');header_remove('X-Powered-By');header_remove('Link');
        if(Options::instance()->get('guard_security_headers',true)){
            $rules=explode("\n\n",Gamb_Security_Suite::get_headers_file_content())[0];
            foreach(explode("\n",$rules)as$rule){if(!preg_match('/^  ([A-Za-z-]+): (.*)$/D',$rule,$m))continue;if($m[1]==='Strict-Transport-Security'&&!is_ssl())continue;$value=$m[2];if(!is_ssl())$value=str_replace('upgrade-insecure-requests; ','',$value);header($m[1].': '.$value);}
        }
        if($environment===null ? Installation_Checks::preview_destination() : in_array($environment,array('preview','homologation'),true))header('X-Robots-Tag: noindex, nofollow');
    }
}
