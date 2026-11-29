# Recuperação do cálculo de totais — 3.4.38

## Evidência do teste de 29/11/2026

Fonte fornecida pelo operador: `recuperacao-14-2026-11-29.json`. Recorte a partir de 19h em America/Sao_Paulo (22h UTC), versão 3.4.37. O arquivo bruto e seus dados pessoais não são incorporados ao repositório.

- 19:01:10: login com passkey concluído.
- 19:01:26: `woo_update_order_review` falha com HTTP 503, duração 674 ms. O log não identifica qual camada do servidor/proxy originou o 503.
- 19:01:34, 19:01:45 e 19:02:52: gate expira com **somente** `woo_update_pending` como impedimento. Método solicitado/aplicado coincide; endereço, gateway e totais locais estavam prontos. O listener antigo só encerrava a flag no evento de sucesso, sem tratar falha AJAX.
- 19:02:55: espera de sincronização da finalização expira.
- 19:03:16: nova sincronização conclui e o envio nativo tem sucesso; página final às 19:03:17. Não há evidência nesse recorte de erro de SKU ou rejeição de login.

Há também status 0 em requisições. Status 0 sozinho não comprova falha no servidor: pode representar cancelamento pelo navegador ou substituição de um cálculo anterior pelo WooCommerce.

## Contrato da correção

`assets/js/woocommerce-events.js` acompanha a identidade do XHR nativo do cálculo. Em erro transitório (rede, 408, 429 ou 5xx), agenda até duas novas atualizações, após 750/1500 ms. Um pedido de cálculo mais novo cancela a tentativa agendada; erro de um XHR antigo não altera a requisição atual. Pausa em documento oculto, retoma ao ficar visível e cancela ao sair da página. Retorno pelo cache de navegação solicita cálculo novo se o anterior ficou pendente.

Usa o evento nativo `update_checkout`, com os campos e frete atuais. Não recria endereço, não altera sessão/carrinho por conta própria e não repete `wc-ajax=checkout`. Mantém gate/callbacks existentes para avançar uma vez após atualização válida. Se todas as tentativas falharem, sinaliza a falha para liberar o carregamento e manter a finalização bloqueada enquanto houver totais antigos. A recuperação manual reaproveita a preparação já existente.

Diagnósticos novos: `CHK_WOO_REVIEW_FAILED`, `CHK_WOO_REVIEW_RETRY`, `CHK_WOO_REVIEW_RECOVERED`, `CHK_WOO_REVIEW_RETRY_EXHAUSTED`. Dados: status, cancelamento e número da tentativa; sem corpo de resposta, endereço, e-mail, token ou payload Pix. O código não afirma identificar a origem de infraestrutura do 503.

## Validação e próximo teste

Testes locais de falha 503, cancelamento antigo, limite, aba oculta, saída, resposta 403 e exclusão do envio de pedido. QA Edge em 390/1280 usa o checkout.js nativo da referência Woo 11.3.1 com respostas HTTP locais simuladas: recuperação de 503, fragments, callback uma vez, preservação de campos/termos/frete e botão manual legível com CSS conflitante posterior. Não substitui WordPress/MySQL, gateway, Safari/iOS e PWA instalados.

Após atualizar para 3.4.38: abrir nova sessão de teste, adicionar a gramagem mínima, autenticar, selecionar frete e avançar uma vez; escolher Pix, aceitar termos e confirmar uma vez. Exportar nova execução da Recuperação caso haja bloqueio. Em uma falha transitória simulada, esperar `FAILED → RETRY → RECOVERED`; em indisponibilidade persistente, esperar limite e recuperação manual visível. Repetição de 503 exige investigar a infraestrutura com horário e endpoint, além desta proteção da interface.

Rollback: reverter o commit da correção; não há migração nem alteração remota de cadastro/pedido.

## Reteste fornecido pelo operador — 3.4.38

Arquivo novo: `recuperacao-14-2026-11-29 (1).json`, recorte das 19:43:21 às 19:44:43 BRT em 29/11/2026. O usuário relata experiência fluida e rápida, sem necessidade dos cliques adicionais anteriores.

Login por passkey bem-sucedido às 19:43:34. Frete liberou o avanço às 19:43:54. Houve `REQUEST_CANCELLED` do cálculo às 19:43:57 (status 0), acompanhado de `CHK_WOO_REVIEW_FAILED`; às 19:44:00 apareceu `CHK_WOO_REVIEW_RECOVERED`. Não houve `CHK_WOO_REVIEW_RETRY` nesse recorte: isso é compatível com um cálculo substituto nativo concluindo antes da tentativa agendada; não é prova de que o retry chegou a ser executado. A interface se recuperou e seguiu.

Há um `CHK_FINAL_SUBMIT_WAIT_READY`, um `CHK_PLACE_ORDER_NATIVE` e um `ORDER_CREATED`. Finalização nativa respondeu HTTP 200/result success às 19:44:42, com página final às 19:44:43. Nenhum `CHK_REVIEW_GATE_TIMEOUT`, `CHK_FINAL_SUBMIT_WAIT_TIMEOUT`, `CHK_FINAL_SUBMIT_WAIT_FAILED` ou esgotamento do retry no recorte. Portanto, o teste confirma o fluxo concluído e a recuperação observada, sem demonstrar que todas as causas possíveis de erro foram eliminadas. Eventos de servidor/browser são agrupados e podem ter ordem de gravação diferente; contagens não são prova de auditoria de pagamentos.

Aceite funcional do operador registrado. A 3.4.39 mantém essa lógica de sincronização e ajusta somente a apresentação de vitrine/gramas no resumo.
