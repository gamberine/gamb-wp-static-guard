<?php
declare(strict_types=1);
/** Testes independentes: migração, limites de caminhos e pós-processamento. */
$site = __DIR__ . '/runtime/site/';
foreach ( array( '', 'wp-content/themes/example/', 'wp-content/uploads/', 'wp-content/plugins/', 'wp-includes/' ) as $part ) { if ( ! is_dir( $site . $part ) ) { mkdir( $site . $part, 0777, true ); } }
file_put_contents( $site . 'wp-content/themes/example/style.css', 'body{color:#123456}' );
define( 'ABSPATH', $site ); define( 'WP_CONTENT_DIR', $site . 'wp-content' ); define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' ); define( 'WPINC', 'wp-includes' ); define( 'AUTH_KEY', 'automated-fixture-not-a-production-secret' ); define( 'GAMB_STATIC_WP_VERSION', '5.4.0' );
$legacy_key = base64_decode( 'c2ltcGx5LXN0YXRpYw==' );
$legacy = array( 'use_minify' => false, 'relative_path' => '0', 'local_dir' => '/dedicated/output', 'ss_single_auto_export' => false, 'ss_single_auto_export_delay' => 0 );
$GLOBALS['fixture_options'] = array( $legacy_key => $legacy );
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['fixture_options'] ) ? $GLOBALS['fixture_options'][$key] : $default; }
function add_option( $key, $value, $deprecated = '', $autoload = null ) { if ( array_key_exists( $key, $GLOBALS['fixture_options'] ) ) { return false; } $GLOBALS['fixture_options'][$key] = $value; return true; }
function update_option( $key, $value ) { $GLOBALS['fixture_options'][$key] = $value; return true; }
function get_bloginfo( $field ) { return 'fixture'; }
function wp_load_alloptions() { return $GLOBALS['fixture_options']; }
function maybe_unserialize( $value ) { return $value; }
function is_admin() { return false; }
function home_url( $path = '' ) { return 'https://example.test/site' . $path; }
// O WordPress fornece estas fun??es em PHP 7.4. A su?te tamb?m roda sem o WordPress.
if (!function_exists('str_contains')) {
    function str_contains(string $text, string $part): bool { return $part === '' || strpos($text, $part) !== false; }
    function str_starts_with(string $text, string $part): bool { return $part === '' || strpos($text, $part) === 0; }
    function str_ends_with(string $text, string $part): bool { return $part === '' || substr($text, -strlen($part)) === $part; }
}
function wp_salt( $scheme = '' ) { return AUTH_KEY; }
function untrailingslashit( $path ) { return rtrim( $path, '/\\' ); }
function trailingslashit( $path ) { return untrailingslashit( $path ) . '/'; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function esc_url( $url ) { return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ); }
function get_stylesheet() { return $GLOBALS['fixture_theme_slug'] ?? 'example'; }
function get_template() { return 'example'; }
function get_stylesheet_directory() { return WP_CONTENT_DIR . '/themes/example'; }
function get_template_directory() { return get_stylesheet_directory(); }
function wp_upload_dir() { return array( 'basedir' => WP_CONTENT_DIR . '/uploads', 'baseurl' => home_url( '/wp-content/uploads' ) ); }
function get_temp_dir() { return trailingslashit( sys_get_temp_dir() ); }
function wp_mkdir_p($path) {
    clearstatcache(true, $path);
    if (is_dir($path) || @mkdir($path, 0777, true)) { return true; }
    clearstatcache(true, $path);
    return is_dir($path);
}
require dirname( __DIR__ ) . '/src/class-gamb-storage.php';
require dirname( __DIR__ ) . '/src/class-gamb-options.php';
require dirname( __DIR__ ) . '/src/class-gamb-tls-trust.php';
require dirname( __DIR__ ) . '/src/class-gamb-origin-transport.php';
require dirname( __DIR__ ) . '/src/class-gamb-publication-destination.php';
require dirname( __DIR__ ) . '/src/class-gamb-admin-insights.php';
require dirname( __DIR__ ) . '/src/class-gamb-guard-suite.php';
require dirname( __DIR__ ) . '/src/class-gamb-frontend-policy.php';
require dirname( __DIR__ ) . '/src/class-gamb-static-engine.php';
require dirname( __DIR__ ) . '/src/class-gamb-backup-service.php';
require dirname( __DIR__ ) . '/src/class-gamb-installation-checks.php';
require dirname( __DIR__ ) . '/src/class-gamb-dom-parser.php';
require dirname( __DIR__ ) . '/src/class-gamb-output-inventory.php';
require dirname( __DIR__ ) . '/src/class-gamb-local-delivery.php';
require dirname( __DIR__ ) . '/src/class-gamb-publication-error.php';
require dirname( __DIR__ ) . '/src/class-gamb-static-sanitizer.php';
require dirname( __DIR__ ) . '/src/class-gamb-static-auditor.php';
require dirname( __DIR__ ) . '/src/class-gamb-static-import.php';
require_once dirname( __DIR__ ) . '/src/class-gamb-publication-view.php';
require_once dirname( __DIR__ ) . '/src/class-gamb-destination-audit.php';
require dirname( __DIR__ ) . '/src/class-gamb-github-updater.php';
function date_i18n( $format, $timestamp = null ) { return date( $format, $timestamp ?? time() ); }
function size_format( $size ) { return $size . ' B'; }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function wp_create_nonce( $action ) { return 'test-nonce'; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
class WP_Error { public $code; public $message; public $data; public function __construct($code='', $message='', $data=array()) { $this->code=$code; $this->message=$message; $this->data=$data; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
$checks = 0;
function expect( $condition, $name ) { global $checks; if ( ! $condition ) { throw new RuntimeException( $name ); } $checks++; }
$options = \GambWPStaticGuard\Options::instance();
expect( $options->get( 'use_minify' ) === false, 'Preservar false.' );
expect( $options->get( 'relative_path' ) === '0', 'Preservar string zero.' );
expect( $options->get( 'auto_export' ) === false, 'Preservar opção automática desativada.' );
expect( $options->get( 'auto_export_delay' ) === 0, 'Preservar zero inteiro.' );
expect( get_option( $legacy_key ) === $legacy, 'Preservar a origem da migração.' );
$options->set( 'version', '4.0.0' )->save(); $before_upgrade = $options->get_all(); $before_upgrade['version'] = \GambWPStaticGuard\Options::VERSION;
$options->synchronize_version();
expect( $options->get_all() === $before_upgrade, 'Atualizar metadado de versão sem reaplicar padrões ou alterar configurações.' );
$options->set( 'guard_clean_body_classes', true );
expect( \GambWPStaticGuard\Frontend_Policy::body_classes( array( 'page', 'page-id-123', 'wp-singular', 'wp-theme-example', 'consumer-home', 'custom-layout' ) ) === array( 'consumer-home', 'custom-layout' ), 'Manter classes do projeto.' );
$reflection = new ReflectionClass( '\GambWPStaticGuard\Gamb_Security_Suite' );
$guard = $reflection->newInstanceWithoutConstructor();
$singleton = $reflection->getProperty( 'instance' ); $singleton->setAccessible( true ); $singleton->setValue( null, $guard );
expect( \GambWPStaticGuard\Gamb_Security_Suite::normalize_rel_path( 'assets/../style.css' ) === 'style.css', 'Normalizar caminho.' );
$token = \GambWPStaticGuard\Gamb_Security_Suite::encrypt_token( 't', 'style.css' );
$decoded = \GambWPStaticGuard\Gamb_Security_Suite::decrypt_token( $token );
expect( $decoded && $decoded['rel'] === 'style.css', 'Resolver recurso válido.' );
expect( \GambWPStaticGuard\Gamb_Security_Suite::decrypt_token( \GambWPStaticGuard\Gamb_Security_Suite::encrypt_token( 't', '../outside.txt' ) ) === null, 'Rejeitar travessia.' );
expect( \GambWPStaticGuard\Gamb_Security_Suite::decrypt_token( substr( $token, 0, -2 ) . 'xx' ) === null, 'Rejeitar token alterado.' );
$html = '<html><body><!-- internal --><style>p{color:red}/*# sourceURL=example */</style><script type="speculationrules">{"url":"/wp-admin/"}</script><img src="https://example.test/site/wp-content/themes/example/style.css"></body></html>';
$clean = \GambWPStaticGuard\Frontend_Policy::postprocess_html( $html );
expect( strpos( $clean, 'sourceURL' ) === false && strpos( $clean, '<!--' ) === false, 'Remover comentários de origem.' );
expect( strpos( $clean, 'speculationrules' ) === false, 'Remover regras especulativas.' );
expect( strpos( $clean, '/wp-content/' ) === false && strpos( $clean, '/v/' ) !== false, 'Tokenizar recursos antes da validação.' );
$blocked = false;
try { \GambWPStaticGuard\Frontend_Policy::postprocess_html( '<a href="/wp-admin/">Administração</a>' ); } catch ( RuntimeException $error ) { $blocked = true; }
expect( $blocked, 'Interromper HTML com referência residual.' );
$engine = ( new ReflectionClass( '\GambWPStaticGuard\Static_Engine' ) )->newInstanceWithoutConstructor();
$options->set( 'destination_url_type', 'relative' )->set( 'relative_path', '/preview' );
$url = $engine->apply_url_replacement_mode( 'https://example.test/site/index.php/news/', 'index.html' );
expect( $url === '/site/preview/news/', 'Converter permalinks para publicação estática.' );
expect( $engine->apply_url_replacement_mode( $url, 'index.html' ) === $url, 'Evitar substituição duplicada.' );
foreach (array('tailwind.config.js','postcss.config.mjs','webpack.config.js','vite.config.js','eslint.config.js') as $build_config) {
    expect(!\GambWPStaticGuard\Gamb_Security_Suite::is_public_asset('assets/'.$build_config),'Bloquear configuracao de build sem uso publico.');
}
expect(\GambWPStaticGuard\Gamb_Security_Suite::is_public_asset('assets/tailwind.min.js'),'Preservar biblioteca frontend publica.');
expect( ! \GambWPStaticGuard\Gamb_Security_Suite::is_public_asset( 'handler.php' ), 'Rejeitar código de servidor.' );
expect( ! \GambWPStaticGuard\Gamb_Security_Suite::is_public_asset( 'database.sql' ), 'Rejeitar dump SQL.' );
expect( ! \GambWPStaticGuard\Gamb_Security_Suite::is_public_asset( 'gamb-static-guard-backups/package.zip' ), 'Rejeitar diretório de backup.' );
expect( ! \GambWPStaticGuard\Gamb_Security_Suite::is_public_asset( '.private/config.json' ), 'Rejeitar arquivos ocultos.' );
expect( ! \GambWPStaticGuard\Gamb_Security_Suite::is_public_asset( 'gamb-backups/package.zip' ), 'Rejeitar cópias administrativas.' );
expect( ! \GambWPStaticGuard\Gamb_Security_Suite::is_public_asset( 'handler.php.jpg' ), 'Rejeitar dupla extensão de servidor.' );
$options->set( 'first_full_export_completed', false );
expect( $engine->resolve_scope( 'theme' ) === 'export' && $engine->resolve_scope( 'update' ) === 'export', 'Exigir primeira conversão completa no servidor.' );
$options->set( 'first_full_export_completed', true );
expect( $engine->resolve_scope( 'theme' ) === 'theme', 'Liberar escopos após publicação completa.' );
$backup_dir = \GambWPStaticGuard\Backup_Service::get_backup_dir();
for ( $i = 1; $i <= 8; $i++ ) { $path = $backup_dir . '/gamb-db-backup-fixture-' . $i . '.sql'; file_put_contents( $path, '-- fixture' ); touch( $path, 1000000000 + $i ); }
file_put_contents( $backup_dir . '/unrelated.txt', 'preserve' );
expect( \GambWPStaticGuard\Backup_Service::enforce_retention() === true, 'Aplicar retenção.' );
$backups = \GambWPStaticGuard\Backup_Service::list_backups();
expect( count( $backups ) === 6 && $backups[0]['filename'] === 'gamb-db-backup-fixture-8.sql' && $backups[5]['filename'] === 'gamb-db-backup-fixture-3.sql', 'Preservar somente as seis cópias mais recentes.' );
expect( is_file( $backup_dir . '/unrelated.txt' ), 'Preservar arquivos não administrados pelo plugin.' );
expect( ! \GambWPStaticGuard\Backup_Service::delete_backup( '../unrelated.txt' ), 'Bloquear exclusão fora do escopo.' );
expect( \GambWPStaticGuard\Gamb_Security_Suite::strip_non_license_comments( '/*! Copyright Example. Licensed under MIT. */body{}/* internal */' ) === '/*! Copyright Example. Licensed under MIT. */body{}', 'Preservar licença e remover comentário interno de CSS.' );
expect( strpos( $guard->sanitize_js_content( '/*! @license Example */function example(){}' ), '@license' ) !== false, 'Preservar aviso legal de JavaScript.' );
expect( \GambWPStaticGuard\Frontend_Policy::body_classes( array( 'error404', 'search', 'search-results', 'search-no-results', 'archive', 'archive-date', 'gaepe-home', 'gaepe-erro', 'custom-layout' ) ) === array( 'gaepe-home', 'gaepe-erro', 'custom-layout' ), 'Remover classes nativas de erro, pesquisa e arquivo, preservando classes próprias.' );
expect( strlen( \GambWPStaticGuard\Frontend_Policy::export_context_token() ) === 64, 'Assinar a identificação do contexto de captura.' );
expect( $engine->capture_response_is_valid( home_url( '/' ), 200, 'front=1;error=0' ), 'Aceitar Home com HTTP 200 e contexto real correto.' );
expect( ! $engine->capture_response_is_valid( home_url( '/' ), 200, 'front=0;error=1' ), 'Recusar soft 404 na Home.' );
expect( ! $engine->capture_response_is_valid( home_url( '/' ), 404, 'front=1;error=0' ), 'Recusar HTTP 404 na Home.' );
expect( ! $engine->capture_response_is_valid( home_url( '/' ), 200, '' ), 'Não publicar a Home sem confirmação do contexto.' );
expect( ! $engine->capture_response_is_valid( home_url( '/news/' ), 200, 'front=0;error=1' ), 'Recusar página normal em contexto de erro.' );
expect( $engine->capture_response_is_valid( home_url( '/missing/' ), 404, 'front=0;error=1', true ), 'Aceitar erro 404 esperado.' );
expect( ! $engine->capture_response_is_valid( home_url( '/missing/' ), 200, 'front=0;error=1', true ), 'Exigir HTTP 404 real no documento de erro.' );
expect( $engine->capture_response_is_valid( home_url( '/manual.html' ), 200, '' ), 'Preservar captura de HTML local fora do roteamento WordPress.' );
if ( ! function_exists( 'wp_remote_get' ) ) {
    function wp_remote_get($url, $args) {
        return isset($GLOBALS['fixture_http']) ? ($GLOBALS['fixture_http'])($url, $args) : array($url, $args);
    }
}
expect(\GambWPStaticGuard\Options::get_default_options()['generate_404'] === false, 'Instalações novas deixam o modelo 404 desmarcado por padrão.');
$probe_fixture = $GLOBALS['fixture_options'];
$probe_original_options = $options->get_all();
try {
    $GLOBALS['fixture_options'] = array();
    expect(\GambWPStaticGuard\Options::reinstance()->get('generate_404') === false, 'Primeira inicialização não exige o 404 personalizado.');
    $GLOBALS['fixture_options'][\GambWPStaticGuard\Options::OPTION_KEY] = array('generate_404' => true);
    expect(\GambWPStaticGuard\Options::reinstance()->get('generate_404') === true, 'Uma instalação que marcou o modelo 404 mantém a escolha.');
    $GLOBALS['fixture_options'][\GambWPStaticGuard\Options::OPTION_KEY] = array('generate_404' => false);
    expect(\GambWPStaticGuard\Options::reinstance()->get('generate_404') === false, 'Uma instalação que desmarcou o modelo 404 mantém a escolha.');
} finally {
    $GLOBALS['fixture_options'] = $probe_fixture;
    $options = \GambWPStaticGuard\Options::reinstance();
    foreach ($probe_original_options as $key => $value) { $options->set($key, $value); }
}
$saved_generate_404 = $options->get('generate_404');
$options->set('generate_404', false);
expect(array_keys(\GambWPStaticGuard\Frontend_Policy::capture_probe_urls()) === array('home'), 'Sem modelo 404 na entrega, não exigir a captura do erro da origem.');
$options->set('generate_404', true);
expect(array_keys(\GambWPStaticGuard\Frontend_Policy::capture_probe_urls()) === array('home','error'), 'Capturar o erro da origem quando o modelo 404 está habilitado.');
$options->set('generate_404', $saved_generate_404);
$probe = home_url( '/missing/' );
[$capture_url, $request_args] = \GambWPStaticGuard\Frontend_Policy::request_error_capture($probe, array('timeout'=>15));
[$capture_url2] = \GambWPStaticGuard\Frontend_Policy::request_error_capture($probe);
expect(str_starts_with($capture_url, $probe.'?gamb_404_probe=') && $capture_url !== $capture_url2, 'Sondar a rota real com uma chave de cache diferente por captura.');
expect($request_args['redirection'] === 0 && $request_args['timeout'] === 15 && str_contains($request_args['headers']['Cache-Control'], 'no-cache') && isset($request_args['headers']['X-Gamb-Static-Export']), 'A sonda assinada não segue redirecionamentos e pede resposta sem cache.');
expect(str_contains(\GambWPStaticGuard\Installation_Checks::error_capture_detail(200, 'front=0;error=1'), 'reconheceu'), 'Distinguir WordPress reconhecendo erro com código incorreto.');
expect(str_contains(\GambWPStaticGuard\Installation_Checks::error_capture_detail(404, ''), 'sem confirmação'), 'Distinguir erro HTTP real sem confirmação do WordPress.');
expect(str_contains(\GambWPStaticGuard\Installation_Checks::error_capture_detail(302, ''), 'redirecionou'), 'Distinguir rota de erro que redireciona.');
expect( \GambWPStaticGuard\Installation_Checks::should_use_fallback( true, false, false, '/theme/index.php', '/theme/index.php' ), 'Disponibilizar erro de apoio somente no fallback clássico.' );
expect( ! \GambWPStaticGuard\Installation_Checks::should_use_fallback( false, false, false, '/theme/index.php', '/theme/index.php' ), 'Preservar página normal.' );
expect( ! \GambWPStaticGuard\Installation_Checks::should_use_fallback( true, true, false, '/theme/index.php', '/theme/index.php' ), 'Preservar modelo de erro do tema.' );
expect( ! \GambWPStaticGuard\Installation_Checks::should_use_fallback( true, false, true, '/theme/index.php', '/theme/index.php' ), 'Preservar modelos de blocos.' );
expect( ! \GambWPStaticGuard\Installation_Checks::should_use_fallback( true, false, false, '/another-plugin/error.php', '/theme/index.php' ), 'Preservar modelo de outra extensão.' );
expect( ! \GambWPStaticGuard\Installation_Checks::should_use_fallback( true, false, false, '', '' ), 'Não selecionar fallback sem modelo válido.' );
expect( \GambWPStaticGuard\Installation_Checks::external_url( 'https://cdn.example.test/file.css' ), 'Identificar dependência externa.' );
expect( \GambWPStaticGuard\Installation_Checks::external_url( '//cdn.example.test/file.css' ), 'Identificar dependência com protocolo relativo.' );
expect( ! \GambWPStaticGuard\Installation_Checks::external_url( 'https://example.test/site/file.css' ), 'Preservar recursos da origem.' );
expect( \GambWPStaticGuard\Installation_Checks::external_url( 'https://example.test:9443/file.css' ), 'Distinguir recurso de outra porta.' );
expect( ! \GambWPStaticGuard\Installation_Checks::external_url( 'data:image/png;base64,AAAA' ), 'Não classificar dados incorporados como CDN.' );
expect( ! \GambWPStaticGuard\Installation_Checks::external_url( '/local/file.css' ), 'Não classificar caminho local como CDN.' );
expect( \GambWPStaticGuard\Installation_Checks::public_reference( 'https://user:secret@cdn.test/a.css?token=private#fragment' ) === 'https://cdn.test/a.css?[parâmetros omitidos]', 'Não persistir credenciais, parâmetros ou fragmentos do recurso.' );
expect( \GambWPStaticGuard\Options::get_default_options()['guard_clean_body_classes'] === false && \GambWPStaticGuard\Options::get_default_options()['guard_remove_block_styles'] === false, 'Não presumir dependências de CSS e classes do tema.' );
expect( \GambWPStaticGuard\Options::get_default_options()['fallback_404'] && \GambWPStaticGuard\Options::get_default_options()['ensure_home_canonical'] && \GambWPStaticGuard\Options::get_default_options()['refresh_local_integrity'], 'Disponibilizar integrações portáteis nas novas instalações.' );
if ( getenv( 'GAMB_WP_HTML_API' ) ) { require __DIR__ . '/html-api.php'; }
require __DIR__ . '/security.php';
require __DIR__ . '/workflow.php';
require __DIR__ . '/export-policy.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/insights.php';
require __DIR__ . '/destination-audit.php';
require __DIR__ . '/publication-view.php';
require __DIR__ . '/origin-access.php';
require __DIR__ . '/admin-controls.php';
require __DIR__ . '/diagnostics-recovery.php';
require __DIR__ . '/local-delivery.php';
expect(\GambWPStaticGuard\Options::get_default_options()['delivery_method'] === 'local', 'Entrega local por padrão.');
$destination = wp_normalize_path(__DIR__ . '/runtime/gamb-create-' . bin2hex(random_bytes(5)));
$inspected = \GambWPStaticGuard\Publication_Destination::inspect($destination);
expect(!is_wp_error($inspected) && !$inspected['exists'] && !file_exists($destination), 'Verificar destino sem criar.');
$created = \GambWPStaticGuard\Publication_Destination::inspect($destination, true);
expect(!is_wp_error($created) && $created['created'] && is_dir($destination), 'Criar destino válido com ação explícita.');
rmdir($destination);

function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function wp_mail($to, $subject, $body) {
    $GLOBALS['fixture_sent_mail'][] = array($to, $subject, $body);
    return $GLOBALS['fixture_mail_result'];
}
$mail_options = \GambWPStaticGuard\Options::instance();
$mail_options->set('webhook_url', '')->set('publication_email_enabled', false)->set('publication_email', '');
$GLOBALS['fixture_options']['admin_email'] = 'admin@example.test';
$GLOBALS['fixture_sent_mail'] = array();
$GLOBALS['fixture_mail_result'] = true;
$engine = new ReflectionClass(\GambWPStaticGuard\Static_Engine::class);
$notify = $engine->getMethod('notify_publication');
$notify->setAccessible(true);
$instance = $engine->newInstanceWithoutConstructor();
$notify->invoke($instance, 'export', 12);
expect($GLOBALS['fixture_sent_mail'] === array(), 'E-mail depende de adesão.');
$mail_options->set('publication_email_enabled', true);
$notify->invoke($instance, 'export', 12);
expect($GLOBALS['fixture_sent_mail'][0][0] === 'admin@example.test', 'Usar e-mail padrão do administrador.');
$mail_options->set('publication_email', 'editor@example.test');
$GLOBALS['fixture_mail_result'] = false;
$notify->invoke($instance, 'export', 12);
expect($GLOBALS['fixture_sent_mail'][1][0] === 'editor@example.test', 'Respeitar endereço de notificação personalizado.');
expect(str_contains($mail_options->get('archive_status_messages')[0]['message'], 'não conseguiu enviar'), 'Registrar falha de envio.');
require __DIR__ . '/storage.php';
require __DIR__ . '/static-import.php';
require __DIR__ . '/autonomous.php';
require __DIR__ . '/hsts.php';
require __DIR__ . '/tls-origin-transport.php';
require __DIR__ . '/html-audit-strict.php';
require __DIR__ . '/coming-soon.php';
require __DIR__ . '/optional-guard.php';
echo $checks . " verificações independentes concluídas.\n";
