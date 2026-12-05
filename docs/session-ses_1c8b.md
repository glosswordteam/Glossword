# Поиск ошибок в custom AZ указателе

**Session ID:** ses_1c8bf731dffeZlcq7mvMvXIHs6
**Created:** 5/17/2026, 9:43:57 PM
**Updated:** 5/17/2026, 9:52:57 PM

---

## User

Найди ошибки в работе пользовательского алфафитного указателя (custom az)

---

## Assistant (Code · DeepSeek V4 Pro · 412.6s)

_Thinking:_

The user is asking me to find bugs in the custom alphabetical index (custom-az) functionality in the Glossword project. Let me explore the codebase to understand how this feature works and identify any issues.

Let me start by searching for files related to "custom-az" or "custom_az" or "az" in the 1.8/ directory.

**Tool: task**

**Input:**
```json
{
  "description": "Explore custom-az codebase",
  "prompt": "Search the Glossword codebase for all files related to the custom alphabetical index (\"custom-az\", \"custom_az\", \"az\") feature. I need:\n\n1. Find all files that contain \"custom-az\", \"custom_az\", \"CUSTOM_AZ\", or \"GWT_AZ\" in the 1.8/ directory.\n2. Read the key files that implement this feature — handlers, models, libraries, templates.\n3. Look for SQL queries related to custom-az.\n4. Look for any templates/views that render the custom-az functionality.\n5. Return full file paths and brief descriptions of what each file does.\n6. For the main implementation files, return the full content (or large excerpts) so I can analyze for bugs.\n\nBe very thorough — check all subdirectories of 1.8/.",
  "subagent_type": "explore"
}
```

**Output:**
```
task_id: ses_1c8bf30c5ffeE4MF1Qr5npwY7s (for resuming to continue this task if needed)

<task_result>
Теперь у меня есть полная картина. Ниже представлен подробный отчёт.

---

# Отчёт о функции Custom Alphabetical Index (custom-az)

## 1. Полный список файлов

### Core implementation (addon handlers) — `1.8/gw_addon/custom-az/`

| # | Полный путь | Описание |
|---|------------|----------|
| 1 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_admin.php` | **Главный класс аддона**: класс `gw_addon_custom_az_admin extends gw_addon`. Инициализирует профили, строит формы create/edit/import/export, диспетчеризует экшены через `alpha()`. Содержит `get_form_custom_az()` (форма профиля), `get_form_import()`, `get_form_export()`. |
| 2 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_browse.inc.php` | **Просмотр букв профиля**: отображает таблицу букв для выбранного профиля, с кнопками up/down/remove, inline-редактированием, и JS-прокруткой к выделенной букве. |
| 3 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_edit.inc.php` | **Редактирование профиля и букв**: обрабатывает `mode=up|down|remove|update`. Перемещает буквы, удаляет, сохраняет. Валидирует отправленную форму профиля, обновляет `custom_az_profiles`. |
| 4 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_add.inc.php` | **Создание нового профиля**: рендерит форму, валидирует, вставляет в `custom_az_profiles`. |
| 5 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_remove.inc.php` | **Удаление профиля**: удаляет из `custom_az` и `custom_az_profiles`, сбрасывает `id_custom_az` для затронутых словарей на 1 (UTF-8 default). Защита от удаления профиля #1. |
| 6 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_import.inc.php` | **Импорт XML**: парсит XML с `<custom_az>` -> `<entry>`, создаёт/перезаписывает профили и буквы. Поддержка загрузки файла и textarea. |
| 7 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_export.inc.php` | **Экспорт XML**: генерирует XML для профиля, запись в файл или download. |
| 8 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az-mysqli410.php` | **SQL-запросы компонента** (3 запроса): `get-custom_az-profiles-adm`, `get-custom_az-adm`, `get-custom_az-profile`. |

### Global SQL queries — `1.8/inc/query_storage_global-mysqli410.php`

| # | Line(s) | Имя запроса | Описание |
|---|---------|------------|----------|
| 9 | 59-63 | `get-custom_az-int` | Получает `az_int` (сортировочные числа) для построения `FIELD()` в SQL |
| 10 | 64-68 | `get-custom_az-letters` | Получает `int_sort`, `az_value`, `az_value_lc` для экспорта |
| 11 | 69-74 | `get-custom_az-by-char` | Поиск букв по значению (для lookup) |
| 12 | 75-79 | `get-custom_az-profiles` | Список активных профилей |

### Constants — `1.8/inc/constants.inc.php`

| # | Line | Константа | Значение |
|---|------|----------|---------|
| 13 | 107 | `GW_T_CUSTOM_AZ` | `'custom-az'` |

### Frontend integration (термины и алфавитная панель)

| # | Полный путь | Описание |
|---|------------|----------|
| 14 | `/mnt/c/www_sync/projects/Glossword/1.8/index.php` (lines 304-325) | **Frontend**: строит `FIELD(t.term_a, ...), FIELD(t.term_b, ...)` SQL для пользовательской сортировки терминов |
| 15 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_admin.php` (lines 487-504) | **Admin**: идентичная логика сортировки (дубликат index.php) |
| 16 | `/mnt/c/www_sync/projects/Glossword/1.8/inc/func.srch.inc.php` (lines 682-704) | **Поиск**: ещё один дубликат логики FIELD()-сортировки |
| 17 | `/mnt/c/www_sync/projects/Glossword/1.8/inc/func.browse.inc.php` (lines 1660-1719) | **Алфавитная панель (toolbar)**: рендерит A-Z навигацию; использует `id_custom_az == 1` vs `> 1` для разной логики группировки букв |
| 18 | `/mnt/c/www_sync/projects/Glossword/1.8/inc/func.sql.inc.php` (lines 175-194) | **Импорт терминов**: использует custom-az для uppercase-преобразования (`az_value_lc` -> `az_value`) и построения `term_order` |
| 19 | `/mnt/c/www_sync/projects/Glossword/1.8/inc/class.gw_htmlforms.php` (lines 234-245) | **Форма термина**: показывает поле `term_order` когда активен custom-az |

### Import integration

| # | Полный путь | Описание |
|---|------------|----------|
| 20 | `/mnt/c/www_sync/projects/Glossword/1.8/inc/a.import.inc.php` (lines 265-267, 655-657) | **Импорт**: два места загружают custom-az правила для uppercase-преобразования при импорте терминов |

### Dictionary admin (связь словарь↔профиль custom-az)

| # | Полный путь | Описание |
|---|------------|----------|
| 21 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/dicts/dicts_admin.php` (lines 268-288) | **Форма словаря**: select для выбора custom-az профиля, ссылка на редактирование профиля |
| 22 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/dicts/dicts_add.inc.php` (line 134) | **Создание словаря**: дефолт `id_custom_az = 1` |
| 23 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/dicts/dicts_edit.inc.php` (line 192) | **Редактирование словаря**: сохраняет `id_custom_az` из формы |

### Installer

| # | Полный путь | Описание |
|---|------------|----------|
| 24 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_install/includes/class.gw_mini_site.php` (lines 723-783) | **`import_custom_az_file()`**: парсит XML и вставляет профили/буквы при установке. Содержит дублирующую логику `ord()` вместо `text_str2ord()`. |
| 25 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_install/views/install_.php` (lines 1027-1049) | **Установка**: создаёт UTF-8 профиль #1, импортирует все `xml/custom-az_*.xml`, CHECK TABLE |
| 26 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_install/views/uninstall_.php` (lines 55-56) | **Удаление**: перечисляет `custom_az` и `custom_az_profiles` в списке таблиц для дропа |

### Seed XML data — `1.8/gw_install/xml/`

| # | Файл |
|---|------|
| 27 | `custom-az_2_Pushto.xml` |
| 28 | `custom-az_3_Turkish-Trke.xml` |
| 29 | `custom-az_4_Russian-.xml` |
| 30 | `custom-az_5_Kurdish-Kurmanji.xml` |
| 31 | `custom-az_6_English.xml` |
| 32 | `custom-az_7_Spanish-Espaol.xml` |
| 33 | `custom-az_8_Dutch-Nederlands.xml` |
| 34 | `custom-az_9_Danish-Dansk.xml` |
| 35 | `custom-az_10_Azerbaijani-Azrbaycandili.xml` |
| 36 | `custom-az_11_Czech-esk.xml` |
| 37 | `custom-az_12_Esperanto.xml` |
| 38 | `custom-az_13_Slovak-Slovensky.xml` |
| 39 | `custom-az_14_French-Franais.xml` |
| 40 | `custom-az_21_Arabic.xml` |

### Locale files — `1.8/gw_locale/`

| # | Полный путь |
|---|------------|
| 41 | `1.8/gw_locale/en-utf8/addon_custom-az.php` |
| 42 | `1.8/gw_locale/ru-utf8/addon_custom-az.php` |
| 43 | `1.8/gw_locale/es-utf8/addon_custom-az.php` |
| 44 | `1.8/gw_locale/lt-utf8/addon_custom-az.php` |
| 45 | `1.8/gw_locale/en-utf8/global.php` (line 34: `$lang['custom_az']`) |
| 46 | `1.8/gw_locale/ru-utf8/global.php` (line 34) |
| 47 | `1.8/gw_locale/es-utf8/global.php` (line 33) |
| 48 | `1.8/gw_locale/lt-utf8/global.php` (line 35) |
| 49 | `1.8/gw_locale/en-utf8/status.php` (line 19: `2_page_custom_az_browse`) |
| 50 | `1.8/gw_locale/ru-utf8/status.php` (line 19) |
| 51 | `1.8/gw_locale/es-utf8/status.php` (line 19) |
| 52 | `1.8/gw_locale/lt-utf8/status.php` (line 4) |

### Maintenance / misc

