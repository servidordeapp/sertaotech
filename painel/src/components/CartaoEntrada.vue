<script setup>
import { computed, onMounted, ref } from 'vue';
import Marca from './Marca.vue';
import { tenantPorHost } from '../api.js';

defineProps({
  titulo: { type: String, required: true },
  apoio: { type: String, default: null },
});

// Telas públicas (recuperar senha, aceitar convite) com a marca do tenant do endereço.
// Endereço fora de `dominios` (404): sem tenant, só a marca padrão; no host da plataforma também.
const tenant = ref(null);

onMounted(async () => {
  tenant.value = await tenantPorHost().catch(() => null);
});

const cores = computed(() => {
  const m = tenant.value?.marca;

  return m?.cor_primaria ? { '--p-primary-color': m.cor_primaria, '--p-button-primary-background': m.cor_primaria, '--p-button-primary-border-color': m.cor_primaria } : {};
});
</script>

<template>
  <div class="entrada" :style="cores">
    <Marca legenda="Painel interno" :nome="tenant?.nome" :logo="tenant?.marca?.logo_url" class="entrada__marca" />

    <section class="login">
      <div>
        <h1 class="login__titulo">{{ titulo }}</h1>
        <p v-if="apoio" class="login__apoio">{{ apoio }}</p>
      </div>
      <slot />
    </section>
  </div>
</template>

<style scoped>
.entrada {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
  box-sizing: border-box;
  width: 100%;
  max-width: 26.25rem;
  margin: 0 auto;
  padding: var(--space-12) var(--space-4);
}

.entrada__marca {
  align-self: center;
}

.login {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
  padding: var(--space-6);
  background: var(--surface-card);
  border: 2px solid var(--border-ink);
  border-radius: 1.25rem;
  box-shadow: var(--shadow-badge);
}

.login__titulo {
  font-size: var(--text-2xl);
  font-weight: var(--fw-semibold);
}

.login__apoio {
  margin: var(--space-1) 0 0;
  font-size: 0.8125rem;
  color: var(--text-muted);
}
</style>
