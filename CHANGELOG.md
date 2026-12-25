# Registro de versões

Este documento distingue a incorporação histórica das novas alterações. As datas correspondem ao registro verificável, sem reconstruir datas de commits inexistentes.

## 6.0.6 - 25/12/2026

- Reconhece o endereço local .test exato com sublinhado somente no loopback HTTP, sem abrir aliases de origem ou alterar validações de produção.

- A tag de publicação sinaliza e direciona ao primeiro impedimento ou alerta; a ativação na raiz orienta corrigir o destino e gerar uma entrega compatível, sem bloquear a conversão para outros destinos.

- Agrupa os menus do ecossistema Gamb em ordem alfabética no final do menu lateral, com faixa identificadora e preservando a ordem dos demais plugins.

- Incorpora Coming Soon como função independente, desligada por padrão, com logo centralizada, modelo responsivo, HTML opcional e switch administrativo com confirmação nos dois sentidos.
- Preserva usuários autenticados, login, painel, captura assinada, configurações e arquivos estáticos; mantém a apresentação anterior ao desativar.
- Consolida as correções das homologações 6.0.6-rc.1 e 6.0.6-rc.2: validação sequencial, diagnóstico localizado, limpeza de dependências órfãs, rastreamento técnico e exclusão de arquivos de desenvolvimento.

## 6.0.6-rc.2 - 25/12/2026

- Remove automaticamente o conjunto reconhecido do Contact Form 7 em páginas sem formulário ou consumidor conhecido, e bibliotecas i18n/hooks comprovadamente sem consumidor detectável, sem alterar o WordPress de origem.
- Rastreia rotas de CMS/PHP, dependências e identificadores técnicos em HTML, CSS, JS, SVG e JSON na conversão e na entrega, com arquivo, linha, categoria e quantidade.
- Exclui configurações de ferramentas de desenvolvimento (Tailwind, PostCSS, ESLint e afins), inclusive nas rotas de recursos tokenizados.
- Mantém bibliotecas compartilhadas e dependências funcionais, preserva licenças e conteúdo editorial e registra o que foi corrigido ou exige revisão.

## 6.0.6-rc.1 - 24/12/2026

- Reúne instalação, origem e entrega em uma validação sequencial e mantém o comando de conversão visível.
- Localiza alertas por página, arquivo de saída e linha identificável. A conversão registra dependências dinâmicas e orienta a correção de formulários.
- Organiza os controles por finalidade e disponibiliza a auditoria do destino após a entrega local reconhecida.

## 6.0.5 - 21/12/2026

- Respeita os controles GUARD desligados na exportação, na limpeza do HTML e na auditoria final.
- Registra recursos ausentes como avisos quando a verificação estrita está desligada e mantém o bloqueio quando ela está ativa.
- Reconhece imagens de fundo em atributos data-* usuais e resolve referências relativas de CSS durante a exportação com camuflagem desligada.
- Corrige a falha de processamento de JavaScript grande preservando avisos legais e aceita a declaração pública padrão de fontes SVG legadas.
- Preserva o carregamento dinâmico do Google Analytics sem gerar SRI remoto fixo e mantém a autorização explícita de hosts externos.
- Atualiza o manual, a apresentação e as regressões dos controles opcionais.

## 6.0.4 - 17/12/2026

- Confere a integridade do CSS e do JavaScript local na auditoria normal do destino, incluindo aliases do manifesto e sem novas requisições.
- Normaliza a URL raiz do índice de busca sem criar uma barra a mais, preservando a página inicial na lista de páginas aprovadas.
- Adiciona uma verificação de dependências em PRs e releases, sem modificar os requisitos de PHP ou WordPress. A entrega é independente da instalação no GAEPE.

## 6.0.2 - 16/12/2026

- Gera SRI SHA-384 para CSS e JavaScript locais sem integridade declarada, após a reescrita dos arquivos, com um cálculo por recurso em cada exportação.
- Acrescenta crossorigin="anonymous" às novas declarações quando necessário e preserva os atributos já presentes na geração padrão.
- Registra avisos quando a etapa SRI não consegue ler um recurso local. As regras de aprovação do inventário continuam protegendo a entrega.
- A auditoria de CSS aceita hashes válidos já declarados e o manual explica as opções de SRI e a conferência dos bytes entregues por HTTP.

