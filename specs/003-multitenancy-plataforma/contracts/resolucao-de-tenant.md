# Contrato: resolução de tenant

**Decisões**: [research.md](../research.md) D4, D5, D11, D17.

## Princípio

Um login pertence a um único tenant, e o tenant é o **subdomínio** (ou domínio registrado) em
que a pessoa entra. Não há seletor nem troca de tenant. A tabela `dominios` mapeia host →
tenant; domínio próprio do cliente é só mais uma linha (fase futura).

## Entradas e como resolvem

| Entrada | Como identifica o tenant | Sem tenant |
|---|---|---|
| Painel (`/api/painel/*`) | Host registrado em `dominios` (API) ou **host da `Origin`** (`{slug}.<base>`); o tenant da requisição MUST ser o `tenant_id` do usuário autenticado | 400 `tenant_ausente` |
| Login (`POST /api/painel/login`) | Tenant do endereço; autentica só entre os usuários **desse** tenant | 400 |
| Plataforma (`/api/plataforma/*`) | Host da plataforma (`TENANCY_HOST_PLATAFORMA`); só superadmin | 404 em outro host |
| Superadmin dentro de um tenant | `X-Tenant: <slug>` explícito, só para conta com `superadmin`; auditado com `via_plataforma` | 403 |
| App do participante (`/api/app/*`) | `X-Tenant` (do `tenant.json`; o app não tem origem de navegador); host legado resolve o tenant 1 durante a transição | 400 `tenant_ausente` |
| Público embutível | Prefixo `/api/p/{tenant}/…` (slug) | 404 |
| Público legado (`lista-de-espera/{tipo}`, `feedback-patrocinador/{edicao}`, `cronograma/{token}`) | Host registrado em `dominios` (tenant 1 em `api.osertaotech.com.br`) | 404 |
| Validação de certificado (`certificados/{codigo}`) | Pelo **código** (busca sem escopo, depois fixa o tenant do certificado) | 404 |
| Comandos artisan | `--tenant=<slug>` obrigatório (exceto comandos da plataforma) | erro de uso |
| Jobs | `tenant_id` no payload, restaurado antes do `handle` | transição: tenant 1 com aviso; depois falha |

Ordem de precedência: host em `dominios` → host da `Origin` → `X-Tenant` (app e superadmin) →
prefixo de rota. Se host e cabeçalho divergirem, o **host vence** e a divergência é registrada.

## Erros

| Situação | Status | Corpo |
|---|---|---|
| Tenant inexistente | 404 | `{"message":"Não encontrado."}` (igual a "sem acesso", não revela) |
| Tenant suspenso ou encerrado | 423 | `{"message":"Este espaço está indisponível.","codigo":"tenant_indisponivel"}` |
| Sessão de um tenant usada no endereço de outro | 401 | `{"message":"Sessão expirada. Entre de novo."}` |
| Login com e-mail que só existe em outro tenant | 422 | mensagem genérica de credenciais inválidas (igual a senha errada) |
| Registro de outro tenant por id | 404 | como se não existisse |

## Sessão e CORS

- A `Origin` é validada contra `dominios` (tipos `painel` e `site`), com cache curto; origem
  desconhecida não recebe cabeçalhos CORS.
- O **nome do cookie de sessão é por tenant** (`st_{slug}_sessao`) e o domínio é o registrável
  da base; o host da origem entra nos domínios stateful do Sanctum. Dois tenants no mesmo
  navegador não sobrescrevem a sessão um do outro.
- Cookie de um tenant apresentado ao endereço de outro: 401 (o `tenant_id` do usuário não é o
  da requisição).

## Tenant por host (descoberta pela SPA)

`GET /api/tenant-por-host?host={host}` (sem autenticação, 60/min por IP). A SPA chama antes do
login para pintar a tela de entrada com a marca do tenant do subdomínio.

```json
{ "slug": "sertaotech", "nome": "Sertão Tech", "marca": { "logo_url": "…", "cor_primaria": "#A8511A", "cor_secundaria": "#3C210B", "cor_fundo": "#FBF6EA" } }
```

404 se o host não estiver em `dominios`. Devolve só marca pública, nunca contato interno nem a
lista de tenants.

## App do participante

`tenant.json` ganha `servidor.tenant`. Toda chamada `/api/app/*` envia `X-Tenant`.
`codigos_acesso` e `sessoes_participante` gravam o tenant; token de outro tenant → 401.
Limites `app-acesso` e `app-verificar` incluem o tenant na chave.
