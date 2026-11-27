# Tarefas: Cadastro único de pessoas (fase 1)

**Entrada**: `specs/001-cadastro-unico-pessoas/` (spec, plan, research, data-model, contracts, quickstart)
**Pré-requisitos**: plan.md, spec.md
**Testes**: obrigatórios (constituição, Princípio IV): caminho feliz, validação, permissão por papel, edição fechada onde houver edição, LGPD onde houver dado pessoal. Escrever antes e ver falhar.

## Formato: `[ID] [P?] [História] Descrição com caminho`

- **[P]**: pode rodar em paralelo (arquivos diferentes, sem dependência pendente)
- **[USn]**: história da spec. Sem rótulo em Setup, Fundação e Acabamento
- Comandos rodam no container `api`. Texto, mensagens e comentários em português.

## Convenções de caminho

- API: `api/app/...`, `api/database/...`, `api/tests/Feature/...`, `api/lang/pt_BR/...`
- Painel: `painel/src/...`

---

## Fase 1: Preparação

- [X] T001 Conferir o estado do ambiente: `composer quality` passa antes de mexer (linha de base) e anotar falhas preexistentes
- [X] T002 [P] Criar `api/database/factories/PessoaFactory.php` (nome, e-mail em minúsculas, nome normalizado coerente)

---

## Fase 2: Fundação (bloqueia todas as histórias)

- [X] T003 Criar migration `api/database/migrations/2026_11_27_100000_create_pessoas_table.php` conforme `data-model.md` (`dateTime`, índice `email`+`nome_normalizado`, sem `edicao_id`)
- [X] T004 Criar migration `api/database/migrations/2026_11_27_110000_add_pessoa_id_to_fichas.php`: `pessoa_id` nulo, indexado, `nullOnDelete` em `waitlist_entries`, `participantes`, `palestrantes`, `certificados`
- [X] T005 [P] Criar `api/app/Models/Pessoa.php`: `guarded`, casts, constantes de UF/gênero reaproveitadas de `Palestrante`, `normalizaNome()`, `normalizaEmail()`
- [X] T006 [P] Adicionar relação `pessoa()` em `api/app/Models/WaitlistEntry.php`, `Participante.php`, `Palestrante.php` e `Certificado.php`; `fichas` inversas em `Pessoa`
- [X] T007 Teste da regra de vínculo em `api/tests/Feature/VinculoDePessoaTest.php`: cria uma vez e reutiliza; e-mail com uma pessoa vincula mesmo com nome diferente; duas pessoas vincula por nome normalizado; sem correspondência fica sem pessoa; e-mail em maiúsculas/espaços é o mesmo
- [X] T008 Implementar `Pessoa::vincula(...)` em `api/app/Models/Pessoa.php` (método estático, ponto único das três regras, ignora anonimizados) para passar o T007
- [X] T009 Definir o Gate `painel-pessoas` (`tiposVisiveis() !== []`) em `api/app/Providers/AppServiceProvider.php`
- [X] T010 Criar `Pessoa::escopoDoPainel(User $usuario)` em `api/app/Models/Pessoa.php`: único ponto de consulta do painel; filtra por tipos visíveis e exclui anonimizadas (RF-008, RF-017)

**Ponto de controle**: migrations rodam, T007 passa. Histórias podem começar.

---

## Fase 3: História 2 - Vínculo automático e perfil na pessoa (P1)

**Meta**: registros novos já nascem com `pessoa_id`; perfil editado na pessoa.
**Teste independente**: dois registros com o mesmo e-mail em origens diferentes geram uma pessoa só.

### Testes

- [X] T011 [P] [US2] Em `api/tests/Feature/WaitlistTest.php`: inscrição cria/reutiliza pessoa; inscrição não quebra se o vínculo falhar por e-mail anonimizado
- [X] T012 [P] [US2] Em `api/tests/Feature/PainelPalestrantesTest.php`: novo palestrante vincula; salvar o formulário grava o perfil na pessoa e audita `pessoa.alterou`; erro de validação por campo; edição encerrada continua só leitura para não admin
- [X] T013 [P] [US2] Em `api/tests/Feature/PainelParticipantesTest.php` e `ImportarParticipantesCommandTest.php`: ingresso novo nasce com pessoa; e-mail compartilhado com duas pessoas e nome sem correspondência fica sem pessoa
- [X] T014 [P] [US2] Em `api/tests/Feature/EmissaoDeCertificadosTest.php`: certificado herda a pessoa da origem e mantém nome/e-mail congelados; certificado manual segue a regra geral

