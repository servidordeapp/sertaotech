import { reactive } from 'vue';
import { api } from './api.js';

/**
 * Quem está logado. Só isso é estado global — o resto vive na tela que usa, e
 * por isso não há Pinia aqui.
 */
export const auth = reactive({
  usuario: null,
  // { slug, nome, marca } do tenant da sessão, vindo do /me.
  tenant: null,
  // Null = ainda não perguntamos à api; serve para o router esperar antes de
  // mandar alguém para o login só porque a página acabou de abrir.
  carregado: false,
});

/**
 * Tem a permissão? Aceita uma chave ou uma lista (basta uma). Admin passa por
 * tudo. É só para esconder o que não serve: quem tranca é a api, que responde 403.
 */
export function pode(permissao) {
  const usuario = auth.usuario;

  if (!usuario || !permissao) return Boolean(usuario);
  if (usuario.admin) return true;

  return [permissao].flat().some((chave) => usuario.permissoes.includes(chave));
}

/** Superadmin no host da plataforma: sem tenant, só enxerga a gestão de produtores. */
export function ehDaPlataforma() {
  return Boolean(auth.usuario?.superadmin && !auth.tenant);
}

/** Todo mundo logado tem um dashboard (cada perfil o seu, por enquanto só o esqueleto). */
export function telaInicial() {
  // A conta da plataforma não tem tenant, então não tem dashboard: começa nos produtores.
  return { name: ehDaPlataforma() ? 'plataforma-tenants' : 'dashboard' };
}

/** O /me e o login devolvem o usuário com `tenant` e `marca` ao lado. */
function guarda(resposta) {
  const { tenant, marca, ...usuario } = resposta;

  auth.usuario = usuario;
  auth.tenant = tenant ? { ...tenant, marca } : null;
}

export async function carregaSessao() {
  try {
    guarda(await api('/api/painel/me'));
  } catch {
    // 401 (nunca logou, sessão expirou) e api fora do ar caem no mesmo lugar:
    // sem usuário. Deixar o erro subir aqui travaria o router numa tela vazia,
    // e o erro de verdade reaparece na tentativa de login.
    auth.usuario = null;
    auth.tenant = null;
  } finally {
    auth.carregado = true;
  }
}

export async function entra(email, password) {
  guarda(await api('/api/painel/login', { metodo: 'POST', corpo: { email, password } }));
  auth.carregado = true;
}

export async function sai() {
  await api('/api/painel/logout', { metodo: 'POST' });
  auth.usuario = null;
  auth.tenant = null;
}
