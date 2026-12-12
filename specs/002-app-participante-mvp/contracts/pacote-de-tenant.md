# Contrato: pacote de tenant do app

Um pacote é uma pasta `participante/tenants/<slug>/`. Adicionar um tenant é criar uma pasta; nada
no código comum muda (FR-015). O `slug` é minúsculo, `[a-z0-9-]`, e é o argumento do build.

```text
tenants/sertaotech/
├── tenant.json
├── icone.png       # 1024×1024, sem transparência (iOS)
├── abertura.png    # tela de abertura, fundo transparente
└── logo.png        # exibido dentro do app
```

## `tenant.json` (esquema 1)

```json
{
  "esquema": 1,
  "id": "sertaotech",
  "app": {
    "nome": "Sertão Tech",
    "android_application_id": "br.com.osertaotech.participante",
    "ios_bundle_id": "br.com.osertaotech.participante"
  },
  "servidor": { "url": "https://api.osertaotech.com.br", "tenant": "sertaotech" },
  "tema": {
    "cor_primaria": "#0B6E4F",
    "cor_secundaria": "#F2A900",
    "cor_fundo_abertura": "#FFFFFF",
    "fonte": null
  },
  "textos": {
    "boas_vindas": "Seus certificados do Sertão Tech, num só lugar."
  },
  "legal": {
    "privacidade_url": "https://osertaotech.com.br/privacidade",
    "privacidade_versao": "2026-11",
    "termos_url": null,
    "pedido_exclusao_url": "mailto:privacidade@osertaotech.com.br",
    "suporte_url": "https://osertaotech.com.br/contato"
  },
  "modulos": ["certificados"]
}
```

- `textos` sobrepõe os textos padrão do app por chave; chave desconhecida só gera aviso.
- `fonte` deve ser `null` (fonte do sistema) no MVP: fonte própria exige declarar o arquivo no `pubspec.yaml`, o que não é por tenant. O validador recusa outro valor.
- Cores em `#RRGGBB`. Os testes de widget conferem contraste mínimo de texto sobre a primária.

## Validação (`dart run tool/tenant.dart validar <slug>`)

Falha com código de saída ≠ 0 e mensagem que diz o item, quando:

1. slug ausente, inexistente (lista os existentes) ou `id` diferente do slug;
2. falta qualquer campo obrigatório: `app.*`, `servidor.url` (https, exceto `localhost` em dev), `servidor.tenant` (slug enviado em `X-Tenant`),
   `tema.cor_primaria`, `legal.privacidade_url`, `legal.privacidade_versao`,
   `legal.pedido_exclusao_url`, `modulos`;
3. falta `icone.png`, `abertura.png` ou `logo.png`, ou o ícone não tem 1024×1024;
4. `modulos` cita id que não existe no registro do app;
5. dois tenants usam o mesmo `android_application_id` ou `ios_bundle_id` (a coexistência no
   aparelho, FR-016, exige ids distintos).

## Aplicação (`dart run tool/tenant.dart aplicar <slug>`)

Valida e, só então, gera (todos fora do git):

| Saída | Origem |
|---|---|
| `assets/tenant/tenant.json`, `assets/tenant/logo.png` | cópia do pacote + `slug` aplicado |
| `android/tenant.properties` | `applicationId`, nome do app |
| `ios/Flutter/Tenant.xcconfig` | `PRODUCT_BUNDLE_IDENTIFIER`, `PRODUCT_NAME` |
| ícones e abertura nativos | `icone.png` e `abertura.png` via `flutter_launcher_icons` e `flutter_native_splash` |

`./tool/build.sh <slug> <apk|appbundle|ipa|run> [args]` = `aplicar` + `flutter <alvo>`. Sem
`<slug>` ou com slug inválido o build não começa.

## O que o código comum pode e não pode

- Pode: ler o `Tenant` carregado dos assets; montar tema, textos, logo, URL do servidor e
  navegação a partir dele.
- Não pode: conter nome de produtor, domínio, cor de marca, texto legal ou URL de servidor
  fora de `tenants/` (`test/tool/varredura_test.dart` procura `sertão tech` e `osertaotech` em `lib/`, `tool/`, `android/` e `ios/`).
