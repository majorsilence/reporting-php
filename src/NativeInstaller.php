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
        $stamp = $dir . DIRECTORY_SEPARATOR . '.installed';
        if (!$force && is_file(self::libraryPath()) && @file_get_contents($stamp) === $sha256) {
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
            file_put_contents($staging . DIRECTORY_SEPARATOR . '.installed', $sha256);
            self::remove($dir);
            if (!rename($staging, $dir)) {
                throw new \RuntimeException("Cannot write to $dir.");
            }
        } finally {
            @unlink($zip);
            self::remove($staging);
        }
        $log('Installed ' . self::libraryPath());
        return self::libraryPath();
    }

    private static function directory(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'native';
    }

    /** @return array{string, string} name of the release asset, and of the directory inside it */
    private static function platform(): array
    {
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
