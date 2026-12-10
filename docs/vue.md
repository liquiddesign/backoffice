# Vue aplikace administrace

Rozhodnuto 2. 12. 2026: všechny stránky administrace kreslí Vue 3 (viz [agendy-plan.md](agendy-plan.md),
„Rozhodnuto“). Server (Nette) zůstává zdrojem pravdy; Vue jen kreslí a posílá.

## Jak to funguje (bez zvláštního API)

- Adresy i presentery zůstávají: `/<prefix>/r/<agenda>`, `/edit/<id>`, `/new`, signály `?do=…`.
- Presenter místo Latte šablony zavolá `sendPage('Komponenta', $props)` (`BackofficePresenter`):
  - první načtení → HTML `Shell/templates/app.latte` s daty v `<script id="bo-page">`, spustí se `dist/app.js`;
  - požadavek Vue aplikace (hlavičky `X-Requested-With: XMLHttpRequest` a `X-Backoffice-Page: 1`)
    → JSON `{component, props, shell, flashes}`.
- Odkazy a formuláře uvnitř aplikace jdou přes `frontend/src/router.js`: GET = nová stránka jako JSON,
  POST = tentýž formulář jako v Latte (stejná jména polí, CSRF token, signál `_do`) přes `fetch`.
  Po uložení Nette přesměruje — u AJAXu to sám pošle jako `{"redirect": url}` — a Vue si stránku
  načte. Při chybě ve formuláři přijde stránka s chybami u polí.
- Odkaz mimo `/r/` (staré stránky přes most), chybová stránka nebo soubor se otevře normálně.

Ukládání, validace, oprávnění, log změn, „Vrátit“, háčky agend: beze změny, stejný kód jako pro Latte.

## Data stránek

| Komponenta | Data | Odkud |
|---|---|---|
| `ResourceList` | sloupce, řádky (buňky po typech), filtry, aktivní filtry, stránkování, hromadné akce, odkazy | `ListControl::pageProps()` (sdílí stav s Latte šablonou: `state()`) |
| `ResourceForm` | sekce a pole s HTML jmény, hodnotami, chybami; skrytá pole; upozornění, zámek, smazání | `FormProps::build()` + `ResourcePresenter::prepareForm()` |
| shell | menu, hlavička (drobečky, název, tlačítka), uživatel, prostředí | `ShellContext::payload()` |

## Obecné pohledy (vlastní obrazovky)

Vlastní obrazovka seznamu (`ListView`) přejde do Vue, když vrátí `pageComponent()` a `pageProps()`.
Balík má obecné pohledy, které agenda jen nastaví — bez vlastního Vue kódu v projektu:

| Pohled | Komponenta | Pro co | Příklad |
|---|---|---|---|
| `View\CalendarView` | `CalendarView` | záznamy s datem: rok po měsících, výběr dne do „Přidat“, úprava pod řádkem, mazání, návrh dnů pro prázdný rok | PSE Neobchodní dny (`HolidayResource::createListView()`) |
| `View\RowListView` | `RowListView` | řádky s náhledem: obrázek, název, štítky, adresa; pořadí přetažením a šipkami (hned), přepínač Zobrazit na webu, úprava v řádku nebo na stránce záznamu, přepínač pohledu v hlavičce, náhled bloku z dlaždic | PSE Rychlé odkazy, Slider na homepage |

`CalendarView` (repository, title, dateColumn, texts, proposals): texty přepisují `CalendarView::TEXTS`
(`%d` = rok), `proposals` vrátí pro rok `RRRR-MM-DD → [title, data]` a „Potvrdit“ je uloží (s vyřazenými
dny v `excluded[]`). Latte `render()` zůstává na dobu přechodu (agenda mimo `vue:`).

`RowListView` (repository, row, edit, texts, hint, modes, preview, hiddenColumn, wideImage, numbered,
order, layout): `layout` je `LAYOUT_ROWS` (řádky s malým obrázkem) nebo `LAYOUT_CARDS` (mřížka karet
s obrázkem 150 px a názvem přes něj, karta „Přidat“ na konci); `row(entity, view)` vrátí title, text, image, icon, pills, line, note, shown (viz popis třídy);
`edit` je `EDIT_INLINE` (formulář agendy pod řádkem) nebo `EDIT_PAGE` (Upravit vede na stránku
záznamu); `modes` jsou tlačítka pohledu v hlavičce (`view->mode()`), `preview` náhled vpravo
(`RowListView::PREVIEW`). Přepínač ukládá `hiddenColumn` přes `toggle!` (v seznamu agendy
`checkbox(…)->editable()`), pořadí `reorder!` (`$list->priority()`).

Obrazovka, která formulář agendy neukazuje (`ListView::showsForm()` = false, např. `EDIT_PAGE`), jde
do Vue, i když Vue ještě neumí všechna pole formuláře — ten pak zůstane na stránce záznamu v Latte
(přechod mezi nimi je normální načtení stránky).

## Přechod agend

`backoffice: vue: [slug, …]` — agendy, které už kreslí Vue. Vue převezme agendu jen tehdy, když umí
všechna její pole (`FormProps::SUPPORTED`) a agenda nemá vlastní obrazovku ani není stránka nastavení;
jinak zůstane v Latte sama. Vrácení = slug z `vue:` smazat. Až budou ve Vue všechny agendy, Latte
šablony seznamu a formuláře se smažou.

Zatím umí: seznam (hledání, filtry, řazení, stránkování, výběr a hromadné akce, úpravy v řádku,
„Uložit vše“, pořadí přetažením i šipkami, smazání, Vrátit) a formulář (text, textarea, číslo,
zaškrtávátko, výběr, datum, datum a čas, jazykové texty s vlajkou, obrázek s náhledem a přetažením, soubor (současný s odkazem a velikostí, odstranění
po uložení) a víc souborů najednou (hlídá max_file_uploads), vazba a víc vazeb s hledáním (signál lookup!,
štítky), vnořený seznam (pole řádků, pořadí přetažením i šipkami), formátovaný text (editor aplikace přes RichTextEditor — Vue načte
jeho skripty jednou a při odchodu ze stránky zavolá `BackofficeRichText.destroy(textarea)`);
podmíněná pole, Ctrl S, hlídání neuložených změn). Úprava v řádku (`FormFields compact`) dává
jazykové texty vedle sebe a obrázek na jeden řádek s tlačítky. Chybí:
další vlastní obrazovky (strom…), stránka nastavení, „Kde se používá“, import.

## Build

```bash
cd frontend
npm ci
npm run build      # → ../dist/app.js (commituje se, projekt nic nesestavuje)
```

Vzhled je v `dist/backoffice.css`, sdílený s Latte stránkami — komponenty kreslí tytéž třídy.
