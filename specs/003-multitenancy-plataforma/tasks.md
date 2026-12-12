# Tarefas: Multi-tenancy da plataforma

**Entrada**: `specs/003-multitenancy-plataforma/` (spec, plan, research, data-model, contracts, quickstart)
**Pré-requisitos**: plan.md, spec.md. T001 (emenda da constituição 2.0.0) já aplicada.
**Testes**: obrigatórios (constituição, Princípio IV): caminho feliz, validação, permissão por papel, edição encerrada onde houver edição, LGPD onde houver dado pessoal, isolamento entre tenants. Escrever antes e ver falhar.

## Formato: `[ID] [P?] [História] Descrição com caminho`

- **[P]**: pode rodar em paralelo (arquivos diferentes, sem dependência pendente)
- **[USn]**: história da spec. Sem rótulo em Preparação, Fundação e Acabamento
- Comandos rodam no container `api` (`docker compose exec api …`). Texto, mensagens e comentários em português. Commit só quando o responsável pedir (constituição).
- ⚠️ **Entrega**: toda tarefa de migration termina com o aviso "rodar a migration X" (Princípio VI). Marcadas com 🚀 as tarefas que exigem passo em produção.

## Convenções de caminho

- API: `api/app/...`, `api/database/...`, `api/tests/...`, `api/lang/pt_BR/...`, `api/resources/views/...`
- Painel: `painel/src/...` | App: `participante/lib/...`, `participante/tenants/...`
- Mecanismo novo: `api/app/Tenancy/`

## Ordem de implantação em produção (resumo)

1. **Expandir** (T012 a T016): colunas nuláveis e tabelas novas. Escopo **desligado** (`TENANCY_ESCOPO=false`).
2. **Preencher** (US2): `php artisan tenancy:migrar-sertaotech` e `tenancy:verificar`. Repetir o backfill antes do passo 3.
3. **Ligar o escopo** e **contrair** (US1): `TENANCY_ESCOPO=true`, depois migration `NOT NULL` + únicos compostos. Passo sem volta fácil: só com backup do dia e ensaio em cópia.

---

## Fase 1: Preparação

- [X] T001 Emendar `.specify/memory/constitution.md` para 2.0.0 conforme `research.md` D18 (Contexto e Princípio VIII "Isolamento entre Tenants", Princípio III sem a dívida do ano único, relatório de impacto, versão e data) e conferir `.specify/templates/{plan,tasks,spec}-template.md` (gate VIII e tarefa de isolamento). **Aprovada pelo responsável em 2026-12-11 e aplicada (constituição 2.0.0).**
- [X] T002 Conferir a linha de base: `composer quality` (Pint, PHPStan 10, Pest) passa antes de mexer; anotar falhas preexistentes em `specs/003-multitenancy-plataforma/baseline.md`
- [X] T003 [P] Ensaiar o ambiente de migração: restaurar um dump da produção num banco local `sertaotech_copia` (documentar o comando em `specs/003-multitenancy-plataforma/quickstart.md` seção 3 se faltar)

---

## Fase 2: Fundação (bloqueia todas as histórias)

**Objetivo**: mecanismo de tenant, tabelas e colunas novas, sem mudar nada para o usuário (escopo desligado).

### Testes primeiro

- [X] T004 [P] Teste `api/tests/Feature/Tenancy/TenantAtualTest.php`: define, troca e limpa o tenant; consulta sem tenant com escopo ligado lança exceção; `semTenant()` restaura o contexto
- [X] T005 [P] Teste `api/tests/Feature/Tenancy/EscopoDeTenantTest.php`: com escopo ligado, modelo só enxerga o próprio tenant; `creating` preenche `tenant_id`; criar com tenant diferente do ativo é recusado
- [X] T006 [P] Teste `api/tests/Feature/Tenancy/ContextoDeFilaTest.php`: job enfileirado dentro de um tenant carrega `tenant_id` no payload e o restaura no `handle`; job sem `tenant_id` roda como tenant 1 com aviso em modo transição e falha depois
- [X] T007 [P] Teste de arquitetura `api/tests/Feature/Tenancy/ArquiteturaDeTenantTest.php`: toda tabela com coluna `tenant_id` tem modelo com `PertenceAoTenant`; nenhum `DB::table('<tabela com tenant>')` em `api/app` fora da lista de exceções (`BackupBanco`, `RestauraBackup`, comandos de tenancy)

### Mecanismo

- [X] T008 Criar `api/config/tenancy.php` (`modo`: `transicao|normal`, `escopo_ativo` por `TENANCY_ESCOPO`, `tenant_legado` slug `sertaotech`, `dominio_base` por `TENANCY_DOMINIO_BASE`, `host_plataforma` por `TENANCY_HOST_PLATAFORMA`) e documentar as variáveis em `api/.env.example`
- [X] T009 Criar `api/app/Tenancy/TenantAtual.php` (singleton no container: `definir`, `obter`, `exigir`, `limpar`, `executarComo(tenant, fn)`) e registrá-lo em `api/app/Providers/AppServiceProvider.php`
- [X] T010 Criar `api/app/Tenancy/TenantScope.php` e `api/app/Tenancy/PertenceAoTenant.php` (escopo global que lança sem tenant, `creating` preenche `tenant_id`, `Model::semTenant(fn)` como único escape) Contexto "plataforma" (`tenant_id` nulo) é aceito **somente** para `User` do superadmin no host da plataforma e para `Auditoria`; qualquer outro modelo sem tenant lança
- [X] T011 Criar `api/app/Tenancy/ContextoDeFila.php`: `Queue::createPayloadUsing` grava `tenant_id`; `Queue::before` restaura; `Queue::after` e `failing` limpam; registrar no `AppServiceProvider`

### Banco (expandir)

- [X] T012 🚀 Migration `api/database/migrations/2026_12_14_100000_create_tenants_dominios_eventos.php`: `tenants`, `dominios` (host único global; `tenant_id` nulo = plataforma), `eventos`, `convites` conforme `data-model.md` seção 1 (`dateTime`, FKs `restrictOnDelete`)
- [X] T013 🚀 Migration `api/database/migrations/2026_12_14_110000_add_tenant_id_nulavel.php`: `tenant_id` nulável e indexado em `edicoes`, `pessoas`, `waitlist_entries`, `participantes`, `palestrantes`, `slots`, `ideias`, `ideia_votos`, `ideia_comentarios`, `orcamento_receitas`, `orcamento_despesas`, `certificados`, `feedbacks_patrocinadores`, `avisos_certificado`, `auditorias`, `emails_enviados`, `codigos_acesso`, `sessoes_participante`, `perfis`, `users` (nulo em `users` e `auditorias` = plataforma)
- [X] T014 🚀 Migration `api/database/migrations/2026_12_14_120000_expandir_edicoes_perfis_users.php`: `edicoes` (+`evento_id`, `slug`, `nome`, `numero`, `inicio`, `fim`, `local`, `cidade`, `uf`, `fuso`, `capacidade`, `situacao`, todas nuláveis; `ano` continua único por ora), `perfis.eh_admin` (default false), `users.superadmin` (default false), `auditorias.via_plataforma`, `emails_enviados.edicao_id`
- [X] T015 [P] Criar `api/app/Models/{Tenant,Dominio,Evento}.php` (relações, `situacao`, escopos) e `api/database/factories/{Tenant,Evento}Factory.php`
- [X] T016 [P] Criar `api/app/Models/AvisoCertificado.php` e `api/app/Models/EmailEnviado.php` (hoje só `DB::table`) com factories, para poderem usar a trait

