import 'dart:io';

import 'package:http/http.dart' as http;

import '../../nucleo/cliente_api.dart';
import 'modelo_certificado.dart';

/// Guarda o PDF já aberto para vê-lo de novo sem internet. O arquivo emitido
/// não muda (revogado é outro código), então a chave é o código.
class CachePdf {
  CachePdf({required this.pasta, required this.cliente});

  final Directory pasta;
  final http.Client cliente;

  File _arquivo(String codigo) => File('${pasta.path}/certificados/$codigo.pdf');

  bool temEmCache(ModeloCertificado certificado) => _arquivo(certificado.codigo).existsSync();

  Future<File> obtem(ModeloCertificado certificado) async {
    final arquivo = _arquivo(certificado.codigo);
    if (arquivo.existsSync()) return arquivo;

    final url = certificado.pdfUrl;
    if (url == null) throw ErroDeApi(404, 'erro_generico');

    final http.Response resposta;
    try {
      resposta = await cliente.get(Uri.parse(url));
    } on SocketException {
      throw ErroDeApi(0, 'sem_conexao');
    } on http.ClientException {
      throw ErroDeApi(0, 'sem_conexao');
    }
    if (resposta.statusCode != 200) throw ErroDeApi(resposta.statusCode, 'erro_generico');

    // Grava num arquivo temporário e renomeia: download que cai no meio não
    // deixa um PDF quebrado no cache.
    // E/S síncrona: o PDF tem poucos KB, e assim o teste de widget não depende de I/O real.
    arquivo.parent.createSync(recursive: true);
    final temporario = File('${arquivo.path}.parte')..writeAsBytesSync(resposta.bodyBytes, flush: true);
    return temporario.renameSync(arquivo.path);
  }
}