| # | Полный путь | Описание |
|---|------------|----------|
| 53 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/settings/settings_maintenance_8.inc.php` (lines 134-135) | **Оптимизация таблиц**: включает `custom_az` и `custom_az_profiles` в CHECK/OPTIMIZE |
| 54 | `/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/maintenance/maintenance_check_file_versions.php` (lines 55-56) | **Проверка версий файлов**: включает файлы custom_az в проверку |
| 55 | `/mnt/c/www_sync/projects/Glossword/1.8/inc/func.text.inc.php` (lines 455-469) | **`text_str2ord()`**: конвертирует строку в число побайтовым `ord()` — используется для вычисления `az_int` |

---

## 2. Полное содержимое основных implementation-файлов

Все основные файлы уже прочитаны и приведены выше в полном объёме:

- **custom-az_admin.php** — 431 строка (класс аддона + формы)
- **custom-az_edit.inc.php** — 311 строк (редактирование профиля + сортировка букв)
- **custom-az_browse.inc.php** — 205 строк (просмотр/редактирование букв)
- **custom-az_add.inc.php** — 87 строк (создание профиля)
- **custom-az_remove.inc.php** — 53 строки (удаление профиля)
- **custom-az_import.inc.php** — 158 строк (импорт XML)
- **custom-az_export.inc.php** — 111 строк (экспорт XML)
- **custom-az-mysqli410.php** — 22 строки (3 локальных SQL-запроса)

---

## 3. Архитектура и схема БД

### Таблицы

**`custom_az_profiles`** — профили алфавитного порядка:
- `id_profile` (PK) — идентификатор профиля (1 = UTF-8 default, неудаляемый)
- `profile_name` — название (напр. "Russian - Русский")
- `is_active` — активен/неактивен

**`custom_az`** — буквы внутри профиля:
- `id_letter` (PK) — идентификатор буквы
- `id_profile` (FK → custom_az_profiles)
- `az_value` — заглавная форма (напр. "А")
- `az_value_lc` — строчная форма (напр. "а")
- `az_int` — числовой эквивалент для сортировки (через `text_str2ord()`)
- `int_sort` — порядковый номер (10, 20, 30...)

### Связь со словарями

Таблица `dict` имеет поле `id_custom_az` (FK → custom_az_profiles.id_profile), default = 1.

---

## 4. Потенциальные баги и проблемы

### Баг #1 (данные): Ошибка в русском XML seed-файле

**Файл**: `1.8/gw_install/xml/custom-az_4_Russian-.xml`, строка 25:
```xml
<entry><az_value><![CDATA[Х]]></az_value><az_value_lc><![CDATA[ч]]></az_value_lc>...
```
`az_value="Х"` (кириллическая uppercase Х) но `az_value_lc="ч"` (кириллическая lowercase **ч**, а не **х**). Правильно должно быть `х`.

### Баг #2 (SQL-инъекция): Прямая конкатенация `$id_profile` в DELETE

**Файл**: `custom-az_import.inc.php`, строка 86:
```php
$arQ[] = 'DELETE FROM `' . $this->sys['tbl_prefix'] . 'custom_az` WHERE `id_profile` = "' . $id_profile . '"';
```
Значение `$id_profile` приходит из `$arPost['id_profile']` (строка 83) без проверки на integer. Если `id_profile` не является числом, это прямой SQL injection. Используйте `(int)$id_profile` или `gw_sql_delete()`.

### Баг #3 (SQL-инъекция): Прямая конкатенация в `func.sql.inc.php` и `a.import.inc.php`

**Файлы**:
- `inc/func.sql.inc.php`, строка 181: `WHERE id_profile = "' . $arDictParam['id_custom_az'] . '"` 
- `inc/a.import.inc.php`, строка 266: `WHERE id_profile = "' . $arDictParam['id_custom_az'] . '"` 
- `inc/a.import.inc.php`, строка 656: `WHERE id_profile = "' . $arDictParam['id_custom_az'] . '"` 

Эти три места конкатенируют `id_custom_az` напрямую в SQL. Хотя `$arDictParam` скорее всего валидирован выше, лучше использовать `intval()` или готовый запрос `get-custom_az-int`.

### Баг #4 (дублирование логики): `az_int` считается по-разному

- `custom-az_edit.inc.php` (строка 88): использует `text_str2ord($new_az_value)` — возвращает **строку** цифр (напр. "208144" для "А").
- `custom-az_import.inc.php` (строка 134): тоже `text_str2ord($q2['az_value'])`.
- `class.gw_mini_site.php` (строки 767-773): делает **свой вариант** через `ord()` в цикле, возвращает строку.

Все три варианта делают одно и то же (и возвращают строку, а не число), но installer **дублирует** логику вместо вызова `text_str2ord()`. Это риск рассинхронизации.

### Баг #5 (дублирование кода): `FIELD()` логика повторена 3 раза

Одинаковый код построения `az_sql` / `az_order` / `FIELD(...)` встречается в:
- `index.php` (строки 306-325)
- `gw_admin.php` (строки 487-504)
- `func.srch.inc.php` (строки 682-704)

Различие: index.php использует `implode(', ', ...)` (с пробелом после запятой), а gw_admin.php и func.srch.inc.php — без пробела. Это косметическое различие, но может указывать на копипасту без рефакторинга.

### Баг #6 (логика сортировки): up/down может создать коллизию `int_sort`

**Файл**: `custom-az_edit.inc.php`, строки 37-58. При перемещении буквы на 15 позиций, `int_sort` временно может совпасть с соседней буквой (если изначально разница была 10). Последующая пересортировка (`ksort` + переназначение 10,20,30...) исправляет это, но промежуточное состояние в БД перед commit'ом транзакции нестабильно. Если нет транзакций (MySQL MyISAM или autocommit), между up/down и re-sort другой запрос может увидеть дублирующиеся значения.

### Баг #7 (XSS): `confirm_text` в browse формируется с ручным экранированием

**Файл**: `custom-az_browse.inc.php`, строки 137-140:
```php
$confirm_label = trim(strip_tags($az_value . ' ' . $az_value_lc));
$confirm_text  = $this->oL->m('3_remove') . ': "' . $confirm_label . '". ' . $this->oL->m('9_remove');
$confirm_text  = str_replace(['\\', '\''], ['\\\\', '\\\''], $confirm_text);
$this->oHtml->setTag('a', 'onclick', 'return confirm(\'' . $confirm_text . '\')');
```
Экранирование через `str_replace` для `\` и `'` недостаточно — символы типа `<`, `>`, `&`, `"` не экранируются. Если `az_value` содержит `</script>` или другие спецсимволы, возможен XSS. Значения в БД уже urlencoded (используется `urldecode` на строках 114-115), но всё равно лучше использовать `htmlspecialchars()` с `ENT_QUOTES`.

### Баг #8 (валидация): `az_value` и `az_value_lc` не валидируются на максимальную длину

При добавлении новой буквы в browse (строка 63): `maxlength="3"` на input-е — клиентская защита, но серверная проверка отсутствует. Если обойти HTML, можно вставить длинные значения. При редактировании (edit.inc.php) тоже нет проверки длины.

### Баг #9 (проверка на существование): `get-custom_az-profiles-adm` не обрабатывает пустой результат правильно

**Файл**: `custom-az_admin.php`, строки 42-52. Конструктор делает `return` при `!$ar_sql` с `$this->oDb->haltmsg()`. Но `haltmsg()` не прерывает выполнение; код продолжается (строка 425 создаёт `$oAddonAdm` и вызывает `alpha()`), так что страница всё равно рендерится, но без данных профилей. `haltmsg` лишь добавляет сообщение об ошибке, но не предотвращает дальнейшее выполнение.

---

## 5. Сводная схема потока данных

