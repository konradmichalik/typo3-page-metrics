[Docs](../README.md) › [Configuration](../configuration.md) › Access

# Access

Who sees the page-metrics tiles and widgets, and who may create markers; the tiles are visible to every backend user by default.

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`tx_typo3pagemetrics.disabled`](#tx_typo3pagemetricsdisabled) | User TSconfig, `0` or `1` | `0` | Hides tiles and widget data for a user or group |

## `tx_typo3pagemetrics.disabled`

```typoscript
tx_typo3pagemetrics.disabled = 1
```

Set in the **User TSconfig** of a backend group or an individual user to hide the tiles for them. It is enforced where the tiles are injected into the page module and on every AJAX route behind them, so a user without access cannot reach the data by calling one of those routes directly either.

## Dashboard widgets

The dashboard widgets only list the sites whose root page the backend user may show (the page's **Show page** permission, within the user's web mounts). With `tx_typo3pagemetrics.disabled = 1` every widget stays empty.

Pages inside a listed site are not filtered any further. A user with a mount on a subpage of a site, but not on its root page, sees no data of that site in the widgets.

## Who may create a marker

Manual annotation records ("Page metrics annotation") follow TYPO3's own permission system. They are created on the page a site names as [`annotations.storagePid`](../configuration.md#annotationsstoragepid), so a backend group needs:

- the table under **Allowed tables** (modify),
- content-edit permission on that page.

The **Add marker** entry in the page module appears only for a user who has both. The storage page it points at comes from the site configuration, not from the request, so the link cannot be aimed at a page its user was never granted. DataHandler enforces the same permissions when the form is saved, so a hand-built URL gains nothing either.
