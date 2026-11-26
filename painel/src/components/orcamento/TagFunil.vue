<script setup>
import { computed } from 'vue';
import Tag from 'primevue/tag';
import { ETAPAS } from '../../orcamento.js';

// `etapas` troca o funil (palestrantes têm o seu). Etapa com `saida` é lateral:
// sem barras, só o rótulo, em cinza.
const props = defineProps({
  etapa: { type: String, required: true },
  etapas: { type: Array, default: () => ETAPAS },
});

const doFunil = computed(() => props.etapas.filter((e) => !e.saida));
const atual = computed(() => props.etapas.find((e) => e.valor === props.etapa));
const passo = computed(() => doFunil.value.findIndex((e) => e.valor === props.etapa) + 1);
// Só há 6 cores no design system: as últimas etapas dividem a última.
const cor = computed(() => (atual.value?.saida ? 'saida' : Math.min(passo.value, 6)));
</script>

<template>
  <!-- Cor nunca é o único sinal: o marcador diz a etapa também. -->
  <Tag class="tag-funil" :class="`tag-funil-${cor}`">
    <span v-if="!atual?.saida" class="marcador" role="img" :aria-label="`etapa ${passo} de ${doFunil.length}`">
      <span v-for="i in doFunil.length" :key="i" class="marcador__barra" :class="{ 'marcador__barra--feita': i <= passo }" />
    </span>
    {{ atual?.rotulo }}
  </Tag>
</template>

<style scoped>
.marcador {
  display: inline-flex;
  gap: 2px;
}

.marcador__barra {
  width: 3px;
  height: 10px;
  background: currentColor;
  border-radius: 1px;
  opacity: 0.22;
}

.marcador__barra--feita {
  opacity: 1;
}
</style>
