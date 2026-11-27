import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../modulo.dart';

/// Módulo sem função real: prova que uma funcionalidade nova entra na
/// navegação só por estar ligada no pacote do tenant.
class ExemploModulo extends Modulo {
  const ExemploModulo();

  @override
  String get id => 'exemplo-modulo';

  @override
  ItemDeNavegacao get item =>
      const ItemDeNavegacao(rotuloChave: 'modulo_exemplo', icone: Icons.extension_outlined, rota: '/exemplo');

  @override
  List<RouteBase> get rotas => [
        GoRoute(
          path: '/exemplo',
          builder: (context, state) => const Scaffold(body: Center(child: Text('Módulo de exemplo'))),
        ),
      ];
}
