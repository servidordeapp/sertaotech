# Especificação da Funcionalidade: Multi-tenancy da plataforma

**Branch/Pasta**: `specs/003-multitenancy-plataforma`
**Criado em**: 2026-12-11
**Status**: Rascunho
**Insumo**: `docs/ANALISE-MULTITENANT.md` (inventário do que está fixo no código, perguntas abertas e plano em fases), `docs/ROADMAP-PLATAFORMA.md` e a seção "Multi-tenant" de `docs/ESPECIFICACAO-CADASTRO-UNICO.md`.
**Depende de**: `specs/001-cadastro-unico-pessoas` (pessoa e ponto único de escopo) e `specs/002-app-participante-mvp` (app por tenant).
**É pré-requisito de**: CRM/pipeline do participante (especificação própria, ainda não escrita).

## Cenários de Usuário e Testes *(obrigatório)*

### História 1 - Dois produtores usam a plataforma sem se ver (Prioridade: P1)

Dois produtores de evento (tenants) usam a mesma plataforma ao mesmo tempo. Cada um vê,
busca, exporta e altera só os dados do próprio tenant: pessoas, inscrições, participantes,
palestrantes, patrocínio, orçamento, certificados, e-mails enviados, auditoria e usuários.
Nenhuma tela, endpoint, exportação, tarefa agendada, comando ou job mistura dados.

**Por que esta prioridade**: é a razão de existir da funcionalidade. Sem isolamento
comprovado, não se pode ter um segundo cliente nem tratar dado pessoal como operadora.

**Teste independente**: criar dois tenants com dados parecidos (mesmo e-mail de pessoa, mesmo
ano de edição, mesmo nome de perfil) e percorrer todas as rotas do painel e as públicas com o
usuário e o contexto de cada um, conferindo que nada do outro aparece nem é alterado.

**Cenários de aceitação**:

1. **Dado** o mesmo e-mail inscrito na lista de espera dos tenants A e B, **Quando** o
   participante reenvia o formulário do tenant A, **Então** só o registro do tenant A é
   atualizado e o do tenant B permanece intacto.
2. **Dado** um usuário do tenant A, **Quando** tenta abrir pelo identificador um registro do
   tenant B (pessoa, palestrante, despesa, certificado), **Então** recebe "não encontrado",
   como se o registro não existisse.
3. **Dado** um pedido de exclusão de dados (LGPD) de um titular no tenant A, **Quando** o
   tenant A o executa, **Então** os dados do mesmo e-mail no tenant B permanecem e o
   tenant B continua podendo importar e usar aquele e-mail.
4. **Dado** um participante com certificado emitido pelos tenants A e B, **Quando** entra no
   app do tenant A, **Então** vê só os certificados do tenant A; o código de acesso e a
   sessão não valem no app do tenant B.
5. **Dado** uma tarefa em fila (e-mail, emissão de certificado, aviso) disparada pelo tenant
   A, **Quando** é executada, **Então** usa a marca, o remetente e o armazenamento do
   tenant A.
6. **Dado** um usuário logado no endereço do tenant A, **Quando** o mesmo navegador abre o
   endereço do tenant B, **Então** não há sessão ali e o painel pede login; credenciais do A
   não entram no B.
7. **Dado** o conjunto de testes, **Quando** um modelo de negócio é consultado sem
   contexto de tenant, **Então** o teste de isolamento falha, e não devolve registros.

---

### História 2 - O Sertão Tech passa a ser o tenant 1, sem perceber (Prioridade: P1)

Todo o dado atual (edições 2025 a 2027, pessoas, inscrições, participantes, certificados já
emitidos, orçamento, usuários) passa a pertencer ao tenant "Sertão Tech". Para quem usa o
painel, o site e o app, nada muda: mesmas telas, mesmos links, mesmos códigos de certificado,
mesma marca.

**Por que esta prioridade**: o Sertão Tech é cliente vivo, com evento em 2027 e certificados
públicos já emitidos. Uma migração que quebre links ou o painel custa mais que o ganho.

**Teste independente**: ensaiar a migração num dump da produção e comparar contagens por
tabela, os certificados públicos (código e PDF) e o login de cada perfil antes e depois.

