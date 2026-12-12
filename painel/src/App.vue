<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Drawer from 'primevue/drawer';
import Menu from 'primevue/menu';
import Tag from 'primevue/tag';
import Toast from 'primevue/toast';
import Estado from './components/Estado.vue';
import Marca from './components/Marca.vue';
import Pagina from './components/Pagina.vue';
import SeletorEdicao from './components/SeletorEdicao.vue';
import { auth, ehDaPlataforma, pode, sai } from './auth.js';
import { carregaEdicoes } from './edicao.js';

const route = useRoute();
const router = useRouter();

const GRUPOS = [
  {
    rotulo: 'Início',
    itens: [{ nome: 'dashboard', rotulo: 'Dashboard', icone: 'pi-home' }],
  },
  {
    rotulo: 'Pessoas',
    itens: [
      { nome: 'pessoas', rotulo: 'Pessoas', icone: 'pi-address-book' },
      { nome: 'inscricoes', rotulo: 'Lista de espera', icone: 'pi-users' },
      { nome: 'palestrantes', rotulo: 'Palestrantes', icone: 'pi-microphone' },
      { nome: 'participantes', rotulo: 'Participantes', icone: 'pi-id-card' },
      { nome: 'certificados', rotulo: 'Certificados', icone: 'pi-verified' },
      { nome: 'emails', rotulo: 'E-mails', icone: 'pi-envelope' },
      { nome: 'lgpd', rotulo: 'LGPD', icone: 'pi-shield' },
    ],
  },
  {
    rotulo: 'Evento',
    itens: [
      { nome: 'cronograma', rotulo: 'Cronograma', icone: 'pi-calendar' },
      { nome: 'ideias', rotulo: 'Ideias', icone: 'pi-lightbulb' },
      { nome: 'metricas', rotulo: 'Métricas da lista', icone: 'pi-chart-bar' },
      { nome: 'apresentacoes', rotulo: 'Apresentações', icone: 'pi-desktop' },
      { nome: 'feedback', rotulo: 'Feedback', icone: 'pi-comments' },
    ],
  },
  {
    rotulo: 'Finanças',
    itens: [{ nome: 'orcamento', rotulo: 'Orçamento', icone: 'pi-wallet' }],
  },
  {
    rotulo: 'Plataforma',
    itens: [{ nome: 'plataforma-tenants', rotulo: 'Produtores', icone: 'pi-building' }],
  },
  {
    rotulo: 'Acesso',
    itens: [
      { nome: 'usuarios', rotulo: 'Usuários', icone: 'pi-user-edit' },
      { nome: 'perfis', rotulo: 'Perfis', icone: 'pi-lock' },
    ],
  },
];

// No celular cabem quatro abas: das telas que o usuário vê, as primeiras desta ordem. O resto vai para "Mais".
const PRIORIDADE_DAS_ABAS = ['dashboard', 'inscricoes', 'orcamento', 'palestrantes', 'apresentacoes', 'metricas'];

function podeVer(meta) {
  // Sem tenant só há a gestão de produtores; com tenant, essa tela não existe.
  if (meta.superadmin || ehDaPlataforma()) return Boolean(meta.superadmin && ehDaPlataforma());

  return meta.admin ? Boolean(auth.usuario?.admin) : pode(meta.permissao);
}

// O que o usuário não vê some do menu, em vez de ficar apagado.
const grupos = computed(() => GRUPOS
  .map((grupo) => ({ ...grupo, itens: grupo.itens.filter((item) => podeVer(router.resolve({ name: item.nome }).meta)) }))
  .filter((grupo) => grupo.itens.length));

const abas = computed(() => {
  const visiveis = grupos.value.flatMap((grupo) => grupo.itens.map((item) => item.nome));

  return PRIORIDADE_DAS_ABAS.filter((nome) => visiveis.includes(nome)).slice(0, 4);
});
const temMais = computed(() => grupos.value.some((grupo) => grupo.itens.some((item) => !abas.value.includes(item.nome))));

const proibido = computed(() => !podeVer(route.meta));

