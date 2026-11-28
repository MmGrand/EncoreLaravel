<template>
  <div class="min-h-screen bg-[#f7f5f0] text-slate-900">
    <header class="border-b border-slate-200/80 bg-white/80">
      <div class="mx-auto flex max-w-6xl items-center gap-3 px-5 py-5 sm:px-8">
        <div class="grid size-10 place-items-center rounded-xl bg-violet-700 text-lg font-black text-white">
          M
        </div>
        <div>
          <p class="font-bold tracking-tight">Encore</p>
          <p class="text-xs text-slate-500">Музыкальные квизы</p>
        </div>
      </div>
    </header>
    <main class="mx-auto max-w-6xl px-5 py-10 sm:px-8 sm:py-14">
      <RouterView />
    </main>
  </div>
</template>
