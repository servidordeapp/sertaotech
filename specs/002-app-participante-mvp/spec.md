# Especificação da Funcionalidade: App do participante (MVP)

**Branch/Pasta**: `specs/002-app-participante-mvp`

**Criada em**: 2026-11-27

**Status**: Rascunho

**Entrada**: "Quero fazer o MVP do app do participante, que deve ser construído em Flutter. Inicialmente esse app vai servir para o participante fazer o login e acessar os seus certificados das edições do evento. Seguindo as documentações do projeto, esse app deve ser preparado para virar multi-tenant também: as configurações de build e UI devem ficar em um local que a gente possa mudar automaticamente para fazer o build do app de cada tenant. Não deixe o app engessado, mais funcionalidades serão incluídas depois. No momento do build a gente escolhe para qual tenant o app está sendo buildado, pegando então as configurações dele e as peças de UI."

## Cenários de Usuário e Testes *(obrigatório)*

### História 1 - Entrar no app e ver meus certificados (Prioridade: P1)

Quem participou de uma ou mais edições do evento instala o app, informa o e-mail usado na
inscrição, confirma que é a pessoa dona do e-mail e passa a ver a lista dos seus certificados
emitidos, de todas as edições, do mais recente ao mais antigo. Cada item mostra edição, papel
(participante, palestrante, ministrante, organização), título e carga horária.

**Por que esta prioridade**: é a razão de existir do MVP. Hoje o participante só recebe um
e-mail com botões; perdido o e-mail, perde o acesso. O app dá um lugar fixo para encontrá-los.

**Teste independente**: com uma pessoa que tem certificados emitidos em duas edições (um deles
de palestrante), entrar no app e conferir que a lista traz exatamente esses certificados, e
que um certificado revogado ou ainda rascunho não aparece como válido.

**Cenários de aceite**:

1. **Dado** um e-mail com certificados emitidos, **Quando** a pessoa conclui o login, **Então**
   vê todos os seus certificados, agrupados ou ordenados por edição, sem precisar buscá-los.
2. **Dado** um e-mail sem nenhum certificado emitido, **Quando** a pessoa conclui o login,
   **Então** vê uma mensagem clara ("ainda não há certificados para este e-mail") e não um erro.
3. **Dado** uma pessoa já autenticada, **Quando** fecha e reabre o app, **Então** continua
   autenticada, até sair por conta própria ou a sessão expirar.
4. **Dado** que a pessoa toca em "Sair", **Quando** confirma, **Então** a sessão termina e o
   app volta à tela de login sem manter certificados em tela.
5. **Dado** um e-mail que nunca participou de nada, **Quando** pede o acesso, **Então** a
   resposta é a mesma que a de um e-mail conhecido (o app não revela quem existe na base).

---

### História 2 - Abrir, salvar e compartilhar um certificado (Prioridade: P1)

Na lista, a pessoa toca em um certificado e o vê na tela (documento emitido, igual ao enviado
por e-mail). Dali pode baixar o arquivo, compartilhá-lo por outros apps do aparelho e copiar o
link/código de validação pública.

**Por que esta prioridade**: ver o nome na lista não resolve; a pessoa precisa do documento
para anexar em faculdade, trabalho ou rede social.

**Teste independente**: com um certificado emitido, abrir, salvar no aparelho e compartilhar;
o arquivo obtido é idêntico ao enviado por e-mail e o código de validação confere no site.

**Cenários de aceite**:

1. **Dado** um certificado emitido, **Quando** a pessoa o abre, **Então** vê o documento
   original congelado na emissão e seu código de validação.
2. **Dado** o certificado aberto, **Quando** toca em "Compartilhar" ou "Salvar", **Então** o
   arquivo segue para o destino escolhido no aparelho.
3. **Dado** um certificado revogado depois do último acesso, **Quando** a pessoa atualiza a
   lista, **Então** ele deixa de aparecer como válido.
4. **Dado** que o aparelho está sem internet, **Quando** a pessoa abre um certificado que já
   havia aberto antes, **Então** consegue vê-lo; os demais pedem conexão, com aviso claro.

---

### História 3 - Gerar o app de cada produtor a partir de uma escolha de tenant no build (Prioridade: P1)

Quem publica o app (a equipe da plataforma) escolhe, no momento do build, para qual tenant o
app está sendo gerado. O build então usa automaticamente a configuração e as peças de
interface daquele tenant: nome do app, identificador de instalação, ícone, tela de abertura,
cores, logotipo, textos, endereço do servidor, textos legais e quais funcionalidades ficam
ligadas. Trocar de tenant NÃO exige editar código do app, só apontar para outro pacote de
configuração.

