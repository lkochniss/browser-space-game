# Browser Space Game

A good old browser game: build up planets, research, colonize other solar systems and let trade routes and
governors run your colonies while you are away. Written with PHP and Symfony (AssetMapper and Tailwind, no
Node build). There is no login yet: the demo has one player.

- **Player wiki** (German): https://lkochniss.github.io/browser-space-game/
- **Documentation** (German): [docs/index.md](docs/index.md)
- **Setup and commands**: [docs/development/HANDBOOK.md](docs/development/HANDBOOK.md)

## State

| Works | Not there yet |
|-------|---------------|
| Mines, supplies, power, storage, population, build queue | Login, several real players |
| Research with queue, drives, colonization, several systems | Battles (engine and buildings exist, nothing triggers them) |
| Ships, fleets with stopovers, trade routes, governors | Probes, factions, space stations |
| Web demo and console demo on the same save game | Production deployment |

The world ticks every 15 minutes, also while nobody plays.

## Quick start

Everything runs in Docker, see the handbook for the details.

```bash
docker compose build php
docker compose run --rm --no-deps -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer php composer install
docker compose run --rm --no-deps -u "$(id -u):$(id -g)" -p 127.0.0.1:8080:8000 php bin/demo
```

`bin/demo` starts the web demo on http://localhost:8080 together with the background run that keeps the
world ticking. The console demo is `php bin/console app:demo:run --env=demo` in the same container.
