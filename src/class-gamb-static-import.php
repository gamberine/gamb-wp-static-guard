<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Recovery of an explicitly reviewed, passive HTML/CSS bundle. */
final class Static_Import {
    const OPTION = 'gamb_static_guard_imported_delivery';
    const MAX_FILE = 2097152;
    const MAX_BYTES = 33554432;
    const MAX_ENTRIES = 1200;
    private const TRUSTED_MAX_BYTES = 67108864;
    private const TRUSTED_MAX_FILE = 8388608;
    private const STATIC_TYPES = array('html','css','js','mjs','json','png','jpg','jpeg','gif','webp','avif','svg','ico','woff','woff2','ttf','eot','otf','pdf','docx');
    public static function can_trust_assets(): bool {
        return current_user_can('install_plugins') && current_user_can('unfiltered_html');
    }
    public static function content_policy(string $profile): string {
        $scripts = $profile === 'site' ? " script-src 'self'; connect-src 'self';" : '';
        return "default-src 'none';" . $scripts . " style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; object-src 'none'; base-uri 'none'; form-action " . ($profile === 'site' ? "'self'" : "'none'") . "; frame-ancestors 'none'";
    }

    public static function paths(string $root, string $base, string $environment, ?string &$profile = null): ?array {
        $record = get_option(self::OPTION, array());
        if (!is_array($record) || ($record['root'] ?? '') !== $root || ($record['base'] ?? '') !== $base || ($record['environment'] ?? '') !== $environment) { return null; }
        $profile = ($record['profile'] ?? '') === 'site' ? 'site' : 'passive';
        $paths = $record['paths'] ?? null;
        return is_array($paths) && in_array('index.html', $paths, true) && Publication_View::resolve($root, 'index.html') ? $paths : null;
    }

