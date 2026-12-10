<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import FormPalestrante from '../components/palestrantes/FormPalestrante.vue';
import Funil from '../components/palestrantes/Funil.vue';
import { api, salvaArquivo } from '../api.js';
import { auth, pode } from '../auth.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../edicao.js';
import { csv, dia, valorCsv } from '../orcamento.js';
import { custoTotal, ETAPAS, FORMATOS, GENEROS, rotulo, TRILHAS } from '../palestrantes.js';

const toast = useToast();
const edicao = useEdicao();

const ano = computed(() => edicao.value?.ano ?? null);
const editavel = computed(() => (Boolean(edicao.value?.atual) || Boolean(auth.usuario?.admin)) && pode('palestrantes.gerir'));

// A data de "hoje" é a de Parnaíba, como na api: o fuso do navegador não manda.
const hoje = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Fortaleza' }).format(new Date());

const dados = ref(null);
const erro = ref(null);
const form = ref(null);

// Trocar de edição com uma resposta a caminho não pode pintar uma edição na tela da outra.
let ultimoPedido = 0;

async function carrega() {
  if (!ano.value) return;

  ultimoPedido += 1;
  const pedido = ultimoPedido;
  erro.value = null;

  try {
    const [palestrantes, listaDeEspera, responsaveis] = await Promise.all([
      api(`/api/painel/palestrantes/${ano.value}`),
      api(`/api/painel/palestrantes/${ano.value}/lista-de-espera`),
      api('/api/painel/palestrantes/responsaveis'),
    ]);

    if (pedido !== ultimoPedido) return;

    dados.value = { palestrantes: palestrantes.data, listaDeEspera: listaDeEspera.data, responsaveis: responsaveis.data };
  } catch (e) {
    if (pedido === ultimoPedido) erro.value = e;
  }
}

async function mover(palestrante, etapa) {
  try {
    await api(`/api/painel/palestrantes/${palestrante.id}`, { metodo: 'PATCH', corpo: { status: etapa } });
    toast.add({ severity: 'success', summary: 'Etapa atualizada', detail: `${palestrante.nome}: ${rotulo(ETAPAS, etapa)}`, life: 3000 });
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para mover', detail: e.message, life: 5000 });
  }
}

function exportar() {
  salvaArquivo(csv(
    ['Nome', 'Responsável', 'E-mail', 'WhatsApp', 'Empresa', 'Cidade', 'UF', 'Gênero', 'Trilha', 'Formato', 'Título', 'Etapa', 'Próximo contato', 'Cachê', 'Deslocamento', 'Hospedagem', 'Noites', 'Custo total'],
    dados.value.palestrantes.map((p) => [
      p.nome, dados.value.responsaveis.find((r) => r.id === p.responsavel_id)?.nome ?? '', p.email, p.whatsapp, p.empresa, p.cidade, p.uf, rotulo(GENEROS, p.genero), rotulo(TRILHAS, p.trilha), rotulo(FORMATOS, p.formato),
      p.titulo_proposta, rotulo(ETAPAS, p.status), p.proximo_contato ? dia(p.proximo_contato) : '',
      valorCsv(p.cache_centavos), valorCsv(p.deslocamento_centavos), valorCsv(p.hospedagem_centavos), p.noites, valorCsv(custoTotal(p)),
    ]),
  ), `palestrantes-${ano.value}.csv`);
}

// Roda de cara e a cada troca; `ano` é null até a lista de edições chegar.
watch(ano, () => {
  dados.value = null;
  form.value = null;
  carrega();
}, { immediate: true });
</script>

<template>
  <Pagina
    :eyebrow="ano ? `Pessoas · edição ${ano}` : 'Pessoas'"
    titulo="Funil de palestrantes"
    descricao="Do convite ao palco: contato, trilha, cachê e logística de quem palestra ou ministra minicurso."
  >
    <template v-if="dados" #acoes>
      <div class="acoes">
        <Button label="Exportar CSV" icon="pi pi-download" severity="secondary" text size="small" @click="exportar" />
        <Button v-if="editavel" label="Palestrante" icon="pi pi-plus" size="small" @click="form = {}" />
      </div>
    </template>

    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!dados" tipo="carregando" com-numeros />

    <template v-else>
      <div v-if="!editavel" class="so-leitura">
        <i class="pi pi-lock" />
        Somente leitura. Para editar, volte para a edição atual no seletor do topo.
      </div>

      <Funil
        :palestrantes="dados.palestrantes"
        :lista-de-espera="dados.listaDeEspera"
        :responsaveis="dados.responsaveis"
        :editavel="editavel"
        :hoje="hoje"
        @editar="form = { item: $event }"
        @mover="mover"
        @da-lista="form = { candidato: $event }"
      />
    </template>

    <FormPalestrante
      v-if="form"
      :ano="ano"
      :responsaveis="dados?.responsaveis ?? []"
      :item="form.item"
      :candidato="form.candidato"
      @fechar="form = null"
      @salvo="carrega"
    />
  </Pagina>
</template>

<style scoped>
.acoes {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  align-items: center;
}

.so-leitura {
  display: flex;
  gap: 0.625rem;
  align-items: center;
  padding: 0.625rem 0.875rem;
  font-size: 0.84375rem;
  color: var(--espresso-800);
  background: var(--sand-200);
  border-radius: var(--radius-md);
}
</style>
