# Security Policy

## Supported Versions

Security fixes are released for the latest major version of Eventful. Fixes are only made to its latest release, so keep the plugin up to date.

## Reporting a Vulnerability

Please report vulnerabilities privately by [creating a report on GitHub](https://github.com/boundstate/eventful/security/advisories/new). Don't open a public issue or pull request, because that discloses the problem before sites can be updated.

Please include:

- The versions of Eventful, Craft and PHP you tested with.
- Steps to reproduce the issue on the latest release of Eventful.
- Who can exploit it (e.g. an anonymous visitor, or a control panel user with a particular permission), and what they gain.
- Any settings or template code the site needs for it to work.
- Whether the issue is already public or known to anyone else.

Only test against sites you own or have permission to test.

## What Happens Next

We aim to acknowledge reports within 3 business days. We'll then confirm the issue, and keep you informed while we work on a fix.

Security fixes are listed in the [changelog](CHANGELOG.md). We publish an advisory with the full details 30 days after the release that contains the fix, to give sites time to update. We may publish it sooner if the issue is already public or being exploited. Please don't share details before then.

We credit reporters in the advisory, unless you ask us not to. We don't offer payment for reports.

## Scope

We don't treat these as vulnerabilities in Eventful:

- Issues in Craft itself, which should be [reported to Craft CMS](https://craftcms.com/security).
- Issues in third-party libraries, unless the way Eventful uses or bundles them creates the problem.
- Issues that need an administrator account.
- Issues caused by a site's own templates, modules or server configuration.
- Results from automated scanners without a demonstrated impact.
