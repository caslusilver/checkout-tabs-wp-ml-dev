# Autenticação e recuperação no checkout — 3.4.56

## Continuidade, e-mail e limpeza de testes — 3.4.56

Mapa detalhado de origem, limites e critérios em [checkout-3456-test-map.md](checkout-3456-test-map.md). O log geral confirma três respostas de sucesso após 19h54, mas não registra a navegação relatada à Home nem comprova entrega/recusa de email. Esta correção não declara uma causa externa como resolvida sem nova execução real.

- Login/senha e criação da conta final enviam `checkout-final`; após sucesso o servidor devolve o destino explícito, priorizado pelo cliente sobre configurações auxiliares. Um recibo opaco HttpOnly, Secure em HTTPS e SameSite=Lax dura 120 s e exige a mesma conta já autenticada. Em GET na Home com carrinho ativo corrige o destino uma vez; outros caminhos, usuário diferente, visitante, expiração e carrinho vazio não são redirecionados. Não autentica, recupera senha, modifica carrinho nem dá permissão de pedido. O recibo é consumido no footer do checkout renderizado, para não desaparecer antes de hooks tardios de redirecionamento. `CHECKOUT_RETURN_ARMED/ARRIVED/REPAIRED` registram a fronteira. Se um terceiro redirecionar antes de o endpoint concluir, a origem ainda precisa ser observada; não desabilitar hooks externos indiscriminadamente.
- Depois da recuperação delegada à aba do email, o servidor mantém `purchase_elsewhere` mesmo após consumir o handoff. Na aba antiga, só título e mensagem ficam visíveis, sem reenvio/conferência; a intenção automática local é desarmada e o preenchimento preservado. Broadcast continua apenas um aviso para consultar o servidor, nunca uma prova de login. Não fecha abas criadas pelo usuário.
- Contagem no servidor por hash privado do email e navegador, expira após 15 minutos sem solicitação. Esperas: 25/35/45 s e 60 s nas seguintes. Cooldown não conta outro envio; existência da conta não altera a resposta pública. O número identifica uma solicitação, não a entrega. Os limites gerais por IP/minuto continuam ativos. Não existe um bloqueio por ter testado durante a tarde inteira. Transporte, provedor e caixa postal são fronteiras distintas. O timeout da solicitação sobe de 15 para 40 s; não há reenvio automático. Usar sempre o link mais recente.
- O log geral de debug passa a receber eventos seguros de autenticação/transporte, com versão e operação, além do CRM. O coletor espelha apenas detalhes permitidos ao logger existente; o servidor usa lista própria de razões/estados. Contatos, senhas, chaves e conteúdo de email não são escritos.
- Enquadramento considera todos os rodapés que intersectam a viewport. A folga do grupo do email passa de 5 a 17 px, incluindo sugestões e ajuda; se não couber, mantém rolagem acessível. O teste contém dois rodapés para evitar validar apenas o primeiro.
- CRM: no detalhe, selecionar execuções (até 50 por ação) e “Limpar logs selecionados”; no atendimento, “Limpar todos os logs”; em lote, selecionar atendimentos e escolher “Limpar logs das execuções”. Exige admin+nonce+POST e confirmação. A prévia fixa o último ID de evento a remover; eventos posteriores sobrevivem. Transação cria recibo `EXECUTION_LOGS_CLEARED` e remove os detalhes antigos, mantendo o resultado de erro para métricas. Falha reverte. Não apaga contatos, resumos de tentativas, pedido, pagamento, vínculo Pix, status comercial nem histórico de outras pessoas. A limpeza detalhada é irreversível após confirmação; o recibo permanece pequeno no relatório.

Mantidos: elegibilidade atual do acesso rápido, Pix, anel aprovado e validações de revisão/frete/pagamento. Modelo do anel permanece em `assets/js/preparing-checkout.js`, `assets/css/preparing-checkout.css` e na prévia aprovada `progresso-checkout-previa.html` da pasta de visualizações desta conversa.

Validação: contratos PHP/Node de retorno, privacidade, cooldown e limpeza; transporte/email/WordPress simulados. Navegador local com conta nova/login, destino de checkout a partir de interface embutida na Home, diálogo antigo visível sem ações, intenção preservada/desarmada, contraste hostil, viewport móvel, seleção/limpeza e conclusão normal. SQL de limpeza validado por contrato de queries/rollback em fixture; não foi executado em MySQL de uma instalação real. Nova execução física no sandbox deve confirmar o responsável por eventual redirecionamento e o recebimento do email.

## Anel aprovado, reenvio e espaço do e-mail — 3.4.55

Origem: relato do operador após testar 3.4.54 no sandbox e aprovação explícita da prévia interativa nesta conversa. O fluxo funcional anterior foi mantido. Esta versão altera apresentação e espera de reenvio; não promete resolver entrega de e-mail nem muda o botão Pix aprovado.

O anel cobre a recuperação de senha e sua continuação de compra. Os quatro marcos concluídos são autenticação após senha salva, restauração protegida da compra, revisão pronta e resposta de sucesso com redirecionamento do WooCommerce. Antes do primeiro marco fica vazio. Cada marco ocupa um quarto do anel; isso representa etapas, não percentual do tempo restante. Durante rede/processamento lento, o brilho se move perto da ponta, sem aumentar o preenchimento. Resultado final vem do listener nativo já existente; mantém o sucesso verde e redirecionamento. Sem novo polling, endpoint ou atraso artificial. Em caminhos que exigem revisão manual, as proteções existentes devolvem os controles.

- `CHK_AUTH_PROCESSING_STAGE` usa `reason` fixo: `saving`, `authenticated`, `restored`, `review`, `ordered`. Na página de autenticação, o coletor prefixa `AUTH_`. Registro e exportação usam as listas permitidas existentes; nenhum dado de senha, e-mail, chave ou pagamento é acrescentado.
- Reenvio: prazo de 25 s no servidor e botão, incluindo restauração do prazo da sessão. O prazo restante retornado pelo servidor prevalece. Limites adicionais de segurança permanecem; não há envio automático. Aceitação pelo transporte continua diferente de entrega na caixa postal.
- E-mail: mede o grupo real do formulário, sugestões dinâmicas e ajuda. Reserva 5 px após o grupo acima do rodapé/limite visível, quando couber. Quebra de linha, autofill, filtro de domínios e pan/resize da VisualViewport recalculam o enquadramento. Se o grupo exceder toda a área útil, mantém o campo acessível e permite rolar.
- Plugin Forge local V2.4: revisão do grupo completo, contratos nativos, responsáveis por estados assíncronos e evidência exportada. Referência condicional `references/ux-execution.md`; regras anteriores preservadas. Valores de 5 px e 25 s pertencem a este produto.

Validação local: PHP nativo simulado, anel e resposta Woo por `triggerHandler` no formulário; sucesso/erro/cancelamento/mudança de total e convite sem duplicação; progresso não avança por tempo, movimento reduzido e contraste com CSS tardio. Formulário real com sugestões em 320/390/411 px; recuperação em 320/390/411/1280 px com viewport reduzida/deslocada. Serviços de e-mail, criação de chave, pedido e geometria do teclado físico são simulados: validar iOS/Android/PWA no sandbox após atualizar.

## Execução 63 — último gesto após senha e convite, 3.4.54

