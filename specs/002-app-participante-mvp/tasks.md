# Tarefas: App do participante (MVP)

**Entrada**: `specs/002-app-participante-mvp/` (spec, plan, research, data-model, contracts, quickstart)
**Pré-requisitos**: plan.md, spec.md. **Aprovação pendente (Princípio V)**: pasta `participante/`, lista de dependências do app e script de tenant, conforme o Rastreamento de Complexidade do plano. Não iniciar a Fase 1 do app sem o OK.
**Status (2026-11-27)**: api pronta e verde (`composer quality`: 355 testes, PHPStan 10, Pint). App pronto e verde (`flutter analyze` sem avisos, `flutter test` 44 testes). Faltam só as conferências manuais em aparelho (T042, T054, T058 parte visual, T062) e o aviso de entrega (T063), porque esta máquina não tem Android SDK nem emulador. T002: aprovado pelo responsável em 2026-11-27. Flutter 3.50.1 / Dart 3.14.
**Testes**: obrigatórios (constituição, Princípio IV). Escrever antes e ver falhar. Na api: feliz, validação, permissão (guard), abuso e LGPD. No app: unitário e de widget; no script de tenant: `dart test`.

## Formato: `[ID] [P?] [História] Descrição com caminho`

- **[P]**: pode rodar em paralelo (arquivos diferentes, sem dependência pendente)
- **[USn]**: história da spec. Sem rótulo em Preparação, Fundação e Acabamento
- Api: comandos no container `api` (`docker compose exec api ...`). App: na pasta `participante/`, com Flutter instalado na máquina.
- Texto, mensagens e comentários de negócio em português.

## Convenções de caminho

- Api: `api/app/...`, `api/database/...`, `api/routes/api.php`, `api/tests/Feature/...`, `api/lang/pt_BR/...`
- App: `participante/lib/...`, `participante/test/...`, `participante/tenants/...`, `participante/tool/...`

---

## Fase 1: Preparação

- [X] T001 Linha de base da api: `composer quality` verde antes de mexer (322 testes). Sem falhas preexistentes
- [X] T002 Confirmar com o responsável a aprovação do Princípio V (pasta `participante/`, dependências, script de tenant) e registrar a resposta no topo deste arquivo
- [X] T003 Criar o projeto Flutter em `participante/` (`flutter create --org br.com.osertaotech --platforms=android,ios participante`), fixar a versão da SDK em `participante/pubspec.yaml` (`environment`) e registrar as versões escolhidas em `specs/002-app-participante-mvp/research.md`
- [X] T004 Adicionar a `participante/pubspec.yaml` as dependências do plano (`flutter_riverpod`, `go_router`, `http`, `flutter_secure_storage`, `path_provider`, `share_plus`, `pdfx`; dev: `flutter_launcher_icons`, `flutter_native_splash`, `mocktail`) com versões fixas
- [X] T005 [P] Configurar `participante/analysis_options.yaml` (regras estritas) e `participante/.gitignore` para ignorar `assets/tenant/*` (exceto `.gitkeep`), `android/tenant.properties` e `ios/Flutter/Tenant.xcconfig`
- [X] T006 [P] Criar `.github/workflows/participante.yml`: em mudanças de `participante/**`, rodar `flutter analyze`, `flutter test` e `dart test test/tool`

---

## Fase 2: Fundação (bloqueia todas as histórias)

### Api: sessão do participante