**Por que esta prioridade**: o produto vai virar SaaS; se o MVP nascer com "Sertão Tech" fixo
no código, cada novo produtor vira reescrita (Princípio VIII). Esta história é o que torna o
app "preparado para multi-tenant" sem construir multi-tenancy no servidor.

**Teste independente**: criar um segundo pacote de tenant de teste, com outro nome, cores,
logotipo e endereço de servidor; gerar o app para os dois e conferir que cada um traz a sua
identidade completa, sem nenhum resquício do outro, e sem alterar uma linha fora das pastas dos
tenants.

**Cenários de aceite**:

1. **Dado** o pacote do tenant "Sertão Tech", **Quando** o build é feito escolhendo esse
   tenant, **Então** o app instalado leva o nome, ícone, tela de abertura, cores e logotipo
   dele e conversa com o servidor dele.
2. **Dado** um segundo tenant de teste, **Quando** o build é feito com ele, **Então** o app
   resultante tem outra identidade e outro identificador de instalação, e os dois podem ser
   instalados no mesmo aparelho ao mesmo tempo.
3. **Dado** um build sem tenant informado, ou com tenant inexistente, **Quando** o build roda,
   **Então** ele falha cedo, com mensagem dizendo qual tenant faltou e quais existem; nunca
   gera um app com tenant "padrão" silencioso.
4. **Dado** um pacote de tenant com item obrigatório faltando (por exemplo, ícone ou endereço
   do servidor), **Quando** o build roda, **Então** ele falha apontando o item.
5. **Dado** o app instalado, **Quando** inspecionado, **Então** nenhum nome de produtor, texto
   legal, domínio ou cor está escrito no código comum do app: tudo vem do pacote do tenant.

---

### História 4 - Base pronta para novas funcionalidades (Prioridade: P2)

O app é organizado em funcionalidades independentes (login e certificados são as duas
primeiras). Uma nova funcionalidade (ingresso com QR code, agenda, feedback, por exemplo) entra
como mais um módulo, aparece na navegação do app e pode ser ligada ou desligada por tenant sem
mexer nas existentes.

**Por que esta prioridade**: o pedido é explícito: "não deixe o app engessado". Não entregam
valor ao participante hoje, mas evitam reescrever a base na segunda funcionalidade.

**Teste independente**: com um módulo de exemplo sem função real, ligá-lo apenas no pacote de
um tenant e conferir que ele aparece na navegação só no app daquele tenant, e que os módulos
de login e certificados seguem inalterados.

**Cenários de aceite**:

1. **Dado** um módulo desligado na configuração do tenant, **Quando** o app é gerado, **Então**
   ele não aparece na navegação nem fica acessível.
2. **Dado** a navegação do app, **Quando** há só o módulo de certificados ligado, **Então** a
   interface continua natural (sem menus vazios nem abas sozinhas sem sentido).

---

### Casos de Borda

- E-mail digitado com maiúsculas, espaços ou variação (`Maria@X.com ` vs `maria@x.com`): trata
  como o mesmo e-mail.
- Código de acesso errado, expirado ou reutilizado: mensagem clara no campo, com opção de
  pedir novo código; limite de tentativas contra adivinhação e abuso.
- Pessoa com certificados em e-mails diferentes (dois e-mails ao longo dos anos): vê só os do
  e-mail com que entrou; o MVP não une e-mails.
- Pessoa cujos dados foram excluídos a pedido (LGPD): não consegue mais entrar nem ver
  certificados; a sessão aberta num aparelho deixa de valer.
- Certificado revogado: nunca aparece como válido; se a pessoa tinha o arquivo salvo, o código
  de validação pública mostra a revogação.
- Sem internet no login ou na primeira lista: aviso claro e opção de tentar de novo.
- Sessão expirada com o app aberto: leva ao login sem perder a navegação mais que o necessário.
- Texto em tela grande ou fonte ampliada do sistema: a interface continua legível e utilizável.
- Certificado muito longo (muitas atividades no título): não quebra o layout.

## Requisitos *(obrigatório)*

### Requisitos Funcionais

**Acesso**

- **FR-001**: A pessoa MUST conseguir entrar informando só o e-mail e um código de uso único
  recebido nesse e-mail, sem criar senha.
- **FR-002**: O sistema MUST responder igual a pedidos de acesso de e-mails conhecidos e
  desconhecidos, para não revelar quem participou.