Fonte: `63 recuperacao-14-2026-12-01.json` e transcrição em `fb9d6598-b753-4798-8e7b-3182add5dee1/Texto colado.txt`, com complemento explícito do operador nesta conversa. Exportador 3.4.53, histórico misto: os dois testes mais recentes usam 3.4.52 e 3.4.53. Ambos registram `REVIEW_CHECKED` com `review_ready`, métodos/total/carrinho/termos iguais e `autoSubmit=true`. Pedidos #7075 às 18:40:33 e #7076 às 18:50:41 (Brasília). Isso confirma a efetividade da comparação corrigida em 3.4.52 para essas execuções; criação não confirma pagamento. Houve primeiro envio de recuperação aceito pelo transporte `mail` em ambos, consistente com a chegada de primeira relatada. Não calcular latência subtraindo relógios navegador/servidor.

### Escopo e sequência

O operador aprovou o Pix e pediu somente o refinamento da recuperação: o último envio de senha deve levar ao convite opcional e à conclusão já solicitada, evitando controles intermediários expostos e outra confirmação do pedido. O comentário de subtotal/frete da transcrição permanece sugestão, sem mudança nesta versão.

1. Salvar a nova senha valida o mesmo endpoint/prova nativos. A interface fica coberta em branco, texto azul e um único spinner, sem campos/links de fundo acionáveis por toque ou teclado.
2. Mantém o refresh técnico necessário para reconhecer a nova sessão e obter nonces próprios. A página autenticada já é renderizada com a cobertura; não expõe os botões de retomada enquanto inicializa.
3. O endpoint protegido existente restaura o rascunho. Só com termos e intenção anterior de finalizar, a recuperação chama o adaptador atual de acesso rápido. O footer/config de convite só é habilitado nessa página quando o handoff assinado pertence à conta autenticada; `ctwpml_password=reset` sozinho não libera cadastro.
4. O contexto de registro decide elegibilidade. Quando há convite, libera a cobertura para a pessoa ativar ou continuar sem ativar. Cadastro aceito usa o mesmo motor, feedback breve e callback atual; cancelamento/erro permitem continuar sem ativar. Sem suporte/convite elegível, segue pelo callback existente. Não cadastrar chave automaticamente.
5. O callback guarda somente a confirmação visual de que esse convite já foi tratado e retoma a cobertura/navegação. No checkout, esse indicador impede repetir o convite opcional. Não autentica, muda preço ou dispensa validação: o servidor ainda exige conta/dono, assinatura do carrinho, total/moeda, cupons, método de frete/pagamento, política e intenção prévia de uso único.
6. A revisão nativa pronta libera a chamada atual de confirmação automaticamente uma vez. Durante o envio, a cobertura continua neutra para essa recuperação; o sucesso verde e obrigado existentes continuam sob resultado nativo. Conta nova e login sem recuperação conservam o convite no checkout.

Não foram retiradas validações nem adicionadas pausas artificiais. A rede, cálculo de frete e processamento Woo continuam com seus tempos reais. A melhoria elimina o gesto e o convite duplicados e evita a aparência de tela parada à espera de clique. Não há percentual fictício de progresso nem reenvio automático de pedido após timeout.

### Contestação e rastreabilidade

| Caminho | Componente / evidência |
| --- | --- |
| Senha aceita → sessão nova → rascunho | Endpoint/nonce nativos e logs de recuperação existentes; cobertura `CHK_AUTH_PROCESSING_SHOWN/RELEASED`. |
| Convite na recuperação autenticada | `AUTH_RESET_PURCHASE_INVITE_START/SHOWN/COMPLETE`; `checked` só indica convite tratado, sem prova de chave. |
| Registro, recusa ou falha/cancelamento | Eventos `CHK_PASSKEY_*` do adaptador agora usam o coletor da recuperação quando não existe estado do checkout. Nunca registrar credenciais ou senha. |
| Total/seleção diferente ou AJAX recusado | `REVIEW_CHECKED/REVALIDATED`, libera cobertura para conferência e não envia pedido automaticamente. |
| Tempo excedido antes do envio | Até 60 s de cobertura por documento; `CHK_AUTH_PROCESSING_TIMEOUT`, devolve controles e cancela continuação atrasada. Espera do gate continua limitada; requisição nativa de pedido mantém seu próprio tratamento. |
| Callback de recuperação termina durante pedido | Liberação com dono `auth` não pode apagar a cobertura do dono `checkout`; handler temporário de clique é retirado antes do acionamento automático. |

`passkeyInviteHandled/passwordRecovery` são indicadores locais de apresentação. Endpoints e registro continuam autenticados; indicadores não autorizam compra. `inert` é restaurado ao estado anterior dos elementos, sem desabilitar/limpar valores de formulário ou perder o rascunho. A compra não depende dos logs. Pipeline JS → servidor → export administrativo exercita os novos eventos, sem contatos, tokens, senha ou payload bancário. Na página de senha, o coletor existente prefixa eventos CHK com AUTH: por exemplo `AUTH_CHK_PASSKEY_ENROLL_SHOWN` e `AUTH_CHK_AUTH_PROCESSING_TIMEOUT`; essa normalização também é conferida no teste de exportação. O convite da recuperação usa superfície opaca e contraste protegido para não expor os controles de retomada por trás.

### Verificação e próximo teste

Browser 390/1280 usando markup/respostas PHP, scripts de recuperação/adaptador e continuação reais com transporte WebAuthn/Woo isolado: cobertura/foco, convite antes da volta, ativar, recusar, cancelar autorização, confirmação automática única, preço realmente alterado e retomada recusada; testa também tempo excedido e passagem de propriedade do overlay. Suites anteriores de recuperação, transferência, chaves e loaders continuam sendo verificadas. Screenshots de convite e processamento inspecionados. Esses testes não são registro de chave real, envio de e-mail, criação de pedido ou teste físico iOS/Android/PWA.

Atualizar pelo Git Updater para 3.4.54 e repetir a recuperação após Confirmar compra: salvar senha → processamento → ativar/recusar acesso rápido → processamento → resultado do pedido, sem voltar a clicar em Confirmar. Repetir com cadastro e recusa da chave. Divergência real devolve a revisão. Validar também login comum sem recuperação, que deve manter o convite onde já funcionava. Rollback 3.4.53, sem migração; instalação do site não é atualizada pelo agente.

## Pix aprovado — Cartão com ação, 3.4.53

Após a prévia, o operador autorizou explicitamente “Pode implementar o cartão com ação”, limitando a alteração ao design do botão Pix e pedindo uma sombra muito leve. Essa decisão substitui a pendência visual registrada nas versões anteriores; não autoriza alterar regras de pagamento.

O renderer mantém `.ctwpml-payment-option[data-method="pix"]` e o handler delegado atual. O botão nativo `type="button"` contém corpo branco com o ícone Pix existente e faixa azul “Continuar com Pix”/seta. Sombra `0 2px 8px rgba(18,43,74,.10)` destaca sem mudar a composição do checkout. Disponibilidade, bloqueio/reentrada, escolha do gateway, preparo da revisão, cupom e demais meios permanecem no mesmo fluxo. O grupo permite desenhar a sombra, sem recortar o foco. CSS qualificado pelo overlay define fundo, texto, preenchimento WebKit e ícone também sob hover/foco/ativo/desabilitado; foco visível e movimento reduzido existentes preservados.

