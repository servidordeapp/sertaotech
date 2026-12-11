# Pesquisa e decisões: Multi-tenancy da plataforma

**Spec**: [spec.md](spec.md) | **Insumo**: `docs/ANALISE-MULTITENANT.md`

Cada decisão vem do código atual (verificado em 2026-12-11), não de preferência. Nenhum
marcador `NEEDS CLARIFICATION` restou: as dúvidas viraram premissas na spec.

## D1. Biblioteca de tenancy ou código próprio

**Decisão**: código próprio e mínimo (~200 linhas): `TenantAtual` (singleton no container),
trait `PertenceAoTenant` (escopo global + preenchimento no `creating`), middleware de
resolução e contexto de fila.

**Razão**: banco único e escopo por coluna é o caso simples. Pacotes (stancl/tenancy,
spatie/laravel-multitenancy) trazem descoberta de domínio, banco por tenant e comandos que
não usaremos, e a constituição (V) exige aprovação para dependência nova. O núcleo cabe em
poucos arquivos e é todo coberto por teste.

**Alternativas**: `spatie/laravel-multitenancy` em modo banco único (aceitável se a equipe
preferir; troca-se sem mudar o modelo de dados). Banco por tenant: rejeitado (custo de
migration por tenant em hospedagem compartilhada, backup e conexão).

## D2. Onde fica o `tenant_id`

**Decisão**: `tenant_id` **direto** em toda tabela de negócio (também nas filhas de
`edicoes`), indexado e primeiro nas chaves únicas compostas. A cadeia
`registro → edição → evento → tenant` continua existindo e um teste verifica que o
`tenant_id` do filho é o da edição.

**Razão**: o escopo global sem `JOIN` é barato e à prova de esquecimento; `DB::table()`
(24 usos) e `insertOrIgnore` (`Certificado::prepara`) não passam por Eloquent e precisam da
coluna para filtrar. A constituição (VIII) pede caminho único até o dono; a cadeia
continua sendo esse caminho, e a coluna é o atalho verificado.

**Alternativa**: só `edicao_id` e escopo por `whereHas`. Rejeitada: tabelas sem edição
(`pessoas`, `waitlist_entries`, `users`, `auditorias`, `emails_enviados`) não teriam dono.

## D3. Escopo automático e o que fica fora dele

**Decisão**: trait `PertenceAoTenant` registra `TenantScope` (`where tenant_id = atual`) e
define `tenant_id` no `creating`. Sem tenant ativo, a consulta **lança exceção** (nunca
devolve tudo). Escapes explícitos e raros: `Model::semTenant(fn)` para rotinas da
plataforma e para a busca pública de certificado por código (D9).

**Reescrever**: os 24 `DB::table()` viram Eloquent (7 de `emails_enviados`, 8 de
`avisos_certificado`, e os demais) ou passam o tenant na consulta; `Certificado::prepara`
inclui `tenant_id` no `insertOrIgnore`. `BackupBanco`/`RestauraBackup` ficam globais
(plataforma) e usam `semTenant`.

**Teste que impede regressão**: percorre `Schema` e falha se uma tabela com `tenant_id` tiver
modelo sem a trait, e se um modelo com a trait for consultado sem tenant.

## D4. Resolução do tenant

**Decisão** (2026-12-11: um login pertence a um único tenant; o tenant se identifica pelo
subdomínio; domínio próprio depois). A tabela `dominios` mapeia **host → tenant** e já aceita
domínio próprio no futuro. Ordem de precedência:

1. **Host da requisição** registrado em `dominios` (API ou painel). O host legado
   `api.osertaotech.com.br` resolve o tenant 1 e mantém site, painel e app atuais sem
   alteração (é o que torna a migração invisível).
2. **Host da `Origin`** (a SPA e os formulários chamam a API a partir de
   `{slug}.<base>`): a API valida a origem contra `dominios` e deriva o tenant dela. Sem
   cabeçalho a ser forjado: quem chama de outro site é barrado pelo CORS e pela checagem.
