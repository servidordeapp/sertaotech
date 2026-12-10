<script setup>
import Estado from '../../components/Estado.vue';
import Pagina from '../../components/Pagina.vue';
</script>

<template>
  <Pagina eyebrow="Dashboard · financeiro" titulo="Dashboard" descricao="Receitas, despesas e saldo da edição.">
    <Estado tipo="vazio" titulo="Dashboard em construção" texto="Os indicadores deste perfil aparecem aqui assim que forem criados." />
  </Pagina>
</template>
