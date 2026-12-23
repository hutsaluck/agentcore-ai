# AgentCore AI

- PHP 8.4+, Laravel 13, PostgreSQL, Redis. Інтерфейс React, TypeScript та Inertia.
- Межі агентного коду описані в docs/adr. Будь-яка дія моделі проходить реєстр і політику.
- Tenant ID походить із серверного principal або перевіреного джерела webhook.
- Локальні перевірки використовують синтетичні дані та mock-провайдери.
- Перед здачею запускай PHPUnit, Pint, Larastan, frontend build та доречні тести відновлення.
