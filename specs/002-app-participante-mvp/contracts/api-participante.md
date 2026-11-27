# Contrato: api para o app do participante

Prefixo `/api/app`. JSON, `Accept: application/json`. Sem cookie nem CSRF; sessão por
`Authorization: Bearer <token>`. Textos de erro em português (`lang/pt_BR`). Erros de validação
no formato padrão do Laravel (`422` com `errors` por campo), que o app exibe no campo e em aviso.

## `POST /api/app/acesso`

Pede o código. Sem autenticação.

- Corpo: `{ "email": "maria@exemplo.com" }`. Validação: obrigatório, e-mail válido, até 254.
- Resposta: `202` com corpo vazio, **sempre**, exista ou não certificado para o e-mail.
- `429` se passar do limite (5 pedidos/hora por e-mail e 20/hora por IP).
- Efeito: se o e-mail tem certificado emitido não anonimizado, enfileira o envio do código.

## `POST /api/app/acesso/verificar`

Troca o código por uma sessão. Sem autenticação.

- Corpo: `{ "email", "codigo": "123456", "aceite_versao": "2026-11", "aparelho": "Pixel 8" }`.
  `aceite_versao` obrigatório; `aparelho` opcional (até 80).
- `200`: `{ "data": { "token": "…", "expira_em": "ISO-8601", "email": "maria@exemplo.com" } }`
- `422` com `errors.codigo = ["Código inválido ou expirado."]` para código errado, vencido,
  usado ou bloqueado (mesma mensagem: não revela o motivo). 5 erros bloqueiam o código.
- `429` pelo limite de tentativas por IP.

## `DELETE /api/app/sessao`

Encerra a sessão atual. Autenticado. `204`. Token inválido: `401`.

## `GET /api/app/certificados`

Autenticado. Certificados emitidos do e-mail da sessão; revogados, rascunhos, descartados e
anonimizados não entram.

```json
{
  "data": [
    {
      "codigo": "7K2M9QX4B1TD",
      "tipo": "palestrante",
      "titulo": "Palestra: Dados abertos no sertão",
      "carga_horaria": 1,
      "edicao": { "ano": 2026, "numero": "2ª", "data": "2026-10-09" },
      "emitido_em": "2026-11-20T14:00:00-03:00",
      "pdf_url": "https://…/certificados/2026/7K2M9QX4B1TD.pdf",
      "url_validacao": "https://osertaotech.com.br/certificado/validar?codigo=7K2M9QX4B1TD"
    }
  ]
}
```

Ordem: `emitido_em` decrescente. Lista vazia devolve `{"data": []}` (não é erro). Nunca devolve
outro e-mail, nem dados do painel.

## Respostas comuns

| Código | Quando |
|---|---|
| `401` | Token ausente, inválido, revogado ou inativo há mais de 90 dias; o app volta ao login |
| `422` | Validação (campo a campo) |
| `429` | Limite de taxa, com `Retry-After` |

## Isolamento

- Nenhuma rota `/api/painel/*` aceita o token do participante; nenhuma `/api/app/*` aceita o
  cookie do painel (testado nos dois sentidos).
- A resposta de `POST /api/app/acesso` é idêntica para e-mail conhecido e desconhecido
  (status, corpo e cabeçalhos).

## Testes de feature exigidos (Princípio IV)

Feliz (pedir, verificar, listar, sair); validação (e-mail, código, aceite); abuso (limite,
5 erros bloqueiam, código usado e vencido); isolamento (dois e-mails, sem vazamento); revogado e
anonimizado fora da lista; LGPD (exclusão derruba a sessão e apaga códigos); cruzamento de
guard com o painel.
