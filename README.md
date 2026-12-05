# Encore

Encore — приложение для создания музыкальных квизов на Laravel и Vue.

## Локальный запуск

Требуется Docker с Compose.

1. Создать локальные конфиги:

   ```powershell
   Copy-Item .env.example .env
   Copy-Item backend\.env.example backend\.env
   ```

   Задать пароли PostgreSQL и MinIO в корневом `.env`.

2. Собрать образы и сгенерировать ключ Laravel:

   ```powershell
   docker compose build
   docker compose run --rm api php artisan key:generate
   docker compose up -d
   ```

- Приложение: http://localhost:5173
- API: http://localhost:8000
- MinIO Console: http://localhost:9001

Для Laravel Boost в VS Code запустите API-контейнер и используйте сервер из
`.mcp.json`. Локальный и production Docker-образы описаны в
[backend README](backend/README.md).

API применяет миграции при запуске. Для загрузки в MinIO API использует внутренний `AWS_ENDPOINT`, а браузер — публичный `AWS_PUBLIC_ENDPOINT`; оба адреса должны указывать на одно хранилище.

Локально очистку неиспользуемых аудиофайлов можно запустить вручную:

```powershell
docker compose exec api php artisan audio:cleanup
```

Для автоматической очистки в production необходимо запускать `php artisan schedule:run` каждую минуту, например через cron.

## Проверки

Для backend-тестов нужна отдельная база PostgreSQL: тесты очищают её таблицы. Создайте её один раз и укажите имя, заканчивающееся на `_test`:

```powershell
docker compose exec postgres sh -c 'createdb -U "$POSTGRES_USER" encore_test'
docker compose run --rm -e TEST_DB_DATABASE=encore_test api php artisan test
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

CI запускает backend-тесты с отдельной базой PostgreSQL, frontend-тесты и сборку при push в `main` и `develop`, а также при создании и обновлении pull request. CI не выполняет деплой.

## API

Интерактивная API-документация для разработчиков доступна на backend по адресу
`http://localhost:8000/docs` только при `APP_ENV=local`. Исходная спецификация
OpenAPI: [docs/openapi.yaml](docs/openapi.yaml).

API использует сессионную авторизацию Laravel Sanctum. Перед запросами из
браузера получите CSRF cookie через `/sanctum/csrf-cookie` и отправляйте cookies
вместе с заголовком `X-XSRF-TOKEN`. В production frontend и API должны
находиться на одном сайте, использовать HTTPS и корректные настройки Sanctum и
CORS.