**Cenários de aceitação**:

1. **Dado** a base de produção, **Quando** a migração termina, **Então** todo registro de
   negócio tem dono e as contagens por tabela são iguais às de antes.
2. **Dado** um certificado emitido antes da migração, **Quando** alguém valida o código no
   site ou abre o PDF, **Então** funciona igual, sem mudança de link nem de conteúdo.
3. **Dado** um usuário do painel do Sertão Tech, **Quando** entra depois da migração,
   **Então** mantém os mesmos perfis e permissões, não escolhe tenant e entra com a mesma
   senha (as sessões abertas são encerradas de propósito na migração).
4. **Dado** que a migração roda com o sistema no ar, **Quando** chegam inscrições durante a
   janela, **Então** nenhuma se perde nem fica sem dono.
5. **Dado** uma falha no meio da migração, **Quando** o responsável decide voltar, **Então**
   existe caminho documentado de retorno ao estado anterior.

---

### História 3 - A plataforma cria um produtor novo sem deploy (Prioridade: P1)

A equipe da plataforma (superadmin) cadastra um novo produtor informando nome, responsável,
dados legais, o subdomínio (`{slug}` na base da plataforma) e o primeiro administrador. O
tenant nasce com perfis, catálogos e textos padrão e pode ser usado no mesmo dia, sem alteração de código nem de configuração do
servidor.

**Por que esta prioridade**: hoje criar uma edição exige migration. Se criar um cliente
também exigir, a plataforma não escala como produto.

**Teste independente**: com uma conta de superadmin, criar um tenant, entrar como o
administrador dele, e cadastrar um evento, uma edição e uma pessoa, sem tocar no servidor.

**Cenários de aceitação**:

1. **Dado** um superadmin, **Quando** cria um tenant, **Então** o endereço `{slug}.<base>` é
   registrado automaticamente e o primeiro administrador recebe convite por e-mail, com a
   marca do tenant e o link no subdomínio dele, para definir a senha.
2. **Dado** um tenant recém-criado, **Quando** o administrador abre o painel, **Então**
   encontra perfis padrão, catálogos padrão e textos legais de modelo para revisar, e nenhum
   dado de outro tenant.
3. **Dado** um tenant suspenso, **Quando** um de seus usuários ou formulários públicos
   tenta usar a plataforma, **Então** o acesso é recusado com mensagem clara e os dados
   ficam preservados.
4. **Dado** uma ação do superadmin dentro de um tenant, **Quando** ela acontece, **Então**
   fica na auditoria do tenant, identificada como ação da plataforma.

---

### História 4 - O produtor gerencia seus eventos e edições (Prioridade: P2)

O administrador do tenant cria e edita **eventos** (a marca recorrente) e **edições** (cada
ocorrência), informando nome, número, datas, local, cidade, UF, fuso horário, capacidade e
situação. O produtor pode ter mais de um evento (marcas diferentes) e realizá-los no mesmo
ano, e cada evento pode ter mais de uma edição no ano; a edição não é identificada só pelo
ano. A edição "atual" é a em andamento ou, na falta, a próxima por data, **por evento**.

**Por que esta prioridade**: sem isso o tenant novo não consegue operar sozinho, e a
dívida registrada na constituição (Princípio III) precisa ser paga por esta especificação.

**Teste independente**: criar duas edições do mesmo evento no mesmo ano e uma edição de um
segundo evento do mesmo produtor, também no mesmo ano; alternar entre elas no painel e
conferir que dashboards, listas e links respeitam cada uma.

**Cenários de aceitação**:

1. **Dado** um administrador, **Quando** cria uma edição com datas, local e fuso, **Então**
   ela aparece no seletor de edição do painel e nas telas que dependem dela.
2. **Dado** duas edições no mesmo ano, **Quando** o usuário escolhe uma, **Então** todas as
   telas mostram só os dados dela e os endereços internos identificam a edição sem
   ambiguidade.
3. **Dado** uma edição encerrada, **Quando** um usuário que não é administrador tenta
   alterá-la, **Então** é recusado; o administrador ainda pode lançar histórico.
