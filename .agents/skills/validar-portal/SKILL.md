---
name: validar-portal
description: Valida portal e regressões com fixtures fictícias; não publicar dados reais.
---
Execute python -m unittest discover -s tests e python scripts/pipeline.py demo. Verifique filtros, sanfona, ordenação Brasília, ausência de recursos externos, comprador/opt-out e nova solicitação após proposta. Verifique cobertura e contagens do snapshot real sem expor conteúdo. git status e git check-ignore .private/ dist/ config.local.json. Não confundir testes escritos com executados.
