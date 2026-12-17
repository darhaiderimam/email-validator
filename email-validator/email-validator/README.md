# Email Validator API

[![CI](https://github.com/darhaiderimam/email-validator/actions/workflows/ci.yml/badge.svg)](https://github.com/darhaiderimam/email-validator/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-ready-2496ed?logo=docker&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)

A small REST API (plus a web page) that tells you whether an email address is worth sending to, before it reaches your database.

## Features

- **Syntax checks** with length limits from the email standards
- **MX lookup** to confirm the domain can receive mail (falls back to A/AAAA records)
- **Disposable provider detection** from a bundled, editable list
- **Role-address detection** (`info@`, `support@`, `noreply@` and similar)
- **Typo suggestions** such as `sam@gmial.com` → `sam@gmail.com`
- **Score and status**: `valid`, `risky` or `invalid`, with a reason
- **Bulk endpoint** for up to 25 addresses per request
- **Redis** for caching DNS lookups and per-IP **rate limiting**
- **OpenAPI** spec served at `/openapi.yaml`
- **PHPUnit** tests, run on every push with **GitHub Actions**

## Quick start

```bash
git clone https://github.com/darhaiderimam/email-validator.git
cd email-validator
docker compose up --build
```

Open **http://localhost:8080** for the web page, or call the API:

```bash
curl "http://localhost:8080/api/validate?email=sam@gmial.com"
```

```json
{
    "email": "sam@gmial.com",
    "valid": false,
    "status": "risky",
    "score": 70,
    "reason": "Possible typo, did you mean gmail.com?",
    "suggestion": "sam@gmail.com",
    "checks": {
        "syntax": true,
        "mx": true,
        "disposable": false,
        "role_account": false,
        "free_provider": false
    }
}
```

> The exact result for a domain depends on live DNS records.

## API

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/validate?email=` | Validate one address |
| POST | `/api/validate` | Validate one address (`{"email": "..."}`) |
| POST | `/api/validate/bulk` | Validate up to 25 (`{"emails": ["...", "..."]}`) |
| GET | `/api/health` | Status and which cache is in use |
| GET | `/openapi.yaml` | OpenAPI 3 specification |

Responses include `X-RateLimit-Limit` and `X-RateLimit-Remaining`. When the limit is passed, the API returns `429` with a `Retry-After` header. Defaults are 60 requests per 60 seconds per IP, configurable with `RATE_LIMIT` and `RATE_WINDOW`.

**Status rules**

| Status | Meaning |
|---|---|
| `valid` | Score 80 or higher |
| `risky` | Score 40 to 79 (disposable, role address or likely typo) |
| `invalid` | Bad syntax, no mail server, or score below 40 |

## Architecture

```mermaid
flowchart LR
    A[Client] --> B[Nginx]
    B --> C[PHP-FPM]
    C --> D[(Redis)]
    C --> E[DNS]
```

Redis stores cached MX lookups and rate-limit counters. If Redis is not reachable, the app falls back to an in-memory store, so validation still works but rate limiting only applies within a single request.

## Run the tests

```bash
docker compose run --rm app vendor/bin/phpunit
```

Or locally with PHP 8.1+ and Composer:

```bash
composer install
composer test
```

## Project structure

```
├── public/            Front controller and web page
├── src/
│   ├── Http/          Routing and JSON responses
│   ├── Validation/    EmailValidator and RateLimiter
│   ├── Dns/           DNS resolver (swappable in tests)
│   └── Storage/       Redis and in-memory stores
├── data/              Disposable domain list
├── tests/             PHPUnit tests
├── docker/            Nginx config and PHP Dockerfile
├── .github/workflows/ CI pipeline
└── openapi.yaml       API specification
```

## Roadmap

- [ ] API keys with per-key limits
- [ ] SMTP mailbox probing (opt-in)
- [ ] Larger, auto-updated disposable domain list
- [ ] Prometheus metrics

## License

MIT
