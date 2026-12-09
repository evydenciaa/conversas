---
name: extrair-crm-readonly
description: Diagnostica lacunas de fontes e consultas SQL em produção somente leitura; não usar para atualizar relatório já configurado.
---
Leia docs/auditoria-v3.md e docs/crm-evidence.md. Compare release real e schema; valide índices e EXPLAIN antes da consulta completa. Não sondar hosts, executar Health/Doctor, enviar, alterar ou instalar. Consultar apenas com credencial SELECT-only e bootstrap seguro. Corrigir extrator local se necessário; validar contagens, timestamps e lacunas. Não certificar saída manual ou atribuição paga sem evidências.