// Trocar de tela não pode perder a edição em foco.
function destino(nome) {
  return { name: nome, query: route.query.edicao ? { edicao: route.query.edicao } : {} };
}

const iniciais = computed(() => (auth.usuario?.nome ?? '')
  .split(' ')
  .map((parte) => parte[0])
  .slice(0, 2)
  .join(''));

const menu = ref();
const maisAberto = ref(false);

// A barra lateral recolhe para só ícones; a escolha fica no navegador.
const CHAVE_RECOLHIDA = 'painel:lateral-recolhida';
function lerRecolhida() {
  try { return localStorage.getItem(CHAVE_RECOLHIDA) === '1'; } catch { return false; }
}
const recolhida = ref(lerRecolhida());
watch(recolhida, (valor) => {
  try { localStorage.setItem(CHAVE_RECOLHIDA, valor ? '1' : '0'); } catch { /* sem armazenamento: vale só nesta visita */ }
});

watch(() => auth.usuario, (usuario) => {
  if (usuario && auth.tenant) carregaEdicoes();
}, { immediate: true });

async function sair() {
  await sai();
  router.push({ name: 'login' });
}

const opcoesDaConta = [
  { label: 'Perfil', icon: 'pi pi-user', command: () => router.push({ name: 'perfil' }) },
  { label: 'Sair', icon: 'pi pi-sign-out', command: sair },
];
</script>

<template>
  <div v-if="auth.usuario" class="casca" :class="{ 'casca--recolhida': recolhida }">
    <!-- Um <nav> só: no desktop é a barra lateral; no celular o CSS leva para o rodapé, como abas. -->
    <aside class="lateral">
      <Marca claro legenda="Painel" class="lateral__marca" />

      <nav class="navegacao" aria-label="Navegação principal">
        <div v-for="grupo in grupos" :key="grupo.rotulo" class="navegacao__grupo">
          <span class="eyebrow navegacao__rotulo">{{ grupo.rotulo }}</span>
          <RouterLink
            v-for="item in grupo.itens"
            :key="item.nome"
            :to="destino(item.nome)"
            class="navegacao__item"
            :class="{ 'navegacao__item--secundario': !abas.includes(item.nome) }"
            :style="{ '--ordem': abas.indexOf(item.nome) }"
            :title="recolhida ? item.rotulo : undefined"
          >
            <i class="pi" :class="item.icone" />
            <span class="navegacao__texto">{{ item.rotulo }}</span>
          </RouterLink>
        </div>

        <button v-if="temMais" type="button" class="navegacao__item navegacao__mais" @click="maisAberto = true">
          <i class="pi pi-th-large" />
          Mais
        </button>
      </nav>
    </aside>

    <div class="coluna">
      <header class="barra">
        <div class="barra__miolo">
          <button
            type="button"
            class="barra__alterna"
            :aria-label="recolhida ? 'Expandir menu' : 'Recolher menu'"
            :aria-expanded="!recolhida"
            @click="recolhida = !recolhida"
          >
            <i class="pi pi-bars" />
          </button>

          <Marca claro legenda="Painel" class="barra__marca" />

          <SeletorEdicao v-if="auth.tenant" />

          <Tag v-if="auth.usuario.perfil" :value="auth.usuario.perfil" class="barra__papel" />

          <button
            type="button"
            class="conta"
            aria-label="Conta"
            aria-haspopup="true"
            aria-controls="menu-da-conta"
            @click="menu.toggle($event)"
          >
            <img v-if="auth.usuario.foto_url" :src="auth.usuario.foto_url" alt="" class="conta__iniciais conta__foto">
            <span v-else class="conta__iniciais">{{ iniciais }}</span>
            <span class="conta__nome">{{ auth.usuario.nome }}</span>
            <i class="pi pi-angle-down conta__seta" />
          </button>

          <Menu id="menu-da-conta" ref="menu" :model="opcoesDaConta" popup>
            <template #start>
              <div class="conta__detalhe">
                <strong>{{ auth.usuario.nome }}</strong>
                <span>{{ auth.usuario.email }}</span>
              </div>
            </template>
          </Menu>
        </div>
      </header>

      <main class="conteudo conteudo--logado">
        <Pagina v-if="proibido" titulo="Sem permissão">
          <Estado tipo="proibido" />
        </Pagina>
        <RouterView v-else />
      </main>
    </div>

    <Drawer v-model:visible="maisAberto" position="bottom" header="Todas as telas" style="height: auto">
      <div v-for="grupo in grupos" :key="grupo.rotulo" class="mais__grupo">
        <div class="eyebrow">{{ grupo.rotulo }}</div>
        <RouterLink
          v-for="item in grupo.itens"
          :key="item.nome"
          :to="destino(item.nome)"
          class="mais__item"
          @click="maisAberto = false"
        >
          <i class="pi" :class="item.icone" />
          {{ item.rotulo }}
        </RouterLink>
      </div>
    </Drawer>
  </div>

  <main v-else class="conteudo">
    <RouterView />
  </main>

  <Toast />