### Aplicar a trait

- [X] T017 Aplicar `PertenceAoTenant` aos modelos de negócio em `api/app/Models/` (Auditoria, AvisoCertificado, Certificado, CodigoDeAcesso, Despesa, Edicao, EmailEnviado, FeedbackPatrocinador, Ideia, IdeiaComentario, Palestrante, Participante, Perfil, Pessoa, Receita, SessaoParticipante, Slot, WaitlistEntry, o modelo de voto de ideia, criando-o se não existir, e **User**). `User` e `Auditoria` aceitam o contexto "plataforma" (`tenant_id IS NULL`); os demais lançam sem tenant. Escopo desligado por `tenancy.escopo_ativo`
- [X] T018 Ajustar `api/tests/Pest.php` e `api/tests/TestCase.php`: helper `comTenant($tenant, fn)`, `criaTenant()` e ligar `escopo_ativo` nos testes; remover a dependência de "edição 2026 vinda da migration" em `api/database/factories/{Participante,Certificado,FeedbackPatrocinador}Factory.php` (cada uma cria tenant, evento e edição)
- [X] T019 Rodar `composer quality` e corrigir; conferir que a suíte antiga continua verde com o escopo desligado

**Checkpoint**: mecanismo pronto, nada muda para o usuário. Pode ser implantado (passo 1 da ordem de implantação).

---

## Fase 3: História 2 - O Sertão Tech passa a ser o tenant 1 (Prioridade: P1) 🎯

**Objetivo**: todo dado atual ganha dono, sem mudança visível.
**Teste independente**: ensaio na cópia da produção: contagens iguais, zero linhas sem dono, certificados com mesmo código e `sha256`.

### Testes primeiro

- [X] T020 [P] [US2] Teste `api/tests/Feature/Tenancy/MigrarSertaoTechTest.php`: o comando é idempotente (rodar duas vezes não duplica), preenche `tenant_id` em todas as tabelas da seção 2 de `data-model.md` (**todos os usuários atuais ficam no tenant 1**), cria tenant 1, evento, 3 edições (slug = ano), 4 domínios e `perfis.eh_admin` onde `nome = 'admin'`
- [X] T021 [P] [US2] Teste `api/tests/Feature/Tenancy/VerificarTenancyTest.php`: `tenancy:verificar` falha com linha sem dono, com contagem divergente e com `tenant_id` do filho diferente do da edição
- [X] T022 [P] [US2] Teste `api/tests/Feature/Tenancy/RetornoDaMigracaoTest.php`: o código novo com o escopo **desligado** funciona sobre dados sem `tenant_id` (retorno seguro); durante o backfill, criar inscrição não perde dono

### Implementação

- [X] T023 [US2] Criar `api/app/Console/Commands/TenancyMigrarSertaoTech.php` (`--dry-run`, passos idempotentes e retomáveis, backfill em lotes com `UPDATE … WHERE tenant_id IS NULL LIMIT n`, relatório). Dados do tenant 1 saem de `config/certificados.php`, do `.env` (`CERTIFICADO_*`) e de `data-model.md` seção 5, **não** de migration de esquema (RF-035)
- [X] T024 [US2] Criar `api/app/Console/Commands/TenancyVerificar.php`: contagem por tabela (antes/depois, via `--antes=arquivo.json`), `COUNT(*) WHERE tenant_id IS NULL`, invariante filho-edição-evento-tenant, amostra de 20 certificados (`codigo`, `pdf_sha256`), hosts de `dominios`; sai com erro se algo falhar
- [X] T025 [US2] Criar `api/app/Tenancy/ResolveTenant.php` (parte 1): resolve tenant pelo **host** em `dominios` e, em modo transição sem tenant 1 preenchido ainda, deixa o contexto vazio sem lançar (escopo desligado); registrar no grupo `api` em `api/bootstrap/app.php` **antes** da sessão
- [X] T026 [US2] Garantir o preenchimento de `tenant_id` nas criações já existentes: `Certificado::prepara` (`insertOrIgnore`) e demais `insert` em massa em `api/app/` passam `tenant_id`; ampliar `ArquiteturaDeTenantTest` (T007) para pegar `insert*` sem `tenant_id`
- [X] T027 [US2] Escrever `docs/OPERACAO-MIGRACAO-TENANT.md` com o roteiro (expandir → preencher → verificar → ligar escopo → contrair), o ensaio na cópia, o ponto de retorno em cada passo e o aviso do passo sem volta fácil
- [X] T028 [US2] Ensaiar na cópia da produção (T003) seguindo `quickstart.md` seção 3 e registrar o resultado (contagens, tempo, retorno testado) em `specs/003-multitenancy-plataforma/ensaio-migracao.md`
- [X] T029 [US2] 🚀 Rodar em produção (feito em 2026-12-11: dry-run, preenchimento e `tenancy:verificar --antes` OK; avisar usuários e encerrar sessões fica para o momento de ligar o escopo, Fase 4): deploy do passo 1, `tenancy:migrar-sertaotech --dry-run`, `tenancy:migrar-sertaotech`, `tenancy:verificar`. **Confirmar com o responsável antes de rodar em produção** Antes de ligar o escopo: avisar os 2 usuários, **encerrar todas as sessões** (decidido: sem manter login) e cronometrar a indisponibilidade (CS-004)

**Checkpoint**: tenant 1 existe e é dono de tudo. Escopo ainda desligado.

---

## Fase 4: História 1 - Dois produtores sem se ver (Prioridade: P1)

**Objetivo**: isolamento completo e comprovado; liga o escopo e contrai o esquema.
**Teste independente**: dois tenants com dados parecidos; percorrer todas as rotas e conferir que nada cruza (CS-001).

### Testes primeiro

