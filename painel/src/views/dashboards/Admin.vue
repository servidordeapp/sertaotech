<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import ProgressBar from 'primevue/progressbar';
import { useToast } from 'primevue/usetoast';
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
import { api } from '../../api.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../../edicao.js';
import { dataHora } from '../../formato.js';
import { brl, centavos, reais } from '../../orcamento.js';

const toast = useToast();
const edicao = useEdicao();
const ano = computed(() => edicao.value?.ano ?? null);

const dados = ref(null);
const erro = ref(null);
let ultimoPedido = 0;

async function carrega() {
  if (!ano.value) return;

  ultimoPedido += 1;
  const pedido = ultimoPedido;
  erro.value = null;

  try {
    const resposta = await api(`/api/painel/dashboard/admin/${ano.value}`);
    if (pedido === ultimoPedido) dados.value = resposta;
  } catch (e) {
    if (pedido !== ultimoPedido) return;

    // Com dados na tela, a ação já valeu: falha na recarga é aviso, não tela de erro.
    if (dados.value) toast.add({ severity: 'warn', summary: 'Não deu para atualizar a tela', detail: e.message, life: 5000 });
    else erro.value = e;
  }
}

watch(ano, () => {
  dados.value = null;
  carrega();
}, { immediate: true });

const ACOES = {
  'certificados.adicionou': 'Certificado adicionado', 'certificados.alterou': 'Certificado alterado', 'certificados.avisou': 'Aviso de certificados enviado',
  'certificados.descartou': 'Certificado descartado', 'certificados.emitiu': 'Certificados emitidos', 'certificados.preparou': 'Certificados preparados',
  'certificados.reenviou': 'Certificados reenviados', 'certificados.revogou': 'Certificado revogado',
  'cronograma.alterou': 'Slot do cronograma alterado', 'cronograma.apagou': 'Slot do cronograma apagado', 'cronograma.criou': 'Slot do cronograma criado',
  'cronograma.gerou': 'Slots do cronograma gerados', 'cronograma.link-desligado': 'Link do cronograma desligado', 'cronograma.link-novo': 'Novo link do cronograma',
  'ideias.apagou': 'Ideia apagada', 'ideias.criou': 'Ideia criada', 'ideias.moderou-comentario': 'Comentário de ideia moderado',
  'inscricoes.export': 'Lista de espera exportada',
  'lgpd.anonimizacao': 'Titular anonimizado (LGPD)', 'lgpd.consulta': 'Titular consultado (LGPD)',
  'orcamento.despesa.alterou': 'Despesa alterada', 'orcamento.despesa.anexou': 'Comprovante de despesa anexado', 'orcamento.despesa.apagou': 'Despesa apagada',
  'orcamento.despesa.criou': 'Despesa criada', 'orcamento.despesa.lote': 'Despesas planejadas em lote', 'orcamento.despesa.removeu-anexo': 'Comprovante de despesa removido',
  'orcamento.receita.alterou': 'Receita alterada', 'orcamento.receita.anexou': 'Anexo de receita adicionado', 'orcamento.receita.apagou': 'Receita apagada',
  'orcamento.receita.criou': 'Receita criada', 'orcamento.receita.removeu-anexo': 'Anexo de receita removido',
  'palestrante.alterou': 'Palestrante alterado', 'palestrante.apagou': 'Palestrante apagado', 'palestrante.criou': 'Palestrante criado',
  'palestrante.etapa': 'Palestrante mudou de etapa', 'palestrante.foto': 'Foto de palestrante enviada', 'palestrante.removeu-foto': 'Foto de palestrante removida',
  'palestrante.lista-de-espera': 'Lista de espera de palestrantes consultada',
  'perfil.alterou': 'Perfil próprio alterado', 'perfil.foto': 'Foto do próprio perfil enviada', 'perfil.removeu-foto': 'Foto do próprio perfil removida', 'perfil.trocou-senha': 'Senha trocada',
  'perfis.apagou': 'Perfil de acesso apagado', 'perfis.criou': 'Perfil de acesso criado', 'perfis.editou': 'Perfil de acesso editado',
  'pessoa.alterou': 'Pessoa alterada', 'pessoa.foto': 'Foto de pessoa enviada', 'pessoa.removeu-foto': 'Foto de pessoa removida',
  'usuarios.apagou': 'Usuário apagado', 'usuarios.criou': 'Usuário criado', 'usuarios.editou': 'Usuário editado',
};

const TIPOS = { participante: 'Participantes', palestrante: 'Palestrantes', patrocinador: 'Patrocinadores' };

