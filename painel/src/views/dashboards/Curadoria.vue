<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Menu from 'primevue/menu';
import ProgressBar from 'primevue/progressbar';
import { useToast } from 'primevue/usetoast';
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
import TagFunil from '../../components/orcamento/TagFunil.vue';
import { api } from '../../api.js';
import { pode } from '../../auth.js';
import { carregaEdicoes, falhaDasEdicoes, useEdicao } from '../../edicao.js';
import { STATUS } from '../../ideias.js';
import { dia } from '../../orcamento.js';
import { ETAPAS, rotulo } from '../../palestrantes.js';

const toast = useToast();
const edicao = useEdicao();
const ano = computed(() => edicao.value?.ano ?? null);

const dados = ref(null);
const erro = ref(null);
let ultimoPedido = 0;

// Recarrega sem apagar a tela: ação inline não pode piscar o dashboard inteiro.
async function carrega() {
  if (!ano.value) return;

  ultimoPedido += 1;
  const pedido = ultimoPedido;
  erro.value = null;

  try {
    const resposta = await api(`/api/painel/dashboard/curadoria/${ano.value}`);
    if (pedido === ultimoPedido) dados.value = resposta;
  } catch (e) {
    if (pedido === ultimoPedido) erro.value = e;
  }
}

watch(ano, () => {
  dados.value = null;
  carrega();
}, { immediate: true });

const gerePalestrantes = computed(() => dados.value?.editavel && pode('palestrantes.gerir'));
const gereIdeias = computed(() => dados.value?.editavel && pode('ideias.gerir'));
const para = (name) => ({ name, query: { edicao: ano.value } });

/** Roda uma ação, avisa o resultado e recarrega; falha vira toast e a tela fica como estava. */
async function acao(caminho, metodo, corpo, sucesso) {
  try {
    await api(caminho, { metodo, corpo });
    if (sucesso) toast.add({ severity: 'success', summary: sucesso, life: 3000 });
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Não deu para concluir', detail: e.message, life: 5000 });
  }
}

// ---- Palestrantes -----------------------------------------------------------

const p = computed(() => dados.value.palestrantes);
const noFunil = computed(() => ETAPAS.filter((e) => !e.saida).reduce((soma, e) => soma + (p.value.por_etapa[e.valor] ?? 0), 0));
const maiorEtapa = computed(() => Math.max(1, ...ETAPAS.map((e) => p.value.por_etapa[e.valor] ?? 0)));
const meta = computed(() => dados.value.meta.palestrantes);
const pctMeta = computed(() => (meta.value ? Math.min(100, Math.round((p.value.no_palco / meta.value) * 100)) : 0));

const atrasado = (ficha) => ficha.proximo_contato < dados.value.hoje;

