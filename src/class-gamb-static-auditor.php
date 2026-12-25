<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

final class Gamb_Static_Auditor {
    public const CONVERSION_OPTION = 'gamb_static_guard_conversion_report';
    public const REPORT_OPTION = 'gamb_wp_static_guard_audit_report';
    public const PENDING_OPTION = 'gamb_wp_static_guard_audit_pending';
    public const PUBLICATION_OPTION = 'gamb_wp_static_guard_publication_audit';
    public const ORIGIN_OPTION = 'gamb_wp_static_guard_origin_audit';
    private static array $findings = array();
    private static int $documents = 0;
    private static array $records = array();
    private static array $repairs = array();
    private static array $controls = array();
    private static string $scope = 'processing';
    private static int $expected = 0;
    private static string $context = 'export_stage';

    public static function guidance(string $code, string $stage): array {
        $where=$stage==='origin'?'HTML recebido da origem, antes do tratamento':($stage==='final'?'HTML final, após o tratamento':'Etapa não registrada; execute novamente a verificação');
        $cause='Origem ainda não determinada. Compare a página original com o HTML final para separar site, tema, outros plugins e processamento do Static Guard.';
        $fix='Abra o documento indicado, execute Auditar a origem e confira o mesmo controle no HTML final. Se só ocorrer após o tratamento, encaminhe o relatório ao suporte do Static Guard.';
        if (in_array($code,array('runtime_error','system_path'),true)) {
            $cause=$stage==='origin'?'Erro ou informação interna já presente na resposta do site. O HTML isolado não identifica com segurança o componente responsável.':'Erro ou informação interna no HTML final. Compare com a origem antes de atribuir a falha ao site ou ao Static Guard.';
            $fix='Abra a página indicada na origem e consulte o log PHP no mesmo horário. O arquivo e a linha do log permitem identificar tema, plugin ou servidor. Corrija o componente apontado e repita a auditoria; se a origem estiver limpa, investigue o Static Guard.';
        } elseif (in_array($code,array('native_class','native_style','native_css_variables','speculation_rules','source_annotation','unresolved_cms_reference','unsafe_target_blank','duplicate_id','missing_html_lang','missing_img_alt'),true)) {
            $cause='O resultado contém conteúdo que o tratamento do Static Guard deveria remover ou resolver. Pode haver falha do nosso plugin, configuração de preservação ou conteúdo inserido por outro componente; a causa precisa ser confirmada.';
            $fix='No documento indicado, localize o tipo de conteúdo descrito neste controle. Confira GUARD > Controles de exposição e Regras da auditoria. Repita a exportação e compare origem e resultado. Se persistir, informe a página, a etapa e o arquivo ao suporte do Static Guard.';
        } elseif (in_array($code,array('capture_failed','revalidation_failed'),true)) {
            $where='Consulta HTTP da página indicada';
            $cause='A consulta não terminou corretamente. Pode ser indisponibilidade do site, bloqueio do servidor, autenticação ou conflito com plugin. Não há evidência suficiente para escolher uma causa.';
            $fix='Execute Verificar instalação. Abra a página original e confira o código HTTP e os logs da hospedagem: 401/403 indicam restrição de acesso, 404 exige conferir URL e permalinks, 5xx exige consultar o log PHP/servidor. Se o navegador abre e a captura falha, confira firewall, proxy e bloqueio de consultas internas com a hospedagem.';
        } elseif ($code==='export_processing_failed') {
            $where='Processamento da exportação no Static Guard';
            $cause='Falha durante a execução do nosso plugin. O relatório não determina se houve defeito interno, limite do servidor ou conflito.';
            $fix='Consulte Arquivos e atividades e o log PHP no horário da operação. Confira limites de memória, tempo e permissões da pasta. Se os recursos estiverem corretos, encaminhe versão, etapa e relatório ao suporte do Static Guard para correção.';
        } elseif (in_array($code,array('unprocessed_code','unresolved_shortcode','development_fallback','home_document_structure','accidental_home_404','sensitive_identifier','unsafe_url_scheme'),true)) {
            $cause=$stage==='origin'?'Conteúdo ou estrutura inválida já na resposta do site. Tema e plugins que produzem a página precisam ser conferidos.':'Conteúdo ou estrutura inválida no resultado. Compare com a origem para confirmar se surgiu no tratamento do Static Guard.';
            $fix=self::catalog()[$code][2].' Abra o documento indicado, confira o template do tema e o plugin que gera esse conteúdo. Compare a origem com o resultado; se o problema surgir somente no resultado, investigue o Static Guard.';
        }
        return array('stage'=>$stage,'where'=>$where,'probable_cause'=>$cause,'how_to_fix'=>$fix);
    }

