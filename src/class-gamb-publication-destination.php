<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Uma única validação para o formulário, criação explícita e entrega da exportação. */
final class Publication_Destination {
    public const REVIEW_OPTION = 'gamb_static_guard_destination_review';
    public const VALID_SETTINGS_OPTION = 'gamb_static_guard_valid_publication_settings';
    private const SETTINGS_FIELDS = array(
        'delivery_method', 'local_dir', 'destination_url_type', 'destination_scheme', 'destination_host',
        'relative_path', 'destination_environment', 'post_types', 'generate_404', 'custom_404_page',
        'fallback_404', 'require_local_dependencies', 'include_archives', 'include_pagination',
        'include_sitemap', 'smart_crawl', 'crawlers', 'use_search', 'use_minify', 'minify_html',
        'minify_css', 'minify_js',
    );
    public static function review_required(): bool {
        return get_option(self::REVIEW_OPTION, '') !== Publication_Status::destination();
    }
    public static function confirm_review(): void {
        update_option(self::REVIEW_OPTION, Publication_Status::destination(), false);
    }
    public static function reviewed_destination_error() {
        $settings = Options::instance()->get_all();
        try { Static_Engine::resolve_public_base($settings); }
        catch (\RuntimeException $error) { return new \WP_Error('invalid_public_destination', $error->getMessage()); }
        if ($settings['delivery_method'] === 'zip') { return null; }
        $path = self::validate($settings['local_dir']);
        if (is_wp_error($path)) { return $path; }
        if (Publication_View::delivery_conflict($settings, $path)) {
            return new \WP_Error('invalid_local', 'Use outra pasta para preservar a publicação ativa da URL principal.');
        }
        return null;
    }
    public static function remember_configuration(): void {
        $settings = array_intersect_key(Options::instance()->get_all(), array_flip(self::SETTINGS_FIELDS));
        $origin = Origin_Context::canonical();
        $custom = (bool) get_option(Admin_Controller::URL_MODE_OPTION, Static_Engine::resolve_public_base($settings) !== $origin);
        update_option(self::VALID_SETTINGS_OPTION, array('settings'=>$settings, 'custom'=>$custom), false);
    }
    public static function remember_existing_configuration(): void {
        if (self::last_valid_configuration()) { return; }
        $record = get_option(Publication_Status::OPTION, array());
        $settings = Options::instance()->get_all();
        if (($record['destination'] ?? '') === Publication_Status::destination() &&
            Publication_View::local_delivery_error($settings) === null) {
            self::remember_configuration();
        }
    }
    public static function last_valid_configuration(): array {
        $record = get_option(self::VALID_SETTINGS_OPTION, array());
        if (!is_array($record['settings'] ?? null)) { return array(); }
        return array('settings'=>array_intersect_key($record['settings'], array_flip(self::SETTINGS_FIELDS)), 'custom'=>!empty($record['custom']));
    }
    public static function inspect($value, bool $create = false, bool $audit_read_only = false) {
        if($audit_read_only&&$create){return new \WP_Error('readonly_destination','A inspeção de auditoria não cria pastas.');}
        if (!is_string($value)) { return new \WP_Error('invalid_local','Informe um caminho absoluto.'); }
        $path=wp_normalize_path(trim($value));
        if (preg_match('~:~',preg_replace('~^[A-Za-z]:~','',$path)) || preg_match('~(?:^|/)(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|/|$)~i',$path)) { return new \WP_Error('invalid_local','O caminho contém um nome reservado ou um fluxo alternativo de arquivo.'); }
        if (''===$path || preg_match('~[\x00-\x1f<>"|?*]|(?:^|/)\.{1,2}(?:/|$)|[. ](?:/|$)~',$path) || str_starts_with($path,'//') || !preg_match('~^(?:[A-Za-z]:/|/)~',$path)) { return new \WP_Error('invalid_local','Use um caminho absoluto, sem atalhos, segmentos de navegação, links de rede ou caracteres de controle.'); }
        $path=rtrim($path,'/');
        if ($path === '' || preg_match('~^[A-Za-z]:$~D', $path)) { return new \WP_Error('unsafe_local','A raiz do disco é protegida.'); }
        $ancestor=$path; $missing=array();
        while (!file_exists($ancestor) && !is_link($ancestor)) {
            $parent=wp_normalize_path(dirname($ancestor)); if ($parent===$ancestor || '.'===$parent) { return new \WP_Error('invalid_local','O caminho não possui uma pasta existente acessível.'); }
            array_unshift($missing,basename($ancestor)); $ancestor=$parent;
        }
        $real=realpath($ancestor);
        if (!$real || !is_dir($real)) { return new \WP_Error('invalid_local','Existe um arquivo ou uma pasta inacessível no caminho informado.'); }
        if (strtolower(rtrim(wp_normalize_path($real),'/'))!==strtolower(rtrim(wp_normalize_path($ancestor),'/'))) { return new \WP_Error('unsafe_local','Selecione a pasta real, sem links simbólicos ou junções.'); }
        for ($part=$ancestor; ; $part=dirname($part)) { if (is_link($part)) { return new \WP_Error('unsafe_local','Links simbólicos não são aceitos para publicação.'); } if (dirname($part)===$part) { break; } }
        $resolved=rtrim(wp_normalize_path($real),'/').($missing?'/'.implode('/',$missing):'');
        $target=strtolower(trailingslashit($resolved)); $wp=strtolower(trailingslashit(wp_normalize_path(realpath(ABSPATH) ?: ABSPATH)));
        if (str_starts_with($wp,$target) || preg_match('~^(?:[A-Za-z]:)?/$~',$target)) { return new \WP_Error('unsafe_local','A raiz do WordPress, suas pastas ancestrais e a raiz do disco são protegidas.'); }
        foreach (array(WP_CONTENT_DIR,ABSPATH.'wp-admin',ABSPATH.(defined('WPINC')?WPINC:'wp-includes')) as $protected) {
            if (str_starts_with($target,strtolower(trailingslashit(wp_normalize_path($protected))))) { return new \WP_Error('unsafe_local','A publicação deve ficar fora das pastas internas do WordPress.'); }
        }
        if (class_exists(Storage::class) && Storage::configured()) {
            try {
                if (Storage::conflicts_with_delivery($resolved)) { return new \WP_Error('unsafe_local', 'O destino público precisa ficar separado do armazenamento privado.'); }
            } catch (\RuntimeException $error) {
                // The export checks storage independently. An existing delivery stays available.
            }
        }
        if(!$audit_read_only){foreach (array('wp-config.php','wp-load.php','.git','.env') as $marker) { if (file_exists($resolved.'/'.$marker)) { return new \WP_Error('unsafe_local','Esta pasta contém uma aplicação. Selecione uma pasta exclusiva para o site estático.'); } }}
        $exists=!$missing; $writable=is_writable($real);
        if ($create && !$exists) {
            if (realpath($ancestor)!==$real || !wp_mkdir_p($resolved)) { return new \WP_Error('local_create_failed','Não foi possível criar a pasta. Confira as permissões do servidor.'); }
            clearstatcache(); $checked=self::inspect($resolved);
            if (is_wp_error($checked)) { return $checked; }
            if (!$checked['exists'] || !self::can_write($checked)) {
                return new \WP_Error('local_create_failed','A pasta criada não pôde ser validada para gravação.');
            }
            $checked['writable']=true;
            $checked['created']=true; $checked['message']='Pasta criada e validada. Salve as configurações para usá-la.'; return $checked;
        }
        return array('path'=>$resolved,'exists'=>$exists,'writable'=>$writable,'can_create'=>!$exists && $writable,'created'=>false,'message'=>$exists?($writable?'Pasta existente, gravável e fora das áreas protegidas.':'Pasta existente, sem permissão de gravação.'):($writable?'Pasta inexistente. Ela pode ser criada pelo botão Criar pasta.':'A pasta não existe e o diretório superior não é gravável.'));
    }
    /** O PHP no Windows pode negar a sondagem de ACL mesmo quando a escrita é permitida. */
    private static function can_write(array $directory): bool {
        if ($directory['writable']) { return true; }
        if (DIRECTORY_SEPARATOR !== '\\') { return false; }
        $path = trailingslashit($directory['path']) . '.gamb-write-' . bin2hex(random_bytes(12)) . '.tmp';
        $handle = @fopen($path, 'xb');
        if ($handle === false) { return false; }
        fclose($handle);
        return @unlink($path);
    }

    public static function validate($path, bool $audit_read_only = false) {
        $result=self::inspect($path,false,$audit_read_only);
        if (is_wp_error($result)) { return $result; }
        return $result['exists'] && ($audit_read_only || self::can_write($result)) ? $result['path'] : new \WP_Error('invalid_local',$result['message']);
    }
}
