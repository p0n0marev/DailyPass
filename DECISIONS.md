# Архитектурные решения

## Границы scope

- Два приложения на Laravel 12 (`service/`, `platform-mock/`) намеренно тонкие: Controllers → Services/Jobs → Models.
- Без Redis/Kafka/RabbitMQ. Database queue + row locks в Postgres достаточно для этого объёма списаний и проще рассуждать о money path.
- Мок на SQLite; биллинг-сервис на PostgreSQL — там, где важна финансовая уникальность.

## Идемпотентность / безопасность денег

- `externalTrxId = daily-{subscriber_pk}-{YYYY-MM-DD}` — детерминированный ключ одного логического дневного списания.
- Ретраи, повторный запуск job, рестарт воркера и потерянный HTTP-ответ **переиспользуют** тот же ключ. Новый ключ создал бы второе списание.
- Гарантии БД:
  - `UNIQUE(external_trx_id)`
  - Partial unique index: одна строка `SUCCESS` на `(subscriber_id, billing_date)` в PostgreSQL
- Поток в приложении:
  1. `SELECT … FOR UPDATE` подписчика
  2. Короткий выход, если за день уже есть SUCCESS
  3. Upsert pending-попытки с детерминированным `externalTrxId`
  4. Снять локи, вызвать Platform
  5. Снова залочить и зафиксировать исход
- `E1337` (duplicate) трактуем как **успешное списание** за этот день (деньги уже сняты).

## Политика ошибок оператора

| Код | Класс | Политика |
|-----|-------|----------|
| `S1000` | terminal-ok | Записать SUCCESS, отправить SMS-чек |
| `E1337` | non-retry-able | Считать SUCCESS (уже списано) |
| `E1326` | retry-able | Статус grace; ретрай позже с **тем же** `externalTrxId`; suspend после `BILLING_GRACE_MAX_ATTEMPTS` |
| `E1318` | retry-able | Оставить ACTIVE; backoff/release job |
| `E1308` | non-retry-able | Suspend сразу |
| Transport/timeout | indeterminate | Пометить `INDETERMINATE`, ретрай с тем же ключом; мок может ответить `E1337`, если debit уже закоммичен |

Суммы — `decimal(12,2)` / строки, никогда `float`.

## STOP vs charge в полёте

**Выбранная гарантия**

- Opt-out ставит `INACTIVE` под row lock **до** уведомления Platform.
- Platform `/subscription/send action=0` и goodbye SMS идут в `CompleteOptOutJob` (очередь). Так избегаем deadlock с однопоточным Platform Mock, пока он ждёт HTTP-ответ на MO.
- Charge job перепроверяет billable-статус под локом до debit и ещё раз после HTTP.
- После STOP дальнейшие billing-дни — `SKIPPED`.

**Честное ограничение**

- Если Platform уже принял debit, пока STOP был в полёте, деньги за этот день могут быть сняты (источник истины — оператор). Мы пишем SUCCESS для аудита и останавливаем все **последующие** дни.
- Автоматические рефанды не делаем (вне scope).
- Локальный INACTIVE — источник истины для money safety; unregister на Platform eventual consistent через queue worker.

## Идемпотентность webhook

- Ключ идемпотентности = SHA-256 от `(subscriberId, status, timeStamp, frequency, applicationId)`.
- Повторная доставка ничего не вставляет и состояние снова не меняет.

## Намеренно не делали

- Реальный auth/SSO, multi-currency, USSD, DLR, Query Balance, production k8s.
- Pixel-perfect UI (вместо этого curl + control API мока).
- Распределённые sagas / outbox — для single-service charge path не нужны.

## Известные пробелы

- SMS-чек отправляется внутри транзакции после debit; редкий сбой SMS-клиента после SUCCESS всё равно оставляет деньги корректно учтёнными.
- Настоящие OS-level параллельные воркеры закрыты unique constraints + locks; PHPUnit также проверяет последовательный double-dispatch и отказ partial unique index.
- Scheduler крутит `schedule:run` каждые 60с в цикле (простой Compose-паттерн, не отдельный cron-демон).
