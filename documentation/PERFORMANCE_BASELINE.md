# CodeCart PRO — performance baseline and measurement protocol

Use a sanitized staging clone of a merchant database and the same PHP version,
theme, modules, products, customer group and server resources in each run.
Do not load-test a live store or publish SQL logs/customer data.

## 1. Baseline before changing code or indexes

- Export two read-only snapshots, before and after the same test:
  `php cli.php db:performance > before.json` and `php cli.php db:performance > after.json`.
  Global database counters include every database on the server. On a shared
  server they cannot be attributed exclusively to this shop. Compare deltas,
  not cumulative lifetime ratios; discard results if Uptime indicates a restart.
- Record PHP SAPI/version, OPcache, memory, process CPU, database CPU and I/O.
  The existing admin PHP profiler samples 10% of requests for 15 minutes.
  Use it in a separate run from the uninstrumented latency baseline.
- In the schema tab, use existing product and category IDs for EXPLAIN.
  This estimates representative query plans, not actual runtime.
- Record cold and warm cache runs separately; repeat each three times.
  Compare p50/p95/p99, requests per second, errors, SQL count/time, peak memory,
  rows examined, temporary disk tables and buffer-pool read deltas.

## 2. Controlled slow-log capture

Only an authorized database administrator on an isolated staging server should
change GLOBAL variables. First save their exact original values:
```sql
SHOW GLOBAL VARIABLES WHERE Variable_name IN
('slow_query_log','long_query_time','log_queries_not_using_indexes',
 'min_examined_row_limit','log_output','log_slow_rate_limit',
 'log_slow_min_examined_row_limit','log_slow_filter');
```

With a dedicated private slow-log FILE destination configured by the DBA, sufficient
free disk space and a predefined stop time, enable slow_query_log and
long_query_time=0.1 for a short measurement window. Reconnect benchmark DB
sessions: changing a GLOBAL default need not affect existing sessions.
For a separate non-indexed-query capture, enable log_queries_not_using_indexes
and set min_examined_row_limit to a conservative value, e.g. 1000. This can
exclude otherwise slow queries, so do not use that filter for the first capture.
Use server-specific throttling only when supported and record it.
Stop and restore every original variable even on failure. Avoid TABLE logging,
general logging and automatic GLOBAL changes by the web application. SQL
logs may contain personal data, tokens, prices and other confidential literals.
Store outside the document root with restricted access, bounded rotation and
short retention; never upload raw logs to GitHub.

Analyze locally with `pt-query-digest /private/path/slow.log`. Prioritize total
query time, execution count, rows examined, p95 and lock time. Review query
plans against the actual schema. A full scan on a tiny table is not automatically
a problem. Retain sanitized aggregate results only.

## 3. k6 on authorized staging

```sh
k6 run -e CONFIRM_STAGING=YES -e BASE_URL=https://staging.example.invalid \
  -e CATEGORY_ID=12 -e PRODUCT_ID=34 -e SEARCH_TERM=fixture \
  -e EXPECT_PRODUCT=fixture -e VUS=2 -e DURATION_SECONDS=60 \
  --summary-export=baseline.json tools/performance/catalog.k6.js
```

Replace fixture values. Optional FORUM_PATH is a verified same-site route only
when a forum extension actually exists. Start with two users; repeat with 5,
10 and 25 only after verifying capacity. Default p95 threshold 1500 ms is a
provisional budget, adjustable with P95_MS; HTTP failure <1%, checks >99%.
No automatic load against public merchant sites, no checkout submission or
order creation. The cart scenario measures display only, not add/update/remove;
measure mutation on an isolated fixture separately. Redirects fail explicitly;
use the final canonical test host/routes or adapt the staging fixture.
This is HTTP timing, not Lighthouse/browser rendering. Browser tests remain
separate. Do not mix profiling overhead into baseline timings.

## 4. Deep profiling and optimization

Use SPX or Blackfire only in a separate controlled session on supported PHP
builds. Protect any profiling UI with network restrictions and authentication.
No publicly accessible profiler or permanent all-request instrumentation.
Rank actual bottlenecks, then normalize schema, verify candidate indexes and
remove N+1. Compare identical catalog result sets, group-specific prices,
discount date boundaries and stock sorting before accepting performance changes.

Redis sessions require correct persistence, eviction policy and locking.
Full-page cache must exclude authenticated users, personal prices, cart,
checkout, CSRF/session data and other personalized content. Long-lived PHP
workers require an explicit request-lifecycle reset and compatibility audits
for legacy globals, events, OCMOD, sessions and tenant state. They are not a
drop-in optimization. Consider a separate compiled service only for a measured,
persistent CPU-bound bottleneck after these steps.

References:
- https://mariadb.com/docs/server/server-management/server-monitoring-logs/slow-query-log/slow-query-log-overview
- https://docs.percona.com/percona-toolkit/pt-query-digest.html
- https://grafana.com/docs/k6/latest/using-k6/thresholds/
- https://github.com/NoiseByNorthwest/php-spx

## Catalog hydration QA (2.4.7)

The `catalog_batch_hydration_integration.php` test uses installer DDL and isolated temporary tables. It verifies approved review aggregates, catalog order and visibility, price priorities, customer-group isolation, and equivalence to the prior review queries. The fixture EXPLAIN is diagnostic only: it is not evidence of production speed, and it does not justify adding an index without representative staging measurements.
