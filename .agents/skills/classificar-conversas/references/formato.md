# Formato V3
packet.json contém packet_id, shared (rubric_hash, ad_phrases, outbound_complete) e contacts. Cada contato tem id, fingerprint, messages. Retorne somente arquivo JSON:
```json
{"packet_id":"copiar do pacote","answers":[{"id":"copiar","fingerprint":"copiar","natal_interest":"yes","origin":"unknown","intent_ids":["123"],"summary":"Cliente solicitou valores; não há resposta pertinente localizada.","questions":[{"question_id":"123","text":"Quais os valores?","state":"no_visible_reply","answer_ids":[],"reason":"Não há resposta correspondente no histórico."}],"limbo":true,"confidence":"medium"}]}
```
natal_interest yes/no/uncertain; origin confirmed/probable/unknown; confidence high/medium/low; state answered/partial/wrong/no_visible_reply/uncertain. IDs strings exatos. Resposta posterior precisa ID outbound; empate entre fontes distintas exige revisão. Se pacote oversized, salvar somente objeto individual em .private/answers/<id>.json. Resumos até 500 caracteres; sem PII, valores/horários inventados, análise técnica ou explicação redundante. ad_hints indica presença de campos, não atribuição confirmada. O pipeline decide fatos comerciais separadamente.
