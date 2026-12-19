# Majorsilence Reporting — PHP Wrappers

Three wrappers are provided for generating reports from PHP. Pick the one that matches how you deploy the reporting engine:

| Wrapper | Mechanism | Requires |
|---|---|---|
| `MajorsilenceReporting\Report` | subprocess → RdlCmd (.NET DLL) | .NET runtime on the host |
| `MajorsilenceReporting\ReportAot` | subprocess → RdlCmd (self-contained or AOT binary) | nothing extra |
| `MajorsilenceReporting\ReportNative` | in-process FFI → rdlnative shared library | PHP FFI extension |

**PHP 8.1 or later** is required (constructor property promotion and `str_contains`/`str_starts_with` are used throughout).

---

## Setup

### Install PHP

- **Linux (Debian/Ubuntu):**
  ```bash
  sudo apt-get update && sudo apt-get install -y php php-cli
  php --version
  ```
- **macOS** (via Homebrew):
  ```bash
  brew install php
  php --version
  ```
- **Windows** — download from [windows.php.net](https://windows.php.net/download/) or use winget:
  ```powershell
  winget install PHP.PHP
  php --version
  ```

### Install via Composer (recommended)

Add this package to your project from [Packagist](https://packagist.org/packages/majorsilence/reporting):

```bash
composer require majorsilence/reporting
```

Then autoload in your script:

```php
require_once __DIR__ . '/vendor/autoload.php';
```

`ext-ffi` is only needed if you use `ReportNative`/`RdlLibrary` — `Report` and `ReportAot` work with a stock PHP install.

### Developing this repo

Clone the repo and install its own dependencies (adds `phpunit/phpunit` for the test suite):

```bash
composer install
```

### Manual install (no Composer)

```php
require_once '/path/to/reporting-php/src/Report.php';
require_once '/path/to/reporting-php/src/ReportAot.php';
// or
require_once '/path/to/reporting-php/src/ReportNative.php';
```

---

## Option 1 — `Report` (subprocess, .NET runtime required)

Use this when you have the .NET runtime installed on the host and want to run `RdlCmd.dll` through `dotnet`.

```php
use MajorsilenceReporting\Report;

$rpt = new Report(
    reportPath:  '/path/to/report.rdl',
    rdlCmdPath:  '/path/to/RdlCmd.dll',
    dotnetPath:  'dotnet',          // omit on Windows when using a native exe
);
$rpt->set_connection_string('Data Source=/path/to/northwindEF.db');
$rpt->set_parameter('Country', 'Germany');

// Export to a file
$rpt->export('pdf', '/tmp/output.pdf');

// Export to memory (binary string for pdf/tif/rtf; text string for csv/html/xml)
$data = $rpt->export_to_memory('pdf');
```

### Windows

```php
$rpt = new Report(
    reportPath: 'C:\\reports\\report.rdl',
    rdlCmdPath: 'C:\\RdlCmd\\RdlCmd.exe',
);
```

---

## Option 2 — `ReportAot` (subprocess, no runtime required)

Use this with an AOT-compiled or self-contained RdlCmd binary. No `dotnetPath` — the binary runs directly.

Download the appropriate binary from the release:
- `majorsilence-reporting-rdlcmd-aot-linux.zip` → `linux-x64/` or `linux-arm64/`
- `majorsilence-reporting-rdlcmd-aot-osx.zip` → `osx-x64/` or `osx-arm64/`
- `majorsilence-reporting-rdlcmd-aot-windows.zip` → `win-x64/` or `win-arm64/`

Or use the self-contained (non-AOT) build from `majorsilence-reporting-rdlcmd-self-contained.zip`.

```php
use MajorsilenceReporting\ReportAot;

$rpt = new ReportAot(
    reportPath: '/path/to/report.rdl',
    rdlCmdPath: '/path/to/RdlCmd',  // RdlCmd.exe on Windows
);
$rpt->set_connection_string('Data Source=/path/to/northwindEF.db');
$rpt->set_parameter('Country', 'Germany');

$rpt->export('pdf', '/tmp/output.pdf');
$data = $rpt->export_to_memory('xlsx');
```

On Linux/macOS, make the binary executable:

```bash
chmod +x /path/to/RdlCmd
```

---

## Option 3 — `ReportNative` (in-process FFI, no subprocess)

Use this for the lowest overhead: the reporting engine runs inside the PHP process via the FFI extension. No subprocess is spawned.

### Enable the FFI extension

```ini
; php.ini
extension=ffi
ffi.enable=true
```

### Load the library

Install the `rdlnative` library for your platform after `composer install` or `composer update`:

```bash
vendor/bin/majorsilence-reporting-install
```

It downloads the library from the matching [Reporting release](https://github.com/majorsilence/Reporting/releases), checks it against the checksum in the package, and puts it in the package's `native` directory, where `load()` finds it. It does nothing when the right version is already there. It needs the PHP `zip` extension.

Composer does not run commands of the packages it installs. To have it done on every install, add this to your own `composer.json`:

```json
"scripts": {
    "post-install-cmd": "majorsilence-reporting-install",
    "post-update-cmd": "majorsilence-reporting-install"
}
```

To use your own copy, pass its path to `load()` or set `RDLNATIVE_LIB`. Keep the library next to its sibling libraries.

On Linux the library needs glibc 2.34 or later (Ubuntu 22.04, Debian 12, RHEL 9) and ICU and fontconfig: `apt-get install libicu-dev libfontconfig1`. Without ICU the process is terminated on first use; if you cannot install it, set `DOTNET_SYSTEM_GLOBALIZATION_INVARIANT=1` in the environment before starting it.

> **Do not set `LD_LIBRARY_PATH` to the rdlnative directory.** It is not needed, and with rdlnative 27.0.0-alpha.11 it makes PHP crash with a segmentation fault the first time a report opens a SQLite database.

```php
use MajorsilenceReporting\RdlLibrary;
use MajorsilenceReporting\ReportNative;

// Load once per process
$lib = RdlLibrary::load();

$rpt = new ReportNative($lib, '/path/to/report.rdl');
$rpt->set_connection_string('Data Source=/path/to/northwindEF.db');
$rpt->set_parameter('Country', 'Germany');

// Export to a file
$rpt->export('pdf', '/tmp/output.pdf');

// Export to memory — returns raw binary string for binary formats
$data = $rpt->export_to_memory('pdf');
```

---

## Supported export formats

| Format | Description | `Report` | `ReportAot` / `ReportNative` |
|---|---|---|---|
| `pdf` | PDF (default) | ✓ | ✓ |
| `csv` | Comma-separated values | ✓ | ✓ |
| `xlsx` | Excel workbook | ✓ | ✓ |
| `xlsx_table` | Excel workbook (table style) | | ✓ |
| `xml` | XML | ✓ | ✓ |
| `rtf` | Rich Text Format | ✓ | ✓ |
| `tif` | TIFF image | ✓ | ✓ |
| `tifb` | TIFF image (black & white) | | ✓ |
| `html` | HTML | ✓ | ✓ |
| `mht` | MHTML | | ✓ |

An unrecognised format string defaults to `pdf`.

---

## Running the tests

The test suite (`tests/ReportNativeTest.php`, PHPUnit) covers `ReportNative`. It requires a published `rdlnative` shared library and is skipped automatically if `RDLNATIVE_LIB` is not set.

```bash
# Build the native library first (from the main Reporting repo)
dotnet publish RdlNative -c Release-DrawingCompat -r linux-x64 -f net10.0 \
    --self-contained true -p:PublishAot=true \
    -o /tmp/rdlnative-pub

# Run tests
export RDLNATIVE_LIB=/tmp/rdlnative-pub/librdlnative.so
export REPORTING_REPO_ROOT=/path/to/Reporting
composer test
```

On macOS replace `linux-x64` with `osx-arm64` (or `osx-x64`) and `librdlnative.so` with `librdlnative.dylib`.

---

## Examples

See the `Examples/` subdirectory for runnable scripts:

- `test1.php` — basic PDF export to file
- `test2-connection-string-parameter.php` — connection string and report parameters
- `test3-streaming.php` — exporting to memory for streaming HTTP responses

---

## Releasing (maintainers)

This package is published on [Packagist](https://packagist.org/packages/majorsilence/reporting). Packagist has no build/upload step -- it reads versions directly from git tags via a GitHub webhook (configured once on the Packagist package page). To cut a release:

```bash
git tag vX.Y.Z -m "Release vX.Y.Z"
git push origin vX.Y.Z
```

Packagist picks up the new tag automatically within a few minutes via the webhook. If it doesn't, click "Update" on the package page, or check Settings -> Webhooks on GitHub.
