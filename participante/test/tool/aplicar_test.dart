import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:participante/nucleo/tenant.dart';

import '../../tool/aplica.dart';
import '../apoio/raiz_falsa.dart';

void main() {
  late Directory raiz;

  setUp(() => raiz = criaRaizFalsa());
  tearDown(() => raiz.deleteSync(recursive: true));

  String le(String caminho) => File('${raiz.path}/$caminho').readAsStringSync();

  test('aplicar copia o pacote e escreve os arquivos nativos do tenant certo', () async {
    await aplica(raiz, 'sertaotech', nativo: false);

    expect((jsonDecode(le('assets/tenant/tenant.json')) as Map)['id'], 'sertaotech');
    expect(File('${raiz.path}/assets/tenant/logo.png').existsSync(), isTrue);
    expect(le('android/tenant.properties'), 'applicationId=br.com.osertaotech.participante\nappName=Sertão Tech\n');
    expect(le('ios/Flutter/Tenant.xcconfig'), 'PRODUCT_BUNDLE_IDENTIFIER=br.com.osertaotech.participante\nAPP_DISPLAY_NAME=Sertão Tech\n');
    expect(le('flutter_launcher_icons-tenant.yaml'), contains('tenants/sertaotech/icone.png'));
    expect(le('flutter_native_splash-tenant.yaml'), contains('#FBF6EA'));
  });

  test('trocar de tenant não deixa resquício do anterior', () async {
    await aplica(raiz, 'sertaotech', nativo: false);
    File('${raiz.path}/assets/tenant/sobra-do-outro.txt').writeAsStringSync('x');

    await aplica(raiz, 'exemplo', nativo: false);

    final tenant = Tenant.fromJson(jsonDecode(le('assets/tenant/tenant.json')) as Map<String, dynamic>);
    expect(tenant.slug, 'exemplo');
    expect(le('android/tenant.properties'), allOf(contains('br.com.exemplo.participante'), isNot(contains('sertao')), contains('Evento Exemplo')));
    expect(le('ios/Flutter/Tenant.xcconfig'), isNot(contains('osertaotech')));
    expect(File('${raiz.path}/assets/tenant/sobra-do-outro.txt').existsSync(), isFalse);
    expect(File('${raiz.path}/assets/tenant/.gitkeep').existsSync(), isTrue);
    for (final arquivo in ['assets/tenant/tenant.json', 'android/tenant.properties', 'ios/Flutter/Tenant.xcconfig', 'flutter_launcher_icons-tenant.yaml', 'flutter_native_splash-tenant.yaml']) {
      expect(le(arquivo).toLowerCase(), isNot(contains('sertão')), reason: arquivo);
      expect(le(arquivo).toLowerCase(), isNot(contains('sertaotech')), reason: arquivo);
    }
  });

  test('pacote inválido não escreve nada', () async {
    File('${raiz.path}/tenants/exemplo/icone.png').deleteSync();

    await expectLater(aplica(raiz, 'exemplo', nativo: false), throwsA(isA<TenantInvalido>()));

    expect(File('${raiz.path}/android/tenant.properties').existsSync(), isFalse);
    expect(File('${raiz.path}/assets/tenant/tenant.json').existsSync(), isFalse);
  });
}
