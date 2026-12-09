<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'

interface BreadcrumbItem {
  label: string
  to?: RouteLocationRaw
}

const props = defineProps<{ items: BreadcrumbItem[] }>()
const trail = computed<BreadcrumbItem[]>(() => [
  { label: 'Главная', to: '/' },
  ...props.items,
])
</script>

<template>
  <nav aria-label="Хлебные крошки" class="breadcrumbs">
    <ol>
      <li v-for="(item, index) in trail" :key="`${index}-${item.label}`">
        <span v-if="index > 0" class="breadcrumb-separator" aria-hidden="true">/</span>
        <RouterLink v-if="item.to" :to="item.to">{{ item.label }}</RouterLink>
        <span v-else class="breadcrumb-current" aria-current="page">{{ item.label }}</span>
      </li>
    </ol>
  </nav>
</template>
