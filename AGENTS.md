# Contrato Operacional do Plugin

Este arquivo define o padrão de trabalho para qualquer agente que alterar este repositório. Ele é o contexto canônico da pasta e deve ser lido antes de modificar código.

## Escopo do projeto

- Repositório: `caslusilver/checkout-tabs-wp-ml-dev`.
- Branch de integração: `develop`.
- Plugin principal: `checkout-tabs-wp-ml.php`.
- Painel de pedidos integrado: `packing-panel-woo-dev/`.
- O usuário deve dar um comando claro antes de iniciar alterações de comportamento no plugin. Diagnóstico e leitura do código podem ser feitos antes disso.
- Não alterar produção, configurações do site ou snippets externos sem autorização explícita.

## Fluxo Git e Pull Request

O fluxo padrão para cada alteração do plugin é uma branch de trabalho com Pull Request para `develop`.

1. Conferir o estado antes de começar:

   ```powershell
   git status --short --branch
   git fetch origin develop
   git log -5 --oneline --decorate
   ```

2. Criar uma branch curta a partir de `develop`, usando o prefixo `codex/`:

   ```powershell
   git switch develop
   git pull --ff-only origin develop
   git switch -c codex/<descricao-curta>
   ```

3. Implementar somente o escopo solicitado. Alterações existentes do usuário devem ser preservadas; nunca usar `git reset --hard` ou `git checkout --` para limpar o diretório.

4. Validar, atualizar a versão quando houver mudança no plugin, criar um commit focado e publicar a branch:

   ```powershell
   git add <arquivos>
   git commit -m "tipo: descricao objetiva"
   git push -u origin codex/<descricao-curta>
   ```

5. Criar o Pull Request com:

   - `base`: `develop`.
   - `head`: a branch `codex/<descricao-curta>`.
   - título curto descrevendo o resultado.
   - corpo com resumo, arquivos/áreas afetadas, validações executadas, versão do plugin e limitações conhecidas.

6. Regra permanente autorizada pelo usuário em 28/11/2026: após implementar e validar o escopo solicitado, abrir o PR e já mesclar em `develop`, sem pedir nova confirmação. Conferir a Action, tag e release do Git Updater. Publicar/alterar a instalação de produção continua exigindo autorização específica; merge em develop não equivale a atualizar o site.

O usuário pode solicitar excepcionalmente um push direto para `develop`. Nesse caso, a instrução explícita prevalece, mas continuam obrigatórios o versionamento, a validação e o relato do commit publicado.

## Autenticação do GitHub

- Usar a variável global `GITHUB_TOKEN` quando ela estiver disponível.
- Nunca imprimir, copiar para o chat, gravar em arquivo ou incluir o token em URL, commit, log ou corpo do PR.
- Preferir manter o token somente em memória durante o comando Git/API.
- Confirmar o resultado do push/PR com hash, branch e URL, sem revelar credenciais.
- Não criar uma nova credencial nem alterar configurações globais do Git sem autorização.

## Versionamento e Git Updater

Toda mudança de comportamento, PHP, JavaScript, CSS, template, configuração ou integração do plugin deve gerar uma nova versão reconhecível pelo Git Updater.

- Atualizar o cabeçalho `Version` em `checkout-tabs-wp-ml.php`.
- Registrar a alteração no topo de `CHANGELOG.md` com a mesma versão.
- Usar incremento de patch para correções e pequenas melhorias, por exemplo `3.2.125` para `3.2.126`.
- Os assets devem continuar recebendo a versão do plugin para invalidar cache do WordPress, Elementor e PWA.
- O cabeçalho do módulo `packing-panel-woo-dev` é auxiliar; a versão oficial é a do plugin principal.
- Alterações apenas documentais, sem código do plugin, não exigem bump de versão.

## Regra de estilização e prioridade

O CSS do plugin deve vencer conflitos do WordPress, Elementor, tema e estilos inline do site quando a interface do plugin exigir aparência estável.

