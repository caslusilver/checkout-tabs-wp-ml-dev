# Produto compacto e cotação regional — 3.4.59

## Foto e roldana — revisão aprovada

A foto começa quadrada e inteira, com contain protegido contra o tema. No celular (até 680 px), avançar pela foto mostra um resumo com miniatura e título; o alinhamento único ocorre somente após rolagem deliberada, sem disputar arraste da roldana, campos em edição ou diálogo aberto. O botão Ver foto inteira e a rolagem de retorno restauram a apresentação. O resumo é um portal fora dos recortes do Elementor; os controles originais e seus valores não são substituídos. Desktop mantém a foto normal, sem esse alinhamento. Para templates com cabeçalho fixo, a variável CSS `--cg-mobile-top` no componente permite informar a folga necessária; safe area é somada pelo CSS.

A roldana move um trilho com células de 60 px, mantém a mesma altura/tamanho dos números e encaixa no marcador ao soltar. Gesto vertical continua rolando a página. Clique, setas/Home/End e quantidade personalizada continuam disponíveis. A captura implícita do toque no botão não interrompe a transferência para o trilho. Gestos não escrevem no carrinho; envio continua dependendo dos botões e da confirmação. Campos usam pelo menos 16 px para evitar aproximação automática de foco; não alteramos o viewport global nem controlamos o zoom imposto pelo navegador/OS.

Normalização de frete aceita valores válidos nos campos conhecidos, mesmo sem rótulo cosmético, ignora preços vazios antes de considerar outra fonte válida e reconhece preco_pacmini, inclusive entre raw e camada externa. Indisponibilidade explícita em qualquer camada prevalece. Ausência de cotação continua sem método. Cache v2 de navegador/servidor evita reusar resultados incompletos da revisão anterior; validade continua 30 minutos, sem renovação no reload.

## Onde usar

O shortcode continua sendo `[checkout_ml_gramagem]` no template dinâmico do Elementor ou `[checkout_ml_gramagem produto="6976"]` numa página de teste. O produto precisa continuar habilitado no módulo Gramagem · ML. Produtos comuns, SKU e produtos filhos não são convertidos.

No produto, em **Dados do produto → Gramagem · ML**:

- **Consultar frete antes da compra** ativa/desativa somente o diálogo e a estimativa de frete. Ativo por padrão nas famílias habilitadas; desmarcar e atualizar remove essa camada.
- **Quantidade por pacote a vácuo (g)** é uma informação visual opcional. Informe `2` somente se o produto realmente for separado em pacotes a vácuo de 2 g. `0` mantém o texto genérico. Não altera peso físico, SKU, brinde ou preço.

O multiplicador fica ao lado da gramagem e só escreve no carrinho após o botão e a confirmação já existentes.

## Cotação e disponibilidade

O serviço usa o mesmo URL de webhook de frete já configurado no plugin. O payload público desse provedor continua `cep`, `event: cep` e `version: 1.0`; não contém produto, peso ou multiplicador. Por isso o resultado é uma **estimativa regional**, separada do total do produto e sem garantia do preço final. O checkout continua calculando/validando seus próprios métodos e valores.

Preço válido e método disponível habilitam Flash para o CEP. Não mostramos os minutos do motoboy: o provedor mede a partir da consulta, não da saída. Agenda, fuso e exceções da loja determinam “Receba hoje” ou próximo envio. Sem agenda confiável, o horário fica a confirmar. PAC Mini e Sedex só aparecem quando retornados e ficam sempre visíveis, inclusive com Flash.

O shortcode antigo `[ctwpml_cep]` continua disponível com seu contrato de resposta original. O transporte de CEP agora é compartilhado, com erros seguros e proteção de uso. A cotação do produto nunca escreve `freteData`, WC Session, endereço, frete escolhido ou carrinho. O prompt automático antigo de geolocalização é suprimido apenas na página que contém o novo componente habilitado.

## Cache, limites e falhas