3. **Cabeçalho `X-Tenant: <slug>`**, só para clientes que não têm origem de navegador (o app
   do participante, que o recebe do `tenant.json`).
4. **Prefixo de rota** `/api/p/{tenant:slug}/…` nos formulários públicos embutíveis, para
   quem não controla origem nem cabeçalho (formulário HTML no site do produtor).

**Autoridade do tenant do usuário**: numa rota autenticada, o tenant da requisição MUST ser
o `tenant_id` do usuário; qualquer divergência é 401 (sessão não vale em outro tenant). Não
existe seletor nem troca de tenant. O **superadmin** (`tenant_id` nulo) entra pelo endereço
da plataforma (`TENANCY_HOST_PLATAFORMA`) e só atua num tenant com `X-Tenant` explícito,
sempre auditado (D6).

Sem nenhum dos meios: **recusa** (404 público, 400 painel). Nunca "primeiro tenant". Tenant
`suspenso`/`encerrado`: 423.

**Criar tenant** registra `{slug}.<base>` (painel e API) em `dominios`. Domínio próprio =
nova linha em `dominios` + TLS (fase posterior, sem mudança de modelo).

**Alternativas**: tenant escolhido após o login (seletor), rejeitada pela decisão de uma
conta por tenant; só cabeçalho (inviável para `<form>` HTML e QR Code).

## D5. Sessão, cookie e CORS

**Fatos**: hoje `SESSION_DOMAIN=.osertaotech.com.br`, `SANCTUM_STATEFUL_DOMAINS` e
`CORS_ALLOWED_ORIGINS` são `.env` fixos (`config/session.php:161`, `config/cors.php`).

**Decisão**: a origem de cada tenant fica em `dominios` (tipos `painel` e `site`). Um
middleware, antes da sessão, (a) confere a `Origin` contra a lista (cache curto) e libera
CORS só para ela, (b) inclui o host da origem nos domínios stateful do Sanctum e (c) define o
**nome do cookie por tenant** (`st_{slug}_sessao`) e o domínio do cookie como o domínio
registrável da base. Assim, dois tenants no mesmo navegador não sobrescrevem a sessão um do
outro, e a regra de D4 (o `tenant_id` do usuário deve ser o da requisição) é a barreira
principal: cookie de um tenant apresentado a outro é 401. Sertão Tech mantém o cookie e o
domínio atuais (`.osertaotech.com.br`). **Risco**: ordem do middleware e nome de cookie por
host; mitigação: teste de feature simulando duas origens, rodado antes da fase 4 em produção.

## D6. Usuários, perfis e superadmin

**Decisão** (um login, um tenant):

- `users` ganha `tenant_id` (nulo só para superadmin). O e-mail único global
  (`create_users_table:18`) vira único **por tenant** `(tenant_id, email)`; como o MySQL
  aceita vários `NULL` em índice único, a unicidade do e-mail do superadmin é validada na
  aplicação e coberta por teste. O mesmo e-mail em dois tenants são duas contas e duas
  senhas, sem vínculo.
- `User` usa a trait `PertenceAoTenant` (escopo pelo tenant da requisição). No endereço da
  plataforma o escopo é `tenant_id IS NULL` (só superadmins). `Auth::attempt` passa a
  autenticar **dentro do tenant do endereço**; mensagem única de credencial inválida
  (`SessaoController`), sem revelar se o e-mail existe em outro tenant.
- **Sem** `tenant_user`, **sem** seletor e **sem** troca de tenant. Convite (`convites`)
  cria o usuário no tenant do convidante.
- `perfis` ganha `tenant_id` e `eh_admin`. O `Perfil::ADMIN = 'admin'` por **nome**
  (`User::carregaAcesso`, `Gate::before`) é substituído por `eh_admin` dentro do tenant.
  `perfis.nome` único vira `(tenant_id, nome)`. `perfil_user` não muda de forma.
