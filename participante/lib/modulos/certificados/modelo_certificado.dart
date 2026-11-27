class ModeloCertificado {
  const ModeloCertificado({
    required this.codigo,
    required this.tipo,
    required this.titulo,
    required this.cargaHoraria,
    required this.edicaoAno,
    required this.edicaoNumero,
    required this.edicaoData,
    required this.pdfUrl,
    required this.urlValidacao,
  });

  final String codigo;
  final String tipo;
  final String? titulo;
  final int cargaHoraria;
  final int edicaoAno;
  final String edicaoNumero;
  final String edicaoData;
  final String? pdfUrl;
  final String urlValidacao;

  factory ModeloCertificado.fromJson(Map<String, dynamic> json) {
    final edicao = json['edicao'] as Map<String, dynamic>;
    return ModeloCertificado(
      codigo: json['codigo'] as String,
      tipo: json['tipo'] as String,
      titulo: json['titulo'] as String?,
      cargaHoraria: json['carga_horaria'] as int,
      edicaoAno: edicao['ano'] as int,
      edicaoNumero: edicao['numero'] as String,
      edicaoData: edicao['data'] as String,
      pdfUrl: json['pdf_url'] as String?,
      urlValidacao: json['url_validacao'] as String,
    );
  }

  /// Chave que separa as edições na lista: número e data, não só o ano.
  String get chaveDaEdicao => '$edicaoNumero|$edicaoData';
}