Validação local: renderer e CSS reais em viewport mobile/desktop, teclado Enter/Espaço e toque, handler de Pix extraído do código atual com dependências isoladas, bloqueio de duplo acionamento e retorno de falha, cupom/visibilidade e substituição de DOM. CSS conflitante carregado depois do asset e inspeção por screenshot. Não faz pedido real nem testa gateway/site/iOS/Android/PWA físicos. Atualizar pelo Git Updater para 3.4.53 e conferir a etapa Pagamento; todo o cartão deve avançar uma vez para a revisão com Pix, mantendo a opção de cupom. Rollback 3.4.52, sem migração.

## Execução 58 — correção 3.4.52

Fonte local: `58 recuperacao-14-2026-12-01.json`, exportador 3.4.51, SHA256 `019f6bc73a336d65566f1ee87003e65d77f6218a5b19fc4006dd78e73a4c5e7f`. A transcrição anexada em `a12da85f-8d2b-4168-ac65-81a5889f6b9a/Texto colado.txt` é idêntica à origem da execução 53, já registrada; não é nova aprovação do visual do Pix. Não copiar contatos, tokens ou rascunhos do export para o repositório.

Os eventos mais recentes são de 3.4.51. iOS criou #7073 às 17:35:08 e Android #7074 às 17:45:06 (Brasília), sem outra criação nessas execuções. Criação do pedido não confirma pagamento. Em ambos, a restauração inicial tinha diferença somente no componente frete; produtos, desconto, taxas e tarifas conferiam. Após o gate nativo restaurar a revisão, todos os totais conferiram, mas `AUTH_RESET_PURCHASE_REVIEW_CHECKED` recusou continuar com `selection_changed`.

### Causa reproduzida e ajuste

`CTWPML_Password_Purchase::resume` comparava `chosen_payment_method` do Woo com `selectedPaymentMethod` da apresentação. O segundo é `pix`, mas `WooHost.matchGatewayId` resolve esse alias para o ID real do gateway antes de selecionar o input nativo. A fixture anterior usava literalmente `pix` dos dois lados e não exercitava essa fronteira. Alterar a fixture para um ID nativo distinto reproduziu a falha antes da correção. O export antigo não separa frete de pagamento na seleção; o erro de comparação no código está demonstrado, mas uma divergência adicional de método nesses testes continua não observável no arquivo antigo.

A revalidação agora compara o ID nativo da sessão capturada no servidor com o ID nativo atual, exigindo que o original não esteja vazio. Não faz correspondência aproximada por nome, não escolhe outro gateway e não aceita ausência dos dois lados como igualdade. Revisão nativa, conta/dono, cookie assinado, nonce/origem, carrinho, total/moeda, frete, cupons, política e intenção anterior permanecem obrigatórios. A intenção automática continua de uso único; revisão manual permanece quando algo realmente mudou ou a seleção original não está disponível.

| Caminho | Evidência / validação |
| --- | --- |
| Frete provisório volta ao mesmo valor; UI `pix` e ID nativo diferentes | Fixture PHP reproduz a restauração e permite a intenção anterior uma vez; browser usa resposta do PHP real no gate/handler existente. |
| Frete muda de método mantendo o preço | Recusa; `sameShippingMethod=false` e `samePaymentMethod=true`. |
| Pagamento muda ou desaparece | Recusa; `samePaymentMethod=false`. Seleção original ausente indica `hasPaymentSnapshot=false`. |
| Preço realmente muda, replay, sessão/conta errada, nonce inválido, corrida ou clique manual | Guardas anteriores preservadas nas suítes existentes; não cria pedido de teste real. |
| Diagnóstico até o export | Os três booleanos passam pelas listas permitidas JS/PHP e pela cópia administrativa na fixture; gateway/payload arbitrários são descartados. |

### O que o teste já permite afirmar

Há eventos de escolha do domínio Hotmail, igualdade/diferença de senhas e chat oculto, consistentes com as funções 3.4.51. iOS solicitou o e-mail uma vez; Android registrou primeiro envio e reenvio. Todos tiveram `transport_accepted` e transporte `mail`; isso confirma aceitação pelo transporte da hospedagem, sem provar chegada à caixa nem explicar atraso. Não alterar o envio nem presumir influência de aba anônima com esse arquivo. `browserMode=unknown` permanece correto quando o teste não declara o modo.

### Próximo teste / rollback

Atualizar pelo Git Updater para 3.4.52, recarregar e repetir a recuperação após clicar em Confirmar compra. Com revisão igual, esperar `REVIEW_CHECKED` com `sameShippingMethod=true`, `samePaymentMethod=true`, `autoSubmit=true`, seguido de `CHK_AUTH_RESUME_AUTO_CONTINUE` e do fluxo atual de convite opcional/chamada Woo. Se recusar, os booleanos indicarão qual seleção mudou ou faltou. Nenhum novo clique de confirmação deve ser necessário para a retomada por si; validações existentes e erros reais continuam disponíveis. Não dispensar convite opcional nem inventar aprovação bancária.

Validação local não substitui teste físico de iOS/Android/PWA, entrega de e-mail ou gateway instalado. Rollback 3.4.51, sem migração. Pix segue apenas em prévia para aprovação explícita; nenhuma mudança visual do pagamento nesta versão.

## Refinamento após execução 53 — 3.4.51

Fontes: `53  recuperacao-14-2026-12-01.json` e transcrição anexada em `2ab7971b-1448-4030-b6b5-ebfa3fd0328a/Texto colado.txt`. O relatório confirma os dois testes em 3.4.50 e exportador 3.4.50. Android terminou no pedido #7071 às 16:50:42; iOS no #7072 às 17:00:35 (Brasília). Primeiro envio aceito em ambos, transporte **mail** (envio da hospedagem), consistente com chegada de primeira relatada pelo operador. Os olhos e os termos preservados têm eventos recuperáveis. `browserMode=unknown/modeSource=unknown` indica ausência de declaração; não é falha nem inferência de modo privado. O relato de link inválido ao encaminhar pelo WhatsApp não basta para atribuir ao destinatário a invalidação: links válidos e redefinição concluída foram observados depois.

### Continuação após recuperar acesso

As duas execuções tinham `sameCart=true`, `termsPreserved=true`, mas `sameTotal=false`. A regra anterior bloqueava a continuação antes que o checkout terminasse de reconstruir a revisão. O valor exato e a origem dessa diferença não estão no export antigo; não tratar a causa como demonstrada.

Agora o fluxo preserva somente a intenção explícita de **Confirmar compra** já registrada. A prova nativa de redefinição/autenticação vincula a mesma conta/rascunho, inclusive em outro contexto de navegador. Não cria pedido por abrir o link ou entrar pela área de conta sem intenção anterior. Se a reconstrução já conferir, a continuação existente espera endereço, frete, pagamento e totais prontos. Se o total inicial estiver diferente, aguarda o mesmo gate e pede uma revalidação ao endpoint protegido existente: POST, nonce autenticado, origem, cookie assinado, conta, dono da transferência, assinatura do carrinho, revisão da política, moeda/total, frete, pagamento e cupons. O servidor consome a intenção automática uma vez. Replay não duplica envio; clicar manualmente enquanto a resposta está em andamento cancela a automação.

