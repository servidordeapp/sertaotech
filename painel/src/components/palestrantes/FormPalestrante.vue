<script setup>
import { computed, reactive, ref } from 'vue';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { api, enviaArquivo } from '../../api.js';
import { brl, centavos, reais } from '../../orcamento.js';
import CampoFoto from './CampoFoto.vue';
import { custoTotal, ETAPAS, FORMATOS, GENEROS, ORIGENS, TRILHAS, UFS } from '../../palestrantes.js';

const props = defineProps({
  ano: { type: Number, required: true },
  item: { type: Object, default: null },
  // Quem veio da lista de espera: já chega com nome, contato e tema.
  candidato: { type: Object, default: null },
});

const emit = defineEmits(['fechar', 'salvo']);

const toast = useToast();
const aberto = ref(true);

const campos = reactive(props.item ? {
  ...props.item,
  cache: reais(props.item.cache_centavos),
  deslocamento: reais(props.item.deslocamento_centavos),
  hospedagem: reais(props.item.hospedagem_centavos),
  proximo_contato: props.item.proximo_contato ?? '',
  termo_imagem_em: props.item.termo_imagem_em ?? '',
} : {
  nome: props.candidato?.nome ?? '',
  email: props.candidato?.email ?? '',
  whatsapp: props.candidato?.whatsapp ?? '',
  linkedin: props.candidato?.linkedin ?? '',
  titulo_proposta: props.candidato?.titulo_proposta ?? '',
  origem: props.candidato ? 'lista_de_espera' : 'convite',
  empresa: '', cargo: '', cidade: '', uf: null, genero: 'nao_informado', minibio: '',
  trilha: null, formato: null, resumo: '',
  status: 'prospeccao', motivo_saida: '', proximo_contato: '',
  cache: 0, deslocamento: 0, hospedagem: 0, noites: 0, precisa_passagem: false,
  restricao_alimentar: '', acessibilidade: '', termo_imagem_em: '', anotacoes: '',
});

// A foto sobe depois de salvar a ficha, como o anexo do orçamento.
const foto = ref(null);
const fotoRemovida = ref(false);

const erros = ref({});
const erroGeral = ref('');
const salvando = ref(false);
const confirmandoExclusao = ref(false);

const saiu = computed(() => ETAPAS.find((e) => e.valor === campos.status)?.saida);
const total = computed(() => custoTotal({
  cache_centavos: centavos(campos.cache),
  deslocamento_centavos: centavos(campos.deslocamento),
  hospedagem_centavos: centavos(campos.hospedagem),
}));

const vazioParaNulo = (valor) => (typeof valor === 'string' ? valor.trim() || null : valor);

function fecha() {
  aberto.value = false;
  emit('fechar');
}

async function salva() {
  erros.value = {};
  erroGeral.value = '';

  if (!campos.nome.trim()) erros.value.nome = ['Informe o nome.'];
  if (!campos.email.trim()) erros.value.email = ['Informe o e-mail.'];
  if (Object.keys(erros.value).length) return;

  salvando.value = true;

  try {
    const corpo = {
      nome: campos.nome.trim(),
      email: campos.email.trim(),
      whatsapp: vazioParaNulo(campos.whatsapp),
      linkedin: vazioParaNulo(campos.linkedin),
      empresa: vazioParaNulo(campos.empresa),
      cargo: vazioParaNulo(campos.cargo),
      cidade: vazioParaNulo(campos.cidade),
      uf: campos.uf,
      genero: campos.genero,
      minibio: vazioParaNulo(campos.minibio),
      trilha: campos.trilha,
      formato: campos.formato,
      titulo_proposta: vazioParaNulo(campos.titulo_proposta),
      resumo: vazioParaNulo(campos.resumo),
      status: campos.status,
      motivo_saida: saiu.value ? vazioParaNulo(campos.motivo_saida) : null,
      proximo_contato: campos.proximo_contato || null,
      cache_centavos: centavos(campos.cache),
      deslocamento_centavos: centavos(campos.deslocamento),
      hospedagem_centavos: centavos(campos.hospedagem),
      noites: campos.noites ?? 0,
      precisa_passagem: campos.precisa_passagem,
      restricao_alimentar: vazioParaNulo(campos.restricao_alimentar),
      acessibilidade: vazioParaNulo(campos.acessibilidade),
      termo_imagem_em: campos.termo_imagem_em || null,
      anotacoes: vazioParaNulo(campos.anotacoes),
    };

    let id = props.item?.id;

    if (id) {
      await api(`/api/painel/palestrantes/${id}`, { metodo: 'PATCH', corpo });
    } else {
      const inscricao = props.candidato ? { waitlist_entry_id: props.candidato.id } : {};
      id = (await api(`/api/painel/palestrantes/${props.ano}`, { metodo: 'POST', corpo: { ...corpo, origem: campos.origem, ...inscricao } })).data.id;
    }

    if (foto.value) {
      await enviaArquivo(`/api/painel/palestrantes/${id}/foto`, foto.value);
    } else if (fotoRemovida.value) {
      await api(`/api/painel/palestrantes/${id}/foto`, { metodo: 'DELETE' });
    }

    toast.add({ severity: 'success', summary: props.item ? 'Alterações salvas' : 'Palestrante criado', detail: corpo.nome, life: 3000 });
    emit('salvo');
    fecha();
  } catch (e) {
    erros.value = e.erros ?? {};
    erroGeral.value = Object.keys(erros.value).length ? '' : e.message;
  } finally {
    salvando.value = false;
  }
}

