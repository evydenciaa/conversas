---
name: extrair-crm-readonly
description: Examina fontes do CRM e executa extração de webhooks, cliques e fatos comerciais somente leitura. Não usar para reparar filas, reprocessar ou alterar CRM.
---
Leia [mapa de evidências](../../../docs/crm-evidence.md) e [contrato](../../../docs/contract.md). Inspecione release e schema real; compare com o SHA de referência. Verifique bootstrap sem efeitos colaterais, credenciais de leitura, escopo de conta/instância, UTC e cobertura. Valide queries via EXPLAIN e limites de volume. Use o extrator existente, não copie o banco inteiro. Adapte localmente fontes de saída, legados e supressões se necessário. Não marque flags de cobertura sem prova. Preserve o último snapshot válido e registre contagens e lacunas.
