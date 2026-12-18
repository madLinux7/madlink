<script setup lang="ts">
defineProps<{ count: number; max: number }>()
</script>

<template>
  <div class="character-count">{{ count }} / {{ max }}</div>
</template>

<style scoped>
.character-count {
  font-size: 11px;
  color: var(--muted-foreground);
  text-align: right;
  margin-top: 4px;
}
</style>