## 6.0.1 - 16/12/2026

- Trata msapplication-TileImage como imagem de metadados na conversao e no inventario, preservando o favicon sem publicar uma rota interna.
- Mostra a localizacao das referencias residuais no HTML sem registrar seus valores.

## 6.0.0 - 16/12/2026

- Inventário de páginas e recursos com referências HTML, srcset, CSS, SVG e atributos data-* declarados; aliases /v/ passam a arquivos estáticos com extensão, sem substituição cega de JavaScript ou navegação externa.
- Geração bloqueia recursos obrigatórios ausentes, conteúdo incompatível com o tipo esperado e dependências externas não autorizadas; exclui arquivos privados e preserva a entrega anterior em falhas de geração ou cópia local.
- Conector gera e valida somente o pacote, sem publicar, alterar roteamento, marcar publicação ou enviar notificações; exportações preservam a política existente do servidor.
- Busca exige montagem ou configuração explícita, valida índice e escopo público, resolve resultados relativos ao índice e apresenta dados como texto; metadados sociais existentes acompanham o destino e SRI usa os bytes finais.
- Diagnóstico identifica página, elemento, evidência e severidade, separa impedimentos, avisos e revisão editorial e informa dependências e inline para CSP, sem inventar conteúdo editorial para campos de acessibilidade.
- Espera por entrega válida e erros públicos usam o modelo de erro ou uma página funcional do tema, substituem o conteúdo principal e preservam 403, 404 e 503 reais; recursos e API não recebem páginas HTML como sucesso.
- Manual público e apresentação sincronizados pelo changelog, com validação em duas fixtures independentes e sem incorporar conteúdo ou configuração de instalações reais.
- Integra a base estável 5.6.8, com a consulta de atualizações, a recuperação persistente da entrega local, o transporte HTTPS e a auditoria do HTML.

## 5.6.8 - 16/12/2026

- Mostra a versão instalada e a versão estável do GitHub com comparação semântica no painel. O status da credencial aparece junto dos controles do token.
- Permite buscar atualizações na lista de plugins do WordPress e mostra a ação de instalação quando há uma release mais recente e o usuário tem permissão.
- Corrige a inicialização da conversão, indica a gravidade de cada item do diagnóstico e reforça a sanitização e a auditoria do HTML exportado.
- Usa autoridades certificadoras confiáveis na captura HTTPS, aceita transporte local com prova autenticada nas configurações previstas e atualiza o MU-plugin de proteção da origem.

## 5.6.8-rc.4 - 15/12/2026

- Exibe a gravidade de cada item do diagnóstico em uma etiqueta independente da categoria.

## 5.6.8-rc.3 - 15/12/2026

- Evita erro de JavaScript quando o controle antigo de apresentacao da origem nao existe, preservando os avisos e a inicializacao do botao de conversao.

## 5.6.8-rc.2 - 14/12/2026

- Corrige definitivamente a exibição do botão “⟳ Buscar atualizações” ao lado da versão em Plugins instalados (prioridade 20, pasta realmente instalada via `GAMB_STATIC_WP_FILE`, suporte a administradores mesmo quando `update_plugins` está bloqueado, `data-ajax-url` explícito e exibição imediata de “Atualizar agora” quando há release estável mais recente em cache).
- Resolve `cURL 60` e impedimentos de captura da origem sem nunca desabilitar verificação TLS: `TLS_Trust` consulta automaticamente CAs oficiais do sistema operacional (`GAMB_CA_BUNDLE`, `curl.cainfo`, `openssl.cafile`, `SSL_CERT_FILE`, `/etc/ssl/certs/ca-certificates.crt`, etc.) com `VERIFYPEER=true` e `VERIFYHOST=2`, e `Origin_Transport` realiza loopback local autenticado em `127.0.0.1` exigindo prova criptográfica HMAC-SHA256 por requisição (`X-Gamb-Static-Proof`) quando a origem está atrás de proxy reverso TLS com CA institucional ausente no container.
- Reforça sanitização e auditoria HTML5/WCAG/segurança: elimina barras de fechamento legadas em tags void (`<link>`, `<meta>`), remove comentários internos de CSS inline preservando avisos de licença, corrige `aria-labelledby`/`aria-describedby` com múltiplos IDs, deduplica IDs e garante `lang` e `alt` no DOM, endurece `base-uri 'none'` na CSP estática e bloqueia no auditor esquemas `javascript:`/`vbscript:`, `target="_blank"` sem `noopener`, IDs duplicados, `<html>` sem `lang` e `<img>` sem `alt`.
- Atualiza automaticamente o MU-plugin `gamb-static-origin-shield.php` ao atualizar o plugin e reconhece instalações em qualquer nome de pasta.
- Atualiza e corrige a codificação do manual público (`assets/docs/manual.html`).

