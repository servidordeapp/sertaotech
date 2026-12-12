import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

/// Erro de uma chamada à api, já traduzido: o app mostra [mensagem] e, se vier,
/// o erro de cada campo em [campos].
class ErroDeApi implements Exception {
  ErroDeApi(this.status, this.mensagem, {this.campos = const {}});

  /// `0` = sem conexão.
  final int status;
  final String mensagem;
  final Map<String, String> campos;

  bool get semConexao => status == 0;

  @override
  String toString() => 'ErroDeApi($status): $mensagem';
}

/// Fala com a api do tenant: base vinda do pacote, token da sessão, `401` vira
/// [aoExpirar] e `422` vira erros por campo.
class ClienteApi {
  ClienteApi({
    required this.baseUrl,
    required this.tenant,
    required this.cliente,
    required this.token,
    required this.aoExpirar,
    this.tempoLimite = const Duration(seconds: 20),
  });

  final String baseUrl;

  /// Slug do tenant, enviado em `X-Tenant` (o app não tem origem de navegador).
  final String tenant;
  final http.Client cliente;
  final String? Function() token;
  final void Function() aoExpirar;
  final Duration tempoLimite;

  Future<Object?> get(String caminho) => _envia('GET', caminho);

  Future<Object?> post(String caminho, [Map<String, Object?>? corpo]) => _envia('POST', caminho, corpo);

  Future<Object?> delete(String caminho) => _envia('DELETE', caminho);

  Future<Object?> _envia(String metodo, String caminho, [Map<String, Object?>? corpo]) async {
    final uri = Uri.parse('${baseUrl.replaceAll(RegExp(r'/+$'), '')}/api/app/$caminho');
    final pedido = montaPedido(metodo, uri, token(), corpo, tenant);

    final http.Response resposta;
    try {
      resposta = await http.Response.fromStream(await cliente.send(pedido).timeout(tempoLimite));
    } on SocketException {
      throw ErroDeApi(0, 'sem_conexao');
    } on TimeoutException {
      throw ErroDeApi(0, 'sem_conexao');
    } on http.ClientException {
      throw ErroDeApi(0, 'sem_conexao');
    }

    final texto = utf8.decode(resposta.bodyBytes);
    final json = texto.isEmpty ? null : jsonDecode(texto);

    if (resposta.statusCode == 401 && token() != null) {
      aoExpirar();
      throw ErroDeApi(401, _mensagem(json, 'Sessão expirada. Entre de novo.'));
    }
    if (resposta.statusCode == 422 && json is Map<String, dynamic>) {
      final erros = json['errors'];
      throw ErroDeApi(
        422,
        _mensagem(json, 'Dados inválidos.'),
        campos: {
          if (erros is Map<String, dynamic>)
            for (final e in erros.entries)
              if (e.value is List && (e.value as List).isNotEmpty) e.key: '${(e.value as List).first}',
        },
      );
    }
    if (resposta.statusCode >= 400) {
      // 5xx não mostra o texto do servidor ("Server Error"): o app diz o seu.
      final mensagem = resposta.statusCode >= 500 ? 'erro_generico' : _mensagem(json, 'erro_generico');
      throw ErroDeApi(resposta.statusCode, mensagem);
    }
    return json;
  }

  String _mensagem(Object? json, String padrao) =>
      json is Map<String, dynamic> && json['message'] is String ? json['message'] as String : padrao;
}

http.BaseRequest montaPedido(String metodo, Uri uri, String? token, Map<String, Object?>? corpo, String tenant) {
  final pedido = http.Request(metodo, uri)
    ..headers['Accept'] = 'application/json'
    ..headers['Content-Type'] = 'application/json'
    ..headers['X-Tenant'] = tenant;
  if (token != null) pedido.headers['Authorization'] = 'Bearer $token';
  if (corpo != null) pedido.body = jsonEncode(corpo);
  return pedido;
}
