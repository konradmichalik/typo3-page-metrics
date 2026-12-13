# Reference

The console commands of the extension. Run them with `vendor/bin/typo3`, in DDEV with `ddev exec vendor/bin/typo3`.

| Command | Purpose |
| --- | --- |
| [`page-metrics:import`](#page-metricsimport) | Import metrics and annotations from every configured provider |
| [`page-metrics:analyze`](#page-metricsanalyze) | Analyze access logs ad hoc, without writing to the database |

## `page-metrics:import`

Imports page metrics and annotations from the providers configured for each site, from the day after the last imported one up to today. Schedule it in the TYPO3 Scheduler with the task "Execute console commands".

```bash
vendor/bin/typo3 page-metrics:import [--force]
```

| Option | Meaning |
| --- | --- |
| `--force` | Re-import the full retention window, ignoring the stored import state |

```bash
vendor/bin/typo3 page-metrics:import --force
```

```text
Imported 64 fact(s) for "accesslog" on site "main" from 2025-11-08 to 2026-12-13.
Imported 8 annotation(s) for site "main".
```

- Sites with `pageMetrics.enabled` off are skipped. Without stored state a provider starts [`retentionDays`](configuration.md#retentiondays) before today, as with `--force`.
- Annotations always cover the full retention window, because they are one request and stored idempotently.
- A failing provider is reported as `Failed to import provider "<provider>" for site "<site>": <message>`, a failing annotation import as `Failed to import annotations for site "<site>": <message>`. The run continues with the next one and then exits with `1`.
- A malformed `pageMetrics` configuration is not caught: it aborts the whole run at that site, before later sites are imported and without pruning. See [Configuration](configuration.md).
- Only a run without failures deletes rows older than the longest `retentionDays` of all enabled sites, so an outage costs no history on top of the missed days.
- GA4 may revise its last 24 to 48 hours. Run `--force` periodically to pick up those corrections, see [GA4](configuration/ga4.md).

## `page-metrics:analyze`

Classifies the bot traffic of one or more access logs and prints it as tables. Nothing is written to the database, and no site configuration is needed.

```bash
vendor/bin/typo3 page-metrics:analyze [--since=<YYYY-MM-DD>] [--top=<n>] [--] <paths>...
```

| Argument or option | Default | Meaning |
| --- | --- | --- |
| `paths` | required | One or more log files or directories. Directories are searched recursively for readable files whose name looks like a log (`access`, `error` or `varnish` as a name part, or `.log` in the name, such as `x.log`, `x.log.1` or `x.log.gz`) |
| `--since` | none | Only entries on or after this date, as `YYYY-MM-DD` |
| `--top` | `10` | Rows per agent and URL table, at least 1 |

```bash
vendor/bin/typo3 page-metrics:analyze /var/log/nginx/example.com-access.log --top 3
```

<details>
<summary>Example output for a log with three days of mixed traffic</summary>

```text
Overview
--------

 ------------ ------ ---------- ----------------- ------------
  Bucket       Hits   OK (2xx)   Forbidden (403)   Suspicious
 ------------ ------ ---------- ----------------- ------------
  ai_crawler   10     9          0                 1
  ai_chatbot   10     10         0                 0
  search       14     13         0                 1
  social       9      9          0                 0
  tool         8      7          0                 1
 ------------ ------ ---------- ----------------- ------------

Agents: ai_crawler
------------------

 -------- ------ ---------- ------------
  Agent    Hits   OK (2xx)   Suspicious
 -------- ------ ---------- ------------
  GPTBot   10     9          1
 -------- ------ ---------- ------------

Agents: ai_chatbot
------------------

 -------------- ------ ---------- ------------
  Agent          Hits   OK (2xx)   Suspicious
 -------------- ------ ---------- ------------
  ChatGPT-User   10     10         0
 -------------- ------ ---------- ------------

Agents: search
--------------

 ----------- ------ ---------- ------------
  Agent       Hits   OK (2xx)   Suspicious
 ----------- ------ ---------- ------------
  Googlebot   14     13         1
 ----------- ------ ---------- ------------

Agents: social
--------------

 --------------------- ------ ---------- ------------
  Agent                 Hits   OK (2xx)   Suspicious
 --------------------- ------ ---------- ------------
  facebookexternalhit   9      9          0
 --------------------- ------ ---------- ------------

Agents: tool
------------

 ------- ------ ---------- ------------
  Agent   Hits   OK (2xx)   Suspicious
 ------- ------ ---------- ------------
  curl/   8      7          1
 ------- ------ ---------- ------------

Top URLs: ai_chatbot
--------------------

 ---------- -------- ------
  URL        Status   Hits
 ---------- -------- ------
  /about     200      4
  /blog      200      2
  /contact   200      2
 ---------- -------- ------

Top URLs: ai_crawler
--------------------

 ---------- -------- ------
  URL        Status   Hits
 ---------- -------- ------
  /          200      2
  /contact   200      2
  /blog      200      2
 ---------- -------- ------
```

</details>

The overview has one row per bot bucket (see [Bot traffic metrics](configuration/accesslog.md#bot-traffic-metrics)) with hits, successful and forbidden responses and suspicious hits: a known bot's user agent on a path real bots do not use. An agent table follows per bucket, and a top-URL table for each of the two AI buckets.

The command exits with `1` when `--since` is not a valid `YYYY-MM-DD` date, when no readable log file is found, or when no line was counted, for example because `--since` lies after the last entry. A file that becomes unreadable while it is read is skipped with a warning.