## 5.6.8-rc.1 - 14/12/2026

- Adiciona “⟳ Buscar atualizações” ao lado da versão na lista de plugins, sem iniciar a instalação nem alterar as atualizações automáticas. A ação usa a pasta realmente instalada e continua disponível para administradores quando o WordPress permite consultar, mas não instalar.

## 5.6.7 - 14/12/2026

- Permite salvar os ajustes da publicação durante a correção de impedimentos. A ativação na URL principal usa a entrega validada para aquele endereço.
- Encerra operações interrompidas, limita a espera HTTP do painel e oferece cancelamento, limpeza do processamento e restauração dos ajustes da última entrega completa.
- Indica a origem do erro, abre o campo correspondente e solicita novo diagnóstico após alterações relevantes.
- Recupera os arquivos gerenciados anteriores se a gravação da entrega local falhar.

## 5.6.6 - 09/12/2026

- Unifica o HSTS da origem HTTPS, do Apache e do arquivo `_headers` com `max-age=31536000; includeSubDomains`, corrigindo a pol?tica permissiva identificada pelo scanner. Preserva a emiss?o HTTPS da origem e do Apache, sem adicionar `preload`.
- A auditoria defensiva sinaliza a aus?ncia de `includeSubDomains`, dura??o insuficiente e diretivas semelhantes ou malformadas, em vez de aprovar somente o prazo.
- Documenta a necessidade de reexportar entregas existentes e conferir o cabe?alho efetivo no servidor, CDN ou proxy. N?o altera automaticamente sites publicados nem configura??es de infraestrutura.

## 5.6.5 - 04/12/2026

- Perfil confiável preserva filtros GET para páginas incluídas, ícones SVG e endereços mais longos de recursos do exportador, sem aceitar scripts inline, formulários de envio, PHP ou regras de servidor.

## 5.6.4 - 04/12/2026

- Perfil opcional de importação para pacotes estáticos confiáveis com scripts locais, imagens, fontes e documentos; mantém o perfil passivo como padrão e não publica PHP nem regras de servidor. Exige capacidade de instalar plugins e publicar HTML sem filtragem.

## 5.6.3 - 04/12/2026

- Recuperação por ZIP de entrega HTML/CSS da mesma URL e ambiente: validação sem gravação pública, publicação separada pelo administrador e preservação de entregas válidas. O processo não consulta a origem WordPress nem afrouxa HTTPS.

## 5.6.2.6 - 04/12/2026

- Exibe a orientacao da pasta de publicacao antes do campo e o resultado da validacao em uma etiqueta de estado abaixo dos botoes.
- Distingue as tres acoes por cor e confirma a pasta validada com um icone no campo, sem reaproveitar respostas de caminhos editados.

## 5.6.2.5 - 04/12/2026

- Preserva o JavaScript de bibliotecas na entrega relativa no mesmo endereco.
- Preserva a ordem original dos scripts quando a pagina tem codigo inline.

## 5.6.2.4 - 04/12/2026

- Preserva o endpoint oficial rotativo do Turnstile na exportacao, sem fixar um hash que invalidaria o widget apos atualizacoes.
- Erros de integridade identificam o host e o status HTTP, sem divulgar parametros de URL.

- Tokeniza URLs HTTP legadas de arquivos do mesmo site HTTPS.
- Relata categorias de referencias residuais sem expor URLs.

- Resolve tema com espacos codificados e as referencias estaticas do MediaElement.

## 5.6.2.1 - 04/12/2026