4. **Dado** edições de tenants diferentes com o mesmo ano, **Quando** os dois usam o painel,
   **Então** cada um enxerga só as suas, e a "atual" de um não afeta o outro.
5. **Dado** a edição, **Quando** o horário de "hoje" ou "vencido" é calculado, **Então**
   usa o fuso da edição, e não um fuso fixo no sistema.
6. **Dado** um produtor com dois eventos que acontecem no mesmo ano, **Quando** o usuário
   troca de evento, **Então** o seletor mostra as edições daquele evento, a "atual" é a dele
   (a de um evento não muda a do outro) e os dados de um não aparecem no outro.

---

### História 5 - Equipe do produtor com acesso próprio (Prioridade: P2)

Cada usuário do painel pertence a **um único tenant**, e o tenant é identificado pelo
subdomínio em que o usuário entra (`{slug}.<base>`). O mesmo e-mail em dois tenants são duas
contas independentes, cada uma com a própria senha. Cada tenant define seus perfis (nomes e
permissões a partir do catálogo da plataforma) e convida sua equipe por e-mail. O perfil
administrador é uma marca explícita, valendo só dentro do tenant. A equipe da plataforma
(superadmin) tem conta própria, fora dos tenants.

**Por que esta prioridade**: o painel hoje tem quatro perfis fixos com nomes do Sertão Tech.
Cada produtor tem uma equipe e uma divisão de trabalho diferentes. Conta única por tenant
também elimina a classe inteira de erro "usuário vê o tenant errado".

**Teste independente**: criar a mesma pessoa (mesmo e-mail) nos tenants A e B com perfis
diferentes e conferir que cada login só funciona no subdomínio do próprio tenant, com as
permissões daquele perfil.

**Cenários de aceitação**:

1. **Dado** o e-mail `ana@x.com` com conta nos tenants A e B, **Quando** ela entra em
   `a.<base>` com a senha do A, **Então** entra no A; **Quando** tenta a mesma senha em
   `b.<base>`, **Então** recebe a mensagem genérica de credenciais inválidas.
2. **Dado** o tenant A com um perfil "comercial" e o tenant B com outro "comercial" de
   permissões diferentes, **Quando** cada usuário age, **Então** vale o perfil do tenant dele.
3. **Dado** uma permissão nova da plataforma, **Quando** é lançada, **Então** não é
   concedida automaticamente a perfis existentes dos tenants, exceto ao administrador.
4. **Dado** um administrador de tenant, **Quando** tenta ver ou editar usuário de outro
   tenant, **Então** não encontra.
5. **Dado** um usuário do tenant A, **Quando** envia requisições ao endereço do tenant B
   com o cookie do A, **Então** é recusado (a sessão pertence ao tenant em que foi criada).
6. **Dado** um superadmin, **Quando** acessa o painel da plataforma, **Então** usa uma conta
   própria, sem tenant, e só entra num tenant de forma explícita e auditada.

---

### História 6 - Marca, e-mails, certificados e textos legais do produtor (Prioridade: P2)

Cada tenant tem sua identidade (nome, logo, cores, contato, redes), usada no painel, nos
e-mails, nos certificados e nas páginas públicas. Os e-mails e os certificados usam modelos
com variáveis (evento, edição, data, local, contato) preenchidas com os dados da edição. Os
textos de consentimento e de finalidade são versionados por tenant, e cada aceite registra
a versão exata aceita.

**Por que esta prioridade**: hoje "Sertão Tech", datas, local, WhatsApp, CNPJ e textos
legais estão escritos em e-mails, certificados e configuração. Sem isso o segundo cliente
enviaria e-mail com a marca do primeiro.

**Teste independente**: com dois tenants de marcas diferentes, disparar inscrição, aviso de
certificado e emissão de certificado em cada um e comparar assunto, cabeçalho, rodapé,
remetente, links e PDF.

**Cenários de aceitação**:

1. **Dado** o tenant B, **Quando** recebe uma inscrição, **Então** o participante recebe
   o e-mail com a marca, o remetente e os textos do tenant B, sem nenhuma menção ao tenant A.
2. **Dado** uma edição com modelo de certificado configurado, **Quando** o certificado é
   emitido, **Então** o PDF traz a marca, as assinaturas, os parceiros e a carga horária
   dessa edição, e o código segue o prefixo do tenant.
