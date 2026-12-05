<?php
/* Helpers for subprocess and loader-environment tests: a marker library whose constructor, run
 * when anything dlopen()s it, appends a line to the file named by MARKER_OUT; and a child PHP
 * process with a chosen ("administrator's") environment. */

/* Builds the marker as $dir/$name (and returns that path), or returns null when there is no C
 * compiler or it fails. */
function vips_test_build_marker(string $dir, string $name): ?string
{
    $src = "$dir/marker.c";
    file_put_contents($src, <<<'C'
#include <stdio.h>
#include <stdlib.h>
__attribute__((constructor)) static void php_vips_test_marker(void)
{
	const char *out = getenv("MARKER_OUT");
	FILE *f = out ? fopen(out, "a") : NULL;
	if (f) {
		fputs("marker loaded\n", f);
		fclose(f);
	}
}
C);
    $cc = 'cc';
    $out = "$dir/$name";
    $cmd = [$cc, '-shared', '-fPIC', '-o', $out, $src];
    $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return null;
    }
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    $status = proc_close($p);
    unlink($src);
    return $status === 0 && is_file($out) ? $out : null;
}

/* Builds a getenv() logger as $dir/$name (and returns that path), or returns null when there is no C
 * compiler or it fails. Preloaded into a child (vips_test_preload_env()), it appends "NAME=value"
 * (or "NAME=(unset)") to the file named by VIPS_TEST_GETENV_LOG for every getenv() and
 * secure_getenv() from libvips' first read of VIPSHOME, in vips_init(), until the child reads
 * PHP_VIPS_PROBE_END. At every read of VIPSHOME it also reads PHP_VIPS_PROBE_VAR itself, as a library
 * nobody has listed would, and logs "probe PHP_VIPS_PROBE_VAR=value". */
function vips_test_build_getenv_logger(string $dir, string $name): ?string
{
    $src = __DIR__ . '/tools/getenv-logger.c';
    $out = "$dir/$name";
    $cmd = ['cc', '-shared', '-fPIC', '-o', $out, $src];
    if (PHP_OS_FAMILY !== 'Darwin') {
        $cmd[] = '-ldl';
    }
    $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return null;
    }
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    $status = proc_close($p);
    return $status === 0 && is_file($out) ? $out : null;
}

/* Builds $dir/$name (and returns that path), or returns null when there is no C compiler or it fails:
 * a library that defines environ. Preloaded, it comes before libc in the global scope, so libc and PHP
 * use its variable and libc's own stays unused. That is what an executable with a copy relocation for
 * environ (a php binary built without -fPIE, on x86-64 or aarch64) does to the process: the copy covers
 * __environ and _environ too, which libc defines at the same address.
 * With $environ_only, the library defines environ alone, pointing at libc's array when it loads (PHP
 * walks environ, and crashes on NULL): libc's getenv() keeps reading its own __environ, so the
 * library's environ is a variable libc never reads. */
function vips_test_build_environ_standin(string $dir, string $name, bool $environ_only = false): ?string
{
    $src = "$dir/environ-standin.c";
    file_put_contents($src, $environ_only ? <<<'C'
extern char **__environ;
char **environ;
__attribute__((constructor)) static void standin_init(void)
{
	environ = __environ;
}
C : <<<'C'
char **__environ;
extern char **environ __attribute__((alias("__environ")));
extern char **_environ __attribute__((alias("__environ")));
C);
    $out = "$dir/$name";
    $p = @proc_open(['cc', '-shared', '-fPIC', '-o', $out, $src], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return null;
    }
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    $status = proc_close($p);
    unlink($src);
    return $status === 0 && is_file($out) ? $out : null;
}

/* The environment that preloads $library into a child: LD_PRELOAD, or DYLD_INSERT_LIBRARIES on macOS
 * (which works for a PHP binary outside SIP's protected paths, started directly, not through a shell).
 * On Linux the vips extension is preloaded after it, unless $with_extension is false: PHP builds that load extensions with
 * RTLD_DEEPBIND (PHP 8.1 on Ubuntu 22.04) would otherwise bind libvips' and GLib's getenv() straight to
 * libc, past $library. Preloaded, the extension and its libraries are in the global scope, and PHP's
 * later dlopen() of it finds it already loaded. */
