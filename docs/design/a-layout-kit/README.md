# a-layout-kit

Самодостаточный набор вёрстки и стилей шаблона Bitrix **`a-layout`**, чтобы модуль
бронирования мог опираться на те же атомы, токены и порядок подключения стилей, что и
основной сайт EN+.

Критерий: по этой папке понятно, **какие файлы стилей копировать** в модуль бронирования
и **какие классы использовать**, не открывая остальной репозиторий EN+.

Ничего из файлов сайта не изменено — здесь только **копии** исходников + этот README.
Папка лежит рядом с `local/` (не внутри него).

---

## 1. Дерево файлов

```
a-layout-kit/
├── README.md                     ← этот файл
├── template/                     ← корень шаблона: точки подключения CSS/JS
│   ├── header.php
│   ├── footer.php
│   └── description.php
├── src/                          ← вход сборки webpack (копия local/templates/a-layout/src)
│   ├── style.scss                ← SCSS-entry: подключает sass/style + sass_legacy/style
│   ├── script.js                 ← JS-entry шаблона
│   ├── js/
│   │   ├── main.js               ← инициализация модулей шаблона
│   │   └── vendor.js             ← сторонние JS (swiper, simplebar, flatpickr, ...)
│   ├── fonts/                    ← бинарники Geologica (нужны для сборки @font-face)
│   │   └── geologica-{thin..black}.{woff,woff2}   (18 файлов)
│   └── sass/                     ← ДЕРЕВО СТИЛЕЙ ШАБЛОНА (src/sass целиком)
│       ├── style.scss            ← sass-entry, импортирует global/* и все компоненты
│       ├── global/               ← токены и базовые слои
│       │   ├── variables.scss    ← цвета, шрифт, брейкпоинты, тени, градиенты
│       │   ├── mixins.scss       ← breakpoints, transition, control-* и др.
│       │   ├── functions.scss    ← fixed-padding(), size()
│       │   ├── typography.scss   ← классы .h1..h7, .p1..p3, .tag, .tag-uppercase ...
│       │   ├── fonts.scss        ← @font-face Geologica (url → @a-layout/src/fonts)
│       │   ├── reboot.scss       ← normalize + базовый body
│       │   └── common.scss       ← мелочи (.a-scroll-lock, .a-visible)
│       └── components/
│           ├── atoms/            ← АТОМЫ (31 файл) — см. таблицу в §5
│           ├── molecules/        ← молекулы (карточки, слайдеры, select ...)
│           ├── organisms/        ← организмы (header, modals ...)
│           ├── layouts/          ← раскладки
│           └── pages/            ← стили конкретных страниц
└── examples/                     ← примеры, как страница получает разметку атомов
    ├── Button.vue                ← канонический Vue-атом (класс a-button)
    ├── Tag.vue                   ← Vue-атом a-tag
    ├── Input.vue                 ← Vue-атом a-input (обёрнут в Control → a-control)
    ├── Control.vue               ← Vue-атом a-control (общая обёртка полей)
    └── markup-examples.html      ← статичная разметка всех атомов + их модификаторов
```

---

## 2. Откуда скопирован каждый путь

Все исходники взяты из `local/templates/a-layout/` (он же `SITE_TEMPLATE_PATH` =
`/local/templates/a-layout`), JS-атомы — из `local/src/` (webpack-алиас `@` → `local/src`).

| Путь в `a-layout-kit/`                      | Источник в репозитории EN+ |
|---------------------------------------------|----------------------------|
| `template/header.php`                       | `local/templates/a-layout/header.php` |
| `template/footer.php`                       | `local/templates/a-layout/footer.php` |
| `template/description.php`                  | `local/templates/a-layout/description.php` |
| `src/style.scss`, `src/script.js`           | `local/templates/a-layout/src/style.scss`, `.../src/script.js` |
| `src/js/main.js`, `src/js/vendor.js`        | `local/templates/a-layout/src/js/main.js`, `.../vendor.js` |
| `src/sass/` (всё дерево)                    | `local/templates/a-layout/src/sass/` |
| `src/fonts/geologica-*.woff2/.woff`         | `local/templates/a-layout/src/fonts/` |
| `examples/{Button,Tag,Input,Control}.vue`   | `local/src/components/adict/atoms/` |
| `examples/markup-examples.html`             | составлен вручную по модификаторам `src/sass/components/atoms/*.scss` |