- [X] T030 [P] [US1] Teste `api/tests/Feature/Isolamento/RotasDoPainelTest.php`: para cada rota do painel (lida de `Route::getRoutes()`), usuário do tenant B com ids do tenant A recebe 404 ou lista vazia; GET e escrita
- [X] T031 [P] [US1] Teste `api/tests/Feature/Isolamento/RotasPublicasTest.php`: lista de espera com o mesmo e-mail em dois tenants não sobrescreve (cenário 1.1); feedback e cronograma só do tenant do host/prefixo; sem tenant → 404
- [X] T032 [P] [US1] Teste `api/tests/Feature/Isolamento/LgpdPorTenantTest.php`: consulta, anonimização e exclusão por e-mail só afetam o tenant ativo; exclusão no A não bloqueia importação do mesmo e-mail no B (cenário 1.3, RF-033)
- [X] T033 [P] [US1] Teste `api/tests/Feature/Isolamento/AppDoParticipantePorTenantTest.php`: código de acesso, sessão e certificados por tenant; token de outro tenant → 401; limites incluem o tenant (cenário 1.4)
- [X] T034 [P] [US1] Teste `api/tests/Feature/Isolamento/FilaEComandosTest.php`: e-mail, emissão e aviso usam a marca/armazenamento do tenant de origem; comandos exigem `--tenant` (cenário 1.5)
- [X] T035 [P] [US1] Teste `api/tests/Feature/Isolamento/ResolucaoDeTenantTest.php` conforme `contracts/resolucao-de-tenant.md`: host vence origem e cabeçalho; `X-Tenant` só vale para app e superadmin; tenant do usuário MUST ser o da requisição (sessão de um tenant em outro endereço = 401); login de e-mail que só existe em outro tenant falha com a mensagem genérica; tenant inexistente 404; suspenso 423; CORS só para origem registrada; cookie de sessão com nome por tenant (duas sessões no mesmo navegador não se sobrescrevem)
- [X] T036 [P] [US1] Teste `api/tests/Feature/Isolamento/CertificadoPublicoTest.php`: busca por código sem escopo fixa o tenant do certificado; é o único uso de `semTenant` em rota pública

### Implementação

- [X] T037 [US1] Completar `api/app/Tenancy/ResolveTenant.php` (host da `Origin`, `X-Tenant` restrito a app e superadmin, prefixo `/api/p/{tenant}`, exigência de `user.tenant_id` = tenant da requisição, host da plataforma só para superadmin, respostas 400/401/404/423 do contrato, divergência host×cabeçalho registrada) e criar `api/app/Http/Controllers/Publico/TenantPorHostController.php` (`GET /api/tenant-por-host`, só marca pública)
- [X] T038 [P] [US1] Criar `api/app/Tenancy/OrigensPermitidas.php` (middleware antes da sessão): CORS pela tabela `dominios` com cache curto, **nome do cookie de sessão por tenant** (`st_{slug}_sessao`) e domínios stateful do Sanctum; substituir `CORS_ALLOWED_ORIGINS` e `SANCTUM_STATEFUL_DOMAINS` fixos em `api/config/cors.php` e `api/config/sanctum.php`; cookie **host-only** (sem `session.domain` compartilhado entre subdomínios); o tenant 1 também passa a `st_sertaotech_sessao`, já que as sessões são encerradas na migração
- [X] T039 [US1] Login por tenant em `api/app/Http/Controllers/Painel/SessaoController.php`: `Auth::attempt` só entre usuários do tenant do endereço (superadmin só no host da plataforma), mensagem genérica de credencial inválida, logout, `/me` com `tenant` e `marca`; e-mail único `(tenant_id, email)` conferido na criação de usuário
- [X] T040 [US1] Converter os `DB::table()` restantes para modelos escopados: `api/app/Http/Controllers/Painel/EmailsController.php`, `api/app/Listeners/RegistraEmailEnviado.php` (grava `tenant_id`/`edicao_id` do contexto), `api/app/Jobs/AvisaCertificado.php`, `api/app/Jobs/Middleware/ReservaListaDeEspera.php`, e os usos em `api/app/Http/Controllers/Painel/{Certificados,Lgpd,Dashboard*}Controller.php`; `BackupBanco`/`RestauraBackup` usam `semTenant`
- [X] T041 [US1] `api/app/Http/Controllers/Painel/LgpdController.php`: remover consultas globais; consulta, anonimização e exclusão por tenant (inclui `avisos_certificado`, `emails_enviados`, `sessoes_participante`, `codigos_acesso`); manter `Auditoria::registra`
- [X] T042 [US1] `api/app/Console/Commands/ImportarParticipantes.php`: opção `--tenant`, `--edicao` pelo slug, e `$anonimizados` só do tenant (RF-033)
- [X] T043 [P] [US1] `--tenant` obrigatório em `api/app/Console/Commands/{PessoasConsolidar,PainelUsuario}.php`; `app:limpar-acessos` e `backup:*` como comandos da plataforma; trait `api/app/Tenancy/ExigeTenant.php` para o padrão
- [X] T044 [US1] Rotas públicas: `api/routes/api.php` ganha o grupo `/p/{tenant}/…` (lista de espera, feedback, cronograma) mantendo as rotas legadas por host; `api/app/Http/Controllers/{WaitlistController,FeedbackPatrocinadorController,CronogramaPublicoController}.php` usam o tenant do contexto
- [X] T045 [US1] `api/app/Http/Controllers/CertificadoPublicoController.php`: busca por código com `semTenant`, fixa o tenant do certificado e devolve a resposta; `api/app/Models/Certificado.php` mantém o formato antigo do código
- [X] T046 [US1] App do participante na API: `api/app/Http/Controllers/App/AcessoController.php`, `api/app/Jobs/EnviaCodigoDeAcesso.php`, `api/app/Models/{CodigoDeAcesso,SessaoParticipante}.php`, `api/app/Http/Middleware/AutenticaParticipante.php` e `api/app/Providers/AppServiceProvider.php` (limites com tenant na chave)
- [X] T047 [P] [US1] App Flutter: `participante/lib/nucleo/cliente_api.dart` envia `X-Tenant`; `participante/lib/nucleo/tenant.dart` e `participante/tool/{aplica,tenant}.dart` leem `servidor.tenant`; `participante/tenants/sertaotech/tenant.json` ganha `"tenant": "sertaotech"`; testes em `participante/test/nucleo/tenant_test.dart` e `participante/test/tool/validar_test.dart`
- [X] T048 [US1] Painel: `painel/src/api.js` descobre a API e o tenant pelo próprio host (`GET /api/tenant-por-host`, antes do login, para pintar a tela de entrada); **sem** `X-Tenant` e sem seletor; `painel/src/auth.js` guarda o usuário e o tenant do `/me`; tela de login com a marca do tenant em `painel/src/views/Login.vue`
- [X] T049 [US1] Revisar a lista de erros do contrato (`api/lang/pt_BR/app.php`, `api/lang/pt_BR.json`): mensagens de tenant indisponível, sem acesso, não encontrado

