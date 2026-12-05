# Мультиязычное управление аббревиатурами


## Assistant (Ask · Claude 4.6 Sonnet · 67.1s)

_Thinking:_

The user wants me to continue the analysis and provide recommendations for improving multilingual abbreviation management. I have enough context now. Let me compile the analysis.

Key findings:
1. **DB structure**: Two tables - `abbr` (main: id_abbr, is_active, id_dict, id_group) and `abbr_phrase` (translations: id_abbr_phrase, id_abbr, id_lang, abbr_short, abbr_long). The multilingual structure already EXISTS via `abbr_phrase`.

2. **Admin UI** (`abbr_admin.php`):
   - Navigation filters by language (w1) and group (w2)
   - Browse and edit forms work with one language at a time
   - Adding a new abbreviation automatically creates empty records for all other languages

3. **Frontend** (`class.render.php` → `make_html_abbr`): Queries abbreviations by current site language (`GW_LANG_I + lang_enc`).

4. **Issues / improvement opportunities**:
   - In `edit()`: the toggle on/off uses raw table prefix instead of the proper helper function - a minor consistency issue
   - The browse view only shows one language at a time, so there's no way to see if translations are complete across all languages
   - When editing, you have to switch languages manually to add translations - no multi-language editing interface
   - The browse view doesn't indicate which languages are missing translations
   - The language dropdown only shows languages that already have abbreviation records, so new languages won't appear
   - The `abbr_short` and `abbr_long` fields are stored as `tinyblob` but should probably be `TEXT` or `VARCHAR` for better handling
   - The `id_abbr` field is defined as a 10-digit unsigned integer with auto-increment, but the UI caps it at 4 characters and the help text says max 4 digits - there's a mismatch
   - There's a bug in the add() function's regex pattern that needs fixing
   - Changing `id_lang` in the edit form could accidentally create duplicate records
   - The navigation only pulls languages that already have abbreviations, so new languages won't show up until they have at least one entry
   - There's no index on the `abbr_phrase` table for the `id_abbr` and `id_lang` combination, which would speed up lookups
   - The real solution for multilingual support would be to redesign the form so you can edit all language translations at once instead of bouncing between language tabs

Теперь у меня достаточно информации для полного анализа. Вот детальный разбор текущего состояния и конкретные предложения по улучшению мультиязычного управления.

---

## Текущая архитектура аббревиатур

Данные хранятся в двух таблицах:

```
abbr                          abbr_phrase
────────────────────          ──────────────────────────────────────
id_abbr (PK, AUTO)            id_abbr_phrase (PK, AUTO)
is_active                     id_abbr → abbr.id_abbr (FK)
id_dict                       id_lang  (e.g. "en-utf8", "ru-utf8")
id_group                      abbr_short  (tinyblob)
                              abbr_long   (tinyblob)
```

Мультиязычность уже заложена в схеме через `abbr_phrase` — это правильно. Проблемы находятся в **слое управления и отображения**.

---

## Проблемы и точки улучшения

### 1. UX: редактирование по одному языку за раз

**Сейчас:** чтобы заполнить аббревиатуру на трёх языках, нужно трижды переходить по навигации `w1=en-utf8 → w1=ru-utf8 → w1=lt-utf8`, открывать форму Edit отдельно для каждого.

**Предложение:** форма Edit должна показывать **все языки сразу** — группами полей `abbr_short` / `abbr_long` по каждому языку. SQL уже всё хранит, дело только в форме.

Схема такой формы:

```
ID аббревиатуры: 042   Группа: [Науки ▼]   Словарь: [Все ▼]   [✓] Активна

─── English (en-utf8) ──────────────────────────────
  Краткая форма: [ adj.         ]
  Полная форма:  [ adjective    ]

─── Русский (ru-utf8) ──────────────────────────────
  Краткая форма: [ прил.        ]
  Полная форма:  [ прилагательное ]

─── Литовский (lt-utf8) ────────────────────────────
  Краткая форма: [              ]   ← пусто — визуально видно
  Полная форма:  [              ]
```

В `arPost` передавать как `arPost[phrases][en-utf8][abbr_short]` и т.д. В `edit()` делать `gw_sql_update` / `gw_sql_replace` в цикле по языкам.

---

### 2. Browse: нет индикатора полноты переводов

**Сейчас:** список показывает одну строку на аббревиатуру, переключение языка показывает только те, у которых заполнен выбранный язык. Пустые переводы просто пропадают из вида.

**Предложение:** добавить в browse колонку с флажками языков (или процент заполненности), чтобы сразу было видно, какие переводы отсутствуют.

```sql
-- Запрос для подсчёта заполненных языков у каждой аббревиатуры
SELECT a.id_abbr, a.is_active,
       GROUP_CONCAT(
           CASE WHEN b.abbr_short != '' THEN b.id_lang END
       ) AS langs_filled,
       COUNT(b.id_abbr_phrase) AS total_langs
FROM `{prefix}abbr` AS a
LEFT JOIN `{prefix}abbr_phrase` AS b ON a.id_abbr = b.id_abbr
WHERE a.id_group = %d
GROUP BY a.id_abbr
ORDER BY a.id_abbr
```

