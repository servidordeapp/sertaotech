import 'dart:convert';
import 'dart:io';

import 'package:material_ui/material_ui.dart' as m;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:participante/main.dart';
import 'package:participante/modulos/certificados/certificados_modulo.dart';
import 'package:participante/modulos/login/login_modulo.dart';
import 'package:participante/nucleo/armazenamento.dart';
import 'package:participante/nucleo/contexto.dart';
import 'package:participante/nucleo/sessao.dart';
import 'package:participante/nucleo/tenant.dart';

Map<String, dynamic> jsonDoTenant({String id = 'teste', List<String> modulos = const ['certificados']}) => {
      'esquema': 1,
      'id': id,
      'app': {'nome': 'App Teste', 'android_application_id': 'x.$id', 'ios_bundle_id': 'x.$id'},
      'servidor': {'url': 'https://api.teste.invalid', 'tenant': 'teste'},
      'tema': {'cor_primaria': '#145AA0', 'cor_secundaria': '#F0A020', 'cor_fundo_abertura': '#FFFFFF', 'fonte': null},
      'textos': {'boas_vindas': 'Bem-vindo, teste.'},
      'legal': {
        'privacidade_url': 'https://teste.invalid/privacidade',
        'privacidade_versao': 'v-teste',
        'termos_url': null,
        'pedido_exclusao_url': 'mailto:a@teste.invalid',
        'suporte_url': null,
      },
      'modulos': modulos,
    };

Tenant tenantDeTeste({List<String> modulos = const ['certificados']}) => Tenant.fromJson(jsonDoTenant(modulos: modulos));

Map<String, dynamic> certificadoJson({String codigo = 'ST26-AAAA-BBBB-CCCC', String tipo = 'participante', String? titulo, int ano = 2026, String numero = '2ª', String data = '2026-10-09'}) => {
      'codigo': codigo,
      'tipo': tipo,
      'titulo': titulo,
      'carga_horaria': 8,
      'edicao': {'ano': ano, 'numero': numero, 'data': data},
      'emitido_em': '2026-11-20T14:00:00-03:00',
      'pdf_url': 'https://arquivos.invalid/$codigo.pdf',
      'url_validacao': 'https://teste.invalid/validar?codigo=$codigo',
    };

/// Uma chamada que o app fez à api falsa.
class Chamada {
  Chamada(this.metodo, this.caminho, this.corpo, this.token);

  final String metodo;
  final String caminho;
  final Map<String, dynamic>? corpo;
  final String? token;
}

/// Api falsa: [rotas] mapeia "MÉTODO caminho" para a resposta. Guarda as chamadas.
class ApiFalsa {
  ApiFalsa(this.rotas);

  final Map<String, http.Response Function(Chamada)> rotas;
  final chamadas = <Chamada>[];

  MockClient get cliente => MockClient((pedido) async {
        final caminho = pedido.url.path.replaceFirst('/api/app/', '');
        final corpo = pedido.body.isEmpty ? null : jsonDecode(pedido.body) as Map<String, dynamic>;
        final auth = pedido.headers['Authorization'];
        final chamada = Chamada(pedido.method, caminho, corpo, auth?.replaceFirst('Bearer ', ''));
        chamadas.add(chamada);
        final rota = rotas['${pedido.method} $caminho'];
        if (rota == null) return http.Response('{"message":"sem rota"}', 404);
        return rota(chamada);
      });
}

http.Response jsonResposta(Object corpo, [int status = 200]) =>
    http.Response(jsonEncode(corpo), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// Sobe o app inteiro com tenant, api, armazenamento e sessão falsos.
Future<ProviderContainer> sobeApp(
  WidgetTester tester, {
  Tenant? tenant,
  ApiFalsa? api,
  Sessao? sessao,
  http.Client? cliente,
  Directory? pasta,
  List<dynamic> extras = const [],
}) async {
  final memoria = ArmazenamentoEmMemoria();
  final overrides = [
    tenantProvider.overrideWithValue(tenant ?? tenantDeTeste()),
    armazenamentoProvider.overrideWithValue(memoria),
    sessaoInicialProvider.overrideWithValue(sessao),
    if (cliente != null || api != null) httpProvider.overrideWithValue(cliente ?? api!.cliente),
    pastaDeCacheProvider.overrideWith((ref) async => pasta ?? Directory.systemTemp.createTempSync('cache_teste')),
    abreLinkProvider.overrideWithValue((url) async {}),
    visualizadorProvider.overrideWithValue((caminho) => m.Text('PDF em $caminho')),
    ...extras,
  ];

  await tester.pumpWidget(UncontrolledProviderScope(
    container: ProviderContainer(retry: (_, _) => null, overrides: overrides.cast()),
    child: const App(),
  ));
  await tester.pumpAndSettle();
  return ProviderScope.containerOf(tester.element(find.byType(App)));
}

http.Response http204() => http.Response('', 204);