> Примечание: в репозитории есть и **legacy-слой** `local/templates/a-layout/src/sass_legacy/`
> (классы BEM-старой школы, `.btn`, `.custom-input` и т.п.). Он сознательно **не** скопирован —
> атомы бронирования относятся к новому слою `src/sass/` с префиксом `a-`.

---

## 3. Как стили попадают на страницу

### 3.1 Точки подключения (см. `template/header.php`)

```php
$assets = Asset::getInstance();
$assets->addCss(SITE_TEMPLATE_PATH . '/style.css', true);   // 1. стили шаблона
$assets->addJs('/local/runtime/script.js', true);           // 2. webpack runtime-chunk
$assets->addJs('/local/vendors/script.js', true);           // 3. vendors (node_modules)
$assets->addJs(SITE_TEMPLATE_PATH . '/script.js', true);    // 4. JS шаблона
CJSCore::Init(['jquery3']);                                 // 5. jQuery3 из ядра Bitrix
```

CSS собирается в `<head>` через `$APPLICATION->AddBufferContent([$assets,'getCss'], ...)`
и `ShowCSS()`; JS выводится в `footer.php` (`Asset::getJs(ALL)`, `ShowHeadScripts()`).

**Порядок для модуля бронирования:** `style.css` → `runtime/script.js` →
`vendors/script.js` → `script.js`. Для одних только атомов достаточно `style.css`;
JS-чанки нужны, только если переиспользуются Vue-атомы (`examples/*.vue`).

### 3.2 Сборка (`local/webpack.config.js`)

- `output.path` = `local/`, `filename = "[name]/script.js"`,
  `MiniCssExtractPlugin` `filename = "[name]/style.css"`.
- Webpack глобом находит все папки `**/src/`, и для каждой делает entry по её родительской
  папке. Для шаблона entry-ключ → `templates/a-layout/`, поэтому на выходе:
  - **`local/templates/a-layout/style.css`** ← из `src/style.scss`
  - **`local/templates/a-layout/script.js`** ← из `src/script.js`
  - **`local/runtime/script.js`** ← `optimization.runtimeChunk: 'single'`
  - **`local/vendors/script.js`** ← `splitChunks.cacheGroups.vendor` (всё из `node_modules`)
- Алиасы (`resolve.alias`): **`@` → `local/src`**, **`@a-layout` → `local/templates/a-layout`**.
  Именно поэтому `global/fonts.scss` ссылается на `url('@a-layout/src/fonts/...')`.

**Какой sass-entry импортирует атомы:** `src/sass/style.scss`, блок
`// Components // Atoms` (строки 11–39). Это и есть «дерево стилей шаблона».
`src/style.scss` (корень) лишь оборачивает: `@import "sass/style"; @import "sass_legacy/style";`.

### 3.3 Что нужно, чтобы копия собралась

1. **Шрифты обязательны.** `global/fonts.scss` задаёт `@font-face` с `url(...woff2/woff)`.
   Webpack (`css-loader` + `file-loader`) резолвит эти url на этапе сборки и **упадёт**,
   если файлов нет. Поэтому `src/fonts/` приложен.
   - Либо сохраните алиас `@a-layout` → корень шаблона,
   - либо поменяйте `url('@a-layout/src/fonts/...')` в `global/fonts.scss` на путь модуля.
   - `file-loader` кладёт собранные шрифты в `/local/asset/` (`publicPath: '/local/asset'`).
2. **sass-параметры** не нужны — `mixins`/`functions`/`variables` импортируются явно в
   начале `style.scss`, `prependData` в конфиге нет. Порядок импортов в `style.scss`
   (global раньше компонентов) — соблюдайте.
3. **Иконки** (`a-button__icon`, `a-tag__icon`, `a-control__icon`) — это `<svg><use>` из
   спрайта шаблона (`include/a-svg.php`). Для **сборки CSS** не нужны; нужны только в рантайме.

---

## 4. Зависимости стилей (без чего не соберётся / что подключать)

| Зависимость | Статус для атомов | Комментарий |
|---|---|---|
| Шрифт **Geologica** (`src/fonts/`) | **обязательна** | `global/fonts.scss` → @font-face; без файлов webpack падает |
| `global/{variables,mixins,functions,typography}.scss` | **обязательны** | токены, `transition()`, `fixed-padding()`, классы `.p2-regular`/`.tag-uppercase`, на которые атомы делают `@extend`/`@include` |
| **element-ui** | НЕ нужна для атомов | `atoms/element-ui-popever.scss` только переопределяет класс `.el-popover` и не импортирует CSS element-ui. Нужна, лишь если берёте `el-*` компоненты |
| swiper / simplebar / flatpickr | НЕ нужны для атомов | их CSS — часть `sass_legacy` и JS-vendor; атомы `src/sass/` на них не опираются |
| Спрайт иконок (`a-svg`) | только рантайм | для `<svg><use>`-иконок атомов |

