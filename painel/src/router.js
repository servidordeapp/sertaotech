import { createRouter, createWebHistory } from 'vue-router';
import { auth, carregaSessao, telaInicial } from './auth.js';
import Login from './views/Login.vue';
import Apresentacoes from './views/Apresentacoes.vue';
import Dashboard from './views/Dashboard.vue';
import Cronograma from './views/Cronograma.vue';
import Certificados from './views/Certificados.vue';
import Ideia from './views/Ideia.vue';
import Ideias from './views/Ideias.vue';
import Inscricoes from './views/Inscricoes.vue';
import Emails from './views/Emails.vue';
import Feedbacks from './views/Feedbacks.vue';
import Lgpd from './views/Lgpd.vue';
import Metricas from './views/Metricas.vue';
import Orcamento from './views/Orcamento.vue';
import Palestrantes from './views/Palestrantes.vue';
import Perfil from './views/Perfil.vue';
import Perfis from './views/Perfis.vue';
import Participantes from './views/Participantes.vue';
import Pessoa from './views/Pessoa.vue';
import Pessoas from './views/Pessoas.vue';
import Usuarios from './views/Usuarios.vue';
import EsqueciSenha from './views/EsqueciSenha.vue';
import RedefinirSenha from './views/RedefinirSenha.vue';
import AceitarConvite from './views/AceitarConvite.vue';
import Tenants from './views/plataforma/Tenants.vue';

/**
 * `permissao` (uma chave ou uma lista, basta uma) é o que libera a tela, e `admin`
 * a reserva ao perfil admin (`superadmin`, à conta da plataforma); sem nenhum dos dois, todo mundo logado. O App.vue usa
 * isto para montar o menu e para mostrar o 403 no lugar da tela, sem montá-la. Não
 * é a tranca: a api responde 403 de qualquer jeito. `porEdicao` liga o seletor, e
 * `edicaoEncerrada` abre na última edição que já aconteceu, não na atual.
 */
export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: Login, meta: { publica: true } },
    { path: '/esqueci-senha', name: 'esqueci-senha', component: EsqueciSenha, meta: { publica: true } },
    { path: '/redefinir-senha', name: 'redefinir-senha', component: RedefinirSenha, meta: { publica: true } },
    { path: '/convite/:token', name: 'convite', component: AceitarConvite, meta: { publica: true } },
    // `superadmin`: só a conta da plataforma, no host dela (sem tenant).
    { path: '/plataforma/tenants', name: 'plataforma-tenants', component: Tenants, meta: { superadmin: true } },
    { path: '/perfil', name: 'perfil', component: Perfil },
    { path: '/dashboard', name: 'dashboard', component: Dashboard, meta: { porEdicao: true } },
    { path: '/perfis', name: 'perfis', component: Perfis, meta: { admin: true } },
    { path: '/usuarios', name: 'usuarios', component: Usuarios, meta: { admin: true } },
    { path: '/pessoas', name: 'pessoas', component: Pessoas, meta: { permissao: 'pessoas.ver' } },
    { path: '/pessoas/:id(\\d+)', name: 'pessoa', component: Pessoa, meta: { permissao: 'pessoas.ver' } },
    { path: '/inscricoes', name: 'inscricoes', component: Inscricoes, meta: { permissao: 'inscricoes.ver' } },
    {
      path: '/participantes',
      name: 'participantes',
      component: Participantes,
      meta: { permissao: 'participantes.ver', porEdicao: true, edicaoEncerrada: true },
    },
    {
      path: '/certificados',
      name: 'certificados',
      component: Certificados,
      meta: { permissao: 'certificados.ver', porEdicao: true, edicaoEncerrada: true },
    },
    {
      path: '/palestrantes',
      name: 'palestrantes',
      component: Palestrantes,
      meta: { permissao: 'palestrantes.ver', porEdicao: true },
    },
    {
      path: '/cronograma',
      name: 'cronograma',
      component: Cronograma,
      meta: { permissao: 'cronograma.ver', porEdicao: true },
    },
    { path: '/ideias', name: 'ideias', component: Ideias, meta: { permissao: 'ideias.ver', porEdicao: true } },
    // A nova ideia nasce na edição em foco; a que já existe traz a edição dela.
    { path: '/ideias/nova', name: 'ideia-nova', component: Ideia, meta: { permissao: 'ideias.gerir', porEdicao: true } },
    { path: '/ideias/:id(\\d+)', name: 'ideia', component: Ideia, meta: { permissao: 'ideias.ver' } },
    { path: '/metricas', name: 'metricas', component: Metricas, meta: { permissao: 'metricas.ver' } },
    {
      path: '/feedback',
      name: 'feedback',
      component: Feedbacks,
      meta: { permissao: 'feedbacks.ver', porEdicao: true, edicaoEncerrada: true },
    },
    { path: '/emails', name: 'emails', component: Emails, meta: { permissao: 'emails.ver' } },
    { path: '/lgpd', name: 'lgpd', component: Lgpd, meta: { permissao: 'lgpd.ver' } },
    { path: '/apresentacoes', name: 'apresentacoes', component: Apresentacoes, meta: { admin: true, porEdicao: true } },
    {
      path: '/orcamento',
      name: 'orcamento',
      component: Orcamento,
      meta: { permissao: ['receitas.ver', 'orcamento.ver', 'despesas.ver'], porEdicao: true },
    },
    // Sem `redirect`: ele rodaria antes do guarda saber quem está logado, e a tela
    // inicial depende do perfil. O guarda abaixo desvia daqui, a Login nunca monta.
    { path: '/:qualquer(.*)*', name: 'inicio', component: Login },
  ],
});

router.beforeEach(async (destino) => {
  // Primeira navegação da aba: pergunta à api se já existe sessão, senão um
  // F5 em /inscricoes jogaria no login mesmo com o cookie válido.
  if (!auth.carregado) await carregaSessao();

  if (!destino.meta.publica && !auth.usuario) {
    return { name: 'login', query: { destino: destino.fullPath } };
  }

  if (destino.name === 'inicio' || (destino.name === 'login' && auth.usuario)) {
    return telaInicial();
  }

  return true;
});
