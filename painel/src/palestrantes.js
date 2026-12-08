/** O que as telas de palestrantes compartilham: etapas, enums do cadastro e custo. */

/** Etapas do funil, na ordem; `saida` é lateral (quem recusou ou cancelou). */
export const ETAPAS = [
  { valor: 'prospeccao', rotulo: 'Prospecção' },
  { valor: 'convidado', rotulo: 'Convidado' },
  { valor: 'conversando', rotulo: 'Conversando' },
  { valor: 'confirmado', rotulo: 'Confirmado' },
  { valor: 'material', rotulo: 'Material recebido' },
  { valor: 'logistica', rotulo: 'Logística fechada' },
  { valor: 'palestrou', rotulo: 'Palestrou' },
  { valor: 'recusou', rotulo: 'Recusou', saida: true },
  { valor: 'cancelou', rotulo: 'Cancelou', saida: true },
];

/** Quem está no palco: o custo desta turma é o que a edição já assumiu. */
export const CONFIRMADAS = ['confirmado', 'material', 'logistica', 'palestrou'];

/** Quem recusou ou cancelou: fora do funil, não ocupa slot. */
export const SAIDAS = ['recusou', 'cancelou'];

export const GENEROS = [
  { valor: 'feminino', rotulo: 'Feminino' },
  { valor: 'masculino', rotulo: 'Masculino' },
  { valor: 'nao_binario', rotulo: 'Não binário' },
  { valor: 'outro', rotulo: 'Outro' },
  { valor: 'nao_informado', rotulo: 'Não informado' },
];

/** As trilhas da edição (site/src/data/trilhas-2027.ts). */
export const TRILHAS = [
  { valor: 'principal', rotulo: 'Principal' },
  { valor: 'robotica', rotulo: 'Robótica' },
  { valor: 'negocios', rotulo: 'Negócios' },
  { valor: 'senior', rotulo: 'Sênior+' },
];

export const FORMATOS = [
  { valor: 'keynote', rotulo: 'Keynote' },
  { valor: 'palestra', rotulo: 'Palestra' },
  { valor: 'microtalk', rotulo: 'Microtalk' },
  { valor: 'minicurso', rotulo: 'Minicurso' },
  { valor: 'roda', rotulo: 'Roda de conversa' },
];

export const ORIGENS = [
  { valor: 'convite', rotulo: 'Convite direto' },
  { valor: 'chamada', rotulo: 'Chamada de palestras' },
  { valor: 'lista_de_espera', rotulo: 'Lista de espera' },
];

export const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

export const rotulo = (lista, valor) => lista.find((item) => item.valor === valor)?.rotulo ?? '';

export const custoTotal = (p) => p.cache_centavos + p.deslocamento_centavos + p.hospedagem_centavos;
