# Contributing

Thank you for considering contributing to this project! Every contribution is welcome and helps improve the quality of the project. To ensure a smooth process and maintain high code quality, please follow the steps below.

## Requirements

- [DDEV](https://ddev.readthedocs.io/en/stable/)

## Preparation

```bash
# Clone repository
git clone https://github.com/konradmichalik/typo3-page-metrics.git
cd typo3-page-metrics

# Start the project with DDEV
ddev start

# Install dependencies
ddev composer install
```

## Run linters and static code analysis

```bash
# Everything
ddev cgl

# Specific tools
ddev cgl lint:php
ddev cgl fix:php
ddev cgl sca:php
```

`sca:php` also reports unused code. Delete what is dead, mark public API with
`@api` in its PHPDoc, and ignore a property only a Fluid template reads in
`Tests/CGL/phpstan.neon`, scoped by identifier and path, with the reason.
`Tests/CGL/phpstan-baseline.neon` stays empty: it is for existing code when
adopting a new preset version, never for new code.

## Check translations

`ddev composer lint:translations` validates the XLIFF files and looks for
missing references (`move-elevator/typo3-translation-validator`). Orphaned keys
are only reported. The validator is not in `composer.json`, CI installs it
through the reusable translations workflow. Locally add it first and restore
`composer.json` and `composer.lock` afterwards:

```bash
ddev composer config allow-plugins.move-elevator/composer-translation-validator true
ddev composer require --dev move-elevator/typo3-translation-validator
```

## Run tests

```bash
# Unit tests
ddev composer test:unit

# Functional tests
ddev composer test:functional

# Unit tests, then functional tests
ddev composer test

# Both suites with merged code coverage (pcov is installed in the web image)
ddev composer test:coverage
```

`test:coverage` runs the unit and functional suites separately and merges
the two results, because neither alone describes the extension. It writes
`.Build/coverage/clover.xml` and lists every file under `Classes/` that is
not fully covered.

`autoload-dev` maps `Tests/Unit/` and `Tests/Functional/`, not all of `Tests/`.
In development mode TYPO3's functional test instance class-maps every PSR-4
directory of the extension, and `Tests/CGL/vendor` carries its own PHPUnit
(through `konradmichalik/ttt`). Mapped as a whole, the classes of that copy win
over the project's PHPUnit and every functional test fails in
`TestResult::__construct()` (argument #22 must be of type array). For a test
class in any other directory of `Tests/`, add a PSR-4 entry for that directory
to `autoload-dev`, never one for `Tests/` itself.

## TYPO3 setup

For testing the extension against a real backend, you need to set up the TYPO3 instances.

```bash
# Install all TYPO3 versions supported by the extension
ddev install all

# Or install a specific version
ddev install 13
ddev install 14

# Open the overview page
ddev launch

# Run TYPO3-specific commands
ddev 13 typo3 cache:flush
ddev all typo3 database:updateschema
```

## Submit a pull request

After completing your work, **open a pull request** and provide a description of your changes. Update the matching page in [docs/](docs/README.md) when a change affects what users see or configure. Ideally, your PR should reference an issue that explains the problem you are addressing.
