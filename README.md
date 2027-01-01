<p align="center">
    <a href="https://spiral.dev"><img alt="Spiral Framework" src="https://user-images.githubusercontent.com/773481/208930590-af74898e-327b-405a-830d-dafba7afa5d9.png"></a>
</p>

<p align="center">High-performance long-living full-stack PHP framework</p>

<div align="center">

[![Documentation](https://img.shields.io/badge/Documentation-blue?style=for-the-badge&logo=gitbook&logoColor=white)](https://spiral.dev/docs)
[![Sponsor](https://img.shields.io/static/v1?style=for-the-badge&label=&message=Sponsor&logo=githubsponsors&logoColor=white&color=%23EA4AAA)](https://github.com/sponsors/spiral)

[![Psalm Level](https://shepherd.dev/github/spiral/framework/level.svg)](https://shepherd.dev/github/spiral/framework)
[![Type Coverage](https://shepherd.dev/github/spiral/framework/coverage.svg)](https://shepherd.dev/github/spiral/framework)
[![Codecov](https://codecov.io/gh/spiral/framework/branch/3.x/graph/badge.svg)](https://app.codecov.io/gh/spiral/framework/tree/3.x)
[![Discord](https://img.shields.io/badge/discord-chat-magenta.svg)](https://discord.gg/spiralphp)

</div>

<br />

Spiral Framework is a High-Performance Long-Living Full-Stack framework and group of over sixty
PSR-compatible components. The Framework execution model based on a hybrid runtime where some services
(GRPC, Queue, WebSockets, etc.) handled by [RoadRunner](https://github.com/roadrunner-server/roadrunner) application server and
the PHP code of your application stays in memory permanently (anti-memory leak tools included).

## Get Started

### Installation

```bash
composer require spiral/framework
```

[![PHP](https://img.shields.io/packagist/php-v/spiral/framework.svg?style=flat-square&logo=php)](https://packagist.org/packages/spiral/framework)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/spiral/framework.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/framework)
[![License](https://img.shields.io/packagist/l/spiral/framework.svg?style=flat-square)](LICENSE)
[![Total Downloads](https://img.shields.io/packagist/dt/spiral/framework.svg?style=flat-square)](https://packagist.org/packages/spiral/framework/stats)

A new project starts from the [application skeleton](https://github.com/spiral/app):

```bash
composer create-project spiral/app my-app
```

## Features

- Battle-tested since 2013
- [Lightning fast full-stack PHP framework](https://www.techempower.com/benchmarks/#section=data-r0&hw=ph&test=fortune&l=yw2xvj-73&c=6&d=1g&a=2&o=e)
- PSR-{3,4,7,11,12,14,15,16,17} compliant
- Powerful [application server](https://roadrunner.dev/) and resident memory application kernel
- Native support of queue (AMQP, SQS, Beanstalk, Kafka) and background PHP workers
- Queue supervision
- GRPC server and client via [RoadRunner bridge](https://github.com/spiral/roadrunner-bridge)
- Pub/Sub, event broadcasting
- HTTPS, HTTP/2+Push, FastCGI
- PCI DSS compliant
- Encrypted cookies, signed sessions, CSRF-guard
- MySQL, MariaDB, SQLite, PostgreSQL, SQLServer support, auto-migrations
- The [ORM](https://github.com/cycle/orm) you will use for the next 25 years
- The [Temporalio](https://github.com/spiral/temporal-bridge) is the simple, scalable open source way to write and run reliable workflows
- Intuitive scaffolding and prototyping (it literally writes code for you)
- Helpful class discovery via static analysis
- Authentication, RBAC security, validation, and encryption
- Dynamic template engine to create your own HTML tags (or just use Twig)
- MVC, HMVC, CQRS, Queue-oriented, RPC-oriented, CLI apps... any apps


## Bridges
| Package                  | Latest Version                                                                                                                                                              |
|--------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| spiral/roadrunner-bridge | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/roadrunner-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/roadrunner-bridge) |
| spiral/rapira-bridge     | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/rapira-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/rapira-bridge)         |
| spiral/cycle-bridge      | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/cycle-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/cycle-bridge)           |
| spiral/temporal-bridge   | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/temporal-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/temporal-bridge)     |
| spiral/data-grid-bridge  | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/data-grid-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/data-grid-bridge)   |
| spiral/sapi-bridge       | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/sapi-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/sapi-bridge)             |
| spiral/nyholm-bridge     | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/nyholm-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/nyholm-bridge)         |
| spiral/otel-bridge       | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/otel-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/otel-bridge)             |
| spiral/sentry-bridge     | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/sentry-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/sentry-bridge)         |
| spiral/twig-bridge       | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/twig-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/twig-bridge)             |
| spiral/marshaller-bridge | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/marshaller-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/marshaller-bridge) |
| spiral/filters-bridge    | [![Latest Stable Version](https://img.shields.io/packagist/v/spiral/filters-bridge.svg?style=flat-square&logo=packagist)](https://packagist.org/packages/spiral/filters-bridge)       |

> **Note**:
> You can find more community packages in [spiral-packages](https://github.com/spiral-packages/) organization.