- Corrige o falso positivo de erro PHP em seletores CSS, como .btn-warning:hover.
- Mantem o bloqueio de mensagens PHP reais, incluindo rotulos formatados em HTML.

## 5.6.2 — 04/12/2026

- Mantém o WordPress na URL principal de instalações novas até existir uma entrega estática local válida e a troca ser confirmada.
- Modelo 404 personalizado opcional e desmarcado por padrão; mantém escolhas salvas e distingue respostas 200, redirecionamentos e falta de confirmação da captura.
- Campos que podem bloquear a publicação sinalizados; o motivo aparece no campo quando houver impedimento identificado. O auditor permanece ativo.
- Switch de pausa com orientação em foco ou hover, liberado após uma entrega local completa e válida; reativação preservada.
- Atualizações do plugin em STATIC/Conversão, Registro de atividades em Análises e os nomes Auditoria HTML WordPress e Auditoria HTML estático.
- Ajustes pontuais de alinhamento da lixeira do token e da ajuda de Escopo da Conversão.

## 5.6.1 — 03/12/2026

- Entrega e ambiente com opções descritas em linguagem direta, explicações visíveis e resumo contextual.
- Controles da pasta aparecem somente para entrega neste servidor; o caminho é preservado ao alternar para ZIP.
- Orientação imediata para combinações incompatíveis com a apresentação estática e distinção entre indexação e acesso privado.
- Manual oficial, ajuda dos campos e metadados atualizados.

## 5.6.0 — 03/12/2026

- Destino e endereços abre primeiro e exige confirmação antes de conversões manuais, agendadas ou pela API.
- Switch com confirmação e autosave para URL padrão/personalizada; acesso privado simplificado no box de endereço.
- Pausa reversível das funções do plugin com confirmação, estado independente e aviso administrativo.
- Salvar configuração habilitado e destacado por alterações, preservando edições concorrentes e falhas de gravação.
- Regressões de autorização, persistência, cancelamento, autosave isolado e interface responsiva.

## 5.5.5 — 03/12/2026

- Estado do token GitHub em etiqueta, campo compacto e remoção confirmada pelo painel.
- Número da versão integrado à marca e sincronizado pelo empacotamento.
- Área administrativa compacta com o botão Salvar configuração visível nas abas editáveis.

- Inventário em uma linha por célula, com rolagem horizontal e foco visível.
- Removidos os scripts e aliases de compartilhamento temporário; preservados URL canônica, publicação estática e acesso privado administrativo.
- Publicação de releases por etiquetas, com testes e conferência SHA-256.

## 5.5.4 — 02/12/2026

- Armazenamento privado configurável para arquivos de trabalho, backups e ZIPs, separado do destino público.
- Backups SQL limitados ao prefixo do WordPress e auditoria da origem sem redirecionamentos assinados.
- Validação de nomes e caminhos em downloads, arquivo ZIP produzido a partir de uma única relação de arquivos e exclusão de artefatos da distribuição.
- Manual oficial e apresentação atualizados. Compatibilidade com WordPress 6.2+ e PHP 7.4+.

## 5.5.3 - 2026-12-01

- Preserva os ajustes visuais do usuário no painel e nos controles de acesso privado ao WordPress.
- Simplifica a frase de apresentação para Publicação estática e segurança do site.
- Distribui a rota curta do monitor, o diagnóstico do IP avaliado e as orientações detalhadas para impedimentos.
- Atualiza a referência do manual e da distribuição para 5.5.3.

## 5.5.2 - 2026-11-30

- Monitor com URL dinâmica `/monitor-version`, preservando a autorização por IP e as rotas compatíveis.
- Painel distingue IP da conexão e IP avaliado, explica IP privado versus público e orienta sobre proxies.
- Impedimentos mostram documento, etapa, causa provável e correção, incluindo possíveis falhas do Static Guard e responsabilidade não determinada.
- Manual público atualizado na fonte única, com regressões HTTP e de auditoria.

## 5.5.1 - 2026-11-26

- Gravação atômica com repetição limitada do estado de compartilhamento no Windows.
- Estado privado independente das opções de exportação: workers antigos não reativam um acesso revogado.
- Uma leitura de estado por requisição, evitando contenção e mistura de origens durante parar/reiniciar.
- Manual esclarece URL canônica estável, isolamento de cookies e Host preservado no proxy online.

