# Учёт кошек

Небольшое приложение для учёта кошек: CRUD, фильтрация по полу и возрасту, указание матери и нескольких возможных отцов, веб-интерфейс на Twig и REST API.

## Стек

- PHP 8.2 + PHP-FPM
- nginx
- MySQL 8.0
- Twig 3
- PHPUnit 10
- Docker Compose

## Быстрый старт

```bash
cp .env.example .env
docker compose up --build -d
```

Приложение будет доступно по адресу **http://localhost:8080**.

При старте контейнер приложения проверяет схему БД и при необходимости применяет `database/schema.sql` (идемпотентно). Это защищает от ситуации, когда MySQL-том уже существует, а таблицы в нём ещё не созданы или имеют старую структуру. Отключить проверку можно через `RUN_MIGRATIONS=false`.

Проверка состояния:

```bash
curl -i http://localhost:8080/health
```

Остановка:

```bash
docker compose down
```

Полностью удалить данные MySQL и пересоздать схему:

```bash
docker compose down -v
docker compose up --build -d
```

## Возможности

- добавление, редактирование и удаление кошек;
- пагинация списка;
- фильтрация по полу, точному возрасту и диапазону возраста;
- поиск по кличке;
- указание одной матери и нескольких возможных отцов;
- проверка существования родителей, их пола и возраста;
- защита от самоссылок и конфликта «мать = отец»;
- защита данных потомства при изменении возраста/пола родителя;
- единый JSON-формат ошибок;
- healthcheck-эндпоинт;
- graceful shutdown контейнеров.

## Веб-интерфейс

| Метод | Путь | Назначение |
|---|---|---|
| GET | `/` | Список кошек, фильтры и пагинация |
| GET | `/cats/create` | Форма добавления |
| POST | `/cats` | Создание кошки |
| GET | `/cats/{id}/edit` | Форма редактирования |
| POST | `/cats/{id}` | Обновление кошки |
| POST | `/cats/{id}/delete` | Удаление кошки |

В форме родителей мать выбирается из списка кошек, а отцы — чекбоксами. Можно отметить несколько отцов.

## REST API

Базовый префикс: `/api`.

| Метод | Путь | Назначение |
|---|---|---|
| GET | `/api/cats` | Список с пагинацией и фильтрами |
| POST | `/api/cats` | Создать кошку |
| GET | `/api/cats/{id}` | Получить кошку |
| PUT/PATCH | `/api/cats/{id}` | Обновить кошку (частичное обновление) |
| DELETE | `/api/cats/{id}` | Удалить кошку |
| GET | `/health`, `/api/health` | Healthcheck |

`HEAD` поддерживается для любых GET-маршрутов и всегда возвращает заголовки без тела — в том числе для ответов 400/404/405.

### Параметры списка

| Параметр | Тип | Описание |
|---|---|---|
| `page` | int | Страница, начиная с 1. По умолчанию `1` |
| `per_page` | int | Размер страницы, от 1 до 100. По умолчанию `10` |
| `sex` | string | `male` или `female` |
| `age` | int | Точный возраст, от 0 до 30 |
| `age_min` | int | Минимальный возраст |
| `age_max` | int | Максимальный возраст |
| `q` | string | Поиск по вхождению в кличку, до 100 символов |

Пример:

```bash
curl 'http://localhost:8080/api/cats?sex=female&age_min=2&age_max=8&page=1&per_page=5'
```

Ответ:

```json
{
  "data": [
    {
      "id": 3,
      "name": "Мурка",
      "sex": "female",
      "age": 4,
      "mother_id": null,
      "mother": null,
      "father_ids": [],
      "fathers": [],
      "created_at": "2026-12-02T12:00:00Z",
      "updated_at": "2026-12-02T12:00:00Z"
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 5,
    "total": 1,
    "total_pages": 1
  },
  "links": {
    "self": "/api/cats?sex=female&age_min=2&age_max=8&page=1&per_page=5",
    "first": "/api/cats?sex=female&age_min=2&age_max=8&page=1&per_page=5",
    "last": "/api/cats?sex=female&age_min=2&age_max=8&page=1&per_page=5",
    "prev": null,
    "next": null
  }
}
```

При нескольких отцах используются поля `father_ids` и `fathers`.

### Создание кошки

```bash
curl -X POST http://localhost:8080/api/cats \
  -H 'Content-Type: application/json' \
  -d '{
    "name": "Мурка",
    "sex": "female",
    "age": 8
  }'
```

Котёнок с матерью и несколькими возможными отцами:

```bash
curl -X POST http://localhost:8080/api/cats \
  -H 'Content-Type: application/json' \
  -d '{
    "name": "Котёнок",
    "sex": "male",
    "age": 1,
    "mother_id": 1,
    "father_ids": [2, 3]
  }'
```

Успешное создание возвращает `201 Created` и заголовок `Location: /api/cats/{id}`.

### Обновление

`PUT` и `PATCH` работают как частичное обновление: переданные поля меняются, остальные сохраняются. Чтобы очистить мать или всех отцов, передайте `null` или пустой массив:

```bash
curl -X PATCH http://localhost:8080/api/cats/1 \
  -H 'Content-Type: application/json' \
  -d '{"name": "Мурка II", "mother_id": null, "father_ids": null}'
```

Для нескольких отцов используйте `father_ids`.

### Удаление

```bash
curl -X DELETE http://localhost:8080/api/cats/1
```

Возвращает `204 No Content`. При удалении родителя у потомства очищается ссылка на мать и удаляются связи со всеми отцами; сами котята остаются.

### Формат ошибок

Все ошибки API имеют единый вид:

