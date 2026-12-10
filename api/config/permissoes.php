<?php

declare(strict_types=1);

/*
 * Fonte única de permissões e perfis iniciais. O seeder (PerfisPermissoesSeeder)
 * monta o banco a partir daqui.
 *
 * - `permissoes`: chave => descrição. A chave é `modulo.acao` e é o que o código
 *   consome (`can:modulo.acao` nas rotas, `pode('modulo.acao')` no painel).
 *   Permissão nova entra aqui junto com a feature e é semeada no deploy; a que
 *   sair daqui é apagada do banco (e some de todo perfil).
 * - `perfis`: só o ponto de partida. Perfil já existente nunca é sobrescrito, para
 *   o deploy não desfazer o que o admin ajustou na tela. O `admin` é protegido e
 *   passa por cima de qualquer permissão, então não lista nenhuma.
 */
return [
    'permissoes' => [
        'inscricoes.ver'               => 'Ver e exportar a lista de inscrições',
        'inscricoes.tipo.participante' => 'Inscrições: enxergar tipo participante',
        'inscricoes.tipo.palestrante'  => 'Inscrições: enxergar tipo palestrante',
        'inscricoes.tipo.patrocinador' => 'Inscrições: enxergar tipo patrocinador',
        'metricas.ver'                 => 'Ver as métricas das inscrições',
        'pessoas.ver'                  => 'Buscar pessoas e abrir a ficha',
        'pessoas.gerir'                => 'Editar a ficha e a foto de pessoas',
        'palestrantes.ver'             => 'Ver o funil de palestrantes',
        'palestrantes.gerir'           => 'Criar, editar e apagar palestrantes (e ser responsável por uma ficha)',
        'ideias.ver'                   => 'Ver o backlog de ideias',
        'ideias.gerir'                 => 'Criar, editar, votar e comentar ideias',
        'cronograma.ver'               => 'Ver o cronograma',
        'cronograma.gerir'             => 'Montar o cronograma e o link público',
        'feedbacks.ver'                => 'Ver o feedback dos patrocinadores',
        'receitas.ver'                 => 'Ver receitas e a lista de espera de patrocínio',
        'receitas.gerir'               => 'Lançar e editar receitas',
        'orcamento.ver'                => 'Ver o resumo do orçamento (saldo e margem)',
        'despesas.ver'                 => 'Ver despesas',
        'despesas.gerir'               => 'Lançar e editar despesas',
        'participantes.ver'            => 'Ver os participantes de uma edição',
        'certificados.ver'             => 'Ver certificados',
        'certificados.gerir'           => 'Emitir, avisar, revogar e editar certificados',
        'emails.ver'                   => 'Ver o log de e-mails enviados',
        'lgpd.ver'                     => 'Consultar dados de titular e a auditoria',
        'lgpd.gerir'                   => 'Anonimizar dados de titular (LGPD)',
    ],

    'perfis' => [
        'admin' => [
            'descricao'  => 'Acesso total e gestão de perfis e usuários. Protegido.',
            'permissoes' => [],
        ],
        'comercial' => [
            'descricao'  => 'Funil de patrocínio.',
            'permissoes' => [
                'inscricoes.ver', 'inscricoes.tipo.patrocinador', 'metricas.ver',
                'pessoas.ver', 'pessoas.gerir', 'feedbacks.ver', 'receitas.ver', 'receitas.gerir',
            ],
        ],
        'curadoria' => [
            'descricao'  => 'Funil de palestrantes, ideias e cronograma.',
            'permissoes' => [
                'inscricoes.ver', 'inscricoes.tipo.palestrante', 'metricas.ver',
                'pessoas.ver', 'pessoas.gerir', 'palestrantes.ver', 'palestrantes.gerir',
                'ideias.ver', 'ideias.gerir', 'cronograma.ver', 'cronograma.gerir',
            ],
        ],
        'financeiro' => [
            'descricao'  => 'Orçamento: receitas e despesas. Não vê dado pessoal de inscrito.',
            'permissoes' => [
                'receitas.ver', 'receitas.gerir', 'orcamento.ver', 'despesas.ver', 'despesas.gerir',
            ],
        ],
    ],
];
