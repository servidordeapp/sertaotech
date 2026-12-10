<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import { useToast } from 'primevue/usetoast';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import { api } from '../api.js';
import { auth, pode } from '../auth.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../edicao.js';
import { CATEGORIAS, PRIORIDADES, porRelevancia, progresso, STATUS, TIPOS } from '../ideias.js';
import { brl, dia } from '../orcamento.js';
import { rotulo } from '../palestrantes.js';

const route = useRoute();
const edicao = useEdicao();
const toast = useToast();

const ano = computed(() => edicao.value?.ano ?? null);
const editavel = computed(() => (Boolean(edicao.value?.atual) || Boolean(auth.usuario?.admin)) && pode('ideias.gerir'));

const ideias = ref(null);
const responsaveis = ref([]);
const erro = ref(null);

const filtro = ref({ busca: '', tipo: null, categoria: null, responsavel: null, minhas: false });

// Trocar de edição com uma resposta a caminho não pode pintar uma edição na tela da outra.
let ultimoPedido = 0;

async function carrega() {
  if (!ano.value) return;

  ultimoPedido += 1;
  const pedido = ultimoPedido;
  erro.value = null;

  try {
    const resposta = await api(`/api/painel/ideias/${ano.value}`);

    if (pedido !== ultimoPedido) return;

    ideias.value = resposta.data;
    responsaveis.value = resposta.responsaveis;
  } catch (e) {
    if (pedido === ultimoPedido) erro.value = e;
  }
}

const nomeDoResponsavel = (id) => responsaveis.value.find((r) => r.id === id)?.nome;
const fotoDoResponsavel = (id) => responsaveis.value.find((r) => r.id === id)?.foto_url;

const visiveis = computed(() => {
  const f = filtro.value;
  const busca = f.busca.trim().toLowerCase();
  const meuId = auth.usuario?.id;

  return (ideias.value ?? []).filter((i) => (
    (!busca || `${i.titulo} ${i.descricao ?? ''}`.toLowerCase().includes(busca))
    && (!f.tipo || i.tipo === f.tipo)
    && (!f.categoria || i.categoria === f.categoria)
    && (!f.responsavel || i.responsavel_id === f.responsavel)
    && (!f.minhas || i.responsavel_id === meuId)
  ));
});

const colunas = computed(() => STATUS
  .map((s) => ({ ...s, itens: visiveis.value.filter((i) => i.status === s.valor).sort(porRelevancia) }))
  // Descartada vazia é ruído; as demais ficam para mostrar o caminho.
  .filter((c) => c.itens.length || c.valor !== 'descartada'));

const filtrando = computed(() => {
  const f = filtro.value;

  return Boolean(f.busca || f.tipo || f.categoria || f.responsavel || f.minhas);
});

const resumo = computed(() => {
  const todas = ideias.value ?? [];
  const abertas = todas.filter((i) => !['concluida', 'descartada'].includes(i.status));

  return {
    total: todas.length,
    abertas: abertas.length,
    atrasadas: abertas.filter((i) => i.atrasada).length,
    concluidas: todas.filter((i) => i.status === 'concluida').length,
    custo: abertas.reduce((soma, i) => soma + (i.custo_estimado_centavos ?? 0), 0),
  };
});

async function vota(ideia) {
  try {
    const { data } = await api(`/api/painel/ideias/${ideia.id}/voto`, { metodo: 'POST' });
    Object.assign(ideia, data);
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para votar', detail: e.message, life: 5000 });
  }
}

const limpa = () => { filtro.value = { busca: '', tipo: null, categoria: null, responsavel: null, minhas: false }; };

watch(ano, () => {
  ideias.value = null;
  limpa();
  carrega();
}, { immediate: true });
</script>

