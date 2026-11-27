import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../nucleo/contexto.dart';
import '../modulo.dart';
import 'repositorio_login.dart';
import 'tela_codigo.dart';
import 'tela_email.dart';

/// Núcleo do app: sempre ligado, não aparece na barra e não depende do `tenant.json`.
class LoginModulo extends Modulo {
  const LoginModulo();

  @override
  String get id => 'login';

  @override
  ItemDeNavegacao? get item => null;

  @override
  List<RouteBase> get rotas => [
        GoRoute(path: '/entrar', builder: (context, state) => const TelaEmail()),
        GoRoute(
          path: '/entrar/codigo',
          builder: (context, state) => TelaCodigo(email: state.extra! as String),
        ),
      ];
}

final repositorioLoginProvider = Provider<RepositorioLogin>((ref) => RepositorioLogin(ref.watch(clienteApiProvider)));

/// Abre um link fora do app. Trocável nos testes.
final abreLinkProvider = Provider<Future<void> Function(String url)>((ref) {
  return (url) async {
    await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
  };
});
