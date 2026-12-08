<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Sertão Tech {{ $ano }} — Cronograma</title>
    <style>
        :root { --tinta: #3b2412; --suave: #7a5a3c; --areia: #f5ead0; --cartao: #fbf6ea; --linha: #d9c9a6; --ambar: #c98a1b; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 2rem 1rem 3rem; font: 16px/1.4 system-ui, sans-serif; color: var(--tinta); background: var(--areia); }
        main { max-width: 90rem; margin: 0 auto; }
        h1 { margin: 0 0 .25rem; font-size: 1.75rem; }
        .sub { margin: 0 0 1.5rem; color: var(--suave); font-size: .875rem; }
        h2 { margin: 2rem 0 .75rem; font-size: 1.25rem; }
        .grade { display: grid; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); gap: 1rem; align-items: start; }
        h3 { margin: 0 0 .5rem; font-size: 1rem; }
        .slot { margin-bottom: .5rem; padding: .625rem .75rem; background: var(--cartao); border: 1.5px solid var(--linha); border-radius: .5rem; break-inside: avoid; }
        .slot--livre { background: transparent; border-style: dashed; }
        .slot--incerto { border-style: dashed; border-color: var(--ambar); }
        .hora, .trilha, .detalhe, .livre { display: block; font-size: .8125rem; color: var(--suave); }
        .titulo { display: block; font-weight: 600; }
        .vazio { padding: 2rem; text-align: center; color: var(--suave); border: 1.5px dashed var(--linha); border-radius: .5rem; }
        @media print { body { padding: 0; background: #fff; } h2 { break-after: avoid; } }
    </style>
</head>
<body>
<main>
    <h1>Sertão Tech {{ $ano }} — Cronograma</h1>
    <p class="sub">Programação em construção, atualizada pela organização. Última alteração: {{ $atualizadoEm }}.</p>

    @forelse ($dias as $dia => $locais)
        <h2>{{ \Illuminate\Support\Carbon::parse($dia)->format('d/m/Y') }}</h2>
        <div class="grade">
            @foreach ($locais as $local => $slots)
                <section>
                    <h3>{{ $local }}</h3>
                    @foreach ($slots as $slot)
                        <div class="slot slot--{{ $slot['estado'] }}">
                            <span class="hora">{{ $slot['hora'] }}</span>
                            @if ($slot['trilha'])<span class="trilha">{{ $slot['trilha'] }}</span>@endif
                            @if ($slot['titulo'])
                                <strong class="titulo">{{ $slot['titulo'] }}</strong>
                                @if ($slot['detalhe'])<span class="detalhe">{{ $slot['detalhe'] }}</span>@endif
                            @else
                                <span class="livre">Livre</span>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endforeach
        </div>
    @empty
        <p class="vazio">O cronograma ainda não foi publicado.</p>
    @endforelse
</main>
</body>
</html>
