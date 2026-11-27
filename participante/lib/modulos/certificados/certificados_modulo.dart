import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:pdfx/pdfx.dart';
import 'package:share_plus/share_plus.dart';

import '../../nucleo/contexto.dart';
import '../modulo.dart';
import 'cache_pdf.dart';
import 'modelo_certificado.dart';
import 'repositorio_certificados.dart';
import 'tela_detalhe.dart';
import 'tela_lista.dart';

class CertificadosModulo extends Modulo {
  const CertificadosModulo();

  @override
  String get id => 'certificados';

  @override
  ItemDeNavegacao get item =>
      const ItemDeNavegacao(rotuloChave: 'certificados_titulo', icone: Icons.workspace_premium_outlined, rota: '/certificados');

  @override
  List<RouteBase> get rotas => [
        GoRoute(
          path: '/certificados',
          builder: (context, state) => const TelaLista(),
          routes: [
            GoRoute(
              path: ':codigo',
              builder: (context, state) => TelaDetalhe(codigo: state.pathParameters['codigo']!, inicial: state.extra as ModeloCertificado?),
            ),
          ],
        ),
      ];
}

final repositorioCertificadosProvider =
    Provider<RepositorioCertificados>((ref) => RepositorioCertificados(ref.watch(clienteApiProvider)));

final certificadosProvider = FutureProvider.autoDispose<List<ModeloCertificado>>(
  (ref) => ref.watch(repositorioCertificadosProvider).lista(),
);

final pastaDeCacheProvider = FutureProvider<Directory>((ref) => getApplicationCacheDirectory());

final cachePdfProvider = FutureProvider<CachePdf>((ref) async {
  return CachePdf(pasta: await ref.watch(pastaDeCacheProvider.future), cliente: ref.watch(httpProvider));
});

/// Mostra o PDF de um caminho. Trocável nos testes (`pdfx` precisa de plugin nativo).
typedef ConstrutorDoVisualizador = Widget Function(String caminho);

final visualizadorProvider = Provider<ConstrutorDoVisualizador>((ref) {
  return (caminho) => _VisualizadorPdf(caminho: caminho);
});

class _VisualizadorPdf extends StatefulWidget {
  const _VisualizadorPdf({required this.caminho});

  final String caminho;

  @override
  State<_VisualizadorPdf> createState() => _VisualizadorPdfState();
}

class _VisualizadorPdfState extends State<_VisualizadorPdf> {
  late final PdfControllerPinch _controle = PdfControllerPinch(document: PdfDocument.openFile(widget.caminho));

  @override
  void dispose() {
    _controle.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => PdfViewPinch(controller: _controle);
}

/// Abre a folha de compartilhamento do sistema, que também salva em arquivos.
typedef Compartilhador = Future<void> Function(String caminho, String nome);

final compartilhadorProvider = Provider<Compartilhador>((ref) {
  return (caminho, nome) async {
    await SharePlus.instance.share(ShareParams(files: [XFile(caminho, mimeType: 'application/pdf')], title: nome));
  };
});

/// Copia para a área de transferência. Trocável nos testes.
final copiadorProvider = Provider<Future<void> Function(String texto)>((ref) {
  return (texto) => Clipboard.setData(ClipboardData(text: texto));
});
