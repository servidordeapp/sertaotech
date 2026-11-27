# Especificação: cadastro único de pessoas e organizações

Item 1 do [roadmap](ROADMAP-PLATAFORMA.md). Rascunho de 2026-11-26, com as
respostas da primeira revisão incorporadas. Nada aqui está construído.

## Problema

A mesma pessoa aparece em tabelas que não se conhecem:

| Tabela | Escopo | O que identifica a pessoa |
|---|---|---|
| `waitlist_entries` | global, por `tipo` (participante, palestrante, patrocinador) | `email` + `tipo` |
| `participantes` | por edição, uma linha por ingresso | `ingresso` (o e-mail pode ser compartilhado: casal, mãe e filho) |
| `palestrantes` | por edição | `email` por edição |
| `certificados` | por edição, um por pessoa e papel | cópia de `nome` e `email` |
| `orcamento_receitas` | por edição, patrocinador como texto livre | `patrocinador` (string) e `waitlist_entry_id` |
| `emails_enviados` | global | `para` |

O único elo é o e-mail, usado em joins soltos (`WaitlistEntry::presencas()`,
`LgpdController`). Não dá para responder "o que sabemos sobre esta pessoa?" nem
"quem palestrou em 2026 e patrocinou em 2027?" sem juntar tudo à mão. Empresa não
existe como entidade: é um texto repetido em cada ficha.

## Objetivo

1. Uma **pessoa** e uma **organização** por identidade real, com histórico entre
   edições.
2. Uma **ficha consolidada** com linha do tempo (o que aconteceu, quando, com
   quem).
3. Sem reescrever os módulos atuais: eles continuam donos dos seus dados.

## Fora do escopo

- Ingresso, check-in e venda (itens 2 e posteriores do roadmap).
- Campanhas segmentadas (item 3), que só consomem este cadastro.
- Tarefas e lembretes. A ficha deixa o gancho (`pessoa_id`), nada mais.

## Decisões de modelo

**D1. Pessoa é global, não por edição.** Nova tabela `pessoas`, sem `edicao_id`.
O que é de uma edição (cachê, etapa do funil, ingresso) continua nas tabelas
atuais.

**D2. A pessoa é a fonte do perfil; as fichas de edição guardam só o que é
daquela edição.** Nome, WhatsApp, cidade, UF, gênero, LinkedIn, minibio, foto,
empresa e cargo sobem para `pessoas`, para toda pessoa ter um perfil completo.
As colunas equivalentes de `palestrantes` deixam de ser editadas (o formulário
passa a gravar na pessoa) e saem depois de uma versão. Continuam como cópia
congelada: `certificados` (o que foi impresso não muda) e `participantes` (dado
que veio da plataforma de venda).

