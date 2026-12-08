<?php

declare(strict_types=1);

/*
 * O que vai impresso em cada edição. Edição nova ganha uma entrada aqui e um
 * modelo Blade. Edição sem entrada não prepara certificado.
 * `responsavel` (opcional) sobrescreve o emissor.responsavel na assinatura.
 *
 * Atividades com o mesmo `horario` aconteceram ao mesmo tempo: o certificado
 * recusa as duas juntas.
 */
return [
    // Texto, não imagem: trocar de responsável não pede arte nova, e nenhuma
    // assinatura real entra no git.
    'emissor' => [
        'responsavel'  => env('CERTIFICADO_RESPONSAVEL'),
        'razao_social' => env('CERTIFICADO_RAZAO_SOCIAL'),
        'cnpj'         => env('CERTIFICADO_CNPJ'),
    ],

    // O QR Code do PDF abre a validação, e o botão do e-mail abre a página do
    // certificado, as duas com ?codigo= preenchido. Em dev, apontar para o Astro local.
    'url_validacao' => env('CERTIFICADO_URL_VALIDACAO', 'https://osertaotech.com.br/certificado/validar'),
    'url_pagina'    => env('CERTIFICADO_URL_PAGINA', 'https://osertaotech.com.br/certificado'),

    'edicoes' => [
        2025 => [
            'edicao' => '1ª',
            'data'   => '2025-08-22',
            // Vai no meio da frase: "realizada em 22 de agosto de 2025, na ...".
            'local' => 'na Uninassau, em Parnaíba - PI',
            // Quem assina em 2025 não é o responsável do .env.
            'responsavel'       => 'Bruno dos Santos Oliveira',
            'carga_evento'      => 4,
            'carga_organizacao' => 4,
            'atividades'        => [],
        ],
        2026 => [
            'edicao' => '2ª',
            'data'   => '2026-10-09',
            'local'  => 'na Universidade Federal do Delta do Parnaíba (UFDPar), em Parnaíba - PI',
            // Em "Realização", ao lado de PHP Women Piauí. Em 2025 a UFDPar não era parceira.
            'parceria_ufdpar'   => true,
            'carga_evento'      => 8,
            'carga_organizacao' => 18,
            // Fonte: grade de site/src/pages/2026/index.astro.
            'atividades' => [
                'minicurso-cardinal' => [
                    'nome'          => 'Cardinal — um simulador de mundos para desenvolvedores de jogos',
                    'ministrante'   => 'Germano Gomes',
                    'carga_horaria' => 2,
                    'horario'       => '15:00-17:00',
                ],
                'minicurso-freelancer' => [
                    'nome'          => 'O Kit do Freelancer Ágil: MVP do zero com Laravel, Flutter, Cockpit e IA',
                    'ministrante'   => 'Rodrigo Castro',
                    'carga_horaria' => 2,
                    'horario'       => '15:00-17:00',
                ],
            ],
        ],
    ],
];
