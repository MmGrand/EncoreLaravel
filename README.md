# Encore

Encore — SPA для создания музыкальных квизов. Frontend и API являются отдельными приложениями в `frontend/` и `backend/`; PostgreSQL и MinIO поднимаются локально через Docker Compose.

## Локальный запуск

Требуются Docker Desktop с Compose и Node.js 22.12+ для запуска frontend вне Docker.

1. Создать локальные конфиги:

   ```powershell
   Copy-Item .env.example .env
   Copy-Item backend\.env.example backend\.env
   ```

   Заменить значения паролей в корневом `.env` и `backend\.env` так, чтобы `DB_PASSWORD` совпадал с `POSTGRES_PASSWORD`.

2. Собрать образы и сгенерировать ключ Laravel:

   ```powershell
   docker compose build
   docker compose run --rm api php artisan key:generate
   ```

3. Запустить сервисы:

   ```powershell
   docker compose up
   ```

   - SPA: http://localhost:5173
   - API: http://localhost:8000
   - MinIO Console: http://localhost:9001
   - PostgreSQL: localhost:5432

   API контейнер применяет миграции при старте. MinIO credentials задаются корневым `.env`; не используйте их вне локальной разработки.

## Проверки

```powershell
docker compose run --rm -e APP_ENV=testing api php artisan test
Set-Location frontend
npm ci
npm test
npm run build
```

Для разработки вне Docker backend требует PHP 8.3+ и Composer; frontend — Node.js 22.12+.

В production frontend и API должны быть на одном site (обычно отдельных поддоменах) для Sanctum cookie-аутентификации; включить HTTPS и `SESSION_SECURE_COOKIE=true`, задать реальные `FRONTEND_ORIGINS` и `SANCTUM_STATEFUL_DOMAINS`.

## Реализация

Функциональность добавляется итерациями по `tz.md`. Сейчас реализуется только этап 1: каркас приложений, Sanctum SPA-аутентификация и тесты. Переход к следующему этапу — после подтверждения.
