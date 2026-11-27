# Modelo de Dados: App do participante (MVP)

Duas tabelas novas na api; nenhuma de negócio. Datas com `dateTime` (Princípio VI). Nenhuma
coluna de tenant (constituição), mas nenhuma unicidade global por e-mail (Princípio VIII).

## `codigos_acesso`

Pedido de entrada por e-mail. Dado pessoal: e-mail.

| Campo | Tipo | Regra |
|---|---|---|
| `id` | bigint | |
| `email` | string(254), índice | minúsculas, sem espaços |
| `codigo_hash` | string | hash do código de 6 dígitos |
| `expira_em` | dateTime | emissão + 10 min |
| `tentativas` | unsigned tinyint, padrão 0 | bloqueia o código no 5º erro |
| `usado_em` | dateTime, nulo | preenchido na verificação bem-sucedida |
| `created_at`/`updated_at` | | |

- Um novo pedido invalida (apaga) os códigos abertos do mesmo e-mail.
- Ciclo: criado → (usado | vencido | bloqueado). Apagado pela limpeza agendada depois de 1 dia.

## `sessoes_participante`

Um aparelho autenticado. Dado pessoal: e-mail.

| Campo | Tipo | Regra |
|---|---|---|
| `id` | bigint | |
| `email` | string(254), índice | o dono; sem unicidade |
| `token_hash` | char(64), único | SHA-256 do token; o token em si nunca é guardado |
| `aceite_versao` | string(30) | versão do texto de privacidade aceito (do pacote do tenant) |
| `aceite_em` | dateTime | |
| `aparelho` | string(80), nulo | rótulo informado pelo app, para a pessoa reconhecer |
| `ultimo_uso_em` | dateTime | renovado a cada uso; sessão morre após 90 dias sem uso |
| `revogada_em` | dateTime, nulo | logout ou exclusão |
| `created_at`/`updated_at` | | |

- Ciclo: criada na verificação → (revogada | inativa por 90 dias → apagada).
- Exclusão LGPD do e-mail: apaga as linhas das duas tabelas (e a consulta LGPD mostra quantas
  existiam).

## Dados lidos (não alterados)

- `certificados`: `email`, `tipo`, `titulo`, `carga_horaria`, `atividades`, `codigo`,
  `pdf_caminho`, `pdf_sha256`, `emitido_em`, `revogado_em`, `anonimizado_em`, `edicao_id`.
- `edicoes` + `config('certificados.edicoes.<ano>')`: ano, número e data da edição (dívida
  legada de ano único mantida onde já está; este módulo não a amplia).

## Modelos do lado do app (não persistidos na api)

- **Pacote de tenant** (`Tenant`): ver [contracts/pacote-de-tenant.md](contracts/pacote-de-tenant.md).
  Carregado uma vez na abertura, imutável, entregue a toda a árvore de widgets.
- **Módulo**: `id`, rotas, item de navegação opcional.
- **Sessão local**: token no armazenamento seguro; e-mail em memória; PDFs abertos no cache.

## Multi-tenant

Com tenants, as duas tabelas ganham `tenant_id` e o e-mail passa a ser considerado por tenant:
o mesmo e-mail em dois produtores gera códigos e sessões distintos. Como não há unicidade de
e-mail, a migração só acrescenta a coluna e o escopo. O `aceite_versao` já registra o texto
usado, que passa a ser do tenant.
