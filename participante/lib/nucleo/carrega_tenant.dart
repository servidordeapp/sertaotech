import 'dart:convert';

import 'package:flutter/services.dart';

import 'tenant.dart';

/// Lê o pacote que o build copiou para `assets/tenant/tenant.json`.
Future<Tenant> carregaTenant(AssetBundle bundle) async {
  final String texto;
  try {
    texto = await bundle.loadString('assets/tenant/tenant.json');
  } catch (_) {
    throw StateError(
      'Este app foi gerado sem tenant. Use ./tool/build.sh <tenant> <alvo> (veja os tenants em tenants/).',
    );
  }
  return Tenant.fromJson(jsonDecode(texto) as Map<String, dynamic>);
}