- `users.superadmin` (booleano; implica `tenant_id` nulo). Rotas `/api/plataforma/*` com Gate
  `plataforma`, aceitas só no host da plataforma. O superadmin só age num tenant com
  `X-Tenant` explícito e cada requisição dele nesse modo grava `Auditoria` com
  `via_plataforma = true` (RF-018). Não há "entrar como usuário do tenant".
- `permissoes` e `config/permissoes.php` continuam catálogo global. As três permissões
  `inscricoes.tipo.{participante,palestrante,patrocinador}` deixam de existir: os tipos de
  inscrição passam a ser configuráveis (D7), então vira vínculo `perfil_tipos_inscricao
  (perfil_id, tipo)`. `User::tiposVisiveis()` lê esse vínculo.
- Perfis padrão (`comercial`, `curadoria`, `financeiro`) saem do seeder global e viram
  **modelo aplicado na criação do tenant** (`ModeloDeTenant`).
- Permissão nova da plataforma: o seeder só a concede ao perfil `eh_admin` de cada tenant
  (RF-020).
- Remover `users.papel` (legado). Recuperação de senha entra (RF-016A): tabela
  `redefinicoes_senha` por `(tenant_id, e-mail)`, link no subdomínio do tenant, token de uso
  único com hash e expiração de 60 min, resposta genérica e limite de tentativas. Na migração
  as sessões são encerradas de propósito (2 usuários; decidido em 2026-12-11).

## D7. Catálogos como dado

**Fatos**: as constantes `Receita::ETAPAS`, `Palestrante::{ETAPAS,SAIDAS,CONFIRMADAS,
TRILHAS,FORMATOS,GENEROS,ORIGENS}`, `Despesa::CATEGORIAS`, `Ideia::*`,
`Certificado::TIPOS`, `WaitlistEntry::TIPOS` e `painel/src/{orcamento,palestrantes,ideias}.js`
duplicam a mesma lista em PHP e JS. Os registros guardam a **chave** como texto
(`status='prospeccao'`), não um id.

**Decisão**: uma tabela única `catalogo_itens (tenant_id, edicao_id?, catalogo, chave,
rotulo, ordem, ativo, meta json)`. Os `catalogo` iniciais: `etapa_patrocinio`,
`etapa_palestrante`, `trilha`, `formato`, `categoria_despesa`, `tipo_certificado`,
`tipo_inscricao`, `cota` (com `edicao_id` e preço em `meta`). `meta` carrega a semântica
hoje implícita: `contratada`, `saida`, `confirmada`, `encerrada`.

**Compatibilidade**: o modelo padrão usa **exatamente as chaves atuais**; nenhum registro
existente muda. Validação passa de `Rule::in(CONSTANTE)` para `Rule::in(catalogo)`. O JS
recebe os catálogos por `GET /api/painel/catalogos` e some com as listas duplicadas.

**Fora desta tabela** (YAGNI): `gêneros` e `UFs` (domínio fixo), `Ideia::STATUS` e demais
enums de fluxo interno sem demanda de cliente. Entram quando o primeiro tenant pedir.

**Alternativa**: uma tabela por catálogo. Rejeitada: 8 tabelas e 8 telas quase iguais.

## D8. Formulário de captura e consentimento

**Decisão**: `formularios_captura (tenant_id, edicao_id?, tipo, campos json, ativo)` guarda
campos e opções (hoje em `WaitlistController::regras()` e `site/src/data/listas.ts`).
`textos_legais (tenant_id, tipo, versao, conteudo, finalidade, publicado_em)` é imutável
depois de publicado. `waitlist_entries` ganha `tenant_id`, `edicao_id` e
`texto_legal_id` (o aceite aponta para a versão exata). `WaitlistEntry::LGPD_VERSAO`
(`'lgpd-2027-v1'`) vira o primeiro registro do tenant 1. O `site/` do Sertão passa a
buscar os campos na API (ou continua com `listas.ts` até a fase 5, ver plano).

O CRM (`fonte_captura`) reaproveita `formularios_captura`; esta feature não implementa
UTM nem funil de lead.

## D9. Certificados

