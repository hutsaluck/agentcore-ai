# Testing

```sh
composer install
npm ci
php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=512M
npm run typecheck
npm test
npm run build
npx playwright install chromium
npm run e2e
```

The PHP test configuration defaults to SQLite. Run it against a dedicated PostgreSQL database by overriding `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_USERNAME` and `DB_PASSWORD` before launch. `RefreshDatabase` may replace schema in that dedicated database.

The contract suite uses HTTP fakes for provider calls and synthetic signed webhook requests. Feature tests confirm contractor replanning, rescheduling, approval deduplication, encrypted message storage, stale worker decisions, lease reclaim, no duplicate communications, policy denial and tenant isolation. The deterministic simulation follows the same HTTP and runtime paths as operator use. Playwright covers desktop and mobile rendering, keyboard navigation and real mutations in a Compose sandbox. Test credentials are read from environment or the generated local file.

Use the [evaluation dataset](EVALUATIONS.md) for result scoring. Live provider qualification should use a separately authorized configurations and synthetic inputs.

For concurrent-worker verification, migrate a fresh dedicated PostgreSQL database ending in `_test`, set `APP_ENV=testing` with the mock provider and demo password, then run `php ops/concurrency-probe.php`. The program starts four competing processes and checks the expected tool sequence and exactly one recorded contractor contact.
