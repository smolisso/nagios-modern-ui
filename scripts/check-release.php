<?php
// Exercise the real updater against the package that will be published.
require __DIR__ . '/../share/modern_ui_updater.inc.php';
require __DIR__ . '/../share/modern_ui_sysadmin.inc.php';

if (!class_exists('ZipArchive')) {
    throw new RuntimeException('This check requires the PHP Zip extension.');
}
$source = dirname(__DIR__) . '/share';
$archive = dirname(__DIR__) . '/share.zip';
$version = trim(file_get_contents($source . '/modern_ui_version.txt'));
$temporary = sys_get_temp_dir() . '/modern-ui-release-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700, true);
$checks = 0;
function packageCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function rejectPackage(string $name, string $entry, bool $symlink = false): void
{
    global $temporary, $version;
    $path = $temporary . '/' . $name . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString($entry, 'fixture');
    if ($symlink) $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, 0120777 << 16);
    $zip->close();
    $stage = $temporary . '/' . $name;
    mkdir($stage, 0700);
    try {
        modernUiExtractRelease($path, $stage, $version);
    } catch (RuntimeException $error) {
        packageCheck($error->getMessage() === ($symlink ? 'The release contains a symbolic link.' : 'The release contains an unsafe path.'), 'Unexpected rejection: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Unsafe package was accepted: ' . $entry);
}

try {
    $tools = new ZipArchive();
    packageCheck($tools->open(dirname(__DIR__) . '/sysadmin-tools.zip') === true, 'Missing tools archive');
    packageCheck($tools->numFiles === 1 && $tools->getNameIndex(0) === 'scripts/sysadmin-users.php',
        'Tools archive must contain only the account CLI');
    packageCheck($tools->getFromIndex(0) === file_get_contents(__DIR__ . '/sysadmin-users.php'), 'CLI source mismatch');
    $tools->close();
    packageCheck(modernAdminToolsVersion() === MODERN_ADMIN_TOOLS_VERSION, 'Sidebar and tools versions differ');
    $stage = $temporary . '/stage';
    mkdir($stage, 0700);
    $files = modernUiExtractRelease($archive, $stage, $version);
    packageCheck(count($files) > 0, 'No release files extracted');
    foreach ($files as $path) {
        packageCheck(is_file($source . '/' . $path) && hash_file('sha256', $source . '/' . $path) === hash_file('sha256', $stage . '/' . $path), 'Extracted/source mismatch: ' . $path);
    }
    $expected = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getFilename() !== 'config.php') {
            $expected[] = substr($file->getPathname(), strlen($source) + 1);
        }
    }
    sort($expected);
    $actual = $files;
    sort($actual);
    packageCheck($actual === $expected, 'Package file list differs from share/');

    $installed = $temporary . '/installed';
    mkdir($installed . '/nagiosgraph_modern', 0700, true);
    file_put_contents($installed . '/modern-ui-config.php', 'local settings fixture');
    file_put_contents($installed . '/nagiosgraph_modern/config.php', 'local graph settings fixture');
    file_put_contents($installed . '/installation-only.txt', 'installation fixture');
    file_put_contents($installed . '/modern_ui_version.txt', 'previous version');
    $result = modernUiInstallRelease($stage, $installed, $files);
    packageCheck($result['updated_files'] === count($files) - 1, 'Unexpected installed file count');
    packageCheck(file_get_contents($installed . '/modern-ui-config.php') === 'local settings fixture', 'Local configuration overwritten');
    packageCheck(file_get_contents($installed . '/nagiosgraph_modern/config.php') === 'local graph settings fixture', 'Graph configuration overwritten');
    packageCheck(file_get_contents($installed . '/installation-only.txt') === 'installation fixture', 'Installation-only file removed');
    packageCheck(trim(file_get_contents($installed . '/modern_ui_version.txt')) === $version, 'Installed version mismatch');
    foreach ($files as $path) {
        if (!modernUiPreserveFile($path)) {
            packageCheck(hash_file('sha256', $installed . '/' . $path) === hash_file('sha256', $source . '/' . $path), 'Installed/source mismatch: ' . $path);
        }
    }
    rejectPackage('unrooted', 'index.php');
    rejectPackage('cli', 'scripts/sysadmin-users.php');
    rejectPackage('traversal', 'share/../outside.php');
    rejectPackage('absolute', '/share/index.php');
    rejectPackage('backslash', 'share/..\\outside.php');
    rejectPackage('symlink', 'share/index.php', true);
    echo 'Release extraction/overlay checks passed: ' . $checks . ' (' . count($files) . " package files)\n";
} finally {
    modernUiRemoveStaging($temporary);
}
