# Project Rules

## Technology
- PHP 8.5+
- Symfony 7
- Doctrine ORM
- PostgreSQL
- PHPUnit

## Architecture
- Follow existing project architecture.
- Controllers must remain thin.
- Business logic belongs in services.
- Use dependency injection.
- Follow existing naming conventions.

## General Rules
- Analyze before making changes.
- Do not modify unrelated files.
- Never expose credentials.
- Never access production databases.
- Preserve backward compatibility.




# Project notes

## Migrations

- Never run `doctrine:migrations:migrate` (or `diff`)** — the user generates and
runs all migrations themselves via `php bin/console doctrine:migrations:diff` followed by
`doctrine:migrations:migrate`, the same as every other migration file in `src/Migrations/`.
- When a schema change is needed, write/modify entities and let the user generate the migration.
- DB is PostgreSQL;

## Verification commands

- `php -l <file>` for PHP syntax
- `php bin/console lint:twig <path>` for templates
- `php bin/console debug:router` to check route registration
- `php bin/console doctrine:schema:update --dump-sql` (dry-run) to compare entity mapping vs DB — read-only, safe
- `php bin/console cache:clear --env=dev` after changes


