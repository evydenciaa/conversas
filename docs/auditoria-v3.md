# Auditoria V3 — gates antes da produção
Referência CRM de5fb5e1584c69605f0b2354a5479cb0a4ee4bd7; Conversas a08836d antes da V3. Plano local do Antigravity aponta ausência de alias SSH autorizado e índice de provider_recipient. Não sondar hosts conhecidos. Confirmar acesso, usuário MySQL SELECT-only, caminho e release.
## Correções no extrator
- Um percurso keyset limitado para saídas de campanha em vez de uma busca por telefone na tabela de itens. A consulta ainda pode varrer muitas linhas; cap limita linhas retornadas, não linhas examinadas. EXPLAIN obrigatório para janela real, inclusive queries de identidade/legados/itens por telefone; se custo alto, usar réplica autorizada ou adaptar para lotes. Não acrescentar índices em produção.
- Epoch momment como fonte de entrada; fallback received_at bruto UTC. Saídas usam timezone da aplicação verificado. Não usar entrega tardia como data de envio. Confirmar timezone de colunas e sessão MySQL na VPS.
- Legendas, rótulos, status reply textual e hints de publicidade permitidos. Hints são presença de campos, não comprovação CTWA. Status reply btnNatal não é clique autorizado.
- Legados NULL e identidade capturada no snapshot, variantes com/sem nono dígito. Correspondência antiga pode ser ambígua; nunca liberar recuperação apenas por alias. Acks separados.
- Ainda restam consultas comerciais por contato. Antes de grande janela, medir EXPLAIN, latência e rows examined; batch de hashes, IDs e contatos se necessário. Não afirmar performance real sem medição.
## Bloqueadores
Sem alias SSH autorizado, sem configuração local validada, sem comprovação de saída manual e sem prova de supressões de todos os escopos. Não invocar availability/Doctor: CheckProposalInitialSend pode gravar cache e despachar ProbeProposalOutboundWorker. Não usar bot Colorindo como fonte genérica de mensagens sem verificar escopo e autorização. Não gerar relatório real fictício.

## V3 batch comercial
Cliques, intents, dispatches e legados agora são carregados em lotes de 200 contatos, acks em lotes de 500 IDs, com delimitação de temporada no horário validado. Aliases históricos ambíguos não são tratados como envio comprovado. Consultas de identidade, supressão e itens por execução continuam por contato/execução; EXPLAIN e piloto obrigatório. Nenhum índice ou mudança no CRM. Não certificar completude por esta refatoração.
