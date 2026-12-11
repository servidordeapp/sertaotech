# Plano de Implementação: Multi-tenancy da plataforma

**Branch**: `003-multitenancy-plataforma` | **Data**: 2026-12-11 | **Spec**: [spec.md](spec.md)

**Insumo**: `docs/ANALISE-MULTITENANT.md`

## Resumo

Adaptar o projeto existente (não criar outro) para operar vários produtores em banco único:
entidades tenant, evento e edição; `tenant_id` direto nas tabelas de negócio com escopo
global que **lança exceção sem tenant**; resolução de tenant por subdomínio (host e origem), cabeçalho e prefixo
de rota; contexto de tenant na fila, nos comandos e no armazenamento; usuários e perfis por
tenant com superadmin; marca, textos legais, e-mails e certificados como dado; catálogos
configuráveis a partir de um modelo padrão; e migração do Sertão Tech como tenant 1 em
três tempos (expandir → preencher → contrair), com o sistema no ar. O primeiro tenant não
percebe mudança porque os hosts legados continuam resolvendo para ele.

## Contexto Técnico

**Linguagem/Versão**: PHP 8.5, Laravel 13 (api); Vue 3 + PrimeVue + Vite (painel); Dart/Flutter (app, só o cabeçalho de tenant)

**Dependências principais**: as existentes; **nenhuma dependência nova** (ver Research D1)

**Armazenamento**: MySQL (produção e teste), banco único; arquivos no disco `s3` (R2), agora sob `t/{tenant_id}/`

**Testes**: Pest (feature, arquitetura), Pint, PHPStan/Larastan nível 10, no container `api`; testes do app Flutter para o cabeçalho

**Plataforma alvo**: api Laravel em hospedagem compartilhada (deploy FTP + SSH, cron a cada minuto); painel SPA na Vercel; site Astro na Vercel (inalterado)

**Tipo de projeto**: aplicação web (api + painel) + app móvel

**Metas de desempenho**: o escopo por coluna não pode piorar o painel perceptivelmente com a base atual (milhares de linhas); migração com no máximo 5 min de indisponibilidade somados (CS-004); exportação de um tenant em até 1 h

**Restrições**: migrations compatíveis com o MySQL de produção (`dateTime`, sem `timestamp` após `timestamp`); sem GD nos testes; `queue:work --stop-when-empty` único no cron; erro de validação no campo e em toast; texto em português

**Escala/Escopo**: 1 tenant hoje, metas de 5 a 20 nos primeiros meses; 19 modelos, ~98 rotas (35 com `{edicao:ano}`), 91 `::query()`, 24 `DB::table()`; 8 histórias, 37 requisitos

## Constitution Check

*GATE: passa antes da Fase 0; reavaliado após a Fase 1.*

- [ ] I. LGPD: as tabelas novas com dado pessoal (`users` por tenant, `convites`, `exportacoes`) e as existentes entram no `LgpdController`, agora por tenant (controlador = tenant); consentimento aponta para `texto_legal_id` com versão; arquivos saem do bucket por prefixo e por caminho
- [ ] II. Papéis: Gate na api; perfil e permissão por tenant; `eh_admin` explícito; superadmin separado e auditado; teste por papel em todo endpoint novo
- [ ] III. Edições: edição por `slug`, várias por ano, "atual" por data; `Auditoria::registra` em toda mutação; certificado emitido imutável (PDF e `sha256` guardados); **paga a dívida do ano único** (`edicoes.ano`, `{edicao:ano}`, certificados por ano)
- [ ] IV. Qualidade: testes de feature (feliz, validação, permissão, edição encerrada), de arquitetura e de isolamento por rota; Pint, PHPStan 10, Pest
- [ ] V. YAGNI: código próprio mínimo, sem pacote; **uma** tabela de catálogos; só os catálogos de D7; sem plano comercial, sem domínio próprio, sem restauração por tenant
- [ ] VI. Produção: expandir → preencher → contrair, cada passo com aviso "rodar a migration X"; `dateTime`; arquivos no `s3`
- [ ] VII. Interface: textos em português; erro no campo e toast; telas novas (Plataforma, Configurações) no celular e no desktop
- [ ] VIII. Isolamento entre Tenants (constituição 2.0.0): trait e escopo que falha sem tenant, teste de arquitetura e de isolamento por rota, unicidades por tenant, arquivos em `t/{id}/`

