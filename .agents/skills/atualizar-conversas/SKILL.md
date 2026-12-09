---
name: atualizar-conversas
description: Atualiza snapshot local e classifica somente conversas novas ou alteradas. Não usar para deploy ou disparos.
---
1. Conferir config.local.json e release autorizada; se ausente/mudou, configurar-conversas.
2. Executar python scripts/pipeline.py extract; verificar retorno/contagens. Não substituir relatório anterior se falhar.
3. Executar python scripts/pipeline.py prepare; se respostas pendentes de importação, executar accept antes. Use classificar-conversas apenas quando status indicar pendências.
4. Executar python scripts/pipeline.py build e validar-portal. Abrir dist/index.html.
Não ler fonte dos scripts nem documentação técnica repetidamente. Não reclassificar cache válido; não inventar resposta para completar lote. Reportar contagens, cobertura e caminho. Sem upload automático.
