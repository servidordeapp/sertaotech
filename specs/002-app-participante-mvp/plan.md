# Plano de Implementação: App do participante (MVP)

**Branch/Pasta**: `specs/002-app-participante-mvp` | **Data**: 2026-11-27 | **Spec**: [spec.md](spec.md)

**Entrada**: especificação em `specs/002-app-participante-mvp/spec.md`

## Resumo

App Flutter (Android e iOS) em que o participante entra com e-mail + código de uso único e vê,
abre, salva e compartilha os seus certificados emitidos. O app é montado a partir de um
**pacote de tenant** (`participante/tenants/<slug>/`) escolhido no build: um script valida o
pacote, aplica identidade nativa (nome, identificador, ícone, abertura) e copia configuração e
logotipo para os assets; o código comum não conhece nenhum produtor. A navegação nasce dos
**módulos** ligados no pacote (login é núcleo; certificados é o primeiro módulo).

Na api entram duas tabelas (`codigos_acesso`, `sessoes_participante`)
e o grupo de rotas `/api/app/*`, com sessão por token opaco próprio, separada do cookie do painel.
Certificados são lidos do módulo existente, por e-mail, sem alterá-lo.

## Contexto Técnico

**Linguagem/Versão**: Dart 3 / Flutter estável mais recente na data da implementação (fixar em
`participante/.fvmrc` ou `pubspec.yaml` `environment`); api segue PHP 8.5 / Laravel 13.

**Dependências principais (app)**: `flutter_riverpod` (estado), `go_router` (navegação por módulo),
`http`, `flutter_secure_storage` (token), `path_provider` + `share_plus` (salvar/compartilhar),
`pdfx` (ver PDF). Dev: `flutter_launcher_icons`, `flutter_native_splash`, `mocktail`. Versões
exatas são fixadas na tarefa de criação do projeto. Lista sujeita à aprovação do Princípio V.

**Armazenamento**: no aparelho, token no armazenamento seguro e PDFs já abertos na pasta de cache
do app. Na api, MySQL: `codigos_acesso`, `sessoes_participante`.

**Testes**: app: `flutter test` (unitário e de widget, com cliente HTTP falso); validador de
tenant: teste Dart do próprio script. api: Pest de feature, Pint e PHPStan 10.

**Plataforma alvo**: Android 8+ (API 26) e iOS 15+. Web e desktop fora.

**Tipo de projeto**: app móvel + api (Opção 3 do template).

**Metas de desempenho**: lista de certificados em menos de 3 s em rede móvel comum (SC-003);
a consulta é uma só, sem N+1.

**Restrições**: offline só para PDF já aberto; sem serviços de terceiros no app (FR-024); sessão
no armazenamento seguro (FR-005); build falha sem tenant válido (FR-011, FR-014).

**Escala/Escopo**: dezenas de milhares de participantes por tenant; cerca de 6 telas no MVP
(abertura, e-mail, código, lista, certificado, privacidade).

## Verificação da Constituição

*Portão: passar antes da Fase 0 e conferir de novo depois da Fase 1.*

- [x] **I. LGPD**: e-mail em `codigos_acesso` e `sessoes_participante` é dado pessoal. Finalidade: autenticar. Aceite do texto do tenant gravado com versão e data na sessão. A exclusão do `LgpdController` apaga sessões e códigos do e-mail, e a consulta passa a listá-las. Código expira e é apagado por rotina agendada. Sem arquivos pessoais novos. Sem dado a serviço externo (FR-024).
- [x] **II. Papéis**: a sessão do participante é um guard próprio, sem papel do painel; nenhuma rota do painel aceita o token (e o contrário). Teste prova as duas direções e que um participante só vê o próprio e-mail. Não há expansão de dados: só o que o participante já recebe por e-mail.
- [x] **III. Edições**: lista cobre todas as edições, ordenada por emissão, sem "edição atual" nem ordenar por ano. Edição encerrada não bloqueia leitura. `Auditoria::registra` não se aplica: leitura pelo titular, e a tabela exige `user_id` de equipe; o registro do login é a sessão (research 6). O PDF servido é a cópia congelada. Dívida legada: `config('certificados.edicoes.<ano>')` para número e data da edição, a mesma que a página pública já usa; não é ampliada.
- [x] **IV. Qualidade**: testes de feature da api (feliz, validação, abuso, isolamento, LGPD); testes do app e do validador de tenant. Pint, PHPStan 10 e Pest seguem obrigatórios. No app, `flutter analyze` e `flutter test` entram no hook/CI (tarefa).
- [ ] **V. YAGNI**: desvios justificados em Complexidade (pasta `participante/` no monorepo; dependências do app; script de tenant).
- [x] **VI. Produção**: migrations só com `dateTime`, sem `timestamp` encadeado; aviso "rodar a migration X" na entrega; nenhum arquivo novo no disco do servidor.
- [x] **VII. Interface**: textos em português num único arquivo de textos do app e `lang/pt_BR` na api; erro aparece no campo e em aviso (SnackBar); leitor de tela, fonte ampliada e contraste nos testes de widget.
- [x] **VIII. Multi-tenant**: nenhum produtor embutido no código do app (tudo no pacote); na api, o e-mail NÃO é único globalmente (índice simples, sessão por linha); o aceite de privacidade guarda a versão do texto, que é do tenant; sem coluna de tenant (fora do escopo, conforme a constituição). Impacto de tenants descrito na spec.

