# Quickstart de Validação: Cadastro único de pessoas (fase 1)

Pré-requisito: ambiente Sail ativo; comandos dentro do container `api`.

1. **Qualidade**: rodar Pint, PHPStan nível 10 e a suíte Pest (`composer quality`). Esperado: tudo verde.
2. **Migrations**: rodar `php artisan migrate`. Esperado: tabela `pessoas` e `pessoa_id` nas quatro
   tabelas; avisar na entrega "rodar as migrations de pessoas".
3. **Consolidação em simulação**: `php artisan pessoas:consolidar --operador=<admin> --dry-run`.
   Esperado: perguntas para e-mails com mais de um nome, resumo no fim, nada gravado.
4. **Consolidação real**, depois **segunda execução**: a segunda não faz perguntas nem cria pessoa.
5. **Ficha**: como `admin`, buscar uma pessoa que foi palestrante e participante e abrir a ficha.
   Esperado: uma linha por edição e linha do tempo.
6. **Papéis**: repetir como `comercial`, `curadoria` (só o seu tipo) e `financeiro` (negado).
7. **LGPD**: com dois cadastros no mesmo e-mail, excluir um e conferir que o outro permanece.
8. **Foto**: trocar e remover a foto; o arquivo some do bucket.

Os cenários detalhados estão em [spec.md](spec.md); os endpoints em [contracts/painel-pessoas.md](contracts/painel-pessoas.md).
