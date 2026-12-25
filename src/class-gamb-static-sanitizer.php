<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

final class Gamb_Static_Sanitizer {
    public static function native_class(string $class): bool {
        return (bool)preg_match('/^(?:wp-|page-template|page-id-\d+|postid-\d+|single-|author-|error404|logged-in|admin-bar)/i', $class);
    }
    public static function style_whitelist(): array {
        $value = Options::instance()->get('sanitizer_style_whitelist', '');
        return array_values(array_filter(preg_split('/\s+/', is_string($value) ? $value : '') ?: array()));
    }
    public static function normalize_text(string $text): string {
        return str_replace(array("\u{2013}", "\u{2014}", '&#8211;', '&#8212;', '&mdash;', '&ndash;'), '-', $text);
    }
    public static function clean_css(string $css): string {
        $css = preg_replace('~/\*[#@]\s*source(?:Mapping)?URL=.*?\*/~is', '', $css);
        if (Options::instance()->get('guard_hide_theme_identity', true) && class_exists(Gamb_Security_Suite::class)) {
            $css = (string)Gamb_Security_Suite::strip_non_license_comments((string)$css);
        }
        if (!Options::instance()->get('guard_remove_block_styles', false)) { return (string)$css; }
        return (string)preg_replace_callback('~(:root\b[^{}]*\{)([^{}]*)(\})~i', static function(array $match): string {
            $declarations = preg_split('/;(?=(?:[^"\x27]*["\x27][^"\x27]*["\x27])*[^"\x27]*$)/', $match[2]) ?: array();
            $keep = array_filter($declarations, static fn(string $declaration): bool => !preg_match('/^\s*--(?:wp--preset--|wp-admin-|wp-block-)[^:]*:/i', $declaration));
            return $match[1] . implode(';', $keep) . $match[3];
        }, (string)$css);
    }

