---
name: validar-portal
description: Audita integridade do snapshot, evidências das classificações, filtros e HTML antes de entrega.
---
Execute python -m unittest discover -s tests e python scripts/pipeline.py demo. Confirme que todos os arquivos de análise têm hash atual e IDs válidos, e que perguntas respondidas apontam mensagens posteriores. Audite amostras de clique sem despacho, ack sem proposta, despacho anterior, envio posterior, compra, opt-out, áudio, identidade ambígua e outbound incompleto. Teste filtros, ordenação, sanfona e pesquisa no navegador; HTML deve abrir offline, escapar mensagens e não carregar assets de terceiros. Verifique git status e git check-ignore .private/ dist/ config.local.json. Não subir HTML com dados reais. Registre o que não pôde ser comprovado.
