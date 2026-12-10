<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import Comentarios from '../components/ideias/Comentarios.vue';
import { api } from '../api.js';
import { auth, pode } from '../auth.js';
import { useEdicao } from '../edicao.js';
import { avisaErro } from '../erroDeForm.js';
import { CATEGORIAS, ESFORCOS, PRIORIDADES, STATUS, TIPOS } from '../ideias.js';
import { centavos, reais } from '../orcamento.js';

// Em botões a ordem lê melhor do menor para o maior.
const PRIORIDADES_CRESCENTES = [...PRIORIDADES].reverse();

const route = useRoute();
const router = useRouter();
const toast = useToast();
const edicao = useEdicao();

const id = computed(() => route.params.id ?? null);
const nova = computed(() => id.value === null);

const carregada = ref(null);
const responsaveis = ref([]);
const anoDaIdeia = ref(null);
const editavel = ref(true);
const erro = ref(null);
const erros = ref({});
const erroGeral = ref('');
const salvando = ref(false);
const confirmandoExclusao = ref(false);

const ano = computed(() => anoDaIdeia.value ?? edicao.value?.ano ?? null);

const campos = reactive({});

// Retrato do formulário no último carregamento ou salvamento: o que difere dele está pendente.
const retrato = ref('');
const pendente = computed(() => editavel.value && JSON.stringify(campos) !== retrato.value);
const marcaSalvo = () => { retrato.value = JSON.stringify(campos); };

// O roteador espera a resposta do modal: true deixa sair, false mantém aqui.
const confirmandoSaida = ref(false);
let decide = null;

function responde(sair) {
  confirmandoSaida.value = false;
  decide?.(sair);
  decide = null;
}

onBeforeRouteLeave(() => !pendente.value || new Promise((resolve) => {
  decide = resolve;
  confirmandoSaida.value = true;
}));

// Fechar a aba ou recarregar não passa pelo roteador.
function avisaAoFechar(evento) {
  if (pendente.value) evento.preventDefault();
}

onMounted(() => window.addEventListener('beforeunload', avisaAoFechar));
onBeforeUnmount(() => window.removeEventListener('beforeunload', avisaAoFechar));

function preenche(item) {
  Object.assign(campos, {
    titulo: item.titulo ?? '',
    descricao: item.descricao ?? '',
    tipo: item.tipo ?? 'ideia',
    categoria: item.categoria ?? 'outro',
    status: item.status ?? 'nova',
    prioridade: item.prioridade ?? 'media',
    esforco: item.esforco ?? null,
    responsavel_id: item.responsavel_id ?? null,
    prazo: item.prazo ?? '',
    custo: reais(item.custo_estimado_centavos ?? null),
    referencias: (item.referencias ?? []).map((r) => ({ rotulo: r.rotulo ?? '', url: r.url })),
    checklist: (item.checklist ?? []).map((c) => ({ ...c })),
  });
  marcaSalvo();
}

// Resposta atrasada de outra ideia não pode sobrescrever a tela atual.
let pedido = 0;

async function carrega() {
  const atual = ++pedido;
  carregada.value = null;
  erro.value = null;
  confirmandoExclusao.value = false;

  if (nova.value) {
    preenche({});
    anoDaIdeia.value = null;
    editavel.value = true;

    try {
      // Só o necessário para o seletor de responsável: a lista da edição em foco.
      if (edicao.value) responsaveis.value = (await api(`/api/painel/ideias/${edicao.value.ano}`)).responsaveis;
      if (atual === pedido) carregada.value = {};
    } catch (e) {
      if (atual === pedido) erro.value = e;
    }

    return;
  }

  try {
    const resposta = await api(`/api/painel/ideias/detalhe/${id.value}`);

    if (atual !== pedido) return;

    preenche(resposta.data);
    responsaveis.value = resposta.responsaveis;
    anoDaIdeia.value = resposta.ano;
    editavel.value = resposta.editavel && pode('ideias.gerir');
    carregada.value = resposta.data;
  } catch (e) {
    if (atual === pedido) erro.value = e;
  }
}

