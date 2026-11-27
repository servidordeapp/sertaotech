<script setup>
import { ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import { api } from '../api.js';
import { PAPEIS } from '../pessoas.js';

const router = useRouter();

// Null até a primeira resposta: a carga inicial mostra o esqueleto, as outras só o indicador.
const linhas = ref(null);
const total = ref(0);
const carregando = ref(false);
const erro = ref(null);

const primeiro = ref(0);
const porPagina = ref(25);
const busca = ref('');

// Resposta atrasada de outra busca não pode sobrescrever a tela atual.
let requisicao = 0;

async function carrega() {
  const atual = ++requisicao;
  carregando.value = true;
  erro.value = null;

  try {
    const termo = busca.value.trim();
    const resposta = await api(`/api/painel/pessoas?${new URLSearchParams({
      ...(termo ? { busca: termo } : {}),
      por_pagina: porPagina.value,
      page: primeiro.value / porPagina.value + 1,
    })}`);

    if (atual !== requisicao) return;

    linhas.value = resposta.data;
    total.value = resposta.meta.total;
  } catch (e) {
    if (atual === requisicao) erro.value = e;
  } finally {
    if (atual === requisicao) carregando.value = false;
  }
}

function paginar(evento) {
  primeiro.value = evento.first;
  porPagina.value = evento.rows;
  carrega();
}

function abre(evento) {
  router.push({ name: 'pessoa', params: { id: evento.data.id } });
}

// Digitar não dispara uma requisição por tecla.
let agendado;
watch(busca, () => {
  clearTimeout(agendado);
  agendado = setTimeout(() => {
    primeiro.value = 0;
    carrega();
  }, 350);
});

carrega();
</script>

<template>
  <Pagina
    eyebrow="Pessoas · cadastro único"
    titulo="Pessoas"
    descricao="Cada pessoa uma vez só, com tudo o que ela já foi para o evento: inscrição, palco, ingresso e certificado."
  >
    <Estado v-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!linhas" tipo="carregando" />

    <template v-else>
      <div class="filtros">
        <IconField class="busca">
          <InputIcon class="pi pi-search" />
          <InputText v-model="busca" placeholder="Nome, e-mail ou empresa" aria-label="Buscar pessoa" />
        </IconField>
      </div>

      <section class="cartao cartao--tabela">
        <DataTable
          :value="linhas"
          :loading="carregando"
          data-key="id"
          lazy
          paginator
          selection-mode="single"
          :rows="porPagina"
          :first="primeiro"
          :total-records="total"
          :rows-per-page-options="[25, 50, 100]"
          current-page-report-template="{first}–{last} de {totalRecords}"
          paginator-template="FirstPageLink PrevPageLink CurrentPageReport NextPageLink LastPageLink RowsPerPageDropdown"
          @page="paginar"
          @row-click="abre"
        >
          <template #empty>
            <Estado
              tipo="vazio"
              :titulo="busca.trim() ? 'Nada encontrado' : 'Nenhuma pessoa no cadastro'"
              :texto="busca.trim()
                ? 'Tente outro nome, e-mail ou empresa.'
                : 'As pessoas entram quando alguém se inscreve ou é cadastrado em um módulo.'"
            />
          </template>

          <Column field="nome" header="Nome">
            <template #body="{ data }">
              <router-link :to="{ name: 'pessoa', params: { id: data.id } }" class="link-pessoa" @click.stop>
                <strong>{{ data.nome }}</strong>
              </router-link>
            </template>
          </Column>
          <Column field="email" header="E-mail">
            <template #body="{ data }"><span class="mono">{{ data.email }}</span></template>
          </Column>
          <Column field="empresa" header="Empresa">
            <template #body="{ data }">{{ data.empresa ?? '—' }}</template>
          </Column>
          <Column header="Papéis">
            <template #body="{ data }">
              <span class="papeis">
                <Tag v-for="papel in data.papeis" :key="papel" :value="PAPEIS[papel] ?? papel" severity="secondary" />
              </span>
            </template>
          </Column>
        </DataTable>
      </section>
    </template>
  </Pagina>
</template>

<style scoped>
.papeis {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.link-pessoa {
  color: inherit;
  text-decoration: none;
}

.link-pessoa:hover,
.link-pessoa:focus-visible {
  text-decoration: underline;
}
</style>
