import { nextTick } from 'vue';

/**
 * Erro de formulário que o usuário não tem como não ver: aviso (Toast) com a
 * primeira mensagem e rolagem até o primeiro campo marcado. Devolve o que a tela
 * guarda: `erros` por campo e `geral`, a mensagem do topo quando o erro não é de
 * nenhum campo (rede, 500, 403).
 *
 * @param {{ add: Function }} toast
 * @param {{ message: string, erros?: Record<string, string[]> }} e
 * @param {string} formId id do <form>, para achar o primeiro erro na tela
 */
export function avisaErro(toast, e, formId) {
  const erros = e.erros ?? {};
  const campo = Object.keys(erros)[0];

  toast.add({
    severity: 'error',
    summary: campo ? 'Revise o formulário' : 'Não deu para salvar',
    detail: campo ? erros[campo][0] : e.message,
    life: 7000,
  });

  nextTick(() => {
    document.querySelector(`#${formId} .campo__erro, #${formId} .p-message`)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  });

  return { erros, geral: campo ? '' : e.message };
}
