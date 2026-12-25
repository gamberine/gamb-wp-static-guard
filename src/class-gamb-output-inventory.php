<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** A disk-only graph: it never requests the WordPress origin or third parties. */
final class Output_Inventory {
    private const DEFAULT_URL_ATTRIBUTES = array('data-bg', 'data-background', 'data-background-image', 'data-mobile-bg', 'data-desktop-bg', 'data-src', 'data-lazy', 'data-original', 'data-poster');
    public const REPORT_OPTION = 'gamb_static_guard_output_inventory';
    private $root;
    private $source;
    private $target;
    private $mode;
    private $settings;
    private $files = array();
    private $aliases = array();
    private $ids = array();
    private $findings = array();
    private $references = array();
    private $has_critical = false;

    public function __construct(string $root, string $source, string $target, string $mode, array $settings = array()) {
        $real = realpath($root);
        if (!$real || !is_dir($real) || is_link($root)) { throw new \RuntimeException('Diretório de saída inválido.'); }
        $this->root = rtrim(wp_normalize_path($real), '/');
        foreach(array(ABSPATH,WP_CONTENT_DIR,WP_PLUGIN_DIR)as$protected){$protected=realpath($protected);if($protected&&str_starts_with(strtolower(trailingslashit(wp_normalize_path($protected))),strtolower($this->root.'/')))throw new \RuntimeException('O inventário não pode modificar a aplicação de origem.');}
        if(is_dir($this->root.'/.git')||is_file($this->root.'/wp-config.php'))throw new \RuntimeException('O diretório contém marcadores de aplicação, não uma área de geração.');
        $this->source = rtrim($source, '/') . '/';
        $this->target = rtrim($target, '/') . '/';
        $this->mode = $mode;
        $this->settings = $settings;
    }

    public static function custom_attributes(array $settings): array {
        return array_values(array_unique(array_merge(self::DEFAULT_URL_ATTRIBUTES, array_filter(preg_split('/[\s,]+/', (string)($settings['static_url_attributes'] ?? '')) ?: array(), static function($name) {
            return (bool)preg_match('/^data-[a-z][a-z0-9_-]*$/D', $name);
        }))));
    }

    public static function css(string $css, callable $rewrite): string {
        // Consume comments and strings too, so strings containing "url(...)" are not rewritten.
        return (string)preg_replace_callback('~(/\*.*?\*/)|(@import\s+)(["\x27])(.*?)\3|(@import\s+)?url\(\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s)]+))\s*\)|"(?:[^"\\\\]|\\\\.)*"|\x27(?:[^\x27\\\\]|\\\\.)*\x27~is', static function($m) use ($rewrite) {
            if (!empty($m[1])) { return $m[0]; }
            if (!empty($m[2])) { return $m[2] . $m[3] . $rewrite($m[4], 'css-import') . $m[3]; }
            if (!preg_match('/^(?:@import\s+)?url\(/i',$m[0])) { return $m[0]; }
            $url = $m[6] ?? ''; if ($url === '') { $url = $m[7] ?? ''; } if ($url === '') { $url = $m[8] ?? ''; }
            return ($m[5]??'') . 'url("' . str_replace('"', '%22', $rewrite($url, !empty($m[5])?'css-import':'css-url')) . '")';
        }, $css);
    }

    public static function srcset(string $value, callable $rewrite): string {
        $items = array(); $offset = 0; $length = strlen($value);
        while ($offset < $length) {
            while ($offset < $length && (ctype_space($value[$offset]) || $value[$offset] === ',')) { $offset++; }
            $start = $offset;
            while ($offset < $length && !ctype_space($value[$offset])) { $offset++; }
            $url = substr($value, $start, $offset - $start);
            if ($url === '') { break; }
            $separated = substr($url, -1) === ',';
            $url = rtrim($url, ','); $descriptor = '';
            if (!$separated) {
                $start = $offset;
                while ($offset < $length && $value[$offset] !== ',') { $offset++; }
                $descriptor = trim(substr($value, $start, $offset - $start));
            }
            $items[] = $rewrite($url, 'srcset') . ($descriptor !== '' ? ' ' . $descriptor : '');
        }
        return implode(', ', $items);
    }

