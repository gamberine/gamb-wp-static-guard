=== Gamb WP Static Guard ===
Contributors: gamberine
Tags: static-site, export, security, local-search
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 6.0.6-rc.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Exportação estática, publicação local, pesquisa no navegador e controles de exposição para WordPress.

== Descrição ==

O plugin gera páginas HTML e recursos públicos a partir de uma origem WordPress.
A entrega pode ser realizada em diretório local dedicado ou em arquivo ZIP.
O painel administrativo, a API, o namespace PHP e o índice de pesquisa possuem
identificadores próprios do Gamb WP Static Guard.

Endereços opacos não substituem autenticação ou autorização. A saída estática não
executa funções PHP da origem. A ferramenta não constitui certificação integral
de segurança ou acessibilidade.

== Instalação ==

Instale o pacote oficial da versão, confira seu SHA-256, ative o plugin e configure
o destino no menu Gamb Static Guard. Utilize Site completo para gerar páginas HTML.
Somente recursos do tema produz apenas CSS, JavaScript, fontes e imagens do tema.

== Operação ==

A atualização automática depende do agendador do WordPress. Os controles de remoção
de estilos e classes exigem validação prévia das dependências do tema. Cópias de
segurança não abrangem uploads nem a instalação completa; a restauração é manual.

Repositório, documentação e versões:
https://github.com/gamberine/gamb-wp-static-guard

== Registro de versões ==

= 6.0.5 =
* Respeita os controles GUARD desligados na exportação, na limpeza do HTML e na auditoria final.
* Registra recursos ausentes como avisos quando a verificação estrita está desligada e mantém o bloqueio quando ela está ativa.
* Reconhece imagens de fundo em atributos data-* usuais e resolve referências relativas de CSS durante a exportação com camuflagem desligada.
* Corrige a falha de processamento de JavaScript grande preservando avisos legais e aceita a declaração pública padrão de fontes SVG legadas.
* Preserva o carregamento dinâmico do Google Analytics sem gerar SRI remoto fixo e mantém a autorização explícita de hosts externos.
* Atualiza o manual, a apresentação e as regressões dos controles opcionais.

= 6.0.5 =
* Confere SRI de CSS e JavaScript locais na auditoria do destino, sem requisições novas.
* Preserva a página inicial no índice de busca da publicação na raiz.

= 6.0.2 =
* Gera SRI SHA-384 para CSS e JavaScript locais sem integridade declarada, após o tratamento final dos arquivos, com cache por exportação.
* Preserva os atributos existentes na geração padrão e registra avisos de leitura na etapa SRI.

= 6.0.1 =
* Reescreve o metadado da imagem do favicon para a entrega estatica, sem desligar a auditoria.

= 6.0.0 =
Inventário e validação autônoma da saída, aliases estáticos com tipo, recuperação da entrega local, modo conector somente pacote, busca explícita, metadados por destino e páginas de erro no layout disponível do tema.


= 5.6.2 =
Mantém o WordPress no ar até uma primeira entrega estática válida. O modelo
404 personalizado é opcional e começa desmarcado em instalações novas.
Campos com impedimentos, switch de pausa e navegação do painel revisados.

= 5.6.1 =
Entrega e ambiente com opções explicadas, resumo da configuração e orientações
para pasta, ZIP, links e finalidade da publicação. Preserva as configurações.

= 5.6.0 =
Destino confirmado antes da conversão. URL padrão/personalizada com trava,
confirmação e autosave. Pausa temporária do plugin com confirmação. Aviso e
botão Salvar destacados em qualquer alteração pendente.

= 5.5.5 =
Painel de atualizações com identificação do token e remoção confirmada. A marca
mostra a versão e o botão Salvar fica visível nas telas de configuração.
Inventário sem quebra de linhas e com rolagem horizontal. Removidos os scripts
de compartilhamento temporário; publicação e acesso privado preservados.

