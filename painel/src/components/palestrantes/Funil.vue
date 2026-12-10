<script setup>
import { computed, ref } from 'vue';
import Button from 'primevue/button';
import Menu from 'primevue/menu';
import SelectButton from 'primevue/selectbutton';
import { brl, brlCurto, dia } from '../../orcamento.js';
import { CONFIRMADAS, custoTotal, ETAPAS, FORMATOS, rotulo, TRILHAS } from '../../palestrantes.js';
import TagFunil from '../orcamento/TagFunil.vue';

const props = defineProps({
  palestrantes: { type: Array, required: true },
  listaDeEspera: { type: Array, required: true },
  responsaveis: { type: Array, required: true },
  editavel: { type: Boolean, required: true },
  hoje: { type: String, required: true },
});

const emit = defineEmits(['editar', 'mover', 'da-lista']);

const etapaNoCelular = ref(ETAPAS[0].valor);

const confirmados = computed(() => props.palestrantes.filter((p) => CONFIRMADAS.includes(p.status)));
const custoConfirmado = computed(() => confirmados.value.reduce((soma, p) => soma + custoTotal(p), 0));

// As duas saídas dividem uma coluna só: cada uma com a sua teria 9 colunas.
const colunas = computed(() => [
  ...ETAPAS.filter((e) => !e.saida).map((e) => ({ ...e, itens: props.palestrantes.filter((p) => p.status === e.valor) })),
  { valor: 'saiu', rotulo: 'Saíram do funil', itens: props.palestrantes.filter((p) => ETAPAS.find((e) => e.valor === p.status)?.saida) },
]);

const opcoesDeEtapaNoCelular = computed(() => colunas.value.map((c) => ({ valor: c.valor, rotulo: `${c.rotulo} ${c.itens.length}` })));

// Um menu só, reaproveitado: um por cartão pesaria a tela à toa.
const menu = ref();
const alvo = ref(null);
const opcoesDeMover = computed(() => [{
  label: 'Mover para',
  items: ETAPAS
    .filter((etapa) => etapa.valor !== alvo.value?.status)
    .map((etapa) => ({ label: etapa.rotulo, command: () => emit('mover', alvo.value, etapa.valor) })),
}]);

function abreMenu(evento, palestrante) {
  alvo.value = palestrante;
  menu.value.toggle(evento);
}

const responsavelDe = (p) => props.responsaveis.find((r) => r.id === p.responsavel_id);
const responsavel = (p) => responsavelDe(p)?.nome;

const atrasado = (p) => p.proximo_contato && p.proximo_contato < props.hoje && !['palestrou', 'recusou', 'cancelou'].includes(p.status);
</script>

<template>
  <div class="funil-palestrantes">
    <span class="soma">
      {{ palestrantes.length }} no funil · {{ confirmados.length }} no palco · custo assumido {{ brl(custoConfirmado) }}
    </span>

    <section v-if="listaDeEspera.length" class="cartao">
      <h2 class="cartao__titulo">Da lista de espera</h2>
      <p class="cartao__apoio">Quem preencheu o formulário de palestrante no site. Vira ficha no funil depois de você conferir.</p>

      <ul class="lista">
        <li v-for="candidato in listaDeEspera" :key="candidato.id" class="lista__item">
          <strong>{{ candidato.nome }}</strong>
          <span v-if="candidato.titulo_proposta" class="lista__tema">{{ candidato.titulo_proposta }}</span>
          <span class="lista__acao">
            <TagFunil v-if="candidato.etapa" :etapa="candidato.etapa" :etapas="ETAPAS" />
            <Button v-else-if="editavel" label="Adicionar ao funil" icon="pi pi-plus" size="small" severity="secondary" @click="$emit('da-lista', candidato)" />
          </span>
        </li>
      </ul>
    </section>

    <SelectButton
      v-model="etapaNoCelular"
      class="so-celular"
      :options="opcoesDeEtapaNoCelular"
      option-label="rotulo"
      option-value="valor"
      :allow-empty="false"
      aria-label="Etapa do funil"
    />

    <!-- Grade de CSS + "Mover para", como no funil de patrocínio: funciona no celular e no teclado. -->
    <div class="funil">
      <section
        v-for="coluna in colunas"
        :key="coluna.valor"
        class="coluna"
        :class="{ 'coluna--no-celular': coluna.valor === etapaNoCelular }"
        :aria-label="coluna.rotulo"
      >
        <header class="coluna__topo">
          <TagFunil v-if="coluna.valor !== 'saiu'" :etapa="coluna.valor" :etapas="ETAPAS" />
          <strong v-else class="coluna__titulo">{{ coluna.rotulo }}</strong>
          <span class="mono coluna__soma">
            {{ coluna.itens.length }} · {{ brlCurto(coluna.itens.reduce((soma, p) => soma + custoTotal(p), 0)) }}
          </span>
        </header>

        <article v-for="p in coluna.itens" :key="p.id" class="ficha">
          <div class="ficha__topo">
            <img v-if="p.foto_url" :src="p.foto_url" alt="" class="ficha__foto" loading="lazy">
            <button v-if="editavel" type="button" class="ficha__nome" @click="$emit('editar', p)">{{ p.nome }}</button>
            <strong v-else class="ficha__nome">{{ p.nome }}</strong>
            <Button
              v-if="editavel"
              icon="pi pi-ellipsis-h"
              severity="secondary"
              text
              rounded
              size="small"
              :aria-label="`Mover ${p.nome}, hoje em ${rotulo(ETAPAS, p.status)}`"
              aria-haspopup="true"
              @click="abreMenu($event, p)"
            />
          </div>
          <div class="ficha__meio">
            <span class="mono ficha__tag">{{ [rotulo(TRILHAS, p.trilha), rotulo(FORMATOS, p.formato)].filter(Boolean).join(' · ') || 'sem trilha' }}</span>
            <strong v-if="custoTotal(p)" class="ficha__valor">{{ brl(custoTotal(p)) }}</strong>
          </div>
          <div v-if="coluna.valor === 'saiu'" class="ficha__data">
            <TagFunil :etapa="p.status" :etapas="ETAPAS" />
            {{ p.motivo_saida }}
          </div>
          <div v-else-if="p.proximo_contato" class="ficha__data" :class="{ 'ficha__data--atrasado': atrasado(p) }">
            <i class="pi pi-calendar" />
            Falar em {{ dia(p.proximo_contato) }}<span v-if="atrasado(p)"> (atrasado)</span>
          </div>
          <div v-if="responsavel(p)" class="ficha__data"><img v-if="responsavelDe(p).foto_url" :src="responsavelDe(p).foto_url" alt="" class="ficha__resp" loading="lazy"><i v-else class="pi pi-user" />{{ responsavel(p) }}</div>
          <div v-if="p.uf" class="ficha__data"><i class="pi pi-map-marker" />{{ p.cidade ? `${p.cidade}/${p.uf}` : p.uf }}</div>
        </article>

        <p v-if="!coluna.itens.length" class="coluna__vazia">Ninguém nesta etapa.</p>
      </section>
    </div>

    <Menu ref="menu" :model="opcoesDeMover" popup />
  </div>