    public static function has_parser_time_scripts(object $document): bool {
        foreach ($document->getElementsByTagName('script') as $script) {
            $type = strtolower(trim(Gamb_DOM_Parser::attribute($script, 'type')));
            if (!$script->hasAttribute('src') && in_array($type, array('', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/ecmascript'), true) && trim($script->textContent) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Drop a known, unused CF7 bundle only from a static document. Never remove
     * shared WordPress libraries, scripts with unknown behavior or live forms.
     */
    public static function remove_unused_contact_form_assets(string $html, ?int &$removed = null): string {
        $removed = 0;
        if (!Options::instance()->get('guard_hide_language_stack', true)
            || !preg_match('~contact-form-7|\\bwpcf7\\b~i', $html)) { return $html; }
        $doc = Gamb_DOM_Parser::parse($html);
        $remove = array();
        $has_config = false;
        foreach (Gamb_DOM_Parser::elements($doc) as $element) {
            $tag = strtolower($element->tagName);
            $id = Gamb_DOM_Parser::attribute($element, 'id');
            // Shortcodes, placeholders, templates and forms may be initialized later.
            if (preg_match('~(?:^|\\s)(?:wpcf7(?:-[a-z0-9_-]+)?|contact-form-7)(?:\\s|$)~i', Gamb_DOM_Parser::attribute($element, 'class'))
                || preg_match('~^wpcf7-~i', $id)) { return $html; }
            foreach ($element->attributes as $attr) {
                if (preg_match('~^(?:data-wpcf7|data-contact-form-7)~i', $attr->name)
                    || (in_array($attr->name, array('name','action','data-src','data-url'), true) && preg_match('~wpcf7|contact-form-7~i', $attr->value))) { return $html; }
            }
            if (!in_array($tag, array('script','link'), true)) { continue; }
            $url = Gamb_DOM_Parser::attribute($element, $tag === 'script' ? 'src' : 'href');
            $path = (string)parse_url($url, PHP_URL_PATH);
            $host = parse_url($url, PHP_URL_HOST);
            if ($host && strcasecmp($host,(string)parse_url(home_url('/'),PHP_URL_HOST)) !== 0) {
                if ($tag === 'script' || stripos($url,'contact-form-7') !== false) { return $html; }
                continue;
            }
            $cf7_asset = (bool)preg_match('~(?:^|/)wp-content/plugins/contact-form-7/(?:includes|assets)/[^?#]+\\.(?:js|css)$~iD', $path);
            if (!$cf7_asset && preg_match('~/v/([A-Za-z0-9_-]+)(?:\\.(?:js|css))?$~D', $path, $token)) {
                $info = Gamb_Security_Suite::decrypt_token($token[1]);
                $cf7_asset = $info && $info['kind'] === 'x' && preg_match('~^contact-form-7/(?:includes|assets)/[^?#]+\\.(?:js|css)$~iD', $info['rel']);
            }
            if ($url !== '' && $cf7_asset) { $remove[] = $element; continue; }
            if ($tag !== 'script') { continue; }
            if ($url !== '') {
                $other = self::inspectable_local_script($url);
                if ($other === null || preg_match('~\bwpcf7\b|contact-form-7~i',$other)) { return $html; }
                continue;
            }
            $js = trim($element->textContent);
            // WordPress appends a sourceURL to inline scripts; only strip this precise
            // trailing annotation for recognition (not arbitrary executable text).
            if ($id === 'contact-form-7-js-before') {
                $js = trim((string)preg_replace('~\r?\n[\t ]*//[#@][\t ]*sourceURL=contact-form-7-js-before[\t ]*\z~', '', $js));
            }
            if (preg_match('~^var\\s+wpcf7\\s*=\\s*(\\{.*\\})\\s*;?\\s*$~sD', $js, $m)) {
                $config = json_decode($m[1], true);
                if (is_array($config) && ($config['api']['namespace'] ?? '') === 'contact-form-7/v1') {
                    $has_config = true; $remove[] = $element; continue;
                }
            }
            if ($id === 'contact-form-7-js-translations' && str_contains($js, 'wp.i18n.setLocaleData')
                && preg_match('~\\}\\s*\\)\\s*\\(\\s*["\\x27]contact-form-7["\\x27]\\s*,~', $js)) { $remove[] = $element; continue; }
            // Unknown inline consumers (including dynamic initialization) keep the bundle intact.
            if (preg_match('~\\bwpcf7\\b|contact-form-7|\\[contact-form-7\\b~i', $js)) { return $html; }
        }
        if (!$has_config || !$remove || preg_match('~\\[contact-form-7\\b~i', $html)) { return $html; }
        foreach ($remove as $element) { if ($element->parentNode) { $element->parentNode->removeChild($element); $removed++; } }
        $removed += self::prune_orphan_wp_i18n($doc);
        return Gamb_DOM_Parser::html($doc);
    }

    /** Read only a verified public JS asset from this WordPress installation. */
    private static function inspectable_local_script(string $url): ?string {
        $parsed = parse_url($url);
        if (!$parsed || (isset($parsed['scheme']) && !in_array(strtolower($parsed['scheme']),array('http','https'),true)) || (isset($parsed['host']) && strcasecmp($parsed['host'], (string)parse_url(home_url('/'),PHP_URL_HOST)) !== 0)) { return null; }
        $path = rawurldecode($parsed['path'] ?? '');
        $file = null;
        if (preg_match('~/v/([A-Za-z0-9_-]+)(?:\\.js)?$~D',$path,$m)) {
            $decoded = Gamb_Security_Suite::decrypt_token($m[1]);
            if ($decoded) { $file = $decoded['disk']; }
        } elseif (preg_match('~/(wp-content|wp-includes)/(.+\\.js)$~iD',$path,$m) && Gamb_Security_Suite::is_public_asset($m[2])) {
            $base = realpath($m[1] === 'wp-content' ? WP_CONTENT_DIR : ABSPATH . 'wp-includes');
            $candidate = $base ? realpath($base . '/' . $m[2]) : false;
            if ($candidate && str_starts_with(wp_normalize_path($candidate),trailingslashit(wp_normalize_path($base)))) { $file = $candidate; }
        }
        if (!$file || !is_file($file) || strtolower(pathinfo($file,PATHINFO_EXTENSION)) !== 'js' || filesize($file)>1048576) { return null; }
        $js = file_get_contents($file);
        return is_string($js) ? $js : null;
    }

    /**
     * CF7 can be the sole consumer of the core i18n/hooks bundle. Only prune
     * exact core handles when every remaining executable script is inspectable
     * and no use of wp, dynamic code loading or related globals is detected.
     */
    private static function prune_orphan_wp_i18n(object $doc): int {
        $drop = array(); $handles = array();
        $uncertain = '~\\b(?:wp|wpcf7|swv|globalThis|eval|Function|import|require|XMLHttpRequest|fetch|Worker)\\b|window\\s*\\[|self\\s*\\[|createElement\\s*\\(\\s*["\\x27]script|document\\s*\\.\\s*write|<script\\b~i';
        foreach (Gamb_DOM_Parser::elements($doc) as $element) {
            foreach ($element->attributes as $attr) {
                if (str_starts_with(strtolower($attr->name),'on') && preg_match($uncertain, $attr->value)) { return 0; }
            }
            if (strtolower($element->tagName) !== 'script') { continue; }
            $type = strtolower(trim(Gamb_DOM_Parser::attribute($element,'type')));
            if ($type !== '' && !in_array($type,array('text/javascript','application/javascript','module','text/ecmascript','application/ecmascript'),true)) { continue; }
            $id = Gamb_DOM_Parser::attribute($element,'id');
            $src = Gamb_DOM_Parser::attribute($element,'src');
            $path = (string)parse_url($src,PHP_URL_PATH);
            // Exact WP-generated identifiers and official local file paths only.
            if (in_array($id,array('wp-i18n-js','wp-hooks-js'),true)
                && preg_match('~/wp-includes/js/dist/(i18n|hooks)(?:\\.min)?\\.js$~D',$path,$m)
                && $id === 'wp-'.$m[1].'-js' && self::inspectable_local_script($src)!==null) {
                $handles[$id]=true; $drop[]=$element; continue;
            }
            if ($id === 'wp-i18n-js-after' && $src==='') {
                $code = trim((string)preg_replace('~\\r?\\n[\\t ]*//[#@][\\t ]*sourceURL=wp-i18n-js-after[\\t ]*\\z~','',trim($element->textContent)));
                if (preg_match('~^wp\\.i18n\\.setLocaleData\\(\\s*\\{\\s*["\\x27]' . preg_quote('text direction\u0004ltr','~') . '["\\x27]\\s*:\\s*\\[\\s*["\\x27](?:ltr|rtl)["\\x27]\\s*\\]\\s*\\}\\s*\\)\\s*;?$~D',$code)) { $drop[]=$element; continue; }
                return 0;
            }
            $code = $src!=='' ? self::inspectable_local_script($src) : $element->textContent;
            if ($code===null || preg_match($uncertain,$code)) { return 0; }
        }
        if (!isset($handles['wp-i18n-js'],$handles['wp-hooks-js'])) { return 0; }
        $count=0;
        foreach ($drop as $element) { if ($element->parentNode) { $element->parentNode->removeChild($element); $count++; } }
        return $count;
    }

    public static function sanitize(string $html, ?string $advisory_source = null): string {
        $guard = Gamb_Security_Suite::get_instance();
        $html = $guard->rewrite_wp_paths_to_tokens($html);
        $document = Gamb_DOM_Parser::parse($html);
        $opts = Options::instance();
        $allowed = self::style_whitelist(); $origins = array();
        $preserve_script_order = self::has_parser_time_scripts($document);
        $head = $document->getElementsByTagName('head')->item(0);
        $seen_ids = array();
        $ensure_lang = (bool)$opts->get('guard_dom_ensure_html_lang', true);
        $dedupe_ids = (bool)$opts->get('guard_dom_deduplicate_ids', true);
        $img_a11y = (bool)$opts->get('guard_dom_img_accessibility', true);
        $fix_aria = (bool)$opts->get('guard_dom_fix_orphan_aria', true);
        $site_lang = function_exists('get_bloginfo') ? trim((string)get_bloginfo('language')) : 'pt-BR';
        if ('' === $site_lang) { $site_lang = 'pt-BR'; }
        foreach (Gamb_DOM_Parser::elements($document) as $element) {
            $tag = strtolower($element->tagName);
            if (('script' === $tag && $opts->get('guard_disable_speculation', true) && 'speculationrules' === strtolower(Gamb_DOM_Parser::attribute($element, 'type'))) || ('style' === $tag && $opts->get('guard_remove_block_styles', false) && preg_match('/^(wp-|global-styles|classic-theme|core-block)/i', Gamb_DOM_Parser::attribute($element, 'id')) && !in_array(Gamb_DOM_Parser::attribute($element, 'id'), $allowed, true)) || ('meta' === $tag && $opts->get('guard_hide_language_stack', true) && 'generator' === strtolower(Gamb_DOM_Parser::attribute($element, 'name'))) || ('link' === $tag && $opts->get('guard_hide_language_stack', true) && preg_match('/(?:^|\s)(?:EditURI|wlwmanifest|shortlink)(?:\s|$)/i', Gamb_DOM_Parser::attribute($element, 'rel')))) {
                if ($element->parentNode !== null) { $element->parentNode->removeChild($element); } continue;
            }
            if ('html' === $tag && $ensure_lang && '' === trim(Gamb_DOM_Parser::attribute($element, 'lang'))) {
                $element->setAttribute('lang', $site_lang);
            }
            if ($element->hasAttribute('id')) {
                $id_val = trim(Gamb_DOM_Parser::attribute($element, 'id'));
                if ('' !== $id_val) {
                    if ($dedupe_ids && isset($seen_ids[$id_val])) {
                        $seen_ids[$id_val]++;
                        $new_id = $id_val . '-' . $seen_ids[$id_val];
                        while (isset($seen_ids[$new_id])) { $seen_ids[$id_val]++; $new_id = $id_val . '-' . $seen_ids[$id_val]; }
                        $element->setAttribute('id', $new_id);
                        $seen_ids[$new_id] = 1;
                    } else {
                        $seen_ids[$id_val] = 1;
                    }
                }
            }
            if ('img' === $tag && $img_a11y) {
                if (!$element->hasAttribute('alt')) { $element->setAttribute('alt', ''); }
                if (!$element->hasAttribute('decoding')) { $element->setAttribute('decoding', 'async'); }
            }
            if ($opts->get('guard_clean_body_classes', false) && $element->hasAttribute('class')) {
                $classes = array_filter(preg_split('/\s+/', trim(Gamb_DOM_Parser::attribute($element, 'class'))) ?: array(), static fn(string $class): bool => !self::native_class($class));
                if ($classes) { $element->setAttribute('class', implode(' ', $classes)); } else { $element->removeAttribute('class'); }
            }
            $attributes = array();
            foreach ($element->attributes as $attribute) { $attributes[$attribute->name] = $attribute->value; }
            foreach ($attributes as $name => $value) {
                // URLs, CSS e handlers têm semântica própria; normalizar somente atributos textuais.
                if (!preg_match('/^(?:src|href|srcset|action|poster|style|on)/i', $name)) { $element->setAttribute($name, self::normalize_text($value)); }
            }
            if ('a' === $tag && $opts->get('guard_dom_noopener_blank', true) && '_blank' === strtolower(Gamb_DOM_Parser::attribute($element, 'target'))) {
                $rel = array_filter(preg_split('/\s+/', strtolower(Gamb_DOM_Parser::attribute($element, 'rel'))) ?: array());
                $element->setAttribute('rel', implode(' ', array_unique(array_merge($rel, array('noopener', 'noreferrer')))));
            }
            if ('style' === $tag) { Gamb_DOM_Parser::raw_text($element, self::clean_css($element->textContent)); }
            if (in_array($tag, array('img', 'source', 'video', 'audio', 'iframe', 'embed'), true)) {
                self::record_origin(Gamb_DOM_Parser::attribute($element, 'src'), $origins);
                self::record_origin(Gamb_DOM_Parser::attribute($element, 'poster'), $origins);
                $srcset = Gamb_DOM_Parser::attribute($element, 'srcset');
                if (!str_contains($srcset, 'data:')) { foreach (explode(',', $srcset) as $candidate) { self::record_origin(preg_split('/\s+/', trim($candidate))[0], $origins); } }
            }
            if ('link' === $tag && preg_match('/(?:^|\s)(?:preload|modulepreload|icon)(?:\s|$)/i', Gamb_DOM_Parser::attribute($element, 'rel'))) { self::record_origin(Gamb_DOM_Parser::attribute($element, 'href'), $origins); }
            if ('script' === $tag || ('link' === $tag && in_array('stylesheet', preg_split('/\s+/', strtolower(Gamb_DOM_Parser::attribute($element, 'rel'))) ?: array(), true))) {
                $attribute = 'script' === $tag ? 'src' : 'href';
                $url = Gamb_DOM_Parser::attribute($element, $attribute);
                if ('' !== $url) {
                    if (!Installation_Checks::external_url($url)) { $url = remove_query_arg('ver', $url); $element->setAttribute($attribute, $url); }
                    if (Installation_Checks::external_url($url)) {
                        $absolute = str_starts_with($url, '//') ? 'https:' . $url : $url;
                        $parts = wp_parse_url($absolute);
                        try {
                            if (!empty($parts['host']) && strtolower($parts['scheme'] ?? '') === 'https') {
                                $origin = 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : ''); $origins[$origin] = true;
                                // Turnstile deve usar o endpoint oficial rotativo, sem proxy, cache ou hash fixo.
                                $dynamic_script = 'script' === $tag && ($absolute === 'https://challenges.cloudflare.com/turnstile/v0/api.js'
                                    || (strtolower($parts['host']) === 'www.googletagmanager.com' && ($parts['path'] ?? '') === '/gtag/js'));
                                if (!$dynamic_script && !('link' === $tag && strtolower($parts['host']) === 'fonts.googleapis.com')) {
                                    if (!preg_match('/^(?:sha(?:256|384|512)-[A-Za-z0-9+\/=]+\s*)+$/D', Gamb_DOM_Parser::attribute($element, 'integrity'))) { $element->setAttribute('integrity', self::remote_integrity($absolute)); }
                                    $element->setAttribute('crossorigin', 'anonymous');
                                }
                            } else { throw new \RuntimeException('CRITICAL: dependência externa de script ou estilo sem HTTPS.'); }
                        } catch (\RuntimeException $error) {
                            if ($advisory_source === null) { throw $error; }
                            Gamb_Static_Auditor::conversion_warning('external_asset', $advisory_source,
                                'O script ou estilo externo foi omitido porque o transporte ou a integridade não pôde ser confirmado.',
                                'Confira o endereço HTTPS e disponibilize uma cópia autorizada e íntegra. Teste o visual ou a interação afetada.');
                            if ($element->parentNode) { $element->parentNode->removeChild($element); }
                            continue;
                        }
                    } elseif (!$preserve_script_order && 'script' === $tag && !$element->hasAttribute('defer') && !$element->hasAttribute('async')) {
                        $element->setAttribute('defer', 'defer');
                    }
                }
            }
        }
        if ($fix_aria) {
            foreach (Gamb_DOM_Parser::elements($document) as $element) {
                foreach (array('aria-labelledby', 'aria-describedby') as $aria_attr) {
                    if (!$element->hasAttribute($aria_attr)) { continue; }
                    $tokens = array_values(array_filter(preg_split('/\s+/', trim(Gamb_DOM_Parser::attribute($element, $aria_attr))) ?: array()));
                    $valid = array_values(array_filter($tokens, static fn(string $ref): bool => isset($seen_ids[$ref])));
                    if ($valid) {
                        if (count($valid) !== count($tokens)) { $element->setAttribute($aria_attr, implode(' ', $valid)); }
                    } else {
                        $element->removeAttribute($aria_attr);
                        if ('aria-labelledby' === $aria_attr && !$element->hasAttribute('aria-label')) {
                            $role = strtolower(Gamb_DOM_Parser::attribute($element, 'role'));
                            $tag = strtolower($element->tagName);
                            if ('dialog' === $tag || 'dialog' === $role || 'alertdialog' === $role || 'true' === strtolower(Gamb_DOM_Parser::attribute($element, 'aria-modal'))) {
                                $element->setAttribute('aria-label', 'Diálogo');
                            }
                        }
                    }
                }
            }
        }
        self::clean_text_nodes($document);
        if ($head) {
            $existing = array();
            foreach ($document->getElementsByTagName('link') as $link) { if ('preconnect' === strtolower(Gamb_DOM_Parser::attribute($link, 'rel'))) { $existing[rtrim(Gamb_DOM_Parser::attribute($link, 'href'), '/')] = $link; } }
            foreach (array_keys($origins) as $origin) {
                $link = $existing[$origin] ?? $document->createElement('link');
                $link->setAttribute('rel', 'preconnect'); $link->setAttribute('href', $origin); $link->setAttribute('crossorigin', 'anonymous');
                if (!isset($existing[$origin])) { $head->appendChild($link); }
            }
        }
        $html = Gamb_DOM_Parser::html($document);
        $html = preg_replace('~/\*[#@]\s*source(?:Mapping)?URL=.*?\*/~is', '', $html);
        $guard->register_tokens_in_content((string)$html);
        return (string)$html;
    }

    private static function clean_text_nodes(object $node): void {
        $children = array(); foreach ($node->childNodes as $child) { $children[] = $child; }
        foreach ($children as $child) {
            if ($child->nodeType === 8 && Options::instance()->get('hide_comments', true)) { $node->removeChild($child); continue; }
            if ($child->nodeType === 3 && !in_array(strtolower((string)$node->nodeName), array('script', 'style'), true)) { $child->nodeValue = self::normalize_text((string)$child->nodeValue); }
            if ($child->hasChildNodes()) { self::clean_text_nodes($child); }
        }
    }
    private static function record_origin(string $url, array &$origins): void {
        if (str_starts_with($url, '//')) { $url = 'https:' . $url; }
        if (!Installation_Checks::external_url($url)) { return; }
        $parts = wp_parse_url($url);
        if ($parts && ($parts['scheme'] ?? '') === 'https' && empty($parts['user']) && empty($parts['pass'])) {
            $origins['https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '')] = true;
        }
    }

    public static function remote_integrity(string $url): string {
        $parts = wp_parse_url($url);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || !empty($parts['user']) || !empty($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443) || !wp_http_validate_url($url)) { throw new \RuntimeException('CRITICAL: endereço remoto recusado pela validação de segurança.'); }
        $key = 'gamb_sri_' . get_option('gamb_wp_static_guard_sri_epoch', '0') . '_' . hash('sha256', $url);
        $cached = get_transient($key);
        if (is_string($cached) && preg_match('/^sha384-[A-Za-z0-9+\/]{64}$/D', $cached)) { return $cached; }
        $request_args = array('timeout' => 15, 'redirection' => 0, 'limit_response_size' => 5242881, 'headers' => array('Accept-Encoding' => 'identity'));
        $response = class_exists(TLS_Trust::class) ? TLS_Trust::get($url, $request_args, true) : wp_safe_remote_get($url, $request_args);
        $status = is_wp_error($response) ? 0 : (int)wp_remote_retrieve_response_code($response);
        if (200 !== $status) {
            $host = strtolower((string)($parts['host'] ?? ''));
            $detail = $status ? 'HTTP ' . $status : 'falha de transporte';
            throw new \RuntimeException('CRITICAL: não foi possível conferir a integridade de um recurso externo (' . $host . '; ' . $detail . ').');
        }
        $body = (string)wp_remote_retrieve_body($response);
        if ('' === $body || strlen($body) > 5242880) { throw new \RuntimeException('CRITICAL: recurso externo vazio ou acima do limite de 5 MiB.'); }
        $integrity = 'sha384-' . base64_encode(hash('sha384', $body, true));
        set_transient($key, $integrity, 7 * DAY_IN_SECONDS);
        return $integrity;
    }
    public static function invalidate_sri_cache(): void { update_option('gamb_wp_static_guard_sri_epoch', (string)time() . '_' . bin2hex(random_bytes(4)), false); }
}
