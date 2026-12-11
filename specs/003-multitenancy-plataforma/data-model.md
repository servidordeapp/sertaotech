# Modelo de dados: Multi-tenancy da plataforma

**Spec**: [spec.md](spec.md) | **Decisões**: [research.md](research.md)

Convenções: `tenant_id` é `unsignedBigInteger`, `FK → tenants.id restrictOnDelete`, indexado.
Chaves únicas compostas começam pelo `tenant_id`. `dateTime` (nunca `timestamp` após
`timestamp`) por compatibilidade com o MySQL de produção.

## 1. Tabelas novas

### `tenants`

| Coluna | Tipo | Notas |
|---|---|---|
| id | id | |
| slug | string(40) único | `[a-z0-9-]`, imutável depois de criado |
| nome | string(120) | nome de exibição |
| tipo_pessoa | string(2) | `pf` (CPF) ou `pj` (CNPJ); padrão `pj` |
| razao_social | string null | entidade legal / emissor; nome completo do titular quando `pf` |
| documento | text null, cifrado | CPF ou CNPJ, só dígitos. Vai ao gateway de pagamento no KYC. Cifrado em repouso (`encrypted`): sem busca nem único por ele |
| responsavel_nome | string null | assina certificados quando a edição não define |
| encarregado_nome, encarregado_email | string null | LGPD |
| situacao | string(12) | `ativo`, `suspenso`, `encerrado` |
| fuso | string(40) | padrão `America/Sao_Paulo` |
| prefixo_certificado | string(6) | tenant 1 = `ST` |
| email_remetente_nome, email_remetente_endereco | string null | |
| emails_aviso | json | substitui `MAIL_ADMINS` |
| limite_email_diario | unsignedInteger null | `null` = padrão da plataforma |
| modulos | json | módulos ligados (todos por padrão) |
| marca | json | `{logo_caminho, cor_primaria, cor_secundaria, cor_fundo, contato_whatsapp, instagram, site, rodape}` |
| encerrado_em | dateTime null | |
| timestamps | | |

### `dominios`

`id`, `tenant_id` (nulo = endereço da plataforma), `host` (string, **único global**), `tipo`
(`api`, `painel`, `site`, `plataforma`), `principal` (bool). Criar tenant registra
`{slug}.<base>` (painel e API). Tenant 1 recebe `api.osertaotech.com.br`,
`painel.osertaotech.com.br`, `osertaotech.com.br` e `www.osertaotech.com.br`. Domínio próprio
do cliente (fase futura) é só mais uma linha.

### `eventos`

`id`, `tenant_id`, `slug` (único por tenant), `nome`, `descricao` null, timestamps.
Único `(tenant_id, slug)`.

### `convites`

`tenant_id`, `email`, `perfil_id`, `token_hash` (único), `expira_em`, `aceito_em` null,
`convidado_por` (user). Aceitar cria o usuário no `tenant_id` do convite.

### `redefinicoes_senha`

`tenant_id` (nulo = superadmin), `email`, `token_hash` (único), `expira_em` (60 min),
`usada_em` null, `created_at`. Substitui o uso de `password_reset_tokens` (chave só por
e-mail, que misturaria contas iguais de tenants diferentes); a tabela padrão do Laravel
fica sem uso.

### `perfil_tipos_inscricao`

`perfil_id`, `tipo` (chave do catálogo `tipo_inscricao`). Substitui as permissões
`inscricoes.tipo.*`.

### `catalogo_itens`

| Coluna | Tipo | Notas |
|---|---|---|
| tenant_id | FK | |
| edicao_id | FK null | só para `cota` (preço por edição) |
| catalogo | string(30) | `etapa_patrocinio`, `etapa_palestrante`, `trilha`, `formato`, `categoria_despesa`, `tipo_certificado`, `tipo_inscricao`, `cota` |
| chave | string(60) | a mesma gravada nas fichas (`prospeccao`, `robotica`…) |
| rotulo | string(120) | |
| ordem | unsignedSmallInteger | |
| ativo | bool | desativar em vez de apagar quando em uso |
| meta | json null | `{contratada, saida, confirmada, encerrada, preco_centavos}` |

