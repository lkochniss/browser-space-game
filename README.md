# Browser Space Game

Good old browser game: a space building game written with PHP and Symfony. Game logic and a console
demo exist. The web frontend so far is a styled start page for the demo (AssetMapper and Tailwind, no Node).

`bin/demo` (inside the PHP container) starts the web demo together with the background run
`app:world:advance --loop`, which keeps the world ticking while nobody plays.

Documentation (German): [docs/index.md](docs/index.md). Setup and commands:
[docs/development/HANDBOOK.md](docs/development/HANDBOOK.md).
