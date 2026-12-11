# Análise para multi-tenancy: o que está fixo no código

Registrado em 2026-12-10. Entrada para a especificação própria de multi-tenancy
que o [`ROADMAP-PLATAFORMA.md`](ROADMAP-PLATAFORMA.md) e a seção "Multi-tenant"
de [`ESPECIFICACAO-CADASTRO-UNICO.md`](ESPECIFICACAO-CADASTRO-UNICO.md) deixaram
em aberto. Este documento **não decide o modelo**: levanta tudo o que hoje
assume "um único cliente, o Sertão Tech" e que precisa virar configuração, dado
ou escopo antes de existir o segundo cliente. As decisões que dependem do dono
do produto estão na seção 12.

Base da análise: `api/` (Laravel, 19 models, ~98 rotas, 91 chamadas
`Model::query()`, 24 `DB::table()`), `painel/` (Vue), `site/` (Astro),
`participante/` (Flutter), `.github/`, `docker-compose.yml` e `docs/`.

## Decisões do responsável (2026-12-11)

Respostas às perguntas da seção 12, já refletidas em `specs/003-multitenancy-plataforma`:

- **Isolamento (P1)**: banco único, dados separados por `tenant_id`. Sem banco por tenant.
- **Usuário (P2)**: **um login pertence a um único tenant**; o tenant é identificado pelo
  **subdomínio**. Sem identidade global, sem seletor e sem troca de tenant. O mesmo e-mail em
  dois tenants são duas contas.
- **Domínio (P5)**: subdomínio da plataforma agora; domínio próprio do cliente depois (a
  tabela de domínios já nasce preparada).
- **Superadmin (P8)**: acessa tenants só com registro na auditoria do tenant.
- **Backup e saída (P17)**: backup único da plataforma; cada produtor exporta os próprios
  dados em formato aberto, em conformidade com a LGPD (exportação do tenant e do titular).
  Restauração por tenant fica fora.
- **Constituição**: emendada para 2.0.0; o Princípio VIII passa a ser "Isolamento entre
  Tenants".

## 1. Resumo

| Camada | Estado hoje | Veredito |
|---|---|---|
| Banco | Nenhuma tabela tem `tenant_id`. Não existe entidade "evento" nem "produtor". `edicoes` tem só `ano` (único), metas e token do cronograma | Maior trabalho: toda tabela precisa de dono |
| Identidade e acesso | `users.email` único global; perfis e permissões globais; `admin` é um nome fixo | Redesenhar: usuário × tenant × perfil |
| Endpoints públicos | Nenhum sabe de qual tenant é a requisição (`lista-de-espera/{tipo}`, `feedback-patrocinador/{ano}`, `app/acesso`) | Precisam de resolução de tenant |
| Marca e texto | "Sertão Tech", datas, local, WhatsApp, Instagram, CNPJ espalhados em e-mails, certificados, config, painel e site | Mover para dados do tenant/evento |
| Domínio e sessão | `.osertaotech.com.br`, CORS e Sanctum por variável de ambiente única | Precisa de resolução por host e CORS dinâmico |
| Catálogos de negócio | Etapas de funil, trilhas, cotas, categorias, tipos de inscrição em constantes PHP e JS | Viram configuração por tenant, com template padrão |
| Infra e operação | Um bucket, um SMTP, um backup, um cron, um deploy por FTP/SSH, uma `APP_KEY` | Isolar por tenant ou aceitar o risco de forma explícita |
| App do participante | Já é "um pacote por tenant" no build, mas a API não sabe qual tenant chama | Bom padrão; falta o lado servidor |

O ponto que mais encarece tudo: **o código assume que "o banco inteiro" é "o
evento"**. Dos 91 `::query()` do `app/`, praticamente todos precisarão de
escopo. Sem um escopo global automático, cada um é um vazamento entre clientes
em potencial.

## 2. Modelo de dados

### 2.1. Entidades que faltam

Hoje não existem:

- **Tenant (produtor/organização cliente)**: nome, slug, razão social, CNPJ,
  responsável legal, plano, status, domínios, configurações.
- **Evento** (a marca recorrente, "Sertão Tech") separado da **edição** (a
  ocorrência, "2027"). Hoje `edicoes` mistura os dois e identifica a edição só
  pelo ano.
- Campos da edição que hoje vivem em Blade, JSON do site e `config/certificados.php`:
  nome, número ("3ª"), datas de início e fim, local, cidade, UF, fuso,
  capacidade, URL pública, status (planejada, aberta, encerrada).

`edicoes` hoje (`2026_11_05_180000_create_orcamento_tables.php:14`):
`id, ano (único), timestamps`, mais `token_cronograma` e quatro colunas de meta
(`meta_palestrantes`, `meta_receita_centavos`, `meta_inscritos`,
`metas_ingressos`). Tudo o mais sobre a edição está fora do banco.

**Criar edição é trabalho de deploy.** As edições 2025, 2026 e 2027 entram por
migration (`add_edicao_2025`, `create_orcamento_tables`), e
`EdicoesController` só tem `index` e `metas`. `ImportarParticipantes` diz
"Edição nova entra por migration". Um cliente não pode depender disso: precisa
de CRUD de evento e edição no painel.

### 2.2. Dono de cada tabela

