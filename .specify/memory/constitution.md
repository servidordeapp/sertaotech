<!--
Sync Impact Report
- Versão: 1.0.0 → 2.0.0 (MAJOR: o Princípio VIII foi redefinido; a proibição de implementar
  multi-tenancy deixou de existir)
- Motivo: o responsável decidiu que o momento de implementar multi-tenancy é agora
  (2026-12-11). A plataforma passa a ser multi-tenant de fato e deve garantir o isolamento e a
  segurança dos dados de cada cliente.
- Princípios alterados: VIII "Preparado para Multi-Tenant, sem Construí-lo" → "Isolamento
  entre Tenants" (regra de proteção, não mais de preparação). III perde a "dívida conhecida"
  do ano único (paga pela especificação 003). I e II ganham a frase do tenant.
- Seções alteradas: Contexto e Direção de Produto; Fluxo de Trabalho (insumos).
- Templates:
  - ✅ .specify/templates/plan-template.md (gate VIII reescrito)
  - ✅ .specify/templates/spec-template.md (nota de multi-tenant reescrita)
  - ✅ .specify/templates/tasks-template.md (tarefa de isolamento)
  - ✅ .specify/templates/checklist-template.md (nada a mudar)
- TODOs adiados: nenhum.
-->
# Sertão Tech Constitution

## Contexto e Direção de Produto

Monorepo de uma plataforma de gestão de stakeholders e ticketeria para eventos recorrentes
(Sertão Tech):

- `api/`: Laravel 13, PHP 8.5, Pest, Pint, PHPStan/Larastan nível 10, Sanctum em modo SPA
  (cookie de sessão, sem token no JavaScript).
- `painel/`: SPA interna em Vue 3 + PrimeVue + Vite, com o visual do design system em
  `docs/design`.
- `site/`: site público em Astro, saída estática (Vercel).
- `docs/`: documentação de negócio e engenharia. Roadmap em `docs/ROADMAP-PLATAFORMA.md`.

Venda de ingresso e checkout de pagamento estão fora do escopo por enquanto, mas o modelo
NÃO PODE impedi-los: serão implementados no momento certo.

A plataforma é **multi-tenant**: cada produtor de eventos é um tenant, com os próprios
dados, usuários, marca e configuração. O Sertão Tech é o tenant 1, um cliente como os demais,
sem tratamento especial no código. A implantação segue `specs/003-multitenancy-plataforma`.
O dado de um tenant NUNCA pode ser lido, alterado, exportado ou deduzido por outro tenant
(Princípio VIII).

## Core Principles

### I. Dado Pessoal e LGPD
Todo dado pessoal MUST ter finalidade, consentimento registrado com versão do texto e data
(como em `waitlist_entries`) e caminho de consulta, anonimização e exclusão no painel
(`LgpdController`). Nova tabela com dado pessoal MUST entrar nesse fluxo e nos testes dele.
Cada tenant é o controlador dos dados dos seus titulares e a plataforma é a operadora: consulta, anonimização e exclusão valem por tenant. Fotos e arquivos pessoais MUST sair do bucket na exclusão. Nenhum dado pessoal vai a logs ou a
serviços externos além dos já previstos.

### II. Permissão por Papel, sem Vazamento
Perfis e permissões são por tenant e aplicados por Gate na api; o administrador vale só dentro do seu tenant e o superadmin da plataforma é um papel separado, sempre auditado; a
interface só esconde, nunca protege. Uma funcionalidade que junta dados (por exemplo, uma ficha
consolidada) MUST NOT expor a um papel o que ele não vê hoje nos módulos de origem. Todo
endpoint novo MUST ter teste por papel.

### III. Eventos, Edições e Histórico
O evento é recorrente e pode ter mais de uma edição no mesmo ano; uma edição NÃO é identificada
pelo ano. Dado de evento pertence a uma edição. Código novo MUST NOT assumir "uma edição por
ano", ordenar edições só por ano nem chamar a edição de maior ano de "atual".

- "Edição atual" é a que está em andamento ou, se nenhuma, a próxima por data.
- Edição encerrada é somente leitura, exceto para `admin`.
- Toda mutação relevante MUST passar por `Auditoria::registra`.
- Dinheiro é inteiro em centavos.
- Registro que foi impresso ou enviado (certificado, e-mail) MUST guardar cópia congelada do que
  saiu.
- A edição é identificada por `slug` dentro do evento, nunca pelo ano.

