<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { api } from '../../api.js';

const props = defineProps({
  ano: { type: Number, required: true },
  editavel: { type: Boolean, default: false },
});

const emit = defineEmits(['fechar']);

const toast = useToast();
const aberto = ref(true);
const url = ref(null);
const carregado = ref(false);
const trabalhando = ref(false);
const erro = ref('');

const caminho = `/api/painel/cronograma/${props.ano}/link`;

async function chama(metodo) {
  trabalhando.value = true;
  erro.value = '';

  try {
    url.value = (await api(caminho, { metodo })).data.url;
    carregado.value = true;
  } catch (e) {
    erro.value = e.message;
  } finally {
    trabalhando.value = false;
  }
}

async function copia() {
  await navigator.clipboard.writeText(url.value);
  toast.add({ severity: 'success', summary: 'Link copiado', life: 2500 });
}

function fecha() {
  aberto.value = false;
  emit('fechar');
}

onMounted(() => chama('GET'));
</script>

<template>
  <Dialog
    v-model:visible="aberto"
    modal
    :draggable="false"
    header="Link para parceiros"
    :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="fecha"
  >
    <div class="link">
      <Message v-if="erro" severity="error" :closable="false">{{ erro }}</Message>

      <template v-if="carregado">
        <p class="link__texto">
          Página somente leitura com o cronograma atual. Mostra horário, local, trilha, quem ocupa e o título;
          palestrante não confirmado aparece como “A confirmar”. Quem tem o link vê, e ele não aparece em buscas.
        </p>

        <div v-if="url" class="link__linha">
          <InputText :model-value="url" readonly aria-label="Link do cronograma" @focus="$event.target.select()" />
          <Button label="Copiar" icon="pi pi-copy" @click="copia" />
        </div>
        <p v-else class="link__texto">O link está desligado.</p>
      </template>
    </div>

    <template #footer>
      <template v-if="carregado && editavel">
        <Button v-if="url" label="Desligar" severity="danger" text class="link__desligar" :loading="trabalhando" @click="chama('DELETE')" />
        <Button
          :label="url ? 'Gerar novo link' : 'Gerar link'"
          :icon="url ? 'pi pi-refresh' : 'pi pi-link'"
          severity="secondary"
          :loading="trabalhando"
          @click="chama('POST')"
        />
      </template>
      <Button label="Fechar" text @click="fecha" />
    </template>
  </Dialog>
</template>

<style scoped>
.link {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.link__texto {
  margin: 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.link__linha {
  display: flex;
  gap: var(--space-2);
}

.link__linha :deep(input) {
  flex: 1;
  min-width: 0;
}

.link__desligar {
  margin-right: auto;
}
</style>
