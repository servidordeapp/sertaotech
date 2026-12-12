<script setup>
import { ref } from 'vue';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import CartaoEntrada from '../components/CartaoEntrada.vue';
import { api } from '../api.js';
import { avisaErro } from '../erroDeForm.js';

const toast = useToast();
const email = ref('');
const enviando = ref(false);
const aviso = ref('');
const erros = ref({});

async function enviar() {
  enviando.value = true;
  erros.value = {};

  try {
    // A resposta é a mesma exista ou não a conta: a tela também não diz.
    aviso.value = (await api('/api/painel/esqueci-senha', { metodo: 'POST', corpo: { email: email.value.trim() } })).message;
  } catch (e) {
    ({ erros: erros.value } = avisaErro(toast, e.status === 429 ? { message: 'Tentativas demais. Espere um minuto.' } : e, 'form-esqueci'));
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <CartaoEntrada titulo="Esqueci minha senha" apoio="Informe o e-mail da sua conta. Enviamos um link válido por 60 minutos.">
    <Message v-if="aviso" severity="success" :closable="false">{{ aviso }}</Message>

    <form v-else id="form-esqueci" class="form" @submit.prevent="enviar">
      <div class="campo">
        <label for="email">E-mail</label>
        <InputText id="email" v-model="email" type="email" autocomplete="username" required autofocus :invalid="Boolean(erros.email)" />
        <span v-if="erros.email" class="campo__erro">{{ erros.email[0] }}</span>
      </div>
      <Button type="submit" label="Enviar o link" size="large" :loading="enviando" />
    </form>

    <RouterLink :to="{ name: 'login' }">Voltar para entrar</RouterLink>
  </CartaoEntrada>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
