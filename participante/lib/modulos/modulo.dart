import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

/// Entrada de um módulo na navegação inferior.
class ItemDeNavegacao {
  const ItemDeNavegacao({required this.rotuloChave, required this.icone, required this.rota});

  /// Chave em `Textos`, para o rótulo poder variar por tenant e idioma.
  final String rotuloChave;
  final IconData icone;
  final String rota;
}

/// Uma funcionalidade do app. Nova funcionalidade = novo `Modulo` em
/// `registro.dart` e o id no `tenant.json` de quem a usa.
abstract class Modulo {
  const Modulo();

  /// Igual ao id em `modulos` do `tenant.json` e em `idsDeModulosLigaveis`.
  String get id;

  List<RouteBase> get rotas;

  /// Sem item, o módulo tem rotas mas não aparece na barra.
  ItemDeNavegacao? get item;
}
