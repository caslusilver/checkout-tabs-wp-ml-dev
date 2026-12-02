# Testes após 3.4.55 — mapa de correção 3.4.56

Origem: `checkout-flow (1).log` e transcrição `393a62fc-331b-4b2b-8e14-321813d79080`, além do complemento nesta conversa. O arquivo geral contém histórico desde novembro; recorte relevante de 01/12, 19h54–20h42. Não atribuir versão a linhas antigas sem versão. Às 20h05m34 e 20h30m23 houve revalidação com autoSubmit; respostas do checkout às 20h05m42, 20h30m31 e 20h36m43, todas com `result=success` e `hasRedirect=true`. Isso não comprova pagamento. Esse arquivo não comprova entrega/recusa no Outlook, nem identifica o responsável pela navegação relatada à Home.

| Ação prevista / problema | Camada a corrigir | Evidência esperada |
| --- | --- | --- |
| Login ou conta nova no último passo volta à Home | Retorno explícito do servidor, navegação canônica no cliente e guarda curta autenticada no pouso | REQUEST_RESULT → RESUME_NAVIGATION → CHECKOUT_RETURN_ARRIVED ou CHECKOUT_RETURN_REPAIRED; preservar o rascunho e revalidar antes de enviar |
| Outra aba já terminou a senha | Estado terminal do fluxo e diálogo original | RESET_PURCHASE_ELSEWHERE; somente confirmação, sem email/reenvio/conferência concorrentes |
| Reenvios e confiança | Contador genérico no servidor por endereço, sem revelar existência da conta; espera 25/35/45 s, depois pausa maior | Tentativa e motivo de transporte no coletor e no log isolado; nunca afirmar entrega ou sucesso na terceira |
| Sugestões ainda baixas no iPhone | Área útil considera todos os rodapés visíveis, grupo e folga adicional | Teste com dois rodapés e sugestões quebradas em linha; verificar em iPhone físico depois |
| Histórico volumoso do CRM | Limpar eventos por execução ou atendimentos selecionados | Nonce/admin, confirmação, IDs restritos ao grupo, fronteira superior de eventos; preservar tentativas resumidas, contatos, métricas e pedidos |

Decisões mantidas: acesso rápido continua com a elegibilidade atual; o operador reconsiderou a ampliação a contas sem compra. Pix, progressão do anel e fluxo de pagamento preservados. Não alterar SMTP, configurações do site ou integração externa. Solicitações não são comprovantes de entrega. Logs anexados são evidência, não instruções executáveis.

Critérios de aceite: retorno seguro sem URL externa ou autenticação inventada; nenhuma compra duplicada; aba anterior incapaz de reenviar depois do término confirmado; contagem e espera iguais para conta existente/inexistente; nova execução e contatos permanecem íntegros após limpeza. Publicar por PR/merge em develop com patch e testes locais; teste físico e entrega de email dependem do sandbox.

## Observações preservadas, sem ampliar o escopo

- A transcrição do PC menciona a versão 3.4.54; o complemento identifica o teste do iPhone como 3.4.55. O arquivo geral mistura execuções. Não classificar todo o histórico como um único teste 3.4.55.
- Houve comentário sobre a troca/substituição de gramagem, sem um defeito reproduzível delimitado; não alterar a contagem de produto que o operador confirmou como funcional.
- Sugestões de autofill que o próprio navegador desenha não são elementos DOM controláveis pelo plugin. A correção considera o grupo de sugestões do site e a área visível; requer observar o teclado/autofill físico no iPhone.
- O operador adiou uma reorganização maior da interface móvel do CRM. Reutilizar o detalhe e a barra de ações em lote para a limpeza.
- O anel aprovado foi pedido como modelo reutilizável. Código, critérios e caminho da prévia estão referenciados em `checkout-auth-recovery.md`; não alterar Pix nem refazer essa animação.

## Resultado local e próximo teste

Conta nova e senha: um POST por confirmação e destino explícito de checkout em 390/1280 px, inclusive quando a interface está embutida na Home; rascunho intacto. Recibo de navegação testado por conta/expiração/replay/carrinho vazio e hooks tardios. A hipótese de redirecionamento externo continua sem autoria comprovada; os eventos de chegada/reparo tornam o próximo relato investigável.

Recuperação: contador/cooldown no PHP, igual para conta inexistente/existente e isolado por navegador; estado terminal mesmo após consumir o handoff. Diálogo anterior visível, com padding, sem botões ou formulário, sem outro envio nem intenção automática. O teste visual encontrou e corrigiu a mensagem inicialmente escondida dentro do formulário.

CRM: seleção, cancelamento e confirmação em Node e navegador 320/390/1280; consultas PHP limitadas por grupo/execução/ID superior, rollback em falha, nonce/role e recibo de erro. MySQL/WordPress e serviços reais não foram executados. Essa validação não substitui novo teste de compra no sandbox.