### IV. Qualidade Verificável
Pint, PHPStan nível 10 e a suíte Pest MUST passar antes de qualquer commit; o hook do husky
espelha o CI e roda dentro do container `api`. Funcionalidade nova MUST ter testes de feature:
caminho feliz, validação, permissão e edição fechada. Teste MUST NOT depender de extensão
ausente na imagem Docker ou no CI (já houve o caso do GD). Verificar por tinker o que o teste
cobre está proibido.
Mudança no painel MUST ter teste Vitest (`npm test`) e, quando cruzar telas ou tenants, Playwright
(`npm run test:e2e`). Instalação das ferramentas: README, seção "Ferramentas de teste".

### V. Simplicidade (YAGNI)
Reutilizar o que existe antes de criar. Abstração, configuração ou dependência nova exige
necessidade comprovada e aprovação. Complexidade adicional MUST ser justificada na tabela de
complexidade do plano. A estrutura de pastas existente não muda sem aprovação.

### VI. Compatibilidade com a Produção
Migrations MUST rodar no MySQL de produção (hospedagem compartilhada, deploy por FTP + SSH) e
no banco de teste; evitar o que a produção recusa (por exemplo, `timestamp` obrigatório após
outro `timestamp`: usar `dateTime`). Toda mudança de schema MUST ser avisada na entrega ("rodar
a migration X"). Arquivos vão para o bucket via disco `s3`, nunca para o disco do servidor.

### VII. Interface em Português, Acessível e que não Esconde Erro
Textos, mensagens de validação (`lang/pt_BR`), documentação, comentários de negócio e mensagens
de commit MUST estar em português. Todo erro de validação MUST aparecer no campo e em aviso
(toast), nunca só na resposta HTTP. O painel MUST funcionar no celular (abas no rodapé) e no
desktop (barra lateral recolhível).

### VIII. Isolamento entre Tenants
A segurança dos dados de cada cliente é inegociável: vazamento entre tenants é incidente de
segurança, não bug comum. Por isso:

- Toda tabela de negócio MUST ter `tenant_id` e o modelo MUST usar o escopo global de tenant,
  que falha (nunca devolve "tudo") quando não há tenant ativo.
- Consulta sem escopo MUST NOT existir. `DB::table()`, SQL cru e `insert` em massa sobre
  tabela com tenant MUST informar o tenant. O único escape é `semTenant()`, usado só em
  rotinas da plataforma e na busca pública de certificado por código, cada uso justificado
  em comentário e coberto por teste.
- Acesso a registro de outro tenant por identificador MUST responder "não encontrado".
- Unicidade (e-mail, nome, slug, código) MUST ser por tenant, salvo identificadores
  aleatórios de alta entropia ou quando a especificação disser o contrário.
- Job, comando, cache, limite de requisições, e-mail enviado, log e arquivo MUST carregar o
  tenant. Arquivos ficam sob `t/{tenant_id}/`.
- Nome, domínio, contato, texto legal, cota, trilha ou etapa de um cliente MUST NOT ficar
  em código, modelo compartilhado ou configuração global: são dados do tenant.
- Toda rota nova MUST entrar no teste de isolamento com dois tenants, e toda tabela nova
  MUST passar no teste de arquitetura de tenant. Esses testes MUST passar antes do merge.
- Ação do superadmin dentro de um tenant MUST ser registrada na auditoria do tenant.
- Especificação que toque dado pessoal MUST dizer como o isolamento é garantido.

## Fluxo de Trabalho

- Cada funcionalidade nova passa por especificação → plano → tarefas (spec-kit) antes de código.
  Os documentos anteriores ao spec-kit (`docs/ROADMAP-PLATAFORMA.md`,
  `docs/ESPECIFICACAO-CADASTRO-UNICO.md`) são insumo para as especificações e não
  substituem os artefatos do spec-kit.
- Commits em Conventional Commits em português (`feat(palestrantes): ...`), com o trailer
  `Co-Authored-By`. Commit e push na `main` SÓ quando o responsável pedir naquele momento;
  aprovação anterior não vale para o próximo.
- Não criar arquivos de documentação que ninguém pediu.
- Ações irreversíveis (apagar dados, rodar comando em produção) exigem confirmação antes.

## Governance

Esta constituição prevalece sobre outras práticas.

- **Emenda**: registrar o motivo, subir a versão e conferir os templates em `.specify/templates/`.
- **Versionamento**: MAJOR para remover ou redefinir princípio; MINOR para adicionar princípio
  ou seção; PATCH para ajuste de texto.
- **Conformidade**: todo plano MUST passar pelo "Constitution Check"; desvio exige justificativa
  na tabela de complexidade do plano. Revisões de código verificam os princípios I a VIII, com atenção especial ao VIII: qualquer consulta sem escopo bloqueia o merge.

**Version**: 2.0.0 | **Ratified**: 2026-11-26 | **Last Amended**: 2026-12-11
