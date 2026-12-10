<script setup>
import { reactive, ref } from 'vue';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Password from 'primevue/password';
import { useToast } from 'primevue/usetoast';
import CampoFoto from '../components/palestrantes/CampoFoto.vue';
import Pagina from '../components/Pagina.vue';
import { api, enviaArquivo } from '../api.js';
import { auth } from '../auth.js';
import { avisaErro } from '../erroDeForm.js';

const toast = useToast();

// Três cartões, três envios: trocar a senha não pode depender de o nome estar certo.
const nome = ref(auth.usuario.nome);
const foto = ref(null);
const fotoRemovida = ref(false);
const senha = reactive({ senha_atual: '', senha: '', senha_confirmation: '' });
const erros = reactive({ dados: {}, senha: {} });
const geral = reactive({ dados: '', senha: '' });
const salvando = ref('');

async function envia(que, formId, tarefa, aviso) {
  salvando.value = que;
  erros[que] = {};
  geral[que] = '';

  try {
    await tarefa();
    toast.add({ severity: 'success', summary: aviso, life: 3000 });
  } catch (e) {
    ({ erros: erros[que], geral: geral[que] } = avisaErro(toast, e, formId));
  } finally {
    salvando.value = '';
  }
}

function salvaDados() {
  return envia('dados', 'form-dados', async () => {
    // O nome e a foto são duas chamadas; a última resposta traz o usuário completo.
    let usuario = await api('/api/painel/perfil', { metodo: 'PUT', corpo: { nome: nome.value } });

    if (foto.value) usuario = await enviaArquivo('/api/painel/perfil/foto', foto.value);
    else if (fotoRemovida.value) usuario = await api('/api/painel/perfil/foto', { metodo: 'DELETE' });

    auth.usuario = usuario;
    foto.value = null;
    fotoRemovida.value = false;
  }, 'Perfil atualizado');
}

function trocaSenha() {
  return envia('senha', 'form-senha', async () => {
    await api('/api/painel/perfil/senha', { metodo: 'PUT', corpo: { ...senha } });
    Object.assign(senha, { senha_atual: '', senha: '', senha_confirmation: '' });
  }, 'Senha alterada');
}
</script>

<template>
  <Pagina eyebrow="Conta" titulo="Perfil" descricao="Seus dados no painel.">
    <form id="form-dados" class="cartao form" @submit.prevent="salvaDados">
      <h2 class="form__titulo">Dados e foto</h2>
      <Message v-if="geral.dados" severity="error" :closable="false">{{ geral.dados }}</Message>

      <CampoFoto v-model="foto" v-model:removida="fotoRemovida" :url="auth.usuario.foto_url" :nome="nome" />
      <span v-if="erros.dados.arquivo" class="campo__erro">{{ erros.dados.arquivo[0] }}</span>

      <div class="campo">
        <label for="perfil-nome">Nome de exibição</label>
        <InputText id="perfil-nome" v-model="nome" maxlength="120" :invalid="Boolean(erros.dados.nome)" />
        <span v-if="erros.dados.nome" class="campo__erro">{{ erros.dados.nome[0] }}</span>
      </div>

      <div class="campo">
        <label for="perfil-email">E-mail</label>
        <InputText id="perfil-email" :model-value="auth.usuario.email" disabled />
        <span class="campo__ajuda">O e-mail é o seu acesso; quem troca é o admin.</span>
      </div>

      <div><Button type="submit" label="Salvar" icon="pi pi-check" :loading="salvando === 'dados'" /></div>
    </form>

    <form id="form-senha" class="cartao form" @submit.prevent="trocaSenha">
      <h2 class="form__titulo">Trocar senha</h2>
      <Message v-if="geral.senha" severity="error" :closable="false">{{ geral.senha }}</Message>

      <div class="campo">
        <label for="perfil-atual">Senha atual</label>
        <Password v-model="senha.senha_atual" input-id="perfil-atual" :feedback="false" toggle-mask autocomplete="current-password" :invalid="Boolean(erros.senha.senha_atual)" />
        <span v-if="erros.senha.senha_atual" class="campo__erro">{{ erros.senha.senha_atual[0] }}</span>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="perfil-nova">Nova senha</label>
          <Password v-model="senha.senha" input-id="perfil-nova" :feedback="false" toggle-mask autocomplete="new-password" :invalid="Boolean(erros.senha.senha)" />
          <span v-if="erros.senha.senha" class="campo__erro">{{ erros.senha.senha[0] }}</span>
          <span v-else class="campo__ajuda">Mínimo de 8 caracteres.</span>
        </div>
        <div class="campo">
          <label for="perfil-confirma">Repita a nova senha</label>
          <Password v-model="senha.senha_confirmation" input-id="perfil-confirma" :feedback="false" toggle-mask autocomplete="new-password" />
        </div>
      </div>

      <div><Button type="submit" label="Trocar senha" icon="pi pi-lock" :loading="salvando === 'senha'" /></div>
    </form>
  </Pagina>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
  max-width: 40rem;
}

.form__titulo {
  margin: 0;
  font-size: var(--text-lg);
}
</style>
