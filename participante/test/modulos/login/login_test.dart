import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:participante/nucleo/sessao.dart';

import '../../apoio/app_de_teste.dart';

ApiFalsa apiDeLogin({int statusVerificar = 200, Map<String, dynamic>? erroCodigo}) => ApiFalsa({
      'POST acesso': (_) => jsonResposta({}, 202),
      'POST acesso/verificar': (c) => statusVerificar == 200
          ? jsonResposta({'data': {'token': 'tok-123', 'email': c.corpo!['email'], 'expira_em': '2027-02-01T00:00:00Z'}})
          : jsonResposta(erroCodigo ?? {'message': 'x', 'errors': {'codigo': ['Código inválido ou expirado.']}}, statusVerificar),
      'GET certificados': (_) => jsonResposta({'data': []}),
    });

Future<void> pecaCodigo(WidgetTester tester, String email) async {
  await tester.enterText(find.byType(TextField), email);
  await tester.tap(find.text('Enviar código'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('sem sessão o app abre no login, com os textos do tenant', (tester) async {
    await sobeApp(tester, api: apiDeLogin());

    expect(find.text('Bem-vindo, teste.'), findsOneWidget);
    expect(find.text('Seu e-mail'), findsOneWidget);
  });

  testWidgets('e-mail inválido mostra o erro no campo e em aviso, sem chamar a api', (tester) async {
    final api = apiDeLogin();
    await sobeApp(tester, api: api);

    await pecaCodigo(tester, 'isso-nao-e-email');

    expect(find.text('Informe um e-mail válido.'), findsNWidgets(2)); // campo + SnackBar
    expect(api.chamadas, isEmpty);
  });

  testWidgets('e-mail válido pede o código (normalizado) e vai para a tela do código', (tester) async {
    final api = apiDeLogin();
    await sobeApp(tester, api: api);

    await pecaCodigo(tester, '  Ana@Ex.com ');

    expect(api.chamadas.single.caminho, 'acesso');
    expect(api.chamadas.single.corpo, {'email': 'ana@ex.com'});
    expect(find.text('Código de 6 dígitos'), findsOneWidget);
  });

  testWidgets('código com menos de 6 dígitos e sem aceite não chega à api', (tester) async {
    final api = apiDeLogin();
    await sobeApp(tester, api: api);
    await pecaCodigo(tester, 'ana@ex.com');
    api.chamadas.clear();

    await tester.enterText(find.byType(TextField), '123');
    await tester.tap(find.text('Entrar'));
    await tester.pumpAndSettle();
    expect(find.text('Informe os 6 dígitos do código.'), findsNWidgets(2));

    await tester.enterText(find.byType(TextField), '123456');
    await tester.tap(find.text('Entrar'));
    await tester.pumpAndSettle();
    expect(find.text('Aceite a política de privacidade para entrar.'), findsWidgets);
    expect(api.chamadas, isEmpty);
  });

  testWidgets('código errado mostra a mensagem da api no campo e em aviso', (tester) async {
    final api = apiDeLogin(statusVerificar: 422);
    await sobeApp(tester, api: api);
    await pecaCodigo(tester, 'ana@ex.com');

    await tester.enterText(find.byType(TextField), '000000');
    await tester.tap(find.byType(CheckboxListTile));
    await tester.tap(find.text('Entrar'));
    await tester.pumpAndSettle();

    expect(find.text('Código inválido ou expirado.'), findsNWidgets(2));
  });

  testWidgets('sucesso grava a sessão (com a versão do aceite) e vai à lista', (tester) async {
    final api = apiDeLogin();
    final container = await sobeApp(tester, api: api);
    await pecaCodigo(tester, 'ana@ex.com');

    await tester.enterText(find.byType(TextField), '123456');
    await tester.tap(find.byType(CheckboxListTile));
    await tester.tap(find.text('Entrar'));
    await tester.pumpAndSettle();

    final verificar = api.chamadas.firstWhere((c) => c.caminho == 'acesso/verificar');
    expect(verificar.corpo!['aceite_versao'], 'v-teste');
    expect(verificar.corpo!['codigo'], '123456');
    expect(container.read(sessaoProvider)?.token, 'tok-123');
    expect(find.text('Meus certificados'), findsOneWidget);
    expect(api.chamadas.last.token, 'tok-123');
  });

  testWidgets('sem internet no pedido do código mostra aviso claro', (tester) async {
    await sobeApp(tester, api: ApiFalsa({})); // sem rotas: 404 genérico

    await pecaCodigo(tester, 'ana@ex.com');

    expect(find.text('sem rota'), findsWidgets); // mensagem da api passa; o erro não é silencioso
  });

  testWidgets('fonte a 200% não estoura o layout do login', (tester) async {
    tester.platformDispatcher.textScaleFactorTestValue = 2.0;
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    tester.view.physicalSize = const Size(360, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await sobeApp(tester, api: apiDeLogin());

    expect(tester.takeException(), isNull);
  });

  testWidgets('o login tem rótulos para leitor de tela', (tester) async {
    final semantica = tester.ensureSemantics();
    await sobeApp(tester, api: apiDeLogin());

    expect(find.bySemanticsLabel('App Teste'), findsOneWidget);
    expect(find.bySemanticsLabel('Seu e-mail'), findsOneWidget);
    semantica.dispose();
  });
}

// Silencia o aviso de import não usado quando só `Sessao` é referida por tipo.
// ignore: unused_element
const _ = Sessao;
