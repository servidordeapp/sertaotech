<!--
Sync Impact Report
- Versão: (modelo sem versão) → 1.0.0
- Princípios: todos novos (I a VIII), adotados na ratificação.
- Seções adicionadas: Contexto e Direção de Produto; Fluxo de Trabalho; Governança.
- Seções removidas: nenhuma.
- Templates:
  - ✅ .specify/templates/plan-template.md (Constitution Check com os 8 gates)
  - ✅ .specify/templates/tasks-template.md (testes obrigatórios, tarefa de LGPD e aviso de migration)
  - ✅ .specify/templates/spec-template.md (nota de multi-tenant para dado pessoal compartilhado)
  - ✅ .specify/templates/checklist-template.md (sem referência a princípios; nada a mudar)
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

Hoje o único tenant é o próprio Sertão Tech, mas a plataforma vai virar um SaaS multi-tenant,
em que outros produtores criam e gerem seus eventos. A migração será um trabalho próprio, no
momento certo. Até lá NÃO se implementa multi-tenancy (sem coluna `tenant_id`, sem escopo
global, sem cadastro de produtores), mas também NÃO se escreve código que a torne mais cara
(Princípio VIII).

## Core Principles

### I. Dado Pessoal e LGPD
Todo dado pessoal MUST ter finalidade, consentimento registrado com versão do texto e data
(como em `waitlist_entries`) e caminho de consulta, anonimização e exclusão no painel
(`LgpdController`). Nova tabela com dado pessoal MUST entrar nesse fluxo e nos testes dele.
Fotos e arquivos pessoais MUST sair do bucket na exclusão. Nenhum dado pessoal vai a logs ou a
serviços externos além dos já previstos.

### II. Permissão por Papel, sem Vazamento
Os papéis (`admin`, `comercial`, `curadoria`, `financeiro`) são aplicados por Gate na api; a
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
- Dívida conhecida: código legado que assume ano único (`edicoes.ano` único, rota
  `{edicao:ano}`, configuração de certificados por ano). A primeira especificação que depender
  disso MUST incluir a migração.

### IV. Qualidade Verificável
Pint, PHPStan nível 10 e a suíte Pest MUST passar antes de qualquer commit; o hook do husky
espelha o CI e roda dentro do container `api`. Funcionalidade nova MUST ter testes de feature:
caminho feliz, validação, permissão e edição fechada. Teste MUST NOT depender de extensão
ausente na imagem Docker ou no CI (já houve o caso do GD). Verificar por tinker o que o teste
cobre está proibido.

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

### VIII. Preparado para Multi-Tenant, sem Construí-lo
Todo dado de negócio chega ao dono por um caminho único (evento → edição → registro), de modo
que a coluna de tenant possa ser acrescentada na raiz depois. Código novo MUST NOT:

- embutir "Sertão Tech" na lógica (nome, domínio, textos legais, cotas e trilhas vão para
  configuração ou dados);
- criar unicidade global onde no SaaS seria por tenant (e-mail, nome de organização, slug);
- consultar do painel uma tabela de negócio sem passar pelo escopo da edição;
- guardar arquivos fora de uma pasta com prefixo derivável do dono.

Papéis, LGPD (quem é controlador dos dados de cada tenant) e permissões MUST ser escritos de
forma que passem a valer por tenant sem reescrita. Especificação que toque em dado pessoal
compartilhado entre eventos MUST dizer o que muda quando houver tenants.

## Fluxo de Trabalho

- Cada funcionalidade nova passa por especificação → plano → tarefas (spec-kit) antes de código.
  Os documentos anteriores ao spec-kit (`docs/ROADMAP-PLATAFORMA.md`,
  `docs/ESPECIFICACAO-CADASTRO-UNICO.md`) são insumo para as primeiras especificações e não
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
  na tabela de complexidade do plano. Revisões de código verificam os princípios I a VIII.

**Version**: 1.0.0 | **Ratified**: 2026-11-26 | **Last Amended**: 2026-11-26