// A edição só chega depois das edições carregarem; a nova ideia precisa dela.
watch([id, () => (nova.value ? edicao.value?.ano : null)], carrega, { immediate: true });

const voltar = computed(() => ({ name: 'ideias', query: route.query.edicao ? { edicao: route.query.edicao } : ano.value ? { edicao: ano.value } : {} }));

function corpo() {
  return {
    titulo: campos.titulo.trim(),
    descricao: campos.descricao.trim() || null,
    tipo: campos.tipo,
    categoria: campos.categoria,
    status: campos.status,
    prioridade: campos.prioridade,
    esforco: campos.esforco,
    responsavel_id: campos.responsavel_id,
    prazo: campos.prazo || null,
    custo_estimado_centavos: campos.custo === null ? null : centavos(campos.custo),
    // Linha em branco é rascunho esquecido, não dado.
    referencias: campos.referencias.filter((r) => r.url.trim()).map((r) => ({ rotulo: r.rotulo.trim() || null, url: r.url.trim() })),
    checklist: campos.checklist.filter((c) => c.texto.trim()).map((c) => ({ texto: c.texto.trim(), feito: c.feito })),
  };
}

async function envia(metodo, caminho, dados, aviso) {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    const resposta = await api(caminho, { metodo, corpo: dados });
    toast.add({ severity: 'success', summary: aviso, life: 3000 });

    return resposta;
  } catch (e) {
    const resultado = avisaErro(toast, e, 'form-ideia');
    erros.value = resultado.erros;
    erroGeral.value = resultado.geral;

    return null;
  } finally {
    salvando.value = false;
  }
}

async function salva() {
  if (nova.value) {
    const resposta = await envia('POST', `/api/painel/ideias/${ano.value}`, corpo(), 'Ideia criada');
    // Vai para a página da ideia: é lá que os comentários passam a existir.
    if (resposta) marcaSalvo();
    if (resposta) router.replace({ name: 'ideia', params: { id: resposta.data.id }, query: route.query });
  } else if (await envia('PATCH', `/api/painel/ideias/${id.value}`, corpo(), 'Ideia salva')) {
    marcaSalvo();
    carrega();
  }
}

async function exclui() {
  if (await envia('DELETE', `/api/painel/ideias/${id.value}`, undefined, 'Ideia excluída')) {
    marcaSalvo();
    router.replace(voltar.value);
  }
}
</script>