3. **Dado** um certificado já emitido, **Quando** o modelo ou a marca do tenant mudam,
   **Então** o certificado emitido continua igual (cópia congelada, Princípio III).
4. **Dado** uma mudança no texto de consentimento, **Quando** publicada, **Então** vira
   nova versão; aceites antigos continuam ligados à versão que o titular viu.
5. **Dado** um tenant sem modelo de certificado para uma edição, **Quando** tenta emitir,
   **Então** é avisado e a plataforma oferece o modelo padrão.

---

### História 7 - Catálogos e formulários configuráveis (Prioridade: P3)

O administrador ajusta, dentro do tenant, o que hoje é fixo no código: tipos de inscrição e
os campos e opções de cada formulário de captura, etapas dos funis de patrocínio e de
palestrantes, trilhas, formatos, categorias de despesa, tipos de certificado, cotas e preços
de patrocínio por edição, cupons de equipe e metas. Todo tenant novo começa de um **modelo
padrão** copiado, que ele pode editar sem afetar outros tenants.

**Por que esta prioridade**: libera o produtor da equipe técnica, mas o tenant já funciona
com o modelo padrão sem editar nada. Também é a base do motor de pipeline do CRM.

**Teste independente**: no tenant B renomear uma etapa do funil, trocar as trilhas e mudar
os preços de cota; conferir que o tenant A não muda e que as telas e validações do B usam os
novos valores.

**Cenários de aceitação**:

1. **Dado** um tenant novo, **Quando** abre o funil de patrocínio, **Então** vê as etapas do
   modelo padrão, que pode renomear, reordenar, acrescentar e marcar como "conta como
   contratada".
2. **Dado** um registro numa etapa removida, **Quando** o administrador tenta remover a
   etapa, **Então** é obrigado a escolher para onde mover os registros.
3. **Dado** um formulário de captura configurado, **Quando** alguém o envia, **Então** a
   validação usa os campos e opções do tenant, com o consentimento do tenant.
4. **Dado** uma cota com preço por edição, **Quando** o preço muda numa edição, **Então**
   as outras edições e os outros tenants não mudam.

---

### História 8 - Isolamento de armazenamento, e-mail, backup e domínio (Prioridade: P3)

Os recursos operacionais passam a ter dono: arquivos (fotos, anexos, certificados) ficam
em área própria de cada tenant; o envio de e-mail respeita cota e remetente por tenant, de
modo que um não esgote o envio do outro; cada tenant pode **exportar** todos os seus dados;
o acesso ao painel e às páginas públicas se resolve pelo endereço (subdomínio) do tenant.

**Por que esta prioridade**: reduz risco e custo operacional, mas pode andar depois de
isolamento, migração e criação de tenant.

**Teste independente**: com dois tenants, esgotar a cota de e-mail do A e conferir que o B
continua enviando; exportar os dados do B e conferir que não há linha do A.

**Cenários de aceitação**:

1. **Dado** um arquivo enviado pelo tenant A, **Quando** é guardado, **Então** fica numa área
   identificada por A, e a exclusão de dados do A remove só ela.
2. **Dado** a cota diária do tenant A esgotada, **Quando** o tenant B envia e-mail,
   **Então** o envio do B não é afetado.
3. **Dado** um administrador, **Quando** pede a exportação dos dados do tenant, **Então**
   recebe um pacote completo, em formato aberto e legível (CSV e JSON), só do próprio tenant,
   com registro na auditoria.
4. **Dado** um titular que pede os próprios dados (LGPD, art. 18), **Quando** o administrador
   consulta o e-mail dele no painel, **Então** exporta tudo o que o tenant guarda sobre aquela
   pessoa em formato estruturado, e só do tenant.
5. **Dado** um endereço de tenant (subdomínio), **Quando** o painel ou um formulário público
   é aberto, **Então** o tenant é identificado pelo endereço, e endereço desconhecido ou
   suspenso é recusado.
6. **Dado** a falha de um tenant (e-mail rejeitado, arquivo ausente), **Quando** ela é
   registrada, **Então** o erro e os logs indicam de qual tenant veio, sem dado pessoal.

