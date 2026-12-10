<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Menu from 'primevue/menu';
import ProgressBar from 'primevue/progressbar';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
import { api, enviaArquivo } from '../../api.js';
import { pode } from '../../auth.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../../edicao.js';
import { brl, centavos, dia, reais, SITUACOES_DE_DESPESA } from '../../orcamento.js';

const toast = useToast();
const edicao = useEdicao();
const ano = computed(() => edicao.value?.ano ?? null);

const dados = ref(null);
const erro = ref(null);
let ultimoPedido = 0;

// Recarrega sem apagar a tela: ação inline não pode piscar o dashboard inteiro.
async function carrega() {
  if (!ano.value) return;

  ultimoPedido += 1;
  const pedido = ultimoPedido;
  erro.value = null;

  try {
    const resposta = await api(`/api/painel/dashboard/financeiro/${ano.value}`);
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

const gereDespesas = computed(() => dados.value?.editavel && pode('despesas.gerir'));
const gereReceitas = computed(() => dados.value?.editavel && pode('receitas.gerir'));
const t = computed(() => dados.value.totais);
const meta = computed(() => dados.value.meta.receita_centavos);
const pctMeta = computed(() => (meta.value ? Math.min(100, Math.round((t.value.receita_contratada / meta.value) * 100)) : 0));
const pctComprometido = computed(() => (t.value.despesa_orcada ? Math.min(100, Math.round((t.value.despesa_comprometida / t.value.despesa_orcada) * 100)) : 0));
const margem = computed(() => (t.value.margem == null ? null : `${(t.value.margem * 100).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`));
const maiorCategoria = computed(() => Math.max(1, ...dados.value.categorias.map((c) => Math.max(c.orcado, c.comprometido))));

const situacao = (despesa) => (despesa.vencida ? 'vencido' : despesa.status);
const receitaAtrasada = (receita) => receita.pagamento_previsto < dados.value.hoje;

function somaDias(base, n) {
  const d = new Date(`${base}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}

/** Roda uma ação, avisa o resultado e recarrega; falha vira toast e a tela fica como estava. */
async function acao(chamada, sucesso) {
  try {
    await chamada();
    if (sucesso) toast.add({ severity: 'success', summary: sucesso, life: 3000 });
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para concluir', detail: e.message, life: 5000 });
  }
}

const patch = (caminho, corpo, sucesso) => acao(() => api(caminho, { metodo: 'PATCH', corpo }), sucesso);
const patchDespesa = (despesa, corpo, sucesso) => patch(`/api/painel/orcamento/despesas/${despesa.id}`, corpo, sucesso);
const patchReceita = (receita, corpo, sucesso) => patch(`/api/painel/orcamento/receitas/${receita.id}`, corpo, sucesso);

// Um menu de datas só, reaproveitado por despesa e receita: um por linha pesaria a tela à toa.
const menuData = ref();
const alvo = ref({ tipo: null, item: null });

const opcoesDeData = computed(() => {
  const { tipo, item } = alvo.value;
  const campo = tipo === 'despesa' ? 'vencimento' : 'pagamento_previsto';

  return [{
    label: tipo === 'despesa' ? 'Vencimento para' : 'Pagamento previsto para',
    items: [[7, 'daqui a 1 semana'], [15, 'daqui a 15 dias'], [30, 'daqui a 30 dias']].map(([n, texto]) => ({
      label: texto,
      command: () => {
        const data = somaDias(dados.value.hoje, n);
        const nome = tipo === 'despesa' ? item.descricao : item.patrocinador;
        return (tipo === 'despesa' ? patchDespesa : patchReceita)(item, { [campo]: data }, `${nome}: ${dia(data)}`);
      },
    })),
  }];
});

function abreData(evento, tipo, item) {
  alvo.value = { tipo, item };
  menuData.value.toggle(evento);
}

// ---- Comprovante ------------------------------------------------------------

const arquivo = ref();
const despesaDoArquivo = ref(null);

function escolheComprovante(despesa) {
  despesaDoArquivo.value = despesa;
  arquivo.value.click();
}

async function anexa(evento) {
  const [pdf] = evento.target.files;
  evento.target.value = '';

  if (!pdf || !despesaDoArquivo.value) return;

  const despesa = despesaDoArquivo.value;
  await acao(() => enviaArquivo(`/api/painel/orcamento/despesas/${despesa.id}/anexo`, pdf), `${despesa.descricao}: comprovante anexado`);
}

// ---- Meta -------------------------------------------------------------------

const editandoMeta = ref(false);
const metaDigitada = ref(null);
const salvandoMeta = ref(false);
const erroDaMeta = ref('');

function abreMeta() {
  metaDigitada.value = reais(meta.value);
  erroDaMeta.value = '';
  editandoMeta.value = true;
}

async function salvaMeta() {
  salvandoMeta.value = true;
  erroDaMeta.value = '';

  try {
    await api(`/api/painel/edicoes/${ano.value}/metas`, { metodo: 'PUT', corpo: { meta_receita_centavos: metaDigitada.value ? centavos(metaDigitada.value) : null } });
    editandoMeta.value = false;
    toast.add({ severity: 'success', summary: 'Meta salva', life: 3000 });
    await carrega();
  } catch (e) {
    erroDaMeta.value = e.erros?.meta_receita_centavos?.[0] ?? e.message;
  } finally {
    salvandoMeta.value = false;
  }
}
</script>

<template>
  <Pagina eyebrow="Dashboard · financeiro" titulo="Dashboard" descricao="Receitas, despesas e saldo da edição.">
    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!dados" tipo="carregando" com-numeros />

    <template v-else>
      <section class="numeros">
        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Saldo projetado</h2>
          <strong class="numero__valor">{{ brl(t.saldo_projetado) }}</strong>
          <small class="apoio">{{ margem ? `margem de ${margem}` : 'sem receita contratada' }} · contratado − orçado</small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Caixa</h2>
          <strong class="numero__valor">{{ brl(t.caixa) }}</strong>
          <small class="apoio">{{ brl(t.receita_recebida) }} recebidos − {{ brl(t.despesa_paga) }} pagos</small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Despesa comprometida</h2>
          <strong class="numero__valor">{{ brl(t.despesa_comprometida) }}<small> de {{ brl(t.despesa_orcada) }}</small></strong>
          <ProgressBar :value="pctComprometido" :show-value="false" :aria-label="`${pctComprometido}% do orçado comprometido`" />
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Receita contratada</h2>
          <strong class="numero__valor">{{ brl(t.receita_contratada) }}<small v-if="meta"> de {{ brl(meta) }}</small></strong>
          <ProgressBar v-if="meta" :value="pctMeta" :show-value="false" :aria-label="`${pctMeta}% da meta`" />
          <Button
            v-if="gereReceitas"
            :label="meta ? 'Alterar meta' : 'Definir meta'"
            icon="pi pi-flag"
            size="small"
            severity="secondary"
            text
            class="numero__acao"
            @click="abreMeta"
          />
          <small v-else-if="!meta" class="apoio">Sem meta definida</small>
        </article>
      </section>

      <div class="colunas">
        <div class="pilha">
          <section v-if="dados.despesas" class="cartao">
            <h2 class="cartao__titulo">Despesas a pagar <span v-if="dados.despesas.a_pagar_total" class="mono">{{ dados.despesas.a_pagar_total }}</span></h2>
            <p class="cartao__apoio">Planejadas ou comprometidas, vencidas ou com vencimento nos próximos 15 dias.</p>

            <p v-if="!dados.despesas.a_pagar.length" class="vazio"><i class="pi pi-check-circle" /> Nada vencendo nos próximos 15 dias.</p>

            <ul v-else class="lista">
              <li v-for="despesa in dados.despesas.a_pagar" :key="despesa.id" class="lista__item">
                <div class="lista__texto">
                  <strong>{{ despesa.descricao }}</strong>
                  <span class="apoio" :class="{ atrasado: despesa.vencida }">
                    {{ brl(despesa.comprometido_centavos || despesa.orcado_centavos) }} · {{ despesa.categoria }} ·
                    {{ despesa.vencida ? 'vencida em' : 'vence em' }} {{ dia(despesa.vencimento) }}
                  </span>
                </div>
                <Tag class="tag-despesa" :class="`tag-despesa-${situacao(despesa)}`" :value="SITUACOES_DE_DESPESA[situacao(despesa)]" />
                <span v-if="gereDespesas" class="lista__acoes">
                  <Button
                    v-if="despesa.status === 'planejado'"
                    label="Comprometer"
                    icon="pi pi-lock"
                    size="small"
                    severity="secondary"
                    @click="patchDespesa(despesa, { status: 'comprometido' }, `${despesa.descricao}: comprometida`)"
                  />
                  <Button
                    v-else
                    label="Marcar como paga"
                    icon="pi pi-check"
                    size="small"
                    severity="secondary"
                    @click="patchDespesa(despesa, { status: 'pago' }, `${despesa.descricao}: paga`)"
                  />
                  <Button icon="pi pi-calendar" size="small" severity="secondary" text :aria-label="`Mudar vencimento de ${despesa.descricao}`" @click="abreData($event, 'despesa', despesa)" />
                </span>
              </li>
            </ul>
            <RouterLink :to="{ name: 'orcamento', query: { edicao: ano } }" class="ver-mais">Abrir o orçamento</RouterLink>
          </section>

          <section v-if="dados.receitas" class="cartao">
            <h2 class="cartao__titulo">Receitas atrasadas <span v-if="dados.receitas.atrasadas_total" class="mono">{{ dados.receitas.atrasadas_total }}</span></h2>
            <p class="cartao__apoio">Cotas fechadas ou assinadas com o pagamento previsto já vencido.</p>

            <p v-if="!dados.receitas.atrasadas.length" class="vazio"><i class="pi pi-check-circle" /> Nenhum pagamento atrasado.</p>

            <ul v-else class="lista">
              <li v-for="receita in dados.receitas.atrasadas" :key="receita.id" class="lista__item">
                <div class="lista__texto">
                  <strong>{{ receita.patrocinador }}</strong>
                  <span class="apoio" :class="{ atrasado: receitaAtrasada(receita) }">{{ brl(receita.valor_centavos) }} · {{ receita.cota }} · previsto para {{ dia(receita.pagamento_previsto) }}</span>
                </div>
                <span v-if="gereReceitas" class="lista__acoes">
                  <Button label="Marcar como recebida" icon="pi pi-check" size="small" severity="secondary" @click="patchReceita(receita, { status: 'pago' }, `${receita.patrocinador}: recebida`)" />
                  <Button icon="pi pi-calendar" size="small" severity="secondary" text :aria-label="`Reagendar pagamento de ${receita.patrocinador}`" @click="abreData($event, 'receita', receita)" />
                </span>
              </li>
            </ul>
          </section>
        </div>

        <div class="pilha">
          <section class="cartao">
            <h2 class="cartao__titulo">Orçamento por categoria</h2>
            <p class="cartao__apoio">Comprometido contra orçado. Em vermelho, o que já passou do orçado.</p>

            <p v-if="!dados.categorias.length" class="vazio">Nenhuma despesa lançada ainda.</p>

            <ul v-else class="funil">
              <li v-for="c in dados.categorias" :key="c.categoria" class="funil__linha funil__linha--categoria">
                <span class="funil__rotulo">{{ c.categoria }}</span>
                <span class="funil__barra" :class="{ 'funil__barra--estouro': c.comprometido > c.orcado }">
                  <span :style="{ width: `${(c.comprometido / maiorCategoria) * 100}%` }" />
                </span>
                <span class="mono funil__total">{{ brl(c.comprometido) }}<template v-if="c.comprometido > c.orcado"> ⚠</template></span>
              </li>
            </ul>
          </section>

          <section v-if="dados.despesas" class="cartao">
            <h2 class="cartao__titulo">Pendências de cadastro</h2>

            <p v-if="dados.despesas.sem_vencimento" class="pendencia">
              <i class="pi pi-calendar-times" />
              {{ dados.despesas.sem_vencimento }} {{ dados.despesas.sem_vencimento === 1 ? 'despesa em aberto sem vencimento' : 'despesas em aberto sem vencimento' }}
              <RouterLink :to="{ name: 'orcamento', query: { edicao: ano } }">definir</RouterLink>
            </p>

            <template v-if="dados.despesas.sem_comprovante">
              <p class="pendencia">
                <i class="pi pi-paperclip" />
                {{ dados.despesas.sem_comprovante }} {{ dados.despesas.sem_comprovante === 1 ? 'despesa paga sem comprovante' : 'despesas pagas sem comprovante' }}
              </p>
              <ul class="lista">
                <li v-for="despesa in dados.despesas.comprovantes" :key="despesa.id" class="lista__item">
                  <div class="lista__texto">
                    <strong>{{ despesa.descricao }}</strong>
                    <span class="apoio">{{ brl(despesa.comprometido_centavos) }} · {{ despesa.categoria }}</span>
                  </div>
                  <Button v-if="gereDespesas" label="Anexar PDF" icon="pi pi-upload" size="small" severity="secondary" @click="escolheComprovante(despesa)" />
                </li>
              </ul>
            </template>

            <p v-if="!dados.despesas.sem_vencimento && !dados.despesas.sem_comprovante" class="vazio"><i class="pi pi-check-circle" /> Cadastro em dia.</p>
          </section>
        </div>
      </div>

      <input ref="arquivo" type="file" accept="application/pdf" hidden @change="anexa">
      <Menu ref="menuData" :model="opcoesDeData" popup />

      <Dialog v-model:visible="editandoMeta" modal :draggable="false" :header="`Meta da edição ${ano}`" :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }">
        <form id="form-meta" class="form-meta" @submit.prevent="salvaMeta">
          <label for="meta-receita">Meta de patrocínio</label>
          <InputNumber v-model="metaDigitada" input-id="meta-receita" mode="currency" currency="BRL" locale="pt-BR" :min="0" :invalid="Boolean(erroDaMeta)" />
          <small v-if="erroDaMeta" class="campo__erro">{{ erroDaMeta }}</small>
          <small v-else class="apoio">Quanto a edição precisa contratar em patrocínio. Vazio remove a meta.</small>
        </form>
        <template #footer>
          <Button label="Cancelar" severity="secondary" text @click="editandoMeta = false" />
          <Button label="Salvar" type="submit" form="form-meta" :loading="salvandoMeta" />
        </template>
      </Dialog>
    </template>
  </Pagina>
</template>

<style scoped src="./dashboard.css" />

<style scoped>
.funil__linha--categoria {
  grid-template-columns: 9rem 1fr 6rem;
}

.funil__barra--estouro span {
  background: var(--brick-600);
}

.pendencia {
  display: flex;
  gap: var(--space-2);
  align-items: center;
  margin: var(--space-3) 0 0;
  font-size: var(--text-sm);
}
</style>
