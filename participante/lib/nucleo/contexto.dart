import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:http/http.dart' as http;

import 'cliente_api.dart';
import 'sessao.dart';
import 'tenant.dart';
import 'textos.dart';

/// O tenant do build, carregado dos assets antes do `runApp`.
final tenantProvider = Provider<Tenant>((ref) => throw StateError('tenantProvider sem override'));

final textosProvider = Provider<Textos>((ref) => Textos(ref.watch(tenantProvider).textos));

final httpProvider = Provider<http.Client>((ref) {
  final cliente = http.Client();
  ref.onDispose(cliente.close);
  return cliente;
});

final clienteApiProvider = Provider<ClienteApi>((ref) {
  return ClienteApi(
    baseUrl: ref.watch(tenantProvider).servidorUrl,
    tenant: ref.watch(tenantProvider).servidorTenant,
    cliente: ref.watch(httpProvider),
    token: () => ref.read(sessaoProvider)?.token,
    aoExpirar: () => ref.read(sessaoProvider.notifier).encerrar(),
  );
});

/// Texto que o usuário vê para um [ErroDeApi].
String mensagemDoErro(Object erro, Textos t) {
  if (erro is ErroDeApi) {
    if (erro.semConexao) return t('sem_conexao');
    if (erro.mensagem == 'erro_generico' || erro.mensagem.isEmpty) return t('erro_generico');
    return erro.mensagem;
  }
  return t('erro_generico');
}
