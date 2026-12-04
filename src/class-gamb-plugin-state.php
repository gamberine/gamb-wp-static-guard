<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

final class Plugin_State {
    public const OPTION = 'gamb_static_guard_paused';
    public static function paused(): bool {
        if (function_exists('wp_cache_delete')) { wp_cache_delete(self::OPTION, 'options'); wp_cache_delete('notoptions', 'options'); }
        $value = get_option(self::OPTION, false);
        return $value === true || $value === '1';
    }
    public static function status(): array {
        $paused = self::paused();
        $options = Options::instance()->get_all();
        $canPause = !$paused && !empty($options['first_full_export_completed']) && Publication_View::local_delivery_error($options) === null;
        return array('paused'=>$paused, 'can_toggle'=>$paused || $canPause, 'message'=>$paused
            ? 'Plugin pausado. O WordPress original poderá ficar público; conversão, automação e proteções do Static Guard ficam suspensas. O painel permanece disponível para reativar.'
            : ($canPause ? 'Plugin ativo. Configurações e arquivos publicados são preservados durante a pausa.'
                : 'Plugin ativo. A pausa fica disponível após a primeira publicação completa e válida no destino local atual.'));
    }
    public static function toggle($request) {
        if (!current_user_can('manage_options') || !current_user_can('activate_plugins') || !wp_verify_nonce((string)$request->get_header('X-WP-Nonce'), 'wp_rest')) {
            return new \WP_Error('forbidden', 'A alteração exige permissão para ativar plugins e uma sessão válida.', array('status'=>403));
        }
        $paused = $request->get_param('paused');
        if (!is_bool($paused) || $request->get_param('confirmed') !== true) {
            return new \WP_Error('confirmation_required', 'Confirme o estado do plugin.', array('status'=>400));
        }
        $state = self::status();
        if ($paused === $state['paused']) { return rest_ensure_response($state); }
        if (!$state['can_toggle']) {
            return new \WP_Error('publication_required','Conclua uma publicação completa e válida no destino local atual antes de pausar o plugin.',array('status'=>409));
        }
        if (!Gamb_Security_Suite::maybe_install_mu_plugin()) { return new \WP_Error('pause_unavailable','Não foi possível preparar o controle da proteção da origem. Confira as permissões da pasta de mu-plugins.',array('status'=>503)); }
        update_option(self::OPTION, $paused, false);
        if ($paused) { update_option(Original_Access::OPTION, array('enabled'=>false,'expires_at'=>0), false); }
        Gamb_Security_Suite::purge_page_caches();
        return rest_ensure_response(self::status());
    }
    public static function notice(): void {
        if (current_user_can('manage_options') && self::paused()) {
            echo '<div class="notice notice-warning"><p><strong>Gamb WP Static Guard pausado.</strong> O WordPress original poderá ficar público. Reative o plugin em <a href="'.esc_url(admin_url('admin.php?page=gamb-wp-static-guard')).'">Destino e endereços</a>.</p></div>';
        }
    }
}