- **FR-003**: O código MUST expirar em prazo curto, valer uma só vez e ter limite de pedidos
  e de tentativas por e-mail e por origem.
- **FR-004**: A sessão MUST persistir no aparelho entre aberturas do app, MUST poder ser
  encerrada pela pessoa e MUST deixar de valer se a pessoa for excluída (LGPD).
- **FR-005**: A sessão MUST ficar guardada no armazenamento seguro do aparelho, nunca em texto
  aberto.

**Certificados**

- **FR-006**: O app MUST listar todos os certificados emitidos e não revogados do e-mail
  autenticado, de todas as edições, com edição, papel, título e carga horária.
- **FR-007**: O app MUST NOT mostrar certificados de outra pessoa, nem rascunhos, descartados
  ou revogados como válidos.
- **FR-008**: A pessoa MUST poder abrir o documento emitido (a cópia congelada na emissão),
  salvar no aparelho, compartilhar e copiar o código/link de validação pública.
- **FR-009**: Um certificado já aberto MUST poder ser visto de novo sem internet; a lista MUST
  mostrar o estado de carregamento, vazio e erro.
- **FR-010**: A lista MUST poder ser atualizada pela pessoa (puxar para atualizar) e refletir
  revogações.

**Personalização por tenant no build**

- **FR-011**: A escolha do tenant MUST ser um parâmetro obrigatório do build; sem ele, ou com
  tenant inexistente, o build MUST falhar com mensagem explicando o que faltou.
- **FR-012**: Cada tenant MUST ter um pacote próprio, fora do código comum, com todo o necessário
  para identificá-lo: nome do app, identificador de instalação, ícone, tela de abertura, cores,
  logotipo, fontes (se houver), textos, endereço do servidor, textos legais e links (política
  de privacidade, termos, suporte).
- **FR-013**: O pacote do tenant MUST também dizer quais módulos do app ficam ligados.
- **FR-014**: O build MUST validar o pacote do tenant e falhar apontando o item obrigatório
  ausente ou inválido.
- **FR-015**: Nenhum nome de produtor, domínio, texto legal, cor ou logotipo MUST ficar escrito
  no código comum do app; adicionar um tenant MUST ser só criar um pacote novo.
- **FR-016**: Dois apps de tenants diferentes MUST poder coexistir no mesmo aparelho.
- **FR-017**: O MVP MUST trazer o pacote do tenant "Sertão Tech" completo e um pacote de tenant
  de teste, para provar que a troca funciona.

**Extensibilidade**

- **FR-018**: O app MUST ser dividido em módulos de funcionalidade independentes; login e
  certificados são os dois primeiros, e um novo módulo MUST poder entrar sem alterar os
  existentes.
- **FR-019**: A navegação MUST ser montada a partir dos módulos ligados no tenant.

**Interface e privacidade**

- **FR-020**: Todos os textos, mensagens de erro e avisos do app MUST estar em português e
  vir de um único lugar de textos, preparado para outros idiomas e para variar por tenant.
- **FR-021**: Todo erro MUST aparecer na tela, perto do que o causou, com orientação do que
  fazer; nunca falhar em silêncio.
- **FR-022**: O app MUST ser utilizável com leitor de tela, fonte ampliada e contraste
  adequado.
- **FR-023**: O app MUST exibir, no primeiro acesso, o texto de privacidade do tenant com o
  aceite registrado (versão do texto e data), e permitir à pessoa pedir exclusão dos seus
  dados conforme o fluxo LGPD já existente.
- **FR-024**: Nenhum dado pessoal MUST ser enviado a serviços externos além do servidor do
  próprio tenant (sem análise de uso ou relatório de falhas de terceiros no MVP).

**Servidor (consequência do MVP)**

- **FR-025**: O servidor MUST oferecer o que o app precisa e hoje não existe: emissão e
  validação do código de acesso, sessão do participante (distinta da sessão do painel) e uma
  consulta dos certificados do participante autenticado. Todo endpoint novo MUST ter teste de
  feature (feliz, validação, permissão e abuso), conforme a constituição.
- **FR-026**: O acesso do participante MUST valer só para os seus próprios dados; nenhuma rota
  do painel fica acessível por essa sessão.

### Entidades-Chave *(inclua se a funcionalidade envolve dados)*

- **Participante autenticado**: pessoa identificada pelo e-mail confirmado por código. É o
  mesmo conceito de "pessoa" do cadastro único (spec 001); o e-mail é o elo com os certificados.
- **Código de acesso**: valor de uso único, com validade curta e contagem de tentativas, ligado
  a um e-mail.
