# Changelog

All notable changes to `sandermuller/mercalli` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## v0.1.0 - 2026-12-08

<!-- verified-sha: 539bf51ba6520000b2222ea78e3853c280e591f7 -->
### Added

- `mercalli:generate` writes a LikeC4 model of the app from `vapor.yml`, routes, the schedule, disks, migrations, event listeners and the integrations in `composer.lock`. `laramint/laravel-brain` and the Laravel Cloud CLI are optional sources.
- Hosting presets for Laravel Vapor and Laravel Cloud.
- An incident catalog: each category links to the parts of the map it affects, with a highlight view and fix steps.
- `mercalli:build` writes an offline viewer: a start page, the map and an incident guide that ranks likely causes for a symptom or an error text.
- `mercalli:triage "<error>"` ranks the same causes in the terminal. `--json` prints the result for scripts.
- `mercalli:mcp --write` registers the LikeC4 MCP server for AI assistants, and the `triage` MCP tool when `laravel/mcp` is installed.
- `architecture/notes.yml` adds access details, runbook links and fix steps per part.
- `mercalli:check` and `mercalli:validate` report drift and an invalid model.
- Boost skills for setup, update and triage.
- Requires PHP 8.4+, Laravel 12 or 13, and Node.js for the LikeC4 build.

**Full Changelog**: https://github.com/SanderMuller/mercalli/commits/v0.1.0

## [Unreleased]