### Ligar o escopo e contrair (passo sem volta fácil)

- [X] T050 [US1] 🚀 Reexecutar `tenancy:migrar-sertaotech` e `tenancy:verificar` (zero linhas sem dono) e então definir `TENANCY_ESCOPO=true` em produção. **Confirmar com o responsável**
- [X] T051 [US1] 🚀 (aplicada em produção em 2026-12-12 pelo deploy; down() ensaiado e coberto por `MigracoesTest`) Migration `api/database/migrations/2026_12_18_100000_contrair_tenant_id.php`: `tenant_id NOT NULL` (exceto `users` e `auditorias`); únicos compostos (`waitlist_entries` por `(tenant_id, tipo, email)`, `perfis` por `(tenant_id, nome)`, `users` por `(tenant_id, email)` no lugar do `email` único, índices `(tenant_id, …)`); `down()` reverte. **Só depois do backup do dia e do ensaio (T028)**
- [X] T052 [US1] Remover o modo transição: `api/config/tenancy.php` (`modo=normal`), `ContextoDeFila` falha sem tenant, `ResolveTenant` sem fallback; remover o fallback do tenant 1 nos testes
- [X] T053 [US1] Rodar `composer quality` e todo `tests/Feature/Isolamento`; revisar `ArquiteturaDeTenantTest` sem exceções novas

**Checkpoint**: dados isolados e comprovados; o Sertão Tech continua operando como antes.

---

## Fase 5: História 3 - A plataforma cria um produtor sem deploy (Prioridade: P1)

**Objetivo**: superadmin cria, suspende e acompanha tenants; o tenant nasce com modelo padrão.
**Teste independente**: criar tenant, entrar como o administrador, cadastrar evento, edição e pessoa, sem tocar no servidor (CS-005).

### Testes primeiro

- [X] T054 [P] [US3] Teste `api/tests/Feature/Plataforma/TenantsTest.php`: criar (valida slug único e `[a-z0-9-]`), listar, editar, suspender, encerrar; só `superadmin`; 403 para admin de tenant; `Auditoria` com `via_plataforma`
- [X] T055 [P] [US3] Teste `api/tests/Feature/Plataforma/ModeloDeTenantTest.php`: tenant novo recebe perfis padrão (admin, comercial, curadoria, financeiro), `eh_admin` só no admin, e nenhum dado de outro tenant
- [X] T056 [P] [US3] Teste `api/tests/Feature/Plataforma/ConviteDoAdministradorTest.php`: e-mail de convite enfileirado com marca do tenant (padrão da plataforma por ora), link único e com validade
- [X] T057 [P] [US3] Teste `api/tests/Feature/Plataforma/TenantSuspensoTest.php`: painel e formulário público respondem 423; jobs do tenant suspenso não enviam e-mail
- [X] T058 [P] [US3] Teste `api/tests/Feature/Painel/AceiteDeConviteTest.php`: aceitar cria a conta no tenant do convite, token de uso único, expirado recusado, e-mail igual em outro tenant permitido
- [X] T059 [P] [US3] Teste `api/tests/Feature/Painel/RecuperacaoDeSenhaTest.php`: pedido com resposta idêntica para e-mail existente e inexistente, e-mail com marca e link no subdomínio do tenant, token de uso único, expira em 60 min, redefinir encerra as sessões da conta, token do tenant A não vale no B, limite de tentativas, superadmin só no host da plataforma

### Implementação

- [X] T060 [US3] Migration `api/database/migrations/2026_12_21_100000_add_superadmin.php` (só ajustes: `convites.nome` e backfill de `perfis.eh_admin`); `Gate::define('plataforma')` em `api/app/Providers/AppServiceProvider.php` restrito ao host da plataforma; ajustar `Gate::before` para `eh_admin` do próprio tenant (`api/app/Models/User.php`, `api/app/Models/Perfil.php`); e-mail do superadmin único validado na aplicação (MySQL permite vários `NULL`)
- [X] T061 [US3] (reaproveita `PerfisPermissoesSeeder` em vez de criar `ModeloDeTenantSeeder`) Criar `api/app/Tenancy/CriaTenant.php` (perfis padrão a partir de `api/config/permissoes.php`, que passa a ser só catálogo de permissões; vínculo `perfil_tipos_inscricao` entra na US5)
- [X] T062 [US3] Criar `api/app/Http/Controllers/Plataforma/TenantsController.php` e rotas `/api/plataforma/tenants` em `api/routes/api.php` conforme `contracts/api-painel.md`; criar tenant registra `{slug}.<base>` (painel e API) em `dominios` e envia o convite com link no subdomínio
- [X] T063 [US3] Criar `api/app/Mail/ConviteDeUsuario.php` e views `api/resources/views/mail/convite-usuario*.blade.php` (usa `Marca`; padrão da plataforma até a US6)
- [X] T064 [US3] Migration `api/database/migrations/2026_12_21_110000_redefinicoes_senha.php` (`redefinicoes_senha` conforme `data-model.md`) e `api/app/Models/RedefinicaoSenha.php`
- [X] T065 [US3] Aceite de convite e recuperação de senha: `api/app/Http/Controllers/Painel/{Convites,Senha}Controller.php` (rotas públicas `POST /painel/convites/{token}/aceitar`, `/painel/esqueci-senha`, `/painel/redefinir-senha` em `api/routes/api.php` com `throttle` por tenant e IP) e `api/app/Mail/RedefinirSenha.php` com view em `api/resources/views/mail/` usando `Marca`
- [X] T066 [US3] Painel: `painel/src/views/{EsqueciSenha,RedefinirSenha,AceitarConvite}.vue`, rotas públicas em `painel/src/router.js` e link "Esqueci minha senha" em `Login.vue`
- [X] T067 [P] [US3] `api/app/Console/Commands/PainelUsuario.php`: opção `--superadmin` para criar o primeiro superadmin (sem tenant)
- [X] T068 [US3] Painel: tela `painel/src/views/plataforma/Tenants.vue` (lista, novo, suspender) e item de menu só para superadmin em `painel/src/router.js` e `painel/src/App.vue`; erro no campo e em toast (Princípio VII)
- [X] T069 [US3] Superadmin dentro de um tenant só com `X-Tenant` explícito: `api/app/Tenancy/ResolveTenant.php` sinaliza `via_plataforma` no contexto e `api/app/Models/Auditoria.php` grava em toda requisição dele

**Checkpoint**: segundo cliente já pode ser criado (histórias P1 completas). **MVP.**

---

## Fase 6: História 4 - O produtor gerencia eventos e edições (Prioridade: P2)

**Objetivo**: CRUD de evento e edição; edição por `slug`; fuso por edição; "atual" por data. Paga a dívida do Princípio III.
**Teste independente**: duas edições no mesmo ano; dashboards, listas e links por edição.

