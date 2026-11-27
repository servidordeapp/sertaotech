# Pesquisa: App do participante (MVP)

Nenhum item "NEEDS CLARIFICATION" restou na spec. As decisões abaixo fecham as escolhas
técnicas. O ambiente de planejamento não tem Flutter instalado: versões de pacotes e da SDK
são fixadas na primeira tarefa, não aqui.

## 1. Como o tenant é escolhido e aplicado no build

- **Decisão**: um pacote por tenant em `participante/tenants/<slug>/` (`tenant.json` + imagens).
  `tool/build.sh <slug> <alvo>` chama `dart run tool/tenant.dart aplicar <slug>` e depois
  `flutter build`/`run`. O script (1) valida o pacote, (2) copia `tenant.json` e `logo.png` para
  `assets/tenant/` (carregados em tempo de execução), (3) escreve arquivos nativos lidos pelo
  Android (`android/tenant.properties`: `applicationId`, nome) e pelo iOS (`ios/Flutter/Tenant.xcconfig`:
  `PRODUCT_BUNDLE_IDENTIFIER`, `PRODUCT_NAME`), (4) gera `flutter_launcher_icons` e
  `flutter_native_splash` a partir do ícone e da abertura do pacote.
- **Justificativa**: identidade nativa (ícone, nome, id) só muda em arquivos nativos; um script
  único faz isso sem editar Gradle/Xcode por tenant. Tudo que é gerado fica fora do git.
- **Alternativas**: (a) `--dart-define-from-file`: só serve a valores de execução, não troca
  ícone nem identificador; (b) flavors nativos por tenant: cada tenant novo exige tocar Gradle
  e Xcode; (c) pacotes de renomeação de terceiros: mais dependência que o script de ~150 linhas.
- **Sem padrão silencioso**: `build.sh` sem argumento ou com slug inexistente sai com erro e
  lista os tenants existentes. O script também recusa se `assets/tenant/` gerado for de outro
  tenant sem reaplicar (grava o slug aplicado e o app o confere no teste de fumaça).

## 2. Formato do pacote

- **Decisão**: JSON (`dart:convert`, sem parser YAML), esquema versionado (`"esquema": 1`),
  descrito em [contracts/pacote-de-tenant.md](contracts/pacote-de-tenant.md). Itens obrigatórios
  validados pelo script: ids, nome, ícone, abertura, logotipo, cores, `servidor`, textos legais,
  versão do texto de privacidade e lista de módulos conhecidos.
- **Justificativa**: nativo do Dart; estrutura aninhada (cores, textos, links) cabe bem; o
  mesmo arquivo vai para os assets e o app lê em tempo de execução.
- **Alternativas**: YAML (dependência extra); definir tudo em Dart gerado (geração de código sem
  necessidade).

## 3. Dependências do app

| Pacote | Cobre |
|---|---|
| `flutter_riverpod` | Estado e injeção (cliente HTTP falso nos testes, tenant e módulos) |
| `go_router` | Rotas declaradas por cada módulo e redirecionamento de sessão expirada |
| `http` | Chamadas à api (suficiente; sem Dio) |
| `flutter_secure_storage` | Token no Keychain/Keystore (FR-005) |
| `path_provider` | Cache do PDF para ver offline (FR-009) |
| `share_plus` | Salvar e compartilhar o arquivo (FR-008) |
| `pdfx` | Mostrar o PDF dentro do app (FR-008) |

Nada de análise de uso nem relatório de falhas de terceiros (FR-024). Criticidade: sujeitas à
aprovação do responsável (Princípio V).

## 4. Módulos

- **Decisão**: `abstract class Modulo { String id; List<RouteBase> rotas; ItemDeNavegacao? item; }`.
  `registro.dart` mapeia id → módulo (os que existem no código); o pacote do tenant lista os
  ids ligados. Id desconhecido faz o build falhar. Login é núcleo, não desligável. Com um único
  módulo ligado a navegação inferior some (FR-019 e cenário 2 da História 4).
- **Alternativas**: carregamento dinâmico por plugin (excessivo); flags soltas por `if` nas telas
  (espalha a decisão).

## 5. Sessão do participante na api

- **Decisão**: token opaco de 40 caracteres aleatórios, guardado como SHA-256 em
  `sessoes_participante` (uma linha por aparelho), enviado em `Authorization: Bearer`. Middleware
  `AutenticaParticipante` resolve o e-mail da sessão e o coloca no request. Sessão vale 90 dias
  de inatividade (renovada no uso), pode ser revogada e é apagada pela exclusão LGPD.
