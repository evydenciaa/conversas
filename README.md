# Conversas — auditoria comercial local

Portal estático de conversas, orçamento e perguntas pendentes. O código é público; os dados reais nunca são versionados. Nenhum deploy na VPS do CRM, nenhuma mensagem enviada.

## Primeira execução no Antigravity
1. Clone este repositório e abra sua raiz como workspace local.
2. Leia AGENTS.md; selecione o agente auditor-conversas ou invoque /atualizar-conversas.
3. Copie config.example.json para config.local.json. Preencha apenas alias SSH configurado no OpenSSH, caminho absoluto do Laravel, conta principal, período e mapeamento de campanhas/etapas. A investigação da release e do schema é obrigatória antes de marcar as verificações.
4. Use /configurar-conversas na primeira execução; use /atualizar-conversas nas seguintes. O agente executa os scripts locais, analisa os lotes com seu próprio modelo (não há API de IA no projeto), valida todas as classificações e abre dist/index.html.

Comandos a partir da raiz (Python 3.10+ e OpenSSH; nenhuma dependência Python externa):
    python scripts/pipeline.py extract
    python scripts/pipeline.py prepare
    # Agente analisa .private/pending/*.json e grava .private/answers/<id>.json
    python scripts/pipeline.py build
    python scripts/pipeline.py demo

O comando demo gera dist/demo.html com dados fictícios. A extração real requer configuração validada e acesso SSH. A cada atualização repetir extract/prepare/análise/build. Resultados sem alteração de conteúdo/fatos mantêm o mesmo hash e podem ser reaproveitados. O snapshot anterior permanece se a nova extração falhar.

## Arquitetura
- scripts/extract.php: leitura remota via stdin, Laravel instalado, transação MySQL somente leitura, exporta campos permitidos em JSONL. Não instalar/copiar arquivos na aplicação.
- scripts/pipeline.py: transporte SSH, agrupamento, lotes de IA, validação, exportações e renderização.
- portal/template.html: interface independente, pesquisa, filtros, sanfonas e ordem por última mensagem real.
- .agents/: agente nativo e habilidades de extração, análise semântica, atualização e validação.
- docs/contract.md: contrato e limites das evidências.

## Segurança
Não usar GitHub Pages, nem publicar dist/index.html em endereço público: ele contém dados pessoais mesmo quando ocultos na interface. Se desejar hospedar futuramente, usar hospedagem separada com autenticação real no servidor, HTTPS, acesso restrito, sem indexação/cache público e política de retenção. Nunca publicar .private, credenciais ou arquivos brutos. Não há upload/deploy automatizado. Antes de permitir leitura de conteúdo pelo modelo do Antigravity, verificar política de privacidade e autorização da empresa; o workspace não implica processamento offline. Reduzir dados identificáveis no material semântico. Se a autorização não estiver confirmada, interromper somente a classificação por IA.

A cobertura de mensagens enviadas manualmente pode ser incompleta. Ausência de registro não prova ausência de resposta. O sistema separa fato observado, ausência de evidência e revisão; não reenvia nada.

## V2
Veja docs/antigravity.md e docs/crm-evidence.md. Compra e supressões observadas agora têm consultas canônicas; ausência de supressão universal e cobertura histórica continuam inconclusivas até validação. O relatório é revisão assistida, não lista de disparo certificada.

## V3 — operação compacta
Primeira vez /configurar-conversas; rotina /atualizar-conversas. Depois de extract e prepare, rode next_packet, leia só .private/packet.json, grave packet.answers.json e rode accept. Repita até status=0; então build. Veja a skill de classificação. Cada pacote tem até 8 conversas e aproximadamente 20 KB por padrão; longas são tratadas à parte sem truncar. Cache pela rubrica/conversa/cobertura, fatos comerciais calculados separadamente. Gates query_plan_verified/timezone_verified obrigatórios. Ainda não certificado em produção; ver docs/auditoria-v3.md.