Quando os dados continuam iguais, o clique é encaminhado ao handler atual de confirmação, preservando o convite opcional de chave e a tela verde somente após sucesso do WooCommerce. Mudança real de preço/seleção/política/carrinho, ausência de aceite/intenção, outra sessão/dono, timeout ou recusa mantêm a alternativa manual. Não forçar o valor antigo nem ignorar o gate. A espera local é limitada a 45 segundos, sem polling HTTP de autorização; a revalidação é única quando a revisão fica pronta.

`AUTH_RESET_PURCHASE_REVIEW_CHECKED`, `CHK_AUTH_RESUME_REVALIDATE/REVALIDATED` e `CHK_AUTH_RESUME_AUTO_CONTINUE/STOPPED` distinguem cada fase. Comparações `sameShippingTotal`, `sameProductsTotal`, `sameDiscountTotal`, `sameTaxTotal`, `sameFeeTotal` complementam total/itens/termos nas duas listas permitidas. São booleanos; componente desconhecido fica ausente. Não exportar os valores pessoais do carrinho nem o rascunho privado. Isso permitirá saber se a diferença persiste após a reidratação e qual componente mudou, sem adivinhar pela ordem dos cliques.

### Campos e e-mail

Retirada a rolagem própria da faixa de senhas: a área completa rola quando necessário e o envio permanece acessível. Os campos têm 5 px de respiro para o contorno não ficar colado/cortado. Confirmação vazia/em preenchimento fica neutra; igualdade válida fica verde, diferença concluída fica vermelha com texto e aria-invalid. Alterar a primeira senha revalida a confirmação. Cor não é o único sinal. Logs registram só estado/campo, nunca senha.

Após `@`, Gmail/Hotmail/Outlook aparecem como botões de preenchimento explícito. Mantém o trecho anterior ao arroba, filtra o domínio já digitado e dispara input/change para reaproveitar sincronização e validação existentes. Não troca Hotmail por Outlook automaticamente: são endereços diferentes. E-mail completo e domínio personalizado permanecem livres; não há consulta de conta nova nem escrita no carrinho nessa escolha. Script delegado funciona após substituição de formulário. `CHK_EMAIL_DOMAIN_SELECTED` contém só o nome do provedor.

### Chatwoot

Em **Checkout Tabs ML → Chat**, a opção **Ocultar Chatwoot durante o checkout e a recuperação de senha** vem desativada. Usa a Settings API/permissões existentes; salvar e recarregar a página aplica a escolha. Quando ativa, asset antecipado configura hideMessageBubble, usa o SDK oficial ao receber chatwoot:ready e fecha a janela/oculta a bolha. CSS usa seletores do widget com classe exclusiva da página como contenção visual para SDK tardio. Não altera conversa, cookie, credencial, instalação ou plugin externo; nenhuma ação de envio. Home, obrigado, editor e outras páginas não recebem a adaptação. Não exige fork/download de um plugin para uma capacidade já oferecida pelo SDK.

