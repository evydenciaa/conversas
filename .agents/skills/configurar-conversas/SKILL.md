---
name: configurar-conversas
description: Primeira execução ou mudança de release do CRM; valida ambiente local, SSH, cobertura e mapeamento de campanhas. Não usar para enviar mensagens ou alterar produção.
---
1. Leia AGENTS.md, [contrato](../../../docs/contract.md) e [mapa CRM](../../../docs/crm-evidence.md).
2. Confirme a autorização do operador, host key e usuário restrito; valide versão/release, bootstrap, conexão somente leitura e timezone. Não copie segredos.
3. Revise o extrator e adapte apenas arquivos locais quando o schema divergir. Confirme instância, índices, histórico, campanhas e itens que realmente representam proposta. Identifique fontes de saída e legados. Não marque cobertura como completa sem prova.
4. Crie config.local.json a partir do exemplo. Registre evidências sanitizadas em .private/preflight.md. Confirme política de processamento pelo modelo.
5. Execute testes e demo. Se aprovado, use atualizar-conversas. Caso contrário, informe bloqueio; não tente corrigir a VPS.
