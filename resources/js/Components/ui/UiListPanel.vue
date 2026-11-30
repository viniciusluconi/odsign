<script setup lang="ts">
/**
 * Painel branco das listas que não são tabela (notificações e outras listas de linhas), o par do UiDataTable. Logo depois
 * de um UiPageTabs, de um UiFilterBar ou de um UiBulkBar, eles viram um painel só (workspace.css), como em Envelopes:
 * abas → filtros → lista.
 */
</script>

<template>
    <div class="ods-panel ods-list-panel"><slot /></div>
</template>
