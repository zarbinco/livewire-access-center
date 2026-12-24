# Contributing

Thank you for helping. Issues and pull requests are welcome on GitHub.

## Setup

```bash
composer install
npm install
composer serve     # demo app with sample people and roles at http://localhost:8000
```

The demo app lives in `workbench/`. Sign in as any sample person from its sign-in page.

## Before you open a pull request

```bash
composer test      # Pest: unit, feature and Livewire tests
composer analyse   # Larastan, level 8, no baseline
composer lint      # Pint
npm test           # JS tests
npm run build      # rebuild resources/dist and commit it with your change
```

- Add or change tests with every change in behaviour. Test a feature switched on and off when it has a switch.
- Keep every text in `resources/lang`. When you add a key in `en`, add it in `fa` too (a test checks that both
  files have the same keys); an English placeholder is fine if you do not speak Persian.
- Use logical CSS properties (`inline-start`, not `left`), so right-to-left pages keep working.
- Do not add front-end dependencies: the page uses only the Alpine.js that ships with Livewire.
- Note your change under "Unreleased" in `CHANGELOG.md`.

## Security issues

Please report them privately, as described in [SECURITY.md](SECURITY.md).
