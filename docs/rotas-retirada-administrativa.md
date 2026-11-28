# Retirar pedido da rota e sair do PackPanel — v3.4.30

Na rota em preparação, Em rota ou no histórico, expanda Paradas e pedidos e use **Retirar da rota**. Confirme o pedido mostrado. A ação exige administrador, nonce e revisão atual. Não depende de salvar a ficha de contato primeiro. Campos dos demais pedidos não são apagados.

Pedidos ainda não entregues que o próprio despacho marcou como completed retornam a processing e ficam disponíveis em Motoboy/Sem rota. Entregas já fechadas preservam completed. Pagamento não é cancelado/reembolsado. O histórico da parada retirada fica na rota de origem; a nova rota precisa ser calculada normalmente. Se não restar parada, a rota anterior é encerrada e seu número liberado para preparação.

A lista do motoboy remove a parada e avança sua versão para rejeitar eventos offline antigos. As outras etapas são preservadas; se a parada atual foi retirada, a próxima pendente passa a iniciada. O mapa calculado antes da alteração é ocultado e há aviso para conferir o trajeto com o motoboy. Estimativas restantes são as anteriores; não é recalculado um novo trajeto externo automaticamente. O último destinatário indicado passa a ser o último remanescente.

Tarefas aguardando execução não encontram mais a parada retirada. A preparação local do despacho usa bloqueio de rota/parada e o retorno do worker exige a mesma rota/tentativa, evitando gravar resultado em nova associação. HTTP externo não fica dentro da transação. Mensagem já enviada/em trânsito não é cancelável: se necessário, combine a mudança com o motoboy.

No cabeçalho do PackPanel, **Sair** encerra a sessão WordPress usando o logout nativo com nonce e retorna ao endereço do painel, permitindo entrar em outra conta também no PWA. Cancelar a confirmação mantém campos e sessão. Sair do WordPress não desconecta/reconecta uma conta externa de WhatsApp; a hipótese da conta externa desconectada precisa de diagnóstico próprio.

Validação local usa fixtures PHP e DOM. MySQL real, concorrência entre requisições, iOS/PWA e provedor de mensagens ainda exigem teste no ambiente. Nenhum pedido ou envio real foi alterado pelos testes. Rollback do código preserva a auditoria nas rotas; não restaura automaticamente paradas retiradas.