| Tabela | Dono hoje | Proposta |
|---|---|---|
| `edicoes` | ninguém | `tenant_id` + `evento_id`; unicidade `(evento_id, ano)` ou slug da edição |
| `pessoas` | global | `tenant_id` direto (decisão já registrada na spec do cadastro único) |
| `waitlist_entries` | global, **sem `edicao_id`** | `tenant_id` e `edicao_id` (ou `evento_id`); hoje o "2027" está só em `LGPD_VERSAO` |
| `participantes`, `palestrantes`, `slots`, `ideias`, `orcamento_receitas`, `orcamento_despesas`, `certificados`, `feedbacks_patrocinadores`, `avisos_certificado` | via `edicao_id` | herdam do tenant pela edição; considerar `tenant_id` denormalizado para índice e escopo barato |
| `ideia_votos`, `ideia_comentarios` | via `ideia_id` | herdam |
| `auditorias` | global | `tenant_id` (ou `null` para ação da plataforma) |
| `emails_enviados` | global, só `para/assunto/mailable` | `tenant_id`, `edicao_id` opcional, destinatário; hoje não dá para saber de quem foi o envio |
| `codigos_acesso`, `sessoes_participante` | só `email` | `tenant_id` (ver 3.4) |
| `users` | global | identidade global + vínculo por tenant (ver 3) |
| `perfis`, `perfil_user` | global | `perfis.tenant_id`; `perfil_user` com `tenant_id` |
| `permissoes`, `perfil_permissao` | global | `permissoes` continua catálogo global; `perfil_permissao` herda do perfil |
| `jobs`, `failed_jobs`, `cache`, `sessions` | infra | ficam globais; ver 8 |

### 2.3. Unicidades que quebram

| Constraint | Onde | Problema |
|---|---|---|
| `edicoes.ano` único | `create_orcamento_tables` | Dois tenants com edição 2027 colidem. Já listado no roadmap como "uma edição por ano" |
| `waitlist_entries (tipo, email)` | `create_waitlist_entries_table:27` | O mesmo e-mail em dois produtores colide; reenvio faz `updateOrCreate` e **sobrescreve o registro do outro tenant** (`WaitlistController`) |
| `users.email` único | `create_users_table:18` | Ver 3.1 |
| `perfis.nome` único | `create_perfis_e_permissoes_tables:16` | Dois tenants não podem ter um perfil "comercial" |
| `certificados.codigo` único | `create_certificados_table:28` | Seguro (aleatório, 60 bits), mas o prefixo `ST` + ano é fixo (ver 5.3) |
| `participantes (edicao_id, ingresso)`, `palestrantes (edicao_id, email)` etc. | várias | Passam a valer por `edicao_id`, que já é do tenant: ok |
| `pessoas` | sem único (só índice `email, nome_normalizado`) | Correto, mas a regra `Pessoa::vincula()` precisa filtrar por tenant |

### 2.4. Chave de rota `{edicao:ano}`

35 das 98 rotas usam `{edicao:ano}` (`api/routes/api.php`). O ano não identifica
a edição entre tenants, e o model binding sem escopo devolveria a primeira
edição 2027 do banco. Opções: (a) binding escopado ao tenant atual, (b) trocar
por `slug` ou `id`. Em qualquer caso o binding é o ponto único que fecha ou
abre o vazamento.

Variantes do mesmo problema em código:

- `Edicao::ehAtual()` usa `max('ano')` global (`Edicao.php`). Com tenants, a
  "atual" de um não é a de outro. `editavelPor()` (edição encerrada é só
  leitura) depende disso.
- `Edicao::anterior()` busca "ano menor" sem filtro.
- `EdicoesController::index` marca `atual` por posição (`posicao === 0`).
- O painel decide a edição em foco por `edicoes.find(e => e.atual)`
  (`painel/src/edicao.js`).
- O roadmap já registra "o evento pode ter mais de uma edição no mesmo ano".

## 3. Identidade, acesso e papéis

### 3.1. Usuários do painel

- `users.email` é único no sistema. Decidir: **identidade global com vínculo
  por tenant** (uma pessoa consultora atende dois produtores com o mesmo login)
  ou **usuário por tenant** (e-mail pode repetir). A spec do cadastro único já
  assume "papéis por tenant (a mesma pessoa pode ter papéis diferentes em
  tenants diferentes)", o que aponta para a primeira.
- Falta o **superadmin da plataforma** (quem cria tenants, vê faturamento,
  suporte). Hoje `admin` é o topo e não existe nada acima dele.
- `users.papel` é coluna legada (`add_papel_to_users_table`, depois
  `create_perfis_e_permissoes_tables:61` com default vazio). Remover antes de
  modelar.
- Convite de usuário por e-mail, troca de tenant ativo na sessão e
  recuperação de senha por tenant (marca do e-mail) não existem.

### 3.2. Perfis e permissões

- `config/permissoes.php` é catálogo e **semente de perfis do Sertão Tech**
  (`comercial`, `curadoria`, `financeiro`). Para o catálogo de permissões a
  fonte única em arquivo continua boa. Os perfis iniciais precisam virar
  **template aplicado na criação do tenant**, não semente global.
- `Perfil::ADMIN = 'admin'` é identificado pelo **nome** (`User::carregaAcesso`,
  `Perfil::ehAdmin`, `Gate::before` em `AppServiceProvider`). Com perfis por
  tenant, "admin" precisa ser marca explícita (`perfis.protegido` ou
  `eh_admin`), e valer só dentro do tenant.
