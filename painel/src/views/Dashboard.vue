<script setup>
import { computed } from 'vue';
import Estado from '../components/Estado.vue';
import Pagina from '../components/Pagina.vue';
import { auth } from '../auth.js';
import Admin from './dashboards/Admin.vue';
import Comercial from './dashboards/Comercial.vue';
import Curadoria from './dashboards/Curadoria.vue';
import Financeiro from './dashboards/Financeiro.vue';

// Um dashboard por perfil, escolhido pelo primeiro perfil do usuário. Perfil criado
// na tela, sem dashboard próprio, cai no aviso: a tela nunca fica em branco.
const DASHBOARDS = { admin: Admin, comercial: Comercial, curadoria: Curadoria, financeiro: Financeiro };

const dashboard = computed(() => DASHBOARDS[auth.usuario?.perfil]);
</script>

<template>
  <component :is="dashboard" v-if="dashboard" />
  <Pagina v-else titulo="Dashboard">
    <Estado tipo="vazio" titulo="Sem dashboard para o seu perfil" texto="Use o menu para chegar às telas que você tem acesso." />
  </Pagina>
</template>
