# Painel do motoboy — etapa 2, v3.4.0

## Visual aprovado e preparação antecipada — v3.4.60

O destinatário é o texto principal. Endereço, bairro, cidade/UF/CEP e complemento têm linhas próprias. Setas ou arraste horizontal no cartão consultam outra parada, sem registrar chegada/entrega nem alterar a parada atual. O arraste só troca ao soltar após pelo menos 50% da largura; gesto incompleto, cancelado ou vertical retorna. Waze e Maps apontam para a parada consultada. Fora da atual, a confirmação fica bloqueada e há **Voltar à parada atual**. Mapa fica acima no celular e ao lado no desktop; textos e ações não aguardam o SDK Google. Cópia local já salva aparece imediatamente, inclusive prévia ainda bloqueada, substituindo a espera descrita no histórico v3.4.6 abaixo.

No PackPanel, **Calcular rotas** bem-sucedido passa à aba **Rotas** para mostrar a prévia. Salvar ficha, editar, despachar, polling e erros preservam a aba e os valores. O sucesso mantém um cartão compacto, sem reservar a altura do formulário anterior.

### Comunicação entre os sites

`CTWPML_Driver_Mirror` usa duas tabelas InnoDB (`ctdrv_outbox` e `ctdrv_mirror`, com prefixo WordPress). Na origem, salvar revisão grava a pendência na mesma transação; o agendamento só ocorre após commit. Link novo/rotacionado, despacho, alterações de rota/paradas e eventos do motoboy invalidam a projeção. Edições nativas de pedidos são consolidadas no shutdown para evitar transação aninhada nos hooks WooCommerce.

