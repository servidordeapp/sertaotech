<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Menu from 'primevue/menu';
import ProgressBar from 'primevue/progressbar';
import { useToast } from 'primevue/usetoast';
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
import TagFunil from '../../components/orcamento/TagFunil.vue';
import { api } from '../../api.js';
import { pode } from '../../auth.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../../edicao.js';
import { brl, centavos, COTAS, dia, ETAPAS, reais } from '../../orcamento.js';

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
    const resposta = await api(`/api/painel/dashboard/comercial/${ano.value}`);
    if (pedido === ultimoPedido) dados.value = resposta;
  } catch (e) {
    if (pedido === ultimoPedido) erro.value = e;
  }
}

watch(ano, () => {
  dados.value = null;
  carrega();
}, { immediate: true });

const gere = computed(() => dados.value?.editavel && pode('receitas.gerir'));
const f = computed(() => dados.value.funil);
const meta = computed(() => dados.value.meta.receita_centavos);
const pctMeta = computed(() => (meta.value ? Math.min(100, Math.round((f.value.contratado / meta.value) * 100)) : 0));
const maiorEtapa = computed(() => Math.max(1, ...ETAPAS.map((e) => f.value.por_etapa[e.valor]?.total ?? 0)));
const atrasado = (receita) => receita.pagamento_previsto && receita.pagamento_previsto < dados.value.hoje;

