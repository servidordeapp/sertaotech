<script setup>
import { reactive, ref } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import MultiSelect from 'primevue/multiselect';
import Password from 'primevue/password';
import { useToast } from 'primevue/usetoast';
import { api } from '../../api.js';
import { auth } from '../../auth.js';
import { avisaErro } from '../../erroDeForm.js';

const props = defineProps({
  // Null = usuário novo.
  usuario: { type: Object, default: null },
  perfis: { type: Array, required: true },
});

const emit = defineEmits(['fechar', 'salvo']);

const toast = useToast();
const aberto = ref(true);
const salvando = ref(false);
const erros = ref({});
const erroGeral = ref('');

// Ninguém troca os próprios perfis: a api recusa, aqui só se avisa antes.
const eu = props.usuario?.id === auth.usuario?.id;

const campos = reactive({
  name: props.usuario?.nome ?? '',
  email: props.usuario?.email ?? '',
  password: '',
  perfis: (props.usuario?.perfis ?? []).map((p) => p.id),
});

async function salva() {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api(props.usuario ? `/api/painel/usuarios/${props.usuario.id}` : '/api/painel/usuarios', {
      metodo: props.usuario ? 'PUT' : 'POST',
      corpo: {
        name: campos.name.trim(),
        email: campos.email.trim(),
        perfis: campos.perfis,
        ...(campos.password ? { password: campos.password } : {}),
      },
    });
    toast.add({ severity: 'success', summary: 'Usuário salvo', life: 3000 });
    emit('salvo');
    aberto.value = false;
  } catch (e) {
    ({ erros: erros.value, geral: erroGeral.value } = avisaErro(toast, e, 'form-usuario'));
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
    :header="usuario ? usuario.nome : 'Novo usuário'"
    :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="emit('fechar')"
  >
    <form id="form-usuario" class="form" @submit.prevent="salva">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campo">
        <label for="u-nome">Nome</label>
        <InputText id="u-nome" v-model="campos.name" maxlength="120" :invalid="Boolean(erros.name)" />
        <span v-if="erros.name" class="campo__erro">{{ erros.name[0] }}</span>
      </div>

      <div class="campo">
        <label for="u-email">E-mail</label>
        <InputText id="u-email" v-model="campos.email" type="email" maxlength="190" :invalid="Boolean(erros.email)" />
        <span v-if="erros.email" class="campo__erro">{{ erros.email[0] }}</span>
      </div>

      <div class="campo">
        <label for="u-senha">Senha</label>
        <Password
          v-model="campos.password"
          input-id="u-senha"
          :feedback="false"
          toggle-mask
          autocomplete="new-password"
          :placeholder="usuario ? 'Em branco para manter a atual' : 'Mínimo de 12 caracteres'"
          :invalid="Boolean(erros.password)"
        />
        <span v-if="erros.password" class="campo__erro">{{ erros.password[0] }}</span>
      </div>

      <div class="campo">
        <label for="u-perfis">Perfis</label>
        <MultiSelect
          v-model="campos.perfis"
          input-id="u-perfis"
          :options="perfis"
          option-label="nome"
          option-value="id"
          display="chip"
          placeholder="Escolha ao menos um"
          :disabled="eu"
          :invalid="Boolean(erros.perfis)"
        />
        <span v-if="erros.perfis" class="campo__erro">{{ erros.perfis[0] }}</span>
        <span v-else-if="eu" class="campo__ajuda">Você não altera os próprios perfis.</span>
        <span v-else class="campo__ajuda">As permissões de todos os perfis se somam.</span>
      </div>
    </form>

    <template #footer>
      <Button label="Cancelar" severity="secondary" text @click="aberto = false" />
      <Button type="submit" form="form-usuario" label="Salvar" icon="pi pi-check" :loading="salvando" />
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