    /** Preserve scripts, text, headings and accessibility attributes byte for byte. */
    public static function markup(string $html, callable $rewrite, array $custom = array()): string {
        $processor = new \WP_HTML_Tag_Processor($html);
        while ($processor->next_tag()) {
            $tag = $processor->get_tag();
            if($tag==='META'){
                $name=strtolower((string)($processor->get_attribute('property')?:$processor->get_attribute('name')));$value=$processor->get_attribute('content');
                if(is_string($value)&&preg_match('/^(?:og:(?:url|image(?::url|:secure_url)?|video(?::url|:secure_url)?|audio(?::url|:secure_url)?)|twitter:(?:url|image(?::src)?|player(?::stream)?)|msapplication-tileimage)$/D',$name)){
                    $kind=in_array($name,array('og:url','twitter:url'),true)?'metadata-page':(strpos($name,'image')!==false?'metadata-image':'metadata-resource');
                    $processor->set_attribute('content',$rewrite($value,$kind,'meta['.$name.']'));
                }
            }
            $attributes=$custom;
            $standard=array('href'=>array('A','AREA','LINK','USE','IMAGE','FEIMAGE','LINEARGRADIENT','RADIALGRADIENT','PATTERN','TEXTPATH','MPATH'),'xlink:href'=>array('A','USE','IMAGE','FEIMAGE','LINEARGRADIENT','RADIALGRADIENT','PATTERN','TEXTPATH','MPATH'),'src'=>array('SCRIPT','IMG','IFRAME','FRAME','INPUT','SOURCE','VIDEO','AUDIO','EMBED','TRACK'),'poster'=>array('VIDEO'),'data'=>array('OBJECT'),'action'=>array('FORM'));
            foreach($standard as$attribute=>$tags){if(in_array($tag,$tags,true))$attributes[]=$attribute;}
            if($tag==='SCRIPT'&&$processor->get_attribute('id')==='gamb-static-search')$attributes[]='data-index';
            foreach ($attributes as $attribute) {
                $value = $processor->get_attribute($attribute);
                if (!is_string($value) || $value === '') { continue; }
                if (in_array($attribute, self::DEFAULT_URL_ATTRIBUTES, true)) {
                    if (preg_match('/^\s*url\(/i', $value)) {
                        $processor->set_attribute($attribute, self::css($value, $rewrite));
                        continue;
                    }
                    if (!preg_match('~^(?:https?://|//|/|\.\.?/)|\.(?:avif|gif|ico|jpe?g|png|svg|webp|mp4|webm|pdf)(?:[?#]|$)~i', $value)) { continue; }
                }
                if ($tag === 'LINK' && preg_match('/\bcanonical\b/i', (string)$processor->get_attribute('rel'))) { continue; }
                $kind = ($tag === 'A' || $tag === 'AREA') && $attribute === 'href' ? 'link' : 'asset';
                if ($tag === 'FORM') { $kind = 'service'; }
                if ($tag === 'LINK' && !preg_match('/\b(?:stylesheet|icon|preload|modulepreload|manifest)\b/i', (string)$processor->get_attribute('rel'))) { $kind = 'hint'; }
                if ($tag === 'SCRIPT' && $attribute==='src') { $kind = 'script'; }
                if (in_array($tag,array('IMG','IMAGE'),true)&&in_array($attribute,array('src','href','xlink:href'),true)) { $kind='image'; }
                if($tag==='USE'&&in_array($attribute,array('href','xlink:href'),true))$kind='svg-use';
                if ($tag === 'LINK' && $attribute==='href' && preg_match('/\bstylesheet\b/i', (string)$processor->get_attribute('rel'))) { $kind = 'stylesheet'; }
                if($tag==='LINK'&&$attribute==='href'&&preg_match('/\b(?:preload|modulepreload)\b/i',(string)$processor->get_attribute('rel'))){$as=strtolower((string)$processor->get_attribute('as'));if($as==='style')$kind='stylesheet';elseif($as==='script'||stripos((string)$processor->get_attribute('rel'),'modulepreload')!==false)$kind='script';elseif($as==='image')$kind='image';}
                $processor->set_attribute($attribute, $rewrite($value, $kind, strtolower($tag) . '[' . $attribute . ']'));
            }
            foreach (array('srcset','imagesrcset') as $attribute) {
                if(($attribute==='srcset'&&!in_array($tag,array('IMG','SOURCE'),true))||($attribute==='imagesrcset'&&$tag!=='LINK'))continue;
                $value = $processor->get_attribute($attribute);
                if (is_string($value)) { $processor->set_attribute($attribute, self::srcset($value, static function($url) use ($rewrite,$tag,$attribute) { return $rewrite($url, 'image', strtolower($tag) . '[' . $attribute . ']'); })); }
            }
            $style = $processor->get_attribute('style');
            if (is_string($style)) { $processor->set_attribute('style', self::css($style, static function($url) use ($rewrite) { return $rewrite($url, 'asset', '[style]'); })); }
        }
        return (string)preg_replace_callback('~(<script\b[^>]*>.*?</script\s*>)|(<style\b[^>]*>)(.*?)(</style\s*>)~is', static function($m) use ($rewrite) {
            if (!empty($m[1])) { return $m[0]; }
            return $m[2] . self::css($m[3], static function($url) use ($rewrite) { return $rewrite($url, 'asset', 'style'); }) . $m[4];
        }, $processor->get_updated_html());
    }