- [X] T007 [P] Criar `api/database/migrations/2026_11_28_100000_create_codigos_acesso_table.php` conforme `data-model.md` (`dateTime`, índice em `email`, sem unicidade)
- [X] T008 [P] Criar `api/database/migrations/2026_11_28_110000_create_sessoes_participante_table.php` conforme `data-model.md` (`token_hash` char(64) único, índice em `email`, `dateTime`)
- [X] T009 [P] Criar `api/app/Models/CodigoDeAcesso.php` e `api/database/factories/CodigoDeAcessoFactory.php` (código gerado e hash, validade 10 min, contagem de tentativas)
- [X] T010 [P] Criar `api/app/Models/SessaoParticipante.php` e `api/database/factories/SessaoParticipanteFactory.php` (gera token aleatório de 40 caracteres, guarda SHA-256, inatividade de 90 dias)
- [X] T011 Escrever `api/tests/Feature/AppMiddlewareTest.php`: token válido passa; ausente, inválido, revogado e inativo há mais de 90 dias dão `401`; cookie do painel NÃO autentica em `/api/app/*`; token do participante NÃO autentica em `/api/painel/*`
- [X] T012 Criar `api/app/Http/Middleware/AutenticaParticipante.php` (resolve a sessão pelo hash do Bearer, renova `ultimo_uso_em`, expõe o e-mail no request) (usado pela classe nas rotas, sem alias)
- [X] T013 Criar o grupo `Route::prefix('app')` em `api/routes/api.php` com o limitador `app-acesso` definido em `api/app/Providers/AppServiceProvider.php` (5 pedidos/hora por e-mail e 20/hora por IP, no estilo de `login-painel`)
- [X] T014 [P] Criar `api/lang/pt_BR/app.php` com as mensagens do participante ("Código inválido ou expirado." etc.)

### App: esqueleto que não depende de tenant específico

- [X] T015 [P] Escrever `participante/test/nucleo/tenant_test.dart`: `Tenant.fromJson` lê o esquema 1 do `contracts/pacote-de-tenant.md`; falta de campo obrigatório lança erro claro
- [X] T016 Criar `participante/lib/nucleo/tenant.dart` (modelo imutável) e `participante/lib/nucleo/tenant_provider.dart` (lê `assets/tenant/tenant.json` na abertura e entrega por Riverpod)
- [X] T017 [P] Criar `participante/lib/nucleo/tema.dart`: monta `ThemeData` a partir de `Tenant.tema` (cores, fonte), com texto escalável e contraste conferido
- [X] T018 [P] Criar `participante/lib/nucleo/textos.dart` (única fonte dos textos em português; `Tenant.textos` sobrepõe por chave)
- [X] T019 [P] Criar `participante/lib/nucleo/cliente_api.dart` (`http`, base `Tenant.servidor.url`, Bearer da sessão, converte `401` em evento de sessão expirada e `422` em erros por campo)
- [X] T020 [P] Criar `participante/lib/nucleo/sessao.dart` (token no `flutter_secure_storage`, estado `autenticado/anônimo` em Riverpod)
- [X] T021 Criar `participante/lib/modulos/modulo.dart` (contrato `Modulo`: `id`, `rotas`, `item` opcional) e `participante/lib/modulos/registro.dart` (mapa id → módulo)
- [X] T022 Criar `participante/lib/navegacao/roteador.dart` (`go_router` montado a partir dos módulos ligados no tenant; redireciona ao login sem sessão e após `401`) e `participante/lib/main.dart`
- [X] T023 [P] Criar `participante/assets/tenant/.gitkeep` e declarar `assets/tenant/` no `pubspec.yaml`

**Ponto de controle**: sessão da api e esqueleto do app prontos; histórias podem começar.

---

## Fase 3: História 1 - Entrar no app e ver meus certificados (P1) 🎯 MVP

**Objetivo**: login por e-mail + código e lista dos certificados emitidos.
**Teste independente**: com um e-mail com certificados em duas edições, entrar e ver exatamente eles; revogado e rascunho ficam de fora.

### Testes (escrever primeiro, ver falhar)

