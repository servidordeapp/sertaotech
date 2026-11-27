# Especificação da Funcionalidade: Cadastro único de pessoas (fase 1)

**Branch/Pasta**: `specs/001-cadastro-unico-pessoas`
**Criado em**: 2026-11-26
**Status**: Rascunho
**Insumo**: `docs/ESPECIFICACAO-CADASTRO-UNICO.md` (fases 2 e 3 ficam fora desta especificação)

## Cenários de Usuário e Testes *(obrigatório)*

### História 1 - Ver tudo o que sabemos sobre uma pessoa (Prioridade: P1)

Quem trabalha no painel busca uma pessoa por nome, e-mail ou organização e abre uma
ficha consolidada: dados vigentes, participação por edição (como participante, palestrante
ou patrocinador) e uma linha do tempo do que aconteceu com ela. Hoje essa informação está
espalhada em módulos que não se conhecem e é juntada à mão.

**Por que esta prioridade**: é o valor central. Responde "quem palestrou em 2026 e
patrocinou em 2027?" sem planilha.

**Teste independente**: com pessoas já vinculadas, buscar uma que foi palestrante em uma
edição e participante em outra e conferir que a ficha lista as duas participações e os
eventos da linha do tempo.

**Cenários de aceitação**:

1. **Dado** uma pessoa que se inscreveu na lista de espera, palestrou em uma edição e
   recebeu certificado, **Quando** um `admin` abre a ficha, **Então** vê uma linha por
   edição com o papel e a situação, mais a linha do tempo com inscrição, etapas, e-mails
   enviados e certificado.
2. **Dado** um usuário `comercial`, **Quando** abre a ficha de alguém que também é
   palestrante, **Então** só vê participação e eventos de patrocinador, nada de palestrante.
3. **Dado** um usuário `financeiro`, **Quando** tenta abrir uma ficha de pessoa, **Então**
   o acesso é negado.
4. **Dado** uma busca por parte do nome, do e-mail ou da organização, **Quando** o usuário
   pesquisa, **Então** recebe só pessoas cujos papéis ele já pode ver.

---

### História 2 - Cadastro e vínculo automáticos nas telas atuais (Prioridade: P1)

Ao receber uma nova inscrição na lista de espera, um novo palestrante ou um novo
participante, o sistema liga o registro à pessoa certa pelo e-mail, criando a pessoa quando
ela ainda não existe. O perfil (nome, WhatsApp, cidade, UF, gênero, LinkedIn, minibio,
foto, empresa e cargo) passa a ser editado na pessoa, e o formulário do palestrante grava
nela.

**Por que esta prioridade**: sem o vínculo automático, o cadastro envelhece no dia seguinte
à consolidação.

**Teste independente**: cadastrar dois registros com o mesmo e-mail em origens diferentes e
conferir que existe uma pessoa só, ligada aos dois.

**Cenários de aceitação**:

1. **Dado** um e-mail sem pessoa, **Quando** chega um registro com ele, **Então** a pessoa
   é criada e o registro é vinculado.
2. **Dado** um e-mail com uma pessoa, **Quando** chega um registro com ele e nome
   diferente (abreviado, por exemplo), **Então** o registro vincula à mesma pessoa e a
   ficha mostra os nomes usados.
3. **Dado** um e-mail com duas pessoas e um registro cujo nome coincide com uma delas,
   **Então** vincula à que tem o mesmo nome normalizado.
4. **Dado** um e-mail com duas pessoas e um registro sem nome correspondente, **Então** o
   registro fica sem pessoa e entra em uma contagem visível na ficha e no relatório.
5. **Dado** o formulário do palestrante salvo, **Então** o perfil é gravado na pessoa e a
   mudança é auditada.
6. **Dado** um certificado emitido, **Então** ele herda a pessoa do participante ou
   palestrante de origem e mantém a cópia congelada de nome e e-mail impressos.

---

### História 3 - Consolidar os dados existentes com decisão humana (Prioridade: P1)

Um `admin` roda a consolidação dos registros atuais. Para e-mails cujos registros têm mais
de um nome, o sistema pergunta: é uma pessoa só, são pessoas diferentes ou decidir depois.
Nada é decidido por heurística silenciosa.

**Por que esta prioridade**: sem migrar o legado o cadastro nasce vazio e a ficha não serve.

**Teste independente**: rodar a consolidação em uma base com e-mails de nomes diferentes e
conferir cada resposta (uma pessoa, várias, adiar), a ausência de perguntas repetidas na
segunda execução e o relatório final.

**Cenários de aceitação**:

1. **Dado** um e-mail com nomes diferentes, **Quando** o operador responde "uma pessoa",
   **Então** escolhe o nome (o mais completo vem pré-selecionado) e todos os registros
   vinculam a essa pessoa.
2. **Quando** responde "pessoas diferentes", **Então** é criada uma pessoa por nome e cada
   registro vincula à sua.
