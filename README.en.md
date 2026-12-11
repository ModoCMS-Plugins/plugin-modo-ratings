# Modo Ratings

[Polska wersja](README.md)

**Content ratings for Modo CMS 3.x**: stars, thumbs and plus/minus for pages,
posts and custom elements. Guest voting works without login, with duplicate
protection, cooldown and optional `AggregateRating` JSON-LD.

Repository: [ModoCMS-Plugins/plugin-modo-ratings](https://github.com/ModoCMS-Plugins/plugin-modo-ratings)

☕ Support: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Installation

1. Download the repository (**Code → Download ZIP**) or clone it.
2. Copy the **contents** of the archive into `plugins/modo-ratings/` in your Modo CMS installation:

   ```text
   plugins/
   └── modo-ratings/
       ├── modo-ratings.php
       ├── plugin.json
       ├── assets/
       │   ├── admin.css
       │   ├── admin.js
       │   ├── ratings.css
       │   ├── ratings.js
       │   └── lang/
       │       ├── pl.php
       │       └── en.php
       ├── README.md
       ├── README.en.md
       ├── CHANGELOG.md
       └── LICENSE
   ```

3. In the admin open **Plugins → Plugins** and enable **Modo Ratings**.
4. Open **Plugins → Modo Ratings** to choose the rating type and protection.
5. Clear the page cache (Admin → Cache) if caching is enabled.

Requirements: PHP 8.0+, Modo CMS 3.0+, SQLite 3.

---

## 2. Features

- **1–5 stars** with vote changes,
- **thumbs up/down** with counters,
- **plus/minus** with a score,
- guest voting or signed-in users only,
- duplicate protection with a hashed identity (cookie + IP or account),
- cooldown between votes and a per-IP vote limit,
- instant AJAX updates,
- the form also works **without JavaScript**,
- `AggregateRating` JSON-LD for stars on pages and posts,
- admin list of rated items and vote resets,
- no CDN, no Composer, full PL/EN.

---

## 3. Shortcode

```text
[modo_rating]
[modo_rating id="12" type="stars"]
[modo_rating id="12" type="thumbs" label="Was this helpful?"]
[modo_rating key="product-42" type="updown"]
[modo_rating id="12" readonly="1"]
```

- `id` — page/post ID or `page:12`; defaults to the current page,
- `key` — custom key, e.g. `product-42`,
- `type` — `stars`, `thumbs` or `updown`,
- `label` — optional label,
- `show_count` — `0`/`1`,
- `readonly` — result only, no voting,
- `schema` — `0`/`1` (stars only).

---

## 4. Template functions

```php
<?php echo modo_rating(['id' => 12, 'type' => 'stars']); ?>
<?php echo modo_rating_average(12); ?>  // float|null
<?php echo modo_rating_count(12); ?>    // int
```

`modo_rating()` accepts the same arguments as the shortcode.

---

## 5. Settings

| Option | Meaning |
| --- | --- |
| Default type | `stars`, `thumbs` or `updown`. |
| Guests | Whether signed-out visitors can vote. |
| Cooldown | Minimum interval between votes from the same user. |
| IP limit | Maximum votes from one IP per hour. |
| Star colour | Accent colour. |
| Vote count | Show the counter next to the result. |
| AggregateRating | Add structured data for stars. |
| Reset secret | Invalidates old voting tokens. |

---

## 6. Data and privacy

The plugin creates two tables:

```sql
CREATE TABLE modo_rating_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    item_key TEXT NOT NULL UNIQUE,
    page_id INTEGER REFERENCES pages(id) ON DELETE SET NULL,
    rating_type TEXT NOT NULL DEFAULT 'stars',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE modo_rating_votes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    item_id INTEGER NOT NULL REFERENCES modo_rating_items(id) ON DELETE CASCADE,
    value INTEGER NOT NULL,
    voter_hash TEXT NOT NULL,
    user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(item_id, voter_hash)
);
```

No raw IP address is stored — only an HMAC of cookie/IP/account and the secret.
Deactivation removes nothing. Full uninstall: delete the plugin folder, the
`modo_rating_*` tables and the `mrt_*` keys from `settings`.

---

## 7. Cache and AJAX

Voting sends a POST request, so it bypasses the full-page cache. The voter sees
an instant result; other visitors may see the previous average until the cache
refreshes. Resetting votes purges the page cache.

---

## 8. Security

- signed voting tokens (HMAC, valid for 24 h),
- CSRF on admin operations,
- per-IP limit and cooldown,
- no raw IP addresses in the database,
- escaped output,
- prepared statements,
- JSON-LD only for real votes.

---

## 9. Known limitations

- One vote per item per cookie/account; clearing cookies lets a guest vote again.
- `AggregateRating` applies to stars attached to a page/post; thumbs, plus/minus and custom keys have no schema.
- With full-page cache other visitors may see a slightly older average.
- There is no per-vote moderation — only per-item or global reset.

---

## Credits

- **GS Ratings** — **risingisland**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-gs_Ratings). Functional inspiration only; the Modo CMS implementation was written independently and does not copy the original code.

## 10. License

MIT — see [LICENSE](LICENSE).