---

### Casos Limite

- Mesmo e-mail como pessoa, inscrito, usuário do painel e participante de certificado em
  dois tenants: são cadastros independentes em cada um (pessoa é "global ao tenant").
- Mesmo e-mail com conta em dois tenants: duas contas, duas senhas, sem vínculo entre elas;
  e-mail de convite e de recuperação sempre apontam para o subdomínio do tenant.
- Login em subdomínio desconhecido ou de tenant suspenso: recusado, sem revelar se o e-mail
  existe em outro tenant.
- Perfil administrador único de um tenant não pode ser removido nem rebaixado.
- Tenant suspenso: jobs já enfileirados são descartados ou adiados sem enviar e-mail.
- Tenant com edição sem fuso, local ou modelo: a plataforma usa padrão e avisa o que falta.
- Job enfileirado antes da migração, sem contexto de tenant: é concluído como tenant 1, ou
  falha de forma visível, nunca executa sem dono.
- Código de certificado de edição antiga (prefixo e formato atuais) continua válido ao lado
  dos novos formatos.
- Endpoint público chamado sem identificar o tenant: recusado, não "primeiro tenant".
- Exclusão LGPD pedida por e-mail que existe em dois tenants: cada tenant (controlador)
  decide o seu; a plataforma não apaga o do outro.
- Reimportação de planilha no tenant B de um e-mail anonimizado no tenant A: permitida.
- Tenant excluído ou encerrado: dados ficam retidos pelo prazo contratual e depois são
  apagados, inclusive arquivos e backups, com registro.

## Requisitos *(obrigatório)*

### Requisitos Funcionais

**Estrutura e isolamento**

- **RF-001**: O sistema MUST ter as entidades tenant, evento e edição, com a edição
  pertencendo a um evento e o evento a um tenant.
- **RF-002**: Todo dado de negócio MUST pertencer a exatamente um tenant, direta ou pela
  edição, e nenhum registro MUST existir sem dono.
- **RF-003**: Toda consulta e gravação de dado de negócio MUST ser restrita ao tenant ativo
  de forma automática, sem depender de cada consulta lembrar do filtro.
- **RF-004**: Acesso por identificador a registro de outro tenant MUST responder como não
  encontrado.
- **RF-005**: O sistema MUST ter teste automatizado que falha quando um modelo de negócio é
  consultado sem tenant, e teste de isolamento com dois tenants cobrindo todas as rotas do
  painel e as públicas.
- **RF-006**: Unicidades hoje globais (inscrição por tipo e e-mail, nome de perfil, ano da
  edição) MUST passar a valer por tenant (ou por evento, no caso da edição).
- **RF-007**: Tarefas em fila, comandos e agendamentos MUST carregar e restaurar o tenant;
  nenhum executa sem tenant definido, exceto os explicitamente da plataforma.

**Resolução do tenant**

- **RF-008**: O painel MUST identificar o tenant pelo subdomínio (ou domínio registrado) da
  requisição; a conta do usuário pertence a um único tenant e a sessão MUST ser recusada em
  qualquer endereço de outro tenant.
- **RF-009**: Endpoints públicos (captura de inscrição, feedback, validação e página de
  certificado, cronograma de parceiros) MUST identificar o tenant pelo endereço ou por
  chave pública, e recusar chamadas sem tenant válido.
- **RF-010**: As chamadas do app do participante MUST declarar o tenant; código de acesso,
  sessão, limites de tentativa e listagem de certificados MUST ser por tenant.
- **RF-011**: O tenant suspenso ou desconhecido MUST ser recusado em todas as entradas.

**Edições**

- **RF-012**: O painel MUST permitir criar, editar e encerrar eventos e edições (nome,
  número, datas, local, cidade, UF, fuso, capacidade, situação), sem migration.
- **RF-013**: A edição MUST ser identificada sem ambiguidade por algo além do ano; podem
  existir várias no mesmo ano, do mesmo evento ou de eventos diferentes do mesmo produtor.
- **RF-014**: "Edição atual" MUST ser a em andamento ou, na falta, a próxima por data, por
  evento; edição encerrada MUST ser somente leitura, exceto para o administrador.
