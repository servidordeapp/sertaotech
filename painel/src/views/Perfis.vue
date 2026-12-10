<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import FormPerfil from '../components/acesso/FormPerfil.vue';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import { api } from '../api.js';

const toast = useToast();

// Null até a primeira resposta, como nas outras listas.
const perfis = ref(null);
const permissoes = ref([]);
const erro = ref(null);
const form = ref(null);
const apagando = ref(null);
const apagandoAgora = ref(false);

async function carrega() {
  erro.value = null;

  try {
    const [lista, catalogo] = await Promise.all([api('/api/painel/perfis'), api('/api/painel/permissoes')]);

    perfis.value = lista.data;
    permissoes.value = catalogo.data;
  } catch (e) {
    erro.value = e;
  }
}

async function apaga() {
  apagandoAgora.value = true;

  try {
    await api(`/api/painel/perfis/${apagando.value.id}`, { metodo: 'DELETE' });
    toast.add({ severity: 'success', summary: 'Perfil apagado', life: 3000 });
    apagando.value = null;
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para apagar', detail: e.message, life: 7000 });
  } finally {
    apagandoAgora.value = false;
  }
}

onMounted(carrega);
</script>

<template>
  <Pagina
    eyebrow="Acesso · perfis"
    titulo="Perfis"
    descricao="Um perfil é um conjunto de permissões. Cada usuário pode ter vários, e vale a soma. O perfil admin é protegido e tem acesso a tudo."
  >
    <template #acoes>
      <Button label="Novo perfil" icon="pi pi-plus" size="small" :disabled="!perfis" @click="form = {}" />
    </template>

    <Estado v-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!perfis" tipo="carregando" />

    <section v-else class="cartao cartao--tabela">
      <DataTable :value="perfis" data-key="id">
        <Column field="nome" header="Perfil">
          <template #body="{ data }">
            <strong>{{ data.nome }}</strong>
            <Tag v-if="data.protegido" value="protegido" severity="secondary" class="protegido" />
            <div v-if="data.descricao" class="apoio">{{ data.descricao }}</div>
          </template>
        </Column>
        <Column header="Permissões">
          <template #body="{ data }">{{ data.protegido ? 'Todas' : data.permissoes.length }}</template>
        </Column>
        <Column field="usuarios" header="Usuários" />
        <Column header="" class="coluna-acoes">
          <template #body="{ data }">
            <div v-if="!data.protegido" class="acoes-linha">
              <Button icon="pi pi-pencil" text rounded size="small" aria-label="Editar" title="Editar" @click="form = { item: data }" />
              <Button icon="pi pi-trash" text rounded size="small" severity="danger" aria-label="Apagar" title="Apagar" @click="apagando = data" />
            </div>
          </template>
        </Column>
      </DataTable>
    </section>

    <FormPerfil
      v-if="form"
      :perfil="form.item ?? null"
      :permissoes="permissoes"
      @fechar="form = null"
      @salvo="carrega"
    />

    <Dialog :visible="Boolean(apagando)" modal :draggable="false" header="Apagar perfil" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" @update:visible="apagando = null">
      <p v-if="apagando?.usuarios">
        O perfil <strong>{{ apagando.nome }}</strong> ainda tem {{ apagando.usuarios }} usuário(s). Troque o perfil deles antes de apagar.
      </p>
      <p v-else>Apagar o perfil <strong>{{ apagando?.nome }}</strong>? Isto não tem volta.</p>
      <template #footer>
        <Button label="Cancelar" severity="secondary" text @click="apagando = null" />
        <Button label="Apagar" severity="danger" :disabled="Boolean(apagando?.usuarios)" :loading="apagandoAgora" @click="apaga" />
      </template>
    </Dialog>
  </Pagina>
</template>

<style scoped>
.protegido {
  margin-left: var(--space-2);
}

.apoio {
  font-size: var(--text-xs);
  color: var(--text-muted);
}

.acoes-linha {
  display: flex;
  justify-content: flex-end;
}
</style>