</template>

<style scoped>
.casca {
  --largura-lateral: 15rem;

  display: flex;
  min-height: 100vh;
}

.casca--recolhida {
  --largura-lateral: 4.5rem;
}

.coluna {
  flex: 1 1 0;
  min-width: 0;
}

/* ---- Barra lateral (desktop) ---- */
.lateral {
  position: sticky;
  top: 0;
  z-index: 20;
  display: flex;
  flex: 0 0 var(--largura-lateral);
  flex-direction: column;
  gap: var(--space-4);
  width: var(--largura-lateral);
  height: 100vh;
  padding: var(--space-4) 0.75rem;
  overflow-x: hidden;
  overflow-y: auto;
  background: var(--surface-ink);
  transition: width 0.18s ease, flex-basis 0.18s ease;
}

.lateral__marca {
  padding: 0 0.5rem;
  min-height: 2.5rem;
}

.casca--recolhida .lateral__marca :deep(.marca__texto) {
  display: none;
}

.navegacao {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.navegacao__grupo {
  display: flex;
  flex-direction: column;
  gap: 0.125rem;
}

.navegacao__rotulo {
  padding: 0 0.75rem;
  margin-bottom: 0.25rem;
  font-size: 0.625rem;
  color: var(--sand-300, rgba(255, 255, 255, 0.55));
  white-space: nowrap;
}

.casca--recolhida .navegacao__rotulo {
  visibility: hidden;
  height: 0;
  margin: 0;
}

.navegacao__item {
  display: flex;
  gap: 0.75rem;
  align-items: center;
  min-height: 2.5rem;
  padding: 0 0.75rem;
  font-family: var(--font-display);
  font-size: 0.90625rem;
  font-weight: var(--fw-medium);
  color: var(--sand-50);
  text-decoration: none;
  white-space: nowrap;
  border-radius: var(--radius-sm, 0.5rem);
}

.navegacao__item .pi {
  flex: none;
  width: 1.25rem;
  font-size: 1.0625rem;
  text-align: center;
}

.navegacao__item:hover {
  background: rgba(255, 255, 255, 0.08);
}

.navegacao__item.router-link-active {
  font-weight: var(--fw-bold);
  color: var(--amber-300);
  background: rgba(255, 255, 255, 0.1);
  box-shadow: inset 3px 0 0 var(--amber-300);
}

.casca--recolhida .navegacao__texto {
  display: none;
}

.navegacao__mais {
  display: none;
}

/* ---- Barra do topo ---- */
.barra {
  position: sticky;
  top: 0;
  z-index: 15;
  background: var(--surface-ink);
}

.barra__miolo {
  box-sizing: border-box;
  display: flex;
  gap: var(--space-4);
  align-items: center;
  height: 4rem;
  padding: 0 1.75rem;
}

.barra__alterna {
  display: inline-grid;
  place-items: center;
  width: 2.25rem;
  height: 2.25rem;
  color: var(--sand-50);
  cursor: pointer;
  background: transparent;
  border: 0;
  border-radius: 0.5rem;
}

.barra__alterna:hover {
  background: rgba(255, 255, 255, 0.1);
}

/* A marca da barra só aparece no celular; no desktop ela mora na lateral. */
.barra__marca {
  display: none;
}

.barra__papel {
  margin-left: auto;
  font-family: var(--font-mono);
  font-size: var(--text-2xs);
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--espresso-900);
  background: var(--sand-50);
}

