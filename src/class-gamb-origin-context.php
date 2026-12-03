<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Origem canônica da instalação; não aceita aliases temporários. */
final class Origin_Context {
    private static $raw = array();
    public static function base(string $url): string { return rtrim($url,'/').'/'; }
    private static function stored(string $key): string {
        if(isset(self::$raw[$key]))return self::$raw[$key];
        global $wpdb;
        $value=isset($wpdb)&&isset($wpdb->options)?$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key)):get_option($key,'');
        return self::$raw[$key]=is_string($value)?$value:'';
    }
    public static function canonical(string $key='home'): string {
        $raw=self::stored($key);$constant=$key==='siteurl'?'WP_SITEURL':'WP_HOME';
        if(defined($constant)&&is_string(constant($constant))){
            $configured=constant($constant);
            return self::base($configured);
        }
        return self::base($raw!==''?$raw:home_url('/'));
    }
    public static function private_host(string $host): bool {
        return $host==='localhost'||$host==='::1'||(filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)&&preg_match('/^(?:127\.|10\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)/D',$host)===1);
    }
    public static function parent_domain(string $source,string $target): bool {
        $a=strtolower((string)wp_parse_url($source,PHP_URL_HOST));$b=strtolower((string)wp_parse_url($target,PHP_URL_HOST));
        return $a!==$b&&$a!==''&&$b!==''&&substr($a,-strlen('.'.$b))==='.'. $b;
    }
    /** Separa a URL canônica persistida da origem HTTP autorizada desta requisição. */
    public static function request_home(?array $server=null): ?string {
        $server=$server??$_SERVER;$host=strtolower((string)($server['HTTP_HOST']??''));
        if($host===''&&PHP_SAPI==='cli')return self::canonical();
        if(!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/D',$host))return null;
        foreach(array(self::canonical())as$url){
            $u=wp_parse_url($url);$authority=strtolower($u['host']).(isset($u['port'])?':'.$u['port']:'');
            $default=($u['scheme']==='http'?':80':':443');if($host!==$authority&&$host!==$authority.$default)continue;
            if(filter_var($u['host'],FILTER_VALIDATE_IP)&&self::private_host($u['host'])&&!self::private_host((string)($server['REMOTE_ADDR']??'')))continue;
            if($u['scheme']==='https'&&!self::https($server))return null;
            return self::base($url);
        }
        return null;
    }
    private static function https(array $server): bool {
        if(!empty($server['HTTPS'])&&strtolower((string)$server['HTTPS'])!=='off'||(string)($server['SERVER_PORT']??'')==='443')return true;
        return false;
    }
    public static function map(string $text): string {
        $request=self::request_home();if(!$request)return $text;$pairs=array();
        foreach(array('home','siteurl')as$key){$source=self::canonical($key);$u=wp_parse_url($request);$target=$u['scheme'].'://'.$u['host'].(isset($u['port'])?':'.$u['port']:'').(wp_parse_url($source,PHP_URL_PATH)?:'/');if($source===$target)continue;
            $pairs[$source]=$target;$pairs[str_replace('/','\\/',$source)]=str_replace('/','\\/',$target);
        }
        return $pairs?strtr($text,$pairs):$text;
    }
    public static function destination_error(array $settings): ?string {
        try{$target=Static_Engine::resolve_public_base($settings);}catch(\RuntimeException $error){return $error->getMessage();}
        return self::parent_domain(self::canonical(),$target)?'A instalação está em um subdomínio. Não é permitido publicar no domínio principal ou em um domínio ancestral.':null;
    }
}
