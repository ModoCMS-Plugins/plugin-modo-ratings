# Modo Ratings

[English version](README.en.md)

**Oceny treści dla Modo CMS 3.x**: gwiazdki, kciuki i plus/minus dla stron,
wpisów i dowolnych elementów. Głosowanie działa bez logowania, z ochroną przed
wielokrotnym głosem, cooldownem i opcjonalnym `AggregateRating` JSON-LD.

Repozytorium: [ModoCMS-Plugins/plugin-modo-ratings](https://github.com/ModoCMS-Plugins/plugin-modo-ratings)

☕ Wsparcie: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Instalacja

1. Pobierz repozytorium (**Code → Download ZIP**) albo sklonuj je.
2. Skopiuj **zawartość** archiwum do `plugins/modo-ratings/` w instalacji Modo CMS:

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

3. W panelu otwórz **Wtyczki → Wtyczki** i włącz **Modo Ratings**.
4. Otwórz **Wtyczki → Modo Ratings**, aby ustawić typ oceny i ochronę.
5. Wyczyść cache stron (Panel → Cache), jeśli jest włączony.

Wymagania: PHP 8.0+, Modo CMS 3.0+, SQLite 3.

---

## 2. Funkcje

- **Gwiazdki 1–5** z obsługą zmiany głosu,
- **kciuki w górę/dół** z licznikami,
- **plus/minus** z sumą punktów,
- głosowanie gości lub tylko zalogowanych,
- deduplikacja po zahashowanym identyfikatorze (cookie + IP lub konto),
- cooldown między głosami i limit głosów na IP,
- natychmiastowa aktualizacja przez AJAX,
- formularz działa także **bez JavaScriptu**,
- `AggregateRating` JSON-LD dla gwiazdek na stronach i wpisach,
- panel z listą ocenianych elementów i resetem głosów,
- zero CDN, zero Composera, pełne PL/EN.

---

## 3. Shortcode

```text
[modo_rating]
[modo_rating id="12" type="stars"]
[modo_rating id="12" type="thumbs" label="Czy to pomogło?"]
[modo_rating key="product-42" type="updown"]
[modo_rating id="12" readonly="1"]
```

- `id` — ID strony/wpisu albo `page:12`; domyślnie bieżąca strona,
- `key` — własny klucz, np. `product-42`,
- `type` — `stars`, `thumbs` lub `updown`,
- `label` — opcjonalna etykieta,
- `show_count` — `0`/`1`,
- `readonly` — tylko wynik, bez głosowania,
- `schema` — `0`/`1` (tylko gwiazdki).

---

## 4. Funkcje motywu

```php
<?php echo modo_rating(['id' => 12, 'type' => 'stars']); ?>
<?php echo modo_rating_average(12); ?>  // float|null
<?php echo modo_rating_count(12); ?>    // int
```

`modo_rating()` przyjmuje te same argumenty co shortcode.

---

## 5. Ustawienia

| Opcja | Znaczenie |
| --- | --- |
| Domyślny typ | `stars`, `thumbs` lub `updown`. |
| Goście | Czy niezalogowani mogą głosować. |
| Cooldown | Minimalny odstęp między głosami tego samego użytkownika. |
| Limit IP | Maksymalna liczba głosów z jednego IP na godzinę. |
| Kolor gwiazdek | Kolor akcentu. |
| Liczba głosów | Pokazuj licznik przy wyniku. |
| AggregateRating | Dodawaj dane strukturalne dla gwiazdek. |
| Reset sekretu | Unieważnia stare tokeny głosowania. |

---

## 6. Dane i prywatność

Wtyczka tworzy dwie tabele:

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

Nie zapisujemy surowego adresu IP — tylko HMAC z cookie/ip/konta i sekretu.
Dezaktywacja niczego nie usuwa. Pełne odinstalowanie: usuń katalog pluginu,
tabele `modo_rating_*` i klucze `mrt_*` z `settings`.

---

## 7. Cache i AJAX

Głosowanie wysyła POST, więc omija pełnostronicowy cache. Głosujący widzi
natychmiastowy wynik; pozostali odwiedzający mogą widzieć poprzednią średnią do
odświeżenia cache. Reset głosów czyści cache.

---

## 8. Bezpieczeństwo

- podpisane tokeny głosowania (HMAC, ważne 24 h),
- CSRF dla operacji administracyjnych,
- limit per IP i cooldown,
- brak surowych IP w bazie,
- escaping całego wyjścia,
- prepared statements,
- JSON-LD tylko dla rzeczywistych głosów.

---

## 9. Znane ograniczenia

- Jeden głos na element dla danego cookie/konta; po wyczyszczeniu cookies gość
  może głosować ponownie.
- `AggregateRating` dotyczy gwiazdek powiązanych ze stroną/wpisem; kciuki, plus/minus i własne klucze nie mają schema.
- Przy pełnym cache inni użytkownicy mogą widzieć starszą średnią.
- Brak moderacji pojedynczych głosów — dostępny jest reset całości lub elementu.

---

## Inspiracja

- **GS Ratings** — **risingisland**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-gs_Ratings). Inspiracja funkcjonalna; implementacja dla Modo CMS została napisana od zera i nie kopiuje kodu oryginału.

## 10. Licencja

MIT — szczegóły w pliku [LICENSE](LICENSE).