### Implementação

- [X] T015 [US2] Vincular na inscrição em `api/app/Http/Controllers/WaitlistController.php`
- [X] T016 [US2] Vincular e gravar perfil na pessoa em `api/app/Http/Controllers/Painel/PalestrantesController.php`; registrar `palestrante.etapa` com `#id etapa` quando o `status` mudar (pesquisa D4)
- [X] T017 [P] [US2] Vincular cada ingresso em `api/app/Console/Commands/ImportarParticipantes.php`
- [X] T018 [P] [US2] Herdar/vincular a pessoa nos certificados em `api/app/Http/Controllers/Painel/CertificadosController.php`
- [X] T019 [US2] Mover `guardaFoto`/`apagaFoto`/`fotoUrl` para `api/app/Models/Pessoa.php` (disco `s3`, pasta `pessoas/`) e fazer `Palestrante` delegar; manter a remoção da foto anterior
- [X] T020 [US2] Criar `api/app/Http/Controllers/Painel/PessoasController.php` com `update`, `anexarFoto`, `removerFoto` e as rotas em `api/routes/api.php` (Gate `painel-pessoas`; perfil só por quem vê algum tipo da pessoa; `Auditoria::registra`)
- [X] T021 [P] [US2] Mensagens de validação em português em `api/lang/pt_BR/validation.php` (atributos do perfil)
- [X] T022 [US2] No painel, ligar o formulário do palestrante ao perfil da pessoa em `painel/src/views/Palestrantes.vue` e `painel/src/palestrantes.js`, com erro no campo e toast (`painel/src/erroDeForm.js`)

**Ponto de controle**: T011-T014 passam; formulário do palestrante grava na pessoa.

---

## Fase 4: História 3 - Consolidação do legado (P1)

**Meta**: comando interativo, idempotente, que vincula as fichas existentes.
**Teste independente**: base com e-mails de nomes diferentes; cada resposta se comporta como a spec; segunda execução não pergunta.

### Testes

- [X] T023 [US3] Criar `api/tests/Feature/PessoasConsolidarTest.php`: "uma pessoa" (mais completo pré-selecionado); "pessoas diferentes" cria uma por nome; "decidir depois" não cria nada e volta a perguntar; segunda execução idempotente; `--dry-run` não grava; `--sem-perguntar` decide só nome contido no outro e adia o resto; sem terminal e sem a opção recusa rodar; decisão auditada com o operador; relatório final; sem dependência de extensão ausente

### Implementação

- [X] T024 [US3] Criar `api/app/Console/Commands/PessoasConsolidar.php` (`pessoas:consolidar --por= --dry-run --sem-perguntar`): ordem lista de espera → palestrantes (copia perfil, vale a ficha mais recente, copia `foto_caminho`) → participantes; nome vem da lista de espera ou palestrante, senão do ingresso mais recente; `Auditoria::create` por decisão (pesquisa D3)
- [X] T025 [US3] Relatório final do comando: pessoas criadas, fichas vinculadas, e-mails decididos (uma/várias/adiados), registros sem pessoa; linhas anonimizadas ficam sem vínculo
- [X] T026 [US3] Contagem de fichas sem pessoa reutilizável (`Pessoa::fichasSemPessoa()`) para a ficha e o relatório (RF-010)

**Ponto de controle**: T023 passa; quickstart passos 3 e 4 verificados.

---

## Fase 5: História 1 - Ficha consolidada e busca (P1) 🎯 MVP junto com US2

**Meta**: buscar pessoa e abrir ficha com participação por edição e linha do tempo, sem vazar entre papéis.
**Teste independente**: pessoa palestrante em uma edição e participante em outra; a ficha mostra as duas.

### Testes

- [X] T027 [US1] Criar `api/tests/Feature/PainelPessoasTest.php`: busca por nome, e-mail e organização; ficha com uma linha por edição (por id, nunca agrupando por ano) e linha do tempo; `comercial` só patrocinador; `curadoria` só palestrante; `financeiro` 403 em todos os endpoints; anonimizadas fora da busca; e-mails na linha do tempo só para `admin`; teste de que a consulta passa pelo escopo único

### Implementação