O worker envia a revisão atual por POST HTTPS assinado para `/ctwpml-driver/v1/mirror`, usando o cofre e a validação existente de conexão, host, timestamp e nonce. Não há HTTP dentro da transação. Descoberta REST pelo cabeçalho Link e anúncio autenticado do endereço exato suportam subdiretórios; o botão de teste remoto também anuncia esse endereço. ACK só remove revisões da fila até aquela enviada: gravação concorrente mais nova continua pendente. Falha usa backoff de 10 segundos até 21 minutos e 20 segundos. Action Scheduler executa em segundo plano, com WP-Cron como alternativa. A execução depende de runner ativo e não tem prazo garantido ([API do Action Scheduler](https://actionscheduler.org/api/)).

A cópia é privada, isolada por conexão/origem e validada pelo hash do token da rota. Não contém segredo compartilhado, token bruto ou chave Google da origem. Leitura com cópia válida não faz HTTP à loja. Após 20 segundos de idade, a leitura agenda refresh em segundo plano; a autorização local vence em 120 segundos e exige consulta autenticada à origem. Cache ausente, vencido ou token divergente usa o caminho anterior. **Toda ação de entrega vai à origem**; o remoto não confirma eventos sozinho. Revogação pode levar até 120 segundos para impedir leitura já espelhada; ações são revalidadas imediatamente na origem.

Encerrar a **rota administrativa inteira** substitui a cópia por recibo mínimo de revisão/estado, sem contatos/endereço. Concluir parada/corrida operacional não equivale à baixa administrativa. Revisão antiga não sobrescreve uma nova nem ressuscita rota encerrada; reabertura exige revisão superior e novo acesso. Se a baixa não chegar, o payload remoto vence em 15 minutos e é removido pelo próximo worker/limpeza/acesso. Com todos os runners parados, a exclusão física aguarda retomada, mas a leitura permanece bloqueada pela expiração. A cópia do aparelho mantém o contrato offline de sete dias e é removida ao detectar encerramento/revogação online; aparelho sem rede não conhece baixa remota.

### Evidência e validação

Na loja, o registro segue o debug existente do plugin. No remoto, habilitar **Registrar diagnóstico técnico do motoboy** em Motoboy e salvar; **Baixar log técnico** nessa tela exporta o arquivo com capacidade administrativa e nonce, sem exigir WooCommerce. A suíte `driver-mirror-log.test.php` percorre o writer/arquivo/download reais, inclusive versões diferentes e recusa sem permissão/nonce. Excluir o último pedido de um rascunho mantém recibo de limpeza na fila mesmo depois de remover sua linha de origem; rotas legadas já despachadas são preparadas antes do espelhamento.

Com o debug existente ativo, **checkout-flow.log** recebe `CTDRV` com evento, versão PHP, revisão, duração, operação opaca e versão da página quando emitido pelo navegador. `read_mirror/read_origin` ligam a tentativa à operação da revisão; `queued/send/ack/send_retry/accepted/purged/expiry_purged` descrevem persistência/transporte. `first_text_idb/mirror/origin` mede o primeiro texto útil no relógio da própria página, sem aguardar mapa. São exportados pelo download/cópia do log geral existente, não pelo JSON CRM de recuperação. Dados são limitados e filtrados, sem contatos, tokens ou corpo de pedido; eventos podem faltar se navegação/rede impedir envio.

| Ação | Evidência | Validação |
| --- | --- | --- |
| Gravar/desfazer revisão | Store + outbox, `queued` após commit | MariaDB nativo: commit e rollback |
| Preparar primeiro acesso | `send/accepted/ack/read_mirror` | Duas namespaces de site; HTTP simulado assinado, leitura local sem chamada à origem |
| Resposta perdida/concorrência | Backoff e ACK por revisão | MariaDB: retry e revisão nova preservada |
| Consultar parada | Cartão/setas, `view_stop/view_cancel` | Edge: 49%, 55% mantido/solto, toque nativo e gesto vertical sem mudar estado |
| Chegar/concluir offline | IndexedDB → origem, `action_saved` | DOM/Edge: gesto parcial, fila, reload, reconexão e idempotência |
| Revogar/encerrar/expirar | `purged/expiry_purged` e cópia mínima | MariaDB: token antigo recusado, baixa integral, revisão antiga ignorada, TTL e fallback |
| Contraste/feedback | CSS escopado e contêiner compacto | Edge com CSS conflitante posterior, antes/depois AJAX, 320/393/736/1024 e desktop |

O baseline funcional exigia consulta à loja no primeiro acesso remoto; o novo teste confirma sua eliminação com cópia válida. Não há medição comparável em produção nem promessa de abrir em dois segundos. MariaDB descartável e Edge/HTTP localhost com transporte entre sites simulado não equivalem a dois WordPress reais, Safari/iOS/Android físico, PWA instalado ou mapas/apps reais.

### Conferência no Git Updater/site

Após autorização da instalação, atualizar **ambos os sites para v3.4.60** pelo Git Updater. No remoto, abrir Motoboy e executar **Testar conexão configurada**. Na loja, calcular uma rota, confirmar ida a Rotas, copiar o link e conferir ações agendadas do grupo `ctdrv`. Abrir com internet em navegador sem cache; conferir `read_mirror` e primeiro texto útil no log. Testar gesto incompleto/completo, consulta de outra parada, Waze/Maps/WhatsApp e reabertura offline. Salvar ficha sem trocar de aba. Encerrar uma rota de teste inteira e conferir `purged`; conferir o runner também depois de dois minutos. Nenhum site, snippet ou configuração de produção foi modificado nesta entrega.

Rollback: sincronizar filas e retornar os dois pacotes a v3.4.59. Essa versão ignora as tabelas novas e volta à consulta direta; não desfaz entregas, baixas, tokens ou dados persistidos. Concluir limpeza remota antes do downgrade, pois a rotina nova deixa de rodar na versão antiga.

Ícones Waze e Google Maps inline: Simple Icons 14.15.0, [CC0 1.0](https://github.com/simple-icons/simple-icons/blob/14.15.0/LICENSE.md); marcas pertencem aos titulares. WhatsApp reutiliza o asset existente. Os ícones não fazem requisições adicionais e funcionam offline.

## Dois gestos por parada — v3.4.6

Regra aprovada pelo usuário: quando o operador confirma a retirada e compartilha o link, o motoboy já recebeu os objetos e está a caminho. **Não há slide de receber/iniciar no painel do entregador.** A primeira parada abre com endereço, contato e Waze disponíveis; o primeiro gesto é **confirmar chegada**, que atualiza o cliente. O segundo gesto conclui a parada e inicia a próxima, abrindo Waze em outra aba quando disponível. Na última, conclui a rota. A confirmação de recebimento do comprador continua independente.

Retirada rápida e despacho por ficha completa usam o mesmo início confirmado no servidor. Preencher a ficha depois, corrigir o número ou reenviar o link não reinicia o percurso. A prévia copiada antes da retirada continua somente consulta; abrir um link de rascunho não despacha os pedidos. Depois do slide do operador, a primeira resposta autorizada já traz a operação liberada, sem exigir outro aceite nem esperar novo ciclo de polling. Carregar a página pela primeira vez exige internet; não se promete ausência de tempo de rede.

Na abertura online, uma cópia antiga ainda em preparação fica oculta até a primeira resposta, com indicador de carregamento. Rotas já em execução e filas offline permanecem disponíveis. O cache não é apagado para simular velocidade. Rotas de versões anteriores que já saíram, mas estavam sem início, são preparadas na leitura autorizada usando o horário de saída original. Eventos antigos de início que já estavam na fila são conciliados como equivalentes, sem outro início; após avanço incompatível continua existindo conflito explícito.

No modo remoto, a resposta compacta agora inclui `route_id` junto de `unchanged`; sem esse identificador o proxy podia tratá-la como falha e recuar a atualização. Resposta de outra rota é recusada. Não há aumento de frequência, relaxamento de token/HMAC nem novos eventos externos.

Testes: `tests/driver-ready.test.php` cobre despacho completo, prévia bloqueada, primeiro gesto de chegada, avanço, legado/idempotência/offline e contrato bilateral. `tests/driver-panel-dom.test.cjs` cobre cache antigo com resposta demorada, dois gestos, reconexão e links em outra aba. `tests/driver-browser.qa.cjs` valida interface mobile/desktop, chegada offline, reabertura e avanço. Atualizar ambos os sites para 3.4.6 após sincronizar filas, fechar/reabrir painel/atalho e conferir a primeira parada sem slide de iniciar. Teste com WordPress/HTTPS bilaterais, iOS/3G e apps nativos continua necessário.

Rollback do código: v3.4.5 (`20af00b`), após sincronizar filas. Não desfaz saídas nem estados já iniciados; rotas ainda não preparadas podem voltar a exibir a etapa de iniciar na versão anterior. Permanecem as condições da v3.4.4 para fichas pendentes.

Atualização do cofre na v3.4.1: o caminho em ambos os sites é **Checkout Tabs ML → Segurança das chaves**, endereço administrativo `/wp-admin/admin.php?page=ctwpml-vault`. As configurações do entregador continuam em PackPanel → Motoboy.

Compatibilidade na v3.4.2: `sakm_get_key()` volta a estar disponível para consumidores externos depois de `wp_loaded`, quando o snippet anterior não existe. Isso inclui o gateway Pix Clone, que exige essa função. A ponte lê as referências já cadastradas, sem trocar valores ou layout. [Diagnóstico e contrato completo](cofre-sakm-compatibilidade.md). A chave do Pix continua sendo a referência configurada no próprio gateway (padrão `authorization`); ela não deve ser trocada pela chave Google ou pela conexão do entregador.

Origem: [blueprint e entrevista aprovados](https://app.notion.com/p/41e4347fa2c281839691dfaddf477a20), [transcrição de origem](https://app.notion.com/p/41e4347fa2c28107964feb99b1404975). A prévia aprovada define iniciar azul, chegar âmbar, concluir verde; marcadores e borda de 3px acompanham o estado. Sem GPS automático ou Chatwoot nesta etapa.

## Instalar no próprio site

1. Atualize o plugin e abra **PackPanel → Motoboy**. Na loja, é uma aba ao lado de Rotas e Conexão. O cofre fica no menu Checkout Tabs ML → Segurança das chaves.
2. Publique uma página dedicada, por exemplo `/entregas/`, com `[ppwoo_driver_panel]`. Não use a página inicial: o cache offline tem escopo apenas nessa página.
3. Selecione a página, escolha **Local — loja de origem**, habilite e salve. Campos de conexão entre sites podem ficar vazios no modo exclusivamente local. O mapa usa a referência Google já cadastrada em PackPanel → Rotas.
4. Se quiser mostrar ao cliente “O motoboy já está com seu pedido” até o motorista iniciar, ative **Aguardar início pelo painel do motoboy** na aba Rotas. Desativar o painel do motoboy restaura o acompanhamento normal; não obriga uso do novo fluxo.
5. No painel de pedidos, abra **Links da rota → Painel do motoboy**. O link existe em preparação, antes do despacho. O entregador pode consultar a rota, mas as ações aguardam a loja registrar a retirada pelo slide de despacho existente.
6. Antes de sair, o entregador abre o link com internet e espera **Rota disponível offline neste aparelho**. Guarde o link original para recuperar o acesso caso a sessão/cookie seja apagada.

## Instalar no outro WordPress

Use o mesmo pacote atualizado nos dois sites. O WordPress remoto não precisa de WooCommerce depois de selecionar o modo remoto; esse modo encerra o bootstrap antes dos módulos de checkout. Configure inicialmente sem habilitar, selecione remoto, salve e recarregue.

| Campo | Loja (Local) | Host do entregador (Remoto) |
| --- | --- | --- |
| Página deste site | Opcional se utilizar somente host remoto | Página publicada com o shortcode |
| URL da página no outro site | `https://painel.exemplo.com/entregas/` | Vazio |
| URL base da loja de origem | Vazio | `https://loja.exemplo.com` (inclua subdiretório, se existir) |
| Identificador da conexão | `loja-principal` | Mesmo identificador |
| Domínio autorizado do outro site | `painel.exemplo.com` | `loja.exemplo.com` |
| Nome local da chave compartilhada | Referência no cofre da loja | Referência no cofre remoto |
| Nome da chave Google para domínio remoto | Não usado; usa a configuração Rotas | Referência Google válida para o host remoto |

1. Em **Checkout Tabs ML → Segurança das chaves**, gere uma chave aleatória e salve o **mesmo valor**, com pelo menos 32 caracteres, nos dois cofres. Se já cadastrou na loja, use **Copiar chave** no cartão correspondente e cole o valor no outro site; **Copiar nome** recupera a referência. Os nomes podem diferir. Não use a chave Google como segredo de comunicação. Instalar o ZIP não copia os dados de outro WordPress; cada site criptografa seu próprio cadastro.
2. Preencha a tabela, habilite e salve nos dois sites.
3. No host remoto, execute **Testar conexão configurada**. O diagnóstico assinado não consulta pedidos nem registra entregas.
4. O endpoint é fixo: `/wp-json/ctwpml-driver/v1/route`. O plugin monta esse caminho a partir da loja configurada; não aceita URLs arbitrárias vindas do navegador.
5. Exclua a página do motoboy, `admin-ajax.php` e a rota REST de cache/CDN/otimizadores. O worker deste módulo guarda somente HTML genérico, JS e CSS próprios. Valide convivência com o PWA já instalado e evite outro worker com escopo conflitante.

O segredo compartilhado fica no PHP. HMAC assina corpo, timestamp, nonce, conexão e host. A loja recusa replay, divergência de host e solicitações fora da janela de cinco minutos. Os relógios dos servidores devem estar corretos. TLS obrigatório, redirecionamento HTTP desativado e validação de destino/SSRF. Limites por minuto: 90 por IP no acesso do navegador e 120 por IP/conexão entre servidores, serializados por mutex MySQL de nome inferior a 64 caracteres. Não substitui proteção de borda ou a futura auditoria geral de endpoints.

A chave Google de navegador **precisa chegar ao SDK**. Guardá-la pelo nome organiza e protege o armazenamento, mas não a torna secreta no navegador. Restrinja a API e os referenciadores HTTP no Google Cloud para os domínios permitidos; use outra chave para integrações privadas do servidor.

## Integrar o gerenciador de chaves anterior

O snippet Secure API Keys Manager v2.1 foi fornecido pelo usuário nesta conversa. Reaproveitamos os nomes e a leitura, sem copiar chave/IV fixos nem redeclarar funções `sakm_*`. As integrações de cálculo, despacho e mapa procuram primeiro o cofre interno e, na ausência do nome, consultam o legado.

1. Faça backup do banco, das chaves originais e dos salts/segredo de criptografia. Não publique esses backups no repositório.
2. Mantenha o snippet ativo e vá a **Checkout Tabs ML → Segurança das chaves → Importar do gerenciador anterior → Importar chaves legadas**.
3. A importação copia e recriptografa os valores legíveis usando AES-256-GCM, IV aleatório de 12 bytes, tag de 16 bytes e nome como dado autenticado. Não sobrescreve nomes internos já existentes nem apaga `sakm_encrypted_keys`.
4. Valide cálculo, mapa e envio com as mesmas referências de nome. Só depois desative o snippet manualmente, se desejar. O agente não altera snippets do site.
5. O cofre usa segredo derivado de `wp_salt('secure_auth')`, ou `CTWPML_VAULT_KEY` definido no ambiente antes de carregar o plugin. Trocar salts, essa constante ou mover apenas o banco pode tornar os valores ilegíveis: planeje exportação/reentrada antes. Não inclua essa constante nem valores reais em commits.

Na v3.4.1 a lista exibe nomes internos e legados, sem duplicar referências. O valor começa oculto e é recuperado somente ao clicar em Mostrar ou Copiar chave, com capacidade administrativa, nonce e POST sem cache. Mostrar permite ocultar novamente; o valor é apagado da visualização após um minuto ou ao sair da aba. Se a cópia automática for bloqueada, oferece seleção manual. Copiar nome não consulta o segredo. Não grava valores em localStorage/sessionStorage nem em logs.

Salvar/remover/importar exige `manage_options` e nonce. O gerador usa `crypto.getRandomValues`. **Remover** exige confirmação e apaga somente o nome escolhido tanto no cofre interno quanto na opção legada desse site, se houver, evitando que a chave reapareça pelo fallback; a confirmação avisa que integrações podem parar. A importação permanece sem apagar o legado. Nenhuma chave existente é transferida ou alterada automaticamente pela atualização.

## Etapas e dados

- **Iniciar**: começa a primeira parada e tenta abrir Waze. O link explícito permanece como alternativa ao bloqueio do navegador.
- **Cheguei**: registra chegada manual e atualiza a Central do próprio cliente.
- **Concluir e iniciar próxima**: registra a atuação do entregador e libera a próxima navegação. Na última, mostra agradecimento. Pode consultar todas as paradas; Waze fica habilitado somente para a atual já iniciada.
- **Corrigir esta parada**: preserva o histórico e volta à sequência escolhida, desde que nenhum cliente daquela sequência tenha confirmado. A conclusão operacional final ainda pode ser revista antes da baixa dos compradores. Não modifica confirmação do cliente.
- **Revisão administrativa**: em PackPanel → Motoboy, informe Saída # e ID do pedido finalizado, marque a confirmação e reabra. Reabre só esse recebimento, reinicia a sequência do entregador nessa posição e preserva outras confirmações. Guarda histórico com autor/data/origem, revoga o link do entregador e renova o desse cliente. Copie e entregue os novos links; não são enviados automaticamente.

O entregador recebe apenas destinatários, endereços, complementos, contatos, Waze e geometria da própria rota autorizada; não recebe produtos, custos, ficha completa ou código da corrida. A Central do cliente continua com DTO separado, sem dados exatos de terceiros. Horários de eventos são auditados como informado pelo aparelho, recebido pelo servidor e efetivo; o efetivo nunca retrocede na sequência, fica limitado ao recebimento e a até sete dias anteriores, sem preceder a retirada inicial. Não representa prova de localização.

A previsão usa início real da primeira parada + tempo acumulado calculado. Após avançar, usa início efetivo da parada atual + diferença entre a duração acumulada do destino e da parada anterior. Chegada registrada fixa a estimativa daquela parada. Mantém a geometria já calculada: não chama Google Matrix/Routes em cada visita. Despacho administrativo e início real continuam registrados separadamente.

O estado do motorista não altera status comercial WooCommerce, não dá baixa pelo cliente e não cria um novo contrato n8n. O cliente continua confirmando pelo próprio slide; o administrador mantém a baixa existente. A Central consulta automaticamente, sem sobreposição e pausada em aba oculta. Uma confirmação do comprador não elimina eventos legítimos já guardados offline; baixa administrativa bloqueia novos avanços, preservando repetição idempotente do que já foi aceito.

## Offline e conflitos

### Retirada rápida e ficha posterior — v3.4.4

Com o painel habilitado, abra uma rota calculada: WhatsApp e slide ocupam metade da linha cada. Informe o contato e arraste **Entregar e enviar link** até pelo menos 75%, soltando para confirmar. O servidor registra retirada e início da primeira parada; só então prepara a mensagem com o painel do motoboy em outra aba. Bloqueio da abertura não substitui o PackPanel: use **Abrir mensagem** no diálogo. Abrir o WhatsApp não comprova envio; toque em enviar no aplicativo.

O entregador abre com Waze e contato disponíveis, sem repetir o início. Seus próximos gestos continuam sendo chegada e conclusão/avanço. Corrigir o contato reativa **Atualizar e reenviar** e conserva link/horário. Por decisão expressa do usuário, não há revogação automática: apagar mensagem no WhatsApp não invalida um acesso já recebido/copiado. A revisão administrativa antiga conserva suas regras próprias.

**Desfazer saída** fica disponível antes de chegada/baixa e antes de concluir a ficha para envio do evento. Volta à preparação com cálculo, contato e dados mantidos, sem revogar links; estados já avançados usam revisão administrativa. Se o número da rota tiver sido ocupado por outro rascunho, o servidor impede a reversão e explica o conflito. Histórico e versões operacionais impedem que eventos offline antigos avancem silenciosamente sobre uma saída desfeita.

Rastreio, código e custos por pedido ficam em **Completar depois**, aberto inicialmente. Pode recolher pelo cabeçalho todo; seta à direita. O estado de recolhimento e textos em edição são preservados. Digitar uma correção de telefone não substitui o contato já confirmado para o cliente: só o slide de reenvio confirma a alteração. Após preencher, deslize **Concluir ficha e enviar eventos**. Isso não registra outra saída: enfileira o contrato atual por pedido com o horário original. A ficha continua na aba **Em rota** até ser concluída, inclusive se o cliente já recebeu; o último recebimento já é registrado por pedido, e a rota só vai ao histórico após resolver a ficha.

Validação desta entrega: 25 testes Node, suíte PHP ampliada de retirada/rotas/Central/motoboy e três testes Edge locais. Incluem resposta perdida, correção com autosave, mesmo link/horário, rejeição após chegada, ficha posterior ao recebimento, compactação de payload autenticada, 74% versus 75%, prévia sem reaparecimento, manutenção de foco/recolhimento e retomada offline. APIs, chaves e pedidos nos testes são fictícios; não equivalem à validação do WordPress/n8n/Google/Waze reais.

Sem o painel do motoboy habilitado, permanece o despacho tradicional com ficha completa. Nenhum endpoint/fluxo n8n, chave ou site é configurado automaticamente. Para testar, atualizar o plugin nos dois sites e fechar/reabrir o painel para carregar os assets novos; filas offline existentes continuam usando a máquina de estados versionada.

O plano das paradas fica vinculado aos pedidos/endereço/origem. A geometria de prévia fica em transient separado (até 29 dias); pode ser eliminada antes pelo WordPress. Sem ela, endereço e plano operacional permanecem e o mapa informa indisponibilidade, sem fazer chamada Google automática. Uma prévia antiga já perdida antes da atualização não pode ser recuperada: recalcule uma vez. Não se promete armazenamento ilimitado do retorno do Google.

Polling de 5s, somente em primeiro plano, com retorno `unchanged` após autenticar quando a revisão não mudou; sem reenviar mapa/dados completos no retorno compacto. Falhas recuam, requisições não sobrepõem. Não representa GPS ao vivo nem garante atualização instantânea em 3G. Logs administrativos registram ação/revisão/resultado/tempo, sem contato/token/payload.

Rollback desta melhoria: v3.4.3 (`874af8c`). **Complete as fichas pendentes e sincronize as filas antes de reverter**; o código antigo não sabe completar uma ficha já retirada. Rollback não desfaz saídas, recebimentos ou mensagens enviadas.

Desde v3.4.3, a abertura automática do Waze ao iniciar/avançar usa outra aba (`_blank`, sem acesso ao painel por `opener` e sem referrer). Não há fallback de navegação na própria página: se o navegador bloquear a nova aba ou o usuário cancelar a abertura do aplicativo, o painel permanece aberto e o link **Abrir com Waze** continua disponível. A ação é salva no IndexedDB antes da tentativa de abertura; falha ao abrir não desfaz nem repete a etapa. WhatsApp e Waze explícitos também abrem outra aba. Em PWA e dispositivos móveis, a apresentação pode ser uma janela externa ou o aplicativo, conforme o sistema; o plugin não redireciona a tela original. O diálogo nativo de abertura/cancelamento do Waze depende do navegador e precisa de teste no aparelho.

IndexedDB guarda rota e fila **antes** de liberar o avanço ou abrir outro aplicativo. Cada evento tem UUID, aparelho, sequência e versão operacional própria. A sincronização envia até 20 eventos por lote, em transação e sem chamadas sobrepostas. Repetir a mesma ação após perda de resposta não repete a transição. Conteúdo diferente com o mesmo ID, versão divergente ou sequência inválida é recusado.

Sem internet, pode consultar endereços e avançar os slides em ordem. O aviso diz que está salvo no aparelho, não que o cliente já recebeu atualização. Ao reconectar, aplica em ordem. Um conflito mantém a fila e os endereços para consulta, bloqueia novas ações e oferece **Conferir pendências**: consulta o estado da loja e só abandona a fila conflitante após confirmação, guardando suas referências para revisão. Não sobrescreve silenciosamente outro operador/cliente. Duas abas compartilham gravação transacional e notificam mudanças; um gesto iniciado sobre versão antiga é recusado.

O worker tem escopo apenas na página dedicada e cache estrito do shell sem tokens/dados. Tokens são retirados do fragmento e trocados por cookie Secure/HttpOnly/Strict; nunca vão ao IndexedDB/cache de rede. Dados da rota ficam no IndexedDB do aparelho: prefira dispositivo de trabalho, sem compartilhamento. Encerramento/revogação detectados online removem o snapshot. Na abertura da aplicação, snapshots sem atualização há sete dias são eliminados, preservando referências da fila. Um aparelho completamente offline não pode conhecer uma revogação feita no servidor.

O primeiro acesso exige conexão. Limpar dados do navegador, modo privado, bloqueio de armazenamento ou desinstalar PWA pode apagar a fila. Cache do módulo não garante mapas Google ou navegação Waze sem internet; os endereços e controles continuam. Ao ver aviso de que a reabertura offline não pôde ser preparada, mantenha a aba aberta e corrija a configuração antes de depender dela em campo.

## Verificação e limites do aceite

- `tests/driver-panel.test.php`: executa regressão PackPanel/Central e contratos de cofre, transições, idempotência, rollback de lote inválido, ETA, confirmação independente, revisão administrativa, token, HMAC/replay/host/TLS e limite básico.
- `tests/driver-panel-dom.test.cjs`: IndexedDB simulado, gestos, vários eventos offline/reabertura/reconexão, resposta perdida e mesmo UUID, conflito e revisão explícita, remoção de dados após revogação e isolamento de zoom.
- `tests/driver-browser.qa.cjs`: Edge real com servidor local e pedidos fictícios; celular/desktop, toque simples, slide nativo, worker instalado, recarregamento offline real, reconexão e cache limitado a shell/assets. Requer `playwright` temporário e Edge; `DRIVER_QA_OUTPUT` opcional salva capturas fora do plugin.
- Regressões Node de Central/rotas/telefones, sintaxe de todos os JS/PHP alterados e `git diff --check`.

O teste de navegador usa HTTP localhost (contexto seguro de desenvolvimento) e API simulada, sem chaves ou clientes reais. Não valida o ambiente WordPress/MySQL, HTTPS/cookies em dois domínios, Google Maps real, iOS/Safari, PWA/Elementor da loja nem abertura do app Waze. Esses pontos exigem instalação controlada e teste de ponta a ponta pelo usuário. Nenhum site, snippet, n8n ou pedido de produção foi modificado pelo agente.

## Rollback

Para reverter somente a reorganização do cofre (v3.4.1), use **v3.4.0**, commit `08a7f5c21eb1296e8a09644b032640dcf0b9c65f`. As chaves existentes usam a mesma opção/criptografia. Uma exclusão que o administrador confirmou não é desfeita pelo rollback; mantenha backup. O caminho antigo do cofre volta a ser PackPanel nessa versão.

Base anterior: **v3.3.9**, integração `723a1ec705c561ee332bc50ceec9bb0c37c7c59c`, já publicada. Primeiro sincronize as filas, desative o painel e preserve backups. O Git Updater pode retornar a essa tag; não apaga dados/eventos. Se já importou chaves e desativou o snippet, reative a leitura legada antes de voltar: v3.3.9 não conhece o cofre novo. No host remoto, não use a versão antiga como painel isolado (ela não tem modo remoto); desative o plugin ali. A página do motoboy não deve permanecer exposta ou prometida como operacional após rollback.

O merge em `develop` gera tag/release pela Action existente. Aprovação do layout/implementação não é prova de publicação nem validação em produção; registrar PR, commit e resultado da Action na entrega.
