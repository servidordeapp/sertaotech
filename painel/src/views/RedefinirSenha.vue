<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import Message from 'primevue/message';
import Password from 'primevue/password';
import { useToast } from 'primevue/usetoast';
import CartaoEntrada from '../components/CartaoEntrada.vue';
import { api } from '../api.js';
import { avisaErro } from '../erroDeForm.js';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const campos = reactive({ senha: '', senha_confirmation: '' });
const enviando = ref(false);
const erros = ref({});
const erroGeral = ref('');

async function enviar() {
  enviando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api('/api/painel/redefinir-senha', { metodo: 'POST', corpo: { token: route.query.token, ...campos } });
    toast.add({ severity: 'success', summary: 'Senha alterada. Entre com a nova.', life: 5000 });
    router.push({ name: 'login' });
  } catch (e) {
    // 410: link vencido ou já usado; o resto é erro de campo (senha curta, confirmação).
    const erro = e.status === 429 ? { message: 'Tentativas demais. Espere um minuto.' } : e;
    ({ erros: erros.value, geral: erroGeral.value } = avisaErro(toast, erro, 'form-redefinir'));
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <CartaoEntrada titulo="Nova senha" apoio="Mínimo de 12 caracteres. As sessões abertas da conta são encerradas.">
    <form id="form-redefinir" class="form" @submit.prevent="enviar">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campo">
        <label for="senha">Nova senha</label>
        <Password v-model="campos.senha" input-id="senha" :input-props="{ autocomplete: 'new-password', required: true }" :feedback="false" toggle-mask fluid :invalid="Boolean(erros.senha)" />
        <span v-if="erros.senha" class="campo__erro">{{ erros.senha[0] }}</span>
      </div>

      <div class="campo">
        <label for="confirmacao">Repita a senha</label>
        <Password v-model="campos.senha_confirmation" input-id="confirmacao" :input-props="{ autocomplete: 'new-password', required: true }" :feedback="false" toggle-mask fluid />
      </div>

      <Button type="submit" label="Trocar a senha" size="large" :loading="enviando" />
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