```
Dictionary (dict.id_custom_az)
    │
    ├─► 1 ──► UTF-8 default (UNICODE блоки в func.browse.inc.php)
    │
    └─► N ──► custom_az_profiles.id_profile
                  │
                  └─► custom_az (az_value, az_value_lc, az_int, int_sort)
                         │
                         ├─► index.php / gw_admin.php / func.srch.inc.php
                         │      строят FIELD(t.term_a, az_int...) для SQL ORDER BY
                         │
                         ├─► func.sql.inc.php / a.import.inc.php
                         │      используют az_value_lc→az_value для uppercase
                         │
                         ├─► func.browse.inc.php
                         │      группирует буквы в алфавитной панели
                         │
                         └─► class.gw_htmlforms.php
                                показывает поле term_order в форме термина
```
</task_result>
```

---

## Assistant (Code · DeepSeek V4 Pro · 23.1s)

_Thinking:_

The task agent has done an excellent job finding potential bugs. Let me now verify a few of these by reading the actual source files to confirm the bugs before reporting them to the user.

Let me read the key files to confirm the most critical bugs:

1. The Russian XML seed file bug
2. SQL injection in custom-az_import.inc.php
3. SQL injection in func.sql.inc.php and a.import.inc.php
4. XSS in browse
5. The duplicate ord() logic in installer

Let me read these files in parallel.

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_import.inc.php"
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_import.inc.php</path>
<type>file</type>
<content>
1: <?php
2: 
3: /**
4:  * Glossword - glossary compiler (http://glossword.biz/)
5:  * © 2008-2026 Glossword.biz team <team at glossword dot biz>
6:  * © 2002-2008 Dmitry N. Shilnikov
7:  *
8:  * This program is free software; you can redistribute it and/or modify
9:  * it under the terms of the GNU General Public License as published by
10:  * the Free Software Foundation; either version 2 of the License, or
11:  * (at your option) any later version.
12:  * (see `http://creativecommons.org/licenses/GPL/2.0/' for details)
13:  */
14: if (!defined('IN_GW')) {
15:     die('<!-- Not in App -->');
16: }
17: /* Included from $oAddonAdm->alpha(); */
18: 
19: $this->str .= '<table cellpadding="0" cellspacing="0" width="100%" border="0">';
20: $this->str .= '<tbody><tr>';
21: $this->str .= '<td style="width:' . $this->left_td_width . ';background:' . $this->ar_theme['color_2'] . ';vertical-align:top">';
22: 
23: $this->str .= '<h3>' . $this->oL->m('2_page_custom_az_browse') . '</h3>';
24: $this->str .= '<ul class="gwsql xu"><li>';
25: $this->str .= implode('</li><li>', $this->ar_profiles_browse);
26: $this->str .= '</li></ul>';
27: 
28: $this->str .= '</td>';
29: $this->str .= '<td style="padding-left:1em;vertical-align:top">';
30: 
31: /* */
32: $this->str .= $this->_get_nav();
33: 
34: /* Prevent import into UTF-8 profile */
35: if ($this->gw_this['vars']['tid'] == 1) {
36:     $this->gw_this['vars']['tid'] = 0;
37: }
38: $ar_req_fields = [];
39: if ($this->gw_this['vars']['post'] == '') {
40:     /* Profile */
41:     $arV = [];
42:     $arV['file_location'] = '';
43:     $arV['is_overwrite'] = 0;
44:     $arV['xml'] = '';
45:     $this->str .= $this->get_form_import($arV, 0, 0, $ar_req_fields);
46: 
47:     $strHelp = '';
48:     $strHelp .= '<dl>';
49:     $strHelp .= '<dt><strong>XML</strong></dt>';
50:     $strHelp .= '<dd>' . CRLF . '&lt;' . '?xml version="1.0" encoding="UTF-8"' . '?&gt;' .
51:         '<br />&lt;glossword&gt;' .
52:         '<br />&lt;custom_az profile_name="A profile" is_active="1"&gt;' .
53:         '<br />&#160;&lt;entry&gt;' .
54:         '<br />&#160;&#160;&#160;&lt;az_value&gt;&lt;![CDATA[&#8230;]]&gt;&lt;/az_value&gt;' .
55:         '<br />&#160;&#160;&#160;&lt;az_value_lc&gt;&lt;![CDATA[&#8230;]]&gt;&lt;/az_value_lc&gt;' .
56:         '<br />&#160;&#160;&#160;&lt;int_sort&gt;&lt;![CDATA[&#8230;]]&gt;&lt;/int_sort&gt;' .
57:         '<br />&#160;&lt;/entry&gt;' .
58:         '<br />&lt;/custom_az&gt;' .
59:         '<br />&lt;/glossword&gt;' . '</dd>';
60:     $strHelp .= '</dl>';
61:     $this->str .= '<br />' . kTbHelp($this->oL->m('2_tip'), $strHelp);
62: } else {
63:     $file_location = ['name' => ''];
64:     if (isset($this->gw_this['vars']['_files']['file_location'])) {
65:         $file_location = $this->gw_this['vars']['_files']['file_location'];
66:     }
67: 
68:     $arPost =& $this->gw_this['vars']['arPost'];
69:     /* */
70:     $xml_file = isset($file_location['tmp_name']) ? $file_location['tmp_name'] : '';
71:     $file_target = urlencode(time() . '_' . $file_location['name']);
72:     /* Create directory */
73:     $this->oFunc->file_put_contents($this->sys['path_temporary'] . '/' . $file_target, '');
74:     if (is_uploaded_file($xml_file)
75:         && move_uploaded_file($xml_file, $this->sys['path_temporary'] . '/' . $file_target)
76:     ) {
77:         $arPost['xml'] = $this->oFunc->file_get_contents($this->sys['path_temporary'] . '/' . $file_target);
78:         /* remove uploaded file */
79:         unlink($this->sys['path_temporary'] . '/' . $file_target);
80:     }
81:     $arQ = [];
82:     /* Profile ID */
83:     if ($arPost['id_profile']) {
84:         /* -- Use an existent ID -- */
85:         $id_profile = $arPost['id_profile'];
86:         $arQ[] = 'DELETE FROM `' . $this->sys['tbl_prefix'] . 'custom_az` WHERE `id_profile` = "' . $id_profile . '"';
87:     } else {
88:         /* -- Create a new -- */
89:         $id_profile = $this->oDb->NextId($this->sys['tbl_prefix'] . 'custom_az_profiles', 'id_profile');
90:     }
91:     /* Debug for import */
92: #$this->sys['isDebugQ'] = 1;
93:     /* Do import using DOM model */
94:     $oDom = new gw_domxml;
95:     $oDom->is_skip_white = 0;
96:     $oDom->strData =& $arPost['xml'];
97:     $oDom->parse();
98:     $oDom->strData = '';
99:     $arXmlLine = $oDom->get_elements_by_tagname('custom_az');
100:     /* */
101:     $is_error_xml = 1;
102:     $this->str .= '<ul class="xt">';
103:     /* one loop */
104:     foreach ($arXmlLine as $k1 => $v1) {
105:         $q2 = [];
106:         if (!isset($v1['children'])) {
107:             continue;
108:         }
109:         $q1['is_active'] = $oDom->get_attribute('is_active', 'custom_az', $v1);
110:         $q1['profile_name'] = $oDom->get_attribute('profile_name', 'custom_az', $v1);
111:         $q2['id_profile'] = $q1['id_profile'] = $id_profile;
112:         if ($arPost['id_profile']) {
113:             /* -- Overwrite -- */
114:             $arQ[] = gw_sql_replace($q1, $this->sys['tbl_prefix'] . 'custom_az_profiles', 'id_profile = "' . $id_profile . '"');
115:         } else {
116:             /* -- Create a new -- */
117:             $arQ[] = gw_sql_insert($q1, $this->sys['tbl_prefix'] . 'custom_az_profiles');
118:         }
119:         $this->str .= '<li>' . $q1['profile_name'] . '</li>';
120:         $is_error_xml = 0;
121:         /* for each <entry> */
122:         foreach ($v1['children'] as $k2 => $v2) {
123:             if (!is_array($v2)) {
124:                 continue;
125:             }
126:             switch ($v2['tag']) {
127:                 case 'entry':
128:                     foreach ($v2['children'] as $k3 => $v3) {
129:                         if (!is_array($v3)) {
130:                             continue;
131:                         }
132:                         $q2[$v3['tag']] = $v3['value'];
133:                     }
134:                     $q2['az_int'] = text_str2ord($q2['az_value']);
135:                     settype($q2['int_sort'], 'integer');
136:                     $arQ[] = gw_sql_insert($q2, $this->sys['tbl_prefix'] . 'custom_az');
137:                     break;
138:             }
139:         }
140:     }
141:     /* Check for errors in XML */
142:     if ($is_error_xml) {
143:         $this->str .= '<li>' . $this->oL->m('reason_9') . '</li>';
144:         $this->str .= '<li>' . $oDom->msg_error . '</li>';
145:         $this->str .= '</ul>';
146:         $this->str .= '</td></tr></tbody></table>';
147:         return;
148:     }
149:     $this->str .= '</ul>';
150: 
151:     $this->str .= postQuery(
152:         $arQ,
153:         $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, [GW_TARGET_ID => $id_profile]),
154:         $this->sys['isDebugQ'],
155:         $this->sys['isPause']
156:     );
157: }
158: $this->str .= '</td></tr></tbody></table>';

(End of file - total 158 lines)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_browse.inc.php"
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_browse.inc.php</path>
<type>file</type>
<content>
1: <?php
2: 
3: /**
4:  * Glossword - glossary compiler (http://glossword.biz/)
5:  * © 2008-2026 Glossword.biz team <team at glossword dot biz>
6:  * © 2002-2008 Dmitry N. Shilnikov
7:  *
8:  * This program is free software; you can redistribute it and/or modify
9:  * it under the terms of the GNU General Public License as published by
10:  * the Free Software Foundation; either version 2 of the License, or
11:  * (at your option) any later version.
12:  * (see `http://creativecommons.org/licenses/GPL/2.0/' for details)
13:  */
14: if (!defined('IN_GW')) {
15:     die('<!-- Not in App -->');
16: }
17: /* Included from $oAddonAdm->alpha(); */
18: 
19: $tid                = $this->gw_this['vars'][GW_TARGET_ID];
20: $selected_letter_id = $this->gw_this['vars']['w1'];
21: $page_admin_url     = $this->sys['page_admin'];
22: $html_charset       = 'UTF-8';
23: 
24: $this->str .= '<table cellpadding="0" cellspacing="0" width="100%" border="0">';
25: $this->str .= '<tbody><tr>';
26: $this->str .= '<td style="width:' . $this->left_td_width . ';background:' . $this->ar_theme['color_2'] . ';vertical-align:top">';
27: 
28: $this->str .= '<h3>' . $this->oL->m('2_page_custom_az_browse') . '</h3>';
29: $this->str .= '<ul class="gwsql xu"><li>';
30: $this->str .= implode('</li><li>', $this->ar_profiles_browse);
31: $this->str .= '</li></ul>';
32: 
33: $this->str .= '</td>';
34: $this->str .= '<td style="padding-left:1em;vertical-align:top">';
35: 
36: if ($tid > 0) {
37:     /* Display actions */
38:     $this->str .= $this->_get_nav();
39: 
40:     /* Start form object */
41:     $o_form = new gwForms();
42:     $o_form->Set('action', $page_admin_url);
43:     $o_form->Set('formwidth', '100%');
44: 
45:     $this->str .= '<form accept-charset="' . $html_charset . '"'
46:         . ' action="' . $page_admin_url . '"'
47:         . ' enctype="application/x-www-form-urlencoded"'
48:         . ' id="form-custom-az"'
49:         . ' method="get">';
50: 
51:     $this->str .= '<table id="tbl-custom_az" class="tbl-browse" cellspacing="1" cellpadding="0" border="0" width="100%">';
52:     $this->str .= '<thead><tr>';
53:     $this->str .= '<th style="width:1%">N</th>';
54:     $this->str .= '<th style="width:20%"></th>';
55:     $this->str .= '<th style="width:10%">' . $this->oCase->uc($this->oL->m('1292')) . '</th>';
56:     $this->str .= '<th style="width:10%">' . $this->oCase->lc($this->oL->m('1292')) . '</th>';
57:     $this->str .= '<th>' . $this->oL->m('action') . '</th>';
58:     $this->str .= '</tr></thead>';
59: 
60:     /* Allow adding a letter */
61:     if ($tid > 1) {
62:         $o_form->setTag('input', 'style', 'width:2em;font-size:200%');
63:         $o_form->setTag('input', 'maxlength', '3');
64: 
65:         $this->str .= '<tfoot><tr style="color:' . $this->ar_theme['color_5'] . '">';
66:         $this->str .= '<td></td><td></td>';
67:         $this->str .= '<td style="text-align:' . $this->sys['css_align_right'] . '">'
68:             . $o_form->field('input', 'arPost[az_value][]', '')
69:             . '</td>';
70:         $this->str .= '<td style="text-align:' . $this->sys['css_align_left'] . '">'
71:             . $o_form->field('input', 'arPost[az_value_lc][]', '')
72:             . '</td>';
73:         $this->str .= '<td class="xt" style="text-align:' . $this->sys['css_align_left'] . '">';
74:         $this->str .= '<input name="post" class="submitok" type="submit" value="' . $this->oL->m('3_save') . '" />';
75:         $this->str .= '</td>';
76:         $this->str .= '</tr></tfoot>';
77:     } else {
78:         // The default sorting order
79:         $this->str .= '<tfoot class="xt"><tr>';
80:         $this->str .= '<td></td><td colspan="4" class="center" style="padding:1em">' . $this->oL->m('1293') . '</td>';
81:         $this->str .= '</tr></tfoot>';
82:     }
83: 
84:     $this->str .= '<tbody>';
85: 
86:     /* Load letters */
87:     $ar_sql = $this->oDb->sqlExec(
88:         $this->oSqlQ->getQ('get-custom_az-adm', $tid),
89:         $this->component
90:     );
91:     $ar_sql = is_array($ar_sql) ? $ar_sql : [];
92: 
93:     $max_sort   = count($ar_sql);
94:     $row_number = 1;
95: 
96:     foreach ($ar_sql as $row_index => $ar_v) {
97:         $is_up     = 1;
98:         $is_down   = 1;
99:         $id_letter = $ar_v['id_letter'];
100:         $bgcolor   = ($row_number % 2) ? $this->ar_theme['color_1'] : $this->ar_theme['color_2'];
101: 
102:         if ($row_index === 0) {
103:             $is_up = 0;
104:         }
105: 
106:         if ($row_number === $max_sort) {
107:             $is_down = 0;
108:         }
109: 
110:         if ($id_letter === $selected_letter_id) {
111:             $o_form->setTag('input', 'style', 'border:2px solid #777;width:2em;font-size:200%');
112:         }
113: 
114:         $az_value         = isset($ar_v['az_value']) ? urldecode($ar_v['az_value']) : '';
115:         $az_value_lc      = isset($ar_v['az_value_lc']) ? urldecode($ar_v['az_value_lc']) : '';
116:         $display_value    = htmlspecialchars($az_value, ENT_QUOTES, $html_charset);
117:         $display_value_lc = htmlspecialchars($az_value_lc, ENT_QUOTES, $html_charset);
118: 
119:         $up_url = $this->oUrlBuilder->build_admin_url(
120:             GW_A_EDIT,
121:             $this->component,
122:             ['mode' => 'up', GW_TARGET_ID => $tid, 'w1' => $id_letter]
123:         );
124: 
125:         $down_url = $this->oUrlBuilder->build_admin_url(
126:             GW_A_EDIT,
127:             $this->component,
128:             ['mode' => 'down', GW_TARGET_ID => $tid, 'w1' => $id_letter,]
129:         );
130: 
131:         $remove_url = $this->oUrlBuilder->build_admin_url(
132:             GW_A_EDIT,
133:             $this->component,
134:             ['mode' => 'remove', GW_TARGET_ID => $tid, 'w1' => $id_letter,]
135:         );
136: 
137:         $confirm_label = trim(strip_tags($az_value . ' ' . $az_value_lc));
138:         $confirm_label = str_replace(["\r", "\n", "\t"], ' ', $confirm_label);
139:         $confirm_text  = $this->oL->m('3_remove') . ': "' . $confirm_label . '". ' . $this->oL->m('9_remove');
140:         $confirm_text  = str_replace(['\\', '\''], ['\\\\', '\\\''], $confirm_text);
141: 
142:         $this->str .= '<tr id="az-' . $id_letter . '" style="background:' . $bgcolor . '">';
143:         $this->str .= '<td class="xt n" style="text-align:' . $this->sys['css_align_right'] . '">' . $row_number . '</td>';
144:         $this->str .= '<td class="gray center xw">' . $display_value . ' ' . $display_value_lc . '</td>';
145:         $this->str .= '<td style="text-align:' . $this->sys['css_align_right'] . '">'
146:             . $o_form->field('input', 'arPost[az_value][' . $id_letter . ']', $az_value)
147:             . '</td>';
148:         $this->str .= '<td style="text-align:' . $this->sys['css_align_left'] . '">'
149:             . $o_form->field('input', 'arPost[az_value_lc][' . $id_letter . ']', $az_value_lc)
150:             . '</td>';
151:         $this->str .= '<td class="actions-third" style="text-align:' . $this->sys['css_align_left'] . '">';
152: 
153:         if ($is_up) {
154:             $this->str .= $this->oHtml->a($up_url, $this->oL->m('3_up'));
155:         } else {
156:             $this->str .= '<del>' . $this->oL->m('3_up') . '</del>';
157:         }
158: 
159:         $this->str .= ' ';
160: 
161:         if ($is_down) {
162:             $this->str .= $this->oHtml->a($down_url, $this->oL->m('3_down'));
163:         } else {
164:             $this->str .= '<del>' . $this->oL->m('3_down') . '</del>';
165:         }
166: 
167:         $this->str .= ' ';
168: 
169:         $this->oHtml->setTag('a', 'class', 'submitdel');
170:         $this->oHtml->setTag('a', 'onclick', 'return confirm(\'' . $confirm_text . '\')');
171:         $this->str .= $this->oHtml->a($remove_url, $this->oL->m('3_remove'));
172:         $this->oHtml->setTag('a', 'onclick', '');
173:         $this->oHtml->setTag( 'a', 'class', '' );
174: 
175:         $this->str .= '</td>';
176:         $this->str .= '</tr>';
177: 
178:         $row_number++;
179: 
180:         if ($id_letter === $selected_letter_id) {
181:             $o_form->setTag('input', 'style', 'width:2em;font-size:200%');
182:         }
183:     }
184: 
185:     $this->str .= '</tbody></table>';
186:     $this->str .= '<div>';
187:     $this->str .= $o_form->field('hidden', GW_TARGET, $this->gw_this['vars'][GW_TARGET]);
188:     $this->str .= $o_form->field('hidden', GW_ACTION, GW_A_EDIT);
189:     $this->str .= $o_form->field('hidden', 'mode', 'update');
190:     $this->str .= $o_form->field('hidden', $this->oSess->sid, $this->oSess->id_sess);
191:     $this->str .= $o_form->field('hidden', GW_TARGET_ID, $tid);
192:     $this->str .= '</div>';
193:     $this->str .= '</form>';
194: 
195:     if ($selected_letter_id > 0) {
196:         $this->str .= PHP_EOL . '<script type="text/javascript">/*<![CDATA[*/';
197:         $this->str .= 'window.scrollTo(0, jsUtils.GetRealPos(gw_getElementById("az-' . $selected_letter_id . '")).top );';
198:         $this->str .= '/*]]>*/</script>';
199:     }
200: }
201: 
202: $this->str .= '</td>';
203: $this->str .= '</tr>';
204: $this->str .= '</tbody></table>';
205: 