## 5.5.0 - 2026-11-26

- Estático como padrão para novos perfis; URL canônica salva separada das origens temporárias autorizadas.
- Acesso original privado, desativado por padrão, com confirmação, sessão administrativa, nonce, expiração de uma hora e aviso fixo.
- Destino e endereços reorganizado em endereço completo, validação privada e entrega; bloqueio de domínio ancestral preservado.
- Scripts de compartilhamento LAN e cadastro opcional de origem HTTPS sem alterar home/siteurl ou outros projetos.
- Corrige cabeçalho de cache inválido que causava HTTP 500 no front autenticado.
- Manual, testes de isolamento de origem e controles de acesso atualizados; correções 5.4.1 incorporadas.

## 5.4.1 - 2026-11-25

- Restaurar a compatibilidade com PHP 7.4 e incluir essa vers?o na matriz de CI.

- Reorganizar o painel de destino, manter a ação de salvar disponível e vincular alertas às abas de diagnóstico e auditoria.
- Usar a URL da instalação como base do destino padrão, bloquear o domínio pai e impedir caminhos acima da instalação no mesmo host. Exigir HTTPS em destinos externos.

- Usar o PclZip do WordPress com zlib para o backup de banco, tema e extensões quando a extensão ZIP do PHP estiver indisponível.
- Atualizar o diagnóstico para indicar o suporte ao backup completo. O backup apenas do banco continua disponível em SQL sem ZIP nativo.

## 5.4.0 - 2026-11-24

- Adicionar a aba Auditoria com verificações defensivas de leitura da última entrega local e de até quatro URLs derivadas do destino salvo, sem redirecionamentos ou entrada de URLs arbitrárias.
- Separar publicação, exportação e servidor; registrar esperado, observado, correção, quatro estados e referência parcial ao ASVS 5.0.0.
- Conferir canonical/robots, SRI de CSS local, MIME/nosniff de PDF/DOCX, referências internas, arquivos indevidos e headers; preservar análise local quando o host não responde e não presumir existência de WAF.
- Consultar somente avaliações/relatórios existentes do Tenable WAS, vinculados ao alvo/ambiente, com chaves somente no servidor; preservar o resultado local em falhas de integração. Cymulate permanece pendente, sem chamadas.
- Permitir escolher no admin WordPress ou publicação estática na URL principal, com facilitador do endereço local, entrega vinculada a destino/ambiente, admin/API/captura preservados e nenhum ajuste global de servidor.
- Consolidar os históricos equivalentes das branches antigas sem reintroduzir código já substituído; manter proteção da main e validações obrigatórias.

## 5.3.0 - 2026-11-24

- Separar configurações e evidências em Análises e auditoria, com relatórios independentes da origem e publicação, controles executados, documentos, correções e downloads administrativos protegidos.
- Explicar os alertas STATIC e distinguir unidades processadas do inventário físico, com localização, paginação e links públicos permitidos.
- Destacar dependências e navegação externa, limites de inspeção e providências; acrescentar ajuda e exemplos aos campos.
- Verificar e criar explicitamente pastas dedicadas, reutilizando a validação da entrega e bloqueando caminhos protegidos, atalhos e marcadores de aplicação.
- Disponibilizar endereço público persistente e manual simplificado, sem dados operacionais, na origem e na exportação.
- Exibir as datas dos relatórios no fuso configurado no WordPress, identificado na interface; preservar timestamps ISO nos dados.
- Incluir correções de canonical absoluta, reescrita de origem, preview/noindex, SRI final, CORS e MIME de anexos, mantendo tokens e tratamento dos recursos.
- Incluir pausa/continuação cooperativa da mesma sincronização, cabeçalho de progresso compacto e área fixa com rolagem interna responsiva.

## 5.2.0 - 2026-11-23

