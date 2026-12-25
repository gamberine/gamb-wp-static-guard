<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Controles de apresentação, condicionados ao perfil selecionado no site. */
class Frontend_Policy {
    public static function register() {
        self::normalize_loopback_export_https();
        add_filter('do_shortcode_tag', array(__CLASS__, 'trace_export_shortcode'), 999, 2);
        add_action( 'template_redirect', array( __CLASS__, 'capture_error_scope' ), -10001 );
        add_action( 'template_redirect', array( __CLASS__, 'runtime_patterns' ), -10000 );
        add_action( 'template_redirect', array( __CLASS__, 'send_export_context' ), 0 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'remove_unused_styles' ), 999 );
        add_filter( 'body_class', array( __CLASS__, 'body_classes' ), 999 );
        add_filter( 'wp_img_tag_add_auto_sizes', array( __CLASS__, 'auto_sizes' ) );
        add_filter( 'wp_speculation_rules_configuration', array( __CLASS__, 'speculation' ) );
        add_filter( 'run_wptexturize', array( __CLASS__, 'texturize' ) );
        add_filter( 'style_loader_src', array( __CLASS__, 'asset_url' ), 999 );
        add_filter( 'script_loader_src', array( __CLASS__, 'asset_url' ), 999 );
    }
    private static function active( $key ) {
        return ! is_admin() && Options::instance()->get( 'guard_active_on_live_site', true ) && Options::instance()->get( $key, false );
    }
    public static function remove_unused_styles() {
        if ( ! self::active( 'guard_remove_block_styles' ) ) { return; }
        foreach ( array( 'wp-img-auto-sizes-contain', 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles', 'core-block-supports' ) as $handle ) {
            wp_dequeue_style( $handle );
            wp_deregister_style( $handle );
        }
        remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
        remove_action( 'wp_footer', 'wp_enqueue_global_styles' );
        remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
    }
    public static function body_classes( $classes ) {
        if ( ! self::active( 'guard_clean_body_classes' ) ) { return $classes; }
        return array_values( array_filter( $classes, static function( $class ) {
            return ! preg_match( '/^(?:wp-|page(?:-|$)|postid-|post-template|post-type-|type-|status-|tax-|term-|tag(?:-|$)|category(?:-|$)|paged(?:-|$)|page-template|single(?:-|$)|singular$|archive(?:-|$)|search(?:-|$)|error404$|home$|blog$|logged-in$|admin-bar$|hfeed$|hentry$|customize-support$|theme-)/', $class );
        } ) );
    }
    public static function export_context_token() {
        return hash_hmac( 'sha256', 'gamb-static-export-context', wp_salt( 'nonce' ) );
    }
    public static function capture_probe_urls(): array {
        $urls = array('home' => home_url('/'));
        if (Options::instance()->get('generate_404', false)) {
            $urls['error'] = home_url('/gamb-static-guard-missing-page-404/');
        }
        return $urls;
    }

    /** Probe the actual WordPress error page without reusing a public cached response. */
    public static function request_error_capture(string $url, array $args = array()) {
        if (class_exists(Origin_Transport::class)) {
            return Origin_Transport::get($url, $args, true);
        }
        $headers = $args['headers'] ?? array();
        $headers['X-Gamb-Static-Export'] = self::export_context_token();
        $headers['Cache-Control'] = 'no-cache, no-store, max-age=0';
        $headers['Pragma'] = 'no-cache';
        $args['headers'] = $headers;
        $args['redirection'] = 0;
        $separator = strpos($url, '?') === false ? '?' : '&';
        return wp_remote_get($url . $separator . 'gamb_404_probe=' . bin2hex(random_bytes(12)), $args);
    }
    /** Evita redirecionamento HTTP->HTTPS durante captura autenticada em loopback local (127.0.0.1/::1). */
    public static function normalize_loopback_export_https(): void {
        if (!self::is_export_request() || !class_exists(Origin_Transport::class) || !Origin_Transport::is_loopback_remote_addr()) {
            return;
        }
        if ('https' === strtolower((string)wp_parse_url(home_url('/'), PHP_URL_SCHEME))) {
            $_SERVER['HTTPS'] = 'on';
            $_SERVER['SERVER_PORT'] = 443;
        }
    }
    public static function is_export_request() {
        $provided = $_SERVER['HTTP_X_GAMB_STATIC_EXPORT'] ?? '';
        return is_string( $provided ) && '' !== $provided && hash_equals( self::export_context_token(), $provided );
    }
    /** Associate a captured nonce with the shortcode callback that actually returned it. */
    public static function trace_export_shortcode($output, $tag) {
        $trace = $_SERVER['HTTP_X_GAMB_CAPTURE_ID'] ?? '';
        if (!is_string($trace) || !preg_match('/^[a-f0-9]{32}$/D',$trace) || !self::is_export_request()
            || !is_string($output) || stripos($output,'_wpnonce') === false) { return $output; }
        $callback = $GLOBALS['shortcode_tags'][$tag] ?? null;
        if (!is_callable($callback)) { return $output; }
        try {
            $reflection = new \ReflectionFunction(\Closure::fromCallable($callback));
            $file = wp_normalize_path((string)$reflection->getFileName());
            $root = trailingslashit(wp_normalize_path(ABSPATH));
            if (str_starts_with($file,$root)) {
                set_transient('gamb_capture_'.$trace, array('shortcode'=>sanitize_key($tag),
                    'php_file'=>substr($file,strlen($root)), 'php_line'=>$reflection->getStartLine(),
                    'php_location'=>'Início do callback que produziu o campo temporário'), 60);
            }
        } catch (\ReflectionException $error) {
            // HTML evidence remains available for callbacks without source information.
        }
        return $output;
    }
    public static function capture_error_scope() {
        if ( ! self::is_export_request() ) { return; }
        $previous = ini_get( 'display_errors' ); $previous_reporting = error_reporting();
        ini_set( 'display_errors', '0' ); error_reporting( E_ALL );
        set_error_handler( static function( $severity, $message, $file, $line ) {
            if ( error_reporting() & $severity ) { Static_Engine::log_activity( 'Captura PHP: categoria ' . (int) $severity . ' em ' . basename( $file ) . ':' . (int) $line . '. Mensagem original omitida para proteger dados sensíveis.' ); }
            return true;
        }, E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_WARNING | E_USER_NOTICE | E_USER_DEPRECATED );
        register_shutdown_function( static function() use ( $previous, $previous_reporting ) { restore_error_handler(); ini_set( 'display_errors', (string) $previous ); error_reporting( $previous_reporting ); } );
    }
    public static function runtime_patterns() {
        if ( is_admin() || ! Options::instance()->get( 'guard_active_on_live_site', true ) ) { return; }
        foreach ( array( 'wp_generator', 'wlwmanifest_link', 'rsd_link', 'wp_shortlink_wp_head', 'rest_output_link_wp_head', 'wp_oembed_add_discovery_links', 'print_emoji_detection_script', 'emoji_detection_script' ) as $callback ) {
            foreach ( array( 0, 1, 7, 8, 10, 20 ) as $priority ) { remove_action( 'wp_head', $callback, $priority ); }
        }
        remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
    }
    public static function send_export_context() {
        $provided = isset( $_SERVER['HTTP_X_GAMB_STATIC_EXPORT'] ) ? (string) $_SERVER['HTTP_X_GAMB_STATIC_EXPORT'] : '';
        if ( '' === $provided || ! hash_equals( self::export_context_token(), $provided ) || headers_sent() ) { return; }
        header( 'X-Gamb-Static-Context: front=' . ( is_front_page() ? '1' : '0' ) . ';error=' . ( is_404() ? '1' : '0' ) );
        $challenge = $_SERVER['HTTP_X_GAMB_STATIC_CHALLENGE'] ?? '';
        if ( class_exists( Origin_Transport::class ) && Origin_Transport::valid_challenge( $challenge ) ) {
            header( 'X-Gamb-Static-Proof: ' . Origin_Transport::proof_for( $challenge ) );
        }
    }
    public static function auto_sizes( $value ) { return ! is_admin() && Options::instance()->get( 'guard_active_on_live_site', true ) ? false : $value; }
    public static function speculation( $value ) { return ! is_admin() && Options::instance()->get( 'guard_active_on_live_site', true ) ? null : $value; }
    public static function texturize( $value ) { return ! is_admin() && Options::instance()->get( 'guard_active_on_live_site', true ) ? false : $value; }
    public static function asset_url( $url ) { if ( ! is_string( $url ) || '' === $url ) { return $url; } return ! is_admin() && Options::instance()->get( 'guard_active_on_live_site', true ) ? remove_query_arg( 'ver', $url ) : $url; }

    /** A exportação interrompe a entrega se ainda depender de uma rota interna não resolvida. */
    public static function postprocess_html( $html, string $source = '', bool $advisory = false ) {
        $guard = Gamb_Security_Suite::get_instance();
        if (Options::instance()->get('guard_disable_speculation', true)) {
            $html = preg_replace( '~<script\b[^>]*type=["\x27]speculationrules["\x27][^>]*>.*?</script>~is', '', $html );
        }
        $html = preg_replace( '~<script\b[^>]*src=["\x27][^"\x27]*wp-embed[^"\x27]*["\x27][^>]*>.*?</script>~is', '', $html );
        $html = preg_replace_callback( '~<style\b[^>]*>.*?</style>~is', static function( $match ) {
            return preg_replace( '~/\*[#@]\s*source(?:Mapping)?URL=.*?\*/~is', '', $match[0] );
        }, $html );
        if ( Options::instance()->get( 'hide_comments', true ) ) {
            $html = preg_replace( '~<!--(?!\s*\[if).*?-->~s', '', $html );
        }
        $html = $guard->rewrite_mediaelement_export_path( $html );
        $html = $guard->rewrite_wp_paths_to_tokens( $html );
        $guard->register_tokens_in_content( $html );
        if ( ! $advisory && Options::instance()->get( 'guard_strict_static_html', true ) ) {
            $normalized = str_replace( '\\/', '/', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            if ( preg_match( '~/(?:wp-content|wp-includes|wp-admin|wp-json)(?:/|[?"\x27\s<])|wp-embed~i', $normalized ) ) {
                if ( '' !== $source ) { Gamb_Static_Auditor::record_unresolved_reference( $source ); }
                throw new \RuntimeException( 'A validação encontrou uma referência interna não resolvida. A entrega foi interrompida; consulte o registro e revise os recursos da origem. Categorias: ' . implode( ', ', Gamb_Static_Auditor::unresolved_reference_kinds( $html ) ) . '.' );
            }
        }
        return Gamb_Static_Sanitizer::sanitize( $html, $advisory ? $source : null );
    }
}
