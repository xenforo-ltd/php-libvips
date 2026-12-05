<?php
// Access ACL helpers for the atomic replacement tests (046d to 046f), through the system's own tools:
// chmod and ls on macOS, setfacl and getfacl on Linux. Entries are reported as "<name> <permissions>"
// (for example "nobody read") for named users and groups only, so both systems give the same output.

function vips_test_acl_run(string $command): bool
{
    exec($command . ' 2>&1', $output, $status);
    return $status === 0;
}

// Why ACLs cannot be tested in $dir, or null when they can.
function vips_test_acl_unavailable_reason(string $dir): ?string
{
    if (PHP_OS_FAMILY !== 'Darwin' && PHP_OS_FAMILY !== 'Linux') {
        return 'ACLs are tested on macOS and Linux only';
    }
    if (PHP_OS_FAMILY === 'Linux' && (!vips_test_acl_run('command -v setfacl') || !vips_test_acl_run('command -v getfacl'))) {
        return 'setfacl and getfacl are not installed (the acl package)';
    }
    foreach (['nobody', 'daemon'] as $user) {
        if (!vips_test_acl_run('id -u ' . $user)) {
            return "no user $user";
        }
    }
    $probe = $dir . '/vips-acl-probe-' . bin2hex(random_bytes(8));
    if (!@mkdir($probe, 0700)) {
        return "cannot create a directory in $dir";
    }
    $file = "$probe/file";
    $ok = vips_test_acl_inherit_nobody_read($probe, false) && @file_put_contents($file, 'x') === 1
        && vips_test_acl_grant_daemon_read($file, false) && vips_test_acl_entries($file) !== [];
    @unlink($file);
    @rmdir($probe);
    return $ok ? null : "the filesystem of $dir does not support ACLs";
}

function vips_test_acl_check(bool $ok, string $what, bool $strict): bool
{
    if (!$ok && $strict) {
        throw new RuntimeException("cannot $what");
    }
    return $ok;
}

// New files in $dir get an entry granting the user nobody read access.
function vips_test_acl_inherit_nobody_read(string $dir, bool $strict = true): bool
{
    $command = PHP_OS_FAMILY === 'Darwin'
        ? 'chmod +a ' . escapeshellarg('user:nobody allow read,file_inherit') . ' ' . escapeshellarg($dir)
        : 'setfacl -d -m u:nobody:r ' . escapeshellarg($dir);
    return vips_test_acl_check(vips_test_acl_run($command), "set an inheritable ACL on $dir", $strict);
}

function vips_test_acl_grant_daemon_read(string $path, bool $strict = true): bool
{
    $command = PHP_OS_FAMILY === 'Darwin'
        ? 'chmod +a ' . escapeshellarg('user:daemon allow read') . ' ' . escapeshellarg($path)
        : 'setfacl -m u:daemon:r ' . escapeshellarg($path);
    return vips_test_acl_check(vips_test_acl_run($command), "set an ACL on $path", $strict);
}

// Removes every extended entry, leaving the mode.
function vips_test_acl_clear(string $path): void
{
    $command = (PHP_OS_FAMILY === 'Darwin' ? 'chmod -N ' : 'setfacl -b ') . escapeshellarg($path);
    vips_test_acl_check(vips_test_acl_run($command), "remove the ACL of $path", true);
}

// The named entries of $path's access ACL, as "<name> <permissions>".
function vips_test_acl_entries(string $path): array
{
    $command = PHP_OS_FAMILY === 'Darwin' ? 'ls -led ' : 'getfacl -cpE ';
    exec($command . escapeshellarg($path) . ' 2>&1', $lines, $status);
    if ($status !== 0) {
        throw new RuntimeException("cannot read the ACL of $path: " . implode("\n", $lines));
    }
    $entries = [];
    foreach ($lines as $line) {
        if (PHP_OS_FAMILY === 'Darwin') {
            // " 0: user:nobody inherited allow read"
            if (preg_match('/^\s*\d+: (?:user|group):(\S+) (?:inherited )?(allow|deny) (\S+)$/', $line, $m)) {
                $entries[] = $m[1] . ' ' . ($m[2] === 'deny' ? 'deny ' : '') . $m[3];
            }
        } elseif (preg_match('/^(?:user|group):([^:]+):([rwx-]{3})$/', $line, $m)) {
            // "user:nobody:r--"; the owner, group, mask and other entries have no name.
            $perms = [];
            foreach (['r' => 'read', 'w' => 'write', 'x' => 'execute'] as $flag => $name) {
                if (str_contains($m[2], $flag)) {
                    $perms[] = $name;
                }
            }
            $entries[] = $m[1] . ' ' . (implode(',', $perms) ?: 'none');
        }
    }
    return $entries;
}