</template>

<style scoped>
.funil-palestrantes {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.soma {
  font-size: 0.8125rem;
  color: var(--text-muted);
}

.lista {
  padding: 0;
  margin: 0;
  list-style: none;
}

.lista__item {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  align-items: center;
  padding: 0.625rem 0;
  font-size: var(--text-sm);
}

.lista__item + .lista__item {
  border-top: 1px solid var(--border-subtle);
}

.lista__tema {
  font-size: var(--text-xs);
  color: var(--text-muted);
}

.lista__acao {
  margin-left: auto;
}

.funil {
  display: grid;
  grid-template-columns: repeat(8, minmax(11rem, 1fr));
  gap: 0.625rem;
  padding-bottom: var(--space-3);
  overflow-x: auto;
}

.coluna {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  min-height: 17.5rem;
  padding: 0.625rem;
  background: var(--sand-200);
  border-radius: 0.875rem;
}

.coluna__topo {
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
  align-items: flex-start;
  padding-bottom: 0.375rem;
}

.coluna__titulo {
  font-size: var(--text-xs);
}

.coluna__soma {
  font-size: var(--text-2xs);
}

.coluna__vazia {
  margin: var(--space-2) 0;
  font-size: var(--text-xs);
  color: var(--text-muted);
  text-align: center;
}

.ficha {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  padding: var(--space-3);
  background: var(--surface-card);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-xs);
}

.ficha__topo {
  display: flex;
  gap: 0.25rem;
  align-items: flex-start;
  justify-content: space-between;
}

.ficha__nome {
  padding: 0;
  font-family: var(--font-body);
  font-size: 0.84375rem;
  font-weight: var(--fw-bold);
  color: var(--text-strong);
  text-align: left;
  background: none;
  border: 0;
  overflow-wrap: anywhere;
}

button.ficha__nome {
  flex: 1;
  cursor: pointer;
}

.ficha__resp {
  width: 1.25rem;
  height: 1.25rem;
  object-fit: cover;
  border-radius: 50%;
}

.ficha__foto {
  flex: none;
  width: 1.75rem;
  height: 1.75rem;
  object-fit: cover;
  border-radius: 50%;
}

button.ficha__nome:hover {
  text-decoration: underline;
}

.ficha__meio {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1) var(--space-2);
  align-items: center;
  justify-content: space-between;
}

.ficha__tag {
  font-size: var(--text-2xs);
  text-transform: uppercase;
}

.ficha__valor {
  font-family: var(--font-display);
  font-size: 0.9375rem;
  font-weight: var(--fw-bold);
  font-variant-numeric: tabular-nums;
  color: var(--text-strong);
}

.ficha__data {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
  align-items: center;
  font-size: var(--text-xs);
  color: var(--text-muted);
}

/* Cor nunca é o único sinal: o texto "(atrasado)" vem junto. */
.ficha__data--atrasado {
  font-weight: var(--fw-semibold);
  color: var(--brick-600);
}

@media (max-width: 47.99rem) {
  /* Uma etapa por vez, escolhida no filtro de cima. */
  .funil {
    display: block;
  }

  .coluna {
    display: none;
    min-height: 0;
  }

  .coluna--no-celular {
    display: flex;
  }
}
</style>
