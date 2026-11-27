import 'certificados/certificados_modulo.dart';
import 'exemplo/exemplo_modulo.dart';
import 'modulo.dart';

/// Todos os módulos que existem no código, por id. Quais ficam ligados é
/// decisão do `tenant.json`. Mantém as mesmas chaves de `idsDeModulosLigaveis`
/// (teste confere).
const Map<String, Modulo> modulosDisponiveis = {
  'certificados': CertificadosModulo(),
  'exemplo-modulo': ExemploModulo(),
};