    private function finding(string $code, string $severity, string $page, string $element, string $evidence, string $category = 'technical'): void {
        $firstCritical=$severity==='CRITICAL'&&!$this->has_critical;
        if ($severity === 'CRITICAL') { $this->has_critical = true; }
        $finding=array('code'=>$code,'severity'=>$severity,'source'=>$page,'page'=>$page,'element'=>$element,'evidence'=>mb_substr($evidence,0,300),'category'=>$category,'stage'=>'final');
        if (count($this->findings) >= 1000) { if($firstCritical)$this->findings[999]=$finding;return; }
        $this->findings[] = $finding;
    }

    public static function permitted(string $path): bool {
        if (in_array($path, array(Publication_View::RECEIPT,'.gamb-static-files.json'), true)) { return true; }
        if (preg_match('~(?:^|/)(?:\.[^/]+|config(?:uration)?(?:[.-][^/]*)?|credentials(?:[.-][^/]*)?|secrets?(?:[.-][^/]*)?|backups?(?:[-_][^/]*)?|logs?)(?:/|$)~i', $path)) { return false; }
        if (strtolower(pathinfo($path,PATHINFO_EXTENSION)) === 'html') { return !preg_match('/\.(?:php\d*|phtml|phar)\./i',$path); }
        return Gamb_Security_Suite::is_public_asset($path);
    }

