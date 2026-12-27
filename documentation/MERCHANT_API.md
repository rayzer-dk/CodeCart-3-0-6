# Google Merchant API v1 publisher

The ordinary native XML feed remains available. The built-in publisher consumes its validated snapshot, using its public price, currency, availability and product IDs. It does not retrieve customer, order or payment details.

## Admin interface

Open Extensions → Promotion feeds → **Google Merchant (XML / API)** (also in Marketing). Install the native Google feed if needed, then open its settings. The XML and Merchant API tabs have independent switches; the feed-list status describes XML only, and the API tab shows the selected profile status. The setup guide opens when no profile exists and links to Merchant Center, Google Cloud service accounts, API registration and data-source documentation. Select store and language; the existing native Google feed permission controls access and changes. The native Google feed must be enabled. Configure the Merchant Center account ID, dedicated primary API source ID and feed label. Keep the profile disabled, upload the service-account JSON over HTTPS, and save. The private key is never returned in the page; a new file explicitly replaces it. Storage must be outside the web root and server aliases. Each store/language has an independent profile; use distinct product keys across stores/currencies.

Legacy taxonomy tables are optional: native category Google Product Category IDs are authoritative. If the old tables are absent, the page does not load their mapping list or attempt to recreate them on a read. Explicit import or installation initializes the optional mapping tables.

The status selector appears beside store and language; save the profile to apply it. The language options show their actual configured URL prefixes, including language-directory prefixes, and the prefix is inherited, not manually entered. The API inherits the native XML currency; use the **XML** tab to select an enabled store currency. This is not a per-currency publisher: do not select a currency that differs from the anonymous landing page. ID examples are placeholders, not actual credentials. CRON command and full crontab line are visible before the first save; configure the job only after saving and enabling the profile. A warning appears when the feed currency differs from the store default; check an anonymous landing page before sending. Each store/language requires a separate profile. Select **Preview** to validate the actual storefront XML without sending products to Google, and **Check connection** to verify authentication and source identity (read-only Google requests). Confirm exclusive source ownership and enable only after these checks. If migrating an existing file feed, enter its exact old primary FILE source ID, keep the same language, feed label and product IDs, compare the preview's sample IDs with Merchant Center, and stop all scheduled/file uploads before enabling. Start with a single small manual batch, confirm ownership and serving status, then schedule the remaining catalogue. After migration, disable the profile, clear the old-source ID, and re-enable before removing the old source in Merchant Center. Copy the generated command into your hosting cron panel, with schedule `0 */12 * * *` and the installed PHP 8.2–8.6 binary. The CLI `tick` checks prices and stock every 12 hours and the full catalogue every 24 hours (including new offers and changed metadata). The intermediate request uses the compact native inventory response and validates language, currency, item IDs and completeness before merging with the previously validated catalogue; new IDs wait for the full check. It processes successive bounded batches for up to 30 minutes, preserving the queue on interruption or provider backoff. **Send batch** runs one batch immediately; if an older queue is unfinished it resumes it. A more frequent cron may be used for recovery; it does not refresh the catalogue between scheduled checks. OFF does not refresh or send. No cron entry is installed automatically. For a large initial catalogue allow time for all batches; only changed or 25-day-old accepted items are transmitted. A failed refresh retains the previous file but does not publish on that run.

The native feed retains product IDs and new/used/refurbished condition. Native availability follows the existing whole-unit CodeCart storefront. Fractional-quantity extensions must keep their actual purchasable status, XML and structured data aligned; this integration does not change checkout quantity handling. Google requires an actual shipping date for preorder/backorder; missing dates are reported in preview and rejected locally (code 422, no Google write), not invented. The native feed currently has no dedicated dispatch-date field. Review those offers before enabling. The accepted counter is not Google approval. Missing offers are warnings for deliberate review, not automatic deletion. Other primary sources are blocked by default. Explicit migration permits replacing only the verified original primary FILE source with the same exact product key. No unrelated source is overwritten or deleted. Do not select a new label merely to bypass conflicts because that can create duplicates.

Read-only source verification and send use actual Google API only after explicit operator actions or an enabled cron; automated tests mock the transport. This is not a live authentication certification.

## Requirements and activation (English)

