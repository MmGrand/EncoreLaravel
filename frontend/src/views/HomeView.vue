<script setup lang="ts">
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const waveform = [12, 19, 13, 30, 48, 34, 57, 78, 46, 63, 94, 72, 100, 67, 87, 52, 70, 38, 51, 27, 16, 25, 12]
</script>

<template>
  <section class="page-stack" aria-labelledby="home-title">
    <div class="panel home-hero">
      <div class="home-intro">
        <h1 id="home-title" class="page-title home-title">Угадайте музыку <span>на слух</span></h1>
        <p class="page-description">Узнавайте треки по коротким фрагментам или соберите свой музыкальный квиз и поделитесь им с друзьями.</p>
        <div class="home-actions">
          <RouterLink :to="{ name: 'quiz-catalog' }" class="button button-primary">Выбрать квиз</RouterLink>
          <RouterLink :to="{ name: 'quiz-create' }" class="button button-secondary">Создать квиз</RouterLink>
        </div>
        <p v-if="!auth.user" class="muted text-sm">Для каталога и создания квизов нужен аккаунт. Гостевой квиз можно открыть по ссылке.</p>
      </div>
      <div class="home-art" aria-hidden="true">
        <div class="home-wave">
          <span
            v-for="(amplitude, index) in waveform"
            :key="index"
            :style="{ height: `${amplitude}%`, animationDelay: `${index * 26}ms` }"
          ></span>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.home-hero {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
  align-items: center;
  gap: clamp(2rem, 5vw, 4rem);
  padding: clamp(1.25rem, 5vw, 4rem);
}

.home-intro { display: grid; justify-items: start; gap: 1.25rem; }
.home-intro :is(h1, p) { margin: 0; }
.home-title { font-size: clamp(2.4rem, 5.3vw, 4.65rem); line-height: 1.02; }
.home-title span { color: var(--accent); }
.home-actions { display: flex; flex-wrap: wrap; gap: .75rem; }

.home-art {
  position: relative;
  display: grid;
  place-items: center;
  isolation: isolate;
  overflow: hidden;
  min-height: 13rem;
  aspect-ratio: 5 / 4;
  border: 1px solid var(--border);
  border-radius: calc(var(--radius) * .85);
  background-color: #211a34;
  background-image:
    radial-gradient(ellipse at 70% 40%, #664596 0%, transparent 68%),
    linear-gradient(140deg, #33234c, #191523);
}

.home-art::before {
  position: absolute;
  z-index: -1;
  inset: 0;
  background:
    linear-gradient(#e0c9ff1a 1px, transparent 1px),
    linear-gradient(90deg, #e0c9ff1a 1px, transparent 1px);
  background-size: 1.5rem 1.5rem;
  mask-image: radial-gradient(ellipse, black, transparent 85%);
  content: '';
}

.home-wave {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 1%;
  width: 82%;
  height: 54%;
  filter: drop-shadow(0 0 1rem #c4a4ff80);
}

.home-wave span {
  width: 3%;
  max-width: .7rem;
  border-radius: 999px;
  background: linear-gradient(var(--accent), #f2e7ff, #ac7cf2);
}

@keyframes home-wave-pulse {
  0%, 100% { transform: scaleY(1); }
  30% { transform: scaleY(.55); }
  65% { transform: scaleY(1.17); }
}

@media (prefers-reduced-motion: no-preference) {
  .home-wave span { animation: home-wave-pulse 2s ease-in-out 2; }
}

@media (max-width: 720px) {
  .home-hero { grid-template-columns: minmax(0, 1fr); }
  .home-art { aspect-ratio: auto; height: clamp(10rem, 40vw, 17rem); min-height: 0; }
}
</style>
