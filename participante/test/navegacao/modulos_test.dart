import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:participante/nucleo/sessao.dart';

import 'package:participante/navegacao/roteador.dart';

import '../apoio/app_de_teste.dart';

final roteadorDoTeste = roteadorProvider;

const _sessao = Sessao(token: 'tok', email: 'ana@ex.com');

ApiFalsa _api() => ApiFalsa({'GET certificados': (_) => jsonResposta({'data': []})});

void main() {
  testWidgets('com um módulo só (certificados) não há barra de abas e o exemplo não existe', (tester) async {
    await sobeApp(tester, api: _api(), sessao: _sessao);

    expect(find.byType(NavigationBar), findsNothing);
    expect(find.text('Meus certificados'), findsOneWidget);
    expect(find.text('Exemplo'), findsNothing);
  });

  testWidgets('módulo ligado no tenant aparece na barra e abre; os outros seguem iguais', (tester) async {
    await sobeApp(
      tester,
      api: _api(),
      sessao: _sessao,
      tenant: tenantDeTeste(modulos: ['certificados', 'exemplo-modulo']),
    );

    expect(find.byType(NavigationBar), findsOneWidget);
    expect(find.text('Exemplo'), findsOneWidget);

    await tester.tap(find.text('Exemplo'));
    await tester.pumpAndSettle();
    expect(find.text('Módulo de exemplo'), findsOneWidget);

    await tester.tap(find.text('Meus certificados').last);
    await tester.pumpAndSettle();
    expect(find.text('Ainda não há certificados para este e-mail.'), findsOneWidget);
  });

  testWidgets('módulo desligado não tem nem rota: só o login e o que está ligado existem', (tester) async {
    final container = await sobeApp(tester, api: _api(), sessao: _sessao, tenant: tenantDeTeste(modulos: ['certificados']));
    final roteador = container.read(roteadorDoTeste);

    roteador.go('/exemplo');
    await tester.pumpAndSettle();

    expect(find.text('Módulo de exemplo'), findsNothing);
  });

  testWidgets('tenant sem nenhum módulo ligado abre uma tela vazia, sem erro', (tester) async {
    await sobeApp(tester, api: _api(), sessao: _sessao, tenant: tenantDeTeste(modulos: []));

    expect(find.text('Nenhum módulo ligado.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