= 5.5.4 =
Armazenamento privado configurável para backups, arquivos de trabalho e ZIPs.
Escopo de backup SQL restrito ao prefixo da instalação. Ajustes de segurança
na auditoria, downloads e empacotamento. Manual e apresentação atualizados.

= 5.5.3 =
* Preserva os ajustes visuais do painel e do acesso privado ao WordPress.
* Monitor com endereço curto, diagnóstico de IP e impedimentos detalhados.
* Simplifica a descrição do painel e atualiza o manual.

= 5.5.2 =
* Corrige concorrência no estado de compartilhamento ao parar e reiniciar no Windows.

= 5.5.0 =
* Estático principal, origens LAN isoladas e acesso WP privado com confirmação e expiração.
* Destinos simplificados, scripts de compartilhamento e manual atualizados.

= 5.4.1 =
* Reorganiza os controles administrativos e abre a aba correspondente a cada alerta.
* Usa a instalação como base do destino padrão e exige HTTPS para destinos externos.
Backup de banco, tema e extensões com PclZip do WordPress e zlib quando
ZIP nativo estiver indisponível. Diagnóstico atualizado.

= 5.4.0 =
Auditoria defensiva da entrega e do destino, referência parcial ao OWASP ASVS,
relatórios existentes do Tenable WAS e Cymulate pendente. Apresentação configurável
de WordPress ou estático na URL principal, sem modificar a configuração global do host.

= 5.3.0 =
Área de análises e auditoria detalhada, inventário, verificação/criação segura de pasta,
ajuda em todos os campos e manual público simplificado. Horários exibidos no fuso
do WordPress. Canonical, preview, SRI e anexos revisados; pausa e retomada da
sincronização e área administrativa fixa com rolagem interna.

= 5.2.0 =
Badges dinâmicas de diagnóstico e auditoria, estilos do menu em todo o painel,
controles de backup padronizados e cabeçalho responsivo sem dependência de Bootstrap.

= 5.1.1 =
Compatibilidade das consultas de progresso com links permanentes simples e
parâmetros REST no formato ?rest_route=.

= 5.1.0 =
Monitor da versão WordPress integrado, listas de IPs e proxies configuráveis,
abas no painel, accordion exclusivo, etiquetas de publicação e progresso
persistente por etapas com percentual no título da aba.

= 5.0.1 =
Incorporação do ajuste visual do menu administrativo: alinhamento do ícone,
opacidade, espaçamento e identificação do item. Folha de estilos reorganizada
para manutenção, preservando as regras existentes.

= 5.0.0 =
Suíte de sanitização e auditoria CRITICAL, parser PHP 8.1 a 8.4, SRI externo,
atualização nativa via GitHub Releases e revalidação após atualizações.
Requisito mínimo alterado para PHP 8.1; DOM e mbstring no parser legado.

= 4.2.0 =
Diagnóstico de instalação, inventário de dependências, 404 de apoio, canonical
da Home exportada e SRI dos recursos locais tokenizados finais. Bloqueio opcional
de publicação com dependências externas identificadas ou inspeção incompleta.

= 4.1.2 =
Validação do status e do contexto WordPress da captura da Home e do documento
de erro 404. Classes nativas de erro, pesquisa e arquivo removidas da publicação.

= 4.1.1 =
Preservação dos avisos de licença e direitos autorais das bibliotecas publicadas.

= 4.1.0 =
Barra lateral com caixas separadas para STATIC e GUARD, escopo independente,
primeira publicação completa obrigatória e retenção dos seis backups mais recentes.

= 4.0.0 =
Identidade independente, migração de configurações, API própria, validação de
HTML e restrição dos tipos de arquivo que podem ser resolvidos ou exportados.

= 3.0.1 =
Correções operacionais de renderização, tokenização, caminhos, publicação e pesquisa.

= 3.0.0 =
Base histórica da instalação preservada.
