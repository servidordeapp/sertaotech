# Guia de validação: Multi-tenancy da plataforma

**Spec**: [spec.md](spec.md) | **Contratos**: [contracts/](contracts/)

Roteiro para provar, fase a fase, que a funcionalidade funciona. Todos os comandos rodam
no container `api` (`docker compose exec api …`). Sem código de implementação aqui.

## Pré-requisitos

- `docker compose up` com `api`, `mysql`, `painel` e `site`.
- Cópia da produção (dump) restaurada em um banco local `sertaotech_copia` para o ensaio da
  migração (fase 2).
- Constituição emendada para 2.0.0 (tarefa T001).

## 1. Qualidade (a cada fase)

```text
./vendor/bin/pint --test
./vendor/bin/phpstan analyse
./vendor/bin/pest
```

Esperado: tudo verde. O hook do husky roda o mesmo.

## 2. Isolamento (História 1, CS-001)

```text
./vendor/bin/pest --filter=Isolamento
./vendor/bin/pest --filter=ArquiteturaDeTenant
```

Esperado: o teste de rotas passa com dois tenants (mesmo e-mail, mesmo ano, mesmo nome de
perfil); o de arquitetura falha ao se remover a trait de qualquer modelo de negócio.

Manual: dois navegadores, um por tenant, mesmo e-mail inscrito; reenviar o formulário no
tenant A e conferir que o registro do tenant B não mudou (cenário 1.1).

## 3. Migração do Sertão Tech (História 2, CS-002 a CS-004)

Ensaio na cópia da produção. Restaurar o backup do bucket num banco **local** (nunca apontar o
`.env` para a produção), com o banco no esquema **de antes** da spec (`migrate` até a migration
`2026_12_11_130000`) e só depois rodar os passos abaixo:

```text
docker compose exec api php artisan backup:restaurar [backup/backup-AAAA-MM-DD_HH-MM-SS.csv] --force
```


```text
php artisan migrate                                  # expandir (colunas nuláveis, tabelas novas)
php artisan tenancy:migrar-sertaotech --dry-run      # relatório sem gravar
php artisan tenancy:migrar-sertaotech                # preencher (idempotente; pode repetir)
php artisan tenancy:verificar                        # contagens e linhas sem dono
php artisan migrate                                  # contrair (NOT NULL, únicos compostos)
```

Esperado em `tenancy:verificar`: contagem por tabela igual à anterior, `sem dono = 0`,
amostra de 20 certificados com `codigo` e `pdf_sha256` idênticos, 4 hosts em `dominios`.

Manual: abrir `https://painel.osertaotech.com.br` (ou o local equivalente) com um usuário de
cada perfil: mesmo login, mesmas telas, mesma marca. Validar um código de certificado antigo
no site. Enviar inscrição pelo formulário do site durante o *backfill* e conferir que ficou
com dono.

Retorno (ensaiar uma vez): restaurar o dump e repetir a partir do passo 1.

## 4. Criar um tenant (História 3, CS-005)

```text
php artisan painel:usuario --superadmin     # cria um superadmin (comando da plataforma)
```

Painel → Plataforma → Novo tenant (nome, slug, administrador). Esperado: e-mail de convite
com a marca do tenant (log do Mailpit), tenant com perfis, catálogos e textos de modelo,
tempo total menor que 15 minutos. Suspender o tenant e conferir 423 no painel e no
formulário público.

## 5. Edições (História 4, CS-006)

No tenant novo: criar evento e duas edições no mesmo ano; alternar no seletor; conferir
dashboards, listas e `?edicao=` por edição, e que "hoje/vencido" usam o fuso da edição.
Encerrar uma edição e tentar alterar como não administrador (esperado: recusa).

## 6. Acesso (História 5)

Criar a mesma pessoa (mesmo e-mail) nos tenants A e B, com perfis e senhas diferentes. Entrar em
`a.<base>` com a senha do A (entra) e com a do B (falha com mensagem genérica); idem em
`b.<base>`. No mesmo navegador, logar nos dois e conferir que as sessões não se sobrescrevem
(cookies por tenant) e que o cookie do A enviado ao endereço do B responde 401. Recuperação de senha: pedir no endereço do A (resposta igual para e-mail
inexistente), abrir o link do e-mail no subdomínio do A, redefinir, conferir que o link não
serve duas vezes e que a sessão antiga caiu. Último
administrador: remoção e rebaixamento recusados. Superadmin: entra só no endereço da
plataforma; agir num tenant exige `X-Tenant` e grava auditoria `via_plataforma`.

## 7. Marca, textos e certificados (História 6, CS-010)

Nos dois tenants: enviar inscrição, aviso de certificado e emitir um certificado. Comparar
assunto, cabeçalho, remetente, links e PDF. Publicar nova versão do texto de consentimento e
conferir que aceites antigos continuam ligados à versão anterior. Alterar a marca e
conferir que um certificado já emitido não muda.

Varredura de marca fixa (CS-007):

```text
./vendor/bin/pest --filter=SemMarcaFixa
```

## 8. Catálogos (História 7)

Tenant B: renomear uma etapa do funil de patrocínio, remover uma trilha em uso (esperado:
exige destino) e mudar o preço de uma cota numa edição. Conferir que o tenant A não mudou e
que validações e telas do B usam os novos valores.

## 9. Operação (História 8, CS-008, CS-009)

```text
php artisan tinker   # (só para preparar dados de teste: esgotar a cota do tenant A)
```

Esperado: tenant B continua enviando e-mail; arquivo enviado pelo A está em `t/{id}/…`;
exportação do B (painel → Configurações → Exportar) gera ZIP (CSV e JSON por tabela, manifesto
com SHA-256, lista de arquivos) sem nenhuma linha do A, em menos de 1 hora, com registro na
auditoria. Em LGPD, consultar um e-mail e exportar os dados do titular (JSON): só do tenant.

## 10. App do participante

```text
cd participante && ./tool/build.sh sertaotech run
```

Esperado: login e certificados funcionam (cabeçalho `X-Tenant: sertaotech`). Com um segundo
pacote de tenant de teste, o código de acesso de um tenant não abre o outro (RF-010).
