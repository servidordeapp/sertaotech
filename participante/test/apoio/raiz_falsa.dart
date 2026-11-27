import 'dart:io';

/// Copia `tenants/` e a árvore mínima do projeto para uma pasta temporária,
/// para os testes do script mexerem sem sujar o projeto de verdade.
Directory criaRaizFalsa() {
  final raiz = Directory.systemTemp.createTempSync('raiz_tenant');
  _copia(Directory('tenants'), Directory('${raiz.path}/tenants'));
  Directory('${raiz.path}/assets/tenant').createSync(recursive: true);
  File('${raiz.path}/assets/tenant/.gitkeep').createSync();
  Directory('${raiz.path}/android').createSync();
  Directory('${raiz.path}/ios/Flutter').createSync(recursive: true);
  return raiz;
}

void _copia(Directory de, Directory para) {
  para.createSync(recursive: true);
  for (final e in de.listSync()) {
    final nome = e.uri.pathSegments.where((s) => s.isNotEmpty).last;
    if (e is Directory) {
      _copia(e, Directory('${para.path}/$nome'));
    } else if (e is File) {
      e.copySync('${para.path}/$nome');
    }
  }
}