const para = (name) => ({ name, query: { edicao: ano.value } });

/** Cada linha leva à tela onde a pendência se resolve; o dashboard da área tem a ação inline. */
const areas = computed(() => {
  const { curadoria: c, comercial: m, financeiro: f } = dados.value.areas;

  return [
    { titulo: 'Curadoria', itens: [
      { rotulo: 'Contatos de palestrantes para fazer', total: c.contatos_a_fazer, a: para('palestrantes') },
      { rotulo: 'Palestrantes na lista de espera', total: c.lista_de_espera, a: para('palestrantes') },
      { rotulo: 'Slots livres no cronograma', total: c.slots_livres, a: para('cronograma') },
      { rotulo: 'Ideias atrasadas', total: c.ideias_atrasadas, a: para('ideias'), alerta: true },
    ] },
    { titulo: 'Comercial', itens: [
      { rotulo: 'Negociações paradas há mais de 14 dias', total: m.negociacoes_paradas, a: para('orcamento'), alerta: true },
      { rotulo: 'Patrocinadores na lista de espera', total: m.lista_de_espera, a: para('orcamento') },
    ] },
    { titulo: 'Financeiro', itens: [
      { rotulo: 'Despesas vencidas ou a vencer em 15 dias', total: f.despesas_a_pagar, a: para('orcamento') },
      { rotulo: 'Pagamentos de patrocínio atrasados', total: f.receitas_atrasadas, a: para('orcamento'), alerta: true },
      { rotulo: 'Despesas pagas sem comprovante', total: f.sem_comprovante, a: para('orcamento') },
    ] },
  ];
});

const pendentes = computed(() => areas.value.flatMap((a) => a.itens).filter((i) => i.alerta).reduce((soma, i) => soma + i.total, 0));
const crescimento = computed(() => dados.value.lista_de_espera.ultimos_7_dias - dados.value.lista_de_espera.semana_anterior);
const pctEmail = computed(() => Math.min(100, Math.round((dados.value.emails.hoje / (dados.value.emails.limite_diario || 1)) * 100)));
const margem = computed(() => (dados.value.financeiro.margem == null ? null : `${(dados.value.financeiro.margem * 100).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`));
const rotuloDaAcao = (acao) => ACOES[acao] ?? acao;
const pct = (valor, meta) => (meta ? Math.min(100, Math.round((valor / meta) * 100)) : 0);

// ---- Metas ------------------------------------------------------------------

const editandoMetas = ref(false);
const metas = ref({ palestrantes: null, receita: null, inscritos: null, ingressos: [] });
const salvando = ref(false);
const erros = ref({});

const adicionaTipo = () => metas.value.ingressos.push({ tipo: '', meta: null });
const removeTipo = (indice) => metas.value.ingressos.splice(indice, 1);
const erroDosTipos = computed(() => Object.entries(erros.value).find(([campo]) => campo.startsWith('metas_ingressos'))?.[1]?.[0]);

function abreMetas() {
  metas.value = { palestrantes: dados.value.metas.palestrantes, receita: reais(dados.value.metas.receita_centavos), inscritos: dados.value.metas.inscritos, ingressos: dados.value.metas.ingressos.por_tipo.map(({ tipo, meta }) => ({ tipo, meta })) };
  erros.value = {};
  editandoMetas.value = true;
}

async function salvaMetas() {
  salvando.value = true;
  erros.value = {};

  try {
    await api(`/api/painel/edicoes/${ano.value}/metas`, {
      metodo: 'PUT',
      corpo: { meta_palestrantes: metas.value.palestrantes || null, meta_receita_centavos: metas.value.receita ? centavos(metas.value.receita) : null, meta_inscritos: metas.value.inscritos || null,
        // Linha pela metade (só o nome ou só o número) é rascunho: não vai.
        metas_ingressos: metas.value.ingressos.map((l) => ({ tipo: l.tipo?.trim(), meta: l.meta })).filter((l) => l.tipo && l.meta),
      },
    });
    editandoMetas.value = false;
    toast.add({ severity: 'success', summary: 'Metas salvas', life: 3000 });
    await carrega();
  } catch (e) {
    erros.value = e.erros ?? {};
    if (!Object.keys(erros.value).length) toast.add({ severity: 'error', summary: 'Não deu para salvar', detail: e.message, life: 5000 });
  } finally {
    salvando.value = false;
  }
}
</script>