Вывод: **для вёрстки модуля бронирования достаточно `src/sass/` + `src/fonts/`.**
element-ui и прочие сторонние CSS не тянутся.

---

## 5. Таблица атомов

Все атомы лежат в `src/sass/components/atoms/`, префикс класса — `a-`. Ключевые
модификаторы выписаны из файлов.

| Класс | Файл | Назначение | Основные модификаторы |
|---|---|---|---|
| `.a-button` | `button.scss` | Кнопка (flex, иконка+лейбл) | `--accent`, `--stroke`, `--stroke-accent`, `--clear`; `--big`, `--medium`, `--icon-only`; `--align-left/center/right`; `--max-content`, `--min-content`, `--nowrap`. Части: `__label`, `__icon` |
| `.a-input` | `input.scss` | Поле ввода/textarea (обёрнуто в `.a-control`) | `__target`, `__target--textarea` |
| `.a-control` | `control.scss` | Общая обёртка полей (label, inner-wrapper, error, иконки). От неё наследуется `.a-input` | `--default`, `--error`, `--hover`, `--focus`, `--active`. Части: `__label`, `__inner-wrapper`, `__title`, `__icon`, `__error` |
| `.a-tag` | `tag.scss` | Метка/чип | `--accent`, `--stroke-accent`, `--stroke-default`, `--stroke-disabled`, `--failure`, `--main-bg`, `--disabled`, `--mini`, `--max-content`, `--min-content`. Части: `__label`, `__icon` |
| `.a-card` | `card.scss` | Карточка-контейнер | `a-card--main-page`. Части: `__close` |
| `.a-checkbox` | `checkbox.scss` | Чекбокс | `--disable`, `--error`. Части: `__input`, `__mark` (+доп. классы `.redesign-checkbox`) |
| `.a-radio` | `radio.scss` | Радио-кнопка | `--disable`, `--error`. Части: `__input`, `__mark` |

Прочие доступные атомы того же дерева (на случай, если понадобятся): `container.scss`
(`.a-container`), `link.scss`, `label.scss`, `legend-tag.scss`, `tab-button.scss`,
`title-button.scss`, `filter-button.scss`, `avatar.scss`, `user.scss`, `user-label.scss`,
`breadcrumbs.scss`, `skeleton.scss`, `ui-tabs.scss`, `ui-details.scss`, `ui-card-preview.scss`,
`element-ui-popever.scss`, `simple-context-menu.scss`, `a-scrollbar.scss`, `modal-form-preloader.scss`,
`highlight-text-fragments.scss`, `ul-punct.scss`, `menu-left.scss`, `wswg.scss`, `snippets-ui.scss`.

Разметка каждого атома и все модификаторы — в `examples/markup-examples.html`;
канонические Vue-атомы — `examples/*.vue` (атомы `@/components/adict/atoms`).

---

## 6. Токены (фактические значения из `src/sass/global/variables.scss`)

Значения взяты **из кода**. Ориентиры из задания совпадают с кодом (отмечено ✓).

### Цвета
| Токен | Значение | |
|---|---|---|
| `$colors-accent` | `#F04923` | ✓ акцент |
| `$color-neon-carrot` | `#F04923` | тот же акцент |
| `$colors-accent-hover` | `#F87759` | ✓ hover (используется и как `--active`) |
| `$colors-accent-10 / -20 / -60` | `rgba(#F04923, .1 / .2 / .6)` | |
| `$colors-text` | `#393330` | ✓ основной текст |
| `$colors-text-hover` | `#0A504E` | |
| `$colors-text-10 / -40 / -60` | `rgba(#393330, .1 / .4 / .6)` | напр. `--disabled` |
| `$colors-bg-green` (topbar) | `#00504E` | ✓ «topbar» / тёмно-зелёный |
| `$colors-bg-green-plain` | `#F0F4F5` | |
| `$colors-bg` | `#FFFFFF` | |
| `$colors-alt-bg` | `#F5F5F5` | фон body (`common.scss`/`reboot.scss`) |
| `$colors-bg-disabled` | `rgba(#393330, .4)` | |
| `$colors-error` | `#D00000` | |
| `$color-white-smoke` | `#f5f5f5` | |
| `$color-grey-smoke` | `#414042` | |
| `$colors-pop-up-bg` | `#08112E` | |
| `$redesign-modal-bg` | `#32333480` | |