* The CLI is disabled until an administrator configures and explicitly enables a profile. No automatic Google calls or background jobs are added by installation. The existing standalone CLI remains supported.
* PHP 8.2 or newer with cURL, OpenSSL, XMLReader, SimpleXML and mbstring; valid TLS certificates; a local filesystem with working flock and atomic rename.
* In Google Cloud, enable Merchant API and register the developer project for Merchant Center. Create a service account, grant it the appropriate Merchant Center access and download its own JSON key. Never send this key in chat, in Git or through a URL.
* In Merchant Center, configure an **online primary API data source**, with a dedicated combination of content language and feed label. This implementation deliberately requires explicit matching values on the data source. Use a unique feed label for each store/currency and intended target market (1–20 uppercase letters, digits or hyphens; no underscores). Do not simultaneously publish the same catalog through both API and file sources for the same destination; make any migration separately in Merchant Center.
* The CLI verifies the source via GET and checks an existing processed product's primary source before inserting a changed product. It refuses to move products from another source by default; only the explicitly confirmed, exact original primary FILE source may be migrated through the admin profile. Google processing is asynchronous, so exclusive ownership of the chosen label/source remains essential; a GET returning 404 is not a guarantee against a concurrent publisher.
* Keep all configurations for the same Merchant account in one private directory (mode 0700, outside the web root and any web-server aliases). Each configuration, JSON key and exported snapshot must be 0600. A durable local binding prevents reuse of an account/language/label for another store, source or currency within this directory.

Example config file `/home/shop/merchant-private/store7-en-dkk.json` (replace all example values with your own; copy the actual service-account key into the same private directory):

```json
{
  "enabled": false,
  "store_id": 7,
  "store_url": "https://shop.example/shop/",
  "account_id": "123456789",
  "data_source_id": "987654321",
  "content_language": "en",
  "feed_label": "DK-S7",
  "currency": "DKK",
  "snapshot": "store7-en-dkk.xml",
  "service_account": "store7-service-account.json",
  "batch_size": 50,
  "max_snapshot_age_seconds": 3600
}
```

Export the **actual public feed URL** shown in the store's native Google Base settings. Confirm the operator-selected content_language and currency before publishing; the native XML has no reliable language marker, so language is not inferred or validated by the CLI. Replace the local snapshot atomically only after a successful download. The example is illustrative, not a live site:

```sh
umask 077
cd /home/shop/merchant-private
tmp=$(mktemp ./merchant-feed.XXXXXX)
if curl --fail --silent --show-error --proto '=https' --connect-timeout 10 --max-time 120 \
  'https://shop.example/shop/google-merchant-en-gb.xml' -o "$tmp"; then
  chmod 600 "$tmp" && mv -f "$tmp" store7-en-dkk.xml
else
  rm -f "$tmp"
fi
```

Alternatively copy the already-generated native XML snapshot to a temporary file and atomically rename it. Do not export the feed for a different storefront. The CLI validates storefront origin/path and currency for every offer. This guards different domains and non-overlapping store paths, but cannot distinguish overlapping roots on the same origin (for example a parent store at / and another at /shop/). The operator must select the correct native feed for such stores. Each snapshot is limited to 50 MiB, 100,000 products and 128 KiB per XML product; malformed, duplicate or wrong-store/currency entries block the entire queue.

From the installed storefront directory:

```sh
php system/cli/merchant_api_sync.php /home/shop/merchant-private/store7-en-dkk.json preview
php system/cli/merchant_api_sync.php /home/shop/merchant-private/store7-en-dkk.json status
```

Preview validates the input with **no** calls to Google and no state changes. Once happy with the preview, enable the config explicitly and run:

```sh
php system/cli/merchant_api_sync.php /home/shop/merchant-private/store7-en-dkk.json sync
```

A successful input response means the update was accepted for processing, **not** that the product is approved or live. View its final status in Merchant Center. No Google account or live products are touched during CodeCart tests.

If you choose automation, schedule fresh exports at a suitable cadence (e.g. every 30 minutes), then invoke the sync command every five minutes using your hosting control panel or operating-system cron. Do not enable the built-in ordinary XML scheduler in Merchant Center for the same target catalog. For large initial catalogs, configure a suitable batch and snapshot age: the default is 50 attempted offers per batch, maximum 200 (45-second batch guard retained); snapshots expire after an hour by default (maximum 24 hours). A stable snapshot is completed before taking a newer one, unless it has expired; avoid refreshing snapshots faster than the initial queue can be processed. Remove the cron job or set enabled to false to stop immediately.

