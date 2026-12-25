<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

final class Operation_Cancelled extends \RuntimeException {}

/** Estado restrito e persistente; percentuais representam etapas e unidades concluídas. */
class Operation_Progress {
    const OPTION = 'gamb_static_guard_operation';
    const HISTORY = 'gamb_static_guard_operation_history';
    const CONTROL_OPTION = 'gamb_static_guard_operation_control';
    private static $current = null;
    private static $last_write = 0.0;
    private static $last_control_read = 0.0;
    private const QUEUE_TIMEOUT = 20;
    private const PAUSE_TIMEOUT = 300;
    private const LIVE = array('queued', 'running', 'paused');
    private const CANCELLABLE = array('settings', 'diagnostics', 'export', 'single');
    const LABELS = array('validate'=>'Validação sequencial', 'static-import'=>'Importação de pacote estático', 'export'=>'Publicação estática', 'single'=>'Publicação do conteúdo', 'settings'=>'Aplicação das configurações', 'diagnostics'=>'Diagnóstico da instalação', 'updates'=>'Consulta de atualizações', 'audit'=>'Auditoria HTML WordPress', 'publication-audit'=>'Auditoria HTML estático', 'destination-audit'=>'Auditoria defensiva', 'audit-connectors'=>'Conectores de auditoria', 'destination'=>'Verificação do destino', 'backup'=>'Cópia de segurança', 'backup-delete'=>'Exclusão da cópia de segurança');

