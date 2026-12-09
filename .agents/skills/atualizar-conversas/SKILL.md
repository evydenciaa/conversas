---
name: atualizar-conversas
description: Atualiza o snapshot de produção, classifica conversas novas ou alteradas pelo modelo nativo e gera o HTML local.
---
1. Leia AGENTS.md, docs/contract.md e skill extrair-crm-readonly. Na primeira execução, valide o schema e configure config.local.json fora do Git. Valide novamente se a release mudar.
2. Execute python scripts/pipeline.py extract. Confira manifesto, contagens e erros. Se falhar, preserve o relatório anterior.
3. Execute python scripts/pipeline.py prepare. Use classificar-conversas em todos os arquivos .private/pending; o hash muda quando fatos ou mensagens mudam. Não classifique somente a última mensagem.
4. Execute python scripts/pipeline.py build. Não ignore classificação faltante ou inválida.
5. Use validar-portal, abra dist/index.html localmente e informe contagens reais, cobertura e caminho. Não faça deploy.