### Operational behavior

* Queue and per-offer fingerprints survive process restarts in the private directory. Separate state is bound to the exact store, source, language, currency and label. Keep the directory when updating CodeCart; back it up separately from public web assets.
* Identical accepted payloads are skipped for 25 days, then refreshed from a fresh snapshot. Each retry uses the same product identity and data source; there is no duplicate append. Per run there are limited product writes and at most 1,000 scanned queue records, with a wall-time guard. HTTP 429 and server/transport errors persist an exponential retry delay and respect Retry-After (capped at 24 hours). Credential and response bodies are never printed.
* HTTP 400 rejections and 409 ownership conflicts are counted, the last rejected offer ID/status is recorded, and the same rejected payload is not retried for 24 hours. Use Merchant Center and corrected snapshots for product-specific fixes. Empty snapshots never replace an active queue.
* `status` reports progress, accepted count, rejected count, retry time and a sample of unresolved absent IDs accumulated across snapshots. Warnings persist until an offer reappears or the operator explicitly acknowledges that offer after checking Merchant Center. Nonzero CLI exit status flags retry/rejected/absent items. A removed product or an invalid item is **not automatically deleted or zeroed** in Merchant Center. Review absent-product warnings and deactivate/remove those entries in Merchant Center as appropriate, otherwise previously submitted listings may remain until Google expires them. After separately resolving an offer, acknowledge its exact ID locally with the command below. This does not call Google or delete any product. The unresolved list is bounded to 100,000 IDs; the publisher refuses a larger warning ledger instead of dropping entries. Do not represent this initial publisher as automatic removal or processed status reconciliation.
* No account, source, advertising campaign or billing settings are created, updated or deleted by this CLI.

```sh
php system/cli/merchant_api_sync.php /home/shop/merchant-private/store7-en-dkk.json acknowledge-absent 123
```


