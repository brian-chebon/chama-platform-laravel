# Contributing

This is a portfolio project in active development. Issues and small pull requests are welcome.

## Getting started

You need Docker. Everything else runs in [Laravel Sail](https://laravel.com/docs/sail).

```bash
cp .env.example .env
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
  laravelsail/php84-composer:latest composer install --ignore-platform-reqs
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

The app runs at http://localhost and Mailpit at http://localhost:8025. `CLAUDE.md` lists the rest of the commands.

## Before you open a pull request

- Work on a branch named `feat/...`, `fix/...` or `chore/...`, one change per pull request.
- Write commit messages in the [Conventional Commits](https://www.conventionalcommits.org/) style and sign off each
  commit (`git commit -s`) to agree to the [Developer Certificate of Origin](https://developercertificate.org/).
- Add or update tests with the code. These must pass:
  - `sail pest` (CI also runs the suite on PostgreSQL);
  - `sail pint --test` and `sail php vendor/bin/phpstan analyse`;
  - `sail npm run check` and `sail npm run types:check`.
- Read the domain rules in `CLAUDE.md` first. Money is stored as integer cents, every posting goes through the ledger
  service, and tenant-owned models are scoped to their group.
- Use fictional data only. Never put real names, phone numbers or ID numbers in seeds, tests or screenshots.

## Licence

By contributing, you agree that your contributions are licensed under the [MIT License](LICENSE).