3. **Quando** responde "decidir depois", **Então** nada é criado e o e-mail volta a ser
   perguntado na próxima execução.
4. **Dado** que a consolidação já rodou, **Quando** roda de novo, **Então** não pergunta o
   que já foi decidido (idempotente).
5. **Dado** a execução em modo de simulação, **Então** pergunta e mostra o resumo, mas não
   grava nada.
6. **Dado** a execução sem perguntas (automática), **Então** assume "uma pessoa" só quando
   um nome contém o outro e adia os demais; sem terminal e sem esse modo, recusa rodar.
7. **Então** cada decisão é auditada com o operador, e o relatório final lista pessoas
   criadas, fichas vinculadas, e-mails decididos (uma pessoa, várias, adiados) e registros
   sem pessoa.

---

### História 4 - Exclusão e consulta LGPD por pessoa (Prioridade: P1)

Ao atender um pedido de titular, o `admin` localiza a pessoa, vê o que será apagado e
anonimiza a pessoa junto com todas as fichas ligadas. Se o e-mail do pedido pertence a mais
de uma pessoa (casal, mãe e filho), a tela mostra todas e pede qual excluir.

**Por que esta prioridade**: nova tabela com dado pessoal precisa entrar no fluxo LGPD
desde o primeiro dia (constituição, Princípio I).

**Teste independente**: criar duas pessoas com o mesmo e-mail, excluir uma e conferir que a
outra e suas fichas permanecem intactas.

**Cenários de aceitação**:

1. **Dado** uma pessoa com fichas em várias origens, **Quando** o `admin` confirma a
   exclusão, **Então** pessoa e fichas são anonimizadas e a foto sai do armazenamento.
2. **Dado** um e-mail com duas pessoas, **Então** a tela exige escolher qual excluir e não
   toca na outra.
3. **Então** a organização não é apagada; o cargo da pessoa nela sim.
4. **Dado** uma consulta do titular, **Então** os dados da pessoa entram na exportação.

---

### Casos de Borda

- Pessoa só na lista de espera (sem edição): entra no cadastro como base de campanhas.
- Registro já anonimizado: fica sem vínculo e não cria pessoa.
- E-mail com maiúsculas ou espaços: tratado como o mesmo e-mail.
- Três ou mais nomes no mesmo e-mail em que só alguns são a mesma pessoa: a consolidação
  não tenta combinações parciais (uma pessoa por nome, ou adiar).
- Troca da foto: a anterior é removida do armazenamento.
- Duas edições no mesmo ano: a ficha mostra cada uma, nunca agrupa por ano.
- Edição encerrada: dados daquela edição seguem somente leitura (exceto `admin`); o perfil
  da pessoa, que é global, continua editável por quem tem permissão.
- Registros sem pessoa (decisão adiada): visíveis em contagem, sem ficha.

## Requisitos *(obrigatório)*

### Requisitos Funcionais

- **RF-001**: O sistema DEVE manter uma pessoa por identidade real, sem vínculo com uma
  edição específica, com nome, nome normalizado, e-mail, WhatsApp, cidade, UF, gênero,
  LinkedIn, minibio, foto, empresa, cargo e marca de anonimização.
- **RF-002**: O e-mail da pessoa NÃO DEVE ser único; a unicidade prática é garantida pela
  regra de vínculo e a exceção (dois e-mails iguais, duas pessoas) é decidida por um `admin`.
- **RF-003**: O sistema DEVE vincular registros de lista de espera, palestrantes,
  participantes e certificados à pessoa pela regra: sem pessoa para o e-mail, cria;
  com uma, vincula; com mais de uma, vincula à de mesmo nome normalizado, senão deixa sem
  pessoa.
- **RF-004**: Novas inscrições, palestrantes e participantes DEVEM nascer vinculados.
  Certificados herdam a pessoa da origem; os criados à mão seguem a regra geral.
- **RF-005**: O perfil DEVE ser editado na pessoa; o formulário do palestrante grava nela.
  Certificados e participantes continuam com cópia congelada.
- **RF-006**: O sistema DEVE oferecer uma ficha consolidada com cabeçalho, participação por
  edição e linha do tempo derivada dos módulos existentes (inscrição, ingresso, presença,
  mudanças de etapa, e-mails enviados, certificados).
- **RF-007**: O sistema DEVE oferecer busca global por nome, e-mail ou organização.
- **RF-008**: A ficha e a busca DEVEM mostrar a cada papel somente o que ele já vê nos
  módulos de origem (`comercial`: patrocinador; `curadoria`: palestrante; `admin`: tudo).
  `financeiro` NÃO DEVE ter acesso à ficha de pessoa.
- **RF-009**: A consolidação dos dados existentes DEVE ser interativa, idempotente, ter modo
  de simulação e modo sem perguntas, auditar cada decisão e produzir relatório final.