- **RF-015**: Cálculos de "hoje", "vencido" e "ontem" MUST usar o fuso da edição ou do
  tenant, e não um fuso fixo no código.

**Acesso**

- **RF-016**: Cada usuário MUST pertencer a exatamente um tenant; e-mail único **por tenant**
  (o mesmo e-mail em dois tenants são duas contas independentes); não há troca de tenant na
  sessão.
- **RF-016A**: O usuário MUST poder recuperar a senha: pede pelo e-mail no endereço do
  próprio tenant e recebe por e-mail, com a marca do tenant, um link no subdomínio dele; o
  link é de uso único, expira (60 minutos) e, ao redefinir, as sessões abertas da conta são
  encerradas. A resposta ao pedido MUST ser a mesma exista ou não a conta (sem revelar
  e-mail), e o pedido MUST ter limite de tentativas.
- **RF-017**: Cada tenant MUST ter seus perfis, montados a partir do catálogo de
  permissões da plataforma; o perfil administrador MUST ser marcado explicitamente e valer
  só no próprio tenant.
- **RF-018**: MUST existir o papel de superadmin da plataforma, com conta própria fora dos
  tenants (`tenant_id` nulo, aceito **só** para ele e **só** no endereço da plataforma) e
  entrada no próprio endereço da plataforma; ao agir dentro de um tenant, MUST
  fazê-lo de forma explícita, com ações registradas na auditoria do tenant afetado.
- **RF-019**: Convite de usuário MUST ser por e-mail com a marca do tenant, e o primeiro
  administrador do tenant MUST ser criado no cadastro do tenant.
- **RF-020**: Permissão nova da plataforma MUST NOT ser concedida automaticamente a perfis
  existentes, exceto ao administrador do tenant.

**Marca, textos e conteúdo**

- **RF-021**: O tenant MUST ter identidade configurável (nome, logo, cores, contato,
  redes, entidade legal) usada no painel, e-mails, certificados e páginas públicas.
- **RF-022**: E-mails da plataforma MUST usar modelos com variáveis, remetente e destinatários
  de aviso por tenant; nenhum nome, data, local, contato ou domínio de um cliente pode
  estar escrito em código ou modelo compartilhado.
- **RF-023**: Textos de consentimento e finalidade MUST ser versionados por tenant, e o aceite
  MUST guardar a versão; o tenant é o controlador dos dados e a plataforma a operadora.
- **RF-024**: Certificados MUST usar modelo e dados de emissão (responsável, entidade,
  parceiros, carga horária, atividades, prefixo do código) configuráveis por tenant e por
  edição, sem alteração de código; certificado emitido MUST permanecer imutável.
- **RF-025**: A validação pública de certificado MUST mostrar a marca do tenant dono e
  continuar válida para certificados emitidos antes desta funcionalidade.

**Catálogos e configuração**

- **RF-026**: Etapas de funil (patrocínio e palestrantes), trilhas, formatos, categorias de
  despesa, tipos de certificado, tipos de inscrição, campos e opções dos formulários de
  captura, cotas com preço por edição, cupons de equipe e metas MUST ser configuração do
  tenant, não constantes.
- **RF-027**: Todo tenant novo MUST ser criado a partir de um modelo padrão, copiado e
  editável de forma independente.
- **RF-028**: Remover item de catálogo em uso MUST exigir destino para os registros ligados.

**Operação**

- **RF-029**: Arquivos MUST ficar em área identificada pelo tenant, e a exclusão por LGPD
  ou encerramento MUST remover só os do tenant.
- **RF-030**: Limite diário de e-mail MUST ser por tenant e não MUST permitir que um tenant
  esgote o envio de outro; o histórico de e-mails enviados MUST ser por tenant.
- **RF-031**: O administrador MUST poder exportar todos os dados do próprio tenant (inclusive
  a lista de arquivos), em formato aberto (CSV e JSON) com manifesto e verificação de
  integridade, com registro na auditoria; a plataforma MUST conseguir identificar e apagar os
  dados de um tenant encerrado.
- **RF-031A**: O painel MUST exportar, em formato estruturado, todos os dados que o tenant
  guarda sobre um titular (portabilidade e acesso, LGPD art. 18), além da consulta e da
  anonimização já existentes.