- [X] T024 [P] [US1] `api/tests/Feature/AppAcessoTest.php`: pedir código (`202` igual para e-mail conhecido e desconhecido, mesmos cabeçalhos e corpo); só e-mail com certificado emitido não anonimizado enfileira o envio; e-mail normalizado (maiúsculas e espaços); validação de e-mail; limite `429`; novo pedido apaga os códigos abertos
- [X] T025 [P] [US1] `api/tests/Feature/AppVerificarTest.php`: código certo devolve token e grava `aceite_versao`/`aceite_em`; sem `aceite_versao` dá `422`; errado, vencido, usado e bloqueado dão a mesma mensagem no campo `codigo`; 5 erros bloqueiam; código é de uso único; `DELETE /api/app/sessao` revoga e o token deixa de valer
- [X] T026 [P] [US1] `api/tests/Feature/AppCertificadosTest.php`: lista só do e-mail da sessão; emitido entra; rascunho, descartado, revogado e anonimizado não; ordem por `emitido_em` decrescente; lista vazia é `{"data": []}`; dois e-mails não se vazam; formato igual ao contrato
- [X] T027 [P] [US1] `api/tests/Feature/AppLimpezaTest.php`: o comando `app:limpar-acessos` apaga códigos com mais de 1 dia e sessões inativas há mais de 90 dias, e preserva as demais
- [X] T028 [P] [US1] `participante/test/modulos/login/login_test.dart` (widget): e-mail inválido mostra erro no campo e aviso; código errado idem; sucesso guarda sessão e vai à lista; texto de privacidade do tenant exibido e aceite exigido; fonte a 200% sem estourar
- [X] T029 [P] [US1] `participante/test/modulos/certificados/lista_test.dart` (widget, cliente falso): carregando, lista, vazio ("ainda não há certificados para este e-mail"), erro com "tentar de novo", puxar para atualizar, `401` volta ao login

### Implementação (api)

- [X] T030 [US1] Criar `api/app/Mail/CodigoDeAcesso.php` e as views `api/resources/views/mail/codigo-de-acesso.blade.php` e `codigo-de-acesso-texto.blade.php` (em português, sem nome de produtor fixo: usar `config('app.name')`; revisar para Princípio VIII)
- [X] T031 [US1] Criar `api/app/Jobs/EnviaCodigoDeAcesso.php` (gera e grava o código com hash, apaga os anteriores do e-mail, envia só se houver certificado emitido não anonimizado)
- [X] T032 [US1] Criar `api/app/Http/Controllers/App/AcessoController.php` (`acesso`, `verificar`, `sair`) com Form Requests e ligar em `api/routes/api.php`
- [X] T033 [US1] Criar `api/app/Http/Controllers/App/CertificadosController.php` (`index`) com o Resource do contrato, reaproveitando `pdfUrl()` e `urlDeValidacao()` de `api/app/Models/Certificado.php` e a leitura de `config('certificados.edicoes')` (sem ampliar a dívida de ano único)
- [X] T034 [US1] Criar `api/app/Console/Commands/AppLimparAcessos.php` (`app:limpar-acessos`) e agendar em `api/routes/console.php`

### Implementação (app)

- [X] T035 [P] [US1] Criar `participante/lib/modulos/login/login_modulo.dart`, `tela_email.dart`, `tela_codigo.dart` e `tela_privacidade.dart` (erro no campo e em `SnackBar`, rótulos semânticos)
- [X] T036 [P] [US1] Criar `participante/lib/modulos/certificados/certificados_modulo.dart`, `repositorio.dart`, `modelo_certificado.dart` e `tela_lista.dart` (agrupar por edição, papel, título, carga horária)
- [X] T037 [US1] Registrar `login` (núcleo, sempre ligado) e `certificados` em `participante/lib/modulos/registro.dart` e conectar a sessão persistida (reabrir mantém a sessão; "Sair" confirma e limpa)

**Ponto de controle**: pedir código, entrar e listar funciona de ponta a ponta no emulador (quickstart seção 4, passos 1, 2, 5, 7).

---

## Fase 4: História 2 - Abrir, salvar e compartilhar um certificado (P1)

**Objetivo**: ver o PDF emitido, salvar, compartilhar e copiar o código de validação; reabrir offline o que já foi aberto.
**Teste independente**: abrir, salvar e compartilhar; o arquivo bate com o do e-mail (mesmo hash) e o código valida no site.