- `PerfisPermissoesSeeder` nunca sobrescreve perfil existente. Com N tenants,
  uma permissão nova precisa chegar aos perfis de todos (ou ser opt-in).
- `User::tiposVisiveis()` e `inscricoes.tipo.{participante,palestrante,patrocinador}`
  amarram a permissão aos **três tipos fixos** de lista de espera (ver 6.1).
- O painel decide dashboard por `perfilPrincipal` (primeiro perfil), e existem
  quatro dashboards com o nome das equipes do Sertão (`Admin`, `Comercial`,
  `Financeiro`, `Curadoria`). Com perfis livres por tenant, o dashboard precisa
  nascer das permissões (ou de módulos habilitados), não do nome do perfil.
- `Pessoa::escopoDoPainel()` já é o ponto único de escopo da pessoa, mas
  filtra só por papel e anonimização. É onde o tenant entra, mas há outros
  pontos que não passam por ele (3.5).

### 3.3. Auditoria

`Auditoria::registra()` grava `user_id`, `acao`, `alvo`, `ip` sem tenant. Ver 7
para quem pode consultar. `AuditoriasController` lista tudo. Ação da plataforma
(superadmin entrando no tenant) precisa de marca própria.

### 3.4. Participante no app (certificados)

Risco real de vazamento com o segundo tenant:

- `AcessoController::acesso` recebe **só o e-mail**; `EnviaCodigoDeAcesso`
  procura certificado emitido por e-mail em **todo o banco**.
- `CodigoDeAcesso` e `SessaoParticipante` guardam `email` e nada mais. A sessão
  abre **todos** os certificados do e-mail, de qualquer tenant
  (`App\CertificadosController`).
- Rate limits `app-acesso` e `app-verificar` têm chave por e-mail e IP, sem
  tenant (`AppServiceProvider`).
- `AutenticaParticipante` não valida que o token pertence ao tenant que o app
  declara.

Necessário: tenant explícito em todas as chamadas `/api/app/*` (header,
subdomínio ou path), `tenant_id` nas três tabelas, e a pergunta de produto:
um participante com certificado em dois tenants vê tudo num app só, ou cada app
(white-label) vê só o seu? O desenho atual do Flutter responde "cada app é de
um tenant".

### 3.5. Consultas sem escopo (inventário de vazamento)

Qualquer um destes devolve dados de todos os tenants no dia em que houver dois:

- `MetricasController`: `WaitlistEntry::query()` inteiro.
- `DashboardAdminController`: `tipos_conhecidos` com
  `Participante::query()->distinct()` global; consultas por edição ok depois de
  2.4.
- `EmailsController`: `DB::table('emails_enviados')` inteiro.
- `AuditoriasController`, `UsuariosController`, `PerfisController`,
  `PermissoesController`: listam tudo.
- `LgpdController`: busca por e-mail em `WaitlistEntry`, `Participante`,
  `Palestrante`, `Certificado`, `Pessoa`, `SessaoParticipante`, `CodigoDeAcesso`,
  `avisos_certificado` e `emails_enviados`, sem tenant (linhas 44 a 230).
  Pedido de exclusão de um titular apagaria o dado nos **outros** tenants, que
  são controladores independentes.
- `ImportarParticipantes`: `$anonimizados = Auditoria::where('acao',
  'lgpd.anonimizacao')->pluck('alvo')` é global. Exclusão pedida num tenant
  **bloquearia a importação do mesmo e-mail em outro**.
- `Certificado::prepara()`, `Palestrante`, `Receita`, `Despesa`: por `edicao_id`,
  seguras desde que a edição venha escopada.
- `PessoasConsolidar` (comando) percorre tudo e compara e-mails entre eventos.
- `ReservaListaDeEspera` (job middleware) conta `emails_enviados` globais para
  decidir a cota de e-mail.

Recomendação técnica: **escopo global automático** (trait `PertenceAoTenant`
com global scope e preenchimento de `tenant_id` no `creating`), e **teste que
falha** se um model com `tenant_id` for consultado sem escopo. `DB::table()`
(24 usos, 7 deles em `emails_enviados`) e jobs/comandos ficam fora do escopo
automático e precisam de tratamento manual: converter para model ou passar o
tenant explicitamente.

## 4. Resolução do tenant em cada ponto de entrada

| Entrada | Hoje | Necessário |
|---|---|---|
| Painel (`/api/painel/*`) | Sessão Sanctum por cookie; tenant inexistente | Tenant ativo na sessão ou pelo host (`{tenant}.plataforma`); validar que o usuário pertence a ele |
| `POST lista-de-espera/{tipo}` | Sem tenant, sem edição | Tenant e evento/edição pela chave pública do formulário, host ou slug no path. É o futuro "captura de lead" do CRM |
| `POST feedback-patrocinador/{edicao:ano}` | Ano como chave; lista fixa de patrocinadores | Slug de edição ou token; lista de patrocinadores vira dado |
| `GET certificados/{codigo}` e `POST .../acesso` | Código global | Código é seguro, mas a **página de validação** precisa mostrar a marca do tenant dono; o prefixo `ST` ajuda a achar, mas não pode ser a chave de tenant |
| `GET cronograma/{token}` | Token da edição | Já isolado pelo token. Só a view `cronograma.blade.php` tem marca fixa |
| `/api/app/*` | Só e-mail | Ver 3.4 |
| Comandos artisan | Sem tenant | `--tenant=` obrigatório (`participantes:importar`, `pessoas:consolidar`, `painel:usuario`, `backup:*`, `app:limpar-acessos`) |
| Jobs | Carregam IDs/models; `AvisaCertificado(avisoId)` e `EnviaCodigoDeAcesso(email)` sem tenant | Contexto de tenant serializado no job e restaurado no `handle` (middleware de job) |

