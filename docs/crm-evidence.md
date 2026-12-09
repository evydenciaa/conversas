# Mapa técnico — referência da auditoria
CRM: hypeneural/evydencia-crm, SHA de referência de5fb5e1584c69605f0b2354a5479cb0a4ee4bd7. Não é prova da release atualmente em produção.

| Evidência | Fonte |
|---|---|
| Inbox original, inclusive orphan e failed | WhatsappHookController, ZapiInboundWebhookHandler, ProviderWebhookEvent.payload_encrypted |
| Clique estruturado | buttonReply.buttonId ou buttonsResponseMessage.buttonId; chatbot_intent=btnNatal |
| Identidade | ResolveProposalCustomer::exactCandidates, BrazilMobilePhone |
| Compra | NatalCommercialConversionPolicy::decisionsForCustomers e NatalValidOrdersQuery::getValidCustomerIds; divergências exigem revisão |
| Consentimento | NatalHumanOptOutGuard::check sem lock e ProposalSuppressionChecker::check; ampliar para regras por customer_id antes de certificar elegibilidade |
| Clique e intenção | natal_proposal_clicks, proposal_intents; request_id, phone_lookup_hash |
| Execução | proposal_dispatches e campaign_scheduled_contacts/scheduleds |
| Primeira etapa | ProcessProposalFirstStage::items: schedule_id, contact_id, first_stage_id, canal WhatsApp |
| Texto outbound complementar | campaign_stage_action_delivery_items.rendered_payload_snapshot, apenas com evidência de submissão e mapeamento validado; não confundir payload preparado com envio |
| Ack automático | natal_proposal_click_messages.kind=ack; não é proposta |

O código V2 usa a instância ligada à conta, captura referência de mensagem e a primeira chave de botão não vazia, consulta intents, legados mapeados, compras canônicas e supressões observadas. Ainda não certifica ausência de todas as fontes legadas ou consentimento global. A consulta legada usa campanhas explicitamente mapeadas e variantes atuais; ampliar somente após validação de aliases, escopo temporal e snapshots da produção. Se houver envio anterior, a dúvida posterior pode permanecer aberta. Item aceito não prova entrega ou proposta completa; mapear todos os itens necessários antes de certificar completude. Não interpretar horário de jobs como atividade do cliente. Mensagens manuais próprias podem não estar registradas; extrair fontes complementares com IDs e direção, sem inventar texto.

A transação read-only é aplicada após bootstrap: antes de rodar, confirmar usuário de banco somente leitura e que service providers não escrevem em cache, filas, logs ou outros serviços. Não executar se não houver garantia. Validar timezone e desempenho; consulta por telefone ainda deve ser medida e otimizada se o volume for grande.

## Complemento V2.1 de mensagens enviadas
ZapiWhatsAppProvider::extractPayload usa payload.payload ou payload; endpoints de texto aceitam message/text/body. O extrator consulta campaign_stage_action_delivery_items por conta e destinatário, janela de recibo e ID de provedor, apenas texto persistido com recibo positivo e sem failed_at. Não transforma mídia, reação ou agendamento em resposta textual. Rotula fonte campaign_delivery e nível de recibo. Deduplica preferindo callback real por direção e provider_message_id. ChatbotConversationService guarda received_message e zapi_message_id; CreatedByHookSendMessage é apenas marcador, não conteúdo. Não completar texto por suposição. Aceite de campanha ainda não é entrega ao cliente. Saída manual e bot externo permanecem lacunas. Validar índice de provider_recipient e volume por conta antes de ampliar janela.
