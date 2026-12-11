# Roadmap da plataforma

Direção do painel e da api: uma plataforma de **gestão de stakeholders e
ticketeria para eventos recorrentes**. Registrado em 2026-11-26, depois do funil
de palestrantes. É uma lista de intenções ordenadas, não um compromisso de
prazo; cada item ganha especificação própria antes de ser construído.

**Fora do escopo por enquanto:** venda de ingresso e checkout de pagamento. Vão
entrar depois; o modelo de ingresso (item 2) deve nascer sem impedi-los.

**Direção de longo prazo:** virar um SaaS multi-tenant, com outros produtores
gerindo seus eventos. Hoje o único tenant é o Sertão Tech; a migração será um
trabalho próprio, e até lá o código novo evita o que a encareceria (ver a seção
"Multi-tenant" de [`ESPECIFICACAO-CADASTRO-UNICO.md`](ESPECIFICACAO-CADASTRO-UNICO.md)).

**App do participante:** o MVP (login por e-mail e certificados) está em
`participante/`, em Flutter, com um pacote por tenant escolhido no build
(`specs/002-app-participante-mvp/`). Ingresso com QR code, agenda e feedback
entram nele como módulos novos.

## Onde estamos

Funis de patrocinador e de palestrante/ministrante, inscrições com lista de
espera, participantes, certificados, e-mails, LGPD, métricas, apresentações,
feedback e orçamento. Cada módulo guarda suas próprias fichas por edição; o
elo entre eles é só o e-mail.

## Ordem sugerida

1. Cadastro único de pessoas e organizações (destrava a maior parte do resto)
2. Ingresso com QR code e check-in
3. Clonar edição e comparativo entre edições
4. Campanhas de e-mail segmentadas

## 1. Gestão de stakeholders

- **Cadastro único de pessoas e organizações.** Hoje palestrante, participante,
  patrocinador e inscrito são fichas separadas por edição. Para um evento
  recorrente o valor está no histórico ("participou em 2025, palestrou em 2026,
  a empresa patrocinou em 2027"). Quanto mais tarde vier, mais caro de migrar.
- **Linha do tempo por pessoa ou empresa:** contatos, e-mails enviados, mudanças
  de etapa e anotações. A tabela de auditoria já grava parte disso.
- **Tarefas e lembretes.** Tela "Meu dia" com o que vence hoje, por responsável.
  Há `proximo_contato` nos funis, mas nada que reúna os prazos.
- **Responsável por patrocinador.** Já existe no palestrante
  (`responsavel_id`); replicar no funil de patrocínio.

## 2. Ticketeria (sem pagamento)

- **Ingresso com QR code e credenciamento no dia:** leitor mobile, lista offline
  e presença em tempo real. Alimenta certificados e métricas.
- **Tipos de ingresso e cortesias** saindo dos funis, com cota por patrocinador.
- **Transferência de titular e segunda via.**
- **Lotação e lista de espera por sessão ou minicurso**, reaproveitando a lista
  de espera existente.

## 3. Comunicação

- **Campanhas segmentadas por funil e etapa** ("palestrantes confirmados sem
  material", "inscritos que nunca compareceram"). Depende do item 1.
- **Histórico de e-mails na ficha da pessoa.**
- **Pesquisa pós-evento ligada ao check-in** (hoje o feedback é geral).

## 4. Recorrência entre edições

- **Clonar edição:** configurações, agenda base, tipos de ingresso e funis, sem
  dados pessoais.
- **Comparativo entre edições** nas métricas: inscritos, presença, receita e
  custo.
- **Reaproveitar contatos:** "convidar de novo quem palestrou em 2026".

## 5. Finanças

- **Custo dos palestrantes no orçamento.** Cachê, deslocamento e hospedagem hoje
  não entram no resumo financeiro (decisão deliberada na primeira versão).
- **Contratos e termos assinados** (imagem, patrocínio, palestrante), com anexo
  e status. Hoje só existe a data do termo de imagem.

## 6. Plataforma

- **Permissões por edição.** Perfis e permissões por módulo já existem
  (`api/config/permissoes.php`); hoje valem para todas as edições.
- **Dashboards funcionais por perfil.** As telas existem, só com placeholder.
- **Notificações no painel** e visão de atividade recente.
- **Importação por CSV** de planilhas de edições anteriores, para acelerar o
  item 1.

## Pendências técnicas

- Remover metadados EXIF das fotos de palestrantes antes de guardar.
- Código que assume uma edição por ano (`edicoes.ano` único, rota
  `{edicao:ano}`, "edição atual = maior ano", certificados configurados por
  ano). O evento pode ter mais de uma edição no mesmo ano, e o produtor pode ter mais de um
  evento no mesmo ano.
- Telas novas (funil de palestrantes, barra lateral) foram validadas por build e
  testes, não por uso no navegador.

Outras lacunas já conhecidas estão em [`MELHORIAS-FUTURAS.md`](MELHORIAS-FUTURAS.md).