- Substituir os rótulos fixos de STATIC e GUARD por estados derivados do diagnóstico e da auditoria, com tratamento de impedimentos, alertas, ausência de verificação e revalidação pendente.
- Atualizar as badges no HTML inicial e na consulta de estado após operações, sem alterar as permissões administrativas ou executar diagnósticos durante a leitura.
- Carregar somente os estilos do menu lateral em todas as telas administrativas e manter os estilos e scripts do painel restritos ao seu contexto.
- Padronizar os controles Baixar e Excluir dos backups, com espaçamento de 8 px, alinhamento e quebra de linha, preservando a confirmação de exclusão.
- Incorporar os ajustes locais do painel e tornar o cabeçalho responsivo com CSS próprio, sem depender de classes Bootstrap ausentes.
- Restringir as regras do menu ao próprio plugin e eliminar sua duplicação na folha do painel.

## 5.1.1 - 2026-11-19

- Corrigir a composição das consultas de progresso quando a base REST utiliza `?rest_route=`, preservando os parâmetros da rota e do identificador da operação.
- Validar a navegação, a execução e o percentual no navegador contra os endpoints nativos em modo de links permanentes simples, sem alterar a configuração do site consumidor.

## 5.1.0 - 2026-11-19

- Integrar o monitor da versão WordPress, com configuração de IPs exatos e proxies confiáveis, normalização IPv4/IPv6 e resposta JSON protegida contra cache.
- Preservar as rotas de compatibilidade do monitor 3.3.2 quando habilitado; manter o recurso desabilitado e sem IPs institucionais nos padrões da distribuição.
- Incorporar as alterações locais da folha de estilos e converter os botões laterais em abas navegáveis, com seleção, hover e foco nativo preservado.
- Adotar três accordions exclusivos, etiquetas compactas para HTML/ZIP e Blindado e monitor de revisão e destino da publicação.
- Acrescentar acesso direto às releases do GitHub no cabeçalho do painel.
- Registrar progresso por etapas e unidades no servidor, com barra persistente, percentual no título, retomada após recarregamento, recusa de concorrência e identificação de falhas.
- Instrumentar publicação, configuração, diagnóstico, consulta de atualizações, auditoria e backups; preservar a retenção das seis cópias mais recentes.
- Ampliar regressões de IP, proxy, execução concorrente, repetição de pedidos, interrupções e sincronização editorial.

## 5.0.1 - 2026-11-18

- Incorporar o ajuste visual existente na instalação consumidora ao menu administrativo: alinhamento do ícone, opacidade, espaçamento e identificação do item.
- Reorganizar a folha de estilos para manutenção, preservando as regras anteriores do painel.
- Atualizar os metadados de distribuição e disponibilizar pacote instalável com resumo SHA-256 próprio.

## 5.0.0 - 2026-11-16

- Requerer PHP 8.1 e adotar strict_types em todos os arquivos PHP distribuídos.
- Introduzir parser HTML5 no PHP 8.4 e alternativa DOMDocument com mb_encode_numericentity, preservando Unicode em scripts e estilos.
- Auditar buffer original e pacote final contra vazamentos, código bruto, credenciais, shortcodes configurados e contexto 404 acidental na Home.
- Sanitizar padrões de classes, estilos, variáveis nativas, comentários, regras especulativas e pontuação textual, com whitelist explícita de estilos.
- Calcular SRI externo HTTPS com cache de sete dias, preconnect, noopener, noreferrer e defer local.
- Restringir display_errors no escopo de captura e registrar avisos sem mensagens potencialmente sensíveis.
- Integrar GitHub Releases ao atualizador nativo, com cache de doze horas, modal de versão, token AES-256-GCM ou constante e download validado sem vazamento do PAT nos redirecionamentos.
- Normalizar diretório extraído, invalidar SRI e agendar revalidação após atualizações.
- Distribuir bin/audit-static.php e ampliar a matriz PHP 8.1, 8.2, 8.3 e 8.4.

## 4.2.0 - 2026-11-13

- Extrair as correções reutilizáveis do consumidor e documentar a matriz de portabilidade e os limites de automação.
- Acrescentar diagnóstico inicial e reexecução administrativa, com inventário de dependências externas em HTML e CSS local.
- Distinguir links de navegação das dependências; omitir credenciais e parâmetros de URLs persistidas.
- Oferecer modelo 404 de apoio para temas clássicos sem modelo próprio, preservando temas de blocos e modelos de outras extensões.
- Completar canonical ausente da Home exportada e assegurar noindex sem canonical no documento de erro.
- Calcular SRI de estilos e scripts tokenizados sobre os arquivos finais da exportação.
- Oferecer bloqueio opcional de publicação com dependências externas identificadas ou inspeção incompleta.
- Ampliar regressões e testar a HTML API oficial do WordPress 6.2 e da distribuição estável corrente.
- Atualizar o metadado de versão da instalação sem reaplicar o perfil nem sobrescrever configurações.