<template>
  <Pagina :eyebrow="ano ? `Ideias · edição ${ano}` : 'Ideias'" :titulo="nova ? 'Nova ideia' : (carregada?.titulo ?? 'Ideia')">
    <template #antes>
      <div class="acoes">
        <router-link :to="voltar" class="voltar"><i class="pi pi-arrow-left" /> Todas as ideias</router-link>
        <div v-if="carregada && editavel" class="acoes__direita">
          <template v-if="!nova">
            <Button v-if="!confirmandoExclusao" label="Excluir" severity="danger" text size="small" @click="confirmandoExclusao = true" />
            <Button v-else label="Confirmar exclusão" icon="pi pi-trash" severity="danger" size="small" :loading="salvando" @click="exclui" />
          </template>
          <Button label="Salvar" icon="pi pi-check" size="small" type="submit" form="form-ideia" :loading="salvando" />
        </div>
      </div>
    </template>

    <Estado v-if="erro?.status === 404" tipo="vazio" titulo="Ideia não encontrada" texto="Ela foi apagada ou o link está errado." />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!carregada" tipo="carregando" />

    <template v-else>
      <Message v-if="!editavel" severity="info" :closable="false">Esta edição está encerrada: só leitura.</Message>

      <form id="form-ideia" class="layout" @submit.prevent="salva">
        <Message v-if="erroGeral" severity="error" :closable="false" class="layout__aviso">{{ erroGeral }}</Message>

        <fieldset class="bloco" :disabled="!editavel">
          <div class="campo">
            <label for="i-titulo">Título</label>
            <InputText id="i-titulo" v-model="campos.titulo" maxlength="160" :invalid="Boolean(erros.titulo)" />
            <span v-if="erros.titulo" class="campo__erro">{{ erros.titulo[0] }}</span>
          </div>

          <div class="campo">
            <label for="i-descricao">Descrição</label>
            <Textarea id="i-descricao" v-model="campos.descricao" rows="8" auto-resize maxlength="5000" placeholder="O que é, por que vale a pena, como seria." />
          </div>

          <div class="atributos">
          <div class="campo">
            <span class="campo__rotulo">Tipo</span>
            <SelectButton v-model="campos.tipo" :options="TIPOS" option-label="rotulo" option-value="valor" :allow-empty="false" aria-label="Tipo" />
            <span class="campo__ajuda">Ideia se avalia; ação já tem o que fazer.</span>
          </div>
          <div class="campo">
            <label for="i-status">Status</label>
            <Select v-model="campos.status" input-id="i-status" :options="STATUS" option-label="rotulo" option-value="valor" />
          </div>
          <div class="campo">
            <label for="i-categoria">Categoria</label>
            <Select v-model="campos.categoria" input-id="i-categoria" :options="CATEGORIAS" option-label="rotulo" option-value="valor" />
          </div>
            <div class="campo">
              <span class="campo__rotulo">Prioridade</span>
              <SelectButton v-model="campos.prioridade" :options="PRIORIDADES_CRESCENTES" option-label="rotulo" option-value="valor" :allow-empty="false" aria-label="Prioridade" />
            </div>
            <div class="campo">
              <span class="campo__rotulo">Esforço</span>
              <SelectButton v-model="campos.esforco" :options="ESFORCOS" option-label="rotulo" option-value="valor" aria-label="Esforço" />
              <span class="campo__ajuda">Clique de novo para desmarcar.</span>
            </div>
          <div class="campo">
            <label for="i-responsavel">Responsável</label>
            <Select v-model="campos.responsavel_id" input-id="i-responsavel" :options="responsaveis" option-label="nome" option-value="id" filter show-clear placeholder="Sem responsável">
              <template #option="{ option }">
                <span class="resp-opcao">
                  <img v-if="option.foto_url" :src="option.foto_url" alt="" class="resp-opcao__foto">
                  {{ option.nome }}
                </span>
              </template>
            </Select>
            <span v-if="erros.responsavel_id" class="campo__erro">{{ erros.responsavel_id[0] }}</span>
          </div>
          <div class="campo">
            <label for="i-prazo">Prazo</label>
            <InputText id="i-prazo" v-model="campos.prazo" type="date" :invalid="Boolean(erros.prazo)" />
            <span v-if="erros.prazo" class="campo__erro">{{ erros.prazo[0] }}</span>
          </div>
          <div class="campo">
            <label for="i-custo">Custo estimado</label>
            <InputNumber v-model="campos.custo" input-id="i-custo" mode="currency" currency="BRL" locale="pt-BR" :min="0" :invalid="Boolean(erros.custo_estimado_centavos)" />
            <span v-if="erros.custo_estimado_centavos" class="campo__erro">{{ erros.custo_estimado_centavos[0] }}</span>
          </div>
          </div>

          <div class="lista">
            <span class="campo__rotulo">Referências</span>
            <div v-for="(r, n) in campos.referencias" :key="n" class="lista__linha">
              <InputText v-model="r.rotulo" maxlength="120" placeholder="Nome (opcional)" :aria-label="`Nome da referência ${n + 1}`" />
              <InputText v-model="r.url" maxlength="500" type="url" placeholder="https://…" :aria-label="`Link da referência ${n + 1}`" :invalid="Boolean(erros[`referencias.${n}.url`])" />
              <a v-if="r.url && !editavel" :href="r.url" target="_blank" rel="noopener noreferrer" class="lista__abre" :aria-label="`Abrir referência ${n + 1}`"><i class="pi pi-external-link" /></a>
              <Button v-else icon="pi pi-times" severity="secondary" text rounded :aria-label="`Remover referência ${n + 1}`" @click="campos.referencias.splice(n, 1)" />
              <span v-if="erros[`referencias.${n}.url`]" class="campo__erro lista__erro">{{ erros[`referencias.${n}.url`][0] }}</span>
            </div>
            <Button label="Adicionar link" icon="pi pi-plus" severity="secondary" text size="small" class="lista__novo" @click="campos.referencias.push({ rotulo: '', url: '' })" />
          </div>

          <div class="lista">
            <span class="campo__rotulo">Checklist de ações</span>
            <div v-for="(c, n) in campos.checklist" :key="n" class="lista__linha lista__linha--check">
              <Checkbox v-model="c.feito" binary :aria-label="`Feito: passo ${n + 1}`" />
              <InputText v-model="c.texto" maxlength="200" placeholder="O que precisa acontecer" :aria-label="`Passo ${n + 1}`" />
              <Button icon="pi pi-times" severity="secondary" text rounded :aria-label="`Remover passo ${n + 1}`" @click="campos.checklist.splice(n, 1)" />
            </div>
            <Button label="Adicionar passo" icon="pi pi-plus" severity="secondary" text size="small" class="lista__novo" @click="campos.checklist.push({ texto: '', feito: false })" />
          </div>
        </fieldset>
      </form>

      <Comentarios v-if="!nova" :ideia-id="Number(id)" :admin="Boolean(auth.usuario?.admin)" class="comentarios" />
    </template>

    <Dialog
      v-model:visible="confirmandoSaida"
      modal
      :draggable="false"
      header="Alterações não salvas"
      :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
      @hide="responde(false)"
    >
      <p class="aviso-saida">Você mudou esta ideia e ainda não salvou. Se sair agora, essas alterações serão perdidas.</p>

      <template #footer>
        <Button label="Sair sem salvar" severity="danger" text @click="responde(true)" />
        <Button label="Continuar editando" autofocus @click="responde(false)" />
      </template>
    </Dialog>
  </Pagina>