async function exclui() {
  salvando.value = true;

  try {
    await api(`/api/painel/palestrantes/${props.item.id}`, { metodo: 'DELETE' });
    toast.add({ severity: 'success', summary: 'Palestrante excluído', detail: props.item.nome, life: 3000 });
    emit('salvo');
    fecha();
  } catch (e) {
    erroGeral.value = e.message;
  } finally {
    salvando.value = false;
  }
}
</script>

<template>
  <Dialog
    v-model:visible="aberto"
    modal
    :draggable="false"
    :header="item ? 'Editar palestrante' : 'Novo palestrante'"
    :style="{ width: '44rem', maxWidth: 'calc(100vw - 2rem)' }"
    @hide="fecha"
  >
    <form id="form-palestrante" class="form" @submit.prevent="salva">
      <Message v-if="erroGeral" severity="error" :closable="false">{{ erroGeral }}</Message>
      <Message v-if="erros.waitlist_entry_id" severity="error" :closable="false">Esta inscrição já está no funil.</Message>

      <h3 class="form__secao">Quem é</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-nome">Nome</label>
          <InputText id="p-nome" v-model="campos.nome" :invalid="Boolean(erros.nome)" autofocus />
          <span v-if="erros.nome" class="campo__erro">{{ erros.nome[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-genero">Gênero</label>
          <Select v-model="campos.genero" input-id="p-genero" :options="GENEROS" option-label="rotulo" option-value="valor" />
        </div>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-email">E-mail</label>
          <InputText id="p-email" v-model="campos.email" type="email" :invalid="Boolean(erros.email)" />
          <span v-if="erros.email" class="campo__erro">{{ erros.email[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-whatsapp">WhatsApp</label>
          <InputText id="p-whatsapp" v-model="campos.whatsapp" inputmode="tel" />
        </div>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-empresa">Empresa</label>
          <InputText id="p-empresa" v-model="campos.empresa" />
        </div>
        <div class="campo">
          <label for="p-cargo">Cargo</label>
          <InputText id="p-cargo" v-model="campos.cargo" />
        </div>
      </div>
      <div class="campo">
        <label for="p-linkedin">Perfil online</label>
        <InputText id="p-linkedin" v-model="campos.linkedin" type="url" placeholder="https://" :invalid="Boolean(erros.linkedin)" />
        <span v-if="erros.linkedin" class="campo__erro">{{ erros.linkedin[0] }}</span>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-cidade">Cidade</label>
          <InputText id="p-cidade" v-model="campos.cidade" />
        </div>
        <div class="campo">
          <label for="p-uf">Estado</label>
          <Select v-model="campos.uf" input-id="p-uf" :options="UFS" show-clear placeholder="UF" />
        </div>
      </div>
      <CampoFoto v-model="foto" v-model:removida="fotoRemovida" :url="item?.foto_url" :nome="campos.nome" />
      <div class="campo">
        <label for="p-minibio">Minibio</label>
        <Textarea id="p-minibio" v-model="campos.minibio" rows="3" auto-resize />
      </div>

      <h3 class="form__secao">O que vai apresentar</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-trilha">Trilha</label>
          <Select v-model="campos.trilha" input-id="p-trilha" :options="TRILHAS" option-label="rotulo" option-value="valor" show-clear />
        </div>
        <div class="campo">
          <label for="p-formato">Formato</label>
          <Select v-model="campos.formato" input-id="p-formato" :options="FORMATOS" option-label="rotulo" option-value="valor" show-clear />
        </div>
      </div>
      <div class="campo">
        <label for="p-titulo">Título da proposta</label>
        <InputText id="p-titulo" v-model="campos.titulo_proposta" />
      </div>
      <div class="campo">
        <label for="p-resumo">Resumo</label>
        <Textarea id="p-resumo" v-model="campos.resumo" rows="3" auto-resize />
      </div>

      <h3 class="form__secao">Funil</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-etapa">Etapa</label>
          <Select v-model="campos.status" input-id="p-etapa" :options="ETAPAS" option-label="rotulo" option-value="valor" />
        </div>
        <div class="campo">
          <label for="p-proximo">Próximo contato</label>
          <InputText id="p-proximo" v-model="campos.proximo_contato" type="date" />
        </div>
      </div>
      <div v-if="saiu" class="campo">
        <label for="p-motivo">Motivo</label>
        <InputText id="p-motivo" v-model="campos.motivo_saida" />
      </div>
      <div class="campo">
        <label for="p-origem">Origem</label>
        <Select v-model="campos.origem" input-id="p-origem" :options="ORIGENS" option-label="rotulo" option-value="valor" :disabled="Boolean(item)" />
      </div>

      <h3 class="form__secao">Cachê e logística</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-cache">Cachê</label>
          <InputNumber v-model="campos.cache" input-id="p-cache" mode="currency" currency="BRL" locale="pt-BR" :min="0" />
        </div>
        <div class="campo">
          <label for="p-deslocamento">Deslocamento</label>
          <InputNumber v-model="campos.deslocamento" input-id="p-deslocamento" mode="currency" currency="BRL" locale="pt-BR" :min="0" />
        </div>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-hospedagem">Hospedagem</label>
          <InputNumber v-model="campos.hospedagem" input-id="p-hospedagem" mode="currency" currency="BRL" locale="pt-BR" :min="0" />
        </div>
        <div class="campo">
          <label for="p-noites">Noites</label>
          <InputNumber v-model="campos.noites" input-id="p-noites" :min="0" :max="30" show-buttons />
        </div>
      </div>
      <div class="form__linha">
        <Checkbox v-model="campos.precisa_passagem" input-id="p-passagem" binary />
        <label for="p-passagem">Precisa de passagem</label>
        <strong class="form__total">Custo total: {{ brl(total) }}</strong>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-alimentar">Restrição alimentar</label>
          <InputText id="p-alimentar" v-model="campos.restricao_alimentar" />
        </div>
        <div class="campo">
          <label for="p-acessibilidade">Acessibilidade</label>
          <InputText id="p-acessibilidade" v-model="campos.acessibilidade" />
        </div>
      </div>
      <div class="campo">
        <label for="p-termo">Termo de imagem assinado em</label>
        <InputText id="p-termo" v-model="campos.termo_imagem_em" type="date" />
      </div>
      <div class="campo">
        <label for="p-anotacoes">Anotações</label>
        <Textarea id="p-anotacoes" v-model="campos.anotacoes" rows="3" auto-resize />
      </div>
    </form>

    <template #footer>
      <template v-if="item">
        <Button v-if="!confirmandoExclusao" label="Excluir" severity="danger" text class="form__excluir" @click="confirmandoExclusao = true" />
        <Button v-else label="Confirmar exclusão" icon="pi pi-trash" severity="danger" class="form__excluir" :loading="salvando" @click="exclui" />
      </template>
      <Button label="Cancelar" severity="secondary" text @click="fecha" />
      <Button label="Salvar" type="submit" form="form-palestrante" :loading="salvando" />
    </template>
  </Dialog>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.form__secao {
  margin: var(--space-2) 0 0;
  font-family: var(--font-display);
  font-size: var(--text-sm);
  font-weight: var(--fw-semibold);
  color: var(--text-strong);
}

.form__linha {
  display: flex;
  gap: var(--space-2);
  align-items: center;
}

.form__total {
  margin-left: auto;
}

.form__excluir {
  margin-right: auto;
}
</style>