### Типографика / шрифт
- Семейство: **`$font-family-geologica: "Geologica", "Arial", sans-serif;`** ✓ (Geologica подтверждён).
- Подключаются веса **100…900** (`global/fonts.scss`): thin100, extralight200, light300,
  regular400, medium500, semibold600, bold700, extrabold800, black900.
- Классы (`typography.scss`): `.h1…h7` (40/36/32/28/24/20/18px, weight 500, адаптив laptop/mobile),
  `.lead` (24/32 w300); `.p1-* 18px`, `.p2-* 16px`, `.p3-* 14px` (веса `-light 300` / `-regular 400`);
  `.tag 12px/16 w600`, `.tag-uppercase`, `.tag-small-uppercase 10px w700`, `.tag-small 10px/13 w600`.
  Атомы опираются на `.p2-regular`, `.p3-regular`, `.tag-uppercase`, `.tag-small-uppercase`.

### Радиусы (значение на атом — формальной шкалы радиусов в переменных нет)
| Атом / элемент | radius |
|---|---|
| `.a-button` | `60px` (pill), `--icon-only` → `50%` |
| `.a-tag` | `30px` |
| `.a-control__inner-wrapper` (поле) | `8px` |
| `.a-card` | `16px`; `a-card--main-page` → `12px` |
| `.a-checkbox__mark` | `4px` (внутр. метка `4px`) |
| `.a-radio__mark` | `16px` (круг) |

### Отступы
Единого токена отступов нет — значения задаются per-component через функцию
`fixed-padding($padding, $border-width)` = `calc(padding - border)` (`functions.scss`).
Примеры из атомов: button `--big` → `12px 20px`, `--medium` → `6px 12px`;
control inner-wrapper → `12px 16px`; tag → `8px 12px` (`--mini` → `4px 8px`);
checkbox/radio `padding-left: 28px` (tablet → `24px`).

### Брейкпоинты (`max-width`, mixins `desktop-xl/desktop-lg/desktop/laptop/tablet/mobile`)
`1920 / 1440 / 1280 / 1024 / 768 / 480 / 360` px.

### Тени / градиенты
`$shadows-form: 0 40px 128px rgba(0,0,0,.32)`; `$shadows-notification: 0 20px 64px rgba(57,51,48,.24)`.

---

## 7. Что сознательно НЕ вошло

- `local/modules/`, бизнес-PHP, компоненты `local/components/` (кроме 4 Vue-атомов-примеров),
  контроллеры, роуты.
- `local/templates/a-layout/src/sass_legacy/` — старый BEM-слой (атомы бронирования к нему не относятся).
- `upload/`, картинки/фото `src/img/**` (атомы CSS-ом картинок не требуют), SVG-спрайт
  `include/a-svg.php` (нужен только в рантайме для `<use>`).
- Собранные бандлы `style.css` / `script.js` шаблона (это артефакты сборки, не исходники).
- Секреты: `.env`, ключи, креды — не копировались.
- Персональные данные сотрудников: ни в один файл не переносились. Если где-то потребуется
  имя/почта — только плейсхолдеры `[Имя Фамилия]` / `[email]`.
- Чужие шаблоны (`api-view`, `bitrix24`, `enp-auth`, `loodsen-2025`, `.default`) — не брались;
  ссылка «атом живёт тут» ведёт на `a-layout`.

---

## 8. Как использовать в модуле бронирования (коротко)

1. Скопировать `src/sass/` и `src/fonts/` в модуль; собрать через sass (или свой webpack),
   либо — если не нужен кастомный билд — просто подключить готовый
   `/local/templates/a-layout/style.css`.
2. Разметку строить по `examples/markup-examples.html` (классы `a-button`, `a-input`/`a-control`,
   `a-tag`, `a-card`, `a-checkbox`, `a-radio` + модификаторы) или рендерить Vue-атомы
   `examples/*.vue`.
3. Порядок подключения на странице: `style.css` → (по желанию) `runtime` → `vendors` → `script.js`.
4. Токены брать из §6 (значения зафиксированы из кода).