**Resultado da Fase 0**: a constituição foi emendada para 2.0.0 em 2026-12-11 (Research D18):
o Princípio VIII passou de "preparar sem construir" para "Isolamento entre Tenants". Sem desvio.

**Pós-Fase 1**: o desenho atende I a VII sem desvio. Este plano cumpre o VIII emendado (trait, teste de arquitetura, prefixo `t/`,
unicidades por tenant). Itens abertos para o responsável antes do primeiro cliente
externo: política do superadmin (LGPD) e domínio próprio do cliente (fora do escopo).

## Estrutura do Projeto

### Documentação (esta funcionalidade)

```text
specs/003-multitenancy-plataforma/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── resolucao-de-tenant.md
│   └── api-painel.md
├── checklists/requirements.md
└── tasks.md            # gerado por /speckit-tasks
```

### Código-fonte (raiz do repositório)

```text
api/
├── app/
│   ├── Tenancy/                       # NOVO: TenantAtual, TenantScope, PertenceAoTenant,
│   │                                  #   ResolveTenant (middleware), ContextoDeFila, Marca
│   ├── Models/                        # + Tenant, Evento, Dominio, CatalogoItem, FormularioCaptura,
│   │                                  #   TextoLegal, ModeloEmail, CertificadoModelo, CupomPapel,
│   │                                  #   Exportacao; trait nos 19 existentes
│   ├── Http/Controllers/
│   │   ├── Plataforma/                # NOVO: TenantsController
│   │   ├── Painel/                    # + Eventos, Edicoes, Marca, TextosLegais, ModelosEmail,
│   │   │                              #   Catalogos, Formularios, CertificadoModelos, CuponsEquipe,
│   │   │                              #   Exportacoes, Convites; ajustes nos existentes
│   │   └── Publico/                   # NOVO: TenantPorHost, FormularioPublico
│   ├── Console/Commands/              # + TenancyMigrarSertaoTech, TenancyVerificar; --tenant nos demais
│   ├── Jobs/                          # + GeraExportacao; ajustes de tenant em Backup/Emite/Avisa
│   └── Mail/                          # layout e assuntos por Marca e ModeloEmail
├── config/                            # + tenancy.php; certificados.php e permissoes.php enxutos
├── database/
│   ├── migrations/                    # expandir; contrair (separadas); sem dado de cliente
│   ├── factories/                     # + Tenant, Evento, Edicao; demais criam o próprio tenant
│   └── seeders/                       # ModeloDeTenantSeeder (perfis, catálogos, textos padrão)
├── resources/views/                   # mail/layout e certificados/padrao parametrizados
├── routes/                            # api.php (+ /plataforma, /p/{tenant}), console.php
└── tests/                             # Feature/Isolamento*, Arquitetura/, helpers comTenant()

painel/src/                            # marca em runtime (login por subdomínio, sem seletor), telas de
                                       #   Plataforma e Configurações, catálogos vindos da API
participante/                          # X-Tenant no ClienteApi e servidor.tenant no tenant.json
site/                                  # (sem mudança obrigatória; consome /p/{tenant}/formularios depois)
docs/                                  # MELHORIAS-FUTURAS.md (links temporários, domínio próprio)
```

**Decisão de estrutura**: manter api + painel + participante como hoje. Única pasta nova:
`api/app/Tenancy/`, que concentra o mecanismo (Constituição V: estrutura existente
preservada; a pasta nova é o núcleo da funcionalidade).

## Fases de entrega

