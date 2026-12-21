<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Integração portátil sem editar arquivos, conteúdo ou configurações do tema. */
class Installation_Checks {
    const REPORT_OPTION = 'gamb_wp_static_guard_installation_report';
    const EXPORT_OPTION = 'gamb_wp_static_guard_dependency_report';
    private static $fallback_in_use = false;
    private $dependencies = array();
    private $navigation = array();
    private $visited_css = array();
    private $css_bytes = 0;
    private $limited = false;

    public static function register() {
        add_filter( 'template_include', array( __CLASS__, 'fallback_template' ), 99 );
        add_filter( 'body_class', array( __CLASS__, 'fallback_body_class' ), 1000 );
        add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
    }

    public static function should_use_fallback( $is_error, $has_error_template, $is_block_theme, $template, $index ) {
        return $is_error && ! $has_error_template && ! $is_block_theme && $template && $index && wp_normalize_path( $template ) === wp_normalize_path( $index );
    }

    public static function fallback_template( $template ) {
        self::$fallback_in_use = false;
        if ( ! is_404() || ! Options::instance()->get( 'fallback_404', true ) || ! self::should_use_fallback( true, (bool) locate_template( '404.php' ), function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(), $template, get_index_template() ) ) { return $template; }
        self::$fallback_in_use = true;
        wp_enqueue_style( 'gamb-static-error', GAMB_STATIC_WP_URL . '/assets/error-page.css', array(), GAMB_STATIC_WP_VERSION );
        return GAMB_STATIC_WP_PATH . 'src/templates/404.php';
    }

    public static function fallback_body_class( $classes ) {
        if ( self::$fallback_in_use ) { $classes[] = 'gamb-static-error'; }
        return array_values( array_unique( $classes ) );
    }

    public static function robots( $robots ) {
        if ( is_404() ) { unset( $robots['index'] ); $robots['noindex'] = true; }
        return $robots;
    }