**Fatos**: `config/certificados.php` (2025 e 2026 em código, com nomes de pessoas), um
Blade por ano, logos em `resources/certificados/`, emissor por `.env`, prefixo `ST`.

**Decisão**:

- `certificado_modelos (tenant_id, edicao_id, dados json, ...)`: edição por extenso,
  data, local, responsável, entidade (razão social e CNPJ), parceiros, carga do evento
  e da organização, atividades, cor de destaque. Um único Blade `certificados.padrao`
  parametrizado; logos e assinatura em `t/{id}/…` no armazenamento.
- Certificado **já emitido não é renderizado de novo**: tem `pdf_caminho` e `pdf_sha256`.
  Por isso 2025 e 2026 só precisam virar dado do tenant 1 e o PDF existente continua valendo.
- Prefixo do código: `tenants.prefixo_certificado` (tenant 1 = `ST`); o formato antigo
  segue válido. A validação pública `GET certificados/{codigo}` busca o código **sem escopo
  de tenant** (`semTenant`, único escape público) e, ao achar, fixa o tenant do
  certificado para montar marca e resposta. O código tem 60 bits; o limite de requisições
  já existente continua.
- `emissor.*` e `url_*` saem do `.env` para `tenants` e `dominios`.
- `Certificado::TIPO_DO_CUPOM` e `Participante::CUPONS_DA_EQUIPE` viram
  `cupom_papel (tenant_id, cupom, papel)`.

## D10. E-mail

**Decisão**: o layout Blade único recebe um objeto `Marca` (nome, logo, cores, rodapé,
contato). Assuntos e corpos viram `modelos_email (tenant_id, chave, assunto, corpo)` com
variáveis `{{evento}}`, `{{edicao}}`, `{{data}}`, `{{local}}`, `{{contato}}`; sem linha do
tenant, vale o modelo padrão da plataforma. Chaves: `inscricao_recebida`,
`nova_inscricao`, `certificado_disponivel`, `codigo_acesso`, `convite_usuario`.

- Remetente: `tenants.email_remetente_nome/endereco`; padrão = remetente da plataforma
  com o nome do tenant.
- `MAIL_ADMINS` global vira `tenants.emails_aviso`.
- Cota: `RateLimiter::for('smtp')` ganha chave por tenant (limite do tenant, padrão
  `MAIL_LIMITE_DIARIO`) **mais** um teto global do provedor. `ReservaListaDeEspera` e
  `RegistraEmailEnviado` passam a usar `emails_enviados.tenant_id`.

## D11. Fila, comandos e agendador

**Decisão**: contexto de tenant na fila **sem tocar em cada job**: `Queue::createPayloadUsing`
grava `tenant_id` no payload e `Queue::before` restaura o contexto (e `after` limpa).
Job sem `tenant_id` no payload: na fase de transição roda como tenant 1 e registra aviso;
depois falha (spec: casos limite). Comandos ganham `--tenant=slug` obrigatório
(`participantes:importar`, `pessoas:consolidar`, `painel:usuario`); `app:limpar-acessos` e
`backup:*` rodam para a plataforma. O `queue:work` do cron continua único (ver Riscos).

## D12. Arquivos e exportação (LGPD)

**Decisão**: arquivos novos em `t/{tenant_id}/{pasta}/…` (helper único usado por `TemFoto`,
`TemAnexo`, `EmiteCertificado`, exportação). Os existentes **não são movidos**: o banco
guarda o caminho completo, e caminho sem o prefixo `t/` é do tenant 1 por convenção. Exclusão
LGPD e encerramento removem pelos caminhos do banco e pelo prefixo.

**Exportação do tenant** (o produtor, como controlador, deve conseguir levar seus dados):
job que gera um ZIP em `t/{id}/exportacoes/` com um **CSV e um JSON por tabela** do tenant
(só as colunas de negócio, sem `tenant_id` de outro, sem segredos como hash de senha e de
token), um `manifesto.json` (tabelas, contagem, data, versão do esquema, SHA-256 de cada
arquivo) e a lista dos arquivos guardados (fotos, anexos, PDFs de certificado) com URL
temporária. Entrega por URL temporária (`temporaryUrl`, R2/S3), com expiração curta e
`Auditoria`.

