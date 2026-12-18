# Regra de dependências e release

O Static Guard não adiciona nem eleva dependências de produção por padrão. Isso inclui pacotes, bibliotecas empacotadas, mínimos de PHP/WordPress, extensões e serviços de rede que se tornem necessários para instalar, ativar ou operar o plugin. Uma integração opcional não pode alterar o comportamento padrão sem rede ou credenciais.

A exceção requer **duas verificações independentes**: (1) necessidade, alternativas sem dependência, impacto, licenças e procedência; (2) validação no ambiente isolado, incluindo mínimos suportados, indisponibilidade do serviço e rollback. Anexe as duas evidências ao PR e obtenha **aprovação explícita de Weslley** para a mudança concreta. O gate padrão permanece bloqueado até que um mantenedor autorizado trate a exceção por procedimento administrativo protegido e registrado; comentários, arquivos, rótulos ou marcadores do próprio PR não autorizam exceções. Proteja a branch com o check obrigatório e revisão do proprietário para mudanças de workflow ou do gate.

O check compara com a base do PR: metadados de pacotes e arquivos em vendor/node_modules, declarações de mínimos e plugins exigidos, verificações/símbolos de extensões e indícios estáticos de rede. Pode sinalizar refatoração legítima ou integração opcional; não infere obrigatoriedade, destinos construídos dinamicamente, código copiado para caminhos alternativos nem todas as APIs. Ausência de alerta não substitui revisão do diff e teste de funcionamento sem novas dependências.

**Release não implica instalação no GAEPE.** Autorize a release com evidências de build e homologação isolada; instalação ou atualização no GAEPE é uma operação separada e exige instrução própria.
