# Modelo de Dados: Cadastro único de pessoas (fase 1)

## `pessoas` (nova)
| Campo | Tipo | Observação |
|---|---|---|
| id | bigint | |
| nome | string(120) | da ficha mais confiável (lista de espera ou palestrante) |
| nome_normalizado | string(120), indexado | minúsculo, sem acento |
| email | string(254), indexado | minúsculas; **não único** |
| whatsapp | string(30), nulo | |
| cidade | string(120), nulo | |
| uf | char(2), nulo | |
| genero | string(20), padrão `nao_informado` | |
| linkedin | string(300), nulo | |
| minibio | text, nulo | |
| foto_caminho | string, nulo | `pessoas/{arquivo}` no `s3` |
| empresa | string(160), nulo | texto até a fase 3 |
| cargo | string(120), nulo | texto até a fase 3 |
| anonimizado_em | dateTime, nulo | |
| created_at, updated_at | | |

Índice composto (`email`, `nome_normalizado`) para a regra 3. Sem `edicao_id`.

## Colunas novas
`pessoa_id` (bigint, nulo, indexado, FK com `nullOnDelete`) em `waitlist_entries`,
`participantes`, `palestrantes`, `certificados`. Sem NOT NULL; sem `timestamp` após `timestamp`.

## Relações
- Pessoa 1—N ficha de origem (as quatro tabelas).
- Ficha → edição (`edicao_id`) → o caminho até o dono para o tenant futuro. A lista de espera
  não tem edição (caso fraco, ver spec).

## Regras de validação
- E-mail: `email:rfc`, até 254, minúsculas ao gravar.
- UF: uma das `Palestrante::UFS`; gênero: `Palestrante::GENEROS`.
- Pessoa anonimizada: sem perfil, e-mail `anonimizado+{id}@anonimizado.invalid`, foto removida.

## Transições
- Ficha sem pessoa → vinculada (regra de vínculo ou consolidação).
- Pessoa ativa → anonimizada (LGPD). Irreversível.