- Cache de navegador e servidor por até 1.800 s. A chave no servidor é opaca; só a resposta normalizada é guardada. No navegador guarda CEP e métodos mínimos, sem credenciais ou endereço completo.
- Reload não renova o prazo. Trocar o CEP invalida a apresentação anterior. Cache inválido/expirado fica neutro. Sem armazenamento, continua em memória durante a página.
- A agenda é reavaliada sem refazer a cotação externa: no máximo uma consulta por minuto enquanto há Flash válido e a página está visível. Requisições não se sobrepõem; falha deixa o horário a confirmar.
- Limite atual do transporte: 12 consultas externas por minuto por REMOTE_ADDR e 120 por minuto na instalação, com contador protegido pelo mutex de banco já usado pelo painel. Cache do servidor não consome consulta externa. Endereços de rede compartilhados compartilham esse limite.
- Limite de eventos: 60 lotes/minuto por origem; agenda: 60/minuto por origem. Sem dados pessoais nos eventos.
- Timeout do provedor: 15 s; produto/consulta manual: 18 s; resposta limitada a 128 KiB. Sem repetição automática de cotação.
- Erro, fechamento, limite ou recusa do CEP não bloqueiam a compra. Alterar o campo/cancelar descarta a resposta antiga. O bloqueio temporário só afeta a consulta de frete.

## Apresentação Flash

A resposta já exibe todos os fretes antes da apresentação. Somente uma consulta nova com cobertura e agenda para hoje exibe o raio/mensagem por 2,3 s. Cache/reload, Correios, erro e próximo dia não repetem a animação.

O elemento fica diretamente no body, em top layer não modal quando suportado e fixed como fallback. Cobre a viewport inteira, com margem/borda zeradas, fora de `transform`, `overflow` e cantos arredondados do Elementor. Não captura cliques, não muda foco e some ao confirmar compra ou ocultar a página. Movimento reduzido mantém só a mensagem estática. O navegador/OS continuam controlando suas próprias barras externas à página.

## Rastreabilidade e teste

Eventos técnicos vão ao **checkout-flow.log**, pelo coletor `ctwpml_product_quote` com nonce e campos permitidos. Ative o debug do plugin para guardar/exportar esse arquivo pelo painel já existente. Não cria pessoa sem identificação no CRM apenas por visitar o produto.

| Ação | Evidência |
| --- | --- |
| Abrir/dispensar diálogo | MODAL_OPEN / MODAL_DISMISSED |
| CEP inválido | INPUT_INVALID, sem consulta externa |
| Início e resposta | REQUEST_START / REQUEST_RESULT, operação opaca, versão, fonte e duração |
| Método aceito/descartado | METHOD_NORMALIZED, método, accepted/unavailable/invalid_price/absent, presença booleana de rótulo/preço; sem valores ou corpo bruto |
| Erro/cancelamento/timeout | REQUEST_FAILED / REQUEST_CANCELLED / REQUEST_TIMEOUT |
| Reaproveitamento/expiração | CACHE_HIT / CACHE_EXPIRED |
| Apresentação confirmada | FLASH_SHOWN |
| Agenda atualizada/indisponível | DISPATCH_REFRESH / DISPATCH_UNKNOWN |
| Saída da página | PAGE_EXIT, envio sem bloquear navegação |

Versão do evento emitido e versão PHP ficam separadas. A coleta não grava CEP, contatos, payload bruto nem URL do provedor. Rede/fechamento abrupto podem impedir a entrega de um evento do navegador; a compra não espera logs.

Validação local: serviço e endpoint reais com adaptadores de WordPress/provedor; escrita/leitura do arquivo real de logs; cache, limites, nonce/origem/escopo, erro de provedor e ausência de mutação do carrinho. Navegador em 320/390/768/1280 com CSS conflitante tardio, portal dentro de contêiner Elementor recortado, fretes visíveis, reload, erro/limite, área útil reduzida, inserção tardia e armazenamento bloqueado.

No sandbox, atualizar pelo Git Updater, abrir um produto habilitado e testar CEP com/sem motoboy; conferir que todos os métodos e preços coincidem com o retorno real. Fazer o percurso Comprar agora e Adicionar ao carrinho, repetir reload e alterar CEP. Conferir horários antes/depois do corte e em fechamento manual. Testar teclado físico em iOS/Android/PWA e conferir os eventos PRODUCT_QUOTE no arquivo exportado.

Não foi feita chamada real ao webhook nem atualização do site nesta entrega. Para reverter só a consulta, desligar o campo por produto. Para reverter a entrega inteira, reinstalar a versão anterior do plugin; histórico/SKU/pedidos permanecem nativos. Próxima frente: otimização do espelho/página do motoboy conforme o blueprint aprovado.
