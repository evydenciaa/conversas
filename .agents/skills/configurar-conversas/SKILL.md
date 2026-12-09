---
name: configurar-conversas
description: Preflight inicial ou mudança de release; valida SSH, schema, timezone e custo SQL. Não usar em atualização rotineira.
---
Leia [gates V3](../../../docs/auditoria-v3.md) e [fontes CRM](../../../docs/crm-evidence.md). Valide descoberta de customizações no workspace Conversas. Obtenha alias SSH autorizado, caminho e usuário MySQL SELECT-only; não adivinhe. Inspecione release e bootstrap sem efeitos colaterais, SHOW GRANTS e EXPLAIN de todas as famílias de consultas. Verifique timezone e campanhas/itens reais. Se custo alto, refatore localmente antes da extração. Grave evidências sanitizadas em .private/preflight.md e config.local.json conforme exemplo; flags só após prova. Confirme autorização para processamento nativo. Rode testes e demo; se aprovado use atualizar-conversas. Se bloqueado, faça somente melhorias locais e informe o acesso que falta.