    public static function permitted_path(string $name, string $profile = 'passive'): bool {
        if (strlen($name) > 240 || preg_match('~^(?:wp-admin|wp-content|wp-includes|wp-json|monitor-version)(?:/|$)~iD', $name)) { return false; }
        $parts = explode('/', $name);
        foreach ($parts as $part) {
            $safe_token = $profile === 'site' && preg_match('~^v/[A-Za-z0-9_-]{1,180}(?:[.][a-z0-9]{1,8})?$~D', $name);
            if ((!$safe_token && !preg_match('~^[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}$~D', $part)) || preg_match('~(?:[.]$|^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:[.]|$)|[.](?:php[0-9]*|phtml|phar|cgi|pl|asp|aspx|shtml|jsp)(?:[.]|$))~iD', $part)) { return false; }
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        if ($profile !== 'site') { return in_array($ext, array('html','css'), true); }
        if ($ext === '') { return (bool)preg_match('~^v/[A-Za-z0-9_-]+$~D', $name); }
        return in_array($ext, self::STATIC_TYPES, true) && ($ext === 'html' || Gamb_Security_Suite::is_public_asset($name));
    }

    private static function reject(string $message): void { throw new \DomainException($message); }

    public static function inspect_document(string $name, string $content, string $profile = 'passive'): void {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        if ($profile === 'site' && $ext === '') { return; } // Byte-identical typed sibling required.
        if ($profile === 'site' && $ext === 'pdf') {
            if (!preg_match('~^%PDF-[12]\.[0-9]~', $content) || strpos(substr($content,-2048), '%%EOF') === false) { self::reject('PDF inválido.'); }
            return;
        }
        if ($profile === 'site' && !in_array($ext, array('html','css','js','mjs','json','svg'), true)) {
            if (preg_match('~<\?(?:php\s|=)~i', $content)) { self::reject('Arquivo com código de servidor.'); }
            return; // Non-text aliases still require an identical typed asset below.
        }
        if ($content === '' || strpos($content, "\0") !== false || !preg_match('//u', $content) || preg_match('~<\\?(?:php\\b|=)|<%~i', $content)) {
            self::reject('O pacote contém arquivo vazio, inválido ou com código de servidor.');
        }
        if ($ext === 'json' && json_decode($content, true) === null && json_last_error() !== JSON_ERROR_NONE) { self::reject('O pacote contém JSON inválido.'); }
        if ($ext === 'svg') { self::inspect_svg($content); }
        if ($ext !== 'html') { return; }
        if (Gamb_Static_Auditor::inspect($content, $name === 'index.html', true)) {
            self::reject('Um documento não passou nos controles da auditoria de HTML.');
        }
        $doc = Gamb_DOM_Parser::parse($content);
        foreach (Gamb_DOM_Parser::elements($doc) as $node) {
            $tag = strtolower($node->tagName);
            $local_script = $tag === 'script' && $profile === 'site' && Gamb_DOM_Parser::attribute($node, 'src') !== '' && trim($node->textContent) === '';
            $trusted_control = $profile === 'site' && ($tag === 'form' || $tag === 'svg');
            if ($profile === 'site' && $tag === 'form' && (!in_array(strtolower(Gamb_DOM_Parser::attribute($node, 'method')), array('','get'), true) || Gamb_DOM_Parser::attribute($node, 'target') !== '')) { self::reject('Apenas formulários GET sem destino externo são permitidos.'); }
            if ($profile === 'site' && $tag === 'input' && !in_array(strtolower(Gamb_DOM_Parser::attribute($node,'type')), array('','text','search','checkbox','radio','hidden','submit','reset','button','date','month','number'), true)) { self::reject('Campo de formulário não permitido na entrega estática.'); }
            if ((!$local_script && !$trusted_control && in_array($tag, array('script','iframe','frame','object','embed','form','base','svg','math','foreignobject','animate','animatetransform','set'), true)) || ($tag === 'meta' && Gamb_DOM_Parser::attribute($node, 'http-equiv') !== '')) {
                self::reject('Este formato aceita somente HTML passivo e CSS. Remova scripts, formulários e conteúdo incorporado.');
            }
            foreach ($node->attributes ?? array() as $attr) {
                $attribute = strtolower((string)$attr->nodeName);
                $value = $attr->nodeValue;
                $value = preg_replace('~[\\x00-\\x20]~', '', (string)$value);
                if (strpos($attribute, 'on') === 0 || in_array($attribute, array('srcdoc','formaction','formmethod','formtarget','formenctype'), true) || preg_match('~^(?:javascript|vbscript|data:text/html):?~i', (string)$value)) {
                    self::reject('Um documento contém comportamento ativo não permitido.');
                }
            }
        }
        if ($name === 'index.html') {
            $body = $doc->getElementsByTagName('body')->item(0);
            if (!$body || trim($body->textContent) === '') { self::reject('A página inicial não tem conteúdo visível em texto.'); }
        }
    }

    private static function inspect_svg(string $content): void {
        if (preg_match('~<!DOCTYPE|<!ENTITY|<\?xml-stylesheet~i', $content)) { self::reject('SVG contém declaração externa não permitida.'); }
        $doc = new \DOMDocument();
        if (!@$doc->loadXML($content, LIBXML_NONET) || !$doc->documentElement || $doc->documentElement->localName !== 'svg' || $doc->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') { self::reject('SVG inválido.'); }
        foreach ($doc->getElementsByTagName('*') as $node) {
            if ($node->namespaceURI !== 'http://www.w3.org/2000/svg' || in_array(strtolower($node->localName), array('script','foreignobject','a','iframe','animate','animatetransform','set'), true)) { self::reject('SVG contém comportamento não permitido.'); }
            if (strtolower($node->localName) === 'style' && preg_match('~@import|url\s*\(\s*[^#]|\\\\~i', $node->textContent)) { self::reject('Estilo SVG contém dependência externa.'); }
            foreach ($node->attributes ?? array() as $attr) {
                $name = strtolower($attr->localName); $value = trim($attr->value);
                if (strpos($name, 'on') === 0 || (($name === 'href' || $name === 'src') && !preg_match('~^#[A-Za-z0-9_.:-]+$~D', $value)) || preg_match('~(?:javascript:|@import|url\(\s*[^#])~i', $value)) {
                    self::reject('SVG contém um recurso externo ou ativo.');
                }
            }
        }
    }

    /** Validate first; no extractTo, uploads directory, server rules or archive-controlled destination. */
    public static function review(string $path, string $base, string $environment, string $profile = 'passive'): array {
        $max = $profile === 'site' ? self::TRUSTED_MAX_BYTES : self::MAX_BYTES;
        $max_file = $profile === 'site' ? self::TRUSTED_MAX_FILE : self::MAX_FILE;
        if (!class_exists('ZipArchive') || !is_file($path) || filesize($path) > $max) {
            self::reject('O ZIP excede o limite para este perfil ou a extensão ZIP está indisponível.');
        }
        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::CHECKCONS)) { self::reject('Não foi possível abrir um ZIP íntegro.'); }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) { self::reject('O ZIP excede o limite de 1.200 entradas.'); }
            $result = array(); $seen = array(); $bytes = 0; $receipt = null;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $item = $zip->statIndex($i);
                if (!$item) { self::reject('Não foi possível conferir uma entrada do ZIP.'); }
                $name = $item['name']; $lower = strtolower($name);
                if (isset($seen[$lower])) { self::reject('O ZIP contém caminhos iguais ou conflitantes.'); }
                $seen[$lower] = true;
                if (!$zip->getExternalAttributesIndex($i, $os, $attr)) { self::reject('Não foi possível conferir o tipo de arquivo no ZIP.'); }
                $type = ($attr >> 16) & 0170000;
                if (substr($name, -1) === '/' && $item['size'] === 0 && ($os !== 3 || in_array($type, array(0, 0040000), true)) && self::permitted_path($name . 'validation.html', $profile)) { unset($seen[$lower]); continue; }
                if ($os === 3 && $type !== 0 && $type !== 0100000) { self::reject('O pacote não aceita links nem entradas especiais.'); }
                $bytes += $item['size'];
                if (!$item['size'] || $item['size'] > $max_file || $bytes > $max || !empty($item['encryption_method'])) { self::reject('Entrada fora dos limites de tamanho ou protegida por senha.'); }
                if (!in_array($name, array(Publication_View::RECEIPT, '.gamb-static-files.json', '.htaccess', '_headers'), true) && !self::permitted_path($name, $profile)) { self::reject($profile === 'site' ? 'O ZIP contém extensão ou caminho não permitido para um site estático.' : 'O destino aceita apenas arquivos HTML e CSS; o ZIP contém outra extensão ou caminho não permitido.'); }
                if (in_array($name, array('.htaccess','_headers','.gamb-static-files.json'), true)) { continue; } // Rules in exported ZIPs never reach the destination.
                $content = $zip->getFromIndex($i, (int)$item['size'] + 1);
                if (!is_string($content) || strlen($content) !== $item['size'] || sprintf('%08x', $item['crc']) !== hash('crc32b', $content)) { self::reject('Uma entrada do ZIP está incompleta ou corrompida.'); }
                if ($name === Publication_View::RECEIPT) {
                    if ($item['size'] > 16384) { self::reject('O metadado do pacote é inválido.'); }
                    $receipt = json_decode($content, true);
                    continue;
                }
                self::inspect_document($name, $content, $profile);
                $result[$name] = $content;
            }
            if (!isset($result['index.html']) || !is_array($receipt) || ($receipt['public_url'] ?? '') !== $base || ($receipt['environment'] ?? '') !== $environment) {
                self::reject('O pacote precisa incluir a home e o comprovante de exportação para a URL e o ambiente configurados.');
            }
            foreach ($result as $name => $content) {
                for ($parent = dirname($name); $parent !== '.'; $parent = dirname($parent)) {
                    if (isset($seen[strtolower($parent)])) { self::reject('Um arquivo do ZIP conflita com uma pasta.'); }
                }
            }
            $aliases = array();
            if ($profile === 'site') {
                foreach ($result as $name => $content) {
                    if (pathinfo($name, PATHINFO_EXTENSION) !== '') { continue; }
                    $matches = array_values(array_filter(self::STATIC_TYPES, static function ($ext) use ($name,$result) {
                        return $ext !== 'html' && isset($result[$name . '.' . $ext]);
                    }));
                    if (count($matches) !== 1 || $result[$name . '.' . $matches[0]] !== $content) { self::reject('Um endereço de recurso não tem uma cópia idêntica com extensão autorizada.'); }
                    $aliases[$name] = $matches[0];
                }
            }
            self::check_references($result, $base, $profile, $aliases);
            return $result;
        } finally { $zip->close(); }
    }

    private static function check_references(array $files, string $base, string $profile, array $aliases): void {
        $prefix = rtrim((string)parse_url($base, PHP_URL_PATH), '/') . '/';
        foreach ($files as $name => $content) {
            if (substr($name, -5) !== '.html') { continue; }
            foreach (Gamb_DOM_Parser::elements(Gamb_DOM_Parser::parse($content)) as $link) {
                $tag = strtolower($link->tagName);
                $rel = strtolower(Gamb_DOM_Parser::attribute($link, 'rel'));
                $css = $tag === 'link' && in_array('stylesheet', preg_split('/\s+/', trim($rel)), true);
                $script = $tag === 'script' && $profile === 'site';
                $form = $tag === 'form' && $profile === 'site';
                if (!$css && !$script && !$form) { continue; }
                if ($script && Gamb_DOM_Parser::attribute($link, 'onload') !== '') { self::reject('Eventos em script não são permitidos.'); }
                $href = trim(Gamb_DOM_Parser::attribute($link, $script ? 'src' : ($form ? 'action' : 'href')));
                if ($form && $href === '') { continue; }
                if (strpos($href, $base) === 0) { $path = substr($href, strlen($base)); }
                elseif (strpos($href, $prefix) === 0 && strpos($href, '//') !== 0) { $path = substr($href, strlen($prefix)); }
                elseif ($href !== '' && !preg_match('~^(?:/|[a-z][a-z0-9+.-]*:)~i', $href)) { $path = dirname($name) . '/' . $href; }
                else { self::reject('Uma folha de estilo ou script aponta para fora do pacote.'); }
                $path = rawurldecode((string)parse_url($path, PHP_URL_PATH)); $parts = array();
                foreach (explode('/', $path) as $part) {
                    if ($part === '' || $part === '.') { continue; }
                    if ($part === '..') {
                        if (!$parts) { self::reject('Uma folha de estilo aponta para fora do pacote.'); }
                        array_pop($parts);
                    } else { $parts[] = $part; }
                }
                $relative = implode('/', $parts);
                if ($form) {
                    $route = ($relative === '' ? '' : $relative . '/') . 'index.html';
                    if (!isset($files[$route]) && (!isset($files[$relative]) || substr($relative,-5) !== '.html')) { self::reject('O formulário GET precisa apontar para uma página do pacote.'); }
                    continue;
                }
                $ext = $aliases[$relative] ?? pathinfo($relative, PATHINFO_EXTENSION);
                if (!isset($files[$relative]) || !in_array($ext, $script ? array('js','mjs') : array('css'), true)) { self::reject('Uma folha de estilo ou script referenciado não foi incluído no ZIP.'); }
            }
        }
    }

    public static function handle(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can('manage_options') || !current_user_can('upload_files')) {
            wp_die('Acesso não autorizado.', '', array('response'=>403));
        }
        check_admin_referer('gamb_import_static');
        $mode = $_POST['import_mode'] ?? '';
        $profile = $_POST['static_asset_profile'] ?? 'passive';
        if (!in_array($profile, array('passive','site'), true) || ($profile === 'site' && !self::can_trust_assets())) {
            wp_die('O perfil com scripts exige permissões adicionais.', '', array('response'=>403));
        }
        $file = $_FILES['static_package'] ?? array();
        if (!in_array($mode, array('review','publish'), true) || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            wp_die('Envie um pacote ZIP dentro do limite configurado no WordPress.', '', array('response'=>400,'back_link'=>true));
        }
        $settings = Options::instance()->get_all();
        $digest = hash_file('sha256', $file['tmp_name']);
        $approval = $_POST['reviewed_sha256'] ?? '';
        if (!$digest || ($mode === 'publish' && (!is_string($approval) || !hash_equals($digest, strtolower(trim($approval)))))) {
            wp_die('Valide este mesmo ZIP e informe o SHA-256 apresentado na validação.', '', array('response'=>400,'back_link'=>true));
        }
        $result = Operation_Progress::execute(null, 'static-import', static function () use ($settings, $file, $mode, $digest, $profile) {
            try {
                if (Plugin_State::paused() || ($settings['public_site_mode'] ?? '') !== 'static' || ($settings['delivery_method'] ?? '') !== 'local' || Publication_View::settings_error($settings) !== null) {
                    self::reject('A recuperação requer o modo estático na URL principal e um destino local válido.');
                }
                $root = Publication_Destination::validate($settings['local_dir'] ?? '');
                if (is_wp_error($root)) { return $root; }
                $base = Destination_Audit::base(Static_Engine::resolve_public_base($settings));
                $environment = $settings['destination_environment'] ?? 'production';
                $files = self::review($file['tmp_name'], $base, $environment, $profile);
                $key = 'gamb_static_review_' . get_current_user_id();
                $approval = hash('sha256', $digest . '|' . $base . '|' . $environment . '|' . $root . '|' . $profile);
                if ($mode === 'publish') {
                    if (get_transient($key) !== $approval) { self::reject('Valide novamente o mesmo pacote para este destino. A validação expira em 20 minutos.'); }
                    if (Publication_View::local_delivery_error($settings) === null) { self::reject('Já existe uma entrega válida. Este recurso não substitui uma publicação ativa.'); }
                    self::publish($root, $base, $environment, $files, $profile);
                    delete_transient($key);
                    Static_Engine::log_activity('Entrega de recuperação importada e ativada: ' . count($files) . ' arquivos estáticos. A origem não foi convertida.');
                } else { set_transient($key, $approval, 20 * MINUTE_IN_SECONDS); }
                return array('success'=>true, 'files_count'=>count($files));
            } catch (\DomainException $e) {
                return new \WP_Error('static_import_rejected', $e->getMessage());
            }
        });
        if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()), 'Importação de pacote estático', array('response'=>400, 'back_link'=>true)); }
        $message = $mode === 'publish'
            ? 'Pacote de recuperação ativado. Confira a home e a navegação pública.'
            : 'Pacote validado. O destino não foi alterado. Para publicar, envie novamente o mesmo ZIP e informe este SHA-256 dentro de 20 minutos:';
        $summary = '<p>' . esc_html($message) . '</p>' . ($mode === 'review' ? '<p><code>' . esc_html($digest) . '</code></p>' : '')
            . '<p>' . esc_html((string)$result['files_count']) . ($profile === 'site' ? ' arquivos públicos autorizados.' : ' arquivos HTML/CSS.') . '</p><p><a href="' . esc_url(admin_url('admin.php?page=gamb-wp-static-guard')) . '">Voltar ao Static Guard</a></p>';
        wp_die($summary, 'Importação de pacote estático', array('response'=>200));
    }

    /** Refuse to replace a valid delivery or overwrite any file. The option is the commit point. */
    public static function publish(string $root, string $base, string $environment, array $files, string $profile = 'passive'): void {
        $created = array(); $folders = array(); $committed = false;
        $cleanup = static function () use (&$created, &$folders, &$committed): void {
            if ($committed) { return; }
            foreach (array_reverse($created) as $file) { @unlink($file); }
            foreach (array_reverse($folders) as $folder) { @rmdir($folder); }
        };
        register_shutdown_function($cleanup);
        try {
            foreach ($files as $relative => $content) {
                $parts = explode('/', $relative);
                $name = array_pop($parts); $dir = $root;
                foreach ($parts as $part) {
                    $dir .= '/' . $part;
                    if (is_link($dir)) { self::reject('Uma pasta de destino não é segura.'); }
                    if (!is_dir($dir)) {
                        if (!@mkdir($dir, 0755)) { self::reject('Não foi possível preparar a pasta de destino.'); }
                        $folders[] = $dir;
                    }
                    $real = realpath($dir);
                    if ($real === false || wp_normalize_path($real) !== $dir) { self::reject('Uma pasta de destino não é segura.'); }
                }
                $file = $dir . '/' . $name;
                if (is_link($file)) { self::reject('Um caminho do destino não é seguro.'); }
                if (file_exists($file)) {
                    if (!is_file($file) || filesize($file) !== strlen($content) || hash_file('sha256', $file) !== hash('sha256', $content)) { self::reject('Há um arquivo diferente no destino. Nenhum arquivo existente foi substituído.'); }
                    continue;
                }
                $handle = @fopen($file, 'xb');
                if (!$handle) { self::reject('Não foi possível criar um arquivo no destino.'); }
                $created[] = $file;
                $written = fwrite($handle, $content);
                $closed = fclose($handle);
                if ($written !== strlen($content) || !$closed) { self::reject('Não foi possível gravar o pacote completo.'); }
            }
            $record = array('root'=>$root, 'base'=>$base, 'environment'=>$environment, 'paths'=>array_keys($files), 'profile'=>$profile, 'at'=>current_time('mysql'));
            if (!update_option(self::OPTION, $record, false)) { self::reject('Não foi possível ativar a entrega importada.'); }
            $committed = true;
        } finally {
            $cleanup();
            $committed = true; // Prevent a second cleanup at normal request shutdown.
        }
    }
}
