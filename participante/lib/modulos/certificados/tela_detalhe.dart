import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../nucleo/contexto.dart';
import 'certificados_modulo.dart';
import 'modelo_certificado.dart';
import 'tela_lista.dart';

class TelaDetalhe extends ConsumerWidget {
  const TelaDetalhe({super.key, required this.codigo, this.inicial});

  final String codigo;

  /// Vem da lista; sem ele (link direto), busca na lista da api.
  final ModeloCertificado? inicial;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = ref.watch(textosProvider);
    final certificado = inicial != null
        ? AsyncData(inicial!)
        : ref.watch(certificadosProvider).whenData((l) => l.firstWhere((c) => c.codigo == codigo));

    return Scaffold(
      appBar: AppBar(title: Text(t('certificado_titulo'))),
      body: certificado.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (erro, _) => Center(child: Text(mensagemDoErro(erro, t))),
        data: (c) => _Conteudo(certificado: c),
      ),
    );
  }
}

class _Conteudo extends ConsumerWidget {
  const _Conteudo({required this.certificado});

  final ModeloCertificado certificado;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = ref.watch(textosProvider);
    final arquivo = ref.watch(_arquivoProvider(certificado));

    Future<void> copia(String texto, String aviso) async {
      await ref.read(copiadorProvider)(texto);
      if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(aviso)));
    }

    return Column(
      children: [
        ListTile(
          title: Text(certificado.titulo ?? rotuloDoTipo(certificado.tipo, t)),
          subtitle: Text(
            '${rotuloDoTipo(certificado.tipo, t)} • ${certificado.edicaoNumero} ${t('edicao')} • '
            '${t('carga_horaria')}: ${certificado.cargaHoraria}${t('horas')}\n${certificado.codigo}',
          ),
          isThreeLine: true,
        ),
        Expanded(
          child: arquivo.when(
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (erro, _) => Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    // Sem conexão e nunca aberto: explica o que fazer, não só "erro".
                    Text(
                      mensagemDoErro(erro, t) == t('sem_conexao') ? t('pdf_offline') : mensagemDoErro(erro, t),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 16),
                    FilledButton(onPressed: () => ref.invalidate(_arquivoProvider(certificado)), child: Text(t('tentar_de_novo'))),
                  ],
                ),
              ),
            ),
            data: (caminho) => ref.watch(visualizadorProvider)(caminho),
          ),
        ),
        SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Wrap(
              spacing: 8,
              runSpacing: 8,
              alignment: WrapAlignment.center,
              children: [
                FilledButton.icon(
                  icon: const Icon(Icons.ios_share),
                  label: Text(t('compartilhar')),
                  onPressed: arquivo.hasValue
                      ? () => ref.read(compartilhadorProvider)(arquivo.requireValue, 'Certificado ${certificado.codigo}')
                      : null,
                ),
                OutlinedButton.icon(
                  icon: const Icon(Icons.copy),
                  label: Text(t('copiar_codigo')),
                  onPressed: () => copia(certificado.codigo, t('codigo_copiado')),
                ),
                OutlinedButton.icon(
                  icon: const Icon(Icons.verified_outlined),
                  label: Text(t('ver_validacao')),
                  onPressed: () => copia(certificado.urlValidacao, t('link_copiado')),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

final _arquivoProvider = FutureProvider.autoDispose.family<String, ModeloCertificado>((ref, certificado) async {
  final cache = await ref.watch(cachePdfProvider.future);
  return (await cache.obtem(certificado)).path;
});
