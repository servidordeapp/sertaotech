import 'package:material_ui/material_ui.dart';

import 'tenant.dart';

Color corDeHex(String hex) => Color(int.parse('FF${hex.substring(1)}', radix: 16));

/// O visual do app vem do pacote do tenant: nenhuma cor de marca fica no código.
ThemeData montaTema(Tenant tenant) {
  final primaria = corDeHex(tenant.corPrimaria);
  final esquema = ColorScheme.fromSeed(
    seedColor: primaria,
    primary: primaria,
    secondary: corDeHex(tenant.corSecundaria),
  );

  return ThemeData(
    colorScheme: esquema,
    fontFamily: tenant.fonte,
    useMaterial3: true,
    appBarTheme: AppBarTheme(backgroundColor: esquema.primary, foregroundColor: esquema.onPrimary),
    inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder()),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
    ),
  );
}
