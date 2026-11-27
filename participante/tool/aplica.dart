import 'dart:convert';
import 'dart:io';

import 'package:participante/nucleo/tenant.dart';

import 'pacote.dart';

/// Põe o tenant no projeto: assets, arquivos nativos lidos pelo Gradle e pelo
/// Xcode e a configuração dos geradores de ícone e de abertura. Tudo que sai
/// daqui é gerado e fica fora do git. Com [nativo] falso não roda os
/// geradores de imagem (usado nos testes).
Future<void> aplica(Directory raiz, String slug, {bool nativo = true}) async {
  final problemas = erros(valida(raiz, slug));
  if (problemas.isNotEmpty) throw TenantInvalido(problemas);

  final pacote = '${pastaDosTenants(raiz).path}/$slug';
  final tenant = Tenant.fromJson(jsonDecode(File('$pacote/tenant.json').readAsStringSync()) as Map<String, dynamic>);

  // Assets: limpa o que era de outro tenant (só o .gitkeep fica).
  final assets = Directory('${raiz.path}/assets/tenant')..createSync(recursive: true);
  for (final e in assets.listSync()) {
    if (!e.path.endsWith('.gitkeep')) e.deleteSync(recursive: true);
  }
  File('$pacote/tenant.json').copySync('${assets.path}/tenant.json');
  File('$pacote/logo.png').copySync('${assets.path}/logo.png');

  File('${raiz.path}/android/tenant.properties')
    ..createSync(recursive: true)
    ..writeAsStringSync('applicationId=${tenant.androidApplicationId}\nappName=${tenant.nome}\n');

  File('${raiz.path}/ios/Flutter/Tenant.xcconfig')
    ..createSync(recursive: true)
    ..writeAsStringSync('PRODUCT_BUNDLE_IDENTIFIER=${tenant.iosBundleId}\nAPP_DISPLAY_NAME=${tenant.nome}\n');

  File('${raiz.path}/flutter_launcher_icons-tenant.yaml').writeAsStringSync('''
flutter_launcher_icons:
  android: true
  ios: true
  image_path: "tenants/$slug/icone.png"
  remove_alpha_ios: true
''');
  File('${raiz.path}/flutter_native_splash-tenant.yaml').writeAsStringSync('''
flutter_native_splash:
  color: "${tenant.corFundoAbertura}"
  image: tenants/$slug/abertura.png
  android_12:
    color: "${tenant.corFundoAbertura}"
    image: tenants/$slug/abertura.png
''');

  if (!nativo) return;

  await _roda(raiz, ['run', 'flutter_launcher_icons', '-f', 'flutter_launcher_icons-tenant.yaml']);
  await _roda(raiz, ['run', 'flutter_native_splash:create', '--path=flutter_native_splash-tenant.yaml']);
}

Future<void> _roda(Directory raiz, List<String> args) async {
  final r = await Process.run('dart', args, workingDirectory: raiz.path);
  if (r.exitCode != 0) {
    stderr.writeln(r.stdout);
    stderr.writeln(r.stderr);
    throw ProcessException('dart', args, 'falhou ao gerar imagens nativas', r.exitCode);
  }
}
