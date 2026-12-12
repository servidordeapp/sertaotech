import { afterEach, expect, test, vi } from 'vitest';
import { ErroApi, tenantPorHost } from '../api.js';

afterEach(() => vi.unstubAllGlobals());

test('descobre o tenant pelo host, sem X-Tenant e sem credenciais', async () => {
  const marca = { logo_url: 'x', cor_primaria: '#A8511A', cor_secundaria: '#3C210B', cor_fundo: '#FBF6EA' };
  const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ slug: 'sertaotech', nome: 'Sertão Tech', marca }) });
  vi.stubGlobal('fetch', fetch);

  const tenant = await tenantPorHost('painel.exemplo.com');

  const [url, opcoes] = fetch.mock.calls[0];
  expect(url).toContain('/api/tenant-por-host?host=painel.exemplo.com');
  expect(opcoes.headers['X-Tenant']).toBeUndefined();
  expect(tenant.slug).toBe('sertaotech');
});

test('host desconhecido (404) vira ErroApi 404', async () => {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 404, json: async () => ({ message: 'Não encontrado.' }) }));

  await expect(tenantPorHost('x.invalid')).rejects.toMatchObject({ status: 404 });
  await expect(tenantPorHost('x.invalid')).rejects.toBeInstanceOf(ErroApi);
});