Único `(tenant_id, catalogo, chave, edicao_id)`. Regra: item em uso só sai com destino
(RF-028), validada na aplicação.

### `formularios_captura`

`tenant_id`, `edicao_id` null, `tipo` (chave de `tipo_inscricao`), `campos` json (nome,
rótulo, tipo, obrigatório, opções), `ativo`. Único `(tenant_id, edicao_id, tipo)`.

### `textos_legais`

`tenant_id`, `tipo` (`consentimento`, `compartilhamento`, `privacidade`), `versao`,
`conteudo`, `finalidade`, `publicado_em`. Único `(tenant_id, tipo, versao)`. Depois de
publicado, imutável (regra de modelo, como `Certificado`).

### `modelos_email`

`tenant_id`, `chave`, `assunto`, `corpo`, timestamps. Único `(tenant_id, chave)`. Sem linha,
vale o padrão da plataforma.

### `certificado_modelos`

`tenant_id`, `edicao_id`, `dados` json (edição por extenso, data, local, responsável,
parceiros, cargas, atividades com horário, cor de destaque, caminhos de logos e
assinatura), timestamps. Único `(tenant_id, edicao_id)`.

### `cupom_papel`

`tenant_id`, `cupom`, `papel` (chave de `tipo_certificado`: `palestrante`, `organizacao`…).
Único `(tenant_id, cupom)`. Substitui `Certificado::TIPO_DO_CUPOM` e
`Participante::CUPONS_DA_EQUIPE`.

### `exportacoes`

`tenant_id`, `user_id`, `situacao` (`pendente`, `pronta`, `expirada`, `falhou`), `caminho`
null, `manifesto` json null, `expira_em` null, timestamps. Exportação de titular não grava
tabela: é resposta direta com `Auditoria`.

## 2. Tabelas existentes

### Com `tenant_id` direto (nulável na expansão, `NOT NULL` na contração)

`edicoes`, `pessoas`, `waitlist_entries`, `participantes`, `palestrantes`, `slots`,
`ideias`, `ideia_votos`, `ideia_comentarios`, `orcamento_receitas`, `orcamento_despesas`,
`certificados`, `feedbacks_patrocinadores`, `avisos_certificado`, `auditorias`,
`emails_enviados`, `codigos_acesso`, `sessoes_participante`, `perfis`, `users`.

`NOT NULL` ao contrair em todas, **exceto** `users` e `auditorias`: ali `tenant_id` nulo
significa "plataforma" (superadmin e ação da plataforma).

`ideia_votos` e `ideia_comentarios` herdam pela ideia, mas ganham a coluna pelo mesmo
motivo da D2.

### Fora do escopo de tenant (globais)

`permissoes`, `perfil_permissao` (catálogo; liga a perfil que já tem tenant),
`perfil_user` (o perfil e o usuário carregam o tenant; a aplicação garante que são o mesmo),
`jobs`, `job_batches`, `failed_jobs`, `cache`,
`cache_locks`, `sessions`, `password_reset_tokens`, `migrations`.

### Mudanças de coluna

| Tabela | Mudança |
|---|---|
| `edicoes` | `+evento_id`, `slug`, `nome`, `numero`, `inicio`, `fim`, `local`, `cidade`, `uf`, `fuso`, `capacidade`, `situacao`. `ano` deixa de ser único. Único `(evento_id, slug)`. Mantém `token_cronograma` (único) e as metas. Backfill: `slug = ano` |
| `waitlist_entries` | `+tenant_id`, `+edicao_id` null, `+texto_legal_id` null. Único `(tipo, email)` → `(tenant_id, edicao_id, tipo, email)` |
| `users` | `+tenant_id` (nulo = superadmin), `+superadmin` bool; e-mail único global → único `(tenant_id, email)`; remove `papel`. Superadmin único por e-mail validado na aplicação (MySQL permite vários `NULL`) |
| `perfis` | `+tenant_id`, `+eh_admin` bool. Único `nome` → `(tenant_id, nome)`. Backfill: `eh_admin = (nome = 'admin')` |
| `auditorias` | `+tenant_id` null (ação da plataforma), `+via_plataforma` bool |
| `emails_enviados` | `+tenant_id`, `+edicao_id` null; índice `(tenant_id, enviado_em)` |
| `codigos_acesso`, `sessoes_participante` | `+tenant_id`; índice `(tenant_id, email)` |
| `certificados` | sem mudança de colunas além de `tenant_id`; `codigo` segue único global |
| `participantes` | único `(edicao_id, ingresso)` mantém |
| `pessoas` | `+tenant_id`; índice `(tenant_id, email, nome_normalizado)`; **sem** único (decisão da spec 001) |

