import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../nucleo/contexto.dart';
import '../../nucleo/sessao.dart';
import '../../nucleo/textos.dart';
import 'certificados_modulo.dart';
import 'modelo_certificado.dart';

String rotuloDoTipo(String tipo, Textos t) => t('tipo_$tipo');

class TelaLista extends ConsumerWidget {
  const TelaLista({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = ref.watch(textosProvider);
    final certificados = ref.watch(certificadosProvider);

    return Scaffold(
      appBar: AppBar(
        title: Text(t('certificados_titulo')),
        actions: [
          IconButton(
            tooltip: t('sair'),
            icon: const Icon(Icons.logout),
            onPressed: () => _sair(context, ref),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(certificadosProvider.future),
        child: certificados.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (erro, _) => _Aviso(
            mensagem: mensagemDoErro(erro, t),
            acao: t('tentar_de_novo'),
            aoTocar: () => ref.invalidate(certificadosProvider),
          ),
          data: (lista) => lista.isEmpty ? _Aviso(mensagem: t('certificados_vazio')) : _Lista(lista: lista, t: t),
        ),
      ),
    );
  }

  Future<void> _sair(BuildContext context, WidgetRef ref) async {
    final t = ref.read(textosProvider);
    final confirmou = await showDialog<bool>(
      context: context,
      builder: (contexto) => AlertDialog(
        title: Text(t('sair_confirmar')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(contexto, false), child: Text(t('cancelar'))),
          FilledButton(onPressed: () => Navigator.pop(contexto, true), child: Text(t('sair'))),
        ],
      ),
    );
    if (confirmou != true) return;

    // Avisa a api (revoga o token), mas sai do aparelho mesmo se ela não responder.
    try {
      await ref.read(clienteApiProvider).delete('sessao');
    } catch (_) {}
    await ref.read(sessaoProvider.notifier).encerrar();
  }
}

class _Aviso extends StatelessWidget {
  const _Aviso({required this.mensagem, this.acao, this.aoTocar});

  final String mensagem;
  final String? acao;
  final VoidCallback? aoTocar;

  @override
  Widget build(BuildContext context) {
    // ListView para o "puxar para atualizar" funcionar também aqui.
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(32),
      children: [
        const SizedBox(height: 64),
        Text(mensagem, textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodyLarge),
        if (acao != null) ...[
          const SizedBox(height: 16),
          Center(child: FilledButton(onPressed: aoTocar, child: Text(acao!))),
        ],
      ],
    );
  }
}

class _Lista extends StatelessWidget {
  const _Lista({required this.lista, required this.t});

  final List<ModeloCertificado> lista;
  final Textos t;

  @override
  Widget build(BuildContext context) {
    // Agrupa por edição mantendo a ordem da api (mais recente primeiro).
    final grupos = <String, List<ModeloCertificado>>{};
    for (final c in lista) {
      grupos.putIfAbsent(c.chaveDaEdicao, () => []).add(c);
    }

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      children: [
        for (final grupo in grupos.values) ...[
          Semantics(
            header: true,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 20, 16, 4),
              child: Text(
                '${grupo.first.edicaoNumero} ${t('edicao')} • ${grupo.first.edicaoAno}',
                style: Theme.of(context).textTheme.titleMedium,
              ),
            ),
          ),
          for (final c in grupo)
            ListTile(
              minTileHeight: 64,
              title: Text(c.titulo ?? rotuloDoTipo(c.tipo, t), maxLines: 3, overflow: TextOverflow.ellipsis),
              subtitle: Text('${rotuloDoTipo(c.tipo, t)} • ${c.cargaHoraria}${t('horas')}'),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => context.push('/certificados/${c.codigo}', extra: c),
            ),
        ],
      ],
    );
  }
}
