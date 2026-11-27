import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Onde o token fica. Em produção, Keystore/Keychain; nos testes, memória.
abstract class ArmazenamentoSeguro {
  Future<String?> ler(String chave);
  Future<void> gravar(String chave, String valor);
  Future<void> apagar(String chave);
}

class ArmazenamentoDoAparelho implements ArmazenamentoSeguro {
  const ArmazenamentoDoAparelho([this._storage = const FlutterSecureStorage()]);

  final FlutterSecureStorage _storage;

  @override
  Future<String?> ler(String chave) => _storage.read(key: chave);

  @override
  Future<void> gravar(String chave, String valor) => _storage.write(key: chave, value: valor);

  @override
  Future<void> apagar(String chave) => _storage.delete(key: chave);
}

class ArmazenamentoEmMemoria implements ArmazenamentoSeguro {
  final Map<String, String> dados = {};

  @override
  Future<String?> ler(String chave) async => dados[chave];

  @override
  Future<void> gravar(String chave, String valor) async => dados[chave] = valor;

  @override
  Future<void> apagar(String chave) async => dados.remove(chave);
}