- **RF-032**: Erros e logs MUST indicar o tenant, sem dado pessoal.
- **RF-033**: Importação de ingressos e demais comandos hoje feitos por linha de comando
  MUST receber o tenant e a edição, e a regra de "quem pediu exclusão não volta" MUST valer
  só dentro do tenant.

**Migração**

- **RF-034**: Os dados atuais MUST ser migrados para o tenant "Sertão Tech" sem perda,
  sem mudança de link público nem de código de certificado, com o sistema no ar, e com
  caminho documentado de retorno.
- **RF-035**: Os dados de negócio hoje escritos em migrations e configuração (edições 2025
  a 2027, certificados por ano, patrocinadores do feedback, preços de cota) MUST passar a
  ser dados do tenant 1, fora das migrations de esquema.
- **RF-036**: A migração MUST ser em passos que permitam implantar cada um separadamente,
  e MUST ser ensaiada em cópia da produção antes de rodar nela.
- **RF-037**: (feito em 2026-12-11, v2.0.0) A constituição do projeto MUST ser emendada para substituir a proibição de
  implementar multi-tenancy (Contexto e Princípio VIII) pelas regras de operação com
  tenants, antes de qualquer tarefa de implementação.

### Entidades-Chave *(inclua se envolver dados)*

- **Tenant**: o produtor cliente. Nome, slug/subdomínio, entidade legal, responsável,
  encarregado de dados, situação (ativo, suspenso, encerrado), configurações, marca.
- **Evento**: marca recorrente do tenant (ex.: "Sertão Tech"). Pertence a um tenant.
- **Edição**: ocorrência de um evento. Nome, número, datas, local, cidade, UF, fuso,
  capacidade, situação, metas. Pertence a um evento. Não é identificada só pelo ano.
- **Usuário do painel**: pertence a um único tenant (ou a nenhum, se for superadmin); e-mail
  único por tenant.
- **Perfil (por tenant)**: conjunto de permissões, uma delas marcada como administrador.
- **Superadmin**: usuário da plataforma, sem tenant, com endereço próprio de acesso.
- **Marca do tenant**: nome de exibição, logo, cores, contato, redes, remetente de e-mail.
- **Texto legal versionado**: consentimento e finalidade, por tenant e versão.
- **Modelo de e-mail e de certificado**: conteúdo com variáveis, por tenant (e edição).
- **Catálogos do tenant**: etapas de funil, trilhas, formatos, categorias, tipos de
  inscrição e certificado, campos de formulário, cotas e preços por edição, cupons de equipe.
- **Domínio do tenant**: endereço pelo qual o tenant é resolvido. Nesta fase, subdomínio da
  plataforma gerado ao criar o tenant, mais os endereços legados do tenant 1; domínio próprio
  do cliente entra depois, na mesma tabela.
- **Modelo padrão de tenant**: catálogos, perfis e textos copiados na criação.

> **Multi-tenant (Princípio VIII)**: esta funcionalidade é a própria introdução de tenants.
> A pessoa passa a ser global ao tenant, a regra de vínculo por e-mail vale dentro do
> tenant, o tenant é controlador dos dados e a plataforma operadora, e os papéis passam a
> valer por tenant, como já previsto em `ESPECIFICACAO-CADASTRO-UNICO.md`. O CRM e as
> demais funcionalidades novas já nascem com dono.

## Critérios de Sucesso *(obrigatório)*

### Resultados Mensuráveis

- **CS-001**: Em teste com dois tenants, 100% das rotas do painel e das públicas devolvem
  zero registros ou alterações do outro tenant, e o teste roda a cada alteração do código.
- **CS-002**: Após a migração, as contagens de todas as tabelas de negócio do Sertão Tech
  são iguais às de antes, e 100% dos certificados emitidos validam com o mesmo código e o
  mesmo PDF.
- **CS-003**: Nenhum usuário do Sertão Tech precisa trocar senha ou reaprender telas após a
  migração. As sessões são encerradas de propósito (decidido em 2026-12-11: hoje são 2
  usuários, avisados antes), então cada um faz um novo login com a mesma senha.
