<?php
declare(strict_types=1);
define('ABSPATH',__DIR__.'/');
function wp_normalize_path($path){return str_replace('\\','/',$path);}
function status_header($status){http_response_code($status);}
function add_action($name,$callback,$priority=10){$GLOBALS['error_callback']=$callback;}
function locate_template($names){return strpos($_SERVER['REQUEST_URI'],'fallback')!==false?'':__DIR__.'/error-template.php';}
function get_404_template(){return '';}
function get_page_template(){return __DIR__.'/page-template.php';}
function get_index_template(){return __DIR__.'/page-template.php';}
require dirname(__DIR__,2).'/src/class-gamb-dom-parser.php';
require dirname(__DIR__,2).'/src/class-gamb-publication-error.php';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$status=$path==='/forbidden'?403:($path==='/missing'?404:503);
GambWPStaticGuard\Publication_Error::schedule($status,'Aguardando primeira publicação. Mensagem <literal>.');
call_user_func($GLOBALS['error_callback']);
