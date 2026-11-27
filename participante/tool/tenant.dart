import 'dart:io';

import 'package:participante/nucleo/tenant.dart';

import 'aplica.dart';
import 'pacote.dart';

/// Uso: `dart run tool/tenant.dart <validar|aplicar|listar> [slug]`
/// Rode de dentro de `participante/`.
Future<void> main(List<String> args) async {
  final raiz = Directory.current;
  final comando = args.isEmpty ? '' : args.first;
  final slug = args.length > 1 ? args[1] : '';

  switch (comando) {
    case 'listar':
      print(listaTenants(raiz).join('\n'));
    case 'validar':
    case 'aplicar':
      if (slug.isEmpty) {
        stderr.writeln('Informe o tenant. Disponíveis: ${listaTenants(raiz).join(', ')}');
        exit(64);
      }
      final problemas = valida(raiz, slug);
      for (final p in problemas) {
        stderr.writeln(p.startsWith('aviso:') ? p : '  - $p');
      }
      if (erros(problemas).isNotEmpty) {
        stderr.writeln('Tenant "$slug" inválido. Corrija e rode de novo.');
        exit(1);
      }
      if (comando == 'aplicar') {
        try {
          await aplica(raiz, slug);
        } on TenantInvalido catch (e) {
          stderr.writeln(e);
          exit(1);
        }
        print('Tenant "$slug" aplicado.');
      } else {
        print('Tenant "$slug" válido.');
      }
    default:
      stderr.writeln('Uso: dart run tool/tenant.dart <validar|aplicar|listar> [tenant]');
      exit(64);
  }
}
