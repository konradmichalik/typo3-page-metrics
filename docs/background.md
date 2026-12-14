# Background

How the extension gets its numbers, what it costs, and how it compares to other extensions.

| Page | What's inside |
| --- | --- |
| [Providers](background/providers.md) | How Matomo, GA4 and the access log are queried, paging and memory, what the access log can measure, how bot traffic is counted |
| [Metrics and widgets](background/metrics.md) | Machine traffic tiles, record attribution, typical page and before/after comparisons, how the dashboard widgets pick and rank what they show |

## Comparison

`typo3_page_metrics` reads an analytics provider you already operate. It tracks nothing itself and sends no data anywhere, which also means it can only show what your provider already collects.

| Extension | What it does | Pick it if |
| --- | --- | --- |
| [TYPO3 Analytics](https://analytics.typo3.com/) (`t3g/analytics`) | The opposite trade-off: a hosted analytics service by TYPO3 GmbH that registers your site, injects its own tracking script and shows the results in the backend | You want analytics *and* the backend integration in one paid package, rather than a backend view onto an analytics setup you already run |
| [matomo_widgets](https://github.com/brotkrueml/typo3-matomo-widgets) | Puts Matomo's own reports on the TYPO3 dashboard, live via the Reporting API. It deliberately stays in Matomo's URL world and does not map anything onto the page tree | You want Matomo's reports as-is |
| [analytics_matomo](https://github.com/maikschneider/analytics-matomo) | Shows a statistics bar for the current page in the page module, queried live from Matomo for that page's URL and cached for an hour. Traffic on record detail URLs or old URLs behind a redirect does not count for the page | You only use Matomo and want that view without an import or tables of its own |