- **Justificativa**: cookie SPA não serve a app nativo; Sanctum de token exigiria um modelo
  autenticável com e-mail único, proibido pelo Princípio VIII; token próprio é pequeno e isolado
  do guard do painel (nenhuma rota do painel aceita esse token, e o contrário também).
- **Alternativas**: JWT (revogação difícil, mais dependência); Sanctum com `User` (mistura com a
  equipe do painel).

## 6. Código de acesso

- **Decisão**: 6 dígitos, válido 10 minutos, uso único, guardado como hash (`Hash::make`),
  no máximo 5 tentativas por código e limites de taxa por e-mail e por IP (`RateLimiter` nomeado
  `app-acesso`, no `AppServiceProvider`, como `login-painel`). O pedido sempre responde `202`;
  o envio vai para a fila (`EnviaCodigoDeAcesso`) e só acontece se o e-mail tem ao menos um
  certificado emitido e não anonimizado, de modo que o tempo e a resposta não distinguem e-mails
  (FR-002). Não usa `Auditoria` (a tabela exige `user_id`, e o participante não é da equipe): o
  registro do login é a própria sessão (`aceite_em`, `ultimo_uso_em`, `revogada_em`).
- **Atenção**: a fila é esvaziada pelo cron de 1 min do cPanel (`routes/console.php`): o código
  chega em até ~1 min. Aceitável no MVP; se incomodar, enviar na hora é uma troca de linha.
  O código de acesso consome a cota `mail.limite_diario`, contada pelo limitador `smtp`.
- **Limpeza**: comando agendado apaga códigos vencidos e sessões inativas há mais de 90 dias.
- **Alternativas**: link mágico (depende de deep link por tenant, complexo); senha (spec descarta).

## 7. Certificados no app

- **Decisão**: `GET /api/app/certificados` filtra `certificados` por `email` da sessão (índice já
  existe), `emitido_em` não nulo, `revogado_em` e `anonimizado_em` nulos. Devolve código,
  tipo, título, carga horária, edição (`ano`, `numero`, `data` vindos de `config('certificados.edicoes')`),
  `pdf_url` e `url_validacao`. Ordenado por `emitido_em` desc. Reaproveita `pdfUrl()` e
  `urlDeValidacao()` do modelo; não cria endpoint de PDF (o bucket já serve a URL pública usada
  pelo site).
- **Por e-mail, não por `pessoa_id`**: a pessoa (spec 001) ainda não é obrigatória no
  certificado, e o login prova o e-mail. Comparação em minúsculas, sem espaços.
- **Alternativas**: filtrar por `pessoa_id` (depende de 001 concluída e consolidada).

## 8. Privacidade e LGPD no app

- **Decisão**: no primeiro acesso o app mostra o texto de privacidade do tenant (link e versão
  no pacote). A verificação do código envia `aceite_versao`; a api grava na sessão
  (`aceite_versao`, `aceite_em`) e recusa sem ele. O pedido de exclusão usa o canal do tenant
  (`links.lgpd` no pacote, normalmente um e-mail ou formulário); não há endpoint novo de exclusão
  no MVP, o painel já executa a exclusão (`LgpdController`), que passa a revogar as sessões e
  apagar os códigos do e-mail.
- **Alternativa**: exclusão pelo próprio app (exige reautenticação e fluxo novo): vale numa
  próxima funcionalidade.

## 10. Versões fixadas (T003)

Flutter 3.50.1 estável (Dart 3.14.0), `environment: sdk: ^3.14.0`. O template do Flutter 3.50 usa o
pacote `material_ui` (Material separado do framework): o app importa `package:material_ui/material_ui.dart`,
inclusive nos testes (o `TextField` de `package:flutter/material.dart` é outro tipo). Pacotes: ver
`participante/pubspec.yaml`. Acrescentado ao plano: `url_launcher` (abrir a política de privacidade do
tenant); a política fica numa caixa de aceite na tela do código, sem tela própria.

## 9. Testes e CI

- **Decisão**: `flutter analyze` e `flutter test` em um workflow novo só quando `participante/**`
  muda; os testes do script de tenant rodam com `dart test`. O hook do husky atual não roda Flutter
  (Docker do `api`): fica fora do hook, só no CI, para não exigir a SDK em todo commit.
- **Pendência**: o runner precisa da SDK do Flutter; versão fixada em 3.50.1 (seção 10). O CI roda `flutter analyze`, `flutter test` (inclui os testes do
  script de tenant e a varredura de marca) e valida todos os tenants.
