# Changelog

All notable changes to this package are documented in this file. The format follows
[Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/), and the package follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- A server that plays the APIs named in `testtrack.php` and keeps what it is sent, with OAuth2, basic, bearer and key
  credentials.
- Faults on demand: statuses, slow answers, answers lost after the write.
- Seeds, snapshots, comparison and restoration, from the command line and from the screens.
- `Testing\SimulatedApi`, to call a definition from a PHPUnit test without the server.
- `testtrack verify`, which runs scenarios on the simulated API and on the real one, and `testtrack facts`, which lists
  how each rule of a definition is known.
- The screens in English and in French, as the browser or the back office asks.
- `Bridge\TesttrackBundle`, which shows the screens in the Switchyard back office, marked "devmode". Needs
  switchyard-kit 1.8.
