<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Password from 'primevue/password';
import { useToast } from 'primevue/usetoast';
import CartaoEntrada from '../components/CartaoEntrada.vue';
import { api } from '../api.js';
import { avisaErro } from '../erroDeForm.js';

const route = useRoute();
const router = useRouter();
const toast = useToast();

// O nome vem preenchido no convite; aqui só se corrige, e a api usa o do convite se vier vazio.
const campos = reactive({ name: '', senha: '', senha_confirmation: '' });
const enviando = ref(false);
const erros = ref({});
const erroGeral = ref('');

async function enviar() {
  enviando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api(`/api/painel/convites/${route.params.token}/aceitar`, {
      metodo: 'POST',
      corpo: { ...campos, name: campos.name.trim() || undefined },
    });
    toast.add({ severity: 'success', summary: 'Conta criada. Entre com a sua senha.', life: 5000 });
    router.push({ name: 'login' });
  } catch (e) {
    const erro = e.status === 429 ? { message: 'Tentativas demais. Espere um minuto.' } : e;
    ({ erros: erros.value, geral: erroGeral.value } = avisaErro(toast, erro, 'form-convite'));
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <CartaoEntrada titulo="Criar minha conta" apoio="Você foi convidado para o painel. Escolha uma senha com no mínimo 12 caracteres.">
    <form id="form-convite" class="form" @submit.prevent="enviar">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campo">
        <label for="nome">Nome (opcional)</label>
        <InputText id="nome" v-model="campos.name" maxlength="120" autocomplete="name" :invalid="Boolean(erros.name)" />
        <span v-if="erros.name" class="campo__erro">{{ erros.name[0] }}</span>
      </div>

      <div class="campo">
        <label for="senha">Senha</label>
        <Password v-model="campos.senha" input-id="senha" :input-props="{ autocomplete: 'new-password', required: true }" :feedback="false" toggle-mask fluid :invalid="Boolean(erros.senha)" />
        <span v-if="erros.senha" class="campo__erro">{{ erros.senha[0] }}</span>
        <span v-if="erros.email" class="campo__erro">{{ erros.email[0] }}</span>
      </div>

      <div class="campo">
        <label for="confirmacao">Repita a senha</label>
        <Password v-model="campos.senha_confirmation" input-id="confirmacao" :input-props="{ autocomplete: 'new-password', required: true }" :feedback="false" toggle-mask fluid />
      </div>

      <Button type="submit" label="Criar conta" size="large" :loading="enviando" />
    </form>
  </CartaoEntrada>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
