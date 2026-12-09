# ewma-handlers — конструктор вызовов

- **Namespace:** `ewma\handlers`
- **Путь:** `modules/ewma-handlers`
- **Тип:** master
- **Хелпер:** `handlers()` → `\ewma\handlers\Svc::getInstance()`
- **Зависимости:** ядро (`ewma\Data\Tree`, контроллеры, `appc`), `std\ui\*` (UI).

## Назначение

Это **движок визуального программирования**: «обработчик» (handler) — дерево узлов, описывающее поток вызовов и преобразование данных. Обработчики вызываются:
- роутерами (`ewma-routers`) как **обработчики ответа** маршрута;
- из кода по `#source`-пути (`Controller::c('#...')`, `async('#...')`, `handlers()->render(...)`);
- командным центром (`ewma-call-center`) — как команды;
- импортом данных (например, дерево прав в `ewma-access`).

## Модель данных

| Таблица | Модель | Роль |
|---|---|---|
| `ewma_handlers_cats` | `ewma\handlers\models\Cat` | Дерево **категорий** обработчиков (parent_id, position, name, **path**) |
| `ewma_handlers_handlers` | `Handler` | Обработчик (path, target morph `target_type`/`target_id`) |
| `ewma_handlers_nodes` | `Node` | Дерево **узлов** обработчика (handler_id, parent_id, position, `type`, `data` JSON, `required`, `enabled`) |

- `Handler` привязывается к цели (маршрут, категория и т.п.) через `morphTo` (`target_type`/`target_id`).
- `Cat::path` формируется как `a/b/...` — категория-неймспейс, а `Handler::path` = `<cat path>:<name>`; по пути можно вызвать `handlers()->render('path')`.

### Типы узлов (`Node::type`)

| Тип | Что делает |
|---|---|
| `ROOT` | корень handler'а; хранит `combine_mode` (см. ниже) |
| `INPUT` | именованный вход контейнера (пишет в данные по `path`) |
| `DATA_MODIFIER` | модификатор данных (пишет в общие данные; `combine_mode`) |
| `CALL` | вызов **контроллера/узла** по `path` |
| `HANDLER` | вызов **другого handler'а** (`source` + `mappings`) |
| `VALUE` | значение (`type`: string/array/bool) |

Контейнеры (`ROOT`/`INPUT`/`DATA_MODIFIER`) собирают вложенные значения по **`combine_mode`**:

```
first  — первое не-null значение
concat — склейка скаляров в строку
add    — сложение (+) скаляров или массивов
array  — собрать всё в массив
aa     — до-дополнить массивы (не перезаписывая)
ra     — дополнить и перезаписать массивы
```

Допустимость вложенности задаёт `Nodes::$assignMap` (`canBeAssigned`), типы/режимы — `Svc::$assignmentsTypes`, `$valuesTypes`, `$containersCombineModes`.

## Сервисный слой (`-/src`)

- **`Svc`** (синглтон): `compileAll()` → `cache/handlers/id/<id>.php` + `cache/handlers/ids_by_paths.php`; `compile($handler)`; `render($idOrPathOrHandler, $data)`; `get($idOrPath)`; `create/duplicate/delete`; `export/import` (через `ewma\Data\Tree`); `updatePaths(Cat)` (пересчёт `path` категорий и handler'ов); `getRootNode` (узел `ROOT`); `getUsingHandlers`.
- **`Svc\Compiler`**: превращает дерево `Node` в компактный массив (`path`, `combine_mode`, `nodes`, ...); `CALL`→ `{path}`, `HANDLER`→ `{source, mappings}`, `VALUE`→ `{value}`, контейнеры — `{path, combine_mode, nodes}`.
- **`Svc\Renderer`**: интерпретатор. Контейнеры собирают по `combine_mode`; `HANDLER`-узел вызывает другой handler (`handlers()->render(source, data)`); `CALL`-узел — `appc(path, data)` (вызов узла); `VALUE` подставляет `{...}` из данных (tokenize). `View`-результаты рендерятся в строку.
- **`Svc\Nodes`**: фабрики узлов (`createCall/createHandler/createValue/createDataModifier/createInput`), `export/import`, `delete`, `canBeAssigned`, геттеры/сеттеры `data`.
- **`Svc\Cats`**: дерево категорий (`get/getRootCat/getCatHandlers/create/delete/export/import`).
- `Installer` — заглушка `ModuleInstallerInterface` (легаси).

## Публичный API / CLI

- `-/controllers/main.php`: `compile` (все), `compileHandler`, `render` (source+data).
- `-/controllers/dev.php`: `getOrphanedTargetsPacks`, `deleteOrphanedHandlers` (чистка «осиротевших»).
- `-/controllers/app/exchange.php`: `importCat` (импорт категории обработчиков; используется `ewma-access`).
- `std/` — служебные узлы (`dataTarget`, `main`).

## Вызов из кода

```php
handlers()->render('path/или id/или Handler', $data);   // граф
$this->c('#source', $data);   // путь, начинающийся с '#', уходит в handlers()->render()
```

## Интеграции

- **`ewma-routers`**: `Route::handler()` (morphOne) — обработчик ответа маршрута; при компиляции роутера handler компилируется.
- **`ewma-access`**: импорт дерева прав.
- **`ewma-call-center`**: команды вида `#source`.
- **`std-controls-grid`**: строит грид из handler-описаний (`handlers()->render('fields')`).

## UI и маршруты

Виден как `/cp/handlers` (роутер id 20). Узлы: `ui` (категории + список обработчиков), `ui/handler` (редактор handler'а), `ui/handler/nodes` (редактор узлов: `call`, `handler`, `value`, `input`, `dataModifier`, у каждого — `cp`). UI рисует handler-дерево цветными блоками с подписями `combine_mode`, `path`, `mappings` — так же, как в роутерах.

## Кеш и артефакты

- `cache/handlers/id/<id>.php` — скомпилированный handler.
- `cache/handlers/ids_by_paths.php` — карта «путь → id» (для вызова по пути).
- Пересборка: `handlers()->compileAll()` (или CLI).
- `-/data/install/handlers.php`, `-/data/install/handlers/main.json`.

## Ограничения / замечания

- `getUsingHandlers`/`delete(...,$withUsages=true)` содержат закомментированную фильтрацию по `source_handler_id` — возможно, учёт «кто использует handler» неполный.
- `Installer` — пустая заглушка.
- Есть риск «осиротевших» handler'ов после удаления целей — есть чистильщик в `dev`.
