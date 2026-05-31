# epp-client — EPP knihovna (pinga/tembo), EURid extension

## Tento soubor si čti, když pracuješ v tomto adresáři

> Toto je **vlastní git repo** (fork getnamingo/epp-client) a v parent workspace je
> `.gitignore`-ováno. Commituješ tady, uvnitř `epp-client/`. **Nikdy `git push` do origin/remote** — push provádí uživatel ručně.

## Kde je EURid kód

- `src/Registries/EuEpp.php` — **jediný** EURid soubor. `class EuEpp extends Epp`,
  namespace `Pinga\Tembo\Registries`.
  - `addLoginObjects()` / `addLoginExtensions()` — EURid `objURI` / `extURI` při loginu
  - `domain*`, `contact*`, `host*` — EURid varianty příkazů
- `src/Epp.php` — společná base třída: `connect`, `login`, `hello`, `logout`,
  `setLoginObjects`, `setLoginExtensions`, `disableLogging`. **Měň jen po dohodě** (sdílí
  ji všechny registry).
- `src/EppRegistryFactory.php` — `EppRegistryFactory::create('EU')` → `new EuEpp()`
- `examples/{Connection,Hello}.php` — vzor připojení/login/hello (použij pro sandbox)

> Pozn.: starší dokumentace mluvila o `src/Epp/Extensions/EU/` a `tests/Eurid/` — ty
> **neexistují**. Platí cesty výše.

## Coding style
- PSR-12 (Laravel/Symfony standard), PHP `^8.3`
- Drž se stylu okolního kódu v `EuEpp.php` (XMLWriter, `$params = array()` signatury)
- Fixture XML: 2 mezery odsazení

## Testy — harness je aktivní (Fáze 2 hotova)
`composer.json` má `require-dev phpunit/phpunit` a script `test`. Spouštěj:
```bash
composer test                                    # všechny testy (33 zelených)
composer test -- --filter=Eurid                  # jen Eurid testy
vendor/bin/phpstan analyse src/Registries/EuEpp.php
vendor/bin/php-cs-fixer fix --dry-run src/Registries/EuEpp.php
```

## Workflow: když edituješ

1. **Změna v `src/Registries/EuEpp.php`**
   - Nejdřív uprav/přidej test v `tests/Eurid/*Test.php`
   - Pak `src/Registries/EuEpp.php`
   - `composer test` musí být green
   - Commit: `feat(eurid): ...` nebo `fix(eurid): ...`

2. **Přidání nového XML elementu**
   - Přidej fixture XML do `tests/fixtures/eurid/` (vzor z `../docs-eurid/EPP_examples/`)
   - Napiš test, který to parsuje (offline, RED)
   - Implementuj parser/builder (GREEN)
   - Volitelně potvrď živě: `cd ../eurid-sandbox && php artisan eurid:hello` proti tryout

## Pokud máš otázku na EURid
- Ptej se konkrétně: „V `../docs-eurid/EPP_schemas/eurid-1.0.xsd` řádek X, element Y — je
  povinné nebo volitelné?" nebo cituj `../docs-eurid/guidelines-extract.md`
- Ne: „Jak by měla vypadat eurid response?" — to uhádnu špatně