Há também a questão do host: tenant por **subdomínio** (`x.plataforma.com`),
por **domínio próprio** (`painel.cliente.com`) ou por **path**. Isso decide
cookie, CORS e certificado TLS (seção 9).

## 5. Marca, textos e dados do evento fixos no código

### 5.1. E-mails (`api/app/Mail`, `api/resources/views/mail`)

| Item | Onde |
|---|---|
| Assunto "Recebemos sua inscrição — Sertão Tech 2027" | `Mail/InscricaoRecebida.php:50` |
| Assunto "Seus certificados do Sertão Tech %d…" | `Mail/CertificadoDisponivel.php:39-40` |
| Cabeçalho `SERTÃO TECH`, cores `#3C210B`, `#F5EAD0`, `#FBF6EA`, `#E2C88C` | `mail/layout.blade.php` |
| "3ª edição: 15 e 16 de outubro de 2027, na UFDPar, em Parnaíba - PI" | `inscricao-recebida*.blade.php` |
| Instagram `@osertaotech`, WhatsApp `+55 (86) 99920-2231`, `osertaotech.com.br/certificado/validar` | `inscricao-recebida*`, `certificado-disponivel*` |
| "Seus dados servem só para a organização falar com você sobre a edição 2027 e ficam guardados até o fim dela" (texto legal) | `inscricao-recebida*` |
| Remetente único `MAIL_FROM_ADDRESS`/`MAIL_FROM_NAME` | `config/mail.php:115` |
| Admins avisados a cada inscrição: `MAIL_ADMINS` (env, global) | `config/mail.php:123`, `WaitlistController` |
| `InscricaoRecebida::LISTAS` (3 tipos fixos) | `Mail/InscricaoRecebida.php` |
| `CertificadoDisponivel::TIPOS` rótulos de certificado | `Mail/CertificadoDisponivel.php` |

Necessário: tema do e-mail (nome, cores, logo, rodapé) vindo do tenant; textos
por evento/edição com variáveis (`{{evento}}`, `{{data}}`, `{{local}}`,
`{{contato}}`); remetente e reply-to por tenant; destinatários de aviso por
tenant; idioma por tenant se houver cliente fora do Brasil.

### 5.2. Certificados

`config/certificados.php` é um catálogo **em código, por ano, com nomes de
pessoas e atividades reais** (`2025`, `2026`: responsável "Bruno dos Santos
Oliveira", minicursos, `parceria_ufdpar`, `carga_evento`,
`carga_organizacao`, "na Uninassau, em Parnaíba - PI"). Mais:

- Um **Blade por ano** (`certificados/2025.blade.php`, `2026.blade.php`) e
  `Certificado::temModelo()` testa `view()->exists('certificados.'.$ano)`.
- `base.blade.php` com "Sertão Tech", logos `sertaotech.jpg`, `phppi.jpg`,
  `phpwomen-piaui.jpg` em `resources/certificados/`, "Organização · Sertão
  Tech", "Realização" com PHP PI e PHP Women Piauí, e a frase de rodapé.
- Emissor por `.env`: `CERTIFICADO_RESPONSAVEL`, `CERTIFICADO_RAZAO_SOCIAL`,
  `CERTIFICADO_CNPJ` (a entidade legal é do Sertão/Bento Lab). Cada tenant
  emite em nome da própria entidade.
- URLs `CERTIFICADO_URL_VALIDACAO` e `CERTIFICADO_URL_PAGINA` apontam para o
  site do Sertão. A página de validação precisa ser da plataforma (ou do
  domínio do tenant).
- Código `ST26-XXXX-XXXX-XXXX` (`Certificado::novoCodigo`): prefixo fixo de
  marca. Passar a prefixo configurável por tenant, **sem** depender dele para
  achar o tenant.
- Caminho do PDF `certificados/{ano}/{codigo}.pdf` (`caminhoDoPdf`,
  `EmiteCertificado`): sem prefixo de tenant.
- `Certificado::TIPO_DO_CUPOM = ['PALESTRANTE', 'ORGANIZACAO']` e
  `Participante::CUPONS_DA_EQUIPE`: nomes de cupom do Sertão decidem o papel do
  certificado. Vira mapeamento configurável (cupom → papel).
- `Certificado::TIPOS` (participante, palestrante, ministrante, organização) e
  carga horária: configuráveis por edição.
- Fontes em `resources/fonts` (OFL) ficam; arte e cor de destaque
  (`@section('cor-destaque', '#A8511A')`) não.

Necessário: modelo de certificado **como dado** (template com layout padrão da
plataforma + variáveis + logos e assinatura do tenant), configuração por
edição em banco, e remover a regra "edição nova = deploy de código".

### 5.3. Textos legais (LGPD)