```json
{
  "error": {
    "code": "validation_error",
    "message": "Проверка данных не пройдена.",
    "details": {
      "mother_id": ["Возраст матери должен быть больше возраста кошки."],
      "father_ids": ["Отец «Барсик» должен быть мужского пола."]
    }
  }
}
```

Коды ошибок:

| HTTP | code | Когда возникает |
|---|---|---|
| 400 | `invalid_json` | Некорректный JSON или JSON не является объектом |
| 400 | `invalid_query` | Некорректные параметры пагинации/фильтров |
| 404 | `not_found` | Кошка или страница не найдена |
| 405 | `method_not_allowed` | Метод не поддерживается, в ответе есть `Allow` |
| 422 | `validation_error` | Ошибка бизнес-валидации |
| 500 | `internal_error` | Внутренняя ошибка |
| 503 | `service_unavailable` | База данных недоступна при старте приложения |

### Healthcheck

```bash
curl -i http://localhost:8080/health
```

Успешный ответ:

```json
{
  "status": "ok",
  "timestamp": "2026-12-02T12:00:00Z",
  "checks": {
    "database": {
      "status": "ok"
    }
  }
}
```

При недоступной БД возвращается `503` и `status: "error"`.

### Диагностика ошибок

Подробности внутренних ошибок пишутся в лог контейнера:

```bash
docker compose logs app --tail=100
docker compose logs web --tail=100
```

Для временного показа деталей ошибки на странице можно включить debug-режим в `.env`:

```dotenv
APP_DEBUG=true
```

После изменения:

```bash
docker compose up -d --build
```

Не оставляйте `APP_DEBUG=true` в production.

Если после обновления кода вместо страницы появилась ошибка **500**, чаще всего контейнер приложения собран из старого образа или в MySQL-томе осталась старая схема. Пересоберите приложение; при необходимости пересоздайте том:

```bash
docker compose up -d --build
# если это не помогло и данные можно удалить:
docker compose down -v
docker compose up -d --build
```

Схема обновляется автоматически при старте контейнера (`RUN_MIGRATIONS=true`). Если в существующей таблице не хватает колонок или индексов, они добавляются при миграции.

## Бизнес-валидация

- `name` — строка от 1 до 100 символов, пробелы по краям обрезаются;
- `sex` — только `male` или `female`;
- `age` — целое число от 0 до 30;
- мать должна существовать, быть `female` и быть строго старше кошки;
- каждый отец должен существовать, быть `male` и быть строго старше кошки;
- отцы не должны повторяться;
- мать не может одновременно быть отцом;
- кошка не может быть своей матерью или отцом;
- при изменении возраста родителя проверяется, что он остаётся старше всего потомства;
- нельзя сменить пол на `male`, если кошка является матерью, и на `female`, если является отцом;
- циклические родословные невозможны: родитель обязан быть строго старше ребёнка.

## Схема БД

`database/schema.sql`:

- `cats` — кличка, пол, возраст, `mother_id`, даты создания/обновления;
- `cat_fathers` — связь «котёнок → возможный отец» (идентификаторы котёнка и отца).

Внешние ключи:

- `cats.mother_id → cats.id ON DELETE SET NULL`;
- обе колонки `cat_fathers` ссылаются на `cats.id` с `ON DELETE CASCADE`.

Схема автоматически применяется при первом запуске MySQL-контейнера. Тестовая база `cats_test` создаётся тем же init-скриптом. Для уже существующих томов миграция выполняется entrypoint-скриптом приложения.

## Тесты

Тесты покрывают happy path и corner cases: CRUD, пагинацию, фильтры, типы полей, возрастные границы, существование/пол/возраст родителей, несколько отцов, дубликаты отцов, самоссылки, изменение пола и возраста родителей, удаление родителей, healthcheck, веб-формы и HTML-ошибки.

Запуск в Docker:

```bash
docker compose --profile test build tests
docker compose --profile test run --rm tests
```

Или одной командой:

```bash
docker compose --profile test run --build --rm tests
```

Тесты используют отдельную базу `cats_test` и не затрагивают основные данные.

Локальный запуск (нужны PHP 8.2 с `pdo_mysql`, `dom`, `mbstring`, MySQL и установленные зависимости):

```bash
composer install
DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=cats_test DB_USER=root DB_PASSWORD=root vendor/bin/phpunit
```

## Graceful shutdown

- **PHP-FPM.** Контейнер запускается через `docker/php/docker-entrypoint.sh`. Скрипт является PID 1, получает `SIGTERM` от Docker и отправляет PHP-FPM `SIGQUIT` — режим плавного завершения. Затем ждёт завершения текущих запросов. `process_control_timeout = 25s`, `stop_grace_period: 30s`.
- **nginx.** Для контейнера задан `stop_signal: SIGQUIT`; в `nginx.conf` установлен `worker_shutdown_timeout 25s`, поэтому nginx дорабатывает активные соединения.
- **MySQL.** Для контейнера задан `stop_grace_period: 30s`, чтобы СУБД успела корректно закрыться.

Проверка:

```bash
docker compose stop
```

В логах приложения будет видно сообщение о graceful shutdown, после чего контейнер завершится без обрыва запросов.

## Структура проекта

```text
public/                 front controller
src/
  Controllers/Api/      REST API
  Controllers/Web/      Twig-контроллеры
  Exceptions/           HTTP-исключения и ошибки валидации
  Http/                 Request/Response
  Repositories/         работа с MySQL
  Routing/              маршрутизатор
  Services/             бизнес-логика и валидация
  Support/              миграция схемы БД
  Application.php       сборка приложения и обработка ошибок
bin/migrate.php         идемпотентное применение схемы при старте
templates/              Twig-шаблоны
database/               схема и init-скрипт
docker/                 конфигурация PHP-FPM и nginx
tests/                  PHPUnit-тесты
```
