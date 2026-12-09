# Contributing

Rellaxed Schematic Pages is published "as is", as the core we use for our own websites. Issues are welcome: bug reports, questions and ideas help us improve it.

- **Bugs:** open an issue with the PHP version, the steps to reproduce and what you expected.
- **Security problems:** do not open an issue - see [SECURITY.md](SECURITY.md).
- **Pull requests:** small, focused changes are easiest to review. Run `php tools/extcheck.php -v` and `php tools/test.php` before you open one, and add a test for the change.

Principles the code follows (see [docs/PRINCIPLES.md](docs/PRINCIPLES.md)): PHP 8.1+ with basic extensions only, no external services, no database, nothing site-specific in the core.
