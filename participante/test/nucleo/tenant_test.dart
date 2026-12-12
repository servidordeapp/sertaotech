import 'package:flutter_test/flutter_test.dart';
import 'package:participante/modulos/ids.dart';
import 'package:participante/modulos/registro.dart';
import 'package:participante/nucleo/cliente_api.dart';
import 'package:participante/nucleo/tenant.dart';
import 'package:participante/nucleo/textos.dart';

import '../apoio/app_de_teste.dart';

void main() {
  test('lê o esquema 1 do contrato', () {
    final tenant = Tenant.fromJson(jsonDoTenant(modulos: ['certificados']));

    expect(tenant.slug, 'teste');
    expect(tenant.nome, 'App Teste');
    expect(tenant.corPrimaria, '#145AA0');
    expect(tenant.privacidadeVersao, 'v-teste');
    expect(tenant.modulos, ['certificados']);
    expect(tenant.fonte, isNull);
    expect(tenant.servidorTenant, 'teste');
  });

  test('servidor.tenant é obrigatório e só aceita a-z, 0-9 e hífen', () {
    final json = jsonDoTenant();
    (json['servidor'] as Map).remove('tenant');
    expect(
      () => Tenant.fromJson(json),
      throwsA(isA<TenantInvalido>().having((e) => e.problemas, 'problemas', contains('falta "servidor.tenant"'))),
    );

    (json['servidor'] as Map)['tenant'] = 'Com Espaço';
    expect(
      () => Tenant.fromJson(json),
      throwsA(isA<TenantInvalido>().having((e) => e.problemas.join('|'), 'problemas', contains('servidor.tenant'))),
    );
  });

  test('toda chamada /api/app/* leva o X-Tenant', () {
    final pedido = montaPedido('GET', Uri.parse('https://x.invalid/api/app/me'), null, null, 'teste');
    expect(pedido.headers['X-Tenant'], 'teste');
  });

  test('falta de campo obrigatório lança erro que lista tudo o que falta', () {
    final json = jsonDoTenant();
    (json['app'] as Map).remove('nome');
    (json['legal'] as Map).remove('privacidade_versao');
    json.remove('servidor');

    expect(
      () => Tenant.fromJson(json),
      throwsA(isA<TenantInvalido>().having((e) => e.problemas, 'problemas', containsAll([
        'falta "app.nome"',
        'falta "legal.privacidade_versao"',
        'falta o grupo "servidor"',
      ]))),
    );
  });

  test('recusa cor fora de #RRGGBB, servidor http fora do local e módulo desconhecido', () {
    final json = jsonDoTenant(modulos: ['voos']);
    (json['tema'] as Map)['cor_primaria'] = 'azul';
    (json['servidor'] as Map)['url'] = 'http://api.exemplo.com';

    expect(
      () => Tenant.fromJson(json),
      throwsA(isA<TenantInvalido>().having((e) => e.problemas.join('|'), 'problemas', allOf(
        contains('cor_primaria'),
        contains('servidor.url'),
        contains('módulo desconhecido'),
      ))),
    );
  });

  test('aceita http só para localhost e 10.0.2.2', () {
    final json = jsonDoTenant();
    (json['servidor'] as Map)['url'] = 'http://10.0.2.2:8000';
    expect(Tenant.fromJson(json).servidorUrl, 'http://10.0.2.2:8000');
  });

  test('o registro de módulos tem exatamente os ids ligáveis', () {
    expect(modulosDisponiveis.keys.toSet(), idsDeModulosLigaveis.toSet());
    for (final e in modulosDisponiveis.entries) {
      expect(e.value.id, e.key);
    }
  });

  test('texto do tenant sobrepõe o padrão e chave inexistente é erro', () {
    const t = Textos({'entrar': 'Acessar'});

    expect(t('entrar'), 'Acessar');
    expect(t('sair'), 'Sair');
    expect(() => t('nao_existe'), throwsArgumentError);
  });
}