## Estrutura do Projeto

### Documentação (esta funcionalidade)

```text
specs/002-app-participante-mvp/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── api-participante.md   # rotas /api/app/*
│   └── pacote-de-tenant.md   # formato e validação do pacote
├── checklists/requirements.md
└── tasks.md                  # /speckit-tasks
```

### Código-fonte (raiz do repositório)

```text
api/
├── app/
│   ├── Http/Controllers/App/{AcessoController,CertificadosController}.php
│   ├── Http/Middleware/AutenticaParticipante.php
│   ├── Jobs/EnviaCodigoDeAcesso.php
│   ├── Mail/CodigoDeAcesso.php
│   └── Models/{CodigoDeAcesso,SessaoParticipante}.php
├── database/migrations/…_create_codigos_acesso_table.php
├── database/migrations/…_create_sessoes_participante_table.php
├── resources/views/mail/codigo-de-acesso{,-texto}.blade.php
├── routes/api.php                      # grupo `app`
└── tests/Feature/App*Test.php

participante/                           # app Flutter (irmão de painel/ e site/)
├── pubspec.yaml
├── lib/
│   ├── main.dart
│   ├── nucleo/            # tenant carregado, tema, textos, http, sessão segura
│   ├── modulos/           # modulo.dart (contrato) + registro.dart
│   │   ├── login/
│   │   └── certificados/
│   └── navegacao/         # monta rotas e barra a partir dos módulos ligados
├── assets/tenant/         # GERADO pelo script (gitignored, exceto .gitkeep)
├── tenants/
│   ├── sertaotech/        # tenant.json + icone.png + abertura.png + logo.png
│   └── exemplo/           # tenant de teste (SC-005)
├── tool/
│   ├── tenant.dart        # validar + aplicar
│   └── build.sh           # ./tool/build.sh <tenant> <apk|appbundle|ipa|run> [args do flutter]
├── android/ ios/          # gerados pelo flutter; leem os arquivos que o script escreve
└── test/
```

**Decisão de estrutura**: o app é uma terceira aplicação no monorepo, `participante/`, no mesmo
nível de `painel/` e `site/`, porque tem ciclo de build e ferramenta próprios. A premissa da
spec citava `app/` como exemplo; o nome segue o padrão `painel/`, `site/`.

## Rastreamento de Complexidade

| Desvio | Por que é necessário | Alternativa mais simples recusada porque |
|---|---|---|
| Nova pasta de topo `participante/` (Princípio V) | Flutter não cabe em `painel/` (Vue) nem em `api/` | Não existe pasta atual em que um app Flutter caiba |
| Script `tool/tenant.dart` | Nome, identificador, ícone e abertura são nativos e não mudam por configuração de execução; o build precisa falhar cedo e sem padrão silencioso (FR-011/014) | `--dart-define` não troca ícone, nome nem identificador; flavors nativos exigem editar Gradle e Xcode por tenant, contra "adicionar tenant = só criar pacote" (FR-015) |
| Contrato `Modulo` + registro | Exigido por FR-018/019 e pela História 4 | Telas soltas com menu fixo obrigariam mexer na navegação a cada funcionalidade |
| 7 dependências de runtime no app | Cada uma cobre um requisito (ver research 3) | Implementar PDF, armazenamento seguro e compartilhamento do zero é pior |
| Sessão própria na api (`sessoes_participante`) | Sanctum SPA é por cookie e o app é nativo; token de Sanctum exigiria um modelo "tokenable" com e-mail único, o que o Princípio VIII proíbe | Sanctum com tokenable `User`: misturaria participante com equipe do painel |