<template>
  <Pagina
    :eyebrow="ano ? `Evento · edição ${ano}` : 'Evento'"
    titulo="Ideias"
    descricao="Backlog do time: ideias para avaliar e ações para executar, com dono, prazo e referências."
  >
    <template v-if="ideias && editavel" #acoes>
      <Button as="router-link" :to="{ name: 'ideia-nova', query: route.query }" label="Nova ideia" icon="pi pi-plus" size="small" />
    </template>

    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!ideias" tipo="carregando" />

    <Estado
      v-else-if="!ideias.length"
      tipo="vazio"
      titulo="Nenhuma ideia ainda"
      :texto="editavel ? 'Anote a primeira em “Nova ideia”: pode ser só um título.' : 'Esta edição não tem ideias.'"
    />

    <template v-else>
      <p class="resumo">
        <strong>{{ resumo.abertas }}</strong> em aberto ·
        <strong>{{ resumo.concluidas }}</strong> concluídas
        <template v-if="resumo.atrasadas"> · <strong class="resumo__alerta">{{ resumo.atrasadas }}</strong> atrasadas</template>
        <template v-if="resumo.custo"> · <strong>{{ brl(resumo.custo) }}</strong> estimados em aberto</template>
      </p>

      <div class="filtros">
        <InputText v-model="filtro.busca" type="search" placeholder="Buscar" aria-label="Buscar ideia" class="filtros__busca" />
        <Select v-model="filtro.tipo" :options="TIPOS" option-label="rotulo" option-value="valor" show-clear placeholder="Tipo" aria-label="Filtrar por tipo" />
        <Select v-model="filtro.categoria" :options="CATEGORIAS" option-label="rotulo" option-value="valor" show-clear placeholder="Categoria" aria-label="Filtrar por categoria" />
        <Select v-model="filtro.responsavel" :options="responsaveis" option-label="nome" option-value="id" show-clear filter placeholder="Responsável" aria-label="Filtrar por responsável" />
        <Button
          label="Minhas"
          icon="pi pi-user"
          size="small"
          :severity="filtro.minhas ? 'primary' : 'secondary'"
          :outlined="!filtro.minhas"
          :aria-pressed="filtro.minhas"
          @click="filtro.minhas = !filtro.minhas"
        />
        <Button v-if="filtrando" label="Limpar" severity="secondary" text size="small" @click="limpa" />
      </div>

      <p v-if="filtrando && !visiveis.length" class="resumo">Nenhuma ideia com esses filtros.</p>

      <div v-else class="quadro">
        <section v-for="coluna in colunas" :key="coluna.valor" class="coluna">
          <h2 class="coluna__titulo">
            {{ coluna.rotulo }} <span class="coluna__conta">{{ coluna.itens.length }}</span>
          </h2>

          <article
            v-for="i in coluna.itens"
            :key="i.id"
            class="cartao"
            :class="{ 'cartao--atrasada': i.atrasada, 'cartao--encerrada': ['concluida', 'descartada'].includes(i.status) }"
          >
            <router-link :to="{ name: 'ideia', params: { id: i.id }, query: route.query }" class="cartao__abre">
              <strong class="cartao__titulo">{{ i.titulo }}</strong>
              <span class="cartao__meta">
                {{ rotulo(TIPOS, i.tipo) }} · {{ rotulo(CATEGORIAS, i.categoria) }}
                <template v-if="i.prioridade !== 'media'"> · prioridade {{ rotulo(PRIORIDADES, i.prioridade).toLowerCase() }}</template>
              </span>
              <span v-if="i.descricao" class="cartao__descricao">{{ i.descricao }}</span>
              <span v-if="nomeDoResponsavel(i.responsavel_id) || i.prazo || progresso(i) || i.referencias.length || i.comentarios" class="cartao__rodape">
                <span v-if="nomeDoResponsavel(i.responsavel_id)" class="cartao__resp"><img v-if="fotoDoResponsavel(i.responsavel_id)" :src="fotoDoResponsavel(i.responsavel_id)" alt="" class="cartao__foto"><i v-else class="pi pi-user" /> {{ nomeDoResponsavel(i.responsavel_id) }}</span>
                <span v-if="i.prazo" :class="{ 'cartao__atraso': i.atrasada }"><i class="pi pi-calendar" /> {{ dia(i.prazo) }}</span>
                <span v-if="progresso(i)"><i class="pi pi-check-square" /> {{ progresso(i) }}</span>
                <span v-if="i.referencias.length"><i class="pi pi-link" /> {{ i.referencias.length }}</span>
                <span v-if="i.comentarios"><i class="pi pi-comments" /> {{ i.comentarios }}</span>
              </span>
            </router-link>

            <button
              type="button"
              class="cartao__voto"
              :class="{ 'cartao__voto--meu': i.votei }"
              :disabled="!editavel"
              :aria-pressed="i.votei"
              :aria-label="i.votei ? 'Remover meu voto' : 'Votar nesta ideia'"
              @click="vota(i)"
            >
              <i class="pi pi-thumbs-up" /> {{ i.votos }}
            </button>
          </article>
        </section>
      </div>
    </template>

  </Pagina>
</template>

<style scoped>
.cartao__resp {
  display: inline-flex;
  gap: 0.25rem;
  align-items: center;
}

.cartao__foto {
  width: 1rem;
  height: 1rem;
  object-fit: cover;
  border-radius: 50%;
}

.resumo {
  margin: 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.resumo__alerta {
  color: var(--brick-600);
}

.filtros {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  align-items: center;
}

.filtros__busca {
  min-width: 14rem;
}

.quadro {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
  gap: var(--space-4);
  align-items: start;
}

.coluna {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  min-width: 0;
}

.coluna__titulo {
  margin: 0;
  font-family: var(--font-display);
  font-size: var(--text-md, 1rem);
  font-weight: var(--fw-semibold);
}

.coluna__conta {
  font-size: var(--text-xs);
  font-weight: var(--fw-regular, 400);
  color: var(--text-muted);
}

.cartao {
  position: relative;
  display: flex;
  flex-direction: column;
  background: var(--surface-card);
  border: 1.5px solid var(--border-default);
  border-radius: var(--radius-md);
}

.cartao--atrasada {
  border-color: var(--brick-600);
}

.cartao--encerrada {
  opacity: 0.7;
}

.cartao__abre {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  padding: 0.625rem 0.75rem 2.25rem;
  font: inherit;
  color: inherit;
  text-align: left;
  background: none;
  border: 0;
  border-radius: inherit;
}

.cartao__abre {
  text-decoration: none;
  cursor: pointer;
}

.cartao__abre:hover {
  background: var(--sand-50);
}

.cartao__titulo {
  font-size: var(--text-sm);
}

.cartao__meta,
.cartao__descricao,
.cartao__rodape {
  font-size: var(--text-xs);
  color: var(--text-muted);
}

.cartao__descricao {
  display: -webkit-box;
  overflow: hidden;
  -webkit-line-clamp: 3;
  line-clamp: 3;
  -webkit-box-orient: vertical;
}

.cartao__rodape {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 0.75rem;
}

.cartao__atraso {
  font-weight: var(--fw-semibold);
  color: var(--brick-600);
}

.cartao__voto {
  position: absolute;
  right: 0.5rem;
  bottom: 0.5rem;
  padding: 0.125rem 0.5rem;
  font: inherit;
  font-size: var(--text-xs);
  color: var(--text-muted);
  cursor: pointer;
  background: var(--surface-card);
  border: 1.5px solid var(--border-default);
  border-radius: var(--radius-pill);
}

.cartao__voto:disabled {
  cursor: default;
}

.cartao__voto--meu {
  color: var(--sand-50);
  background: var(--espresso-800);
  border-color: var(--espresso-800);
}
</style>