- [X] T038 [P] [US2] `participante/test/modulos/certificados/detalhe_test.dart` (widget, cliente e disco falsos): mostra código e dados; "Salvar" e "Compartilhar" chamam o destino; "Copiar código" copia; revogado depois da atualização some da lista; sem internet abre o PDF em cache e avisa nos demais
- [X] T039 [P] [US2] `participante/test/modulos/certificados/cache_pdf_test.dart` (unitário): baixa uma vez, reaproveita o cache, não guarda se o download falha
- [X] T040 [P] [US2] Criar `participante/lib/modulos/certificados/cache_pdf.dart` (baixa de `pdf_url` para a pasta de cache via `path_provider`, chave pelo código)
- [X] T041 [US2] Criar `participante/lib/modulos/certificados/tela_detalhe.dart` (visualizador `pdfx`, salvar e compartilhar via `share_plus`, copiar código e link de validação, mensagem clara offline) e a rota no `certificados_modulo.dart`
- [ ] T042 [US2] Conferir o fluxo manual do quickstart (seção 4, passos 3 e 4) e anotar o resultado na entrega

---

## Fase 5: História 3 - Gerar o app de cada tenant no build (P1)

**Objetivo**: escolher o tenant no build e obter o app com identidade e configuração dele, sem tocar no código comum.
**Teste independente**: gerar o app de `sertaotech` e de `exemplo`; cada um traz só a sua identidade e os dois coexistem no aparelho.

### Testes (primeiro)

- [X] T043 [P] [US3] `participante/test/tool/validar_test.dart`: os 5 casos de falha de `contracts/pacote-de-tenant.md` (slug inexistente lista os existentes; campo obrigatório ausente; imagem ausente ou ícone fora de 1024×1024; módulo desconhecido; `android_application_id`/`ios_bundle_id` repetidos entre tenants) e o caso feliz
- [X] T044 [P] [US3] `participante/test/tool/aplicar_test.dart`: `aplicar` copia `tenant.json` e `logo.png` para `assets/tenant/`, grava `android/tenant.properties` e `ios/Flutter/Tenant.xcconfig` do tenant certo, e trocar de tenant não deixa resquício do anterior
- [X] T045 [P] [US3] `participante/test/tool/varredura_test.dart`: nenhum `sertão tech`, `osertaotech` ou `sertaotech` em `lib/`, `android/`, `ios/` e `tool/` fora de `tenants/`, `test/` e arquivos gerados

### Implementação

- [X] T046 [US3] Criar `participante/tool/tenant.dart` (`validar <slug>` e `aplicar <slug>`, saída ≠ 0 e mensagem que aponta o item) reaproveitando o registro de módulos
- [X] T047 [US3] Criar `participante/tool/build.sh` (`<slug> <apk|appbundle|ipa|run> [args]`; sem slug ou com slug inválido não começa; chama `aplicar` e depois `flutter`)
- [X] T048 [US3] Ligar o Android ao pacote: em `participante/android/app/build.gradle(.kts)`, ler `android/tenant.properties` para `applicationId` e `resValue app_name`; falhar se o arquivo não existir
- [X] T049 [US3] Ligar o iOS ao pacote: incluir `Tenant.xcconfig` em `participante/ios/Flutter/Debug.xcconfig` e `Release.xcconfig` e usar `$(PRODUCT_BUNDLE_IDENTIFIER)` e `$(PRODUCT_NAME)` no `Info.plist`
- [X] T050 [US3] Gerar ícones e abertura pelo pacote: `aplicar` escreve `flutter_launcher_icons-tenant.yaml` e `flutter_native_splash-tenant.yaml` (ignorados no git) e roda os dois
- [X] T051 [P] [US3] Criar o pacote `participante/tenants/sertaotech/` (`tenant.json`, `icone.png`, `abertura.png`, `logo.png`) com cores, textos, links legais e versão de privacidade reais; confirmar os links com o responsável
- [X] T052 [P] [US3] Criar o pacote `participante/tenants/exemplo/` (identidade e ids diferentes, `servidor.url` local) para provar a troca
- [X] T053 [US3] Teste de fumaça: `participante/test/nucleo/tenant_aplicado_test.dart` confere que o `slug` gravado em `assets/tenant/tenant.json` bate com o tenant do build (falha se `assets` for de outro)
- [ ] T054 [US3] Executar o quickstart seção 3: gerar os dois apps, instalar no mesmo aparelho e comparar identidade; anotar o resultado na entrega

---

## Fase 6: História 4 - Base pronta para novas funcionalidades (P2)

