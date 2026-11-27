import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../nucleo/contexto.dart';
import 'login_modulo.dart';

final _formatoEmail = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');

class TelaEmail extends ConsumerStatefulWidget {
  const TelaEmail({super.key});

  @override
  ConsumerState<TelaEmail> createState() => _TelaEmailState();
}

class _TelaEmailState extends ConsumerState<TelaEmail> {
  final _controle = TextEditingController();
  String? _erro;
  bool _enviando = false;

  @override
  void dispose() {
    _controle.dispose();
    super.dispose();
  }

  Future<void> _enviar() async {
    final t = ref.read(textosProvider);
    final email = _controle.text.trim().toLowerCase();

    if (!_formatoEmail.hasMatch(email)) {
      _mostraErro(t('email_invalido'));
      return;
    }

    setState(() {
      _enviando = true;
      _erro = null;
    });
    try {
      await ref.read(repositorioLoginProvider).pedirCodigo(email);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(t('codigo_enviado'))));
      context.push('/entrar/codigo', extra: email);
    } catch (erro) {
      if (mounted) _mostraErro(mensagemDoErro(erro, t));
    } finally {
      if (mounted) setState(() => _enviando = false);
    }
  }

  /// No campo e em aviso, como a constituição pede: nunca só em um dos dois.
  void _mostraErro(String mensagem) {
    setState(() => _erro = mensagem);
    // hideCurrent: o aviso novo não espera na fila atrás do anterior.
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(mensagem)));
  }

  @override
  Widget build(BuildContext context) {
    final t = ref.watch(textosProvider);
    final tenant = ref.watch(tenantProvider);

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Semantics(
                    label: tenant.nome,
                    child: Image.asset('assets/tenant/logo.png', height: 120, errorBuilder: (_, _, _) => const SizedBox(height: 120)),
                  ),
                  const SizedBox(height: 24),
                  Text(t('boas_vindas'), style: Theme.of(context).textTheme.titleLarge, textAlign: TextAlign.center),
                  const SizedBox(height: 24),
                  TextField(
                    controller: _controle,
                    keyboardType: TextInputType.emailAddress,
                    autofillHints: const [AutofillHints.email],
                    textInputAction: TextInputAction.done,
                    onSubmitted: (_) => _enviar(),
                    decoration: InputDecoration(labelText: t('email_rotulo'), hintText: t('email_dica'), errorText: _erro),
                  ),
                  const SizedBox(height: 16),
                  FilledButton(
                    onPressed: _enviando ? null : _enviar,
                    child: _enviando ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t('enviar_codigo')),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