### Testes primeiro

- [ ] T070 [P] [US4] Teste `api/tests/Feature/Painel/EventosEEdicoesTest.php`: criar/editar evento e edição, `slug` único por evento, duas edições no mesmo ano, dois eventos do mesmo tenant com edição no mesmo ano (mesmo `slug` permitido em eventos diferentes), encerrada só admin, permissão por papel, validação com mensagem no campo
- [ ] T071 [P] [US4] Teste `api/tests/Feature/Painel/EdicaoAtualTest.php`: "atual" = em andamento, senão próxima por data, **por evento** (dois eventos do mesmo tenant no mesmo ano têm cada um a sua atual); `anterior()` por data; tenants diferentes não interferem
- [ ] T072 [P] [US4] Teste `api/tests/Feature/Painel/FusoDaEdicaoTest.php`: "hoje", "vencido" e "ontem" usam o fuso da edição (dashboards, métricas, despesas)

### Implementação

- [ ] T073 [US4] 🚀 Migration `api/database/migrations/2026_12_28_100000_edicoes_por_slug.php`: backfill `slug = ano` e dados da edição (feito pelo comando de migração, estender `TenancyMigrarSertaoTech`), `NOT NULL` em `evento_id` e `slug`, único `(evento_id, slug)`, `ano` deixa de ser único
- [ ] T074 [US4] `api/app/Models/Edicao.php`: `getRouteKeyName` = `slug`, `atual()` por datas, `ehAtual()`, `anterior()` e `editavelPor()` por evento; remover `FUSO` fixo em favor de `fuso` da edição (com padrão do tenant)
- [ ] T075 [US4] Trocar as 35 rotas `{edicao:ano}` por `{edicao:slug}` em `api/routes/api.php` e ajustar controllers que leem `->ano` como chave: `api/app/Http/Controllers/Painel/{Edicoes,DashboardAdmin,DashboardComercial,DashboardCuradoria,DashboardFinanceiro,Receitas,ResumoOrcamento,Palestrantes,Cronograma,Ideias,Certificados,Participantes,Feedbacks}Controller.php` e `api/app/Http/Controllers/FeedbackPatrocinadorController.php`
- [ ] T076 [P] [US4] Substituir fusos fixos: `api/app/Http/Controllers/Painel/MetricasController.php`, `CertificadosController.php` (`'America/Fortaleza'`), `api/app/Jobs/BackupBanco.php`, `api/routes/console.php` (fuso do tenant ou da plataforma, conforme o caso)
- [ ] T077 [US4] Criar `api/app/Http/Controllers/Painel/{Eventos,Edicoes}Controller.php` (CRUD, `POST …/encerrar`) e `api/app/Http/Resources/EdicaoResource.php` conforme `contracts/api-painel.md`; `Auditoria::registra` em toda mutação
- [ ] T078 [US4] Painel: `painel/src/edicao.js` usa `slug` e `atual` vindos da API; `painel/src/components/SeletorEdicao.vue` mostra nome e número; tela `painel/src/views/configuracoes/Edicoes.vue` (criar/editar/encerrar) e rota em `painel/src/router.js`
- [ ] T079 [US4] Atualizar `docs/ROADMAP-PLATAFORMA.md` (pendência "uma edição por ano" resolvida)

---

## Fase 7: História 5 - Equipe do produtor com acesso próprio (Prioridade: P2)

**Objetivo**: usuário que pertence a um único tenant (identificado pelo subdomínio), e-mail único por tenant, perfis por tenant, convites. Sem seletor nem troca de tenant.
**Teste independente**: o mesmo e-mail com conta nos tenants A e B; cada login só funciona no próprio subdomínio, com as permissões do próprio perfil.

### Testes primeiro

- [ ] T080 [P] [US5] Teste `api/tests/Feature/Painel/LoginPorTenantTest.php`: o mesmo e-mail com conta nos tenants A e B (duas senhas) só entra no próprio endereço; mensagem genérica no cruzado; `/painel/me` traz só o tenant do usuário; sem seletor nem troca; cookie de um tenant no endereço do outro = 401
- [ ] T081 [P] [US5] Teste `api/tests/Feature/Painel/PerfisPorTenantTest.php`: perfis com o mesmo nome em tenants diferentes, `eh_admin` não editável, último administrador não removível nem rebaixável, permissão nova só vai ao `eh_admin` (RF-020)
- [ ] T082 [P] [US5] Teste `api/tests/Feature/Painel/ConvitesTest.php`: convidar e-mail novo, aceitar (cria a conta no tenant do convite), expirar, mesmo e-mail permitido em outro tenant; administrador de um tenant não vê nem edita usuário de outro
- [ ] T083 [P] [US5] Teste `api/tests/Feature/Painel/TiposDeInscricaoPorPerfilTest.php`: `perfil_tipos_inscricao` substitui `inscricoes.tipo.*` em `tiposVisiveis()` e em `Pessoa::escopoDoPainel`

### Implementação

- [ ] T084 [US5] 🚀 Migration `api/database/migrations/2027_01_04_100000_perfis_tipos_inscricao.php`: tabela `perfil_tipos_inscricao`, backfill a partir das permissões `inscricoes.tipo.*` existentes, remoção dessas permissões de `permissoes`/`perfil_permissao` e de `api/config/permissoes.php`; remover `users.papel`
- [ ] T085 [US5] `api/app/Models/User.php`: `carregaAcesso()` por perfis do próprio tenant, `tiposVisiveis()` lê `perfil_tipos_inscricao`, `superadmin`; `api/app/Models/Pessoa.php` (`escopoDoPainel`) idem
- [ ] T086 [US5] `api/database/seeders/PerfisPermissoesSeeder.php`: sincroniza o catálogo global e concede permissão nova só ao perfil `eh_admin` de cada tenant
- [ ] T087 [US5] Controllers: `api/app/Http/Controllers/Painel/{Usuarios,Perfis,Permissoes,Convites}Controller.php` conforme `contracts/api-painel.md` (`/me` com `tenant` e `marca`, e-mail único por tenant, emissão de convites, regras do último admin)
- [ ] T088 [US5] Painel: `painel/src/views/{Usuarios,Perfis}.vue` e `painel/src/components/acesso/{FormUsuario,FormPerfil}.vue` com convite e tipos de inscrição
- [ ] T089 [US5] Dashboard por permissões, não por nome de perfil: `painel/src/views/Dashboard.vue` e `painel/src/auth.js` (`telaInicial`); remover nomes de equipe do Sertão

---

## Fase 8: História 6 - Marca, e-mails, certificados e textos legais (Prioridade: P2)

**Objetivo**: nada do Sertão Tech fica em código, modelo compartilhado ou configuração.
**Teste independente**: dois tenants de marcas diferentes; inscrição, aviso e emissão em cada um (CS-010).

