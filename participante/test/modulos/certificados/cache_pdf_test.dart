import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:participante/modulos/certificados/cache_pdf.dart';
import 'package:participante/modulos/certificados/modelo_certificado.dart';
import 'package:participante/nucleo/cliente_api.dart';

import '../../apoio/app_de_teste.dart';

void main() {
  late Directory pasta;
  final certificado = ModeloCertificado.fromJson(certificadoJson(codigo: 'ABC'));

  setUp(() => pasta = Directory.systemTemp.createTempSync('cache_pdf'));
  tearDown(() => pasta.deleteSync(recursive: true));

  test('baixa uma vez e reaproveita o cache depois', () async {
    var downloads = 0;
    final cache = CachePdf(
      pasta: pasta,
      cliente: MockClient((_) async {
        downloads++;
        return http.Response('%PDF-1.4 conteudo', 200);
      }),
    );

    final primeiro = await cache.obtem(certificado);
    final segundo = await cache.obtem(certificado);

    expect(downloads, 1);
    expect(segundo.path, primeiro.path);
    expect(primeiro.readAsStringSync(), '%PDF-1.4 conteudo');
    expect(cache.temEmCache(certificado), isTrue);
  });

  test('download com falha não deixa arquivo no cache', () async {
    final cache = CachePdf(pasta: pasta, cliente: MockClient((_) async => http.Response('', 500)));

    await expectLater(cache.obtem(certificado), throwsA(isA<ErroDeApi>()));

    expect(cache.temEmCache(certificado), isFalse);
    expect(Directory('${pasta.path}/certificados').existsSync() ? Directory('${pasta.path}/certificados').listSync() : [], isEmpty);
  });

  test('sem conexão e sem cache dá erro de conexão; com cache abre mesmo sem internet', () async {
    final semRede = MockClient((_) async => throw const SocketException('sem rede'));
    final semCache = CachePdf(pasta: pasta, cliente: semRede);

    await expectLater(semCache.obtem(certificado), throwsA(isA<ErroDeApi>().having((e) => e.semConexao, 'semConexao', isTrue)));

    await CachePdf(pasta: pasta, cliente: MockClient((_) async => http.Response('pdf', 200))).obtem(certificado);
    expect((await semCache.obtem(certificado)).existsSync(), isTrue);
  });
}