- `WaitlistEntry::LGPD_VERSAO = 'lgpd-2027-v1'` e `COMPARTILHAMENTO_VERSAO` em
  constante; `WaitlistController` valida `Rule::in([LGPD_VERSAO])`. O texto
  em si mora no **site** (`site/src/data/listas.ts`), com a mesma versão
  duplicada ("suba também a versão, aqui e na API").
- `participante/tenants/sertaotech/tenant.json`: `privacidade_versao: "2026-11"`,
  URLs de privacidade e pedido de exclusão.
- A spec do cadastro único já define: cada tenant é controlador e a
  plataforma, operadora. Isso exige: **textos de consentimento versionados no
  banco por tenant** (conteúdo + finalidade + versão), aceite gravando o
  `consentimento_id`, contato do encarregado (DPO) por tenant, e
  contrato/aditivo de operador.
- `WaitlistEntry::ANONIMO = 'anonimizado'` e domínio `@anonimizado.invalid`:
  convenção técnica, pode ficar global.

### 5.4. Fuso, localidade e moeda

- `Edicao::FUSO = 'America/Fortaleza'` (comentário: "o evento é em Parnaíba"),
  repetido em `MetricasController::FUSO`, `CertificadosController`
  (`Carbon::tomorrow('America/Fortaleza')`), `ImportarParticipantes`
  (`America/Sao_Paulo` para a planilha), `BackupBanco` e `routes/console.php`
  (`America/Sao_Paulo`). Fuso vira atributo da **edição** (evento acontece
  num lugar) e do **tenant** (operação e backup).
- Centavos em BRL, `pt_BR`, 27 UFs (`Palestrante::UFS`, `painel/palestrantes.js`),
  regex de WhatsApp com 10 ou 11 dígitos (`WaitlistController::WHATSAPP`),
  `lang/pt_BR`. Se o escopo for só Brasil, ficam; se não, moeda e locale
  entram em configuração do tenant. Decisão na seção 12.

### 5.5. Cronograma público

`cronograma.blade.php`: "Sertão Tech {{ $ano }} — Cronograma" fixo, e
`CronogramaPublicoController::TRILHAS` repete as trilhas.

### 5.6. Raiz da API

`routes/web.php:/` devolve JSON com "Sertão Tech 2027" e link do site. Trocar
por resposta genérica da plataforma.

## 6. Catálogos de negócio hoje em constantes

Cada item abaixo vira **configuração por tenant (ou por evento), com um
template padrão** copiado na criação. Hoje cada um está duplicado entre PHP
(validação) e JS (rótulos), o que obriga deploy de dois projetos para mudar.

| Catálogo | PHP | JS |
|---|---|---|
| Tipos de inscrição (participante, palestrante, patrocinador) | `WaitlistEntry::TIPOS`, `User::tiposVisiveis`, permissões `inscricoes.tipo.*`, `InscricaoRecebida::LISTAS`, `MetricasController::DISTRIBUICOES` | `painel/cores.js` (`CORES_POR_TIPO`), `Inscricoes.vue`, `site/data/listas.ts` |
| Campos e opções dos formulários (cidade, perfil, experiência, **cota Ouro/Prata/Bronze**, tema, empresa) | `WaitlistController::regras()` | `site/data/listas.ts` |
| Funil de patrocínio (prospecção → pago; "contratadas" = fechado, assinado, pago) | `Receita::ETAPAS`, `CONTRATADAS` | `painel/orcamento.js` `ETAPAS` |
| Funil de palestrantes, saídas, confirmadas | `Palestrante::ETAPAS`, `SAIDAS`, `CONFIRMADAS` | `painel/palestrantes.js` |
| Trilhas (principal, robótica, negócios, sênior) | `Palestrante::TRILHAS` (também validam `Slot`), `CronogramaPublicoController::TRILHAS` | `painel/palestrantes.js`, `site/data/trilhas-2027.ts` |
| Formatos, gêneros, origens de palestrante | `Palestrante::FORMATOS`, `GENEROS`, `ORIGENS` | `painel/palestrantes.js` |
| Categorias e status de despesa | `Despesa::CATEGORIAS` (9 itens), `STATUS`; `ResumoOrcamentoController::porCategoria` itera a constante | `painel/orcamento.js` |
| Ideias: tipo, categoria, status, prioridade, esforço | `Ideia::*` | `painel/ideias.js` |
| **Cotas e preços de patrocínio por ano** | `Receita`/`WaitlistController` (opções) | `painel/orcamento.js` `COTAS` (2026 e 2027, em reais, no front) |
| Patrocinadores que podem dar feedback | `FeedbackPatrocinador::PATROCINADORES[2026]` (lista de empresas reais no model) | página `site/.../2026/patrocinio/feedback.astro` |
| Opções do feedback | `FeedbackPatrocinador::RETORNOS`, `MAIS_VALOR` (cita "Sertão Tech After"), `INTERESSES` | idem |
| Cupons de equipe | `Participante::CUPONS_DA_EQUIPE`, `Certificado::TIPO_DO_CUPOM` | filtros do painel |
| Metas | colunas fixas em `edicoes` (`meta_palestrantes`, `meta_receita_centavos`, `meta_inscritos`, `metas_ingressos`) | `EdicoesController::PERMISSAO_DA_META` |
| Materiais comerciais (kits, relatórios, caravanas) | — | `painel/materiais.js`, com URLs de `osertaotech.com.br` |

Observações:

- **Preço de cota no front** é regra comercial do cliente dentro do bundle do
  painel. Vai para banco, por edição.
