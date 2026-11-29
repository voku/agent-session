# Development

```bash
composer install
composer ci   # validate --strict + phpunit + phpstan
```

## Where to make repository changes

| Concern | Source of truth |
| --- | --- |
| Session identity, state and persistence | [`src/Session.php`](../src/Session.php), [`src/SessionStatus.php`](../src/SessionStatus.php) and [`src/SessionStore.php`](../src/SessionStore.php) |
| Recorded validation observations | [`src/ValidationEvidence.php`](../src/ValidationEvidence.php) and [`src/ValidationEvidenceStore.php`](../src/ValidationEvidenceStore.php) |
| Bounded handoff to another agent | [`src/SessionHandoffProjector.php`](../src/SessionHandoffProjector.php) and [`src/SessionHandoff.php`](../src/SessionHandoff.php) |
| Integration and CLI contracts | [PHP API](php-api.md), [CLI reference](cli.md) and [`src/Cli.php`](../src/Cli.php) |
| Regression tests | [`tests/`](../tests/) |

The package ships a maintainer skill for agents working on the package itself,
at `resources/skills/agent-session-maintainer/SKILL.md`. Resolve shipped assets
through `PackageResources` instead of hard-coding paths:

```php
use voku\AgentSession\PackageResources;

PackageResources::SKILLS;       // 'resources/skills'
PackageResources::skillsRoot(); // absolute path inside the installed package
```

See [CONTRIBUTING.md](../CONTRIBUTING.md) before opening a pull request.
