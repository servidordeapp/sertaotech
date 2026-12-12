import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import '../../tool/pacote.dart';
import '../apoio/raiz_falsa.dart';

void main() {
  late Directory raiz;

  setUp(() => raiz = criaRaizFalsa());
  tearDown(() => raiz.deleteSync(recursive: true));

  Map<String, dynamic> le(String slug) => jsonDecode(File('${raiz.path}/tenants/$slug/tenant.json').readAsStringSync()) as Map<String, dynamic>;
  void grava(String slug, Map<String, dynamic> json) => File('${raiz.path}/tenants/$slug/tenant.json').writeAsStringSync(jsonEncode(json));

  test('os tenants do repositório (sertaotech e exemplo) são válidos', () {
    expect(erros(valida(raiz, 'sertaotech')), isEmpty);
    expect(erros(valida(raiz, 'exemplo')), isEmpty);
    expect(listaTenants(raiz), ['exemplo', 'sertaotech']);
  });

  test('tenant inexistente lista os existentes', () {
    final problemas = valida(raiz, 'nao-existe');

    expect(problemas.single, allOf(contains('"nao-existe" não existe'), contains('exemplo, sertaotech')));
  });

  test('campo obrigatório ausente é apontado', () {
    final json = le('exemplo');
    (json['servidor'] as Map).remove('url');
    grava('exemplo', json);

    expect(valida(raiz, 'exemplo'), contains('falta "servidor.url"'));
  });

  test('servidor.tenant ausente é apontado e os tenants do repositório o têm', () {
    expect(le('sertaotech')['servidor']['tenant'], 'sertaotech');

    final json = le('exemplo');
    (json['servidor'] as Map).remove('tenant');
    grava('exemplo', json);

    expect(valida(raiz, 'exemplo'), contains('falta "servidor.tenant"'));
  });

  test('imagem ausente e ícone fora de 1024×1024 são apontados', () {
    File('${raiz.path}/tenants/exemplo/logo.png').deleteSync();
    expect(valida(raiz, 'exemplo'), contains('falta logo.png em tenants/exemplo/'));

    File('${raiz.path}/tenants/exemplo/abertura.png').copySync('${raiz.path}/tenants/exemplo/icone.png'); // 512×512
    expect(valida(raiz, 'exemplo'), contains('icone.png deve ter 1024×1024 (tem 512×512)'));

    File('${raiz.path}/tenants/exemplo/icone.png').writeAsStringSync('não sou png');
    expect(valida(raiz, 'exemplo'), contains('icone.png não é um PNG válido'));
  });

  test('módulo desconhecido é apontado', () {
    final json = le('exemplo')..['modulos'] = ['certificados', 'voos'];
    grava('exemplo', json);

    expect(valida(raiz, 'exemplo').join('|'), contains('módulo desconhecido em "modulos": voos'));
  });

  test('ids de instalação repetidos entre tenants impedem a coexistência', () {
    final json = le('exemplo');
    (json['app'] as Map)['android_application_id'] = 'br.com.osertaotech.participante';
    grava('exemplo', json);

    expect(valida(raiz, 'exemplo').join('|'), contains('"app.android_application_id" (br.com.osertaotech.participante) é igual ao do tenant "sertaotech"'));
  });

  test('id diferente do nome da pasta e fonte ainda não suportada são apontados', () {
    final json = le('exemplo')..['id'] = 'outro';
    (json['tema'] as Map)['fonte'] = 'Roboto';
    grava('exemplo', json);

    final problemas = valida(raiz, 'exemplo');
    expect(problemas, contains('"id" (outro) deve ser igual ao nome da pasta (exemplo)'));
    expect(problemas, contains('"tema.fonte" ainda não é suportada: use null'));
  });

  test('texto desconhecido só avisa, não impede o build', () {
    final json = le('exemplo');
    (json['textos'] as Map)['chave_que_nao_existe'] = 'x';
    grava('exemplo', json);

    final problemas = valida(raiz, 'exemplo');
    expect(problemas.single, startsWith('aviso:'));
    expect(erros(problemas), isEmpty);
  });
}
