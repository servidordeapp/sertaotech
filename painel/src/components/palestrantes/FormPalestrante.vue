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
import { avisaErro } from '../../erroDeForm.js';
import { brl, centavos, reais } from '../../orcamento.js';
import CampoFoto from './CampoFoto.vue';
import { custoTotal, ETAPAS, FORMATOS, GENEROS, ORIGENS, TRILHAS, UFS } from '../../palestrantes.js';

const props = defineProps({
  ano: { type: Number, required: true },
  item: { type: Object, default: null },
  responsaveis: { type: Array, default: () => [] },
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
  // Sem valor, a api põe quem está cadastrando; escolher e limpar (null) é "sem responsável".
  responsavel_id: undefined,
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

function mostraErro(e) {
  const resultado = avisaErro(toast, e, 'form-palestrante');
  erros.value = resultado.erros;
  erroGeral.value = resultado.geral;
}

async function salva() {
  erros.value = {};
  erroGeral.value = '';

  if (!campos.nome.trim()) erros.value.nome = ['Informe o nome.'];
  if (!campos.email.trim()) erros.value.email = ['Informe o e-mail.'];
  if (Object.keys(erros.value).length) {
    mostraErro({ erros: erros.value });
    return;
  }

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
      ...(campos.responsavel_id === undefined ? {} : { responsavel_id: campos.responsavel_id }),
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
    mostraErro(e);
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
    mostraErro(e);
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
      <Message v-if="erros.arquivo" severity="error" :closable="false">{{ erros.arquivo[0] }}</Message>
      <Message v-if="erros.waitlist_entry_id" severity="error" :closable="false">Esta inscrição já está no funil.</Message>

      <h3 class="form__secao">Quem é</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-nome">Nome</label>
          <InputText id="p-nome" v-model="campos.nome" maxlength="120" :invalid="Boolean(erros.nome)" autofocus />
          <span v-if="erros.nome" class="campo__erro">{{ erros.nome[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-genero">Gênero</label>
          <Select v-model="campos.genero" input-id="p-genero" :options="GENEROS" option-label="rotulo" option-value="valor" :invalid="Boolean(erros.genero)" />
          <span v-if="erros.genero" class="campo__erro">{{ erros.genero[0] }}</span>
        </div>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-email">E-mail</label>
          <InputText id="p-email" v-model="campos.email" maxlength="254" type="email" :invalid="Boolean(erros.email)" />
          <span v-if="erros.email" class="campo__erro">{{ erros.email[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-whatsapp">WhatsApp</label>
          <InputText id="p-whatsapp" v-model="campos.whatsapp" inputmode="tel" :invalid="Boolean(erros.whatsapp)" maxlength="30" />
          <span v-if="erros.whatsapp" class="campo__erro">{{ erros.whatsapp[0] }}</span>
        </div>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-empresa">Empresa</label>
          <InputText id="p-empresa" v-model="campos.empresa" :invalid="Boolean(erros.empresa)" maxlength="160" />
          <span v-if="erros.empresa" class="campo__erro">{{ erros.empresa[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-cargo">Cargo</label>
          <InputText id="p-cargo" v-model="campos.cargo" :invalid="Boolean(erros.cargo)" maxlength="120" />
          <span v-if="erros.cargo" class="campo__erro">{{ erros.cargo[0] }}</span>
        </div>
      </div>
      <div class="campo">
        <label for="p-linkedin">Perfil online</label>
        <InputText id="p-linkedin" v-model="campos.linkedin" maxlength="300" type="url" placeholder="https://" :invalid="Boolean(erros.linkedin)" />
        <span v-if="erros.linkedin" class="campo__erro">{{ erros.linkedin[0] }}</span>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-cidade">Cidade</label>
          <InputText id="p-cidade" v-model="campos.cidade" :invalid="Boolean(erros.cidade)" maxlength="120" />
          <span v-if="erros.cidade" class="campo__erro">{{ erros.cidade[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-uf">Estado</label>
          <Select v-model="campos.uf" input-id="p-uf" :options="UFS" show-clear placeholder="UF" :invalid="Boolean(erros.uf)" />
          <span v-if="erros.uf" class="campo__erro">{{ erros.uf[0] }}</span>
        </div>
      </div>
      <CampoFoto v-model="foto" v-model:removida="fotoRemovida" :url="item?.foto_url" :nome="campos.nome" />
      <div class="campo">
        <label for="p-minibio">Minibio</label>
        <Textarea id="p-minibio" v-model="campos.minibio" rows="3" auto-resize :invalid="Boolean(erros.minibio)" maxlength="2000" />
        <span v-if="erros.minibio" class="campo__erro">{{ erros.minibio[0] }}</span>
      </div>

      <h3 class="form__secao">O que vai apresentar</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-trilha">Trilha</label>
          <Select v-model="campos.trilha" input-id="p-trilha" :options="TRILHAS" option-label="rotulo" option-value="valor" show-clear :invalid="Boolean(erros.trilha)" />
          <span v-if="erros.trilha" class="campo__erro">{{ erros.trilha[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-formato">Formato</label>
          <Select v-model="campos.formato" input-id="p-formato" :options="FORMATOS" option-label="rotulo" option-value="valor" show-clear :invalid="Boolean(erros.formato)" />
          <span v-if="erros.formato" class="campo__erro">{{ erros.formato[0] }}</span>
        </div>
      </div>
      <div class="campo">
        <label for="p-titulo">Título da proposta</label>
        <InputText id="p-titulo" v-model="campos.titulo_proposta" :invalid="Boolean(erros.titulo_proposta)" maxlength="200" />
        <span v-if="erros.titulo_proposta" class="campo__erro">{{ erros.titulo_proposta[0] }}</span>
      </div>
      <div class="campo">
        <label for="p-resumo">Resumo</label>
        <Textarea id="p-resumo" v-model="campos.resumo" rows="3" auto-resize :invalid="Boolean(erros.resumo)" maxlength="2000" />
        <span v-if="erros.resumo" class="campo__erro">{{ erros.resumo[0] }}</span>
      </div>

      <h3 class="form__secao">Funil</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-etapa">Etapa</label>
          <Select v-model="campos.status" input-id="p-etapa" :options="ETAPAS" option-label="rotulo" option-value="valor" :invalid="Boolean(erros.status)" />
          <span v-if="erros.status" class="campo__erro">{{ erros.status[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-proximo">Próximo contato</label>
          <InputText id="p-proximo" v-model="campos.proximo_contato" type="date" :invalid="Boolean(erros.proximo_contato)" />
          <span v-if="erros.proximo_contato" class="campo__erro">{{ erros.proximo_contato[0] }}</span>
        </div>
      </div>
      <div v-if="saiu" class="campo">
        <label for="p-motivo">Motivo</label>
        <InputText id="p-motivo" v-model="campos.motivo_saida" :invalid="Boolean(erros.motivo_saida)" maxlength="255" />
        <span v-if="erros.motivo_saida" class="campo__erro">{{ erros.motivo_saida[0] }}</span>
      </div>
      <div class="campo">
        <label for="p-responsavel">Responsável</label>
        <Select
          v-model="campos.responsavel_id"
          input-id="p-responsavel"
          :options="responsaveis"
          option-label="nome"
          option-value="id"
          show-clear
          :placeholder="item ? 'Sem responsável' : 'Você, ao salvar'"
          :invalid="Boolean(erros.responsavel_id)"
        />
        <span v-if="erros.responsavel_id" class="campo__erro">{{ erros.responsavel_id[0] }}</span>
      </div>
      <div class="campo">
        <label for="p-origem">Origem</label>
        <Select v-model="campos.origem" input-id="p-origem" :options="ORIGENS" option-label="rotulo" option-value="valor" :disabled="Boolean(item)" :invalid="Boolean(erros.origem)" />
        <span v-if="erros.origem" class="campo__erro">{{ erros.origem[0] }}</span>
      </div>

      <h3 class="form__secao">Cachê e logística</h3>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-cache">Cachê</label>
          <InputNumber v-model="campos.cache" input-id="p-cache" mode="currency" currency="BRL" locale="pt-BR" :min="0" :max="20000000" :invalid="Boolean(erros.cache_centavos)" />
          <span v-if="erros.cache_centavos" class="campo__erro">{{ erros.cache_centavos[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-deslocamento">Deslocamento</label>
          <InputNumber v-model="campos.deslocamento" input-id="p-deslocamento" mode="currency" currency="BRL" locale="pt-BR" :min="0" :max="20000000" :invalid="Boolean(erros.deslocamento_centavos)" />
          <span v-if="erros.deslocamento_centavos" class="campo__erro">{{ erros.deslocamento_centavos[0] }}</span>
        </div>
      </div>
      <div class="campos-duplos">
        <div class="campo">
          <label for="p-hospedagem">Hospedagem</label>
          <InputNumber v-model="campos.hospedagem" input-id="p-hospedagem" mode="currency" currency="BRL" locale="pt-BR" :min="0" :max="20000000" :invalid="Boolean(erros.hospedagem_centavos)" />
          <span v-if="erros.hospedagem_centavos" class="campo__erro">{{ erros.hospedagem_centavos[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-noites">Noites</label>
          <InputNumber v-model="campos.noites" input-id="p-noites" :min="0" :max="30" show-buttons :invalid="Boolean(erros.noites)" />
          <span v-if="erros.noites" class="campo__erro">{{ erros.noites[0] }}</span>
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
          <InputText id="p-alimentar" v-model="campos.restricao_alimentar" :invalid="Boolean(erros.restricao_alimentar)" maxlength="200" />
          <span v-if="erros.restricao_alimentar" class="campo__erro">{{ erros.restricao_alimentar[0] }}</span>
        </div>
        <div class="campo">
          <label for="p-acessibilidade">Acessibilidade</label>
          <InputText id="p-acessibilidade" v-model="campos.acessibilidade" :invalid="Boolean(erros.acessibilidade)" maxlength="200" />
          <span v-if="erros.acessibilidade" class="campo__erro">{{ erros.acessibilidade[0] }}</span>
        </div>
      </div>
      <div class="campo">
        <label for="p-termo">Termo de imagem assinado em</label>
        <InputText id="p-termo" v-model="campos.termo_imagem_em" type="date" :invalid="Boolean(erros.termo_imagem_em)" />
        <span v-if="erros.termo_imagem_em" class="campo__erro">{{ erros.termo_imagem_em[0] }}</span>
      </div>
      <div class="campo">
        <label for="p-anotacoes">Anotações</label>
        <Textarea id="p-anotacoes" v-model="campos.anotacoes" rows="3" auto-resize :invalid="Boolean(erros.anotacoes)" maxlength="5000" />
        <span v-if="erros.anotacoes" class="campo__erro">{{ erros.anotacoes[0] }}</span>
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
