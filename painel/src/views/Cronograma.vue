<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import FormGerar from '../components/cronograma/FormGerar.vue';
import LinkParceiros from '../components/cronograma/LinkParceiros.vue';
import FormSlot from '../components/cronograma/FormSlot.vue';
import { api } from '../api.js';
import { auth, pode } from '../auth.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../edicao.js';
import { dia as formataDia } from '../orcamento.js';
import { CONFIRMADAS, rotulo, TRILHAS } from '../palestrantes.js';

const edicao = useEdicao();

const ano = computed(() => edicao.value?.ano ?? null);
const editavel = computed(() => (Boolean(edicao.value?.atual) || Boolean(auth.usuario?.admin)) && pode('cronograma.gerir'));

const slots = ref(null);
const palestrantes = ref([]);
const erro = ref(null);
const diaAtual = ref(null);
const editando = ref(null);
const gerando = ref(false);
const compartilhando = ref(false);

// Trocar de edição com uma resposta a caminho não pode pintar uma edição na tela da outra.
let ultimoPedido = 0;

async function carrega() {
  if (!ano.value) return;

  ultimoPedido += 1;
  const pedido = ultimoPedido;
  erro.value = null;

  try {
    const [cronograma, funil] = await Promise.all([
      api(`/api/painel/cronograma/${ano.value}`),
      api(`/api/painel/palestrantes/${ano.value}`),
    ]);

    if (pedido !== ultimoPedido) return;

    slots.value = cronograma.data;
    palestrantes.value = funil.data.map((p) => ({ ...p, confirmado: CONFIRMADAS.includes(p.status) }));
  } catch (e) {
    if (pedido === ultimoPedido) erro.value = e;
  }
}

const dias = computed(() => [...new Set((slots.value ?? []).map((s) => s.dia))].sort());
const locais = computed(() => [...new Set((slots.value ?? []).map((s) => s.local))].sort());

// Um dia sem slots (acabou de apagar o último) cai no primeiro que sobrou.
const diaVisivel = computed(() => (dias.value.includes(diaAtual.value) ? diaAtual.value : dias.value[0] ?? null));

// Uma coluna por local, com os slots do dia em ordem de horário: as trilhas paralelas ficam lado a lado.
const colunas = computed(() => locais.value
  .map((local) => ({ local, slots: slots.value.filter((s) => s.dia === diaVisivel.value && s.local === local) }))
  .filter((coluna) => coluna.slots.length));

const resumo = computed(() => {
  const todos = slots.value ?? [];
  const livres = todos.filter((s) => s.livre).length;
  const aConfirmar = todos.filter((s) => s.palestrante && !s.palestrante.confirmado).length;

  return { total: todos.length, livres, aConfirmar, ocupados: todos.length - livres };
});

function conteudo(slot) {
  if (slot.palestrante) return { titulo: slot.palestrante.nome, detalhe: slot.palestrante.titulo ?? slot.palestrante.empresa };

  return slot.ocupante ? { titulo: slot.ocupante, detalhe: null } : null;
}

function abre(slot) {
  if (editavel.value) editando.value = slot;
}

function aposGerar(dia) {
  diaAtual.value = dia;
  carrega();
}

watch(ano, () => {
  slots.value = null;
  editando.value = null;
  gerando.value = false;
  compartilhando.value = false;
  diaAtual.value = null;
  carrega();
}, { immediate: true });
</script>

