<script setup>
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
</script>

<template>
  <Pagina eyebrow="Dashboard · admin" titulo="Dashboard" descricao="Visão geral do evento e da operação do painel.">
    <Estado tipo="vazio" titulo="Dashboard em construção" texto="Os indicadores deste perfil aparecem aqui assim que forem criados." />
  </Pagina>
</template>
