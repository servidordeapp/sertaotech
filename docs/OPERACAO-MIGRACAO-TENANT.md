# Operação: migração para multi-tenancy

Roteiro para dar dono (tenant 1, Sertão Tech) a todos os dados. Spec: `specs/003-multitenancy-plataforma`.
Comandos rodam no container `api` (`docker compose exec api …`).

## Antes de tudo

1. Backup do dia confirmado no bucket (`backup/backup-AAAA-MM-DD_….csv`) e `APP_KEY` guardada fora do servidor.
2. Ensaio feito na cópia (`specs/003-multitenancy-plataforma/ensaio-migracao.md`).
3. Gravar o estado de antes (contagens e amostra de 20 certificados), **antes** da migration:

```text
php artisan tenancy:verificar --gravar=antes.json
```

## Passos

| # | Passo | Comando | Retorno se der errado |
|---|---|---|---|
| 1 | **Expandir**: colunas nuláveis e tabelas novas. `TENANCY_ESCOPO=false`. | `php artisan migrate` | Código novo funciona sem dono. Reverter o deploy; as colunas novas não atrapalham o código velho. |
| 2 | **Preencher**: cria tenant 1, evento, edições, domínios e dá dono a tudo. | `php artisan tenancy:migrar-sertaotech --dry-run`, depois sem `--dry-run` | Idempotente: corrigir e rodar de novo. Nada é apagado. |
| 3 | **Verificar** | `php artisan tenancy:verificar --antes=antes.json` | Sai com erro se houver linha sem dono, contagem diferente, filho de outro tenant, amostra de certificado diferente ou host legado faltando. |
| 4 | Repetir o passo 2 e 3 logo antes de ligar o escopo (pega inscrição que entrou no meio). | | |
| 5 | **Ligar o escopo**: `TENANCY_ESCOPO=true`. Avisar os 2 usuários e encerrar todas as sessões (login não é mantido). Cronometrar a indisponibilidade. | | Voltar `TENANCY_ESCOPO=false`. |
| 6 | **Contrair**: `NOT NULL` e únicos compostos (fase 4 da spec). | `php artisan migrate` | ⚠️ **Sem volta fácil.** Só com backup do dia e ensaio na cópia. O retorno é restaurar o backup (`backup:restaurar`) num esquema anterior à contração. |

## Observações

- Durante o passo 2, requisições pelo host do Sertão Tech (ou por host desconhecido, em modo `transicao`) já
  gravam com `tenant_id`. Job enfileirado antes da migração roda como tenant 1 com aviso no log.
- `TENANCY_MODO=transicao` fica até o passo 6; depois, `normal` (host desconhecido vira 404, job sem tenant falha).
- `tenancy:verificar --gravar` e `--antes` só leem; nada é alterado.
- Em produção, o passo 1 e o 2 só rodam com confirmação do responsável (constituição, Princípio VI).
