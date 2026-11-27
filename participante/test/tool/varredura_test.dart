import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// FR-015: nenhum nome de produtor, domínio ou marca no código comum. Tudo
/// isso mora em `tenants/`. Arquivos gerados pelo build ficam de fora.
void main() {
  test('o código comum não cita nenhum produtor', () {
    final marca = RegExp(r'sert[ãa]o ?tech|osertaotech', caseSensitive: false);
    final geradosOuAlheios = RegExp(
      r'(tenant\.properties|Tenant\.xcconfig|Generated\.xcconfig|flutter_export_environment\.sh|flutter_native_integration\.env|/build/|/\.gradle/|/ephemeral/|/Pods/|local\.properties|GeneratedPluginRegistrant|/res/|Assets\.xcassets|LaunchScreen|\.png$|\.jar$)',
    );

    final achados = <String>[];
    for (final pasta in ['lib', 'tool', 'android', 'ios']) {
      for (final e in Directory(pasta).listSync(recursive: true).whereType<File>()) {
        if (geradosOuAlheios.hasMatch(e.path)) continue;
        final texto = e.readAsStringSync(encoding: const _Tolerante());
        if (marca.hasMatch(texto)) achados.add(e.path);
      }
    }

    expect(achados, isEmpty, reason: 'mova para tenants/<slug>/');
  });
}

/// Lê qualquer arquivo sem quebrar em binário.
class _Tolerante extends Encoding {
  const _Tolerante();

  @override
  Converter<List<int>, String> get decoder => const Utf8Decoder(allowMalformed: true);

  @override
  Converter<String, List<int>> get encoder => const Utf8Encoder();

  @override
  String get name => 'utf8-tolerante';
}