---

### 3. `get-abbr-lang` не учитывает новые языки

**Сейчас** (в `abbr-mysqli410.php`):
```sql
SELECT b.id_lang
FROM `{prefix}abbr_phrase` AS b
GROUP BY b.id_lang
```
Навигация по языкам строится только из языков, которые **уже есть** в `abbr_phrase`. Если добавить новую локаль в систему, она не появится в меню управления аббревиатурами, пока не будет хотя бы одной записи.

**Предложение:** брать список языков из глобального `$this->gw_this['vars']['ar_languages']` (он уже загружен), а не из самой таблицы. В `_get_nav()` просто итерировать `ar_languages` без запроса.

```php
// Вместо отдельного SQL-запроса get-abbr-lang:
$ar_languages = $this->gw_this['vars']['ar_languages'];
```

Запрос `get-abbr-lang` тогда можно оставить только для определения «первого доступного языка» по умолчанию.

---

### 4. Баг в `add()` — сломанный regex

В `abbr_admin.php`, строка 483:
```php
$q1['id_abbr'] = preg_replace("/![0-9]/", '', $q1['id_abbr']);
```
Здесь `!` не является метасимволом отрицания в POSIX/PCRE. Должно быть:
```php
$q1['id_abbr'] = preg_replace('/[^0-9]/', '', $q1['id_abbr']);
```
Это тихий баг: символы `!`, буквы и т.п. в `id_abbr` не удаляются, что приведёт к некорректной вставке.

---

### 5. Сырой SQL в `edit()` вместо `gw_get_tbl_name()`

Строки 352–367 в `abbr_admin.php` используют:
```php
'UPDATE `' . $this->sys['tbl_prefix'] . 'abbr` ...'
```
В соответствии с архитектурными конвенциями проекта следует использовать `gw_get_tbl_name('abbr')`. Это не критично, но противоречит стандарту.

---

### 6. Схема БД: тип `tinyblob` для текстовых полей

Таблица `abbr_phrase`:
```sql
`abbr_short` tinyblob NOT NULL,
`abbr_long`  tinyblob NOT NULL,
```
`tinyblob` — бинарный тип, максимум 255 байт, без учёта charset/collation. Для текстовых значений лучше использовать `VARCHAR(255) CHARACTER SET utf8` или `TEXT`. При текущем `ENGINE=InnoDB DEFAULT CHARSET=utf8` `tinyblob` работает, но теряется сортировка и case-insensitive сравнение.

---

### 7. Отсутствует индекс для частого запроса

`get-abbr-code` и `get-abbr-adm` фильтруют по `id_lang` и `id_abbr` через JOIN. В `abbr_phrase` нет составного индекса:
```sql
ALTER TABLE `{prefix}abbr_phrase`
  ADD INDEX `idx_abbr_lang` (`id_abbr`, `id_lang`);
```
Это особенно важно при большом количестве аббревиатур.

---

### 8. Форма Edit позволяет менять `id_lang`

В форме `get_form_abbr()` поле `arPost[id_lang]` — это `<select>`. При изменении языка в Edit-режиме может возникнуть дублирующая запись в `abbr_phrase` (один `id_abbr` с двумя строками `id_lang = 'en-utf8'`), если запись для нового языка уже существует. `gw_sql_update` не защищает от этого.

**Рекомендация:** в Edit-режиме убрать возможность менять `id_lang` (отображать его как `disabled` текст), либо делать `REPLACE INTO` вместо `UPDATE`.

---

## Приоритетный план улучшений

| Приоритет | Изменение | Файлы |
|---|---|---|
| 🔴 Баг | Исправить regex `/![0-9]/` → `/[^0-9]/` | `abbr_admin.php:483` |
| 🟠 UX | Инлайн-редактирование всех языков в одной форме | `abbr_admin.php`, `abbr-mysqli410.php` |
| 🟠 UX | Индикатор заполненности переводов в Browse | `abbr_admin.php`, `abbr-mysqli410.php` |
| 🟡 Стиль | Заменить `$this->sys['tbl_prefix'].'abbr'` на `gw_get_tbl_name()` | `abbr_admin.php:352,366,563,564` |
| 🟡 UX | Брать список языков из `ar_languages`, не из SQL | `abbr_admin.php:_get_nav()` |
| 🟢 Схема | Добавить индекс на `abbr_phrase(id_abbr, id_lang)` | SQL-миграция |
| 🟢 Схема | `tinyblob` → `VARCHAR(255)` для abbr_short/long | SQL-миграция |

Самая ценная с точки зрения опыта редактора — это **пункт 1 (инлайн-редактирование всех языков)**. Именно он устраняет главную боль мультиязычного управления: вместо N переходов по навигации — одна форма, одно сохранение.

---