**Exportação de titular** (portabilidade e acesso, LGPD art. 18): o `LgpdController` hoje
consulta e anonimiza, mas não exporta. Acrescentar `GET /painel/lgpd/exportar?email=` que
devolve JSON estruturado com tudo do tenant sobre aquele e-mail (pessoa, inscrições,
participações, palestrante, certificados, e-mails enviados), com `Auditoria` (`lgpd.exportacao`).

Restauração individual de tenant está fora (spec).

## D13. Edição

**Decisão**: `edicoes` ganha `tenant_id`, `evento_id`, `slug` (único por evento), nome,
número, `inicio`, `fim`, `local`, `cidade`, `uf`, `fuso`, `capacidade`, `situacao`. `ano`
deixa de ser único (vira dado). Rotas `{edicao:ano}` (35 de 98) passam a `{edicao:slug}`
com binding **pelo escopo de tenant**; para o tenant 1 o `slug` é o próprio ano (`"2027"`),
então os links e o `?edicao=2027` do painel continuam iguais. "Atual" = em andamento, senão
próxima por data, por evento (`Edicao::atual()`); `ehAtual()`/`anterior()` passam a usar
datas e o evento. `FUSO` fixo é substituído por `edicao.fuso` (ou `tenant.fuso`).

## D14. Painel (SPA)

**Decisão**: o painel busca a marca em tempo de execução, **antes do login** (a tela de login
precisa da marca do tenant do subdomínio) por `GET /api/tenant-por-host`, e a confirma em
`GET /api/painel/me`. Não há seletor de tenant. `Marca.vue` usa `marca.logo_url`/`nome`;
`index.html` título vem por script do nome do tenant. Variáveis CSS de cor sobrescrevem
os tokens do design system. O `import` de `../../site/public/ds/styles.css` permanece como
tema-base da plataforma nesta feature (cópia para dentro do painel é tarefa de baixo
risco, P3). Menu e rotas ganham `modulo` por tenant (`tenants.modulos`), todos ligados por
padrão (sem plano comercial). Preço de cota sai de `painel/src/orcamento.js` para o
catálogo `cota`.

## D15. Migração do Sertão Tech sem parada

**Decisão**: expandir → preencher → ligar o escopo → contrair, em implantações separadas
(cada uma reversível até a contração):

1. **Expandir**: criar tabelas novas e `tenant_id` **nulável** nas existentes (inclusive
   `users`). Código antigo ignora as colunas novas. Nada muda para o usuário.
2. **Preencher** (com o escopo global ainda **desligado** por `TENANCY_ESCOPO=false`, senão
   as linhas sem dono sumiriam das consultas): comando idempotente `tenancy:migrar-sertaotech`
   cria tenant 1, evento "Sertão Tech", edições (a partir das 3 existentes), `dominios`
   legados, perfis, catálogos, textos e modelos a partir das constantes e configurações
   atuais, e faz o *backfill* de `tenant_id` em lotes (`UPDATE … WHERE tenant_id IS NULL
   LIMIT n`). **Todos os usuários atuais ficam no tenant 1**; o superadmin é criado à parte,
   por comando. Código novo já grava `tenant_id`; no modo `TENANCY_MODO=transicao`, host legado
   = tenant 1.
3. **Verificar**: relatório de contagens por tabela, linhas sem dono (deve ser 0), e
   amostra de certificados (código, `sha256`).
4. **Ligar o escopo** (`TENANCY_ESCOPO=true`, depois de repetir o backfill e verificar zero
   linhas sem dono) e **contrair**: `tenant_id` `NOT NULL` (exceto `users` e `auditorias`,
   onde nulo é a plataforma), trocar índices únicos por compostos, remover `users.papel` e o
   modo transição. **Ponto sem volta fácil**: só depois do backup do dia e do ensaio em
   cópia da produção.