- **RF-010**: Registros sem pessoa DEVEM aparecer em uma contagem na ficha e no relatório.
- **RF-011**: A exclusão LGPD DEVE localizar por pessoa além do e-mail, anonimizar pessoa e
  fichas, remover a foto do armazenamento e, havendo mais de uma pessoa no e-mail, exigir
  a escolha de qual excluir.
- **RF-012**: A consulta/exportação LGPD DEVE incluir os dados da pessoa.
- **RF-013**: A prova de consentimento DEVE continuar na lista de espera (versão e data do
  texto aceito), sem mudar de lugar.
- **RF-014**: Toda mudança de dado pessoal na pessoa e toda decisão de consolidação DEVEM
  ser auditadas.
- **RF-015**: Foto da pessoa DEVE ficar no armazenamento de arquivos em pasta própria de
  pessoas, sem ano; trocar a foto remove a anterior.
- **RF-016**: A participação por edição NÃO DEVE assumir uma edição por ano nem ordenar só
  por ano; a edição atual segue a definição da constituição.
- **RF-017**: Todo acesso à pessoa (consulta, busca, ficha, consolidação) DEVE passar por um
  único ponto de escopo, sem "todos" implícito, e não comparar e-mails entre eventos de
  produtores diferentes.
- **RF-018**: Nome do evento, textos legais e domínio NÃO DEVEM ser fixos; a tela mostra o
  que vier da edição.

### Entidades-Chave

- **Pessoa**: identidade real, global ao sistema; perfil completo; e-mail indexado, não
  único; pode estar anonimizada.
- **Ficha de origem**: registro de lista de espera, palestrante, participante ou certificado,
  ligado a uma pessoa (ou a nenhuma).
- **Nomes usados**: nomes distintos que aparecem nas fichas de uma mesma pessoa.
- **Decisão de consolidação**: resposta do operador para um e-mail, registrada na auditoria
  e nas pessoas criadas.

> **Multi-tenant (Princípio VIII)**: hoje a pessoa é global ao sistema. Com tenants, passa a
> ser global **ao tenant**: o mesmo e-mail em dois produtores são dois cadastros, sem
> visibilidade cruzada. Cada tenant é controlador dos seus dados (a plataforma é operadora),
> o consentimento vale para o texto de cada tenant, os papéis passam a ser por tenant, as
> fotos ganham prefixo do dono e a consolidação roda por tenant. A pessoa chega ao dono por
> ficha → edição → evento. Caso fraco: a lista de espera não tem edição; a especificação de
> multi-tenancy DEVE decidir se ela recebe o tenant diretamente.

## Critérios de Sucesso *(obrigatório)*

### Resultados Mensuráveis

- **CS-001**: Um usuário encontra a ficha de uma pessoa e vê todas as suas participações em
  menos de 30 segundos, sem consultar outro módulo.
- **CS-002**: A pergunta "quem palestrou em uma edição e patrocinou em outra?" é respondida
  pelo painel sem planilha.
- **CS-003**: 100% dos registros de lista de espera e palestrantes existentes terminam com
  pessoa ou na contagem de pendentes após a consolidação; nenhum fica sem explicação.
- **CS-004**: Rodar a consolidação duas vezes seguidas não gera nenhuma pergunta nem pessoa
  nova na segunda.
- **CS-005**: Nenhum papel vê na ficha ou na busca informação que não vê hoje nos módulos de
  origem (verificado por teste por papel).
- **CS-006**: Excluir uma pessoa que divide o e-mail com outra deixa a outra e suas fichas
  100% intactas.
- **CS-007**: Todo erro de validação nos formulários novos aparece no campo e em aviso.

## Premissas

- Esta especificação cobre só a fase 1 do documento de insumo: cadastro, vínculo,
  consolidação, ficha, busca e LGPD. Anotações (fase 2), organizações como entidade e
  mesclagem de duplicatas (fase 3) ficam para especificações próprias.
- Fora do escopo: ingresso, check-in, venda e campanhas segmentadas.
- Um e-mail é, em regra, uma pessoa; não há vários e-mails por pessoa.
- Só `admin` decide exceções de consolidação e exclui por LGPD.
- Na produção (2026-11-26) há 361 e-mails distintos e cerca de 60 repetidos com nomes
  diferentes, no máximo 4 ingressos por e-mail.
- `pessoas.nome` vem da ficha mais confiável: lista de espera ou palestrante; sem elas, o
  ingresso mais recente.
- Colunas de perfil de `palestrantes` deixam de ser editadas e saem em versão posterior.
- Dívida legada de ano único (Princípio III): esta funcionalidade só lê edições para mostrar
  participação e não exige a migração; se o plano concluir que exige, deve incluí-la.
- Dado pessoal novo exige entrada no fluxo LGPD e nos testes dele (Princípio I); todo
  endpoint novo tem teste por papel (Princípio II); mudança de schema é avisada na entrega
  (Princípio VI).
