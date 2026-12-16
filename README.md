# Encore

Encore — приложение для создания музыкальных квизов на Laravel и Vue.

## Локальный запуск

Требуется Docker с Compose.

1. Создать локальные конфиги:

   ```powershell
   Copy-Item .env.example .env
   Copy-Item backend\.env.example backend\.env
   ```

   Задать пароли PostgreSQL, pgAdmin и MinIO в корневом `.env`. При необходимости изменить `PGADMIN_DEFAULT_EMAIL`. Если `.env` уже существует, добавьте в него `PGADMIN_DEFAULT_EMAIL` и `PGADMIN_DEFAULT_PASSWORD` из примера.

2. Собрать образы и сгенерировать ключ Laravel:

   ```powershell
   docker compose build
   docker compose run --rm api php artisan key:generate
   docker compose up -d
   ```

- Приложение: http://localhost:5173
- API: http://localhost:8000
- MinIO Console: http://localhost:9001
- pgAdmin: http://127.0.0.1:8080

Для Laravel Boost в VS Code запустите API-контейнер и используйте сервер из
`.mcp.json`. Локальный и production Docker-образы описаны в
[backend README](backend/README.md).

В pgAdmin войдите с `PGADMIN_DEFAULT_EMAIL` и `PGADMIN_DEFAULT_PASSWORD` из корневого `.env`. Сервер Encore PostgreSQL уже добавлен; при подключении введите `POSTGRES_PASSWORD`. Учётная запись и сервер создаются только при первой инициализации тома pgAdmin: последующие изменения `.env` не меняют их автоматически. При необходимости измените пароль учётной записи или параметры сервера в интерфейсе pgAdmin.

PostgreSQL также использует `POSTGRES_USER`, `POSTGRES_PASSWORD` и `POSTGRES_DB` для создания базы только при первой инициализации тома. При использовании существующего тома значения в `.env` должны соответствовать уже созданным учётным данным и базе.

API применяет миграции при запуске. Для загрузки в MinIO API использует внутренний `AWS_ENDPOINT`, а браузер — публичный `AWS_PUBLIC_ENDPOINT`; оба адреса должны указывать на одно хранилище.

Для ручных проверок доступны [локальные демо-данные](backend/README.md#локальные-демо-данные).

Локально очистку неиспользуемых аудиофайлов можно запустить вручную:

```powershell
docker compose exec api php artisan audio:cleanup
```

Локальный сервис `scheduler` запускает очистку аудио и подготовку квизов дня по расписанию. В production запускайте `php artisan schedule:run` каждую минуту. Настройка администратора и Deezer описана в [инструкции по квизам дня](backend/README.md#квизы-дня).

## Проверки

Для backend-тестов нужна отдельная база PostgreSQL: тесты очищают её таблицы. Создайте её один раз и укажите имя, заканчивающееся на `_test`:

```powershell
docker compose exec postgres sh -c 'createdb -U "$POSTGRES_USER" encore_test'
docker compose run --rm -e TEST_DB_DATABASE=encore_test api php artisan test
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

CI запускает backend-тесты с отдельной базой PostgreSQL, frontend-тесты и сборку, а также сквозные E2E-тесты квиза при push в `main` и `develop` и при создании или обновлении pull request. Проверки аудио в браузерах в CI отложены; подробности — в [docs/deferred-checks.md](docs/deferred-checks.md). CI не выполняет деплой.

Отложенные ручные проверки браузеров и production-хранилища перечислены в [docs/deferred-checks.md](docs/deferred-checks.md).

## API

Интерактивная API-документация для разработчиков доступна на backend по адресу
`http://localhost:8000/docs` только при `APP_ENV=local`. Исходная спецификация
OpenAPI: [docs/openapi.yaml](docs/openapi.yaml).

API использует сессионную авторизацию Laravel Sanctum. Перед запросами из
браузера получите CSRF cookie через `/sanctum/csrf-cookie` и отправляйте cookies
вместе с заголовком `X-XSRF-TOKEN`. В production frontend и API должны
находиться на одном сайте, использовать HTTPS и корректные настройки Sanctum и
CORS.
