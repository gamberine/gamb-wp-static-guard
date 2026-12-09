<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Public document errors retain the theme shell, never the requested page content. */
final class Publication_Error {
    private static $status=503;
    private static $message='';
    public static function schedule(int $status,string $message): void {
        self::$status=$status;self::$message=$message;
        add_action('template_redirect',array(__CLASS__,'serve'),-10002);
    }
    public static function replace_content(string $html,string $message,int $status): ?string {
        if(!preg_match('~<html\b.*<body\b~is',$html))return null;
        $document=Gamb_DOM_Parser::parse($html);$region=null;
        foreach(Gamb_DOM_Parser::elements($document)as$element){
            if(strtolower($element->tagName)==='main'||Gamb_DOM_Parser::attribute($element,'role')==='main'){$region=$element;break;}
        }
        if(!$region){foreach(Gamb_DOM_Parser::elements($document)as$element){if(preg_match('/(?:^|\s)(?:entry-content|page-content|site-content)(?:\s|$)/',Gamb_DOM_Parser::attribute($element,'class'))){$region=$element;break;}}}
        if(!$region){$region=$document->getElementsByTagName('article')->item(0);}
        if(!$region)return null;
        while($region->firstChild){$region->removeChild($region->firstChild);}
        $section=$document->createElement('section');$section->setAttribute('class','gamb-publication-message');$section->setAttribute('role','status');
        $heading=$document->createElement('h1');$heading->textContent=$status===404?'Página não encontrada':($status===403?'Acesso indisponível':'Publicação temporariamente indisponível');
        $paragraph=$document->createElement('p');$paragraph->textContent=$message;
        $section->appendChild($heading);$section->appendChild($paragraph);$region->appendChild($section);
        return Gamb_DOM_Parser::html($document);
    }
    public static function document(int $status,string $message): string {
        if(!class_exists('\\WP_Query'))return self::theme_document($status,$message);
        $saved=array();foreach(array('wp_query','wp_the_query','post')as$key)$saved[$key]=$GLOBALS[$key]??null;
        try{
            $query=new \WP_Query();$query->set_404();$GLOBALS['wp_query']=$query;$GLOBALS['wp_the_query']=$query;$GLOBALS['post']=null;
            return self::theme_document($status,$message);
        }finally{foreach($saved as$key=>$value)$GLOBALS[$key]=$value;}
    }
    private static function theme_document(int $status,string $message): string {
        $templates=array();
        if(function_exists('locate_template')){$templates[]=locate_template(array($status.'.php','403.php','404.php'));}
        if(function_exists('get_404_template'))$templates[]=get_404_template();
        if(function_exists('get_page_template'))$templates[]=get_page_template();
        if(function_exists('get_index_template'))$templates[]=get_index_template();
        foreach(array_unique(array_filter($templates))as$template){
            $level=ob_get_level();ob_start();
            try{include $template;$html=(string)ob_get_contents();}
            catch(\Throwable $error){$html='';}
            finally{while(ob_get_level()>$level){ob_end_clean();}}
            $result=self::replace_content($html,$message,$status);if($result!==null)return $result;
        }
        ob_start();if(function_exists('get_header'))get_header();$header=(string)ob_get_clean();
        ob_start();if(function_exists('get_footer'))get_footer();$footer=(string)ob_get_clean();
        $body='<main><section role="status"><h1>Publicação temporariamente indisponível</h1><p>'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p></section></main>';
        if($header!==''||$footer!=='')return $header.$body.$footer;
        return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Publicação indisponível</title></head><body>'.$body.'</body></html>';
    }
    public static function serve(): void {
        $html=self::document(self::$status,self::$message);
        while(ob_get_level()>0){if(!@ob_end_clean())break;}
        status_header(self::$status);header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');header('X-Content-Type-Options: nosniff');
        if(self::$status===503)header('Retry-After: 300');
        if(self::$status===405)header('Allow: GET, HEAD');
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $html;
        exit;
    }
}
