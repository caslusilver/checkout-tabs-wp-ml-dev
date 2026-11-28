# Retirar pedido da rota e sair do PackPanel — v3.4.30

Na rota em preparação, Em rota ou no histórico, expanda Paradas e pedidos e use **Retirar da rota**. Confirme o pedido mostrado. A ação exige administrador, nonce e revisão atual. Não depende de salvar a ficha de contato primeiro. Campos dos demais pedidos não são apagados.

Pedidos ainda não entregues que o próprio despacho marcou como completed retornam a processing e ficam disponíveis em Motoboy/Sem rota. Entregas já fechadas preservam completed. Pagamento não é cancelado/reembolsado. O histórico da parada retirada fica na rota de origem; a nova rota precisa ser calculada normalmente. Se não restar parada, a rota anterior é encerrada e seu número liberado para preparação.

A lista do motoboy remove a parada e avança sua versão para rejeitar eventos offline antigos. As outras etapas são preservadas; se a parada atual foi retirada, a próxima pendente passa a iniciada. O mapa calculado antes da alteração é ocultado e há aviso para conferir o trajeto com o motoboy. Estimativas restantes são as anteriores; não é recalculado um novo trajeto externo automaticamente. O último destinatário indicado passa a ser o último remanescente.

Tarefas aguardando execução não encontram mais a parada retirada. A preparação local do despacho usa bloqueio de rota/parada e o retorno do worker exige a mesma rota/tentativa, evitando gravar resultado em nova associação. HTTP externo não fica dentro da transação. Mensagem já enviada/em trânsito não é cancelável: se necessário, combine a mudança com o motoboy.

No cabeçalho do PackPanel, **Sair** encerra a sessão WordPress usando o logout nativo com nonce e retorna ao endereço do painel, permitindo entrar em outra conta também no PWA. Cancelar a confirmação mantém campos e sessão. Sair do WordPress não desconecta/reconecta uma conta externa de WhatsApp; a hipótese da conta externa desconectada precisa de diagnóstico próprio.

Validação local usa fixtures PHP e DOM. MySQL real, concorrência entre requisições, iOS/PWA e provedor de mensagens ainda exigem teste no ambiente. Nenhum pedido ou envio real foi alterado pelos testes. Rollback do código preserva a auditoria nas rotas; não restaura automaticamente paradas retiradas.


## Corrigir ficha e operar sem navegação automática — v3.4.31

Na aba Em rota ou no histórico, expanda a rota e toque **Corrigir ficha**. Edite link de rastreio, código da última parada e custos negociados por pedido; **Salvar correção** confirma. Valores inválidos/conflito de revisão mantêm o formulário para corrigir; Cancelar não grava. A ação é administrativa e preserva telefone, paradas, saída e pagamentos. O acompanhamento público consulta a ficha atual; os metadados logísticos de pedidos pertencentes à rota também são corrigidos. Mensagens antigas não são reenviadas nem editadas externamente. Custo negociado não é o preço/frete cobrado do cliente.

Após operações, a aba atual permanece selecionada. Um cartão que sai da lista mantém seu espaço com confirmação opaca, sem controles ativos, até atualização ou navegação manual. As demais rotas mantêm a ordem visual anterior. O gesto de confirmação continua; movimentos animados dos cartões foram retirados. Recarregar limpa confirmações locais, sem afetar o estado salvo.

Ao abrir a rota, **Último destino** fica expandido logo após o mapa. Nome e endereço completo, CEP e complemento têm cópia individual, sem abrir Paradas e pedidos ou ficha da pessoa. Usa o destino do cálculo validado; na ausência de cálculo válido pede recálculo, sem adivinhar. A opção de ocultar destinatários também oculta esta seção. As fichas individuais continuam acessíveis sob demanda.

Testes locais: correção administrativa/revisão/valores/ausência de reenvio, interface do diálogo, aba preservada e cartão estável, cópia exata e contraste/responsividade. Concorrência e atualização da página pública na instalação real, MySQL e Safari/PWA precisam de aceite após atualização.
