# Endereço local e escolha da apresentação

Em **Destino e endereços**, desative **URL personalizada** para salvar o endereço padrão do WordPress. Para exportar para outro endereço, ative o controle, informe a URL completa e confirme a mudança. Depois confirme o destino.

**O que abrir na URL principal do projeto** oferece:

- **WordPress:** comportamento padrão em instalações novas. A origem dinâmica atende a URL principal. Os arquivos exportados permanecem na pasta configurada.
- **Publicação estática na URL principal:** o WordPress entrega os bytes dos arquivos registrados no manifesto local. Exige destino igual à URL principal da instalação, entrega local e endereços relativos ao domínio ou absolutos. A administração, API, login, cron, preview autorizado do editor e captura assinada da exportação continuam na origem.

O segundo modo não converte a instalação em um host sem PHP: a requisição passa pela inicialização do WordPress para entregar os arquivos. Para um servidor totalmente estático, use o pacote/diretório em um host separado. Nenhuma alteração global de Laragon é necessária para esta apresentação local.

Conclua uma publicação completa na pasta local e use **Ativar entrega estática na URL principal**. O identificador privado da entrega associa os arquivos ao endereço e ao ambiente. A URL principal usa sua última entrega validada enquanto você edita outro destino. Para exportar para outro endereço ou ambiente, use uma pasta própria ou ZIP.

As respostas de arquivos usam os tipos MIME e os headers de publicação já definidos pelo plugin, respeitando preview/homologação e HTTPS. Não há reprocessamento dos bytes de CSS/JS/HTML, preservando a integridade SRI. Somente GET/HEAD são aceitos; caminhos ocultos, travessia, links simbólicos, arquivos não registrados, backups e código de servidor não são entregues por este fluxo. Rotas ausentes usam o 404 exportado, mantendo status 404.

Use **Acesso privado** para conferir o WordPress original. **Restaurar configuração da última entrega completa** recupera os ajustes registrados para retomar a publicação.
