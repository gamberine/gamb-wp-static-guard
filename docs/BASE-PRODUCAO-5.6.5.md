# Base aprovada em produção: 5.6.5

Em 09/12/2026, o usuário confirmou que a versão **5.6.5** está funcionando e aprovada em produção e solicitou sua preservação como backup. Essa aprovação foi informada pelo usuário; este registro não representa uma nova homologação em produção.

## Referência preservada

- Release original: https://github.com/gamberine/gamb-wp-static-guard/releases/tag/v5.6.5
- Etiqueta original: `v5.6.5`.
- Commit: `4208273674ec29b19331896607784f7ba2c1d4f2`.
- Etiqueta de backup: `bkup/5.6.5-producao-2026-12-09`, apontando para o mesmo commit.
- Pacote original: `gamb-wp-static-guard-5.6.5.zip`.
- SHA-256 do pacote: `94780dd51f63a03c61c568d10bb5b70d3aa51a1be4fef2142342d9d32c76e93a`.

A release, sua etiqueta e seus arquivos devem conservar o conteúdo original. A etiqueta de backup identifica essa mesma base, sem publicar uma nova versão.

## Cópia de segurança local

Diretório nesta estação:

`D:\Users\weslley.murta\Documents\Backups\gamb-wp-static-guard\5.6.5-producao-2026-12-09`

- `gamb-wp-static-guard-5.6.5.zip`: pacote instalável baixado da release original.
- `SHA256SUMS`: verificador original publicado com a release.
- `gamb-wp-static-guard-5.6.5.bundle`: histórico Git completo até a base preservada, incluindo as duas etiquetas.

O backup cobre o plugin e seu histórico. Banco de dados, uploads e configurações da instalação não integram esse pacote.

Para recuperar o código em outro diretório, use `git clone --branch v5.6.5 <caminho-do-bundle> <novo-diretorio>`. Para reinstalar o plugin, utilize o ZIP original depois de conferir seu SHA-256 e preparar a instalação de destino.

## Continuidade das alterações

As próximas alterações devem seguir a linha da 5.6.5, preservando os comportamentos aprovados em produção e verificando regressões sobre essa referência. Novas versões devem receber seus próprios commits, etiquetas e pacotes, sem substituir os artefatos preservados.

Conforme `AGENTS.md`, cada tarefa deve validar e registrar somente seus próprios arquivos em commit. Quando houver alteração de funções, campos, menus, estados ou fluxos, deve atualizar também a fonte única do manual público, `assets/docs/manual.html`, e validar sua navegação e leitura responsiva.
