/// Única fonte dos textos do app (português). O pacote do tenant sobrepõe por chave.
const _padrao = <String, String>{
  'boas_vindas': 'Seus certificados, num só lugar.',
  'email_rotulo': 'Seu e-mail',
  'email_dica': 'O mesmo e-mail da inscrição',
  'email_invalido': 'Informe um e-mail válido.',
  'enviar_codigo': 'Enviar código',
  'codigo_enviado': 'Se houver certificados para este e-mail, enviamos um código. Ele vale 10 minutos.',
  'codigo_rotulo': 'Código de 6 dígitos',
  'codigo_invalido': 'Informe os 6 dígitos do código.',
  'entrar': 'Entrar',
  'pedir_novo_codigo': 'Pedir novo código',
  'aceite_privacidade': 'Li e aceito a política de privacidade',
  'aceite_obrigatorio': 'Aceite a política de privacidade para entrar.',
  'ver_politica': 'Ler a política de privacidade',
  'sem_conexao': 'Sem conexão. Confira a internet e tente de novo.',
  'erro_generico': 'Algo deu errado. Tente de novo.',
  'tentar_de_novo': 'Tentar de novo',
  'sair': 'Sair',
  'sair_confirmar': 'Sair do app?',
  'cancelar': 'Cancelar',
  'certificados_titulo': 'Meus certificados',
  'certificados_vazio': 'Ainda não há certificados para este e-mail.',
  'certificado_titulo': 'Certificado',
  'carga_horaria': 'Carga horária',
  'horas': 'h',
  'compartilhar': 'Compartilhar ou salvar',
  'copiar_codigo': 'Copiar código',
  'codigo_copiado': 'Código copiado.',
  'ver_validacao': 'Copiar link de validação',
  'link_copiado': 'Link copiado.',
  'pdf_offline': 'Sem conexão. Abra este certificado com internet ao menos uma vez para vê-lo depois sem conexão.',
  'privacidade_titulo': 'Privacidade e seus dados',
  'pedir_exclusao': 'Pedir exclusão dos meus dados',
  'tipo_participante': 'Participante',
  'tipo_palestrante': 'Palestrante',
  'tipo_ministrante': 'Ministrante',
  'tipo_organizacao': 'Organização',
  'edicao': 'edição',
  'modulo_exemplo': 'Exemplo',
};

/// Lê o texto por chave. Chave que não existe é erro de programação, não de usuário.
class Textos {
  const Textos([this._sobreposicoes = const {}]);

  final Map<String, String> _sobreposicoes;

  String call(String chave) {
    final valor = _sobreposicoes[chave] ?? _padrao[chave];
    if (valor == null) throw ArgumentError('Texto inexistente: $chave');
    return valor;
  }

  /// Chaves que o app conhece: o build avisa as que o tenant sobrepõe sem existir.
  static Iterable<String> get chaves => _padrao.keys;
}