- **Sessão do participante**: autorização de longa duração do aparelho, revogável.
- **Certificado**: já existe (módulo de certificados). O app só o lê: edição, papel, título,
  carga horária, situação, código de validação e a cópia do documento emitido.
- **Pacote de tenant**: conjunto de configuração e peças de interface que define um app:
  identidade (nome, identificador, ícone, abertura, logotipo, cores), conteúdo (textos, links
  legais), conexão (endereço do servidor) e módulos ligados.
- **Módulo**: uma funcionalidade do app (login, certificados, futuras), com sua própria
  entrada na navegação, ligável por tenant.

> **Multi-tenant (Princípio VIII)**: hoje só existe o tenant Sertão Tech e o servidor NÃO
> implementa multi-tenancy. O que muda quando houver tenants: (a) o app de cada tenant aponta
> para o servidor (ou domínio) do seu tenant, e o e-mail só encontra certificados naquele
> tenant, então o mesmo e-mail em dois produtores são duas pessoas, sem visibilidade cruzada;
> (b) o texto legal e o aceite de privacidade são do tenant, que é o controlador dos dados e a
> plataforma, operadora; (c) o código de acesso e a sessão passam a valer por tenant; (d) o
> identificador de instalação e os nomes em loja são por tenant. Esta funcionalidade não
> embute "Sertão Tech" na lógica; apenas no pacote do tenant.

## Critérios de Sucesso *(obrigatório)*

### Resultados Mensuráveis

- **SC-001**: Uma pessoa com certificado chega da abertura do app à lista em menos de 1
  minuto, incluindo receber e digitar o código.
- **SC-002**: 90% das pessoas conseguem entrar e salvar um certificado na primeira tentativa,
  sem ajuda.
- **SC-003**: A lista de certificados aparece em menos de 3 segundos em conexão móvel comum.
- **SC-004**: Gerar o app de um novo tenant exige apenas criar um pacote de configuração e
  uma escolha no build, com zero linhas alteradas no código comum, e leva menos de meio dia
  de trabalho da equipe.
- **SC-005**: Em 100% dos builds de teste de dois tenants, o app resultante não contém nome,
  cor, logotipo, texto legal nem endereço de servidor do outro tenant.
- **SC-006**: Build sem tenant, com tenant inexistente ou com pacote incompleto falha em 100%
  dos casos, com mensagem que aponta o que corrigir.
- **SC-007**: Incluir um módulo novo (de exemplo) não altera nenhum teste nem tela de login
  ou certificados.
- **SC-008**: Zero certificados de outra pessoa aparecem em testes com contas diferentes;
  zero informação sobre existência de e-mail vaza pelas respostas de acesso.
- **SC-009**: O número de pedidos de segunda via de certificado ao suporte cai pelo menos 50%
  no evento seguinte à publicação do app.

## Premissas

- O app é para celular, Android e iOS, escrito em Flutter (escolha do responsável, tratada como
  restrição do projeto e não como detalhe a rediscutir); web e desktop ficam fora do MVP.
- Participantes não têm conta hoje; a identidade vem do e-mail da inscrição. Por isso o acesso
  é por código enviado ao e-mail, sem senha. Se o responsável preferir outra forma (senha,
  login social), a História 1 muda e o servidor também.
- O servidor atual (Laravel, certificados, e-mails) é reaproveitado; a sessão do painel (cookie
  de sessão da SPA) não serve a app nativo, então a sessão do participante é separada e própria
  desse canal.
- O app só LÊ certificados; emissão, revisão e revogação continuam no painel.
- Fora do MVP: ingresso com QR code, agenda, feedback, notificações push, junção de vários
  e-mails da mesma pessoa, edição de perfil, publicação automatizada nas lojas e criação dos
  apps nas lojas de cada tenant.
- "Escolher o tenant no build" significa um parâmetro simples do comando de build que seleciona
  um pacote de tenant guardado no repositório. Como o pacote é versionado, ícones e logotipos
  de tenants externos poderão, no futuro, vir de repositório separado; fora do MVP.
- Dependências: módulo de certificados e envio de e-mail existentes; cadastro único de pessoas
  (spec 001) como referência do conceito de pessoa, sem depender dele para entregar o MVP.
- Estado de uma edição ("edição atual") não é usado para filtrar: o app mostra todas as
  edições em que a pessoa tem certificado (Princípio III).
- A pasta do código do app fica num diretório próprio no monorepo (`participante/`, no mesmo nível de `painel/` e `site/`), sem
  alterar a estrutura atual (Princípio V).
