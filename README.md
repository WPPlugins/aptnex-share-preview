# Source and development tools

Author: Aptnex — https://aptnex.com/  
Copyright (C) 2026 Aptnex. SPDX-License-Identifier: GPL-2.0-or-later.  
License: https://www.gnu.org/licenses/gpl-2.0.html

Authorship headers are included in project-owned source files. The GPL text
in LICENSE and third-party notices are preserved verbatim. Aptnex is the
project attribution, not a claim of ownership over WordPress-provided libraries.

All runtime source is included in this distribution under the GPL-2.0-or-later
license in LICENSE. PHP lives in aptnex-share-preview.php, uninstall.php and
includes/. The original JavaScript and CSS are in assets/. The translation
template is in languages/. There is no minification, transpilation, bundling,
generated JavaScript, npm dependency, or frontend build step. The assets are
edited directly and WordPress provides their declared JavaScript dependencies.
No Composer autoloader or third-party PHP package is required at runtime.

## Reproduce the installable ZIP

Requirements: Python 3.9 or newer with its standard library. From the root of
an extracted distribution, run:

```sh
python3 scripts/build-release.py --output-dir /tmp/aptnex-preview-build
```

The script copies an explicit allowlist, creates a deterministic versioned ZIP,
and writes its SHA-256 checksum and per-file manifest in the output directory.
It does not download, compile, execute PHP, install, or publish anything. It also
writes a stage/ directory. Use a dedicated output directory: existing generated
files there are replaced. Dependencies, credentials, WordPress, test fixtures
and listing graphics are excluded. Source and these build instructions remain
in the generated ZIP so it can reproduce itself without private repository
access.

## Development checks

Optional Composer-based PHPCS/PHPStan quality checks are maintained in the
development checkout and are not runtime dependencies or compilation tools.
They are excluded from this installable distribution. The Python packaging
script above is the only tool needed to reproduce the ZIP; no other source
or build configuration is required.