**D2b. Um e-mail é, em regra, uma pessoa; a exceção é decidida por um
humano.** Quem se cadastra com outro e-mail é outra pessoa; não há vários
e-mails por pessoa. Mas dois e-mails iguais podem ser duas pessoas (casal, mãe e
filho). Isso é decidido por `admin` na consolidação (ver "Consolidação
interativa"), nunca por heurística. Por isso `pessoas.email` **não é único**:
é indexado, e o que garante a unicidade é a regra de vínculo abaixo.

**D3. Organização é entidade própria**, ligada à pessoa por `pessoa_organizacao`
(cargo, desde, até). `orcamento_receitas.patrocinador` ganha `organizacao_id`
nullable, mantendo o texto.

**D4. Vínculo é feito por regra explícita, nunca por adivinhação silenciosa.**
Ver "Regras de vínculo".

**D5. Mudança de dado pessoal na pessoa passa por `Auditoria::registra`**, como
no resto do painel.

### Tabelas novas

`pessoas`

- `id`, `nome`, `nome_normalizado`, `email` (minúsculas, indexado, não único), `whatsapp`, `cidade`, `uf`,
  `genero`, `linkedin`, `minibio`, `foto_caminho`, `empresa`, `cargo`
- `anonimizado_em`, timestamps

`empresa` e `cargo` são texto até a organização existir (fase 3); depois viram
o vínculo `pessoa_organizacao`.

`organizacoes`

- `id`, `nome`, `nome_normalizado` (único: minúsculas, sem acento e sem sufixo
  tipo "ltda"), `site`, `cidade`, `uf`, timestamps

`pessoa_organizacao`

- `pessoa_id`, `organizacao_id`, `cargo`, `desde`, `ate`

`anotacoes_pessoa` (fase 2)

- `pessoa_id` ou `organizacao_id`, `user_id`, `texto`, `tipo` (nota, ligação,
  reunião), `ocorreu_em`, `tipo_visivel` (ver Permissões)

### Colunas novas em tabelas existentes

`pessoa_id` nullable, `nullOnDelete`, indexado, em: `waitlist_entries`,
`participantes`, `palestrantes`, `certificados`. `organizacao_id` nullable em
`orcamento_receitas`.

## Regras de vínculo

Regra geral, para qualquer origem com e-mail (lista de espera, palestrante,
participante, certificado manual):

1. O e-mail não tem pessoa: **cria** a pessoa.
2. O e-mail tem **uma** pessoa: vincula a ela, seja qual for o nome do registro
   (nome abreviado, por exemplo).
3. O e-mail tem **duas ou mais** pessoas (decidido na consolidação): vincula à
   que tem o mesmo `nome_normalizado`; se nenhuma tem, o registro fica **sem
   pessoa** e aparece em uma contagem na ficha e no relatório.

| Origem | Observação |
|---|---|
| `waitlist_entries`, `palestrantes` | O e-mail é da própria pessoa; a regra geral basta. |
| `participantes` | O e-mail pode ser compartilhado (casal, mãe e filho) ou vir com o nome abreviado. Ingresso guarda o próprio `nome`; a ficha mostra os "nomes usados". |
| `certificados` | Herda o `pessoa_id` do participante ou do palestrante de origem; os adicionados à mão seguem a regra geral. |
| `orcamento_receitas` | Só na fase 3: vincula à organização por nome normalizado; sem correspondência, fica sem organização. |

## Consolidação interativa

`php artisan pessoas:consolidar` percorre as fontes. Para cada e-mail cujos
registros têm **mais de um nome normalizado** (hoje, cerca de 60 em
`participantes`), pergunta ao operador, em vez de decidir sozinho:

```
ana@exemplo.com  (3 registros)
  - Mayk Douglas              (2025, ingresso 9912)
  - Mayk Douglas dos Santos Lima (2026, ingresso 14031)

Como tratar este e-mail?
  [1] Uma pessoa só
  [2] Pessoas diferentes (uma por nome)
  [3] Decidir depois
```

- **Uma pessoa:** pergunta qual nome usar, entre os que existem no banco, mais
  "digitar outro". Quando um nome contém todas as palavras de outro, o mais
  completo vem pré-selecionado e Enter aceita.
- **Pessoas diferentes:** cria uma pessoa por nome e vincula cada registro à sua.
  Com três ou mais nomes em que só alguns são a mesma pessoa, a consolidação
  não tenta combinações parciais: crie uma pessoa por nome e junte as
  duplicadas depois, pela mesclagem (fase 3), ou responda "Decidir depois".
- **Decidir depois:** nada é criado para esse e-mail; os registros ficam sem
  pessoa e o e-mail volta a ser perguntado na próxima execução.

Detalhes:

- **Idempotente:** e-mail que já tem pessoa(s) não é perguntado de novo. A
  resposta fica registrada nas próprias pessoas criadas, sem tabela de decisões.
- `--dry-run` percorre e pergunta, mas não grava; mostra o resumo.
- `--sem-perguntar` (para execução automática ou sem terminal): com nomes em
  que um contém o outro, assume "uma pessoa" com o nome mais completo; nos
  demais, "decidir depois". Sem terminal e sem essa opção, o comando recusa
  rodar.
- A pergunta usa os nomes de **todas** as fontes do e-mail, não só de
  participantes; o nome vindo da lista de espera ou do palestrante aparece
  marcado, por ser o que a própria pessoa ou o time digitou.
- Cada decisão é gravada em `Auditoria::registra` com o operador (usuário do
  sistema, no terminal: o próprio `admin` identificado no início).

**Mesclagem de duplicatas** (fase 3, só `admin`; é também como se corrige uma decisão da consolidação): junta duas pessoas ou duas
organizações, por exemplo para corrigir um e-mail digitado errado; todos os `pessoa_id` apontam para a sobrevivente, a outra fica
guardada com `mesclada_em` e `mesclada_em_id`, e a ação é auditada. É manual de
propósito: mesclar errado mistura histórico de pessoas diferentes e é caro de
desfazer.

## Ficha consolidada

Tela `/pessoas/:id` (e `/organizacoes/:id`):

- **Cabeçalho:** dados vigentes, organizações e cargos.
- **Participação por edição:** uma linha por edição com o papel (participante,
  palestrante, patrocinador), a situação (compareceu, etapa do funil,
  certificado emitido) e o link para a ficha de origem.
- **Linha do tempo**, derivada na leitura e sem tabela própria na fase 1:
  inscrição na lista de espera, ingresso, presença, mudanças de etapa
  (`auditorias`), e-mails enviados (`emails_enviados`, por e-mail), certificados.
  Anotações manuais entram na fase 2.
- **Busca global** por nome, e-mail ou organização.

## Permissões

Os papéis hoje enxergam fatias: `comercial` só patrocinador, `curadoria` só
palestrante, `financeiro` nenhum tipo. A ficha consolidada **não pode furar
isso**: um cadastro único facilita juntar tudo, e esse é justamente o risco.

- A ficha só mostra, na participação e na linha do tempo, os eventos dos tipos
  que o papel já pode ver (`User::tiposVisiveis()`). `admin` vê tudo.
- Dados da própria pessoa (nome, e-mail, cargo) aparecem para quem tem acesso a
  pelo menos um dos papéis dela.
- Anotações têm o tipo de origem e seguem a mesma regra.
- `financeiro` não ganha acesso à ficha de pessoa; vê organização só no
  orçamento, como hoje.

## LGPD

- A prova de consentimento continua em `waitlist_entries` (versão e data do
  texto aceito), sem mover.
- **Exclusão:** `LgpdController` passa a localizar por `pessoa_id` além do
  e-mail e anonimiza a pessoa junto com as fichas, com o mesmo padrão
  `anonimizado+{id}`. A ficha consolidada mostra o que será apagado, como a tela
  atual.
- Quando o e-mail da solicitação pertence a mais de uma pessoa (casal, mãe e
  filho), a tela de LGPD mostra as duas e pede qual excluir; hoje ela age pelo
  e-mail e apagaria as duas.
- A organização não é dado pessoal e não é apagada; o cargo da pessoa nela sim.
- Anotações livres são dado pessoal: entram na exclusão e na exportação.

## Migração dos dados existentes

É o próprio `pessoas:consolidar` (seção acima). Ordem:

1. `waitlist_entries` e `palestrantes`: aplica a regra geral de vínculo.
2. Copia os campos de perfil do palestrante para a pessoa; se a mesma pessoa tem
   fichas diferentes, vale a mais recente. Copia também `foto_caminho`.
3. `participantes`: regra geral, com as perguntas dos e-mails de nomes
   diferentes.
4. Relatório final: pessoas criadas, fichas vinculadas, e-mails decididos como
   uma pessoa, como várias e adiados, e registros sem pessoa. Organizações só
   na fase 3.

Linhas anonimizadas ficam sem vínculo.

## Multi-tenant

A plataforma vai virar um SaaS, com outros produtores gerindo seus eventos. Hoje
há um tenant só (o Sertão Tech) e **esta funcionalidade não implementa
multi-tenancy**: nada de `tenant_id`, escopo global ou cadastro de produtores.
O que muda quando houver tenants, e o que já se evita agora:

| Ponto | Hoje (fase 1) | Com tenants |
|---|---|---|
| Escopo da pessoa | Global ao sistema inteiro | Global **ao tenant**: a mesma pessoa em dois produtores são dois cadastros, sem visibilidade cruzada |
| Unicidade do e-mail | Regra de vínculo sobre `pessoas.email` | A regra vale dentro do tenant; o mesmo e-mail em outro tenant cria outra pessoa |
| LGPD | O Sertão Tech é o controlador | Cada tenant é controlador dos seus dados e a plataforma, operadora; exclusão e consulta valem por tenant, e o aceite de consentimento é do texto de cada tenant |
| Papéis | `admin`, `comercial`, `curadoria`, `financeiro` globais | Papéis por tenant (a mesma pessoa pode ter papéis diferentes em tenants diferentes) |
| Fotos | `pessoas/{arquivo}` no bucket | Prefixo derivável do dono (por exemplo `{tenant}/pessoas/`) |
| Organizações (fase 3) | Nome normalizado único | Único dentro do tenant |
| `pessoas:consolidar` | Percorre tudo | Roda por tenant |

**O que a fase 1 faz para não encarecer a migração:**

- A pessoa se liga ao evento **pelas fichas de edição** (`edicao_id`), nunca
  direto a uma constante. Quando o tenant entrar na raiz (evento ou edição), a
  pessoa o herda pelo caminho existente: `pessoa → ficha → edição → evento →
  tenant`. Uma pessoa sem nenhuma ficha (só lista de espera, sem edição) é o
  caso fraco: hoje a lista de espera não tem `edicao_id`. A especificação da
  migração multi-tenant DEVE decidir se a lista de espera ganha o tenant
  diretamente.
- Nenhuma consulta de pessoa, busca ou ficha usa "todos" implícito: passam por
  um único ponto de escopo (`Pessoa::query()` encapsulado no controller/busca),
  onde o filtro de tenant entra depois.
- A busca global e as perguntas de `pessoas:consolidar` não comparam e-mails
  entre eventos de produtores diferentes (hoje não existe o caso, mas o código
  não pode assumir que não existirá).
- Nome do evento, textos legais e domínio nunca ficam fixos nesta
  funcionalidade; a tela mostra o que vier da edição.

**Fora do escopo desta funcionalidade:** o modelo de tenant, a migração dos
dados existentes para o tenant do Sertão Tech, o isolamento por tenant e os
papéis por tenant. Ficam para a especificação própria de multi-tenancy.

## Fases

1. **Cadastro e vínculo:** tabelas, colunas, comando de consolidação, vínculo
   automático nas telas atuais (novo palestrante, nova inscrição e novo
   participante já nascem com `pessoa_id`). Perfil editável na pessoa.
   Ficha consolidada e busca.
2. **Anotações** na ficha e na organização.
3. **Organizações** (empresa patrocinadora, parceira ou empregadora) e **mesclagem**.

Cada fase entrega valor sozinha; a 1 já responde "quem palestrou em 2026 e
patrocinou em 2027?".

## Testes

- Vínculo por e-mail cria uma vez e reutiliza.
- Participantes com o mesmo e-mail e nomes diferentes vinculam à mesma pessoa, e a ficha lista os nomes.
- Salvar o formulário do palestrante grava o perfil na pessoa.
- Só `admin` mescla.
- Busca e ficha não vazam pessoas de fora do escopo consultado (ponto único de escopo, onde o filtro de tenant entra depois).
- `comercial` e `curadoria` não veem eventos de outro tipo na ficha.
- Exclusão LGPD por pessoa anonimiza todas as fichas ligadas e **não toca**
  outra pessoa que divida o e-mail.
- Consolidação: nomes de um mesmo e-mail com o mais completo pré-selecionado;
  "pessoas diferentes" cria uma pessoa por nome; "decidir depois" não cria nada;
  rodar de novo não pergunta o que já foi decidido; `--sem-perguntar` não
  decide os casos ambíguos.
- Regra 3 do vínculo: e-mail com duas pessoas e nome sem correspondência fica
  sem pessoa.
- Comando de consolidação é idempotente.

## Decisões fechadas na revisão

- Um e-mail é uma pessoa; sem vários e-mails por pessoa.
- Só `admin` mescla.
- Campos de perfil sobem para a pessoa.
- Organização (empresa) fica para a fase 3.
- O vínculo é pelo e-mail; só e-mail com mais de uma pessoa usa o nome para
  escolher entre elas (regra 3). Não há fila de revisão. Conferido na produção (2026-11-26): 361 e-mails distintos, cerca de
  60 repetidos, no máximo 4 ingressos por e-mail, quase todos pessoas que foram
  a mais de uma edição, usam o nome abreviado ou dividem o e-mail (casal, mãe e
  filho). Não há resquício relevante de caravana.
- `pessoas.nome` vem da ficha mais confiável: lista de espera ou palestrante
  (quem digitou foi a própria pessoa ou o time); sem elas, o ingresso mais
  recente.
- **Foto** pertence à pessoa (`pessoas.foto_caminho`). Os arquivos continuam no
  bucket em `pessoas/` (sem ano: a foto é da pessoa, não da edição). A pasta
  `artistas/` nunca chegou a ser criada, então não há arquivo a mover; a
  consolidação só copia o `foto_caminho` do palestrante para a pessoa. Trocar a
  foto apaga a anterior, como hoje.
- **Pessoa sem papel** entra no cadastro: quem só se inscreveu na lista de
  espera como participante também vira pessoa, como base das campanhas.

## Perguntas em aberto

Nenhuma.
