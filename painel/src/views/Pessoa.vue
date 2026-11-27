<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import Tag from 'primevue/tag';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import { api } from '../api.js';
import { dataHora } from '../formato.js';
import { CERTIFICADOS, ICONES_DO_EVENTO, PAPEIS, SITUACOES } from '../pessoas.js';

const route = useRoute();

const ficha = ref(null);
const erro = ref(null);

const perfil = computed(() => ficha.value?.perfil.data ?? ficha.value?.perfil);

// Resposta atrasada de outra pessoa não pode sobrescrever a tela atual.
let requisicao = 0;

async function carrega() {
  const atual = ++requisicao;
  ficha.value = null;
  erro.value = null;

  try {
    const resposta = await api(`/api/painel/pessoas/${route.params.id}`);
    if (atual === requisicao) ficha.value = resposta;
  } catch (e) {
    if (atual === requisicao) erro.value = e;
  }
}

watch(() => route.params.id, carrega, { immediate: true });

const SEM_DADO = '—';
const contato = computed(() => [
  ['E-mail', perfil.value.email],
  ['WhatsApp', perfil.value.whatsapp],
  ['Cidade', [perfil.value.cidade, perfil.value.uf].filter(Boolean).join(' / ')],
  ['Empresa', [perfil.value.empresa, perfil.value.cargo].filter(Boolean).join(' · ')],
  ['LinkedIn', perfil.value.linkedin],
]);
</script>

<template>
  <Pagina eyebrow="Pessoas · ficha" :titulo="perfil?.nome ?? 'Pessoa'">
    <template #acoes>
      <router-link :to="{ name: 'pessoas' }" class="voltar"><i class="pi pi-arrow-left" /> Todas as pessoas</router-link>
    </template>

    <Estado v-if="erro?.status === 404" tipo="vazio" titulo="Pessoa não encontrada" texto="Ela não existe ou não faz parte do que o seu papel enxerga." />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!ficha" tipo="carregando" />

    <template v-else>
      <section class="cartao cabecalho">
        <img v-if="perfil.foto_url" :src="perfil.foto_url" :alt="`Foto de ${perfil.nome}`" class="foto" />
        <dl class="dados">
          <div v-for="[rotulo, valor] in contato" :key="rotulo">
            <dt class="eyebrow">{{ rotulo }}</dt>
            <dd>{{ valor || SEM_DADO }}</dd>
          </div>
        </dl>
        <p v-if="perfil.minibio" class="minibio">{{ perfil.minibio }}</p>
        <p v-if="ficha.nomes_usados.length > 1" class="nomes">
          Nomes usados: {{ ficha.nomes_usados.join(', ') }}
        </p>
        <p v-if="ficha.sem_pessoa" class="aviso" role="status">
          {{ ficha.sem_pessoa }} registro(s) no sistema ainda estão sem pessoa, à espera de decisão na consolidação.
        </p>
      </section>

      <section class="cartao">
        <h2 class="secao">Participação por edição</h2>
        <p v-if="!ficha.participacoes.length" class="vazio">Nenhuma participação que o seu papel enxergue.</p>
        <ul v-else class="edicoes">
          <li v-for="edicao in ficha.participacoes" :key="edicao.edicao_id" class="edicao">
            <strong class="edicao__ano">{{ edicao.ano }}</strong>
            <span class="papeis">
              <span v-for="papel in edicao.papeis" :key="papel.tipo" class="papel">
                <Tag :value="PAPEIS[papel.tipo] ?? papel.tipo" severity="secondary" />
                <span v-if="papel.situacao">{{ SITUACOES[papel.situacao] ?? papel.situacao }}</span>
                <span v-if="papel.certificado">{{ CERTIFICADOS[papel.certificado] ?? papel.certificado }}</span>
              </span>
            </span>
          </li>
        </ul>
      </section>

      <section class="cartao">
        <h2 class="secao">Linha do tempo</h2>
        <p v-if="!ficha.linha_do_tempo.length" class="vazio">Nada registrado ainda.</p>
        <ol v-else class="tempo">
          <li v-for="(evento, i) in ficha.linha_do_tempo" :key="i" class="tempo__item">
            <i class="pi" :class="ICONES_DO_EVENTO[evento.tipo] ?? 'pi-circle'" aria-hidden="true" />
            <span>{{ evento.descricao }}</span>
            <time class="mono" :datetime="evento.quando">{{ dataHora(evento.quando) }}</time>
          </li>
        </ol>
      </section>
    </template>
  </Pagina>
</template>

<style scoped>
.voltar {
  font-size: var(--text-sm);
  color: var(--text-muted);
  text-decoration: none;
}

.voltar:hover,
.voltar:focus-visible {
  text-decoration: underline;
}

.cabecalho {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.foto {
  width: 6rem;
  height: 6rem;
  object-fit: cover;
  border-radius: 50%;
}

.dados {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: var(--space-4);
  margin: 0;
}

.dados dd {
  margin: 0.25rem 0 0;
  overflow-wrap: anywhere;
}

.minibio,
.nomes,
.aviso,
.vazio {
  margin: 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.secao {
  margin: 0 0 var(--space-4);
  font-size: var(--text-lg);
  font-weight: var(--fw-semibold);
}

.edicoes,
.tempo {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: 0;
  margin: 0;
  list-style: none;
}

.edicao {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-4);
  align-items: baseline;
}

.edicao__ano {
  min-width: 3.5rem;
  font-variant-numeric: tabular-nums;
}

.papeis,
.papel {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  align-items: center;
}

.tempo__item {
  display: grid;
  grid-template-columns: 1.5rem 1fr auto;
  gap: var(--space-3);
  align-items: baseline;
  font-size: var(--text-sm);
}

@media (max-width: 47.99rem) {
  .tempo__item {
    grid-template-columns: 1.5rem 1fr;
  }

  .tempo__item time {
    grid-column: 2;
    color: var(--text-muted);
  }
}
</style>