- O funil de patrocínio e o de palestrante são **pipelines fixos**. É o mesmo
  problema que o CRM/pipeline pretende resolver; o motor genérico (pipeline,
  etapa, tipo aberta/ganha/perdida) deve ser o destino destes dois, e portanto
  a modelagem de multi-tenancy e a do CRM devem ser feitas juntas.
- Constantes que **podem ficar globais** porque são técnicas: `ANONIMO`,
  `@anonimizado.invalid`, `CodigoDeAcesso` (10 min, 5 tentativas),
  `SessaoParticipante::INATIVIDADE_EM_DIAS`, alfabeto do código, limites de
  `throttle`. Se algum tenant pedir ajuste, vira configuração depois.

## 7. Importação de ingressos

`ImportarParticipantes` é acoplada a **uma plataforma de ingressos** e a
**uma edição específica de dados**:

- Títulos de coluna fixos (`Nº ingresso`, `Nº pedido`, `Tipo de ingresso`,
  `Cupom de Desconto`, `Estado de pagamento`, `Data Check-in (*)`…), estados
  `Aprovado`, `Não pago`, `Cancelado`, e-mail `user-anonymous-`, valor
  `R$ 1.234,56`, fuso `America/Sao_Paulo`, rodapé "Horário de Brasília".
- Hack de dado: cupom `CAJUTEC`/`CAJUTECC` (erro de digitação de 2026).
- Roda por SSH, `--edicao=ano`, `--por=email-do-admin`.

Necessário: **adaptadores de importação por provedor** (mapeamento de colunas
configurável por tenant), execução pelo painel (upload) e não por SSH, regra de
unificação de cupom como configuração, e o item de LGPD do 3.5.

## 8. Infraestrutura e operação

| Ponto | Hoje | Impacto |
|---|---|---|
| **Armazenamento** | Um bucket R2 (`AWS_BUCKET`), domínio público `AWS_URL`. Prefixos `pessoas/`, `orcamento/`, `certificados/{ano}/`, `backup/` sem tenant (`TemFoto`, `TemAnexo`, `EmiteCertificado`, `BackupBanco`) | Prefixo `{tenant}/…`. Tabela de risco: **anexos de orçamento (notas, contratos) e fotos ficam em bucket público**, protegidos só por nome aleatório; aceitável para um cliente, a reavaliar com terceiros. Cota de armazenamento por tenant |
| **Backup** | Um CSV diário de **todas as tabelas**, criptografado com a `APP_KEY` única; `RestauraBackup` apaga e recarrega tudo | Restaurar um tenant sem afetar os outros é impossível; exportar dados do cliente ao sair exige rotina própria; exclusão LGPD convive 30 dias com backups (`LimpaBackups::DIAS`). Chave por tenant ou exportação por tenant |
| **E-mail** | Um SMTP (Resend), um remetente, limitador `smtp` global de `MAIL_LIMITE_DIARIO=100`, `ReservaListaDeEspera::RESERVA=30` | Cota por tenant (justa), domínio verificado por tenant (SPF/DKIM), fila priorizada. Um tenant grande esgotaria a cota de todos |
| **Fila e agendador** | `schedule:run` pelo cron do cPanel, `queue:work --stop-when-empty --max-time=50` (comentário em `routes/console.php`) | Sem isolamento nem prioridade entre tenants; revisar quando o volume pedir worker dedicado |
| **Cache e sessão** | Driver `database`, sem prefixo por tenant | Chaves de cache e de rate limit com tenant |
| **Rate limits** | `login-painel`, `app-acesso`, `app-verificar`, `throttle:10,1` em endpoints públicos | Chave inclui tenant; limite por tenant onde fizer sentido |
| **Observabilidade** | Um DSN do Sentry | Tag `tenant` em erros e logs; correlação de suporte |
| **Deploy** | `deploy-api.yml`: rsync/FTP para `apps/api` numa hospedagem compartilhada; `participante.yml` valida todos os tenants | Um deploy para todos os tenants (bom). Provisionar tenant não pode exigir deploy |
| **Segredos** | `APP_KEY` única | Documentar que rotação afeta todos os backups e dados cifrados |
| **Vercel** | Projetos separados para `site/` e `painel/`, ambos lendo o design system de `site/public/ds` | Ver 9 |

## 9. Painel, domínios e sessão

### 9.1. Domínio, cookie e CORS

- `SESSION_DOMAIN=.osertaotech.com.br` (dica no `.env.example`): faz o cookie
  valer em `painel.*` e `api.*`. Num domínio compartilhado entre tenants
  (`*.plataforma.com`), esse cookie atravessa tenants. Em domínio próprio de
  cliente é cookie de **terceiro**. Decisão de arquitetura de login (cookie
  no host da API com redirecionamento, ou painel único em um host só).
- `CORS_ALLOWED_ORIGINS` e `SANCTUM_STATEFUL_DOMAINS` são listas estáticas em
  `.env`. Domínio novo de cliente não pode exigir deploy: lista dinâmica a
  partir da tabela de domínios.
- `painel/src/api.js` cai em `https://api.osertaotech.com.br` se não houver
  `VITE_API_URL`; `site/...` idem com `PUBLIC_API_URL`.
- `painel/vercel.json` e `Dockerfile`: um build de painel para todos.

### 9.2. Marca do painel

