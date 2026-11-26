<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Button from 'primevue/button';

const props = defineProps({
  // Foto já salva (url do bucket); null se ainda não tem.
  url: { type: String, default: null },
  nome: { type: String, default: '' },
});

const arquivo = defineModel({ type: Object, default: null });
const removida = defineModel('removida', { type: Boolean, default: false });

const erro = ref('');
const CINCO_MEGA = 5 * 1024 * 1024;
const TIPOS = ['image/jpeg', 'image/png', 'image/webp'];

// Pré-visualização local: a foto só sobe quando o formulário é salvo.
const previa = ref(null);

watch(arquivo, (novo) => {
  if (previa.value) URL.revokeObjectURL(previa.value);
  previa.value = novo ? URL.createObjectURL(novo) : null;
});

onBeforeUnmount(() => previa.value && URL.revokeObjectURL(previa.value));

const imagem = computed(() => previa.value ?? (removida.value ? null : props.url));

// Barra aqui o que a api recusaria: subir 20 MB para ouvir um não custa caro no celular.
function escolhe(evento) {
  const escolhido = evento.target.files[0] ?? null;
  erro.value = '';

  if (escolhido && (!TIPOS.includes(escolhido.type) || escolhido.size > CINCO_MEGA)) {
    erro.value = 'Só JPG, PNG ou WebP de até 5 MB.';
    evento.target.value = '';
    arquivo.value = null;
    return;
  }

  arquivo.value = escolhido;
  removida.value = false;
}

function remove() {
  arquivo.value = null;
  removida.value = true;
}
</script>

<template>
  <div class="campo">
    <span class="campo__rotulo">Foto</span>

    <div class="foto">
      <img v-if="imagem" :src="imagem" :alt="`Foto de ${nome || 'palestrante'}`" class="foto__imagem">
      <span v-else class="foto__imagem foto__imagem--vazia"><i class="pi pi-user" /></span>

      <div class="foto__acoes">
        <label class="foto__escolher">
          <span class="p-button p-button-secondary p-button-outlined p-button-sm">
            <i class="pi pi-upload" /> {{ imagem ? 'Trocar foto' : 'Escolher foto' }}
          </span>
          <input type="file" accept="image/jpeg,image/png,image/webp" class="foto__entrada" @change="escolhe">
        </label>
        <Button v-if="imagem" label="Remover" severity="danger" text size="small" @click="remove" />
        <span class="mono foto__limite">JPG, PNG ou WebP · até 5 MB</span>
      </div>
    </div>

    <span v-if="erro" class="campo__erro">{{ erro }}</span>
  </div>
</template>

<style scoped>
.foto {
  display: flex;
  gap: var(--space-4);
  align-items: center;
}

.foto__imagem {
  width: 5rem;
  height: 5rem;
  object-fit: cover;
  border-radius: 50%;
}

.foto__imagem--vazia {
  display: grid;
  place-items: center;
  font-size: var(--text-xl);
  color: var(--text-muted);
  background: var(--sand-200);
}

.foto__acoes {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  align-items: center;
}

.foto__escolher {
  position: relative;
  cursor: pointer;
}

/* O input cobre o botão: o clique abre o seletor e o Tab ainda o alcança. */
.foto__entrada {
  position: absolute;
  inset: 0;
  width: 100%;
  opacity: 0;
  cursor: pointer;
}

.foto__escolher:focus-within .p-button {
  outline: 2px solid var(--border-ink);
  outline-offset: 2px;
}

.foto__limite {
  flex-basis: 100%;
  font-size: var(--text-2xs);
}
</style>
