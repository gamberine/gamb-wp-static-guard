# Consolidação 5.5.5 — 03/12/2026

Esta revisão reúne o trabalho pendente sem reaplicar versões antigas sobre o código atual.

| Origem | Resultado da auditoria |
| --- | --- |
| `chore/atualizacao-wp-gaepe-d2d4e02` | Ancestral da main; ferramentas e verificações já incorporadas. |
| `chore/auditoria-5.5.4` | Patch de `6df3c26` equivalente ao publicado em `7efe8a6`; armazenamento privado, backup SQL, downloads e manual preservados. |
| `chore/pages-artifact-5.5.4` | Patch de `2115c79` equivalente ao publicado em `c280a64`; envio do artefato Pages v4 preservado. |
| `feat/ajustes-painel-5.5.5` | Alterações pendentes registradas em `149e4ac`: token, marca com versão e área de configuração compacta. |
| `fix/inventario-sem-quebra` | Não possuía patch próprio; correção concluída nesta consolidação, restrita à tabela de arquivos. |
| `codex/homolog-5.5.2` e `release/5.2.0` | Ancestrais da main; nenhuma alteração exclusiva pendente. |
| `fix/backup-pclzip` | Backup PclZip incorporado em 5.4.1; mantida a implementação posterior compatível com PHP 7.4, sem reintroduzir `match`. |
| `codex/release-5.5.2` | Continha somente uma automação fixada em versão antiga. Substituída por `release.yml`, reutilizável por etiqueta, com testes e SHA-256. |
| Limpeza `6693310` | Importada a remoção previamente solicitada dos scripts e aliases temporários. URL canônica, origem assinada e acesso privado preservados. |

## Escopo e limites

O manual oficial continua em `assets/docs/manual.html`. O pacote inclui esse arquivo e o Pages o copia diretamente. Não há uma segunda fonte editorial do manual.

O histórico das branches e os arquivos pendentes foram preservados em cópias de recuperação antes da consolidação. A limpeza de referências ocorre somente após conferência da main, release e publicação do Pages.

O erro genérico `export_processing_failed` registrado em um ambiente Docker não identifica sua causa. Capturas aprovadas em outra instalação não comprovam correção no contêiner. Esta consolidação não declara o ambiente Docker homologado e não altera a configuração de servidores consumidores.

## Validação anterior à publicação

- 456 verificações independentes em PHP 8.3; 487 com a HTML API do WordPress 6.2 e 487 com WordPress 7.1.5.
- Sintaxe de 36 arquivos PHP e dos scripts JavaScript, regressões de token/backup e do modal de acesso privado.
- Seis cenários HTTP do monitor: autorização por IP, método, JSON e cache.
- Chromium com CSS real do WordPress e marcação do inventário: larguras 390, 768 e 1440 pixels, células sem quebra, rolagem por teclado e ausência de overflow na página. Painel de configuração com botão Salvar visível.
- Manual oficial em 390 e 1440 pixels: âncoras, busca, menu móvel e leitura contínua, sem erros JavaScript.
- ZIP determinístico, CRC, SHA-256 e igualdade do manual distribuído com a fonte oficial. Os artefatos de teste ficam fora da distribuição.
