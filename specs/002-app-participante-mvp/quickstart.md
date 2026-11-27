# Guia de Validação: App do participante (MVP)

Prova, de ponta a ponta, o que a spec promete. Rotas em
[contracts/api-participante.md](contracts/api-participante.md); pacote em
[contracts/pacote-de-tenant.md](contracts/pacote-de-tenant.md).

## Pré-requisitos

- Stack local: `docker compose up` (api em `http://localhost:8000`, e-mails em log ou Mailpit).
- Flutter 3.50.1 instalado na máquina (não vem no Docker), Android SDK e um emulador; para iOS, um Mac.
- Depois de um build, os ícones e a abertura nativos (`android/.../res`, `ios/Runner/Assets.xcassets`) mudam para os do tenant: não commitar essas mudanças junto de outra coisa.
- Dados: um e-mail com certificados emitidos em duas edições (um de palestrante) e outro com
  certificado revogado. Use a fábrica de certificados ou `participantes:importar` + emissão no painel.
- Migrations novas aplicadas: `docker compose exec api php artisan migrate`.

## 1. Servidor

```bash
docker compose exec api ./vendor/bin/pest --filter=App
docker compose exec api composer quality   # Pint + PHPStan 10 + Pest
```

Esperado: tudo verde. Conferência manual do isolamento:

```bash
curl -i -X POST localhost:8000/api/app/acesso -H 'Accept: application/json' \
  -d email=conhecido@exemplo.com
curl -i -X POST localhost:8000/api/app/acesso -H 'Accept: application/json' \
  -d email=ninguem@exemplo.com
```

Esperado: as duas respostas `202`, com os mesmos cabeçalhos e corpo vazio. O código do
conhecido aparece no log de e-mail depois de `php artisan queue:work --stop-when-empty`.

## 2. Pacote de tenant

```bash
cd participante
dart run tool/tenant.dart validar sertaotech      # ok
dart run tool/tenant.dart validar inexistente     # falha, lista os tenants
./tool/build.sh                                   # falha: tenant obrigatório
flutter test test/tool                            # validador e aplicação cobrem os casos do contrato
```

Esperado: ≠ 0 nas falhas, com mensagem que aponta o item (SC-006). Apague `icone.png` do tenant
`exemplo` numa cópia e confira que a validação acusa.

## 3. Dois tenants, dois apps (História 3, SC-005)

```bash
./tool/build.sh sertaotech apk --debug
./tool/build.sh exemplo apk --debug
adb install build/app/outputs/flutter-apk/*.apk   # um por vez, nos dois
```

Esperado: dois apps coexistem no aparelho, cada um com nome, ícone, abertura, cores e logo
próprios, apontando para o seu servidor. `grep -ri "sertão tech\|osertaotech" lib/` não acha
nada fora de `tenants/` (o CI faz isso).

## 4. Fluxo do participante (Histórias 1 e 2)

Emulador Android (`10.0.2.2` alcança o host; use o tenant `exemplo` com `servidor.url` local):

1. Abrir o app, aceitar a privacidade, informar o e-mail conhecido.
2. Pegar o código no log de e-mail, digitar: a lista mostra os certificados das duas edições,
   mais recente primeiro; o revogado não aparece.
3. Abrir um certificado, salvar e compartilhar; o arquivo confere com o e-mail (mesmo
   `pdf_sha256`) e o código valida em `/certificado/validar`.
4. Modo avião: reabrir o certificado já aberto (funciona) e abrir outro (aviso claro).
5. Fechar e reabrir o app: segue autenticado. Sair: volta ao login.
6. Código errado 5 vezes: o código é bloqueado, nova solicitação funciona.
7. E-mail sem certificado: mensagem "ainda não há certificados", sem erro.

## 5. Módulos (História 4, SC-007)

Acrescentar `"exemplo-modulo"` em `modulos` apenas no tenant `exemplo` (módulo de teste do
registro): o item aparece só no app dele; no `sertaotech` nada muda. Rodar `flutter test`:
nenhum teste de login nem de certificados precisa mudar.

## 6. LGPD

No painel, excluir a pessoa do e-mail usado: a sessão aberta no emulador recebe `401` ao
atualizar a lista e volta ao login; `sessoes_participante` e `codigos_acesso` não guardam mais
esse e-mail.

## Qualidade do app

```bash
cd participante && flutter analyze && flutter test
```

Inclui testes de widget com fonte em 200% e leitor de tela (FR-022).