function somaDias(base, n) {
  const d = new Date(`${base}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}

// Um menu só por tipo, reaproveitado: um por linha pesaria a tela à toa.
const menuContato = ref();
const menuEtapa = ref();
const alvo = ref(null);

const opcoesDeContato = computed(() => [{
  label: 'Contato feito — próximo em',
  items: [
    ...[[1, 'amanhã'], [3, '3 dias'], [7, '1 semana'], [15, '15 dias']].map(([n, texto]) => ({
      label: texto,
      command: () => acao(`/api/painel/palestrantes/${alvo.value.id}`, 'PATCH', { proximo_contato: somaDias(dados.value.hoje, n) }, `${alvo.value.nome}: próximo contato ${dia(somaDias(dados.value.hoje, n))}`),
    })),
    { label: 'Sem nova data', command: () => acao(`/api/painel/palestrantes/${alvo.value.id}`, 'PATCH', { proximo_contato: null }, 'Contato registrado') },
  ],
}]);

const opcoesDeEtapa = computed(() => [{
  label: 'Mover para',
  items: ETAPAS.filter((e) => e.valor !== alvo.value?.status).map((e) => ({
    label: e.rotulo,
    command: () => acao(`/api/painel/palestrantes/${alvo.value.id}`, 'PATCH', { status: e.valor }, `${alvo.value.nome}: ${e.rotulo}`),
  })),
}]);

function abre(menu, evento, ficha) {
  alvo.value = ficha;
  menu.toggle(evento);
}

const adicionando = ref(null);

async function adicionaDaLista(candidato) {
  adicionando.value = candidato.id;

  await acao(`/api/painel/palestrantes/${ano.value}`, 'POST', {
    nome: candidato.nome,
    email: candidato.email,
    whatsapp: candidato.whatsapp,
    linkedin: candidato.linkedin || null,
    titulo_proposta: candidato.titulo_proposta,
    origem: 'lista_de_espera',
    waitlist_entry_id: candidato.id,
  }, `${candidato.nome} entrou no funil`);

  adicionando.value = null;
}

// ---- Meta -------------------------------------------------------------------

const editandoMeta = ref(false);
const metaDigitada = ref(null);
const salvandoMeta = ref(false);
const erroDaMeta = ref('');

function abreMeta() {
  metaDigitada.value = meta.value;
  erroDaMeta.value = '';
  editandoMeta.value = true;
}

async function salvaMeta() {
  salvandoMeta.value = true;
  erroDaMeta.value = '';

  try {
    await api(`/api/painel/edicoes/${ano.value}/metas`, { metodo: 'PUT', corpo: { meta_palestrantes: metaDigitada.value || null } });
    editandoMeta.value = false;
    toast.add({ severity: 'success', summary: 'Meta salva', life: 3000 });
    await carrega();
  } catch (e) {
    erroDaMeta.value = e.erros?.meta_palestrantes?.[0] ?? e.message;
  } finally {
    salvandoMeta.value = false;
  }
}

// ---- Ideias -----------------------------------------------------------------

const menuIdeia = ref();
const ideiaAlvo = ref(null);

const opcoesDeIdeia = computed(() => [{
  label: 'Mudar status',
  items: STATUS.filter((s) => s.valor !== ideiaAlvo.value?.status).map((s) => ({
    label: s.rotulo,
    command: () => acao(`/api/painel/ideias/${ideiaAlvo.value.id}`, 'PATCH', { status: s.valor }, `Ideia: ${s.rotulo}`),
  })),
}]);

const votar = (ideia) => acao(`/api/painel/ideias/${ideia.id}/voto`, 'POST');

</script>

<template>
  <Pagina eyebrow="Dashboard · curadoria" titulo="Dashboard" descricao="Funil de palestrantes, ideias e cronograma.">
    <Estado v-if="falhaDasEdicoes" tipo="erro" :falha="falhaDasEdicoes" @tentar="carregaEdicoes" />
    <Estado v-else-if="erro" tipo="erro" :falha="erro" @tentar="carrega" />
    <Estado v-else-if="!dados" tipo="carregando" com-numeros />

    <template v-else>
      <section class="numeros">
        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">No palco</h2>
          <strong class="numero__valor">
            {{ p.no_palco }}<small v-if="meta"> de {{ meta }}</small>
          </strong>
          <ProgressBar v-if="meta" :value="pctMeta" :show-value="false" :aria-label="`${pctMeta}% da meta`" />
          <Button
            v-if="gerePalestrantes"
            :label="meta ? 'Alterar meta' : 'Definir meta'"
            icon="pi pi-flag"
            size="small"
            severity="secondary"
            text
            class="numero__acao"
            @click="abreMeta"
          />
          <small v-else-if="!meta" class="apoio">Sem meta definida</small>
        </article>

        <article class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Em conversa</h2>
          <strong class="numero__valor">{{ noFunil }}</strong>
          <small class="apoio">{{ p.por_etapa.recusou ?? 0 }} recusaram · {{ p.por_etapa.cancelou ?? 0 }} cancelaram</small>
        </article>

        <article v-if="dados.cronograma" class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Slots livres</h2>
          <strong class="numero__valor">{{ dados.cronograma.livres }}<small> de {{ dados.cronograma.total }}</small></strong>
        </article>

        <article v-if="dados.ideias" class="cartao numero">
          <h2 class="eyebrow numero__rotulo">Ideias atrasadas</h2>
          <strong class="numero__valor">{{ dados.ideias.atrasadas }}</strong>
        </article>
      </section>

      <div class="colunas">
        <div class="pilha">
        <section class="cartao">
          <h2 class="cartao__titulo">Contatos para fazer</h2>
          <p class="cartao__apoio">Fichas com próximo contato vencido ou marcado para hoje.</p>

          <p v-if="!p.contatos.length" class="vazio"><i class="pi pi-check-circle" /> Nenhum contato pendente.</p>

          <ul v-else class="lista">
            <li v-for="ficha in p.contatos" :key="ficha.id" class="lista__item">
              <div class="lista__texto">
                <strong>{{ ficha.nome }}</strong>
                <span class="apoio" :class="{ atrasado: atrasado(ficha) }">
                  {{ atrasado(ficha) ? 'Atrasado desde' : 'Hoje' }} · {{ dia(ficha.proximo_contato) }}
                  <template v-if="ficha.titulo_proposta"> · {{ ficha.titulo_proposta }}</template>
                </span>
              </div>
              <TagFunil :etapa="ficha.status" :etapas="ETAPAS" />
              <span v-if="gerePalestrantes" class="lista__acoes">
                <Button label="Contato feito" icon="pi pi-check" size="small" severity="secondary" @click="abre(menuContato, $event, ficha)" />
                <Button icon="pi pi-arrow-right-arrow-left" size="small" severity="secondary" text :aria-label="`Mover ${ficha.nome} de etapa`" @click="abre(menuEtapa, $event, ficha)" />
              </span>
            </li>
          </ul>
        </section>

        <section v-if="dados.palestrantes.lista_de_espera.total" class="cartao">
          <h2 class="cartao__titulo">Da lista de espera <span class="mono">{{ p.lista_de_espera.total }}</span></h2>
          <p class="cartao__apoio">Quem preencheu o formulário de palestrante no site e ainda não tem ficha.</p>

          <ul class="lista">
            <li v-for="candidato in p.lista_de_espera.itens" :key="candidato.id" class="lista__item">
              <div class="lista__texto">
                <strong>{{ candidato.nome }}</strong>
                <span v-if="candidato.titulo_proposta" class="apoio">{{ candidato.titulo_proposta }}</span>
              </div>
              <Button
                v-if="gerePalestrantes"
                label="Adicionar ao funil"
                icon="pi pi-plus"
                size="small"
                severity="secondary"
                :loading="adicionando === candidato.id"
                @click="adicionaDaLista(candidato)"
              />
            </li>
          </ul>
          <RouterLink v-if="p.lista_de_espera.total > p.lista_de_espera.itens.length" :to="para('palestrantes')" class="ver-mais">
            Ver os {{ p.lista_de_espera.total }} candidatos
          </RouterLink>
        </section>

        <section v-if="dados.ideias" class="cartao">
          <h2 class="cartao__titulo">Ideias em aberto</h2>
          <p class="cartao__apoio">As mais votadas ainda não concluídas nem descartadas.</p>

          <p v-if="!dados.ideias.destaques.length" class="vazio">Nenhuma ideia em aberto.</p>
          <ul v-else class="lista">
            <li v-for="ideia in dados.ideias.destaques" :key="ideia.id" class="lista__item">
              <div class="lista__texto">
                <RouterLink :to="{ name: 'ideia', params: { id: ideia.id } }" class="lista__link">{{ ideia.titulo }}</RouterLink>
                <span class="apoio" :class="{ atrasado: ideia.atrasada }">
                  {{ rotulo(STATUS, ideia.status) }}<template v-if="ideia.prazo"> · prazo {{ dia(ideia.prazo) }}</template>
                </span>
              </div>
              <span v-if="gereIdeias" class="lista__acoes">
                <Button
                  :label="String(ideia.votos)"
                  icon="pi pi-thumbs-up"
                  size="small"
                  :severity="ideia.votei ? 'primary' : 'secondary'"
                  :outlined="!ideia.votei"
                  :aria-label="ideia.votei ? 'Remover meu voto' : 'Votar'"
                  :aria-pressed="ideia.votei"
                  @click="votar(ideia)"
                />
                <Button
                  icon="pi pi-arrow-right-arrow-left"
                  size="small"
                  severity="secondary"
                  text
                  :aria-label="`Mudar status de ${ideia.titulo}`"
                  @click="ideiaAlvo = ideia; menuIdeia.toggle($event)"
                />
              </span>
              <span v-else class="mono">{{ ideia.votos }} votos</span>
            </li>
          </ul>
          <RouterLink :to="para('ideias')" class="ver-mais">Abrir o backlog</RouterLink>
        </section>
        </div>

        <div class="pilha">
        <section class="cartao">
          <h2 class="cartao__titulo">Funil de palestrantes</h2>
          <ul class="funil">
            <li v-for="etapa in ETAPAS" :key="etapa.valor" class="funil__linha">
              <span class="funil__rotulo">{{ etapa.rotulo }}</span>
              <span class="funil__barra" :class="{ 'funil__barra--saida': etapa.saida }">
                <span :style="{ width: `${((p.por_etapa[etapa.valor] ?? 0) / maiorEtapa) * 100}%` }" />
              </span>
              <span class="mono funil__total">{{ p.por_etapa[etapa.valor] ?? 0 }}</span>
            </li>
          </ul>
          <p v-if="p.no_palco" class="pendencias">
            <RouterLink :to="para('palestrantes')">
              {{ p.sem_termo }} sem termo de imagem · {{ p.precisa_passagem }} precisam de passagem
            </RouterLink>
          </p>
          <RouterLink :to="para('palestrantes')" class="ver-mais">Abrir o funil completo</RouterLink>
        </section>

        <section v-if="dados.cronograma" class="cartao">
          <h2 class="cartao__titulo">Cronograma</h2>
          <p v-if="!dados.cronograma.total" class="vazio">Nenhum slot criado ainda.</p>
          <ul v-else class="lista">
            <li v-for="d in dados.cronograma.dias" :key="d.dia" class="lista__item">
              <div class="lista__texto">
                <strong>{{ dia(d.dia) }}</strong>
                <span class="apoio">{{ d.total - d.livres }} de {{ d.total }} {{ d.total === 1 ? 'slot ocupado' : 'slots ocupados' }}</span>
              </div>
              <ProgressBar class="lista__barra" :value="Math.round(((d.total - d.livres) / d.total) * 100)" :show-value="false" :aria-label="`${d.livres} slots livres`" />
            </li>
          </ul>
          <RouterLink :to="para('cronograma')" class="ver-mais">Abrir o cronograma</RouterLink>
        </section>

        </div>
      </div>

      <Menu ref="menuContato" :model="opcoesDeContato" popup />
      <Menu ref="menuEtapa" :model="opcoesDeEtapa" popup />
      <Menu ref="menuIdeia" :model="opcoesDeIdeia" popup />

      <Dialog v-model:visible="editandoMeta" modal :draggable="false" :header="`Meta da edição ${ano}`" :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }">
        <form id="form-meta" class="form-meta" @submit.prevent="salvaMeta">
          <label for="meta-palestrantes">Pessoas no palco</label>
          <InputNumber v-model="metaDigitada" input-id="meta-palestrantes" :min="1" :max="500" :invalid="Boolean(erroDaMeta)" />
          <small v-if="erroDaMeta" class="campo__erro">{{ erroDaMeta }}</small>
          <small v-else class="apoio">Quantos palestrantes confirmados a edição precisa. Vazio remove a meta.</small>
        </form>
        <template #footer>
          <Button label="Cancelar" severity="secondary" text @click="editandoMeta = false" />
          <Button label="Salvar" type="submit" form="form-meta" :loading="salvandoMeta" />
        </template>
      </Dialog>
    </template>
  </Pagina>
</template>

<style scoped>
.numeros {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: var(--space-4);
}

.numero {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
}

.numero__rotulo {
  font-weight: 400;
  line-height: inherit;
}

.numero__valor {
  font-family: var(--font-display);
  font-size: var(--text-3xl);
  font-weight: var(--fw-bold);
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
  letter-spacing: -0.02em;
  color: var(--text-strong);
}

.numero__valor small {
  font-family: var(--font-body);
  font-size: var(--text-sm);
  font-weight: 400;
  letter-spacing: 0;
  color: var(--text-muted);
}

.numero__acao {
  align-self: flex-start;
  margin-top: 0.25rem;
}

.numero :deep(.p-progressbar) {
  height: 0.4rem;
}

.apoio {
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.atrasado {
  font-weight: var(--fw-semibold);
  color: var(--brick-600);
}

.pilha {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.colunas {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(26rem, 100%), 1fr));
  gap: var(--space-4);
  align-items: start;
}

.lista,
.funil {
  display: flex;
  flex-direction: column;
  padding: 0;
  margin: var(--space-3) 0 0;
  list-style: none;
}

.lista__item {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  align-items: center;
  padding: var(--space-3) 0;
  border-top: 1px solid var(--border-default);
}

.lista__texto {
  display: flex;
  flex: 1 1 12rem;
  flex-direction: column;
  min-width: 0;
}

.lista__link {
  font-weight: var(--fw-semibold);
  color: inherit;
}

.lista__acoes {
  display: flex;
  gap: var(--space-1);
  align-items: center;
}

.lista__barra {
  flex: 0 0 8rem;
  height: 0.4rem;
}

.funil__linha {
  display: grid;
  grid-template-columns: 9rem 1fr 2rem;
  gap: var(--space-3);
  align-items: center;
  padding: 0.25rem 0;
  font-size: var(--text-sm);
}

.funil__barra {
  height: 0.5rem;
  background: var(--sand-200);
  border-radius: var(--radius-pill);
}

.funil__barra span {
  display: block;
  height: 100%;
  background: var(--amber-600);
  border-radius: inherit;
}

.funil__barra--saida span {
  background: var(--espresso-400);
}

.funil__total {
  text-align: right;
}

.pendencias,
.ver-mais {
  display: block;
  margin: var(--space-3) 0 0;
  font-size: var(--text-sm);
}

.vazio {
  display: flex;
  gap: var(--space-2);
  align-items: center;
  margin: var(--space-3) 0 0;
  font-size: var(--text-sm);
  color: var(--text-muted);
}

.form-meta {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.campo__erro {
  color: var(--brick-600);
}

@media (max-width: 47.99rem) {
  .funil__linha {
    grid-template-columns: 7rem 1fr 2rem;
  }
}
</style>
