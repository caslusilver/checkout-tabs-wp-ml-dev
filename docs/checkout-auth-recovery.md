# Autenticação e recuperação no checkout — 3.4.45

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