function vips_test_preload_env(string $library, bool $with_extension = true): array
{
    if (PHP_OS_FAMILY === 'Darwin') {
        return ['DYLD_INSERT_LIBRARIES' => $library];
    }
    $extension = ini_get('extension_dir') . '/libvips.so';
    $env = ['LD_PRELOAD' => $with_extension && is_file($extension) ? "$library:$extension" : $library];
    // An ASan build of PHP must otherwise come first in the library list.
    $asan = getenv('ASAN_OPTIONS');
    $env['ASAN_OPTIONS'] = ($asan !== false && $asan !== '' ? "$asan:" : '') . 'verify_asan_link_order=0';
    return $env;
}

/* The environment that preloads the getenv() logger $logger (vips_test_build_getenv_logger()) into a
 * child so that it sees what libvips and the libraries it loads read, or null where it cannot. With
 * the extension preloaded too, first: PHP builds that load extensions with RTLD_DEEPBIND (8.1 to 8.4
 * with glibc) bind those libraries' getenv() past the logger otherwise. Without it, second: where
 * the child runs under valgrind (the valgrind job traces children), a preloaded extension cannot
 * resolve PHP's symbols. Proof that it works, independent of what the extension does after vips_init():
 * the logger's own probe line, which it writes when libvips reads VIPSHOME inside vips_init(). */
function vips_test_getenv_logger_env(string $logger, string $dir): ?array
{
    foreach ([true, false] as $with_extension) {
        $log = "$dir/logger-check.txt";
        @unlink($log);
        $env = vips_test_preload_env($logger, $with_extension);
        vips_test_child('Vips\Vips::memoryStats(); getenv("PHP_VIPS_PROBE_END");', ['VIPS_TEST_GETENV_LOG' => $log] + $env);
        $seen = is_file($log) && str_contains(file_get_contents($log), 'probe PHP_VIPS_PROBE_VAR=');
        @unlink($log);
        if ($seen) {
            return $env;
        }
    }
    return null;
}

/* Runs $code in a child PHP with the vips extension and the environment $env (the variables named
 * in $unset removed from this process's environment, then $set added). Returns its output. */
function vips_test_child(string $code, array $set = [], array $unset = [], array $args = [],
    array $ini = [], ?int &$status = null): string
{
    $env = getenv();
    foreach ($unset as $name) {
        unset($env[$name]);
    }
    foreach ($set as $name => $value) {
        $env[$name] = $value;
    }
    $cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips'];
    // Shared extensions the tests use, where run-tests offers them next to vips (scripts/docker-test.sh).
    foreach (['gettext', 'posix', 'pcntl'] as $ext) {
        if (is_file(ini_get('extension_dir') . "/$ext.so")) {
            array_push($cmd, '-d', "extension=$ext");
        }
    }
    foreach ($ini as $k => $v) {
        $cmd[] = '-d';
        $cmd[] = "$k=$v";
    }
    array_push($cmd, '-r', $code, '--', ...$args);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($p);
    return $out;
}

/* Copies the marker to everywhere libvips loads modules and plugins from under the install prefix
 * $prefix: <libdir>/vips-modules-X.Y and, on builds with deprecated APIs, <libdir>/vips-plugins-X.Y
 * (any file), <libdir>/vips-X.Y and <libdir> itself (".plg" files). libvips takes the libdir name
 * from the last component of its configure-time libdir: lib, lib64, or a multiarch triplet such as
 * x86_64-linux-gnu. */
function vips_test_plant_marker(string $prefix, string $marker): void
{
    [$major, $minor] = explode('.', Vips\Vips::version());
    $names = ['lib', 'lib64'];
    $triplet = trim((string) @shell_exec('cc -dumpmachine 2>/dev/null'));
    if ($triplet !== '') {
        $names[] = $triplet;
        $names[] = "lib/$triplet";
    }
    foreach ($names as $name) {
        $libdir = "$prefix/$name";
        foreach (["vips-modules-$major.$minor", "vips-plugins-$major.$minor"] as $d) {
            @mkdir("$libdir/$d", 0777, true);
            copy($marker, "$libdir/$d/marker.so");
        }
        @mkdir("$libdir/vips-$major.$minor", 0777, true);
        copy($marker, "$libdir/vips-$major.$minor/marker.plg");
        copy($marker, "$libdir/marker.plg");
    }
}

function vips_test_rmdir(string $dir): void
{
    if (!is_dir($dir) || is_link($dir)) {
        @unlink($dir);
        return;
    }
    foreach (array_diff(scandir($dir), ['.', '..']) as $f) {
        vips_test_rmdir("$dir/$f");
    }
    rmdir($dir);
}
