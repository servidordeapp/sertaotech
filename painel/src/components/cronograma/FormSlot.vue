<script setup>
import { computed, reactive, ref } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import { useToast } from 'primevue/usetoast';
import { api } from '../../api.js';
import { avisaErro } from '../../erroDeForm.js';
import { rotulo, SAIDAS, TRILHAS } from '../../palestrantes.js';

const props = defineProps({
  item: { type: Object, required: true },
  palestrantes: { type: Array, required: true },
  locais: { type: Array, default: () => [] },
});

const emit = defineEmits(['fechar', 'salvo']);

const toast = useToast();
const aberto = ref(true);

const campos = reactive({
  dia: props.item.dia,
  inicio: props.item.inicio,
  fim: props.item.fim,
  local: props.item.local,
  trilha: props.item.trilha,
  palestrante_id: props.item.palestrante?.id ?? null,
  ocupante: props.item.ocupante ?? '',
  observacao: props.item.observacao ?? '',
});

const erros = ref({});
const erroGeral = ref('');
const salvando = ref(false);
const confirmandoExclusao = ref(false);

// Quem saiu do funil (recusou/cancelou) não ocupa slot; quem já está no slot continua na lista.
const opcoes = computed(() => props.palestrantes
  .filter((p) => !SAIDAS.includes(p.status) || p.id === campos.palestrante_id)
  .map((p) => ({ id: p.id, nome: p.nome, trilha: p.trilha, confirmado: p.confirmado, rotulo: `${p.nome}${p.titulo_proposta ? ` — ${p.titulo_proposta}` : ''}` })));

function fecha() {
  aberto.value = false;
  emit('fechar');
}

function mostraErro(e) {
  const resultado = avisaErro(toast, e, 'form-slot');
  erros.value = resultado.erros;
  erroGeral.value = resultado.geral;
}

async function envia(metodo, corpo, aviso) {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api(`/api/painel/cronograma/slots/${props.item.id}`, { metodo, corpo });
    toast.add({ severity: 'success', summary: aviso, life: 3000 });
    emit('salvo');
    fecha();
  } catch (e) {
    mostraErro(e);
  } finally {
    salvando.value = false;
  }
}

function salva() {
  const ocupante = campos.ocupante.trim() || null;

  envia('PATCH', {
    dia: campos.dia,
    inicio: campos.inicio,
    fim: campos.fim,
    local: campos.local.trim(),
    trilha: campos.trilha,
    // A api deixa só um dos dois: aqui manda o que está preenchido e zera o outro.
    palestrante_id: campos.palestrante_id,
    ocupante: campos.palestrante_id ? null : ocupante,
    observacao: campos.observacao.trim() || null,
  }, 'Slot salvo');
}

const libera = () => envia('PATCH', { palestrante_id: null, ocupante: null }, 'Slot liberado');
const exclui = () => envia('DELETE', undefined, 'Slot excluído');
</script>

<template>
  <Dialog
    v-model:visible="aberto"
    modal
    :draggable="false"
    :header="`Slot ${campos.inicio}–${campos.fim} · ${campos.local}`"
    :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="fecha"
  >
    <form id="form-slot" class="form" @submit.prevent="salva">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campo">
        <label for="s-palestrante">Palestrante</label>
        <Select
          v-model="campos.palestrante_id"
          input-id="s-palestrante"
          :options="opcoes"
          option-label="rotulo"
          option-value="id"
          filter
          show-clear
          placeholder="Nenhum"
          :invalid="Boolean(erros.palestrante_id)"
        >
          <template #option="{ option }">
            {{ option.rotulo }}
            <small v-if="!option.confirmado" class="form__aviso"> · não confirmado</small>
          </template>
        </Select>
        <span v-if="erros.palestrante_id" class="campo__erro">{{ erros.palestrante_id[0] }}</span>
      </div>

      <div class="campo">
        <label for="s-ocupante">Ou outro ocupante</label>
        <InputText
          id="s-ocupante"
          v-model="campos.ocupante"
          maxlength="160"
          placeholder="Patrocinador, parceiro, intervalo…"
          :disabled="Boolean(campos.palestrante_id)"
        />
      </div>

      <div class="campos-duplos">
        <div class="campo">
          <label for="s-local">Local</label>
          <InputText id="s-local" v-model="campos.local" maxlength="60" list="locais-do-cronograma" :invalid="Boolean(erros.local)" />
          <datalist id="locais-do-cronograma"><option v-for="l in locais" :key="l" :value="l" /></datalist>
        </div>
        <div class="campo">
          <label for="s-trilha">Trilha</label>
          <Select v-model="campos.trilha" input-id="s-trilha" :options="TRILHAS" option-label="rotulo" option-value="valor" show-clear placeholder="Sem trilha" />
        </div>
      </div>

      <div class="campos-duplos">
        <div class="campo">
          <label for="s-dia">Dia</label>
          <InputText id="s-dia" v-model="campos.dia" type="date" :invalid="Boolean(erros.dia)" />
        </div>
        <div class="campo">
          <label for="s-inicio">Início</label>
          <InputText id="s-inicio" v-model="campos.inicio" type="time" :invalid="Boolean(erros.inicio)" />
          <span v-if="erros.inicio" class="campo__erro">{{ erros.inicio[0] }}</span>
        </div>
        <div class="campo">
          <label for="s-fim">Fim</label>
          <InputText id="s-fim" v-model="campos.fim" type="time" :invalid="Boolean(erros.fim)" />
          <span v-if="erros.fim" class="campo__erro">{{ erros.fim[0] }}</span>
        </div>
      </div>

      <div class="campo">
        <label for="s-obs">Observação</label>
        <InputText id="s-obs" v-model="campos.observacao" maxlength="300" />
      </div>
    </form>

    <template #footer>
      <template v-if="!item.livre">
        <Button label="Liberar" icon="pi pi-undo" severity="secondary" text :loading="salvando" @click="libera" />
      </template>
      <Button v-if="!confirmandoExclusao" label="Excluir" severity="danger" text class="form__excluir" @click="confirmandoExclusao = true" />
      <Button v-else label="Confirmar exclusão" icon="pi pi-trash" severity="danger" class="form__excluir" :loading="salvando" @click="exclui" />
      <Button label="Cancelar" severity="secondary" text @click="fecha" />
      <Button label="Salvar" type="submit" form="form-slot" :loading="salvando" />
    </template>
  </Dialog>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.form__aviso {
  color: var(--text-muted);
}

.form__excluir {
  margin-right: auto;
}
</style>