Regra permanente para qualquer entrega: ao definir uma cor, definir também o contraste correspondente explicitamente no componente. Não depender somente da cor herdada do contêiner. Proteger textos, labels (como Buscar/Envio/Aparelho), opções de select, placeholders, botões, seus filhos/ícones e pseudo-elementos contra as cores globais do Elementor, inclusive `-webkit-text-fill-color`. Usar o ID/classe específica do componente e `!important` nas cores críticas; cobrir normal, hover, foco, ativo, selecionado e desabilitado. Validar com CSS conflitante de Elementor/tema carregado depois do asset, antes e após AJAX, sem recolorir o restante do site.

- Sempre escopar os seletores ao contêiner do plugin, como `.painel-empacotamento`, ou ao componente específico.
- Usar especificidade suficiente e `!important` nas propriedades que precisam de prioridade absoluta, principalmente `background-color`, `color`, `border`, `opacity`, `box-shadow` e regras de pseudo-elementos.
- Forçar também o estado `:hover`, `:focus`, `:active` e o ícone interno quando o componente puder ser sobrescrito.
- Não usar seletores globais para corrigir um conflito local e não espalhar `!important` sem necessidade.
- Depois da correção, garantir contraste permanente mesmo sem interação do usuário. O padrão aplicado ao ícone de atualização é:

  ```css
  .painel-empacotamento .ppwoo-refresh-button,
  .painel-empacotamento .ppwoo-refresh-button:hover,
  .painel-empacotamento .ppwoo-refresh-button:focus {
      background-color: #fff !important;
      border: 2px solid #1d2327 !important;
      color: #1d2327 !important;
      opacity: 1 !important;
  }

  .painel-empacotamento .ppwoo-refresh-button .dashicons,
  .painel-empacotamento .ppwoo-refresh-button .dashicons::before {
      color: #1d2327 !important;
      opacity: 1 !important;
  }
  ```

- Preservar as cores e dimensões definidas pelo produto; a prioridade visual não deve destruir responsividade, foco ou legibilidade.
- Verificar desktop, celular, atalho/PWA e páginas com Elementor. Se o CSS for alterado, o bump de versão deve forçar a atualização do asset.

## Padrão de implementação

- Ler o código e os fluxos relacionados antes de editar.
- Reutilizar endpoints, helpers, nonces, capacidades e padrões já existentes.
- Para ações críticas, exigir confirmação explícita do usuário. Um toque simples não deve executar operações irreversíveis; sliders devem voltar ao início quando o gesto for incompleto e disparar o endpoint apenas ao atingir o fim.
- Para polling, evitar chamadas agressivas, impedir requisições sobrepostas, pausar quando a página estiver oculta e preservar a aba/estado visível.
- Regra de ação e consequência: nenhuma atualização automática, atualização AJAX ou substituição de DOM pode apagar dados digitados pelo operador; antes de alterar a interface, capturar e restaurar o estado editável, ou manter a atualização sob demanda e alertar sobre o risco.
- Endpoints AJAX devem validar nonce e capacidade do usuário no servidor, mesmo quando a interface já bloqueia o acesso.
- Nunca registrar dados sensíveis, tokens, CPFs, e-mails completos ou payloads de pagamento em logs de debug.

## Padrão de experiência no checkout

- Revisar o componente inteiro que precisa ficar visível, incluindo sugestões, ajuda e ações dinâmicas, contra a área útil real e o rodapé/teclado. Preservar foco e valores; se não couber, permitir rolagem utilizável. Progresso por etapas só avança com evidência da etapa, nunca por tempo; espera e conclusão devem continuar distinguíveis.