Official documentation: [API authentication](https://developers.google.com/merchant/api/guides/quickstart/authentication), [ProductInput insert](https://developers.google.com/merchant/api/reference/rest/products_v1/accounts.productInputs/insert), [source types](https://developers.google.com/merchant/api/reference/rest/datasources_v1/accounts.dataSources), [processed product](https://developers.google.com/merchant/api/reference/rest/products_v1/accounts.products), [ProductAttributes](https://developers.google.com/merchant/api/reference/rest/products_v1/ProductAttributes).

## Русский

Прямое обновление каталога через Google Merchant API v1 необязательно. Обычный XML продолжает работать. Интеграция выключена по умолчанию и не добавляет запросов на витрину. Встроенный интерфейс: «Дополнения → Каналы продвижения → Google Merchant API». Выбери магазин и язык, сохрани выключенным, загрузи JSON-ключ, проверь фид и подключение, затем включи. Скопируй сформированную команду в CRON (каждые 12 часов). Цены и остатки проверяются дважды в сутки через компактный фид, полный каталог — раз в сутки. CRON отправляет последовательные партии до 30 минут, а незавершённая очередь продолжается при следующем запуске. Ключ хранится только в закрытом хранилище вне вебкорня. Отправка 1 партии доступна вручную. Нет автоматического переноса товаров между источниками и удаления отсутствующих товаров. Для pre-order/backorder нужна реальная дата отправки, которой штатный XML пока не располагает; такие предложения отмечаются при проверке и не отправляются (локальный код 422). Ниже — ручной способ через CLI.

1. В Google Cloud включи Merchant API, зарегистрируй проект разработчика и создай служебный аккаунт. Добавь его в Merchant Center с необходимыми правами.
2. Создай отдельный основной источник типа API с фиксированными языком и меткой фида. Используй уникальную метку для магазина/валюты; не публикуй один каталог параллельно через два источника для одной цели.
3. Создай закрытую папку вне веб-каталога (0700), а файлы конфигурации, ключа и XML сохрани с правами 0600. Пример JSON выше. Не размещай ключ в репозитории и не передавай его через URL.
4. Выгрузи свежий штатный XML-фид, проверь язык и валюту, запусти команду preview из примера. Язык выбирается вручную: XML не содержит надёжной языковой метки. Если магазины находятся на одном домене с вложенными путями (например / и /shop/), проверка адресов не доказывает принадлежность фида нужному магазину; выбери его вручную. Она ничего не отправляет в Google.
5. Если проверка прошла, установи enabled=true и запусти sync. Команда status показывает прогресс. Для автоматической работы настроить внешнее расписание выгрузки XML и выполнения sync не чаще одного раза в пять минут.
6. Повторно отправляются только изменённые или давно не обновлявшиеся товары. Сбой сохраняет очередь, а 429 откладывает следующую попытку. Перед записью проверяется, что товар не принадлежит другому основному источнику. Это не отменяет обязательного выбора отдельного источника.

Важно: при удалении товара из фида CLI показывает предупреждение, но не удаляет товар из Merchant Center автоматически. Предупреждение сохраняется в следующих выгрузках, пока товар не вернётся в фид либо оператор явно не подтвердит обработку конкретного ID командой acknowledge-absent ID после проверки в Merchant Center. Эта команда не отправляет запросов в Google. Проверь отсутствующие предложения и статус обработки в Merchant Center. Успешная отправка не означает одобрение товара. Остановить интеграцию можно через enabled=false или удаление задания cron, не затрагивая обычный XML. Реальная авторизация и обновление товаров требуют твоего аккаунта; автоматические тесты используют фиктивные данные.

## Українська

Пряме оновлення каталогу через Google Merchant API v1 є необов'язковим. Звичайний XML-фід залишається доступним. Інтеграція вимкнена за замовчуванням і не додає запитів на вітрину. Вбудований інтерфейс: «Доповнення → Канали просування → Google Merchant API». Обери магазин і мову, збережи вимкненим, завантаж JSON-ключ, перевір фід і підключення, потім увімкни. Скопіюй команду в CRON (кожні 12 годин). Ціни та залишки перевіряються двічі на добу через компактний фід, повний каталог — раз на добу. CRON надсилає послідовні партії до 30 хвилин, а незавершена черга продовжується при наступному запуску. Ключ зберігається лише в приватному сховищі поза вебкоренем. Одну партію можна надіслати вручну. Перенесення зі старого XML можливе лише при явному зазначенні його ID, перевірці мови та мітки, збігу ID товарів і підтвердженні зупинки старого розкладу. Спочатку надішли невелику партію й перевір Merchant Center. Інші джерела не перезаписуються, відсутні пропозиції автоматично не видаляються. Для preorder/backorder потрібна реальна дата відправлення, якої штатний XML наразі не має; такі пропозиції відхиляються локально (код 422). Нижче — ручний спосіб через CLI.

1. У Google Cloud увімкни Merchant API, зареєструй проєкт розробника, створи службовий обліковий запис та надай йому необхідний доступ у Merchant Center.
2. Створи окреме основне джерело типу API з фіксованими мовою й міткою фіда. Використовуй власну мітку для кожного магазину/валюти та не публікуй той самий каталог паралельно через два джерела для однієї цілі.
3. Створи приватний каталог поза вебкоренем (0700), конфігурацію, ключ та XML збережи з правами 0600. Приклад JSON вище. Не розміщуй ключ у репозиторії й не передавай його через URL.
4. Експортуй актуальний штатний XML-фід, перевір мову і валюту, виконай preview. Мову потрібно обрати вручну: XML не має надійної мовної мітки. Якщо магазини перебувають на одному домені з вкладеними шляхами (наприклад / та /shop/), перевірка адрес не доводить належність фіда до потрібного магазину; обери його вручну. Ця команда нічого не надсилає до Google.
5. Після перевірки встанови enabled=true та виконай sync. Команда status показує стан черги. Для автоматизації налаштуй окремі завдання експорту XML і sync не частіше одного разу на п'ять хвилин.
6. Незмінені товари пропускаються до планового повторного оновлення. Помилки зберігають позицію черги, відповідь 429 відкладає наступну спробу. Перед записом перевіряється належність товару до основного джерела.

Важливо: якщо товар відсутній у новому фіді, CLI попередить про це, але не видалятиме пропозицію в Merchant Center автоматично. Попередження зберігається між наступними експортами, доки товар не повернеться у фід або оператор явно не підтвердить обробку конкретного ID командою acknowledge-absent ID після перевірки в Merchant Center. Команда не надсилає запитів до Google. Перевір відсутні пропозиції та статус обробки в Merchant Center. Успішне надсилання не означає схвалення товару. Для зупинки встанови enabled=false або вимкни cron; звичайний XML-фід не зміниться. Реальна авторизація потребує твого облікового запису; автоматичні тести використовують імітацію відповідей.