    private static function lock() {
        $handle = @fopen(get_temp_dir() . 'gamb-operation-' . md5(ABSPATH) . '.lock', 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) { if ($handle) { fclose($handle); } return false; }
        return $handle;
    }
    private static function busy() { return new \WP_Error('operation_busy', 'Há uma operação em andamento. Aguarde sua conclusão.', array('status'=>409)); }
    private static function fresh_option(string $key): array {
        // Long-running workers must see commands written by another HTTP request.
        if (function_exists('wp_cache_delete')) { wp_cache_delete($key, 'options'); wp_cache_delete('notoptions', 'options'); }
        $value=get_option($key,array()); return is_array($value) ? $value : array();
    }
    private static function read(): array { return self::fresh_option(self::OPTION); }
    private static function live(array $state): bool {
        return in_array($state['status'] ?? '', self::LIVE, true);
    }
    private static function owned(array $state): bool {
        return in_array((int)($state['owner'] ?? -1), array(0, get_current_user_id()), true);
    }
    private static function cancellable(array $state): bool {
        return !empty($state['cancellable']) && self::live($state) && self::owned($state);
    }
    private static function queued(array $state): bool {
        return ($state['status'] ?? '') === 'queued' && time() - (int)($state['updated'] ?? 0) < self::QUEUE_TIMEOUT;
    }
    private static function interrupted(array $state): array {
        if (!self::live($state) || self::queued($state)) { return $state; }
        return self::record($state, 'error', 'Processamento interrompido. Corrija as configurações ou inicie uma nova tentativa.');
    }
    private static function control_lock() {
        $handle = @fopen(get_temp_dir() . 'gamb-control-' . md5(ABSPATH) . '.lock', 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle) { fclose($handle); }
            return false;
        }
        return $handle;
    }
    public static function control($request) {
        if (!current_user_can('manage_options')) { return new \WP_Error('forbidden','Acesso não autorizado.',array('status'=>403)); }
        $action=(string)$request->get_param('action'); $id=(string)$request->get_param('id');
        if (!in_array($action, array('pause', 'resume', 'cancel', 'clear'), true) || $id === '') {
            return new \WP_Error('invalid_control', 'Informe a operação e o comando de recuperação.', array('status'=>400));
        }
        $lock = self::control_lock();
        if (!$lock) { return self::busy(); }
        try {
            $state = self::read();
            if (($state['id'] ?? '') !== $id || ($action !== 'clear' && !self::owned($state))) {
                return new \WP_Error('operation_not_controllable', 'O comando exige a operação atual da sua sessão.', array('status'=>409));
            }
            $worker = self::lock();
            if ($worker) {
                try {
                    $state = self::interrupted(self::read());
                    if (($state['id'] ?? '') !== $id) { return self::busy(); }
                    if ($action === 'clear' && !self::live($state)) {
                        if (class_exists(Local_Delivery::class) && !Local_Delivery::recover()) {
                            return new \WP_Error('delivery_recovery_pending', 'Confira as permissões do destino para recuperar a entrega anterior.', array('status'=>409));
                        }
                        delete_option(self::OPTION);
                        return array('status'=>'idle');
                    }
                    if ($action === 'cancel' && self::queued($state)) {
                        return self::public_state(self::record($state, 'cancelled', 'Solicitação cancelada antes do início.'));
                    }
                    if (self::queued($state) && self::cancellable($state) && in_array($state['kind'], array('export', 'single'), true) &&
                        in_array($action, array('pause', 'resume'), true)) {
                        update_option(self::CONTROL_OPTION, array('id'=>$id, 'action'=>$action), false);
                        return self::public_state($state);
                    }
                } finally { flock($worker, LOCK_UN); fclose($worker); }
                return new \WP_Error('operation_not_controllable', 'A operação já foi encerrada ou ainda não iniciou.', array('status'=>409));
            }
            if (!self::cancellable($state) || $action === 'clear' ||
                ($action !== 'cancel' && !in_array($state['kind'], array('export', 'single'), true))) {
                return new \WP_Error('operation_not_controllable', 'O comando está indisponível nesta etapa da operação.', array('status'=>409));
            }
            $pending = self::fresh_option(self::CONTROL_OPTION);
            if (($pending['id'] ?? '') === $id && ($pending['action'] ?? '') === 'cancel') {
                return self::public_state($state);
            }
            update_option(self::CONTROL_OPTION,array('id'=>$id,'action'=>$action),false);
            return self::public_state($state);
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }

    /** Cooperative pause: retain the worker and its locks at a safe unit boundary. */
    public static function checkpoint(bool $force = false): void {
        if (empty(self::$current['cancellable']) || (!$force && microtime(true)-self::$last_control_read<0.2)) { return; }
        self::$last_control_read=microtime(true); $control=self::fresh_option(self::CONTROL_OPTION);
        if (($control['id'] ?? '') !== self::$current['id']) { return; }
        if (($control['action'] ?? '') === 'cancel') {
            throw new Operation_Cancelled('Processamento cancelado. Você pode tentar novamente.');
        }
        if (($control['action'] ?? '') !== 'pause' || !in_array(self::$current['kind'], array('export', 'single'), true)) { return; }
        $message=self::$current['message'];
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        $deadline = time() + self::PAUSE_TIMEOUT;
        self::$current['status']='paused'; self::$current['message']='Publicação pausada. Retome em até cinco minutos ou a execução será cancelada.';
        do {
            self::$current['updated']=time(); update_option(self::OPTION,self::$current,false);
            usleep(250000); $control=self::fresh_option(self::CONTROL_OPTION);
            if (($control['id'] ?? '') === self::$current['id'] && ($control['action'] ?? '') === 'cancel') {
                throw new Operation_Cancelled('Publicação cancelada. Você pode tentar novamente.');
            }
            if (time() >= $deadline) {
                throw new Operation_Cancelled('O tempo de pausa terminou. Inicie uma nova publicação quando estiver pronto.');
            }
        } while (($control['id'] ?? '')===self::$current['id'] && ($control['action'] ?? '')==='pause');
        self::$current['status']='running'; self::$current['message']=$message; self::$current['updated']=time();
        update_option(self::OPTION,self::$current,false); self::$last_control_read=0.0;
    }
    /** Finish cooperative cancellation before persisting settings or delivering the audited files. */
    public static function begin_commit(): void {
        if (empty(self::$current['cancellable'])) { return; }
        while (true) {
            self::checkpoint(true);
            $lock = self::control_lock();
            if (!$lock) { throw new \RuntimeException('Não foi possível reservar a etapa de gravação.'); }
            try {
                $command = self::fresh_option(self::CONTROL_OPTION);
                if (($command['id'] ?? '') === self::$current['id'] && in_array($command['action'] ?? '', array('cancel', 'pause'), true)) {
                    continue;
                }
                self::$current['cancellable'] = false;
                self::$current['updated'] = time();
                update_option(self::OPTION, self::$current, false);
                return;
            } finally { flock($lock, LOCK_UN); fclose($lock); }
        }
    }
    private static function build(string $kind): array {
        return array('id'=>wp_generate_uuid4(), 'kind'=>$kind, 'owner'=>get_current_user_id(), 'status'=>'queued', 'percent'=>0, 'label'=>self::LABELS[$kind], 'message'=>'Aguardando início da execução.', 'phase'=>0, 'phases'=>0, 'done'=>0, 'total'=>0, 'started'=>time(), 'updated'=>time(), 'cancellable'=>in_array($kind, self::CANCELLABLE, true));
    }
    public static function create(string $kind) {
        if (!isset(self::LABELS[$kind])) { return new \WP_Error('invalid_operation', 'Operação inválida.', array('status'=>400)); }
        $lock = self::lock(); if (!$lock) { return self::busy(); }
        try {
            if (self::queued(self::interrupted(self::read()))) { return self::busy(); }
            $state = self::build($kind); update_option(self::OPTION, $state, false);
            return self::public_state($state);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
    public static function snapshot(string $id = '') {
        $state = self::read();
        if ($id !== '' && ($state['id'] ?? '') !== $id) {
            $history=get_option(self::HISTORY,array());
            if (isset($history[$id])) { $previous=$history[$id]; unset($previous['owner']); return $previous; }
            return new \WP_Error('operation_not_found', 'O registro desta operação não está mais disponível.', array('status'=>410));
        }
        if (self::live($state) && !self::queued($state)) {
            $lock = self::lock();
            if ($lock) {
                try {
                    $state = self::interrupted(self::read());
                } finally { flock($lock, LOCK_UN); fclose($lock); }
            }
        }
        return self::public_state($state);
    }
    private static function public_state(array $state): array {
        if (!$state) { return array('status'=>'idle'); }
        $state['cancellable'] = self::cancellable($state);
        $state['controllable'] = $state['cancellable'] && in_array($state['kind'] ?? '', array('export', 'single'), true);
        $state['clearable'] = !self::live($state);
        $control=self::fresh_option(self::CONTROL_OPTION);
        if ($state['cancellable'] && ($control['id'] ?? '')===($state['id'] ?? '')) {
            if (($control['action'] ?? '')==='cancel') { $state['status']='cancelling'; $state['message']='Cancelando no próximo ponto seguro…'; }
            elseif (($control['action'] ?? '')==='pause' && ($state['status'] ?? '')!=='paused') { $state['status']='pausing'; $state['message']='Parando a sincronização no próximo ponto seguro…'; }
            elseif (($control['action'] ?? '')==='resume' && ($state['status'] ?? '')==='paused') { $state['status']='resuming'; $state['message']='Retomando a sincronização…'; }
        }
        unset($state['owner']); return $state;
    }
    public static function active(): bool { return self::$current !== null; }
    public static function phase(string $kind, int $phase, int $phases, int $done, int $total, string $message): void {
        if (!self::$current || !(self::$current['kind'] === $kind || ($kind === 'export' && self::$current['kind'] === 'single'))) { return; }
        self::checkpoint();
        $phase=max(1,min($phases,$phase)); $total=max(1,$total); $done=max(0,min($total,$done));
        $percent=min(99,(int)floor(100 * (($phase-1) + $done/$total) / max(1,$phases)));
        $changed = self::$current['percent'] !== $percent || self::$current['message'] !== $message;
        self::$current = array_merge(self::$current, array('status'=>'running','percent'=>$percent,'phase'=>$phase,'phases'=>$phases,'done'=>$done,'total'=>$total,'message'=>$message,'updated'=>time()));
        if ($changed || microtime(true)-self::$last_write >= 1) { update_option(self::OPTION,self::$current,false); self::$last_write=microtime(true); }
    }
    private static function record(array $state, string $status, string $message): array {
        $state['status']=$status; $state['message']=$message; $state['updated']=time(); $state['cancellable']=false;
        if ($status === 'success' || $status === 'warning') { $state['percent']=100; $state['phase']=$state['phases']; $state['done']=$state['total']; }
        $history=get_option(self::HISTORY,array()); $history=is_array($history) ? $history : array();
        $history[$state['id']]=$state;
        update_option(self::HISTORY,array_slice($history,-10,null,true),false);
        update_option(self::OPTION,$state,false);
        if ((self::fresh_option(self::CONTROL_OPTION)['id'] ?? '') === $state['id']) { delete_option(self::CONTROL_OPTION); }
        return $state;
    }
    private static function finish(string $status, string $message): void {
        if (!self::$current) { return; }
        self::record(self::$current, $status, $message);
        self::$current = null;
    }
    public static function execute($request, string $kind, callable $callback) {
        if (self::active()) { return $callback(); }
        $lock=self::lock(); if (!$lock) { return self::busy(); }
        try {
            $id = $request ? (string)$request->get_param('_gamb_operation') : '';
            $state=self::interrupted(self::read());
            if ($id !== '') {
                if (($state['id'] ?? '') !== $id || !self::queued($state) || ($state['kind'] ?? '') !== $kind || (int)($state['owner'] ?? -1) !== get_current_user_id()) { return new \WP_Error('operation_mismatch','A solicitação expirou ou já foi executada. Inicie uma nova tentativa.',array('status'=>409)); }
            } else {
                if (self::queued($state)) { return self::busy(); }
                $state=self::build($kind);
            }
            $previous_abort=ignore_user_abort(true);
            self::$current=$state; self::$current['status']='running'; self::$current['message']='Execução iniciada.'; self::$current['updated']=time();
            update_option(self::OPTION,self::$current,false);
            register_shutdown_function(static function() { if (self::active()) { self::finish('error','Execução interrompida. Consulte o registro de atividades.'); } });
            self::$last_control_read=0.0; self::$last_write=0.0; self::checkpoint(true);
            $result=$callback(); $data=$result instanceof \WP_REST_Response ? $result->get_data() : $result;
            if (is_wp_error($result) || ($result instanceof \WP_REST_Response && $result->get_status() >= 400) || (is_array($data) && isset($data['success']) && !$data['success'])) {
                self::finish('error', is_wp_error($result) ? $result->get_error_message() : ($data['message'] ?? 'A operação não foi concluída.'));
            } elseif (in_array($kind,array('audit','publication-audit'),true) && empty($data['audit']['success'])) {
                self::finish('error','Auditoria concluída com impedimentos. Consulte os resultados.');
            } elseif ($kind==='destination-audit') {
                $summary=$data['report']['summary']??array();
                $warning=($summary['attention']??0)+($summary['failed']??0)+($summary['unverified']??0)>0;
                self::finish($warning?'warning':'success','Auditoria defensiva concluída. Consulte os estados e a cobertura na aba Auditoria.');
            } else {
                $message=self::LABELS[$kind] . ': execução concluída.';
                if (isset($data['files_count'])) { $message.=' ' . (int)$data['files_count'] . ' unidades processadas.'; }
                if (isset($data['filename'])) { $message.=' Arquivo: ' . sanitize_file_name($data['filename']) . '.'; }
                $warning=!empty($data['warning_count']) || ($kind==='updates' && empty($data['latest'])) || !empty($data['dependency_warnings']) || ($kind === 'diagnostics' && count(array_filter($data['installation']['checks'] ?? array(), static function($c) { return ($c['status'] ?? '') !== 'ok'; })));
                if ($warning) { $message.=' Há alertas; consulte os resultados.'; }
                self::finish($warning ? 'warning' : 'success',$message);
            }
            return $result;
        } catch (Operation_Cancelled $error) {
            self::finish('cancelled', $error->getMessage());
            return new \WP_Error('operation_cancelled', $error->getMessage(), array('status'=>409));
        } catch (\Throwable $error) {
            self::finish('error','Falha na execução. O processo não foi concluído. Consulte o registro.');
            return new \WP_Error('operation_failed','Falha na execução. Consulte o registro.',array('status'=>500));
        } finally { self::$current=null; if (isset($previous_abort)) { ignore_user_abort((bool)$previous_abort); } flock($lock, LOCK_UN); fclose($lock); }
    }
    public static function background_export(callable $callback): array {
        $result=self::execute(null,'export',$callback);
        return is_wp_error($result) ? array('success'=>false,'message'=>$result->get_error_message()) : $result;
    }
}