### Testes primeiro

- [ ] T090 [P] [US6] Teste `api/tests/Feature/Marca/EmailsPorTenantTest.php`: assunto, cabeçalho, rodapé, remetente, links e texto de cada Mailable usam a marca e os modelos do tenant de origem
- [ ] T091 [P] [US6] Teste `api/tests/Feature/Marca/CertificadoPorTenantTest.php`: PDF com marca, assinaturas, parceiros e carga da edição; prefixo do código do tenant; formato antigo `ST26-…` continua válido; certificado emitido não muda quando marca ou modelo mudam
- [ ] T092 [P] [US6] Teste `api/tests/Feature/Marca/TextosLegaisTest.php`: publicar versão nova (imutável), aceite grava `texto_legal_id`, aceites antigos ficam na versão vista; rejeita versão não publicada
- [ ] T093 [P] [US6] Teste `api/tests/Feature/Marca/SemMarcaFixaTest.php` (CS-007): varre `api/app`, `api/resources/views`, `api/config`, `api/routes`, `painel/src` por "Sertão", "osertaotech", "Parnaíba", "UFDPar", "PHP PI", "PHP Women" fora das exceções; falha se achar
- [ ] T094 [P] [US6] Teste `api/tests/Feature/Marca/ConfiguracoesDeMarcaTest.php`: GET/PUT marca, upload de logo para `t/{id}/…`, validação de cores e de remetente, permissão `painel-admin`, `Auditoria`

### Implementação

- [ ] T095 [US6] 🚀 Migration `api/database/migrations/2027_01_11_100000_marca_textos_modelos.php`: `textos_legais`, `modelos_email`, `certificado_modelos`, `cupom_papel`; `waitlist_entries.texto_legal_id`; backfill `waitlist_entries.edicao_id` e `texto_legal_id` (estender `TenancyMigrarSertaoTech` com `lgpd-2027-v1`, `compartilhamento-2027-v1`, modelos 2025 e 2026 e cupons `PALESTRANTE`/`ORGANIZACAO`)
- [ ] T096 [P] [US6] Criar `api/app/Models/{TextoLegal,ModeloEmail,CertificadoModelo,CupomPapel}.php` (texto legal publicado imutável) e factories
- [ ] T097 [US6] Criar `api/app/Tenancy/Marca.php` (a partir de `tenants.marca`) e refatorar `api/resources/views/mail/layout.blade.php`, `botao.blade.php` e as 4 views de e-mail para receber `Marca` e variáveis (`{{evento}}`, `{{edicao}}`, `{{data}}`, `{{local}}`, `{{contato}}`)
- [ ] T098 [US6] Refatorar `api/app/Mail/{InscricaoRecebida,NovaInscricao,CertificadoDisponivel,CodigoDeAcesso}.php` para assunto e corpo por `ModeloEmail` com padrão da plataforma, remetente por tenant, `InscricaoRecebida::LISTAS` por catálogo de tipos (US7), e `api/app/Http/Controllers/WaitlistController.php` avisando `tenants.emails_aviso` em vez de `MAIL_ADMINS`
- [ ] T099 [US6] Certificados: criar `api/resources/views/certificados/padrao.blade.php` parametrizado (a partir de `base.blade.php`, `2025.blade.php` e `2026.blade.php`); `api/app/Models/Certificado.php` (`renderizaPdf`, `temModelo`, `novoCodigo` com `tenants.prefixo_certificado`, `prepara` com `cupom_papel`); `api/app/Jobs/EmiteCertificado.php`; remover `api/config/certificados.php` (edições e `emissor`) e as views por ano
- [ ] T100 [US6] Mover logos e assinaturas de `api/resources/certificados/*.jpg` para o armazenamento do tenant 1 (`t/{id}/…`), apontados por `certificado_modelos.dados`; comando em `TenancyMigrarSertaoTech`
- [ ] T101 [US6] `api/app/Models/WaitlistEntry.php` e `api/app/Http/Controllers/WaitlistController.php`: remover `LGPD_VERSAO` e `COMPARTILHAMENTO_VERSAO`; validar contra o texto legal vigente; `api/app/Http/Controllers/Painel/{TextosLegais,ModelosEmail,Marca,CertificadoModelos,CuponsEquipe}Controller.php` e rotas conforme `contracts/api-painel.md`
- [ ] T102 [US6] `api/app/Http/Controllers/CertificadoPublicoController.php` devolve `marca`; `api/resources/views/cronograma.blade.php` usa `Marca` e o nome da edição; `api/routes/web.php` raiz genérica da plataforma; `api/app/Models/Participante.php` sem `CUPONS_DA_EQUIPE`
- [ ] T103 [US6] Painel: `painel/src/components/Marca.vue` (logo e nome de `marca`, sem `import` de `site/public`), `painel/index.html` (título dinâmico), `painel/src/tema.js` (variáveis CSS do tenant), `painel/src/views/Feedbacks.vue` (sem link fixo); telas `painel/src/views/configuracoes/{Marca,TextosLegais,ModelosEmail,Certificado}.vue`
- [ ] T104 [US6] Limpar o `.env.example`: remover `CERTIFICADO_*`, `MAIL_ADMINS`; documentar `MAIL_FROM_*` como remetente da plataforma
- [ ] T105 [P] [US6] `participante/lib/nucleo/textos.dart` e `participante/test/tool/varredura_test.dart`: manter a varredura de nome de produtor; sem mudança funcional

---

## Fase 9: História 7 - Catálogos e formulários configuráveis (Prioridade: P3)

**Objetivo**: constantes viram configuração do tenant, com modelo padrão.
**Teste independente**: no tenant B renomear etapa, trocar trilhas e preços de cota; o tenant A não muda.

### Testes primeiro

- [ ] T106 [P] [US7] Teste `api/tests/Feature/Catalogos/CatalogosTest.php`: ler/substituir catálogos, ordem, `meta` (`contratada`, `saida`, `confirmada`), permissão `painel-admin`, validação, `Auditoria`
- [ ] T107 [P] [US7] Teste `api/tests/Feature/Catalogos/RemocaoEmUsoTest.php`: remover item em uso exige `mover_para` e move os registros (RF-028)
- [ ] T108 [P] [US7] Teste `api/tests/Feature/Catalogos/ValidacaoPorCatalogoTest.php`: etapa, trilha, formato, categoria, tipo de certificado e cota validam contra o catálogo do tenant, não contra constante
- [ ] T109 [P] [US7] Teste `api/tests/Feature/Catalogos/FormulariosDeCapturaTest.php`: campos e opções por tenant e tipo, validação da inscrição pública, tipo desconhecido 404, `GET /p/{tenant}/formularios/{tipo}`
- [ ] T110 [P] [US7] Teste `api/tests/Feature/Catalogos/CotasPorEdicaoTest.php`: preço por edição independente entre edições e tenants

