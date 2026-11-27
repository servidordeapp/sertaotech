import '../../nucleo/cliente_api.dart';
import '../../nucleo/sessao.dart';

class RepositorioLogin {
  const RepositorioLogin(this._api);

  final ClienteApi _api;

  /// Sempre dá certo se a api respondeu: ela não revela se o e-mail existe.
  Future<void> pedirCodigo(String email) async {
    await _api.post('acesso', {'email': email});
  }

  Future<Sessao> verificar({
    required String email,
    required String codigo,
    required String aceiteVersao,
    String? aparelho,
  }) async {
    final json = await _api.post('acesso/verificar', {
      'email': email,
      'codigo': codigo,
      'aceite_versao': aceiteVersao,
      'aparelho': ?aparelho,
    }) as Map<String, dynamic>;
    final dados = json['data'] as Map<String, dynamic>;
    return Sessao(token: dados['token'] as String, email: dados['email'] as String);
  }

  Future<void> sair() async {
    await _api.delete('sessao');
  }
}