</template>

<style scoped>
.resp-opcao {
  display: flex;
  gap: var(--space-2);
  align-items: center;
}

.resp-opcao__foto {
  width: 1.25rem;
  height: 1.25rem;
  object-fit: cover;
  border-radius: 50%;
}

/* Gruda sob a barra do topo (4rem): salvar e voltar ficam à mão em página longa. */
.acoes {
  position: sticky;
  top: 4rem;
  z-index: 10;
  padding: var(--space-2) 0;
  background: var(--surface-page, var(--sand-100));
  border-bottom: 1.5px solid var(--border-default);
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  align-items: center;
  justify-content: space-between;
}

.acoes__direita {
  display: flex;
  gap: var(--space-2);
  align-items: center;
}

.voltar {
  margin-right: var(--space-2);
  font-size: var(--text-sm);
  color: var(--text-muted);
  text-decoration: none;
}

.layout {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.atributos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(13rem, 100%), 1fr));
  gap: var(--space-4);
}

.bloco {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
  min-width: 0;
  padding: var(--space-5, 1.25rem);
  margin: 0;
  background: var(--surface-card);
  border: 1.5px solid var(--border-default);
  border-radius: var(--radius-md);
}

/* PrimeVue não herda o `disabled` do fieldset: sem edição, nada responde ao toque. */
.bloco:disabled {
  pointer-events: none;
}

.lista {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.lista__linha {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2fr) auto;
  gap: var(--space-2);
  align-items: center;
}

.lista__linha--check {
  grid-template-columns: auto minmax(0, 1fr) auto;
}

.lista__abre {
  pointer-events: auto;
  padding: 0 0.75rem;
  color: var(--text-muted);
}

.lista__erro {
  grid-column: 1 / -1;
}

.lista__novo {
  align-self: flex-start;
}
.aviso-saida {
  margin: 0;
}
</style>