- Em componentes do plugin, as cores próprias e o contraste precisam prevalecer sobre Elementor, tema e estilos inline; escopar regras ao componente, usar `!important` nas propriedades críticas e cobrir hover, foco e ativo.
- Pedidos de confirmação devem permitir corrigir o dado no mesmo diálogo quando isso for viável; ao confirmar, sincronizar o valor corrigido com o campo original e com o checkout antes de continuar.
- Confirmações concluídas antes do login devem sobreviver ao retorno da autenticação durante a sessão, associadas ao valor confirmado; pedir novamente somente se o dado mudar ou expirar.
- Distinguir visualmente “processando” de “concluído”: manter um indicador neutro e bloqueante durante o envio lento, e exibir a animação verde de sucesso apenas depois de uma resposta de sucesso do WooCommerce. Erro deve liberar a tela e permitir nova tentativa.
- Preservar animações e feedback existentes. Antes de removê-los, rastrear seu acionamento e corrigir a integração entre estados.
- Em telas de senha, oferecer mostrar/ocultar com botão acessível, preservando valor e foco e sem registrar o conteúdo. Validar o diálogo completo e seus botões na área visível com teclado aberto, usando VisualViewport/safe areas quando disponíveis; não presumir uma altura fixa de teclado. Simulação responsiva não substitui teste físico iOS/Android/PWA. Aplicar o padrão da seção 3.2 da Plugin Forge V2.3.

## Validação mínima

Executar o que estiver disponível e relatar claramente o que não for possível:

```powershell
node --check <cada-arquivo-js-alterado>
git diff --check
php -l <cada-arquivo-php-alterado>
git status --short --branch
```

Quando houver interface:

- testar toque simples, gesto incompleto e gesto concluído em cada slider;
- confirmar que erros restauram o controle e não duplicam a requisição;
- conferir contraste sem hover/foco e depois de atualização AJAX;
- validar desktop, mobile e PWA;
- reproduzir a ordem real de hooks, markup e scripts do WordPress; HTML pronto antes do script não valida um componente inserido depois. Conferir também inserção/substituição tardia do elemento e fallback quando não existir;
- em fluxos de e-mail, testar o formato real da URL, o destino do primeiro link e a retomada entre abas; conferir se há links de redefinição concorrentes. Sucesso da função/transporte não comprova entrega ao destinatário;
- verificar que a atualização automática não perde a aba, o pedido atual ou campos em edição.

## Integrações futuras

### Rastreabilidade obrigatória dos fluxos

- Antes de alterar uma jornada, confrontar suas ações previstas com os logs recuperáveis: sucesso, falha, cancelamento, alternativa, retorno e navegação. Mapear ação → componente → evento → evidência de teste.
- Correlacionar navegador, endpoint, persistência e retomada por tentativa/operação opaca; distinguir intenção de resultado confirmado. Logs nunca devem bloquear a compra.
- Validar evento emitido → coletor → listas permitidas JS/PHP → armazenamento → cópia/exportação. Ausência no arquivo abre uma lacuna de instrumentação; não prova ausência de erro ou uma causa específica.
- Registrar a versão na emissão/gravação de cada evento e preservá-la no relatório. Distinguir versão da página, versão PHP que recebe/processa e versão que exporta; uma atualização durante a tentativa não pode reclassificar o histórico. Versão ausente em registros antigos permanece desconhecida, sem inferência pela versão instalada hoje.
- Registrar somente estados, códigos, presença/contagens e destinos categorizados; nunca senhas, credenciais/challenges, chaves de recuperação, cookies/tokens, dados bancários ou contatos completos.
- Informar cobertura efetivamente testada e limites de rede/navegação fora dos componentes. Este contrato acompanha a seção 3.1 da Plugin Forge V2.2.

Integrações com API de pagamento, webhooks ou serviços externos seguem o mesmo contrato: diagnóstico primeiro, implementação limitada ao escopo, nonce/capacidade no servidor, logs sem segredo, bump de versão, validação, branch de trabalho e PR para `develop`.

Este contrato é preferível a uma skill externa para este caso porque permanece junto do código e pode ser lido por qualquer agente em qualquer nova conversa aberta nesta pasta.

## Formato do encerramento

Ao concluir uma alteração, informar de forma objetiva:

- o que mudou;
- versão do plugin;
- commit e branch;
- URL do PR, quando houver;
- testes executados e testes impossíveis;
- passo exato para o usuário validar pelo Git Updater/site.