**Retorno**: passos 1 e 2 são aditivos (basta voltar o código; as colunas ficam). O passo 4
tem *down* e backup recente (o `BackupBanco` diário já existe e é testado).

MySQL de produção: `ALTER` em tabela pequena (centenas a poucos milhares de linhas) é
rápido; confirmar contagens antes. Evitar `timestamp` após `timestamp` (constituição VI).

## D16. Testes

- **Isolamento por rota**: um teste percorre `Route::getRoutes()` do painel e públicas,
  chamando-as como usuário do tenant B com ids do tenant A, e exige 404/vazio.
- **Arquitetura**: toda tabela com `tenant_id` tem modelo com a trait; nenhum
  `DB::table('<tabela com tenant>')` no `app/` fora da lista de exceções.
- **CS-007**: varredura por "Sertão", "osertaotech", "Parnaíba", "UFDPar", "PHP PI" em
  `app/`, `resources/views`, `config`, `routes`, `painel/src`, exceto `tenants/` do app
  Flutter e `site/`. Falha se achar.
- Fábricas passam a criar tenant/evento/edição próprios; remover a dependência de "edição
  2026 da migration" (`ParticipanteFactory`, `CertificadoFactory`,
  `FeedbackPatrocinadorFactory`).
- Cada endpoint novo: teste por papel (constituição II) e edição encerrada (III).

## D17. App do participante (Flutter)

**Decisão**: `tenant.json` ganha `servidor.tenant` (slug), pois o app não tem origem de navegador. `ClienteApi` envia `X-Tenant` em
todas as chamadas `/api/app/*`. A API grava `tenant_id` em `codigos_acesso` e
`sessoes_participante`, e `AutenticaParticipante` recusa token de outro tenant. Os limites
`app-acesso` e `app-verificar` incluem o tenant na chave. O pacote do Sertão Tech não muda
de comportamento (host legado resolve o tenant 1 mesmo sem o cabeçalho, até a próxima
versão da loja).

## D18. Emenda da constituição (pré-requisito)

O Contexto e o Princípio VIII (v1.0.0) **proíbem** implementar multi-tenancy. Emendar
(MAJOR, 2.0.0) antes de qualquer tarefa de implementação:

- **Contexto**: o Sertão Tech é o tenant 1 de uma plataforma multi-tenant em implantação.
- **VIII (novo)**: "Isolamento entre Tenants". Tabela de negócio nova MUST ter `tenant_id` e usar
  a trait de escopo; nada de "Sertão Tech" fora dos dados do tenant 1; unicidade por
  tenant; arquivo sob `t/{tenant}/`; job e comando com tenant; nenhum `DB::table()` sobre
  tabela com tenant; teste de isolamento atualizado a cada rota nova.
- **III**: remover a "dívida conhecida" (paga por esta feature) e registrar a edição por
  `slug`.
- Conferir `.specify/templates/{plan,tasks,spec}-template.md` (gate VIII e tarefa de
  isolamento) como manda a governança.

## Riscos

| Risco | Mitigação |
|---|---|
| Consulta esquecida vaza dado entre tenants | Escopo global que lança sem tenant; teste de arquitetura; teste de isolamento por rota |
| Cookie/CORS por host dão 401 ou aceitam origem indevida | D5; teste das duas origens antes da fase 3 em produção |
| Backfill em produção | Ensaio em cópia, expandir→preencher→contrair, backup diário, retorno por fase |
| Um `queue:work` único no cron | Aceitável com poucos tenants; limite de e-mail por tenant evita fome; worker dedicado vira item de operação se o volume pedir |
| `meta`/catálogo genérico vira "tabela de tudo" | Só catálogos listados em D7; enums de fluxo interno ficam em código |
| Escopo grande | Fases entregáveis (ver plano); P1 (isolar, migrar, criar tenant) valem sozinhas |
| Site do Sertão com `listas.ts` duplicado | Convive até a fase 5; contrato de campos vem da API depois |
