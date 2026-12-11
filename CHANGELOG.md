# Changelog

## 1.0.0 – 2026-12-11

- First public release.
- Stars (1–5), thumbs up/down and plus/minus ratings.
- Shortcode `[modo_rating]` and template helpers `modo_rating()`,
  `modo_rating_average()`, `modo_rating_count()`.
- Guest voting, optional login-only mode, cooldown and per-IP rate limit.
- Hashed voter identity (cookie + IP or account), no raw IP storage.
- AJAX updates with a no-JavaScript fallback.
- `AggregateRating` JSON-LD for stars.
- Admin dashboard with rated items, vote counts and reset tools.
- Settings for default type, guests, cooldown, rate limit, colour, counter,
  schema and secret reset.
- PL/EN interface, no CDN and no Composer dependencies.
