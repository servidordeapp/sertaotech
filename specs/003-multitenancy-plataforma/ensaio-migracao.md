# Ensaio da migração (T028)

Feito em 2026-12-11 no banco local `sertaotech_copia` (dump de produção, esquema até
`2026_12_11_130000`), apontando só o `DB_DATABASE` do comando, nunca a produção.

| Passo | Resultado |
|---|---|
| `tenancy:verificar --gravar` | contagens e amostra de 20 certificados gravadas |
| `migrate` (expandir) | 3 migrations, ~3 s |
| `tenancy:migrar-sertaotech --dry-run` | nada gravado; relatório com todas as linhas "sem dono" |
| `tenancy:migrar-sertaotech` | ~1 s; 0 linhas sem dono em todas as 20 tabelas |
| `tenancy:verificar --antes` | OK: contagens iguais, amostra de certificados idêntica (`codigo`, `pdf_sha256`), 4 hosts em `dominios`, invariantes ok |
| 2ª rodada do preenchimento | idempotente, mesma saída, verificação OK |
| Retorno (restaurar o dump e repetir tudo) | OK, mesmo resultado |

Volumes: 372 pessoas, 424 participantes, 494 certificados, 415 e-mails enviados, 402 auditorias, 2 usuários.

Fica para depois (fases seguintes): contração (`NOT NULL`, únicos compostos), `perfil_tipos_inscricao`,
`catalogo_itens`, `textos_legais` e `certificado_modelos`, que dependem de tabelas que ainda não existem.
Marca do tenant 1 (`marca`) fica vazia até a fase de marca (US6).
