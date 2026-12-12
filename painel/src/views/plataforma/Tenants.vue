<script setup>
import { onMounted, reactive, ref } from 'vue';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
import { api } from '../../api.js';
import { avisaErro } from '../../erroDeForm.js';

const toast = useToast();

const tenants = ref(null);
const erro = ref(null);

const SITUACOES = { ativo: 'success', suspenso: 'warn', encerrado: 'secondary' };

async function carrega() {
  erro.value = null;

  try {
    tenants.value = (await api('/api/plataforma/tenants')).data;
  } catch (e) {
    erro.value = e;
  }
}

// Novo produtor
const formAberto = ref(false);
const salvando = ref(false);
const erros = ref({});
const erroGeral = ref('');
const vazio = () => ({ nome: '', slug: '', tipo_pessoa: 'pj', razao_social: '', documento: '', admin_nome: '', admin_email: '' });
const campos = reactive(vazio());

function abre() {
  Object.assign(campos, vazio());
  erros.value = {};
  erroGeral.value = '';
  formAberto.value = true;
}

async function cria() {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api('/api/plataforma/tenants', { metodo: 'POST', corpo: { ...campos, razao_social: campos.razao_social || null, documento: campos.documento || null } });
    toast.add({ severity: 'success', summary: 'Produtor criado', detail: `Convite enviado para ${campos.admin_email}.`, life: 5000 });
    formAberto.value = false;
    await carrega();
  } catch (e) {
    ({ erros: erros.value, geral: erroGeral.value } = avisaErro(toast, e, 'form-tenant'));
  } finally {
    salvando.value = false;
  }
}

// Suspender, reativar e encerrar (encerrar não tem volta: pede confirmação).
const confirmando = ref(null);
const mudando = ref(false);

async function muda(tenant, situacao) {
  mudando.value = true;

  try {
    await api(`/api/plataforma/tenants/${tenant.id}`, { metodo: 'PATCH', corpo: { situacao } });
    toast.add({ severity: 'success', summary: `${tenant.nome}: ${situacao}`, life: 3000 });
    confirmando.value = null;
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para alterar', detail: e.erros?.situacao?.[0] ?? e.message, life: 7000 });
  } finally {
    mudando.value = false;
  }
}

onMounted(carrega);
</script>

<template>
  <Pagina eyebrow="Plataforma · produtores" titulo="Produtores" descricao="Cada produtor tem o próprio endereço, perfis e dados. Criar envia o convite ao administrador.">
    <template #acoes>
      <Button label="Novo produtor" icon="pi pi-plus" size="small" :disabled="!tenants" @click="abre" />
    </template>

    <Estado v-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!tenants" tipo="carregando" />

    <section v-else class="cartao cartao--tabela">
      <DataTable :value="tenants" data-key="id">
        <Column field="nome" header="Produtor" />
        <Column header="Endereço">
          <template #body="{ data }"><span class="mono">{{ data.painel_url ?? data.slug }}</span></template>
        </Column>
        <Column header="Situação">
          <template #body="{ data }"><Tag :value="data.situacao" :severity="SITUACOES[data.situacao]" /></template>
        </Column>
        <Column field="usuarios" header="Usuários" />
        <Column field="edicoes" header="Edições" />
        <Column header="">
          <template #body="{ data }">
            <div class="acoes-linha">
              <Button v-if="data.situacao === 'ativo'" label="Suspender" text size="small" @click="muda(data, 'suspenso')" />
              <Button v-if="data.situacao === 'suspenso'" label="Reativar" text size="small" @click="muda(data, 'ativo')" />
              <Button v-if="data.situacao !== 'encerrado'" label="Encerrar" text size="small" severity="danger" @click="confirmando = data" />
            </div>
          </template>
        </Column>
      </DataTable>
    </section>

    <Dialog v-model:visible="formAberto" modal :draggable="false" header="Novo produtor" :style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }">
      <form id="form-tenant" class="form" @submit.prevent="cria">
        <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

        <div class="campo">
          <label for="t-nome">Nome</label>
          <InputText id="t-nome" v-model="campos.nome" maxlength="120" :invalid="Boolean(erros.nome)" />
          <span v-if="erros.nome" class="campo__erro">{{ erros.nome[0] }}</span>
        </div>

        <div class="campo">
          <label for="t-slug">Endereço (slug)</label>
          <InputText id="t-slug" v-model="campos.slug" maxlength="40" placeholder="nordeste" :invalid="Boolean(erros.slug)" />
          <span v-if="erros.slug" class="campo__erro">{{ erros.slug[0] }}</span>
          <span v-else class="campo__ajuda">Letras minúsculas, números e hífen. Não muda depois.</span>
        </div>

        <div class="campo">
          <label for="t-tipo">Tipo de pessoa</label>
          <Select v-model="campos.tipo_pessoa" input-id="t-tipo" :options="[{ v: 'pj', r: 'Pessoa jurídica (CNPJ)' }, { v: 'pf', r: 'Pessoa física (CPF)' }]" option-label="r" option-value="v" />
        </div>

        <div class="campo">
          <label for="t-razao">{{ campos.tipo_pessoa === 'pf' ? 'Nome completo do titular' : 'Razão social' }}</label>
          <InputText id="t-razao" v-model="campos.razao_social" :invalid="Boolean(erros.razao_social)" />
          <span v-if="erros.razao_social" class="campo__erro">{{ erros.razao_social[0] }}</span>
        </div>

        <div class="campo">
          <label for="t-doc">{{ campos.tipo_pessoa === 'pf' ? 'CPF' : 'CNPJ' }}</label>
          <InputText id="t-doc" v-model="campos.documento" inputmode="numeric" :invalid="Boolean(erros.documento)" />
          <span v-if="erros.documento" class="campo__erro">{{ erros.documento[0] }}</span>
        </div>

        <div class="campo">
          <label for="t-admin">Administrador</label>
          <InputText id="t-admin" v-model="campos.admin_nome" maxlength="120" placeholder="Nome" :invalid="Boolean(erros.admin_nome)" />
          <span v-if="erros.admin_nome" class="campo__erro">{{ erros.admin_nome[0] }}</span>
        </div>

        <div class="campo">
          <label for="t-email">E-mail do administrador</label>
          <InputText id="t-email" v-model="campos.admin_email" type="email" maxlength="190" :invalid="Boolean(erros.admin_email)" />
          <span v-if="erros.admin_email" class="campo__erro">{{ erros.admin_email[0] }}</span>
        </div>
      </form>

      <template #footer>
        <Button label="Cancelar" severity="secondary" text @click="formAberto = false" />
        <Button type="submit" form="form-tenant" label="Criar e convidar" icon="pi pi-check" :loading="salvando" />
      </template>
    </Dialog>

    <Dialog :visible="Boolean(confirmando)" modal :draggable="false" header="Encerrar produtor" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" @update:visible="confirmando = null">
      <p>Encerrar <strong>{{ confirmando?.nome }}</strong>? O espaço sai do ar e <strong>não volta</strong>; os dados ficam retidos pelo prazo contratual.</p>
      <template #footer>
        <Button label="Cancelar" severity="secondary" text @click="confirmando = null" />
        <Button label="Encerrar" severity="danger" :loading="mudando" @click="muda(confirmando, 'encerrado')" />
      </template>
    </Dialog>
  </Pagina>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}
</style>