## 4.1.2 - 2026-11-13

- Recusar captura da Home com HTTP incorreto ou contexto de erro, confirmando is_front_page e is_404 na origem por cabeçalho solicitado com assinatura.
- Exigir HTTP 404 real para o documento de erro e distinguir sua captura das páginas normais.
- Acrescentar error404 e variações nativas de pesquisa e arquivo à limpeza opcional das classes do corpo.
- Acrescentar regressões para Home, soft 404, documento de erro e classes próprias do consumidor.

## 4.1.1 - 2026-11-13

- Preservar avisos de licença e direitos autorais nas bibliotecas CSS e JavaScript publicadas.
- Manter a remoção de comentários internos e de referências de mapa de código.
- Acrescentar regressões para preservação de avisos legais.

## 4.1.0 - 2026-11-13

- Barra lateral com duas caixas recolhíveis separadas: STATIC/Conversão - HTML/ZIP e GUARD/Segurança - Blindado.
- Caixa de escopo independente, seletor com seta, nomenclatura solicitada, explicações e comando Converter & Publicar Agora.
- Primeira publicação obrigatoriamente completa, validada também no servidor; liberação dos demais escopos após entrega bem-sucedida.
- Gerenciador de backups com listagem, download, exclusão autorizada e retenção das seis cópias mais recentes.
- Exclusão restrita aos arquivos reconhecidos dentro da pasta de backup, sem seguir links simbólicos.
- Regressões adicionais para escopo inicial e retenção.

## 4.0.0 - 2026-11-13

### Alterações de compatibilidade

- Namespace `GambWPStaticGuard`, API `gamb-wp-static-guard/v1`, página administrativa, configuração e domínio de tradução próprios.
- Migração única da configuração anterior, com preservação da origem e dos valores existentes. Integrações PHP e clientes de API precisam adotar os identificadores novos.
- Índice de pesquisa renomeado para `search-index.json`.
- Remoção da desativação automática de extensões de terceiros e da geração automática de SQL na ativação.

### Segurança e operação

- Lista permitida de recursos públicos aplicada à resolução de tokens e à materialização de arquivos. Código de servidor, dumps, arquivos ocultos e diretórios de backup são rejeitados.
- Validação final de HTML, remoção de regras especulativas e comentários de origem, com interrupção da entrega em referências internas residuais.
- Painel com validação de entrada, autorização administrativa e renderização de mensagens por APIs DOM.
- Downloads administrativos sem saída anterior ao arquivo binário e com validação de diretório e nome.
- Perfil preservado nas atualizações; módulo auxiliar condicionado à ativação do plugin principal.
- Controles de estilos e classes optativos para não pressupor a arquitetura do tema consumidor.
- Documentação, testes independentes, integração contínua e geração de pacotes com SHA-256.

## 3.0.1 - incorporação registrada em 2026-11-13

Sete arquivos diferem da base preservada 3.0.0. O levantamento está em `docs/INCORPORATION.json`.

- Correção de expressões regulares que comprometiam HTML e JavaScript.
- Correção de saída binária contaminada por bytes anteriores.
- Reescrita de caminhos em subpastas e permalinks com controlador PHP.
- Inclusão de tokens já presentes nas respostas da origem e de dependências CSS.
- Descoberta de paginação, geração de erro 404 e pesquisa local.
- Validação de destino, concorrência, gravação e entrega, sem retorno indevido de sucesso.
- Manifesto de arquivos gerados e empacotamento estático com alternativa à extensão ZIP.

## 3.0.0 - base preservada

Importação da instalação anterior, cuja identificação interna informava 12/11/2026. O registro não implica validação de todas as funcionalidades então anunciadas. Esta versão é mantida exclusivamente para rastreabilidade.
