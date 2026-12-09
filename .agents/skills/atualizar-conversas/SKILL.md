---
name: atualizar-conversas
description: Reconsulta CRM por SSH somente leitura e regenera o portal local com análise nativa de conversas novas ou alteradas. Não usar para disparos ou deploy.
---
# Procedimento
1. Validar config.local.json e evidências de release. Se a configuração não existir ou a release mudar, usar configurar-conversas.
2. Rodar python scripts/pipeline.py extract. Conferir manifesto, contagens e cobertura. Se falhar, não substituir relatório anterior.
3. Rodar python scripts/pipeline.py prepare. Processar .private/pending em lotes usando classificar-conversas; salvar respostas por ID e fingerprint. Nunca inventar preenchimento.
4. Rodar python scripts/pipeline.py build; falha por classificação ausente exige corrigir antes de publicar localmente.
5. Usar validar-portal e abrir dist/index.html. Informar data de corte, contagens, pendências, cobertura e caminho. Nunca fazer upload automático.