Referências oficiais consultadas: [guia SDK](https://www.chatwoot.com/hc/user-guide/articles/1677587234-how-to-send-additional-user-information-to-chatwoot-using-sdk), [SDK e toggleBubbleVisibility](https://github.com/chatwoot/chatwoot/blob/develop/app/javascript/entrypoints/sdk.js) e [estrutura do iframe](https://github.com/chatwoot/chatwoot/blob/develop/app/javascript/sdk/IFrameHelper.js). Compatibilidade da instalação real deve ser conferida no sandbox; testes locais usam SDK simulado.

### Validação e próximo teste

Suítes PHP de prova/transferência, recuperação, CRM e escopo do Chat; testes Node/DOM de domínio, SDK tardio, gate/continuação, recusa e clique manual concorrente; browser com markup/JS reais, viewport curto, cores de igualdade, sugestões, respiro e regressões de recuperação. A autorização de retomada no teste de navegador usa as respostas do PHP real em fixture de prova nativa, sem criar pedido. Não substitui teste físico iOS/Android/PWA nem valida o serviço de e-mail ou SDK instalado.

Atualizar para 3.4.51 e recarregar checkout/Recuperação. Testar `nome@` e escolher o domínio correto; na nova senha testar confirmação diferente e depois igual, com teclado aberto. Recuperar uma compra que já teve Confirmar clicado: se a revisão nativa estiver igual, deve prosseguir para o convite opcional e fluxo final; mudança real continuará manual, com motivo nos novos eventos. Para ocultar o chat, ativar a opção na aba Chat e conferir checkout e obrigado. Pix permanece com o comportamento anterior: duas alternativas visuais estão apenas na prévia desta conversa, aguardando escolha do operador. Rollback 3.4.50, sem migração de banco.

## Comparação iOS 3.4.48 / Android 3.4.49 — entrega 3.4.50

Fontes: `exc 47 ios recuperacao-14-2026-12-01.json` e `exc android 48 recuperacao-14-2026-12-01.json`, com a transcrição dos três percursos. Os nomes dos arquivos não definem a versão: os eventos confirmam dois percursos iOS/Safari na 3.4.48 e um Android/Chrome na 3.4.49. Relato de aba privada/normal é informação do operador, não detecção do código antigo.

| Percurso | Solicitação e resultado | Retomada | Resultado |
| --- | --- | --- | --- |
| iOS, primeiro teste | 15:18:36, 15:19:29, 15:20:41; todos transport_accepted, 81–88 ms na chamada nativa | mesma identidade de itens, total diferente, termos preservados; outro contexto autenticado | pedido #7068 às 15:21:55 |
| iOS, segundo teste | 15:23:50, 15:24:40, 15:25:11; todos transport_accepted, 82–109 ms | mesma identidade de itens, total diferente, termos preservados; outro contexto autenticado | pedido #7069 às 15:27:06 |
| Android | 16:14:15; first_request/transport_accepted, 83 ms | mesma identidade de itens, total diferente, termos preservados; mesma sessão | pedido #7070 às 16:16:48 |

Horários de Brasília em 01/12/2026. Os resultados confirmam a restauração do aceite e a autenticação nativa; a diferença de total mantém conferência manual. A percepção de que somente o terceiro e-mail apareceu no Outlook é válida como relato, mas os seis envios do iOS chegaram ao transporte e as requisições tiveram respostas de sucesso. Não foi reproduzida falha de geração nem existe evidência de causalidade da aba privada. Alterações da 3.4.48/49 não mudaram a lógica nativa de envio; não há fundamento para reverter por dispositivo ou fazer reenvios automáticos que invalidariam links. O diagnóstico termina no retorno do transporte; rastrear rejeição/atraso na caixa postal exige logs da hospedagem/provedor. Registros genéricos de erro externo em frontend.min.js continuam sem mensagem suficiente para atribuir causa; os fluxos prosseguiram.

### Interface e contrato implementados

- Olho nos dois campos de definição e na alternativa de senha da própria recuperação: type=button, aria-controls/pressed/label, foco e seleção preservados; novo clique mascara. Ocultar página e resetar formulário mascaram novamente. O valor não é copiado para atributo, diagnóstico ou armazenamento.
- VisualViewport fornece largura/altura/offset; sem API há fallback ao viewport de layout. O diálogo considera a caixa completa, alinhada ao topo no celular; conteúdo pode rolar internamente e ações ficam acessíveis. A página de nova senha reduz espaçamentos quando necessário, mantém envio e permite rolar os campos; nenhum campo é apagado/recriado no resize. Após solicitar o e-mail, o teclado é liberado.
- AUTH_RESET_PASSWORD_VISIBILITY informa somente campo/estado; AUTH_RESET_VIEWPORT informa dimensões arredondadas e origem visual/layout, com deduplicação. Não interpreta automaticamente redução como prova de teclado aberto ou aba privada.
- AUTH_RESET_MAIL_RESULT acrescenta mailTransport observado em phpmailer_init somente para a mensagem de recuperação corrente. O callback não modifica PHPMailer, cabeçalhos ou envio e é retirado ao terminar; transporte delegado/suprimido pode ficar unknown. Nunca registrar host, usuário SMTP, destinatário ou corpo. Aceitação continua sem comprovar entrega.
- Em testes, abrir o checkout com `?ctwpml_test_mode=normal` ou `?ctwpml_test_mode=private` registra browserMode e modeSource=declared nos eventos daquele tab. O marcador persiste só no sessionStorage da aba; `?ctwpml_test_mode=unknown` limpa a declaração. Em outro contexto que não herdou essa informação fica unknown. Não é certificação nem autenticação, não gera coleta adicional e não muda compra/login. Não sondar APIs de armazenamento para afirmar anonimato.

### Validação e repetição

Testes com markup PHP e JS reais, transporte simulado e CSS hostil: 320/390/411/1280; área visível 360 px com offset, ações, campos, contraste, fechamento, cooldown, mostrar/ocultar, máscaras por reset/ocultação, retorno ao tamanho normal e ausência de VisualViewport. Regressões de recuperação/retomada entre abas, nonce/política e compra única continuam obrigatórias. Simulação não comprova Safari/Chrome físico, gerenciador de senhas, PWA instalado ou entrega de e-mail real.

Atualizar pelo Git Updater para 3.4.50 e recarregar checkout **e Central de Recuperação**. O JSON Android recebido já contém versões nos eventos do servidor, mas ainda usa o cabeçalho anterior de relatório, compatível com a interface exportadora antiga aberta antes da atualização. Uma nova exportação deve conter exporter_versions/plugin_versions/executions. Usar o parâmetro de modo só para anotar o teste, aceitar os termos, pedir um e-mail e conferir o olho/ações acima do teclado. Se o primeiro e-mail não chegar, guardar o export e consultar o log de envio da hospedagem/provedor no horário correspondente. Esta entrega não declara resolvida a entrega no Outlook. Rollback: 3.4.49, sem migração.

Referências: [wp_mail_succeeded](https://developer.wordpress.org/reference/hooks/wp_mail_succeeded/), [phpmailer_init](https://developer.wordpress.org/reference/hooks/phpmailer_init/), [VisualViewport](https://developer.mozilla.org/en-US/docs/Web/API/VisualViewport) e [proteção do modo privado no Chrome](https://blog.google/company-news/outreach-and-initiatives/google-news-initiative/protecting-private-browsing-chrome/).

## Retomada pelo link fora da aba privada — 3.4.47

O operador confirmou que o teste exc39 ocorreu em aba anônima. Na3.4.46 houve redefinição/login aceitos, `sameBrowser:false`, retorno manual para um checkout sem estado da aba e, após navegar novamente, criação de um pedido. Também houve duas recusas `InvalidStateError` ao tentar cadastrar chave; não houve `REGISTER_SUCCESS`. A simulação preservava as credenciais reais. O comportamento real validou a recuperação e abriu a melhoria aprovada: recuperar a etapa, não somente os campos.

### Contrato implementado

- Antes do envio do e-mail, `password-purchase.php` guarda por30minutos um rascunho do carrinho/sessão Woo e do snapshot limitado da revisão. Produtos, quantidades, preços e cupons vêm do servidor; o JSON do navegador só fornece estado visual/contato permitido. Não recebe senha/chave/cookie de sessão no rascunho e não copia o objeto de produto. Campos de cliente são limitados a faturamento/entrega.
- O parâmetro da URL sozinho não concede acesso. O WordPress precisa validar e consumir a chave nativa e autenticar a conta correspondente; o plugin emite então um cookie assinado, HttpOnly, Secure, SameSite=Lax. A retomada exige esse vínculo, login correto, POST, nonce renovado e origem local.
- Após salvar a senha, a tela renova a sessão e retoma automaticamente o checkout na revisão final, inclusive sem cookies/sessionStorage da aba anônima original. Não precisa repetir endereço/frete/Pix. Login recusado por política reutiliza o formulário existente; ao autenticar, passa pela mesma retomada.
- No contexto compartilhado, a intenção anterior só continua automaticamente depois que o botão e as validações reais estão prontos; para ao trocar etapa/seleção ou perder a aceitação dos termos. Não repete POST por timeout. Em contexto isolado há uma confirmação final na revisão restaurada: possuir a chave prova a conta, mas não autoriza uma compra desconhecida sem revisão naquele contexto.
- Se existir outro carrinho, nenhuma substituição silenciosa: mostrar a escolha explícita para retomar a compra deste link. Conferir novamente a revisão do carrinho ao confirmar. Quantidade/preço alterado exige revisão manual. Reenvio/reload não multiplica itens.
- Reconstituir pelo `add_to_cart`/validações nativas e produtos atuais, revalidar cupons e totais, conservar a regra/validade da oferta de recuperação. Bloquear carrinho/endereço/conta da origem alterados. Falha recupera o carrinho/sessão de destino; não faz restauração de produto removido. O carrinho persistente não recebe estados parciais durante a reconstrução.
- A trava por fluxo serializa transferência e criação de pedido. Outro contexto não pode usar uma compra já transferida; repetição depois de criar pedido aponta ao pedido existente em vez de criar outro. Ao criar pedido, apagar dados do rascunho e manter só controle técnico por24horas. Novo produto adicionado intencionalmente libera o marcador anterior.
- A confirmação de telefone válida é reutilizada, vinculada ao número; correção posterior invalida o reconhecimento normal. O convite de passkey fica para a ação final, sem competir com a recuperação. `InvalidStateError` informa chave já existente sem fabricar cadastro ou autenticação; continuar sem ativar permanece disponível.
- Novo link nativo válido descarta um vínculo antigo de retomada no navegador. Não alterar recuperação global, SMTP, plugins externos, shortcode ou configurações da instalação.

### Ação → evento → teste

| Ação | Componente/evento recuperável | Evidência isolada |
| --- | --- | --- |
| Pedir e-mail na revisão | `capture`, `AUTH_RESET_PURCHASE_SAVED` | Snapshot nativo e JSON limitado; produto/preço do navegador ignorados. |
| Validar/resetar senha | `finish`, `AUTH_RESET_PURCHASE_VERIFIED` | Contrato nativo, cookie assinado só após prova, conta/nonce/origem/expiração. |
| Retomar em outro contexto | `resume`, `AUTH_RESET_PURCHASE_RESTORED`, `…NAVIGATION` | Edge390/1280 com contextos independentes e sem storage clonado; revisão, frete, Pix e complemento restaurados. |
| Outro carrinho/estado novo | `…CONFLICT`, `…REJECTED` com motivo tipado | Preservar destino sem confirmação; recusar revisão antiga, origem removida/alterada e produto indisponível. |
| Esperar validações/continuar | `CHK_AUTH_RESUME_AUTO_CONTINUE/STOPPED`, `…ELSEWHERE` | Esperar prontidão real, uma continuação, cancelar por seleção diferente; aba original não disputa retomada. |
| Criar/repetir pedido | `…ORDERED/ORDER_BLOCKED` | Trava, proprietário, pedido existente, rascunho descartado e nova compra deliberada permitida. |

Correlação da tentativa é conservada após consumir a chave, na página intermediária, sessão Woo e checkout restaurado. O teste do coletor confirma `AUTH_RESET_PURCHASE_RESTORED` com operação, `sameBrowser:false`, `autoSubmit:false` e motivo atravessando sanitização/armazenamento/exportação administrativos. Não registrar o rascunho, tokens, credenciais ou contatos nos logs.

Validação: suítes PHP de retomada/recuperação e regressões de conta, captcha, migração, cupons/passkeys; testes Node de restauração/readiness e exportação; navegador com PHP/JS reais e APIs nativas/transporte simulados. Não constitui teste de SMTP, Safari/iOS físico, PWA instalado nem compra real. O próximo teste do operador deve usar um e-mail novo na3.4.47, abrir fora da aba privada e conferir retorno automático à revisão, um único pedido e logs correlacionados.

Rollback desta entrega: artefato3.4.46, sem restaurar banco. Os novos vínculos são temporários e a versão anterior não os consulta. Não reinstalar a3.4.43 para desfazer somente a retomada.

## Link principal, reenvio e retorno entre abas — 3.4.46

No export `exc 35 recuperacao-14-2026-12-01.json`, a3.4.45 abriu o diálogo e processou duas solicitações (operações distintas). A aba original continuou consultando o estado, mas não houve `AUTH_RESET_LINK_RESULT` nem `AUTH_RESET_SAVE_RESULT` da interface do plugin. O relato do operador confirma que o link recebido abriu a página nativa. “sent” nesse histórico indicava retorno da função; não comprova entrega na caixa postal nem identifica qual das mensagens chegou.

Causa reproduzida: o formato atual do WordPress é `wp-login.php?login=…&key=…&action=rp&wp_lang=…`. O código procurava a ordem `action/key/login`; ao não encontrar, acrescentava outra URL, deixando a nativa em primeiro lugar. O teste anterior também simulava a ordem antiga e só conferia a presença do parâmetro no texto, sem exigir que o primeiro/único link fosse do checkout. O teste corrigido falhou antes do reparo.

Agora a URL é interpretada por caminho/host/parâmetros e substituída somente para a chave/conta da solicitação ativa. O filtro final da notificação também é tratado; cabeçalhos/destinatário e políticas de envio são preservados. Recuperações iniciadas fora do checkout não mudam. Uma ponte para links nativos antigos exige fluxo ativo, vínculo do navegador, chave válida e conta correspondente. Nunca redirecionar só porque um e-mail/usuário foi encontrado.

### Experiência entregue

- A tela de nova senha usa logo/nome e tamanho de logo já configurados no checkout, com o mesmo estilo e contraste protegido. A senha continua sendo validada pelo WordPress.
- Ao enviar, o botão mostra a espera de10segundos; após isso permite tentar novamente. Cooldown do servidor e limite de requisições continuam ativos; um limite adicional mostra sua espera correspondente. Não existe reenvio automático.
- Reenviar para a mesma conta/navegador conserva o fluxo e até5nonces de observação recentes, evitando que a aba original perca o vínculo. Só o link mais recente continua válido conforme a geração nativa de chaves.
- Após salvar, a aba do e-mail mostra “Senha definida” e orienta voltar à aba da compra. Não tenta forçar troca/fechamento de abas, que o navegador pode impedir.
- A aba original verifica seu estado no servidor ao receber aviso ou voltar ao foco. Se a sessão correta estiver autenticada, recarrega o checkout; a revisão salva e suas validações existentes retomam a intenção anterior. Nenhum POST de pedido é repetido por timeout ou pelo aviso entre abas.
- Se for preciso entrar novamente, a interface usa o módulo de login/captcha existente com “Entrar e concluir pedido”. Retorno fica no checkout, sem levar o parâmetro reset de volta.
- Abrir manualmente outro checkout a partir da tela do e-mail mantém revisão manual, inclusive se o navegador clonou sessionStorage. Somente a aba original conserva a continuação automática. Endereço/frete/preço/termos continuam sujeitos às validações existentes; cadastro/login não equivale a pedido ou Pix aprovado.

### Logs e limites

`RESET_MAIL_LINK_BUILT`, `RESET_NATIVE_BRIDGED`, `RESET_MAIL_RESULT` com motivos tipados (transport_accepted, delegated_accepted, transport_failed, suppressed_by_policy, message_suppressed, request_completed), `RESET_STILL_WAITING`, `RESET_LOGIN_REQUIRED`, `RESET_WAIT_ORIGINAL_TAB`, `RESET_RETURN_REVIEW` e os eventos de retomada mantêm a correlação existente. A simples inicialização do diálogo não muda a etapa do checkout para autenticação.

[Contrato nativo retrieve_password](https://developer.wordpress.org/reference/functions/retrieve_password/) e [limite do sinal wp_mail_succeeded](https://developer.wordpress.org/reference/hooks/wp_mail_succeeded/): retorno de sucesso/aceitação do transporte não comprova entrega ao destinatário. Não foram alterados SMTP, provedor de e-mail ou configurações do site.

Validação isolada: formato atual/antigo/HTML dos e-mails, um link de redefinição para o checkout, filtros posteriores, mensagens suprimidas, transporte aceito/falho/delegado, proteção da ponte nativa, reenvio mantendo os observadores e política/nonce/origem/expiração existentes. Edge390/1280 com PHP/JS reais e transporte simulado: timer, erro/cancelamento, duas abas, preservação de snapshot (endereço, frete, pagamento e termos), uma retomada na aba original e login alternativo real do plugin. Não é um teste de SMTP, Safari físico ou criação real de pedido.

Próximo teste: atualizar para3.4.46, pedir novo e-mail, usar o link mais recente, conferir identidade visual e salvar senha. Voltar à aba original e conferir a revisão/continuação e o novo export. Se houver limite/política de login, usar o formulário do próprio plugin. Não reutilizar link já consumido.

## Correção validada no teste de 01/12/2026 — 3.4.45

O export recebido do caso 14 contém uma tentativa recente em 3.4.44, entre 12:30:13 e 12:32:29 (Brasília), iOS/Safari, viewport 402×714. O roteamento servidor registrou chave real presente, simulação ativa e método password. O modo de senha foi exibido. Há cliques genéricos/navegações pretendidas compatíveis com o relato, mas nenhum AUTH_RESET_OPEN nem requisição ctwpml_password_request. O campo genérico control do histórico não identifica sozinho o texto do link. Às 12:32:17/18 houve recusa de senha/credenciais ou política; não é falha de emissão de Pix nem prova de nova compra criada nessa passagem.

Causa reproduzida no código: o diálogo usava wp_footer prioridade 115, enquanto os scripts de rodapé normalmente são impressos na prioridade 20. A const dialog recebia null antes do markup; o handler impedia o link nativo e open retornava silenciosamente. O teste anterior entregava todo o HTML antes do script e não reproduzia essa integração. [Referência WordPress para a prioridade padrão](https://developer.wordpress.org/reference/functions/wp_hoist_late_printed_styles/).

Correção: imprimir diálogo em prioridade 19, resolver o elemento quando necessário e vincular close/backdrop uma vez por elemento. Funciona também com script antecipado e markup tardio. Se faltar diálogo/showModal, não impedir o link nativo. Eventos AUTH_RESET_UI_READY/UI_ERROR, AUTH_RESET_OPEN_REQUESTED/OPEN/OPEN_ERROR e AUTH_RESET_FALLBACK permitem distinguir intenção, abertura e contingência. Nenhum desses detalhes inclui contato, senha ou URL privada.

Evidências: password-dialog-init.test.cjs falhou na versão anterior exatamente com “link interceptado sem diálogo”; passou após a correção. Cobre ordem real dos callbacks PHP, reinserção tardia, três aberturas/fechamentos sem duplicação e fallback ausente/incompatível. O teste de navegador também executa esses callbacks em 390/1280, abre pelo link da etapa final, envia pedido de recuperação e preserva o preenchimento. Não foi enviado e-mail real nem acessada a instalação.

Para repetir: atualizar pelo Git Updater para 3.4.45, recarregar o checkout, repetir até a tela de senha e clicar uma vez no link. Deve abrir “Recupere sua senha” com o e-mail já preenchido. Após solicitar, o novo export deve mostrar AUTH_RESET_OPEN_REQUESTED → AUTH_RESET_OPEN → AUTH_RESET_REQUESTED e o resultado da requisição. A entrega real do e-mail permanece uma validação do sandbox.

## O que controla o acesso rápido

Comprar não cria uma chave. `CTWPML_Passkeys::has_keys()` consulta credenciais ativas do Secure Passkeys. Os metas `ctwpml_passkey_registered` e `_ctwpml_passkey_registered` são indicadores; apagá-los não remove a credencial. O navegador também não fornece uma consulta universal que prove a presença de chave, especialmente entre aparelhos/modos privados.

Em **Usuários → Editar usuário → Acesso rápido · usuário de teste**, o administrador vê:

- **Chave ativa na conta: Tem / Não tem**: estado real do motor.
- **Simular sem chave por 24 horas**: altera apenas a oferta/roteamento após identificar o e-mail no checkout. Não apaga nem desativa credenciais; senha e prova de identidade continuam exigidas.
- **Restaurar estado real**: encerra a simulação imediatamente. Expira automaticamente após 24 horas, sem tarefa agendada. Contas com capacidades administrativas não podem ser alvo.

Use uma conta de cliente dedicada a testes. A simulação não apaga endereços, pedidos ou histórico de convite da sessão. Para repetir a criação/convite, saia da conta e reinicie a sessão de teste. A dica local de que o aparelho já usou passkey não comprova a credencial nem é apagada pelo cenário. O controle não consegue fazer um aparelho esquecer uma chave real; a consulta por e-mail é que aplica o cenário de apresentação.

## Recuperar a senha

1. No checkout, **Perdeu sua senha?** abre o diálogo do plugin com o e-mail preenchido/editável.
2. A solicitação usa `retrieve_password()`. A resposta pública é neutra, inclusive para conta inexistente/falha de envio. O servidor limita tentativas e aplica cooldown por endereço.
3. O link nativo enviado por e-mail abre a tela de nova senha no endereço do checkout. Antes de carregar recursos, a chave sai da URL e fica em cookie assinado, HttpOnly e temporário, seguindo o padrão de isolamento do WordPress. O plugin não guarda a senha.
4. `check_password_reset_key()` é revalidado dentro de uma trava por fluxo; `validate_password_reset` recebe o contrato nativo, e `reset_password()` altera a senha. Link expirado/reutilizado, sessão de outra conta ou política recusada não fabricam autenticação.
5. `wp_signon()` aplica as políticas de login. Se aceito, o retorno fica no checkout configurado, com nonces renovados. Se recusado, a senha salva pode ser usada no login normal.
6. Na mesma sessão de navegador, o rascunho visitante migra pelos helpers existentes. Em outro aparelho/contexto sem o cookie de vínculo, não transferimos dados/carrinho da aba original. A aba original verifica sua própria sessão ao ganhar foco ou pelo botão **Já defini minha senha**, sem polling contínuo.

O e-mail continua necessário para provar o controle da conta. Abrir o link em outra aba não perde, por si só, o preenchimento original; o snapshot de revisão existente continua responsável pela retomada. Falhas na entrega do e-mail e políticas de plugins externos precisam de teste no sandbox instalado. O link padrão permanece como fallback quando o JavaScript do plugin não carrega.

## Continuação após cadastrar chave

O motor precisa aceitar o cadastro. O sucesso aparece por 2,5 segundos, fecha o convite e chama uma única vez a continuação já solicitada. O reconhecimento do convite é enviado em segundo plano para não atrasar a compra. Abrir o menu não cria pedido. Cancelamento/falha conserva os controles para tentar novamente ou continuar sem ativar. As revalidações e o envio do WooCommerce permanecem existentes; não há repetição automática do POST do pedido.

## Dados e sessão

Antes de trocar a autenticação, persistimos o carrinho/sessão atual e os cupons para revalidação nativa. Após migração, conferimos a leitura de endereços/mapa e presença dos contatos antes de limpar o rascunho visitante; uma falha conserva o rascunho. Não restauramos itens removidos intencionalmente nem carrinho esvaziado após pedido. Isso não comprova a causa do carrinho vazio no relato anterior: o próximo teste exportado deve mostrar a transição.

## Mapa de rastreabilidade

Com a Recuperação habilitada, eventos seguem a tentativa assinada existente. A tela de redefinição só acrescenta eventos técnicos; não cria lead nem atualiza contato/carrinho.

| Ação | Responsável / eventos | Evidência e limite |
| --- | --- | --- |
| Consultar conta e exibir modo | `ajax-check-email`, `showAuthView`; `AUTH_ROUTE_RESULT`, `CHK_AUTH_VIEW_MODE` | Método password/passkey/create, chave real e simulação; CPF/e-mail não entram no detalhe. Consulta inválida não vira conta nova. |
| Login/criação | `login-auth-v2`, `early-login`, endpoints; `AUTH_REQUEST_START/RESULT/ERROR`, `AUTH_PASSWORD_*`, `AUTH_CREATE_*`, `AUTH_CUSTOMER_CREATED`, `AUTH_NATIVE_LOGIN_RESULT` | Operação/tentativa, resultado, presença de contato e itens; captcha/nonce/credenciais/políticas recusadas têm resultado explícito ou resposta técnica. |
| Recuperação | `password-recovery`; `AUTH_RESET_OPEN/REQUESTED/REQUEST/MAIL_RESULT/WAIT_EMAIL/LINK_RESULT/SAVE_START/SAVE_RESULT/SAVE_REJECTED/HANDLER_ERROR/FINISHED/CLOSE/RESUME_READY` | Solicitação, resposta neutra, link válido/inválido, salvamento, cancelamento e retorno. `AUTH_REQUEST_*` liga transporte navegador/servidor por UUID. |
| Migrar dados | `addresses-api`; `AUTH_SESSION_PERSISTED`, `AUTH_MIGRATION_START/RESULT` | Presença/contagem e `migrationVerified`; rascunho é mantido se não confirmada a persistência. |
| Usar/criar/cancelar chave | `passkeys`; `CHK_PASSKEY_*` | Contexto, retorno do aparelho, prova aceita/rejeitada, continuação única; motor original preserva verificação e múltiplas chaves. |
| Navegar/voltar | Adaptadores e filtro WP; `AUTH_RESUME_NAVIGATION`, `AUTH_REDIRECT`, `PAGE_LANDED`, visibilidade/back | Responsável conhecido e destino categorizado. Filtro WP registra destino, não atribui culpa a um plugin desconhecido. |
| Pedido | Woo e logger existentes | Envio, criação/resposta, obrigado e carrinho pós-sucesso. Cadastro de chave não equivale a pedido/pagamento aprovado. |

`owner`, `operation`, `authMethod`, `hasActiveKeys`, `simulated`, `hasCpf`, `sameBrowser` e `migrationVerified` atravessam as listas permitidas JS/PHP e a exportação. Não registrar senhas, cookies, chaves de recuperação, challenges/provas WebAuthn ou contatos completos. Fontes e tempos próprios de cada operação não são comparados como um cronômetro único.

Limites: coleta desabilitada, tentativa ainda não criada, rede interrompida, encerramento do navegador, link aberto após expirar a prova de correlação ou navegação feita fora dos componentes podem deixar lacunas. A autenticação e a compra não aguardam o serviço de logs. Ausência de evento não comprova ausência de erro nem identifica automaticamente o script que o causou.

## Validação local e repetição no sandbox

- `password-recovery.test.php`: APIs nativas simuladas, chave/políticas, origem/nonce, replay/concorrência, outra conta, isolamento entre navegadores, expiração, permissões do controle e ausência de segredos.
- `password-recovery.browser.qa.cjs`: markup PHP real em Edge isolado 390/1280, CSS de tema conflitante carregado depois, erro/cancelamento, duplo submit e retorno canônico. Não envia e-mail.
- `recovery-capture.test.cjs` + `auth-trace-export.fixture.php`: evento emitido → coletor real → whitelist/armazenamento PHP real → exportação administrativa real com banco em memória; falha e UUID preservados, segredos removidos, sem lead/carrinho substituído.
- Regressões de senha/captcha, conta nova, retorno antecipado, cupons, passkeys e duas credenciais nativas com autenticadores virtuais. Não substituem teste real no iOS/Android/PWA nem no provedor de e-mail.

Depois de atualizar pelo Git Updater: use conta de cliente no sandbox, ative a simulação no perfil, saia da conta, preencha compra e confirme que a etapa final oferece senha/recuperação. Peça e-mail, salve senha no link, retorne à compra e confira dados/frete/cupom. Teste cancelar/cadastrar chave. Restaure o estado real, repita acesso com chave e exporte os logs dessa tentativa pela Recuperação. Não precisa mudar shortcode nem fluxo do Pix.

Rollback: voltar ao artefato 3.4.43 pelo procedimento habitual de atualização. Credenciais/pedidos permanecem. A simulação deixa de ser consultada na versão anterior e expira; novos cookies/transientes são temporários. Não restaurar backup de banco para desfazer esta interface.
## Ajustes após o teste de 01/12/2026 — 3.4.48

O export `exc 41 recuperacao-14-2026-12-01.json` registra a primeira solicitação de recuperação às 14:45:08 e o reenvio às 14:46:29 (Brasília). Ambos tiveram `transport_accepted`; isso não prova a chegada ao Outlook nem explica por que somente a segunda mensagem foi percebida. A redefinição e a transferência autenticada para outro contexto foram concluídas. A revisão foi restaurada com `review_changed`, sem envio automático, e a sequência terminou em um único pedido #7066 às 14:48:13. Não há prova no histórico de qual comparação mudou a revisão. Dois registros de erro JavaScript externo não incluem diagnóstico suficiente para atribuir causa; o fluxo prosseguiu depois deles.

- O aceite dos termos pertence à versão da política, não ao preço do carrinho. O rascunho agora guarda uma revisão das páginas locais de termos/privacidade e da URL configurada. Mantém um aceite já dado quando essa revisão confere; nunca marca um aceite ausente nem reaproveita política alterada. Alterações no conteúdo de uma URL externa sem mudança da própria URL não são detectáveis por esta revisão.
- Valores numericamente iguais com formatação diferente usam as casas decimais do WooCommerce. Moeda, identidade dos itens e totais continuam protegendo o envio automático. Outro contexto ou revisão alterada ainda exige a confirmação final. Replay revalida política e não repete compra.
- `AUTH_RESET_PURCHASE_RESTORED` acrescenta `sameTotal`, `sameCart`, `termsPreserved`; são booleanos filtrados no navegador, armazenamento e exportação. `AUTH_RESET_MAIL_RESULT` distingue `first_request`/`resend` e duração da chamada nativa em milissegundos. Não registra destinatário, chave, senha, mensagem ou payload. Não há reenvio automático, mudança de SMTP ou garantia de entrega.
- Após salvar endereço, a troca real de tela reposiciona lista/título; fechamento tardio do teclado é acompanhado por até 700 ms. Toque/roda/gesto novo cancela a correção para respeitar a navegação do cliente. Atualizar a mesma lista não a reposiciona nem apaga campos.
- Apenas o loader em primeiro plano aparece: preparação tem prioridade sobre modal, que tem prioridade sobre indicadores internos. Bloqueio, propriedade da finalização e contagem de operações permanecem. Logs `CHK_LOADING_SHOWN/HIDDEN` e `CHK_VIEW_SCROLL_RESET` descrevem essas transições sem dados pessoais.
- Confirmação da quantidade foca o título, evitando o destaque automático de “Corrigir”. Navegação por teclado mantém contorno azul nos botões. Pix/cupom permanecem nas etapas atuais.

Validação isolada: testes PHP de recuperação/transferência/autenticação e captura; regressões DOM/Node; Edge em 390/1280 para transferência entre cookies/storage separados, termos visuais e nativos, rolagem após teclado simulado, respeito a gesto novo, loaders concorrentes e erro/repetição. A confirmação do produto também cobre 320 px, cancelar/Escape, foco de teclado, ausência de escrita antes do aceite e clique duplicado. Testes não enviam e-mail nem criam pedido no site. Safari/Android físicos e entrega Outlook continuam dependentes do próximo teste no sandbox.

Para validar: atualizar pelo Git Updater para 3.4.48 e iniciar nova compra de teste. Conferir confirmação de quantidade sem destaque de erro, topo da lista após salvar endereço e um único spinner durante trocas. Aceitar termos, pedir um novo e-mail e usar o link mais recente; a revisão deve voltar com o aceite marcado. Conferir valor/frete e concluir uma vez. Se o e-mail demorar, exportar o fluxo antes/depois do reenvio: os novos eventos diferenciam aceitação e tempo da requisição, sem confundir isso com entrega. Rascunhos antigos sem revisão de política exigem novo aceite. Reversão de código: 3.4.47; não exige migração de banco.
