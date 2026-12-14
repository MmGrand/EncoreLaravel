# API Encore

## Локальная разработка с Laravel Boost

Laravel Boost используется для разработки. Запустите локальное окружение и включите в VS Code MCP-сервер `laravel-boost` из файла `.mcp.json` в корне репозитория. Сервер работает в контейнере API и использует локальное окружение приложения. Подключайте его только к локальным данным.

После обновления зависимостей пересоберите локальный образ и обновите зависимости в томе `vendor`.

```powershell
docker compose build api
docker compose run --rm --no-deps api composer install
docker compose up -d api
```

## Пилот Deezer

Включите `DEEZER_ENABLED=true` в `backend/.env` и пересоздайте API-контейнер командой `docker compose up -d --force-recreate api`. После обновления страницы авторизованный автор увидит поиск Deezer в редакторе. По умолчанию интеграция выключена. Сервер обращается к публичному каталогу без ключа. Браузер воспроизводит временную ссылку напрямую с CDN Deezer. В MinIO превью не записываются.

## Локальные демо-данные

После запуска Docker Compose выполните команду при `APP_ENV=local`.

```powershell
docker compose exec api php artisan db:seed --class=LocalDemoSeeder
```

Сидер добавляет рейтинговый квиз с вариантами, гостевой квиз с текстовыми ответами и черновик. Девять 20-секундных мелодий генерируются автоматически и загружаются в MinIO. Повторный запуск пропускает существующие демо-аккаунты и квизы с исходными названиями.

У всех демо-аккаунтов пароль `encore-demo`.

| Аккаунт | Сценарий |
| --- | --- |
| `encore-demo-author@example.test` | Редактор, тренировка автора, история и статистика его квизов |
| `encore-demo-player@example.test` | Игрок с результатом и открытым профилем |
| `encore-demo-listener@example.test` | Игрок с результатом и закрытым профилем |
| `encore-demo-new-player@example.test` | Первое рейтинговое прохождение |

## Образы Docker

- `Dockerfile.dev` используется в локальном Docker Compose. Он устанавливает зависимости для разработки и запускает API через Artisan.
- `Dockerfile` собирает образ PHP-FPM с помощью `composer install --no-dev`. Для развёртывания используйте веб-сервер с поддержкой FastCGI.

Чтобы собрать образ PHP-FPM для развёртывания, выполните команду из корня репозитория.

```powershell
docker build -f backend\Dockerfile -t encore-api:latest backend
```
