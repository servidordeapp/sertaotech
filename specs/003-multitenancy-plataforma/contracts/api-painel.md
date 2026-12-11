# Contrato: endpoints novos e alterados

**Spec**: [spec.md](../spec.md) | todos sob `/api`, JSON, erros de validação no padrão Laravel
(`422 {message, errors}`), textos em português. Permissão por Gate; toda mutação grava
`Auditoria::registra`. Rotas do painel exigem `X-Tenant` válido (ver
[resolucao-de-tenant.md](resolucao-de-tenant.md)).

## Plataforma (superadmin, Gate `plataforma`, só no host da plataforma, sem `X-Tenant`)

| Método e caminho | Função | RF |
|---|---|---|
| `GET /plataforma/tenants` | Lista tenants com situação e contagens | 18 |
| `POST /plataforma/tenants` | Cria tenant: `{nome, slug, tipo_pessoa (`pf`|`pj`), razao_social?, documento? (CPF ou CNPJ, validado pelo dígito conforme o tipo), admin_nome, admin_email}`; registra `{slug}.<base>` em `dominios`, aplica o modelo padrão e envia convite ao administrador (link no subdomínio) | 19, 27 |
| `POST /plataforma/tenants/{tenant}/dominios` | **Fase futura** (domínio próprio); não implementar agora | — |
| `PATCH /plataforma/tenants/{tenant}` | Edita dados e `situacao` (`ativo`, `suspenso`, `encerrado`) | 11 |
| `GET /plataforma/tenants/{tenant}/exportacoes` | Exportações do tenant | 31 |

## Sessão e acesso

| Método e caminho | Função |
|---|---|
| `POST /painel/login` | Tenant do endereço; credencial só vale nesse tenant. Resposta traz o usuário, `tenant` e `marca` |
| `GET /painel/me` (alterado) | Acrescenta `tenant: {slug, nome, marca, modulos}`, `superadmin`, `perfis` e `permissoes` do próprio tenant. **Sem lista de tenants e sem troca de tenant** |
| `GET/POST/PATCH/DELETE /painel/usuarios` (alterado) | Só usuários do próprio tenant; e-mail único por tenant; `POST` convida por e-mail (link no subdomínio do tenant) |
| `POST /painel/convites/{token}/aceitar` | Define senha e cria a conta no tenant do convite (rota pública, token de uso único) |
| `POST /painel/esqueci-senha` | `{email}`; resposta idêntica exista ou não a conta; envia e-mail com a marca do tenant e link `https://{slug}.<base>/redefinir-senha?token=…`; limite por tenant e IP. No host da plataforma, vale para o superadmin |
| `POST /painel/redefinir-senha` | `{token, senha, senha_confirmation}`; token de uso único, expira em 60 min; encerra as sessões da conta |
| `GET/POST/PATCH/DELETE /painel/perfis` (alterado) | Perfis do tenant; `eh_admin` não editável; último administrador não pode ser removido nem rebaixado; corpo inclui `tipos_inscricao: [chave]` |

## Marca e configuração do tenant (`painel-admin`)

| Método e caminho | Função | RF |
|---|---|---|
| `GET/PUT /painel/configuracoes/marca` | Nome, logo (upload), cores, contato, redes, remetente, e-mails de aviso, fuso, prefixo de certificado | 21, 22 |
| `GET/POST /painel/configuracoes/textos-legais` | Lista versões; `POST` publica nova versão (imutável) | 23 |
| `GET/PUT /painel/configuracoes/modelos-email/{chave}` | Lê (com padrão da plataforma) e sobrescreve assunto e corpo; variáveis validadas | 22 |
| `POST /painel/configuracoes/exportacoes` / `GET …/{id}` | Gera e consulta a exportação completa do tenant (ZIP com CSV e JSON por tabela, `manifesto.json` com SHA-256, lista de arquivos); URL temporária e curta; `Auditoria` | 31 |
| `GET /painel/lgpd/exportar?email=` | Exportação do titular (portabilidade e acesso, LGPD art. 18): JSON estruturado com tudo do tenant sobre o e-mail; permissão `lgpd.ver`; `Auditoria` `lgpd.exportacao` | 31A |

