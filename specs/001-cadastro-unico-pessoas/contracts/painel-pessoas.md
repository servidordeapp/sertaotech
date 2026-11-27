# Contrato: endpoints do painel (cookie de sessão Sanctum)

Todos sob `/api/painel`, `auth:sanctum`. Erros de validação: 422 no formato padrão do Laravel.

| Método e rota | Gate | Resposta |
|---|---|---|
| `GET pessoas?busca=&pagina=` | `painel-pessoas` | lista paginada: `id`, `nome`, `email`, `empresa`, `papeis[]` (só tipos visíveis) |
| `GET pessoas/{pessoa}` | `painel-pessoas` | ficha: `perfil`, `nomes_usados[]`, `participacoes[]` (uma por edição: `edicao_id`, `ano`, `tipos[]`, `situacao`, `origem`), `linha_do_tempo[]` (`quando`, `tipo`, `descricao`), `sem_pessoa` (contagem, só `admin`) |
| `PATCH pessoas/{pessoa}` | `painel-pessoas` e papel dono do tipo | grava perfil; audita `pessoa.alterou` |
| `POST pessoas/{pessoa}/foto` | idem | grava foto; audita `pessoa.foto` |
| `DELETE pessoas/{pessoa}/foto` | idem | remove foto; audita `pessoa.removeu-foto` |
| `GET lgpd?email=&pessoa_id=` | `painel-admin` | estendido: bloco `pessoa`; vários candidatos → 422 com `pessoas[]` |
| `DELETE lgpd` (`email`, `pessoa_id`) | `painel-admin` | anonimiza a pessoa e suas fichas; resumo por tabela |

Regras:
- Papel que não vê um tipo não recebe o item, nem a contagem dele.
- `financeiro`: 403 em tudo de `pessoas`.
- Perfil só editável por quem vê algum tipo da pessoa; `admin` sempre.
- Registro anonimizado nunca aparece na busca.

Comando de console (não é endpoint): `php artisan pessoas:consolidar --operador=<email> [--dry-run] [--sem-perguntar]`.
