# Contrato operacional

## Fontes
Inbox durável provider_webhook_events: ReceivedCallback (text.message, buttonReply.buttonId ou buttonsResponseMessage.buttonId), payload criptografado recuperado pelo cast Laravel instalado. Redacted sozinho não contém texto. Incluir orphan/failed/ignored legítimos. Excluir grupos/newsletters/status técnicos e mensagens waiting; fromMe quando disponível é outbound. Identificar conta e instância. Dedupe por conta/messageId; occurred_at, fallback received_at. Cobertura outbound manual é desconhecida até prova contrária.

Cruzar natal_proposal_clicks (webhook_event_id e request_id, status, reason, deadline), natal_proposal_click_messages (ack não é proposta), proposal_intents, proposal_dispatches, proposal_flows, campaign_scheduleds/contacts e delivery_items/deliveries; conferir fontes legadas. Usar primeira etapa verificada por campanha e itens relevantes, não qualquer envio de campanha. Aceite com ID de provedor não é entrega; falha/unknown/submitting não autorizam reenvio. Reconciliar por telefone normalizado e solicitação; clique deduplicado pode ter despacho anterior. NatalValidOrdersQuery e ResolveProposalCustomer para compras e identidade; supressões canônicas para contato. Se cobertura legada ou supressões não verificadas, marcar revisão. A versão inicial não prova completude de registros legados ou textos enviados fora do CRM; o agente deve confirmar e ampliar fontes localmente se necessário.

## Formato dos lotes
Um arquivo por telefone (ID pseudônimo estável), hash sobre versão, mensagens e fatos. Mensagens têm id, at UTC ISO, direction, text, button e tipo. O agente grava .private/answers/<id>.json:
    {
      "id": "copiar do lote",
      "fingerprint": "copiar do lote",
      "natal_interest": "yes|no|uncertain",
      "origin": "confirmed|probable|unknown",
      "intent_ids": ["id de mensagem recebida"],
      "summary": "Resumo curto, sem dados identificáveis",
      "questions": [
        {"question_id":"id recebido","text":"pergunta ou pedido resumido",
         "state":"answered|partial|wrong|no_visible_reply|uncertain",
         "answer_ids":["ids outbound posteriores"],
         "reason":"justificativa com base no contexto"}
      ],
      "limbo": true,
      "confidence": "high|medium|low"
    }
Use arrays vazios quando apropriado. Perguntas múltiplas no mesmo evento podem ter mesmo question_id, textos distintos. Para answered, partial, wrong, exigir evidência posterior; para wrong, explicar contradição verificável. Se ausência de resposta visível e cobertura outbound incompleta, mostrar explicitamente a limitação. Não inventar resposta. limbo indica pendência plausível, não certeza. O pipeline calcula flags técnicas separadamente da IA e não deixa a IA alterar compra ou envio. Não classificar como sem proposta comprovada quando histórico não coberto.

## Atualização
Snapshot inteiro do período configurado, com corte fixo. Cada execução reavalia fatos para todos os telefones encontrados; consultas por lotes limitados. Hash permite reaproveitar análises idênticas. Registros tardios podem aparecer no próximo snapshot. Se o volume exceder limite, dividir janela ou ampliar cuidadosamente após EXPLAIN, sem truncar silenciosamente. Snapshot em múltiplas transações não é atomicamente consistente: janela e horários registrados, revalidar casos antes de agir. A consulta por candidato inclui todo histórico de proposta da temporada, não apenas período da conversa. Não confundir falta de registro com falta de envio.

## Complemento de saída
Mensagens de campanha podem ter ID delivery:<id> e source=campaign_delivery, receipt=accepted|sent|delivered|read. A IA deve distinguir campanha automática de resposta humana. Aceite é evidência de submissão, não entrega. Não considerar resposta suficiente apenas pela existência de campanha. Em empate temporal de fontes distintas, revisar causalidade em vez de inferir resposta. O snapshot registra supplemental separadamente da contagem de webhooks.

## V3 — classificação compacta
O modelo recebe mensagens minimizadas, IDs, fontes, rubrica por fingerprint, cobertura outbound e frases reais de anúncios; não recebe tabelas de despachos/compra, hashes comerciais ou recibos brutos. A IA retorna o mesmo JSON individual do contrato. python scripts/pipeline.py next_packet cria .private/packet.json; resposta .private/packet.answers.json no formato {"packet_id":"copiar", "answers":[... respostas individuais ...]}. python scripts/pipeline.py accept valida tudo antes de checkpoint. Para arquivo acima do orçamento, analisar individualmente em blocos, escrever resposta individual e rodar accept. Nunca truncar uma conversa. O script status informa apenas contagens. IDs ad_hints não confirmam origem; confirmed fica bloqueado até adaptador de prova verificada ser implementado. Cache semântico não depende de IDs de execução comercial: fatos são recalculados no build. A relação de proposta com último pedido é antes/depois/inconclusiva; um único recibo não certifica pacote completo.

O pacote V3 compartilha rubrica, cobertura e frases de anúncio em shared; não repita esses campos nas respostas. O limite é medido em bytes UTF-8, não tokens. A fila prioriza cliques explícitos e, dentro de cada grupo, mensagens recebidas recentes. Após aceitação, arquivos pendentes são removidos; respostas ficam privadas e reutilizáveis. Em retomada, execute accept antes de prepare se existir packet.answers.json.
