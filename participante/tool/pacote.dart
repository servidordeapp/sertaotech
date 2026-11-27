import 'dart:convert';
import 'dart:io';

import 'package:participante/nucleo/tenant.dart';
import 'package:participante/nucleo/textos.dart';

/// Pasta `tenants/` dentro de [raiz] (a pasta `participante/`).
Directory pastaDosTenants(Directory raiz) => Directory('${raiz.path}/tenants');

List<String> listaTenants(Directory raiz) {
  final pasta = pastaDosTenants(raiz);
  if (!pasta.existsSync()) return [];
  return [
    for (final e in pasta.listSync())
      if (e is Directory && File('${e.path}/tenant.json').existsSync()) e.uri.pathSegments.where((s) => s.isNotEmpty).last,
  ]..sort();
}

const _imagens = ['icone.png', 'abertura.png', 'logo.png'];

/// Todos os problemas do pacote [slug]; lista vazia = pronto para o build.
List<String> valida(Directory raiz, String slug) {
  final existentes = listaTenants(raiz);
  if (!existentes.contains(slug)) {
    return ['tenant "$slug" não existe. Tenants disponíveis: ${existentes.isEmpty ? '(nenhum)' : existentes.join(', ')}'];
  }

  final pasta = '${pastaDosTenants(raiz).path}/$slug';
  final problemas = <String>[];

  Map<String, dynamic>? json;
  try {
    json = jsonDecode(File('$pasta/tenant.json').readAsStringSync()) as Map<String, dynamic>;
    final tenant = Tenant.fromJson(json);
    if (tenant.slug != slug) problemas.add('"id" (${tenant.slug}) deve ser igual ao nome da pasta ($slug)');
    if (tenant.fonte != null) problemas.add('"tema.fonte" ainda não é suportada: use null');
    for (final chave in tenant.textos.keys) {
      if (!Textos.chaves.contains(chave)) problemas.add('aviso: texto "$chave" não existe no app e será ignorado');
    }
  } on TenantInvalido catch (e) {
    problemas.addAll(e.problemas);
  } on FormatException catch (e) {
    problemas.add('tenant.json não é um JSON válido: ${e.message}');
  }

  for (final nome in _imagens) {
    if (!File('$pasta/$nome').existsSync()) problemas.add('falta $nome em tenants/$slug/');
  }
  final icone = File('$pasta/icone.png');
  if (icone.existsSync()) {
    final tamanho = _tamanhoDoPng(icone);
    if (tamanho == null) {
      problemas.add('icone.png não é um PNG válido');
    } else if (tamanho != (1024, 1024)) {
      problemas.add('icone.png deve ter 1024×1024 (tem ${tamanho.$1}×${tamanho.$2})');
    }
  }

  // Dois tenants com o mesmo id de instalação não coexistem no aparelho.
  if (json != null) {
    final app = json['app'];
    for (final outro in existentes.where((s) => s != slug)) {
      try {
        final outroApp = (jsonDecode(File('${pastaDosTenants(raiz).path}/$outro/tenant.json').readAsStringSync()) as Map<String, dynamic>)['app'];
        for (final chave in ['android_application_id', 'ios_bundle_id']) {
          if (app is Map && outroApp is Map && app[chave] != null && app[chave] == outroApp[chave]) {
            problemas.add('"app.$chave" (${app[chave]}) é igual ao do tenant "$outro"');
          }
        }
      } on Object {
        // pacote quebrado de outro tenant: o problema é dele, aparece quando for validado.
      }
    }
  }

  return problemas;
}

/// Problemas que impedem o build (os "aviso:" não).
List<String> erros(List<String> problemas) => [for (final p in problemas) if (!p.startsWith('aviso:')) p];

(int, int)? _tamanhoDoPng(File arquivo) {
  final bytes = arquivo.readAsBytesSync();
  const assinatura = [0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A];
  if (bytes.length < 24) return null;
  for (var i = 0; i < assinatura.length; i++) {
    if (bytes[i] != assinatura[i]) return null;
  }
  int inteiro(int de) => (bytes[de] << 24) | (bytes[de + 1] << 16) | (bytes[de + 2] << 8) | bytes[de + 3];
  return (inteiro(16), inteiro(20));
}