**Objetivo**: módulos ligados ou desligados por tenant sem mexer nos existentes.
**Teste independente**: módulo de exemplo ligado só no tenant `exemplo` aparece só nele; login e certificados não mudam.

- [X] T055 [P] [US4] `participante/test/navegacao/modulos_test.dart` (widget): módulo desligado não aparece na navegação nem tem rota; com um módulo só, não há barra de abas; com dois, há; id desconhecido no tenant é erro claro na abertura
- [X] T056 [US4] Criar `participante/lib/modulos/exemplo/exemplo_modulo.dart` (tela mínima, só registrada para teste e para o tenant `exemplo`) e registrar em `registro.dart`
- [X] T057 [US4] Montar a barra de navegação em `participante/lib/navegacao/roteador.dart` a partir de `Modulo.item` dos módulos ligados (esconde a barra com um módulo só)
- [X] T058 [US4] Ligar `exemplo-modulo` apenas em `participante/tenants/exemplo/tenant.json` e conferir o quickstart seção 5; confirmar que nenhum teste de `login` nem de `certificados` mudou

---

## Fase 7: Acabamento e transversais

- [X] T059 [P] LGPD na api: em `api/app/Http/Controllers/Painel/LgpdController.php`, a consulta lista `codigos_acesso` e `sessoes_participante` do e-mail e a exclusão os apaga na mesma transação; testes em `api/tests/Feature/PainelLgpdTest.php` (sessão apagada, token passa a dar `401`, códigos apagados)
- [X] T060 [P] Acessibilidade e fonte grande: auditar as telas do app (rótulos semânticos, alvos de toque de 48 dp, contraste, texto a 200%) e corrigir em `participante/lib/modulos/**`
- [X] T061 Atualizar `docs/ROADMAP-PLATAFORMA.md` (o app do participante e o item de multi-tenant) e o `README.md` (só a linha da nova pasta `participante/`; sem documento novo, a pedido da constituição)
- [ ] T062 Rodar o quickstart completo (seções 1 a 6) e `composer quality` na api; `flutter analyze` e `flutter test` no app; registrar os resultados. **Feito aqui**: seção 1 (curl real contra a api local: pedido, código, sessão, lista, sair, 401 depois), seção 2 (validador), `composer quality` (356 testes), `flutter analyze` e `flutter test` (44). **Falta em aparelho**: seções 3, 4 e 5 visuais
- [X] T063 Aviso de entrega: "rodar as migrations `2026_11_28_100000` e `2026_11_28_110000`" e lembrar do cron de fila do cPanel (o código de acesso depende dele)

---

## Dependências e ordem de execução

- **Fase 1 → Fase 2 → histórias**. T002 (aprovação) bloqueia T003 em diante no app; a api (T007–T014) pode começar antes.
- **US1** depende de toda a Fundação. **US2** depende de US1 (lista e rota do módulo). **US3** depende só da Fundação (T016, T021): pode andar em paralelo com US1 e US2. **US4** depende de T021, T022 e do tenant `exemplo` (T052).
- **Acabamento**: T059 depende de T008 e T010; T062 e T063 por último.
- Dentro de cada história: testes → modelos → controladores/telas → integração.

## Oportunidades de paralelismo

- Fundação: T007–T010 e T014 na api; T015, T017–T020, T023 no app.
- US1: T024–T029 (testes) em paralelo; depois T035 e T036 (telas) em paralelo com T030–T034 (api).
- US3 inteira em paralelo com US1/US2 por outra pessoa; dentro dela T043–T045 e T051–T052.

```text
# Exemplo: testes da história 1 de uma vez
T024 AppAcessoTest · T025 AppVerificarTest · T026 AppCertificadosTest
T027 AppLimpezaTest · T028 login_test · T029 lista_test
```

## Estratégia de implementação

1. **MVP**: Fases 1 e 2 e **US1**, validando no emulador com o tenant `exemplo`.
2. Em seguida **US2** (documento utilizável) e **US3** (identidade por tenant); só então o app do Sertão Tech pode ir às lojas.
3. **US4** e o acabamento fecham a base extensível.
4. Commit só quando o responsável pedir; mensagens em português (`feat(app): ...`), com o trailer `Co-Authored-By`.
