# Pesquisa e Decisões: Cadastro único de pessoas (fase 1)

Não havia `NEEDS CLARIFICATION`. As decisões abaixo vêm da leitura do código atual.

## D1. Escopo de leitura do papel
- **Decisão**: filtrar ficha, participação e busca por `User::tiposVisiveis()`, que já mapeia
  papel → tipos (`admin` tudo, `comercial` patrocinador, `curadoria` palestrante, `financeiro` nada).
- **Motivo**: reaproveita a regra que protege `inscricoes` hoje; não cria matriz nova.
- **Alternativa rejeitada**: Gate por tipo em cada bloco da ficha; duplicaria a matriz.
- **Gate novo**: `painel-pessoas` = `tiposVisiveis() !== []` (igual a `painel-inscricoes`).
  Excluir e mesclar continuam `painel-admin`.

## D2. Mapeamento fonte → tipo visível
| Fonte na ficha | Tipo |
|---|---|
| `waitlist_entries` (campo `tipo`) | o próprio `tipo` |
| `palestrantes`, certificado de palestrante | `palestrante` |
| `participantes`, certificado de participante | `participante` |
| `orcamento_receitas` | `patrocinador` (fase 3; fora agora) |
| `emails_enviados` | herdam o tipo do registro a que se referem; sem referência, só `admin` |
- **Risco**: `emails_enviados` guarda só `para` (texto). Plano: na linha do tempo, e-mail só
  aparece para `admin` até haver ligação com a origem. Evita vazar para o `comercial` um
  e-mail de palestrante.

## D3. Auditoria na linha de comando
- **Fato**: `Auditoria.user_id` é obrigatório e `registra()` exige `Request`.
  `participantes:importar` já resolve com `Auditoria::create` e um usuário.
- **Decisão**: `pessoas:consolidar` exige `--operador=<e-mail de um admin>` (ou pergunta no
  início) e grava com `Auditoria::create`, como o importador.
- **Alternativa rejeitada**: tornar `user_id` nulo; enfraquece a prova de autoria.

## D4. Mudança de etapa na linha do tempo
- **Fato**: hoje `palestrante.alterou` guarda só `#id`, sem a etapa.
- **Decisão**: quando o `status` mudar, gravar também `palestrante.etapa` com `#id etapa`. Sem
  isso a linha do tempo não tem o que mostrar. É a única mudança em módulo de origem além do
  vínculo e do perfil.

## D5. Edição, ordem e "atual"
- **Fato**: `edicoes` só tem `ano` único; `Edicao::ehAtual()` usa o maior ano (dívida
  conhecida, Princípio III).
- **Decisão**: a ficha agrupa por `edicao_id`, ordena por `ano` e `id` e nunca chama
  `ehAtual()`. Não há edição em andamento a calcular. A migração do legado não é exigida aqui:
  a funcionalidade só lê edições.
- **Limite**: com duas edições no mesmo ano o `ano` único bloqueia a criação; isso é da
  especificação futura que tocar em edições.

## D6. Foto
- **Fato**: `Palestrante::guardaFoto` já grava em `pessoas/` no disco `s3` e apaga a anterior.
- **Decisão**: mover a lógica para `Pessoa` (mesma pasta, sem arquivo a mover) e fazer o
  palestrante delegar. Exclusão LGPD apaga `pessoas.foto_caminho`.

## D7. Regra de vínculo
- **Decisão**: um único ponto (método estático em `Pessoa`; `app/Services/` não existe) aplica as três regras e
  é chamado por inscrição, palestrante, participante, certificado manual e consolidação.
- **Normalização**: e-mail em minúsculas e sem espaços; `nome_normalizado` minúsculo, sem
  acento, espaços colapsados (sem sufixo de empresa, que é da organização, fase 3).
- **Corrida**: criação concorrente do mesmo e-mail é tolerada (e-mail não é único); a regra 3
  e a mesclagem (fase 3) cobrem duplicata.

## D8. Importador de participantes
- **Decisão**: `participantes:importar` passa a chamar o vínculo ao gravar cada ingresso, para
  novos ingressos já nascerem com `pessoa_id`.

## D9. LGPD por pessoa
- **Decisão**: `show` e `destroy` aceitam `pessoa_id` opcional. Sem ele, e o e-mail tendo mais de
  uma pessoa, a resposta devolve a lista e exige a escolha (HTTP 422 com as pessoas). Com
  `pessoa_id`, age só nas fichas dessa pessoa. A pessoa é anonimizada com o padrão
  `anonimizado+{id}`. Fichas sem pessoa seguem pelo e-mail, como hoje.
- **Exportação**: o bloco da pessoa entra no JSON de `show`.

## D10. Consolidação sem tabela de decisões
- **Decisão**: a decisão fica nas pessoas criadas e em `Auditoria`; e-mail que já tem pessoa não
  é perguntado de novo. Pronta para o modo `--dry-run` e `--sem-perguntar`, que recusa rodar
  sem terminal.
