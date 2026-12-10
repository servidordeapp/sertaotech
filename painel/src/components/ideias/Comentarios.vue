<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { api } from '../../api.js';
import { dataHora } from '../../formato.js';

const props = defineProps({
  ideiaId: { type: Number, required: true },
  admin: { type: Boolean, default: false },
});

const toast = useToast();
const comentarios = ref(null);
const erro = ref('');
const novo = ref('');
const enviando = ref(false);
const editando = ref(null);
const texto = ref('');

const base = `/api/painel/ideias/${props.ideiaId}/comentarios`;

async function carrega() {
  try {
    comentarios.value = (await api(base)).data;
  } catch (e) {
    erro.value = e.message;
  }
}

async function tenta(acao, falha) {
  enviando.value = true;

  try {
    await acao();
    await carrega();
  } catch (e) {
    toast.add({ severity: 'error', summary: falha, detail: e.erros?.corpo?.[0] ?? e.message, life: 5000 });
  } finally {
    enviando.value = false;
  }
}

async function publica() {
  if (!novo.value.trim()) return;

  await tenta(() => api(base, { metodo: 'POST', corpo: { corpo: novo.value.trim() } }), 'Não deu para comentar');
  if (!erro.value) novo.value = '';
}

function edita(c) {
  editando.value = c.id;
  texto.value = c.corpo;
}

async function salva(c) {
  await tenta(() => api(`/api/painel/ideias/comentarios/${c.id}`, { metodo: 'PATCH', corpo: { corpo: texto.value.trim() } }), 'Não deu para salvar');
  editando.value = null;
}

const apaga = (c) => tenta(() => api(`/api/painel/ideias/comentarios/${c.id}`, { metodo: 'DELETE' }), 'Não deu para apagar');

const iniciais = (nome) => (nome ?? '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase();

onMounted(carrega);
</script>

<template>
  <section class="comentarios" aria-label="Comentários">
    <h3 class="comentarios__titulo">Comentários <span v-if="comentarios" class="comentarios__conta">{{ comentarios.length }}</span></h3>

    <p v-if="erro" class="campo__erro">{{ erro }}</p>
    <p v-else-if="comentarios && !comentarios.length" class="comentarios__vazio">Ninguém comentou ainda.</p>

    <ul v-if="comentarios?.length" class="comentarios__lista">
      <li v-for="c in comentarios" :key="c.id" class="comentario">
        <img v-if="c.foto_url" :src="c.foto_url" alt="" class="comentario__foto">
        <span v-else class="comentario__foto" aria-hidden="true">{{ iniciais(c.autor) }}</span>
        <div class="comentario__miolo">
          <div class="comentario__topo">
            <strong>{{ c.autor ?? 'Ex-membro do time' }}</strong>
            <span class="comentario__data">{{ dataHora(c.criado_em) }}<template v-if="c.editado"> · editado</template></span>
          </div>

          <template v-if="editando === c.id">
            <Textarea v-model="texto" rows="2" auto-resize maxlength="2000" :aria-label="`Editar comentário de ${c.autor}`" />
            <div class="comentario__acoes">
              <Button label="Salvar" size="small" :loading="enviando" :disabled="!texto.trim()" @click="salva(c)" />
              <Button label="Cancelar" size="small" severity="secondary" text @click="editando = null" />
            </div>
          </template>
          <template v-else>
            <p class="comentario__corpo">{{ c.corpo }}</p>
            <div v-if="c.meu || admin" class="comentario__acoes">
              <Button v-if="c.meu" label="Editar" size="small" severity="secondary" text @click="edita(c)" />
              <Button label="Apagar" size="small" severity="danger" text :disabled="enviando" @click="apaga(c)" />
            </div>
          </template>
        </div>
      </li>
    </ul>

    <div class="comentarios__novo">
      <Textarea v-model="novo" rows="2" auto-resize maxlength="2000" placeholder="Escreva um comentário" aria-label="Novo comentário" />
      <Button label="Comentar" icon="pi pi-send" size="small" :loading="enviando" :disabled="!novo.trim()" @click="publica" />
    </div>
  </section>
</template>

<style scoped>
.comentarios {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding-top: var(--space-4);
  border-top: 1.5px solid var(--border-default);
}

.comentarios__titulo {
  margin: 0;
  font-family: var(--font-display);
  font-size: var(--text-md, 1rem);
}

.comentarios__conta,
.comentarios__vazio,
.comentario__data {
  font-size: var(--text-xs);
  color: var(--text-muted);
}

.comentarios__vazio {
  margin: 0;
}

.comentarios__lista {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  padding: 0;
  margin: 0;
  list-style: none;
}

.comentario {
  display: flex;
  gap: var(--space-3);
}

.comentario__foto {
  display: grid;
  flex: none;
  place-items: center;
  width: 2rem;
  height: 2rem;
  font-size: var(--text-xs);
  font-weight: var(--fw-semibold);
  color: var(--sand-50);
  background: var(--espresso-800);
  object-fit: cover;
  border-radius: 50%;
}

.comentario__miolo {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 0.25rem;
  min-width: 0;
}

.comentario__topo {
  display: flex;
  flex-wrap: wrap;
  gap: 0.125rem 0.5rem;
  align-items: baseline;
  font-size: var(--text-sm);
}

.comentario__corpo {
  margin: 0;
  font-size: var(--text-sm);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.comentario__acoes {
  display: flex;
  gap: var(--space-2);
}

.comentarios__novo {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  align-items: flex-end;
}

.comentarios__novo :deep(textarea) {
  width: 100%;
}
</style>
