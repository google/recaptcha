# Contributing

Want to contribute? Great! First, read this page (including the small print at
the end).

## Contributor License Agreement

Before we can use your code, you must sign the [Google Individual Contributor
License
Agreement](https://developers.google.com/open-source/cla/individual?csw=1)
(CLA), which you can do online. The CLA is necessary mainly because you own the
copyright to your changes, even after your contribution becomes part of our
codebase, so we need your permission to use and distribute your code. We also
need to be sure of various other things, for instance that you'll tell us if you
know that your code infringes on other people's patents. You don't have to sign
the CLA until after you've submitted your code for review (a link will be
automatically added to your Pull Request) and a member has approved it, but you
must do it before we can put your code into our codebase. Before you start
working on a larger contribution, you should get in touch with us first through
the issue tracker with your idea so that we can help out and possibly guide you.
Coordinating up front makes it much easier to avoid frustration later on.

## Linting and testing

Local development requires PHP `>=8.4` and either Xdebug or PCOV (needed for
code coverage in PHPUnit). We use Composer validation and security auditing,
PHP Coding Standards Fixer (`php-cs-fixer`), PHPStan (`level: max` with strict
and PHPUnit rules), and PHPUnit to keep the codebase consistent and verified:

```sh
composer install
composer validate --strict
composer audit
composer run lint
composer run phpstan
composer run test
```

Use `composer run lint-fix` to automatically fix formatting issues reported by
`composer run lint`.

All of these checks run automatically in GitHub Actions on every Pull Request,
along with `roave/backward-compatibility-check` against the latest release tag
to guard `2.x` backward compatibility. Running them locally before submission
avoids unnecessary round trips, though tests can be a little daunting so feel
free to submit your PR and ask for help.

## Code reviews

All submissions, including submissions by project members, require review.
Reviews are conducted on the Pull Requests. The reviews are there to ensure and
improve code quality, so treat them like a discussion and opportunity to learn.
Don't get disheartened if your Pull Request isn't just automatically approved.

### The small print

Contributions made by corporations are covered by a different agreement than the
one above, the Software Grant and Corporate Contributor License Agreement.
