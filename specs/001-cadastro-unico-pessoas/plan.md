# Plano de Implementação: Cadastro único de pessoas (fase 1)

**Branch**: `001-cadastro-unico-pessoas` | **Data**: 2026-11-26 | **Spec**: [spec.md](spec.md)

**Insumo**: `docs/ESPECIFICACAO-CADASTRO-UNICO.md`

## Resumo

Criar a entidade `pessoas` (global ao sistema), vincular por e-mail as fichas existentes
(lista de espera, palestrantes, participantes, certificados), passar o perfil para a pessoa,
oferecer ficha consolidada e busca com filtro por papel, consolidar o legado por um comando
interativo e idempotente, e estender o `LgpdController` para localizar por pessoa. Os módulos
atuais continuam donos dos seus dados; a ficha só lê.

## Contexto Técnico

**Linguagem/Versão**: PHP 8.5, Laravel 13 (api); Vue 3 + PrimeVue + Vite (painel)

**Dependências principais**: as existentes; nenhuma dependência nova

**Armazenamento**: MySQL (produção e teste); fotos no disco `s3`, pasta `pessoas/`

**Testes**: Pest (feature), Pint, PHPStan/Larastan nível 10, no container `api`

**Plataforma alvo**: api Laravel em hospedagem compartilhada (deploy FTP + SSH); painel SPA

**Tipo de projeto**: aplicação web (api + painel)

**Metas de desempenho**: busca e ficha abrem em menos de 2 s com a base atual (centenas de
pessoas); sem exigência de escala maior

**Restrições**: migrations compatíveis com o MySQL de produção; sem GD ou extensão extra nos
testes; erros de validação no campo e em toast

**Escala/Escopo**: ~361 e-mails distintos hoje, ~60 com nomes diferentes; 4 papéis

## Constitution Check

*GATE: passa antes da Fase 0; reavaliado após a Fase 1.*

- [x] I. LGPD: `pessoas` entra no `LgpdController` (consulta, anonimização, exportação) e nos testes dele; consentimento continua em `waitlist_entries`; foto da pessoa sai do bucket na exclusão
- [x] II. Papéis: Gate na api; ficha e busca filtram por `User::tiposVisiveis()`; `financeiro` sem acesso; teste por papel em todo endpoint novo
- [x] III. Edições: ficha agrupa por edição (id), sem agrupar por ano nem usar `ehAtual()`; mutações via `Auditoria::registra`; certificados mantêm cópia congelada; não depende da migração do legado de ano único (ver Research D8)
- [x] IV. Qualidade: testes de feature (feliz, validação, permissão, edição fechada onde houver edição); sem dependência de extensão ausente
- [x] V. YAGNI: reaproveita `Palestrante::guardaFoto`, `Auditoria`, `LgpdController`, `tiposVisiveis()`; sem tabela de decisões, sem pacote novo, sem pasta nova
- [x] VI. Produção: migrations só com `dateTime`/`timestamp` independentes e `nullOnDelete`; entrega avisa "rodar as migrations X e Y"; arquivos no `s3`
- [x] VII. Interface: textos em português; erro no campo e em toast; ficha responsiva (abas no rodapé, barra lateral)
- [x] VIII. Multi-tenant: dono por ficha → edição → evento; um único ponto de escopo (`Pessoa::escopoDoPainel`); nada de "Sertão Tech" na lógica; fotos em `pessoas/` (prefixo derivável depois); spec traz o quadro "o que muda com tenants"

**Pós-Fase 1**: sem violações. A Tabela de Complexidade está vazia.

## Estrutura do Projeto

### Documentação (esta funcionalidade)

```text
specs/001-cadastro-unico-pessoas/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/painel-pessoas.md
└── tasks.md          # criado por /speckit-tasks
```

### Código-fonte (raiz do repositório)

```text
api/
├── app/
│   ├── Models/Pessoa.php                          # novo; escopo, regra de vínculo (única), nomes usados
│   ├── Models/{WaitlistEntry,Palestrante,Participante,Certificado}.php  # relação pessoa()
│   ├── Http/Controllers/Painel/PessoasController.php   # busca, ficha, perfil, foto
│   ├── Http/Controllers/Painel/LgpdController.php      # estendido
│   ├── Http/Controllers/Painel/PalestrantesController.php  # grava perfil na pessoa
│   ├── Http/Controllers/WaitlistController.php         # vincula na inscrição
│   └── Console/Commands/PessoasConsolidar.php          # pessoas:consolidar
├── database/migrations/                           # tabela pessoas + pessoa_id nas 4 tabelas
├── lang/pt_BR/                                    # mensagens
└── tests/Feature/{PainelPessoasTest,PessoasConsolidarTest,VinculoDePessoaTest,PainelLgpdTest}.php
painel/
└── src/                                           # telas Pessoas (busca) e Ficha; formulário do palestrante
```

**Decisão de estrutura**: usa as pastas existentes (`api/`, `painel/`). `app/Services/` não
existe, então a regra de vínculo é método estático em `Pessoa` (Princípio V, sem pasta nova).

## Tabela de Complexidade

*Sem violações a justificar.*
