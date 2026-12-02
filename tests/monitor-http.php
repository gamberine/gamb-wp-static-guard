<?php
/** Fixture isolada para exercitar respostas reais pelo servidor embutido do PHP. */
namespace GambWPStaticGuard {
    class Options {
        public static function instance() { return new self(); }
        public function get($key,$default=null) {
            $values=array('version_monitor_enabled'=>($_GET['case']??'')!=='disabled','version_monitor_allowed_ips'=>array(($_GET['case']??'')==='denied'?'192.168.18.11':'127.0.0.1'),'version_monitor_trusted_proxies'=>array());
            return $values[$key]??$default;
        }
    }
}
namespace {
    define('ABSPATH',__DIR__);
    class WP_Error {
        private $code; private $message; private $data;
        public function __construct($code,$message,$data) { $this->code=$code;$this->message=$message;$this->data=$data; }
        public function get_error_code() { return $this->code; }
        public function get_error_message() { return $this->message; }
        public function get_error_data() { return $this->data; }
    }
    function home_url($path) { return 'http://127.0.0.1/site'.$path; }
    function get_bloginfo($key) { return 'fixture-version'; }
    function nocache_headers() { header('Cache-Control: no-cache'); }
    function status_header($status) { http_response_code($status); }
    function wp_send_json($data,$status) { http_response_code($status);header('Content-Type: application/json; charset=UTF-8');echo json_encode($data);exit; }
    require dirname(__DIR__).'/src/class-gamb-version-monitor.php';
    \GambWPStaticGuard\Version_Monitor::serve();
    http_response_code(404);
}
