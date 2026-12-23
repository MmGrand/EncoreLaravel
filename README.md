# Encore

Encore — приложение для создания и прохождения музыкальных квизов. Угадывайте исполнителей, соревнуйтесь в квизах дня, создавайте собственные игры и делитесь ими с друзьями.

## Возможности

- Квизы с вариантами ответа или свободным вводом имени исполнителя.
- Гостевые квизы по ссылке без регистрации и рейтинговые квизы с одной зачётной попыткой.
- Ежедневные выпуски от сообщества и автоматические подборки Deezer при включённой интеграции.
- Редактор 30-секундных аудиофрагментов с локальным сохранением черновиков.
- Профили участников, рейтинг и история прохождений.

## Интерфейс

Скриншоты запущенного приложения с демонстрационными данными. Нажмите на изображение, чтобы открыть его в полном размере.

[![Главная страница с квизами дня](docs/screenshots/daily-quizzes.png)](docs/screenshots/daily-quizzes.png)

| Прохождение квиза | Редактор аудиовопроса |
| --- | --- |
| [![Игровой вопрос с аудиоплеером и таймером](docs/screenshots/quiz-play.png)](docs/screenshots/quiz-play.png) | [![Выбор аудиофрагмента и настройка вариантов ответа](docs/screenshots/quiz-editor.png)](docs/screenshots/quiz-editor.png) |

[![Профиль участника, статистика и музыкальные предпочтения](docs/screenshots/profile.png)](docs/screenshots/profile.png)

## Стек и структура

| Каталог | Назначение |
| --- | --- |
| [backend/](backend/) | Laravel 13, PHP 8.5 в Docker, Sanctum, PostgreSQL |
| [frontend/](frontend/) | Vue 3, TypeScript, Vite, Pinia, Tailwind CSS, Node.js 26 в Docker |
| [docs/](docs/) | OpenAPI, дорожная карта и отложенные проверки |
| [docker/](docker/) | Вспомогательные настройки локального окружения |

Аудиофайлы хранятся в приватном S3-совместимом бакете. В локальном окружении используются PostgreSQL 19, MinIO и pgAdmin.

## Локальный запуск

Установите Docker с Compose. Команды выполняются из корня репозитория в PowerShell.

1. При первом запуске создайте файлы окружения из шаблонов.

   ```powershell
   Copy-Item .env.example .env
   Copy-Item backend\.env.example backend\.env
   ```

   Задайте пароли PostgreSQL, pgAdmin и MinIO в корневом `.env`. Если файлы уже существуют, сверяйте их с примерами и сохраняйте действующие настройки. `frontend/.env` для Compose не требуется.

2. Соберите образы и один раз сгенерируйте ключ Laravel.

   ```powershell
   docker compose build
   docker compose run --rm --no-deps api php artisan key:generate
   docker compose up -d
   ```

   При запуске API применит миграции и подготовит бакет MinIO. Планировщик запускается автоматически.

| Сервис | Адрес |
| --- | --- |
| Encore | <http://localhost:5173> |
| Laravel API | <http://localhost:8000> |
| Документация API | <http://localhost:8000/docs> при `APP_ENV=local` |
| MinIO (S3 API / консоль) | <http://localhost:9000> / <http://localhost:9001> |
| pgAdmin | <http://127.0.0.1:8080> |
| PostgreSQL | `localhost:5432` |

Для остановки сервисов с сохранением данных используйте `docker compose down`. Состояние сервисов доступно через `docker compose ps`, журнал API — через `docker compose logs -f api`.

Подробнее о переменных окружения, pgAdmin, демо-данных и планировщике см. в [документации backend](backend/README.md).

## Проверки

Backend-тесты очищают таблицы. Используйте отдельную локальную PostgreSQL-базу с именем, оканчивающимся на `_test`. Создайте её один раз после запуска контейнеров.

```powershell
docker compose exec postgres sh -c 'createdb -U "$POSTGRES_USER" encore_test'
docker compose run --rm -e TEST_DB_DATABASE=encore_test api php artisan test
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

GitHub Actions выполняет backend- и frontend-тесты, сборку frontend и изолированные E2E-тесты квизов при push в `main` и `develop` и при pull request. CI не развёртывает приложение.

## Документация

- [Backend](backend/README.md) — окружение, разработка, квизы дня и развёртывание.
- [Frontend](frontend/README.md) — разработка, интерфейс, редактор и прохождение квизов.
- [OpenAPI](docs/openapi.yaml) — контракт API и авторизация.
- [Дорожная карта](docs/roadmap.md) — состояние возможностей и планы развития.
- [Отложенные проверки](docs/deferred-checks.md) — браузеры и production-хранилище.

Правила разработки и Git Flow описаны в [AGENTS.md](AGENTS.md).
