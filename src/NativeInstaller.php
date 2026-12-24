<?php

declare(strict_types=1);

namespace MajorsilenceReporting;

/**
 * Downloads the rdlnative library for this platform into the package's native/ directory, where
 * RdlLibrary::load() finds it. Run it through `vendor/bin/majorsilence-reporting-install`.
 *
 * The release, and the checksum of each download, are pinned in native.sha256.
 */
final class NativeInstaller
{
    private const ASSET = 'majorsilence-reporting-rdlnative';
    private const LIBRARY = 'rdlnative';
    private const RELEASES = 'https://github.com/majorsilence/Reporting/releases/download';

    /** Path of the installed library, whether or not it is there. */
    public static function libraryPath(): string
    {
        $ext = match (PHP_OS_FAMILY) {
            'Windows' => 'dll',
            'Darwin' => 'dylib',
            default => 'so',
        };
        return self::directory() . DIRECTORY_SEPARATOR . self::LIBRARY . '.' . $ext;
    }

    /**
     * Path of the installed library, if it is the version native.sha256 pins.
     * @throws \RuntimeException if the library is missing or another version
     */
    public static function installedLibrary(): string
    {
        [$sha256] = self::pinned(self::platform()[0]);
        if (!is_file(self::libraryPath())) {
            throw new \RuntimeException('The rdlnative library is not installed. Run vendor/bin/majorsilence-reporting-install, or pass its path to load().');
        }
        if (!self::isPinned($sha256)) {
            throw new \RuntimeException('The installed rdlnative library is not the version this package pins. Run vendor/bin/majorsilence-reporting-install again, or pass its path to load().');
        }
        return self::libraryPath();
    }

    /**
     * Install the library unless the pinned version is already there.
     * @param callable(string): void|null $log receives progress messages
     * @return string path of the library
     */
    public static function install(?callable $log = null, bool $force = false): string
    {
        $log ??= static function (string $message): void {};
        [$asset, $rid] = self::platform();
        [$sha256, $file, $tag] = self::pinned($asset);

        $dir = self::directory();
        if (!$force && self::isPinned($sha256)) {
            $log(self::LIBRARY . " $tag is already installed.");
            return self::libraryPath();
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Installing the native library needs the PHP zip extension (ext-zip).');
        }

        $zip = tempnam(sys_get_temp_dir(), 'native');
        if ($zip === false) {
            throw new \RuntimeException('Cannot create a temporary file.');
        }
        $staging = $dir . '.' . bin2hex(random_bytes(4));
        $previous = $staging . '.old';
        try {
            $url = self::RELEASES . "/$tag/$file";
            $log("Downloading $url");
            if (!@copy($url, $zip)) {
                throw new \RuntimeException("Download of $url failed: " . (error_get_last()['message'] ?? 'unknown error'));
            }
            if (!hash_equals($sha256, (string) hash_file('sha256', $zip))) {
                throw new \RuntimeException("$file does not match its checksum in native.sha256.");
            }
            self::extract($zip, $rid, $staging);
            // The download's checksum, then the library's own, so a copy swapped in later is noticed.
            $library = $staging . DIRECTORY_SEPARATOR . basename(self::libraryPath());
            if (!is_file($library)) {
                throw new \RuntimeException("$file has no " . basename($library) . '.');
            }
            $librarySha256 = hash_file('sha256', $library);
            if ($librarySha256 === false) {
                throw new \RuntimeException("Cannot read $library.");
            }
            $stamp = $sha256 . "\n" . $librarySha256;
            if (file_put_contents($staging . DIRECTORY_SEPARATOR . '.installed', $stamp) === false) {
                throw new \RuntimeException("Cannot write to $staging.");
            }
            // Keep the installed copy until the new one is in its place, and put it back if that fails.
            if (is_dir($dir) && !rename($dir, $previous)) {
                throw new \RuntimeException("Cannot replace $dir: is the library in use?");
            }
            // An error handler may turn rename()'s warning into an exception; still restore the old copy then.
            try {
                $published = rename($staging, $dir);
            } catch (\Throwable) {
                $published = false;
            }
            if (!$published) {
                if (is_dir($previous) && !rename($previous, $dir)) {
                    throw new \RuntimeException("Cannot write to $dir. The previous installation is in $previous.");
                }
                throw new \RuntimeException("Cannot write to $dir.");
            }
        } finally {
            @unlink($zip);
            self::remove($staging);
        }
        // Only once the new copy is in place: after a failure this may be the only one left.
        self::remove($previous);
        $log('Installed ' . self::libraryPath());
        return self::libraryPath();
    }

    /** Whether the installed library is the one extracted from the pinned download. */
    private static function isPinned(string $sha256): bool
    {
        $library = self::libraryPath();
        $stamp = self::directory() . DIRECTORY_SEPARATOR . '.installed';
        return is_file($library)
            && @file_get_contents($stamp) === $sha256 . "\n" . hash_file('sha256', $library);
    }

    private static function directory(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'native';
    }

    /** @return array{string, string} name of the release asset, and of the directory inside it */
    private static function platform(): array
    {
        if (PHP_INT_SIZE !== 8) {
            throw new \RuntimeException('The ' . self::LIBRARY . ' library needs a 64-bit PHP.');
        }
        $arch = match (strtolower(php_uname('m'))) {
            'x86_64', 'amd64' => 'x64',
            'aarch64', 'arm64' => 'arm64',
            default => null,
        };
        $os = match (PHP_OS_FAMILY) {
            'Linux' => ['linux', 'linux'],
            'Darwin' => ['osx', 'osx'],
            'Windows' => ['windows', 'win'],
            default => null,
        };
        if ($arch === null || $os === null) {
            throw new \RuntimeException('There is no ' . self::LIBRARY . ' library for ' . PHP_OS_FAMILY . ' ' . php_uname('m') . '.');
        }
        return [$os[0] === 'osx' ? 'osx' : "$os[0]-$arch", "$os[1]-$arch"];
    }

    /** @return array{string, string, string} checksum, file name and release tag */
    private static function pinned(string $asset): array
    {
        $suffix = '-' . self::ASSET . "-$asset.zip";
        foreach (file(dirname(__DIR__) . '/native.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$sha256, $file] = explode('  ', $line, 2);
            if (str_ends_with($file, $suffix)) {
                return [$sha256, $file, 'v' . substr($file, 0, -strlen($suffix))];
            }
        }
        throw new \RuntimeException("native.sha256 has no $asset download.");
    }

    /** Extract the files directly in <rid>/publish/ to $dir. */
    private static function extract(string $zipFile, string $rid, string $dir): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new \RuntimeException("Cannot open $zipFile.");
        }
        if (!mkdir($dir, 0777, true)) {
            throw new \RuntimeException("Cannot create $dir.");
        }
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (!preg_match('~(?:^|/)' . preg_quote($rid, '~') . '/publish/([^/]+)$~', $name, $m) || preg_match('~\.(dbg|pdb)$~', $name)) {
                continue;
            }
            $in = $zip->getStream((string) $zip->getNameIndex($i));
            $out = fopen($dir . DIRECTORY_SEPARATOR . $m[1], 'wb');
            if ($in === false || $out === false || stream_copy_to_stream($in, $out) !== $zip->statIndex($i)['size']) {
                throw new \RuntimeException("Cannot extract $name.");
            }
            fclose($in);
            fclose($out);
            $count++;
        }
        $zip->close();
        if ($count === 0) {
            throw new \RuntimeException("The download has no files for $rid.");
        }
    }

    private static function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $file) {
            unlink($dir . DIRECTORY_SEPARATOR . $file);
        }
        rmdir($dir);
    }
}