    public static function content_error(string $path, string $data): ?string {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext,array('html','svg'),true) && preg_match('~\A(?:\xEF\xBB\xBF)?\s*(?:<!doctype\s+html|<[a-z][a-z0-9:-]*(?:\s|>))~i',$data)) { return 'HTML no lugar de ' . strtoupper($ext); }
        if (preg_match('/<\?(?:php\b|=)|-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----|\b(?:DB_PASSWORD|AUTH_KEY|SECRET_KEY|ACCESS_TOKEN)["\x27]?\s*[:=]/i', $data)) { return 'Código de servidor ou segredo na saída'; }
        if ($ext === 'json') { json_decode($data); if (json_last_error() !== JSON_ERROR_NONE) { return 'JSON inválido'; } }
        if ($ext === 'pdf' && (strpos($data,'%PDF-') !== 0 || strpos(substr($data,-2048),'%%EOF') === false)) { return 'Assinatura de PDF inválida'; }
        if ($ext === 'svg') {
            // Legacy SVG fonts use this public declaration without an internal subset.
            $svg = preg_replace('~<!DOCTYPE\s+svg\s+PUBLIC\s+"-//W3C//DTD SVG 1\.1//EN"\s+"https?://www\.w3\.org/Graphics/SVG/1\.1/DTD/svg11\.dtd"\s*>~i', '', $data);
            if (!preg_match('~\A(?:\xEF\xBB\xBF)?\s*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*<svg(?:\s|>)~is', $svg) || stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) { return 'SVG inválido'; }
        }
        $signatures = array('png'=>"\x89PNG\r\n\x1a\n",'jpg'=>"\xff\xd8\xff",'jpeg'=>"\xff\xd8\xff",'woff'=>'wOFF','woff2'=>'wOF2');
        if (isset($signatures[$ext]) && strpos($data,$signatures[$ext]) !== 0) { return 'Assinatura incompatível com ' . $ext; }
        if($ext==='gif'&&!in_array(substr($data,0,6),array('GIF87a','GIF89a'),true))return 'GIF inválido';
        if($ext==='webp'&&(substr($data,0,4)!=='RIFF'||substr($data,8,4)!=='WEBP'))return 'WebP inválido';
        if($ext==='ico'&&substr($data,0,4)!=="\x00\x00\x01\x00")return 'Ícone inválido';
        return null;
    }

    private function scan(): void {
        $this->files = array();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,\FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = str_replace('\\','/',substr($file->getPathname(),strlen($this->root)+1));
            if ($file->isLink()) { throw new \RuntimeException('Link simbólico encontrado na pasta de geração. Confira a pasta e execute a conversão novamente.'); }
            if (!$file->isFile()) { continue; }
            if (count($this->files) >= 20000 || $file->getSize() > 104857600) { throw new \RuntimeException('A saída excede os limites de inventário.'); }
            $this->files[$relative] = array('size'=>$file->getSize(),'type'=>strtolower($file->getExtension()));
        }
        foreach (array_keys($this->files) as $path) {
            if (!preg_match('~^v/[A-Za-z0-9_-]+$~D',$path)) { continue; }
            $matches = array_values(array_filter(array_keys($this->files), static function($candidate) use ($path) { return strpos($candidate,$path.'.') === 0 && Gamb_Security_Suite::is_public_asset($candidate); }));
            if (count($matches) === 1) { $this->aliases[$path] = $matches[0]; }
        }
    }

    public static function normalize_url_path(string $path): string {
        $segments = array();
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') { continue; }
            if ($segment === '..') { array_pop($segments); }
            else { $segments[] = $segment; }
        }
        return $segments ? '/' . implode('/', $segments) . (substr($path, -1) === '/' ? '/' : '') : '/';
    }

    private function locate(string $url, string $page): array {
        $url = html_entity_decode(trim($url),ENT_QUOTES|ENT_HTML5,'UTF-8');
        if ($url === '' || preg_match('~^(?:data:|blob:|mailto:|tel:|javascript:)~i',$url)) { return array('skip'=>true); }
        $absolute = \WP_Http::make_absolute_url($url,$this->target.$page);
        $parts = wp_parse_url($absolute);
        if (!$parts || isset($parts['user']) || isset($parts['pass'])) { return array('unsafe'=>true); }
        $base = null;
        foreach (array($this->target,$this->source) as $candidate) {
            if (Static_Engine::same_origin($absolute,$candidate)) { $base=$candidate; break; }
        }
        if ($base === null) { return array('external'=>$absolute); }
        $prefix = rawurldecode((string)wp_parse_url($base,PHP_URL_PATH)); $path = rawurldecode($parts['path'] ?? '/');
        $path = self::normalize_url_path($path);
        if (!str_starts_with($path,$prefix)) {
            $sourcePrefix=rawurldecode((string)wp_parse_url($this->source,PHP_URL_PATH));
            if(str_starts_with($path,$sourcePrefix))$prefix=$sourcePrefix;
            else return array('missing'=>$path);
        }
        $relative = substr($path,strlen($prefix));
        if (preg_match('~[\\\\\x00-\x1f]~',$relative)) { return array('unsafe'=>true); }
        if ($relative === '' || substr($relative,-1)==='/') { $relative.='index.html'; }
        elseif (!isset($this->files[$relative]) && isset($this->files[$relative.'/index.html'])) { $relative.='/index.html'; }
        return array('path'=>$relative,'fragment'=>rawurldecode($parts['fragment']??''),'query'=>$parts['query']??'');
    }

    public function reference(string $url, string $page, string $kind, string $element): string {
        $metadata=str_starts_with($kind,'metadata-');$link=in_array($kind,array('link','metadata-page'),true);
        if($kind==='hint'){$this->finding('csp_connection_hint','INFO',$page,$element,Installation_Checks::public_reference($url),'csp');return $url;}
        $ref = $this->locate($url,$page);
        if (isset($ref['skip'])) { return $url; }
        if (isset($ref['external'])) {
            $host = strtolower((string)wp_parse_url($ref['external'],PHP_URL_HOST));
            $allowed = preg_split('/[\s,]+/',strtolower((string)($this->settings['static_external_hosts']??''))) ?: array();
            $approved = in_array($host,$allowed,true) && wp_parse_url($ref['external'],PHP_URL_SCHEME)==='https';
            $navigation = $link || in_array($kind,array('service','hint'),true);
            $this->finding($navigation?'external_navigation':($approved?'external_allowed':'external_dependency'),$navigation||$approved?'INFO':($metadata?'WARN':'CRITICAL'),$page,$element,Installation_Checks::public_reference($ref['external']),$metadata?'editorial':($navigation?'navigation':'dependency'));
            return $url;
        }
        $relative = $ref['path'] ?? '';
        if (isset($this->aliases[$relative])) { $relative=$this->aliases[$relative]; }
        if (count($this->references)<50000) { $this->references[]=array('page'=>$page,'element'=>$element,'target'=>$relative,'kind'=>$kind); }
        if ($relative === '' || !isset($this->files[$relative]) || !self::permitted($relative)) {
            $strict = (bool)($this->settings['guard_strict_static_html'] ?? true);
            $this->finding($metadata?'metadata_resource':($link?'broken_link':'missing_asset'),$link||$metadata||!$strict?'WARN':'CRITICAL',$page,$element,$relative !== ''?$relative:'Caminho fora da entrega',$metadata?'editorial':($link?'navigation':'dependency'));
            return $url;
        }
        $ext=$this->files[$relative]['type'];
        if (($kind==='stylesheet' && $ext!=='css') || ($kind==='script' && !in_array($ext,array('js','mjs'),true)) || ($kind==='css-import' && $ext!=='css')) { $this->finding('mime_mismatch','CRITICAL',$page,$element,'Tipo inesperado: '.$relative); }
        if(in_array($kind,array('image','metadata-image'),true)&&!in_array($ext,array('jpg','jpeg','png','gif','webp','avif','svg','ico'),true))$this->finding('mime_mismatch',$metadata?'WARN':'CRITICAL',$page,$element,'Imagem com tipo inesperado: '.$relative,$metadata?'editorial':'technical');
        if($kind==='svg-use'&&$ext!=='svg'&&!($relative===$page&&($ref['fragment']??'')!==''))$this->finding('mime_mismatch','CRITICAL',$page,$element,'Referência SVG com tipo inesperado: '.$relative);
        $fragment=$ref['fragment']??'';
        if ($fragment!=='' && isset($this->ids[$relative]) && !isset($this->ids[$relative][$fragment])) { $this->finding('missing_anchor','WARN',$page,$element,$relative.'#'.$fragment,'editorial'); }
        if(!$metadata&&$fragment!==''&&str_starts_with(trim($url),'#'))return '#'.rawurlencode($fragment);
        $path = implode('/',array_map('rawurlencode',explode('/',$relative)));
        if ($link && ($this->mode!=='offline'||$metadata)) { $path=preg_replace('~(?:^|/)index\.html$~','/',$path); }
        if ($this->mode==='absolute'||$metadata) { $out=$this->target.ltrim($path,'/'); }
        elseif ($this->mode==='offline') {
            $from=explode('/',dirname($page)==='.'?'':dirname($page));$from=array_values(array_filter($from,'strlen'));$to=explode('/',$path);
            while ($from && $to && $from[0]===$to[0]) { array_shift($from);array_shift($to); }
            $out=str_repeat('../',count($from)).implode('/',$to);
        } else { $out=rtrim((string)wp_parse_url($this->target,PHP_URL_PATH),'/').'/'.ltrim($path,'/'); }
        return $out.(($ref['query']??'')!==''?'?'.$ref['query']:'').($fragment!==''?'#'.rawurlencode($fragment):'');
    }

    public function prepare(bool $advisory = false): array {
        $this->scan();
        foreach ($this->files as $path=>$info) {
            if (isset($this->aliases[$path])) { continue; }
            if (!self::permitted($path)) { $this->finding('excluded_private_file','WARN',$path,'file','Excluído da saída pública'); if (!unlink($this->root.'/'.$path)) { throw new \RuntimeException('Falha ao excluir arquivo privado da saída.'); } unset($this->files[$path]);continue; }
            if ($info['size']>20971520 && in_array($info['type'],array('html','css','js','mjs','json','svg'),true)) { throw new \RuntimeException('Documento excede o limite de inspeção.'); }
            $data=$this->read_content($path,$info['type']);
            $error=self::content_error($path,$data);
            if ($error !== null) {
                $this->finding('mime_mismatch','CRITICAL',$path,'file',$error);
                if ($advisory) {
                    if (!unlink($this->root.'/'.$path)) { throw new \RuntimeException('Falha ao remover arquivo impróprio da saída.'); }
                    unset($this->files[$path]);
                    continue;
                }
            }
            if ($info['type']==='html' || $info['type']==='svg') {
                $processor=new \WP_HTML_Tag_Processor($data);$this->ids[$path]=array();
                while ($processor->next_tag()) {
                    $id=$processor->get_attribute('id');
                    if (is_string($id) && $id!=='') { if (isset($this->ids[$path][$id])) { $this->finding('duplicate_id','WARN',$path,strtolower($processor->get_tag()).'[id]',$id,'editorial'); } $this->ids[$path][$id]=true; }
                }
            }
        }
        foreach ($this->files as $path=>$info) {
            if (isset($this->aliases[$path])) { continue; }
            $data=$this->read_content($path,$info['type']);$after=$data;
            $rewrite=function($url,$kind='asset',$element='url') use ($path) { return $this->reference($url,$path,$kind,$element); };
            if ($info['type']==='html' || $info['type']==='svg') {
                $after=self::markup($data,$rewrite,self::custom_attributes($this->settings));
                if ($info['type']==='html') { $this->diagnose_document($path,$after); }
            } elseif ($info['type']==='css') { $after=self::css($data,$rewrite); }
            elseif (in_array($info['type'],array('js','mjs'),true) && preg_match('~/v/[A-Za-z0-9_-]+(?:["\x27]|$)~',$data,$match)) { $this->finding('dynamic_asset_reference',($this->settings['guard_strict_static_html']??true)?'CRITICAL':'WARN',$path,'script',$match[0],'dependency'); }
            if ($path !== 'search-index.json' && in_array($info['type'],array('html','css','js','mjs','svg','json'),true) && class_exists(Gamb_Static_Auditor::class)) {
                foreach (Gamb_Static_Auditor::technical_references($after,$info['type']) as $trace) {
                    $severity = $trace['severity'] === 'WARN' && ($this->settings['guard_strict_static_html']??true) ? 'WARN' : 'INFO';
                    $this->finding('technical_reference',$severity,$path,$info['type'],
                        $trace['category'].' | linha '.$trace['line'].' | ocorrencias '.$trace['count'],
                        $trace['severity'] === 'WARN' ? 'dependency' : 'technical');
                }
            }
            if ($after!==$data && file_put_contents($this->root.'/'.$path,$after)===false) { throw new \RuntimeException('Falha ao reescrever referência estática.'); }
        }
        $this->validate_search();
        foreach ($this->aliases as $alias=>$typed) { if (!unlink($this->root.'/'.$alias)) { throw new \RuntimeException('Falha ao remover alias sem tipo.'); } unset($this->files[$alias]); }
        $inventory=array();
        foreach ($this->files as $path=>$info) { $inventory[]=array('path'=>$path,'type'=>$info['type'],'bytes'=>filesize($this->root.'/'.$path),'sha256'=>hash_file('sha256',$this->root.'/'.$path)); }
        $report=array('version'=>GAMB_STATIC_WP_VERSION,'checked_at'=>gmdate('c'),'success'=>!$this->has_critical,'files'=>$inventory,'references'=>$this->references,'findings'=>$this->findings,'network_requests'=>0,'limited'=>count($this->findings)>=1000,'limitations'=>array('Inspeção estática de arquivos, HTML, SVG e CSS. Código JavaScript dinâmico exige execução no navegador.','Dependências HTTPS explicitamente autorizadas não são baixadas nem certificadas pelo inventário.'));
        update_option(self::REPORT_OPTION,$report,false);
        if ($this->has_critical && !$advisory) { throw new \RuntimeException('CRITICAL: inventário identificou recursos ausentes, inválidos ou dependências não autorizadas. O destino foi preservado.'); }
        return $report;
    }

    private function read_content(string $path,string $type): string {
        if(in_array($type,array('html','css','js','mjs','json','svg'),true))return (string)file_get_contents($this->root.'/'.$path);
        $head=(string)file_get_contents($this->root.'/'.$path,false,null,0,4096);
        if($type==='pdf'&&filesize($this->root.'/'.$path)>4096)$head.=(string)file_get_contents($this->root.'/'.$path,false,null,-2048);
        return $head;
    }

    private function validate_search(): void {
        if (!isset($this->files['search-index.json'])) { return; }
        $items=json_decode((string)file_get_contents($this->root.'/search-index.json'),true);
        $approved=$this->settings['approved_search_pages']??array();
        if (filesize($this->root.'/search-index.json')>8388608 || !is_array($items) || array_values($items)!==$items || count($items)>10000) { $this->finding('invalid_search_index','CRITICAL','search-index.json','index','O índice deve ser uma lista limitada.');return; }
        foreach($items as$item){
            $valid=is_array($item);
            foreach(array('url'=>2048,'title'=>1000,'content'=>16000,'excerpt'=>2000)as$key=>$limit){$valid=$valid&&isset($item[$key])&&is_string($item[$key])&&strlen($item[$key])<=$limit;}
            if(!$valid){$this->finding('invalid_search_index','CRITICAL','search-index.json','item','Formato de resultado inválido.');continue;}
            $ref=$this->locate($item['url'],'index.html');$path=$ref['path']??'';
            if($path==='404.html'||!isset($this->files[$path])||!in_array($path,$approved,true)||$this->files[$path]['type']!=='html'){$this->finding('unapproved_search_page','CRITICAL','search-index.json','item[url]',$path!==''?$path:'URL fora da entrega');}
        }
    }

    public function refresh_hashes(): void {
        $report=get_option(self::REPORT_OPTION,array());
        foreach($report['files'] as&$file){$file['bytes']=filesize($this->root.'/'.$file['path']);$file['sha256']=hash_file('sha256',$this->root.'/'.$file['path']);}unset($file);
        update_option(self::REPORT_OPTION,$report,false);
    }

    private function diagnose_document(string $page,string $html): void {
        $processor=new \WP_HTML_Tag_Processor($html);$canonicals=0;$social=array();
        while ($processor->next_tag()) {
            $tag=$processor->get_tag();
            if ($tag==='LINK' && preg_match('/\bcanonical\b/i',(string)$processor->get_attribute('rel'))) {
                $canonicals++;$value=(string)$processor->get_attribute('href');
                $expected=$this->target.ltrim((string)preg_replace('~(?:^|/)index\.html$~','/',$page),'/');
                if ($value!==$expected) { $this->finding('canonical_mismatch','WARN',$page,'link[rel=canonical]',$value,'editorial'); }
            }
            if ($tag==='SCRIPT' && !$processor->get_attribute('src') && strtolower((string)$processor->get_attribute('type'))!=='application/ld+json') { $this->finding('csp_inline','INFO',$page,'script','Script inline exige revisão da CSP','csp'); }
            if ($tag==='STYLE' || $processor->get_attribute('style')) { $this->finding('csp_inline','INFO',$page,strtolower($tag),'Estilo inline exige revisão da CSP','csp'); }
            if($tag==='IMG'&&$processor->get_attribute('alt')===null)$this->finding('missing_alt','WARN',$page,'img[alt]','Texto alternativo requer revisão na origem','editorial');
            foreach(array('aria-labelledby','aria-describedby')as$attribute){$value=$processor->get_attribute($attribute);if(!is_string($value))continue;foreach(preg_split('/\s+/',trim($value))?:array()as$id){if($id!==''&&!isset($this->ids[$page][$id]))$this->finding('missing_aria_target','WARN',$page,strtolower($tag).'['.$attribute.']',$id,'editorial');}}
            if($tag==='META'){
                $name=strtolower((string)($processor->get_attribute('property')?:$processor->get_attribute('name')));$value=(string)$processor->get_attribute('content');
                if(in_array($name,array('og:url','twitter:url','twitter:card'),true)){if(isset($social[$name]))$this->finding('duplicate_metadata','WARN',$page,'meta['.$name.']',$name,'editorial');$social[$name]=$value;}
                if(in_array($name,array('og:url','twitter:url'),true)&&!preg_match('~^https?://~i',$value))$this->finding('metadata_url','WARN',$page,'meta['.$name.']','URL social não absoluta','editorial');
            }
            foreach ($processor->get_attribute_names_with_prefix('on') ?: array() as $attribute) { $this->finding('csp_inline','WARN',$page,strtolower($tag).'['.$attribute.']','Evento inline exige revisão da CSP','csp'); }
            if(preg_match('/^javascript:/i',(string)$processor->get_attribute('href'))){$this->finding('csp_inline','WARN',$page,strtolower($tag).'[href]','URL JavaScript exige revisão da CSP','csp');}
        }
        if ($page!=='404.html' && $canonicals!==1) { $this->finding('canonical_count','WARN',$page,'link[rel=canonical]',(string)$canonicals,'editorial'); }
        $expected=$this->target.ltrim((string)preg_replace('~(?:^|/)index\.html$~','/',$page),'/');
        foreach(array('og:url','twitter:url')as$name){if(isset($social[$name])&&$page!=='404.html'&&$social[$name]!==$expected)$this->finding('metadata_mismatch','WARN',$page,'meta['.$name.']','URL social difere da canonical','editorial');}
    }
}