> As fases abaixo são passos de implantação. As "Fases" de `tasks.md` são outra numeração (por história); a ligação está na coluna Histórias.

Cada fase é implantável sozinha. P1 = fases 0 a 3; sem elas não há segundo cliente.

| Fase | Entrega | Histórias | Implantação |
|---|---|---|---|
| 0 | Emenda da constituição 2.0.0; templates conferidos | — | só documentos |
| 1 | **Expandir**: tabelas novas, `tenant_id` nulável, `TenantAtual`, trait e escopo, contexto de fila, resolução por host legado, `TENANCY_MODO=transicao`, testes de arquitetura | 1 (parcial) | 1 migration; zero mudança visível |
| 2 | **Preencher**: comando de migração do tenant 1, `tenancy:verificar`, código grava `tenant_id`, edição por `slug` (tenant 1 = ano), perfis por tenant, `eh_admin` | 2 | ensaio em cópia; rodar comando; verificar |
| 3 | **Contrair** + isolamento completo: `NOT NULL`, únicos compostos, fim do modo transição, endpoints públicos e app com tenant, `X-Tenant`, CORS/sessão dinâmicos, teste de isolamento por rota, superadmin e criação de tenant | 1, 3 | 2ª migration; aviso de passo sem volta fácil |
| 4 | Edições e acesso: CRUD de evento e edição, fuso por edição, perfis por tenant, tipos de inscrição por perfil (o login por tenant, o aceite de convite e a recuperação de senha entram já na fase 3) | 4, 5 | painel + api |
| 5 | Marca, textos legais, e-mail e certificados como dado; formulário de captura por tenant; varredura sem marca fixa | 6 | api + painel; site opcional |
| 6 | Catálogos configuráveis e modelo padrão; cotas e preços por edição; telas de configuração | 7 | api + painel |
| 7 | Operação: prefixo `t/` nos arquivos, cota de e-mail por tenant, exportação, Sentry com tag, documentação de operação | 8 | api |

O CRM/pipeline pode começar após a fase 3 (já nasce com `tenant_id`), em paralelo às fases 4 a 7.

## Rastreabilidade (requisito → fase)

| Requisitos | Fase |
|---|---|
| RF-001 a 003, 005, 007 | 1 |
| RF-034 a 036 | 2 e 3 |
| RF-004, 006, 008 a 011, 016, 016A, 018, 019 | 3 |
| RF-012 a 017, 019, 020 | 4 |
| RF-021 a 025, 032 | 5 |
| RF-026 a 028 | 6 |
| RF-029 a 031, 033 | 7 |
| RF-037 | 0 |

## Complexity Tracking

| Violação / complexidade | Por quê é necessária | Alternativa mais simples rejeitada porque |
|---|---|---|
| `tenant_id` direto em ~19 tabelas, inclusive filhas de `edicoes` | Escopo global sem `JOIN`; cobre `DB::table`/`insertOrIgnore` e tabelas sem edição | Só `edicao_id` deixaria `pessoas`, `waitlist_entries`, `users`, `auditorias` e `emails_enviados` sem dono |
| Pasta nova `api/app/Tenancy/` | Isola o mecanismo e o torna testável | Espalhar nos models duplicaria a regra em 19 lugares |
| Tabela genérica `catalogo_itens` | Substitui 8 constantes duplicadas em PHP e JS | 8 tabelas e 8 telas quase iguais |
| Expandir → preencher → contrair | Migração com o sistema no ar e retorno por fase | Migração única exigiria janela de manutenção e não tem retorno |
| Resolução por quatro meios (host, origem, cabeçalho, prefixo) | Host legado mantém site/painel/app atuais; origem serve a SPA por subdomínio; cabeçalho serve o app e o superadmin; prefixo serve a `<form>` HTML | Só um deles quebra o Sertão Tech ou o formulário embutido |
| Escape `semTenant` (certificado por código, rotinas da plataforma) | Validação pública não conhece o tenant de antemão; backup é global | Nenhum: é a exceção explícita, única e testada |