### Implementação

- [ ] T111 [US7] 🚀 Migration `api/database/migrations/2027_01_18_100000_catalogos_e_formularios.php`: `catalogo_itens`, `formularios_captura`; estender `TenancyMigrarSertaoTech` para semear com **as mesmas chaves** das constantes e de `painel/src/orcamento.js` (`COTAS` 2026 e 2027) e dos formulários de `WaitlistController::regras()`
- [ ] T112 [P] [US7] Criar `api/app/Models/{CatalogoItem,FormularioCaptura}.php`, `api/app/Tenancy/Catalogo.php` (leitura com cache curto por tenant) e factories
- [ ] T113 [US7] Substituir constantes por `Catalogo` em `api/app/Models/{Receita,Palestrante,Despesa,Certificado,WaitlistEntry}.php` e nas validações de `api/app/Http/Controllers/Painel/{Receitas,Palestrantes,Despesas,Cronograma,Certificados}Controller.php`, `ResumoOrcamentoController.php` (categorias), `MetricasController.php` (`DISTRIBUICOES` por formulário) e `CronogramaPublicoController.php` (`TRILHAS`); manter `Ideia::*` e gênero/UF como estão (research D7)
- [ ] T114 [US7] `api/app/Models/FeedbackPatrocinador.php` e `api/app/Http/Controllers/FeedbackPatrocinadorController.php`: lista de patrocinadores por edição vem das receitas fechadas da edição; opções de feedback por catálogo ou formulário
- [ ] T115 [US7] `api/app/Http/Controllers/WaitlistController.php`: `regras()` montadas de `FormularioCaptura`; `api/app/Http/Controllers/Publico/FormularioPublicoController.php` expõe campos, opções e textos vigentes
- [ ] T116 [US7] Controllers e rotas `api/app/Http/Controllers/Painel/{Catalogos,Formularios}Controller.php` conforme `contracts/api-painel.md`
- [ ] T117 [US7] Painel: carregar catálogos em `painel/src/catalogos.js` (novo) e remover as listas de `painel/src/orcamento.js`, `painel/src/palestrantes.js`, `painel/src/cores.js` (tipos por catálogo; cor por regra), `painel/src/components/orcamento/TagFunil.vue`, `painel/src/components/palestrantes/Funil.vue`; telas `painel/src/views/configuracoes/{Catalogos,Formularios}.vue` com aviso do destino ao remover
- [ ] T118 [US7] `painel/src/materiais.js` e `painel/src/views/Apresentacoes.vue`: materiais comerciais por tenant (ou ocultos) em vez de links fixos do Sertão

---

## Fase 10: História 8 - Isolamento de armazenamento, e-mail, backup e domínio (Prioridade: P3)

**Objetivo**: recursos operacionais com dono.
**Teste independente**: esgotar a cota do tenant A sem afetar o B; exportar o B sem nenhuma linha do A.

### Testes primeiro

- [ ] T119 [P] [US8] Teste `api/tests/Feature/Operacao/ArmazenamentoPorTenantTest.php`: foto, anexo, certificado e exportação gravam em `t/{id}/…`; caminho legado sem prefixo é do tenant 1; exclusão LGPD remove só o do tenant
- [ ] T120 [P] [US8] Teste `api/tests/Feature/Operacao/CotaDeEmailPorTenantTest.php`: limitador por tenant mais teto global; `ReservaListaDeEspera` conta só o tenant; esgotar A não atrasa B (CS-008)
- [ ] T121 [P] [US8] Teste `api/tests/Feature/Operacao/ExportacaoTest.php`: ZIP só do tenant com CSV e JSON por tabela, `manifesto.json` (contagens e SHA-256 conferem com os arquivos), lista de arquivos, sem hash de senha nem de token, URL temporária curta, `Auditoria`, permissão `painel-admin`, expira; nenhuma linha de outro tenant (CS-009) Medir o tempo com o volume do tenant 1 (CS-009: até 1 hora)
- [ ] T122 [P] [US8] Teste `api/tests/Feature/Operacao/ExportacaoDeTitularTest.php`: `GET /painel/lgpd/exportar?email=` devolve JSON com pessoa, inscrições, participações, palestrante, certificados e e-mails enviados **só do tenant**; e-mail em outro tenant não aparece; exige `lgpd.ver`; grava `Auditoria` `lgpd.exportacao`; e-mail desconhecido responde vazio sem revelar nada
- [ ] T123 [P] [US8] Teste `api/tests/Feature/Operacao/EncerramentoDeTenantTest.php`: tenant encerrado retém dados; rotina de purga apaga dados e arquivos do tenant e registra
- [ ] T124 [P] [US8] Teste `api/tests/Feature/Operacao/LogsComTenantTest.php`: erros e logs trazem o tenant, sem dado pessoal

### Implementação

- [ ] T125 [US8] Criar `api/app/Tenancy/Armazenamento.php` (prefixo `t/{id}/`, caminho legado) e usar em `api/app/Models/Concerns/{TemFoto,TemAnexo}.php`, `api/app/Jobs/EmiteCertificado.php`, `api/app/Http/Controllers/Painel/LgpdController.php`
- [ ] T126 [US8] Cota de e-mail por tenant: `api/app/Providers/AppServiceProvider.php` (`RateLimiter::for('smtp')` com chave por tenant mais teto global), `api/app/Jobs/Middleware/ReservaListaDeEspera.php`, `api/config/mail.php` (`limite_diario` padrão) e `tenants.limite_email_diario`
- [ ] T127 [US8] 🚀 Migration `api/database/migrations/2027_01_25_100000_exportacoes.php` e `api/app/Jobs/GeraExportacao.php`, `api/app/Models/Exportacao.php`, `api/app/Http/Controllers/Painel/ExportacoesController.php` (CSV e JSON por tabela do tenant, manifesto com SHA-256, lista de arquivos, ZIP em `t/{id}/exportacoes/`, `temporaryUrl`)
- [ ] T128 [US8] `api/app/Http/Controllers/Painel/LgpdController.php` (+ rota `GET /painel/lgpd/exportar` em `api/routes/api.php`): exporta os dados do titular em JSON estruturado (portabilidade e acesso, LGPD art. 18), reaproveitando a consulta já existente, com `Auditoria`; botão "Exportar dados do titular" em `painel/src/views/Lgpd.vue`
- [ ] T129 [P] [US8] `api/app/Console/Commands/TenancyPurgar.php` (`--tenant`, `--confirmo`, só tenant `encerrado` e após o prazo): apaga dados e arquivos; **confirmação explícita antes de rodar** (ação irreversível)
- [ ] T130 [P] [US8] Sentry com tag `tenant` e contexto de log: `api/config/sentry.php` e `api/app/Tenancy/ResolveTenant.php`
- [ ] T131 [US8] Painel: botão de exportação em `painel/src/views/configuracoes/Exportacao.vue` e rota
- [ ] T132 [P] [US8] Registrar em `docs/MELHORIAS-FUTURAS.md`: links temporários para anexos e fotos, domínio próprio do cliente (TLS, CORS, cookie), restauração por tenant, remetente de e-mail com domínio próprio, worker de fila dedicado, cópia do design system para dentro do `painel/` Registrar também: política contratual do superadmin, escopo internacional e a decisão de o site do Sertão Tech manter listas estáticas (sem consumir formulários da API)
- [ ] T133 [P] [US8] `docs/OPERACAO-MIGRACAO-TENANT.md`: seção de operação (criar, suspender, encerrar e purgar tenant; cota de e-mail; exportação; rotação da `APP_KEY` afeta todos os backups)

