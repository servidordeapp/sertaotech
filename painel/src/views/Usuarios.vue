<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import FormUsuario from '../components/acesso/FormUsuario.vue';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import { api } from '../api.js';
import { auth } from '../auth.js';

const toast = useToast();

// Null até a primeira resposta, como nas outras listas.
const usuarios = ref(null);
const perfis = ref([]);
const erro = ref(null);
const form = ref(null);
const apagando = ref(null);
const apagandoAgora = ref(false);

async function carrega() {
  erro.value = null;

  try {
    const [lista, catalogo] = await Promise.all([api('/api/painel/usuarios'), api('/api/painel/perfis')]);

    usuarios.value = lista.data;
    perfis.value = catalogo.data;
  } catch (e) {
    erro.value = e;
  }
}

async function apaga() {
  apagandoAgora.value = true;

  try {
    await api(`/api/painel/usuarios/${apagando.value.id}`, { metodo: 'DELETE' });
    toast.add({ severity: 'success', summary: 'Usuário apagado', life: 3000 });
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
    eyebrow="Acesso · usuários"
    titulo="Usuários"
    descricao="Quem entra no painel e com quais perfis. A mudança vale na próxima requisição da pessoa."
  >
    <template #acoes>
      <Button label="Novo usuário" icon="pi pi-plus" size="small" :disabled="!usuarios" @click="form = {}" />
    </template>

    <Estado v-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!usuarios" tipo="carregando" />

    <section v-else class="cartao cartao--tabela">
      <DataTable :value="usuarios" data-key="id">
        <Column header="Nome">
          <template #body="{ data }">
            <span class="nome">
              <img v-if="data.foto_url" :src="data.foto_url" alt="" class="nome__foto">
              {{ data.nome }}
            </span>
          </template>
        </Column>
        <Column field="email" header="E-mail">
          <template #body="{ data }"><span class="mono">{{ data.email }}</span></template>
        </Column>
        <Column header="Perfis">
          <template #body="{ data }">
            <Tag v-for="perfil in data.perfis" :key="perfil.id" :value="perfil.nome" severity="secondary" class="perfil" />
            <span v-if="!data.perfis.length" class="apoio">Sem perfil: não acessa nada.</span>
          </template>
        </Column>
        <Column header="" class="coluna-acoes">
          <template #body="{ data }">
            <div class="acoes-linha">
              <Button icon="pi pi-pencil" text rounded size="small" aria-label="Editar" title="Editar" @click="form = { item: data }" />
              <Button
                v-if="data.id !== auth.usuario.id"
                icon="pi pi-trash"
                text
                rounded
                size="small"
                severity="danger"
                aria-label="Apagar"
                title="Apagar"
                @click="apagando = data"
              />
            </div>
          </template>
        </Column>
      </DataTable>
    </section>

    <FormUsuario
      v-if="form"
      :usuario="form.item ?? null"
      :perfis="perfis"
      @fechar="form = null"
      @salvo="carrega"
    />

    <Dialog :visible="Boolean(apagando)" modal :draggable="false" header="Apagar usuário" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" @update:visible="apagando = null">
      <p>Apagar <strong>{{ apagando?.nome }}</strong>? Quem já agiu no painel deixa histórico e não pode ser apagado.</p>
      <template #footer>
        <Button label="Cancelar" severity="secondary" text @click="apagando = null" />
        <Button label="Apagar" severity="danger" :loading="apagandoAgora" @click="apaga" />
      </template>
    </Dialog>
  </Pagina>
</template>

<style scoped>
.nome {
  display: flex;
  gap: var(--space-2);
  align-items: center;
}

.nome__foto {
  width: 1.5rem;
  height: 1.5rem;
  object-fit: cover;
  border-radius: 50%;
}

.perfil {
  margin-right: var(--space-1);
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
