<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from './stores/auth'
import { useSoundStore } from './stores/sound'

const auth = useAuthStore()
const route = useRoute()
const sound = useSoundStore()
const volumeHovered = ref(false)
const volumeKeyboardOpen = ref(false)
const volumeTouchOpen = ref(false)
const volumeControl = ref<HTMLElement | null>(null)
const volumeButton = ref<HTMLButtonElement | null>(null)
let touchTimer: ReturnType<typeof setTimeout> | undefined
let touchStart: { x: number; y: number } | undefined
let suppressClick = false

function closeVolumePanel(): void {
  if (!volumeTouchOpen.value && !volumeHovered.value && !volumeKeyboardOpen.value) return
  if (volumeControl.value?.contains(document.activeElement)) volumeButton.value?.focus()
  volumeTouchOpen.value = false
  volumeHovered.value = false
  volumeKeyboardOpen.value = false
}

function setVolumeHover(event: PointerEvent, hovered: boolean): void {
  if (event.pointerType === 'mouse') volumeHovered.value = hovered
}

function onVolumeFocus(event: FocusEvent): void {
  if (event.target === volumeButton.value && volumeButton.value?.matches(':focus-visible')) {
    volumeKeyboardOpen.value = true
  }
}

function onVolumeBlur(event: FocusEvent): void {
  if (!(event.relatedTarget instanceof Node) || !volumeControl.value?.contains(event.relatedTarget)) {
    volumeKeyboardOpen.value = false
  }
}

function cancelTouchHold(): void {
  clearTimeout(touchTimer)
  touchTimer = undefined
  touchStart = undefined
}

function onVolumePointerDown(event: PointerEvent): void {
  volumeKeyboardOpen.value = false
  suppressClick = false
  if (event.pointerType !== 'touch') return
  touchStart = { x: event.clientX, y: event.clientY }
  touchTimer = setTimeout(() => {
    volumeTouchOpen.value = true
    suppressClick = true
    touchTimer = undefined
  }, 600)
}

function onVolumePointerMove(event: PointerEvent): void {
  if (touchStart && Math.hypot(event.clientX - touchStart.x, event.clientY - touchStart.y) > 10) cancelTouchHold()
}

function onVolumeClick(): void {
  if (suppressClick) {
    suppressClick = false
    return
  }
  volumeTouchOpen.value = false
  sound.toggleMute()
}

function onVolumeContextMenu(event: MouseEvent): void {
  if (touchStart || volumeTouchOpen.value) event.preventDefault()
}

function onOutsidePointerDown(event: PointerEvent): void {
  if (event.target instanceof Node && !volumeControl.value?.contains(event.target)) volumeTouchOpen.value = false
}

onMounted(() => document.addEventListener('pointerdown', onOutsidePointerDown))
onBeforeUnmount(() => {
  cancelTouchHold()
  document.removeEventListener('pointerdown', onOutsidePointerDown)
})
</script>

<template>
  <div class="shell">
    <header class="shell-header">
      <div class="shell-header-inner">
        <RouterLink :to="{ name: auth.user ? 'home' : 'login' }" class="brand">
          <span class="brand-mark" aria-hidden="true">E</span>
          <span class="brand-name">encore<span class="text-link">.</span></span>
        </RouterLink>
        <nav v-if="auth.user" class="nav" aria-label="Основная навигация">
          <RouterLink :to="{ name: 'home' }" class="nav-link">Кабинет</RouterLink>
          <RouterLink :to="{ name: 'quizzes' }" class="nav-link">Мои квизы</RouterLink>
          <RouterLink :to="{ name: 'quiz-catalog' }" class="nav-link">Каталог</RouterLink>
          <RouterLink :to="{ name: 'my-attempts' }" class="nav-link">История</RouterLink>
        </nav>
        <nav v-else class="nav" aria-label="Авторизация">
          <RouterLink :to="{ name: 'login', query: route.query }" class="nav-link">Войти</RouterLink>
          <RouterLink :to="{ name: 'register', query: route.query }" class="nav-link">Регистрация</RouterLink>
        </nav>
        <div ref="volumeControl" class="volume-control"
          :class="{ 'is-open': volumeHovered || volumeKeyboardOpen || volumeTouchOpen }"
          @pointerenter="setVolumeHover($event, true)" @pointerleave="setVolumeHover($event, false)"
          @focusin="onVolumeFocus" @focusout="onVolumeBlur" @keydown.esc.stop="closeVolumePanel">
          <button ref="volumeButton" class="volume-button" type="button" aria-describedby="volume-help"
            :aria-label="sound.volume === 0 ? 'Включить звук' : 'Выключить звук'"
            @pointerdown="onVolumePointerDown" @pointermove="onVolumePointerMove"
            @pointerup="cancelTouchHold" @pointercancel="cancelTouchHold" @contextmenu="onVolumeContextMenu"
            @click="onVolumeClick">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
              stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M11 5 6 9H3v6h3l5 4V5Z" />
              <template v-if="sound.volume === 0">
                <path d="m16 9 5 6m0-6-5 6" />
              </template>
              <template v-else>
                <path d="M15.5 8.5a5 5 0 0 1 0 7" />
                <path d="M19 5a10 10 0 0 1 0 14" />
              </template>
            </svg>
          </button>
          <span id="volume-help" class="sr-only">Для настройки громкости наведите указатель, перейдите к ползунку клавишей Tab или удерживайте кнопку на сенсорном экране.</span>
          <label id="volume-panel" class="volume-panel">
            <span>Громкость</span>
            <input type="range" min="0" max="1" step="0.05" :value="sound.volume"
              :aria-valuetext="`${Math.round(sound.volume * 100)}%`"
              :style="{ '--volume-fill': `${sound.volume * 100}%` }"
              @input="sound.setVolume(Number(($event.target as HTMLInputElement).value))" />
          </label>
        </div>
      </div>
      <p v-if="sound.storageError" role="alert" class="sound-error">{{ sound.storageError }}</p>
    </header>
    <main class="shell-main">
      <RouterView />
    </main>
  </div>
</template>
