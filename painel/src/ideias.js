/** O que as telas do backlog de ideias compartilham: enums e ordenação. */

export const TIPOS = [
  { valor: 'ideia', rotulo: 'Ideia' },
  { valor: 'acao', rotulo: 'Ação' },
];

export const CATEGORIAS = [
  { valor: 'programacao', rotulo: 'Programação' },
  { valor: 'patrocinio', rotulo: 'Patrocínio' },
  { valor: 'marketing', rotulo: 'Marketing' },
  { valor: 'comunidade', rotulo: 'Comunidade' },
  { valor: 'infraestrutura', rotulo: 'Infraestrutura' },
  { valor: 'financeiro', rotulo: 'Financeiro' },
  { valor: 'outro', rotulo: 'Outro' },
];

/** As colunas do quadro, na ordem do caminho de uma ideia. */
export const STATUS = [
  { valor: 'nova', rotulo: 'Nova' },
  { valor: 'avaliando', rotulo: 'Avaliando' },
  { valor: 'aprovada', rotulo: 'Aprovada' },
  { valor: 'andamento', rotulo: 'Em andamento' },
  { valor: 'concluida', rotulo: 'Concluída' },
  { valor: 'descartada', rotulo: 'Descartada' },
];

export const PRIORIDADES = [
  { valor: 'alta', rotulo: 'Alta' },
  { valor: 'media', rotulo: 'Média' },
  { valor: 'baixa', rotulo: 'Baixa' },
];

export const ESFORCOS = [
  { valor: 'baixo', rotulo: 'Baixo' },
  { valor: 'medio', rotulo: 'Médio' },
  { valor: 'alto', rotulo: 'Alto' },
];

const PESO = { alta: 0, media: 1, baixa: 2 };

/** Dentro da coluna: mais votada primeiro, depois prioridade, depois a mais antiga. */
export const porRelevancia = (a, b) => b.votos - a.votos || PESO[a.prioridade] - PESO[b.prioridade] || a.id - b.id;

/** "2/5" do checklist, ou null quando não há. */
export function progresso(ideia) {
  const total = ideia.checklist.length;

  return total ? `${ideia.checklist.filter((c) => c.feito).length}/${total}` : null;
}