---

## Fase 11: Acabamento e transversais

- [ ] T134 Atualizar `docs/ESPECIFICACAO-CADASTRO-UNICO.md` (seção "Multi-tenant" vira "como ficou") e `docs/ANALISE-MULTITENANT.md` (status: implementado, itens que sobraram)
- [ ] T135 [P] Atualizar `README.md` e `painel/README.md` (variáveis `TENANCY_*`, `X-Tenant`, como criar tenant) e `api/CLAUDE.md`/`api/AGENTS.md` com as regras de tenant para código novo
- [ ] T136 Revisão de LGPD e papéis (Princípios I e II): todas as tabelas novas com dado pessoal no `LgpdController`; teste por papel em todo endpoint novo; superadmin sempre auditado
- [ ] T137 Rodar `quickstart.md` de ponta a ponta (seções 1 a 10) com dois tenants e anotar o resultado; ajustar o que divergir Cronometrar a criação de tenant (CS-005, 15 min) e de edição (CS-006, 5 min)
- [ ] T138 Rodar `composer quality`, `npm run build` no `painel/` e `flutter test` no `participante/`; corrigir falhas
- [ ] T139 Confirmar os critérios CS-001 a CS-010 da spec com evidência (testes ou medição) em `specs/003-multitenancy-plataforma/evidencias.md`
- [ ] T140 Preparar a spec do CRM/pipeline (`specs/004-…`) apontando para esta fundação (tabelas novas com `tenant_id`, `fonte_captura` reaproveitando `formularios_captura`), sem implementá-la aqui

---

## Dependências e ordem de execução

```text
Fase 1 Preparação ──► Fase 2 Fundação ──► Fase 3 US2 (migrar) ──► Fase 4 US1 (isolar + contrair)
                                                                        │
                                                                        ▼
                                                              Fase 5 US3 (criar tenant)  ◄── MVP / 2º cliente possível
                                                                        │
                       ┌────────────────────┬───────────────────────────┼───────────────────┐
                       ▼                    ▼                           ▼                   ▼
                 Fase 6 US4           Fase 7 US5                  Fase 8 US6          Fase 10 US8
                 (edições)            (acesso)                    (marca)                 (operação)
                       │                    │                           │
                       └──────────► Fase 9 US7 (catálogos; usa US6 nos modelos e US4 nas cotas por edição)
                                              ▼
                                     Fase 11 Acabamento
```

- **Fundação bloqueia tudo.** US2 antes de US1: sem dono preenchido, o escopo não pode ligar.
- **US1 e US2 são em série** por causa do passo de produção (preencher → ligar escopo → contrair).
- **US4, US5, US6 e US8** são independentes entre si depois de US3; US6 usa o convite da US3.
- **US7** depende de US6 (modelos de e-mail usam o catálogo de tipos) e de US4 (cota por edição).
- O CRM pode começar depois da Fase 4, em paralelo às fases 6 a 10.
- **Dentro de cada fase**: testes primeiro (e falhando), depois migrations, modelos, serviços, controllers e painel.

## Oportunidades de paralelismo

```text
Fase 2:  T004, T005, T006, T007 (testes) em paralelo; T015 e T016 em paralelo
Fase 3:  T020, T021, T022 (testes) em paralelo
Fase 4:  T030 a T036 (7 testes) em paralelo; T038, T043, T047 em paralelo com T040 a T042
Fase 5:  T054 a T059 (6 testes) em paralelo; T067 em paralelo com T061
Fase 6:  T070 a T072 em paralelo; T076 em paralelo com T075
Fase 7:  T080 a T083 em paralelo
Fase 8:  T090 a T094 em paralelo; T096 em paralelo com T097
Fase 9:  T106 a T110 (testes) em paralelo; T112 em paralelo com T111
Fase 10: T119 a T124 em paralelo; T129, T130, T132, T133 em paralelo
Fases 6, 7, 8 e 10 podem ser tocadas por pessoas diferentes ao mesmo tempo
```

## Estratégia de implementação

1. **MVP = Fases 1 a 5** (Fundação, US2, US1, US3): isolamento comprovado, Sertão Tech como tenant 1 e criação de tenant sem deploy. A partir daqui o segundo cliente é possível.
2. Implantar em **cinco passos em produção** (expandir, preencher, verificar, ligar escopo, contrair), cada um reversível até a contração. Parar e verificar entre eles.
3. Fases 6 a 10 entram por incremento, na ordem em que o primeiro cliente externo exigir; cada uma é implantável sozinha.
4. **Regras para o código novo desde já** (valem inclusive para o CRM): tabela nova nasce com `tenant_id` e a trait; nada de "Sertão Tech" fora dos dados do tenant 1; nenhum `DB::table()` sobre tabela com tenant; job com tenant; arquivo sob `t/{id}/`.
5. **Confirmar com o responsável antes** de: qualquer passo em produção (T029, T050, T051) e a purga de tenant (T129).

## Resumo

| Fase | História | Tarefas | Prioridade |
|---|---|---|---|
| 1 | Preparação | T001 a T003 (3) | — |
| 2 | Fundação | T004 a T019 (16) | — |
| 3 | US2 Migrar Sertão Tech | T020 a T029 (10) | P1 |
| 4 | US1 Isolamento | T030 a T053 (24) | P1 |
| 5 | US3 Criar tenant | T054 a T069 (16) | P1 |
| 6 | US4 Eventos e edições | T070 a T079 (10) | P2 |
| 7 | US5 Acesso | T080 a T089 (10) | P2 |
| 8 | US6 Marca e textos | T090 a T105 (16) | P2 |
| 9 | US7 Catálogos | T106 a T118 (13) | P3 |
| 10 | US8 Operação | T119 a T133 (15) | P3 |
| 11 | Acabamento | T134 a T140 (7) | — |
| | **Total** | **140** | |
