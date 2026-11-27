import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:participante/nucleo/sessao.dart';

import '../../apoio/app_de_teste.dart';

const _sessao = Sessao(token: 'tok', email: 'ana@ex.com');

void main() {
  testWidgets('mostra carregando e depois os certificados agrupados por edição', (tester) async {
    final api = ApiFalsa({
      'GET certificados': (_) => jsonResposta({
            'data': [
              certificadoJson(codigo: 'A1', tipo: 'palestrante', titulo: 'Palestra X'),
              certificadoJson(codigo: 'A2'),
              certificadoJson(codigo: 'B1', ano: 2025, numero: '1ª', data: '2025-08-22'),
            ],
          }),
    });

    await sobeApp(tester, api: api, sessao: _sessao);

    expect(find.text('2ª edição • 2026'), findsOneWidget);
    expect(find.text('1ª edição • 2025'), findsOneWidget);
    expect(find.text('Palestra X'), findsOneWidget);
    expect(find.text('Palestrante • 8h'), findsOneWidget);
    expect(api.chamadas.single.token, 'tok');
  });

  testWidgets('lista vazia mostra a mensagem, não erro', (tester) async {
    await sobeApp(tester, api: ApiFalsa({'GET certificados': (_) => jsonResposta({'data': []})}), sessao: _sessao);

    expect(find.text('Ainda não há certificados para este e-mail.'), findsOneWidget);
  });

  testWidgets('erro mostra a mensagem e "tentar de novo" busca outra vez', (tester) async {
    var tentativas = 0;
    final api = ApiFalsa({
      'GET certificados': (_) {
        tentativas++;
        return tentativas == 1 ? jsonResposta({'message': 'x'}, 500) : jsonResposta({'data': [certificadoJson()]});
      },
    });
    await sobeApp(tester, api: api, sessao: _sessao);

    expect(find.text('Algo deu errado. Tente de novo.'), findsOneWidget);

    await tester.tap(find.text('Tentar de novo'));
    await tester.pumpAndSettle();

    expect(find.text('Participante • 8h'), findsOneWidget);
  });

  testWidgets('puxar para atualizar refaz a consulta e reflete revogação', (tester) async {
    var revogado = false;
    final api = ApiFalsa({
      'GET certificados': (_) => jsonResposta({'data': revogado ? [] : [certificadoJson()]}),
    });
    await sobeApp(tester, api: api, sessao: _sessao);
    expect(find.text('Participante • 8h'), findsOneWidget);

    revogado = true;
    await tester.fling(find.byType(ListView), const Offset(0, 400), 1000);
    await tester.pumpAndSettle();

    expect(find.text('Participante • 8h'), findsNothing);
    expect(find.text('Ainda não há certificados para este e-mail.'), findsOneWidget);
  });

  testWidgets('401 (sessão expirada ou excluída) limpa a sessão e volta ao login', (tester) async {
    final api = ApiFalsa({'GET certificados': (_) => jsonResposta({'message': 'Sessão expirada.'}, 401)});

    final container = await sobeApp(tester, api: api, sessao: _sessao);

    expect(container.read(sessaoProvider), isNull);
    expect(find.text('Seu e-mail'), findsOneWidget);
  });

  testWidgets('sair confirma, avisa a api e volta ao login', (tester) async {
    final api = ApiFalsa({
      'GET certificados': (_) => jsonResposta({'data': []}),
      'DELETE sessao': (_) => http204(),
    });
    final container = await sobeApp(tester, api: api, sessao: _sessao);

    await tester.tap(find.byTooltip('Sair'));
    await tester.pumpAndSettle();
    expect(find.text('Sair do app?'), findsOneWidget);
    await tester.tap(find.widgetWithText(FilledButton, 'Sair'));
    await tester.pumpAndSettle();

    expect(api.chamadas.any((c) => c.metodo == 'DELETE' && c.caminho == 'sessao'), isTrue);
    expect(container.read(sessaoProvider), isNull);
    expect(find.text('Seu e-mail'), findsOneWidget);
  });
}