- `Marca.vue` importa o logo de `../../../site/public/assets/logo-96.webp` e
  escreve "Sertão Tech"; `index.html` título "Painel · Sertão Tech";
  `package.json` e `README` com o nome do cliente.
- `main.js` importa `../../site/public/ds/styles.css` (design system **do
  site do Sertão Tech**), e `tema.js` mapeia o PrimeVue Aura para os tokens
  dele; `vite.config.js` libera `../site/public`. O painel só compila com o
  repositório do site ao lado. Para multi-tenant, o tema (cores, logo, fonte)
  precisa ser **carregado em tempo de execução** a partir do tenant, e o
  painel não pode depender de uma pasta do site de um cliente.
- `cores.js`: cores dos gráficos validadas contra a superfície `#FBF6EA` e
  por tipo de inscrição (`CORES_POR_TIPO`). Com tipos e temas livres, a
  paleta de gráficos precisa ser gerada por regra (há validador no skill de
  dataviz), não fixa por tipo.
- Menu e rotas (`router.js`) fixos nos módulos do Sertão; é preciso
  **habilitar módulos por tenant** (plano) e esconder o resto.
- `Feedbacks.vue`: link fixo `osertaotech.com.br/2026/patrocinio/feedback`.

### 9.3. Site público

`site/` é o **site institucional do Sertão Tech**, não a plataforma. Constantes
de identidade em `site/src/lib/site.ts` (URL, nome, GA `G-62RC94ZH1Z`,
Instagram, WhatsApp, cidade, UF, OG), `evento-2026.json`/`evento-2027.json`
(schema.org), `fotos.ts`, `patrocinadores-2026.ts`, `trilhas-2027.ts`,
`listas.ts`, redirects em `vercel.json`, sitemap e conteúdo editorial. A maior
parte **fica como está** e vira o "site do tenant 1". O que a plataforma
precisa decidir é quais páginas públicas passam a ser **da plataforma e com a
marca do tenant**:

- Formulários de captura (hoje `lista-de-espera/[tipo]`), com campos e LGPD do
  tenant (embed/snippet ou página hospedada).
- Validação e página de certificado (`certificado/validar`, `certificado/index`).
- Feedback pós-evento e cronograma público.

Essas hoje fazem `fetch` na API com URL fixa e `evento-2027`/`listas.ts`
duplicando o contrato.

### 9.4. App do participante (Flutter)

Já é o melhor exemplo do padrão desejado: `participante/tenants/<id>/tenant.json`
(nome, ids de loja, cores, textos, URLs legais, módulos, URL do servidor),
`tool/build.sh <tenant>`, validação de todos os tenants na CI e **teste de
varredura que proíbe nome de produtor fora de `tenants/`**. O que falta é o
lado servidor (3.4): o app declara o tenant, a API ainda não o usa. E o custo
operacional: conta de loja (Android/iOS) e build por tenant. A repetir no
painel e na API a mesma regra de "nenhum nome de cliente fora de dados do
tenant", com teste de varredura equivalente.

## 10. Testes, fábricas e dados de exemplo

- Fábricas buscam a edição 2026 "que vem da migration" (`ParticipanteFactory`,
  `CertificadoFactory`, `FeedbackPatrocinadorFactory`); migrations semeiam
  `edicoes` 2025, 2026 e 2027. Dado de produção dentro de migration.
- Testes fixam `ST26-…`, `https://osertaotech.com.br/...` (`RootRouteTest`),
  `FeedbackPatrocinador::PATROCINADORES[2026]`.
- `DatabaseSeeder` cria `test@example.com`.
- Necessário: fábrica de tenant/evento/edição, helper de teste
  `comTenant()`, **teste de isolamento** (cada rota do painel e público com
  dois tenants e asserção de que nada cruza), e migração do dado do Sertão
  Tech para o tenant 1 **fora** das migrations de esquema (seeder ou comando
  de importação).

## 11. Plano de migração em fases (proposta)

0. **Decidir** as perguntas da seção 12 e escrever a spec (`docs/ESPECIFICACAO-MULTITENANT.md`).
1. **Fundação**: tabelas `tenants`, `eventos`, `dominios`, `tenant_user`;
   `tenant_id` nas tabelas da seção 2.2 (nulável, backfill para o tenant 1,
   depois `NOT NULL`); trait de escopo global; resolução de tenant por
   request e por job; teste de isolamento. Tudo ainda com um tenant.
2. **Edição como dado**: CRUD de evento e edição, fuso, local, datas; trocar
   `{edicao:ano}`; `ehAtual`/`anterior` por evento; mover metadados das
   views e do `config/certificados.php` para o banco.
3. **Acesso**: usuário × tenant, perfis por tenant, `eh_admin` explícito,
   superadmin da plataforma, convite, troca de tenant; endpoints do app com
   tenant.
4. **Marca e textos**: tema do tenant (e-mail, certificado, painel),
   consentimentos versionados, templates de e-mail com variáveis, certificado
   por template em banco.
5. **Catálogos**: tipos de inscrição e formulários, etapas de funil, trilhas,
   categorias, cotas e preços, cupons → configuração com template padrão.
   Aqui entra o motor de pipeline do CRM.
6. **Infra**: prefixo de storage, backup/exportação por tenant, cota de e-mail
   por tenant, domínios e CORS dinâmicos, Sentry com tag.
