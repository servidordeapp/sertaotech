import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:participante/modulos/certificados/certificados_modulo.dart';
import 'package:participante/nucleo/sessao.dart';

import '../../apoio/app_de_teste.dart';

const _sessao = Sessao(token: 'tok', email: 'ana@ex.com');

void main() {
  late List<(String, String)> compartilhados;
  late List<String> copiados;
  late bool semRede;

  setUp(() {
    compartilhados = [];
    copiados = [];
    semRede = false;
  });

  Future<void> abre(WidgetTester tester, {Directory? cache}) async {
    final api = ApiFalsa({'GET certificados': (_) => jsonResposta({'data': [certificadoJson(codigo: 'ST26-X', titulo: 'Palestra X', tipo: 'palestrante')]})});
    final pdf = MockClient((_) async {
      if (semRede) throw const SocketException('sem rede');
      return http.Response('%PDF', 200);
    });
    final pasta = cache ?? Directory.systemTemp.createTempSync('detalhe');

    final apiCliente = api.cliente;
    await sobeApp(tester, sessao: _sessao, pasta: pasta, cliente: MockClient((pedido) async {
      return pedido.url.host == 'arquivos.invalid' ? pdf.get(pedido.url) : http.Response.fromStream(await apiCliente.send(http.Request(pedido.method, pedido.url)..headers.addAll(pedido.headers)));
    }), extras: [
      compartilhadorProvider.overrideWithValue((caminho, nome) async => compartilhados.add((caminho, nome))),
      copiadorProvider.overrideWithValue((texto) async => copiados.add(texto)),
    ]);
    await tester.tap(find.text('Palestra X'));
    await tester.pumpAndSettle();
  }

  testWidgets('mostra os dados e o PDF, e compartilha o arquivo', (tester) async {
    await abre(tester);

    expect(find.textContaining('Carga horária: 8h\nST26-X'), findsOneWidget);
    expect(find.textContaining('PDF em'), findsOneWidget);

    await tester.tap(find.text('Compartilhar ou salvar'));
    await tester.pumpAndSettle();

    expect(compartilhados.single.$1, endsWith('ST26-X.pdf'));
  });

  testWidgets('copia o código e o link de validação, avisando a pessoa', (tester) async {
    await abre(tester);

    await tester.tap(find.text('Copiar código'));
    await tester.pumpAndSettle();
    expect(find.text('Código copiado.'), findsOneWidget);
    await tester.pump(const Duration(seconds: 5)); // o aviso sai de cima do botão
    await tester.pumpAndSettle();

    await tester.tap(find.text('Copiar link de validação'));
    await tester.pumpAndSettle();

    expect(copiados, ['ST26-X', 'https://teste.invalid/validar?codigo=ST26-X']);
  });

  testWidgets('sem internet e nunca aberto: explica que precisa de conexão uma vez', (tester) async {
    semRede = true;
    await abre(tester);

    expect(find.textContaining('Abra este certificado com internet'), findsOneWidget);
    expect(find.text('Compartilhar ou salvar'), findsOneWidget);
    final botao = tester.widget<ButtonStyleButton>(find.ancestor(of: find.text('Compartilhar ou salvar'), matching: find.byWidgetPredicate((w) => w is ButtonStyleButton)));
    expect(botao.onPressed, isNull);
  });

  testWidgets('sem internet, mas já aberto antes: abre do cache', (tester) async {
    final pasta = Directory.systemTemp.createTempSync('detalhe_cache');
    File('${pasta.path}/certificados/ST26-X.pdf')
      ..createSync(recursive: true)
      ..writeAsStringSync('%PDF antigo');
    semRede = true;

    await abre(tester, cache: pasta);

    expect(find.textContaining('PDF em'), findsOneWidget);
    expect(find.textContaining('Abra este certificado com internet'), findsNothing);
  });
}