- [X] T028 [US1] `index` (busca, paginada) em `api/app/Http/Controllers/Painel/PessoasController.php`, via `Pessoa::escopoDoPainel`
- [X] T029 [US1] `show` (ficha): perfil, nomes usados, participações por edição (`ano` e `id`, sem `ehAtual()`), linha do tempo (inscrição, ingresso, presença, `palestrante.etapa`, certificados, e-mails só `admin`), `sem_pessoa` só `admin`; filtrar cada bloco por `tiposVisiveis()`
- [X] T030 [US1] Rotas `GET pessoas` e `GET pessoas/{pessoa}` em `api/routes/api.php` (antes de rotas com parâmetro que casem)
- [X] T031 [P] [US1] Criar `painel/src/pessoas.js` (chamadas da api) e `painel/src/views/Pessoas.vue` (busca)
- [X] T032 [P] [US1] Criar `painel/src/views/Pessoa.vue` (ficha: cabeçalho, participação por edição, linha do tempo) no visual de `docs/design`, responsiva (abas no rodapé no celular, barra lateral no desktop)
- [X] T033 [US1] Rotas `/pessoas` e `/pessoas/:id` em `painel/src/router.js` (papéis: `admin`, `comercial`, `curadoria`) e item no menu em `painel/src/App.vue`

**Ponto de controle**: T027 passa; quickstart passos 5 e 6 verificados.

---

## Fase 6: História 4 - LGPD por pessoa (P1)

**Meta**: consultar e anonimizar por pessoa sem tocar quem divide o e-mail.
**Teste independente**: duas pessoas no mesmo e-mail, excluir uma, a outra intacta.

### Testes

- [X] T034 [US4] Estender `api/tests/Feature/PainelLgpdTest.php`: exclusão por pessoa anonimiza pessoa e fichas ligadas e remove a foto do `s3` (fake); e-mail com duas pessoas exige `pessoa_id` (422 com a lista); não toca a outra pessoa nem as fichas dela; consulta inclui o bloco da pessoa; fichas sem pessoa seguem pelo e-mail; só `admin`; consentimento preservado

### Implementação

- [X] T035 [US4] Estender `show` e `destroy` em `api/app/Http/Controllers/Painel/LgpdController.php` com `pessoa_id` (pesquisa D9): padrão `anonimizado+{id}`, foto no fim da transação, bloco `pessoa` na exportação, auditoria
- [X] T036 [US4] Atualizar a tela `painel/src/views/Lgpd.vue`: lista as pessoas do e-mail e pede qual excluir; mostra o que será apagado

**Ponto de controle**: T034 passa; quickstart passos 7 e 8 verificados.

---

## Fase 7: Acabamento

- [X] T037 Rodar `composer quality` (Pint, PHPStan nível 10, Pest) no container `api` e o build do `painel`
- [X] T038 Executar o `quickstart.md` ponta a ponta em ambiente local (consolidação real rodada no banco local, segunda execução sem criar nada; telas não conferidas em navegador)
- [X] T039 Revisar rótulos, mensagens e acessibilidade em português nas telas novas
- [X] T040 Preparar o aviso de entrega: "rodar as migrations `create_pessoas_table` e `add_pessoa_id_to_fichas`" e depois `pessoas:consolidar --dry-run` antes do real

---

## Dependências e ordem

- Preparação → Fundação (bloqueia tudo) → histórias → Acabamento.
- **US2** depende só da Fundação. **US3** depende de T008 e T019. **US1** e **US4** dependem da Fundação; US1 só tem conteúdo real depois de US2/US3, mas os testes usam fábricas.
- Ordem sugerida: Fundação → US2 → US3 → US1 → US4.
- Dentro de cada história: teste (falhando) → implementação → ponto de controle.

## Oportunidades de paralelismo

- Fundação: T005 e T006 em paralelo; T002 junto com a preparação.
- US2: T011-T014 (testes em arquivos distintos); T017, T018 e T021 após os testes.
- US1: T031 e T032 (arquivos de tela distintos).
- Com duas pessoas: uma em US2/US3 (api) e outra em US1 (painel) após T010.

## Estratégia de implementação

- **MVP**: Fundação + US2 + US1 (pessoas nascem vinculadas e a ficha responde "quem palestrou em 2026 e patrocinou em 2027?"). Antes de usar em produção, US3 (legado) e US4 (LGPD) precisam estar prontas: sem elas a base fica vazia e sem exclusão por pessoa (Princípio I).
- Entrega incremental: cada ponto de controle é verificável sozinho; commit só quando o responsável pedir.