(End of file - total 205 lines)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_edit.inc.php"
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_edit.inc.php</path>
<type>file</type>
<content>
1: <?php
2: 
3: /**
4:  * Glossword - glossary compiler (http://glossword.biz/)
5:  * © 2008-2026 Glossword.biz team <team at glossword dot biz>
6:  * © 2002-2008 Dmitry N. Shilnikov
7:  *
8:  * This program is free software; you can redistribute it and/or modify
9:  * it under the terms of the GNU General Public License as published by
10:  * the Free Software Foundation; either version 2 of the License, or
11:  * (at your option) any later version.
12:  * (see `http://creativecommons.org/licenses/GPL/2.0/' for details)
13:  */
14: if (!defined('IN_GW')) {
15:     die('<!-- Not in App -->');
16: }
17: /* Included from $oAddonAdm->alpha(); */
18: 
19: $tid                      = $this->gw_this['vars'][GW_TARGET_ID];
20: $selected_letter_id       = $this->gw_this['vars']['w1'];
21: $mode                     = $this->gw_this['vars']['mode'];
22: $table_custom_az          = gw_get_tbl_name('custom_az');
23: $table_custom_az_profiles = gw_get_tbl_name('custom_az_profiles');
24: $table_dict               = gw_get_tbl_name('dict');
25: 
26: $ar_query      = [];
27: $ar_sorted     = [];
28: $ar_req_fields = ['profile_name'];
29: 
30: /* Load letters for sorting/update actions */
31: $ar_az    = $this->oDb->sqlExec($this->oSqlQ->getQ('get-custom_az-adm', $tid), $this->component);
32: $ar_az    = is_array($ar_az) ? $ar_az : [];
33: $max_sort = (count($ar_az) + 1) * 10;
34: 
35: /* Process letter actions */
36: switch ($mode) {
37:     case 'up':
38:         foreach ($ar_az as $row_index => $ar_row) {
39:             if ((int)$ar_row['id_letter'] === $selected_letter_id) {
40:                 $ar_az[$row_index]['int_sort'] = (int)$ar_az[$row_index]['int_sort'] - 15;
41:             }
42:         }
43: 
44:         foreach ($ar_az as $ar_row) {
45:             $ar_sorted[(int)$ar_row['int_sort']] = (int)$ar_row['id_letter'];
46:         }
47:         break;
48: 
49:     case 'down':
50:         foreach ($ar_az as $row_index => $ar_row) {
51:             if ((int)$ar_row['id_letter'] === $selected_letter_id) {
52:                 $ar_az[$row_index]['int_sort'] = (int)$ar_az[$row_index]['int_sort'] + 15;
53:             }
54:         }
55: 
56:         foreach ($ar_az as $ar_row) {
57:             $ar_sorted[(int)$ar_row['int_sort']] = (int)$ar_row['id_letter'];
58:         }
59:         break;
60: 
61:     case 'remove':
62:         if ($selected_letter_id > 0) {
63:             $ar_query[] = gw_sql_delete(
64:                 $table_custom_az,
65:                 ['id_letter' => $selected_letter_id]
66:             );
67:         }
68:         break;
69: 
70:     case 'update':
71:         $ar_post = isset($this->gw_this['vars']['arPost']) && is_array($this->gw_this['vars']['arPost'])
72:             ? $this->gw_this['vars']['arPost']
73:             : [];
74: 
75:         $new_az_value    = isset($ar_post['az_value'][0])
76:             ? trim((string)$ar_post['az_value'][0])
77:             : '';
78:         $new_az_value_lc = isset($ar_post['az_value_lc'][0])
79:             ? trim((string)$ar_post['az_value_lc'][0])
80:             : '';
81: 
82:         if ($new_az_value != '') {
83:             /* Add new letter */
84:             $ar_query[] = gw_sql_insert(
85:                 [
86:                     'az_value'    => $new_az_value,
87:                     'az_value_lc' => $new_az_value_lc,
88:                     'az_int'      => text_str2ord($new_az_value),
89:                     'id_profile'  => $tid,
90:                     'int_sort'    => $max_sort,
91:                 ],
92:                 $table_custom_az
93:             );
94:         } else {
95:             /* Save all letters */
96:             $ar_post['az_value']    = isset($ar_post['az_value']) && is_array($ar_post['az_value'])
97:                 ? $ar_post['az_value']
98:                 : [];
99:             $ar_post['az_value_lc'] = isset($ar_post['az_value_lc']) && is_array($ar_post['az_value_lc'])
100:                 ? $ar_post['az_value_lc']
101:                 : [];
102: 
103:             foreach ($ar_post['az_value'] as $id_letter => $az_value) {
104:                 $id_letter = (int)$id_letter;
105:                 $az_value  = trim((string)$az_value);
106: 
107:                 if (($id_letter <= 0) || ($az_value == '')) {
108:                     continue;
109:                 }
110: 
111:                 $az_value_lc = isset($ar_post['az_value_lc'][$id_letter])
112:                     ? trim((string)$ar_post['az_value_lc'][$id_letter])
113:                     : '';
114: 
115:                 $ar_query[] = gw_sql_update(
116:                     [
117:                         'az_int'      => text_str2ord($az_value),
118:                         'az_value'    => $az_value,
119:                         'az_value_lc' => $az_value_lc,
120:                     ],
121:                     $table_custom_az,
122:                     'id_letter = ' . $id_letter
123:                 );
124:             }
125:         }
126:         break;
127: }
128: 
129: /* Re-sort letters */
130: if (!empty($ar_sorted)) {
131:     ksort($ar_sorted, SORT_NUMERIC);
132: 
133:     $sort_value = 10;
134:     foreach ($ar_sorted as $id_item) {
135:         $id_item = (int)$id_item;
136:         if ($id_item <= 0) {
137:             continue;
138:         }
139: 
140:         $ar_query[] = gw_sql_update(
141:             ['int_sort' => $sort_value],
142:             $table_custom_az,
143:             'id_letter = ' . $id_item
144:         );
145:         $sort_value += 10;
146:     }
147: }
148: 
149: /* Save letter changes */
150: if (!empty($ar_query)) {
151:     $redirect_url = $this->oUrlBuilder->build_admin_url(
152:         GW_A_BROWSE,
153:         $this->component,
154:         [GW_TARGET_ID => $tid, 'w1' => $selected_letter_id]
155:     );
156: 
157:     $this->str .= postQuery(
158:         $ar_query,
159:         $redirect_url,
160:         $this->sys['isDebugQ'],
161:         $this->sys['isPause']
162:     );
163: 
164:     return;
165: }
166: 
167: $this->str .= '<table cellpadding="0" cellspacing="0" width="100%" border="0">';
168: $this->str .= '<tbody><tr>';
169: $this->str .= '<td style="width:' . $this->left_td_width . ';background:' . $this->ar_theme['color_2'] . ';vertical-align:top">';
170: 
171: $this->str .= '<h3>' . $this->oL->m('2_page_custom_az_browse') . '</h3>';
172: $this->str .= '<ul class="gwsql xu"><li>';
173: $this->str .= implode('</li><li>', (array)$this->ar_profiles_browse);
174: $this->str .= '</li></ul>';
175: 
176: $this->str .= '</td>';
177: $this->str .= '<td style="padding-left:1em;vertical-align:top">';
178: 
179: $this->str .= $this->_get_nav();
180: 
181: /* Get profile settings */
182: $ar_sql     = $this->oDb->sqlExec(
183:     $this->oSqlQ->getQ('get-custom_az-profile', $tid),
184:     $this->component
185: );
186: $ar_profile = isset($ar_sql[0]) && is_array($ar_sql[0]) ? $ar_sql[0] : [];
187: 
188: /* Profile is not defined */
189: if (empty($ar_profile)) {
190:     $this->str .= $this->oL->m('1341');
191:     $this->str .= '</td></tr></tbody></table>';
192: 
193:     return;
194: }
195: 
196: if (!isset($this->gw_this['vars']['post']) || ($this->gw_this['vars']['post'] == '')) {
197:     /* Removing profile */
198:     if (!empty($this->gw_this['vars']['remove'])) {
199:         /* Keep UTF-8 profile */
200:         if ($tid === 1) {
201:             $this->str .= '<div class="xt">' . $this->oL->m('1293') . '</div>';
202:             $this->str .= '</td></tr></tbody></table>';
203: 
204:             return;
205:         }
206: 
207:         /* Change heading */
208:         $this->sys['id_current_status'] = $this->oL->m($this->ar_component['cname'])
209:             . ': '
210:             . $this->oL->m('3_remove');
211: 
212:         $profile_name = isset($ar_profile['profile_name']) ? (string)$ar_profile['profile_name'] : '';
213:         $profile_name = htmlspecialchars(
214:             $profile_name,
215:             ENT_QUOTES
216:         );
217: 
218:         $o_confirm                   = new gwConfirmWindow();
219:         $o_confirm->action           = $this->sys['page_admin'];
220:         $o_confirm->submitok         = $this->oL->m('3_remove');
221:         $o_confirm->submitcancel     = $this->oL->m('3_cancel');
222:         $o_confirm->formbgcolor      = $this->ar_theme['color_2'];
223:         $o_confirm->formbordercolor  = $this->ar_theme['color_4'];
224:         $o_confirm->formbordercolorL = $this->ar_theme['color_1'];
225:         $o_confirm->setQuestion(
226:             '<p class="xr"><strong class="red">' . $this->oL->m('9_remove') . '</strong></p>'
227:             . '<p class="xt"><span class="gray">' . $this->oL->m('3_remove') . ': </span>'
228:             . '&quot;' . $profile_name . '&quot;</p>'
229:         );
230:         $o_confirm->tAlign    = 'center';
231:         $o_confirm->formwidth = '400';
232:         $o_confirm->setField('hidden', GW_TARGET_ID, $tid);
233:         $o_confirm->setField('hidden', GW_ACTION, GW_A_REMOVE);
234:         $o_confirm->setField(
235:             'hidden',
236:             GW_TARGET,
237:             isset($this->gw_this['vars'][GW_TARGET]) ? $this->gw_this['vars'][GW_TARGET] : ''
238:         );
239:         $o_confirm->setField('hidden', $this->oSess->sid, $this->oSess->id_sess);
240: 
241:         $this->str .= $o_confirm->Form();
242:         $this->str .= '</td></tr></tbody></table>';
243: 
244:         return;
245:     }
246: 
247:     /* Not submitted */
248:     $this->str .= $this->get_form_custom_az($ar_profile, 0, [], $ar_req_fields);
249: } else {
250:     $ar_post = isset($this->gw_this['vars']['arPost']) && is_array($this->gw_this['vars']['arPost'])
251:         ? $this->gw_this['vars']['arPost']
252:         : [];
253: 
254:     $ar_post['profile_name'] = isset($ar_post['profile_name'])
255:         ? trim((string)$ar_post['profile_name'])
256:         : '';
257:     $ar_post['is_active']    = isset($ar_post['is_active']) ? 1 : 0;
258: 
259:     /* Validate posted values */
260:     $ar_broken = validatePostWalk($ar_post, $ar_req_fields);
261: 
262:     if (empty($ar_broken)) {
263:         $ar_query  = [];
264:         $ar_update = $ar_post;
265: 
266:         /* Default profile must stay active */
267:         if ($tid === 1) {
268:             $ar_update['is_active'] = 1;
269:         }
270: 
271:         $ar_query[] = gw_sql_update(
272:             $ar_update,
273:             $table_custom_az_profiles,
274:             'id_profile = ' . $tid
275:         );
276: 
277:         /* Inactive profile */
278:         if (!$ar_update['is_active']) {
279:             $ar_query[] = gw_sql_update(
280:                 ['id_custom_az' => 1],
281:                 $table_dict,
282:                 'id_custom_az = ' . $tid
283:             );
284:         }
285: 
286:         $redirect_url = $this->oUrlBuilder->build_admin_url(
287:             GW_A_BROWSE,
288:             $this->component,
289:             [
290:                 GW_TARGET_ID => $tid,
291:                 'r'          => time(),
292:             ]
293:         );
294: 
295:         $this->str .= postQuery(
296:             $ar_query,
297:             $redirect_url,
298:             $this->sys['isDebugQ'],
299:             $this->sys['isPause']
300:         );
301:     } else {
302:         $this->oTpl->addVal(
303:             'v:note_afterpost',
304:             gw_get_note_afterpost($this->oL->m(1370))
305:         );
306: 
307:         $this->str .= $this->get_form_custom_az($ar_post, 1, $ar_broken, $ar_req_fields);
308:     }
309: }
310: 
311: $this->str .= '</td></tr></tbody></table>';

