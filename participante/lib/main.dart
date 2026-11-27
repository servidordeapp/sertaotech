import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'navegacao/roteador.dart';
import 'nucleo/armazenamento.dart';
import 'nucleo/carrega_tenant.dart';
import 'nucleo/contexto.dart';
import 'nucleo/sessao.dart';
import 'nucleo/tema.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final tenant = await carregaTenant(rootBundle);
  final sessao = await leSessaoGuardada(const ArmazenamentoDoAparelho());

  runApp(
    ProviderScope(
      // Riverpod 3 repete provider que falha, escondendo o erro: aqui o usuário decide ("tentar de novo").
      retry: (_, _) => null,
      overrides: [
        tenantProvider.overrideWithValue(tenant),
        sessaoInicialProvider.overrideWithValue(sessao),
      ],
      child: const App(),
    ),
  );
}

class App extends ConsumerWidget {
  const App({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tenant = ref.watch(tenantProvider);

    return MaterialApp.router(
      title: tenant.nome,
      theme: montaTema(tenant),
      routerConfig: ref.watch(roteadorProvider),
      debugShowCheckedModeBanner: false,
      locale: const Locale('pt', 'BR'),
      supportedLocales: const [Locale('pt', 'BR')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
    );
  }
}
