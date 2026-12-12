import '../modulos/ids.dart';

/// O pacote do tenant lido de `tenant.json` (esquema 1). Puro Dart, sem Flutter:
/// o app e o script de build usam a mesma validação.
class Tenant {
  const Tenant({
    required this.slug,
    required this.nome,
    required this.androidApplicationId,
    required this.iosBundleId,
    required this.servidorUrl,
    required this.servidorTenant,
    required this.corPrimaria,
    required this.corSecundaria,
    required this.corFundoAbertura,
    required this.fonte,
    required this.textos,
    required this.privacidadeUrl,
    required this.privacidadeVersao,
    required this.termosUrl,
    required this.pedidoExclusaoUrl,
    required this.suporteUrl,
    required this.modulos,
  });

  static const esquema = 1;

  final String slug;
  final String nome;
  final String androidApplicationId;
  final String iosBundleId;
  final String servidorUrl;

  /// Slug enviado no `X-Tenant` em toda chamada `/api/app/*`.
  final String servidorTenant;
  final String corPrimaria;
  final String corSecundaria;
  final String corFundoAbertura;
  final String? fonte;
  final Map<String, String> textos;
  final String privacidadeUrl;
  final String privacidadeVersao;
  final String? termosUrl;
  final String pedidoExclusaoUrl;
  final String? suporteUrl;
  final List<String> modulos;

  /// Lê e valida. Junta todos os problemas numa só [TenantInvalido], para o
  /// build apontar de uma vez tudo o que falta.
  factory Tenant.fromJson(Map<String, dynamic> json) {
    final problemas = <String>[];

    Map<String, dynamic> grupo(String chave) {
      final valor = json[chave];
      if (valor is Map<String, dynamic>) return valor;
      problemas.add('falta o grupo "$chave"');
      return const {};
    }

    String? texto(Map<String, dynamic> origem, String caminho, String chave) {
      final valor = origem[chave];
      if (valor is String && valor.trim().isNotEmpty) return valor.trim();
      problemas.add('falta "$caminho.$chave"');
      return null;
    }

    String? opcional(Map<String, dynamic> origem, String chave) {
      final valor = origem[chave];
      return valor is String && valor.trim().isNotEmpty ? valor.trim() : null;
    }

    String? cor(Map<String, dynamic> origem, String caminho, String chave) {
      final valor = texto(origem, caminho, chave);
      if (valor != null && !RegExp(r'^#[0-9A-Fa-f]{6}$').hasMatch(valor)) {
        problemas.add('"$caminho.$chave" deve ser #RRGGBB (veio "$valor")');
        return null;
      }
      return valor;
    }

    if (json['esquema'] != esquema) {
      problemas.add('"esquema" deve ser $esquema');
    }
    final id = texto(json, '', 'id');
    if (id != null && !RegExp(r'^[a-z0-9-]+$').hasMatch(id)) {
      problemas.add('"id" deve usar só a-z, 0-9 e hífen');
    }
    final app = grupo('app');
    final servidor = grupo('servidor');
    final tema = grupo('tema');
    final legal = grupo('legal');

    final nome = texto(app, 'app', 'nome');
    final androidId = texto(app, 'app', 'android_application_id');
    final iosId = texto(app, 'app', 'ios_bundle_id');
    final url = texto(servidor, 'servidor', 'url');
    if (url != null) {
      final uri = Uri.tryParse(url);
      final local = uri != null && (uri.host == 'localhost' || uri.host == '10.0.2.2');
      if (uri == null || !(uri.scheme == 'https' || (uri.scheme == 'http' && local))) {
        problemas.add('"servidor.url" deve ser https (http só para localhost e 10.0.2.2)');
      }
    }
    final servidorTenant = texto(servidor, 'servidor', 'tenant');
    if (servidorTenant != null && !RegExp(r'^[a-z0-9-]+$').hasMatch(servidorTenant)) {
      problemas.add('"servidor.tenant" deve usar só a-z, 0-9 e hífen');
    }
    final primaria = cor(tema, 'tema', 'cor_primaria');
    final secundaria = cor(tema, 'tema', 'cor_secundaria');
    final abertura = cor(tema, 'tema', 'cor_fundo_abertura');
    final privacidadeUrl = texto(legal, 'legal', 'privacidade_url');
    final privacidadeVersao = texto(legal, 'legal', 'privacidade_versao');
    final exclusao = texto(legal, 'legal', 'pedido_exclusao_url');

    final modulosBrutos = json['modulos'];
    final modulos = <String>[];
    if (modulosBrutos is List) {
      for (final modulo in modulosBrutos) {
        if (modulo is String && idsDeModulosLigaveis.contains(modulo)) {
          modulos.add(modulo);
        } else {
          problemas.add('módulo desconhecido em "modulos": $modulo (existem: ${idsDeModulosLigaveis.join(', ')})');
        }
      }
    } else {
      problemas.add('falta "modulos" (lista, pode ser vazia)');
    }

    final textosBrutos = json['textos'];
    final textos = <String, String>{
      if (textosBrutos is Map<String, dynamic>)
        for (final e in textosBrutos.entries)
          if (e.value is String) e.key: e.value as String,
    };

    if (problemas.isNotEmpty) throw TenantInvalido(problemas);

    return Tenant(
      slug: id!,
      nome: nome!,
      androidApplicationId: androidId!,
      iosBundleId: iosId!,
      servidorUrl: url!,
      servidorTenant: servidorTenant!,
      corPrimaria: primaria!,
      corSecundaria: secundaria!,
      corFundoAbertura: abertura!,
      fonte: opcional(tema, 'fonte'),
      textos: textos,
      privacidadeUrl: privacidadeUrl!,
      privacidadeVersao: privacidadeVersao!,
      termosUrl: opcional(legal, 'termos_url'),
      pedidoExclusaoUrl: exclusao!,
      suporteUrl: opcional(legal, 'suporte_url'),
      modulos: modulos,
    );
  }
}

class TenantInvalido implements Exception {
  TenantInvalido(this.problemas);

  final List<String> problemas;

  @override
  String toString() => 'Pacote de tenant inválido:\n${problemas.map((p) => '  - $p').join('\n')}';
}
