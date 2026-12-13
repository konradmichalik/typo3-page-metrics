[Docs](../README.md) › [Configuration](../configuration.md) › GA4

# GA4 provider

Reads page views, sessions, key events and traffic channels from a GA4 property through the Google Analytics Data API, for sites without Matomo.

```yaml
pageMetrics:
  enabled: true
  providers:
    ga4:
      propertyId: '123456789'
      serviceAccountKeyFilePath: '%env(GA4_KEY_FILE_PATH)%'
```

Both keys are required. If one is missing, empty or unusable, the provider is not used for the site, without an error. Verified against a live GA4 property: authentication, the Data API's `runReport` call and the daily import work end to end. To show only some of its metrics, see [`providers.<provider>.metrics`](../configuration.md#metrics).

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`propertyId`](#propertyid) | string | none | Numeric GA4 property ID, quoted |
| [`serviceAccountKeyFilePath`](#serviceaccountkeyfilepath) | string | none | Path to the service-account JSON key file |

"Avg. time on page" and "bounce rate" are GA4 approximations, not the same definitions Matomo's tiles use: see each tile's own description text.

## `propertyId`

```yaml
propertyId: '123456789'
```

The numeric property ID from *Admin → Property Details*, not the `G-` measurement ID of the data stream. Quote it: an unquoted number is read as an integer and the provider is not used.

## `serviceAccountKeyFilePath`

```yaml
serviceAccountKeyFilePath: '%env(GA4_KEY_FILE_PATH)%'
```

The path to a Google Cloud service-account JSON key with read access to the property's Data API, never inline credentials. The file must be readable and contain `client_email` and `private_key`. Keep it outside the webroot and version control, and set the path through an environment variable.

<details>
<summary>Setting up the service account, the key file and DDEV</summary>

A service account is Google's mechanism for server-to-server access, without a human user or a browser login. It has to exist in a Google Cloud project and then be given read access to the specific GA4 property.

1. **Enable the Data API.** In the [Google Cloud Console](https://console.cloud.google.com), pick or create a project, then under *APIs & Services → Library* enable the **Google Analytics Data API**.
1. **Create a service account.** Under *APIs & Services → Credentials → Create Credentials → Service account*, give it any name (for example `page-metrics-ga4-reader`). No project-level IAM role is required, GA4 access is granted separately in step 4.
1. **Download a JSON key.** Open the new service account, tab *Keys → Add key → Create new key → JSON*. The file contains `client_email` and `private_key`: treat it exactly like a password.
1. **Grant the service account access to the property.** In [Google Analytics](https://analytics.google.com), go to *Admin → Property Access Management* (or *Account Access Management* if the property-level one is not visible) and add the service account's email address (the `...@<project>.iam.gserviceaccount.com` one from the JSON key) with role **Viewer**. Without this step every import fails with an authentication or permission error; the JSON key alone is not enough.
1. **Note the property ID.** In *Admin → Property Details*, copy the numeric property ID (not the `G-` measurement ID from the data stream).

Place the key file outside the webroot and outside version control, and reference its path through an environment variable, never as a literal path or inline content in `config.yaml`.

For local development with DDEV, `.env` or `.env.local` files are not always read by every project's dotenv setup (some, like the default adapter of `helhum/dotenv-connector`, load only a single `.env` file with no cascade). Setting the variable in `.ddev/config.local.yaml` under `web_environment` works regardless of the project's PHP-level environment loading, since it is injected at the container level:

```yaml
# .ddev/config.local.yaml (gitignored)
web_environment:
  - GA4_KEY_FILE_PATH=/var/www/html/config/ga4/service-account.json
```

</details>

## Key events

```yaml
pageMetrics:
  goals:
    - provider: ga4
      id: 'generate_lead'
      label: 'Lead'
    - provider: ga4
      id: 'purchase'
      label: 'Purchase'
```

GA4 calls a conversion a key event. They are declared in the same [`goals`](../configuration.md#goals) list the [Matomo provider](matomo.md#goals) uses. `id` is the GA4 event name exactly as the property records it.

`revenue` has no equivalent here and fails to load: GA4 reports event value separately from key events, and a revenue tile that quietly counted something else would be worse than none. Each key event becomes one tile, stored as the metric `ga4.key_event.<name>`.

A site with key events sends one additional report per import, filtered server-side to the configured names ([why](../background/providers.md#ga4-reports-and-paging)). A site without them sends exactly the requests it always sent.

## Recent days

GA4's Data API can take 24 to 48 hours to finalize a day's data, so the most recently imported days may be understated. Re-run the import with `--force` periodically (see [`page-metrics:import`](../reference.md#page-metricsimport)) to pick up corrections to those days.

## Traffic channels

Every import also splits a page's sessions by where they came from, shown in the sessions tile's popover (see [Where visitors came from](../usage/page-tiles.md#see-where-visitors-came-from)). Nothing has to be configured for it. It costs one additional report per import and counts sessions that included the page, the same scope as Matomo's ([why](../background/providers.md#ga4-channel-scope)).

| GA4 `sessionDefaultChannelGroup` | Channel |
| --- | --- |
| Direct | Direct |
| Organic Search | Search |
| Organic Social | Social |
| Referral, Organic Video, Organic Shopping | Referral |
| Every paid group, plus Display, Email, Affiliates, Audio, SMS, Mobile Push Notifications and Cross-network | Campaign |
| Unassigned, and any group Google adds later | Other |

GA4 separates paid from organic; Matomo, out of the box, does not, and treats a tagged ad click as a campaign whatever it was bought on. Every paid group therefore folds into `Campaign`, which is also the reading an editor wants ("this came from something we ran"). The one case where the two providers genuinely disagree is described under [Matomo traffic channels](matomo.md#traffic-channels).

A channel group this extension does not know is counted as `Other` rather than dropped, because Google adds groups over time and a split that silently loses traffic is worse than one admitting it cannot name it.

## Large properties

Each report covers the whole retention window and is read in pages of 10000 rows, so a small property needs one request per report and a large one as many as its row count needs. Memory does not grow with the retention window ([why](../background/providers.md#ga4-reports-and-paging)).
