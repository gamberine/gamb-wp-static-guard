<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Stable bottom group: only namespaced Gamb menu slugs are moved. */
final class Ecosystem_Menu {
    public const SEPARATOR='separator-gamb-ecosystem';
    public static function register(): void {
        add_action('admin_menu',array(__CLASS__,'separator'),PHP_INT_MAX);
        add_filter('custom_menu_order','__return_true',PHP_INT_MAX);
        add_filter('menu_order',array(__CLASS__,'reorder'),PHP_INT_MAX);
    }
    public static function is_gamb(string $slug): bool {
        return preg_match('~^gamb[-_][a-z0-9_-]+(?:\.php)?$~iD',$slug)===1;
    }
    public static function separator(): void {
        global $menu;
        foreach((array)$menu as$item)if(($item[2]??'')===self::SEPARATOR)return;
        foreach((array)$menu as$item){
            if(self::is_gamb((string)($item[2]??''))&&current_user_can((string)($item[1]??'manage_options'))){
                $menu[]=array('','read',self::SEPARATOR,'','wp-menu-separator gamb-ecosystem-separator');
                return;
            }
        }
    }
    public static function reorder(array $order): array {
        global $menu;
        // Other plugins may return only a subset; keep every available item in order.
        foreach((array)$menu as$item)if(isset($item[2])&&!in_array($item[2],$order,true))$order[]=$item[2];
        $others=array();$group=array();$separator=false;
        foreach($order as$slug){
            if($slug===self::SEPARATOR){$separator=true;continue;}
            if(self::is_gamb((string)$slug))$group[]=$slug;else $others[]=$slug;
        }
        if(!$group)return $others;
        natcasesort($group);$group=array_values($group);
        if($separator){
            $tail=array();while($others&&preg_match('/^separator/i',(string)end($others)))$tail[]=array_pop($others);
            return array_merge($others,array(self::SEPARATOR),$group,array_reverse($tail));
        }
        return array_merge($others,$group);
    }
}
