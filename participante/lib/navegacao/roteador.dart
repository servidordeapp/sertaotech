import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../modulos/login/login_modulo.dart';
import '../modulos/modulo.dart';
import '../modulos/registro.dart';
import '../nucleo/contexto.dart';
import '../nucleo/sessao.dart';

/// Os módulos que o tenant ligou, na ordem do `tenant.json`.
final modulosLigadosProvider = Provider<List<Modulo>>((ref) {
  return [
    for (final id in ref.watch(tenantProvider).modulos)
      ?modulosDisponiveis[id],
  ];
});

final roteadorProvider = Provider<GoRouter>((ref) {
  final modulos = ref.watch(modulosLigadosProvider);
  final itens = [for (final m in modulos) if (m.item != null) m.item!];
  final inicio = itens.isEmpty ? '/vazio' : itens.first.rota;

  // O go_router só reavalia o redirect quando este notifier avisa.
  final mudouSessao = ValueNotifier<int>(0);
  ref.listen(sessaoProvider, (_, _) => mudouSessao.value++);
  ref.onDispose(mudouSessao.dispose);

  final roteador = GoRouter(
    initialLocation: inicio,
    refreshListenable: mudouSessao,
    redirect: (context, state) {
      final logado = ref.read(sessaoProvider) != null;
      final noLogin = state.matchedLocation.startsWith('/entrar');
      if (!logado && !noLogin) return '/entrar';
      if (logado && noLogin) return inicio;
      return null;
    },
    routes: [
      ...const LoginModulo().rotas,
      ShellRoute(
        builder: (context, state, filho) => _Casca(itens: itens, filho: filho),
        routes: [
          GoRoute(
            path: '/vazio',
            builder: (context, state) => const Scaffold(body: Center(child: Text('Nenhum módulo ligado.'))),
          ),
          for (final m in modulos) ...m.rotas,
        ],
      ),
    ],
  );
  ref.onDispose(roteador.dispose);
  return roteador;
});

/// Moldura com a barra inferior. Com um módulo só (ou nenhum), a barra some.
class _Casca extends ConsumerWidget {
  const _Casca({required this.itens, required this.filho});

  final List<ItemDeNavegacao> itens;
  final Widget filho;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (itens.length < 2) return filho;

    final t = ref.watch(textosProvider);
    final local = GoRouterState.of(context).matchedLocation;
    final indice = itens.indexWhere((i) => local.startsWith(i.rota));

    return Scaffold(
      body: filho,
      bottomNavigationBar: NavigationBar(
        selectedIndex: indice < 0 ? 0 : indice,
        onDestinationSelected: (i) => context.go(itens[i].rota),
        destinations: [
          for (final item in itens) NavigationDestination(icon: Icon(item.icone), label: t(item.rotuloChave)),
        ],
      ),
    );
  }
}