    public static function canonical_tag( $tag ) {
        $processor = new \WP_HTML_Tag_Processor( $tag );
        return $processor->next_tag( 'LINK' ) && in_array( 'canonical', preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) ), true );
    }

    /** Completa apenas os contextos identificados pelo motor, sem impor título ou classes do consumidor. */
    public static function complete_document( $html, $is_home, $is_error ) {
        if ( ( $is_home || $is_error ) && ! preg_match( '~</head\s*>~i', $html ) ) { throw new \RuntimeException( 'O documento da Home ou do erro 404 não possui cabeçalho HTML completo. Revise o modelo do tema.' ); }
        if ( $is_error ) {
            $html = preg_replace_callback( '~<link\b(?:[^>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>~i', static function( $match ) { return self::canonical_tag( $match[0] ) ? '' : $match[0]; }, $html );
            $processor = new \WP_HTML_Tag_Processor( $html );
            $has_robots = false;
            while ( $processor->next_tag( 'META' ) ) {
                if ( 'robots' !== strtolower( (string) $processor->get_attribute( 'name' ) ) ) { continue; }
                $has_robots = true;
                $content = preg_replace( '/(?:^|[\s,])(?:index|noindex)(?=$|[\s,])/i', '', (string) $processor->get_attribute( 'content' ) );
                $processor->set_attribute( 'content', trim( $content, ' ,' ) . ( trim( $content, ' ,' ) ? ', ' : '' ) . 'noindex' );
            }
            $html = $processor->get_updated_html();
            return $has_robots ? $html : preg_replace( '~</head\s*>~i', '<meta name="robots" content="noindex">' . "\n</head>", $html, 1 );
        }
        if ( ! $is_home || ! Options::instance()->get( 'ensure_home_canonical', true ) ) { return $html; }
        $processor = new \WP_HTML_Tag_Processor( $html );
        while ( $processor->next_tag( 'LINK' ) ) {
            if ( in_array( 'canonical', preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) ), true ) ) { return $html; }
        }
        return preg_replace( '~</head\s*>~i', '<link rel="canonical" href="' . esc_url( home_url( '/' ) ) . '">' . "\n</head>", $html, 1 );
    }

    public static function external_url( $url ) {
        if ( 0 === strpos( $url, '//' ) ) { $url = ( wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ?: 'https' ) . ':' . $url; }
        $parts = wp_parse_url( $url ); $home = wp_parse_url( home_url( '/' ) );
        if ( ! $parts || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) { return false; }
        return strtolower( $parts['host'] ) !== strtolower( $home['host'] ) || ( $parts['port'] ?? ( 'https' === $parts['scheme'] ? 443 : 80 ) ) !== ( $home['port'] ?? ( 'https' === $home['scheme'] ? 443 : 80 ) );
    }

    public static function preview_destination() {
        return in_array( Options::instance()->get( 'destination_environment', 'production' ), array( 'preview', 'homologation' ), true );
    }

    /** Executado depois da reescrita: metadata absoluta não depende do modo dos links. */
    public static function finalize_document( $html, $rel_file ) {
        if ( ! preg_match( '~</head\s*>~i', $html ) ) { throw new \RuntimeException( 'A página exportada não possui cabeçalho HTML para canonical e robots.' ); }
        $error = '404.html' === $rel_file;
        if ( $error ) { $html = self::complete_document( $html, false, true ); }
        if ( ! $error ) {
            $html = preg_replace_callback( '~<link\b(?:[^>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>~i', static fn( $m ) => self::canonical_tag( $m[0] ) ? '' : $m[0], $html );
            $path = preg_replace( '~(?:^|/)index\.html$~', '/', str_replace( '\\', '/', $rel_file ) );
            $canonical = Static_Engine::get_instance()->public_base_url() . ltrim( $path, '/' );
            $html = preg_replace( '~</head\s*>~i', '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n</head>", $html, 1 );
        }
        if ( self::preview_destination() ) {
            $html = preg_replace_callback( '~<meta\b(?:[^>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>~i', static function( $m ) {
                $tag = new \WP_HTML_Tag_Processor( $m[0] );
                return $tag->next_tag( 'META' ) && 'robots' === strtolower( (string) $tag->get_attribute( 'name' ) ) ? '' : $m[0];
            }, $html );
            $html = preg_replace( '~</head\s*>~i', '<meta name="robots" content="noindex, nofollow">' . "\n</head>", $html, 1 );
        }
        $processor = new \WP_HTML_Tag_Processor( $html );
        $source = home_url( '/' );
        $destination = Static_Engine::get_instance()->public_base_url();
        while ( $processor->next_tag( 'META' ) ) {
            $name = strtolower( (string) ( $processor->get_attribute( 'property' ) ?: $processor->get_attribute( 'name' ) ) );
            if ( ! preg_match( '/^(?:og:(?:url|image(?::url|:secure_url)?|video(?::url|:secure_url)?|audio(?::url|:secure_url)?)|twitter:(?:url|image(?::src)?|player(?::stream)?)|msapplication-tileimage)$/D', $name ) ) { continue; }
            $value = $processor->get_attribute( 'content' );
            if ( ! is_string( $value ) || $value === '' ) { continue; }
            $absolute = \WP_Http::make_absolute_url( $value, $source . $rel_file );
            $path = (string) wp_parse_url( $absolute, PHP_URL_PATH );
            $prefix = (string) wp_parse_url( $source, PHP_URL_PATH );
            if ( Static_Engine::same_origin( $absolute, $source ) && str_starts_with( $path, $prefix ) ) {
                $query=wp_parse_url($absolute,PHP_URL_QUERY);$fragment=wp_parse_url($absolute,PHP_URL_FRAGMENT);
                $processor->set_attribute( 'content', $destination . ltrim( substr( $path, strlen( $prefix ) ), '/' ) . ( is_string($query)&&$query!=='' ? '?' . $query : '' ) . ( is_string($fragment)&&$fragment!=='' ? '#' . $fragment : '' ) );
            }
        }
        $html = $processor->get_updated_html();
        return $html;
    }

    /** Não persiste parâmetros, fragmentos nem credenciais de endereços de terceiros. */
    public static function public_reference( $url ) {
        $parts = wp_parse_url( $url );
        if ( ! $parts || empty( $parts['host'] ) ) { return ''; }
        return ( $parts['scheme'] ?? 'https' ) . '://' . strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?[parâmetros omitidos]' : '' );
    }

    private function inspect_url( $value, $base, $kind, $follow_css = false ) {
        if ( ! is_string( $value ) || '' === trim( $value ) || preg_match( '~^(?:data:|blob:|mailto:|tel:|javascript:|#)~i', trim( $value ) ) ) { return; }
        $url = \WP_Http::make_absolute_url( html_entity_decode( trim( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $base );
        if ( self::external_url( $url ) ) {
            if ( count( $this->dependencies ) >= 200 ) { $this->limited = true; return; }
            $reference = self::public_reference( $url );
            $this->dependencies[$kind . '|' . $reference] = array( 'kind' => $kind, 'url' => $reference );
        } elseif ( $follow_css ) { $this->inspect_local_css( $url ); }
    }

    private function inspect_local_css( $url ) {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( ! is_string( $path ) ) { return; }
        $disk = false;
        $css_base = $url;
        if ( preg_match( '~/v/(?:d/)?([^/]+)(?:/([^?#]*))?$~', $path, $matches ) ) {
            $info = Gamb_Security_Suite::decrypt_token( $matches[1], $matches[2] ?? '' );
            if ( $info ) { $disk = $info['disk']; $css_base = trailingslashit( self::asset_base_url( $info['kind'] ) ) . $info['rel']; }
        } else {
            foreach ( array( 't', 'p', 'u', 'c', 'x' ) as $kind ) {
                $root = Gamb_Security_Suite::get_base_dir_for_kind( $kind );
                if ( ! $root ) { continue; }
                $base_url = self::asset_base_url( $kind );
                $prefix = trailingslashit( (string) wp_parse_url( $base_url, PHP_URL_PATH ) );
                if ( 0 !== strpos( $path, $prefix ) ) { continue; }
                $relative = rawurldecode( substr( $path, strlen( $prefix ) ) );
                $candidate = realpath( trailingslashit( $root ) . $relative ); $resolved_root = realpath( $root );
                if ( $candidate && $resolved_root && 0 === strpos( wp_normalize_path( $candidate ), trailingslashit( wp_normalize_path( $resolved_root ) ) ) ) { $disk = $candidate; break; }
            }
        }
        if ( ! $disk || ! is_file( $disk ) || 'css' !== strtolower( pathinfo( $disk, PATHINFO_EXTENSION ) ) || isset( $this->visited_css[$disk] ) ) { return; }
        if ( count( $this->visited_css ) >= 32 || filesize( $disk ) > 1048576 || $this->css_bytes + filesize( $disk ) > 8388608 ) { $this->limited = true; return; }
        $this->visited_css[$disk] = true; $this->css_bytes += filesize( $disk );
        $this->inspect_css( (string) file_get_contents( $disk ), $css_base );
    }

    private static function asset_base_url( $kind ) {
        if ( 't' === $kind ) { return get_stylesheet_directory_uri(); }
        if ( 'p' === $kind ) { return get_template_directory_uri(); }
        if ( 'u' === $kind ) { return wp_upload_dir()['baseurl']; }
        return 'c' === $kind ? includes_url() : plugins_url();
    }

    public function inspect_css( $css, $base ) {
        $css = preg_replace( '~/\*[\s\S]*?\*/~', '', $css );
        preg_match_all( '~url\(\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s)]+))\s*\)|@import\s+["\x27]([^"\x27]+)["\x27]~i', $css, $matches, PREG_SET_ORDER );
        foreach ( $matches as $match ) {
            $value = $match[1] ?: ( $match[2] ?: ( $match[3] ?? '' ) );
            if ( isset( $match[4] ) && '' !== $match[4] ) { $value = $match[4]; }
            $this->inspect_url( $value, $base, 'css-resource', true );
        }
    }

    public function inspect_html( $html, $base ) {
        $processor = new \WP_HTML_Tag_Processor( $html );
        while ( $processor->next_tag() ) {
            $tag = $processor->get_tag();
            if ( 'A' === $tag ) {
                $url = \WP_Http::make_absolute_url( (string) $processor->get_attribute( 'href' ), $base );
                if ( self::external_url( $url ) && count( $this->navigation ) < 200 ) { $this->navigation[self::public_reference( $url )] = true; }
                continue;
            }
            if ( 'LINK' === $tag ) {
                $rel = preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) );
                if ( array_intersect( $rel, array( 'stylesheet', 'preload', 'modulepreload', 'preconnect', 'dns-prefetch', 'icon' ) ) ) {
                    $this->inspect_url( $processor->get_attribute( 'href' ), $base, in_array( 'stylesheet', $rel, true ) ? 'stylesheet' : 'resource-hint', in_array( 'stylesheet', $rel, true ) );
                }
            }
            if ( in_array( $tag, array( 'SCRIPT', 'IMG', 'SOURCE', 'VIDEO', 'AUDIO', 'IFRAME', 'EMBED', 'INPUT' ), true ) ) { $this->inspect_url( $processor->get_attribute( 'src' ), $base, strtolower( $tag ) ); }
            if ( 'OBJECT' === $tag ) { $this->inspect_url( $processor->get_attribute( 'data' ), $base, 'object' ); }
            if ( 'FORM' === $tag ) { $this->inspect_url( $processor->get_attribute( 'action' ), $base, 'form-service' ); }
            $this->inspect_url( $processor->get_attribute( 'poster' ), $base, 'poster' );
            $srcset = $processor->get_attribute( 'srcset' );
            if ( is_string( $srcset ) && false === stripos( $srcset, 'data:' ) ) { foreach ( explode( ',', $srcset ) as $candidate ) { $this->inspect_url( preg_split( '/\s+/', trim( $candidate ) )[0], $base, 'srcset' ); } }
            $style = $processor->get_attribute( 'style' );
            if ( is_string( $style ) ) { $this->inspect_css( $style, $base ); }
        }
        preg_match_all( '~<style\b[^>]*>(.*?)</style\s*>~is', $html, $styles );
        foreach ( $styles[1] as $css ) { $this->inspect_css( $css, $base ); }
    }

    public function dependency_report() {
        return array( 'version'=>GAMB_STATIC_WP_VERSION,'checked_at'=>gmdate('c'),'dependencies' => array_values( $this->dependencies ), 'external_navigation_count' => count( $this->navigation ), 'external_navigation'=>array_keys($this->navigation), 'navigation_limit'=>200, 'local_stylesheets_checked' => count( $this->visited_css ), 'limited' => $this->limited, 'scope' => 'HTML e CSS local; requisições montadas em JavaScript exigem conferência no navegador.' );
    }

    /** O hash considera os bytes finais, depois da reescrita de URLs e dos comentários. */
    public static function refresh_integrity( $html, $archive_dir, $rel_file = 'index.html', array &$hashes = array() ) {
        $root = realpath( $archive_dir );
        if ( false === $root ) { return $html; }
        $root = untrailingslashit( wp_normalize_path( $root ) );
        $opts = Options::instance();
        $disable = (bool) $opts->get( 'disable_local_integrity', false );
        $generate = (bool) $opts->get( 'refresh_local_integrity', true );
        $base = Static_Engine::get_instance()->public_base_url();
        $prefix = rawurldecode( (string) wp_parse_url( $base, PHP_URL_PATH ) );
        $document = $base . $rel_file;
        // Um <base> pode mudar a resposta servida para URLs relativas.
        $has_base = false;
        if ( false !== stripos( $html, '<base' ) ) {
            $base_processor = new \WP_HTML_Tag_Processor( $html );
            while ( $base_processor->next_tag( 'BASE' ) ) {
                $href = $base_processor->get_attribute( 'href' );
                if ( null !== $href ) {
                    $has_base = is_string( $href ) && trim( $href ) !== '';
                    break;
                }
            }
        }
        $processor = new \WP_HTML_Tag_Processor( $html );
        while ( $processor->next_tag() ) {
            $tag = $processor->get_tag();
            if ( 'SCRIPT' !== $tag && ! ( 'LINK' === $tag && in_array( 'stylesheet', preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) ), true ) ) ) { continue; }
            $old = $processor->get_attribute( 'integrity' );
            if ( ! $disable && ( $generate ? null !== $old : ! is_string( $old ) ) ) { continue; }
            if ( $disable && null === $old ) { continue; }
            $url = $processor->get_attribute( 'SCRIPT' === $tag ? 'src' : 'href' );
            if ( ! is_string( $url ) || '' === trim( $url ) ) { continue; }
            $url = trim( $url );
            if ( preg_match( '~^(?:data:|blob:|#)~i', $url ) || ( $has_base && ! preg_match( '~^https?://~i', $url ) ) ) { continue; }

            $absolute = \WP_Http::make_absolute_url( $url, $document );
            if ( ! Static_Engine::same_origin( $absolute, $base ) ) { continue; }
            $parts = wp_parse_url( $absolute );
            $path = $parts['path'] ?? '';
            if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || preg_match( '~%(?:2f|5c)~i', $path ) ) { continue; }
            $path = Output_Inventory::normalize_url_path( rawurldecode( $path ) );
            if ( ! str_starts_with( $path, $prefix ) ) { continue; }
            $relative = substr( $path, strlen( $prefix ) );
            $ext = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
            $expected = 'SCRIPT' === $tag ? array( 'js', 'mjs' ) : array( 'css' );
            if ( ! in_array( $ext, $expected, true ) && ! preg_match( '~^v/[A-Za-z0-9_-]+$~D', $relative ) ) { continue; }

            $file = Publication_View::resolve( $root, $relative );
            if ( null === $file ) {
                if ( ! isset( $hashes[ $root . '/' . $relative ] ) ) {
                    $hashes[ $root . '/' . $relative ] = array( 'sha384' => false );
                    Static_Engine::log_activity( 'Aviso SRI: recurso local ausente ou indisponível na exportação (' . sanitize_file_name( basename( $relative ) ) . ').' );
                }
                continue;
            }
            $file = wp_normalize_path( $file );
            if ( $disable ) {
                $processor->remove_attribute( 'integrity' );
            } elseif ( $generate ) {
                $hash = self::integrity_digest( $file, 'sha384', $hashes );
                if ( false === $hash ) { continue; }
                $processor->set_attribute( 'integrity', $hash );
                if ( null === $processor->get_attribute( 'crossorigin' ) ) {
                    $processor->set_attribute( 'crossorigin', 'anonymous' );
                }
            } else {
                // Respeita a configuração legada: sem novos hashes, mantém somente os válidos.
                foreach ( preg_split( '/\s+/', trim( $old ) ) as $hash ) {
                    if ( ! preg_match( '/^(sha256|sha384|sha512)-[A-Za-z0-9+\/=]+$/D', $hash, $m ) || self::integrity_digest( $file, $m[1], $hashes ) !== $hash ) {
                        $processor->remove_attribute( 'integrity' );
                        break;
                    }
                }
            }
        }
        return $processor->get_updated_html();
    }

    private static function integrity_digest( string $file, string $algorithm, array &$hashes ) {
        if ( ! isset( $hashes[ $file ][ $algorithm ] ) ) {
            $digest = @hash_file( $algorithm, $file, true );
            $hashes[ $file ][ $algorithm ] = false === $digest ? false : $algorithm . '-' . base64_encode( $digest );
            if ( false === $digest ) {
                Static_Engine::log_activity( 'Aviso SRI: não foi possível ler o recurso local (' . sanitize_file_name( basename( $file ) ) . ').' );
            }
        }
        return $hashes[ $file ][ $algorithm ];
    }

    public static function finalize_integrity( $archive_dir ) {
        $hashes = array();
        $prefix_length = strlen( trailingslashit( wp_normalize_path( $archive_dir ) ) );
        $iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $archive_dir, \FilesystemIterator::SKIP_DOTS ) );
        foreach ( $iterator as $file ) {
            if ( $file->isLink() || ! $file->isFile() || 'html' !== strtolower( $file->getExtension() ) ) { continue; }
            $before = (string) file_get_contents( $file->getPathname() );
            $relative = substr( wp_normalize_path( $file->getPathname() ), $prefix_length );
            $after = self::refresh_integrity( $before, $archive_dir, $relative, $hashes );
            if ( $after !== $before ) { Static_Engine::get_instance()->write_export_file( $file->getPathname(), $after ); }
        }
    }

    public static function latest( $run_if_missing = false ) {
        $report = get_option( self::REPORT_OPTION, array() );
        if (is_array($report) && !empty($report) && ($report['configuration'] ?? '') === self::configuration_signature() && ($report['version'] ?? '') === GAMB_STATIC_WP_VERSION) {
            return $report;
        }
        if ($run_if_missing) { return self::run(); }
        return empty($report) ? array() : array('stale'=>true);
    }

    public static function configuration_signature(): string {
        $options = Options::instance()->get_all();
        $fields = array('generate_404', 'custom_404_page', 'fallback_404', 'ensure_home_canonical', 'post_types', 'require_local_dependencies', 'audit_unresolved_shortcodes', 'guard_strict_static_html', 'auto_export', 'static_external_hosts', 'static_url_attributes', 'guard_clean_body_classes', 'guard_remove_block_styles', 'guard_disable_speculation', 'hide_comments', 'guard_dom_noopener_blank', 'guard_dom_deduplicate_ids', 'guard_dom_ensure_html_lang', 'guard_dom_img_accessibility');
        return hash('sha256', wp_json_encode(array(
            home_url('/'), get_stylesheet(), PHP_VERSION, Publication_Status::destination(), Publication_Status::revision(),
            array_intersect_key($options, array_flip($fields)),
        )));
    }

    /** Classify transport errors without recording credentials, internal addresses or raw headers. */
    public static function origin_transport_error($error): string {
        $message = (string) $error->get_error_message();
        if (preg_match('/\bcURL error (\d{1,3})\b/i', $message, $matches)) {
            $hints = array(
                6=>'O PHP não resolveu o domínio. Confira o DNS da origem no ambiente do WordPress.',
                7=>'O PHP não conectou à origem. Confira a porta, a rota e o firewall do servidor.',
                28=>'A origem excedeu o tempo de resposta. Confira os logs e a disponibilidade do PHP e do proxy.',
                35=>'Falha na negociação TLS. Confira a configuração HTTPS da origem.',
                60=>'O PHP não confiou no certificado. Instale a CA na cadeia do sistema ou configure GAMB_CA_BUNDLE no servidor.',
            );
            return 'cURL ' . $matches[1] . '. ' . ($hints[(int)$matches[1]] ?? 'Confira o acesso do PHP ao endereço da origem.');
        }
        return 'Confira se o PHP pode fazer requisições HTTP ao endereço da origem e veja os logs do WordPress e da hospedagem.';
    }

    /** Summarize observations only, without copying internal headers or response contents. */
    public static function error_capture_detail( int $status, $context ): string {
        if ( $status >= 300 && $status < 400 ) {
            return '. A rota inexistente redirecionou. Revise as regras de redirecionamento do WordPress e da hospedagem.';
        }
        if ( 200 === $status && is_string($context) && 'front=0;error=1' === trim($context) ) {
            return '. O WordPress reconheceu a página de erro, mas o código HTTP final deveria ser 404. Revise o tema, plugins e a hospedagem.';
        }
        if ( 404 !== $status ) {
            return '. A captura esperava HTTP 404 real. Revise regras de redirecionamento, cache e o tratamento de páginas inexistentes na origem.';
        }
        if ( '' === $context || null === $context ) {
            return '. O HTTP 404 chegou sem confirmação do WordPress. Verifique se cache ou proxy atende a consulta no lugar do WordPress ou remove a confirmação da captura.';
        }
        return '. O HTTP 404 chegou, mas o WordPress não confirmou a página de erro. Revise o roteamento e o modelo 404 da origem.';
    }

    public static function run() {
        Operation_Progress::phase('diagnostics',1,4,0,1,'Verificando requisitos da instalação.');
        $checks = array(); $audit = new self();
        $signature = self::configuration_signature();
        $add = static function($id, $status, $message, $category = 'Infraestrutura', $field = '') use (&$checks) {
            $checks[] = compact('id', 'status', 'message', 'category', 'field');
        };
        $native_parser = class_exists( '\\Dom\\HTMLDocument' );
        $parser_available = $native_parser || class_exists( '\\DOMDocument' ) && function_exists( 'mb_encode_numericentity' );
        $add( 'html_parser', $parser_available ? 'ok' : 'error', $native_parser ? 'Parser HTML5 nativo disponível.' : ( $parser_available ? 'Parser DOMDocument e mbstring disponíveis.' : 'Habilite DOM e mbstring para a sanitização e auditoria desta versão do PHP.' ) );
        $hash_available = function_exists( 'hash_hmac' ) && in_array( 'sha256', hash_algos(), true );
        $add( 'crypto', $hash_available ? 'ok' : 'error', $hash_available ? 'HMAC SHA-256 disponível para validação dos tokens.' : 'HMAC SHA-256 indisponível; os tokens de recursos não podem ser validados.' );
		$zip_backend = Backup_Service::zip_backend();
		$add( 'zip', '' !== $zip_backend ? 'ok' : 'warning', array(
			'native' => 'Extensão ZIP disponível.',
			'pclzip' => 'PclZip do WordPress disponível para exportação estática e backup de banco, tema e extensões.',
		)[$zip_backend] ?? 'ZIP nativo e alternativa do WordPress indisponíveis. Habilite ZIP ou zlib para gerar pacotes ZIP.' );
        $types = array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) );
        $add('post_types', $types ? 'ok' : 'error', $types ? 'Tipos públicos disponíveis: ' . implode(', ', $types) . '.' : 'A origem está sem tipos de conteúdo públicos.', 'Configuração', 'post_types');
        $destination_error = Publication_Destination::reviewed_destination_error();
        if (is_wp_error($destination_error)) {
            $url_error = $destination_error->get_error_code() === 'invalid_public_destination';
            $add('destination', 'error', $destination_error->get_error_message(), $url_error ? 'Configuração' : 'Pasta e permissões', $url_error ? 'public_url' : 'local_dir');
        }
        $add( 'first_export', 'ok', Options::instance()->get( 'first_full_export_completed', false ) ? 'Primeira publicação completa já concluída.' : 'A primeira publicação será completa; os outros escopos serão liberados após a entrega.' );
        if ( Options::instance()->get( 'auto_export', true ) && defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) { $add( 'cron', 'warning', 'O agendador por visitas está desabilitado. A atualização automática requer agendador externo configurado.' ); }
        $probe_urls = Frontend_Policy::capture_probe_urls();
        if ( ! isset( $probe_urls['error'] ) ) {
            $add( 'error', 'ok', 'Captura do modelo 404 não exigida: página 404 personalizada desativada para esta entrega.' );
        }
        foreach ( $probe_urls as $kind => $url ) {
            Operation_Progress::phase('diagnostics','home' === $kind ? 2 : 3,4,0,1,'Consultando a origem: ' . $kind . '.');
            $args = array( 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 2097152, 'headers' => array( 'X-Gamb-Static-Export' => Frontend_Policy::export_context_token() ) );
            $response = class_exists( Origin_Transport::class )
                ? Origin_Transport::get( $url, $args, 'error' === $kind )
                : ( 'error' === $kind ? Frontend_Policy::request_error_capture( $url, $args ) : wp_remote_get( $url, $args ) );
            $label = $kind === 'home' ? 'Home da origem' : 'Página 404 da origem';
            if (is_wp_error($response)) {
                $add($kind, 'error', $label . ' inacessível. ' . self::origin_transport_error($response), 'Comunicação', 'origin');
                continue;
            }
            $status = (int) wp_remote_retrieve_response_code( $response );
            $context = wp_remote_retrieve_header( $response, 'x-gamb-static-context' );
            $valid = Static_Engine::get_instance()->capture_response_is_valid( $url, $status, $context, 'error' === $kind );
            $mode_note = '';
            if ( $valid && class_exists( Origin_Transport::class ) ) {
                if ( 'loopback_authenticated' === Origin_Transport::last_mode() ) {
                    $mode_note = ' via loopback local autenticado';
                } elseif ( 'https_system_ca' === Origin_Transport::last_mode() ) {
                    $mode_note = ' com cadeia CA do sistema verificada';
                }
            }
            $detail = $valid ? ', contexto WordPress confirmado' . $mode_note . '.' : ', contexto incompatível com a publicação.';
            if ( 'error' === $kind && ! $valid ) {
                $detail = self::error_capture_detail( $status, $context );
            } elseif (!$valid) {
                $detail = '. Confira os redirecionamentos, o controle de acesso e se o proxy encaminha a consulta ao WordPress.';
            }
            $category = in_array($status, array(401, 403), true) ? 'Permissões' : ($status >= 500 ? 'Infraestrutura' : 'Comunicação');
            $add($kind, $valid ? 'ok' : 'error', $label . ' · HTTP ' . $status . $detail, $category, 'origin');
            $html = (string) wp_remote_retrieve_body( $response );
            if ( strlen( $html ) >= 2097152 ) { $audit->limited = true; }
            $audit->inspect_html( $html, $url );
            if ( 'home' === $kind ) {
                $processor = new \WP_HTML_Tag_Processor( $html ); $canonical_count = 0;
                while ( $processor->next_tag( 'LINK' ) ) { if ( in_array( 'canonical', preg_split( '/\s+/', strtolower( (string) $processor->get_attribute( 'rel' ) ) ), true ) ) { $canonical_count++; } }
                $add( 'canonical', 1 === $canonical_count ? 'ok' : 'warning', 1 === $canonical_count ? 'Canonical da Home presente.' : ( 0 === $canonical_count && Options::instance()->get( 'ensure_home_canonical', true ) ? 'Canonical ausente na origem; será acrescentado à Home exportada.' : 'Revise os canonicals da Home no tema ou na extensão de SEO.' ) );
            }
        }
        Operation_Progress::phase('diagnostics',4,4,0,1,'Consolidando requisitos e dependências.');
        $has_theme_error = (bool) locate_template( '404.php' );
        $add( 'error_template', $has_theme_error ? 'ok' : 'warning', $has_theme_error ? 'O modelo 404 do tema será preservado.' : 'Temas clássicos sem modelo 404 recebem o modelo de apoio quando usam o fallback index.php. Modelos de blocos e de outras extensões são preservados.' );
        $dependencies = $audit->dependency_report();
        $add( 'dependencies', empty( $dependencies['dependencies'] ) && ! $dependencies['limited'] ? 'ok' : 'warning', count( $dependencies['dependencies'] ) . ' dependência(s) externa(s) identificada(s). Links de navegação são contabilizados separadamente. ' . ( $dependencies['limited'] ? 'O limite de inspeção foi atingido.' : '' ), 'Publicação', 'require_local_dependencies' );
        Operation_Progress::begin_commit();
        $report = array( 'version' => GAMB_STATIC_WP_VERSION, 'configuration'=>$signature, 'checked_at' => current_time( 'mysql' ), 'checks' => $checks, 'resources' => $dependencies );
        update_option( self::REPORT_OPTION, $report, false );
        return $report;
    }
}
