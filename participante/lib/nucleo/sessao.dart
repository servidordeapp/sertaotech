import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'armazenamento.dart';

class Sessao {
  const Sessao({required this.token, required this.email});

  final String token;
  final String email;
}

final armazenamentoProvider = Provider<ArmazenamentoSeguro>((ref) => const ArmazenamentoDoAparelho());

/// A sessão que já estava guardada quando o app abriu (lida antes do `runApp`).
final sessaoInicialProvider = Provider<Sessao?>((ref) => null);

const _chaveToken = 'sessao.token';
const _chaveEmail = 'sessao.email';

Future<Sessao?> leSessaoGuardada(ArmazenamentoSeguro armazenamento) async {
  final token = await armazenamento.ler(_chaveToken);
  final email = await armazenamento.ler(_chaveEmail);
  return token == null || email == null ? null : Sessao(token: token, email: email);
}

class SessaoNotifier extends Notifier<Sessao?> {
  @override
  Sessao? build() => ref.watch(sessaoInicialProvider);

  Future<void> entrar(Sessao sessao) async {
    final armazenamento = ref.read(armazenamentoProvider);
    await armazenamento.gravar(_chaveToken, sessao.token);
    await armazenamento.gravar(_chaveEmail, sessao.email);
    state = sessao;
  }

  /// Logout, `401` ou exclusão: limpa o aparelho e volta ao login.
  Future<void> encerrar() async {
    final armazenamento = ref.read(armazenamentoProvider);
    await armazenamento.apagar(_chaveToken);
    await armazenamento.apagar(_chaveEmail);
    state = null;
  }
}

final sessaoProvider = NotifierProvider<SessaoNotifier, Sessao?>(SessaoNotifier.new);