<template>
  <Pagina eyebrow="Dashboard · admin" titulo="Dashboard" descricao="Visão geral do evento e da operação do painel.">
    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!dados" tipo="carregando" com-numeros />

    <template v-else>
      <section class="numeros">
        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Lista de espera</h2>
          <strong class="numero__valor">{{ dados.lista_de_espera.total }}</strong>
          <small class="apoio">
            {{ dados.lista_de_espera.ultimos_7_dias }} nos últimos 7 dias
            <template v-if="crescimento">· {{ crescimento > 0 ? '+' : '' }}{{ crescimento }} que na semana anterior</template>
          </small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Ingressos vendidos</h2>
          <strong class="numero__valor">{{ dados.metas.ingressos.vendidos }}<small v-if="dados.metas.inscritos"> de {{ dados.metas.inscritos }}</small></strong>
          <ProgressBar v-if="dados.metas.inscritos" :value="pct(dados.metas.ingressos.vendidos, dados.metas.inscritos)" :show-value="false" aria-label="Progresso da meta de ingressos" />
          <small v-else class="apoio">Sem meta definida</small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Pendências</h2>
          <strong class="numero__valor" :class="{ atrasado: pendentes }">{{ pendentes }}</strong>
          <small class="apoio">negociações paradas, ideias e pagamentos atrasados</small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">E-mails em 24 h</h2>
          <strong class="numero__valor">{{ dados.emails.hoje }}<small> de {{ dados.emails.limite_diario }}</small></strong>
          <ProgressBar :value="pctEmail" :show-value="false" :aria-label="`${pctEmail}% do limite diário`" />
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Usuários</h2>
          <strong class="numero__valor">{{ dados.acesso.usuarios }}</strong>
          <small v-if="dados.acesso.sem_perfil" class="apoio atrasado">{{ dados.acesso.sem_perfil }} sem perfil (sem acesso)</small>
          <RouterLink v-else :to="{ name: 'usuarios' }" class="apoio">Gerenciar usuários</RouterLink>
        </article>
      </section>

      <section class="financeiro" aria-labelledby="titulo-financeiro">
        <header class="financeiro__topo">
          <h2 id="titulo-financeiro" class="eyebrow">Financeiro · edição {{ ano }}</h2>
          <RouterLink :to="para('orcamento')" class="apoio">Abrir o orçamento</RouterLink>
        </header>

        <div class="numeros">
          <article class="cartao numero">
            <h3 class="eyebrow numero__rotulo">Saldo projetado</h3>
            <strong class="numero__valor" :class="{ atrasado: dados.financeiro.saldo_projetado < 0 }">{{ brl(dados.financeiro.saldo_projetado) }}</strong>
            <small class="apoio">{{ margem ? `margem de ${margem}` : 'sem receita contratada' }} · contratado − orçado</small>
          </article>

          <article class="cartao numero">
            <h3 class="eyebrow numero__rotulo">Caixa</h3>
            <strong class="numero__valor" :class="{ atrasado: dados.financeiro.caixa < 0 }">{{ brl(dados.financeiro.caixa) }}</strong>
            <small class="apoio">{{ brl(dados.financeiro.receita_recebida) }} recebidos − {{ brl(dados.financeiro.despesa_paga) }} pagos</small>
          </article>

          <article class="cartao numero">
            <h3 class="eyebrow numero__rotulo">Despesa comprometida</h3>
            <strong class="numero__valor">{{ brl(dados.financeiro.despesa_comprometida) }}<small> de {{ brl(dados.financeiro.despesa_orcada) }}</small></strong>
            <ProgressBar :value="pct(dados.financeiro.despesa_comprometida, dados.financeiro.despesa_orcada)" :show-value="false" aria-label="Parte do orçado já comprometida" />
          </article>

          <article class="cartao numero">
            <h3 class="eyebrow numero__rotulo">Receita contratada</h3>
            <strong class="numero__valor">{{ brl(dados.metas.contratado) }}<small v-if="dados.metas.receita_centavos"> de {{ brl(dados.metas.receita_centavos) }}</small></strong>
            <ProgressBar v-if="dados.metas.receita_centavos" :value="pct(dados.metas.contratado, dados.metas.receita_centavos)" :show-value="false" aria-label="Progresso da meta de patrocínio" />
            <small v-else class="apoio">Sem meta definida</small>
          </article>
        </div>
      </section>

      <div class="colunas">
        <div class="pilha">
          <section class="cartao">
            <h2 class="cartao__titulo">Pendências por área</h2>
            <p class="cartao__apoio">Os mesmos números que cada time vê no seu dashboard. Em vermelho, o que já passou do prazo.</p>

            <div v-for="area in areas" :key="area.titulo" class="area">
              <h3 class="eyebrow">{{ area.titulo }}</h3>
              <ul class="lista">
                <li v-for="item in area.itens" :key="item.rotulo" class="lista__item lista__item--linha" :class="{ 'lista__item--zero': !item.total }">
                  <RouterLink :to="item.a" class="lista__texto lista__link">{{ item.rotulo }}</RouterLink>
                  <strong class="mono" :class="{ atrasado: item.alerta && item.total }">{{ item.total }}</strong>
                </li>
              </ul>
            </div>
          </section>
        </div>

        <div class="pilha">
          <section class="cartao">
            <h2 class="cartao__titulo">Metas da edição</h2>

            <ul class="metas">
              <li>
                <span>Ingressos vendidos</span>
                <strong class="mono">{{ dados.metas.ingressos.vendidos }}<template v-if="dados.metas.inscritos"> / {{ dados.metas.inscritos }} · {{ pct(dados.metas.ingressos.vendidos, dados.metas.inscritos) }}%</template></strong>
                <ProgressBar v-if="dados.metas.inscritos" :value="pct(dados.metas.ingressos.vendidos, dados.metas.inscritos)" :show-value="false" aria-label="Progresso da meta de inscritos" />
                <small v-else class="apoio">Sem meta total definida</small>

                <ul v-if="dados.metas.ingressos.por_tipo.length" class="metas__tipos">
                  <li v-for="t in dados.metas.ingressos.por_tipo" :key="t.tipo">
                    <span>{{ t.tipo }}</span>
                    <strong class="mono">{{ t.vendidos }} / {{ t.meta }} · {{ pct(t.vendidos, t.meta) }}%</strong>
                    <ProgressBar :value="pct(t.vendidos, t.meta)" :show-value="false" :aria-label="`Progresso da meta de ${t.tipo}`" />
                  </li>
                </ul>
              </li>
              <li>
                <span>No palco</span>
                <strong class="mono">{{ dados.metas.no_palco }}<template v-if="dados.metas.palestrantes"> / {{ dados.metas.palestrantes }} · {{ pct(dados.metas.no_palco, dados.metas.palestrantes) }}%</template></strong>
                <ProgressBar v-if="dados.metas.palestrantes" :value="pct(dados.metas.no_palco, dados.metas.palestrantes)" :show-value="false" aria-label="Progresso da meta de palestrantes" />
                <small v-else class="apoio">Sem meta definida</small>
              </li>
              <li>
                <span>Patrocínio contratado</span>
                <strong class="mono">{{ brl(dados.metas.contratado) }}<template v-if="dados.metas.receita_centavos"> / {{ brl(dados.metas.receita_centavos) }} · {{ pct(dados.metas.contratado, dados.metas.receita_centavos) }}%</template></strong>
                <ProgressBar v-if="dados.metas.receita_centavos" :value="pct(dados.metas.contratado, dados.metas.receita_centavos)" :show-value="false" aria-label="Progresso da meta de patrocínio" />
                <small v-else class="apoio">Sem meta definida</small>
              </li>
            </ul>

            <Button v-if="dados.editavel" label="Editar metas" icon="pi pi-flag" size="small" severity="secondary" text class="numero__acao" @click="abreMetas" />
          </section>

          <section class="cartao">
            <h2 class="cartao__titulo">Lista de espera por tipo</h2>
            <p class="cartao__apoio">Quem preencheu o formulário no site. Ainda não são inscrições: o formulário de inscrição não existe.</p>
            <ul class="lista">
              <li v-for="(rotulo, tipo) in TIPOS" :key="tipo" class="lista__item lista__item--linha">
                <span class="lista__texto">{{ rotulo }}</span>
                <strong class="mono">{{ dados.lista_de_espera.por_tipo[tipo] ?? 0 }}</strong>
              </li>
            </ul>
            <RouterLink :to="{ name: 'metricas' }" class="ver-mais">Ver métricas da lista de espera</RouterLink>
          </section>

          <section class="cartao">
            <h2 class="cartao__titulo">Atividade recente</h2>
            <p v-if="!dados.auditoria.length" class="vazio">Nada registrado ainda.</p>
            <ul v-else class="lista">
              <li v-for="linha in dados.auditoria" :key="linha.id" class="lista__item">
                <div class="lista__texto">
                  <strong :title="linha.acao">{{ rotuloDaAcao(linha.acao) }}</strong>
                  <span class="apoio">{{ linha.quem ?? 'sistema' }}<template v-if="linha.alvo"> · {{ linha.alvo }}</template> · {{ dataHora(linha.quando) }}</span>
                </div>
              </li>
            </ul>
            <RouterLink :to="{ name: 'lgpd' }" class="ver-mais">Ver o registro completo</RouterLink>
          </section>
        </div>
      </div>

      <Dialog v-model:visible="editandoMetas" modal :draggable="false" :header="`Metas da edição ${ano}`" :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }">
        <form id="form-metas" class="form-meta" @submit.prevent="salvaMetas">
          <label for="meta-inscritos">Ingressos vendidos (total)</label>
          <InputNumber v-model="metas.inscritos" input-id="meta-inscritos" :min="1" :max="100000" :invalid="Boolean(erros.meta_inscritos)" />
          <small v-if="erros.meta_inscritos" class="campo__erro">{{ erros.meta_inscritos[0] }}</small>

          <fieldset class="tipos">
            <legend>Meta por tipo de ingresso</legend>
            <datalist id="tipos-de-ingresso">
              <option v-for="tipo in dados.metas.ingressos.tipos_conhecidos" :key="tipo" :value="tipo" />
            </datalist>

            <div v-for="(linha, i) in metas.ingressos" :key="i" class="tipos__linha">
              <InputText v-model="linha.tipo" list="tipos-de-ingresso" maxlength="60" placeholder="Nome do ingresso" :aria-label="`Nome do ingresso ${i + 1}`" />
              <InputNumber v-model="linha.meta" :min="1" :max="100000" placeholder="Meta" :aria-label="`Meta do ingresso ${i + 1}`" />
              <Button icon="pi pi-trash" severity="secondary" text size="small" :aria-label="`Remover ingresso ${i + 1}`" @click="removeTipo(i)" />
            </div>

            <small v-if="erroDosTipos" class="campo__erro">{{ erroDosTipos }}</small>
            <small v-else class="apoio">Use o nome exatamente como a plataforma de venda grava. Cupons da equipe não entram na contagem.</small>
            <Button label="Adicionar tipo" icon="pi pi-plus" size="small" severity="secondary" text class="tipos__novo" @click="adicionaTipo" />
          </fieldset>

          <label for="meta-palestrantes">Pessoas no palco</label>
          <InputNumber v-model="metas.palestrantes" input-id="meta-palestrantes" :min="1" :max="500" :invalid="Boolean(erros.meta_palestrantes)" />
          <small v-if="erros.meta_palestrantes" class="campo__erro">{{ erros.meta_palestrantes[0] }}</small>

          <label for="meta-receita">Meta de patrocínio</label>
          <InputNumber v-model="metas.receita" input-id="meta-receita" mode="currency" currency="BRL" locale="pt-BR" :min="0" :invalid="Boolean(erros.meta_receita_centavos)" />
          <small v-if="erros.meta_receita_centavos" class="campo__erro">{{ erros.meta_receita_centavos[0] }}</small>

          <small class="apoio">Campo vazio remove a meta.</small>
        </form>
        <template #footer>
          <Button label="Cancelar" severity="secondary" text @click="editandoMetas = false" />
          <Button label="Salvar" type="submit" form="form-metas" :loading="salvando" />
        </template>
      </Dialog>
    </template>
  </Pagina>