## Eventos e edições

| Método e caminho | Função | RF |
|---|---|---|
| `GET /painel/eventos`, `POST`, `PATCH /painel/eventos/{evento}` | CRUD de evento | 12 |
| `GET /painel/edicoes` (alterado) | `[{slug, nome, numero, inicio, fim, local, cidade, uf, fuso, situacao, atual}]`; `atual` por evento | 12, 14 |
| `POST /painel/edicoes`, `PATCH /painel/edicoes/{edicao:slug}` | Cria/edita; `slug` único por evento; encerrada só admin | 12, 13 |
| `POST /painel/edicoes/{edicao:slug}/encerrar` | Marca encerrada | 14 |
| `PUT /painel/edicoes/{edicao:slug}/metas` (alterado) | Rota por `slug` | 13 |

Todas as 35 rotas `{edicao:ano}` passam a `{edicao:slug}` com binding no escopo do tenant.
Para o tenant 1, `slug = ano` ("2027"), então as URLs do painel não mudam.

## Catálogos e formulários (`painel-admin`)

| Método e caminho | Função | RF |
|---|---|---|
| `GET /painel/catalogos` | Todos os catálogos do tenant (para o painel renderizar listas e rótulos), com `meta` | 26 |
| `PUT /painel/catalogos/{catalogo}` | Substitui a lista (ordem, rótulo, ativo, meta). Item em uso removido exige `mover_para: {chave_antiga: chave_nova}` | 26, 28 |
| `GET/PUT /painel/catalogos/cota/{edicao:slug}` | Cotas e preços da edição | 26 |
| `GET/PUT /painel/formularios/{tipo}` | Campos e opções do formulário de captura | 26 |
| `GET/PUT /painel/certificados/modelo/{edicao:slug}` | Dados do modelo de certificado da edição | 24 |
| `GET/PUT /painel/cupons-equipe` | Mapeamento cupom → papel | 24 |

## Públicos

| Método e caminho | Mudança |
|---|---|
| `POST /p/{tenant}/lista-de-espera/{tipo}` (novo) e `POST /lista-de-espera/{tipo}` (legado, por host) | Valida pelos campos do `formularios_captura` do tenant; exige `texto_legal_id` publicado; unicidade `(tenant, edição, tipo, e-mail)` |
| `GET /p/{tenant}/formularios/{tipo}` (novo) | Campos, opções e textos legais vigentes, para o site renderizar o formulário |
| `POST /p/{tenant}/feedback-patrocinador/{edicao:slug}` e legado `…/{edicao:ano}` | Lista de patrocinadores da edição vem do banco; legado resolve por host |
| `GET /certificados/{codigo}` (alterado) | Resposta inclui `marca` do tenant dono; formato antigo e novo do código |
| `GET /cronograma/{token}` | Sem mudança de contrato; view recebe marca do tenant |
| `GET /tenant-por-host` (novo) | Ver [resolucao-de-tenant.md](resolucao-de-tenant.md) |

## Alterações transversais (sem novo endpoint)

- `GET /painel/inscricoes`, `/metricas`, `/pessoas`, `/emails`, `/auditorias`,
  `/lgpd/*`, `/dashboard/*`, `/orcamento/*`, `/palestrantes/*`, `/ideias/*`,
  `/cronograma/*`, `/certificados/*`, `/participantes/*`: mesmos contratos, agora
  automaticamente restritos ao tenant ativo.
- Permissões `inscricoes.tipo.*` removidas de `GET /painel/permissoes`; `tipos_inscricao` do
  perfil as substitui. `GET /painel/me` devolve `tipos_visiveis`.
- Resposta de edição, certificado e e-mail passa a trazer `fuso`/`marca` onde hoje há
  valores fixos.