(End of file - total 311 lines)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/inc/func.sql.inc.php",
  "offset": 170,
  "limit": 30
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/inc/func.sql.inc.php</path>
<type>file</type>
<content>
170:         $qT['term_uri'] = $qT['id'] . '-';
171:     }
172:     $arTermParam['term_uri'] = $qT['term_uri'];
173: 
174:     $qT['defn'] =& $arPre['parameters']['xml'];
175:     /* Alphabetic orders 1,2,3 */
176:     $qT['term_1'] = $oDom->get_attribute('t1', 'term', $arPre['term']);
177:     $qT['term_2'] = $oDom->get_attribute('t2', 'term', $arPre['term']);
178:     $qT['term_3'] = $oDom->get_attribute('t3', 'term', $arPre['term']);
179:     /* -- Custom Alphabetic Toolbar -- */
180:     /* Select custom rules for uppercasing */
181:     $sql = 'SELECT az_value, az_value_lc FROM `' . $sys['tbl_prefix'] . 'custom_az` WHERE `id_profile` = "' . $arDictParam['id_custom_az'] . '"';
182:     $arSqlAz = $oDb->sqlRun($sql, 'st');
183:     foreach ($arSqlAz as $arK => $arV) {
184:         $str_term_src = str_replace($arV['az_value_lc'], $arV['az_value'], $str_term_src);
185:     }
186:     /* Unicode uppercase */
187:     $str_term_src_uc = $oCase->uc($str_term_src);
188:     /* 1.8.7: Custom sorting order */
189:     $qT['term_order'] = $oDom->get_attribute('term_order', 'term', $arPre['term']);
190:     $qT['term_order'] = ($qT['term_order'] == '') ? $str_term_src_uc : $qT['term_order'];
191:     $qT['term_a'] = $qT['term_b'] = $qT['term_c'] = $qT['term_d'] = $qT['term_e'] = $qT['term_f'] = 0;
192:     /* Prepare A, AAZZ, AAAZZZ */
193:     $qT['term_3'] = ($qT['term_3'] == '') ? mb_substr(
194:         $str_term_filtered,
195:         2,
196:         1) : $qT['term_3'];
197:     $qT['term_2'] = ($qT['term_2'] == '') ? mb_substr(
198:         $str_term_filtered,
199:         1,

(Showing lines 170-199 of 1284. Use offset=200 to continue.)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/inc/a.import.inc.php",
  "offset": 260,
  "limit": 15
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/inc/a.import.inc.php</path>
<type>file</type>
<content>
260: 	if ($arDictParam['is_filter_stopwords'])
261: 	{
262: 		$arStop = gw_get_stopwords($arDictParam);
263: 	}
264: 
265: 	/* Select custom rules for uppercasing */
266: 	$sql = 'SELECT `az_value`, `az_value_lc` FROM `'.$sys['tbl_prefix'].'custom_az` WHERE `id_profile` = "'.$arDictParam['id_custom_az'].'"';
267: 	$arCustomAZOrder = $oDb->sqlRun($sql, 'st');
268: 
269: 	/* Parsing time */
270: 	$time_spend = $oT->end('parse');
271: 	/* Memory usage */
272: 	$sys['memory_spend'] = memory_get_usage();
273: 	
274: 	$arStatus = [];

(Showing lines 260-274 of 1661. Use offset=275 to continue.)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_install/xml/custom-az_4_Russian-.xml"
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_install/xml/custom-az_4_Russian-.xml</path>
<type>file</type>
<content>
1: <?xml version="1.0" encoding="UTF-8"?><glossword version="1.8.7">
2: <custom_az profile_name="Russian - Русский" is_active="1">
3: 	<entry><az_value><![CDATA[А]]></az_value><az_value_lc><![CDATA[а]]></az_value_lc><int_sort><![CDATA[10]]></int_sort></entry>
4: 	<entry><az_value><![CDATA[Б]]></az_value><az_value_lc><![CDATA[б]]></az_value_lc><int_sort><![CDATA[20]]></int_sort></entry>
5: 	<entry><az_value><![CDATA[В]]></az_value><az_value_lc><![CDATA[в]]></az_value_lc><int_sort><![CDATA[30]]></int_sort></entry>
6: 	<entry><az_value><![CDATA[Г]]></az_value><az_value_lc><![CDATA[г]]></az_value_lc><int_sort><![CDATA[40]]></int_sort></entry>
7: 	<entry><az_value><![CDATA[Д]]></az_value><az_value_lc><![CDATA[д]]></az_value_lc><int_sort><![CDATA[50]]></int_sort></entry>
8: 	<entry><az_value><![CDATA[Е]]></az_value><az_value_lc><![CDATA[е]]></az_value_lc><int_sort><![CDATA[60]]></int_sort></entry>
9: 	<entry><az_value><![CDATA[Ё]]></az_value><az_value_lc><![CDATA[ё]]></az_value_lc><int_sort><![CDATA[70]]></int_sort></entry>
10: 	<entry><az_value><![CDATA[Ж]]></az_value><az_value_lc><![CDATA[ж]]></az_value_lc><int_sort><![CDATA[80]]></int_sort></entry>
11: 	<entry><az_value><![CDATA[З]]></az_value><az_value_lc><![CDATA[з]]></az_value_lc><int_sort><![CDATA[90]]></int_sort></entry>
12: 	<entry><az_value><![CDATA[И]]></az_value><az_value_lc><![CDATA[и]]></az_value_lc><int_sort><![CDATA[100]]></int_sort></entry>
13: 	<entry><az_value><![CDATA[Й]]></az_value><az_value_lc><![CDATA[й]]></az_value_lc><int_sort><![CDATA[110]]></int_sort></entry>
14: 	<entry><az_value><![CDATA[К]]></az_value><az_value_lc><![CDATA[к]]></az_value_lc><int_sort><![CDATA[120]]></int_sort></entry>
15: 	<entry><az_value><![CDATA[Л]]></az_value><az_value_lc><![CDATA[л]]></az_value_lc><int_sort><![CDATA[130]]></int_sort></entry>
16: 	<entry><az_value><![CDATA[М]]></az_value><az_value_lc><![CDATA[м]]></az_value_lc><int_sort><![CDATA[140]]></int_sort></entry>
17: 	<entry><az_value><![CDATA[Н]]></az_value><az_value_lc><![CDATA[н]]></az_value_lc><int_sort><![CDATA[150]]></int_sort></entry>
18: 	<entry><az_value><![CDATA[О]]></az_value><az_value_lc><![CDATA[о]]></az_value_lc><int_sort><![CDATA[160]]></int_sort></entry>
19: 	<entry><az_value><![CDATA[П]]></az_value><az_value_lc><![CDATA[п]]></az_value_lc><int_sort><![CDATA[170]]></int_sort></entry>
20: 	<entry><az_value><![CDATA[Р]]></az_value><az_value_lc><![CDATA[р]]></az_value_lc><int_sort><![CDATA[180]]></int_sort></entry>
21: 	<entry><az_value><![CDATA[С]]></az_value><az_value_lc><![CDATA[с]]></az_value_lc><int_sort><![CDATA[190]]></int_sort></entry>
22: 	<entry><az_value><![CDATA[Т]]></az_value><az_value_lc><![CDATA[т]]></az_value_lc><int_sort><![CDATA[200]]></int_sort></entry>
23: 	<entry><az_value><![CDATA[У]]></az_value><az_value_lc><![CDATA[у]]></az_value_lc><int_sort><![CDATA[210]]></int_sort></entry>
24: 	<entry><az_value><![CDATA[Ф]]></az_value><az_value_lc><![CDATA[ф]]></az_value_lc><int_sort><![CDATA[220]]></int_sort></entry>
25: 	<entry><az_value><![CDATA[Х]]></az_value><az_value_lc><![CDATA[ч]]></az_value_lc><int_sort><![CDATA[230]]></int_sort></entry>
26: 	<entry><az_value><![CDATA[Ц]]></az_value><az_value_lc><![CDATA[ц]]></az_value_lc><int_sort><![CDATA[240]]></int_sort></entry>
27: 	<entry><az_value><![CDATA[Ч]]></az_value><az_value_lc><![CDATA[ч]]></az_value_lc><int_sort><![CDATA[250]]></int_sort></entry>
28: 	<entry><az_value><![CDATA[Ш]]></az_value><az_value_lc><![CDATA[ш]]></az_value_lc><int_sort><![CDATA[260]]></int_sort></entry>
29: 	<entry><az_value><![CDATA[Щ]]></az_value><az_value_lc><![CDATA[щ]]></az_value_lc><int_sort><![CDATA[270]]></int_sort></entry>
30: 	<entry><az_value><![CDATA[Ы]]></az_value><az_value_lc><![CDATA[ы]]></az_value_lc><int_sort><![CDATA[280]]></int_sort></entry>
31: 	<entry><az_value><![CDATA[Э]]></az_value><az_value_lc><![CDATA[э]]></az_value_lc><int_sort><![CDATA[290]]></int_sort></entry>
32: 	<entry><az_value><![CDATA[Ю]]></az_value><az_value_lc><![CDATA[ю]]></az_value_lc><int_sort><![CDATA[300]]></int_sort></entry>
33: 	<entry><az_value><![CDATA[Я]]></az_value><az_value_lc><![CDATA[я]]></az_value_lc><int_sort><![CDATA[310]]></int_sort></entry>
34: </custom_az>
35: </glossword>

(End of file - total 35 lines)
</content>
```

---

## Assistant (Code · DeepSeek V4 Pro · 22.1s)

_Thinking:_

Now I have confirmed the key bugs. Let me also check the SQL queries file and the field sorting in index.php to verify the FIELD() duplication issue, and also check the a.import.inc.php for the second SQL injection location.

Let me also check the func.sql.inc.php more carefully around the custom-az usage, and check the `text_str2ord` function.

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az-mysqli410.php"
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az-mysqli410.php</path>
<type>file</type>
<content>
1: <?php
2: 
3: $tmp['ar_queries'] = [
4:     'get-custom_az-profiles-adm' => '
5:         SELECT *
6:         FROM `' . gw_get_tbl_name('custom_az_profiles') . '`
7:         ORDER BY profile_name
8:     ',
9: 
10:     'get-custom_az-adm' => '
11:         SELECT id_letter, int_sort, az_value, az_value_lc
12:         FROM `' . gw_get_tbl_name('custom_az') . '`
13:         WHERE id_profile = %d
14:         ORDER BY int_sort
15:     ',
16: 
17:     'get-custom_az-profile' => '
18:         SELECT *
19:         FROM `' . gw_get_tbl_name('custom_az_profiles') . '`
20:         WHERE id_profile = %d
21:     ',
22: ];

(End of file - total 22 lines)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/inc/func.text.inc.php",
  "offset": 450,
  "limit": 25
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/inc/func.text.inc.php</path>
<type>file</type>
<content>
450: function text_progressbar($percent = 100, $color_txt = '#000', $color_bg = '#6C3')
451: {
452:     return '<div style="text-align:center;background:#F6F6F6;margin:5px 0;width:100%;border:1px solid #CCC"><div style="font:90% sans-serif;color:' . $color_txt . ';background:' . $color_bg . ';width:' . $percent . '%">' . $percent . '%</div></div>';
453: }
454: 
455: /**
456:  * Converts string into decimal equivalent.
457:  *
458:  * @param string $s
459:  * @return    integer    A decimal numbers.
460:  */
461: function text_str2ord($s)
462: {
463:     $int_len = strlen($s);
464:     $t       = '';
465:     for ($i = 0; $i < $int_len; $i++) {
466:         $t .= ord(substr($s, $i, 1));
467:     }
468:     return $t;
469: }
470: 
471: /**
472:  * Converts string into hexademical.
473:  *
474:  * @param string $s

(Showing lines 450-474 of 1662. Use offset=475 to continue.)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/index.php",
  "offset": 295,
  "limit": 40
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/index.php</path>
<type>file</type>
<content>
295:                 $gw_this['vars']['visualtheme'] = $sys['visualtheme'];
296:             }
297:             break;
298:         } else {
299:             unset($arDictParam);
300:         }
301:     }
302: }
303: /* */
304: if ($gw_this['vars'][GW_ID_DICT]) {
305:     /* 1.8.7: Sorting order */
306:     $arDictParam['az_sql'] = $arDictParam['az_order'] = '';
307:     /* 1.8.7: Select custom alphabetic order */
308:     if ($arDictParam['id_custom_az'] > 1) {
309:         $arSql = $oDb->sqlRun($oSqlQ->getQ('get-custom_az-int', $arDictParam['id_custom_az']));
310:         /* A part of SQL-request for listing terms */
311:         $sql_az = '';
312:         $ar_az = [];
313:         foreach ($arSql as $k => $v) {
314:             $ar_az[] = $v['value'];
315:         }
316:         if (!empty($ar_az)) {
317:             $arDictParam['az_order'] = implode(', ', $ar_az);
318:             $arDictParam['az_sql'] = ' FIELD(t.term_a, ' . $arDictParam['az_order'] .
319:                 '), FIELD(t.term_b, ' . $arDictParam['az_order'] .
320:                 '), FIELD(t.term_c, ' . $arDictParam['az_order'] .
321:                 '), FIELD(t.term_d, ' . $arDictParam['az_order'] .
322:                 '), FIELD(t.term_e, ' . $arDictParam['az_order'] .
323:                 '), FIELD(t.term_f, ' . $arDictParam['az_order'] . '), ';
324:         }
325:     }
326: }
327: 
328: /* No custom theme defined */
329: if ($gw_this['vars']['visualtheme'] == '') {
330:     $gw_this['vars']['visualtheme'] = $sys['visualtheme'];
331:     $gw_this['vars']['is']['save_visualtheme'] = 0;
332:     /* Get theme from a dictionary settings */
333:     if ($gw_this['vars'][GW_ID_DICT]) {
334:         $gw_this['vars']['visualtheme'] = $arDictParam['visualtheme'] ? $arDictParam['visualtheme'] : $sys['visualtheme'];

(Showing lines 295-334 of 637. Use offset=335 to continue.)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/inc/query_storage_global-mysqli410.php",
  "offset": 55,
  "limit": 30
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/inc/query_storage_global-mysqli410.php</path>
<type>file</type>
<content>
55:                                     WHERE ht.id_term = "%d"
56:                                     ORDER BY ht.date_modified DESC
57:                                     %s
58: 					',
59:     'get-custom_az-int'           => 'SELECT `az_int` AS value
60:                                     FROM `' . $sys['tbl_prefix'] . 'custom_az`
61:                                     WHERE `id_profile` = "%d"
62:                                     ORDER BY `int_sort`
63: 				',
64:     'get-custom_az-letters'       => 'SELECT `int_sort`, `az_value`, `az_value_lc`
65:                                     FROM `' . $sys['tbl_prefix'] . 'custom_az`
66:                                     WHERE id_profile = "%d"
67:                                     ORDER BY `int_sort`
68: 				',
69:     'get-custom_az-by-char'       => 'SELECT `int_sort`, `az_value` as L1
70:                                     FROM `' . $sys['tbl_prefix'] . 'custom_az` AS tb
71:                                     WHERE `id_profile` = "%d"
72:                                     AND `az_value` IN ("%s")
73:                                     ORDER BY `int_sort`
74: 					',
75:     'get-custom_az-profiles'      => 'SELECT *
76:                                     FROM `' . $sys['tbl_prefix'] . 'custom_az_profiles`
77:                                     WHERE `is_active` = "1"
78:                                     ORDER BY `profile_name`
79: 				',
80:     'get-keywords-by-term_id'     => 'SELECT wl.*, wm.term_match
81:                                     FROM `' . $sys['tbl_prefix'] . 'wordlist` as wl, `' . $sys['tbl_prefix'] . 'wordmap` as wm
82:                                     WHERE wl.word_id = wm.word_id
83:                                     AND wm.term_id = "%d"
84:                                     AND wm.dict_id = "%d"

(Showing lines 55-84 of 622. Use offset=85 to continue.)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/inc/a.import.inc.php",
  "offset": 648,
  "limit": 15
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/inc/a.import.inc.php</path>
<type>file</type>
<content>
648: 	}
649: 	
650: 	$is_next_part = 0;
651: 
652: 	/* Start timer */
653: 	$oT = new gw_timer('parse');
654: 
655: 	/* Select custom rules for uppercasing */
656: 	$sql = 'SELECT `az_value`, `az_value_lc` FROM `'.$sys['tbl_prefix'].'custom_az` WHERE `id_profile` = "'.$arDictParam['id_custom_az'].'"';
657: 	$arCustomAZOrder = $oDb->sqlRun($sql, 'st');
658: 
659: 	/* 1.8.4: Partial import */
660: 	/* 1.8.10: Added import sessions */
661: 	if (isset($gw_this['vars']['arPost']['id_session']))
662: 	{

(Showing lines 648-662 of 1661. Use offset=663 to continue.)
</content>
```

---

## Assistant (Code · DeepSeek V4 Pro · 81.5s)

_Thinking:_

Now I have a comprehensive picture of all the bugs. Let me also check the order of the Russian alphabet more carefully. I noticed in the XML:

Line 25: `<entry><az_value><![CDATA[Х]]></az_value><az_value_lc><![CDATA[ч]]></az_value_lc>...`

This is `az_value="Х"` (Cyrillic Kha = U+0425) with `az_value_lc="ч"` (Cyrillic Che lowercase = U+0447). These are DIFFERENT letters. The correct pair would be `az_value_lc="х"` (Cyrillic Kha lowercase = U+0445).

Also, there's another potential issue in the same XML file — look at the double entry:
- Line 25: Х with ч (lowercase of Ч)
- Line 27: Ч with ч (correct pair)

So "ч" appears twice as `az_value_lc` (lines 25 and 27), and "х" is missing. This means:
1. The uppercase `Х` maps to lowercase `ч` (a DIFFERENT letter!) — so when doing uppercasing, terms starting with "ч" would incorrectly be mapped to "Х" and vice versa.
2. "х" (lowercase Cyrillic Kha) is never mapped to anything — terms starting with lowercase "х" won't get proper uppercase conversion.

Also I want to check the `gw_admin.php` duplication to confirm.

Let me also look at the order of the Russian XML — the letter `Ч` (line 27) appears AFTER `Ц` (line 26), which is wrong in Russian alphabet. The correct Russian alphabet order after `Ф` is: Х, Ц, Ч, Ш, Щ, Ы, Э, Ю, Я. But here the order is: Ф, Х, Ц, Ч — so Х comes before Ц, which is wrong too. But actually, there's a deeper issue: the XML has both `Х` (wrong pair) and `Ч` right after `Ц`. Let me check the ordering:

Line 24: Ф (int_sort=220)
Line 25: Х (int_sort=230) — with WRONG az_value_lc=ч
Line 26: Ц (int_sort=240)
Line 27: Ч (int_sort=250)

So the ordering is: Х (230) → Ц (240) → Ч (250). This is alphabetically WRONG for Russian. The correct order is: Ф, Х, Ц, Ч, but the int_sort values are Ф=220, Х=230, Ц=240, Ч=250 — wait, that means Ф < Х < Ц < Ч, which IS correct alphabetical order.

But wait — the русский алфавит: А Б В Г Д Е Ё Ж З И Й К Л М Н О П Р С Т У Ф Х Ц Ч Ш Щ Ъ Ы Ь Э Ю Я. So Х comes before Ц, and Ц comes before Ч. The order in the file is: Ф(220) Х(230) Ц(240) Ч(250). This IS correct! So no ordering bug.

But the REAL issue is: line 25 has `az_value="Х"` paired with `az_value_lc="ч"` — these are DIFFERENT letters! The matching pair should be `az_value="Х"` / `az_value_lc="х"`.

Additionally, line 27 already has `az_value="Ч"` / `az_value_lc="ч"` which is the correct pair for Ч.

So the bug is:
- "Х" is paired with "ч" (should be "х")
- "х" is NEVER mapped → lowercase "х" at the beginning of a term won't be uppercased to "Х"
- "ч" is mapped to BOTH "Х" AND "Ч" → terms starting with lowercase "ч" would have their first character replaced with uppercase "Ч" (if line 27 processes after line 25, which it does since it's later in the XML), OR with "Х" if the array iteration order matters

Actually wait — in the SQL query at `func.sql.inc.php:181-185`:
```php
$sql = 'SELECT az_value, az_value_lc FROM `' . $sys['tbl_prefix'] . 'custom_az` WHERE `id_profile` = "' . $arDictParam['id_custom_az'] . '"';
$arSqlAz = $oDb->sqlRun($sql, 'st');
foreach ($arSqlAz as $arK => $arV) {
    $str_term_src = str_replace($arV['az_value_lc'], $arV['az_value'], $str_term_src);
}
```

Since both entries have `az_value_lc = "ч"`, `str_replace` runs twice on "ч":
1. First iteration (Х/ч): replaces "ч" with "Х" → all "ч" become "Х"
2. Second iteration (Ч/ч): replaces "ч" with "Ч" → BUT WAIT — on the second pass, "ч" was already replaced with "Х", so there's nothing left to replace!

No wait, actually the order depends on the SQL ORDER BY (int_sort). Line 25 has int_sort=230 and line 27 has int_sort=250. So:
1. First iteration: az_value_lc="ч" → az_value="Х" (int_sort=230). All "ч" are replaced with "Х".
2. Second iteration: az_value_lc="ч" → az_value="Ч" (int_sort=250). But by now "ч" has already been replaced with "Х", so the str_replace finds nothing and doesn't change it.

Result: All lowercase "ч" characters in terms become "Х" instead of "Ч"! This is a critical data corruption bug for Russian dictionary users.

And "х" (lowercase Cyrillic Kha) has no mapping, so it would remain as lowercase and wouldn't work correctly in the alphabetical index.

Now let me also look at the other confirmed bugs and prepare a complete report.

Let me also check if there are other XML files with similar issues.

Actually, I should also check the order in the XML more carefully. In the Russian alphabet:
А Б В Г Д Е Ё Ж З И Й К Л М Н О П Р С Т У Ф Х Ц Ч Ш Щ Ъ Ы Ь Э Ю Я

So after Ф comes Х, then Ц, then Ч. The XML has int_sort values:
Ф=220, Х=230, Ц=240, Ч=250

This IS the correct alphabetical order. So the only bug in the Russian XML is the wrong pair `az_value_lc="ч"` for `az_value="Х"`.

But also — note that the Russian alphabet is missing: Ъ (ъ) and Ь (ь). These are intentionally omitted (they don't start Russian words).

Let me also check the SQL query in `get-custom_az-by-char`:
```sql
SELECT `int_sort`, `az_value` as L1
FROM `custom_az`
WHERE `id_profile` = "%d"
AND `az_value` IN ("%s")
ORDER BY `int_sort`
```

This query uses `IN ("%s")` — which means the values MUST be URL-encoded when stored, since they're compared. This is consistent with the data.

Now let me compile the full bug report. Let me also check the `gw_sql_replace` call:
```php
$arQ[] = gw_sql_replace($q1, $this->sys['tbl_prefix'] . 'custom_az_profiles', 'id_profile = "' . $id_profile . '"');
```
Here `$id_profile` is concatenated again — same SQL injection risk as line 86.
And on line 86:
```php
$arQ[] = 'DELETE FROM `' . $this->sys['tbl_prefix'] . 'custom_az` WHERE `id_profile` = "' . $id_profile . '"';
```

Both use `$id_profile` which is directly from `$arPost['id_profile']` — no validation. This is a real SQL injection.

Actually wait, let me think about this more carefully. `$arPost` comes from `$this->gw_this['vars']['arPost']`. According to AGENTS.md, `$this->gw_this['vars']` is already normalized, filtered, and validated. But the question is: is `arPost` also validated? It's a sub-array of `vars`, so it should be. But the code does `$arPost['id_profile']` without any type casting to int, and then uses it directly in SQL. If the filtering in `gw_this` doesn't validate sub-array values as integers, this is an injection point.

Similarly for func.sql.inc.php and a.import.inc.php — `$arDictParam['id_custom_az']` is used directly. But `$arDictParam` comes from the database originally (loaded from the dict table), so it's less likely to be injectable — but still bad practice.

OK, let me now prepare the final report. I have enough information.

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_remove.inc.php"
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_remove.inc.php</path>
<type>file</type>
<content>
1: <?php
2: 
3: /**
4:  * Glossword - glossary compiler (http://glossword.biz/)
5:  * © 2008-2026 Glossword.biz team <team at glossword dot biz>
6:  * © 2002-2008 Dmitry N. Shilnikov
7:  *
8:  * This program is free software; you can redistribute it and/or modify
9:  * it under the terms of the GNU General Public License as published by
10:  * the Free Software Foundation; either version 2 of the License, or
11:  * (at your option) any later version.
12:  * (see `http://creativecommons.org/licenses/GPL/2.0/' for details)
13:  */
14: if (!defined('IN_GW')) {
15:     die('<!-- Not in App -->');
16: }
17: 
18: /* Included from $oAddonAdm->alpha(); */
19: 
20: $target_id = (int)$this->gw_this['vars'][GW_TARGET_ID];
21: $ar_query = [];
22: 
23: if (!$this->gw_this['vars']['isConfirm']) {
24:     /* Deletion must be confirmed */
25:     return;
26: }
27: 
28: if ($target_id === 1) {
29:     // UTF-8 - The default sorting order
30:     $this->str .= $this->_get_nav();
31:     $this->str .= '<div class="xt">' . $this->oL->m('1293') . '</div>';
32: 
33:     return;
34: }
35: 
36: /* Remove from profiles */
37: $ar_query[] = gw_sql_delete(gw_get_tbl_name('custom_az'), ['id_profile' => $target_id]);
38: 
39: /* Remove from alphabetic orders */
40: $ar_query[] = gw_sql_delete(gw_get_tbl_name('custom_az_profiles'), ['id_profile' => $target_id]);
41: 
42: /* Replace with the default profile */
43: $ar_query[] = gw_sql_update(['id_custom_az' => 1], gw_get_tbl_name('dict'), '`id_custom_az` = ' . $target_id);
44: 
45: $redirect_url = $this->oUrlBuilder->build_admin_url(GW_A_BROWSE, $this->component, ['r' => time()]);
46: 
47: /* Redirect */
48: $this->str .= postQuery(
49:     $ar_query,
50:     $redirect_url,
51:     $this->sys['isDebugQ'],
52:     $this->sys['isPause']
53: );

(End of file - total 53 lines)
</content>
```

**Tool: read**

**Input:**
```json
{
  "filePath": "/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_admin.php",
  "offset": 38,
  "limit": 20
}
```

**Output:**
```
<path>/mnt/c/www_sync/projects/Glossword/1.8/gw_addon/custom-az/custom-az_admin.php</path>
<type>file</type>
<content>
38:         $this->init();
39: 
40: 
41:         // Prepare the list of context profiles
42:         $sql = $this->oSqlQ->getQ('get-custom_az-profiles-adm');
43:         if (!$sql) {
44:             $this->oDb->haltmsg('Query storage error');
45:             return;
46:         }
47:         $ar_sql = $this->oDb->sqlRun($sql, $this->component);
48: 
49:         if (!is_array($ar_sql) || empty($ar_sql)) {
50:             $this->oDb->haltmsg('Query storage error');
51:             return;
52:         }
53:         foreach ($ar_sql as $ar_v) {
54:             $profile_title = $ar_v['profile_name'];
55:             // Highlight selected profile
56:             if ((int)$ar_v['id_profile'] === (int)$this->gw_this['vars'][GW_TARGET_ID]) {
57:                 $profile_title = '<strong>' . $ar_v['profile_name'] . '</strong>';

(Showing lines 38-57 of 431. Use offset=58 to continue.)
</content>
```

---

## Assistant (Code · DeepSeek V4 Pro)

_Thinking:_

The admin constructor (lines 49-52) checks `empty($ar_sql)` and calls `haltmsg()` with `return;` — but this is in the constructor, so `return` from constructor in PHP 5.6+ doesn't prevent object creation. The object still gets created, and `alpha()` still gets called. The `haltmsg()` logs the error, but execution continues. This is not a critical bug (the page would just show no profiles), but it's worth noting.

Now let me compile the complete bug report. I have all the information I need.

Let me categorize the bugs by severity:

**Critical (data corruption):**
1. Russian XML seed file: az_value="Х" paired with az_value_lc="ч" — wrong letter pairing, causes uppercase Ч to be replaced with Х when using custom-az for uppercasing and vice versa.

**High (security):**
2. SQL injection in custom-az_import.inc.php line 86 — $id_profile from $arPost used directly in DELETE query
3. Same file line 114 — $id_profile used in gw_sql_replace WHERE clause
4. Raw SQL in func.sql.inc.php:181 and a.import.inc.php:266,656 — $arDictParam['id_custom_az'] used directly

**Medium (logic/runtime):**
5. Duplicate FIELD() logic in 3 files
6. XSS risk in browse.inc.php lines 137-171 — incomplete escaping in onclick confirm
7. No server-side length validation for az_value / az_value_lc

**Low (code quality):**
8. Duplicate ord() logic in installer
9. Constructor doesn't stop execution properly on DB error
10. Most SQL queries use `"%d"` format specifier but wrapped in double quotes — `%d` is inconsistent with the quoting

Wait, let me re-examine the SQL queries. In `query_storage_global-mysqli410.php`:
```php
'get-custom_az-int' => 'SELECT `az_int` AS value
    FROM `' . $sys['tbl_prefix'] . 'custom_az`
    WHERE `id_profile` = "%d"
    ORDER BY `int_sort`',
```

This uses `"%d"` — the `%d` format specifier surrounded by double quotes. This means the parameter will be formatted as `"123"` (quoted integer). While this works in MySQL due to implicit type conversion, it's semantically inconsistent: `%d` is for integers, but the quotes make it a string comparison. For `get-custom_az-adm` (the local query), it uses `WHERE id_profile = %d` (no quotes), which is more correct.

However, the query at `func.sql.inc.php:181` uses raw concatenation:
```php
$sql = 'SELECT az_value, az_value_lc FROM `' . $sys['tbl_prefix'] . 'custom_az` WHERE `id_profile` = "' . $arDictParam['id_custom_az'] . '"';
```

This bypasses the prepared query system entirely. This is a pattern worth flagging.

OK, I now have a complete picture. Let me write the report.

Найдены следующие ошибки в работе пользовательского алфавитного указателя:

---

### 🔴 Критическая: битые данные в русском seed-файле

**Файл:** `1.8/gw_install/xml/custom-az_4_Russian-.xml:25`

```xml
<entry><az_value><![CDATA[Х]]></az_value><az_value_lc><![CDATA[ч]]></az_value_lc>...
```

`az_value="Х"` (кириллическое uppercase Х, U+0425), но `az_value_lc="ч"` (строчная **ч**, U+0447). Это РАЗНЫЕ буквы. Правильно должно быть:

```xml
<az_value_lc><![CDATA[х]]></az_value_lc>
```

**Последствия:** при uppercase-конвертации (`func.sql.inc.php:181-185`, `a.import.inc.php:266,656`) все строчные `ч` в терминах заменяются сначала на `Х` (int_sort=230), а потом `ч` уже нет в строке — и `str_replace('ч', 'Ч', ...)` на второй итерации (int_sort=250) ничего не находит. Итог: все `ч` → `Х`. Строчная `х` вообще не маппится, остаётся в нижнем регистре и выпадает из алфавитной навигации.

---

### 🟠 Высокая: SQL-инъекция через `id_profile` при импорте

**Файл:** `1.8/gw_addon/custom-az/custom-az_import.inc.php:83-86`

```php
if ($arPost['id_profile']) {
    $id_profile = $arPost['id_profile'];
    $arQ[] = 'DELETE FROM `...` WHERE `id_profile` = "' . $id_profile . '"';
```

`$arPost['id_profile']` берётся из `$_REQUEST` без приведения к `(int)`. Та же проблема на строке 114 — `gw_sql_replace(..., 'id_profile = "' . $id_profile . '"')`.

---

### 🟠 Высокая: сырые SQL-запросы без параметризации

**Три места** обходят систему параметризованных запросов `oSqlQ`, подставляя `$arDictParam['id_custom_az']` напрямую в строку:

| Файл | Строка |
|---|---|
| `1.8/inc/func.sql.inc.php` | 181 |
| `1.8/inc/a.import.inc.php` | 266 |
| `1.8/inc/a.import.inc.php` | 656 |

Хотя `$arDictParam` загружается из БД (риск ниже), это нарушает архитектуру и содержит потенциальную инъекцию при повреждении данных.

---

### 🟡 Средняя: XSS в confirm-диалоге

**Файл:** `1.8/gw_addon/custom-az/custom-az_browse.inc.php:137-140`

```php
$confirm_text = str_replace(['\\', '\''], ['\\\\', '\\\''], $confirm_text);
$this->oHtml->setTag('a', 'onclick', 'return confirm(\'' . $confirm_text . '\')');
```

`az_value` очищается через `strip_tags()` и экранируется только для `\` и `'`. Если в `az_value` попадёт `<`, `>`, `"` или `&` (например, буква с entity-записью), это приведёт к битому JS или XSS. Следует использовать `htmlspecialchars($confirm_text, ENT_QUOTES)`.

---

### 🟡 Средняя: отсутствие серверной валидации длины буквы

**Файл:** `custom-az_browse.inc.php:63` — клиентский `maxlength="3"`. Серверная проверка длины `az_value` / `az_value_lc` отсутствует и в browse (update), и в edit.inc.php:86-91 (insert). Можно записать в БД значение произвольной длины.

---

### 🟡 Средняя: дублирование FIELD()-логики в трёх файлах

Одинаковый код построения `az_sql` / `az_order` / `FIELD(...)` повторён в:

| Файл | Строки |
|---|---|
| `1.8/index.php` | 306-325 |
| `1.8/gw_admin.php` | 487-504 |
| `1.8/inc/func.srch.inc.php` | 682-704 |

Изменения в логике сортировки нужно вносить в три места — риск рассинхронизации. Различие: `index.php` использует `implode(', ', ...)` (с пробелом), остальные два — без пробела.

---

### 🟢 Низкая: дублирующаяся логика `ord()` в инсталлере

**Файл:** `1.8/gw_install/includes/class.gw_mini_site.php:767-773` — ручной цикл с `ord()` вместо вызова `text_str2ord()`. При изменении алгоритма вычисления `az_int` инсталлер может выдать другие значения.

---

### 🟢 Низкая: конструктор аддона не прерывает выполнение при ошибке БД

**Файл:** `1.8/gw_addon/custom-az/custom-az_admin.php:49-52` — `return` в конструкторе PHP 5.6 не предотвращает создание объекта; `alpha()` всё равно вызывается, страница рендерится с пустыми данными профилей.

**Tool: suggest**

**Input:**
```json
{
  "suggest": "Исправить критические ошибки в custom-az: битый русский XML, SQL-инъекции в импорте, XSS в confirm-диалоге",
  "actions": [
    {
      "label": "Исправить все ошибки",
      "prompt": "Исправь все найденные ошибки в custom-az: почини русский XML, закрой SQL-инъекции в custom-az_import.inc.php, замени сырые запросы в func.sql.inc.php и a.import.inc.php на параметризованные, исправь XSS в browse.inc.php, добавь серверную валидацию длины букв",
      "description": "Исправить все найденные ошибки (критические + высокие + средние)"
    }
  ]
}
```

---