.conta {
  display: inline-flex;
  gap: 0.625rem;
  align-items: center;
  padding: 0;
  font-family: var(--font-body);
  font-size: 0.875rem;
  font-weight: var(--fw-semibold);
  color: var(--sand-50);
  cursor: pointer;
  background: transparent;
  border: 0;
}

.conta__iniciais {
  display: grid;
  place-items: center;
  width: 2.125rem;
  height: 2.125rem;
  font-family: var(--font-display);
  font-weight: var(--fw-bold);
  color: var(--espresso-900);
  background: var(--amber-300);
  border-radius: 50%;
}

.conta__foto {
  object-fit: cover;
}

.conta__seta {
  font-size: var(--text-xs);
}

.conta__detalhe {
  display: flex;
  flex-direction: column;
  gap: 0.125rem;
  padding: var(--space-2) 0.75rem;
  font-size: 0.8125rem;
  color: var(--text-muted);
}

.conta__detalhe strong {
  font-size: var(--text-sm);
  color: var(--text-strong);
}

.mais__grupo + .mais__grupo {
  margin-top: var(--space-4);
}

.mais__item {
  display: flex;
  gap: 0.625rem;
  align-items: center;
  min-height: 2.75rem;
  color: var(--text-body);
  text-decoration: none;
}

.mais__item.router-link-active {
  font-weight: var(--fw-bold);
  color: var(--brand-primary);
}

/* ---- Celular: sem lateral; o <nav> vira barra de abas no rodapé ---- */
@media (max-width: 47.99rem) {
  .casca {
    display: block;
  }

  .lateral {
    display: contents;
  }

  .lateral__marca,
  .barra__alterna {
    display: none;
  }

  .barra__marca {
    display: inline-flex;
  }

  .barra__papel,
  .barra__marca :deep(.marca__legenda) {
    display: none;
  }

  .barra__miolo {
    gap: var(--space-2);
    height: 3.5rem;
    padding: 0 0.875rem;
  }

  .conta {
    margin-left: auto;
  }

  .conta__nome,
  .conta__seta {
    display: none;
  }

  .navegacao {
    position: fixed;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 20;
    flex-direction: row;
    gap: 0;
    padding: 0.375rem 0.25rem 0.625rem;
    background: var(--surface-card);
    border-top: 1px solid var(--border-subtle);
    box-shadow: 0 -4px 16px rgba(60, 33, 11, 0.06);
  }

  /* Os grupos deixam de existir: os itens viram colunas iguais do <nav> inteiro. */
  .navegacao__grupo {
    display: contents;
  }

  .navegacao__rotulo,
  .navegacao__item--secundario {
    display: none;
  }

  .navegacao__item.navegacao__mais {
    display: inline-flex;
    order: 9;
    cursor: pointer;
    background: transparent;
    border: 0;
  }

  .navegacao__item {
    flex: 1 1 0;
    order: var(--ordem);
    flex-direction: column;
    gap: 0.1875rem;
    justify-content: center;
    min-height: 3rem;
    padding: 0.25rem 0;
    font-family: var(--font-body);
    font-size: 0.71875rem;
    color: var(--espresso-700);
    text-align: center;
  }

  .navegacao__item:hover {
    background: transparent;
  }

  .navegacao__item .pi {
    width: auto;
    font-size: 1.1875rem;
  }

  .navegacao__item.router-link-active {
    color: var(--brand-primary);
    background: transparent;
    box-shadow: none;
  }

  /* Recolhida só vale no desktop: no celular o texto das abas continua. */
  .casca--recolhida .navegacao__texto {
    display: inline;
  }

  /* Sobra para a barra de abas não cobrir o fim da página. */
  .conteudo--logado {
    padding-bottom: 5rem;
  }
}
</style>