7. **Onboarding**: provisionamento de tenant sem deploy, importação por
   provedor, documentação do operador, contrato de operador (LGPD).

Itens 1 e 2 são pré-requisito de tudo, inclusive do CRM; os demais podem
andar em paralelo ao CRM.

## 12. Perguntas que o dono do produto precisa responder

**Modelo**

1. Isolamento: **banco único com `tenant_id`** (recomendado para este porte),
   um schema por tenant ou um banco por tenant? Muda backup, restauração e
   custo.
2. Um **usuário** do painel pode pertencer a vários tenants com o mesmo login
   (consultoria, agência)? Ou um usuário por tenant?
3. Um tenant tem **vários eventos** (marcas) ou um só? "Evento" e "edição"
   entram como entidades separadas já agora?
4. A mesma **pessoa** em dois tenants é sempre duas pessoas (como a spec
   assume), ou haverá em algum momento um perfil de pessoa da plataforma
   (ex.: carteira de certificados entre eventos)? Muda 3.4.

**Acesso e domínio**

5. Como o cliente entra: `{tenant}.plataforma.com`, domínio próprio
   (`painel.cliente.com`) ou ambos? Precisa de TLS automático?
6. O **site público do cliente** é dele (integra por API/embed) ou a
   plataforma hospeda páginas (captura, certificado, cronograma, feedback)?
7. O **app do participante** continua um build por tenant (white-label, conta
   de loja do cliente ou da plataforma?) ou um app único com seleção de
   evento?
8. Há **superadmin/suporte** com acesso aos dados de tenants? Com que
   registro e consentimento (LGPD)?

**Produto e escopo**

9. Só Brasil (BRL, pt-BR, UFs, WhatsApp, CNPJ) ou internacional?
10. **Módulos por plano**: quais ficam disponíveis (orçamento, patrocínio,
    palestrantes, ideias, cronograma, certificados, CRM)? Existe cobrança e
    limite (inscritos, e-mails, armazenamento)?
11. O Sertão Tech é **tenant 1 comum** (mesmo código, dados migrados) ou
    mantém código à parte? Recomendação: tenant comum, sem exceção no código.
12. Os funis de patrocínio e de palestrantes passam para o **motor genérico de
    pipeline** (CRM) como parte desta migração, ou ficam como módulos fixos
    com etapas editáveis até depois?
13. O produtor pode **editar** as etapas e os campos do formulário livremente,
    ou só escolher entre templates (ex.: "evento de tecnologia")?

**Dados, jurídico e operação**

14. A plataforma é **operadora** e cada tenant, controlador (como a spec do
    cadastro único afirma)? Quem assina o contrato, quem é o encarregado, e
    qual o prazo de retenção e de devolução dos dados ao encerrar o contrato?
15. **E-mail**: domínio próprio por tenant (SPF/DKIM, mais entregabilidade) ou
    remetente da plataforma? Cota diária por tenant?
16. **Armazenamento**: bucket único com prefixo por tenant, ou bucket por
    tenant? Anexos financeiros e fotos continuam públicos por link
    aleatório?
17. **Backup e saída**: aceita restauração só do banco inteiro, ou é
    requisito restaurar e exportar **por tenant**?
18. Como o **primeiro tenant** (Sertão Tech) migra: janela de manutenção, ou
    migração com o sistema no ar? Existe prazo ligado ao evento de 2027?

## 13. Riscos

| Risco | Por quê |
|---|---|
| Vazamento entre clientes | 91 `::query()` e 24 `DB::table()` sem escopo; endpoints públicos sem tenant; exclusão LGPD global (3.5) |
| Sobrescrita silenciosa | `updateOrCreate` da lista de espera por `(tipo, email)` e `Pessoa::vincula` por e-mail: no segundo tenant, mexem no dado do primeiro |
| Migration que serve a um cliente só | Edições e dados de 2025–2027 em migrations; `{edicao:ano}` |
| Regra comercial no bundle | Preço de cota em `painel/orcamento.js` |
| Acoplamento de repositório | Painel compila lendo `site/public` |
| Cota de e-mail compartilhada | Um tenant pode esgotar o envio dos outros |
| Backup único | Restaurar um tenant derruba os outros; exclusão LGPD fica 30 dias nos backups |
| CRM construído antes do tenant | Dobraria o retrabalho: tabelas novas já devem nascer com `tenant_id` |

## 14. Regras para o código novo, valendo desde já

Para não encarecer a migração enquanto a spec não sai (continuação da seção
"O que a fase 1 faz para não encarecer a migração" da spec do cadastro único):

- Tabela nova **nasce com `tenant_id`** (ou, no mínimo, com `edicao_id`) e
  passa por um único ponto de escopo.
- Nome do evento, datas, local, WhatsApp, Instagram, domínios, CNPJ e
  textos legais **não entram em código novo**: vêm da edição ou do tenant.
- Catálogo novo (etapas, categorias, tipos, opções de formulário) nasce em
  **tabela configurável com template padrão**, não em `const` + espelho em JS.
- Nenhum `DB::table()` novo e nenhuma consulta "de todos" sem escopo explícito.
- Job novo carrega o tenant; comando novo recebe `--tenant`.
- Chave de cache, de rate limit e caminho de arquivo novos incluem o tenant.
- O CRM/pipeline deve ser modelado **junto** com a spec de multi-tenancy.
