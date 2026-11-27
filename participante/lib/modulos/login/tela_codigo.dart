import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../nucleo/cliente_api.dart';
import '../../nucleo/contexto.dart';
import '../../nucleo/sessao.dart';
import 'login_modulo.dart';

/// Código de 6 dígitos + aceite da política de privacidade do tenant, que vai
/// à api com a versão do texto (LGPD: consentimento com versão e data).
class TelaCodigo extends ConsumerStatefulWidget {
  const TelaCodigo({super.key, required this.email});

  final String email;

  @override
  ConsumerState<TelaCodigo> createState() => _TelaCodigoState();
}

class _TelaCodigoState extends ConsumerState<TelaCodigo> {
  final _controle = TextEditingController();
  String? _erro;
  String? _erroAceite;
  bool _aceitou = false;
  bool _enviando = false;

  @override
  void dispose() {
    _controle.dispose();
    super.dispose();
  }

  void _mostraErro(String mensagem, {bool aceite = false}) {
    setState(() {
      if (aceite) {
        _erroAceite = mensagem;
      } else {
        _erro = mensagem;
      }
    });
    // hideCurrent: o aviso novo não espera na fila atrás do anterior.
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(mensagem)));
  }

  Future<void> _entrar() async {
    final t = ref.read(textosProvider);
    final codigo = _controle.text.trim();
    setState(() {
      _erro = null;
      _erroAceite = null;
    });

    if (!RegExp(r'^\d{6}$').hasMatch(codigo)) {
      _mostraErro(t('codigo_invalido'));
      return;
    }
    if (!_aceitou) {
      _mostraErro(t('aceite_obrigatorio'), aceite: true);
      return;
    }

    setState(() => _enviando = true);
    try {
      final sessao = await ref.read(repositorioLoginProvider).verificar(
            email: widget.email,
            codigo: codigo,
            aceiteVersao: ref.read(tenantProvider).privacidadeVersao,
          );
      await ref.read(sessaoProvider.notifier).entrar(sessao);
      // O redirect do roteador leva à lista quando a sessão muda.
    } on ErroDeApi catch (erro) {
      if (mounted) _mostraErro(erro.campos['codigo'] ?? mensagemDoErro(erro, t));
    } finally {
      if (mounted) setState(() => _enviando = false);
    }
  }

  Future<void> _pedirNovo() async {
    final t = ref.read(textosProvider);
    try {
      await ref.read(repositorioLoginProvider).pedirCodigo(widget.email);
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('codigo_enviado'))));
    } catch (erro) {
      if (mounted) _mostraErro(mensagemDoErro(erro, t));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = ref.watch(textosProvider);
    final tenant = ref.watch(tenantProvider);

    return Scaffold(
      appBar: AppBar(title: Text(widget.email, overflow: TextOverflow.ellipsis)),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(t('codigo_enviado')),
              const SizedBox(height: 16),
              TextField(
                controller: _controle,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
                autofillHints: const [AutofillHints.oneTimeCode],
                decoration: InputDecoration(labelText: t('codigo_rotulo'), errorText: _erro),
              ),
              const SizedBox(height: 8),
              CheckboxListTile(
                value: _aceitou,
                onChanged: (v) => setState(() => _aceitou = v ?? false),
                controlAffinity: ListTileControlAffinity.leading,
                contentPadding: EdgeInsets.zero,
                title: Text(t('aceite_privacidade')),
                subtitle: _erroAceite == null ? null : Text(_erroAceite!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
              ),
              TextButton(
                onPressed: () => ref.read(abreLinkProvider)(tenant.privacidadeUrl),
                child: Text(t('ver_politica')),
              ),
              const SizedBox(height: 8),
              FilledButton(
                onPressed: _enviando ? null : _entrar,
                child: _enviando ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t('entrar')),
              ),
              TextButton(onPressed: _pedirNovo, child: Text(t('pedir_novo_codigo'))),
            ],
          ),
        ),
      ),
    );
  }
}