## 3. Relações

```text
Tenant 1─* Evento 1─* Edição 1─* (Participante, Palestrante, Slot, Ideia, Receita,
                                   Despesa, Certificado, FeedbackPatrocinador, AvisoCertificado)
Tenant 1─* Pessoa 1─* (WaitlistEntry, Participante, Palestrante, Certificado)
Tenant 1─* Perfil *─* Permissão (catálogo global);  Perfil *─* User (via perfil_user)
Tenant 1─* User   (superadmin: sem tenant)
Tenant 1─* (Domínio, CatalogoItem, FormularioCaptura, TextoLegal, ModeloEmail,
            CertificadoModelo, CupomPapel, Exportação, Auditoria, EmailEnviado)
```

Invariante (testada): `filho.tenant_id = filho.edicao.tenant_id = edicao.evento.tenant_id`.

## 4. Estados

- **Tenant**: `ativo → suspenso → ativo`; `ativo|suspenso → encerrado` (terminal; dados
  retidos pelo prazo contratual e depois apagados).
- **Convite**: `pendente → aceito` ou `pendente → expirado`.
- **Usuário**: `ativo → removido` (apaga a conta; histórico na auditoria impede apagar quem tem
  registros, como hoje em `UsuariosController`).
- **Edição**: `planejada → aberta → encerrada` (encerrada = somente leitura, exceto
  administrador).
- **Texto legal**: `rascunho → publicado` (imutável).
- **Exportação**: `pendente → pronta → expirada`.

## 5. Plano de dados da migração do Sertão Tech

1. `tenants`: 1 linha (slug `sertaotech`, prefixo `ST`, fuso `America/Fortaleza`, emissor
   dos `.env` `CERTIFICADO_*`, marca atual).
2. `eventos`: "Sertão Tech". `edicoes`: 2025, 2026, 2027 com `slug` = ano, datas e local
   vindos de `config/certificados.php` e do conteúdo do site (2025: 22/08/2025 Uninassau;
   2026: 09/10/2026 UFDPar; 2027: 15 e 16/10/2027 UFDPar).
3. `dominios`: os quatro hosts legados.
4. `perfis` (admin, comercial, curadoria, financeiro) com `tenant_id = 1`, `eh_admin`;
   `perfil_tipos_inscricao` a partir das permissões `inscricoes.tipo.*` existentes; essas
   permissões saem de `permissoes`.
5. `catalogo_itens` a partir de cada constante PHP (mesmas chaves) e `COTAS` do
   `painel/src/orcamento.js` (2026 e 2027).
6. `textos_legais`: `lgpd-2027-v1` e `compartilhamento-2027-v1` (texto copiado do site);
   `waitlist_entries.texto_legal_id` ligado pela versão já gravada em `lgpd_versao`.
7. `certificado_modelos` para 2025 e 2026 a partir de `config/certificados.php`;
   `cupom_papel`: `PALESTRANTE → palestrante`, `ORGANIZACAO → organizacao`.
8. `modelos_email`: nenhum; vale o padrão da plataforma com a marca do tenant 1.
9. `tenant_id = 1` em todas as tabelas da seção 2, **inclusive todos os `users` atuais**. O
   superadmin da plataforma é criado à parte (`painel:usuario --superadmin`).
10. Verificação: contagens por tabela antes e depois; `COUNT(*) WHERE tenant_id IS NULL = 0`;
    amostra de certificados (`codigo`, `pdf_sha256`) idêntica.