</template>

<style scoped src="./dashboard.css" />

<style scoped>
.area {
  margin-top: var(--space-5);
}

.financeiro {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.financeiro__topo {
  display: flex;
  gap: var(--space-4);
  align-items: baseline;
  justify-content: space-between;
}

.lista__item--zero {
  color: var(--text-muted);
}

.lista__item--zero .lista__link,
.lista__item--zero strong {
  font-weight: 400;
  color: var(--text-muted);
}

.lista__item--linha {
  justify-content: space-between;
}

.lista__link {
  color: inherit;
}

.metas {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
  padding: 0;
  margin: var(--space-3) 0 0;
  list-style: none;
}

.metas li {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 0.375rem var(--space-3);
}

.metas :deep(.p-progressbar),
.metas small {
  grid-column: 1 / -1;
}

.metas :deep(.p-progressbar) {
  height: 0.4rem;
}

.metas__tipos {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  grid-column: 1 / -1;
  padding: 0 0 0 var(--space-4);
  margin: var(--space-2) 0 0;
  list-style: none;
  border-left: 2px solid var(--border-default);
}

.tipos {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  padding: 0;
  margin: var(--space-3) 0;
  border: 0;
}

.tipos legend {
  padding: 0;
  margin-bottom: var(--space-2);
}

.tipos__linha {
  display: grid;
  grid-template-columns: 1fr 8rem auto;
  gap: var(--space-2);
  align-items: center;
}

.tipos__novo {
  align-self: flex-start;
}
</style>
