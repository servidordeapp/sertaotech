<script setup>
import { reactive, ref } from 'vue';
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
import { api } from '../../api.js';
import { avisaErro } from '../../erroDeForm.js';
import { CATEGORIAS, ESFORCOS, PRIORIDADES, STATUS, TIPOS } from '../../ideias.js';
import { centavos, reais } from '../../orcamento.js';

const props = defineProps({
  ano: { type: Number, required: true },
  // Sem `id` é ideia nova.
  item: { type: Object, default: () => ({}) },
  responsaveis: { type: Array, required: true },
});

const emit = defineEmits(['fechar', 'salvo']);

const toast = useToast();
const aberto = ref(true);
const nova = props.item.id === undefined;

const campos = reactive({
  titulo: props.item.titulo ?? '',
  descricao: props.item.descricao ?? '',
  tipo: props.item.tipo ?? 'ideia',
  categoria: props.item.categoria ?? 'outro',
  status: props.item.status ?? 'nova',
  prioridade: props.item.prioridade ?? 'media',
  esforco: props.item.esforco ?? null,
  responsavel_id: props.item.responsavel_id ?? null,
  prazo: props.item.prazo ?? '',
  custo: reais(props.item.custo_estimado_centavos ?? null),
  referencias: (props.item.referencias ?? []).map((r) => ({ rotulo: r.rotulo ?? '', url: r.url })),
  checklist: (props.item.checklist ?? []).map((c) => ({ ...c })),
});

const erros = ref({});
const erroGeral = ref('');
const salvando = ref(false);
const confirmandoExclusao = ref(false);

function fecha() {
  aberto.value = false;
  emit('fechar');
}

async function envia(metodo, corpo, aviso, caminho = `/api/painel/ideias/${props.item.id}`) {
  salvando.value = true;
  erros.value = {};
  erroGeral.value = '';

  try {
    await api(caminho, { metodo, corpo });
    toast.add({ severity: 'success', summary: aviso, life: 3000 });
    emit('salvo');
    fecha();
  } catch (e) {
    const resultado = avisaErro(toast, e, 'form-ideia');
    erros.value = resultado.erros;
    erroGeral.value = resultado.geral;
  } finally {
    salvando.value = false;
  }
}

function salva() {
  const corpo = {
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
    referencias: campos.referencias
      .filter((r) => r.url.trim())
      .map((r) => ({ rotulo: r.rotulo.trim() || null, url: r.url.trim() })),
    checklist: campos.checklist
      .filter((c) => c.texto.trim())
      .map((c) => ({ texto: c.texto.trim(), feito: c.feito })),
  };

  if (nova) envia('POST', corpo, 'Ideia criada', `/api/painel/ideias/${props.ano}`);
  else envia('PATCH', corpo, 'Ideia salva');
}

const exclui = () => envia('DELETE', undefined, 'Ideia excluída');
</script>