    public static function begin(string $scope = 'processing', int $expected = 0): void { self::$findings = array(); self::$repairs = array(); self::$documents = 0; self::$records=array(); self::$controls=array(); self::$scope=$scope; self::$expected=$expected; self::$context=$scope==='origin'?'origin':'export_stage'; }
    public static function catalog(): array {
        return array(
            'runtime_error'=>array('Erros de execução','Busca mensagens de erro e rastros de execução no HTML.','Corrija o erro na origem e execute novamente.'),
            'system_path'=>array('Caminhos do servidor','Detecta caminhos internos expostos no documento.','Remova saídas de depuração e mensagens com caminhos do servidor.'),
            'unprocessed_code'=>array('Código não processado','Verifica fragmentos de código e blocos não renderizados.','Revise o template e a renderização antes de exportar.'),
            'external_asset'=>array('Recurso externo omitido','O recurso não pôde ser incluído com integridade verificada.','Revise a origem e o endereço do recurso.'),
            'external_dependencies'=>array('Dependências externas','A página usa recursos externos ou excedeu o limite da inspeção.','Confira a relação de dependências.'),
            'sensitive_identifier'=>array('Identificadores sensíveis','Verifica referências administrativas e identificadores de configuração.','Revise os recursos da origem; não publique credenciais ou nonces.'),
            'development_fallback'=>array('Conteúdo de desenvolvimento','Identifica marcadores e saídas de depuração.','Substitua marcadores de desenvolvimento pelo conteúdo definitivo.'),
            'unresolved_shortcode'=>array('Shortcodes pendentes','Confere os shortcodes configurados que não foram renderizados.','Ative o recurso necessário ou corrija o conteúdo na origem.'),
            'technical_endpoint'=>array('Endpoint técnico residual','Verifica rotas de CMS e PHP em recursos estáticos.','Confira a dependência e valide a alternativa sem reabrir a origem.'),
            'unresolved_cms_reference'=>array('Rotas internas residuais','Procura referências internas que deveriam ter sido tratadas.','Revise recursos não tokenizados e dependências do tema.'),
            'accidental_home_404'=>array('Contexto da Home','Verifica se a Home foi capturada como erro 404.','Confira a URL da origem e o template da Home.'),
            'home_document_structure'=>array('Estrutura da Home','Confere cabeçalho e título do documento.','Corrija a estrutura HTML do template.'),
            'native_class'=>array('Classes nativas','Confere classes que a sanitização deveria remover.','Revise a sanitização e valide a dependência visual do tema.'),
            'speculation_rules'=>array('Regras especulativas','Confere a remoção de regras de navegação especulativa.','Revalide a origem e os scripts inseridos por extensões.'),
            'native_style'=>array('Estilos nativos','Confere estilos nativos fora da lista de preservação.','Revise a lista de estilos preservados na configuração da auditoria.'),
            'native_css_variables'=>array('Variáveis nativas de CSS','Confere variáveis de identidade removidas pelo tratamento.','Revise os estilos incorporados pelo tema e extensões.'),
            'source_annotation'=>array('Anotações de origem','Confere comentários e referências de mapas no HTML final.','Remova anotações de desenvolvimento e reexporte.'),
            'unsafe_url_scheme'=>array('Esquema de URL inseguro','Detecta links ou ações com javascript: ou vbscript: no HTML final.','Substitua links javascript: por botões acessíveis e manipuladores em script confiável.'),
            'unsafe_target_blank'=>array('Links externos sem isolamento','Confere rel="noopener" em todos os links target="_blank".','Ative a proteção de links externos ou adicione rel="noopener noreferrer" na origem.'),
            'duplicate_id'=>array('IDs duplicados no DOM','Confere unicidade dos atributos id no documento HTML final.','Corrija IDs repetidos no template ou mantenha a desduplicação ativa.'),
            'missing_html_lang'=>array('Idioma da raiz HTML','Confere a presença do atributo lang na tag <html>.','Defina o idioma do site no WordPress e mantenha a garantia de lang ativa.'),
            'missing_img_alt'=>array('Texto alternativo de imagens','Confere o atributo alt em todas as tags <img> no HTML final.','Informe alt descritivo ou alt="" em imagens decorativas.'),
            'capture_failed'=>array('Captura HTTP','Uma página não pôde ser obtida com o contexto esperado.','Verifique a origem, os permalinks e o acesso HTTP local.'),
            'revalidation_failed'=>array('Revalidação da origem','A consulta ou o processamento da origem não terminou.','Execute o diagnóstico e consulte o registro de atividades.'),
            'export_processing_failed'=>array('Processamento da exportação','O processamento foi interrompido antes de concluir os controles.','Consulte os registros, corrija o impedimento e tente novamente.'),
        );
    }
    /** Map an escaped/encoded match back to the original HTML, without inventing a PHP line. */
    private static function match_html_line(string $pattern, string $html): ?int {
        if (preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE)) {
            return substr_count(substr($html, 0, $match[0][1]), "\n") + 1;
        }
        foreach (explode("\n", $html) as $index => $line) {
            if (preg_match($pattern, str_replace('\\/', '/', html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8')))) { return $index + 1; }
        }
        return null;
    }
    public static function inspect(string $html, bool $home = false, bool $final = false, ?array &$locations = null): array {
        $normalized = str_replace('\\/', '/', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $rules = array(
            'runtime_error' => '~\b(?:Fatal error|Uncaught (?:Error|Exception|TypeError)|Parse error|WordPress database error|Stack trace:|(?<![-.])(?:Warning|Notice|Deprecated)(?:</(?:b|strong)>\s*)?:)~i',
            'system_path' => '~(?:/var/www/|[A-Z]:\\\\|\.php\s+on\s+line\b)~i',
            'unprocessed_code' => '~<\?(?:php\b|=)|<!--\s*wp:~i',
            'sensitive_identifier' => '~\b(?:DB_PASSWORD|DB_USER|DB_HOST|DB_NAME|AUTH_KEY)\b|_wpnonce|admin-ajax\.php~i',
            'development_fallback' => '~realiza(?:ç|c)[aã]o\s+n[aã]o\s+inferida|Documentos\s+n[aã]o\s+fornecidos|\bTODO:|\bFIXME:|\b(?:var_dump|print_r)\s*\(~iu',
        );
        if ($final) { $rules['unresolved_cms_reference'] = '~/(?:wp-content|wp-includes|wp-admin|wp-json)(?:/|[?"\x27\s<]|$)|simply-static~i'; }
        if ($home) {
            $rules['accidental_home_404'] = '~is_404\s*\(|<body\b[^>]*\bclass\s*=\s*["\x27][^"\x27]*\berror404\b|<title\b[^>]*>[^<]*(?:P[aá]gina\s+n[aã]o\s+encontrada|Page\s+not\s+found)~iu';
        }
        $codes = array();
        foreach ($rules as $code => $pattern) { if (preg_match($pattern, $normalized)) {
            $codes[] = $code;
            $lineNumber = self::match_html_line($pattern, $html);
            if ($lineNumber !== null) {
                $locations[$code] = array('html_line'=>$lineNumber);
                preg_match($pattern, $normalized, $match, PREG_OFFSET_CAPTURE);
                if ($code === 'runtime_error' && preg_match('~(?:^|[/\\\\\\\\])(wp-content/(?:plugins|themes|mu-plugins)/[a-zA-Z0-9_./-]+\\.php)(?:</?b>)?\\s+on line\\s+(?:<b>)?(\\d+)~i', $html, $php)) {
                    $locations[$code]['php_file'] = $php[1];
                    $locations[$code]['php_line'] = (int)$php[2];
                }
                if ($code === 'sensitive_identifier') {
                    $locations[$code]['identifier'] = strtolower($match[0][0]);
                }
            }
        } }
        foreach (self::shortcodes() as $shortcode) {
            $pattern = '~\\[/?' . preg_quote($shortcode, '~') . '(?:\\s|/?\\])~i';
            if (preg_match($pattern,$normalized)) {
                $codes[] = 'unresolved_shortcode';
                $locations['unresolved_shortcode'] = array('shortcode'=>$shortcode);
                $lineNumber = self::match_html_line($pattern, $html);
                if ($lineNumber !== null) { $locations['unresolved_shortcode']['html_line'] = $lineNumber; }
                break;
            }
        }
        if ($final) {
            $document = Gamb_DOM_Parser::parse($html);
            if ($home) {
                $head = $document->getElementsByTagName('head')->item(0);
                if (!$head || !$head->getElementsByTagName('title')->length) { $codes[] = 'home_document_structure'; }
            }
            $allowed = Gamb_Static_Sanitizer::style_whitelist();
            $seen_ids = array();
            $missing_lang = false;
            foreach (Gamb_DOM_Parser::elements($document) as $element) {
                $previousCount = count($codes);
                foreach (preg_split('/\s+/', trim(Gamb_DOM_Parser::attribute($element, 'class'))) ?: array() as $class) {
                    if (Gamb_Static_Sanitizer::native_class($class)) { $codes[] = 'native_class'; break; }
                }
                $tag = strtolower($element->tagName);
                if ('script' === $tag && 'speculationrules' === strtolower(Gamb_DOM_Parser::attribute($element, 'type'))) { $codes[] = 'speculation_rules'; }
                if ('style' === $tag && preg_match('/^(wp-|global-styles|classic-theme|core-block)/i', Gamb_DOM_Parser::attribute($element, 'id')) && !in_array(Gamb_DOM_Parser::attribute($element, 'id'), $allowed, true)) { $codes[] = 'native_style'; }
                if ('style' === $tag && preg_match('~:root\b[^{}]*\{[^{}]*--(?:wp--preset--|wp-admin-|wp-block-)~i', $element->textContent)) { $codes[] = 'native_css_variables'; }
                if ('html' === $tag && Options::instance()->get('guard_dom_ensure_html_lang', true) && '' === trim(Gamb_DOM_Parser::attribute($element, 'lang'))) { $missing_lang = true; }
                if ('img' === $tag && Options::instance()->get('guard_dom_img_accessibility', true) && !$element->hasAttribute('alt')) { $codes[] = 'missing_img_alt'; }
                if ($element->hasAttribute('id') && Options::instance()->get('guard_dom_deduplicate_ids', true)) {
                    $id_val = trim(Gamb_DOM_Parser::attribute($element, 'id'));
                    if ('' !== $id_val) {
                        if (isset($seen_ids[$id_val])) { $codes[] = 'duplicate_id'; }
                        $seen_ids[$id_val] = true;
                    }
                }
                if ('a' === $tag && '_blank' === strtolower(Gamb_DOM_Parser::attribute($element, 'target'))) {
                    $rel_tokens = preg_split('/\s+/', strtolower(Gamb_DOM_Parser::attribute($element, 'rel'))) ?: array();
                    if (!in_array('noopener', $rel_tokens, true)) { $codes[] = 'unsafe_target_blank'; }
                }
                foreach (array('href', 'src', 'action', 'formaction') as $url_attr) {
                    $url_val = trim(Gamb_DOM_Parser::attribute($element, $url_attr));
                    if ('' !== $url_val && preg_match('/^(?:javascript|vbscript):/i', preg_replace('/[\x00-\x20]+/', '', $url_val))) {
                        $codes[] = 'unsafe_url_scheme';
                    }
                }
                foreach (array_slice($codes, $previousCount) as $code) {
                    if (!isset($locations[$code])) { $locations[$code] = array('element'=>$tag); }
                }
            }
            if ($missing_lang) { $codes[] = 'missing_html_lang'; $locations['missing_html_lang'] = array('element'=>'html'); }
            if (preg_match('~<!--|/\*[#@]\s*source(?:Mapping)?URL=~i', $html)) { $codes[] = 'source_annotation'; }
        }
        return array_values(array_filter(array_unique($codes), array(self::class, 'control_enabled')));
    }

    /** Optional output checks follow the corresponding GUARD setting. */
    public static function control_enabled(string $code): bool {
        $settings = array(
            'unresolved_cms_reference' => 'guard_strict_static_html',
            'native_class' => 'guard_clean_body_classes',
            'native_style' => 'guard_remove_block_styles',
            'native_css_variables' => 'guard_remove_block_styles',
            'speculation_rules' => 'guard_disable_speculation',
            'source_annotation' => 'hide_comments',
            'unsafe_url_scheme' => 'guard_strict_static_html',
            'unsafe_target_blank' => 'guard_dom_noopener_blank',
            'duplicate_id' => 'guard_dom_deduplicate_ids',
            'missing_html_lang' => 'guard_dom_ensure_html_lang',
            'missing_img_alt' => 'guard_dom_img_accessibility',
        );
        return !isset($settings[$code]) || (bool)Options::instance()->get($settings[$code], false);
    }

    private static function shortcodes(): array {
        $value = Options::instance()->get('audit_unresolved_shortcodes', '');
        return array_values(array_filter(preg_split('/[\s,]+/', is_string($value) ? $value : '') ?: array(), static fn(string $name): bool => (bool)preg_match('/^[a-zA-Z0-9_-]+$/D', $name)));
    }

    public static function assert_safe(string $html, string $source = '', bool $home = false, bool $final = false, bool $advisory = false, string $file = '', array $capture_location = array()): void {
        $locations = array();
        $codes = self::inspect($html, $home, $final, $locations);
        $applied=array('runtime_error','system_path','unprocessed_code','sensitive_identifier','development_fallback');
        if (self::shortcodes()) { $applied[]='unresolved_shortcode'; }
        if ($home) { $applied[]='accidental_home_404'; }
        if ($final) { $applied=array_merge($applied,array('unresolved_cms_reference','native_class','speculation_rules','native_style','native_css_variables','source_annotation','unsafe_url_scheme','unsafe_target_blank','duplicate_id','missing_html_lang','missing_img_alt')); if ($home) { $applied[]='home_document_structure'; } }
        $applied = array_values(array_filter($applied, array(self::class, 'control_enabled')));
        foreach ($applied as $code) { self::$controls[$code]['checked']=(self::$controls[$code]['checked']??0)+1; self::$controls[$code]['failed']=(self::$controls[$code]['failed']??0)+(in_array($code,$codes,true)?1:0); }
        if (count(self::$records)<5000) { self::$records[]=array('source'=>self::safe_source($source),'stage'=>$final?'final':'origin','success'=>!$codes,'checks'=>count($applied),'failures'=>$codes); }
        if (!$codes) { if ($final) { self::$documents++; } return; }
        foreach ($codes as $code) {
            if (count(self::$findings) >= 100) { break; }
            $finding = array('severity' => 'CRITICAL', 'code' => $code, 'source' => self::safe_source($source),'stage'=>$final?'final':'origin');
            if ($final && $code === 'unresolved_cms_reference') {
                $finding['reference_locations'] = self::unresolved_reference_locations($html);
                $finding += self::known_dynamic_reference($html);
            }
            $finding += $locations[$code] ?? array();
            if ($file !== '') { $finding['file'] = self::safe_source($file); }
            if ($advisory) { $finding['severity'] = 'WARNING'; }
            if (($finding['identifier'] ?? '') === '_wpnonce') {
                $finding += $capture_location;
                $finding['probable_cause'] = 'O formulário depende de um código temporário gerado pelo WordPress. Uma cópia estática pode expirar e impedir o envio.';
                $finding['how_to_fix'] = 'Localize o formulário na página indicada. Mantenha a validação no WordPress e direcione o visitante a um formulário dinâmico ou a um canal de contato na versão estática.';
            }
            self::$findings[] = $finding;
        }
        if ($advisory) {
            if ($final) { self::$documents++; }
            return;
        }
        self::save(false);
        $kinds = $final && in_array('unresolved_cms_reference', $codes, true) ? self::unresolved_reference_kinds($html) : array();
        $detail = $kinds ? '; categorias: ' . implode(', ', $kinds) : '';
        throw new \RuntimeException('CRITICAL: publicação bloqueada pelo auditor (' . implode(', ', $codes) . $detail . '). O destino foi preservado.');
    }

    public static function unresolved_reference_kinds(string $html): array {
        $text = str_replace('\/', '/', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('~/(wp-content|wp-includes|wp-admin|wp-json)(?:/|[?"\x27\s<]|$)|(wp-embed|simply-static)~i', $text, $matches, PREG_SET_ORDER);
        return array_values(array_unique(array_map(static fn(array $match): string => strtolower($match[1] ?: $match[2]), $matches)));
    }


    /** Return locations only: no URLs, query values, HTML or inline code are saved. */
    /** Attribute only a recognizable Contact Form 7 inline configuration, never infer from a generic REST URL. */
    private static function known_dynamic_reference(string $html): array {
        if (!preg_match('~<script\b[^>]*>[^<]*\bvar\s+wpcf7\s*=\s*[^<]*contact-form-7/v1~is', str_replace('\\/', '/', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')))) {
            return array();
        }
        $hasForm = (bool) preg_match('~<form\b[^>]*class\s*=\s*["\x27][^"\x27]*\bwpcf7-form\b~i', $html);
        $finding = array(
            'probable_cause'=>'O JavaScript do Contact Form 7 inclui a configuração wpcf7 e uma rota REST do WordPress.',
            'how_to_fix'=>$hasForm
                ? 'Este formulário precisa do WordPress para enviar. Preserve o endpoint dinâmico autorizado ou disponibilize um canal de contato alternativo na cópia estática; teste o envio.'
                : 'Nenhum formulário Contact Form 7 está presente neste HTML. Verifique formulários carregados posteriormente. Se não houver uso, carregue os scripts do Contact Form 7 somente nas páginas com formulário e reconverta.'
        );
        if (function_exists('wpcf7_enqueue_scripts')) {
            try {
                $reflection = new \ReflectionFunction('wpcf7_enqueue_scripts');
                $file = wp_normalize_path((string)$reflection->getFileName());
                $root = trailingslashit(wp_normalize_path(ABSPATH));
                if (str_starts_with($file,$root) && strpos($file, '/contact-form-7/') !== false) {
                    $finding['php_file'] = substr($file,strlen($root));
                    $finding['php_line'] = $reflection->getStartLine();
                    $finding['php_location'] = 'Início da função wpcf7_enqueue_scripts que gera a configuração';
                }
            } catch (\ReflectionException $error) { /* Keep HTML evidence when callback cannot be located. */ }
        }
        return $finding;
    }
    public static function unresolved_reference_locations(string $html): array {
        $found = array();
        $document = Gamb_DOM_Parser::parse($html);
        foreach (Gamb_DOM_Parser::elements($document) as $element) {
            $tag = strtolower($element->tagName);
            $fields = array();
            foreach ($element->attributes as $attribute) {
                $fields[$tag . '[' . strtolower($attribute->name) . ']'] = $attribute->value;
            }
            if (in_array($tag, array('script', 'style'), true)) {
                $label = $tag === 'script' && strtolower(Gamb_DOM_Parser::attribute($element, 'type')) === 'application/ld+json'
                    ? 'script JSON-LD' : $tag;
                $fields[$label] = $element->textContent;
            }
            foreach ($fields as $location => $value) {
                if (!preg_match('~^[a-z0-9_:\[\] .-]+$~iD', $location)) { continue; }
                foreach (self::unresolved_reference_kinds($value) as $kind) {
                    $found[$location . ' · ' . $kind] = true;
                    if (count($found) >= 8) { return array_keys($found); }
                }
            }
        }
        return array_keys($found);
    }


    /** Technical references only, not ordinary words in visible editorial text. */
    public static function technical_references(string $data, string $type): array {
        $patterns = array(
            'cms_route' => '~/(?:wp-content|wp-includes|wp-admin|wp-json|wp-sitemap)(?:/|[?"\\x27\\s<.]|$)|(?:^|[/"\\x27])(?:wp-login|wp-cron|wp-config|xmlrpc|admin-ajax|index)\\.php\\b|[?&]rest_route=~i',
            'php_endpoint' => '~(?:https?://[^\\s"\\x27<>]+|/[^\\s"\\x27<>]*)\\.php[0-9]*(?:[?#"\\x27\\s<>]|$)~i',
            'wp_runtime' => '~\\b(?:window\\s*\\.\\s*)?wp\\s*\\.\\s*[a-z_$][a-z0-9_$]*\\b|\\b(?:wpcf7|wpApiSettings|_wpnonce)\\b~i',
            'wp_identity' => '~\\b(?:wp-(?!(?:content|includes|admin|json|sitemap)\b)[a-z0-9_-]+|theme-[a-z0-9_-]+|page-template(?:-[a-z0-9_-]+)?|classic-theme-styles|contact-form-7|GlotPress|WordPress)\\b~i',
        );
        $parts = array();
        if ($type === 'html' || $type === 'svg') {
            // Markup/attributes and technical raw text only. Avoid prose and code examples encoded in text.
            preg_match_all('~<(script|style)\\b(?:[^>"\\x27]|"[^"]*"|\\x27[^\\x27]*\\x27)*>.*?</\\1\\s*>|<[a-zA-Z][^>]*>~is', $data, $tags, PREG_OFFSET_CAPTURE);
            $previous = 0; $line = 0;
            foreach (($tags[0] ?? array()) as $tag) {
                $line += substr_count(substr($data, $previous, $tag[1]-$previous), "\n");
                $parts[] = array($tag[0], $line); $previous = $tag[1];
            }
        } else { $parts[] = array($data, 0); }
        $found = array();
        foreach ($parts as [$part, $offset]) {
            // URLs encoded by JSON and HTML entities are still references.
            $part = str_replace('\\/', '/', html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            foreach ($patterns as $category => $pattern) {
                if (!preg_match_all($pattern, $part, $matches, PREG_OFFSET_CAPTURE)) { continue; }
                $count = count($matches[0]);
                if (!isset($found[$category])) {
                    $found[$category] = array('category'=>$category, 'line'=>$offset + substr_count(substr($part,0,$matches[0][0][1]), "\n") + 1, 'count'=>0,
                        'severity'=>in_array($category,array('cms_route','php_endpoint'),true)?'WARN':'INFO');
                }
                $found[$category]['count'] += $count;
            }
        }
        return array_values($found);
    }

    private static function safe_source(string $source): string {
        if (preg_match('~^https?://~i', $source)) { return (string)(parse_url($source, PHP_URL_PATH) ?: '/'); }
        $source=str_replace('\\','/',$source);
        if (preg_match('~^(?:[A-Za-z]:/|/)~',$source) || str_contains($source,'..')) { return basename($source); }
        return substr((string)preg_replace('/[\x00-\x1f]/','',$source),0,1024);
    }
    public static function record_repair(string $file, int $count): void {
        if ($count > 0 && count(self::$repairs) < 5000) {
            self::$repairs[] = array('file'=>self::safe_source($file),'type'=>'unused_cf7_bundle','removed'=>$count);
        }
    }
    public static function save(bool $success): array {
        $catalog=self::catalog(); $checks=array();
        foreach (self::$controls as $code=>$counts) { $info=$catalog[$code]??array($code,'Controle registrado.','Revise a origem.'); $checks[]=array('code'=>$code,'label'=>$info[0],'description'=>$info[1],'how_to_fix'=>$info[2],'checked'=>$counts['checked'],'failed'=>$counts['failed'],'status'=>$counts['failed']?'error':'ok'); }
        $findings=array_map(static function($finding)use($catalog){$info=$catalog[$finding['code']]??array($finding['code'],'Impedimento no processamento.','Consulte o registro.');return $finding + array('label'=>$info[0],'description'=>$info[1]) + self::guidance($finding['code'],$finding['stage']??'unknown');},self::$findings);
        $report = array('version' => GAMB_STATIC_WP_VERSION, 'checked_at' => gmdate('c'), 'scope'=>self::$scope,'context'=>self::$context,'success' => $success && !self::$findings, 'documents' => self::$documents,'expected_documents'=>self::$expected,'checks'=>$checks,'records'=>self::$records,'repairs'=>self::$repairs,'findings' => $findings,'limitations'=>array('Inspeção do HTML original e/ou final conforme o escopo indicado.','A linha HTML corresponde ao documento examinado naquela etapa. O HTML isolado não identifica a linha do template PHP.','O relatório não executa JavaScript, não é um teste de invasão e não certifica a configuração do host.','Carregamento no navegador, headers HTTP, links de terceiros e alterações feitas por CDN/proxy exigem conferência no destino.'));
        $report['configuration'] = Installation_Checks::configuration_signature();
        update_option(self::REPORT_OPTION, $report, false);
        $option = self::$scope === 'origin' ? self::ORIGIN_OPTION : (self::$scope === 'conversion' ? self::CONVERSION_OPTION : self::PUBLICATION_OPTION);
        update_option($option,$report,false);
        return $report;
    }
    public static function record_unresolved_reference(string $source): void {
        if (!self::control_enabled('unresolved_cms_reference')) { return; }
        $code = 'unresolved_cms_reference';
        $document = self::safe_source($source);
        self::$controls[$code]['checked'] = (self::$controls[$code]['checked'] ?? 0) + 1;
        self::$controls[$code]['failed'] = (self::$controls[$code]['failed'] ?? 0) + 1;
        if (count(self::$records) < 5000) {
            self::$records[] = array('source'=>$document, 'stage'=>'final', 'success'=>false, 'checks'=>1, 'failures'=>array($code));
        }
        if (count(self::$findings) < 100) {
            self::$findings[] = array('severity'=>'CRITICAL', 'code'=>$code, 'source'=>$document, 'stage'=>'final');
        }
    }
    public static function processing_failure(?\Throwable $error = null): void {
        if (!self::$findings || $error !== null) { self::$findings[] = array('severity' => 'CRITICAL', 'code' => 'export_processing_failed', 'source' => 'export'); }
        if ($error && self::$findings) {
            $index = array_key_last(self::$findings);
            $path = str_replace('\\\\', '/', $error->getFile());
            $root = rtrim(str_replace('\\\\', '/', ABSPATH), '/') . '/';
            self::$findings[$index]['php_file'] = str_starts_with($path, $root) ? substr($path, strlen($root)) : basename($path);
            self::$findings[$index]['php_line'] = $error->getLine();
        }
        self::save(false);
    }
    public static function conversion_warning(string $code, string $source, string $cause, string $fix): void {
        if (count(self::$findings) < 100) {
            self::$findings[] = array('severity'=>'WARNING','code'=>$code,'source'=>self::safe_source($source),
                'stage'=>'origin','probable_cause'=>$cause,'how_to_fix'=>$fix);
        }
    }

    public static function capture_failure(string $source): void {
        if (count(self::$findings) < 100) { self::$findings[] = array('severity' => 'CRITICAL', 'code' => 'capture_failed', 'source' => self::safe_source($source)); }
        self::save(false);
    }
    public static function audit_directory(string $directory, string $context = 'export_stage'): array {
        self::begin('publication'); self::$context=$context==='delivered'?'delivered':'export_stage';
        $root = realpath($directory);
        if (!$root || !is_dir($root)) { throw new \RuntimeException('Diretório estático inválido.'); }
        $files=array();
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink() || !$file->isFile() || strtolower($file->getExtension()) !== 'html') { continue; }
            $files[]=$file->getPathname();
        }
        self::begin('publication',count($files)); self::$context=$context==='delivered'?'delivered':'export_stage';
        if (!$files) { self::processing_failure(); throw new \RuntimeException('Nenhum documento HTML encontrado para auditoria.'); }
        foreach ($files as $path) {
            if (class_exists(Operation_Progress::class)) { Operation_Progress::phase('audit',1,1,self::$documents,count($files),'Auditando os documentos da publicação.'); }
            $file=new \SplFileInfo($path);
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            self::assert_safe((string)file_get_contents($file->getPathname()), $relative, 'index.html' === $relative, true, true, $relative);
        }
        // The delivered asset scan uses the same technical categories as conversion.
        $traces = array();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $type = strtolower($file->getExtension());
            if ($file->isLink() || !$file->isFile() || !in_array($type,array('html','css','js','mjs','svg','json'),true) || $file->getSize() > 20971520) { continue; }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root)+1));
            if (!Output_Inventory::permitted($relative) || $relative === 'search-index.json') { continue; }
            $refs = self::technical_references((string)file_get_contents($file->getPathname()), $type);
            if ($refs) { $traces[$relative] = $refs; }
            if (!in_array($type,array('html','svg'),true) && Options::instance()->get('guard_strict_static_html',true)) {
                foreach ($refs as $ref) {
                    if ($ref['severity'] !== 'WARN' || count(self::$findings) >= 100) { continue; }
                    self::$findings[] = array('severity'=>'WARNING','code'=>'technical_endpoint','source'=>self::safe_source($relative),'file'=>self::safe_source($relative),'file_line'=>$ref['line'],'stage'=>'final',
                        'probable_cause'=>'O recurso estático conserva uma referência técnica que pode exigir um serviço dinâmico.',
                        'how_to_fix'=>'Confira a linha indicada e substitua a dependência por recurso público estático ou integração autorizada. Não exponha o WordPress de origem.');
                }
            }
        }
        $report = self::save(true);
        $report['technical_references'] = $traces;
        update_option(self::REPORT_OPTION,$report,false);
        update_option(self::PUBLICATION_OPTION,$report,false);
        return $report;
    }

    public static function mark_pending(): void {
        update_option(self::PENDING_OPTION, gmdate('c'), false);
        if (!wp_next_scheduled('gamb_static_guard_post_update_audit')) { wp_schedule_single_event(time() + 10, 'gamb_static_guard_post_update_audit'); }
    }
    public static function revalidate(): void {
        $probe_urls = Frontend_Policy::capture_probe_urls();
        $phases = count($probe_urls) + 1;
        self::begin('origin', count($probe_urls));
        try {
            foreach ($probe_urls as $kind => $url) {
                Operation_Progress::phase('audit',$kind==='home' ? 1 : 2,$phases,0,1,'Auditando a origem: '.$kind.'.');
                $args = array('timeout' => 25, 'redirection' => 0, 'limit_response_size' => 5242880, 'headers' => array('X-Gamb-Static-Export' => Frontend_Policy::export_context_token()));
                $response = class_exists(Origin_Transport::class)
                    ? Origin_Transport::get($url, $args, 'error' === $kind)
                    : ('error' === $kind ? Frontend_Policy::request_error_capture($url, $args) : wp_remote_get($url, $args));
                if (is_wp_error($response) || !Static_Engine::get_instance()->capture_response_is_valid($url, wp_remote_retrieve_response_code($response), wp_remote_retrieve_header($response, 'x-gamb-static-context'), 'error' === $kind)) { throw new \RuntimeException('Contexto da origem incompatível com a revalidação.'); }
                $html = (string)wp_remote_retrieve_body($response);
                self::assert_safe($html, $url, 'home' === $kind);
                $html = Frontend_Policy::postprocess_html(Gamb_Security_Suite::get_instance()->cloak_html_content($html), $url);
                self::assert_safe($html, $url, 'home' === $kind, true);
            }
            Operation_Progress::phase('audit',$phases,$phases,0,1,'Consolidando os resultados da auditoria.');
            self::save(true);
        } catch (\Throwable $error) {
            if (!self::$findings) { self::$findings[] = array('severity' => 'CRITICAL', 'code' => 'revalidation_failed', 'source' => 'origin'); }
            self::save(false);
        } finally { delete_option(self::PENDING_OPTION); }
    }
}
