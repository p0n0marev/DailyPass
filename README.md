# Daily Pass — подписка через Carrier Billing

Платная ежедневная мобильная подписка поверх мока Carrier Platform.

Стек: **PHP 8.3 · Laravel 12 · PostgreSQL · Queue · Scheduler · PHPUnit · Docker Compose**

## Быстрый старт

```bash
docker compose up --build
```

Дождаться готовности сервисов:

| Сервис | URL |
|--------|-----|
| Subscription service | http://localhost:8088 |
| Platform mock | http://localhost:8081 |
| PostgreSQL | localhost:5432 |

> Хост-порт **8088** проброшен на контейнерный `8080` (вместо 8080 — этот порт часто занят на общих dev-машинах). Левую сторону можно поменять в `docker-compose.yml`.
>
> Если в shell включён глобальный HTTP/SOCKS-прокси, для localhost используйте `curl --noproxy '*'` (или `export NO_PROXY='*'`).

Health: `GET /up` у обоих HTTP-приложений.

Миграции и зависимости ставятся при старте контейнеров — вручную ничего делать не нужно.

---

## Демо-сценарий (curl)

На каждый прогон берите свежий MSISDN или сначала сбросьте мок.

```bash
# Опционально: очистить историю мока
curl -s -X POST http://localhost:8081/control/reset | jq
```

### 1. Создание подписчика (opt-in)

```bash
curl -s -X POST http://localhost:8088/api/subscribers \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000001"}' | jq
```

### 2. Welcome SMS видно в моке

```bash
curl -s http://localhost:8081/control/sms | jq
```

### 3. Успешное дневное списание

```bash
curl -s -X POST http://localhost:8081/control/next-debit \
  -H 'Content-Type: application/json' \
  -d '{"statusCode":"S1000"}' | jq

curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000001","billingDate":"2026-03-15"}' | jq
```

### 4. SMS-чек с referenceId

```bash
curl -s http://localhost:8081/control/sms | jq '.messages[] | select(.message|test("Ref:"))'
```

### 5. Повторный charge — второго платежа нет

```bash
curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000001","billingDate":"2026-03-15"}' | jq

curl -s http://localhost:8081/control/charges | jq
# Ровно одна строка S1000 для этого externalTrxId
```

### 6. Недостаточно средств (E1326 → grace)

```bash
curl -s -X POST http://localhost:8081/control/next-debit \
  -H 'Content-Type: application/json' \
  -d '{"statusCode":"E1326"}' | jq

curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000001","billingDate":"2026-03-16"}' | jq

curl -s 'http://localhost:8088/api/subscribers/status?subscriberId=tel:1000000001' | jq
```

### 7. Постоянная ошибка (E1308 → suspend)

```bash
curl -s -X POST http://localhost:8088/api/subscribers \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000002"}' | jq

curl -s -X POST http://localhost:8081/control/next-debit \
  -H 'Content-Type: application/json' \
  -d '{"statusCode":"E1308"}' | jq

curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000002","billingDate":"2026-03-15"}' | jq

curl -s 'http://localhost:8088/api/subscribers/status?subscriberId=tel:1000000002' | jq
```

### 8. Дубликат webhook (идемпотентность)

```bash
BODY='{"subscriberId":"tel:1000000003","status":"REGISTERED","frequency":"DAILY","timeStamp":"2026-03-15T12:00:00Z","applicationId":"APP_000123","version":"1.0"}'

curl -s -X POST http://localhost:8088/api/webhooks/subscription \
  -H 'Content-Type: application/json' -d "$BODY" | jq

curl -s -X POST http://localhost:8088/api/webhooks/subscription \
  -H 'Content-Type: application/json' -d "$BODY" | jq

# Или через мок:
curl -s -X POST http://localhost:8081/control/push-webhook \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000003","status":"REGISTERED","timeStamp":"2026-03-15T12:00:00Z"}' | jq
```

### 9. Opt-out через STOP

```bash
curl -s -X POST http://localhost:8081/control/simulate-mo \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000001","message":"STOP"}' | jq

curl -s 'http://localhost:8088/api/subscribers/status?subscriberId=tel:1000000001' | jq
```

### 10. После STOP списаний больше нет

```bash
curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000001","billingDate":"2026-03-17"}' | jq
# status = SKIPPED
```

### История платежей

```bash
curl -s 'http://localhost:8088/api/subscribers/payments?subscriberId=tel:1000000001' | jq
```

### Симуляция потери HTTP-ответа после успешного debit

```bash
curl -s -X POST http://localhost:8088/api/subscribers \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000004"}' | jq

curl -s -X POST http://localhost:8081/control/debit-behavior \
  -H 'Content-Type: application/json' \
  -d '{"dropResponse":true}' | jq

curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000004","billingDate":"2026-03-15"}' | jq
# Локально INDETERMINATE; в моке уже есть S1000

curl -s -X POST http://localhost:8088/api/billing/charge \
  -H 'Content-Type: application/json' \
  -d '{"subscriberId":"tel:1000000004","billingDate":"2026-03-15"}' | jq
# Повтор с тем же externalTrxId → E1337 считается SUCCESS
```

---

## API сервиса

| Метод | Путь | Назначение |
|-------|------|------------|
| POST | `/api/subscribers` | Opt-in |
| GET | `/api/subscribers/status?subscriberId=` | Статус |
| GET | `/api/subscribers/payments?subscriberId=` | История списаний |
| POST | `/api/webhooks/subscription` | Уведомление от платформы |
| POST | `/api/mo/sms` | Входящее MO SMS |
| POST | `/api/billing/charge` | Списать одного подписчика |
| POST | `/api/billing/run-daily` | Списать всех ACTIVE/GRACE |

## Control API мока

| Метод | Путь | Назначение |
|-------|------|------------|
| POST | `/control/next-debit` | Задать код следующего debit (`S1000`,`E1326`,`E1308`,`E1318`,`E1337`) |
| POST | `/control/debit-behavior` | `delayMs`, `dropResponse` |
| GET | `/control/charges` | История debit |
| GET | `/control/sms` | История SMS |
| POST | `/control/push-webhook` | Отправить REGISTERED/UNREGISTERED в сервис |
| POST | `/control/simulate-mo` | Симулировать входящий STOP |
| POST | `/control/reset` | Очистить состояние мока |

Контрактные пути платформы (тоже доступны):  
`POST /subscription/send`, `POST /sms/send`, `POST /caas/direct/debit`

Учётные данные (`applicationId` / `password`) берутся из env — в бизнес-логике не хардкодятся.

---

## Тесты

Критичные money-path тесты идут против **PostgreSQL** (реальные unique / partial unique constraints):

```bash
docker compose up --build -d
docker compose exec service php artisan test
```

---

## Структура проекта

```
service/          сервис подписки Daily Pass
platform-mock/    эмулятор Carrier Platform + control API
docker/           PHP-образ + init Postgres
DECISIONS.md      архитектурные компромиссы и гарантии
```

Подробности по идемпотентности, гонкам STOP/charge и известным ограничениям — в [DECISIONS.md](DECISIONS.md).
