# Encore: фронтенд

Vue 3, TypeScript, Vite, Pinia и Tailwind CSS. Инструкции по запуску и проверкам находятся в [корневом README](../README.md).

## Визуальная система

Encore использует тёмную тему с фиолетовым акцентом и минималистичную типографику. Интерфейс строится вокруг содержания, а не внешних изображений: не добавляйте фиктивные обложки, счётчики или действия для украшения.

Общие токены и классы находятся в [`src/style.css`](src/style.css). Цвета задаются семантически: `--page` для фона, `--surface` и `--surface-raised` для уровней поверхности, `--surface-input` для полей, `--text` и `--muted` для текста, `--accent` и `--on-accent` для главных действий, `--danger` и `--success` для обратной связи. Цвета волны и выделения аудио задаются токенами `--wave`, `--wave-progress` и `--wave-region`.

Используйте существующие приёмы:

- `page-stack`, `page-heading`, `eyebrow`, `page-title` и `page-description` для структуры страницы и её заголовка.
- `panel` для основных блоков, `panel-raised` для вложенных рабочих областей.
- `button button-primary` для основного действия, `button button-secondary` для второстепенного; `text-link` и `danger-link` для текстовых действий.
- `field` и `input` для подписанных полей, `notice notice-error` или `notice notice-success` для сообщений.

Например:

```vue
<section class="page-stack">
  <div>
    <p class="eyebrow">Раздел</p>
    <h1 class="page-title">Заголовок</h1>
    <p class="page-description">Краткое описание.</p>
  </div>
  <div class="panel">
    <button type="button" class="button button-primary">Основное действие</button>
  </div>
</section>
```

Для новых экранов сохраняйте видимый фокус, подписи элементов, контраст текста и состояния загрузки, ошибок и отключённых действий. Используйте семантические элементы и `role="alert"` или `role="status"` там, где это необходимо. Проверяйте узкие экраны, длинные значения и управление клавиатурой; анимация должна учитывать `prefers-reduced-motion`.
