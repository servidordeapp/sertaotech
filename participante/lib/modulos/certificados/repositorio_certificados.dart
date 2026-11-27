import '../../nucleo/cliente_api.dart';
import 'modelo_certificado.dart';

class RepositorioCertificados {
  const RepositorioCertificados(this._api);

  final ClienteApi _api;

  Future<List<ModeloCertificado>> lista() async {
    final json = await _api.get('certificados') as Map<String, dynamic>;
    return [
      for (final item in json['data'] as List<dynamic>) ModeloCertificado.fromJson(item as Map<String, dynamic>),
    ];
  }
}