<template>
  <Pagina
    :eyebrow="ano ? `Evento · edição ${ano}` : 'Evento'"
    titulo="Cronograma"
    descricao="Primeiro os slots livres, por dia e local; depois, quem ocupa cada um."
  >
    <template v-if="slots" #acoes>
      <div class="acoes">
        <Button label="Link para parceiros" icon="pi pi-share-alt" severity="secondary" text size="small" @click="compartilhando = true" />
        <Button v-if="editavel" label="Gerar slots" icon="pi pi-plus" size="small" @click="gerando = true" />
      </div>
    </template>

    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!slots" tipo="carregando" />

    <Estado
      v-else-if="!slots.length"
      tipo="vazio"
      titulo="Nenhum slot ainda"
      :texto="editavel ? 'Use “Gerar slots” para criar os horários livres de um local e de um dia.' : 'Esta edição não tem cronograma.'"
    />

    <template v-else>
      <p class="resumo">
        <strong>{{ resumo.total }}</strong> slots ·
        <strong>{{ resumo.livres }}</strong> livres ·
        <strong>{{ resumo.ocupados }}</strong> ocupados
        <template v-if="resumo.aConfirmar"> · <strong>{{ resumo.aConfirmar }}</strong> com palestrante a confirmar</template>
      </p>

      <div class="dias" role="tablist">
        <button
          v-for="d in dias"
          :key="d"
          type="button"
          role="tab"
          class="dias__aba"
          :class="{ 'dias__aba--ativa': d === diaVisivel }"
          :aria-selected="d === diaVisivel"
          @click="diaAtual = d"
        >
          {{ formataDia(d) }}
        </button>
      </div>

      <div class="grade">
        <section v-for="coluna in colunas" :key="coluna.local" class="coluna">
          <h2 class="coluna__titulo">{{ coluna.local }}</h2>

          <component
            :is="editavel ? 'button' : 'div'"
            v-for="slot in coluna.slots"
            :key="slot.id"
            class="slot"
            :class="{ 'slot--livre': slot.livre, 'slot--incerto': slot.palestrante && !slot.palestrante.confirmado }"
            :type="editavel ? 'button' : undefined"
            @click="abre(slot)"
          >
            <span class="slot__hora mono">{{ slot.inicio }}–{{ slot.fim }}</span>
            <span v-if="slot.trilha" class="slot__trilha">{{ rotulo(TRILHAS, slot.trilha) }}</span>
            <template v-if="conteudo(slot)">
              <strong class="slot__titulo">{{ conteudo(slot).titulo }}</strong>
              <span v-if="conteudo(slot).detalhe" class="slot__detalhe">{{ conteudo(slot).detalhe }}</span>
              <span v-if="slot.palestrante && !slot.palestrante.confirmado" class="slot__detalhe">a confirmar</span>
            </template>
            <span v-else class="slot__livre">Livre</span>
          </component>
        </section>
      </div>
    </template>

    <LinkParceiros v-if="compartilhando" :ano="ano" :editavel="editavel" @fechar="compartilhando = false" />
    <FormGerar v-if="gerando" :ano="ano" :dia="diaVisivel ?? ''" :locais="locais" @fechar="gerando = false" @salvo="aposGerar" />
    <FormSlot v-if="editando" :key="editando.id" :item="editando" :palestrantes="palestrantes" :locais="locais" @fechar="editando = null" @salvo="carrega" />
  </Pagina>
</template>

<style scoped>
.acoes {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  align-items: center;
}

.resumo {
  margin: 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.dias {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.dias__aba {
  padding: 0.375rem 0.875rem;
  font: inherit;
  font-weight: var(--fw-semibold);
  color: var(--text-strong);
  cursor: pointer;
  background: var(--surface-card);
  border: 1.5px solid var(--border-default);
  border-radius: var(--radius-pill);
}

.dias__aba--ativa {
  color: var(--sand-50);
  background: var(--espresso-800);
  border-color: var(--espresso-800);
}

.grade {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr));
  gap: var(--space-4);
  align-items: start;
}

.coluna {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  min-width: 0;
}

.coluna__titulo {
  margin: 0;
  font-family: var(--font-display);
  font-size: var(--text-md, 1rem);
  font-weight: var(--fw-semibold);
}

.slot {
  display: flex;
  flex-direction: column;
  gap: 0.125rem;
  padding: 0.625rem 0.75rem;
  font: inherit;
  color: inherit;
  text-align: left;
  background: var(--surface-card);
  border: 1.5px solid var(--border-default);
  border-radius: var(--radius-md);
}

button.slot {
  cursor: pointer;
}

button.slot:hover {
  border-color: var(--border-ink);
}

.slot--livre {
  background: transparent;
  border-style: dashed;
}

.slot--incerto {
  border-style: dashed;
  border-color: var(--amber-400);
}

.slot__hora {
  font-size: var(--text-xs);
  color: var(--text-muted);
}

.slot__trilha {
  font-size: var(--text-xs);
  color: var(--espresso-700);
}

.slot__titulo {
  font-size: var(--text-sm);
}

.slot__detalhe,
.slot__livre {
  font-size: var(--text-xs);
  color: var(--text-muted);
}
</style>