function somaDias(base, n) {
  const d = new Date(`${base}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}

/** Roda uma ação, avisa o resultado e recarrega; falha vira toast e a tela fica como estava. */
async function acao(caminho, metodo, corpo, sucesso) {
  try {
    await api(caminho, { metodo, corpo });
    if (sucesso) toast.add({ severity: 'success', summary: sucesso, life: 3000 });
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para concluir', detail: e.message, life: 5000 });
  }
}

const patch = (receita, corpo, sucesso) => acao(`/api/painel/orcamento/receitas/${receita.id}`, 'PATCH', corpo, sucesso);

// Um menu só por tipo, reaproveitado: um por linha pesaria a tela à toa.
const menuEtapa = ref();
const menuData = ref();
const alvo = ref(null);

const opcoesDeEtapa = computed(() => [{
  label: 'Mover para',
  items: ETAPAS.filter((e) => e.valor !== alvo.value?.status).map((e) => ({
    label: e.rotulo,
    command: () => patch(alvo.value, { status: e.valor }, `${alvo.value.patrocinador}: ${e.rotulo}`),
  })),
}]);

const opcoesDeData = computed(() => [{
  label: 'Pagamento previsto para',
  items: [[7, 'daqui a 1 semana'], [15, 'daqui a 15 dias'], [30, 'daqui a 30 dias']].map(([n, texto]) => ({
    label: texto,
    command: () => patch(alvo.value, { pagamento_previsto: somaDias(dados.value.hoje, n) }, `${alvo.value.patrocinador}: previsto para ${dia(somaDias(dados.value.hoje, n))}`),
  })),
}]);

function abre(menu, evento, receita) {
  alvo.value = receita;
  menu.toggle(evento);
}

const adicionando = ref(null);

/** Entra com o valor da cota do kit, quando o nome bate; senão R$ 0, a definir no orçamento. */
async function adicionaDaLista(candidato) {
  adicionando.value = candidato.id;
  const valor = (COTAS[ano.value] ?? []).find((c) => c.nome === candidato.cota)?.valor;

  await acao(`/api/painel/orcamento/${ano.value}/receitas`, 'POST', {
    patrocinador: candidato.empresa,
    cota: candidato.cota || 'A definir',
    valor_centavos: centavos(valor ?? 0),
    waitlist_entry_id: candidato.id,
  }, valor ? `${candidato.empresa} entrou no funil` : `${candidato.empresa} entrou no funil — defina o valor no orçamento`);

  adicionando.value = null;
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
  <Pagina eyebrow="Dashboard · comercial" titulo="Dashboard" descricao="Funil de patrocínio: cotas, receitas e feedback dos patrocinadores.">
    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!dados" tipo="carregando" com-numeros />

    <template v-else>
      <section class="numeros">
        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Contratado</h2>
          <strong class="numero__valor">{{ brl(f.contratado) }}<small v-if="meta"> de {{ brl(meta) }}</small></strong>
          <ProgressBar v-if="meta" :value="pctMeta" :show-value="false" :aria-label="`${pctMeta}% da meta`" />
          <Button
            v-if="gere"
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

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Em negociação</h2>
          <strong class="numero__valor">{{ brl(f.em_negociacao) }}</strong>
          <small class="apoio">prospecção, proposta e negociação</small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Recebido</h2>
          <strong class="numero__valor">{{ brl(f.pago) }}</strong>
          <small class="apoio">{{ brl(f.contratado - f.pago) }} ainda a receber</small>
        </article>
      </section>

      <div class="colunas">
        <div class="pilha">
          <section class="cartao">
            <h2 class="cartao__titulo">Pagamentos a acompanhar</h2>
            <p class="cartao__apoio">Cotas fechadas ou assinadas, ainda não pagas. O que vence primeiro fica no topo.</p>

            <p v-if="!f.a_receber.length" class="vazio"><i class="pi pi-check-circle" /> Nada a receber no momento.</p>

            <ul v-else class="lista">
              <li v-for="receita in f.a_receber" :key="receita.id" class="lista__item">
                <div class="lista__texto">
                  <strong>{{ receita.patrocinador }}</strong>
                  <span class="apoio" :class="{ atrasado: atrasado(receita) }">
                    {{ brl(receita.valor_centavos) }} · {{ receita.cota }} ·
                    <template v-if="receita.pagamento_previsto">{{ atrasado(receita) ? 'atrasado desde' : 'previsto para' }} {{ dia(receita.pagamento_previsto) }}</template>
                    <template v-else>sem data prevista</template>
                  </span>
                </div>
                <TagFunil :etapa="receita.status" />
                <span v-if="gere" class="lista__acoes">
                  <Button label="Marcar como pago" icon="pi pi-check" size="small" severity="secondary" @click="patch(receita, { status: 'pago' }, `${receita.patrocinador}: pago`)" />
                  <Button icon="pi pi-calendar" size="small" severity="secondary" text :aria-label="`Reagendar pagamento de ${receita.patrocinador}`" @click="abre(menuData, $event, receita)" />
                </span>
              </li>
            </ul>
          </section>

          <section class="cartao">
            <h2 class="cartao__titulo">Negociações paradas</h2>
            <p class="cartao__apoio">Em prospecção, proposta ou negociação, sem mudança há mais de 14 dias.</p>

            <p v-if="!f.paradas.length" class="vazio"><i class="pi pi-check-circle" /> Nenhuma negociação parada.</p>

            <ul v-else class="lista">
              <li v-for="receita in f.paradas" :key="receita.id" class="lista__item">
                <div class="lista__texto">
                  <strong>{{ receita.patrocinador }}</strong>
                  <span class="apoio atrasado">{{ receita.dias_parada }} dias sem mudança · {{ receita.cota }} · {{ brl(receita.valor_centavos) }}</span>
                </div>
                <TagFunil :etapa="receita.status" />
                <Button v-if="gere" icon="pi pi-arrow-right-arrow-left" size="small" severity="secondary" text :aria-label="`Mover ${receita.patrocinador} de etapa`" @click="abre(menuEtapa, $event, receita)" />
              </li>
            </ul>
          </section>

          <section v-if="f.lista_de_espera.total" class="cartao">
            <h2 class="cartao__titulo">Da lista de espera <span class="mono">{{ f.lista_de_espera.total }}</span></h2>
            <p class="cartao__apoio">Empresas que preencheram o formulário de patrocínio no site e ainda não estão no funil.</p>

            <ul class="lista">
              <li v-for="candidato in f.lista_de_espera.itens" :key="candidato.id" class="lista__item">
                <div class="lista__texto">
                  <strong>{{ candidato.empresa }}</strong>
                  <span v-if="candidato.cota" class="apoio">cota pretendida: {{ candidato.cota }}</span>
                </div>
                <Button
                  v-if="gere"
                  label="Adicionar ao funil"
                  icon="pi pi-plus"
                  size="small"
                  severity="secondary"
                  :loading="adicionando === candidato.id"
                  @click="adicionaDaLista(candidato)"
                />
              </li>
            </ul>
            <RouterLink v-if="f.lista_de_espera.total > f.lista_de_espera.itens.length" :to="{ name: 'orcamento', query: { edicao: ano } }" class="ver-mais">
              Ver os {{ f.lista_de_espera.total }} candidatos
            </RouterLink>
          </section>
        </div>

        <div class="pilha">
          <section class="cartao">
            <h2 class="cartao__titulo">Funil de patrocínio</h2>
            <ul class="funil">
              <li v-for="etapa in ETAPAS" :key="etapa.valor" class="funil__linha">
                <span class="funil__rotulo">{{ etapa.rotulo }}</span>
                <span class="funil__barra"><span :style="{ width: `${((f.por_etapa[etapa.valor]?.total ?? 0) / maiorEtapa) * 100}%` }" /></span>
                <span class="mono funil__total">{{ f.por_etapa[etapa.valor]?.total ?? 0 }}</span>
              </li>
            </ul>
            <RouterLink :to="{ name: 'orcamento', query: { edicao: ano } }" class="ver-mais">Abrir o funil completo</RouterLink>
          </section>

          <section v-if="dados.feedback && dados.feedback.respostas" class="cartao">
            <h2 class="cartao__titulo">Feedback dos patrocinadores</h2>
            <p class="feedback">
              <strong class="feedback__nota">{{ dados.feedback.nota_media }}</strong>
              <span class="apoio">nota média · {{ dados.feedback.respostas }} {{ dados.feedback.respostas === 1 ? 'resposta' : 'respostas' }} · {{ dados.feedback.querem_voltar }} querem voltar</span>
            </p>
            <RouterLink :to="{ name: 'feedback', query: { edicao: ano } }" class="ver-mais">Ler as respostas</RouterLink>
          </section>
        </div>
      </div>

      <Menu ref="menuEtapa" :model="opcoesDeEtapa" popup />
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

<style scoped>
.numeros {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: var(--space-4);
}

.numero {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
}

.numero__rotulo {
  font-weight: 400;
  line-height: inherit;
}

.numero__valor {
  font-family: var(--font-display);
  font-size: var(--text-3xl);
  font-weight: var(--fw-bold);
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
  letter-spacing: -0.02em;
  color: var(--text-strong);
}

.numero__valor small {
  font-family: var(--font-body);
  font-size: var(--text-sm);
  font-weight: 400;
  letter-spacing: 0;
  color: var(--text-muted);
}

.numero__acao {
  align-self: flex-start;
  margin-top: 0.25rem;
}

.numero :deep(.p-progressbar) {
  height: 0.4rem;
}

.apoio {
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.atrasado {
  font-weight: var(--fw-semibold);
  color: var(--brick-600);
}

.pilha {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.colunas {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(26rem, 100%), 1fr));
  gap: var(--space-4);
  align-items: start;
}

.lista,
.funil {
  display: flex;
  flex-direction: column;
  padding: 0;
  margin: var(--space-3) 0 0;
  list-style: none;
}

.lista__item {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  align-items: center;
  padding: var(--space-3) 0;
  border-top: 1px solid var(--border-default);
}

.lista__texto {
  display: flex;
  flex: 1 1 12rem;
  flex-direction: column;
  min-width: 0;
}

.lista__link {
  font-weight: var(--fw-semibold);
  color: inherit;
}

.lista__acoes {
  display: flex;
  gap: var(--space-1);
  align-items: center;
}

.lista__barra {
  flex: 0 0 8rem;
  height: 0.4rem;
}

.funil__linha {
  display: grid;
  grid-template-columns: 9rem 1fr 2rem;
  gap: var(--space-3);
  align-items: center;
  padding: 0.25rem 0;
  font-size: var(--text-sm);
}

.funil__barra {
  height: 0.5rem;
  background: var(--sand-200);
  border-radius: var(--radius-pill);
}

.funil__barra span {
  display: block;
  height: 100%;
  background: var(--amber-600);
  border-radius: inherit;
}

.funil__barra--saida span {
  background: var(--espresso-400);
}

.funil__total {
  text-align: right;
}

.pendencias,
.ver-mais {
  display: block;
  margin: var(--space-3) 0 0;
  font-size: var(--text-sm);
}

.vazio {
  display: flex;
  gap: var(--space-2);
  align-items: center;
  margin: var(--space-3) 0 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.form-meta {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.campo__erro {
  color: var(--brick-600);
}

@media (max-width: 47.99rem) {
  .funil__linha {
    grid-template-columns: 7rem 1fr 2rem;
  }
}


.feedback {
  display: flex;
  gap: var(--space-3);
  align-items: baseline;
  margin: var(--space-3) 0 0;
}

.feedback__nota {
  font-family: var(--font-display);
  font-size: var(--text-3xl);
  font-weight: var(--fw-bold);
  line-height: 1;
}
</style>