<template>
  <Dialog
    v-model:visible="aberto"
    modal
    :draggable="false"
    :header="nova ? 'Nova ideia' : 'Editar ideia'"
    :style="{ width: '42rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="fecha"
  >
    <form id="form-ideia" class="form" @submit.prevent="salva">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>

      <div class="campo">
        <label for="i-titulo">Título</label>
        <InputText id="i-titulo" v-model="campos.titulo" maxlength="160" autofocus :invalid="Boolean(erros.titulo)" />
        <span v-if="erros.titulo" class="campo__erro">{{ erros.titulo[0] }}</span>
      </div>

      <div class="campo">
        <label for="i-descricao">Descrição</label>
        <Textarea id="i-descricao" v-model="campos.descricao" rows="5" auto-resize maxlength="5000" placeholder="O que é, por que vale a pena, como seria." />
      </div>

      <div class="campo">
        <span class="campo__rotulo">Tipo</span>
        <SelectButton v-model="campos.tipo" :options="TIPOS" option-label="rotulo" option-value="valor" :allow-empty="false" aria-label="Tipo" />
        <span class="campo__ajuda">Ideia é o que ainda se avalia; ação já tem o que fazer.</span>
      </div>

      <div class="campos-duplos">
        <div class="campo">
          <label for="i-categoria">Categoria</label>
          <Select v-model="campos.categoria" input-id="i-categoria" :options="CATEGORIAS" option-label="rotulo" option-value="valor" />
        </div>
        <div class="campo">
          <label for="i-status">Status</label>
          <Select v-model="campos.status" input-id="i-status" :options="STATUS" option-label="rotulo" option-value="valor" />
        </div>
        <div class="campo">
          <label for="i-prioridade">Prioridade</label>
          <Select v-model="campos.prioridade" input-id="i-prioridade" :options="PRIORIDADES" option-label="rotulo" option-value="valor" />
        </div>
        <div class="campo">
          <label for="i-esforco">Esforço</label>
          <Select v-model="campos.esforco" input-id="i-esforco" :options="ESFORCOS" option-label="rotulo" option-value="valor" show-clear placeholder="Não estimado" />
        </div>
      </div>

      <div class="campos-duplos">
        <div class="campo">
          <label for="i-responsavel">Responsável</label>
          <Select v-model="campos.responsavel_id" input-id="i-responsavel" :options="responsaveis" option-label="nome" option-value="id" filter show-clear placeholder="Sem responsável" />
          <span v-if="erros.responsavel_id" class="campo__erro">{{ erros.responsavel_id[0] }}</span>
        </div>
        <div class="campo">
          <label for="i-prazo">Prazo</label>
          <InputText id="i-prazo" v-model="campos.prazo" type="date" :invalid="Boolean(erros.prazo)" />
          <span v-if="erros.prazo" class="campo__erro">{{ erros.prazo[0] }}</span>
        </div>
        <div class="campo">
          <label for="i-custo">Custo estimado</label>
          <InputNumber
            v-model="campos.custo"
            input-id="i-custo"
            mode="currency"
            currency="BRL"
            locale="pt-BR"
            :min="0"
            :invalid="Boolean(erros.custo_estimado_centavos)"
          />
          <span v-if="erros.custo_estimado_centavos" class="campo__erro">{{ erros.custo_estimado_centavos[0] }}</span>
        </div>
      </div>

      <fieldset class="lista">
        <legend class="campo__rotulo">Referências</legend>
        <div v-for="(r, n) in campos.referencias" :key="n" class="lista__linha">
          <InputText v-model="r.rotulo" maxlength="120" placeholder="Nome (opcional)" :aria-label="`Nome da referência ${n + 1}`" />
          <InputText v-model="r.url" maxlength="500" type="url" placeholder="https://…" :aria-label="`Link da referência ${n + 1}`" :invalid="Boolean(erros[`referencias.${n}.url`])" />
          <Button icon="pi pi-times" severity="secondary" text rounded :aria-label="`Remover referência ${n + 1}`" @click="campos.referencias.splice(n, 1)" />
          <span v-if="erros[`referencias.${n}.url`]" class="campo__erro lista__erro">{{ erros[`referencias.${n}.url`][0] }}</span>
        </div>
        <Button label="Adicionar link" icon="pi pi-plus" severity="secondary" text size="small" class="lista__novo" @click="campos.referencias.push({ rotulo: '', url: '' })" />
      </fieldset>

      <fieldset class="lista">
        <legend class="campo__rotulo">Checklist de ações</legend>
        <div v-for="(c, n) in campos.checklist" :key="n" class="lista__linha lista__linha--check">
          <Checkbox v-model="c.feito" binary :aria-label="`Feito: passo ${n + 1}`" />
          <InputText v-model="c.texto" maxlength="200" placeholder="O que precisa acontecer" :aria-label="`Passo ${n + 1}`" />
          <Button icon="pi pi-times" severity="secondary" text rounded :aria-label="`Remover passo ${n + 1}`" @click="campos.checklist.splice(n, 1)" />
        </div>
        <Button label="Adicionar passo" icon="pi pi-plus" severity="secondary" text size="small" class="lista__novo" @click="campos.checklist.push({ texto: '', feito: false })" />
      </fieldset>
    </form>

    <template #footer>
      <template v-if="!nova">
        <Button v-if="!confirmandoExclusao" label="Excluir" severity="danger" text class="form__excluir" @click="confirmandoExclusao = true" />
        <Button v-else label="Confirmar exclusão" icon="pi pi-trash" severity="danger" class="form__excluir" :loading="salvando" @click="exclui" />
      </template>
      <Button label="Cancelar" severity="secondary" text @click="fecha" />
      <Button label="Salvar" type="submit" form="form-ideia" :loading="salvando" />
    </template>
  </Dialog>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.form__excluir {
  margin-right: auto;
}

.lista {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  min-width: 0;
  padding: 0;
  margin: 0;
  border: 0;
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

.lista__erro {
  grid-column: 1 / -1;
}

.lista__novo {
  align-self: flex-start;
}
</style>
