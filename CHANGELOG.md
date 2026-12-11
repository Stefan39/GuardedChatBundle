# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.3.0] - 2026-12-11

### Changed
- Requires `doctrine/dbal` 4.3 or later and `doctrine/doctrine-bundle` 2.18 or later (was DBAL 3.8 through doctrine/orm, DoctrineBundle 2.13). `chat_message.context_snippet_ids` is mapped with DBAL's `jsonb` type instead of the `json` type with the `jsonb` option, which DBAL 4.3 deprecates. The DDL stays the same, so `doctrine:migrations:diff` stays empty.
- DBAL 4 still reads JSONB columns back as `json` with the `jsonb` option and then reports that deprecation itself, for example during `doctrine:migrations:diff`. DBAL 5 maps them to `jsonb`; to get that behaviour now, set `doctrine.dbal.mapping_types.jsonb: jsonb`.
- The test suite fails on any deprecation, including those Doctrine reports, in both the lowest and the highest dependency set.

### Fixed
- Looking up the chat session no longer triggers Doctrine ORM 3.7's deprecation of a null lock mode, which DoctrineBundle 2's repository proxy passes on.

## [1.2.0] - 2026-11-30

### Changed
- Requires `doctrine/orm` 3.7 or later (was 3.3). The repositories pass `\SortDirection` to `orderBy()` and `addOrderBy()`, because Doctrine ORM 3.7 deprecates string sort directions; `\SortDirection` comes from `symfony/polyfill-php86`, which doctrine/orm 3.7 requires.

## [1.1.3] - 2026-11-30

### Fixed
- The prepended Doctrine entity mapping no longer sets `alias`. DoctrineBundle 3.4 deprecates mapping aliases, and Doctrine ORM 3 no longer supports entity namespace aliases, so nothing used it.

### Changed
- The test suite and static analysis run against Symfony 8.2.

## [1.1.2] - 2026-10-30

### Fixed
- A missing Symfony AI platform service no longer breaks the container: the chat is switched off and the reason is logged. Fresh installs with the recipe boot before a platform is configured.

### Changed
- README: describes the manual setup until the Flex recipe is merged into symfony/recipes-contrib.

## [1.1.1] - 2026-10-25

### Fixed
- `composer.json` now carries the `symfony-ux` keyword. Without it Symfony Flex dropped the bundle's entry from `assets/controllers.json` on every `composer update`, `require` or `remove`, so the chat widget was no longer loaded. After upgrading from an earlier version, check that the entry is still there and re-add it if needed (see README).

## [1.1.0] - 2026-10-22

### Added
- `retention.log_level` sets the PSR-3 level of the log entry each prune run writes (default `info`), so production logs that keep only `warning` and above still record it.
- `chat_enabled()` Twig function with the same two-stage check as the session endpoint, registered when Twig is installed.
- A `verify` listener can reject its token promise with a string or an error carrying `userMessage`; the widget shows that text. Without one it shows the new `widget.error_verification` text instead of the generic error.
- Widget template variables `root_attributes`, `user_message_class` and `assistant_message_class`, also settable in a template that extends `@GuardedChat/widget.html.twig`.

## [1.0.2] - 2026-10-12

### Fixed
- `%env(...)%` placeholders for the `enabled` flag (as used in the README and the Flex recipe) made the container fail with "Invalid type for path guarded_chat.enabled". The rate limiters are now derived from the raw configuration instead of a second pass through the full config tree.
- `symfony/translation` and `symfony/yaml` are required instead of only suggested through dev dependencies: the bundle ships YAML translations and needs a translator, so a fresh skeleton app failed on `cache:clear` right after `composer require`.

## [1.0.1] - 2026-10-12

### Fixed
- Require `symfony/ai-bundle`. The `ai:` platform configuration that the README and the Flex recipe of `symfony/ai-generic-platform` rely on is loaded by that bundle; without it `cache:clear` failed right after `composer require` in an app that did not have it yet.

## [1.0.0] - 2026-10-12

### Added
- Bundle skeleton, chat session tokens, prompt versions, guards, streaming pipeline on Symfony AI and retention (v0.1 core).
- Knowledge base: `ChatKnowledgeSnippet` with unchanged table, `KnowledgeRetrieverInterface`, `PostgresFullTextRetriever` (configurable text search configuration) and a `NullRetriever` default, translatable `ChatKnowledgeFormatter`, snippet ids recorded with each answer.
- Chat widget: Stimulus controller (`assets/`, served by AssetMapper), overridable `@GuardedChat/widget.html.twig` with blocks, default stylesheet driven by CSS custom properties, English and German texts including the Art. 50 AI notice, a `verify` event as the hook for human verification, configurable action buttons.
- README in English and German with demo GIF, a section on how the bundle relates to Symfony AI, and the Flex recipe sources under `docs/recipe/`.

[Unreleased]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.3.0...HEAD
[1.3.0]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.1.3...v1.2.0
[1.1.3]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.0.2...v1.1.0
[1.0.2]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Stefan39/GuardedChatBundle/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Stefan39/GuardedChatBundle/releases/tag/v1.0.0