- **CS-004**: O painel e as inscrições públicas ficam indisponíveis por no máximo 5 minutos
  somados durante toda a migração, e nenhuma inscrição é perdida.
- **CS-005**: A equipe da plataforma cria um tenant novo e funcional (administrador
  convidado, modelo padrão aplicado) em menos de 15 minutos, sem alterar código nem
  servidor.
- **CS-006**: Um administrador de tenant cria uma edição com data, local e fuso em menos
  de 5 minutos, sem apoio técnico.
- **CS-007**: Uma busca no repositório por nomes, domínios, contatos e textos do Sertão Tech
  fora dos dados do tenant 1 (código, modelos e configuração compartilhados) não encontra
  ocorrências, verificada por teste automatizado.
- **CS-008**: Esgotar a cota de e-mail de um tenant não atrasa o envio de nenhum outro.
- **CS-009**: Todo tenant exporta seus dados completos em até 1 hora, e o pacote tem 0
  linhas de outro tenant.
- **CS-010**: Em 100% dos e-mails e certificados do teste com dois tenants, marca, remetente
  e textos são os do tenant de origem.

## Premissas

- **Isolamento**: banco de dados único com identificação do tenant nos registros (não um
  banco por tenant). Registrar na tabela de complexidade do plano.
- **Usuário** (decidido em 2026-12-11): um login pertence a um único tenant, identificado
  pelo subdomínio. Sem identidade global e sem troca de tenant.
- **Domínio** (decidido em 2026-12-11): nesta fase, subdomínio da plataforma por tenant
  (`{slug}.<base>`, com a base definida em configuração). Domínio próprio do cliente (TLS
  automático, CORS e cookie por domínio) fica para uma fase posterior; a tabela de domínios
  já nasce preparada para ele.
- **Site público do produtor**: continua sendo do produtor (o `site/` atual é o site do
  tenant 1). A plataforma fornece as páginas funcionais com a marca do tenant (captura,
  validação de certificado, feedback, cronograma). Site institucional hospedado pela
  plataforma está fora do escopo.
- **App do participante**: continua um pacote por tenant escolhido no build (já existente),
  agora com o tenant declarado nas chamadas à API. Um app único multi-evento está fora do
  escopo.
- **Escopo geográfico**: Brasil (BRL, pt-BR, UFs, WhatsApp, CNPJ). Moeda e idioma por
  tenant ficam fora desta fase, mas nenhum valor novo deve prender o código a um só país
  sem registrar isso.
- **Superadmin** (decidido em 2026-12-11): acesso a dados de tenant só para suporte, sempre
  registrado na auditoria do tenant. A política contratual detalhada é decisão do
  responsável pelo produto (a registrar antes do primeiro cliente externo).
- **Armazenamento**: um repositório de arquivos com prefixo por tenant (não um por tenant).
  Fotos e anexos continuam acessíveis por link não adivinhável; endurecer para links
  temporários é melhoria posterior (registrar em `docs/MELHORIAS-FUTURAS.md`).
- **Banco** (decidido em 2026-12-11): banco único, dados separados por `tenant_id`; nada de
  banco por tenant.
- **Backup** (decidido em 2026-12-11): o backup completo da plataforma continua único; o
  tenant ganha **exportação** própria, para cumprir a LGPD. Restauração individual de um
  tenant fica fora desta fase.
- **E-mail**: remetente da plataforma com nome do tenant como padrão, com campo para
  remetente próprio; verificação de domínio próprio de e-mail por tenant é posterior.
- **Funis**: etapas de patrocínio e palestrantes viram configuração do tenant, mas
  continuam dois funis dedicados. A migração deles ao motor genérico de pipeline pertence
  ao CRM.
- **Cobrança**: planos, limites comerciais e faturamento estão fora do escopo; o tenant
  tem apenas situação (ativo, suspenso, encerrado).
- **Fases**: a entrega segue as fases da seção 11 de `docs/ANALISE-MULTITENANT.md`; as
  histórias P1 e a base de P2 são pré-requisito do CRM.
- **Produção**: hospedagem compartilhada com MySQL, deploy por FTP e SSH, fila e agendador
  pelo cron do servidor (Princípio VI); a migração deve caber nesse ambiente.
