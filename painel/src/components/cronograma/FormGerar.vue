<script setup>
import { reactive, ref } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import { useToast } from 'primevue/usetoast';
import { api } from '../../api.js';
import { avisaErro } from '../../erroDeForm.js';
import { TRILHAS } from '../../palestrantes.js';

const props = defineProps({
  ano: { type: Number, required: true },
  dia: { type: String, default: '' },
  locais: { type: Array, default: () => [] },
});

const emit = defineEmits(['fechar', 'salvo']);

const toast = useToast();
const aberto = ref(true);

const campos = reactive({ dia: props.dia || `${props.ano}-01-01`, local: '', inicio: '09:00', fim: '12:00', duracao: 30, trilha: null });

const erros = ref({});
const erroGeral = ref('');
const salvando = ref(false);

function fecha() {
  aberto.value = false;
  emit('fechar');
}

async function gera() {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    const { data } = await api(`/api/painel/cronograma/${props.ano}/gerar`, {
      metodo: 'POST',
      corpo: { ...campos, local: campos.local.trim() },
    });

    toast.add({ severity: 'success', summary: `${data.length} slots livres criados`, detail: campos.local, life: 3000 });
    emit('salvo', campos.dia);
    fecha();
  } catch (e) {
    const resultado = avisaErro(toast, e, 'form-gerar');
    erros.value = resultado.erros;
    erroGeral.value = resultado.geral;
  } finally {
    salvando.value = false;
  }
}
</script>

<template>
  <Dialog
    v-model:visible="aberto"
    modal
    :draggable="false"
    header="Gerar slots livres"
    :style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="fecha"
  >
    <form id="form-gerar" class="form" @submit.prevent="gera">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campos-duplos">
        <div class="campo">
          <label for="g-dia">Dia</label>
          <InputText id="g-dia" v-model="campos.dia" type="date" required :invalid="Boolean(erros.dia)" />
        </div>
        <div class="campo">
          <label for="g-local">Local</label>
          <InputText id="g-local" v-model="campos.local" maxlength="60" required list="locais-gerar" placeholder="Palco, Hall, Recepção…" :invalid="Boolean(erros.local)" />
          <datalist id="locais-gerar"><option v-for="l in locais" :key="l" :value="l" /></datalist>
        </div>
      </div>

      <div class="campos-duplos">
        <div class="campo">
          <label for="g-inicio">Início</label>
          <InputText id="g-inicio" v-model="campos.inicio" type="time" required :invalid="Boolean(erros.inicio)" />
          <span v-if="erros.inicio" class="campo__erro">{{ erros.inicio[0] }}</span>
        </div>
        <div class="campo">
          <label for="g-fim">Fim</label>
          <InputText id="g-fim" v-model="campos.fim" type="time" required :invalid="Boolean(erros.fim)" />
          <span v-if="erros.fim" class="campo__erro">{{ erros.fim[0] }}</span>
        </div>
        <div class="campo">
          <label for="g-duracao">Duração (min)</label>
          <InputNumber v-model="campos.duracao" input-id="g-duracao" :min="5" :max="480" :step="5" :invalid="Boolean(erros.duracao)" />
          <span v-if="erros.duracao" class="campo__erro">{{ erros.duracao[0] }}</span>
        </div>
      </div>

      <div class="campo">
        <label for="g-trilha">Trilha</label>
        <Select v-model="campos.trilha" input-id="g-trilha" :options="TRILHAS" option-label="rotulo" option-value="valor" show-clear placeholder="Sem trilha" />
      </div>
    </form>

    <template #footer>
      <Button label="Cancelar" severity="secondary" text @click="fecha" />
      <Button label="Gerar" type="submit" form="form-gerar" :loading="salvando" />
    </template>
  </Dialog>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
