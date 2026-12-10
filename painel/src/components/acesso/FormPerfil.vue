<script setup>
import { computed, reactive, ref } from 'vue';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { api } from '../../api.js';
import { avisaErro } from '../../erroDeForm.js';

const props = defineProps({
  // Null = perfil novo.
  perfil: { type: Object, default: null },
  permissoes: { type: Array, required: true },
});

const emit = defineEmits(['fechar', 'salvo']);

const toast = useToast();
const aberto = ref(true);
const salvando = ref(false);
const erros = ref({});
const erroGeral = ref('');

const campos = reactive({
  nome: props.perfil?.nome ?? '',
  descricao: props.perfil?.descricao ?? '',
  permissoes: [...(props.perfil?.permissoes ?? [])],
});

// Permissões agrupadas por módulo, na ordem em que a api as devolve.
const modulos = computed(() => {
  const grupos = new Map();

  for (const permissao of props.permissoes) {
    if (!grupos.has(permissao.modulo)) grupos.set(permissao.modulo, []);
    grupos.get(permissao.modulo).push(permissao);
  }

  return [...grupos].map(([nome, itens]) => ({ nome, itens }));
});

const todasDoModulo = (modulo) => modulo.itens.every((p) => campos.permissoes.includes(p.chave));

function alternaModulo(modulo) {
  const chaves = modulo.itens.map((p) => p.chave);

  campos.permissoes = todasDoModulo(modulo)
    ? campos.permissoes.filter((chave) => !chaves.includes(chave))
    : [...new Set([...campos.permissoes, ...chaves])];
}

async function salva() {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api(props.perfil ? `/api/painel/perfis/${props.perfil.id}` : '/api/painel/perfis', {
      metodo: props.perfil ? 'PUT' : 'POST',
      corpo: { nome: campos.nome.trim(), descricao: campos.descricao.trim() || null, permissoes: campos.permissoes },
    });
    toast.add({ severity: 'success', summary: 'Perfil salvo', life: 3000 });
    emit('salvo');
    aberto.value = false;
  } catch (e) {
    ({ erros: erros.value, geral: erroGeral.value } = avisaErro(toast, e, 'form-perfil'));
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
    :header="perfil ? `Perfil ${perfil.nome}` : 'Novo perfil'"
    :style="{ width: '44rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="emit('fechar')"
  >
    <form id="form-perfil" class="form" @submit.prevent="salva">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campos-duplos">
        <div class="campo">
          <label for="p-nome">Nome</label>
          <InputText id="p-nome" v-model="campos.nome" maxlength="40" placeholder="ex.: apoio" :invalid="Boolean(erros.nome)" />
          <span v-if="erros.nome" class="campo__erro">{{ erros.nome[0] }}</span>
          <span v-else class="campo__ajuda">Minúsculas, números, hífen e sublinhado.</span>
        </div>
        <div class="campo">
          <label for="p-descricao">Descrição</label>
          <InputText id="p-descricao" v-model="campos.descricao" maxlength="200" :invalid="Boolean(erros.descricao)" />
          <span v-if="erros.descricao" class="campo__erro">{{ erros.descricao[0] }}</span>
        </div>
      </div>

      <fieldset class="modulos">
        <legend class="campo__rotulo">Permissões</legend>

        <div v-for="modulo in modulos" :key="modulo.nome" class="modulo">
          <div class="modulo__titulo">
            <Checkbox
              :model-value="todasDoModulo(modulo)"
              binary
              :input-id="`m-${modulo.nome}`"
              @update:model-value="alternaModulo(modulo)"
            />
            <label :for="`m-${modulo.nome}`" class="modulo__nome">{{ modulo.nome }}</label>
          </div>

          <div v-for="permissao in modulo.itens" :key="permissao.chave" class="permissao">
            <Checkbox v-model="campos.permissoes" :value="permissao.chave" :input-id="`p-${permissao.chave}`" />
            <label :for="`p-${permissao.chave}`">
              <span class="mono">{{ permissao.chave }}</span>
              <small>{{ permissao.descricao }}</small>
            </label>
          </div>
        </div>
      </fieldset>
    </form>

    <template #footer>
      <Button label="Cancelar" severity="secondary" text @click="aberto = false" />
      <Button type="submit" form="form-perfil" label="Salvar" icon="pi pi-check" :loading="salvando" />
    </template>
  </Dialog>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.modulos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(19rem, 100%), 1fr));
  gap: var(--space-4);
  padding: 0;
  margin: 0;
  border: 0;
}

.modulos > legend {
  margin-bottom: var(--space-2);
}

.modulo {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  padding: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-md, 0.5rem);
}

.modulo__titulo {
  display: flex;
  gap: var(--space-2);
  align-items: center;
}

.modulo__nome {
  font-weight: var(--fw-semibold);
  text-transform: capitalize;
}

.permissao {
  display: flex;
  gap: var(--space-2);
  align-items: flex-start;
}

.permissao label {
  display: flex;
  flex-direction: column;
  font-size: var(--text-sm);
}

.permissao small {
  color: var(--text-muted);
}
</style>
